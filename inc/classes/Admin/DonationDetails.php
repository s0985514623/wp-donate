<?php
/**
 * Donation Details Table
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Admin;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;
use J7\WpReactPlugin\Models\Subscription;

if (class_exists('J7\WpReactPlugin\Admin\DonationDetails')) {
	return;
}

/**
 * Class DonationDetails
 */
final class DonationDetails {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Menu slug
	 */
	const MENU_SLUG = 'wp_donate_details';

	/**
	 * Constructor
	 */
	public function __construct() {
		\add_action('admin_menu', [__CLASS__, 'register_menu_pages'], 20);
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	/**
	 * Register menu pages
	 *
	 * @return void
	 */
	public static function register_menu_pages(): void {
		// Donation Details submenu page
		\add_submenu_page(
			Settings::MENU_SLUG,
			\esc_html__('捐款明細表', 'wp_donate'),
			\esc_html__('捐款明細表', 'wp_donate'),
			'manage_options',
			self::MENU_SLUG,
			[__CLASS__, 'render_details_page']
		);
	}

	/**
	 * Register REST API routes
	 *
	 * @return void
	 */
	public static function register_rest_routes(): void {
		// Get donation details list
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_donations'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'page' => [
						'type'     => 'integer',
						'default'  => 1,
						'required' => false,
					],
					'per_page' => [
						'type'     => 'integer',
						'default'  => 20,
						'required' => false,
					],
					'date_from' => [
						'type'     => 'string',
						'format'   => 'date',
						'required' => false,
					],
					'date_to' => [
						'type'     => 'string',
						'format'   => 'date',
						'required' => false,
					],
					'amount_min' => [
						'type'     => 'integer',
						'required' => false,
					],
					'amount_max' => [
						'type'     => 'integer',
						'required' => false,
					],
					'status' => [
						'type'     => 'string',
						'required' => false,
					],
					'payment_type' => [
						'type'     => 'string',
						'required' => false,
					],
					'receipt_sent' => [
						'type'     => 'boolean',
						'required' => false,
					],
					'donor_name' => [
						'type'     => 'string',
						'required' => false,
					],
					'donor_email' => [
						'type'     => 'string',
						'required' => false,
					],
					'interaction_method' => [
						'type'     => 'string',
						'required' => false,
					],
					'gender' => [
						'type'     => 'string',
						'required' => false,
					],
					'birthday_from' => [
						'type'     => 'string',
						'required' => false,
					],
					'birthday_to' => [
						'type'     => 'string',
						'required' => false,
					],
					'occupation' => [
						'type'     => 'string',
						'required' => false,
					],
					'marital_status' => [
						'type'     => 'string',
						'required' => false,
					],
					'receipt_delivery' => [
						'type'     => 'string',
						'required' => false,
					],
					'upload_tax_bureau' => [
						'type'     => 'string',
						'required' => false,
					],
				],
			]
		);

		// Export CSV
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations/export',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'export_csv'],
				'permission_callback' => [__CLASS__, 'check_export_permissions'],
				'args'                => [
					'columns' => [
						'type'     => 'array',
						'required' => true,
					],
					'filters' => [
						'type'     => 'object',
						'required' => false,
					],
				],
			]
		);

		// Batch send emails
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations/batch-email',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'batch_send_emails'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'donation_ids' => [
						'type'     => 'array',
						'required' => true,
					],
					'subject' => [
						'type'     => 'string',
						'required' => true,
					],
					'message' => [
						'type'     => 'string',
						'required' => true,
					],
				],
			]
		);

		// Get distinct filter values
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations/filter-options',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_filter_options'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
			]
		);

		// Manual generate PDF
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations/(?P<donation_id>\d+)/generate-pdf',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'manual_generate_pdf'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
			]
		);

		// Manual send receipt
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations/(?P<donation_id>\d+)/send-receipt',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'manual_send_receipt'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'email' => [
						'type'     => 'string',
						'required' => false,
					],
				],
			]
		);

		// Resend receipt
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/donations/(?P<donation_id>\d+)/resend-receipt',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'resend_receipt'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
			]
		);
	}

	/**
	 * Check permissions
	 *
	 * @return bool
	 */
	public static function check_permissions(): bool {
		// Administrator has full access
		if (\current_user_can('manage_options')) {
			return true;
		}

		// Check custom capability
		if (\current_user_can(\J7\WpReactPlugin\Utils\Capabilities::VIEW_DETAILS)) {
			return true;
		}

		// Fallback: check role-based permission
		$settings = \get_option('wp_donate_settings', []);
		$view_details_roles = $settings['view_details_roles'] ?? [];

		if (empty($view_details_roles)) {
			return false;
		}

		$user = \wp_get_current_user();
		if (!$user || !$user->ID) {
			return false;
		}

		foreach ($view_details_roles as $role) {
			if (\in_array($role, $user->roles, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check export permissions (only administrator)
	 *
	 * @return bool
	 */
	public static function check_export_permissions(): bool {
		return \current_user_can('manage_options');
	}

	/**
	 * Get donations list
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_donations(\WP_REST_Request $request): \WP_REST_Response {
		$page      = (int) ($request->get_param('page') ?? 1);
		$per_page  = (int) ($request->get_param('per_page') ?? 20);
		$offset    = ($page - 1) * $per_page;

		// Build query args
		$args = [
			'date_from'          => $request->get_param('date_from'),
			'date_to'            => $request->get_param('date_to'),
			'amount_min'         => $request->get_param('amount_min'),
			'amount_max'         => $request->get_param('amount_max'),
			'status'             => $request->get_param('status'),
			'donor_name'         => $request->get_param('donor_name'),
			'donor_email'        => $request->get_param('donor_email'),
			'interaction_method' => $request->get_param('interaction_method'),
			'gender'             => $request->get_param('gender'),
			'birthday_from'      => $request->get_param('birthday_from'),
			'birthday_to'        => $request->get_param('birthday_to'),
			'occupation'         => $request->get_param('occupation'),
			'marital_status'     => $request->get_param('marital_status'),
			'receipt_delivery'   => $request->get_param('receipt_delivery'),
			'upload_tax_bureau'  => $request->get_param('upload_tax_bureau'),
			'limit'              => $per_page,
			'offset'             => $offset,
			'orderby'            => 'donation_date',
			'order'              => 'DESC',
		];

		// Get donations
		$donations = Donation::query($args);
		$total     = Donation::count($args);

		// Enrich with payment and receipt data
		$enriched_donations = [];
		foreach ($donations as $donation) {
			$enriched = self::enrich_donation_data($donation);
			$enriched_donations[] = $enriched;
		}

		return new \WP_REST_Response(
			[
				'data'       => $enriched_donations,
				'total'      => $total,
				'page'       => $page,
				'per_page'   => $per_page,
				'total_pages' => \ceil($total / $per_page),
			],
			200
		);
	}

	/**
	 * Enrich donation data with payment and receipt info
	 *
	 * @param object $donation Donation object.
	 * @return array<string, mixed> Enriched donation data.
	 */
	private static function enrich_donation_data(object $donation): array {
		global $wpdb;

		// Get payment info
		$payments_table = $wpdb->prefix . 'donation_payments';
		$payment = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$payments_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation->id
			)
		);

		// Get receipt info
		$receipts_table = $wpdb->prefix . 'donation_receipts';
		$receipt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation->id
			)
		);

		$enriched = [
			'id'                 => $donation->id,
			'donation_no'        => $donation->donation_no,
			'donor_name'         => $donation->donor_name,
			'donor_email'        => $donation->donor_email,
			'amount'             => $donation->amount,
			'donation_date'      => $donation->donation_date,
			'status'             => $donation->status,
			'tax_id'             => $donation->tax_id,
			'interaction_method' => $donation->interaction_method ?? null,
			'need_receipt'       => $donation->need_receipt ?? null,
			'anonymous_credit'   => $donation->anonymous_credit ?? null,
			'mobile_phone'       => $donation->mobile_phone ?? null,
			'upload_tax_bureau'  => $donation->upload_tax_bureau ?? null,
			'join_member'        => $donation->join_member ?? null,
			'id_number'          => $donation->id_number ?? null,
			'personal_id'        => $donation->personal_id ?? null,
			'company_id'         => $donation->company_id ?? null,
			'identity_type'      => $donation->identity_type ?? null,
			'receipt_delivery'   => $donation->receipt_delivery ?? null,
			'gender'             => $donation->gender ?? null,
			'birthday'           => $donation->birthday ?? null,
			'contact_address'    => $donation->contact_address ?? null,
			'occupation'         => $donation->occupation ?? null,
			'marital_status'     => $donation->marital_status ?? null,
			'identity'           => $donation->identity ?? null,
			'is_recurring'       => !empty($donation->is_recurring) ? true : false,
			'subscription_id'    => $donation->subscription_id ?? null,
			'subscription'       => null,
			'payment'            => null,
			'receipt'            => null,
		];

		if ($payment) {
			$enriched['payment'] = [
				'trade_no'      => $payment->trade_no,
				'payment_type'  => $payment->payment_type,
				'status'        => $payment->status,
				'failure_reason' => $payment->failure_reason,
			];
		}

		if ($receipt) {
			$enriched['receipt'] = [
				'receipt_no' => $receipt->receipt_no,
				'status'     => $receipt->status,
				'sent_at'    => $receipt->sent_at,
				'pdf_url'    => $receipt->pdf_url,
			];
		}

		if (!empty($donation->subscription_id)) {
			$sub = Subscription::get((int) $donation->subscription_id);
			if ($sub) {
				$enriched['subscription'] = [
					'id'              => (int) $sub->id,
					'subscription_no' => $sub->subscription_no,
					'period_no'       => $sub->period_no,
					'status'          => $sub->status,
					'executed_times'  => (int) $sub->executed_times,
					'period_times'    => (int) $sub->period_times,
					'amount'          => (int) $sub->amount,
				];
			}
		}

		return $enriched;
	}

	/**
	 * Get distinct filter option values from donations table
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_filter_options(): \WP_REST_Response {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$columns = ['interaction_method', 'gender', 'occupation', 'marital_status', 'receipt_delivery', 'upload_tax_bureau'];
		$options = [];

		foreach ($columns as $col) {
			$values = $wpdb->get_col(
				"SELECT DISTINCT {$col} FROM {$table} WHERE {$col} IS NOT NULL AND {$col} != '' ORDER BY {$col} ASC"
			);
			$options[$col] = $values ?: [];
		}

		// Split interaction_method comma-separated values into individual options
		if (!empty($options['interaction_method'])) {
			$split = [];
			foreach ($options['interaction_method'] as $raw) {
				$parts = \array_map('trim', \explode(',', $raw));
				foreach ($parts as $part) {
					if (!empty($part) && !\in_array($part, $split, true)) {
						$split[] = $part;
					}
				}
			}
			\sort($split);
			$options['interaction_method'] = $split;
		}

		return new \WP_REST_Response(['data' => $options], 200);
	}

	/**
	 * Export CSV
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function export_csv(\WP_REST_Request $request) {
		$columns = $request->get_param('columns') ?? [];
		$filters = $request->get_param('filters') ?? [];

		if (empty($columns)) {
			return new \WP_Error('no_columns', \esc_html__('請選擇要匯出的欄位', 'wp_donate'), ['status' => 400]);
		}

		// Build query args from filters
		$args = [
			'date_from'          => $filters['date_from'] ?? '',
			'date_to'            => $filters['date_to'] ?? '',
			'amount_min'         => $filters['amount_min'] ?? 0,
			'amount_max'         => $filters['amount_max'] ?? 0,
			'status'             => $filters['status'] ?? '',
			'donor_name'         => $filters['donor_name'] ?? '',
			'donor_email'        => $filters['donor_email'] ?? '',
			'interaction_method' => $filters['interaction_method'] ?? '',
			'gender'             => $filters['gender'] ?? '',
			'birthday_from'      => $filters['birthday_from'] ?? '',
			'birthday_to'        => $filters['birthday_to'] ?? '',
			'occupation'         => $filters['occupation'] ?? '',
			'marital_status'     => $filters['marital_status'] ?? '',
			'receipt_delivery'   => $filters['receipt_delivery'] ?? '',
			'upload_tax_bureau'  => $filters['upload_tax_bureau'] ?? '',
			'limit'              => 10000, // Large limit for export
			'offset'             => 0,
		];

		// Get all donations
		$donations = Donation::query($args);

		// Generate CSV
		$csv_data = self::generate_csv($donations, $columns);

		// Log export
		$user = \wp_get_current_user();
		self::log_export($user->user_login ?? 'unknown');

		// Return CSV data
		return new \WP_REST_Response(
			[
				'csv_data' => $csv_data,
				'filename' => 'donations_' . \date('Ymd_His') . '.csv',
			],
			200
		);
	}

	/**
	 * Generate CSV data
	 *
	 * @param array<object>      $donations Donations array.
	 * @param array<string>      $columns Column names.
	 * @return string CSV data.
	 */
	private static function generate_csv(array $donations, array $columns): string {
		// BOM for UTF-8
		$csv = "\xEF\xBB\xBF";

		// Column headers mapping
		$headers_map = [
			'donation_no'        => '捐款編號',
			'donor_name'         => '捐款人姓名',
			'donor_email'        => 'Email',
			'amount'             => '捐款金額',
			'donation_date'      => '捐款日期',
			'status'             => '付款狀態',
			'trade_no'           => '藍新交易序號',
			'payment_type'       => '付款方式',
			'receipt_sent'       => '收據已寄送',
			'receipt_no'         => '收據編號',
			'tax_id'             => '收據抬頭',
			'personal_id'        => '身分證字號',
			'company_id'         => '統一編號',
			'identity_type'      => '身分類型',
			'receipt_delivery'   => '收據寄發',
			'interaction_method' => '互動方式',
			'need_receipt'       => '是否需要捐款收據',
			'anonymous_credit'   => '徵信匿名',
			'mobile_phone'       => '行動電話',
			'upload_tax_bureau'  => '是否上傳國稅局',
			'join_member'        => '是否加入會員',
			'gender'             => '性別',
			'birthday'           => '生日',
			'contact_address'    => '聯絡地址',
			'occupation'         => '職業',
			'marital_status'     => '婚姻狀態',
			'identity'           => '身分',
		];

		// Write headers
		$headers = [];
		foreach ($columns as $column) {
			$headers[] = $headers_map[$column] ?? $column;
		}
		$csv .= \implode(',', \array_map([__CLASS__, 'escape_csv'], $headers)) . "\n";

		// Write data rows
		foreach ($donations as $donation) {
			$row = [];
			$enriched = self::enrich_donation_data($donation);

			foreach ($columns as $column) {
				$value = '';
				switch ($column) {
					case 'donation_no':
						$value = $enriched['donation_no'];
						break;
					case 'donor_name':
						$value = $enriched['donor_name'];
						break;
					case 'donor_email':
						$value = $enriched['donor_email'];
						break;
					case 'amount':
						$value = $enriched['amount'];
						break;
					case 'donation_date':
						$value = $enriched['donation_date'];
						break;
					case 'status':
						$status_map = [
							'pending'  => '待付款',
							'paid'     => '成功',
							'failed'   => '失敗',
							'refunded' => '已退款',
							'cancelled' => '已取消',
						];
						$value = $status_map[$enriched['status']] ?? $enriched['status'];
						break;
					case 'trade_no':
						$value = $enriched['payment']['trade_no'] ?? '';
						break;
					case 'payment_type':
						$value = $enriched['payment']['payment_type'] ?? '';
						break;
					case 'receipt_sent':
						$value = !empty($enriched['receipt']['sent_at']) ? '✔' : '✖';
						break;
					case 'receipt_no':
						$value = $enriched['receipt']['receipt_no'] ?? '';
						break;
					case 'tax_id':
						$value = $enriched['tax_id'] ?? '';
						break;
					case 'personal_id':
						$value = $enriched['personal_id'] ?? '';
						break;
					case 'company_id':
						$value = $enriched['company_id'] ?? '';
						break;
					case 'identity_type':
						$value = $enriched['identity_type'] ?? '';
						break;
					case 'receipt_delivery':
						$value = $enriched['receipt_delivery'] ?? '';
						break;
					case 'interaction_method':
						$value = $enriched['interaction_method'] ?? '';
						break;
					case 'need_receipt':
						$value = $enriched['need_receipt'] ?? '';
						break;
					case 'anonymous_credit':
						$value = $enriched['anonymous_credit'] ?? '';
						break;
					case 'mobile_phone':
						$value = $enriched['mobile_phone'] ?? '';
						break;
					case 'upload_tax_bureau':
						$value = $enriched['upload_tax_bureau'] ?? '';
						break;
					case 'join_member':
						$value = $enriched['join_member'] ?? '';
						break;
					case 'gender':
						$value = $enriched['gender'] ?? '';
						break;
					case 'birthday':
						$value = $enriched['birthday'] ?? '';
						break;
					case 'contact_address':
						$value = $enriched['contact_address'] ?? '';
						break;
					case 'occupation':
						$value = $enriched['occupation'] ?? '';
						break;
					case 'marital_status':
						$value = $enriched['marital_status'] ?? '';
						break;
					case 'identity':
						$value = $enriched['identity'] ?? '';
						break;
				}
				$row[] = $value;
			}
			$csv .= \implode(',', \array_map([__CLASS__, 'escape_csv'], $row)) . "\n";
		}

		return $csv;
	}

	/**
	 * Escape CSV value
	 *
	 * @param mixed $value Value to escape.
	 * @return string Escaped value.
	 */
	private static function escape_csv($value): string {
		$value = (string) $value;
		// If value contains comma, quote, or newline, wrap in quotes and escape quotes
		if (\strpos($value, ',') !== false || \strpos($value, '"') !== false || \strpos($value, "\n") !== false) {
			$value = '"' . \str_replace('"', '""', $value) . '"';
		}
		return $value;
	}

	/**
	 * Log CSV export
	 *
	 * @param string $username Username.
	 * @return void
	 */
	private static function log_export(string $username): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donation_export_logs';

		$wpdb->insert(
			$table,
			[
				'user_name'   => $username,
				'exported_at' => \current_time('mysql'),
			],
			['%s', '%s']
		);
	}

	/**
	 * Batch send emails
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function batch_send_emails(\WP_REST_Request $request): \WP_REST_Response {
		$donation_ids = $request->get_param('donation_ids') ?? [];
		$subject      = $request->get_param('subject') ?? '';
		$message      = $request->get_param('message') ?? '';

		if (empty($donation_ids) || !\is_array($donation_ids)) {
			return new \WP_REST_Response(
				['success' => false, 'message' => \esc_html__('請選擇要寄送的捐款記錄', 'wp_donate')],
				400
			);
		}

		if (empty($subject) || empty($message)) {
			return new \WP_REST_Response(
				['success' => false, 'message' => \esc_html__('請填寫郵件主旨和內容', 'wp_donate')],
				400
			);
		}

		$results = [
			'success' => 0,
			'failed'  => 0,
			'errors'  => [],
		];

		foreach ($donation_ids as $donation_id) {
			$donation = Donation::get((int) $donation_id);

			if (!$donation) {
				$results['failed']++;
				$results['errors'][] = \sprintf(\esc_html__('捐款記錄 #%d 不存在', 'wp_donate'), $donation_id);
				continue;
			}

			// Enrich donation data to get payment info
			$enriched = self::enrich_donation_data($donation);

			// Send email
			$to      = $donation->donor_email;
			$headers = [
				'Content-Type: text/html; charset=UTF-8',
				'From: ' . \get_bloginfo('name') . ' <' . \get_option('admin_email') . '>',
			];

			// Replace placeholders in message
			$processed_message = \str_replace(
				[
					'{donor_name}',
					'{donation_no}',
					'{amount}',
					'{donation_date}',
					'{donor_email}',
					'{receipt_title}',
					'{personal_id}',
					'{company_id}',
					'{payment_type}',
				],
				[
					$donation->donor_name,
					$donation->donation_no,
					\number_format((float) $donation->amount),
					$donation->donation_date,
					$donation->donor_email,
					$donation->tax_id ?? '',
					$donation->personal_id ?? '',
					$donation->company_id ?? '',
					$enriched['payment']['payment_type'] ?? '',
				],
				$message
			);

			// Convert newlines to <br> for HTML email
			$processed_message = \nl2br($processed_message);

			$sent = \wp_mail($to, $subject, $processed_message, $headers);

			if ($sent) {
				$results['success']++;
			} else {
				$results['failed']++;
				$results['errors'][] = \sprintf(\esc_html__('寄送失敗：%s', 'wp_donate'), $to);
			}
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'results' => $results,
			],
			200
		);
	}

	/**
	 * Manual generate PDF
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function manual_generate_pdf(\WP_REST_Request $request) {
		$donation_id = (int) $request->get_param('donation_id');

		$donation = Donation::get($donation_id);

		if (!$donation) {
			return new \WP_Error('not_found', \esc_html__('捐款記錄不存在', 'wp_donate'), ['status' => 404]);
		}

		// Generate PDF
		$result = \J7\WpReactPlugin\PDF\PDFGenerator::generate_receipt($donation_id);

		if ($result === false) {
			return new \WP_Error('generation_failed', \esc_html__('PDF 生成失敗', 'wp_donate'), ['status' => 500]);
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'message' => \esc_html__('PDF 已生成', 'wp_donate'),
				'data'    => $result,
			],
			200
		);
	}

	/**
	 * Manual send receipt
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function manual_send_receipt(\WP_REST_Request $request) {
		$donation_id = (int) $request->get_param('donation_id');
		$email       = $request->get_param('email');

		$donation = Donation::get($donation_id);

		if (!$donation) {
			return new \WP_Error('not_found', \esc_html__('捐款記錄不存在', 'wp_donate'), ['status' => 404]);
		}

		// Get receipt
		global $wpdb;
		$receipts_table = $wpdb->prefix . 'donation_receipts';
		$receipt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation_id
			)
		);

		if (!$receipt || empty($receipt->pdf_url)) {
			return new \WP_Error('no_receipt', \esc_html__('尚未生成收據', 'wp_donate'), ['status' => 404]);
		}

		// Use provided email or donation email
		$recipient_email = $email ?: $donation->donor_email;

		if (!\is_email($recipient_email)) {
			return new \WP_Error('invalid_email', \esc_html__('無效的 Email 地址', 'wp_donate'), ['status' => 400]);
		}

		// Get PDF path
		$pdf_path = \str_replace(\wp_upload_dir()['baseurl'], \wp_upload_dir()['basedir'], $receipt->pdf_url);

		// Send email
		$result = \J7\WpReactPlugin\Email\EmailSender::send_receipt_email($donation_id, (int) $receipt->id, $pdf_path);

		if (!$result) {
			return new \WP_Error('send_failed', \esc_html__('郵件發送失敗', 'wp_donate'), ['status' => 500]);
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'message' => \esc_html__('收據已發送', 'wp_donate'),
			],
			200
		);
	}

	/**
	 * Resend receipt
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function resend_receipt(\WP_REST_Request $request) {
		$donation_id = (int) $request->get_param('donation_id');

		$donation = Donation::get($donation_id);

		if (!$donation) {
			return new \WP_Error('not_found', \esc_html__('捐款記錄不存在', 'wp_donate'), ['status' => 404]);
		}

		// Get receipt
		global $wpdb;
		$receipts_table = $wpdb->prefix . 'donation_receipts';
		$receipt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation_id
			)
		);

		if (!$receipt || empty($receipt->pdf_url)) {
			return new \WP_Error('no_receipt', \esc_html__('尚未生成收據', 'wp_donate'), ['status' => 404]);
		}

		// Get PDF path
		$pdf_path = \str_replace(\wp_upload_dir()['baseurl'], \wp_upload_dir()['basedir'], $receipt->pdf_url);

		// Send email
		$result = \J7\WpReactPlugin\Email\EmailSender::send_receipt_email($donation_id, (int) $receipt->id, $pdf_path);

		if (!$result) {
			return new \WP_Error('send_failed', \esc_html__('郵件發送失敗', 'wp_donate'), ['status' => 500]);
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'message' => \esc_html__('收據已重新發送', 'wp_donate'),
			],
			200
		);
	}

	/**
	 * Render details page
	 *
	 * @return void
	 */
	public static function render_details_page(): void {
		// Check user capabilities
		if (!self::check_permissions()) {
			\wp_die(\esc_html__('您沒有權限查看此頁面。', 'wp_donate'));
		}
		?>
		<div class="wrap">
			<h1><?php echo \esc_html(\get_admin_page_title()); ?></h1>
			<div id="my_app" data-wp-donate-page="details"></div>
		</div>
		<?php
	}
}
