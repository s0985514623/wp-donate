<?php
/**
 * NewebPay (藍新金流) API Integration
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Payment;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;
use J7\WpReactPlugin\Models\Payment as PaymentModel;
use J7\WpReactPlugin\Forms\FluentFormsHandler;

if (class_exists('J7\WpReactPlugin\Payment\NewebPayAPI')) {
	return;
}

/**
 * Class NewebPayAPI
 */
final class NewebPayAPI {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Test API URL
	 */
	const API_URL_TEST = 'https://ccore.newebpay.com/MPG/mpg_gateway';

	/**
	 * Production API URL
	 */
	const API_URL_PRODUCTION = 'https://core.newebpay.com/MPG/mpg_gateway';

	/**
	 * Constructor
	 */
	public function __construct() {
		// Register REST API endpoints for payment callbacks
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	/**
	 * Register REST API routes
	 *
	 * @return void
	 */
	public static function register_rest_routes(): void {
		// NotifyURL (Callback) - 伺服器端通知
		// 根據藍新金流技術手冊 NDNF-1.1.9，藍新會以 POST 方式發送通知到此 URL
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/newebpay/callback',
			[
				'methods'             => ['POST', 'GET'], // 支援 POST 和 GET（某些情況下可能使用 GET）
				'callback'            => [__CLASS__, 'handle_callback'],
				'permission_callback' => '__return_true', // 允許公開訪問（藍新伺服器需要訪問）
			]
		);

		// ReturnURL - 用戶重定向
		// 根據藍新金流技術手冊 NDNF-1.1.9，藍新會以 POST 方式重定向用戶到此 URL
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/newebpay/return',
			[
				'methods'             => ['POST', 'GET'], // 支援 POST 和 GET
				'callback'            => [__CLASS__, 'handle_return'],
				'permission_callback' => '__return_true', // 允許公開訪問（用戶需要訪問）
			]
		);
	}

	/**
	 * Get API settings
	 *
	 * @return array<string, string>
	 */
	public static function get_settings(): array {
		$settings = \get_option('wp_donate_settings', []);

		return [
			'merchant_id'     => $settings['newebpay_merchant_id'] ?? '',
			'hash_key'        => $settings['newebpay_hash_key'] ?? '',
			'hash_iv'         => $settings['newebpay_hash_iv'] ?? '',
			'environment'     => $settings['newebpay_environment'] ?? 'test',
			'return_url'      => $settings['newebpay_return_url'] ?? '',
			'notify_url'      => $settings['newebpay_notify_url'] ?? '',
		];
	}

	/**
	 * Get API URL based on environment
	 *
	 * @return string
	 */
	public static function get_api_url(): string {
		$settings = self::get_settings();
		$env      = $settings['environment'] ?? 'test';

		return $env === 'production' ? self::API_URL_PRODUCTION : self::API_URL_TEST;
	}

	/**
	 * Create payment request
	 * 
	 * ============================================
	 * 【步驟 1】準備藍新支付請求（後端）
	 * ============================================
	 * 此方法負責準備發送到藍新的支付請求數據：
	 * 1. 準備支付參數（MerchantID, Amount, OrderNo, Email 等）
	 * 2. 使用 AES-256-CBC 加密 TradeInfo（包含所有支付參數）
	 * 3. 計算 TradeSha（SHA256 簽名：HashKey=xxx&TradeInfo=xxx&HashIV=xxx）
	 * 4. 返回支付請求數據（包含 api_url, merchant_id, trade_info, trade_sha）
	 * 
	 * 注意：此方法只是準備數據，尚未實際發送到藍新
	 * 實際發送是在前端 JavaScript 中通過表單提交完成
	 * ============================================
	 *
	 * @param array<string, mixed> $order_data Order data.
	 * @return array<string, mixed>|false Payment request data or false on failure.
	 */
	public static function create_payment(array $order_data) {
		$settings = self::get_settings();

		if (empty($settings['merchant_id']) || empty($settings['hash_key']) || empty($settings['hash_iv'])) {
			\error_log('WP Donate: MPG03007 - Missing required settings. MerchantID: ' . ($settings['merchant_id'] ? 'exists' : 'missing') . ', HashKey: ' . ($settings['hash_key'] ? 'exists' : 'missing') . ', HashIV: ' . ($settings['hash_iv'] ? 'exists' : 'missing'));
			return false;
		}

		// 驗證 MerchantID 格式（測試環境通常是 MS 開頭，正式環境可能是其他格式）
		$merchant_id = \trim($settings['merchant_id']);
		if (empty($merchant_id)) {
			\error_log('WP Donate: MPG03007 - MerchantID is empty');
			return false;
		}

		\error_log('WP Donate: Using MerchantID: ' . $merchant_id . ' (length: ' . \strlen($merchant_id) . ')');

		// 準備 MerchantOrderNo（藍新要求：最多 20 字元，只能包含英數字、底線）
		// 注意：藍新明確要求「僅為英數字 + 底線格式」，不能使用連字號（-）
		$merchant_order_no = \trim($order_data['order_no'] ?? '');
		
		// 驗證 MerchantOrderNo 格式
		if (empty($merchant_order_no)) {
			\error_log('WP Donate: MPG03007 - MerchantOrderNo is empty');
			return false;
		}

		// 將連字號（-）替換為底線（_），以符合藍新要求
		$merchant_order_no = \str_replace('-', '_', $merchant_order_no);

		// 藍新要求：MerchantOrderNo 最多 20 字元
		if (\strlen($merchant_order_no) > 20) {
			\error_log('WP Donate: MPG03007 - MerchantOrderNo too long: ' . $merchant_order_no . ' (length: ' . \strlen($merchant_order_no) . ')');
			// 如果超過 20 字元，截斷到 20 字元
			$merchant_order_no = \substr($merchant_order_no, 0, 20);
			\error_log('WP Donate: MerchantOrderNo truncated to: ' . $merchant_order_no);
		}

		// 驗證 MerchantOrderNo 格式（只能包含英數字、底線）
		if (!\preg_match('/^[A-Za-z0-9_]+$/', $merchant_order_no)) {
			\error_log('WP Donate: MPG03007 - MerchantOrderNo contains invalid characters: ' . $merchant_order_no);
			// 移除無效字符（只保留英數字和底線）
			$merchant_order_no = \preg_replace('/[^A-Za-z0-9_]/', '', $merchant_order_no);
			\error_log('WP Donate: MerchantOrderNo sanitized to: ' . $merchant_order_no);
			
			if (empty($merchant_order_no)) {
				\error_log('WP Donate: MPG03007 - MerchantOrderNo is empty after sanitization');
				return false;
			}
		}

		\error_log('WP Donate: MerchantOrderNo validated: ' . $merchant_order_no . ' (length: ' . \strlen($merchant_order_no) . ')');

		// Prepare payment data (藍新要求的參數)
		$payment_data = [
			'MerchantID'      => $merchant_id, // 使用驗證過的 MerchantID
			'RespondType'     => 'JSON',
			'TimeStamp'       => time(),
			'Version'         => '2.0',
			'MerchantOrderNo' => $merchant_order_no, // 使用驗證過的 MerchantOrderNo
			'Amt'             => (int) ($order_data['amount'] ?? 0),
			'ItemDesc'        => $order_data['item_desc'] ?? '',
			'Email'           => $order_data['email'] ?? '',
			'ReturnURL'       => $settings['return_url'] ?: \rest_url(Plugin::$kebab . '/v1/newebpay/return'),
			'NotifyURL'       => $settings['notify_url'] ?: \rest_url(Plugin::$kebab . '/v1/newebpay/callback'),
			'ClientBackURL'   => $order_data['client_back_url'] ?? '',
		];

		// Add optional fields
		if (!empty($order_data['customer_name'])) {
			$payment_data['CustomerName'] = $order_data['customer_name'];
		}

		if (!empty($order_data['phone'])) {
			$payment_data['PhoneNo'] = $order_data['phone'];
		}

		// Add payment type (付款方式)
		// 根據 payment_type 指定的付款方式，設置對應的付款方式參數為 1
		// 例如：payment_type = "CREDIT" 則設置 CREDIT: 1
		// 藍新支援的付款方式：CREDIT, VACC, CVS, BARCODE, WEBATM, LINEPAY, APPLEPAY, ANDROIDPAY, SAMSUNGPAY 等
		if (!empty($order_data['payment_type'])) {
			$payment_type = \strtoupper(\trim($order_data['payment_type']));
			// 驗證付款方式代碼
			$valid_payment_types = ['CREDIT', 'VACC', 'CVS', 'BARCODE', 'WEBATM', 'LINEPAY', 'APPLEPAY', 'ANDROIDPAY', 'SAMSUNGPAY', 'TAIWANPAY', 'ESUNWALLET', 'BITOPAY', 'TWQR', 'EZPWECHAT', 'EZPALIPAY', 'FULA'];
			if (\in_array($payment_type, $valid_payment_types, true)) {
				// 根據 payment_type 設置對應的付款方式參數為 1
				$payment_data[$payment_type] = 1;
				\error_log('WP Donate: Payment type set to: ' . $payment_type . ' (parameter: ' . $payment_type . ' = 1)');
			} else {
				\error_log('WP Donate: Invalid payment type: ' . $payment_type . ', ignoring');
			}
		}

		// 記錄最終準備發送到藍新的參數（加密前）
		\error_log('WP Donate: ============================================');
		\error_log('WP Donate: 準備發送到藍新金流的參數（加密前）:');
		\error_log('WP Donate: MerchantOrderNo: ' . ($payment_data['MerchantOrderNo'] ?? 'N/A'));
		\error_log('WP Donate: Full Payment Data: ' . \wp_json_encode($payment_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
		\error_log('WP Donate: ============================================');

		// 驗證必填參數
		if (empty($payment_data['MerchantID'])) {
			\error_log('WP Donate: MPG03007 - MerchantID is empty');
			return false;
		}
		if (empty($payment_data['MerchantOrderNo'])) {
			\error_log('WP Donate: MPG03007 - MerchantOrderNo is empty');
			return false;
		}
		if (empty($payment_data['Amt']) || $payment_data['Amt'] <= 0) {
			\error_log('WP Donate: MPG03007 - Amt is empty or invalid: ' . $payment_data['Amt']);
			return false;
		}
		if (empty($payment_data['ItemDesc'])) {
			\error_log('WP Donate: MPG03007 - ItemDesc is empty');
			return false;
		}
		if (empty($payment_data['Email'])) {
			\error_log('WP Donate: MPG03007 - Email is empty');
			return false;
		}

		// 記錄支付數據（用於調試）
		\error_log('WP Donate: Payment data before encryption: ' . \wp_json_encode($payment_data));
		\error_log('WP Donate: MerchantID: ' . $payment_data['MerchantID'] . ' (length: ' . \strlen($payment_data['MerchantID']) . ')');
		\error_log('WP Donate: MerchantOrderNo: ' . $payment_data['MerchantOrderNo'] . ' (length: ' . \strlen($payment_data['MerchantOrderNo']) . ')');
		\error_log('WP Donate: HashKey length: ' . \strlen($settings['hash_key']));
		\error_log('WP Donate: HashIV length: ' . \strlen($settings['hash_iv']));

		// 加密 TradeInfo（AES-256-CBC）
		$trade_info = self::create_trade_info($payment_data, $settings['hash_key'], $settings['hash_iv']);

		if (empty($trade_info)) {
			\error_log('WP Donate: MPG03007 - TradeInfo encryption failed');
			return false;
		}

		\error_log('WP Donate: TradeInfo encrypted, length: ' . \strlen($trade_info));

		// 計算 TradeSha（SHA256 簽名）
		$trade_sha = self::create_trade_sha($trade_info, $settings['hash_key'], $settings['hash_iv']);

		if (empty($trade_sha)) {
			\error_log('WP Donate: MPG03007 - TradeSha calculation failed');
			return false;
		}

		\error_log('WP Donate: TradeSha calculated, length: ' . \strlen($trade_sha));

		// 返回支付請求數據（將由前端 JavaScript 發送到藍新）
		$result = [
			'api_url'    => self::get_api_url(), // 藍新 API URL（測試：https://ccore.newebpay.com/MPG/mpg_gateway）
			'merchant_id' => $merchant_id,
			'trade_info'  => $trade_info, // 加密的交易資訊
			'trade_sha'   => $trade_sha,   // SHA256 簽名
			'version'     => '2.0',
		];

		// 記錄最終發送到藍新的參數（加密後）
		\error_log('WP Donate: ============================================');
		\error_log('WP Donate: 最終發送到藍新金流的參數（加密後）:');
		\error_log('WP Donate: API URL: ' . $result['api_url']);
		\error_log('WP Donate: MerchantID: ' . $result['merchant_id']);
		\error_log('WP Donate: Version: ' . $result['version']);
		\error_log('WP Donate: TradeInfo (加密後): ' . $result['trade_info']);
		\error_log('WP Donate: TradeInfo length: ' . \strlen($result['trade_info']));
		\error_log('WP Donate: TradeSha (簽名): ' . $result['trade_sha']);
		\error_log('WP Donate: TradeSha length: ' . \strlen($result['trade_sha']));
		\error_log('WP Donate: ============================================');

		\error_log('WP Donate: Payment request created successfully');

		return $result;
	}

	/**
	 * Create trade info (encrypted)
	 *
	 * @param array<string, mixed> $data Payment data.
	 * @param string                $hash_key Hash key.
	 * @param string                $hash_iv Hash IV.
	 * @return string Encrypted trade info.
	 */
	private static function create_trade_info(array $data, string $hash_key, string $hash_iv): string {
		$query_string = \http_build_query($data);
		$encrypted    = self::aes_encrypt($query_string, $hash_key, $hash_iv);

		return $encrypted;
	}

	/**
	 * Create trade SHA
	 *
	 * @param string $trade_info Encrypted trade info.
	 * @param string $hash_key Hash key.
	 * @param string $hash_iv Hash IV.
	 * @return string SHA256 hash.
	 */
	private static function create_trade_sha(string $trade_info, string $hash_key, string $hash_iv): string {
		$sha_string = 'HashKey=' . $hash_key . '&' . $trade_info . '&HashIV=' . $hash_iv;

		return \strtoupper(\hash('sha256', $sha_string));
	}

	/**
	 * AES encryption
	 * 
	 * 根據藍新金流技術手冊，使用 AES-256-CBC 加密
	 * - HashKey 必須是 32 字節（256 位）
	 * - HashIV 必須是 16 字節（128 位）- 注意：雖然藍新後台設置是 32 字節，但實際加密時 IV 只用前 16 字節
	 *
	 * @param string $data Data to encrypt.
	 * @param string $key Encryption key (HashKey).
	 * @param string $iv Initialization vector (HashIV).
	 * @return string Encrypted data (hex string, uppercase).
	 */
	private static function aes_encrypt(string $data, string $key, string $iv): string {
		// 驗證 key 長度（AES-256 需要 32 字節）
		if (\strlen($key) !== 32) {
			\error_log('WP Donate: AES encryption - HashKey length is ' . \strlen($key) . ', expected 32');
			// 如果長度不對，嘗試截斷或填充
			if (\strlen($key) > 32) {
				$key = \substr($key, 0, 32);
			} else {
				$key = \str_pad($key, 32, '0', STR_PAD_RIGHT);
			}
		}
		
		// 驗證 iv 長度（AES-256-CBC 的 IV 需要 16 字節）
		// 注意：藍新後台的 HashIV 設置是 32 字節，但實際加密時只使用前 16 字節
		if (\strlen($iv) > 16) {
			\error_log('WP Donate: AES encryption - HashIV length is ' . \strlen($iv) . ', using first 16 bytes');
			$iv = \substr($iv, 0, 16);
		} elseif (\strlen($iv) < 16) {
			\error_log('WP Donate: AES encryption - HashIV length is ' . \strlen($iv) . ', padding to 16 bytes');
			$iv = \str_pad($iv, 16, '0', STR_PAD_RIGHT);
		}

		\error_log('WP Donate: AES encryption - Data length: ' . \strlen($data) . ', Key length: ' . \strlen($key) . ', IV length: ' . \strlen($iv));

		$encrypted = \openssl_encrypt($data, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

		if ($encrypted === false) {
			\error_log('WP Donate: AES encryption failed - ' . \openssl_error_string());
			return '';
		}

		$hex = \strtoupper(\bin2hex($encrypted));
		\error_log('WP Donate: AES encryption successful, hex length: ' . \strlen($hex));

		return $hex;
	}

	/**
	 * AES decryption
	 * 
	 * 根據藍新金流技術手冊，使用 AES-256-CBC 解密
	 * - HashKey 必須是 32 字節
	 * - HashIV 必須是 16 字節（只使用前 16 字節）
	 *
	 * @param string $data Encrypted data (hex string).
	 * @param string $key Decryption key (HashKey).
	 * @param string $iv Initialization vector (HashIV).
	 * @return string Decrypted data.
	 */
	private static function aes_decrypt(string $data, string $key, string $iv): string {
		\error_log('WP Donate: AES decryption - Input data length: ' . \strlen($data) . ', Key length: ' . \strlen($key) . ', IV length: ' . \strlen($iv));

		// 驗證 key 長度
		if (\strlen($key) !== 32) {
			\error_log('WP Donate: AES decryption - HashKey length is ' . \strlen($key) . ', expected 32');
			if (\strlen($key) > 32) {
				$key = \substr($key, 0, 32);
			} else {
				$key = \str_pad($key, 32, '0', STR_PAD_RIGHT);
			}
		}
		
		// 驗證 iv 長度（只使用前 16 字節）
		if (\strlen($iv) > 16) {
			\error_log('WP Donate: AES decryption - HashIV length is ' . \strlen($iv) . ', using first 16 bytes');
			$iv = \substr($iv, 0, 16);
		} elseif (\strlen($iv) < 16) {
			\error_log('WP Donate: AES decryption - HashIV length is ' . \strlen($iv) . ', padding to 16 bytes');
			$iv = \str_pad($iv, 16, '0', STR_PAD_RIGHT);
		}

		\error_log('WP Donate: AES decryption - Key length: ' . \strlen($key) . ', IV length: ' . \strlen($iv));

		// 將 hex 字符串轉換為二進制
		$decrypted = \hex2bin(\strtolower($data));

		if ($decrypted === false) {
			\error_log('WP Donate: AES decryption - hex2bin failed for data: ' . \substr($data, 0, 100) . '...');
			return '';
		}

		\error_log('WP Donate: AES decryption - Binary data length: ' . \strlen($decrypted));

		// 驗證加密數據長度（AES-256-CBC 要求數據長度必須是 16 字節的倍數）
		if (\strlen($decrypted) % 16 !== 0) {
			\error_log('WP Donate: AES decryption - Encrypted data length (' . \strlen($decrypted) . ') is not a multiple of 16 (block size)');
			return '';
		}

		// 根據藍新官方文檔，使用 OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING 進行解密（不自動去除 padding）
		// 然後手動使用 strippadding 函數去除 PKCS7 padding
		\error_log('WP Donate: AES decryption - Using official NewebPay method with OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING');
		$result = \openssl_decrypt($decrypted, 'AES-256-CBC', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);

		if ($result === false) {
			$error = \openssl_error_string();
			\error_log('WP Donate: AES decryption failed - ' . $error);
			\error_log('WP Donate: AES decryption - Key (hex): ' . \bin2hex($key));
			\error_log('WP Donate: AES decryption - IV (hex): ' . \bin2hex($iv));
			\error_log('WP Donate: AES decryption - Encrypted data length: ' . \strlen($decrypted) . ' (should be multiple of 16)');
			\error_log('WP Donate: AES decryption - Encrypted data (hex, first 64 chars): ' . \bin2hex(\substr($decrypted, 0, 32)));
			
			// 嘗試清除 openssl 錯誤隊列
			while (\openssl_error_string() !== false) {
				// 清除錯誤
			}
			return '';
		}

		\error_log('WP Donate: AES decryption - Decrypted with padding, length: ' . \strlen($result));
		\error_log('WP Donate: AES decryption - Decrypted data with padding (hex, last 32 chars): ' . \bin2hex(\substr($result, -16)));
		\error_log('WP Donate: AES decryption - Decrypted data with padding (hex, last 64 chars): ' . \bin2hex(\substr($result, -32)));

		// 手動去除 PKCS7 padding（根據藍新官方文檔）
		$stripped_result = self::strip_padding($result);
		
		if ($stripped_result === false) {
			\error_log('WP Donate: AES decryption - Failed to strip PKCS7 padding');
			\error_log('WP Donate: AES decryption - Result length: ' . \strlen($result));
			\error_log('WP Donate: AES decryption - Result (hex, last 32 chars): ' . \bin2hex(\substr($result, -16)));
			\error_log('WP Donate: AES decryption - Result (hex, last 64 chars): ' . \bin2hex(\substr($result, -32)));
			\error_log('WP Donate: AES decryption - Result (hex, first 64 chars): ' . \bin2hex(\substr($result, 0, 32)));
			return '';
		}

		\error_log('WP Donate: AES decryption successful, decrypted length: ' . \strlen($stripped_result));
		\error_log('WP Donate: AES decryption - Decrypted data preview: ' . \substr($stripped_result, 0, 200));

		return $stripped_result;
	}

	/**
	 * Strip PKCS7 padding
	 * 
	 * 根據藍新官方文檔的 strippadding 函數實現
	 * 
	 * 注意：藍新金流使用 AES-256-CBC，其 PKCS7 padding 是基於 key 長度 32 字節計算，
	 * 因此 padding 值範圍為 1-32，而非標準 AES block size 的 1-16。
	 * 
	 * @param string $string String with padding.
	 * @return string|false String without padding or false on failure.
	 */
	private static function strip_padding(string $string) {
		if (empty($string)) {
			\error_log('WP Donate: strip_padding - Empty string provided');
			return false;
		}

		$string_length = \strlen($string);
		if ($string_length < 1) {
			\error_log('WP Donate: strip_padding - String too short');
			return false;
		}

		// 獲取最後一個字節的值（padding 長度）
		$slast = \ord(\substr($string, -1));
		
		\error_log('WP Donate: strip_padding - String length: ' . $string_length . ', Last byte value: ' . $slast . ' (hex: 0x' . \dechex($slast) . ')');

		// 藍新金流的 PKCS7 padding 範圍為 1-32（基於 AES-256 key 長度）
		if ($slast < 1 || $slast > 32) {
			\error_log('WP Donate: strip_padding - Invalid padding length: ' . $slast . ' (should be 1-32)');
			return false;
		}

		// 驗證 padding 長度不超過字符串長度
		if ($slast > $string_length) {
			\error_log('WP Donate: strip_padding - Padding length (' . $slast . ') exceeds string length (' . $string_length . ')');
			return false;
		}

		// 獲取最後 $slast 個字節
		$slastc = \chr($slast);
		$pcheck = \substr($string, -$slast);

		// 驗證所有 padding 字節是否都相同
		for ($i = 0; $i < $slast; $i++) {
			if ($pcheck[$i] !== $slastc) {
				\error_log('WP Donate: strip_padding - Padding byte at position ' . $i . ' does not match: expected 0x' . \dechex($slast) . ', got 0x' . \dechex(\ord($pcheck[$i])));
				return false;
			}
		}

		// 去除 padding
		$stripped = \substr($string, 0, $string_length - $slast);
		\error_log('WP Donate: strip_padding - Successfully stripped ' . $slast . ' bytes of padding, new length: ' . \strlen($stripped));

		return $stripped;
	}

	/**
	 * Verify callback data
	 *
	 * @param string $trade_sha Trade SHA from callback.
	 * @param string $trade_info Encrypted trade info.
	 * @param string $hash_key Hash key.
	 * @param string $hash_iv Hash IV.
	 * @return bool True if valid, false otherwise.
	 */
	public static function verify_callback(string $trade_sha, string $trade_info, string $hash_key, string $hash_iv): bool {
		$calculated_sha = self::create_trade_sha($trade_info, $hash_key, $hash_iv);

		return \hash_equals($calculated_sha, $trade_sha);
	}

	/**
	 * Decrypt trade info
	 *
	 * @param string $trade_info Encrypted trade info.
	 * @param string $hash_key Hash key.
	 * @param string $hash_iv Hash IV.
	 * @return array<string, mixed>|false Decrypted data or false on failure.
	 */
	public static function decrypt_trade_info(string $trade_info, string $hash_key, string $hash_iv) {
		$decrypted = self::aes_decrypt($trade_info, $hash_key, $hash_iv);

		if ($decrypted === false || empty($decrypted)) {
			return false;
		}

		// 根據藍新金流的 RespondType 設定，回傳格式可能是 JSON 或 Query String
		// 先嘗試 JSON 解析
		$trimmed = \trim($decrypted);
		if (\substr($trimmed, 0, 1) === '{') {
			$json_data = \json_decode($trimmed, true);
			if (\json_last_error() === JSON_ERROR_NONE && \is_array($json_data)) {
				\error_log('WP Donate: decrypt_trade_info - Parsed as JSON');
				// 如果有 Result 嵌套層，將其展開到頂層方便存取
				if (isset($json_data['Result']) && \is_array($json_data['Result'])) {
					$result = $json_data['Result'];
					unset($json_data['Result']);
					$json_data = \array_merge($json_data, $result);
				}
				return $json_data;
			}
		}

		// 回退到 Query String 解析
		\error_log('WP Donate: decrypt_trade_info - Parsed as Query String');
		\parse_str($decrypted, $data);

		return $data;
	}

	/**
	 * Process payment result
	 * 
	 * 根據藍新金流技術手冊 NDNF-1.1.9：
	 * - Status: SUCCESS 表示付款成功，其他值表示失敗
	 * - MerchantOrderNo: 商店訂單編號（對應我們的 donation_no）
	 * - TradeNo: 藍新交易序號
	 * - PaymentType: 付款方式（CREDIT/VACC/CVS 等）
	 * - Amt: 付款金額
	 * - PayTime: 付款時間（格式：YYYY-MM-DD HH:MM:SS）
	 * - Code/Message: 錯誤代碼和訊息（失敗時）
	 *
	 * @param array<string, mixed> $decrypted_data Decrypted payment data.
	 * @param string                $source Source of the data ('callback' or 'return').
	 * @return array<string, mixed>|false Process result or false on failure.
	 */
	private static function process_payment_result(array $decrypted_data, string $source) {
		$merchant_order_no = $decrypted_data['MerchantOrderNo'] ?? '';
		$status            = $decrypted_data['Status'] ?? '';
		$trade_no          = $decrypted_data['TradeNo'] ?? '';
		$payment_type      = $decrypted_data['PaymentType'] ?? '';
		$amount            = (int) ($decrypted_data['Amt'] ?? 0);
		$pay_time          = $decrypted_data['PayTime'] ?? '';

		\error_log('WP Donate: Processing payment result - Source: ' . $source . ', Status: ' . $status . ', OrderNo: ' . $merchant_order_no);

		if (empty($merchant_order_no)) {
			\error_log('WP Donate: Missing MerchantOrderNo in payment result');
			return false;
		}

		// Find donation by donation_no (which is the merchant_order_no)
		$donation = Donation::get_by_donation_no($merchant_order_no);

		if (!$donation) {
			\error_log('WP Donate: Donation not found for order: ' . $merchant_order_no);
			return false;
		}

		\error_log('WP Donate: Found donation ID: ' . $donation->id . ' for order: ' . $merchant_order_no);

		// Prepare payment data
		$payment_data = [
			'donation_id'       => $donation->id,
			'provider'           => 'newebpay',
			'merchant_order_no'  => $merchant_order_no,
			'trade_no'           => $trade_no ?: null,
			'payment_type'       => $payment_type ?: null,
			'amount'             => $amount ?: $donation->amount,
			'currency'           => 'TWD',
			'raw_request'        => $decrypted_data,
		];

		// Process based on status
		if ($status === 'SUCCESS') {
			// 付款成功
			// 轉換 PayTime 格式（如果有的話）
			$paid_at = $pay_time;
			if (!empty($paid_at)) {
				// 確保時間格式正確
				$paid_at = \date('Y-m-d H:i:s', \strtotime($paid_at));
			} else {
				$paid_at = \current_time('mysql');
			}

			$payment_data['status']  = PaymentModel::STATUS_PAID;
			$payment_data['paid_at'] = $paid_at;

			\error_log('WP Donate: Payment successful - TradeNo: ' . $trade_no . ', PaymentType: ' . $payment_type . ', PaidAt: ' . $paid_at);

			// Update or create payment record
			$payment_id = PaymentModel::update_or_create($payment_data);

			if ($payment_id) {
				// 記錄付款前的狀態，避免重複觸發
				$was_already_paid = ($donation->status === Donation::STATUS_PAID);

				// Update donation status
				Donation::update($donation->id, [
					'status'        => Donation::STATUS_PAID,
					'donation_date' => $paid_at, // 更新捐款日期為付款成功時間
				]);

				\error_log('WP Donate: Payment record created/updated - Payment ID: ' . $payment_id);

				// Trigger action for successful payment (only if not already paid)
				if (!$was_already_paid) {
					\do_action('wp_donate_payment_success', $donation->id, $payment_id, $decrypted_data);
					\error_log('WP Donate: Triggered wp_donate_payment_success for donation: ' . $donation->id);
				} else {
					\error_log('WP Donate: Donation ' . $donation->id . ' was already paid, skipping wp_donate_payment_success');
				}

				return [
					'donation' => $donation,
					'payment_id' => $payment_id,
				];
			} else {
				\error_log('WP Donate: Failed to create/update payment record');
			}
		} else {
			// 付款失敗
			$error_code = $decrypted_data['Code'] ?? '';
			$error_msg  = $decrypted_data['Message'] ?? '';

			\error_log('WP Donate: Payment failed - ErrorCode: ' . $error_code . ', ErrorMsg: ' . $error_msg);

			$failure_reason = '';
			if ($error_code) {
				$failure_reason = '錯誤碼: ' . $error_code;
			}
			if ($error_msg) {
				$failure_reason .= ($failure_reason ? ' | ' : '') . '錯誤訊息: ' . $error_msg;
			}
			if (empty($failure_reason)) {
				$failure_reason = '付款失敗 (Status: ' . $status . ')';
			}

			$payment_data['status']        = PaymentModel::STATUS_FAILED;
			$payment_data['failure_reason'] = $failure_reason . ' | 原始資料: ' . \wp_json_encode($decrypted_data);

			// Update or create payment record
			$payment_id = PaymentModel::update_or_create($payment_data);

			if ($payment_id) {
				// Update donation status to failed
				Donation::update($donation->id, [
					'status' => Donation::STATUS_FAILED,
				]);

				\error_log('WP Donate: Payment failure record created/updated - Payment ID: ' . $payment_id);

				// Trigger action for failed payment
				\do_action('wp_donate_payment_failed', $donation->id, $payment_id, $decrypted_data, $failure_reason);

				return [
					'donation'      => $donation,
					'payment_id'     => $payment_id,
					'failure_reason' => $failure_reason,
				];
			} else {
				\error_log('WP Donate: Failed to create/update payment failure record');
			}
		}

		return false;
	}

	/**
	 * Handle payment callback (server-to-server notification)
	 * 
	 * 根據藍新金流技術手冊 NDNF-1.1.9：
	 * - NotifyURL 用於接收支付結果通知（伺服器端）
	 * - 藍新會以 POST 方式發送 TradeInfo 和 TradeSha
	 * - 需要驗證 TradeSha 並解密 TradeInfo
	 * - 處理完成後需回傳特定格式（根據 RespondType）
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function handle_callback(\WP_REST_Request $request): \WP_REST_Response {
		$settings = self::get_settings();

		\error_log('WP Donate: NewebPay Callback received');

		// 根據手冊，藍新會以 POST 方式發送參數
		// 可以從 POST body 或 query string 取得
		$trade_sha = $request->get_param('TradeSha') ?? '';
		$trade_info = $request->get_param('TradeInfo') ?? '';

		// 如果從 POST body 取得不到，嘗試從原始 POST 資料取得
		if (empty($trade_sha) || empty($trade_info)) {
			$raw_post = \file_get_contents('php://input');
			\parse_str($raw_post, $post_data);
			$trade_sha = $trade_sha ?: ($post_data['TradeSha'] ?? '');
			$trade_info = $trade_info ?: ($post_data['TradeInfo'] ?? '');
		}

		// 如果還是沒有，嘗試從 $_POST 取得
		if (empty($trade_sha) || empty($trade_info)) {
			$trade_sha = $trade_sha ?: ($_POST['TradeSha'] ?? '');
			$trade_info = $trade_info ?: ($_POST['TradeInfo'] ?? '');
		}

		if (empty($trade_sha) || empty($trade_info)) {
			\error_log('WP Donate: Callback missing parameters - TradeSha: ' . ($trade_sha ? 'exists' : 'missing') . ', TradeInfo: ' . ($trade_info ? 'exists' : 'missing'));
			return new \WP_REST_Response(['Status' => 'ERROR', 'Message' => 'Missing parameters'], 400);
		}

		\error_log('WP Donate: Callback parameters received - TradeSha length: ' . \strlen($trade_sha) . ', TradeInfo length: ' . \strlen($trade_info));

		// 驗證 TradeSha（根據手冊 4.1.5 CheckValue）
		if (!self::verify_callback($trade_sha, $trade_info, $settings['hash_key'], $settings['hash_iv'])) {
			\error_log('WP Donate: Callback signature verification failed');
			return new \WP_REST_Response(['Status' => 'ERROR', 'Message' => 'Invalid signature'], 400);
		}

		\error_log('WP Donate: Callback signature verified');

		// 解密 TradeInfo（根據手冊 4.1.4 AES256 解密）
		$decrypted_data = self::decrypt_trade_info($trade_info, $settings['hash_key'], $settings['hash_iv']);

		if ($decrypted_data === false) {
			\error_log('WP Donate: Callback decryption failed');
			return new \WP_REST_Response(['Status' => 'ERROR', 'Message' => 'Decryption failed'], 400);
		}

		\error_log('WP Donate: Callback decrypted data: ' . \wp_json_encode($decrypted_data));

		// 處理支付結果
		$result = self::process_payment_result($decrypted_data, 'callback');

		if ($result === false) {
			\error_log('WP Donate: Callback payment processing failed');
			// 即使處理失敗，也要回傳成功給藍新，避免重複通知
			return new \WP_REST_Response(['Status' => 'SUCCESS'], 200);
		}

		\error_log('WP Donate: Callback payment processed successfully');

		// 根據手冊，NotifyURL 的回應格式取決於請求時的 RespondType
		// 如果 RespondType=JSON，則回傳 JSON；否則回傳字串
		// 我們在建立支付時使用 RespondType=JSON，所以回傳 JSON
		// 藍新要求回傳 Status=SUCCESS 表示已成功接收並處理
		return new \WP_REST_Response(['Status' => 'SUCCESS'], 200);
	}

	/**
	 * Handle payment return (user redirect after payment)
	 * 
	 * 根據藍新金流技術手冊 NDNF-1.1.9：
	 * - ReturnURL 用於用戶支付完成後的重定向（客戶端）
	 * - 藍新會以 POST 方式重定向用戶到此 URL，並帶上 TradeInfo 和 TradeSha
	 * - 需要驗證 TradeSha 並解密 TradeInfo
	 * - 處理完成後重定向用戶到感謝頁面或失敗頁面
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function handle_return(\WP_REST_Request $request): \WP_REST_Response {
		$settings = self::get_settings();

		\error_log('WP Donate: NewebPay Return received');

		// 根據手冊，藍新會以 POST 方式重定向用戶，並帶上參數
		$trade_sha = $request->get_param('TradeSha') ?? '';
		$trade_info = $request->get_param('TradeInfo') ?? '';

		// 如果從 POST body 取得不到，嘗試從原始 POST 資料取得
		if (empty($trade_sha) || empty($trade_info)) {
			$raw_post = \file_get_contents('php://input');
			\parse_str($raw_post, $post_data);
			$trade_sha = $trade_sha ?: ($post_data['TradeSha'] ?? '');
			$trade_info = $trade_info ?: ($post_data['TradeInfo'] ?? '');
		}

		// 如果還是沒有，嘗試從 $_POST 取得
		if (empty($trade_sha) || empty($trade_info)) {
			$trade_sha = $trade_sha ?: ($_POST['TradeSha'] ?? '');
			$trade_info = $trade_info ?: ($_POST['TradeInfo'] ?? '');
		}

		// 如果還是沒有，嘗試從 GET 參數取得（某些情況下可能使用 GET）
		if (empty($trade_sha) || empty($trade_info)) {
			$trade_sha = $trade_sha ?: ($_GET['TradeSha'] ?? '');
			$trade_info = $trade_info ?: ($_GET['TradeInfo'] ?? '');
		}

		if (empty($trade_sha) || empty($trade_info)) {
			\error_log('WP Donate: Return missing parameters - TradeSha: ' . ($trade_sha ? 'exists' : 'missing') . ', TradeInfo: ' . ($trade_info ? 'exists' : 'missing'));
			\error_log('WP Donate: POST data: ' . \wp_json_encode($_POST));
			\error_log('WP Donate: GET data: ' . \wp_json_encode($_GET));
			\error_log('WP Donate: Raw input: ' . \file_get_contents('php://input'));
			
			// 重定向到失敗頁面
			$redirect_url = $settings['failure_page_url'] ?? \home_url('/donate/failed/');
			$redirect_url = \add_query_arg(['error' => 'missing_parameters'], $redirect_url);
			
			// 由於是 POST 重定向，需要返回 HTML 表單讓瀏覽器自動提交
			return self::render_redirect_form($redirect_url);
		}

		\error_log('WP Donate: Return parameters received - TradeSha length: ' . \strlen($trade_sha) . ', TradeInfo length: ' . \strlen($trade_info));

		// 驗證 TradeSha
		if (!self::verify_callback($trade_sha, $trade_info, $settings['hash_key'], $settings['hash_iv'])) {
			\error_log('WP Donate: Return signature verification failed');
			$redirect_url = $settings['failure_page_url'] ?? \home_url('/donate/failed/');
			$redirect_url = \add_query_arg(['error' => 'invalid_signature'], $redirect_url);
			return new \WP_REST_Response(
				[
					'status'       => 'ERROR',
					'redirect_url' => $redirect_url,
					'message'      => 'Invalid signature',
				],
				200
			);
		}

		\error_log('WP Donate: Return signature verified');

		// 解密 TradeInfo
		$decrypted_data = self::decrypt_trade_info($trade_info, $settings['hash_key'], $settings['hash_iv']);

		if ($decrypted_data === false) {
			\error_log('WP Donate: Return decryption failed');
			$redirect_url = $settings['failure_page_url'] ?? \home_url('/donate/failed/');
			$redirect_url = \add_query_arg(['error' => 'decryption_failed'], $redirect_url);
			return new \WP_REST_Response(
				[
					'status'       => 'ERROR',
					'redirect_url' => $redirect_url,
					'message'      => 'Decryption failed',
				],
				200
			);
		}

		\error_log('WP Donate: Return decrypted data: ' . \wp_json_encode($decrypted_data));

		// 處理支付結果
		$result = self::process_payment_result($decrypted_data, 'return');

		// 根據處理結果決定重定向 URL
		$status = $decrypted_data['Status'] ?? '';
		$redirect_url = '';

		if ($status === 'SUCCESS') {
			// 支付成功
			$redirect_url = $settings['success_page_url'] ?? $decrypted_data['ClientBackURL'] ?? \home_url('/donate/thank-you/');
			
			// 添加參數到重定向 URL
			if ($result && isset($result['donation'])) {
				$donation = $result['donation'];
				$redirect_url = \add_query_arg([
					'donation_no'  => $donation->donation_no,
					'donor_name'   => \urlencode($donation->donor_name),
					'email'        => \urlencode($donation->donor_email),
					'amount'       => $donation->amount,
					'status'       => 'success',
				], $redirect_url);
			}
		} else {
			// 支付失敗
			$redirect_url = $settings['failure_page_url'] ?? \home_url('/donate/failed/');
			
			// 添加參數到重定向 URL
			if ($result && isset($result['donation'])) {
				$donation = $result['donation'];
				$failure_reason = $result['failure_reason'] ?? '';
				$error_code = $decrypted_data['Code'] ?? '';
				$error_msg = $decrypted_data['Message'] ?? '';
				
				$redirect_url = \add_query_arg([
					'donation_no'  => $donation->donation_no,
					'donor_name'   => \urlencode($donation->donor_name),
					'email'        => \urlencode($donation->donor_email),
					'amount'       => $donation->amount,
					'status'       => 'failed',
					'reason'       => \urlencode($failure_reason),
					'error_code'   => $error_code,
					'error_message' => \urlencode($error_msg),
				], $redirect_url);
			} else {
				// 如果找不到捐款記錄，至少傳遞錯誤訊息
				$error_code = $decrypted_data['Code'] ?? '';
				$error_msg = $decrypted_data['Message'] ?? '';
				$redirect_url = \add_query_arg([
					'status'       => 'failed',
					'error_code'   => $error_code,
					'error_message' => \urlencode($error_msg),
				], $redirect_url);
			}
		}

		\error_log('WP Donate: Return redirecting to: ' . $redirect_url);

		// 根據藍新金流技術手冊，ReturnURL 是 POST 重定向
		// 由於 REST API 無法直接進行 POST 重定向，我們需要返回 HTML 表單
		// 讓瀏覽器自動提交表單進行重定向
		return self::render_redirect_form($redirect_url);
	}

	/**
	 * Render redirect form for POST redirect
	 * 
	 * 根據藍新金流技術手冊，ReturnURL 使用 POST 方式重定向
	 * 我們需要返回 HTML 表單，讓瀏覽器自動提交
	 *
	 * @param string $redirect_url Redirect URL.
	 * @return \WP_REST_Response
	 */
	private static function render_redirect_form(string $redirect_url): \WP_REST_Response {
		// 解析 URL，提取路徑和參數
		$parsed_url = \parse_url($redirect_url);
		$action_url = ($parsed_url['scheme'] ?? 'http') . '://' . ($parsed_url['host'] ?? '') . ($parsed_url['path'] ?? '');
		$query_params = [];
		if (!empty($parsed_url['query'])) {
			\parse_str($parsed_url['query'], $query_params);
		}

		// 生成 HTML 表單
		$html = '<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title>正在跳轉...</title>
	<style>
		body {
			font-family: Arial, sans-serif;
			text-align: center;
			padding: 50px;
		}
		.loading {
			margin: 20px 0;
		}
	</style>
</head>
<body>
	<h2>正在處理您的付款結果...</h2>
	<div class="loading">請稍候，正在跳轉...</div>
	<form id="redirect-form" method="POST" action="' . \esc_url($action_url) . '">';
		
		// 添加所有查詢參數作為隱藏欄位
		foreach ($query_params as $key => $value) {
			$html .= '<input type="hidden" name="' . \esc_attr($key) . '" value="' . \esc_attr($value) . '">';
		}
		
		$html .= '
	</form>
	<script>
		// 自動提交表單
		document.getElementById("redirect-form").submit();
	</script>
</body>
</html>';

		// 返回 HTML 響應
		return new \WP_REST_Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
	}
}
