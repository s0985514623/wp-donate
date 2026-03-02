<?php
/**
 * Fluent Forms Handler
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Forms;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Payment\NewebPayAPI;
use J7\WpReactPlugin\Payment\NewebPayPeriodAPI;
use J7\WpReactPlugin\Models\Donation;
use J7\WpReactPlugin\Models\Subscription;

if (class_exists('J7\WpReactPlugin\Forms\FluentFormsHandler')) {
	return;
}

/**
 * Class FluentFormsHandler
 */
final class FluentFormsHandler {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Form field mapping option name
	 */
	const MAPPING_OPTION = 'wp_donate_form_field_mapping';

	/**
	 * Constructor
	 */
	public function __construct() {
		// Hook into Fluent Forms submission - use priority 5 to run before other hooks
		\add_action('fluentform/submission_inserted', [__CLASS__, 'handle_form_submission'], 5, 3);
		\add_action('fluentform_submission_inserted', [__CLASS__, 'handle_form_submission'], 5, 3);
		
		// Modify form submission response to include payment redirect - use priority 20 to run after payment is stored
		\add_filter('fluentform/submission_confirmation', [__CLASS__, 'modify_submission_response'], 20, 5);
		\add_filter('fluentform_submission_confirmation', [__CLASS__, 'modify_submission_response'], 20, 5);

		// REST API endpoint to retrieve payment redirect data by entry ID
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	/**
	 * Register REST routes for payment redirect
	 */
	public static function register_rest_routes(): void {
		\register_rest_route(
			'wp-donate/v1',
			'/payment-redirect/(?P<entry_id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_payment_redirect'],
				'permission_callback' => '__return_true', // 允許前端訪問
				'args'                => [
					'entry_id' => [
						'required'          => true,
						'validate_callback' => function ($param) {
							return \is_numeric($param);
						},
					],
				],
			]
		);
	}

	/**
	 * REST endpoint: Get payment redirect data by entry ID
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public static function get_payment_redirect(\WP_REST_Request $request): \WP_REST_Response {
		$entry_id = (int) $request->get_param('entry_id');

		// Try to get from transient first (most reliable)
		$payment_request = \get_transient('wp_donate_payment_' . $entry_id);

		if (empty($payment_request) || !\is_array($payment_request)) {
			// Fallback: try to get from Fluent Forms submission meta
			if (class_exists('\FluentForm\App\Helpers\Helper')) {
				$payment_request = \FluentForm\App\Helpers\Helper::getSubmissionMeta($entry_id, '_wp_donate_payment_request', null);
			}
		}

		if (empty($payment_request) || !\is_array($payment_request)) {
			return new \WP_REST_Response([
				'success' => false,
				'message' => 'No payment data found for this entry',
			], 200);
		}

		return new \WP_REST_Response([
			'success'      => true,
			'redirect'     => true,
			'payment_data' => $payment_request,
		], 200);
	}

	/**
	 * Get form schema and create mapping
	 *
	 * @param int $form_id Form ID.
	 * @return array<string, mixed>|false Mapping data or false on failure.
	 */
	public static function get_form_schema(int $form_id) {
		if (!function_exists('wpFluent')) {
			return false;
		}

		$form = wpFluent()->table('fluentform_forms')->where('id', $form_id)->first();

		if (!$form || !isset($form->form_fields)) {
			return false;
		}

		$form_fields = \json_decode($form->form_fields, true);

		if (!isset($form_fields['fields'])) {
			return false;
		}

		$schema_hash = \md5(\wp_json_encode($form_fields['fields']));

		return [
			'form_id'     => $form_id,
			'schema_hash' => $schema_hash,
			'updated_at'  => \time(),
			'fields'      => $form_fields['fields'],
		];
	}

	/**
	 * Save form field mapping
	 *
	 * @param int   $form_id Form ID.
	 * @param array<string, mixed> $mapping Field mapping.
	 * @return bool Success or failure.
	 */
	public static function save_field_mapping(int $form_id, array $mapping): bool {
		$schema = self::get_form_schema($form_id);

		if ($schema === false) {
			return false;
		}

		$mapping_data = [
			'form_id'     => $form_id,
			'schema_hash' => $schema['schema_hash'],
			'updated_at'  => \time(),
			'mapping'     => $mapping,
		];

		\update_option(self::MAPPING_OPTION . '_' . $form_id, $mapping_data);

		return true;
	}

	/**
	 * Get form field mapping
	 *
	 * @param int $form_id Form ID.
	 * @return array<string, mixed>|false Mapping data or false.
	 */
	public static function get_field_mapping(int $form_id) {
		$mapping = \get_option(self::MAPPING_OPTION . '_' . $form_id, false);

		if ($mapping === false) {
			return false;
		}

		// Check if schema has changed
		$current_schema = self::get_form_schema($form_id);
		if ($current_schema && isset($mapping['schema_hash'])) {
			if ($mapping['schema_hash'] !== $current_schema['schema_hash']) {
				// Schema has changed, notify admin
				\do_action('wp_donate_form_schema_changed', $form_id, $mapping, $current_schema);
			}
		}

		return $mapping;
	}

	/**
	 * Handle form submission
	 *
	 * @param int   $insert_id Submission ID.
	 * @param array<string, mixed> $form_data Form data.
	 * @param object $form Form object.
	 * @return void
	 */
	/**
	 * Track processed submission IDs to prevent duplicate processing
	 * (because we hook into both fluentform/submission_inserted and fluentform_submission_inserted)
	 *
	 * @var array<int, bool>
	 */
	private static array $processed_submissions = [];

	public static function handle_form_submission(int $insert_id, array $form_data, object $form): void {
		\error_log('WP Donate: [handle_form_submission] CALLED - Form ID: ' . $form->id . ', Submission ID: ' . $insert_id);

		// Prevent duplicate processing (both hooks fire for the same submission)
		if (isset(self::$processed_submissions[$insert_id])) {
			\error_log('WP Donate: [handle_form_submission] Submission ' . $insert_id . ' already processed, skipping');
			return;
		}
		self::$processed_submissions[$insert_id] = true;

		// Get settings
		$settings = \get_option('wp_donate_settings', []);
		$form_ids = isset($settings['form_id']) ? $settings['form_id'] : '';

		if (empty($form_ids)) {
			\error_log('WP Donate: [handle_form_submission] No form IDs configured in settings, skipping');
			return;
		}

		// Check if this form ID should be intercepted
		$form_id_list = \array_map('trim', \explode(',', $form_ids));
		$form_id_list = \array_filter($form_id_list);

		if (!\in_array((string) $form->id, $form_id_list, true)) {
			\error_log('WP Donate: [handle_form_submission] Form ID ' . $form->id . ' not in configured list: ' . $form_ids . ', skipping');
			return;
		}

		// Log the submission
		\error_log('WP Donate: Intercepted Fluent Forms submission - Form ID: ' . $form->id . ', Submission ID: ' . $insert_id);

		// Get field mapping
		$mapping = self::get_field_mapping($form->id);

		if ($mapping === false || empty($mapping['mapping'])) {
			\error_log('WP Donate: No field mapping found for form ID: ' . $form->id);
			\do_action('wp_donate_mapping_not_found', $form->id, $insert_id);
			return;
		}

		// Extract data using mapping
		$extracted_data = self::extract_data_with_mapping($form_data, $mapping['mapping']);

		if (empty($extracted_data)) {
			\error_log('WP Donate: Failed to extract data from form submission');
			return;
		}

		// Validate required fields
		$required_fields = ['donor_name', 'donor_email', 'amount'];
		foreach ($required_fields as $field) {
			if (empty($extracted_data[$field])) {
				\error_log('WP Donate: Missing required field: ' . $field);
				\do_action('wp_donate_missing_required_field', $field, $insert_id);
				return;
			}
		}

		// Create donation record
		$donation_data = [
			'form_id'            => $form->id,
			'entry_id'           => $insert_id,
			'donor_name'         => \is_array($extracted_data['donor_name']) ? \implode(' ', $extracted_data['donor_name']) : (string) $extracted_data['donor_name'],
			'donor_email'        => \is_array($extracted_data['donor_email']) ? $extracted_data['donor_email'][0] : (string) $extracted_data['donor_email'],
			'tax_id'             => isset($extracted_data['receipt_title']) && !empty($extracted_data['receipt_title']) ? (\is_array($extracted_data['receipt_title']) ? \implode('', $extracted_data['receipt_title']) : (string) $extracted_data['receipt_title']) : null, // 收據抬頭存儲在 tax_id 欄位
			'amount'             => (int) $extracted_data['amount'],
			'status'             => Donation::STATUS_PENDING,
			'donation_date'      => \current_time('mysql'), // 初始日期，付款成功後會更新為付款日期
			'ip'                 => self::get_client_ip(),
			'user_agent'         => $_SERVER['HTTP_USER_AGENT'] ?? '',
			'user_id'            => \get_current_user_id() ?: null,
			'interaction_method' => isset($extracted_data['interaction_method']) ? (string) $extracted_data['interaction_method'] : null,
			'need_receipt'       => isset($extracted_data['need_receipt']) ? (string) $extracted_data['need_receipt'] : null,
			'anonymous_credit'   => isset($extracted_data['anonymous_credit']) ? (string) $extracted_data['anonymous_credit'] : null,
			'mobile_phone'       => isset($extracted_data['mobile_phone']) ? (string) $extracted_data['mobile_phone'] : null,
			'upload_tax_bureau'  => isset($extracted_data['upload_tax_bureau']) ? (string) $extracted_data['upload_tax_bureau'] : null,
			'join_member'        => isset($extracted_data['join_member']) ? (string) $extracted_data['join_member'] : null,
			'id_number'          => isset($extracted_data['id_number']) ? (string) $extracted_data['id_number'] : null,
			'personal_id'        => isset($extracted_data['personal_id']) ? (string) $extracted_data['personal_id'] : null,
			'company_id'         => isset($extracted_data['company_id']) ? (string) $extracted_data['company_id'] : null,
			'identity_type'      => isset($extracted_data['identity_type']) ? (string) $extracted_data['identity_type'] : null,
			'receipt_delivery'   => isset($extracted_data['receipt_delivery']) ? (string) $extracted_data['receipt_delivery'] : null,
			'purpose'            => isset($extracted_data['donation_purpose']) ? (string) $extracted_data['donation_purpose'] : null,
			'gender'             => isset($extracted_data['gender']) ? (string) $extracted_data['gender'] : null,
			'birthday'           => isset($extracted_data['birthday']) ? (string) $extracted_data['birthday'] : null,
			'contact_address'    => isset($extracted_data['contact_address']) ? (string) $extracted_data['contact_address'] : null,
			'occupation'         => isset($extracted_data['occupation']) ? (string) $extracted_data['occupation'] : null,
			'marital_status'     => isset($extracted_data['marital_status']) ? (string) $extracted_data['marital_status'] : null,
			'identity'           => isset($extracted_data['identity']) ? (string) $extracted_data['identity'] : null,
		];

		\error_log('WP Donate: Extracted data: ' . \wp_json_encode($extracted_data));

		\error_log('WP Donate: Creating donation record with data: ' . \wp_json_encode($donation_data));
		$donation_id = Donation::create($donation_data);

		if ($donation_id === false) {
			\error_log('WP Donate: Failed to create donation record');
			\error_log('WP Donate: Donation data: ' . \wp_json_encode($donation_data));
			global $wpdb;
			if ($wpdb->last_error) {
				\error_log('WP Donate: Database error: ' . $wpdb->last_error);
			}
			return;
		}

		\error_log('WP Donate: Donation record created successfully, ID: ' . $donation_id);

		// ============================================
		// 【會員建立】如果勾選加入會員，建立 WordPress 使用者
		// ============================================
		$join_member_value = $extracted_data['join_member'] ?? '';
		if (!empty($join_member_value) && self::is_positive_value($join_member_value)) {
			$new_user_id = self::maybe_create_member($extracted_data, $form_data);
			if ($new_user_id) {
				// 將會員 ID 關聯到捐款記錄
				Donation::update($donation_id, ['user_id' => $new_user_id]);
				\error_log('WP Donate: Member created/linked, user_id: ' . $new_user_id . ', donation_id: ' . $donation_id);
			}
		}

		// Get donation record
		$donation = Donation::get($donation_id);

		if (!$donation) {
			\error_log('WP Donate: Failed to retrieve donation record');
			return;
		}

		// Detect donation type (single vs recurring)
		$donation_type = $extracted_data['donation_type'] ?? '';
		$is_recurring  = self::is_recurring_value($donation_type);

		\error_log('WP Donate: ============================================');
		\error_log('WP Donate: donation_type raw value = ' . \wp_json_encode($donation_type, JSON_UNESCAPED_UNICODE));
		\error_log('WP Donate: is_recurring = ' . ($is_recurring ? 'YES' : 'NO'));
		\error_log('WP Donate: extracted_data keys = ' . \implode(', ', \array_keys($extracted_data)));
		\error_log('WP Donate: ============================================');

		if ($is_recurring) {
			// ============================================
			// 【定期定額流程】Period API
			// ============================================
			self::handle_recurring_payment($donation_id, $donation, $extracted_data, $insert_id, $form);
		} else {
			// ============================================
			// 【單次捐款流程】MPG（原有邏輯，完全不變）
			// ============================================
			self::handle_onetime_payment($donation_id, $donation, $extracted_data, $insert_id, $form, $form_data);
		}
	}

	/**
	 * Handle one-time payment (original MPG flow, untouched)
	 */
	private static function handle_onetime_payment(int $donation_id, object $donation, array $extracted_data, int $insert_id, object $form, array $form_data): void {
		// Get default payment type from settings (if form doesn't provide one)
		$settings = \get_option('wp_donate_settings', []);
		$default_payment_type = $settings['newebpay_default_payment_type'] ?? '';
		
		// Use payment type from form if available, otherwise use default
		$payment_type = $extracted_data['payment_type'] ?? '';
		if (empty($payment_type) && !empty($default_payment_type)) {
			$payment_type = $default_payment_type;
			\error_log('WP Donate: Using default payment type from settings: ' . $default_payment_type);
		}

		// Prepare payment data for NewebPay
		$payment_data = [
			'order_no'        => $donation->donation_no,
			'amount'           => $donation->amount,
			'item_desc'        => $extracted_data['item_desc'] ?? $form->title ?? \esc_html__('捐款', 'wp_donate'),
			'email'            => $donation->donor_email,
			'customer_name'    => $donation->donor_name,
			'phone'            => $extracted_data['donor_phone'] ?? '',
			'payment_type'     => $payment_type,
			'installments'     => $extracted_data['installments'] ?? 0,
			'client_back_url'  => self::get_success_page_url(),
		];

		\error_log('WP Donate: ============================================');
		\error_log('WP Donate: Fluent Forms 準備的支付數據（發送到藍新前）:');
		\error_log('WP Donate: Form ID: ' . $form->id . ', Submission ID: ' . $insert_id);
		\error_log('WP Donate: Donation ID: ' . $donation_id);
		\error_log('WP Donate: Payment Data: ' . \wp_json_encode($payment_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
		\error_log('WP Donate: ============================================');

		$payment_request = NewebPayAPI::create_payment($payment_data);

		if ($payment_request === false) {
			\error_log('WP Donate: Failed to create payment request');
			Donation::update($donation_id, ['status' => Donation::STATUS_FAILED]);
			\do_action('wp_donate_payment_failed', $insert_id, $form_data, $form, 'payment_creation_failed');
			return;
		}

		self::store_payment_request($insert_id, $donation_id, $payment_request, $form);
		\do_action('wp_donate_payment_created', $donation_id, $insert_id, $form_data, $form, $payment_request);
	}

	/**
	 * Handle recurring payment (Period API flow)
	 */
	private static function handle_recurring_payment(int $donation_id, object $donation, array $extracted_data, int $insert_id, object $form): void {
		\error_log('WP Donate: === Recurring donation detected ===');

		$period_settings = \get_option('wp_donate_settings', []);

		// 定期捐款期數：優先從表單 recurring_period_times 取得，否則用全域設定
		$period_times = self::parse_period_times_from_form(
			$extracted_data['recurring_period_times'] ?? null,
			$period_settings['period_times'] ?? 0
		);

		// Create Subscription record
		$subscription_no = Subscription::generate_subscription_no();
		$subscription_id = Subscription::create([
			'subscription_no'   => $subscription_no,
			'mer_order_no'      => $donation->donation_no,
			'donor_name'        => $donation->donor_name,
			'donor_email'       => $donation->donor_email,
			'amount'            => (int) $donation->amount,
			'period_type'       => $period_settings['period_type'] ?? 'M',
			'period_point'      => $period_settings['period_point'] ?? '01',
			'period_start_type' => (int) ($period_settings['period_start_type'] ?? 2),
			'period_times'      => $period_times,
			'form_id'           => (int) $form->id,
			'entry_id'          => $insert_id,
			'user_id'           => $donation->user_id ? (int) $donation->user_id : null,
			'first_donation_id' => $donation_id,
		]);

		if (!$subscription_id) {
			\error_log('WP Donate: Failed to create subscription record');
			Donation::update($donation_id, ['status' => Donation::STATUS_FAILED]);
			return;
		}

		// Link donation to subscription
		Donation::update($donation_id, [
			'subscription_id' => $subscription_id,
			'is_recurring'    => 1,
		]);

		\error_log('WP Donate: Subscription created, id=' . $subscription_id . ', no=' . $subscription_no);

		// Prepare Period API request（period_times 來自表單 dropdown 或全域設定）
		$payment_request = NewebPayPeriodAPI::create_period([
			'mer_order_no'     => $donation->donation_no,
			'amount'           => (int) $donation->amount,
			'prod_desc'        => $extracted_data['item_desc'] ?? $form->title ?? '定期定額捐款',
			'payer_email'      => $donation->donor_email,
			'period_type'      => $period_settings['period_type'] ?? 'M',
			'period_point'     => $period_settings['period_point'] ?? '01',
			'period_start_type' => (int) ($period_settings['period_start_type'] ?? 2),
			'period_times'     => $period_times,
			'client_back_url'  => self::get_success_page_url(),
		]);

		if ($payment_request === false) {
			\error_log('WP Donate: Failed to create period payment request');
			Donation::update($donation_id, ['status' => Donation::STATUS_FAILED]);
			Subscription::update($subscription_id, ['status' => Subscription::STATUS_TERMINATED]);
			return;
		}

		self::store_payment_request($insert_id, $donation_id, $payment_request, $form);
		\do_action('wp_donate_payment_created', $donation_id, $insert_id, [], $form, $payment_request);
	}

	/**
	 * Store payment request data for frontend redirect
	 */
	private static function store_payment_request(int $insert_id, int $donation_id, array $payment_request, object $form): void {
		\error_log('WP Donate: Storing payment request for submission ' . $insert_id);

		\set_transient('wp_donate_payment_' . $insert_id, $payment_request, 30 * MINUTE_IN_SECONDS);

		if (class_exists('\FluentForm\App\Helpers\Helper')) {
			\FluentForm\App\Helpers\Helper::setSubmissionMeta($insert_id, '_wp_donate_donation_id', $donation_id, $form->id);
			\FluentForm\App\Helpers\Helper::setSubmissionMeta($insert_id, '_wp_donate_payment_request', $payment_request, $form->id);
		} else {
			if (function_exists('wpFluent')) {
				wpFluent()->table('fluentform_submission_meta')->insert([
					'response_id' => $insert_id,
					'form_id'     => $form->id,
					'meta_key'    => '_wp_donate_donation_id',
					'value'       => $donation_id,
					'created_at'  => \current_time('mysql'),
					'updated_at'  => \current_time('mysql'),
				]);
				wpFluent()->table('fluentform_submission_meta')->insert([
					'response_id' => $insert_id,
					'form_id'     => $form->id,
					'meta_key'    => '_wp_donate_payment_request',
					'value'       => \maybe_serialize($payment_request),
					'created_at'  => \current_time('mysql'),
					'updated_at'  => \current_time('mysql'),
				]);
			}
		}
	}

	/**
	 * Parse period_times from form dropdown value.
	 * 表單選項可為數字（3, 6, 12, 24）或文字（無限期、不限制），0/空值/無限期 → 999
	 *
	 * @param mixed $form_value 表單 recurring_period_times 的值
	 * @param int   $fallback   表單無值時的預設（全域設定）
	 * @return int 1-999，999 表示無限期
	 */
	private static function parse_period_times_from_form($form_value, int $fallback = 0): int {
		if ($form_value === null || $form_value === '') {
			$raw = $fallback;
		} else {
			$str = \trim((string) $form_value);
			$unlimited_keywords = ['無限期', '不限制', '無限', 'unlimited', '∞'];
			foreach ($unlimited_keywords as $kw) {
				if (\mb_stripos($str, $kw) !== false) {
					return 999;
				}
			}
			$raw = \ctype_digit($str) ? (int) $str : (int) \preg_replace('/\D/', '', $str);
			if ($raw <= 0) {
				$raw = $fallback;
			}
		}
		$val = (int) $raw;
		return ($val <= 0) ? 999 : \min(999, $val);
	}

	/**
	 * Check if a donation_type value indicates recurring.
	 * Uses substring matching to handle values like "定期定額捐款", "monthly donation", etc.
	 */
	private static function is_recurring_value($value): bool {
		if (empty($value)) {
			return false;
		}
		$value = \strtolower(\trim((string) $value));

		// Exact matches
		$exact = ['recurring', 'monthly', 'period', '定期定額', '定期', '每月'];
		if (\in_array($value, $exact, true)) {
			return true;
		}

		// Substring / keyword matches (handles "定期定額捐款", "monthly donation", etc.)
		$keywords = ['定期定額', '定期', 'recurring', 'monthly', 'period'];
		foreach ($keywords as $kw) {
			if (\mb_strpos($value, $kw) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Modify form submission response to include payment redirect
	 *
	 * @param array<string, mixed> $return_data Return data.
	 * @param object               $form Form object.
	 * @param array<string, mixed> $confirmation Confirmation data.
	 * @param int                  $insert_id Submission ID.
	 * @param array<string, mixed> $form_data Form data.
	 * @return array<string, mixed> Modified return data.
	 */
	public static function modify_submission_response(array $return_data, object $form, array $confirmation, int $insert_id, array $form_data): array {
		\error_log('WP Donate: modify_submission_response called - Form ID: ' . $form->id . ', Submission ID: ' . $insert_id);
		
		// Get settings
		$settings = \get_option('wp_donate_settings', []);
		$form_ids = isset($settings['form_id']) ? $settings['form_id'] : '';

		if (empty($form_ids)) {
			\error_log('WP Donate: No form IDs configured');
			return $return_data;
		}

		// Check if this form ID should be intercepted
		$form_id_list = \array_map('trim', \explode(',', $form_ids));
		$form_id_list = \array_filter($form_id_list);

		if (!\in_array((string) $form->id, $form_id_list, true)) {
			\error_log('WP Donate: Form ID ' . $form->id . ' not in configured list');
			return $return_data;
		}

		\error_log('WP Donate: Form ID matches, getting payment request for submission ' . $insert_id);

		// Try transient first (most reliable)
		$payment_request = \get_transient('wp_donate_payment_' . $insert_id);
		if (!empty($payment_request) && \is_array($payment_request)) {
			\error_log('WP Donate: Payment request from transient: found');
		} else {
			// Fallback: Get from Fluent Forms submission meta
			$payment_request = null;
			if (class_exists('\FluentForm\App\Helpers\Helper')) {
				$payment_request = \FluentForm\App\Helpers\Helper::getSubmissionMeta($insert_id, '_wp_donate_payment_request', null);
				\error_log('WP Donate: Payment request from Helper: ' . ($payment_request ? 'found' : 'not found'));
			} else {
				if (function_exists('wpFluent')) {
					$meta = wpFluent()->table('fluentform_submission_meta')
						->where('response_id', $insert_id)
						->where('meta_key', '_wp_donate_payment_request')
						->first();
					if ($meta && isset($meta->value)) {
						$payment_request = \maybe_unserialize($meta->value);
						\error_log('WP Donate: Payment request from wpFluent: ' . ($payment_request ? 'found' : 'not found'));
					} else {
						\error_log('WP Donate: Payment request meta not found in database');
					}
				}
			}
		}

		if (empty($payment_request) || !\is_array($payment_request)) {
			\error_log('WP Donate: Payment request is empty or not an array');
			return $return_data;
		}

		\error_log('WP Donate: Adding payment redirect to response data');
		\error_log('WP Donate: Payment API URL: ' . ($payment_request['api_url'] ?? 'not set'));

		// Modify return data to include payment redirect
		$return_data['wp_donate_payment'] = [
			'redirect' => true,
			'payment_data' => $payment_request,
		];

		return $return_data;
	}

	/**
	 * Extract data using field mapping
	 *
	 * @param array<string, mixed> $form_data Form data.
	 * @param array<string, mixed> $mapping Field mapping.
	 * @return array<string, mixed> Extracted data.
	 */
	private static function extract_data_with_mapping(array $form_data, array $mapping): array {
		$extracted = [];

		foreach ($mapping as $internal_key => $field_config) {
			$ff_field_name = $field_config['field_name'] ?? '';

			if (empty($ff_field_name)) {
				continue;
			}

			$value = $form_data[$ff_field_name] ?? null;

			if ($value === null) {
				// Try to find by container class
				$container_class = $field_config['container_class'] ?? '';
				if (!empty($container_class)) {
					// Search in form_data for matching field
					foreach ($form_data as $key => $val) {
						if (\strpos($key, $container_class) !== false) {
							$value = $val;
							break;
						}
					}
				}
			}

			if ($value !== null) {
				// Process value based on field type
				$processed_value = self::process_field_value($internal_key, $value, $field_config);
				
				// 如果是付款方式欄位，直接使用表單提交的值（應該已經是藍新付款方式代碼）
				// 用戶需要在 Fluent Forms 中將選項的 Value 設定為藍新付款方式代碼（如：CREDIT, VACC, CVS 等）
				if ($internal_key === 'payment_type') {
					// 轉換為大寫並驗證
					$processed_value = \strtoupper(\trim((string) $processed_value));
					$valid_payment_types = ['CREDIT', 'VACC', 'CVS', 'BARCODE', 'WEBATM', 'LINEPAY', 'APPLEPAY', 'ANDROIDPAY', 'SAMSUNGPAY', 'TAIWANPAY', 'ESUNWALLET', 'BITOPAY', 'TWQR', 'EZPWECHAT', 'EZPALIPAY', 'FULA'];
					if (!empty($processed_value) && !\in_array($processed_value, $valid_payment_types, true)) {
						\error_log('WP Donate: Invalid payment type from form: ' . $processed_value . ', ignoring');
						$processed_value = '';
					} else if (!empty($processed_value)) {
						\error_log('WP Donate: Payment type from form: ' . $processed_value);
					}
				}
				
				$extracted[$internal_key] = $processed_value;
			}
		}

		return $extracted;
	}

	/**
	 * Process field value based on type
	 *
	 * @param string                $internal_key Internal key.
	 * @param mixed                 $value Field value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @return mixed Processed value.
	 */
	private static function process_field_value(string $internal_key, $value, array $field_config) {
		// Handle array values (e.g., multi-select fields)
		if (\is_array($value)) {
			// For arrays, join with comma or take first value
			if ($internal_key === 'amount') {
				// For amount, take first value
				$value = !empty($value) ? $value[0] : '';
			} else {
				// For other fields, join with comma
				$value = \implode(', ', $value);
			}
		}

		// Convert to string if not already
		if (!\is_string($value) && !\is_numeric($value)) {
			$value = '';
		}

		// Handle amount field
		if ($internal_key === 'amount') {
			// Remove thousand separators and convert to integer
			$value = \str_replace([',', '，', ' '], '', (string) $value);
			$value = \preg_replace('/[^\d.]/', '', $value);
			return (int) \round((float) $value);
		}

		// Handle receipt_title field (stored in tax_id column)
		if ($internal_key === 'receipt_title') {
			// Just sanitize text, no validation needed
			return \sanitize_text_field((string) $value);
		}

		// Default: sanitize text
		return \sanitize_text_field((string) $value);
	}

	/**
	 * Get client IP address
	 *
	 * @return string IP address.
	 */
	private static function get_client_ip(): string {
		$ip_keys = [
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'REMOTE_ADDR',
		];

		foreach ($ip_keys as $key) {
			if (!empty($_SERVER[$key])) {
				$ip = $_SERVER[$key];
				if ($key === 'HTTP_X_FORWARDED_FOR') {
					$ips = \explode(',', $ip);
					$ip  = \trim($ips[0]);
				}
				if (\filter_var($ip, FILTER_VALIDATE_IP)) {
					return $ip;
				}
			}
		}

		return '';
	}

	/**
	 * Get success page URL
	 *
	 * @return string URL.
	 */
	private static function get_success_page_url(): string {
		$settings = \get_option('wp_donate_settings', []);
		$url      = $settings['success_page_url'] ?? '';

		return $url ?: \home_url('/donate/thank-you/');
	}

	/**
	 * Get failure page URL
	 *
	 * @return string URL.
	 */
	public static function get_failure_page_url(): string {
		$settings = \get_option('wp_donate_settings', []);
		$url      = $settings['failure_page_url'] ?? '';

		return $url ?: \home_url('/donate/failed/');
	}

	/**
	 * Get submission payment status
	 *
	 * @param int $insert_id Submission ID.
	 * @return string Payment status.
	 */
	public static function get_payment_status(int $insert_id): string {
		// Use Fluent Forms Helper if available
		if (class_exists('\FluentForm\App\Helpers\Helper')) {
			$status = \FluentForm\App\Helpers\Helper::getSubmissionMeta($insert_id, '_wp_donate_payment_status', 'pending');
			return $status ?: 'pending';
		}

		// Fallback: use wpFluent directly
		if (function_exists('wpFluent')) {
			$meta = wpFluent()->table('fluentform_submission_meta')
				->where('response_id', $insert_id)
				->where('meta_key', '_wp_donate_payment_status')
				->first();

			if ($meta && isset($meta->value)) {
				return $meta->value;
			}
		}

		return 'pending';
	}

	/**
	 * Update payment status
	 *
	 * @param int    $insert_id Submission ID.
	 * @param string $status Payment status.
	 * @param int    $form_id Form ID (optional).
	 * @return void
	 */
	public static function update_payment_status(int $insert_id, string $status, int $form_id = 0): void {
		// Get form_id if not provided
		if (!$form_id && function_exists('wpFluent')) {
			$submission = wpFluent()->table('fluentform_submissions')
				->where('id', $insert_id)
				->first();
			if ($submission) {
				$form_id = $submission->form_id;
			}
		}

		// Use Fluent Forms Helper if available
		if (class_exists('\FluentForm\App\Helpers\Helper') && $form_id) {
			\FluentForm\App\Helpers\Helper::setSubmissionMeta($insert_id, '_wp_donate_payment_status', $status, $form_id);
		} else {
			// Fallback: use wpFluent directly
			if (function_exists('wpFluent')) {
				wpFluent()->table('fluentform_submission_meta')
					->updateOrInsert(
						[
							'response_id' => $insert_id,
							'meta_key'    => '_wp_donate_payment_status',
						],
						[
							'form_id'    => $form_id,
							'value'      => $status,
							'updated_at' => \current_time('mysql'),
						]
					);
			}
		}

		\do_action('wp_donate_payment_status_updated', $insert_id, $status);
	}

	/**
	 * Check if a value is a positive/affirmative value
	 *
	 * @param mixed $value Value to check.
	 * @return bool
	 */
	private static function is_positive_value($value): bool {
		if (empty($value)) {
			return false;
		}

		$value = \strtolower(\trim((string) $value));

		// Common positive values (Chinese and English)
		$positive_values = [
			'yes', 'y', '1', 'true', 'on',
			'是', '要', '加入', '同意', '確認', '願意',
		];

		return \in_array($value, $positive_values, true);
	}

	/**
	 * Create a WordPress member from donation form data
	 *
	 * @param array<string, mixed> $extracted_data Extracted form data.
	 * @param array<string, mixed> $form_data Raw form data.
	 * @return int|false User ID or false on failure.
	 */
	private static function maybe_create_member(array $extracted_data, array $form_data) {
		$email = \is_array($extracted_data['donor_email'] ?? '') 
			? ($extracted_data['donor_email'][0] ?? '') 
			: (string) ($extracted_data['donor_email'] ?? '');
		$email = \sanitize_email($email);

		if (empty($email) || !\is_email($email)) {
			\error_log('WP Donate: Cannot create member - invalid email: ' . $email);
			return false;
		}

		// Check if user already exists
		$existing_user = \get_user_by('email', $email);
		if ($existing_user) {
			\error_log('WP Donate: User already exists with email: ' . $email . ', user_id: ' . $existing_user->ID);
			// Update user_meta with latest data
			self::update_member_meta($existing_user->ID, $extracted_data);
			return $existing_user->ID;
		}

		// Get password from form data (using Name Attribute = "password")
		$password = $form_data['password'] ?? '';
		if (empty($password)) {
			// Fallback: try from extracted_data
			$password = $extracted_data['password'] ?? '';
		}

		if (empty($password)) {
			\error_log('WP Donate: Cannot create member - no password provided');
			return false;
		}

		// Prepare display name
		$donor_name = \is_array($extracted_data['donor_name'] ?? '')
			? \implode(' ', $extracted_data['donor_name'])
			: (string) ($extracted_data['donor_name'] ?? '');
		$donor_name = \sanitize_text_field($donor_name);

		// Create user
		$user_data = [
			'user_login'   => $email, // Use email as username
			'user_email'   => $email,
			'user_pass'    => $password,
			'display_name' => $donor_name ?: $email,
			'first_name'   => $donor_name,
			'role'         => 'subscriber',
		];

		$user_id = \wp_insert_user($user_data);

		if (\is_wp_error($user_id)) {
			\error_log('WP Donate: Failed to create member - ' . $user_id->get_error_message());
			return false;
		}

		\error_log('WP Donate: New member created, user_id: ' . $user_id . ', email: ' . $email);

		// Save user meta
		self::update_member_meta($user_id, $extracted_data);

		// Trigger action
		\do_action('wp_donate_member_created', $user_id, $extracted_data);

		return $user_id;
	}

	/**
	 * Update member meta with donation form data
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $extracted_data Extracted form data.
	 * @return void
	 */
	private static function update_member_meta(int $user_id, array $extracted_data): void {
		$meta_fields = [
			'gender'          => 'wp_donate_gender',
			'birthday'        => 'wp_donate_birthday',
			'contact_address' => 'wp_donate_contact_address',
			'occupation'      => 'wp_donate_occupation',
			'marital_status'  => 'wp_donate_marital_status',
			'identity'        => 'wp_donate_identity',
			'mobile_phone'    => 'wp_donate_mobile_phone',
			'id_number'       => 'wp_donate_id_number',
			'personal_id'     => 'wp_donate_personal_id',
			'company_id'      => 'wp_donate_company_id',
			'receipt_title'   => 'wp_donate_receipt_title',
		];

		foreach ($meta_fields as $data_key => $meta_key) {
			if (isset($extracted_data[$data_key]) && !empty($extracted_data[$data_key])) {
				$value = \sanitize_text_field((string) $extracted_data[$data_key]);
				\update_user_meta($user_id, $meta_key, $value);
			}
		}

		\error_log('WP Donate: Updated user_meta for user_id: ' . $user_id);
	}
}
