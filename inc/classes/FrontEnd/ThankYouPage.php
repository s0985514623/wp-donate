<?php
/**
 * Thank You Page Handler
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\FrontEnd;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;
use J7\WpReactPlugin\Models\Payment as PaymentModel;
use J7\WpReactPlugin\Payment\NewebPayAPI;

if (class_exists('J7\WpReactPlugin\FrontEnd\ThankYouPage')) {
	return;
}

/**
 * Class ThankYouPage
 */
final class ThankYouPage {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Constructor
	 */
	public function __construct() {
		// 註冊 shortcode
		\add_shortcode('wp_donate_thank_you', [__CLASS__, 'render_shortcode']);
		\add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_scripts']);
	}

	/**
	 * Enqueue scripts and styles
	 *
	 * @return void
	 */
	public static function enqueue_scripts(): void {
		// CSS 樣式已內嵌在模板中，不需要額外載入
	}

	/**
	 * Render shortcode
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string Shortcode output.
	 */
	public static function render_shortcode(array $atts = []): string {
		// 處理藍新返回的參數
		$trade_info = $_POST['TradeInfo'] ?? $_GET['TradeInfo'] ?? '';
		$trade_sha = $_POST['TradeSha'] ?? $_GET['TradeSha'] ?? '';
		$status = $_POST['Status'] ?? $_GET['Status'] ?? '';
		$merchant_id = $_POST['MerchantID'] ?? $_GET['MerchantID'] ?? '';
		$version = $_POST['Version'] ?? $_GET['Version'] ?? '';

		$decrypted_data = null;
		$donation = null;
		$payment_info = null;

		// 如果有藍新返回的參數，優先處理
		if (!empty($trade_info) && !empty($trade_sha)) {
			\error_log('WP Donate: Thank you shortcode received NewebPay parameters');
			\error_log('WP Donate: TradeInfo length: ' . \strlen($trade_info));
			\error_log('WP Donate: TradeSha length: ' . \strlen($trade_sha));

			$newebpay_settings = NewebPayAPI::get_settings();

			// 驗證簽名
			if (NewebPayAPI::verify_callback($trade_sha, $trade_info, $newebpay_settings['hash_key'], $newebpay_settings['hash_iv'])) {
				\error_log('WP Donate: Thank you shortcode signature verified');

				// 解密 TradeInfo
				$decrypted_data = NewebPayAPI::decrypt_trade_info($trade_info, $newebpay_settings['hash_key'], $newebpay_settings['hash_iv']);

				if ($decrypted_data !== false) {
					\error_log('WP Donate: Thank you shortcode decrypted data: ' . \wp_json_encode($decrypted_data));

					// 處理支付結果並更新捐款狀態
					$result = self::process_payment_from_newebpay($decrypted_data);

					if ($result && isset($result['donation'])) {
						$donation = $result['donation'];
						$payment_info = $result['payment'] ?? null;
					}
				} else {
					\error_log('WP Donate: Thank you shortcode decryption failed');
				}
			} else {
				\error_log('WP Donate: Thank you shortcode signature verification failed');
			}
		}

		// 如果沒有從藍新參數取得資料，嘗試從 URL 參數取得
		if (!$donation) {
			$donation_no = $_POST['donation_no'] ?? $_GET['donation_no'] ?? '';
			if (!empty($donation_no)) {
				$donation = Donation::get_by_donation_no($donation_no);
			}
		}

		// 如果還是沒有捐款記錄，顯示錯誤
		if (!$donation) {
			return '<div class="wp-donate-error" style="padding: 20px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; color: #856404;">
				<strong>' . \esc_html__('錯誤：', 'wp_donate') . '</strong> ' . \esc_html__('找不到捐款記錄', 'wp_donate') . '
			</div>';
		}

		// 獲取收據資訊
		global $wpdb;
		$receipts_table = $wpdb->prefix . 'donation_receipts';
		$receipt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation->id
			)
		);

		// 獲取支付資訊
		if (!$payment_info) {
			$payments_table = $wpdb->prefix . 'donation_payments';
			$payment_info = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$payments_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
					$donation->id
				)
			);
		}

		// 判斷是成功還是失敗
		$payment_status = $decrypted_data['Status'] ?? ($payment_info->status ?? '');
		$is_success = ($payment_status === 'SUCCESS') || ($payment_status === PaymentModel::STATUS_PAID);

		// 準備模板數據
		$template_data = [
			'donation'       => $donation,
			'payment'        => $payment_info,
			'receipt'        => $receipt,
			'decrypted_data' => $decrypted_data,
			'newebpay_params' => [
				'Status'     => $status,
				'MerchantID' => $merchant_id,
				'Version'    => $version,
				'TradeInfo'  => $trade_info,
				'TradeSha'   => $trade_sha,
			],
			'is_success'     => $is_success,
			'is_failure'     => !$is_success,
		];

		// 渲染模板（使用 output buffering 來捕獲輸出）
		\ob_start();
		self::render_thank_you_page($template_data);

		// 如果是從藍新 POST 回來的，用 JS 將 donation_no 寫入 URL
		// 這樣用戶重整頁面時仍能透過 GET 參數查到捐款記錄
		$donation_no = $donation->donation_no ?? '';
		if (!empty($donation_no) && !empty($trade_info)) {
			$current_url = \remove_query_arg(['TradeInfo', 'TradeSha', 'Status', 'MerchantID', 'Version']);
			$persist_url = \add_query_arg('donation_no', $donation_no, $current_url);
			?>
			<script>
			if (window.history && window.history.replaceState) {
				window.history.replaceState({}, '', <?php echo \wp_json_encode($persist_url); ?>);
			}
			</script>
			<?php
		}

		return \ob_get_clean();
	}


	/**
	 * Process payment result from NewebPay
	 *
	 * @param array<string, mixed> $decrypted_data Decrypted payment data.
	 * @return array<string, mixed>|false Process result or false on failure.
	 */
	private static function process_payment_from_newebpay(array $decrypted_data) {
		$merchant_order_no = $decrypted_data['MerchantOrderNo'] ?? '';
		$status            = $decrypted_data['Status'] ?? '';
		$trade_no          = $decrypted_data['TradeNo'] ?? '';
		$payment_type      = $decrypted_data['PaymentType'] ?? '';
		$amount            = (int) ($decrypted_data['Amt'] ?? 0);
		$pay_time          = $decrypted_data['PayTime'] ?? '';

		if (empty($merchant_order_no)) {
			\error_log('WP Donate: Thank you page - Missing MerchantOrderNo');
			return false;
		}

		// 取得捐款記錄
		$donation = Donation::get_by_donation_no($merchant_order_no);

		if (!$donation) {
			\error_log('WP Donate: Thank you page - Donation not found: ' . $merchant_order_no);
			return false;
		}

		// 處理支付結果
		if ($status === 'SUCCESS') {
			// 付款成功
			$paid_at = $pay_time;
			if (!empty($paid_at)) {
				$paid_at = \date('Y-m-d H:i:s', \strtotime($paid_at));
			} else {
				$paid_at = \current_time('mysql');
			}

			// 更新或創建支付記錄
			$payment_data = [
				'donation_id'       => $donation->id,
				'provider'           => 'newebpay',
				'merchant_order_no'  => $merchant_order_no,
				'trade_no'           => $trade_no ?: null,
				'payment_type'       => $payment_type ?: null,
				'amount'             => $amount ?: $donation->amount,
				'currency'           => 'TWD',
				'status'             => PaymentModel::STATUS_PAID,
				'paid_at'            => $paid_at,
				'raw_request'        => $decrypted_data,
			];

			$payment_id = PaymentModel::update_or_create($payment_data);

			if ($payment_id) {
				// 更新捐款狀態
				Donation::update((int) $donation->id, [
					'status'        => Donation::STATUS_PAID,
					'donation_date' => $paid_at,
				]);

				\error_log('WP Donate: Thank you page - Payment processed successfully. Payment ID: ' . $payment_id);

				// 取得更新後的支付記錄
				global $wpdb;
				$payments_table = $wpdb->prefix . 'donation_payments';
				$payment = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$payments_table} WHERE id = %d",
						$payment_id
					)
				);

				return [
					'donation' => $donation,
					'payment'  => $payment,
				];
			}
		} else {
			// 付款失敗
			$error_code = $decrypted_data['Code'] ?? '';
			$error_msg  = $decrypted_data['Message'] ?? '';

			$failure_reason = '';
			if ($error_code) {
				$failure_reason = '錯誤代碼: ' . $error_code;
			}
			if ($error_msg) {
				$failure_reason .= ($failure_reason ? ' - ' : '') . $error_msg;
			}

			// 更新或創建支付記錄
			$payment_data = [
				'donation_id'       => $donation->id,
				'provider'           => 'newebpay',
				'merchant_order_no'  => $merchant_order_no,
				'trade_no'           => $trade_no ?: null,
				'payment_type'       => $payment_type ?: null,
				'amount'             => $amount ?: $donation->amount,
				'currency'           => 'TWD',
				'status'             => PaymentModel::STATUS_FAILED,
				'failure_reason'     => $failure_reason,
				'raw_request'        => $decrypted_data,
			];

			$payment_id = PaymentModel::update_or_create($payment_data);

			if ($payment_id) {
				Donation::update((int) $donation->id, [
					'status' => Donation::STATUS_FAILED,
				]);

				global $wpdb;
				$payments_table = $wpdb->prefix . 'donation_payments';
				$payment = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$payments_table} WHERE id = %d",
						$payment_id
					)
				);

				return [
					'donation'       => $donation,
					'payment'        => $payment,
					'failure_reason' => $failure_reason,
				];
			}
		}

		return false;
	}

	/**
	 * Render thank you page
	 *
	 * @param array<string, mixed> $data Page data.
	 * @return void
	 */
	private static function render_thank_you_page(array $data): void {
		$donation = $data['donation'];
		$payment = $data['payment'];
		$receipt = $data['receipt'];
		$decrypted_data = $data['decrypted_data'];
		$newebpay_params = $data['newebpay_params'];
		$is_success = $data['is_success'];
		$is_failure = $data['is_failure'];

		// 載入模板
		$template_path = \plugin_dir_path(\dirname(\dirname(\dirname(__DIR__)))) . 'inc/templates/thank-you-page.php';
		if (\file_exists($template_path)) {
			include $template_path;
		} else {
			// 如果模板不存在，使用內建模板
			self::render_default_template($data);
		}
	}

	/**
	 * Render default template
	 *
	 * @param array<string, mixed> $data Page data.
	 * @return void
	 */
	private static function render_default_template(array $data): void {
		$donation = $data['donation'];
		$payment = $data['payment'];
		$receipt = $data['receipt'];
		$decrypted_data = $data['decrypted_data'];
		$newebpay_params = $data['newebpay_params'];
		$is_success = $data['is_success'];
		$is_failure = $data['is_failure'];

		?>
		<!DOCTYPE html>
		<html <?php \language_attributes(); ?>>
		<head>
			<meta charset="<?php \bloginfo('charset'); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo $is_success ? \esc_html__('付款成功', 'wp_donate') : \esc_html__('付款失敗', 'wp_donate'); ?></title>
			<style>
				body {
					font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
					background: #f5f5f5;
					margin: 0;
					padding: 20px;
				}
				.container {
					max-width: 800px;
					margin: 0 auto;
					background: white;
					border-radius: 8px;
					box-shadow: 0 2px 10px rgba(0,0,0,0.1);
					padding: 40px;
				}
				.status-icon {
					font-size: 64px;
					text-align: center;
					margin-bottom: 20px;
				}
				.success { color: #28a745; }
				.failure { color: #dc3545; }
				h1 {
					text-align: center;
					margin-bottom: 30px;
					color: #333;
				}
				.info-section {
					background: #f8f9fa;
					border-radius: 4px;
					padding: 20px;
					margin-bottom: 20px;
				}
				.info-row {
					display: flex;
					justify-content: space-between;
					padding: 10px 0;
					border-bottom: 1px solid #e0e0e0;
				}
				.info-row:last-child {
					border-bottom: none;
				}
				.info-label {
					font-weight: bold;
					color: #666;
				}
				.info-value {
					color: #333;
				}
				.newebpay-params {
					margin-top: 30px;
					padding-top: 20px;
					border-top: 2px solid #e0e0e0;
				}
				.newebpay-params h3 {
					margin-bottom: 15px;
					color: #666;
					font-size: 14px;
				}
				.param-item {
					font-family: monospace;
					font-size: 12px;
					color: #666;
					padding: 5px 0;
					word-break: break-all;
				}
			</style>
		</head>
		<body>
			<div class="container">
				<div class="status-icon <?php echo $is_success ? 'success' : 'failure'; ?>">
					<?php echo $is_success ? '✓' : '✗'; ?>
				</div>
				<h1><?php echo $is_success ? \esc_html__('付款成功！', 'wp_donate') : \esc_html__('付款失敗', 'wp_donate'); ?></h1>

				<div class="info-section">
					<h2><?php echo \esc_html__('捐款資訊', 'wp_donate'); ?></h2>
					<div class="info-row">
						<span class="info-label"><?php echo \esc_html__('捐款編號：', 'wp_donate'); ?></span>
						<span class="info-value"><?php echo \esc_html($donation->donation_no); ?></span>
					</div>
					<div class="info-row">
						<span class="info-label"><?php echo \esc_html__('捐款人姓名：', 'wp_donate'); ?></span>
						<span class="info-value"><?php echo \esc_html($donation->donor_name); ?></span>
					</div>
					<div class="info-row">
						<span class="info-label"><?php echo \esc_html__('Email：', 'wp_donate'); ?></span>
						<span class="info-value"><?php echo \esc_html($donation->donor_email); ?></span>
					</div>
					<div class="info-row">
						<span class="info-label"><?php echo \esc_html__('捐款金額：', 'wp_donate'); ?></span>
						<span class="info-value">NT$ <?php echo \number_format((float) $donation->amount); ?></span>
					</div>
					<div class="info-row">
						<span class="info-label"><?php echo \esc_html__('捐款日期：', 'wp_donate'); ?></span>
						<span class="info-value"><?php echo \esc_html($donation->donation_date); ?></span>
					</div>
				</div>

				<?php if ($payment) : ?>
					<div class="info-section">
						<h2><?php echo \esc_html__('支付資訊', 'wp_donate'); ?></h2>
						<?php if (!empty($payment->trade_no)) : ?>
							<div class="info-row">
								<span class="info-label"><?php echo \esc_html__('交易序號：', 'wp_donate'); ?></span>
								<span class="info-value"><?php echo \esc_html($payment->trade_no); ?></span>
							</div>
						<?php endif; ?>
						<?php if (!empty($payment->payment_type)) : ?>
							<div class="info-row">
								<span class="info-label"><?php echo \esc_html__('付款方式：', 'wp_donate'); ?></span>
								<span class="info-value"><?php echo \esc_html($payment->payment_type); ?></span>
							</div>
						<?php endif; ?>
						<?php if (!empty($payment->paid_at)) : ?>
							<div class="info-row">
								<span class="info-label"><?php echo \esc_html__('付款時間：', 'wp_donate'); ?></span>
								<span class="info-value"><?php echo \esc_html($payment->paid_at); ?></span>
							</div>
						<?php endif; ?>
						<?php if ($is_failure && !empty($payment->failure_reason)) : ?>
							<div class="info-row">
								<span class="info-label"><?php echo \esc_html__('失敗原因：', 'wp_donate'); ?></span>
								<span class="info-value" style="color: #dc3545;"><?php echo \esc_html($payment->failure_reason); ?></span>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ($receipt) : ?>
					<div class="info-section">
						<h2><?php echo \esc_html__('收據資訊', 'wp_donate'); ?></h2>
						<div class="info-row">
							<span class="info-label"><?php echo \esc_html__('收據編號：', 'wp_donate'); ?></span>
							<span class="info-value"><?php echo \esc_html($receipt->receipt_no); ?></span>
						</div>
						<?php if (!empty($receipt->pdf_url)) : ?>
							<div class="info-row">
								<span class="info-label"><?php echo \esc_html__('收據下載：', 'wp_donate'); ?></span>
								<span class="info-value">
									<a href="<?php echo \esc_url($receipt->pdf_url); ?>" target="_blank"><?php echo \esc_html__('下載 PDF', 'wp_donate'); ?></a>
								</span>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ($decrypted_data) : ?>
					<div class="newebpay-params">
						<h3><?php echo \esc_html__('藍新金流返回參數（解密後）', 'wp_donate'); ?></h3>
						<?php foreach ($decrypted_data as $key => $value) : ?>
							<div class="param-item">
								<strong><?php echo \esc_html($key); ?>:</strong> <?php echo \esc_html(\is_array($value) ? \wp_json_encode($value) : (string) $value); ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if (!empty($newebpay_params['TradeInfo']) || !empty($newebpay_params['TradeSha'])) : ?>
					<div class="newebpay-params">
						<h3><?php echo \esc_html__('藍新金流原始參數', 'wp_donate'); ?></h3>
						<?php if (!empty($newebpay_params['Status'])) : ?>
							<div class="param-item"><strong>Status:</strong> <?php echo \esc_html($newebpay_params['Status']); ?></div>
						<?php endif; ?>
						<?php if (!empty($newebpay_params['MerchantID'])) : ?>
							<div class="param-item"><strong>MerchantID:</strong> <?php echo \esc_html($newebpay_params['MerchantID']); ?></div>
						<?php endif; ?>
						<?php if (!empty($newebpay_params['Version'])) : ?>
							<div class="param-item"><strong>Version:</strong> <?php echo \esc_html($newebpay_params['Version']); ?></div>
						<?php endif; ?>
						<?php if (!empty($newebpay_params['TradeInfo'])) : ?>
							<div class="param-item"><strong>TradeInfo:</strong> <?php echo \esc_html(\substr($newebpay_params['TradeInfo'], 0, 100)); ?>...</div>
						<?php endif; ?>
						<?php if (!empty($newebpay_params['TradeSha'])) : ?>
							<div class="param-item"><strong>TradeSha:</strong> <?php echo \esc_html(\substr($newebpay_params['TradeSha'], 0, 100)); ?>...</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</body>
		</html>
		<?php
	}

	/**
	 * Render error page
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private static function render_error_page(string $message): void {
		?>
		<!DOCTYPE html>
		<html <?php \language_attributes(); ?>>
		<head>
			<meta charset="<?php \bloginfo('charset'); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo \esc_html__('錯誤', 'wp_donate'); ?></title>
		</head>
		<body>
			<div style="max-width: 800px; margin: 50px auto; padding: 20px; text-align: center;">
				<h1 style="color: #dc3545;"><?php echo \esc_html__('發生錯誤', 'wp_donate'); ?></h1>
				<p><?php echo \esc_html($message); ?></p>
			</div>
		</body>
		</html>
		<?php
		exit;
	}
}
