<?php
/**
 * WooCommerce Payment Gateway implementation for ZainCash API v2.
 */

defined( 'ABSPATH' ) || exit;

class WC_Gateway_ZainCash_V2 extends WC_Payment_Gateway {

	/** @var string */
	public $icon_type;

	/** @var string */
	public $button_style;

	/** @var bool */
	public $use_zain_font;

	/** @var string */
	public $environment;

	/** @var string */
	public $test_api_url;

	/** @var string */
	public $production_api_url;

	/** @var string */
	public $client_id;

	/** @var string */
	public $client_secret;

	/** @var string */
	public $jwt_secret;

	/** @var string */
	public $msisdn;

	/** @var bool */
	public $allow_usd_conversion;

	/** @var float */
	public $usd_to_iqd_rate;

	/** @var string */
	public $iqd_rounding;

	/** @var string */
	public $usd_exchange_notice;

	/** @var string */
	public $oauth_scope;

	/** @var string */
	public $service_type;

	/** @var string */
	public $gateway_language;

	/** @var bool */
	public $send_customer_phone;

	/** @var bool */
	public $debug;

	public function __construct() {
		$this->id                 = 'zaincash_v2';
		$this->has_fields         = false;
		$this->method_title       = __( 'ZainCash (Gateway v2)', 'zaincash-v2-woocommerce' );
		$this->method_description = __( 'Accept IQD payments directly via ZainCash Payment Gateway API v2 (OAuth2 + JWT + Inquiry/Webhook).', 'zaincash-v2-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->enabled              = $this->get_option( 'enabled', 'no' );
		$this->title                = $this->get_option( 'title', __( 'ZainCash', 'zaincash-v2-woocommerce' ) );
		$this->description          = $this->get_option( 'description', __( 'Pay securely with your ZainCash wallet (IQD).', 'zaincash-v2-woocommerce' ) );
		$this->icon_type            = $this->get_option( 'icon_type', 'svg' );
		$this->button_style         = $this->get_option( 'button_style', 'primary' );
		$this->use_zain_font        = 'yes' === $this->get_option( 'use_zain_font', 'yes' );
		$this->icon                 = $this->get_icon_url();
		$this->has_fields           = ( 'none' !== $this->button_style ) || ( 'USD' === get_woocommerce_currency() );
		$this->environment         = $this->get_option( 'environment', 'test' );
		$this->test_api_url        = $this->get_option( 'test_api_url', 'https://pg-api-uat.zaincash.iq' );
		$this->production_api_url  = $this->get_option( 'production_api_url', 'https://pg-api.zaincash.iq' );
		$this->client_id            = preg_replace( '/\s+/', '', (string) $this->get_option( 'client_id', '' ) );
		$this->client_secret        = preg_replace( '/\s+/', '', (string) $this->get_option( 'client_secret', '' ) );
		$this->jwt_secret           = preg_replace( '/\s+/', '', (string) $this->get_option( 'jwt_secret', '' ) );
		$this->msisdn               = $this->get_option( 'msisdn', '' );
		$this->oauth_scope          = $this->get_option( 'oauth_scope', 'payment:read payment:write' );
		$this->allow_usd_conversion = 'yes' === $this->get_option( 'allow_usd_conversion', 'yes' );
		$this->usd_to_iqd_rate      = (float) $this->get_option( 'usd_to_iqd_rate', '1310' );
		$this->iqd_rounding         = $this->get_option( 'iqd_rounding', 'nearest_1' );
		$this->usd_exchange_notice  = (string) $this->get_option( 'usd_exchange_notice', __( 'Please note that the exchange rate adjusts based on the daily USD rate at the time of payment, and the final payment amount will be higher than the amount displayed on the website.', 'zaincash-v2-woocommerce' ) );
		$this->service_type         = $this->get_option( 'service_type', 'Order' );
		$this->gateway_language    = $this->get_option( 'gateway_language', 'auto' );
		$this->send_customer_phone = 'yes' === $this->get_option( 'send_customer_phone', 'no' );
		$this->debug               = 'yes' === $this->get_option( 'debug', 'yes' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_wc_zaincash_v2_return', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_api_wc_zaincash_v2_webhook', array( $this, 'handle_webhook' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_assets' ) );
	}

	/**
	 * Enqueue Zain brand font CSS on Checkout / Pay-for-Order pages when enabled.
	 */
	public function enqueue_checkout_assets() {
		if ( ! $this->use_zain_font || ! $this->is_available() ) {
			return;
		}
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_wc_endpoint_url( 'order-pay' ) ) ) {
			wp_enqueue_style(
				'wc-zaincash-v2-checkout',
				ZC_V2_WC_PLUGIN_URL . 'assets/css/zaincash-checkout.css',
				array(),
				ZC_V2_WC_VERSION
			);
		}
	}

	/**
	 * Define gateway admin settings fields.
	 */
	public function init_form_fields() {
		$webhook_url = $this->get_clean_wc_api_url( 'wc_zaincash_v2_webhook' );
		$return_url  = $this->get_clean_wc_api_url( 'wc_zaincash_v2_return' );

		$this->form_fields = array(
			'enabled'             => array(
				'title'   => __( 'Enable/Disable', 'zaincash-v2-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable ZainCash Payment Gateway v2', 'zaincash-v2-woocommerce' ),
				'default' => 'no',
			),
			'title'               => array(
				'title'       => __( 'Title', 'zaincash-v2-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Payment method title shown to customers at checkout.', 'zaincash-v2-woocommerce' ),
				'default'     => __( 'ZainCash', 'zaincash-v2-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'         => array(
				'title'       => __( 'Description', 'zaincash-v2-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Description shown under ZainCash at checkout.', 'zaincash-v2-woocommerce' ),
				'default'     => __( 'Pay securely with your ZainCash wallet (IQD).', 'zaincash-v2-woocommerce' ),
				'desc_tip'    => true,
			),
			'icon_type'           => array(
				'title'       => __( 'Checkout Icon', 'zaincash-v2-woocommerce' ),
				'type'        => 'zaincash_visual_picker',
				'description' => __( 'Choose which icon appears next to the ZainCash title at checkout.', 'zaincash-v2-woocommerce' ),
				'default'     => 'svg',
				'options'     => array(
					'svg'           => array(
						'label' => __( 'Logo SVG', 'zaincash-v2-woocommerce' ),
						'image' => 'zaincash-logo.svg',
					),
					'png'           => array(
						'label' => __( 'Logo PNG', 'zaincash-v2-woocommerce' ),
						'image' => 'zaincash-logo.png',
					),
					'primary_btn'   => array(
						'label' => __( 'Primary Pill', 'zaincash-v2-woocommerce' ),
						'image' => 'primary-zaincash.svg',
					),
					'secondary_btn' => array(
						'label' => __( 'Secondary Pill', 'zaincash-v2-woocommerce' ),
						'image' => 'secondaryButton-zaincash.svg',
					),
					'none'          => array(
						'label' => __( 'No Icon', 'zaincash-v2-woocommerce' ),
						'image' => '',
					),
				),
			),
			'button_style'        => array(
				'title'       => __( 'Pay with ZainCash Button', 'zaincash-v2-woocommerce' ),
				'type'        => 'zaincash_visual_picker',
				'description' => __( 'Choose which Pay with ZainCash button design appears inside the checkout payment box (clicking it submits the real order).', 'zaincash-v2-woocommerce' ),
				'default'     => 'primary',
				'options'     => array(
					'primary'            => array(
						'label' => __( 'Primary Button', 'zaincash-v2-woocommerce' ),
						'image' => 'primary-zaincash.svg',
					),
					'secondary'          => array(
						'label' => __( 'Secondary Button', 'zaincash-v2-woocommerce' ),
						'image' => 'secondaryButton-zaincash.svg',
					),
					'primary_disabled'   => array(
						'label' => __( 'Primary Disabled', 'zaincash-v2-woocommerce' ),
						'image' => 'primaryDisabled-zaincash.svg',
					),
					'secondary_disabled' => array(
						'label' => __( 'Secondary Disabled', 'zaincash-v2-woocommerce' ),
						'image' => 'secondaryDisabled-zaincash.svg',
					),
					'none'               => array(
						'label' => __( 'Place Order Only', 'zaincash-v2-woocommerce' ),
						'image' => '',
					),
				),
			),
			'use_zain_font'       => array(
				'title'       => __( 'Zain Brand Font', 'zaincash-v2-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Use Zain font (assets/font/WOFF2) for ZainCash checkout section', 'zaincash-v2-woocommerce' ),
				'default'     => 'yes',
			),
			'environment'         => array(
				'title'       => __( 'Environment', 'zaincash-v2-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Always complete testing in Test (UAT) before switching to Production.', 'zaincash-v2-woocommerce' ),
				'default'     => 'test',
				'options'     => array(
					'test'       => __( 'Test / UAT (Sandbox)', 'zaincash-v2-woocommerce' ),
					'production' => __( 'Production (Live)', 'zaincash-v2-woocommerce' ),
				),
			),
			'test_api_url'        => array(
				'title'       => __( 'Test (UAT) API Link', 'zaincash-v2-woocommerce' ),
				'type'        => 'url',
				'description' => __( 'Default UAT URL: https://pg-api-uat.zaincash.iq', 'zaincash-v2-woocommerce' ),
				'default'     => 'https://pg-api-uat.zaincash.iq',
			),
			'production_api_url'  => array(
				'title'       => __( 'Production API Link', 'zaincash-v2-woocommerce' ),
				'type'        => 'url',
				'description' => __( 'Default Production URL: https://pg-api.zaincash.iq', 'zaincash-v2-woocommerce' ),
				'default'     => 'https://pg-api.zaincash.iq',
			),
			'client_id'           => array(
				'title'       => __( 'Client ID', 'zaincash-v2-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Your ZainCash OAuth2 Client ID for the selected environment (copy without spaces).', 'zaincash-v2-woocommerce' ),
				'default'     => '',
			),
			'client_secret'       => array(
				'title'       => __( 'Client Secret / API Key', 'zaincash-v2-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Your ZainCash Client Secret / API Key (entered on a single line without spaces). Used for OAuth2 and HS256 JWT verification.', 'zaincash-v2-woocommerce' ),
				'default'     => '',
			),
			'jwt_secret'          => array(
				'title'       => __( 'Separate API Key for JWT (Optional)', 'zaincash-v2-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Leave blank if your Client Secret and API Key are the same. Fill only if ZainCash gave you a separate API Key for HS256 callback/webhook JWT verification.', 'zaincash-v2-woocommerce' ),
				'default'     => '',
			),
			'msisdn'              => array(
				'title'       => __( 'MSISDN', 'zaincash-v2-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Your ZainCash Merchant Wallet MSISDN (e.g. 96478XXXXXXXX).', 'zaincash-v2-woocommerce' ),
				'default'     => '',
			),
			'oauth_scope'         => array(
				'title'       => __( 'OAuth2 Scope', 'zaincash-v2-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Default: payment:read payment:write. Only change if ZainCash support instructs you to use additional scopes.', 'zaincash-v2-woocommerce' ),
				'default'     => 'payment:read payment:write',
			),
			'allow_usd_conversion' => array(
				'title'       => __( 'USD to IQD Conversion', 'zaincash-v2-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Convert USD ($) orders to IQD automatically for ZainCash', 'zaincash-v2-woocommerce' ),
				'description' => __( 'ZainCash v2 only accepts IQD. Enable this if your store currency is USD ($).', 'zaincash-v2-woocommerce' ),
				'default'     => 'yes',
			),
			'usd_to_iqd_rate'     => array(
				'title'       => __( 'USD to IQD Exchange Rate', 'zaincash-v2-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Amount in IQD for 1 USD (e.g. 1310 or 1500). Used only when store currency is USD.', 'zaincash-v2-woocommerce' ),
				'default'     => '1310',
			),
			'iqd_rounding'        => array(
				'title'   => __( 'IQD Conversion Rounding', 'zaincash-v2-woocommerce' ),
				'type'    => 'select',
				'default' => 'nearest_1',
				'options' => array(
					'nearest_1'   => __( 'Nearest 1 IQD (exact integer)', 'zaincash-v2-woocommerce' ),
					'nearest_250' => __( 'Nearest 250 IQD', 'zaincash-v2-woocommerce' ),
					'ceil_250'    => __( 'Round up to next 250 IQD', 'zaincash-v2-woocommerce' ),
				),
			),
			'usd_exchange_notice' => array(
				'title'       => __( 'USD Exchange Rate Notice', 'zaincash-v2-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Displayed separately after the Description and before the converted IQD amount when store currency is USD.', 'zaincash-v2-woocommerce' ),
				'default'     => __( 'Please note that the exchange rate adjusts based on the daily USD rate at the time of payment, and the final payment amount will be higher than the amount displayed on the website.', 'zaincash-v2-woocommerce' ),
			),
			'service_type'        => array(
				'title'       => __( 'Service Type', 'zaincash-v2-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Label stored with the transaction in ZainCash Merchant Dashboard. Must NOT contain "+" or ",".', 'zaincash-v2-woocommerce' ),
				'default'     => 'Order',
			),
			'gateway_language'    => array(
				'title'       => __( 'Payment Page Language', 'zaincash-v2-woocommerce' ),
				'type'        => 'select',
				'default'     => 'auto',
				'options'     => array(
					'auto' => __( 'Auto (match site locale)', 'zaincash-v2-woocommerce' ),
					'en'   => __( 'English (en)', 'zaincash-v2-woocommerce' ),
					'ar'   => __( 'Arabic (ar)', 'zaincash-v2-woocommerce' ),
					'ku'   => __( 'Kurdish (ku)', 'zaincash-v2-woocommerce' ),
				),
			),
			'send_customer_phone' => array(
				'title'       => __( 'Pre-fill Customer Phone', 'zaincash-v2-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Send billing phone (964XXXXXXXXXX) in transaction init', 'zaincash-v2-woocommerce' ),
				'description' => __( 'ZainCash docs recommend keeping this unchecked so customers enter their wallet number directly on the ZainCash page.', 'zaincash-v2-woocommerce' ),
				'default'     => 'no',
			),
			'debug'               => array(
				'title'       => __( 'Debug Log', 'zaincash-v2-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable logging (WooCommerce > Status > Logs > zaincash-v2)', 'zaincash-v2-woocommerce' ),
				'default'     => 'yes',
			),
			'integration_urls'    => array(
				'title'       => __( 'Callback & Webhook URLs', 'zaincash-v2-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: 1: return URL, 2: webhook URL */
					__( '<strong>Return URL (automatic):</strong> <code>%1$s</code><br><strong>Production Webhook (Notification URL — send this to ZainCash team during Production onboarding):</strong> <code>%2$s</code><br><em>Note: Per ZainCash docs, webhooks only work in Production (not UAT). Official UAT sandbox credentials are documented at docs.zaincash.iq.</em>', 'zaincash-v2-woocommerce' ),
					esc_html( $return_url ),
					esc_html( $webhook_url )
				),
			),
		);
	}

	/**
	 * Render gateway settings page with a live Test OAuth2 Connection action.
	 */
	public function admin_options() {
		if ( isset( $_GET['zc_test_conn'] ) && current_user_can( 'manage_woocommerce' ) && check_admin_referer( 'zc_v2_test_conn' ) ) {
			$token = $this->get_api_client()->get_access_token( true );
			if ( is_wp_error( $token ) ) {
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'ZainCash Connection Test Failed:', 'zaincash-v2-woocommerce' ) . '</strong> ' . esc_html( $token->get_error_message() ) . '</p></div>';
			} else {
				echo '<div class="notice notice-success"><p><strong>' . esc_html__( 'ZainCash Connection Test Succeeded!', 'zaincash-v2-woocommerce' ) . '</strong> ' . esc_html__( 'OAuth2 access token obtained from ', 'zaincash-v2-woocommerce' ) . '<code>' . esc_html( $this->get_active_base_url() ) . '</code>.</p></div>';
			}
		}

		$test_url = wp_nonce_url(
			admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . $this->id . '&zc_test_conn=1' ),
			'zc_v2_test_conn'
		);
		parent::admin_options();
		echo '<p><a href="' . esc_url( $test_url ) . '" class="button button-secondary">' . esc_html__( 'Test OAuth2 Connection (Save changes first)', 'zaincash-v2-woocommerce' ) . '</a></p>';
		$this->render_uat_test_wallets_box();
	}

	/**
	 * Render visual radio picker cards showing the actual icon/button images.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field configuration.
	 * @return string
	 */
	public function generate_zaincash_visual_picker_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$defaults  = array(
			'title'             => '',
			'description'       => '',
			'default'           => '',
			'options'           => array(),
			'custom_attributes' => array(),
		);
		$data      = wp_parse_args( $data, $defaults );
		$current   = (string) $this->get_option( $key, $data['default'] );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<div class="zc-v2-picker-grid" data-picker="<?php echo esc_attr( $field_key ); ?>" style="display:flex;flex-wrap:wrap;gap:12px;align-items:stretch;">
					<?php foreach ( $data['options'] as $opt_val => $opt ) :
						$label      = is_array( $opt ) && isset( $opt['label'] ) ? $opt['label'] : (string) $opt;
						$image_file = is_array( $opt ) && isset( $opt['image'] ) ? $opt['image'] : '';
						$img_url    = '' !== $image_file ? $this->get_asset_image_url( $image_file ) : '';
						$is_checked = ( (string) $opt_val === $current );
						$border     = $is_checked ? '2px solid #662d91' : '1px solid #dcdcde';
						$bg         = $is_checked ? '#f5eefb' : '#ffffff';
						?>
						<label class="zc-v2-picker-card <?php echo $is_checked ? 'is-selected' : ''; ?>" style="display:flex;flex-direction:column;justify-content:center;align-items:center;gap:8px;padding:10px 14px;min-width:110px;border:<?php echo esc_attr( $border ); ?>;background:<?php echo esc_attr( $bg ); ?>;border-radius:8px;cursor:pointer;box-sizing:border-box;transition:all .15s ease;">
							<input type="radio" name="<?php echo esc_attr( $field_key ); ?>" value="<?php echo esc_attr( $opt_val ); ?>" <?php checked( $is_checked, true ); ?> style="position:absolute;opacity:0;pointer-events:none;" />
							<?php if ( '' !== $img_url ) : ?>
								<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $label ); ?>" style="max-height:42px;max-width:190px;width:auto;display:block;" />
							<?php else : ?>
								<span style="display:inline-flex;align-items:center;justify-content:center;height:42px;padding:0 12px;border:1px dashed #a7aaad;border-radius:6px;color:#646970;font-size:12px;"><?php esc_html_e( 'Disabled / None', 'zaincash-v2-woocommerce' ); ?></span>
							<?php endif; ?>
							<span style="font-size:12px;font-weight:600;color:#1d2327;text-align:center;"><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php if ( ! empty( $data['description'] ) ) : ?>
					<p class="description" style="margin-top:8px;"><?php echo wp_kses_post( $data['description'] ); ?></p>
				<?php endif; ?>
				<script>
				(function(){
					if (window.zcV2PickerBound) return;
					window.zcV2PickerBound = true;
					document.addEventListener('change', function(e){
						var input = e.target;
						if (!input || input.type !== 'radio') return;
						var grid = input.closest && input.closest('.zc-v2-picker-grid');
						if (!grid) return;
						grid.querySelectorAll('.zc-v2-picker-card').forEach(function(card){
							var r = card.querySelector('input[type="radio"]');
							var active = r && r.checked;
							card.style.border = active ? '2px solid #662d91' : '1px solid #dcdcde';
							card.style.background = active ? '#f5eefb' : '#ffffff';
						});
					});
				})();
				</script>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Validate visual picker field value against allowed option keys.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 * @return string
	 */
	public function validate_zaincash_visual_picker_field( $key, $value ) {
		$fields = $this->get_form_fields();
		$val    = sanitize_text_field( (string) $value );
		if ( isset( $fields[ $key ]['options'] ) && array_key_exists( $val, $fields[ $key ]['options'] ) ) {
			return $val;
		}
		return isset( $fields[ $key ]['default'] ) ? (string) $fields[ $key ]['default'] : '';
	}

	/**
	 * Render official ZainCash UAT sandbox merchant credentials and test customer wallets table.
	 */
	private function render_uat_test_wallets_box() {
		$wallets = array(
			array( 'label' => '#1', 'msisdn' => '9647802999569', 'pin' => '1111', 'otp' => '111111' ),
			array( 'label' => '#2', 'msisdn' => '9647829744432', 'pin' => '1111', 'otp' => '111111' ),
			array( 'label' => '#3', 'msisdn' => '9647829744464', 'pin' => '1111', 'otp' => '111111' ),
			array( 'label' => '#4', 'msisdn' => '9647829744474', 'pin' => '1111', 'otp' => '111111' ),
		);
		?>
		<div style="margin-top:18px;padding:14px 18px;background:#fff;border:1px solid #ccd0d4;border-radius:6px;max-width:860px;">
			<h3 style="margin-top:0;margin-bottom:8px;"><?php esc_html_e( 'ZainCash UAT (Sandbox) Test Credentials & Test Wallets', 'zaincash-v2-woocommerce' ); ?></h3>
			<p style="margin-top:0;color:#50575e;">
				<?php esc_html_e( 'Official test credentials and customer wallets from docs.zaincash.iq for Test / UAT mode (https://pg-api-uat.zaincash.iq):', 'zaincash-v2-woocommerce' ); ?>
			</p>
			<table class="widefat striped" style="margin-bottom:14px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'UAT Merchant Field', 'zaincash-v2-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Value', 'zaincash-v2-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><strong>MSISDN</strong></td>
						<td><code>9647829744545</code></td>
					</tr>
					<tr>
						<td><strong>Client ID</strong></td>
						<td><code>758055f4a8044779a35f6ceb69f858b3</code></td>
					</tr>
					<tr>
						<td><strong>Client Secret / API Key</strong></td>
						<td><code>bibLCGTxVAig5To3OLLKPJQMlRR7Pefp</code></td>
					</tr>
				</tbody>
			</table>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Test Customer Wallet', 'zaincash-v2-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Wallet MSISDN', 'zaincash-v2-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'PIN', 'zaincash-v2-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'OTP', 'zaincash-v2-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $wallets as $w ) : ?>
						<tr>
							<td><?php echo esc_html( $w['label'] ); ?></td>
							<td><code><?php echo esc_html( $w['msisdn'] ); ?></code></td>
							<td><code><?php echo esc_html( $w['pin'] ); ?></code></td>
							<td><code><?php echo esc_html( $w['otp'] ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div style="margin-top:14px;padding:12px 18px;background:#fff;border:1px solid #ccd0d4;border-radius:6px;max-width:860px;display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between;">
			<div>
				<strong><?php esc_html_e( 'Plugin Developer:', 'zaincash-v2-woocommerce' ); ?></strong>
				<span>Nader Abdulla Al-Jaf</span>
			</div>
			<div style="display:flex;flex-wrap:wrap;gap:16px;">
				<span><strong><?php esc_html_e( 'Phone:', 'zaincash-v2-woocommerce' ); ?></strong> <a href="tel:+9647507408879">+9647507408879</a></span>
				<span><strong><?php esc_html_e( 'Email:', 'zaincash-v2-woocommerce' ); ?></strong> <a href="mailto:eng.nadirabdulla@gmail.com">eng.nadirabdulla@gmail.com</a></span>
				<span><a href="https://github.com/nkhayatei/zaincash-v2-woocommerce" target="_blank" rel="noopener noreferrer">GitHub</a></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Show helpful admin notices when misconfigured.
	 */
	public function admin_notices() {
		if ( 'yes' !== $this->enabled || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$currency = get_woocommerce_currency();
		if ( 'IQD' !== $currency && ! ( 'USD' === $currency && $this->allow_usd_conversion && $this->usd_to_iqd_rate > 0 ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'ZainCash Payment Gateway v2 requires store currency to be IQD, or USD with USD-to-IQD conversion enabled. Current currency: ', 'zaincash-v2-woocommerce' ) . esc_html( $currency ) . '</p></div>';
		}
		if ( empty( $this->client_id ) || empty( $this->client_secret ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'ZainCash Payment Gateway v2 is enabled, but Client ID or Client Secret / API Key is missing.', 'zaincash-v2-woocommerce' ) . '</p></div>';
		}
	}

	/**
	 * Resolve cache-busted asset image URL if file exists.
	 *
	 * @param string $filename Filename inside assets/images/.
	 * @return string
	 */
	private function get_asset_image_url( $filename ) {
		$path = ZC_V2_WC_PLUGIN_DIR . 'assets/images/' . $filename;
		if ( ! file_exists( $path ) ) {
			return '';
		}
		$ver = @filemtime( $path );
		return ZC_V2_WC_PLUGIN_URL . 'assets/images/' . $filename . ( $ver ? '?ver=' . $ver : '' );
	}

	/**
	 * Build cache-busted checkout icon URL from assets/images/.
	 *
	 * @return string
	 */
	public function get_icon_url() {
		$map = array(
			'svg'           => 'zaincash-logo.svg',
			'png'           => 'zaincash-logo.png',
			'primary_btn'   => 'primary-zaincash.svg',
			'secondary_btn' => 'secondaryButton-zaincash.svg',
		);
		if ( 'none' === $this->icon_type || ! isset( $map[ $this->icon_type ] ) ) {
			return '';
		}
		$url = $this->get_asset_image_url( $map[ $this->icon_type ] );
		if ( '' !== $url ) {
			return $url;
		}
		$fallback = $this->get_asset_image_url( 'zaincash-logo.svg' );
		return '' !== $fallback ? $fallback : $this->get_asset_image_url( 'zaincash-logo.png' );
	}

	/**
	 * Get active and disabled button URLs for the selected button style.
	 *
	 * @return array{active:string,disabled:string}
	 */
	public function get_button_urls() {
		$map = array(
			'primary'            => array( 'primary-zaincash.svg', 'primaryDisabled-zaincash.svg' ),
			'secondary'          => array( 'secondaryButton-zaincash.svg', 'secondaryDisabled-zaincash.svg' ),
			'primary_disabled'   => array( 'primaryDisabled-zaincash.svg', 'primaryDisabled-zaincash.svg' ),
			'secondary_disabled' => array( 'secondaryDisabled-zaincash.svg', 'secondaryDisabled-zaincash.svg' ),
		);
		if ( 'none' === $this->button_style || ! isset( $map[ $this->button_style ] ) ) {
			return array( 'active' => '', 'disabled' => '' );
		}
		$active   = $this->get_asset_image_url( $map[ $this->button_style ][0] );
		$disabled = $this->get_asset_image_url( $map[ $this->button_style ][1] );
		return array(
			'active'   => $active,
			'disabled' => '' !== $disabled ? $disabled : $active,
		);
	}

	/**
	 * Render properly sized gateway icon on Classic Checkout.
	 *
	 * @return string
	 */
	public function get_icon() {
		$icon_url = $this->get_icon_url();
		if ( '' === $icon_url ) {
			return apply_filters( 'woocommerce_gateway_icon', '', $this->id );
		}
		$icon_html = '<img src="' . esc_url( $icon_url ) . '" alt="' . esc_attr( $this->get_title() ) . '" style="max-height:28px;height:28px;width:auto;vertical-align:middle;border-radius:6px;margin-inline-start:8px;" />';
		return apply_filters( 'woocommerce_gateway_icon', $icon_html, $this->id );
	}

	/**
	 * Render payment description and dedicated Pay with ZainCash button in Classic Checkout.
	 */
	public function payment_fields() {
		$description = $this->get_description();
		if ( $description ) {
			echo wpautop( wp_kses_post( wptexturize( $description ) ) );
		}

		$btns = $this->get_button_urls();
		if ( '' !== $btns['active'] ) {
			$alt = esc_attr__( 'Pay with ZainCash', 'zaincash-v2-woocommerce' );
			echo '<div class="zc-v2-pay-btn-wrap" style="margin-top:10px;">';
			echo '<button type="button" class="zc-v2-pay-btn" data-active-src="' . esc_url( $btns['active'] ) . '" data-disabled-src="' . esc_url( $btns['disabled'] ) . '" style="background:none;border:0;padding:0;cursor:pointer;display:inline-flex;align-items:center;">';
			echo '<img src="' . esc_url( $btns['active'] ) . '" alt="' . $alt . '" style="max-height:46px;height:46px;width:auto;display:block;" />';
			echo '</button>';
			echo '</div>';
			?>
			<script>
			(function(){
				if (window.zcV2ClassicBtnBound) return;
				window.zcV2ClassicBtnBound = true;
				document.addEventListener('click', function(e){
					var btn = e.target.closest && e.target.closest('.zc-v2-pay-btn');
					if (!btn || btn.disabled) return;
					e.preventDefault();
					var img = btn.querySelector('img');
					var disabledSrc = btn.getAttribute('data-disabled-src');
					if (img && disabledSrc) { img.src = disabledSrc; }
					btn.disabled = true;
					btn.style.cursor = 'wait';
					var placeOrder = document.querySelector('#place_order');
					if (placeOrder) {
						placeOrder.click();
					} else {
						var form = btn.closest('form');
						if (form) form.submit();
					}
					setTimeout(function(){
						var activeSrc = btn.getAttribute('data-active-src');
						if (img && activeSrc) { img.src = activeSrc; }
						btn.disabled = false;
						btn.style.cursor = 'pointer';
					}, 4000);
				});
				if (window.jQuery) {
					jQuery(document.body).on('checkout_error', function(){
						document.querySelectorAll('.zc-v2-pay-btn').forEach(function(btn){
							var img = btn.querySelector('img');
							var activeSrc = btn.getAttribute('data-active-src');
							if (img && activeSrc) { img.src = activeSrc; }
							btn.disabled = false;
							btn.style.cursor = 'pointer';
						});
					});
				}
			})();
			</script>
			<?php
		}
	}

	/**
	 * Show converted IQD total in checkout description when store currency is USD.
	 *
	 * @return string
	 */
	public function get_description() {
		$parts = array();
		$desc  = trim( (string) parent::get_description() );
		if ( '' !== $desc ) {
			$parts[] = $desc;
		}
		if ( 'USD' === get_woocommerce_currency() && $this->allow_usd_conversion && $this->usd_to_iqd_rate > 0 ) {
			$notice = trim( (string) $this->usd_exchange_notice );
			if ( '' !== $notice ) {
				$parts[] = $notice;
			}
			if ( function_exists( 'WC' ) && WC()->cart ) {
				$cart_total = (float) WC()->cart->get_total( 'edit' );
				if ( $cart_total > 0 ) {
					$iqd = $this->convert_to_iqd_amount( $cart_total, 'USD' );
					if ( $iqd > 0 ) {
						$parts[] = sprintf(
							/* translators: 1: formatted IQD amount, 2: exchange rate */
							__( 'Equivalent amount charged via ZainCash: %1$s IQD (Rate: 1 USD = %2$s IQD).', 'zaincash-v2-woocommerce' ),
							number_format_i18n( $iqd ),
							number_format_i18n( $this->usd_to_iqd_rate )
						);
					}
				}
			}
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Check if gateway is available at checkout.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		$currency = get_woocommerce_currency();
		if ( 'IQD' !== $currency && ! ( 'USD' === $currency && $this->allow_usd_conversion && $this->usd_to_iqd_rate > 0 ) ) {
			return false;
		}
		if ( empty( $this->client_id ) || empty( $this->client_secret ) || empty( $this->get_active_base_url() ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Create payment transaction on ZainCash and redirect customer.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Order not found.', 'zaincash-v2-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$order_currency = strtoupper( (string) $order->get_currency() );
		if ( 'IQD' !== $order_currency && ! ( 'USD' === $order_currency && $this->allow_usd_conversion && $this->usd_to_iqd_rate > 0 ) ) {
			wc_add_notice( __( 'ZainCash only supports IQD payments (or USD with IQD conversion enabled).', 'zaincash-v2-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$amount_float = (float) $order->get_total();
		if ( $amount_float <= 0 ) {
			wc_add_notice( __( 'Order amount must be greater than zero.', 'zaincash-v2-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$iqd_amount   = $this->convert_to_iqd_amount( $amount_float, $order_currency );
		$amount_value = (string) max( 1, (int) round( $iqd_amount ) );

		$external_ref = wp_generate_uuid4();
		$service_type = trim( str_replace( array( '+', ',' ), '', (string) $this->service_type ) );
		if ( '' === $service_type ) {
			$service_type = 'Order';
		}

		$return_base = $this->get_clean_wc_api_url( 'wc_zaincash_v2_return' );
		$sep         = ( false === strpos( $return_base, '?' ) ) ? '?' : '&';
		// Put order_id & zc_action only when clean rewrite path is available, or safely keep query clean.
		// Using path-free base URL lets ZainCash append ?token=... without creating two '?' characters.
		$success_url = $return_base . $sep . 'zc_status=success&order_id=' . $order->get_id() . '&key=' . rawurlencode( $order->get_order_key() );
		$failure_url = $return_base . $sep . 'zc_status=failure&order_id=' . $order->get_id() . '&key=' . rawurlencode( $order->get_order_key() );

		// If pretty permalinks are enabled, $return_base has no '?', which is fine; either way handle_return() safely parses ?token= even if concatenated.
		$payload = array(
			'language'            => $this->resolve_language(),
			'externalReferenceId' => $external_ref,
			'orderId'             => (string) $order->get_id(),
			'amount'              => array(
				'value'    => $amount_value,
				'currency' => 'IQD',
			),
			'serviceType'         => $service_type,
			'redirectUrls'        => array(
				'successUrl' => $success_url,
				'failureUrl' => $failure_url,
			),
		);

		if ( $this->send_customer_phone ) {
			$formatted_phone = $this->format_iraq_phone( $order->get_billing_phone() );
			if ( '' !== $formatted_phone ) {
				$payload['customer'] = array( 'phone' => $formatted_phone );
			}
		}

		$api    = $this->get_api_client();
		$result = $api->init_transaction( $payload );

		if ( is_wp_error( $result ) || empty( $result['redirectUrl'] ) || empty( $result['transactionDetails']['transactionId'] ) ) {
			$err = is_wp_error( $result ) ? $result->get_error_message() : __( 'Invalid response from ZainCash payment gateway.', 'zaincash-v2-woocommerce' );
			$this->log_debug( 'Order #' . $order->get_id() . ' init failed: ' . $err, 'error' );
			$order->add_order_note( 'ZainCash v2 init failed: ' . $err );
			$order->save();
			$notice = __( 'Unable to start ZainCash payment. Please try again or contact support.', 'zaincash-v2-woocommerce' );
			if ( current_user_can( 'manage_woocommerce' ) ) {
				$notice .= ' [Admin Debug: ' . $err . ']';
			}
			wc_add_notice( $notice, 'error' );
			return array( 'result' => 'failure' );
		}

		$transaction_id = sanitize_text_field( (string) $result['transactionDetails']['transactionId'] );
		$redirect_url   = esc_url_raw( (string) $result['redirectUrl'] );

		$order->update_meta_data( '_zaincash_transaction_id', $transaction_id );
		$order->update_meta_data( '_zaincash_external_reference_id', $external_ref );
		$order->update_meta_data( '_zaincash_environment', $this->environment );
		$order->update_meta_data( '_zaincash_expected_iqd_amount', $amount_value );
		if ( 'USD' === $order_currency ) {
			$order->update_meta_data( '_zaincash_exchange_rate', (string) $this->usd_to_iqd_rate );
		}
		$order->add_order_note(
			sprintf(
				/* translators: 1: transactionId, 2: externalReferenceId, 3: IQD amount */
				__( 'ZainCash v2 transaction initialized (%3$s IQD). Transaction ID: %1$s | Ref: %2$s', 'zaincash-v2-woocommerce' ),
				$transaction_id,
				$external_ref,
				$amount_value
			)
		);
		$order->save();

		return array(
			'result'   => 'success',
			'redirect' => $redirect_url,
		);
	}

	/**
	 * Handle customer browser redirect back from ZainCash.
	 */
	public function handle_return() {
		$token    = $this->extract_token_from_request();
		$order_id = $this->extract_clean_query_int( 'order_id' );
		$key      = $this->extract_clean_query_str( 'key' );
		$hint     = $this->extract_clean_query_str( 'zc_status' );

		$order = $order_id ? wc_get_order( $order_id ) : false;

		$jwt_data = null;
		if ( '' !== $token ) {
			$decoded = WC_ZainCash_V2_JWT::decode_and_verify( $token, $this->get_jwt_verification_secret() );
			if ( is_wp_error( $decoded ) ) {
				$this->log_debug( 'Return JWT verification failed: ' . $decoded->get_error_message(), 'error' );
				wc_add_notice( __( 'Payment verification failed (invalid security token).', 'zaincash-v2-woocommerce' ), 'error' );
				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}
			$jwt_data = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
			if ( ! $order && ! empty( $jwt_data['orderId'] ) ) {
				$order = wc_get_order( absint( $jwt_data['orderId'] ) );
			}
		}

		if ( ! $order ) {
			wc_add_notice( __( 'Order could not be found for this payment.', 'zaincash-v2-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		// Verify order key when order_id came via query string without a verified JWT.
		if ( ! $jwt_data && '' !== $key && ! hash_equals( $order->get_order_key(), $key ) ) {
			wc_add_notice( __( 'Invalid order key.', 'zaincash-v2-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$stored_tx_id = (string) $order->get_meta( '_zaincash_transaction_id' );
		$jwt_tx_id    = isset( $jwt_data['transactionId'] ) ? sanitize_text_field( (string) $jwt_data['transactionId'] ) : '';

		if ( '' !== $jwt_tx_id && '' !== $stored_tx_id && ! hash_equals( $stored_tx_id, $jwt_tx_id ) ) {
			$this->log_debug( 'Transaction ID mismatch on return for order #' . $order->get_id(), 'error' );
			wc_add_notice( __( 'Transaction ID mismatch detected.', 'zaincash-v2-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$tx_id = '' !== $stored_tx_id ? $stored_tx_id : $jwt_tx_id;
		if ( '' === $tx_id ) {
			wc_add_notice( __( 'Missing ZainCash transaction reference.', 'zaincash-v2-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		// Confirm authoritative status via ZainCash Inquiry API.
		$inquiry = $this->get_api_client()->inquire_transaction( $tx_id );

		$final_status  = '';
		$paid_amount   = null;
		$paid_currency = '';
		$error_message = isset( $jwt_data['errorMessage'] ) ? sanitize_text_field( (string) $jwt_data['errorMessage'] ) : '';

		if ( ! is_wp_error( $inquiry ) && ! empty( $inquiry['status'] ) ) {
			$final_status  = strtoupper( sanitize_text_field( (string) $inquiry['status'] ) );
			$paid_amount   = isset( $inquiry['transactionDetails']['amount']['value'] ) ? (float) $inquiry['transactionDetails']['amount']['value'] : null;
			$paid_currency = isset( $inquiry['transactionDetails']['amount']['currency'] ) ? strtoupper( (string) $inquiry['transactionDetails']['amount']['currency'] ) : '';
		} elseif ( is_array( $jwt_data ) && ! empty( $jwt_data['currentStatus'] ) ) {
			$final_status  = strtoupper( sanitize_text_field( (string) $jwt_data['currentStatus'] ) );
			$paid_amount   = isset( $jwt_data['amount']['value'] ) ? (float) $jwt_data['amount']['value'] : null;
			$paid_currency = isset( $jwt_data['amount']['currency'] ) ? strtoupper( (string) $jwt_data['amount']['currency'] ) : '';
		}

		if ( is_array( $jwt_data ) ) {
			if ( ! empty( $jwt_data['operationId'] ) ) {
				$order->update_meta_data( '_zaincash_operation_id', sanitize_text_field( (string) $jwt_data['operationId'] ) );
			}
			if ( ! empty( $jwt_data['customerMsisdn'] ) ) {
				$order->update_meta_data( '_zaincash_customer_msisdn', sanitize_text_field( (string) $jwt_data['customerMsisdn'] ) );
			}
		}

		if ( in_array( $final_status, array( 'SUCCESS', 'COMPLETED' ), true ) ) {
			if ( '' !== $paid_currency && 'IQD' !== $paid_currency ) {
				$order->add_order_note( 'ZainCash currency mismatch: ' . $paid_currency );
				$order->save();
				wc_add_notice( __( 'Payment currency mismatch.', 'zaincash-v2-woocommerce' ), 'error' );
				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}
			$expected_amount = $this->get_expected_iqd_amount( $order );
			if ( null !== $paid_amount && abs( $paid_amount - $expected_amount ) > 0.01 ) {
				$order->add_order_note( sprintf( 'ZainCash amount mismatch: paid %s IQD, expected %s IQD.', $paid_amount, $expected_amount ) );
				$order->save();
				wc_add_notice( __( 'Payment amount mismatch. Please contact support.', 'zaincash-v2-woocommerce' ), 'error' );
				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}

			$this->mark_order_paid( $order, $tx_id, 'Return/Inquiry' );

			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->empty_cart();
			}
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}

		if ( in_array( $final_status, array( 'FAILED', 'EXPIRED' ), true ) || 'failure' === $hint ) {
			if ( ! $order->is_paid() && 'failed' !== $order->get_status() ) {
				$reason = '' !== $error_message ? $error_message : ( '' !== $final_status ? $final_status : __( 'Payment failed or cancelled by customer.', 'zaincash-v2-woocommerce' ) );
				$order->update_meta_data( '_zaincash_last_status', $final_status ? $final_status : 'FAILED' );
				$order->update_status( 'failed', 'ZainCash v2: ' . $reason );
			}
			wc_add_notice(
				'' !== $error_message
					? sprintf( __( 'ZainCash payment failed: %s', 'zaincash-v2-woocommerce' ), $error_message )
					: __( 'ZainCash payment was cancelled or failed. You can try again.', 'zaincash-v2-woocommerce' ),
				'error'
			);
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		// Intermediate status (PENDING / OTP_SENT / CUSTOMER_AUTHENTICATION_REQUIRED).
		$order->update_meta_data( '_zaincash_last_status', $final_status );
		$order->add_order_note( 'ZainCash v2 return status: ' . ( $final_status ? $final_status : 'UNKNOWN' ) );
		$order->save();

		wc_add_notice( __( 'Your ZainCash payment is still pending confirmation. If you already paid, your order will update automatically.', 'zaincash-v2-woocommerce' ), 'notice' );
		wp_safe_redirect( $this->get_return_url( $order ) );
		exit;
	}

	/**
	 * Handle asynchronous ZainCash Webhook notifications (Production).
	 */
	public function handle_webhook() {
		$raw_body = file_get_contents( 'php://input' );
		$body     = json_decode( (string) $raw_body, true );

		if ( ! is_array( $body ) || empty( $body['webhook_token'] ) ) {
			$this->send_json_response( 400, array( 'error' => 'Missing webhook_token' ) );
		}

		$decoded = WC_ZainCash_V2_JWT::decode_and_verify( (string) $body['webhook_token'], $this->get_jwt_verification_secret() );
		if ( is_wp_error( $decoded ) ) {
			$this->log_debug( 'Webhook JWT verification failed: ' . $decoded->get_error_message(), 'error' );
			$this->send_json_response( 401, array( 'error' => 'Invalid webhook token' ) );
		}

		$event_id = isset( $decoded['eventId'] ) ? sanitize_text_field( (string) $decoded['eventId'] ) : '';
		$data     = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();

		if ( empty( $data['orderId'] ) || empty( $data['transactionId'] ) || empty( $data['currentStatus'] ) ) {
			$this->send_json_response( 400, array( 'error' => 'Incomplete webhook payload' ) );
		}

		$order = wc_get_order( absint( $data['orderId'] ) );
		if ( ! $order ) {
			$this->send_json_response( 404, array( 'error' => 'Order not found' ) );
		}

		// Idempotency check by eventId.
		$processed_events = $order->get_meta( '_zaincash_processed_events' );
		if ( ! is_array( $processed_events ) ) {
			$processed_events = array();
		}
		if ( '' !== $event_id && in_array( $event_id, $processed_events, true ) ) {
			$this->send_json_response( 200, array( 'status' => 'ok', 'duplicate' => true ) );
		}

		$tx_id        = sanitize_text_field( (string) $data['transactionId'] );
		$stored_tx_id = (string) $order->get_meta( '_zaincash_transaction_id' );
		if ( '' !== $stored_tx_id && ! hash_equals( $stored_tx_id, $tx_id ) ) {
			$this->log_debug( 'Webhook transactionId mismatch for order #' . $order->get_id(), 'error' );
			$this->send_json_response( 400, array( 'error' => 'Transaction ID mismatch' ) );
		}

		$status        = strtoupper( sanitize_text_field( (string) $data['currentStatus'] ) );
		$paid_currency = isset( $data['amount']['currency'] ) ? strtoupper( (string) $data['amount']['currency'] ) : '';
		$paid_amount   = isset( $data['amount']['value'] ) ? (float) $data['amount']['value'] : null;

		if ( ! empty( $data['operationId'] ) ) {
			$order->update_meta_data( '_zaincash_operation_id', sanitize_text_field( (string) $data['operationId'] ) );
		}
		if ( ! empty( $data['customerMsisdn'] ) ) {
			$order->update_meta_data( '_zaincash_customer_msisdn', sanitize_text_field( (string) $data['customerMsisdn'] ) );
		}

		if ( '' !== $event_id ) {
			$processed_events[] = $event_id;
			$order->update_meta_data( '_zaincash_processed_events', array_slice( $processed_events, -50 ) );
		}

		if ( in_array( $status, array( 'SUCCESS', 'COMPLETED' ), true ) ) {
			$expected_amount = $this->get_expected_iqd_amount( $order );
			if ( ( '' !== $paid_currency && 'IQD' !== $paid_currency ) || ( null !== $paid_amount && abs( $paid_amount - $expected_amount ) > 0.01 ) ) {
				$order->add_order_note( 'ZainCash webhook rejected due to amount/currency mismatch.' );
				$order->save();
				$this->send_json_response( 400, array( 'error' => 'Amount or currency mismatch' ) );
			}
			$this->mark_order_paid( $order, $tx_id, 'Webhook' );
		} elseif ( in_array( $status, array( 'FAILED', 'EXPIRED' ), true ) ) {
			if ( ! $order->is_paid() && 'failed' !== $order->get_status() ) {
				$err_msg = ! empty( $data['errorMessage'] ) ? sanitize_text_field( (string) $data['errorMessage'] ) : $status;
				$order->update_meta_data( '_zaincash_last_status', $status );
				$order->update_status( 'failed', 'ZainCash v2 Webhook: ' . $err_msg );
			} else {
				$order->save();
			}
		} else {
			$order->update_meta_data( '_zaincash_last_status', $status );
			$order->add_order_note( 'ZainCash v2 Webhook status: ' . $status );
			$order->save();
		}

		$this->send_json_response( 200, array( 'status' => 'ok' ) );
	}

	/**
	 * Safely mark order paid with short transient lock against concurrent return/webhook.
	 *
	 * @param WC_Order $order  Order object.
	 * @param string   $tx_id  ZainCash transaction ID.
	 * @param string   $source Source label ('Return/Inquiry' or 'Webhook').
	 */
	private function mark_order_paid( WC_Order $order, $tx_id, $source ) {
		$lock_key = 'zc_v2_lock_' . $order->get_id();
		if ( get_transient( $lock_key ) ) {
			return;
		}
		set_transient( $lock_key, 1, 15 );

		// Reload fresh order status to avoid race conditions.
		$fresh_order = wc_get_order( $order->get_id() );
		if ( $fresh_order && ! $fresh_order->is_paid() ) {
			$fresh_order->update_meta_data( '_zaincash_last_status', 'SUCCESS' );
			$fresh_order->add_order_note(
				sprintf(
					/* translators: 1: source, 2: transactionId */
					__( 'ZainCash v2 payment confirmed via %1$s. Transaction ID: %2$s', 'zaincash-v2-woocommerce' ),
					$source,
					$tx_id
				)
			);
			$fresh_order->payment_complete( $tx_id );
			$fresh_order->save();
		}

		delete_transient( $lock_key );
	}

	/**
	 * Convert order amount to IQD using configured exchange rate if currency is USD.
	 *
	 * @param float  $amount   Original order amount.
	 * @param string $currency Currency code ('IQD' or 'USD').
	 * @return float
	 */
	private function convert_to_iqd_amount( $amount, $currency ) {
		if ( 'USD' !== strtoupper( (string) $currency ) ) {
			return (float) $amount;
		}
		$raw = (float) $amount * (float) $this->usd_to_iqd_rate;
		if ( 'nearest_250' === $this->iqd_rounding ) {
			return (float) ( round( $raw / 250 ) * 250 );
		}
		if ( 'ceil_250' === $this->iqd_rounding ) {
			return (float) ( ceil( $raw / 250 ) * 250 );
		}
		return (float) round( $raw );
	}

	/**
	 * Get expected IQD amount stored on order (falls back to order total if IQD).
	 *
	 * @param WC_Order $order Order object.
	 * @return float
	 */
	private function get_expected_iqd_amount( WC_Order $order ) {
		$stored = $order->get_meta( '_zaincash_expected_iqd_amount' );
		if ( '' !== (string) $stored && is_numeric( $stored ) ) {
			return (float) $stored;
		}
		return $this->convert_to_iqd_amount( (float) $order->get_total(), $order->get_currency() );
	}

	/**
	 * Get active base URL based on selected environment.
	 *
	 * @return string
	 */
	private function get_active_base_url() {
		$url = ( 'production' === $this->environment ) ? $this->production_api_url : $this->test_api_url;
		return untrailingslashit( trim( (string) $url ) );
	}

	/**
	 * Get secret used to verify HS256 JWTs from ZainCash.
	 *
	 * @return string
	 */
	private function get_jwt_verification_secret() {
		$override = trim( (string) $this->jwt_secret );
		return '' !== $override ? $override : trim( (string) $this->client_secret );
	}

	/**
	 * Build API client instance.
	 *
	 * @return WC_ZainCash_V2_API
	 */
	private function get_api_client() {
		return new WC_ZainCash_V2_API(
			$this->get_active_base_url(),
			$this->client_id,
			$this->client_secret,
			$this->debug,
			$this->oauth_scope
		);
	}

	/**
	 * Resolve gateway language ('en', 'ar', or 'ku').
	 *
	 * @return string
	 */
	private function resolve_language() {
		if ( in_array( $this->gateway_language, array( 'en', 'ar', 'ku' ), true ) ) {
			return $this->gateway_language;
		}
		$locale = strtolower( (string) determine_locale() );
		if ( 0 === strpos( $locale, 'ar' ) ) {
			return 'ar';
		}
		if ( 0 === strpos( $locale, 'ku' ) || 0 === strpos( $locale, 'ckb' ) ) {
			return 'ku';
		}
		return 'en';
	}

	/**
	 * Format Iraqi phone number to 964XXXXXXXXXX if valid, otherwise empty string.
	 *
	 * @param string $phone Raw billing phone.
	 * @return string
	 */
	private function format_iraq_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( 0 === strpos( $digits, '00964' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '07' ) && 11 === strlen( $digits ) ) {
			$digits = '964' . substr( $digits, 1 );
		} elseif ( 0 === strpos( $digits, '7' ) && 10 === strlen( $digits ) ) {
			$digits = '964' . $digits;
		}
		return preg_match( '/^9647\d{9}$/', $digits ) ? $digits : '';
	}

	/**
	 * Return clean WC API endpoint URL (prefers pretty /wc-api/ path if permalinks active).
	 *
	 * @param string $slug Endpoint slug.
	 * @return string
	 */
	private function get_clean_wc_api_url( $slug ) {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/wc-api/' . $slug . '/' );
		}
		return WC()->api_request_url( $slug );
	}

	/**
	 * Extract JWT token safely even if upstream appended '?token=' onto an existing query param.
	 *
	 * @return string
	 */
	private function extract_token_from_request() {
		if ( ! empty( $_GET['token'] ) ) {
			return trim( sanitize_text_field( wp_unslash( $_GET['token'] ) ) );
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( preg_match( '/[?&]token=([^&]+)/', $uri, $m ) ) {
			return trim( sanitize_text_field( rawurldecode( $m[1] ) ) );
		}
		return '';
	}

	/**
	 * Extract integer query param safely even if '?token=' was appended to the last param.
	 *
	 * @param string $name Query parameter name.
	 * @return int
	 */
	private function extract_clean_query_int( $name ) {
		$val = $this->extract_clean_query_str( $name );
		return absint( $val );
	}

	/**
	 * Extract string query param safely even if '?token=' was appended to it.
	 *
	 * @param string $name Query parameter name.
	 * @return string
	 */
	private function extract_clean_query_str( $name ) {
		if ( empty( $_GET[ $name ] ) ) {
			return '';
		}
		$val = wp_unslash( (string) $_GET[ $name ] );
		$pos = strpos( $val, '?token=' );
		if ( false !== $pos ) {
			$val = substr( $val, 0, $pos );
		}
		return sanitize_text_field( $val );
	}

	/**
	 * Send JSON HTTP response and exit.
	 *
	 * @param int   $status HTTP status code.
	 * @param array $data   Response array.
	 */
	private function send_json_response( $status, array $data ) {
		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $data );
		exit;
	}

	/**
	 * Write sanitized debug log.
	 *
	 * @param string $msg   Message.
	 * @param string $level Level.
	 */
	private function log_debug( $msg, $level = 'info' ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		if ( ! $this->debug && 'error' !== $level ) {
			return;
		}
		wc_get_logger()->log( $level, $msg, array( 'source' => 'zaincash-v2' ) );
	}
}
