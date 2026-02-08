<?php
/**
 * Reports
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Admin;

use J7\WpReactPlugin\Plugin;
use J7\WpReactPlugin\Models\Donation;

if (class_exists('J7\WpReactPlugin\Admin\Reports')) {
	return;
}

/**
 * Class Reports
 */
final class Reports {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Menu slug
	 */
	const MENU_SLUG = 'wp_donate_reports';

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
		// Reports submenu page
		\add_submenu_page(
			Settings::MENU_SLUG,
			\esc_html__('捐款報表', 'wp_donate'),
			\esc_html__('捐款報表', 'wp_donate'),
			'manage_options',
			self::MENU_SLUG,
			[__CLASS__, 'render_reports_page']
		);
	}

	/**
	 * Register REST API routes
	 *
	 * @return void
	 */
	public static function register_rest_routes(): void {
		\register_rest_route(
			Plugin::$kebab . '/v1',
			'/reports/data',
			[
				'methods'             => 'GET',
				'callback'            => [__CLASS__, 'get_reports_data'],
				'permission_callback' => [__CLASS__, 'check_permissions'],
				'args'                => [
					'period' => [
						'type'     => 'string',
						'default'  => 'daily',
						'enum'     => ['daily', 'weekly', 'monthly', 'custom'],
						'required' => false,
						'validate_callback' => function($param) {
							return \in_array($param, ['daily', 'weekly', 'monthly', 'custom'], true);
						},
					],
					'date_from' => [
						'type'     => 'string',
						'required' => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'date_to' => [
						'type'     => 'string',
						'required' => false,
						'sanitize_callback' => 'sanitize_text_field',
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
		// Administrator has full access
		if (\current_user_can('manage_options')) {
			return true;
		}

		// Check custom capability
		if (\current_user_can(\J7\WpReactPlugin\Utils\Capabilities::VIEW_REPORTS)) {
			return true;
		}

		// Fallback: check role-based permission
		$settings = \get_option('wp_donate_settings', []);
		$view_reports_roles = $settings['view_reports_roles'] ?? [];

		if (empty($view_reports_roles)) {
			return false;
		}

		$user = \wp_get_current_user();
		if (!$user || !$user->ID) {
			return false;
		}

		foreach ($view_reports_roles as $role) {
			if (\in_array($role, $user->roles, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get reports data
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_reports_data(\WP_REST_Request $request): \WP_REST_Response {
		$period    = $request->get_param('period') ?? 'daily';
		$date_from = $request->get_param('date_from');
		$date_to   = $request->get_param('date_to');

		// Determine date range
		$date_range = self::get_date_range($period, $date_from, $date_to);

		// Get report data
		$data = self::calculate_report_data($date_range['from'], $date_range['to']);

		return new \WP_REST_Response($data, 200);
	}

	/**
	 * Get date range based on period
	 *
	 * @param string      $period Period type.
	 * @param string|null $date_from Custom date from.
	 * @param string|null $date_to Custom date to.
	 * @return array<string, string> Date range.
	 */
	private static function get_date_range(string $period, ?string $date_from, ?string $date_to): array {
		$now = \current_time('mysql');

		switch ($period) {
			case 'daily':
				// Last 7 days
				$from = \date('Y-m-d 00:00:00', \strtotime('-7 days', \strtotime($now)));
				$to   = \date('Y-m-d 23:59:59', \strtotime($now));
				break;

			case 'weekly':
				// Last 4 weeks
				$from = \date('Y-m-d 00:00:00', \strtotime('-4 weeks', \strtotime($now)));
				$to   = \date('Y-m-d 23:59:59', \strtotime($now));
				break;

			case 'monthly':
				// Last 12 months
				$from = \date('Y-m-01 00:00:00', \strtotime('-12 months', \strtotime($now)));
				$to   = \date('Y-m-d 23:59:59', \strtotime($now));
				break;

			case 'custom':
				$from = $date_from ? \date('Y-m-d 00:00:00', \strtotime($date_from)) : \date('Y-m-d 00:00:00', \strtotime('-7 days', \strtotime($now)));
				$to   = $date_to ? \date('Y-m-d 23:59:59', \strtotime($date_to)) : \date('Y-m-d 23:59:59', \strtotime($now));
				break;

			default:
				// Default: last 7 days
				$from = \date('Y-m-d 00:00:00', \strtotime('-7 days', \strtotime($now)));
				$to   = \date('Y-m-d 23:59:59', \strtotime($now));
		}

		return [
			'from' => $from,
			'to'   => $to,
		];
	}

	/**
	 * Calculate report data
	 *
	 * @param string $date_from Date from.
	 * @param string $date_to Date to.
	 * @return array<string, mixed> Report data.
	 */
	private static function calculate_report_data(string $date_from, string $date_to): array {
		global $wpdb;

		$table = $wpdb->prefix . 'donations';

		// Get all donations in date range
		$donations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} 
				WHERE donation_date >= %s 
				AND donation_date <= %s 
				AND status = 'paid'
				ORDER BY donation_date ASC",
				$date_from,
				$date_to
			)
		);

		// Group by period
		$daily_data   = [];
		$weekly_data  = [];
		$monthly_data = [];

		$total_amount    = 0;
		$total_count     = 0;
		$unique_donors   = [];
		$amount_by_donor = [];

		foreach ($donations as $donation) {
			$date = \strtotime($donation->donation_date);
			$day   = \date('Y-m-d', $date);
			$week  = \date('Y-W', $date);
			$month = \date('Y-m', $date);

			// Daily data
			if (!isset($daily_data[$day])) {
				$daily_data[$day] = [
					'date'         => $day,
					'total_amount' => 0,
					'count'        => 0,
					'unique_donors' => 0,
					'avg_amount'   => 0,
				];
			}
			$daily_data[$day]['total_amount'] += $donation->amount;
			$daily_data[$day]['count']++;

			// Weekly data
			if (!isset($weekly_data[$week])) {
				$weekly_data[$week] = [
					'week'         => $week,
					'total_amount' => 0,
					'count'        => 0,
					'unique_donors' => 0,
					'avg_amount'   => 0,
				];
			}
			$weekly_data[$week]['total_amount'] += $donation->amount;
			$weekly_data[$week]['count']++;

			// Monthly data
			if (!isset($monthly_data[$month])) {
				$monthly_data[$month] = [
					'month'        => $month,
					'total_amount' => 0,
					'count'        => 0,
					'unique_donors' => 0,
					'avg_amount'   => 0,
				];
			}
			$monthly_data[$month]['total_amount'] += $donation->amount;
			$monthly_data[$month]['count']++;

			// Track unique donors
			if (!isset($unique_donors[$donation->donor_email])) {
				$unique_donors[$donation->donor_email] = true;
			}

			// Track amount by donor
			if (!isset($amount_by_donor[$donation->donor_email])) {
				$amount_by_donor[$donation->donor_email] = 0;
			}
			$amount_by_donor[$donation->donor_email] += $donation->amount;

			$total_amount += $donation->amount;
			$total_count++;
		}

		// Calculate unique donors count and average amount
		$unique_donors_count = \count($unique_donors);
		$avg_amount          = $total_count > 0 ? \round($total_amount / $total_count) : 0;

		// Calculate averages for each period
		foreach ($daily_data as &$day) {
			$day['avg_amount'] = $day['count'] > 0 ? \round($day['total_amount'] / $day['count']) : 0;
			// Count unique donors for this day
			$day_donors = [];
			foreach ($donations as $donation) {
				$donation_day = \date('Y-m-d', \strtotime($donation->donation_date));
				if ($donation_day === $day['date']) {
					if (!isset($day_donors[$donation->donor_email])) {
						$day_donors[$donation->donor_email] = true;
					}
				}
			}
			$day['unique_donors'] = \count($day_donors);
		}

		foreach ($weekly_data as &$week) {
			$week['avg_amount'] = $week['count'] > 0 ? \round($week['total_amount'] / $week['count']) : 0;
			// Count unique donors for this week
			$week_donors = [];
			foreach ($donations as $donation) {
				$donation_week = \date('Y-W', \strtotime($donation->donation_date));
				if ($donation_week === $week['week']) {
					if (!isset($week_donors[$donation->donor_email])) {
						$week_donors[$donation->donor_email] = true;
					}
				}
			}
			$week['unique_donors'] = \count($week_donors);
		}

		foreach ($monthly_data as &$month) {
			$month['avg_amount'] = $month['count'] > 0 ? \round($month['total_amount'] / $month['count']) : 0;
			// Count unique donors for this month
			$month_donors = [];
			foreach ($donations as $donation) {
				$donation_month = \date('Y-m', \strtotime($donation->donation_date));
				if ($donation_month === $month['month']) {
					if (!isset($month_donors[$donation->donor_email])) {
						$month_donors[$donation->donor_email] = true;
					}
				}
			}
			$month['unique_donors'] = \count($month_donors);
		}

		// Convert to arrays for JSON response
		$daily_data   = \array_values($daily_data);
		$weekly_data  = \array_values($weekly_data);
		$monthly_data = \array_values($monthly_data);

		return [
			'summary' => [
				'total_amount'    => $total_amount,
				'total_count'     => $total_count,
				'unique_donors'   => $unique_donors_count,
				'avg_amount'      => $avg_amount,
			],
			'daily'   => $daily_data,
			'weekly'  => $weekly_data,
			'monthly' => $monthly_data,
		];
	}

	/**
	 * Render reports page
	 *
	 * @return void
	 */
	public static function render_reports_page(): void {
		// Check user capabilities
		if (!self::check_permissions()) {
			\wp_die(\esc_html__('您沒有權限查看此頁面。', 'wp_donate'));
		}
		?>
		<div class="wrap">
			<h1><?php echo \esc_html(\get_admin_page_title()); ?></h1>
			<div id="my_app" data-wp-donate-page="reports"></div>
		</div>
		<?php
	}
}
