<?php
/**
 * Email Sender
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Email;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;

if (class_exists('J7\WpReactPlugin\Email\EmailSender')) {
	return;
}

/**
 * Class EmailSender
 */
final class EmailSender {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Maximum retry attempts
	 */
	const MAX_RETRY = 3;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Hook into payment success
		\add_action('wp_donate_payment_success', [__CLASS__, 'send_payment_success_email'], 20, 3);

		// Hook into new donation
		\add_action('wp_donate_payment_success', [__CLASS__, 'send_admin_notification'], 30, 3);

		// Hook into payment success: auto generate PDF receipt & send if need_receipt is positive
		\add_action('wp_donate_payment_success', [__CLASS__, 'auto_generate_and_send_receipt'], 40, 3);

		// Hook into receipt generation
		\add_action('wp_donate_receipt_generated', [__CLASS__, 'send_receipt_email'], 10, 3);
	}

	/**
	 * Send payment success email to donor
	 *
	 * @param int                  $donation_id Donation ID.
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $payment_data Payment data.
	 * @return bool Success or failure.
	 */
	public static function send_payment_success_email(int $donation_id, int $payment_id, array $payment_data): bool {
		$donation = Donation::get($donation_id);

		if (!$donation) {
			return false;
		}

		$to      = $donation->donor_email;
		$subject = \apply_filters('wp_donate_payment_success_email_subject', \esc_html__('捐款成功通知', 'wp_donate'), $donation);
		$message = self::get_payment_success_message($donation);

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . \get_bloginfo('name') . ' <' . \get_option('admin_email') . '>',
		];

		$result = \wp_mail($to, $subject, $message, $headers);

		if (!$result) {
			\error_log('WP Donate: Failed to send payment success email to: ' . $to);
			\do_action('wp_donate_email_failed', 'payment_success', $donation_id, $to);
		}

		return $result;
	}

	/**
	 * Send admin notification for new donation
	 *
	 * @param int                  $donation_id Donation ID.
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $payment_data Payment data.
	 * @return bool Success or failure.
	 */
	public static function send_admin_notification(int $donation_id, int $payment_id, array $payment_data): bool {
		$donation = Donation::get($donation_id);

		if (!$donation) {
			return false;
		}

		$settings = \get_option('wp_donate_settings', []);
		$admin_emails = $settings['admin_emails'] ?? [];

		if (empty($admin_emails)) {
			// Fallback to site admin email
			$admin_emails = [\get_option('admin_email')];
		}

		if (!\is_array($admin_emails)) {
			$admin_emails = \explode(',', $admin_emails);
		}

		$subject = \apply_filters('wp_donate_admin_notification_subject', \esc_html__('新捐款通知', 'wp_donate'), $donation);
		$message = self::get_admin_notification_message($donation);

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
				\error_log('WP Donate: Failed to send admin notification to: ' . $email);
				$result = false;
			}
		}

		return $result;
	}

	/**
	 * Send receipt email to donor
	 *
	 * @param int    $donation_id Donation ID.
	 * @param int    $receipt_id Receipt ID.
	 * @param string $pdf_path PDF file path.
	 * @return bool Success or failure.
	 */
	public static function send_receipt_email(int $donation_id, int $receipt_id, string $pdf_path): bool {
		$donation = Donation::get($donation_id);

		if (!$donation) {
			return false;
		}

		$to      = $donation->donor_email;
		$subject = \apply_filters('wp_donate_receipt_email_subject', \esc_html__('捐款收據', 'wp_donate'), $donation);
		$message = self::get_receipt_email_message($donation, $pdf_path);

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . \get_bloginfo('name') . ' <' . \get_option('admin_email') . '>',
		];

		// Attach PDF
		$attachments = [];
		if (\file_exists($pdf_path)) {
			$attachments[] = $pdf_path;
		}

		$result = \wp_mail($to, $subject, $message, $headers, $attachments);

		if ($result) {
			// Update receipt sent_at
			global $wpdb;
			$table = $wpdb->prefix . 'donation_receipts';
			$wpdb->update(
				$table,
				['sent_at' => \current_time('mysql')],
				['id' => $receipt_id],
				['%s'],
				['%d']
			);
		} else {
			\error_log('WP Donate: Failed to send receipt email to: ' . $to);
			\do_action('wp_donate_email_failed', 'receipt', $donation_id, $to);
		}

		return $result;
	}

	/**
	 * Auto generate PDF receipt and send it if donor requested receipt
	 *
	 * Triggered on payment success. Checks if `need_receipt` is a positive value,
	 * and if so, generates the PDF receipt via PDFGenerator.
	 * PDFGenerator::generate_receipt() will fire `wp_donate_receipt_generated`
	 * which in turn triggers `send_receipt_email()`.
	 *
	 * @param int                  $donation_id Donation ID.
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $payment_data Payment data.
	 * @return void
	 */
	public static function auto_generate_and_send_receipt(int $donation_id, int $payment_id, array $payment_data): void {
		$donation = Donation::get($donation_id);

		if (!$donation) {
			\error_log('WP Donate: auto_generate_and_send_receipt - Donation not found: ' . $donation_id);
			return;
		}

		// Check receipt delivery method (收據寄發)
		// "Electronic" → auto generate PDF and send email
		// "Paper" → just record, do nothing
		$receipt_delivery = \strtolower(\trim($donation->receipt_delivery ?? ''));

		if ($receipt_delivery !== 'electronic') {
			\error_log('WP Donate: auto_generate_and_send_receipt - Receipt delivery is not Electronic (receipt_delivery="' . ($donation->receipt_delivery ?? '') . '"), skipping. Donation ID: ' . $donation_id);
			return;
		}

		\error_log('WP Donate: auto_generate_and_send_receipt - Electronic receipt delivery requested. Generating PDF for donation ID: ' . $donation_id);

		// Generate PDF receipt
		// This will also fire wp_donate_receipt_generated action which triggers send_receipt_email()
		$result = \J7\WpReactPlugin\PDF\PDFGenerator::generate_receipt($donation_id);

		if ($result === false) {
			\error_log('WP Donate: auto_generate_and_send_receipt - PDF generation failed for donation ID: ' . $donation_id);

			// Mark as generation failed in receipt record
			global $wpdb;
			$receipts_table = $wpdb->prefix . 'donation_receipts';
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
					$donation_id
				)
			);
			if ($existing) {
				$wpdb->update(
					$receipts_table,
					['status' => 'generation_failed', 'updated_at' => \current_time('mysql')],
					['id' => $existing->id]
				);
			}

			// Notify admin about the failure
			\do_action('wp_donate_receipt_generation_failed', $donation_id);
		} else {
			\error_log('WP Donate: auto_generate_and_send_receipt - PDF generated and receipt email triggered for donation ID: ' . $donation_id);
		}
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
			'是', '要', '需要', '同意', '確認', '願意',
		];

		return \in_array($value, $positive_values, true);
	}

	/**
	 * Retry sending email
	 *
	 * @param string $email_type Email type.
	 * @param int    $donation_id Donation ID.
	 * @param string $recipient Recipient email.
	 * @param int    $attempt Current attempt number.
	 * @return bool Success or failure.
	 */
	public static function retry_send_email(string $email_type, int $donation_id, string $recipient, int $attempt = 1): bool {
		if ($attempt > self::MAX_RETRY) {
			\error_log("WP Donate: Max retry attempts reached for {$email_type} email to {$recipient}");
			return false;
		}

		$donation = Donation::get($donation_id);

		if (!$donation) {
			return false;
		}

		switch ($email_type) {
			case 'payment_success':
				return self::send_payment_success_email($donation_id, 0, []);
			case 'receipt':
				// Get receipt ID
				global $wpdb;
				$table = $wpdb->prefix . 'donation_receipts';
				$receipt = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
						$donation_id
					)
				);
				if ($receipt) {
					$pdf_path = \str_replace(\wp_upload_dir()['baseurl'], \wp_upload_dir()['basedir'], $receipt->pdf_url);
					return self::send_receipt_email($donation_id, $receipt->id, $pdf_path);
				}
				break;
		}

		return false;
	}

	/**
	 * Get payment success email message
	 *
	 * @param object $donation Donation object.
	 * @return string Email message.
	 */
	private static function get_payment_success_message(object $donation): string {
		$message = \sprintf(
			\esc_html__('親愛的 %s，', 'wp_donate'),
			\esc_html($donation->donor_name)
		);
		$message .= '<br><br>';
		$message .= \esc_html__('感謝您的捐款！', 'wp_donate');
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('捐款編號：%s', 'wp_donate'),
			\esc_html($donation->donation_no)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款金額：NT$ %s', 'wp_donate'),
			\number_format((float) $donation->amount)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款日期：%s', 'wp_donate'),
			\esc_html($donation->donation_date)
		);
		$message .= '<br><br>';
		$message .= \esc_html__('您的收據將於稍後寄送至您的 Email。', 'wp_donate');
		$message .= '<br><br>';
		$message .= \esc_html__('再次感謝您的支持！', 'wp_donate');

		return \apply_filters('wp_donate_payment_success_email_message', $message, $donation);
	}

	/**
	 * Get admin notification message
	 *
	 * @param object $donation Donation object.
	 * @return string Email message.
	 */
	private static function get_admin_notification_message(object $donation): string {
		$message = \esc_html__('收到新的捐款：', 'wp_donate');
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
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('Email：%s', 'wp_donate'),
			\esc_html($donation->donor_email)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款金額：NT$ %s', 'wp_donate'),
			\number_format((float) $donation->amount)
		);
		$message .= '<br>';
		$message .= \sprintf(
			\esc_html__('捐款日期：%s', 'wp_donate'),
			\esc_html($donation->donation_date)
		);

		return \apply_filters('wp_donate_admin_notification_message', $message, $donation);
	}

	/**
	 * Get receipt email message
	 *
	 * @param object $donation Donation object.
	 * @param string $pdf_path PDF file path.
	 * @return string Email message.
	 */
	private static function get_receipt_email_message(object $donation, string $pdf_path): string {
		$pdf_url = \str_replace(\wp_upload_dir()['basedir'], \wp_upload_dir()['baseurl'], $pdf_path);

		$message = \sprintf(
			\esc_html__('親愛的 %s，', 'wp_donate'),
			\esc_html($donation->donor_name)
		);
		$message .= '<br><br>';
		$message .= \esc_html__('感謝您的捐款！', 'wp_donate');
		$message .= '<br><br>';
		$message .= \esc_html__('您的捐款收據已生成，請參閱附件。', 'wp_donate');
		$message .= '<br><br>';
		$message .= \sprintf(
			\esc_html__('您也可以點擊以下連結下載收據：', 'wp_donate')
		);
		$message .= '<br>';
		$message .= '<a href="' . \esc_url($pdf_url) . '">' . \esc_html__('下載收據', 'wp_donate') . '</a>';
		$message .= '<br><br>';
		$message .= \esc_html__('再次感謝您的支持！', 'wp_donate');

		return \apply_filters('wp_donate_receipt_email_message', $message, $donation, $pdf_path);
	}
}
