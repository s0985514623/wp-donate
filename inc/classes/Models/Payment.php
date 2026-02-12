<?php
/**
 * Payment Model
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Models;

if (class_exists('J7\WpReactPlugin\Models\Payment')) {
	return;
}

/**
 * Class Payment
 */
final class Payment {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Valid status values
	 */
	const STATUS_CREATED   = 'created';
	const STATUS_REDIRECTED = 'redirected';
	const STATUS_PAID      = 'paid';
	const STATUS_FAILED    = 'failed';
	const STATUS_EXPIRED   = 'expired';
	const STATUS_REFUNDED  = 'refunded';

	/**
	 * Valid status list
	 */
	const VALID_STATUSES = [
		self::STATUS_CREATED,
		self::STATUS_REDIRECTED,
		self::STATUS_PAID,
		self::STATUS_FAILED,
		self::STATUS_EXPIRED,
		self::STATUS_REFUNDED,
	];

	/**
	 * Table name
	 *
	 * @return string
	 */
	private static function get_table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'donation_payments';
	}

	/**
	 * Create payment record
	 *
	 * @param array<string, mixed> $data Payment data.
	 * @return int|false Payment ID or false on failure.
	 */
	public static function create(array $data) {
		global $wpdb;

		$table = self::get_table_name();
		$now   = \current_time('mysql');

		// Validate status
		$status = $data['status'] ?? self::STATUS_CREATED;
		if (!\in_array($status, self::VALID_STATUSES, true)) {
			$status = self::STATUS_CREATED;
		}

		// Prepare data
		$insert_data = [
			'donation_id'       => (int) ($data['donation_id'] ?? 0),
			'provider'           => \sanitize_text_field($data['provider'] ?? 'newebpay'),
			'merchant_order_no'  => \sanitize_text_field($data['merchant_order_no'] ?? ''),
			'trade_no'           => isset($data['trade_no']) ? \sanitize_text_field($data['trade_no']) : null,
			'payment_type'       => isset($data['payment_type']) ? \sanitize_text_field($data['payment_type']) : null,
			'amount'             => (int) ($data['amount'] ?? 0),
			'currency'           => \sanitize_text_field($data['currency'] ?? 'TWD'),
			'status'             => $status,
			'paid_at'            => isset($data['paid_at']) ? $data['paid_at'] : null,
			'failure_reason'     => isset($data['failure_reason']) ? \sanitize_textarea_field($data['failure_reason']) : null,
			'raw_request'        => isset($data['raw_request']) ? \maybe_serialize($data['raw_request']) : null,
			'created_at'         => $data['created_at'] ?? $now,
		];

		// Validate required fields
		if (empty($insert_data['donation_id']) || empty($insert_data['merchant_order_no']) || empty($insert_data['amount'])) {
			return false;
		}

		$result = $wpdb->insert($table, $insert_data);

		if ($result === false) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get payment by ID
	 *
	 * @param int $id Payment ID.
	 * @return object|null Payment object or null.
	 */
	public static function get(int $id) {
		global $wpdb;

		$table = self::get_table_name();

		$payment = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d",
				$id
			)
		);

		if ($payment && !empty($payment->raw_request)) {
			$payment->raw_request = \maybe_unserialize($payment->raw_request);
		}

		return $payment;
	}

	/**
	 * Get payment by merchant order number
	 *
	 * @param string $merchant_order_no Merchant order number.
	 * @param string $provider Provider name.
	 * @return object|null Payment object or null.
	 */
	public static function get_by_merchant_order_no(string $merchant_order_no, string $provider = 'newebpay') {
		global $wpdb;

		$table = self::get_table_name();

		$payment = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE provider = %s AND merchant_order_no = %s",
				$provider,
				$merchant_order_no
			)
		);

		if ($payment && !empty($payment->raw_request)) {
			$payment->raw_request = \maybe_unserialize($payment->raw_request);
		}

		return $payment;
	}

	/**
	 * Update payment
	 *
	 * @param int                  $id Payment ID.
	 * @param array<string, mixed> $data Update data.
	 * @return bool Success or failure.
	 */
	public static function update(int $id, array $data): bool {
		global $wpdb;

		$table = self::get_table_name();

		// Prepare update data
		$update_data = [];

		if (isset($data['status'])) {
			$status = $data['status'];
			if (\in_array($status, self::VALID_STATUSES, true)) {
				$update_data['status'] = $status;
			}
		}

		if (isset($data['trade_no'])) {
			$update_data['trade_no'] = \sanitize_text_field($data['trade_no']);
		}

		if (isset($data['payment_type'])) {
			$update_data['payment_type'] = \sanitize_text_field($data['payment_type']);
		}

		if (isset($data['paid_at'])) {
			$update_data['paid_at'] = $data['paid_at'];
		}

		if (isset($data['failure_reason'])) {
			$update_data['failure_reason'] = \sanitize_textarea_field($data['failure_reason']);
		}

		if (isset($data['raw_request'])) {
			$update_data['raw_request'] = \maybe_serialize($data['raw_request']);
		}

		if (empty($update_data)) {
			return false;
		}

		$result = $wpdb->update(
			$table,
			$update_data,
			['id' => $id],
			null,
			['%d']
		);

		return $result !== false;
	}

	/**
	 * Update or create payment by merchant order number
	 *
	 * @param array<string, mixed> $data Payment data.
	 * @return int|false Payment ID or false on failure.
	 */
	public static function update_or_create(array $data) {
		$merchant_order_no = $data['merchant_order_no'] ?? '';
		$provider          = $data['provider'] ?? 'newebpay';

		if (empty($merchant_order_no)) {
			return false;
		}

		$existing = self::get_by_merchant_order_no($merchant_order_no, $provider);

		if ($existing) {
			// Update existing payment
			$updated = self::update((int) $existing->id, $data);
			return $updated ? (int) $existing->id : false;
		}

		// Create new payment
		return self::create($data);
	}
}
