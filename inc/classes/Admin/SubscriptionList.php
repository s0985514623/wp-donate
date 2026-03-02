<?php
/**
 * Subscription List Admin Page
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Admin;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Subscription;
use J7\WpReactPlugin\Payment\NewebPayPeriodAPI;

if (class_exists('J7\WpReactPlugin\Admin\SubscriptionList')) {
	return;
}

/**
 * Class SubscriptionList
 */
final class SubscriptionList {
	use \J7\WpUtils\Traits\SingletonTrait;

	const MENU_SLUG = 'wp_donate_subscriptions';

	public function __construct() {
		\add_action('admin_menu', [__CLASS__, 'register_menu_pages'], 25);
		\add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
	}

	public static function register_menu_pages(): void {
		\add_submenu_page(
			Settings::MENU_SLUG,
			\esc_html__('定期定額管理', 'wp_donate'),
			\esc_html__('定期定額管理', 'wp_donate'),
			'manage_options',
			self::MENU_SLUG,
			[__CLASS__, 'render_page']
		);
	}

	public static function register_rest_routes(): void {
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/subscriptions',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_subscriptions'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'page'       => ['type' => 'integer', 'default' => 1],
					'per_page'   => ['type' => 'integer', 'default' => 20],
					'status'     => ['type' => 'string', 'default' => ''],
					'donor_name' => ['type' => 'string', 'default' => ''],
					'donor_email' => ['type' => 'string', 'default' => ''],
					'date_from'  => ['type' => 'string', 'default' => ''],
					'date_to'    => ['type' => 'string', 'default' => ''],
				],
			]
		);

		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/subscriptions/(?P<id>\d+)/alter-status',
			[
				'methods'             => 'POST',
				'callback'            => [__CLASS__, 'alter_subscription_status'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'id'          => ['type' => 'integer', 'required' => true],
					'alter_type'  => ['type' => 'string', 'required' => true],
					'local_only'  => ['type' => 'boolean', 'default' => false],
				],
			]
		);
	}

	public static function check_permissions(): bool {
		return \current_user_can('manage_options');
	}

	/**
	 * GET /subscriptions
	 */
	public static function get_subscriptions(\WP_REST_Request $request): \WP_REST_Response {
		$page     = (int) $request->get_param('page');
		$per_page = \min((int) $request->get_param('per_page'), 100);
		$offset   = ($page - 1) * $per_page;

		$query_args = [
			'status'      => $request->get_param('status') ?: '',
			'donor_name'  => $request->get_param('donor_name') ?: '',
			'donor_email' => $request->get_param('donor_email') ?: '',
			'date_from'   => $request->get_param('date_from') ?: '',
			'date_to'     => $request->get_param('date_to') ?: '',
			'limit'       => $per_page,
			'offset'      => $offset,
			'orderby'     => 'created_at',
			'order'       => 'DESC',
		];

		$items = Subscription::query($query_args);
		$total = Subscription::count($query_args);

		$data = [];
		foreach ($items as $item) {
			$data[] = [
				'id'               => (int) $item->id,
				'subscription_no'  => $item->subscription_no,
				'period_no'        => $item->period_no,
				'mer_order_no'     => $item->mer_order_no,
				'donor_name'       => $item->donor_name,
				'donor_email'      => $item->donor_email,
				'amount'           => (int) $item->amount,
				'period_type'      => $item->period_type,
				'period_point'     => $item->period_point,
				'period_times'     => (int) $item->period_times,
				'executed_times'   => (int) $item->executed_times,
				'status'           => $item->status,
				'created_at'       => $item->created_at,
			];
		}

		return new \WP_REST_Response([
			'data'        => $data,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => (int) \ceil($total / $per_page),
		], 200);
	}

	/**
	 * POST /subscriptions/{id}/alter-status
	 *
	 * 藍新 Period API 僅支援 suspend（暫停）與 restart（恢復），不支援 terminate。
	 * 終止需先至藍新後台手動終止委託，再於本系統標記為已終止。
	 */
	public static function alter_subscription_status(\WP_REST_Request $request): \WP_REST_Response {
		$id         = (int) $request->get_param('id');
		$alter_type = \sanitize_text_field($request->get_param('alter_type'));
		$local_only = (bool) $request->get_param('local_only');

		$valid_types = ['suspend', 'terminate', 'restart'];
		if (!\in_array($alter_type, $valid_types, true)) {
			return new \WP_REST_Response(['success' => false, 'message' => 'Invalid alter_type'], 400);
		}

		$subscription = Subscription::get($id);
		if (!$subscription) {
			return new \WP_REST_Response(['success' => false, 'message' => 'Subscription not found'], 404);
		}

		$status_map = [
			'suspend'   => Subscription::STATUS_SUSPENDED,
			'terminate' => Subscription::STATUS_TERMINATED,
			'restart'   => Subscription::STATUS_ACTIVE,
		];
		$new_status = $status_map[$alter_type] ?? $subscription->status;

		// terminate：藍新 API 不支援，改為僅更新本地狀態（需使用者已於藍新後台手動終止）
		if ($alter_type === 'terminate') {
			Subscription::update($id, ['status' => Subscription::STATUS_TERMINATED]);
			\error_log('WP Donate: Subscription ' . $id . ' marked as terminated (local only; user must terminate in NewebPay backend first)');
			return new \WP_REST_Response([
				'success' => true,
				'status'  => Subscription::STATUS_TERMINATED,
				'message'  => '已標記為終止。若尚未於藍新後台終止委託，請至藍新後台手動終止。',
			], 200);
		}

		// suspend / restart：若 local_only，直接更新本系統
		if ($local_only) {
			Subscription::update($id, ['status' => $new_status]);
			\error_log('WP Donate: Subscription ' . $id . ' status changed to ' . $new_status . ' (local only)');
			return new \WP_REST_Response([
				'success' => true,
				'status'  => $new_status,
				'message'  => '已更新本系統狀態。請同步至藍新後台手動暫停/恢復委託。',
			], 200);
		}

		if (empty($subscription->period_no)) {
			return new \WP_REST_Response(['success' => false, 'message' => 'Subscription has no period_no (not yet activated)'], 400);
		}

		$result = NewebPayPeriodAPI::alter_status(
			$subscription->mer_order_no,
			$subscription->period_no,
			$alter_type
		);

		if (isset($result['success']) && $result['success'] === true) {
			Subscription::update($id, ['status' => $new_status]);
			\error_log('WP Donate: Subscription ' . $id . ' status changed to ' . $new_status . ' via alter_type=' . $alter_type);
			return new \WP_REST_Response([
				'success'    => true,
				'status'     => $new_status,
				'api_result' => $result['data'],
			], 200);
		}

		$error_msg = $result['error'] ?? 'Failed to alter subscription status via NewebPay API';
		$response  = [
			'success'           => false,
			'message'           => $error_msg,
			'local_only_allowed' => true,
		];
		return new \WP_REST_Response($response, 500);
	}

	public static function render_page(): void {
		if (!\current_user_can('manage_options')) {
			\wp_die(\esc_html__('您沒有權限查看此頁面。', 'wp_donate'));
		}
		?>
		<div class="wrap">
			<h1><?php echo \esc_html(\get_admin_page_title()); ?></h1>
			<div id="my_app" data-wp-donate-page="subscriptions"></div>
		</div>
		<?php
	}
}
