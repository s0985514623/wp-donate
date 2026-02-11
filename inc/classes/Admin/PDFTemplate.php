<?php
/**
 * PDF Template Management
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Admin;

use J7\WpReactPlugin\Plugin;

if (class_exists('J7\WpReactPlugin\Admin\PDFTemplate')) {
	return;
}

/**
 * Class PDFTemplate
 */
final class PDFTemplate {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Menu slug
	 */
	const MENU_SLUG = 'wp_donate_pdf_template';

	/**
	 * Constructor
	 */
	public function __construct() {
		\add_action('admin_menu', [__CLASS__, 'register_menu_pages'], 20);
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	/**
	 * Register menu pages
	 *
	 * @return void
	 */
	public static function register_menu_pages(): void {
		// PDF Template submenu page
		\add_submenu_page(
			Settings::MENU_SLUG,
			\esc_html__('PDF 模板設定', 'wp_donate'),
			\esc_html__('PDF 模板設定', 'wp_donate'),
			'manage_options',
			self::MENU_SLUG,
			[__CLASS__, 'render_template_page']
		);
	}

	/**
	 * Register REST API routes
	 *
	 * @return void
	 */
	public static function register_rest_routes(): void {
		// Get active template
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/pdf-template',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_template'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [],
			]
		);

		// Upload template
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/pdf-template/upload',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'upload_template'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
			]
		);

		// Save field mapping
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/pdf-template/mapping',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'save_mapping'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'mapping' => [
						'type'     => 'object',
						'required' => true,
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
	 * Get active template
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_template(\WP_REST_Request $request): \WP_REST_Response {
		global $wpdb;

		$table = $wpdb->prefix . 'donation_templates';

		$template = $wpdb->get_row(
			"SELECT * FROM {$table} WHERE is_active = 1 ORDER BY id DESC LIMIT 1"
		);

		if (!$template) {
			// Return 200 with success: false instead of 404 to avoid 400 error
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => \esc_html__('尚未上傳 PDF 模板', 'wp_donate'),
					'data'    => null,
				],
				200
			);
		}

		$mapping = \json_decode($template->mapping_json, true);

		// Get file URL
		$file_url = \wp_get_attachment_url($template->file_id);

		return new \WP_REST_Response(
			[
				'success' => true,
				'data'    => [
					'id'         => $template->id,
					'name'       => $template->name,
					'file_id'    => $template->file_id,
					'file_url'   => $file_url,
					'mapping'    => $mapping,
					'is_active'  => (bool) $template->is_active,
					'created_at' => $template->created_at,
					'updated_at' => $template->updated_at,
				],
			],
			200
		);
	}

	/**
	 * Upload template
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_template(\WP_REST_Request $request) {
		if (!isset($_FILES['file'])) {
			return new \WP_Error('no_file', \esc_html__('請選擇要上傳的 PDF 檔案', 'wp_donate'), ['status' => 400]);
		}

		$file = $_FILES['file'];

		// Validate file type
		if ($file['type'] !== 'application/pdf') {
			return new \WP_Error('invalid_type', \esc_html__('只能上傳 PDF 檔案', 'wp_donate'), ['status' => 400]);
		}

		// Upload file
		require_once \ABSPATH . 'wp-admin/includes/file.php';
		require_once \ABSPATH . 'wp-admin/includes/media.php';
		require_once \ABSPATH . 'wp-admin/includes/image.php';

		$upload = \wp_handle_upload($file, ['test_form' => false]);

		if (isset($upload['error'])) {
			return new \WP_Error('upload_error', $upload['error'], ['status' => 500]);
		}

		// Create attachment
		$attachment = [
			'post_mime_type' => 'application/pdf',
			'post_title'     => \sanitize_file_name($file['name']),
			'post_content'   => '',
			'post_status'    => 'inherit',
		];

		$attachment_id = \wp_insert_attachment($attachment, $upload['file']);

		if (\is_wp_error($attachment_id)) {
			return $attachment_id;
		}

		// Generate attachment metadata
		\wp_update_attachment_metadata($attachment_id, \wp_generate_attachment_metadata($attachment_id, $upload['file']));

		// Deactivate old templates
		global $wpdb;
		$table = $wpdb->prefix . 'donation_templates';
		$wpdb->update(
			$table,
			['is_active' => 0],
			['is_active' => 1],
			['%d'],
			['%d']
		);

		// Create new template record
		$template_name = $request->get_param('name') ?: \sanitize_file_name($file['name']);
		$now           = \current_time('mysql');

		// Default empty mapping
		$default_mapping = [
			'donor_name'       => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
			'id_number'        => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
			'donation_purpose' => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
			'payment_method'   => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
			'amount'           => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
			'donation_no'      => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
			'donation_date'    => ['page' => 1, 'x' => 0, 'y' => 0, 'size' => 12, 'font' => 'NotoSansTC'],
		];

		$result = $wpdb->insert(
			$table,
			[
				'name'        => $template_name,
				'file_id'     => $attachment_id,
				'mapping_json' => \wp_json_encode($default_mapping),
				'is_active'   => 1,
				'created_at'  => $now,
				'updated_at'  => $now,
			],
			['%s', '%d', '%s', '%d', '%s', '%s']
		);

		if ($result === false) {
			return new \WP_Error('db_error', \esc_html__('儲存模板失敗', 'wp_donate'), ['status' => 500]);
		}

		$template_id = (int) $wpdb->insert_id;

		return new \WP_REST_Response(
			[
				'success'    => true,
				'message'    => \esc_html__('PDF 模板上傳成功', 'wp_donate'),
				'template_id' => $template_id,
				'file_url'   => \wp_get_attachment_url($attachment_id),
			],
			200
		);
	}

	/**
	 * Save field mapping
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_mapping(\WP_REST_Request $request) {
		$mapping = $request->get_param('mapping');
		$template_id = $request->get_param('template_id');

		if (empty($mapping) || !\is_array($mapping)) {
			return new \WP_Error('invalid_mapping', \esc_html__('欄位對應資料格式錯誤', 'wp_donate'), ['status' => 400]);
		}

		global $wpdb;
		$table = $wpdb->prefix . 'donation_templates';

		// If no template_id, get active template
		if (empty($template_id)) {
			$template = $wpdb->get_row(
				"SELECT id FROM {$table} WHERE is_active = 1 ORDER BY id DESC LIMIT 1"
			);
			if (!$template) {
				return new \WP_Error('no_template', \esc_html__('找不到活動的模板', 'wp_donate'), ['status' => 404]);
			}
			$template_id = $template->id;
		}

		// Validate mapping structure
		$validated_mapping = [];
		$allowed_fields = ['donor_name', 'id_number', 'donation_purpose', 'payment_method', 'amount', 'donation_no', 'donation_date'];

		foreach ($mapping as $field_key => $field_config) {
			if (!\in_array($field_key, $allowed_fields, true)) {
				continue;
			}

			$validated_mapping[$field_key] = [
				'page' => (int) ($field_config['page'] ?? 1),
				'x'    => (float) ($field_config['x'] ?? 0),
				'y'    => (float) ($field_config['y'] ?? 0),
				'size' => (float) ($field_config['size'] ?? 12),
				'font' => \sanitize_text_field($field_config['font'] ?? 'NotoSansTC'),
			];
		}

		$result = $wpdb->update(
			$table,
			[
				'mapping_json' => \wp_json_encode($validated_mapping),
				'updated_at'   => \current_time('mysql'),
			],
			['id' => $template_id],
			['%s', '%s'],
			['%d']
		);

		if ($result === false) {
			return new \WP_Error('db_error', \esc_html__('儲存欄位對應失敗', 'wp_donate'), ['status' => 500]);
		}

		return new \WP_REST_Response(
			[
				'success' => true,
				'message' => \esc_html__('欄位對應已儲存', 'wp_donate'),
			],
			200
		);
	}

	/**
	 * Render template page
	 *
	 * @return void
	 */
	public static function render_template_page(): void {
		// Check user capabilities
		if (!self::check_permissions()) {
			\wp_die(\esc_html__('您沒有權限查看此頁面。', 'wp_donate'));
		}
		?>
		<div class="wrap">
			<h1><?php echo \esc_html(\get_admin_page_title()); ?></h1>
			<div id="my_app" data-wp-donate-page="pdf-template"></div>
		</div>
		<?php
	}
}
