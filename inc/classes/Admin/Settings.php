<?php
/**
 * Admin Settings Page
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Admin;

use J7\WpReactPlugin\Plugin;

if (class_exists('J7\WpReactPlugin\Admin\Settings')) {
	return;
}

/**
 * Class Settings
 */
final class Settings {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Menu slug for main page
	 */
	const MENU_SLUG = 'wp-donate-settings';

	/**
	 * Menu slug for reports subpage
	 */
	const REPORTS_SLUG = 'wp-donate-reports';

	/**
	 * Menu slug for table filter subpage
	 */
	const TABLE_FILTER_SLUG = 'wp-donate-table-filter';

	/**
	 * Constructor
	 */
	public function __construct() {
		\add_action('admin_menu', [__CLASS__, 'register_menu_pages']);
		\add_action('admin_init', [__CLASS__, 'register_settings']);
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	/**
	 * Register admin menu pages
	 *
	 * @return void
	 */
	public static function register_menu_pages(): void {
		// Main settings page
		$main_page = \add_menu_page(
			\esc_html__('捐款系統設定', 'wp_donate'),
			\esc_html__('捐款系統', 'wp_donate'),
			'manage_options',
			self::MENU_SLUG,
			[__CLASS__, 'render_settings_page'],
			'dashicons-heart',
			30
		);

		// Submenu: Settings (same as main page, but with different title)
		\add_submenu_page(
			self::MENU_SLUG,
			\esc_html__('設定', 'wp_donate'),
			\esc_html__('設定', 'wp_donate'),
			'manage_options',
			self::MENU_SLUG,
			[__CLASS__, 'render_settings_page']
		);

		// Submenu: Reports (handled by Reports class)
		// Submenu: Donation Details (handled by DonationDetails class)
	}

	/**
	 * Register settings
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		// Register setting group
		\register_setting(
			'wp_donate_settings_group',
			'wp_donate_settings',
			[
				'type'              => 'array',
				'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
				'default'           => [],
			]
		);

		// Register settings section
		\add_settings_section(
			'wp_donate_general_section',
			\esc_html__('一般設定', 'wp_donate'),
			[__CLASS__, 'render_section_description'],
			self::MENU_SLUG
		);

		// Register settings field: Form ID to intercept
		\add_settings_field(
			'wp_donate_form_id',
			\esc_html__('攔截表單ID', 'wp_donate'),
			[__CLASS__, 'render_form_id_field'],
			self::MENU_SLUG,
			'wp_donate_general_section',
			[
				'label_for' => 'wp_donate_form_id',
				'class'     => 'wp-donate-form-id-row',
			]
		);

		// Register settings field: Test Mode
		\add_settings_field(
			'wp_donate_test_mode',
			\esc_html__('測試模式', 'wp_donate'),
			[__CLASS__, 'render_test_mode_field'],
			self::MENU_SLUG,
			'wp_donate_general_section',
			[
				'label_for' => 'wp_donate_test_mode',
				'class'     => 'wp-donate-test-mode-row',
			]
		);

		// Register Form Field Mapping settings section
		\add_settings_section(
			'wp_donate_field_mapping_section',
			\esc_html__('表單欄位對應', 'wp_donate'),
			[__CLASS__, 'render_field_mapping_section_description'],
			self::MENU_SLUG
		);

		// Register settings field: Form Field Mapping
		\add_settings_field(
			'wp_donate_field_mapping',
			\esc_html__('欄位對應設定', 'wp_donate'),
			[__CLASS__, 'render_field_mapping_field'],
			self::MENU_SLUG,
			'wp_donate_field_mapping_section',
			[
				'label_for' => 'wp_donate_field_mapping',
				'class'     => 'wp-donate-field-mapping-row',
			]
		);

		// Register NewebPay settings section
		\add_settings_section(
			'wp_donate_newebpay_section',
			\esc_html__('藍新金流設定', 'wp_donate'),
			[__CLASS__, 'render_newebpay_section_description'],
			self::MENU_SLUG
		);

		// Register settings field: Merchant ID
		\add_settings_field(
			'wp_donate_newebpay_merchant_id',
			\esc_html__('商店代號', 'wp_donate'),
			[__CLASS__, 'render_newebpay_merchant_id_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_merchant_id',
				'class'     => 'wp-donate-newebpay-merchant-id-row',
			]
		);

		// Register settings field: Hash Key
		\add_settings_field(
			'wp_donate_newebpay_hash_key',
			\esc_html__('Hash Key', 'wp_donate'),
			[__CLASS__, 'render_newebpay_hash_key_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_hash_key',
				'class'     => 'wp-donate-newebpay-hash-key-row',
			]
		);

		// Register settings field: Hash IV
		\add_settings_field(
			'wp_donate_newebpay_hash_iv',
			\esc_html__('Hash IV', 'wp_donate'),
			[__CLASS__, 'render_newebpay_hash_iv_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_hash_iv',
				'class'     => 'wp-donate-newebpay-hash-iv-row',
			]
		);

		// Register settings field: Environment
		\add_settings_field(
			'wp_donate_newebpay_environment',
			\esc_html__('環境', 'wp_donate'),
			[__CLASS__, 'render_newebpay_environment_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_environment',
				'class'     => 'wp-donate-newebpay-environment-row',
			]
		);

		// Register settings field: Default Payment Type
		\add_settings_field(
			'wp_donate_newebpay_default_payment_type',
			\esc_html__('預設付款方式', 'wp_donate'),
			[__CLASS__, 'render_newebpay_default_payment_type_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_default_payment_type',
				'class'     => 'wp-donate-newebpay-default-payment-type-row',
			]
		);

		// Register settings field: Return URL
		\add_settings_field(
			'wp_donate_newebpay_return_url',
			\esc_html__('返回URL', 'wp_donate'),
			[__CLASS__, 'render_newebpay_return_url_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_return_url',
				'class'     => 'wp-donate-newebpay-return-url-row',
			]
		);

		// Register settings field: Notify URL
		\add_settings_field(
			'wp_donate_newebpay_notify_url',
			\esc_html__('通知URL', 'wp_donate'),
			[__CLASS__, 'render_newebpay_notify_url_field'],
			self::MENU_SLUG,
			'wp_donate_newebpay_section',
			[
				'label_for' => 'wp_donate_newebpay_notify_url',
				'class'     => 'wp-donate-newebpay-notify-url-row',
			]
		);

		// Register Page URLs settings section
		\add_settings_section(
			'wp_donate_page_urls_section',
			\esc_html__('頁面設定', 'wp_donate'),
			[__CLASS__, 'render_page_urls_section_description'],
			self::MENU_SLUG
		);

		// Register settings field: Success page URL
		\add_settings_field(
			'wp_donate_success_page_url',
			\esc_html__('感謝頁面 URL', 'wp_donate'),
			[__CLASS__, 'render_success_page_url_field'],
			self::MENU_SLUG,
			'wp_donate_page_urls_section',
			[
				'label_for' => 'wp_donate_success_page_url',
				'class'     => 'wp-donate-success-page-url-row',
			]
		);

		// Register settings field: Failure page URL
		\add_settings_field(
			'wp_donate_failure_page_url',
			\esc_html__('付款失敗頁面 URL', 'wp_donate'),
			[__CLASS__, 'render_failure_page_url_field'],
			self::MENU_SLUG,
			'wp_donate_page_urls_section',
			[
				'label_for' => 'wp_donate_failure_page_url',
				'class'     => 'wp-donate-failure-page-url-row',
			]
		);

		// Register Email Notification settings section
		\add_settings_section(
			'wp_donate_email_section',
			\esc_html__('郵件通知設定', 'wp_donate'),
			[__CLASS__, 'render_email_section_description'],
			self::MENU_SLUG
		);

		// Register settings field: Admin notification emails
		\add_settings_field(
			'wp_donate_admin_emails',
			\esc_html__('管理員通知 Email', 'wp_donate'),
			[__CLASS__, 'render_admin_emails_field'],
			self::MENU_SLUG,
			'wp_donate_email_section',
			[
				'label_for' => 'wp_donate_admin_emails',
				'class'     => 'wp-donate-admin-emails-row',
			]
		);

		// Register Period (定期定額) settings section
		\add_settings_section(
			'wp_donate_period_section',
			\esc_html__('定期定額設定', 'wp_donate'),
			[__CLASS__, 'render_period_section_description'],
			self::MENU_SLUG
		);

		\add_settings_field(
			'wp_donate_period_point',
			\esc_html__('每月扣款日', 'wp_donate'),
			[__CLASS__, 'render_period_point_field'],
			self::MENU_SLUG,
			'wp_donate_period_section',
			['label_for' => 'wp_donate_period_point']
		);

		\add_settings_field(
			'wp_donate_period_times',
			\esc_html__('總期數', 'wp_donate'),
			[__CLASS__, 'render_period_times_field'],
			self::MENU_SLUG,
			'wp_donate_period_section',
			['label_for' => 'wp_donate_period_times']
		);

		\add_settings_field(
			'wp_donate_period_start_type',
			\esc_html__('首期扣款方式', 'wp_donate'),
			[__CLASS__, 'render_period_start_type_field'],
			self::MENU_SLUG,
			'wp_donate_period_section',
			['label_for' => 'wp_donate_period_start_type']
		);

		// Register Permissions settings section
		\add_settings_section(
			'wp_donate_permissions_section',
			\esc_html__('權限設定', 'wp_donate'),
			[__CLASS__, 'render_permissions_section_description'],
			self::MENU_SLUG
		);

		// Register settings field: View reports permission
		\add_settings_field(
			'wp_donate_view_reports_roles',
			\esc_html__('可查看報表的角色', 'wp_donate'),
			[__CLASS__, 'render_view_reports_roles_field'],
			self::MENU_SLUG,
			'wp_donate_permissions_section',
			[
				'label_for' => 'wp_donate_view_reports_roles',
				'class'     => 'wp-donate-view-reports-roles-row',
			]
		);

		// Register settings field: View details permission
		\add_settings_field(
			'wp_donate_view_details_roles',
			\esc_html__('可查看明細表的角色', 'wp_donate'),
			[__CLASS__, 'render_view_details_roles_field'],
			self::MENU_SLUG,
			'wp_donate_permissions_section',
			[
				'label_for' => 'wp_donate_view_details_roles',
				'class'     => 'wp-donate-view-details-roles-row',
			]
		);

		// Add more settings fields here for future expansion
	}

	/**
	 * Sanitize settings
	 *
	 * @param array $input Settings input.
	 * @return array Sanitized settings.
	 */
	public static function sanitize_settings(array $input): array {
		$sanitized = [];

		if (isset($input['form_id'])) {
			$sanitized['form_id'] = \sanitize_text_field($input['form_id']);
		}

		// Sanitize test mode
		$sanitized['test_mode'] = !empty($input['test_mode']) ? '1' : '0';

		// Sanitize NewebPay settings
		if (isset($input['newebpay_merchant_id'])) {
			$sanitized['newebpay_merchant_id'] = \sanitize_text_field($input['newebpay_merchant_id']);
		}

		if (isset($input['newebpay_hash_key'])) {
			$sanitized['newebpay_hash_key'] = \sanitize_text_field($input['newebpay_hash_key']);
		}

		if (isset($input['newebpay_hash_iv'])) {
			$sanitized['newebpay_hash_iv'] = \sanitize_text_field($input['newebpay_hash_iv']);
		}

		if (isset($input['newebpay_environment'])) {
			$env = \sanitize_text_field($input['newebpay_environment']);
			$sanitized['newebpay_environment'] = \in_array($env, ['test', 'production'], true) ? $env : 'test';
		}

		if (isset($input['newebpay_default_payment_type'])) {
			$payment_type = \strtoupper(\trim(\sanitize_text_field($input['newebpay_default_payment_type'])));
			$valid_payment_types = ['', 'CREDIT', 'VACC', 'CVS', 'BARCODE', 'WEBATM', 'LINEPAY', 'APPLEPAY', 'ANDROIDPAY', 'SAMSUNGPAY', 'TAIWANPAY', 'ESUNWALLET', 'BITOPAY', 'TWQR', 'EZPWECHAT', 'EZPALIPAY', 'FULA'];
			$sanitized['newebpay_default_payment_type'] = \in_array($payment_type, $valid_payment_types, true) ? $payment_type : '';
		}

		if (isset($input['newebpay_return_url'])) {
			$sanitized['newebpay_return_url'] = \esc_url_raw($input['newebpay_return_url']);
		}

		if (isset($input['newebpay_notify_url'])) {
			$sanitized['newebpay_notify_url'] = \esc_url_raw($input['newebpay_notify_url']);
		}

		// Sanitize page URLs
		if (isset($input['success_page_url'])) {
			$sanitized['success_page_url'] = \esc_url_raw($input['success_page_url']);
		}

		if (isset($input['failure_page_url'])) {
			$sanitized['failure_page_url'] = \esc_url_raw($input['failure_page_url']);
		}

		// Sanitize admin emails
		if (isset($input['admin_emails'])) {
			$emails = \is_array($input['admin_emails']) ? $input['admin_emails'] : \explode(',', $input['admin_emails']);
			$sanitized_emails = [];
			foreach ($emails as $email) {
				$email = \trim($email);
				if (\is_email($email)) {
					$sanitized_emails[] = \sanitize_email($email);
				}
			}
			$sanitized['admin_emails'] = \array_unique($sanitized_emails);
		}

		// Sanitize permissions
		if (isset($input['view_reports_roles'])) {
			$roles = \is_array($input['view_reports_roles']) ? $input['view_reports_roles'] : [];
			$sanitized['view_reports_roles'] = \array_map('sanitize_text_field', $roles);
		}

		if (isset($input['view_details_roles'])) {
			$roles = \is_array($input['view_details_roles']) ? $input['view_details_roles'] : [];
			$sanitized['view_details_roles'] = \array_map('sanitize_text_field', $roles);
		}

		// Period settings
		if (isset($input['period_point'])) {
			$pp = \sanitize_text_field($input['period_point']);
			$sanitized['period_point'] = (\intval($pp) >= 1 && \intval($pp) <= 28) ? \str_pad($pp, 2, '0', STR_PAD_LEFT) : '01';
		}

		if (isset($input['period_times'])) {
			$sanitized['period_times'] = \max(0, (int) $input['period_times']);
		}

		if (isset($input['period_start_type'])) {
			$pst = (int) $input['period_start_type'];
			$sanitized['period_start_type'] = \in_array($pst, [1, 2, 3], true) ? $pst : 2;
		}

		return $sanitized;
	}

	/**
	 * Render section description
	 *
	 * @return void
	 */
	public static function render_section_description(): void {
		echo '<p>' . \esc_html__('設定 WP Donate 插件的基本選項。', 'wp_donate') . '</p>';
	}

	/**
	 * Render form ID field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_form_id_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$form_id  = isset($settings['form_id']) ? $settings['form_id'] : '';
		?>
		<input 
			type="text" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[form_id]" 
			value="<?php echo \esc_attr($form_id); ?>" 
			class="regular-text"
			placeholder="<?php echo \esc_attr__('例如: 3', 'wp_donate'); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('輸入要攔截的表單ID，多個ID請用逗號分隔。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render test mode field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_test_mode_field(array $args): void {
		$settings  = \get_option('wp_donate_settings', []);
		$test_mode = isset($settings['test_mode']) ? $settings['test_mode'] : '0';
		?>
		<label>
			<input 
				type="checkbox" 
				id="<?php echo \esc_attr($args['label_for']); ?>" 
				name="wp_donate_settings[test_mode]" 
				value="1"
				<?php \checked($test_mode, '1'); ?>
			/>
			<?php echo \esc_html__('啟用測試模式', 'wp_donate'); ?>
		</label>
		<p class="description">
			<?php echo \esc_html__('啟用後，捐款編號前方將加上 T_ 前綴（例如：T_DN20260212_000001），方便區分測試資料。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render NewebPay section description
	 *
	 * @return void
	 */
	public static function render_newebpay_section_description(): void {
		echo '<p>' . \esc_html__('設定藍新金流 API 的相關參數。', 'wp_donate') . '</p>';
	}

	/**
	 * Render NewebPay Merchant ID field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_merchant_id_field(array $args): void {
		$settings     = \get_option('wp_donate_settings', []);
		$merchant_id  = isset($settings['newebpay_merchant_id']) ? $settings['newebpay_merchant_id'] : '';
		?>
		<input 
			type="text" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_merchant_id]" 
			value="<?php echo \esc_attr($merchant_id); ?>" 
			class="regular-text"
			placeholder="<?php echo \esc_attr__('例如: MS1234567', 'wp_donate'); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('輸入藍新金流的商店代號。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render NewebPay Hash Key field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_hash_key_field(array $args): void {
		$settings  = \get_option('wp_donate_settings', []);
		$hash_key  = isset($settings['newebpay_hash_key']) ? $settings['newebpay_hash_key'] : '';
		?>
		<input 
			type="text" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_hash_key]" 
			value="<?php echo \esc_attr($hash_key); ?>" 
			class="regular-text"
			placeholder="<?php echo \esc_attr__('輸入 Hash Key', 'wp_donate'); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('輸入藍新金流的 Hash Key。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render NewebPay Hash IV field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_hash_iv_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$hash_iv   = isset($settings['newebpay_hash_iv']) ? $settings['newebpay_hash_iv'] : '';
		?>
		<input 
			type="text" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_hash_iv]" 
			value="<?php echo \esc_attr($hash_iv); ?>" 
			class="regular-text"
			placeholder="<?php echo \esc_attr__('輸入 Hash IV', 'wp_donate'); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('輸入藍新金流的 Hash IV。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render NewebPay Environment field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_environment_field(array $args): void {
		$settings    = \get_option('wp_donate_settings', []);
		$environment = isset($settings['newebpay_environment']) ? $settings['newebpay_environment'] : 'test';
		?>
		<select 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_environment]"
			class="regular-text"
		>
			<option value="test" <?php selected($environment, 'test'); ?>>
				<?php echo \esc_html__('測試環境', 'wp_donate'); ?>
			</option>
			<option value="production" <?php selected($environment, 'production'); ?>>
				<?php echo \esc_html__('正式環境', 'wp_donate'); ?>
			</option>
		</select>
		<p class="description">
			<?php echo \esc_html__('選擇藍新金流的環境模式。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render NewebPay Default Payment Type field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_default_payment_type_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$default_payment_type = isset($settings['newebpay_default_payment_type']) ? $settings['newebpay_default_payment_type'] : '';
		?>
		<select 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_default_payment_type]"
			class="regular-text"
		>
			<option value=""><?php echo \esc_html__('-- 不限制（顯示所有付款方式）--', 'wp_donate'); ?></option>
			<option value="CREDIT" <?php selected($default_payment_type, 'CREDIT'); ?>><?php echo \esc_html__('信用卡 (CREDIT)', 'wp_donate'); ?></option>
			<option value="VACC" <?php selected($default_payment_type, 'VACC'); ?>><?php echo \esc_html__('ATM轉帳 (VACC)', 'wp_donate'); ?></option>
			<option value="CVS" <?php selected($default_payment_type, 'CVS'); ?>><?php echo \esc_html__('超商代碼繳費 (CVS)', 'wp_donate'); ?></option>
			<option value="BARCODE" <?php selected($default_payment_type, 'BARCODE'); ?>><?php echo \esc_html__('超商條碼繳費 (BARCODE)', 'wp_donate'); ?></option>
			<option value="WEBATM" <?php selected($default_payment_type, 'WEBATM'); ?>><?php echo \esc_html__('WebATM (WEBATM)', 'wp_donate'); ?></option>
			<option value="LINEPAY" <?php selected($default_payment_type, 'LINEPAY'); ?>><?php echo \esc_html__('LINE Pay (LINEPAY)', 'wp_donate'); ?></option>
			<option value="APPLEPAY" <?php selected($default_payment_type, 'APPLEPAY'); ?>><?php echo \esc_html__('Apple Pay (APPLEPAY)', 'wp_donate'); ?></option>
			<option value="ANDROIDPAY" <?php selected($default_payment_type, 'ANDROIDPAY'); ?>><?php echo \esc_html__('Google Pay (ANDROIDPAY)', 'wp_donate'); ?></option>
			<option value="SAMSUNGPAY" <?php selected($default_payment_type, 'SAMSUNGPAY'); ?>><?php echo \esc_html__('Samsung Pay (SAMSUNGPAY)', 'wp_donate'); ?></option>
			<option value="TAIWANPAY" <?php selected($default_payment_type, 'TAIWANPAY'); ?>><?php echo \esc_html__('台灣 Pay (TAIWANPAY)', 'wp_donate'); ?></option>
			<option value="ESUNWALLET" <?php selected($default_payment_type, 'ESUNWALLET'); ?>><?php echo \esc_html__('玉山 Wallet (ESUNWALLET)', 'wp_donate'); ?></option>
			<option value="BITOPAY" <?php selected($default_payment_type, 'BITOPAY'); ?>><?php echo \esc_html__('BitoPay (BITOPAY)', 'wp_donate'); ?></option>
			<option value="TWQR" <?php selected($default_payment_type, 'TWQR'); ?>><?php echo \esc_html__('TWQR (TWQR)', 'wp_donate'); ?></option>
			<option value="EZPWECHAT" <?php selected($default_payment_type, 'EZPWECHAT'); ?>><?php echo \esc_html__('簡單付微信支付 (EZPWECHAT)', 'wp_donate'); ?></option>
			<option value="EZPALIPAY" <?php selected($default_payment_type, 'EZPALIPAY'); ?>><?php echo \esc_html__('簡單付支付寶 (EZPALIPAY)', 'wp_donate'); ?></option>
			<option value="FULA" <?php selected($default_payment_type, 'FULA'); ?>><?php echo \esc_html__('付啦 (FULA)', 'wp_donate'); ?></option>
		</select>
		<p class="description">
			<?php echo \esc_html__('設定預設的付款方式。如果表單中沒有選擇付款方式，將使用此預設值。', 'wp_donate'); ?>
			<br>
			<strong><?php echo \esc_html__('注意：', 'wp_donate'); ?></strong>
			<?php echo \esc_html__('根據藍新金流技術手冊，設定 PaymentType 參數後，支付頁面將只顯示指定的付款方式。', 'wp_donate'); ?>
			<br>
			<?php echo \esc_html__('如果選擇「不限制」，則藍新支付頁面會顯示所有可用的付款方式。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render NewebPay Return URL field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_return_url_field(array $args): void {
		$settings   = \get_option('wp_donate_settings', []);
		$return_url  = isset($settings['newebpay_return_url']) ? $settings['newebpay_return_url'] : '';
		$default_url = \rest_url(Plugin::$kebab . '/v1/newebpay/return');
		?>
		<input 
			type="url" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_return_url]" 
			value="<?php echo \esc_attr($return_url); ?>" 
			class="regular-text code"
			placeholder="<?php echo \esc_attr($default_url); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('付款完成後用戶返回的 URL。留空則使用預設值：', 'wp_donate'); ?>
			<code><?php echo \esc_html($default_url); ?></code>
		</p>
		<?php
	}

	/**
	 * Render NewebPay Notify URL field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_newebpay_notify_url_field(array $args): void {
		$settings   = \get_option('wp_donate_settings', []);
		$notify_url = isset($settings['newebpay_notify_url']) ? $settings['newebpay_notify_url'] : '';
		$default_url = \rest_url(Plugin::$kebab . '/v1/newebpay/callback');
		?>
		<input 
			type="url" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[newebpay_notify_url]" 
			value="<?php echo \esc_attr($notify_url); ?>" 
			class="regular-text code"
			placeholder="<?php echo \esc_attr($default_url); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('藍新金流伺服器回調通知的 URL。留空則使用預設值：', 'wp_donate'); ?>
			<code><?php echo \esc_html($default_url); ?></code>
		</p>
		<?php
	}

	/**
	 * Render page URLs section description
	 *
	 * @return void
	 */
	public static function render_page_urls_section_description(): void {
		echo '<p>' . \esc_html__('設定付款成功和失敗後的跳轉頁面。', 'wp_donate') . '</p>';
	}

	/**
	 * Render success page URL field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_success_page_url_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$url      = isset($settings['success_page_url']) ? $settings['success_page_url'] : '';
		?>
		<input 
			type="url" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[success_page_url]" 
			value="<?php echo \esc_attr($url); ?>" 
			class="regular-text code"
			placeholder="<?php echo \esc_attr(\home_url('/donate/thank-you/')); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('付款成功後跳轉的感謝頁面 URL。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render failure page URL field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_failure_page_url_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$url      = isset($settings['failure_page_url']) ? $settings['failure_page_url'] : '';
		?>
		<input 
			type="url" 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[failure_page_url]" 
			value="<?php echo \esc_attr($url); ?>" 
			class="regular-text code"
			placeholder="<?php echo \esc_attr(\home_url('/donate/failed/')); ?>"
		/>
		<p class="description">
			<?php echo \esc_html__('付款失敗後跳轉的頁面 URL。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render email section description
	 *
	 * @return void
	 */
	public static function render_email_section_description(): void {
		echo '<p>' . \esc_html__('設定郵件通知的相關選項。', 'wp_donate') . '</p>';
	}

	/**
	 * Render admin emails field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_admin_emails_field(array $args): void {
		$settings     = \get_option('wp_donate_settings', []);
		$admin_emails  = isset($settings['admin_emails']) ? $settings['admin_emails'] : [];
		$emails_string = \is_array($admin_emails) ? \implode(', ', $admin_emails) : $admin_emails;
		?>
		<textarea 
			id="<?php echo \esc_attr($args['label_for']); ?>" 
			name="wp_donate_settings[admin_emails]" 
			rows="3"
			class="large-text code"
			placeholder="<?php echo \esc_attr__('admin@example.com, manager@example.com', 'wp_donate'); ?>"
		><?php echo \esc_textarea($emails_string); ?></textarea>
		<p class="description">
			<?php echo \esc_html__('輸入管理員 Email，多個 Email 請用逗號分隔。用於接收新捐款通知和錯誤通知。', 'wp_donate'); ?>
		</p>
		<?php
	}

	// ------------------------------------------------------------------
	// Period (定期定額) section renders
	// ------------------------------------------------------------------

	public static function render_period_section_description(): void {
		echo '<p>' . \esc_html__('當捐款人選擇「定期定額」時，系統將使用藍新金流 Period API 進行信用卡定期扣款。僅支援信用卡付款。', 'wp_donate') . '</p>';
	}

	public static function render_period_point_field(): void {
		$settings = \get_option('wp_donate_settings', []);
		$value    = $settings['period_point'] ?? '01';
		?>
		<select name="wp_donate_settings[period_point]" id="wp_donate_period_point">
			<?php for ($d = 1; $d <= 28; $d++) : $dv = \str_pad((string) $d, 2, '0', STR_PAD_LEFT); ?>
				<option value="<?php echo \esc_attr($dv); ?>" <?php \selected($value, $dv); ?>><?php echo \esc_html($dv); ?></option>
			<?php endfor; ?>
		</select>
		<p class="description"><?php echo \esc_html__('每月的哪一天進行扣款（01–28）。', 'wp_donate'); ?></p>
		<?php
	}

	public static function render_period_times_field(): void {
		$settings = \get_option('wp_donate_settings', []);
		$value    = $settings['period_times'] ?? '0';
		?>
		<input type="number" name="wp_donate_settings[period_times]" id="wp_donate_period_times"
			value="<?php echo \esc_attr($value); ?>" class="small-text" min="0" max="999">
		<p class="description"><?php echo \esc_html__('0 = 無限期（直到手動取消），其他數字 = 指定扣款期數。', 'wp_donate'); ?></p>
		<?php
	}

	public static function render_period_start_type_field(): void {
		$settings = \get_option('wp_donate_settings', []);
		$value    = $settings['period_start_type'] ?? '1';
		?>
		<select name="wp_donate_settings[period_start_type]" id="wp_donate_period_start_type">
			<option value="1" <?php \selected($value, '1'); ?>><?php echo \esc_html__('1 - 立即扣款（送出即扣首期，推薦）', 'wp_donate'); ?></option>
			<option value="2" <?php \selected($value, '2'); ?>><?php echo \esc_html__('2 - 驗證卡片後依排程扣款（首期僅驗證不扣款，會收到取消授權通知）', 'wp_donate'); ?></option>
			<option value="3" <?php \selected($value, '3'); ?>><?php echo \esc_html__('3 - 指定日期開始扣款', 'wp_donate'); ?></option>
		</select>
		<p class="description"><?php echo \esc_html__('若要首期立即扣款，請選擇 1。選擇 2 時首期僅驗證卡片，實際扣款從第二期開始。', 'wp_donate'); ?></p>
		<?php
	}

	/**
	 * Render permissions section description
	 *
	 * @return void
	 */
	public static function render_permissions_section_description(): void {
		echo '<p>' . \esc_html__('設定哪些 WordPress 角色可以查看報表和明細表。', 'wp_donate') . '</p>';
	}

	/**
	 * Render view reports roles field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_view_reports_roles_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$selected = isset($settings['view_reports_roles']) ? $settings['view_reports_roles'] : [];
		$roles    = \wp_roles()->get_names();
		?>
		<fieldset>
			<?php foreach ($roles as $role_key => $role_name) : ?>
				<label>
					<input 
						type="checkbox" 
						name="wp_donate_settings[view_reports_roles][]" 
						value="<?php echo \esc_attr($role_key); ?>"
						<?php checked(\in_array($role_key, $selected, true)); ?>
					/>
					<?php echo \esc_html($role_name); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<p class="description">
			<?php echo \esc_html__('選擇可以查看報表的 WordPress 角色。管理員預設擁有所有權限。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render view details roles field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_view_details_roles_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$selected = isset($settings['view_details_roles']) ? $settings['view_details_roles'] : [];
		$roles    = \wp_roles()->get_names();
		?>
		<fieldset>
			<?php foreach ($roles as $role_key => $role_name) : ?>
				<label>
					<input 
						type="checkbox" 
						name="wp_donate_settings[view_details_roles][]" 
						value="<?php echo \esc_attr($role_key); ?>"
						<?php checked(\in_array($role_key, $selected, true)); ?>
					/>
					<?php echo \esc_html($role_name); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<p class="description">
			<?php echo \esc_html__('選擇可以查看明細表的 WordPress 角色。管理員預設擁有所有權限。', 'wp_donate'); ?>
		</p>
		<?php
	}

	/**
	 * Render field mapping section description
	 *
	 * @return void
	 */
	public static function render_field_mapping_section_description(): void {
		echo '<p>' . \esc_html__('設定 Fluent Forms 表單欄位與捐款系統欄位的對應關係。', 'wp_donate') . '</p>';
	}

	/**
	 * Render field mapping field
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public static function render_field_mapping_field(array $args): void {
		$settings = \get_option('wp_donate_settings', []);
		$form_id  = isset($settings['form_id']) ? $settings['form_id'] : '';

		if (empty($form_id)) {
			?>
			<p class="description">
				<?php echo \esc_html__('請先設定「攔截表單ID」，然後再設定欄位對應。', 'wp_donate'); ?>
			</p>
			<?php
			return;
		}

		// Get form IDs (may be comma-separated)
		$form_ids = \array_map('trim', \explode(',', $form_id));
		$form_ids = \array_filter($form_ids);

		if (empty($form_ids)) {
			?>
			<p class="description">
				<?php echo \esc_html__('請先設定「攔截表單ID」，然後再設定欄位對應。', 'wp_donate'); ?>
			</p>
			<?php
			return;
		}

		// For now, we'll show the first form ID
		$first_form_id = (int) $form_ids[0];

		// Get form schema
		$schema = \J7\WpReactPlugin\Forms\FluentFormsHandler::get_form_schema($first_form_id);
		$mapping = \J7\WpReactPlugin\Forms\FluentFormsHandler::get_field_mapping($first_form_id);

		// Define required fields
		$required_fields = [
			'donor_name'        => ['label' => \esc_html__('捐款人姓名', 'wp_donate'), 'required' => true, 'types' => ['input_text', 'input_name']],
			'donor_email'       => ['label' => \esc_html__('Email', 'wp_donate'), 'required' => true, 'types' => ['input_email']],
			'amount'            => ['label' => \esc_html__('捐款金額', 'wp_donate'), 'required' => true, 'types' => ['input_number', 'payment_amount']],
			'receipt_title'     => ['label' => \esc_html__('收據抬頭', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'input_name']],
			'personal_id'       => ['label' => \esc_html__('身分證字號', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'input_mask']],
			'company_id'        => ['label' => \esc_html__('統一編號', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'input_mask']],
			'identity_type'     => ['label' => \esc_html__('身分類型', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'donation_purpose'  => ['label' => \esc_html__('捐款用途', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'radio', 'select']],
			'payment_type'      => ['label' => \esc_html__('付款方式', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select'], 'is_payment_type' => true],
			'interaction_method' => ['label' => \esc_html__('互動方式', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'radio', 'select']],
			'need_receipt'      => ['label' => \esc_html__('是否需要捐款收據', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'anonymous_credit'  => ['label' => \esc_html__('徵信匿名', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'mobile_phone'      => ['label' => \esc_html__('行動電話', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'phone', 'input_mask']],
			'upload_tax_bureau' => ['label' => \esc_html__('是否上傳國稅局', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'gender'            => ['label' => \esc_html__('性別', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'birthday'          => ['label' => \esc_html__('生日', 'wp_donate'), 'required' => false, 'types' => ['input_date', 'input_text']],
			'contact_address'   => ['label' => \esc_html__('聯絡地址', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'address']],
			'occupation'        => ['label' => \esc_html__('職業', 'wp_donate'), 'required' => false, 'types' => ['input_text', 'radio', 'select']],
			'marital_status'    => ['label' => \esc_html__('婚姻狀態', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'receipt_delivery'  => ['label' => \esc_html__('收據寄發', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'donation_type'     => ['label' => \esc_html__('捐款類別（單次/定期定額）', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'recurring_payment_method' => ['label' => \esc_html__('定期定額捐款方式', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
			'recurring_period_times'   => ['label' => \esc_html__('定期捐款期數', 'wp_donate'), 'required' => false, 'types' => ['radio', 'select']],
		];

		// Extract available fields from schema for dropdown
		$available_fields = [];
		if ($schema && isset($schema['fields'])) {
			$available_fields = self::extract_form_fields($schema['fields']);
		}

		?>
		<div id="wp-donate-field-mapping-container" data-form-id="<?php echo \esc_attr($first_form_id); ?>">
			<?php if ($schema === false) : ?>
				<p class="description error">
					<?php echo \esc_html__('無法取得表單結構，請確認表單ID是否正確。', 'wp_donate'); ?>
				</p>
			<?php else : ?>
				<table class="widefat">
					<thead>
						<tr>
							<th><?php echo \esc_html__('系統欄位', 'wp_donate'); ?></th>
							<th><?php echo \esc_html__('Name Attribute', 'wp_donate'); ?></th>
							<th><?php echo \esc_html__('容器 Class', 'wp_donate'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($required_fields as $internal_key => $field_info) : ?>
							<?php
							$current_mapping = $mapping && isset($mapping['mapping'][$internal_key]) ? $mapping['mapping'][$internal_key] : null;
							$field_name = $current_mapping['field_name'] ?? '';
							$container_class = $current_mapping['container_class'] ?? '';
							$is_payment_type = isset($field_info['is_payment_type']) && $field_info['is_payment_type'];
							?>
							<tr>
								<td>
									<strong><?php echo \esc_html($field_info['label']); ?></strong>
									<?php if ($field_info['required']) : ?>
										<span class="required">*</span>
									<?php endif; ?>
									<?php if ($is_payment_type) : ?>
										<br>
										<small style="color: #666;">
											<?php echo \esc_html__('注意：請在 Fluent Forms 中將選項的 Value 設定為藍新付款方式代碼（如：CREDIT, VACC, CVS 等）', 'wp_donate'); ?>
										</small>
									<?php endif; ?>
								</td>
								<td>
									<?php if (!empty($available_fields)) : ?>
										<select 
											class="regular-text field-name-select" 
											data-internal-key="<?php echo \esc_attr($internal_key); ?>"
											data-field-types="<?php echo \esc_attr(\wp_json_encode($field_info['types'] ?? [])); ?>"
										>
											<option value=""><?php echo \esc_html__('-- 請選擇 --', 'wp_donate'); ?></option>
											<?php foreach ($available_fields as $field) : ?>
												<?php
												$is_match = false;
												if (isset($field_info['types']) && \in_array($field['type'], $field_info['types'], true)) {
													$is_match = true;
												}
												$selected = ($field['name'] === $field_name) ? 'selected' : '';
												?>
												<option 
													value="<?php echo \esc_attr($field['name']); ?>" 
													data-type="<?php echo \esc_attr($field['type']); ?>"
													<?php echo $selected; ?>
													<?php echo $is_match ? 'style="font-weight: bold; color: #2271b1;"' : ''; ?>
												>
													<?php echo \esc_html($field['label'] . ' (' . $field['name'] . ')'); ?>
												</option>
											<?php endforeach; ?>
										</select>
										<br>
										<small style="color: #666;">
											<?php echo \esc_html__('或手動輸入：', 'wp_donate'); ?>
										</small>
									<?php endif; ?>
									<input 
										type="text" 
										class="regular-text field-name-input" 
										data-internal-key="<?php echo \esc_attr($internal_key); ?>"
										value="<?php echo \esc_attr($field_name); ?>"
										placeholder="<?php echo \esc_attr__('例如: input_text-1, input_email-2', 'wp_donate'); ?>"
										style="margin-top: 5px;"
									/>
								</td>
								<td>
									<input 
										type="text" 
										class="regular-text container-class-input" 
										data-internal-key="<?php echo \esc_attr($internal_key); ?>"
										value="<?php echo \esc_attr($container_class); ?>"
										placeholder="<?php echo \esc_attr__('例如: ff-donor-name', 'wp_donate'); ?>"
									/>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">
					<?php echo \esc_html__('請輸入 Fluent Forms 表單欄位設定中的「Name Attribute」和「Container Class」。', 'wp_donate'); ?>
					<br>
					<strong><?php echo \esc_html__('Name Attribute：', 'wp_donate'); ?></strong><?php echo \esc_html__('在 Fluent Forms 編輯器中，點擊欄位 → 進階設定 → Name Attribute（例如：input_text-1, input_email-2）', 'wp_donate'); ?>
					<br>
					<strong><?php echo \esc_html__('容器 Class：', 'wp_donate'); ?></strong><?php echo \esc_html__('在 Fluent Forms 編輯器中，點擊欄位 → 進階設定 → Container Class（例如：ff-donor-name）', 'wp_donate'); ?>
				</p>
				<p>
					<button type="button" class="button button-secondary" id="wp-donate-save-mapping">
						<?php echo \esc_html__('儲存欄位對應', 'wp_donate'); ?>
					</button>
					<span id="wp-donate-mapping-message" style="margin-left: 10px;"></span>
				</p>
			<?php endif; ?>
		</div>

		<script>
		jQuery(document).ready(function($) {
			// Auto-fill input when select changes
			$('.field-name-select').on('change', function() {
				var selectValue = $(this).val();
				var internalKey = $(this).data('internal-key');
				if (selectValue) {
					$('.field-name-input[data-internal-key="' + internalKey + '"]').val(selectValue);
				}
			});

			// Auto-select matching option when input changes
			$('.field-name-input').on('input', function() {
				var inputValue = $(this).val().trim();
				var internalKey = $(this).data('internal-key');
				var $select = $('.field-name-select[data-internal-key="' + internalKey + '"]');
				
				if (inputValue) {
					$select.find('option').each(function() {
						if ($(this).val() === inputValue) {
							$select.val(inputValue);
							return false;
						}
					});
				} else {
					$select.val('');
				}
			});

			// Auto-fill based on field type matching
			$('.field-name-select').each(function() {
				var $select = $(this);
				var internalKey = $select.data('internal-key');
				var currentValue = $('.field-name-input[data-internal-key="' + internalKey + '"]').val();

				// Get field types - jQuery data() auto-parses JSON, so check if it's already an array
				var fieldTypesData = $select.data('field-types');
				var fieldTypes = [];
				
				if (Array.isArray(fieldTypesData)) {
					// Already parsed by jQuery
					fieldTypes = fieldTypesData;
				} else if (typeof fieldTypesData === 'string') {
					// Still a string, need to parse
					try {
						fieldTypes = JSON.parse(fieldTypesData);
					} catch (e) {
						console.error('WP Donate: Failed to parse field-types:', e);
						fieldTypes = [];
					}
				} else {
					// Try to get from attribute directly
					var attrValue = $select.attr('data-field-types');
					if (attrValue) {
						try {
							fieldTypes = JSON.parse(attrValue);
						} catch (e) {
							console.error('WP Donate: Failed to parse field-types from attr:', e);
							fieldTypes = [];
						}
					}
				}

				// If no current value, try to auto-select by type
				if (!currentValue && fieldTypes.length > 0) {
					$select.find('option').each(function() {
						var optionType = $(this).data('type');
						if (fieldTypes.indexOf(optionType) !== -1) {
							var optionValue = $(this).val();
							if (optionValue) {
								$select.val(optionValue);
								$('.field-name-input[data-internal-key="' + internalKey + '"]').val(optionValue);
								return false;
							}
						}
					});
				}
			});

			$('#wp-donate-save-mapping').on('click', function() {
				var formId = $('#wp-donate-field-mapping-container').data('form-id');
				var mapping = {};

				$('.field-name-input').each(function() {
					var internalKey = $(this).data('internal-key');
					var fieldName = $(this).val().trim();
					var containerClass = $('.container-class-input[data-internal-key="' + internalKey + '"]').val().trim();

					if (fieldName || containerClass) {
						mapping[internalKey] = {
							field_name: fieldName,
							container_class: containerClass
						};
					}
				});

				$('#wp-donate-mapping-message').html('<?php echo \esc_js(\esc_html__('儲存中...', 'wp_donate')); ?>');

				var ajaxUrl = '<?php echo \esc_url_raw(\rest_url(Plugin::$kebab . '/v1/forms/')); ?>' + formId + '/mapping';
				var nonce = '<?php echo \esc_js(\wp_create_nonce('wp_rest')); ?>';

				console.log('WP Donate: Saving mapping to:', ajaxUrl);
				console.log('WP Donate: Mapping data:', mapping);

				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					beforeSend: function(xhr) {
						xhr.setRequestHeader('X-WP-Nonce', nonce);
						xhr.setRequestHeader('Content-Type', 'application/json');
					},
					data: JSON.stringify({
						mapping: mapping
					}),
					dataType: 'json',
					success: function(response) {
						console.log('WP Donate: Save response:', response);
						if (response && response.success) {
							$('#wp-donate-mapping-message').html('<span style="color: green;"><?php echo \esc_js(\esc_html__('欄位對應已儲存', 'wp_donate')); ?></span>');
						} else {
							var errorMsg = (response && response.message) ? response.message : '<?php echo \esc_js(\esc_html__('儲存失敗', 'wp_donate')); ?>';
							$('#wp-donate-mapping-message').html('<span style="color: red;">' + errorMsg + '</span>');
						}
					},
					error: function(xhr, status, error) {
						console.error('WP Donate: AJAX error:', xhr, status, error);
						console.error('WP Donate: Response text:', xhr.responseText);
						var errorMsg = '<?php echo \esc_js(\esc_html__('發生錯誤，請重試', 'wp_donate')); ?>';
						if (xhr.responseJSON && xhr.responseJSON.message) {
							errorMsg = xhr.responseJSON.message;
						} else if (xhr.responseText) {
							try {
								var errorResponse = JSON.parse(xhr.responseText);
								if (errorResponse.message) {
									errorMsg = errorResponse.message;
								}
							} catch (e) {
								// If response is not JSON, use status text
								if (xhr.statusText) {
									errorMsg = 'HTTP ' + xhr.status + ': ' + xhr.statusText;
								}
							}
						} else if (xhr.statusText) {
							errorMsg = 'HTTP ' + xhr.status + ': ' + xhr.statusText;
						}
						$('#wp-donate-mapping-message').html('<span style="color: red;">' + errorMsg + '</span>');
					}
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * Extract form fields from schema
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return array<array<string, mixed>> Extracted fields.
	 */
	private static function extract_form_fields(array $fields): array {
		$extracted = [];

		foreach ($fields as $field) {
			// Skip container fields
			if (isset($field['columns'])) {
				// Recursively extract from columns
				foreach ($field['columns'] as $column) {
					if (isset($column['fields'])) {
						$extracted = \array_merge($extracted, self::extract_form_fields($column['fields']));
					}
				}
				continue;
			}

			// Get field name attribute
			$name = $field['attributes']['name'] ?? '';
			if (empty($name)) {
				continue;
			}

			// Get field label
			$label = $field['settings']['label'] ?? $field['settings']['admin_label'] ?? $name;

			// Get field type
			$type = $field['element'] ?? '';

			// Get container class
			$container_class = $field['attributes']['class'] ?? '';

			// Extract options for radio/select fields
			$options = [];
			if (\in_array($type, ['radio', 'select'], true)) {
				$options_raw = $field['options'] ?? $field['settings']['options'] ?? [];
				if (\is_array($options_raw)) {
					foreach ($options_raw as $key => $option) {
						if (\is_array($option)) {
							// Format: ['label' => 'Label', 'value' => 'value']
							$options[] = [
								'label' => $option['label'] ?? $option['text'] ?? $key,
								'value' => $option['value'] ?? $key,
							];
						} else {
							// Format: ['value' => 'Label'] or ['key' => 'Label']
							$options[] = [
								'label' => $option,
								'value' => $key,
							];
						}
					}
				}
			}

			$extracted[] = [
				'name'           => $name,
				'label'          => $label,
				'type'           => $type,
				'container_class' => $container_class,
				'options'        => $options,
			];
		}

		return $extracted;
	}

	/**
	 * Register REST API routes
	 *
	 * @return void
	 */
	public static function register_rest_routes(): void {
		// Get form schema
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/forms/(?P<form_id>\d+)/schema',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_form_schema'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
			]
		);

		// Get form field mapping
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/forms/(?P<form_id>\d+)/mapping',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_form_mapping'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
			]
		);

		// Save form field mapping
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/forms/(?P<form_id>\d+)/mapping',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'save_form_mapping'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'mapping' => [
						'type'              => 'object',
						'required'          => false, // Make it optional to avoid validation issues
						'validate_callback' => function($param) {
							// Allow any value, we'll validate in the callback
							return true;
						},
					],
				],
			]
		);
	}

	/**
	 * Check permissions
	 *
	 * @return bool
	 */
	public static function check_permissions(): bool {
		return \current_user_can('manage_options');
	}

	/**
	 * Get form schema
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_form_schema(\WP_REST_Request $request): \WP_REST_Response {
		$form_id = (int) $request->get_param('form_id');

		$schema = \J7\WpReactPlugin\Forms\FluentFormsHandler::get_form_schema($form_id);

		if ($schema === false) {
			return new \WP_REST_Response(
				['success' => false, 'message' => \esc_html__('無法取得表單結構', 'wp_donate')],
				404
			);
		}

		return new \WP_REST_Response(['success' => true, 'data' => $schema], 200);
	}

	/**
	 * Get form field mapping
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_form_mapping(\WP_REST_Request $request): \WP_REST_Response {
		$form_id = (int) $request->get_param('form_id');

		$mapping = \J7\WpReactPlugin\Forms\FluentFormsHandler::get_field_mapping($form_id);

		if ($mapping === false) {
			return new \WP_REST_Response(
				['success' => false, 'message' => \esc_html__('尚未設定欄位對應', 'wp_donate')],
				404
			);
		}

		return new \WP_REST_Response(['success' => true, 'data' => $mapping], 200);
	}

	/**
	 * Save form field mapping
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function save_form_mapping(\WP_REST_Request $request): \WP_REST_Response {
		$form_id = (int) $request->get_param('form_id');
		
		// Get mapping from request - try multiple methods
		$mapping = null;
		
		// Method 1: Try JSON body
		$json_params = $request->get_json_params();
		if (!empty($json_params) && isset($json_params['mapping'])) {
			$mapping = $json_params['mapping'];
		}
		
		// Method 2: Try request parameter
		if (empty($mapping)) {
			$mapping = $request->get_param('mapping');
		}
		
		// Method 3: Try raw body if it's a string
		if (empty($mapping)) {
			$body = $request->get_body();
			if (!empty($body)) {
				$body_data = \json_decode($body, true);
				if (\json_last_error() === JSON_ERROR_NONE && isset($body_data['mapping'])) {
					$mapping = $body_data['mapping'];
				}
			}
		}

		\error_log('WP Donate: Saving mapping for form ' . $form_id);
		\error_log('WP Donate: Mapping data type: ' . \gettype($mapping));
		\error_log('WP Donate: Mapping data: ' . \wp_json_encode($mapping));

		if (empty($mapping) || !\is_array($mapping)) {
			\error_log('WP Donate: Invalid mapping data - empty or not array. Type: ' . \gettype($mapping));
			return new \WP_REST_Response(
				['success' => false, 'message' => \esc_html__('欄位對應資料格式錯誤', 'wp_donate')],
				400
			);
		}

		$result = \J7\WpReactPlugin\Forms\FluentFormsHandler::save_field_mapping($form_id, $mapping);

		if ($result === false) {
			\error_log('WP Donate: Failed to save mapping');
			return new \WP_REST_Response(
				['success' => false, 'message' => \esc_html__('儲存失敗', 'wp_donate')],
				500
			);
		}

		\error_log('WP Donate: Mapping saved successfully');
		return new \WP_REST_Response(
			['success' => true, 'message' => \esc_html__('欄位對應已儲存', 'wp_donate')],
			200
		);
	}

	/**
	 * Render settings page
	 *
	 * @return void
	 */
	public static function render_settings_page(): void {
		// Check user capabilities
		if (!\current_user_can('manage_options')) {
			return;
		}

		// Show settings saved message
		if (isset($_GET['settings-updated'])) {
			\add_settings_error(
				'wp_donate_messages',
				'wp_donate_message',
				\esc_html__('設定已儲存', 'wp_donate'),
				'success'
			);
		}

		\settings_errors('wp_donate_messages');
		?>
		<div class="wrap">
			<h1><?php echo \esc_html(\get_admin_page_title()); ?></h1>
			<form action="options.php" method="post">
				<?php
				\settings_fields('wp_donate_settings_group');
				\do_settings_sections(self::MENU_SLUG);
				\submit_button(\esc_html__('儲存設定', 'wp_donate'));
				?>
			</form>
		</div>
		<?php
	}

}
