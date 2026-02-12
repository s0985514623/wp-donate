<?php
/**
 * Error Notifier
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Utils;

use J7\WpReactPlugin\Plugin;

if (class_exists('J7\WpReactPlugin\Utils\ErrorNotifier')) {
	return;
}

/**
 * Class ErrorNotifier
 */
final class ErrorNotifier {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Hook into various error events
		\add_action('wp_donate_pdf_generation_failed', [__CLASS__, 'notify_pdf_error'], 10, 2);
		\add_action('wp_donate_email_failed', [__CLASS__, 'notify_email_error'], 10, 3);
		\add_action('wp_donate_payment_failed', [__CLASS__, 'notify_payment_error'], 10, 4);
	}

	/**
	 * Notify PDF generation error
	 *
	 * @param int    $donation_id Donation ID.
	 * @param string $reason Error reason.
	 * @return void
	 */
	public static function notify_pdf_error(int $donation_id, string $reason): void {
		$donation = \J7\WpReactPlugin\Models\Donation::get($donation_id);

		if (!$donation) {
			return;
		}

		$subject = \esc_html__('PDF 生成失敗通知', 'wp_donate');
		$message = \sprintf(
			\esc_html__('捐款編號：%s 的 PDF 收據生成失敗。', 'wp_donate'),
			\esc_html($donation->donation_no)
		);
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('失敗原因：%s', 'wp_donate'),
			\esc_html($reason)
		);
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('捐款人：%s', 'wp_donate'),
			\esc_html($donation->donor_name)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款金額：NT$ %s', 'wp_donate'),
			\number_format((float) $donation->amount)
		);

		self::send_error_notification($subject, $message);
	}

	/**
	 * Notify email sending error
	 *
	 * @param string $email_type Email type.
	 * @param int    $donation_id Donation ID.
	 * @param string $recipient Recipient email.
	 * @return void
	 */
	public static function notify_email_error(string $email_type, int $donation_id, string $recipient): void {
		$donation = \J7\WpReactPlugin\Models\Donation::get($donation_id);

		if (!$donation) {
			return;
		}

		$email_type_labels = [
			'payment_success' => \esc_html__('付款成功通知', 'wp_donate'),
			'receipt'        => \esc_html__('收據郵件', 'wp_donate'),
			'admin_notification' => \esc_html__('管理員通知', 'wp_donate'),
		];

		$subject = \sprintf(
			\esc_html__('郵件發送失敗通知：%s', 'wp_donate'),
			$email_type_labels[$email_type] ?? $email_type
		);

		$message = \sprintf(
			\esc_html__('郵件類型：%s', 'wp_donate'),
			$email_type_labels[$email_type] ?? $email_type
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('收件人：%s', 'wp_donate'),
			\esc_html($recipient)
		);
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('捐款編號：%s', 'wp_donate'),
			\esc_html($donation->donation_no)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款人：%s', 'wp_donate'),
			\esc_html($donation->donor_name)
		);

		self::send_error_notification($subject, $message);
	}

	/**
	 * Notify payment processing error
	 *
	 * @param int                  $donation_id Donation ID.
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $payment_data Payment data.
	 * @param string               $reason Error reason.
	 * @return void
	 */
	public static function notify_payment_error(int $donation_id, int $payment_id, array $payment_data, string $reason): void {
		$donation = \J7\WpReactPlugin\Models\Donation::get($donation_id);

		if (!$donation) {
			return;
		}

		$subject = \esc_html__('付款處理失敗通知', 'wp_donate');
		$message = \sprintf(
			\esc_html__('捐款編號：%s 的付款處理失敗。', 'wp_donate'),
			\esc_html($donation->donation_no)
		);
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('失敗原因：%s', 'wp_donate'),
			\esc_html($reason)
		);
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('捐款人：%s', 'wp_donate'),
			\esc_html($donation->donor_name)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款金額：NT$ %s', 'wp_donate'),
			\number_format((float) $donation->amount)
		);

		if (!empty($payment_data)) {
			$message .= '<br><br>';
			$message .= \esc_html__('付款資料：', 'wp_donate');
			$message .= '<pre>' . \esc_html(\wp_json_encode($payment_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
		}

		self::send_error_notification($subject, $message);
	}

	/**
	 * Send error notification to admin
	 *
	 * @param string $subject Email subject.
	 * @param string $message Email message.
	 * @return bool Success or failure.
	 */
	private static function send_error_notification(string $subject, string $message): bool {
		$settings = \get_option('wp_donate_settings', []);
		$admin_emails = $settings['admin_emails'] ?? [];

		if (empty($admin_emails)) {
			// Fallback to site admin email
			$admin_emails = [\get_option('admin_email')];
		}

		if (!\is_array($admin_emails)) {
			$admin_emails = \explode(',', $admin_emails);
		}

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
		];

		$result = true;
		foreach ($admin_emails as $email) {
			$email = \trim($email);
			if (!\is_email($email)) {
				continue;
			}

			$sent = \wp_mail($email, $subject, $message, $headers);

			if (!$sent) {
				\error_log('WP Donate: Failed to send error notification to: ' . $email);
				$result = false;
			}
		}

		return $result;
	}
}
