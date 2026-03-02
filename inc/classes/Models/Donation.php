<?php
/**
 * Donation Model
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Models;

if (class_exists('J7\WpReactPlugin\Models\Donation')) {
	return;
}

/**
 * Class Donation
 */
final class Donation {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Valid status values
	 */
	const STATUS_PENDING   = 'pending';
	const STATUS_PAID      = 'paid';
	const STATUS_FAILED    = 'failed';
	const STATUS_REFUNDED  = 'refunded';
	const STATUS_CANCELLED = 'cancelled';

	/**
	 * Valid status list
	 */
	const VALID_STATUSES = [
		self::STATUS_PENDING,
		self::STATUS_PAID,
		self::STATUS_FAILED,
		self::STATUS_REFUNDED,
		self::STATUS_CANCELLED,
	];

	/**
	 * Table name
	 *
	 * @return string
	 */
	private static function get_table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'donations';
	}

	/**
	 * Generate donation number
	 *
	 * @return string
	 */
	public static function generate_donation_no(): string {
		$date = \date('Ymd');
		$time = \time();

		// Check if test mode is enabled
		$settings  = \get_option('wp_donate_settings', []);
		$test_mode = !empty($settings['test_mode']) && $settings['test_mode'] === '1';
		$prefix    = $test_mode ? 'T_DN' : 'DN';

		// Get last donation number for today
		// 注意：使用底線（_）而不是連字號（-），以符合藍新金流的 MerchantOrderNo 格式要求
		global $wpdb;
		$table = self::get_table_name();
		$last_no = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT donation_no FROM {$table} WHERE donation_no LIKE %s ORDER BY id DESC LIMIT 1",
				$prefix . $date . '_%'
			)
		);

		if ($last_no) {
			// Extract sequence number - get the last segment after the last underscore
			$last_underscore_pos = \strrpos($last_no, '_');
			$seq = $last_underscore_pos !== false ? (int) \substr($last_no, $last_underscore_pos + 1) : 0;
			$seq++;
		} else {
			$seq = 1;
		}

		$seq_str = \str_pad((string) $seq, 6, '0', STR_PAD_LEFT);

		// 使用底線（_）而不是連字號（-），符合藍新金流 MerchantOrderNo 格式要求
		return $prefix . $date . '_' . $seq_str;
	}

	/**
	 * Create donation
	 *
	 * @param array<string, mixed> $data Donation data.
	 * @return int|false Donation ID or false on failure.
	 */
	public static function create(array $data) {
		global $wpdb;

		$table = self::get_table_name();
		$now   = \current_time('mysql');

		// Validate status
		$status = $data['status'] ?? self::STATUS_PENDING;
		if (!\in_array($status, self::VALID_STATUSES, true)) {
			$status = self::STATUS_PENDING;
		}

		// Generate donation number if not provided
		if (empty($data['donation_no'])) {
			$data['donation_no'] = self::generate_donation_no();
		}

		// Prepare data
		$insert_data = [
			'donation_no'        => \sanitize_text_field($data['donation_no']),
			'site_id'            => $data['site_id'] ?? 1,
			'form_id'            => (int) ($data['form_id'] ?? 0),
			'entry_id'           => isset($data['entry_id']) ? (int) $data['entry_id'] : null,
			'donor_name'         => \sanitize_text_field($data['donor_name'] ?? ''),
			'donor_email'        => \sanitize_email($data['donor_email'] ?? ''),
			'tax_id'             => isset($data['tax_id']) ? \sanitize_text_field($data['tax_id']) : null,
			'amount'             => (int) ($data['amount'] ?? 0),
			'currency'           => \sanitize_text_field($data['currency'] ?? 'TWD'),
			'donation_date'      => $data['donation_date'] ?? $now,
			'status'             => $status,
			'purpose'            => isset($data['purpose']) ? \sanitize_text_field($data['purpose']) : null,
			'note'               => isset($data['note']) ? \sanitize_textarea_field($data['note']) : null,
			'user_id'            => isset($data['user_id']) ? (int) $data['user_id'] : null,
			'ip'                 => isset($data['ip']) && !empty($data['ip']) ? \inet_pton((string) $data['ip']) : null,
			'user_agent'         => isset($data['user_agent']) ? \sanitize_text_field($data['user_agent']) : null,
			'interaction_method' => isset($data['interaction_method']) ? \sanitize_text_field($data['interaction_method']) : null,
			'need_receipt'       => isset($data['need_receipt']) ? \sanitize_text_field($data['need_receipt']) : null,
			'anonymous_credit'   => isset($data['anonymous_credit']) ? \sanitize_text_field($data['anonymous_credit']) : null,
			'mobile_phone'       => isset($data['mobile_phone']) ? \sanitize_text_field($data['mobile_phone']) : null,
			'upload_tax_bureau'  => isset($data['upload_tax_bureau']) ? \sanitize_text_field($data['upload_tax_bureau']) : null,
			'join_member'        => isset($data['join_member']) ? \sanitize_text_field($data['join_member']) : null,
			'id_number'          => isset($data['id_number']) ? \sanitize_text_field($data['id_number']) : null,
			'personal_id'        => isset($data['personal_id']) ? \sanitize_text_field($data['personal_id']) : null,
			'company_id'         => isset($data['company_id']) ? \sanitize_text_field($data['company_id']) : null,
			'identity_type'      => isset($data['identity_type']) ? \sanitize_text_field($data['identity_type']) : null,
			'receipt_delivery'   => isset($data['receipt_delivery']) ? \sanitize_text_field($data['receipt_delivery']) : null,
			'gender'             => isset($data['gender']) ? \sanitize_text_field($data['gender']) : null,
			'birthday'           => isset($data['birthday']) ? \sanitize_text_field($data['birthday']) : null,
			'contact_address'    => isset($data['contact_address']) ? \sanitize_text_field($data['contact_address']) : null,
			'occupation'         => isset($data['occupation']) ? \sanitize_text_field($data['occupation']) : null,
			'marital_status'     => isset($data['marital_status']) ? \sanitize_text_field($data['marital_status']) : null,
			'identity'           => isset($data['identity']) ? \sanitize_text_field($data['identity']) : null,
			'subscription_id'    => isset($data['subscription_id']) ? (int) $data['subscription_id'] : null,
			'is_recurring'       => !empty($data['is_recurring']) ? 1 : 0,
			'created_at'         => $data['created_at'] ?? $now,
			'updated_at'         => $now,
		];

		// Validate required fields
		if (empty($insert_data['donor_name']) || empty($insert_data['donor_email']) || empty($insert_data['amount'])) {
			\error_log('WP Donate: Donation validation failed - donor_name: ' . ($insert_data['donor_name'] ?? 'empty') . ', donor_email: ' . ($insert_data['donor_email'] ?? 'empty') . ', amount: ' . ($insert_data['amount'] ?? 'empty'));
			return false;
		}

		// Note: tax_id field is now used to store receipt_title (收據抬頭), not tax ID
		// It can be any text, not limited to 8 digits
		// No validation needed for receipt_title format

		$result = $wpdb->insert($table, $insert_data);

		if ($result === false) {
			\error_log('WP Donate: Database insert failed. Error: ' . $wpdb->last_error);
			\error_log('WP Donate: Insert data: ' . \wp_json_encode($insert_data));
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get donation by ID
	 *
	 * @param int $id Donation ID.
	 * @return object|null Donation object or null.
	 */
	public static function get(int $id) {
		global $wpdb;

		$table = self::get_table_name();

		$donation = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d",
				$id
			)
		);

		if (!$donation) {
			return null;
		}

		// Convert IP from binary to string
		if (!empty($donation->ip)) {
			$donation->ip = \inet_ntop($donation->ip);
		}

		return $donation;
	}

	/**
	 * Get donation by donation number
	 *
	 * @param string $donation_no Donation number.
	 * @return object|null Donation object or null.
	 */
	public static function get_by_donation_no(string $donation_no) {
		global $wpdb;

		$table = self::get_table_name();

		$donation = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE donation_no = %s",
				$donation_no
			)
		);

		if (!$donation) {
			return null;
		}

		// Convert IP from binary to string
		if (!empty($donation->ip)) {
			$donation->ip = \inet_ntop($donation->ip);
		}

		return $donation;
	}

	/**
	 * Update donation
	 *
	 * @param int                  $id Donation ID.
	 * @param array<string, mixed> $data Update data.
	 * @return bool Success or failure.
	 */
	public static function update(int $id, array $data): bool {
		global $wpdb;

		$table = self::get_table_name();
		$now   = \current_time('mysql');

		// Prepare update data
		$update_data = [];

		if (isset($data['status'])) {
			$status = $data['status'];
			if (\in_array($status, self::VALID_STATUSES, true)) {
				$update_data['status'] = $status;
			}
		}

		if (isset($data['donor_name'])) {
			$update_data['donor_name'] = \sanitize_text_field($data['donor_name']);
		}

		if (isset($data['donor_email'])) {
			$update_data['donor_email'] = \sanitize_email($data['donor_email']);
		}

		if (isset($data['tax_id'])) {
			// Note: tax_id field is now used to store receipt_title (收據抬頭), not tax ID
			// It can be any text, not limited to 8 digits
			$tax_id = \sanitize_text_field($data['tax_id']);
			$update_data['tax_id'] = empty($tax_id) ? null : $tax_id;
		}

		if (isset($data['amount'])) {
			$update_data['amount'] = (int) $data['amount'];
		}

		if (isset($data['donation_date'])) {
			$update_data['donation_date'] = $data['donation_date'];
		}

		if (isset($data['purpose'])) {
			$update_data['purpose'] = \sanitize_text_field($data['purpose']);
		}

		if (isset($data['note'])) {
			$update_data['note'] = \sanitize_textarea_field($data['note']);
		}

		if (isset($data['interaction_method'])) {
			$update_data['interaction_method'] = \sanitize_text_field($data['interaction_method']);
		}

		if (isset($data['need_receipt'])) {
			$update_data['need_receipt'] = \sanitize_text_field($data['need_receipt']);
		}

		if (isset($data['anonymous_credit'])) {
			$update_data['anonymous_credit'] = \sanitize_text_field($data['anonymous_credit']);
		}

		if (isset($data['mobile_phone'])) {
			$update_data['mobile_phone'] = \sanitize_text_field($data['mobile_phone']);
		}

		if (isset($data['upload_tax_bureau'])) {
			$update_data['upload_tax_bureau'] = \sanitize_text_field($data['upload_tax_bureau']);
		}

		if (isset($data['join_member'])) {
			$update_data['join_member'] = \sanitize_text_field($data['join_member']);
		}

		if (isset($data['id_number'])) {
			$update_data['id_number'] = \sanitize_text_field($data['id_number']);
		}

		if (isset($data['personal_id'])) {
			$update_data['personal_id'] = \sanitize_text_field($data['personal_id']);
		}

		if (isset($data['company_id'])) {
			$update_data['company_id'] = \sanitize_text_field($data['company_id']);
		}

		if (isset($data['identity_type'])) {
			$update_data['identity_type'] = \sanitize_text_field($data['identity_type']);
		}

		if (isset($data['receipt_delivery'])) {
			$update_data['receipt_delivery'] = \sanitize_text_field($data['receipt_delivery']);
		}

		if (isset($data['gender'])) {
			$update_data['gender'] = \sanitize_text_field($data['gender']);
		}

		if (isset($data['birthday'])) {
			$update_data['birthday'] = \sanitize_text_field($data['birthday']);
		}

		if (isset($data['contact_address'])) {
			$update_data['contact_address'] = \sanitize_text_field($data['contact_address']);
		}

		if (isset($data['occupation'])) {
			$update_data['occupation'] = \sanitize_text_field($data['occupation']);
		}

		if (isset($data['marital_status'])) {
			$update_data['marital_status'] = \sanitize_text_field($data['marital_status']);
		}

		if (isset($data['identity'])) {
			$update_data['identity'] = \sanitize_text_field($data['identity']);
		}

		if (isset($data['user_id'])) {
			$update_data['user_id'] = (int) $data['user_id'];
		}

		if (isset($data['subscription_id'])) {
			$update_data['subscription_id'] = (int) $data['subscription_id'];
		}

		if (isset($data['is_recurring'])) {
			$update_data['is_recurring'] = !empty($data['is_recurring']) ? 1 : 0;
		}

		// Always update updated_at
		$update_data['updated_at'] = $now;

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
	 * Delete donation
	 *
	 * @param int $id Donation ID.
	 * @return bool Success or failure.
	 */
	public static function delete(int $id): bool {
		global $wpdb;

		$table = self::get_table_name();

		$result = $wpdb->delete(
			$table,
			['id' => $id],
			['%d']
		);

		return $result !== false;
	}

	/**
	 * Get donations with filters
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<object> Array of donation objects.
	 */
	public static function query(array $args = []): array {
		global $wpdb;

		$table = self::get_table_name();

		$defaults = [
			'status'           => '',
			'form_id'          => 0,
			'date_from'        => '',
			'date_to'          => '',
			'amount_min'       => 0,
			'amount_max'       => 0,
			'donor_email'      => '',
			'donor_name'       => '',
			'interaction_method' => '',
			'gender'           => '',
			'birthday_from'    => '',
			'birthday_to'      => '',
			'occupation'       => '',
			'marital_status'   => '',
			'receipt_delivery' => '',
			'upload_tax_bureau' => '',
			'orderby'          => 'donation_date',
			'order'            => 'DESC',
			'limit'            => 100,
			'offset'           => 0,
		];

		$args = \wp_parse_args($args, $defaults);

		$where   = ['1=1'];
		$prepare = [];

		if (!empty($args['status'])) {
			$where[]   = 'status = %s';
			$prepare[] = $args['status'];
		}

		if (!empty($args['form_id'])) {
			$where[]   = 'form_id = %d';
			$prepare[] = (int) $args['form_id'];
		}

		if (!empty($args['date_from'])) {
			$where[]   = 'donation_date >= %s';
			$prepare[] = $args['date_from'];
		}

		if (!empty($args['date_to'])) {
			$where[]   = 'donation_date <= %s';
			$prepare[] = $args['date_to'];
		}

		if (!empty($args['amount_min'])) {
			$where[]   = 'amount >= %d';
			$prepare[] = (int) $args['amount_min'];
		}

		if (!empty($args['amount_max'])) {
			$where[]   = 'amount <= %d';
			$prepare[] = (int) $args['amount_max'];
		}

		if (!empty($args['donor_email'])) {
			$where[]   = 'donor_email LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_email']) . '%';
		}

		if (!empty($args['donor_name'])) {
			$where[]   = 'donor_name LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_name']) . '%';
		}

		if (!empty($args['interaction_method'])) {
			$where[]   = 'interaction_method LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['interaction_method']) . '%';
		}

		if (!empty($args['gender'])) {
			$where[]   = 'gender = %s';
			$prepare[] = $args['gender'];
		}

		if (!empty($args['birthday_from'])) {
			$where[]   = 'birthday >= %s';
			$prepare[] = $args['birthday_from'];
		}

		if (!empty($args['birthday_to'])) {
			$where[]   = 'birthday <= %s';
			$prepare[] = $args['birthday_to'];
		}

		if (!empty($args['occupation'])) {
			$where[]   = 'occupation = %s';
			$prepare[] = $args['occupation'];
		}

		if (!empty($args['marital_status'])) {
			$where[]   = 'marital_status = %s';
			$prepare[] = $args['marital_status'];
		}

		if (!empty($args['receipt_delivery'])) {
			$where[]   = 'receipt_delivery = %s';
			$prepare[] = $args['receipt_delivery'];
		}

		if (!empty($args['upload_tax_bureau'])) {
			$where[]   = 'upload_tax_bureau = %s';
			$prepare[] = $args['upload_tax_bureau'];
		}

		$where_clause = \implode(' AND ', $where);

		// Validate orderby
		$allowed_orderby = ['id', 'donation_no', 'donation_date', 'amount', 'status', 'created_at'];
		$orderby         = \in_array($args['orderby'], $allowed_orderby, true) ? $args['orderby'] : 'donation_date';

		// Validate order
		$order = \strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';

		$limit  = (int) $args['limit'];
		$offset = (int) $args['offset'];

		$sql = "SELECT * FROM {$table} WHERE {$where_clause} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$prepare[] = $limit;
		$prepare[] = $offset;

		$results = $wpdb->get_results(
			$wpdb->prepare($sql, ...$prepare)
		);

		// Convert IP from binary to string
		foreach ($results as $donation) {
			if (!empty($donation->ip)) {
				$donation->ip = \inet_ntop($donation->ip);
			}
		}

		return $results;
	}

	/**
	 * Count donations with filters
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int Count.
	 */
	public static function count(array $args = []): int {
		global $wpdb;

		$table = self::get_table_name();

		$defaults = [
			'status'           => '',
			'form_id'          => 0,
			'date_from'        => '',
			'date_to'          => '',
			'amount_min'       => 0,
			'amount_max'       => 0,
			'donor_email'      => '',
			'donor_name'       => '',
			'interaction_method' => '',
			'gender'           => '',
			'birthday_from'    => '',
			'birthday_to'      => '',
			'occupation'       => '',
			'marital_status'   => '',
			'receipt_delivery' => '',
			'upload_tax_bureau' => '',
		];

		$args = \wp_parse_args($args, $defaults);

		$where   = ['1=1'];
		$prepare = [];

		if (!empty($args['status'])) {
			$where[]   = 'status = %s';
			$prepare[] = $args['status'];
		}

		if (!empty($args['form_id'])) {
			$where[]   = 'form_id = %d';
			$prepare[] = (int) $args['form_id'];
		}

		if (!empty($args['date_from'])) {
			$where[]   = 'donation_date >= %s';
			$prepare[] = $args['date_from'];
		}

		if (!empty($args['date_to'])) {
			$where[]   = 'donation_date <= %s';
			$prepare[] = $args['date_to'];
		}

		if (!empty($args['amount_min'])) {
			$where[]   = 'amount >= %d';
			$prepare[] = (int) $args['amount_min'];
		}

		if (!empty($args['amount_max'])) {
			$where[]   = 'amount <= %d';
			$prepare[] = (int) $args['amount_max'];
		}

		if (!empty($args['donor_email'])) {
			$where[]   = 'donor_email LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_email']) . '%';
		}

		if (!empty($args['donor_name'])) {
			$where[]   = 'donor_name LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_name']) . '%';
		}

		if (!empty($args['interaction_method'])) {
			$where[]   = 'interaction_method LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['interaction_method']) . '%';
		}

		if (!empty($args['gender'])) {
			$where[]   = 'gender = %s';
			$prepare[] = $args['gender'];
		}

		if (!empty($args['birthday_from'])) {
			$where[]   = 'birthday >= %s';
			$prepare[] = $args['birthday_from'];
		}

		if (!empty($args['birthday_to'])) {
			$where[]   = 'birthday <= %s';
			$prepare[] = $args['birthday_to'];
		}

		if (!empty($args['occupation'])) {
			$where[]   = 'occupation = %s';
			$prepare[] = $args['occupation'];
		}

		if (!empty($args['marital_status'])) {
			$where[]   = 'marital_status = %s';
			$prepare[] = $args['marital_status'];
		}

		if (!empty($args['receipt_delivery'])) {
			$where[]   = 'receipt_delivery = %s';
			$prepare[] = $args['receipt_delivery'];
		}

		if (!empty($args['upload_tax_bureau'])) {
			$where[]   = 'upload_tax_bureau = %s';
			$prepare[] = $args['upload_tax_bureau'];
		}

		$where_clause = \implode(' AND ', $where);

		$sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_clause}";

		if (!empty($prepare)) {
			$count = $wpdb->get_var($wpdb->prepare($sql, ...$prepare));
		} else {
			$count = $wpdb->get_var($sql);
		}

		return (int) $count;
	}
}
