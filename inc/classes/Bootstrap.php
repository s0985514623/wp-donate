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
		Forms\FluentFormsHandler::instance();
		PDF\PDFGenerator::instance();
		Email\EmailSender::instance();
		Utils\ErrorNotifier::instance();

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
		?>
<script>
(function() {
	'use strict';
	
	console.log('WP Donate: Payment redirect script loaded');
	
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
		// 此函數會：
		// 1. 創建一個隱藏的 HTML 表單
		// 2. 將支付數據（MerchantID, TradeInfo, TradeSha, Version）填入表單
		// 3. 設置表單的 action 為藍新的 API URL（https://ccore.newebpay.com/MPG/mpg_gateway）
		// 4. 自動提交表單，將用戶重定向到藍新支付頁面
		// 注意：這是實際發送到藍新的步驟，用戶會被重定向到藍新支付頁面
		// ============================================
		function submitPaymentForm(paymentData) {
			if (!paymentData || !paymentData.api_url) {
				console.error('WP Donate: Invalid payment data', paymentData);
				return;
			}

			// Create and submit payment form
			var form = $('<form>', {
				'method': 'POST',
				'action': paymentData.api_url, // 藍新 API URL
				'target': '_self',
				'style': 'display: none;'
			});

			// Add payment fields (藍新要求的參數)
			form.append($('<input>', {
				'type': 'hidden',
				'name': 'MerchantID',
				'value': paymentData.merchant_id || ''
			}));

			form.append($('<input>', {
				'type': 'hidden',
				'name': 'TradeInfo', // 加密的交易資訊
				'value': paymentData.trade_info || ''
			}));

			form.append($('<input>', {
				'type': 'hidden',
				'name': 'TradeSha', // SHA256 簽名
				'value': paymentData.trade_sha || ''
			}));

			form.append($('<input>', {
				'type': 'hidden',
				'name': 'Version',
				'value': paymentData.version || '2.0'
			}));

			// Append form to body and submit
			// ⚠️ 這裡是實際發送 API 的關鍵步驟
			$('body').append(form);
			console.log('WP Donate: Submitting payment form to:', paymentData.api_url);
			form.submit(); // 提交表單，重定向到藍新支付頁面
		}

		// Intercept Fluent Forms submission success event
		$(document).on('fluentform_submission_success', function(event, response, form) {
			console.log('WP Donate: Fluent Forms submission success event triggered', response);
			console.log('WP Donate: Response structure:', JSON.stringify(response, null, 2));
			
			// Check response structure: response.result.wp_donate_payment
			if (response && response.result && response.result.wp_donate_payment) {
				var paymentInfo = response.result.wp_donate_payment;
				console.log('WP Donate: Found payment info in response.result.wp_donate_payment', paymentInfo);
				if (paymentInfo.redirect && paymentInfo.payment_data) {
					submitPaymentForm(paymentInfo.payment_data);
					return;
				}
			}

			// Also check direct response.wp_donate_payment (fallback)
			if (response && response.wp_donate_payment) {
				var paymentInfo = response.wp_donate_payment;
				console.log('WP Donate: Found payment info in response.wp_donate_payment', paymentInfo);
				if (paymentInfo.redirect && paymentInfo.payment_data) {
					submitPaymentForm(paymentInfo.payment_data);
					return;
				}
			}

			console.log('WP Donate: No payment info found in response');
		});

		// Intercept AJAX success response (for Fluent Forms AJAX submissions)
		// Fluent Forms uses admin-ajax.php with action=fluentform_submit
		$(document).ajaxSuccess(function(event, xhr, settings) {
			// Check if this is a Fluent Forms submission
			// Fluent Forms uses admin-ajax.php with action parameter
			var isFluentForm = false;
			if (settings.url) {
				// Check URL contains fluentform
				if (settings.url.indexOf('fluentform') !== -1) {
					isFluentForm = true;
				}
				// Check if it's admin-ajax.php with fluentform action
				if (settings.url.indexOf('admin-ajax.php') !== -1) {
					// Check data for fluentform action
					if (settings.data && (settings.data.indexOf('fluentform') !== -1 || settings.data.indexOf('action=fluentform') !== -1)) {
						isFluentForm = true;
					}
				}
			}
			
			// Also check by response structure
			try {
				var response = xhr.responseJSON || {};
				if (response.data && response.data.insert_id && response.data.result) {
					isFluentForm = true;
				}
			} catch (e) {
				// Ignore
			}
			
			if (!isFluentForm) {
				return;
			}

			console.log('WP Donate: Fluent Forms AJAX success intercepted', settings.url);

			try {
				var response = xhr.responseJSON || {};
				console.log('WP Donate: AJAX response structure:', JSON.stringify(response, null, 2));
				
				// Helper function to check and submit payment
				function checkAndSubmitPayment(paymentInfo, location) {
					if (paymentInfo && paymentInfo.redirect && paymentInfo.payment_data) {
						console.log('WP Donate: Found payment info in ' + location, paymentInfo);
						console.log('WP Donate: Redirecting to payment...');
						setTimeout(function() {
							submitPaymentForm(paymentInfo.payment_data);
						}, 100);
						return true;
					}
					return false;
				}
				
				// Check response structure: data.result.wp_donate_payment (most likely structure)
				if (response.data && response.data.result && response.data.result.wp_donate_payment) {
					if (checkAndSubmitPayment(response.data.result.wp_donate_payment, 'data.result.wp_donate_payment')) {
						return;
					}
				}

				// Also check data.wp_donate_payment (fallback)
				if (response.data && response.data.wp_donate_payment) {
					if (checkAndSubmitPayment(response.data.wp_donate_payment, 'data.wp_donate_payment')) {
						return;
					}
				}

				// Check if result is directly in response (another fallback)
				if (response.result && response.result.wp_donate_payment) {
					if (checkAndSubmitPayment(response.result.wp_donate_payment, 'result.wp_donate_payment')) {
						return;
					}
				}

				// Check if wp_donate_payment is directly in response.data
				if (response.data && response.data.wp_donate_payment) {
					if (checkAndSubmitPayment(response.data.wp_donate_payment, 'data.wp_donate_payment (direct)')) {
						return;
					}
				}

				// Deep search for wp_donate_payment in response
				function findPaymentInfo(obj, path) {
					if (!obj || typeof obj !== 'object') {
						return null;
					}
					
					if (obj.wp_donate_payment) {
						return { info: obj.wp_donate_payment, path: path };
					}
					
					for (var key in obj) {
						if (obj.hasOwnProperty(key)) {
							var result = findPaymentInfo(obj[key], path ? path + '.' + key : key);
							if (result) {
								return result;
							}
						}
					}
					
					return null;
				}
				
				var found = findPaymentInfo(response, '');
				if (found) {
					console.log('WP Donate: Found payment info via deep search at: ' + found.path);
					if (checkAndSubmitPayment(found.info, found.path)) {
						return;
					}
				}

				console.log('WP Donate: No payment info found in AJAX response');
				console.log('WP Donate: Available keys in response:', Object.keys(response));
				if (response.data) {
					console.log('WP Donate: Available keys in response.data:', Object.keys(response.data));
					if (response.data.result) {
						console.log('WP Donate: Available keys in response.data.result:', Object.keys(response.data.result));
					}
				}
			} catch (e) {
				console.error('WP Donate: Error parsing AJAX response', e);
			}
		});
		
		// Also try to intercept before Fluent Forms processes the response
		// Override jQuery's ajaxSuccess globally but check for Fluent Forms
		var originalAjax = $.ajax;
		if (originalAjax) {
			$.ajax = function(options) {
				var originalSuccess = options.success;
				options.success = function(data, textStatus, xhr) {
					// Call original success handler first
					if (originalSuccess) {
						originalSuccess.call(this, data, textStatus, xhr);
					}
					
					// Check if this is a Fluent Forms response
					if (data && data.data && data.data.insert_id && data.data.result) {
						console.log('WP Donate: Intercepted Fluent Forms response via $.ajax override');
						if (data.data.result.wp_donate_payment) {
							var paymentInfo = data.data.result.wp_donate_payment;
							if (paymentInfo.redirect && paymentInfo.payment_data) {
								console.log('WP Donate: Redirecting to payment via $.ajax override...');
								setTimeout(function() {
									submitPaymentForm(paymentInfo.payment_data);
								}, 200);
							}
						}
					}
				};
				
				return originalAjax.call(this, options);
			};
		}
	});
})();
</script>
		<?php
	}
}
