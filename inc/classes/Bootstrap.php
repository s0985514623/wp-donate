<?php
/**
 * Bootstrap
 */

declare (strict_types = 1);

namespace J7\WpReactPlugin;

use J7\WpReactPlugin\Utils\Base;
use Kucrut\Vite;

if ( class_exists( 'J7\WpReactPlugin\Bootstrap' ) ) {
	return;
}
/**
 * Class Bootstrap
 */
final class Bootstrap {
	use \J7\WpUtils\Traits\SingletonTrait;

	/**
	 * Constructor
	 */
	public function __construct() {
		Database\Migration::instance();
		Utils\Capabilities::instance();
		FrontEnd\Entry::instance();
		FrontEnd\ThankYouPage::instance();
		// Admin\CPT::instance();
		Admin\Settings::instance();
		Admin\Reports::instance();
		Admin\DonationDetails::instance();
		Admin\PDFTemplate::instance();
		Payment\NewebPayAPI::instance();
		Payment\NewebPayPeriodAPI::instance();
		Forms\FluentFormsHandler::instance();
		PDF\PDFGenerator::instance();
		Email\EmailSender::instance();
		Utils\ErrorNotifier::instance();
		Admin\SubscriptionList::instance();

		\add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_enqueue_script' ], 99 );
		\add_action( 'wp_enqueue_scripts', [ __CLASS__, 'frontend_enqueue_script' ], 99 );
		\add_action( 'wp_footer', [ __CLASS__, 'add_payment_redirect_script' ], 99 );
	}

	/**
	 * Admin Enqueue script
	 * You can load the script on demand
	 *
	 * @param string $hook current page hook
	 *
	 * @return void
	 */
	public static function admin_enqueue_script( $hook ): void {
		// Check by page parameter (more reliable than hook name)
		$page = isset( $_GET['page'] ) ? \sanitize_text_field( \wp_unslash( $_GET['page'] ) ) : '';

		$allowed_pages = [
			Admin\Settings::MENU_SLUG,
			Admin\Reports::MENU_SLUG,
			Admin\DonationDetails::MENU_SLUG,
			Admin\PDFTemplate::MENU_SLUG,
			Admin\SubscriptionList::MENU_SLUG,
		];

		// Check if current page is one of our pages
		$is_allowed = \in_array( $page, $allowed_pages, true );

		if ( ! $is_allowed ) {
			return;
		}

		self::enqueue_script();
	}


	/**
	 * Front-end Enqueue script
	 * You can load the script on demand
	 *
	 * @return void
	 */
	public static function frontend_enqueue_script(): void {
		self::enqueue_script();
	}

	/**
	 * Enqueue script
	 * You can load the script on demand
	 *
	 * @return void
	 */
	public static function enqueue_script(): void {
		$post_id   = \get_the_ID();
		$permalink = $post_id ? \get_permalink( $post_id ) : '';

		/** @var array<string> $active_plugins */
		$active_plugins = \get_option( 'active_plugins', [] );

		$env = [
			'SITE_URL'          => \untrailingslashit( \site_url() ),
			'API_URL'           => \untrailingslashit( \esc_url_raw( rest_url() ) ),
			'CURRENT_USER_ID'   => \get_current_user_id(),
			'CURRENT_POST_ID'   => $post_id,
			'PERMALINK'         => \untrailingslashit( $permalink ),
			'APP_NAME'          => Plugin::$app_name,
			'KEBAB'             => Plugin::$kebab,
			'SNAKE'             => Plugin::$snake,
			'NONCE'             => \wp_create_nonce( 'wp_rest' ),
			'APP1_SELECTOR'     => Base::APP1_SELECTOR,
			'APP2_SELECTOR'     => Base::APP2_SELECTOR,
			'ELEMENTOR_ENABLED' => \in_array( 'elementor/elementor.php', $active_plugins, true ), // 檢查 elementor 是否啟用
		];

		// Try Vite enqueue first
		$vite_enqueued = false;
		if ( \function_exists( '\Kucrut\Vite\enqueue_asset' ) || \class_exists( '\Kucrut\Vite' ) ) {
			try {
				Vite\enqueue_asset(
					Plugin::$dir . '/js/dist',
					'js/src/main.tsx',
					[
						'handle'    => Plugin::$kebab,
						'in-footer' => true,
					]
				);
				$vite_enqueued = true;
			} catch ( \Exception $e ) {
				\error_log( 'WP Donate: Vite enqueue failed: ' . $e->getMessage() );
			}
		}

		// Fallback: Manual enqueue if Vite failed
		if ( ! $vite_enqueued ) {
			$manifest_path = Plugin::$dir . '/js/dist/manifest.json';

			if ( ! \file_exists( $manifest_path ) ) {
				\error_log( 'WP Donate: Manifest file not found at: ' . $manifest_path );
				return;
			}

			$manifest_content = \file_get_contents( $manifest_path );
			if ( ! $manifest_content ) {
				\error_log( 'WP Donate: Failed to read manifest file' );
				return;
			}

			$manifest = \json_decode( $manifest_content, true );
			if ( ! $manifest || ! isset( $manifest['js/src/main.tsx'] ) ) {
				\error_log( 'WP Donate: Invalid manifest or main entry not found' );
				return;
			}

			$main_entry = $manifest['js/src/main.tsx'];
			$main_file  = $main_entry['file'] ?? '';

			if ( empty( $main_file ) ) {
				\error_log( 'WP Donate: Main file not found in manifest' );
				return;
			}

			$script_url = Plugin::$url . '/js/dist/' . $main_file;

			// Enqueue main script
			\wp_enqueue_script(
				Plugin::$kebab,
				$script_url,
				[],
				Plugin::$version,
				true
			);

			// Enqueue CSS if exists
			if ( isset( $main_entry['css'] ) && \is_array( $main_entry['css'] ) ) {
				foreach ( $main_entry['css'] as $css_file ) {
					\wp_enqueue_style(
						Plugin::$kebab . '-style',
						Plugin::$url . '/js/dist/' . $css_file,
						[],
						Plugin::$version
					);
				}
			}

			// Enqueue dynamic imports (App1, App2)
			if ( isset( $main_entry['dynamicImports'] ) && \is_array( $main_entry['dynamicImports'] ) ) {
				foreach ( $main_entry['dynamicImports'] as $dynamic_import ) {
					if ( isset( $manifest[ $dynamic_import ] ) ) {
						$dynamic_entry = $manifest[ $dynamic_import ];
						$dynamic_file  = $dynamic_entry['file'] ?? '';
						if ( $dynamic_file ) {
							\wp_enqueue_script(
								Plugin::$kebab . '-' . ( $dynamic_entry['name'] ?? 'dynamic' ),
								Plugin::$url . '/js/dist/' . $dynamic_file,
								[ Plugin::$kebab ],
								Plugin::$version,
								true
							);
						}
					}
				}
			}

			\error_log( 'WP Donate: Scripts enqueued manually. Main: ' . $script_url );
		}

		// Add inline script to set data before main script loads
		$script_data = \wp_json_encode( [ 'env' => $env ] );
		$script_code = \sprintf(
			'window.%s = window.%s || {}; window.%s.env = %s;',
			\esc_js( Plugin::$snake . '_data' ),
			\esc_js( Plugin::$snake . '_data' ),
			\esc_js( Plugin::$snake . '_data' ),
			$script_data
		);

		// Add inline script in footer (before main script)
		\add_action(
			'wp_footer',
			function() use ( $script_code ) {
				echo '<script>' . $script_code . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			},
			1
		);

		// Also add in admin footer
		\add_action(
			'admin_footer',
			function() use ( $script_code ) {
				echo '<script>' . $script_code . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			},
			1
		);

		// Also try wp_localize_script as fallback
		\add_action(
			'wp_footer',
			function() use ( $env ) {
				if ( \wp_script_is( Plugin::$kebab, 'enqueued' ) || \wp_script_is( Plugin::$kebab, 'registered' ) ) {
					\wp_localize_script(
						Plugin::$kebab,
						Plugin::$snake . '_data',
						[
							'env' => $env,
						]
					);
				}
			},
			10
		);

		\add_action(
			'admin_footer',
			function() use ( $env ) {
				if ( \wp_script_is( Plugin::$kebab, 'enqueued' ) || \wp_script_is( Plugin::$kebab, 'registered' ) ) {
					\wp_localize_script(
						Plugin::$kebab,
						Plugin::$snake . '_data',
						[
							'env' => $env,
						]
					);
				}
			},
			10
		);
	}

	/**
	 * Add payment redirect script for Fluent Forms
	 *
	 * @return void
	 */
	public static function add_payment_redirect_script(): void {
		$api_url = \untrailingslashit(\esc_url_raw(\rest_url()));
		$nonce   = \wp_create_nonce('wp_rest');
		?>
<script>
(function() {
	'use strict';
	
	console.log('WP Donate: Payment redirect script loaded');
	
	var WP_DONATE_API = <?php echo \wp_json_encode($api_url); ?>;
	var WP_DONATE_NONCE = <?php echo \wp_json_encode($nonce); ?>;
	var _wpDonateRedirecting = false;
	
	// Wait for jQuery to be available
	if (typeof jQuery === 'undefined') {
		console.error('WP Donate: jQuery is not available');
		return;
	}

	jQuery(document).ready(function($) {
		console.log('WP Donate: jQuery ready, setting up payment redirect handlers');

		// ============================================
		// 【步驟 2】實際發送藍新交易 API（前端）
		// ============================================
		function submitPaymentForm(paymentData) {
			if (_wpDonateRedirecting) return;
			if (!paymentData || !paymentData.api_url) {
				console.error('WP Donate: Invalid payment data', paymentData);
				return;
			}
			_wpDonateRedirecting = true;

			var form = $('<form>', {
				'method': 'POST',
				'action': paymentData.api_url,
				'target': '_self',
				'style': 'display: none;'
			});

			if (paymentData.is_period) {
				// Period API: MerchantID_ / PostData_ (note trailing underscores)
				form.append($('<input>', { 'type': 'hidden', 'name': 'MerchantID_', 'value': paymentData.merchant_id_ || '' }));
				form.append($('<input>', { 'type': 'hidden', 'name': 'PostData_', 'value': paymentData.post_data_ || '' }));
				console.log('WP Donate: Submitting PERIOD form to:', paymentData.api_url);
			} else {
				// MPG API: MerchantID / TradeInfo / TradeSha / Version
				form.append($('<input>', { 'type': 'hidden', 'name': 'MerchantID', 'value': paymentData.merchant_id || '' }));
				form.append($('<input>', { 'type': 'hidden', 'name': 'TradeInfo', 'value': paymentData.trade_info || '' }));
				form.append($('<input>', { 'type': 'hidden', 'name': 'TradeSha', 'value': paymentData.trade_sha || '' }));
				form.append($('<input>', { 'type': 'hidden', 'name': 'Version', 'value': paymentData.version || '2.0' }));
				console.log('WP Donate: Submitting MPG form to:', paymentData.api_url);
			}

			$('body').append(form);
			form.submit();
		}

		// ============================================
		// 透過 REST API 取得支付資料（最可靠的方式）
		// ============================================
		function fetchPaymentDataAndRedirect(insertId) {
			if (_wpDonateRedirecting) return;
			console.log('WP Donate: Fetching payment data via REST API for entry:', insertId);
			
			$.ajax({
				url: WP_DONATE_API + '/wp-donate/v1/payment-redirect/' + insertId,
				method: 'GET',
				headers: { 'X-WP-Nonce': WP_DONATE_NONCE },
				dataType: 'json',
				success: function(data) {
					console.log('WP Donate: REST API response:', data);
					if (data && data.success && data.redirect && data.payment_data) {
						console.log('WP Donate: Got payment data from REST API, redirecting...');
						submitPaymentForm(data.payment_data);
					} else {
						console.log('WP Donate: No payment data from REST API (might not be a donation form)');
					}
				},
				error: function(xhr, status, error) {
					console.error('WP Donate: REST API error:', status, error);
				}
			});
		}

		// ============================================
		// 方式 1: 攔截 Fluent Forms AJAX 回應，取得 insert_id 後呼叫 REST API
		// ============================================
		$(document).ajaxSuccess(function(event, xhr, settings) {
			if (_wpDonateRedirecting) return;
			
			var isFluentForm = false;
			if (settings.url) {
				if (settings.url.indexOf('fluentform') !== -1) isFluentForm = true;
				if (settings.url.indexOf('admin-ajax.php') !== -1 && settings.data) {
					if (typeof settings.data === 'string' && settings.data.indexOf('fluentform') !== -1) isFluentForm = true;
				}
			}
			
			try {
				var response = xhr.responseJSON || {};
				if (response.data && response.data.insert_id && response.data.result) {
					isFluentForm = true;
				}
			} catch (e) {}
			
			if (!isFluentForm) return;

			console.log('WP Donate: Fluent Forms AJAX success intercepted');

			try {
				var response = xhr.responseJSON || {};
				var insertId = response.data ? response.data.insert_id : null;
				
				if (!insertId) {
					console.log('WP Donate: No insert_id in response');
					return;
				}
				
				// 先檢查回應中是否已有支付資料（fluentform/submission_confirmation filter 注入的）
				var paymentInfo = null;
				if (response.data && response.data.result && response.data.result.wp_donate_payment) {
					paymentInfo = response.data.result.wp_donate_payment;
				} else if (response.data && response.data.wp_donate_payment) {
					paymentInfo = response.data.wp_donate_payment;
				}
				
				if (paymentInfo && paymentInfo.redirect && paymentInfo.payment_data) {
					console.log('WP Donate: Found payment info directly in response');
					submitPaymentForm(paymentInfo.payment_data);
					return;
				}

				// 回應中沒有支付資料，改用 REST API 取得
				console.log('WP Donate: No payment info in response, fetching via REST API with insert_id:', insertId);
				fetchPaymentDataAndRedirect(insertId);
				
			} catch (e) {
				console.error('WP Donate: Error processing AJAX response', e);
			}
		});

		// ============================================
		// 方式 2: 攔截 fluentform_submission_success 事件作為備用
		// ============================================
		$(document).on('fluentform_submission_success', function(event, data) {
			if (_wpDonateRedirecting) return;
			
			console.log('WP Donate: fluentform_submission_success event triggered');
			
			try {
				var response = (data && data.response) ? data.response : data;
				var insertId = null;
				
				if (response && response.data && response.data.insert_id) {
					insertId = response.data.insert_id;
				} else if (response && response.insert_id) {
					insertId = response.insert_id;
				}
				
				if (insertId) {
					console.log('WP Donate: Got insert_id from event:', insertId);
					fetchPaymentDataAndRedirect(insertId);
				}
			} catch (e) {
				console.error('WP Donate: Error in submission success handler', e);
			}
		});
	});
})();
</script>
		<?php
	}
}
