<?php
/**
 * Custom Capabilities
 */

declare(strict_types=1);

namespace J7\WpReactPlugin\Utils;

if (class_exists('J7\WpReactPlugin\Utils\Capabilities')) {
	return;
}

/**
 * Class Capabilities
 */
final class Capabilities {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * View reports capability
	 */
	const VIEW_REPORTS = 'wp_donate_view_reports';

	/**
	 * View details capability
	 */
	const VIEW_DETAILS = 'wp_donate_view_details';

	/**
	 * Constructor
	 */
	public function __construct() {
		\add_action('init', [__CLASS__, 'add_custom_capabilities']);
	}

	/**
	 * Add custom capabilities to administrator role
	 *
	 * @return void
	 */
	public static function add_custom_capabilities(): void {
		$admin_role = \get_role('administrator');

		if ($admin_role) {
			$admin_role->add_cap(self::VIEW_REPORTS);
			$admin_role->add_cap(self::VIEW_DETAILS);
		}
	}

	/**
	 * Grant capability to role
	 *
	 * @param string $role_name Role name.
	 * @param string $capability Capability name.
	 * @return bool Success or failure.
	 */
	public static function grant_capability_to_role(string $role_name, string $capability): bool {
		$role = \get_role($role_name);

		if (!$role) {
			return false;
		}

		$role->add_cap($capability);

		return true;
	}

	/**
	 * Revoke capability from role
	 *
	 * @param string $role_name Role name.
	 * @param string $capability Capability name.
	 * @return bool Success or failure.
	 */
	public static function revoke_capability_from_role(string $role_name, string $capability): bool {
		$role = \get_role($role_name);

		if (!$role) {
			return false;
		}

		$role->remove_cap($capability);

		return true;
	}
}
