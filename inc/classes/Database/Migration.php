<?php
/**
 * Database Migration
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Database;

use J7\WpReactPlugin\Plugin;

if (class_exists('J7\WpReactPlugin\Database\Migration')) {
	return;
}

/**
 * Class Migration
 */
final class Migration {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Database version option name
	 */
	const DB_VERSION_OPTION = 'wp_donate_db_version';

	/**
	 * Current database version
	 */
	const DB_VERSION = '1.6.0';

	/**
	 * Constructor
	 */
	public function __construct() {
		\add_action('admin_init', [__CLASS__, 'maybe_upgrade_database']);
	}

	/**
	 * Check and upgrade database if needed
	 *
	 * @return void
	 */
	public static function maybe_upgrade_database(): void {
		$current_version = \get_option(self::DB_VERSION_OPTION, '0.0.0');

		if (\version_compare($current_version, self::DB_VERSION, '<')) {
			\error_log('WP Donate: Running database migration from ' . $current_version . ' to ' . self::DB_VERSION);
			self::create_tables();

			// Upgrade from 1.0.0 to 1.1.0: add new columns to donations table
			if (\version_compare($current_version, '1.1.0', '<') && \version_compare($current_version, '0.0.0', '>')) {
				self::upgrade_to_1_1_0();
			}

			// Upgrade from 1.1.0 to 1.2.0: add id_number column
			if (\version_compare($current_version, '1.2.0', '<') && \version_compare($current_version, '0.0.0', '>')) {
				self::upgrade_to_1_2_0();
			}

		// Upgrade from 1.2.0 to 1.3.0: enlarge VARCHAR columns for form values
		if (\version_compare($current_version, '1.3.0', '<') && \version_compare($current_version, '0.0.0', '>')) {
			self::upgrade_to_1_3_0();
		}

		// Upgrade from 1.3.0 to 1.4.0: add gender, birthday, contact_address, occupation, marital_status, identity columns
		if (\version_compare($current_version, '1.4.0', '<') && \version_compare($current_version, '0.0.0', '>')) {
			self::upgrade_to_1_4_0();
		}

		// Upgrade to 1.5.x: add personal_id, company_id, identity_type, receipt_delivery columns
		// Always run this check to handle cases where dbDelta silently failed
		if (\version_compare($current_version, '1.5.1', '<')) {
			self::upgrade_to_1_5_0();
		}

		// Upgrade to 1.6.0: add subscription support (subscription_id, is_recurring on donations)
		if (\version_compare($current_version, '1.6.0', '<')) {
			self::upgrade_to_1_6_0();
		}

		\update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
		}
	}

	/**
	 * Upgrade to version 1.1.0 - add new donation fields
	 *
	 * @return void
	 */
	private static function upgrade_to_1_1_0(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$new_columns = [
			'interaction_method' => 'VARCHAR(100) NULL',
			'need_receipt'       => 'VARCHAR(191) NULL',
			'anonymous_credit'   => 'VARCHAR(255) NULL',
			'mobile_phone'       => 'VARCHAR(20) NULL',
			'upload_tax_bureau'  => 'VARCHAR(50) NULL',
			'join_member'        => 'VARCHAR(50) NULL',
		];

		foreach ($new_columns as $column_name => $column_def) {
			$column_exists = $wpdb->get_results(
				$wpdb->prepare(
					"SHOW COLUMNS FROM {$table} LIKE %s",
					$column_name
				)
			);

			if (empty($column_exists)) {
				$wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column_name} {$column_def}");
			}
		}
	}

	/**
	 * Upgrade to version 1.2.0 - add id_number column
	 *
	 * @return void
	 */
	private static function upgrade_to_1_2_0(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				"SHOW COLUMNS FROM {$table} LIKE %s",
				'id_number'
			)
		);

		if (empty($column_exists)) {
			$wpdb->query("ALTER TABLE {$table} ADD COLUMN id_number VARCHAR(20) NULL AFTER join_member");
		}
	}

	/**
	 * Upgrade to version 1.3.0 - enlarge VARCHAR columns for form field values
	 *
	 * @return void
	 */
	private static function upgrade_to_1_3_0(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$alter_columns = [
			'tax_id'           => 'VARCHAR(191) NULL',
			'need_receipt'     => 'VARCHAR(191) NULL',
			'anonymous_credit' => 'VARCHAR(255) NULL',
			'upload_tax_bureau' => 'VARCHAR(50) NULL',
			'join_member'      => 'VARCHAR(50) NULL',
		];

		foreach ($alter_columns as $column_name => $column_def) {
			$column_exists = $wpdb->get_results(
				$wpdb->prepare(
					"SHOW COLUMNS FROM {$table} LIKE %s",
					$column_name
				)
			);

			if (!empty($column_exists)) {
				$wpdb->query("ALTER TABLE {$table} MODIFY COLUMN {$column_name} {$column_def}");
			}
		}

		\error_log('WP Donate: Database upgraded to 1.3.0 - enlarged VARCHAR columns');
	}

	/**
	 * Upgrade to version 1.4.0 - add gender, birthday, contact_address, occupation, marital_status, identity columns
	 *
	 * @return void
	 */
	private static function upgrade_to_1_4_0(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$new_columns = [
			'gender'          => 'VARCHAR(20) NULL',
			'birthday'        => 'VARCHAR(20) NULL',
			'contact_address' => 'VARCHAR(255) NULL',
			'occupation'      => 'VARCHAR(100) NULL',
			'marital_status'  => 'VARCHAR(20) NULL',
			'identity'        => 'VARCHAR(100) NULL',
		];

		foreach ($new_columns as $column_name => $column_def) {
			$column_exists = $wpdb->get_results(
				$wpdb->prepare(
					"SHOW COLUMNS FROM {$table} LIKE %s",
					$column_name
				)
			);

			if (empty($column_exists)) {
				$wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column_name} {$column_def}");
			}
		}

		\error_log('WP Donate: Database upgraded to 1.4.0 - added gender, birthday, contact_address, occupation, marital_status, identity columns');
	}

	/**
	 * Upgrade to version 1.5.0 - add personal_id, company_id, identity_type, receipt_delivery columns
	 *
	 * @return void
	 */
	private static function upgrade_to_1_5_0(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$new_columns = [
			'personal_id'      => 'VARCHAR(20) NULL',
			'company_id'       => 'VARCHAR(20) NULL',
			'identity_type'    => 'VARCHAR(20) NULL',
			'receipt_delivery' => 'VARCHAR(50) NULL',
		];

		foreach ($new_columns as $column_name => $column_def) {
			$column_exists = $wpdb->get_results(
				$wpdb->prepare(
					"SHOW COLUMNS FROM {$table} LIKE %s",
					$column_name
				)
			);

			if (empty($column_exists)) {
				$wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column_name} {$column_def}");
			}
		}

		\error_log('WP Donate: Database upgraded to 1.5.0 - added personal_id, company_id, identity_type, receipt_delivery columns');
	}

	/**
	 * Upgrade to version 1.6.0 - add subscription_id, is_recurring columns to donations
	 *
	 * @return void
	 */
	private static function upgrade_to_1_6_0(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		$new_columns = [
			'subscription_id' => 'BIGINT UNSIGNED NULL',
			'is_recurring'    => 'TINYINT(1) NOT NULL DEFAULT 0',
		];

		foreach ($new_columns as $column_name => $column_def) {
			$column_exists = $wpdb->get_results(
				$wpdb->prepare(
					"SHOW COLUMNS FROM {$table} LIKE %s",
					$column_name
				)
			);

			if (empty($column_exists)) {
				$wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column_name} {$column_def}");
			}
		}

		// Add index for subscription_id
		$index_exists = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_subscription_id'");
		if (empty($index_exists)) {
			$wpdb->query("ALTER TABLE {$table} ADD KEY idx_subscription_id (subscription_id)");
		}

		\error_log('WP Donate: Database upgraded to 1.6.0 - added subscription_id, is_recurring columns');
	}

	/**
	 * Create all database tables
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$prefix          = $wpdb->prefix;

		require_once \ABSPATH . 'wp-admin/includes/upgrade.php';

		// Create wp_donations table
		$donations_table = $prefix . 'donations';
		$donations_sql   = "CREATE TABLE {$donations_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			donation_no VARCHAR(32) NOT NULL,
			site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
			form_id BIGINT UNSIGNED NOT NULL,
			entry_id BIGINT UNSIGNED NULL,
			donor_name VARCHAR(100) NOT NULL,
			donor_email VARCHAR(191) NOT NULL,
			tax_id VARCHAR(191) NULL,
			amount INT UNSIGNED NOT NULL,
			currency CHAR(3) NOT NULL DEFAULT 'TWD',
			donation_date DATETIME NOT NULL,
			status VARCHAR(20) NOT NULL,
			purpose VARCHAR(191) NULL,
			note TEXT NULL,
			user_id BIGINT UNSIGNED NULL,
			ip VARBINARY(16) NULL,
			user_agent VARCHAR(255) NULL,
			interaction_method VARCHAR(100) NULL,
			need_receipt VARCHAR(191) NULL,
			anonymous_credit VARCHAR(255) NULL,
			mobile_phone VARCHAR(20) NULL,
			upload_tax_bureau VARCHAR(50) NULL,
			join_member VARCHAR(50) NULL,
			id_number VARCHAR(20) NULL,
			personal_id VARCHAR(20) NULL,
			company_id VARCHAR(20) NULL,
			identity_type VARCHAR(20) NULL,
			receipt_delivery VARCHAR(50) NULL,
			gender VARCHAR(20) NULL,
			birthday VARCHAR(20) NULL,
			contact_address VARCHAR(255) NULL,
			occupation VARCHAR(100) NULL,
			marital_status VARCHAR(20) NULL,
			identity VARCHAR(100) NULL,
			subscription_id BIGINT UNSIGNED NULL,
			is_recurring TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uq_donation_no (donation_no),
			KEY idx_donation_date (donation_date),
			KEY idx_status_date (status, donation_date),
			KEY idx_donor_email (donor_email),
			KEY idx_tax_id (tax_id),
			KEY idx_form_date (form_id, donation_date),
			KEY idx_subscription_id (subscription_id)
		) {$charset_collate};";

		\dbDelta($donations_sql);

		// Create wp_donation_payments table
		$payments_table = $prefix . 'donation_payments';
		$payments_sql   = "CREATE TABLE {$payments_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			donation_id BIGINT UNSIGNED NOT NULL,
			provider VARCHAR(20) NOT NULL DEFAULT 'newebpay',
			merchant_order_no VARCHAR(50) NOT NULL,
			trade_no VARCHAR(50) NULL,
			payment_type VARCHAR(30) NULL,
			amount INT UNSIGNED NOT NULL,
			currency CHAR(3) NOT NULL DEFAULT 'TWD',
			status VARCHAR(20) NOT NULL,
			paid_at DATETIME NULL,
			failure_reason TEXT NULL,
			raw_request LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uq_provider_merchant (provider, merchant_order_no),
			KEY idx_donation_id (donation_id),
			KEY idx_trade_no (trade_no),
			KEY idx_status_paidat (status, paid_at),
			CONSTRAINT fk_payments_donation
				FOREIGN KEY (donation_id) REFERENCES {$donations_table}(id)
				ON DELETE CASCADE
		) {$charset_collate};";

		\dbDelta($payments_sql);

		// Create wp_donation_receipts table
		$receipts_table = $prefix . 'donation_receipts';
		$receipts_sql   = "CREATE TABLE {$receipts_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			donation_id BIGINT UNSIGNED NOT NULL,
			receipt_no VARCHAR(50) NOT NULL,
			template_id BIGINT UNSIGNED NOT NULL,
			pdf_url TEXT NULL,
			pdf_hash CHAR(64) NULL,
			status VARCHAR(20) NOT NULL,
			generated_at DATETIME NULL,
			sent_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uq_receipt_no (receipt_no),
			KEY idx_donation_id (donation_id),
			KEY idx_status_created (status, created_at),
			CONSTRAINT fk_receipts_donation
				FOREIGN KEY (donation_id) REFERENCES {$donations_table}(id)
				ON DELETE CASCADE
		) {$charset_collate};";

		\dbDelta($receipts_sql);

		// Create wp_donation_templates table
		$templates_table = $prefix . 'donation_templates';
		$templates_sql   = "CREATE TABLE {$templates_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			file_id BIGINT UNSIGNED NOT NULL,
			mapping_json LONGTEXT NOT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_active (is_active)
		) {$charset_collate};";

		\dbDelta($templates_sql);

		// Add foreign key for receipts.template_id (after templates table is created)
		$wpdb->query("ALTER TABLE {$receipts_table} ADD CONSTRAINT fk_receipts_template FOREIGN KEY (template_id) REFERENCES {$templates_table}(id) ON DELETE RESTRICT");

		// Create wp_donation_subscriptions table
		$subscriptions_table = $prefix . 'donation_subscriptions';
		$subscriptions_sql   = "CREATE TABLE {$subscriptions_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			subscription_no VARCHAR(32) NOT NULL,
			period_no VARCHAR(50) NULL,
			mer_order_no VARCHAR(50) NOT NULL,
			donor_name VARCHAR(100) NOT NULL,
			donor_email VARCHAR(191) NOT NULL,
			amount INT UNSIGNED NOT NULL,
			currency CHAR(3) NOT NULL DEFAULT 'TWD',
			period_type CHAR(1) NOT NULL DEFAULT 'M',
			period_point VARCHAR(10) NOT NULL DEFAULT '01',
			period_start_type TINYINT NOT NULL DEFAULT 2,
			period_times INT UNSIGNED NOT NULL DEFAULT 0,
			executed_times INT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			form_id BIGINT UNSIGNED NOT NULL,
			entry_id BIGINT UNSIGNED NULL,
			user_id BIGINT UNSIGNED NULL,
			first_donation_id BIGINT UNSIGNED NULL,
			note TEXT NULL,
			raw_create_response LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uq_subscription_no (subscription_no),
			UNIQUE KEY uq_mer_order_no (mer_order_no),
			KEY idx_period_no (period_no),
			KEY idx_status (status),
			KEY idx_donor_email (donor_email)
		) {$charset_collate};";

		\dbDelta($subscriptions_sql);

		// Create wp_donation_export_logs table
		$export_logs_table = $prefix . 'donation_export_logs';
		$export_logs_sql   = "CREATE TABLE {$export_logs_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_name VARCHAR(255) NOT NULL,
			exported_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_exported_at (exported_at),
			KEY idx_user_name (user_name)
		) {$charset_collate};";

		\dbDelta($export_logs_sql);
	}

	/**
	 * Drop all database tables (for uninstall)
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		$prefix = $wpdb->prefix;

		$tables = [
			$prefix . 'donation_export_logs',
			$prefix . 'donation_receipts',
			$prefix . 'donation_payments',
			$prefix . 'donation_templates',
			$prefix . 'donation_subscriptions',
			$prefix . 'donations',
		];

		foreach ($tables as $table) {
			$wpdb->query("DROP TABLE IF EXISTS {$table}");
		}

		\delete_option(self::DB_VERSION_OPTION);
	}
}
