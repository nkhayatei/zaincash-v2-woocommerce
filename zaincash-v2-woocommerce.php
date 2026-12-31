<?php
/**
 * Plugin Name: ZainCash Payment Gateway v2 for WooCommerce
 * Plugin URI: https://github.com/nkhayatei/zaincash-v2-woocommerce
 * Description: Direct WooCommerce integration for ZainCash Payment Gateway API v2 (OAuth2, JWT verification, Inquiry API, Webhook, and Checkout Blocks support).
 * Version: 1.0.11
 * Author: Nader Abdulla Al-Jaf
 * Author URI: tel:+9647507408879
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.6
 * Text Domain: zaincash-v2-woocommerce
 * License: GPLv2 or later
 */

defined( 'ABSPATH' ) || exit;

define( 'ZC_V2_WC_VERSION', '1.0.11' );
define( 'ZC_V2_WC_PLUGIN_FILE', __FILE__ );
define( 'ZC_V2_WC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZC_V2_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with WooCommerce HPOS and Cart/Checkout Blocks.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Initialize gateway classes once plugins are loaded.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'ZainCash Payment Gateway v2 requires WooCommerce to be installed and active.', 'zaincash-v2-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		require_once ZC_V2_WC_PLUGIN_DIR . 'includes/class-wc-zaincash-v2-jwt.php';
		require_once ZC_V2_WC_PLUGIN_DIR . 'includes/class-wc-zaincash-v2-api.php';
		require_once ZC_V2_WC_PLUGIN_DIR . 'includes/class-wc-gateway-zaincash-v2.php';

		add_filter(
			'woocommerce_payment_gateways',
			function ( $gateways ) {
				$gateways[] = 'WC_Gateway_ZainCash_V2';
				return $gateways;
			}
		);
	},
	11
);

/**
 * Register WooCommerce Checkout Blocks payment method integration.
 */
add_action(
	'woocommerce_blocks_loaded',
	function () {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}

		require_once ZC_V2_WC_PLUGIN_DIR . 'includes/class-wc-zaincash-v2-blocks.php';

		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				$payment_method_registry->register( new WC_ZainCash_V2_Blocks_Support() );
			}
		);
	}
);

/**
 * Add direct Settings shortcut on the WordPress Plugins page.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$settings_url  = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=zaincash_v2' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'zaincash-v2-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
);

/**
 * Show developer contact number in WordPress Plugins row meta.
 */
add_filter(
	'plugin_row_meta',
	function ( $links, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			$links[] = '<a href="tel:+9647507408879">' . esc_html__( 'Tel: +9647507408879', 'zaincash-v2-woocommerce' ) . '</a>';
			$links[] = '<a href="mailto:eng.nadirabdulla@gmail.com">eng.nadirabdulla@gmail.com</a>';
		}
		return $links;
	},
	10,
	2
);
