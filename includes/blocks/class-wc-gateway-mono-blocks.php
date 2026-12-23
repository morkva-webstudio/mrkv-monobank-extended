<?php
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Mono Aquiring Gateway Blocks integration
 *
 * @since 1.0.3
 */
final class WC_Gateway_Morkva_Mono_Blocks extends AbstractPaymentMethodType 
{
    /**
     * The gateway instance.
     *
     * @var WC_Gateway_Morkva_Mono
     */
    private $gateway;

    /**
     * Payment method slug.
     *
     * @var string
     */
    protected $name = 'morkva-monopay';

    /**
     * Initializes payment method type.
     */
    public function initialize() 
    {
        # Get payment gateway settings
        $this->settings = get_option( "woocommerce_{$this->name}_settings", array() );

        # Initialize payment gateway
        # The gateway WooCommerce has loaded: a new one would add a second handler of the bank callback
        $gateways = WC()->payment_gateways()->payment_gateways();
        $this->gateway = isset($gateways[$this->name]) ? $gateways[$this->name] : new WC_Gateway_Morkva_Mono();
    }

    /**
     * Returns if this payment method active
     *
     * @return boolean
     */
    public function is_active() 
    {
        # Check if method enabled
        return $this->gateway->is_available();
    }

    /**
     * Returns an array of scripts registered
     *
     * @return array
     */
    public function get_payment_method_script_handles() 
    {
        # Register script
        wp_register_script(
            'morkva-monopay-blocks-integration',
            MORKVAMONOGATEWAY_PATH . 'assets/js/frontend/morkva-monopay-blocks.js',
            array(
                'wc-blocks-registry',
                'wc-settings',
                'wp-element',
                'wp-html-entities',
            ),
            defined( 'MORKVAMONOGATEWAY_VERSION' ) ? MORKVAMONOGATEWAY_VERSION : false,
            true
        );

        # Return data
        return array( 'morkva-monopay-blocks-integration' );
    }

    /**
     * Returns payment method data availible
     *
     * @return array
     */
    public function get_payment_method_data() 
    {
        # Create payment data
        $payment_data = array(
            'title' => $this->gateway->title,
            'description' => $this->gateway->description,
            'icon' => $this->gateway->get_icon_url(),
            # Height chosen in the settings; 0 keeps the old look (natural size) until the shop saves them
            'icon_height' => isset( $this->gateway->settings['logo'] ) ? $this->gateway->logo_height() : 0,
        );

        # Return payment data
        return $payment_data;
    }
}