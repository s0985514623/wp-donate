<?php
/**
 * PDF Generator
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\PDF;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;

if (class_exists('J7\WpReactPlugin\PDF\PDFGenerator')) {
	return;
}

/**
 * Class PDFGenerator
 */
final class PDFGenerator {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * PDF storage directory
	 */
	const PDF_DIR = 'donations';

	/**
	 * Constructor
	 */
	public function __construct() {
		// Hook into payment success to generate PDF
		\add_action('wp_donate_payment_success', [__CLASS__, 'generate_receipt_on_payment_success'], 10, 3);
	}

	/**
	 * Generate receipt PDF on payment success
	 *
	 * @param int                  $donation_id Donation ID.
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $payment_data Payment data.
	 * @return void
	 */
	public static function generate_receipt_on_payment_success(int $donation_id, int $payment_id, array $payment_data): void {
		// Check receipt delivery method — only auto-generate PDF for Electronic receipts
		$donation = Donation::get($donation_id);
		if (!$donation) {
			\error_log('WP Donate: generate_receipt_on_payment_success - Donation not found: ' . $donation_id);
			return;
		}

		$receipt_delivery = \strtolower(\trim($donation->receipt_delivery ?? ''));
		if ($receipt_delivery !== 'electronic') {
			\error_log('WP Donate: generate_receipt_on_payment_success - Receipt delivery is "' . ($donation->receipt_delivery ?? '') . '", skipping PDF generation. Donation ID: ' . $donation_id);
			return;
		}

		// Generate PDF receipt
		$result = self::generate_receipt($donation_id);

		if ($result === false) {
			\error_log('WP Donate: Failed to generate PDF receipt for donation ID: ' . $donation_id);
			\do_action('wp_donate_pdf_generation_failed', $donation_id, 'payment_success_trigger');
		}
	}

	/**
	 * Generate receipt PDF
	 *
	 * @param int $donation_id Donation ID.
	 * @return array<string, mixed>|false Receipt data or false on failure.
	 */
	public static function generate_receipt(int $donation_id) {
		$donation = Donation::get($donation_id);

		if (!$donation) {
			return false;
		}

		// Get active PDF template
		$template = self::get_active_template();

		if (!$template) {
			\error_log('WP Donate: No active PDF template found');
			return false;
		}

		// Check if receipt already exists for this donation
		global $wpdb;
		$receipts_table = $wpdb->prefix . 'donation_receipts';
		$existing_receipt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$receipts_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation_id
			)
		);

		// Use existing receipt number or generate new one
		$receipt_no = $existing_receipt ? $existing_receipt->receipt_no : self::generate_receipt_no($donation_id);

		// Get payment info for payment method
		$payments_table = $wpdb->prefix . 'donation_payments';
		$payment = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$payments_table} WHERE donation_id = %d ORDER BY id DESC LIMIT 1",
				$donation_id
			)
		);

		// 格式化付款日期（年/月/日）
		$donation_date_ts = \strtotime($donation->donation_date);
		$donation_date_str = $donation_date_ts ? \date('Y/m/d', $donation_date_ts) : '';

		// Determine id_number based on identity_type
		$identity_type = \strtolower(\trim($donation->identity_type ?? ''));
		if ($identity_type === 'company') {
			$id_number_value = $donation->company_id ?? $donation->id_number ?? '';
		} else {
			// Default to personal_id (includes 'personal' and any other/empty value)
			$id_number_value = $donation->personal_id ?? $donation->id_number ?? '';
		}

		// Prepare PDF data (field keys match frontend PDF template field definitions)
		$pdf_data = [
			'donor_name'       => $donation->donor_name,
			'id_number'        => $id_number_value, // 根據身分類型取得身分證字號或統一編號
			'donation_purpose' => $donation->purpose ?? '', // 捐款用途
			'payment_method'   => $payment->payment_type ?? '', // 捐款方式
			'amount'           => \number_format((float) $donation->amount), // 捐款金額
			'donation_no'      => $receipt_no, // 收據編號（RC 開頭）
			'donation_date'    => $donation_date_str, // 付款日期
		];

		// Generate PDF file
		$pdf_path = self::create_pdf($template, $pdf_data, $donation, $receipt_no);

		if ($pdf_path === false) {
			return false;
		}

		// Save receipt record
		$receipt_id = self::save_receipt_record($donation_id, (int) $template->id, $receipt_no, $pdf_path);

		if ($receipt_id === false) {
			// Delete generated PDF if receipt record failed
			if (\file_exists($pdf_path)) {
				\unlink($pdf_path);
			}
			return false;
		}

		// Send receipt email
		\do_action('wp_donate_receipt_generated', $donation_id, $receipt_id, $pdf_path);

		return [
			'receipt_id' => $receipt_id,
			'receipt_no' => $receipt_no,
			'pdf_path'   => $pdf_path,
			'pdf_url'    => self::get_pdf_url($pdf_path),
		];
	}

	/**
	 * Get active PDF template
	 *
	 * @return object|null Template object or null.
	 */
	private static function get_active_template() {
		global $wpdb;

		$table = $wpdb->prefix . 'donation_templates';

		$template = $wpdb->get_row(
			"SELECT * FROM {$table} WHERE is_active = 1 ORDER BY id DESC LIMIT 1"
		);

		return $template;
	}

	/**
	 * Generate receipt number
	 *
	 * @param int $donation_id Donation ID.
	 * @return string Receipt number.
	 */
	private static function generate_receipt_no(int $donation_id): string {
		global $wpdb;

		$table = $wpdb->prefix . 'donation_receipts';
		$today = \date('Ymd');
		$prefix = 'RC' . $today . '_';

		// 查詢今天已有的最大流水號
		$last_no = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT receipt_no FROM {$table} WHERE receipt_no LIKE %s ORDER BY receipt_no DESC LIMIT 1",
				$prefix . '%'
			)
		);

		if ($last_no) {
			// 取出最後的序號部分並 +1
			$last_seq = (int) \substr($last_no, \strlen($prefix));
			$seq = $last_seq + 1;
		} else {
			$seq = 1;
		}

		return $prefix . \str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
	}

	/**
	 * Create PDF file
	 *
	 * @param object                $template Template object.
	 * @param array<string, mixed>   $pdf_data PDF data.
	 * @param object                 $donation Donation object.
	 * @param string                 $receipt_no Receipt number.
	 * @return string|false PDF file path or false on failure.
	 */
	private static function create_pdf(object $template, array $pdf_data, object $donation, string $receipt_no) {
		// Get template file path
		$template_file = \get_attached_file($template->file_id);

		if (!$template_file || !\file_exists($template_file)) {
			\error_log('WP Donate: Template file not found: ' . $template->file_id);
			return false;
		}

		// Parse mapping JSON
		$mapping = \json_decode($template->mapping_json, true);

		if (!$mapping || !\is_array($mapping)) {
			\error_log('WP Donate: Invalid mapping JSON for template: ' . $template->id);
			return false;
		}

		// Generate PDF filename
		$filename = self::generate_pdf_filename($donation, $receipt_no);

		// Get upload directory
		$upload_dir = \wp_upload_dir();
		$donations_dir = $upload_dir['basedir'] . '/' . self::PDF_DIR;
		$year_month = \date('Y/m', \strtotime($donation->donation_date));
		$target_dir = $donations_dir . '/' . $year_month;

		// Create directory if not exists
		if (!\file_exists($target_dir)) {
			\wp_mkdir_p($target_dir);
		}

		$pdf_path = $target_dir . '/' . $filename;

		// Use FPDI or similar library to fill PDF
		// For now, we'll use a placeholder - this needs to be implemented with a PDF library
		$result = self::fill_pdf_template($template_file, $pdf_path, $mapping, $pdf_data);

		if ($result === false) {
			\error_log('WP Donate: Failed to fill PDF template');
			return false;
		}

		return $pdf_path;
	}

	/**
	 * Fill PDF template with data
	 *
	 * @param string                $template_path Template file path.
	 * @param string                $output_path Output file path.
	 * @param array<string, mixed>  $mapping Field mapping.
	 * @param array<string, mixed>  $data Data to fill.
	 * @return bool Success or failure.
	 */
	private static function fill_pdf_template(string $template_path, string $output_path, array $mapping, array $data): bool {
		// Check if TCPDF + FPDI are available
		if (!\class_exists('\setasign\Fpdi\Tcpdf\Fpdi')) {
			\error_log('WP Donate: FPDI/TCPDF library not available. Please install via composer: composer require setasign/fpdi tecnickcom/tcpdf');
			return false;
		}

		try {
			// Use TCPDF-based FPDI for CJK (Chinese) font support
			// 'pt' (points) as unit to match frontend pdfjs-dist coordinate system
			$pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'pt');

			// Disable header/footer for clean template overlay
			$pdf->setPrintHeader(false);
			$pdf->setPrintFooter(false);

			// Set auto page break off
			$pdf->SetAutoPageBreak(false, 0);

			// Import template page
			$page_count = $pdf->setSourceFile($template_path);

			for ($page_no = 1; $page_no <= $page_count; $page_no++) {
				$template_id = $pdf->importPage($page_no);
				$size = $pdf->getTemplateSize($template_id);

				$pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
				$pdf->useTemplate($template_id);

				// Fill fields on this page
				foreach ($mapping as $field_key => $field_config) {
					if (!isset($field_config['page']) || $field_config['page'] != $page_no) {
						continue;
					}

					if (!isset($data[$field_key])) {
						continue;
					}

					$value = (string) $data[$field_key];

					// Skip if value is empty for optional fields
					if (empty($value) && \in_array($field_key, ['id_number', 'donation_purpose', 'payment_method', 'donation_date'], true)) {
						continue;
					}

					$x = (float) ($field_config['x'] ?? 0);
					$y = (float) ($field_config['y'] ?? 0);
					$font_size = (float) ($field_config['size'] ?? 12);

					// Use TCPDF built-in CJK font for Chinese character support
					$pdf->SetFont('cid0cs', '', $font_size);

					// Set text color to black
					$pdf->SetTextColor(0, 0, 0);

					// Write text at specified position
					$pdf->SetXY($x, $y);
					$pdf->Cell(0, 0, $value, 0, 0, 'L');
				}
			}

			$pdf->Output($output_path, 'F');

			return true;
		} catch (\Exception $e) {
			\error_log('WP Donate: PDF generation error: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Generate PDF filename
	 *
	 * @param object $donation Donation object.
	 * @param string $receipt_no Receipt number.
	 * @return string Filename.
	 */
	private static function generate_pdf_filename(object $donation, string $receipt_no): string {
		$date = \date('Ymd', \strtotime($donation->donation_date));
		$name = $donation->donor_name;
		$no   = $donation->donation_no;

		// Sanitize filename (remove invalid characters for Windows)
		$name = \preg_replace('/[\/\\\:\*\?"<>\|]/', '_', $name);

		return $date . '_' . $name . '_' . $no . '.pdf';
	}

	/**
	 * Get PDF URL from path
	 *
	 * @param string $pdf_path PDF file path.
	 * @return string PDF URL.
	 */
	private static function get_pdf_url(string $pdf_path): string {
		$upload_dir = \wp_upload_dir();
		$relative_path = \str_replace($upload_dir['basedir'], '', $pdf_path);

		return $upload_dir['baseurl'] . $relative_path;
	}

	/**
	 * Save receipt record
	 *
	 * @param int    $donation_id Donation ID.
	 * @param int    $template_id Template ID.
	 * @param string $receipt_no Receipt number.
	 * @param string $pdf_path PDF file path.
	 * @return int|false Receipt ID or false on failure.
	 */
	private static function save_receipt_record(int $donation_id, int $template_id, string $receipt_no, string $pdf_path) {
		global $wpdb;

		$table = $wpdb->prefix . 'donation_receipts';
		$now   = \current_time('mysql');

		// Calculate PDF hash
		$pdf_hash = \file_exists($pdf_path) ? \hash_file('sha256', $pdf_path) : null;
		$pdf_url  = self::get_pdf_url($pdf_path);

		// Use INSERT ... ON DUPLICATE KEY UPDATE to handle race conditions
		// The table has unique keys on both donation_id (if exists) and receipt_no
		$sql = $wpdb->prepare(
			"INSERT INTO {$table} (donation_id, receipt_no, template_id, pdf_url, pdf_hash, status, generated_at, created_at)
			 VALUES (%d, %s, %d, %s, %s, %s, %s, %s)
			 ON DUPLICATE KEY UPDATE
			   template_id = VALUES(template_id),
			   pdf_url = VALUES(pdf_url),
			   pdf_hash = VALUES(pdf_hash),
			   status = VALUES(status),
			   generated_at = VALUES(generated_at)",
			$donation_id,
			$receipt_no,
			$template_id,
			$pdf_url,
			$pdf_hash,
			'generated',
			$now,
			$now
		);

		$result = $wpdb->query($sql);

		if ($result === false) {
			\error_log('WP Donate: Failed to save receipt record. Error: ' . $wpdb->last_error);
			return false;
		}

		// Get the receipt ID (either newly inserted or existing)
		if ($wpdb->insert_id > 0) {
			return (int) $wpdb->insert_id;
		}

		// If ON DUPLICATE KEY UPDATE was triggered, insert_id might be 0
		// Fetch the existing record ID
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE donation_id = %d AND receipt_no = %s LIMIT 1",
				$donation_id,
				$receipt_no
			)
		);

		return $existing_id ? (int) $existing_id : false;
	}
}
