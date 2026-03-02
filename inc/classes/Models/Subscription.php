<?php
/**
 * Subscription Model
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Models;

if (class_exists('J7\WpReactPlugin\Models\Subscription')) {
	return;
}

/**
 * Class Subscription
 */
final class Subscription {
	use \J7\WpUtils\Traits\SingletonTrait;

	const STATUS_PENDING    = 'pending';
	const STATUS_ACTIVE     = 'active';
	const STATUS_SUSPENDED  = 'suspended';
	const STATUS_TERMINATED = 'terminated';
	const STATUS_EXPIRED    = 'expired';

	const VALID_STATUSES = [
		self::STATUS_PENDING,
		self::STATUS_ACTIVE,
		self::STATUS_SUSPENDED,
		self::STATUS_TERMINATED,
		self::STATUS_EXPIRED,
	];

	/**
	 * @return string
	 */
	private static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'donation_subscriptions';
	}

	/**
	 * Generate subscription number: SUB{YYYYMMDD}_{000001}
	 *
	 * @return string
	 */
	public static function generate_subscription_no(): string {
		$date = \date('Ymd');

		$settings  = \get_option('wp_donate_settings', []);
		$test_mode = !empty($settings['test_mode']) && $settings['test_mode'] === '1';
		$prefix    = $test_mode ? 'T_SUB' : 'SUB';

		global $wpdb;
		$table   = self::get_table_name();
		$last_no = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT subscription_no FROM {$table} WHERE subscription_no LIKE %s ORDER BY id DESC LIMIT 1",
				$prefix . $date . '_%'
			)
		);

		if ($last_no) {
			$last_underscore_pos = \strrpos($last_no, '_');
			$seq = $last_underscore_pos !== false ? (int) \substr($last_no, $last_underscore_pos + 1) : 0;
			$seq++;
		} else {
			$seq = 1;
		}

		return $prefix . $date . '_' . \str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return int|false
	 */
	public static function create(array $data) {
		global $wpdb;

		$table = self::get_table_name();
		$now   = \current_time('mysql');

		$status = $data['status'] ?? self::STATUS_PENDING;
		if (!\in_array($status, self::VALID_STATUSES, true)) {
			$status = self::STATUS_PENDING;
		}

		if (empty($data['subscription_no'])) {
			$data['subscription_no'] = self::generate_subscription_no();
		}

		$insert_data = [
			'subscription_no'    => \sanitize_text_field($data['subscription_no']),
			'period_no'          => isset($data['period_no']) ? \sanitize_text_field($data['period_no']) : null,
			'mer_order_no'       => \sanitize_text_field($data['mer_order_no'] ?? ''),
			'donor_name'         => \sanitize_text_field($data['donor_name'] ?? ''),
			'donor_email'        => \sanitize_email($data['donor_email'] ?? ''),
			'amount'             => (int) ($data['amount'] ?? 0),
			'currency'           => \sanitize_text_field($data['currency'] ?? 'TWD'),
			'period_type'        => \sanitize_text_field($data['period_type'] ?? 'M'),
			'period_point'       => \sanitize_text_field($data['period_point'] ?? '01'),
			'period_start_type'  => (int) ($data['period_start_type'] ?? 2),
			'period_times'       => (int) ($data['period_times'] ?? 0),
			'executed_times'     => (int) ($data['executed_times'] ?? 0),
			'status'             => $status,
			'form_id'            => (int) ($data['form_id'] ?? 0),
			'entry_id'           => isset($data['entry_id']) ? (int) $data['entry_id'] : null,
			'user_id'            => isset($data['user_id']) ? (int) $data['user_id'] : null,
			'first_donation_id'  => isset($data['first_donation_id']) ? (int) $data['first_donation_id'] : null,
			'note'               => isset($data['note']) ? \sanitize_textarea_field($data['note']) : null,
			'raw_create_response' => isset($data['raw_create_response']) ? \maybe_serialize($data['raw_create_response']) : null,
			'created_at'         => $data['created_at'] ?? $now,
			'updated_at'         => $now,
		];

		if (empty($insert_data['donor_name']) || empty($insert_data['donor_email']) || empty($insert_data['amount'])) {
			\error_log('WP Donate: Subscription validation failed');
			return false;
		}

		$result = $wpdb->insert($table, $insert_data);
		if ($result === false) {
			\error_log('WP Donate: Subscription insert failed: ' . $wpdb->last_error);
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param int $id
	 * @return object|null
	 */
	public static function get(int $id) {
		global $wpdb;
		$table = self::get_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id)
		);

		if ($row && !empty($row->raw_create_response)) {
			$row->raw_create_response = \maybe_unserialize($row->raw_create_response);
		}

		return $row;
	}

	/**
	 * @param string $subscription_no
	 * @return object|null
	 */
	public static function get_by_subscription_no(string $subscription_no) {
		global $wpdb;
		$table = self::get_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM {$table} WHERE subscription_no = %s", $subscription_no)
		);

		if ($row && !empty($row->raw_create_response)) {
			$row->raw_create_response = \maybe_unserialize($row->raw_create_response);
		}

		return $row;
	}

	/**
	 * @param string $period_no
	 * @return object|null
	 */
	public static function get_by_period_no(string $period_no) {
		global $wpdb;
		$table = self::get_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM {$table} WHERE period_no = %s", $period_no)
		);

		if ($row && !empty($row->raw_create_response)) {
			$row->raw_create_response = \maybe_unserialize($row->raw_create_response);
		}

		return $row;
	}

	/**
	 * @param string $mer_order_no
	 * @return object|null
	 */
	public static function get_by_mer_order_no(string $mer_order_no) {
		global $wpdb;
		$table = self::get_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM {$table} WHERE mer_order_no = %s", $mer_order_no)
		);

		if ($row && !empty($row->raw_create_response)) {
			$row->raw_create_response = \maybe_unserialize($row->raw_create_response);
		}

		return $row;
	}

	/**
	 * @param int                  $id
	 * @param array<string, mixed> $data
	 * @return bool
	 */
	public static function update(int $id, array $data): bool {
		global $wpdb;

		$table       = self::get_table_name();
		$now         = \current_time('mysql');
		$update_data = [];

		$text_fields = [
			'period_no', 'donor_name', 'donor_email', 'currency',
			'period_type', 'period_point', 'note',
		];
		foreach ($text_fields as $field) {
			if (isset($data[$field])) {
				$update_data[$field] = \sanitize_text_field($data[$field]);
			}
		}

		$int_fields = [
			'amount', 'period_start_type', 'period_times', 'executed_times',
			'form_id', 'entry_id', 'user_id', 'first_donation_id',
		];
		foreach ($int_fields as $field) {
			if (isset($data[$field])) {
				$update_data[$field] = (int) $data[$field];
			}
		}

		if (isset($data['status']) && \in_array($data['status'], self::VALID_STATUSES, true)) {
			$update_data['status'] = $data['status'];
		}

		if (isset($data['raw_create_response'])) {
			$update_data['raw_create_response'] = \maybe_serialize($data['raw_create_response']);
		}

		$update_data['updated_at'] = $now;

		if (count($update_data) <= 1) {
			return false;
		}

		$result = $wpdb->update($table, $update_data, ['id' => $id], null, ['%d']);
		return $result !== false;
	}

	/**
	 * Increment executed_times by 1
	 *
	 * @param int $id
	 * @return bool
	 */
	public static function increment_executed_times(int $id): bool {
		global $wpdb;
		$table = self::get_table_name();
		$now   = \current_time('mysql');

		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET executed_times = executed_times + 1, updated_at = %s WHERE id = %d",
				$now,
				$id
			)
		);

		return $result !== false;
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<object>
	 */
	public static function query(array $args = []): array {
		global $wpdb;

		$table = self::get_table_name();

		$defaults = [
			'status'      => '',
			'donor_email' => '',
			'donor_name'  => '',
			'date_from'   => '',
			'date_to'     => '',
			'orderby'     => 'created_at',
			'order'       => 'DESC',
			'limit'       => 100,
			'offset'      => 0,
		];

		$args    = \wp_parse_args($args, $defaults);
		$where   = ['1=1'];
		$prepare = [];

		if (!empty($args['status'])) {
			$where[]   = 'status = %s';
			$prepare[] = $args['status'];
		}

		if (!empty($args['donor_email'])) {
			$where[]   = 'donor_email LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_email']) . '%';
		}

		if (!empty($args['donor_name'])) {
			$where[]   = 'donor_name LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_name']) . '%';
		}

		if (!empty($args['date_from'])) {
			$where[]   = 'created_at >= %s';
			$prepare[] = $args['date_from'];
		}

		if (!empty($args['date_to'])) {
			$where[]   = 'created_at <= %s';
			$prepare[] = $args['date_to'];
		}

		$where_clause = \implode(' AND ', $where);

		$allowed_orderby = ['id', 'subscription_no', 'amount', 'status', 'created_at', 'executed_times'];
		$orderby = \in_array($args['orderby'], $allowed_orderby, true) ? $args['orderby'] : 'created_at';
		$order   = \strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
		$limit   = (int) $args['limit'];
		$offset  = (int) $args['offset'];

		$sql       = "SELECT * FROM {$table} WHERE {$where_clause} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$prepare[] = $limit;
		$prepare[] = $offset;

		$results = $wpdb->get_results($wpdb->prepare($sql, ...$prepare));

		foreach ($results as $row) {
			if (!empty($row->raw_create_response)) {
				$row->raw_create_response = \maybe_unserialize($row->raw_create_response);
			}
		}

		return $results;
	}

	/**
	 * @param array<string, mixed> $args
	 * @return int
	 */
	public static function count(array $args = []): int {
		global $wpdb;

		$table = self::get_table_name();

		$defaults = [
			'status'      => '',
			'donor_email' => '',
			'donor_name'  => '',
			'date_from'   => '',
			'date_to'     => '',
		];

		$args    = \wp_parse_args($args, $defaults);
		$where   = ['1=1'];
		$prepare = [];

		if (!empty($args['status'])) {
			$where[]   = 'status = %s';
			$prepare[] = $args['status'];
		}

		if (!empty($args['donor_email'])) {
			$where[]   = 'donor_email LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_email']) . '%';
		}

		if (!empty($args['donor_name'])) {
			$where[]   = 'donor_name LIKE %s';
			$prepare[] = '%' . $wpdb->esc_like($args['donor_name']) . '%';
		}

		if (!empty($args['date_from'])) {
			$where[]   = 'created_at >= %s';
			$prepare[] = $args['date_from'];
		}

		if (!empty($args['date_to'])) {
			$where[]   = 'created_at <= %s';
			$prepare[] = $args['date_to'];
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
