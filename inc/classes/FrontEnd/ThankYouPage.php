<?php
/**
 * Thank You Page Handler
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\FrontEnd;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;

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
		\add_action('template_redirect', [__CLASS__, 'handle_page']);
	}

	/**
	 * Handle thank you page and failure page
	 *
	 * @return void
	 */
	public static function handle_page(): void {
		$settings = \get_option('wp_donate_settings', []);
		$success_url = $settings['success_page_url'] ?? '';
		$failure_url = $settings['failure_page_url'] ?? '';

		$current_url = \home_url(\add_query_arg([], \remove_query_arg([])));

		// Check if current page is success or failure page
		$is_success_page = !empty($success_url) && \strpos($current_url, \parse_url($success_url, PHP_URL_PATH)) !== false;
		$is_failure_page = !empty($failure_url) && \strpos($current_url, \parse_url($failure_url, PHP_URL_PATH)) !== false;

		if (!$is_success_page && !$is_failure_page) {
			return;
		}

		// Get parameters from POST or GET
		$donation_no = $_POST['donation_no'] ?? $_GET['donation_no'] ?? '';
		$status      = $_POST['status'] ?? $_GET['status'] ?? '';

		if (empty($donation_no)) {
			return;
		}

		// Get donation data
		$donation = Donation::get_by_donation_no($donation_no);

		if (!$donation) {
			return;
		}

		// Get receipt info
		global $wpdb;
		$receipts_table = $wpdb->prefix . 'donation_receipts';
		$receipt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation->id
			)
		);

		// Get payment info for failure reason
		$failure_reason = '';
		if ($is_failure_page) {
			$payments_table = $wpdb->prefix . 'donation_payments';
			$payment = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$payments_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
					$donation->id
				)
			);
			if ($payment && !empty($payment->failure_reason)) {
				$failure_reason = $payment->failure_reason;
			}
		}

		// Store data for frontend display
		\wp_localize_script(
			Plugin::$kebab,
			'wp_donate_page_data',
			[
				'donation'      => [
					'donation_no' => $donation->donation_no,
					'donor_name'  => $donation->donor_name,
					'email'       => $donation->donor_email,
					'amount'      => $donation->amount,
					'status'      => $status ?: ($is_success_page ? 'success' : 'failed'),
				],
				'receipt'       => $receipt ? [
					'receipt_no' => $receipt->receipt_no,
					'pdf_url'    => $receipt->pdf_url,
					'status'     => $receipt->status,
				] : null,
				'failure_reason' => $failure_reason,
				'is_success'     => $is_success_page,
				'is_failure'     => $is_failure_page,
			]
		);
	}
}
