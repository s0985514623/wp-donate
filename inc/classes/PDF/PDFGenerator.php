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

		// Generate receipt number
		$receipt_no = self::generate_receipt_no($donation_id);

		// Prepare PDF data
		$pdf_data = [
			'donor_name'    => $donation->donor_name,
			'amount'        => $donation->amount,
			'date'          => \date('Y/m/d', \strtotime($donation->donation_date)),
			'email'         => $donation->donor_email,
			'receipt_title' => $donation->tax_id ?? '', // 收據抬頭存儲在 tax_id 欄位
		];

		// Generate PDF file
		$pdf_path = self::create_pdf($template, $pdf_data, $donation, $receipt_no);

		if ($pdf_path === false) {
			return false;
		}

		// Save receipt record
		$receipt_id = self::save_receipt_record($donation_id, $template->id, $receipt_no, $pdf_path);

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
		$date = \date('Ymd');
		$seq  = \str_pad((string) $donation_id, 6, '0', STR_PAD_LEFT);

		return 'RC' . $date . '-' . $seq;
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
		// Check if FPDI is available
		if (!\class_exists('\setasign\Fpdi\Fpdi')) {
			\error_log('WP Donate: FPDI library not available. Please install via composer: composer require setasign/fpdi');
			return false;
		}

		try {
			$pdf = new \setasign\Fpdi\Fpdi();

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

					// Skip if value is empty and field is optional
					if (empty($value) && $field_key === 'receipt_title') {
						continue;
					}

					$x = (float) ($field_config['x'] ?? 0);
					$y = (float) ($field_config['y'] ?? 0);
					$size = (float) ($field_config['size'] ?? 12);
					$font = $field_config['font'] ?? 'NotoSansTC';

					// Set font
					$pdf->SetFont($font, '', $size);

					// Write text
					$pdf->SetXY($x, $y);
					$pdf->Write(0, $value);
				}
			}

			$pdf->Output('F', $output_path);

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

		$insert_data = [
			'donation_id'  => $donation_id,
			'receipt_no'   => $receipt_no,
			'template_id'  => $template_id,
			'pdf_url'      => self::get_pdf_url($pdf_path),
			'pdf_hash'     => $pdf_hash,
			'status'       => 'generated',
			'generated_at' => $now,
			'created_at'   => $now,
		];

		$result = $wpdb->insert($table, $insert_data);

		if ($result === false) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}
}
