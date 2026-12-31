<?php
/**
 * WooCommerce Cart & Checkout Blocks integration for ZainCash v2.
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class WC_ZainCash_V2_Blocks_Support extends AbstractPaymentMethodType {

	/** @var string */
	protected $name = 'zaincash_v2';

	/** @var WC_Gateway_ZainCash_V2|null */
	private $gateway = null;

	public function initialize() {
		$this->settings = get_option( 'woocommerce_zaincash_v2_settings', array() );
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
			if ( isset( $gateways['zaincash_v2'] ) ) {
				$this->gateway = $gateways['zaincash_v2'];
			}
		}
	}

	/**
	 * Determine if payment method should be active in Blocks Checkout.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( $this->gateway ) {
			return $this->gateway->is_available();
		}
		return isset( $this->settings['enabled'] ) && 'yes' === $this->settings['enabled'];
	}

	/**
	 * Register frontend script handle for Checkout Blocks.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'wc-zaincash-v2-blocks',
			ZC_V2_WC_PLUGIN_URL . 'assets/js/zaincash-blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			ZC_V2_WC_VERSION,
			true
		);
		return array( 'wc-zaincash-v2-blocks' );
	}

	/**
	 * Expose public payment method metadata to Blocks JS.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$title    = $this->gateway ? $this->gateway->get_title() : $this->get_setting( 'title', __( 'ZainCash', 'zaincash-v2-woocommerce' ) );
		$desc     = $this->gateway ? $this->gateway->get_description() : $this->get_setting( 'description', __( 'Pay securely with your ZainCash wallet (IQD). Please note that the exchange rate adjusts based on the daily USD rate at the time of payment, and the final payment amount will be higher than the amount displayed on the website.', 'zaincash-v2-woocommerce' ) );
		$icon_url = $this->gateway ? $this->gateway->get_icon_url() : ( ZC_V2_WC_PLUGIN_URL . 'assets/images/zaincash-logo.svg' );
		$btns     = $this->gateway ? $this->gateway->get_button_urls() : array( 'active' => '', 'disabled' => '' );
		return array(
			'title'             => $title,
			'description'       => $desc,
			'icon'              => $icon_url,
			'buttonUrl'         => $btns['active'],
			'buttonDisabledUrl' => $btns['disabled'],
			'supports'          => array( 'products' ),
		);
	}
}
