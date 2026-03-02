<?php
/**
 * NewebPay Period API (藍新金流定期定額) Integration
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Payment;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;
use J7\WpReactPlugin\Models\Payment as PaymentModel;
use J7\WpReactPlugin\Models\Subscription;
use J7\WpReactPlugin\FrontEnd\ThankYouPage;

if (class_exists('J7\WpReactPlugin\Payment\NewebPayPeriodAPI')) {
	return;
}

/**
 * Class NewebPayPeriodAPI
 *
 * Handles NewebPay Period (定期定額) API — separate from the MPG one-time payment flow.
 * Endpoint: /MPG/period
 * Form fields: MerchantID_ / PostData_ (note trailing underscores, no TradeSha)
 */
final class NewebPayPeriodAPI {
	use \J7\WpUtils\Traits\SingletonTrait;

	const PERIOD_URL_TEST       = 'https://ccore.newebpay.com/MPG/period';
	const PERIOD_URL_PRODUCTION = 'https://core.newebpay.com/MPG/period';

	const ALTER_STATUS_URL_TEST       = 'https://ccore.newebpay.com/MPG/period/AlterStatus';
	const ALTER_STATUS_URL_PRODUCTION = 'https://core.newebpay.com/MPG/period/AlterStatus';

	const ALTER_AMT_URL_TEST       = 'https://ccore.newebpay.com/MPG/period/AlterAmt';
	const ALTER_AMT_URL_PRODUCTION = 'https://core.newebpay.com/MPG/period/AlterAmt';

	public function __construct() {
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	public static function register_rest_routes(): void {
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/newebpay/period-notify',
			[
				'methods'             => ['POST', 'GET'],
				'callback'            => [__CLASS__, 'handle_period_notify'],
				'permission_callback' => '__return_true',
			]
		);

		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/newebpay/period-return',
			[
				'methods'             => ['POST', 'GET'],
				'callback'            => [__CLASS__, 'handle_period_return'],
				'permission_callback' => '__return_true',
			]
		);
	}

	// ------------------------------------------------------------------
	// URL helpers
	// ------------------------------------------------------------------

	public static function get_period_url(): string {
		$settings = NewebPayAPI::get_settings();
		return ($settings['environment'] ?? 'test') === 'production'
			? self::PERIOD_URL_PRODUCTION
			: self::PERIOD_URL_TEST;
	}

	private static function get_alter_status_url(): string {
		$settings = NewebPayAPI::get_settings();
		return ($settings['environment'] ?? 'test') === 'production'
			? self::ALTER_STATUS_URL_PRODUCTION
			: self::ALTER_STATUS_URL_TEST;
	}

	// ------------------------------------------------------------------
	// Create period (build form data for frontend redirect)
	// ------------------------------------------------------------------

	/**
	 * Prepare a Period payment request.
	 *
	 * @param array<string, mixed> $data Keys: mer_order_no, amount, prod_desc, payer_email, period_type, period_point, period_start_type, period_times, return_url, notify_url, client_back_url
	 * @return array{api_url: string, merchant_id_: string, post_data_: string}|false
	 */
	public static function create_period(array $data) {
		$settings = NewebPayAPI::get_settings();

		if (empty($settings['merchant_id']) || empty($settings['hash_key']) || empty($settings['hash_iv'])) {
			\error_log('WP Donate Period: Missing merchant credentials');
			return false;
		}

		$merchant_id = \trim($settings['merchant_id']);

		$mer_order_no = \trim($data['mer_order_no'] ?? '');
		$mer_order_no = \str_replace('-', '_', $mer_order_no);
		if (\strlen($mer_order_no) > 20) {
			$mer_order_no = \substr($mer_order_no, 0, 20);
		}
		$mer_order_no = \preg_replace('/[^A-Za-z0-9_]/', '', $mer_order_no);
		if (empty($mer_order_no)) {
			\error_log('WP Donate Period: MerOrderNo is empty');
			return false;
		}

		$amount = (int) ($data['amount'] ?? 0);
		if ($amount <= 0) {
			\error_log('WP Donate Period: PeriodAmt must be > 0');
			return false;
		}

		$period_settings = \get_option('wp_donate_settings', []);

		// PeriodTimes: 藍新 API 要求必須為 1-999 的數字；0 表示無限期，改送 999
		$period_times_raw = (int) ($data['period_times'] ?? ($period_settings['period_times'] ?? 0));
		$period_times     = ($period_times_raw <= 0) ? 999 : \min(999, $period_times_raw);

		$post_data = [
			'RespondType'     => 'JSON',
			'TimeStamp'       => \time(),
			'Version'         => '1.0',
			'MerOrderNo'      => $mer_order_no,
			'ProdDesc'        => \mb_substr($data['prod_desc'] ?? '定期定額捐款', 0, 50),
			'PeriodAmt'       => $amount,
			'PeriodType'      => $data['period_type'] ?? ($period_settings['period_type'] ?? 'M'),
			'PeriodPoint'     => $data['period_point'] ?? ($period_settings['period_point'] ?? '01'),
			'PeriodStartType' => (int) ($data['period_start_type'] ?? ($period_settings['period_start_type'] ?? 2)),
			'PeriodTimes'     => $period_times,
			'PayerEmail'      => $data['payer_email'] ?? '',
			'EmailModify'     => 0,
			'PaymentInfo'     => 'N',
			'OrderInfo'       => 'N',
			'NotifyURL'       => $data['notify_url'] ?? \rest_url(Plugin::$kebab . '/v1/newebpay/period-notify'),
			'ReturnURL'       => $data['return_url'] ?? \rest_url(Plugin::$kebab . '/v1/newebpay/period-return'),
		];

		if (!empty($data['client_back_url'])) {
			$post_data['BackURL'] = $data['client_back_url'];
		}

		\error_log('WP Donate Period: PostData before encryption: ' . \wp_json_encode($post_data, JSON_UNESCAPED_UNICODE));

		$encrypted = self::encrypt_post_data($post_data, $settings['hash_key'], $settings['hash_iv']);
		if (empty($encrypted)) {
			\error_log('WP Donate Period: Encryption failed');
			return false;
		}

		return [
			'api_url'       => self::get_period_url(),
			'merchant_id_'  => $merchant_id,
			'post_data_'    => $encrypted,
			'is_period'     => true,
		];
	}

	// ------------------------------------------------------------------
	// Period Notify callback (server-to-server)
	// ------------------------------------------------------------------

	public static function handle_period_notify(\WP_REST_Request $request): \WP_REST_Response {
		\error_log('WP Donate Period: Notify received');

		$decrypted = self::extract_period_data($request);
		if ($decrypted === false) {
			return new \WP_REST_Response(['Status' => 'ERROR'], 400);
		}

		\error_log('WP Donate Period: Notify decrypted: ' . \wp_json_encode($decrypted, JSON_UNESCAPED_UNICODE));

		self::process_period_result($decrypted, 'notify');

		return new \WP_REST_Response(['Status' => 'SUCCESS'], 200);
	}

	// ------------------------------------------------------------------
	// Period Return (user browser redirect)
	// ------------------------------------------------------------------

	public static function handle_period_return(\WP_REST_Request $request): \WP_REST_Response {
		\error_log('WP Donate Period: Return received');

		$settings = \get_option('wp_donate_settings', []);

		$decrypted = self::extract_period_data($request);
		if ($decrypted === false) {
			$redirect_url = $settings['failure_page_url'] ?? \home_url('/donate/failed/');
			$redirect_url = \add_query_arg(['error' => 'period_decrypt_failed'], $redirect_url);
			self::do_redirect($redirect_url);
		}

		\error_log('WP Donate Period: Return decrypted: ' . \wp_json_encode($decrypted, JSON_UNESCAPED_UNICODE));

		$result = self::process_period_result($decrypted, 'return');

		$status = $decrypted['Status'] ?? '';
		if ($status === 'SUCCESS') {
			$redirect_url = $settings['success_page_url'] ?? \home_url('/donate/thank-you/');
			if ($result && isset($result['donation'])) {
				$d = $result['donation'];
				$redirect_url = \add_query_arg([
					'donation_no' => $d->donation_no,
					'donor_name'  => \urlencode($d->donor_name),
					'email'       => \urlencode($d->donor_email),
					'amount'      => $d->amount,
					'status'      => 'success',
					'recurring'   => '1',
				], $redirect_url);
			}
			self::do_redirect($redirect_url);
		}

		$redirect_url = $settings['failure_page_url'] ?? \home_url('/donate/failed/');
		$redirect_url = \add_query_arg([
			'status'  => 'failed',
			'error'   => \urlencode($decrypted['Message'] ?? ''),
		], $redirect_url);
		self::do_redirect($redirect_url);

		return new \WP_REST_Response(['error' => 'Redirect failed'], 500);
	}

	/**
	 * 執行 HTTP 302 導向（REST API 回傳 HTML 會被序列化，改用直接 redirect）
	 */
	private static function do_redirect(string $url): void {
		$safe_url = \esc_url_raw($url);
		if ($safe_url) {
			\wp_safe_redirect($safe_url, 302);
			exit;
		}
		\error_log('WP Donate Period: Invalid redirect URL: ' . $url);
	}

	// ------------------------------------------------------------------
	// Alter status (suspend / terminate / restart)
	// ------------------------------------------------------------------

	/**
	 * @param string $mer_order_no
	 * @param string $period_no
	 * @param string $alter_type suspend | terminate | restart
	 * @return array{success: true, data: array}|array{success: false, error: string, status_code?: int}
	 */
	public static function alter_status(string $mer_order_no, string $period_no, string $alter_type) {
		$settings = NewebPayAPI::get_settings();
		if (empty($settings['merchant_id']) || empty($settings['hash_key']) || empty($settings['hash_iv'])) {
			return ['success' => false, 'error' => 'Missing merchant credentials'];
		}

		$post_data = [
			'RespondType' => 'JSON',
			'Version'     => '1.0',
			'MerOrderNo'  => $mer_order_no,
			'PeriodNo'    => $period_no,
			'AlterType'   => $alter_type,
			'TimeStamp'   => \time(),
		];

		$encrypted = self::encrypt_post_data($post_data, $settings['hash_key'], $settings['hash_iv']);
		if (empty($encrypted)) {
			return ['success' => false, 'error' => 'Encryption failed'];
		}

		$url     = self::get_alter_status_url();
		$payload = [
			'MerchantID_' => \trim($settings['merchant_id']),
			'PostData_'   => $encrypted,
		];

		\error_log('WP Donate Period: AlterStatus request - mer_order_no=' . $mer_order_no . ', period_no=' . $period_no . ', alter_type=' . $alter_type . ', url=' . $url);

		$response = \wp_remote_post($url, [
			'body'    => $payload,
			'timeout' => 30,
		]);

		if (\is_wp_error($response)) {
			$msg = $response->get_error_message();
			\error_log('WP Donate Period: AlterStatus request failed: ' . $msg);
			return ['success' => false, 'error' => $msg];
		}

		$body        = \wp_remote_retrieve_body($response);
		$status_code = (int) \wp_remote_retrieve_response_code($response);
		$json        = \json_decode($body, true);

		\error_log('WP Donate Period: AlterStatus response status=' . $status_code . ', body=' . \substr($body, 0, 500));

		if ($status_code === 403) {
			$err = '藍新 API 回傳 403 權限不足。請至藍新後台啟用「定期定額API」或確認 IP 白名單。';
			\error_log('WP Donate Period: AlterStatus 403 - ' . $err);
			return ['success' => false, 'error' => $err, 'status_code' => 403];
		}

		if (!isset($json['period'])) {
			\error_log('WP Donate Period: AlterStatus response missing period key. Full body: ' . $body);
			$err = '藍新回傳格式異常';
			if ($status_code >= 400) {
				$err .= ' (HTTP ' . $status_code . ')';
			}
			return ['success' => false, 'error' => $err, 'status_code' => $status_code];
		}

		$decrypted = self::decrypt_period_data($json['period'], $settings['hash_key'], $settings['hash_iv']);
		if ($decrypted === false) {
			return ['success' => false, 'error' => 'Decryption failed', 'status_code' => $status_code];
		}

		\error_log('WP Donate Period: AlterStatus response: ' . \wp_json_encode($decrypted, JSON_UNESCAPED_UNICODE));
		return ['success' => true, 'data' => $decrypted];
	}

	// ------------------------------------------------------------------
	// Internal: process period callback / return data
	// ------------------------------------------------------------------

	/**
	 * @param array<string, mixed> $data  Decrypted period data from NewebPay
	 * @param string               $source 'notify' | 'return'
	 * @return array{donation: object, payment_id: int}|false
	 */
	private static function process_period_result(array $data, string $source) {
		// 藍新回傳可能用 MerchantOrderNo 或 MerOrderNo
		$mer_order_no = $data['MerchantOrderNo'] ?? $data['MerOrderNo'] ?? '';
		$status       = $data['Status'] ?? '';
		$period_no    = $data['PeriodNo'] ?? '';
		$trade_no     = $data['TradeNo'] ?? '';
		$amount       = (int) ($data['Amt'] ?? $data['PeriodAmt'] ?? 0);
		// 藍新回傳可能用 AuthTime (YYYYMMDDHHmmss) 或 PayTime
		$pay_time     = $data['PayTime'] ?? $data['AuthTime'] ?? '';
		$auth_times   = (int) ($data['AuthTimes'] ?? 0);

		if (empty($mer_order_no)) {
			\error_log('WP Donate Period: Missing MerOrderNo');
			return false;
		}

		$subscription = Subscription::get_by_mer_order_no($mer_order_no);
		if (!$subscription) {
			\error_log('WP Donate Period: Subscription not found for MerOrderNo: ' . $mer_order_no);
			return false;
		}

		if ($status !== 'SUCCESS') {
			$error_msg = ($data['Code'] ?? '') . ' ' . ($data['Message'] ?? '');
			\error_log('WP Donate Period: Payment failed for subscription ' . $subscription->id . ': ' . $error_msg);

			if (empty($subscription->period_no)) {
				Subscription::update((int) $subscription->id, ['status' => Subscription::STATUS_TERMINATED]);
				if ($subscription->first_donation_id) {
					Donation::update((int) $subscription->first_donation_id, ['status' => Donation::STATUS_FAILED]);
				}
			}
			return false;
		}

		// 解析付款時間：AuthTime 格式為 YYYYMMDDHHmmss
		$paid_at = \current_time('mysql');
		if (!empty($pay_time)) {
			if (\strlen($pay_time) === 14 && \ctype_digit($pay_time)) {
				$paid_at = \sprintf('%s-%s-%s %s:%s:%s', \substr($pay_time, 0, 4), \substr($pay_time, 4, 2), \substr($pay_time, 6, 2), \substr($pay_time, 8, 2), \substr($pay_time, 10, 2), \substr($pay_time, 12, 2));
			} else {
				$ts = \strtotime($pay_time);
				$paid_at = $ts ? \date('Y-m-d H:i:s', $ts) : $paid_at;
			}
		}

		$is_first_callback = empty($subscription->period_no);

		if ($is_first_callback) {
			// --- First successful authorization ---
			Subscription::update((int) $subscription->id, [
				'period_no'       => $period_no,
				'status'          => Subscription::STATUS_ACTIVE,
				'executed_times'  => 1,
				'raw_create_response' => $data,
			]);

			$donation_id = (int) $subscription->first_donation_id;
			if ($donation_id) {
				Donation::update($donation_id, [
					'status'        => Donation::STATUS_PAID,
					'donation_date' => $paid_at,
				]);
			}

			$donation = $donation_id ? Donation::get($donation_id) : null;

			$payment_id = PaymentModel::update_or_create([
				'donation_id'      => $donation_id,
				'provider'         => 'newebpay_period',
				'merchant_order_no' => $mer_order_no,
				'trade_no'         => $trade_no ?: null,
				'payment_type'     => 'CREDIT',
				'amount'           => $amount ?: (int) $subscription->amount,
				'currency'         => 'TWD',
				'status'           => PaymentModel::STATUS_PAID,
				'paid_at'          => $paid_at,
				'raw_request'      => $data,
			]);

			if ($donation) {
				\do_action('wp_donate_payment_success', $donation->id, $payment_id, $data);
				\error_log('WP Donate Period: First payment success, donation_id=' . $donation->id);
			}

			return $donation ? ['donation' => $donation, 'payment_id' => $payment_id] : false;

		} else {
			// --- Subsequent recurring payment ---
			Subscription::increment_executed_times($subscription->id);

			$new_donation_id = Donation::create([
				'form_id'         => (int) $subscription->form_id,
				'donor_name'      => $subscription->donor_name,
				'donor_email'     => $subscription->donor_email,
				'amount'          => $amount ?: (int) $subscription->amount,
				'status'          => Donation::STATUS_PAID,
				'donation_date'   => $paid_at,
				'subscription_id' => $subscription->id,
				'is_recurring'    => 1,
				'user_id'         => $subscription->user_id ? (int) $subscription->user_id : null,
			]);

			if (!$new_donation_id) {
				\error_log('WP Donate Period: Failed to create recurring donation for subscription ' . $subscription->id);
				return false;
			}

			$payment_id = PaymentModel::create([
				'donation_id'      => $new_donation_id,
				'provider'         => 'newebpay_period',
				'merchant_order_no' => $mer_order_no . '_' . $auth_times,
				'trade_no'         => $trade_no ?: null,
				'payment_type'     => 'CREDIT',
				'amount'           => $amount ?: (int) $subscription->amount,
				'currency'         => 'TWD',
				'status'           => PaymentModel::STATUS_PAID,
				'paid_at'          => $paid_at,
				'raw_request'      => $data,
			]);

			$donation = Donation::get($new_donation_id);
			if ($donation) {
				\do_action('wp_donate_payment_success', $donation->id, $payment_id, $data);
				\error_log('WP Donate Period: Recurring payment #' . $auth_times . ' success, donation_id=' . $new_donation_id);
			}

			// Check if subscription should expire
			$sub_fresh = Subscription::get($subscription->id);
			if ($sub_fresh && (int) $sub_fresh->period_times > 0 && (int) $sub_fresh->executed_times >= (int) $sub_fresh->period_times) {
				Subscription::update((int) $subscription->id, ['status' => Subscription::STATUS_EXPIRED]);
				\error_log('WP Donate Period: Subscription ' . $subscription->id . ' expired after ' . $sub_fresh->executed_times . ' payments');
			}

			return $donation ? ['donation' => $donation, 'payment_id' => $payment_id] : false;
		}
	}

	// ------------------------------------------------------------------
	// Crypto helpers — reuse NewebPayAPI AES, adapted for Period format
	// ------------------------------------------------------------------

	/**
	 * AES encrypt for Period API PostData
	 */
	private static function encrypt_post_data(array $data, string $hash_key, string $hash_iv): string {
		$query_string = \http_build_query($data);

		if (\strlen($hash_key) !== 32) {
			$hash_key = \strlen($hash_key) > 32 ? \substr($hash_key, 0, 32) : \str_pad($hash_key, 32, '0', STR_PAD_RIGHT);
		}
		if (\strlen($hash_iv) > 16) {
			$hash_iv = \substr($hash_iv, 0, 16);
		} elseif (\strlen($hash_iv) < 16) {
			$hash_iv = \str_pad($hash_iv, 16, '0', STR_PAD_RIGHT);
		}

		$encrypted = \openssl_encrypt($query_string, 'AES-256-CBC', $hash_key, OPENSSL_RAW_DATA, $hash_iv);
		if ($encrypted === false) {
			return '';
		}

		return \strtoupper(\bin2hex($encrypted));
	}

	/**
	 * AES decrypt Period callback data
	 *
	 * @return array<string, mixed>|false
	 */
	private static function decrypt_period_data(string $encrypted_hex, string $hash_key, string $hash_iv) {
		if (\strlen($hash_key) !== 32) {
			$hash_key = \strlen($hash_key) > 32 ? \substr($hash_key, 0, 32) : \str_pad($hash_key, 32, '0', STR_PAD_RIGHT);
		}
		if (\strlen($hash_iv) > 16) {
			$hash_iv = \substr($hash_iv, 0, 16);
		} elseif (\strlen($hash_iv) < 16) {
			$hash_iv = \str_pad($hash_iv, 16, '0', STR_PAD_RIGHT);
		}

		$binary = \hex2bin(\strtolower($encrypted_hex));
		if ($binary === false) {
			return false;
		}

		$decrypted = \openssl_decrypt($binary, 'AES-256-CBC', $hash_key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $hash_iv);
		if ($decrypted === false) {
			return false;
		}

		// Strip PKCS7 padding
		$pad_len = \ord(\substr($decrypted, -1));
		if ($pad_len >= 1 && $pad_len <= 32) {
			$decrypted = \substr($decrypted, 0, -$pad_len);
		}

		$trimmed = \trim($decrypted);
		if (\substr($trimmed, 0, 1) === '{') {
			$json = \json_decode($trimmed, true);
			if (\json_last_error() === JSON_ERROR_NONE && \is_array($json)) {
				if (isset($json['Result']) && \is_array($json['Result'])) {
					$result = $json['Result'];
					unset($json['Result']);
					$json = \array_merge($json, $result);
				}
				return $json;
			}
		}

		\parse_str($trimmed, $parsed);
		return $parsed ?: false;
	}

	/**
	 * Extract and decrypt period data from a REST request.
	 * 藍新 Period API：Notify 為 POST，Return 以 POST 表單重定向（可能為 GET）
	 *
	 * @return array<string, mixed>|false
	 */
	private static function extract_period_data(\WP_REST_Request $request) {
		$settings = NewebPayAPI::get_settings();

		// Period callbacks send encrypted data in field "period" or "Period"
		$period_encrypted = $request->get_param('period') ?: $request->get_param('Period') ?: '';

		if (empty($period_encrypted)) {
			$period_encrypted = $_POST['period'] ?? $_POST['Period'] ?? '';
		}
		if (empty($period_encrypted)) {
			$period_encrypted = $_GET['period'] ?? $_GET['Period'] ?? '';
		}

		$raw_input = '';
		if (empty($period_encrypted)) {
			$raw_input = \file_get_contents('php://input');
			\parse_str($raw_input, $post);
			$period_encrypted = $post['period'] ?? $post['Period'] ?? '';
		}
		if (empty($period_encrypted) && !empty($raw_input)) {
			$json_body = \json_decode($raw_input, true);
			if (\is_array($json_body)) {
				$period_encrypted = $json_body['period'] ?? $json_body['Period'] ?? '';
			}
		}
		// 若 body 為純 hex 字串（無 key=value 格式）
		if (empty($period_encrypted) && !empty($raw_input) && \ctype_xdigit(\trim($raw_input))) {
			$period_encrypted = \trim($raw_input);
		}

		if (empty($period_encrypted)) {
			\error_log('WP Donate Period: No period data in request');
			\error_log('WP Donate Period: REQUEST_METHOD=' . ($_SERVER['REQUEST_METHOD'] ?? ''));
			\error_log('WP Donate Period: GET keys=' . \implode(',', \array_keys($_GET)));
			\error_log('WP Donate Period: POST keys=' . \implode(',', \array_keys($_POST)));
			return false;
		}

		return self::decrypt_period_data($period_encrypted, $settings['hash_key'], $settings['hash_iv']);
	}

}
