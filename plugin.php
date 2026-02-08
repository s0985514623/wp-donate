<?php
/**
 * Plugin Name:       WP Donate
 * Plugin URI:        https://github.com/s0985514623/wp-donate
 * Description:       基金會-捐款功能
 * Version:           1.0.0
 * Requires at least: 5.7
 * Requires PHP:      8.0
 * Author:            Ren
 * Author URI:        https://github.com/s0985514623
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp_donate
 * Domain Path:       /languages
 * Tags: vite, react, tailwind, typescript, react-query, scss, WordPress, WordPress plugin
 */

declare ( strict_types=1 );

namespace J7\WpReactPlugin;

if ( \class_exists( 'J7\WpReactPlugin\Plugin' ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Class Plugin
 */
final class Plugin {
	use \J7\WpUtils\Traits\PluginTrait;
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Constructor
	 */
	public function __construct() {
		// if your plugin depends on other plugins, you can add them here
		// $this->required_plugins = [
		// [
		// 'name'     => 'WooCommerce',
		// 'slug'     => 'woocommerce',
		// 'required' => true,
		// 'version'  => '7.6.0',
		// ],
		// [
		// 'name'     => 'Powerhouse',
		// 'slug'     => 'powerhouse',
		// 'source'   => 'https://github.com/j7-dev/wp-powerhouse/releases/latest/download/powerhouse.zip',
		// 'version'  => '1.0.14',
		// 'required' => true,
		// ],
		// ];

		$this->init(
			[
				'app_name'    => 'wp donate',
				'github_repo' => 'https://github.com/s0985514623/wp-donate',
				'callback'    => [ Bootstrap::class, 'instance' ],
			]
		);
	}
}

Plugin::instance();
