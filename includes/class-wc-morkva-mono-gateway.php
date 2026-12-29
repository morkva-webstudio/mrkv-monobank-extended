<?php
if ( ! defined( 'ABSPATH' ) ) exit;
# Include namespaces
use MorkvaMonoGateway\Morkva_Mono_Order;
use MorkvaMonoGateway\Morkva_Mono_Payment;

/**
 * Class WC_Gateway_Morkva_Mono file
 * */
class WC_Gateway_Morkva_Mono extends WC_Payment_Gateway
{
    /**
     * @var string Token connect with monopay
     * */
    private $mrkv_mono_token;
    private static $cached_raw_input = null;

    /**
     * Constructor for the gateway
     * */
    public function __construct()
    {
        # Load all classes monopay connection
        mrkv_mono_loadMonoLibrary();

        # Get settings        
        $this->id = 'morkva-monopay';
        $this->icon = $this->get_admin_icon_url();
        $this->has_fields = true;
        $this->method_title = __('morkva Payment Gateway for Plata by Mono', 'morkva-monobank-extended');
        $this->method_description = __('Accept credit card payments on your website via morkva Monobank payment gateway.', 'morkva-monobank-extended');
        $this->supports = array('refunds', 'products');

        # Load the settings
        $this->init_form_fields();
        $this->init_settings();

        # Get settings
        # An empty title saved by an earlier version ("Enable" in the payments list) shows the default one
        $this->title = '' !== trim( (string) $this->get_option('title') ) ? $this->get_option('title') : $this->default_title();
        $this->description  = $this->get_option( 'description' );
        $this->mrkv_mono_token = $this->get_option('API_KEY');

        # Include functions
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_morkva-monopay', array($this, 'mrkv_mono_callback_success'));
        add_action('woocommerce_api_morkva-monopay-subscribe', array($this, 'mrkv_mono_subscribe_callback_success'));

        # Add payment image
        add_filter( 'woocommerce_gateway_icon', array( $this, 'morkva_monopay_gateway_icon' ), 100, 2 );
        add_filter('woocommerce_available_payment_gateways', array($this, 'mrkv_filter_gateway_by_admin_test_mode'), 10, 1);

        $section = filter_input( INPUT_GET, 'section', FILTER_DEFAULT );
        $section = $section ? (string) $section : '';

        if ( 'morkva-monopay' === $section ) {
            # Include styles
            add_action('admin_head', array($this, 'mrkv_mono_style_settings'));
            # Include scripts
            add_action('admin_enqueue_scripts', array($this, 'mrkv_mono_scripts_settings'));
        }
    }

    public static function get_raw_input() 
    {
        if ( null === self::$cached_raw_input ) {
            self::$cached_raw_input = file_get_contents( 'php://input' );
        }
        return self::$cached_raw_input;
    }

    /**
     * Title of the method at checkout when the shop has not set its own
     *
     * @return string
     */
    public function default_title()
    {
        return __( 'Pay by card — Plata by mono', 'morkva-monobank-extended' );
    }

    /**
     * Initialise Gateway Settings Form Fields
     * 
     */
    public function init_form_fields() 
    {
        $all_order_statuses = wc_get_order_statuses();
        $correct_order_statuses = array();

        foreach($all_order_statuses as $k => $v)
        {
            $k = str_replace('wc-', '', $k);
            $correct_order_statuses[$k] = $v;
        }
        $shipping_methods = WC()->shipping()->get_shipping_methods();
        $mono_shipping_methods['none'] = __( 'None', 'morkva-monobank-extended' );

        foreach($shipping_methods as $key => $method)
        {
            $mono_shipping_methods[$key] = $method->get_method_title();
        }

        # Create fields gateway
        $this->form_fields = array(
            'enabled' => array(
                'title' => __( 'Enable/Disable', 'morkva-monobank-extended' ), 
                'type' => 'checkbox',
                'label' => '<span>' . __( 'Enable morkva Mono Payment', 'morkva-monobank-extended' )  . '</span>',
                'default' => 'no'
            ),
            'title' => array(
                'title' => __( 'Title', 'morkva-monobank-extended' ),
                'type' => 'text',
                'description' => __( 'This controls the title which the user sees during checkout.', 'morkva-monobank-extended' ),
                # Not empty: a method switched on with "Enable" in the payments list has no title otherwise
                'default' => $this->default_title(),
                'desc_tip' => true,
            ),
            'description' => array(
                'title' => __( 'Description', 'morkva-monobank-extended' ),
                'type' => 'textarea',
                'desc_tip' => true,
                'description' => __( 'This controls the description which the user sees during checkout.', 'morkva-monobank-extended' ),
            ),
            'payment_destination_template' => array(
                'title'       => __( 'Payment destination', 'morkva-monobank-extended' ),
                'type'        => 'text',
                'description' => __( 'Template for the "description" field sent to monobank (shown to customer as payment purpose). Available shortcodes: {order_id}, {billing_first_name}, {billing_last_name}. Leave empty to keep default behavior.', 'morkva-monobank-extended' ) . '<br>' . __( 'Shortcodes:', 'morkva-monobank-extended' ) . '<br>' . __( '{billing_first_name} - The buyer\'s name as listed in the order\'s payment details,', 'morkva-monobank-extended' ) . '<br>' . __( '{billing_last_name} - the buyer\'s last name as listed in the order\'s billing information,', 'morkva-monobank-extended' ) . '<br>' . __( '{order_id} - Order ID.', 'morkva-monobank-extended' ),
                'placeholder' => __( 'Оплата за замовлення №{order_id} від {billing_last_name} {billing_first_name}', 'morkva-monobank-extended' ),
                'default'     => '',
                'desc_tip'    => false,
            ),
            'API_KEY' => array(
                'title' => __( 'Api token', 'morkva-monobank-extended' ),
                'type' => 'text',
                'description' => __( 'You can find out your X-Token by the link: <a href="https://web.monobank.ua/" target="blank">web.monobank.ua</a>', 'morkva-monobank-extended' ),
                'default' => '',
            ),
            'monopay_order_status' => array(
                'title' => __( 'Status of completed payment', 'morkva-monobank-extended' ),
                'type' => 'select',
                'description' => __( 'Select the status to which the order status will change after successful payment', 'morkva-monobank-extended' ),
                'label' => __( 'Courier', 'morkva-monobank-extended' ),
                'options' => $correct_order_statuses,
                'default' => 'processing',
            ),
            'title_test_mode' => array(
                'title' => __( 'Test mode Settings', 'morkva-monobank-extended' ),
                'type' => 'title',
                'description' => __( 'To test the method\'s functionality, use test mode', 'morkva-monobank-extended' ),
            ),
            'enabled_test_mode' => array(
                'title' => __( 'Test mode', 'morkva-monobank-extended' ),
                'type' => 'checkbox',
                'label' => '<span>' . __( 'Enable Test mode', 'morkva-monobank-extended' ) . '</span>',
                'default' => 'no'
            ),
            'enabled_test_mode_admin' => array(
                'title' => __( 'Test mode Admin', 'morkva-monobank-extended' ),
                'type' => 'checkbox',
                'label' => '<span>' . __( 'Enable Test Admin mode', 'morkva-monobank-extended' ) . '</span>',
                'default' => 'no'
            ),
            'TEST_API_KEY' => array(
                'title' => __( 'Test Api token', 'morkva-monobank-extended' ),
                'type' => 'text',
                'description' => __( 'You can find out your Test Token by the link: <a href="https://api.monobank.ua/" target="blank">api.monobank.ua</a>', 'morkva-monobank-extended' ),
                'default' => '',
            ),
            'title_holds' => array(
                'title' => __( 'Holds', 'morkva-monobank-extended' ),
                'type'  => 'title',
            ),
            'use_holds' => array(
                'title' => __('Use holds', 'morkva-monobank-extended'),
                'label' => '<span>' . __( 'Enable', 'morkva-monobank-extended' )  . '</span>',
                'type' => 'checkbox',
                'default' => 'false',
                'description' => __( 'The payment is held for 9 days. After this period, the payment is automatically cancelled. You can finalize it manually from the order page, or it will be finalized automatically when the status changes.', 'morkva-monobank-extended' ) . '<br>' . __( 'If a hold is automatically canceled, the order status will not change automatically. Check the order status by clicking the "Check Status" button.', 'morkva-monobank-extended' ),
            ),
            'hold_finale_status' => array(
                'title' => __( 'Automatic finalization of holding when the order status changes', 'morkva-monobank-extended' ),
                'type' => 'select',
                'description' => '<br>',
                'options' => $correct_order_statuses,
                'default' => 'completed',
            ),
            'hold_cancel_status' => array(
                'title' => __( 'Automatic cancellation of holding when the order status changes', 'morkva-monobank-extended' ),
                'type' => 'select',
                'description' => '<br>',
                'options' => $correct_order_statuses,
                'default' => 'cancelled',
            ),
            'title_method_image' => array(
                'title' => __( 'Logo Settings', 'morkva-monobank-extended' ),
                'type' => 'title',
                'description' => __( 'Configure the display of the payment method logo on the checkout page', 'morkva-monobank-extended' ),
            ),
            'logo' => array(
                'title'       => __( 'Logo at checkout', 'morkva-monobank-extended' ),
                'type'        => 'select',
                'options'     => array(
                    ''      => __( 'No logo', 'morkva-monobank-extended' ),
                    'light' => __( 'For a light background', 'morkva-monobank-extended' ),
                    'dark'  => __( 'For a dark background', 'morkva-monobank-extended' ),
                ),
                'description' => __( 'Shown next to the payment method name.', 'morkva-monobank-extended' ),
                # Until the shop saves this field, the choice it made with the old logo fields
                'default'     => $this->legacy_logo_variant(),
                'desc_tip'    => true,
            ),
            'logo_height' => array(
                'title'             => __( 'Logo height, px', 'morkva-monobank-extended' ),
                'type'              => 'number',
                # One standard height for the payment logos of all morkva plugins (Ihor, 2026-12-23); a shop that
                # set the old width keeps the same size
                'default'           => (string) $this->legacy_logo_height(),
                'custom_attributes' => array(
                    'min'  => '12',
                    'max'  => '80',
                    'step' => '1',
                ),
            ),
            'url_monobank_img' => array(
                'title'       => __( 'Custom logo url', 'morkva-monobank-extended' ),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __( 'Full URL of your own image: shown instead of the Plata logo chosen above.', 'morkva-monobank-extended' ),
                'default'     => '',
            ),
            'mono_national_cashback' => array(
                'title' => __( 'National cashback', 'morkva-monobank-extended' ),
                'type' => 'title',
                'description' => __( 'Request Merchant ID and Terminal ID from Mono support', 'morkva-monobank-extended' ),
            ),
            'national_cashback_merchant_id' => array(
                'title'       => __( 'Merchant ID', 'morkva-monobank-extended' ),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __( 'Enter Merchant ID', 'morkva-monobank-extended' ),
                'default'     => '',
            ),
            'national_cashback_terminal_id' => array(
                'title'       => __( 'Terminal ID', 'morkva-monobank-extended' ),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __( 'Enter Terminal ID', 'morkva-monobank-extended' ),
                'default'     => '',
            ),
            'mono_debug_title' => array(
                'title' => __( 'Debug log', 'morkva-monobank-extended' ),
                'type' => 'title',
            ),
            'monopay_debug_log' => array(
                'title' => __( 'Debug log', 'morkva-monobank-extended' ),
                'type' => 'checkbox',
                'label' => '<span>' . __( 'Enable debug log', 'morkva-monobank-extended' ) . '</span>',
                'default' => 'yes',
                'description' => __( 'Writes requests to and callbacks from Monobank to WooCommerce > Status > Logs, so that a failed payment can be diagnosed without asking the customer to pay again. Card tokens, e-mails and phone numbers are masked; entries are deleted automatically after 7 days. Leave it on unless your privacy policy requires otherwise.', 'morkva-monobank-extended' ),
            )
        );
    }

    public function admin_options() {
        # The method description is a marketing line kept for the payments list, not repeated here
        MRKV_MONO_SIDEBAR::header( $this->get_method_title() );
        ?>
        <div class="mrkv-mono-settings">
            <div class="mrkv-mono-settings__main">
                <table class="form-table">
                    <?php $this->generate_settings_html(); ?>
                </table>
                <?php $this->help_box(); ?>
            </div>

            <?php do_action('mrkv_mono_plata_settings_sidebar'); ?>
        </div>
        <?php
    }

    /**
     * Under the settings: return to the site, callback URL, log — what the shop may need to know or ask for
     */
    private function help_box() {
        ?>
        <div class="mrkv-mono-help">
            <h3><?php esc_html_e( 'Return to the site after payment', 'morkva-monobank-extended' ); ?></h3>
            <p class="description"><?php esc_html_e( 'After payment, monobank shows its result page. To send buyers to your Thank you page automatically, write to monobank support chat after your merchant is activated and ask them to turn on the redirect; tell them you use the morkva plugin. The plugin already sends the return address — the Thank you page of the order — with every payment.', 'morkva-monobank-extended' ); ?></p>

            <h3><?php esc_html_e( 'Callback URL', 'morkva-monobank-extended' ); ?></h3>
            <p><code class="mrkv-mono-callback-url"><?php echo esc_html( WC()->api_request_url( 'morkva-monopay' ) ); ?></code></p>
            <p class="description"><?php esc_html_e( 'For information: the plugin sends this address with every payment, so nothing needs to be set in the monobank cabinet. monobank reports payment results to it; it must stay reachable (not blocked by a firewall or a maintenance mode).', 'morkva-monobank-extended' ); ?></p>

            <h3><?php esc_html_e( 'Log', 'morkva-monobank-extended' ); ?></h3>
            <p class="description"><?php
                /* translators: %s: log source name */
                echo esc_html( sprintf( __( 'Requests to monobank and its callbacks are written to WooCommerce → Status → Logs, source "%s", while "Debug log" above is on (it is on by default). The API token is never written.', 'morkva-monobank-extended' ), MRKV_MONO_LOG::SOURCE ) );
            ?></p>
        </div>
        <?php
    }

    /**
     * Basket for Monobank: items with discounts, shipping when it is paid online, fees.
     * The same at checkout and for subscription renewals.
     *
     * @param WC_Order $order Order
     * @return array Basket
     */
    private function mrkv_mono_get_basket_order( $order )
    {
        $basket_info = [];

        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();
            $product_id = $item->get_variation_id() ?: $item->get_product_id();
            $unit_sum = round(($item->get_subtotal() / $item->get_quantity()) * 100);
            
            $item_data = [
                "name"    => mb_substr(wp_strip_all_tags($item->get_name()), 0, 250),
                "qty"     => (int) $item->get_quantity(),
                "sum"     => $unit_sum,
                "total"   => round($item->get_subtotal() * 100),
                "code"    => ( $product ? $product->get_meta('mrkv_mono_product_code') : '' ) ?: (string)$product_id,
                "barcode" => get_post_meta($product_id, '_barcode', true) ?: '',
                "unit"    => "шт.",
                "discounts" => []
            ];

            # A product deleted after the order (long-running subscriptions) leaves the line without a product
            $image_id = $product ? $product->get_image_id() : 0;
            if ($image_id) {
                $item_data["icon"] = wp_get_attachment_image_url($image_id, 'full');
            }

            $line_discount = $item->get_subtotal() - $item->get_total();
            if ($line_discount > 0) {
                $item_data["discounts"] = [[
                    "type"  => "DISCOUNT",
                    "mode"  => "VALUE",
                    "value" => round($line_discount * 100)
                ]];
            }
            elseif($line_discount < 0)
            {
                $item_data["discounts"] = [[
                    "type"  => "EXTRA_CHARGE",
                    "mode"  => "VALUE",
                    "value" => round(abs($line_discount) * 100)
                ]];
            }

            $basket_info[] = $item_data;
        }

        if ( $this->should_include_shipping_to_monobank( $order )) {
            $shipping_total = round($order->get_shipping_total() * 100);
            $basket_info[] = [
                "name"    => mb_substr(wp_strip_all_tags($order->get_shipping_method()), 0, 250) ?: 'Доставка',
                "qty"     => 1,
                "sum"     => $shipping_total,
                "total"   => $shipping_total,
                "code"    => "shipping",
                "barcode" => "",
                "unit"    => "посл.",
                "discounts" => []
            ];
        }

        foreach ($order->get_fees() as $fee) {
            if ($fee->get_total() == 0) continue;
            $fee_total = round($fee->get_total() * 100);
            $basket_info[] = [
                "name"    => mb_substr(wp_strip_all_tags($fee->get_name()), 0, 250),
                "qty"     => 1,
                "sum"     => $fee_total,
                "total"   => $fee_total,
                "code"    => "fee",
                "barcode" => "",
                "unit"    => "посл.",
                "discounts" => []
            ];
        }

        return $basket_info;
    }

    /**
     * Process the payment and return the result.
     *
     * @param int $order_id Order ID
     * @return array Result query
     */
    public function process_payment( $order_id ) 
    {
        $mrkv_mono_token = $this->mrkv_mono_getToken();
        $order = wc_get_order( $order_id );
        $global_discounts = [];

        $basket_info = $this->mrkv_mono_get_basket_order( $order );

        $mrkvmonoOrder = new Morkva_Mono_Order();
        $mrkvmonoOrder->mrkv_mono_setCurrency($order->get_currency());
        $mrkvmonoOrder->mrkv_mono_setId($order->get_id());
        $mrkvmonoOrder->mrkv_mono_setReference($order->get_id());
        $mrkvmonoOrder->mrkv_mono_setAmount(round($order->get_total() * 100));
        $mrkvmonoOrder->mrkv_mono_setBasketOrder($basket_info);

        $email = $order->get_billing_email();

        if (is_email($email)) {
            $mrkvmonoOrder->mrkv_mono_setCustomerEmails([$email]);
        }

        if (!empty($global_discounts)) {
            $mrkvmonoOrder->mrkv_mono_setDiscounts($global_discounts);
        }

        $destination = $this->mrkv_mono_render_destination($order);
        if ($destination) {
            $mrkvmonoOrder->mrkv_mono_setDestination($destination);
        }

        $is_hold = wc_string_to_bool($this->get_option('use_holds'));
        $mrkvmonoOrder->mrkv_mono_setHolds($is_hold);
        $order->update_meta_data('mrkv_mopay_accuiring_use_holds', $mrkvmonoOrder->mrkv_mono_hold_payment());

        $web_url = get_site_url();
        $mrkvmonoOrder->mrkv_mono_setRedirectUrl($this->get_return_url($order));
        $mrkvmonoOrder->mrkv_mono_setWebHookUrl(WC()->api_request_url('morkva-monopay'));
    
        $mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);
        $mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

        try {
            $mrkv_mono_invoice = $mrkv_mono_payment->mrkv_mono_create(MRKV_MONO_LOG::mrkv_mono_is_enabled());
            if (!empty($mrkv_mono_invoice->pageUrl)) {
                if ($order->get_status() !== 'pending') {
                    $note = sprintf(__('Status changed to: %s', 'morkva-monobank-extended'), wc_get_order_status_name('pending'));
                    $order->update_status('pending', '[morkva] ' . $note, true);
                }

                if (!empty($mrkv_mono_invoice->invoiceId)) {
                    $order->update_meta_data('mrkv_mopay_accuiring_invoice_id', $mrkv_mono_invoice->invoiceId);
                    update_post_meta($order_id, 'mrkv_mopay_accuiring_invoice_id', $mrkv_mono_invoice->invoiceId);
                }

                $order->save();

                return [
                    'result'   => 'success',
                    'redirect' => $mrkv_mono_invoice->pageUrl,
                ];
            } else {
                throw new \Exception("Empty response from Monobank API");
            }
        } catch (\Exception $e) {
            wc_add_notice('Payment error: ' . $e->getMessage(), 'error');
            return [
                'result'   => 'failure',
                'redirect' => '',
            ];
        }
    }

    /**
     * Logo next to the method name on the classic checkout (the block checkout takes get_icon_url())
     *
     * @var string Icon
     * @var string Payment id
     * */
    function morkva_monopay_gateway_icon( $icon, $id ) {
        if ( $id !== 'morkva-monopay' ) {
            return $icon;
        }

        if ( is_admin() ) {
            $admin_url = $this->get_admin_icon_url();
            // Return the image tag specifically for the admin table
            return '<img src="' . esc_url( $admin_url ) . '" alt="' . esc_attr( $this->title ) . '" style="max-width: 100px; height: auto;" />';
        }

        $url = $this->get_icon_url();

        if ( '' === $url ) {
            return '';
        }

        return '<img class="mrkv_plata_checkout" style="' . esc_attr( $this->logo_style() ) . '" src="' . esc_url( $url ) . '" alt="Plata by mono" />';
    }

    /**
     * Checkout logo URL, or an empty string when the shop shows none
     *
     * @return string
     */
    public function get_icon_url()
    {
        $variant = $this->logo_variant();

        if ( '' === $variant ) {
            return '';
        }

        if ( $this->get_option( 'url_monobank_img' ) ) {
            return (string) $this->get_option( 'url_monobank_img' );
        }

        return self::logo_urls()[ $variant ];
    }

    /**
     * The Plata logos to choose from: variant => URL
     *
     * @return array<string,string>
     */
    public static function logo_urls()
    {
        return array(
            'light' => MORKVAMONOGATEWAY_PATH . 'assets/images/plata_light_bg.png',
            'dark'  => MORKVAMONOGATEWAY_PATH . 'assets/images/plata_dark_bg.png',
        );
    }

    /**
     * Chosen logo: "light", "dark" or "" (none)
     *
     * @return string
     */
    public function logo_variant()
    {
        if ( ! isset( $this->settings['logo'] ) ) {
            return $this->legacy_logo_variant();
        }

        $variant = (string) $this->settings['logo'];

        return isset( self::logo_urls()[ $variant ] ) ? $variant : '';
    }

    /**
     * The logo the old fields (before 1.7.0) chose: "Hide logo", then "dark" only when its box was checked
     *
     * @return string
     */
    public function legacy_logo_variant()
    {
        $old = (array) get_option( 'woocommerce_morkva-monopay_settings', array() );

        if ( isset( $old['hide_image'] ) && 'yes' === $old['hide_image'] ) {
            return '';
        }

        return isset( $old['monopay_image_type_white'] ) && 'yes' === $old['monopay_image_type_white'] ? 'dark' : 'light';
    }

    /**
     * Height that keeps the size the old "Image width(px)" gave the Plata logo (232 × 48), or 24
     *
     * @return int
     */
    public function legacy_logo_height()
    {
        $old   = (array) get_option( 'woocommerce_morkva-monopay_settings', array() );
        $width = isset( $old['monopay_image_width'] ) ? absint( $old['monopay_image_width'] ) : 0;

        return $width ? max( 12, min( 80, (int) round( $width * 48 / 232 ) ) ) : 24;
    }

    /**
     * Inline size of the checkout logo: the height chosen, or the old width / 100 px until the shop saves
     *
     * @return string
     */
    public function logo_style()
    {
        if ( isset( $this->settings['logo'] ) ) {
            return 'height:' . $this->logo_height() . 'px;width:auto;max-width:100%;display:inline-block;vertical-align:middle;';
        }

        $width = absint( $this->get_option( 'monopay_image_width' ) );

        return 'width:100%;max-width:' . ( $width ? $width : 100 ) . 'px;padding-top:' . ( $width ? '0.6%' : '0' ) . ';';
    }

    /**
     * Checkout logo height in pixels, 12–80 (24 by default)
     *
     * @return int
     */
    public function logo_height()
    {
        $height = (int) $this->get_option( 'logo_height', 24 );

        return $height ? max( 12, min( 80, $height ) ) : 24;
    }

    public function get_admin_icon_url()
    {
        return plugins_url( '../assets/images/morkva-monopay-logo.svg', __FILE__ );
    }

    /**
     * Callback success function
     * */
    /**
     * Monobank "reversed" webhook of a paid order: the money was returned in the monobank business cabinet.
     * A note with the amount; the whole amount returned → "Refunded". A refund made in WooCommerce (through the plugin)
     * ends with the same webhook: WooCommerce has noted it already, nothing is added.
     *
     * @param WC_Order $order Order
     * @param array $callback Webhook data (amounts in kopecks)
     */
    private function mrkv_mono_reversed_callback( $order, $callback )
    {
        $amount       = isset($callback['amount']) ? (int) $callback['amount'] : (int) round( (float) $order->get_total() * 100 );
        $final_amount = isset($callback['finalAmount']) ? (int) $callback['finalAmount'] : 0;
        $returned     = max( 0, $amount - $final_amount ) / 100;

        if ( $returned > 0 && (float) $order->get_total_refunded() + 0.005 >= $returned ) {
            return;
        }

        /* translators: %s: returned amount */
        $note = '[morkva plata] ' . sprintf( __( 'Monobank: %s returned to the buyer (refund in the monobank cabinet)', 'morkva-monobank-extended' ), number_format( $returned, 2, '.', '' ) . ' UAH' );

        if ( $final_amount <= 0 && ! $order->has_status( 'refunded' ) ) {
            $order->update_status( 'refunded', $note );
        } else {
            $order->add_order_note( $note );
        }
    }

    public function mrkv_mono_callback_success() 
    {   
        if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            return;
        }

        $mrkv_mono_callback_json = self::get_raw_input();

        if ( empty( $mrkv_mono_callback_json ) ) {
            return;
        }

        $mrkv_mono_callback = json_decode($mrkv_mono_callback_json, true);

        MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Callback', array( 'Answer' => $mrkv_mono_callback ) );

        if ( $mrkv_mono_callback && isset($mrkv_mono_callback['reference']) ) {
            
            $mrkv_mono_order_id = (int) $mrkv_mono_callback['reference'];

            # One callback per order at a time. Not 200, so Monobank sends this one again
            if ( ! mrkv_mono_lock_order( $mrkv_mono_order_id ) ) {
                status_header( 503 );
                return;
            }

            $mrkv_mono_order    = wc_get_order( $mrkv_mono_order_id );

            if ( ! $mrkv_mono_order ) {
                return;
            }

            # A reversal (refund in the monobank cabinet) of a paid order goes on to the checks below
            $mrkv_mono_is_reversal = isset($mrkv_mono_callback['status']) && 'reversed' === $mrkv_mono_callback['status'];
            $mrkv_mono_order_is_paid = $mrkv_mono_order->is_paid();

            # Monobank may send the card token (subscriptions) after the payment itself: a paid order without a token still takes it
            if ( $mrkv_mono_order_is_paid && ! $mrkv_mono_is_reversal && ( $mrkv_mono_order->get_meta('mrkv_mopay_accuiring_card_token') || empty($mrkv_mono_callback['walletData']['cardToken']) ) ) {
                return;
            }

            $webhook_invoice_id = isset($mrkv_mono_callback['invoiceId']) ? sanitize_text_field($mrkv_mono_callback['invoiceId']) : '';
            $saved_invoice_id   = $mrkv_mono_order->get_meta('mrkv_mopay_accuiring_invoice_id');

            if ( empty($saved_invoice_id) || $saved_invoice_id !== $webhook_invoice_id ) {
                MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Security Alert', array(
                    'Error'    => 'Mismatch invoiceId',
                    'Saved'    => $saved_invoice_id,
                    'Received' => $webhook_invoice_id
                ) );
                return;
            }

            $mrkv_mono_token    = $this->mrkv_mono_getToken();
            $mrkv_mono_payment  = new \MorkvaMonoGateway\Morkva_Mono_Payment($mrkv_mono_token);
            $mrkvmonoOrder = new Morkva_Mono_Order();
            $mrkvmonoOrder->mrkv_mono_setId($mrkv_mono_order_id);
            $mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);
            $remote_status_data = $mrkv_mono_payment->mrkv_mono_get_invoice_status($webhook_invoice_id);

            if ( ! $remote_status_data || empty($remote_status_data->status) ) {
                MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Verification Error', array( 'Error' => 'Failed to verify invoice status with Monobank API' ) );
                status_header( 503 );
                return;
            }

            if ( isset($remote_status_data->reference) && (string) $remote_status_data->reference !== (string) $mrkv_mono_callback['reference'] ) {
                MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Security Alert', array(
                    'Error'            => 'Invoice belongs to another order',
                    'WebhookReference' => $mrkv_mono_callback['reference'],
                    'APIReference'     => $remote_status_data->reference
                ) );
                return;
            }

            $real_status = $remote_status_data->status;

            if ( $real_status !== $mrkv_mono_callback['status'] ) {
                MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Security Alert', array(
                    'Error'         => 'Status mismatch between webhook and Monobank API',
                    'WebhookStatus' => $mrkv_mono_callback['status'],
                    'APIStatus'     => $real_status
                ) );
                return;
            }

            if ( $mrkv_mono_is_reversal && $mrkv_mono_order_is_paid ) {
                $this->mrkv_mono_reversed_callback( $mrkv_mono_order, $mrkv_mono_callback );
                return;
            }

            # A paid order only takes the card token, from the bank's own answer; the payment is not processed again
            if ( $mrkv_mono_order_is_paid ) {
                $wallet_data = isset( $remote_status_data->walletData ) ? (array) $remote_status_data->walletData : array();

                if ( 'success' === $real_status && ! empty( $wallet_data['cardToken'] ) && ( ! isset( $wallet_data['status'] ) || 'failed' !== $wallet_data['status'] ) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_card_token', $wallet_data['cardToken'] );
                    if ( ! empty( $wallet_data['walletId'] ) ) {
                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_wallet_id', $wallet_data['walletId'] );
                    }
                    $mrkv_mono_order->save();
                }
                return;
            }

            $mrkv_mono_response = new \MorkvaMonoGateway\Morkva_Mono_Response($mrkv_mono_callback);
            do_action('mrkv_mono_plata_callback', $mrkv_mono_order, $mrkv_mono_response, 'morkva-monopay');

            if ( isset($mrkv_mono_callback['status']) ) {
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_status', $mrkv_mono_callback['status']);
            }
            if ( isset($mrkv_mono_callback['reference']) ) {
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_reference', $mrkv_mono_callback['reference']);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_reference', $mrkv_mono_callback['reference'] );
            }
            if ( ! empty($webhook_invoice_id) ) {
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_invoice_id', $webhook_invoice_id);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_invoice_id', $webhook_invoice_id );
            }
            if ( isset($mrkv_mono_callback['failureReason']) ) {
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_failure_reason', $mrkv_mono_callback['failureReason']);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_failure_reason', $mrkv_mono_callback['failureReason'] );
            }

            if ( isset($mrkv_mono_callback['paymentInfo']) ) {
                $p_info = $mrkv_mono_callback['paymentInfo'];

                if ( isset($p_info['maskedPan']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_masked_pan', $p_info['maskedPan']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_masked_pan', $p_info['maskedPan'] );
                }
                if ( isset($p_info['approvalCode']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_approval_code', $p_info['approvalCode']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_approval_code', $p_info['approvalCode'] );
                }
                if ( isset($p_info['rrn']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_rrn', $p_info['rrn']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_rrn', $p_info['rrn'] );
                }

                if ( $this->get_option( 'national_cashback_merchant_id' ) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_tran_id', $this->get_option( 'national_cashback_merchant_id' ));
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_tran_id', $this->get_option( 'national_cashback_merchant_id' ) );
                } elseif ( isset($p_info['tranId']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_tran_id', $p_info['tranId']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_tran_id', $p_info['tranId'] );
                }

                if ( $this->get_option( 'national_cashback_terminal_id' ) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_terminal', $this->get_option( 'national_cashback_terminal_id' ));
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_terminal', $this->get_option( 'national_cashback_terminal_id' ) );
                } elseif ( isset($p_info['terminal']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_terminal', $p_info['terminal']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_terminal', $p_info['terminal'] );
                }

                if ( isset($p_info['paymentSystem']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_system', $p_info['paymentSystem']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_system', $p_info['paymentSystem'] );
                }
                if ( isset($p_info['paymentMethod']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_method', $p_info['paymentMethod']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_method', $p_info['paymentMethod'] );
                }
                if ( isset($p_info['fee']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_fee', $p_info['fee']);
                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_fee', $p_info['fee'] );
                }
            }

            # Card token for subscription renewals (saveCardData at checkout)
            if ( isset($mrkv_mono_callback['walletData']) && is_array($mrkv_mono_callback['walletData']) ) {
                if ( ! empty($mrkv_mono_callback['walletData']['cardToken']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_card_token', $mrkv_mono_callback['walletData']['cardToken']);
                }
                if ( ! empty($mrkv_mono_callback['walletData']['walletId']) ) {
                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_wallet_id', $mrkv_mono_callback['walletData']['walletId']);
                }
            }

            $mrkv_mono_order->save();

            $amount               = isset($mrkv_mono_callback['amount']) ? $mrkv_mono_callback['amount'] : 0;
            $invoice_final_amount = isset($mrkv_mono_callback['finalAmount']) ? $mrkv_mono_callback['finalAmount'] : $amount;

            if ( $mrkv_mono_response->mrkv_mono_isComplete() ) {
                global $woocommerce;

                if ( $invoice_final_amount != $amount ) {
                    $mrkv_mono_order->add_order_note(
                        sprintf( __( 'Hold finalization amount %1$s UAH', 'morkva-monobank-extended' ), sprintf( '%.2f', $invoice_final_amount / 100 ) )
                    );
                }

                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_amount', $invoice_final_amount);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_amount', $invoice_final_amount );
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_amount_refunded', 0);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_amount_refunded', 0 );
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_amount_final', $invoice_final_amount);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_amount_final', $invoice_final_amount );

                if ( ! empty($webhook_invoice_id) ) {
                    $mrkv_mono_order->set_transaction_id($webhook_invoice_id);
                }

                $mrkv_mono_order->save();

                if ( isset($woocommerce->cart) ) {
                    $woocommerce->cart->empty_cart();
                }

                $new_order_status = ($this->get_option( 'monopay_order_status' ) && $this->get_option( 'monopay_order_status' ) != '') ? $this->get_option( 'monopay_order_status' ) : 'processing';

                $force_status = function ( $status ) use ( $new_order_status ) {
                    return $new_order_status ?: $status;
                };

                if ( $new_order_status ) {
                    add_filter( 'woocommerce_payment_complete_order_status', $force_status );
                }

                $mrkv_mono_order->payment_complete($mrkv_mono_response->mrkv_mono_getInvoiceId());

                if ( $new_order_status ) {
                    remove_filter( 'woocommerce_payment_complete_order_status', $force_status );
                }
            }
            elseif ( $mrkv_mono_response->mrkv_mono_isHold() ) {
                $new_status_name = wc_get_order_status_name('on-hold');
                $note_status     = '[morkva plata] ' . __('Status changed to: ', 'morkva-monobank-extended') . $new_status_name;
                
                $mrkv_mono_order->update_status('on-hold', $note_status, true);
                $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_amount', $amount);
                update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_amount', $amount );

                $mrkv_mono_order->save();

                global $woocommerce;
                if ( isset($woocommerce->cart) ) {
                    $woocommerce->cart->empty_cart();
                }
            }
            # monobank "expired": a hold not finalized in time (9 days), or a card-saving invoice not paid in time.
            # The money is not taken: "Failed" with a note why (Ihor, 2026-12-23). Only an order still waiting for the money:
            # a cancelled or a paid one keeps its status.
            elseif ( isset($mrkv_mono_callback['status']) && 'expired' === $mrkv_mono_callback['status'] ) {
                if ( $mrkv_mono_order->has_status( array( 'pending', 'on-hold' ) ) ) {
                    $note_status = '[morkva plata] ' . __( 'monobank: the payment expired — the hold was not finalized in time or the invoice was not paid. The money was not charged.', 'morkva-monobank-extended' )
                        . ' ' . __('Status changed to: ', 'morkva-monobank-extended') . wc_get_order_status_name('failed');
                    $mrkv_mono_order->update_status('failed', $note_status, true);
                }
            }
        }
    }

    /**
     * Webhook of a renewal charged by the card token (?wc-api=morkva-monopay-subscribe).
     * The order changes only when the invoice is its own and the bank confirms the answer.
     */
    public function mrkv_mono_subscribe_callback_success()
    {
        if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            return;
        }

        $mrkv_mono_callback = json_decode( (string) self::get_raw_input(), true );

        if ( ! is_array($mrkv_mono_callback) || empty($mrkv_mono_callback['reference']) || empty($mrkv_mono_callback['invoiceId']) || empty($mrkv_mono_callback['status']) ) {
            return;
        }

        # Only a final answer changes the renewal
        if ( ! in_array( $mrkv_mono_callback['status'], array( 'success', 'failure', 'failed' ), true ) ) {
            return;
        }

        $mrkv_mono_order_id = (int) $mrkv_mono_callback['reference'];

        # One callback per order at a time. Not 200, so Monobank sends this one again
        if ( ! mrkv_mono_lock_order( $mrkv_mono_order_id ) ) {
            status_header( 503 );
            return;
        }

        $mrkv_mono_order = wc_get_order( $mrkv_mono_order_id );

        if ( ! $mrkv_mono_order || $mrkv_mono_order->is_paid() || 'processing' !== $mrkv_mono_order->get_meta('mrkv_mono_subscribe_status') ) {
            return;
        }

        $saved_invoice_id = (string) $mrkv_mono_order->get_meta('mrkv_mono_subscribe_invoice');

        if ( '' === $saved_invoice_id || $saved_invoice_id !== $mrkv_mono_callback['invoiceId'] ) {
            MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Security Alert', array(
                'Error' => 'Subscription webhook: mismatch invoiceId',
                'Order' => $mrkv_mono_order_id
            ) );
            return;
        }

        $mrkvmonoOrder = new Morkva_Mono_Order();
        $mrkvmonoOrder->mrkv_mono_setId($mrkv_mono_order_id);
        $mrkvmonoOrder->mrkv_mono_setCurrency($mrkv_mono_order->get_currency());
        $mrkv_mono_payment = new Morkva_Mono_Payment($this->mrkv_mono_getToken());
        $mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);
        $remote_status_data = $mrkv_mono_payment->mrkv_mono_get_invoice_status($saved_invoice_id);

        $is_success = 'success' === $mrkv_mono_callback['status'];

        # No answer from the bank, or it still processes a payment the webhook calls paid. Not 200, so Monobank sends this one again
        if ( empty($remote_status_data->status) || ( $is_success && in_array( $remote_status_data->status, array( 'created', 'processing' ), true ) ) ) {
            MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Verification Error', array( 'Error' => 'Subscription webhook: the bank has not confirmed the status', 'Order' => $mrkv_mono_order_id ) );
            status_header( 503 );
            return;
        }

        # A declined charge can be "expired" in the bank's answer, so for a decline it only must not be paid
        $is_confirmed = $is_success === ( 'success' === $remote_status_data->status )
            && ( ! isset($remote_status_data->reference) || (string) $remote_status_data->reference === (string) $mrkv_mono_order_id );

        if ( $is_success && $is_confirmed ) {
            $is_confirmed = isset($remote_status_data->amount, $remote_status_data->ccy)
                && (int) $remote_status_data->amount === (int) round( (float) $mrkv_mono_order->get_total() * 100 )
                && (int) $remote_status_data->ccy === $mrkvmonoOrder->mrkv_mono_getCurrency();
        }

        if ( ! $is_confirmed ) {
            MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank Security Alert', array(
                'Error'         => 'Subscription webhook does not match the invoice in the bank',
                'Order'         => $mrkv_mono_order_id,
                'WebhookStatus' => $mrkv_mono_callback['status'],
                'APIStatus'     => $remote_status_data->status
            ) );
            return;
        }

        $mrkv_mono_response = new \MorkvaMonoGateway\Morkva_Mono_Response($mrkv_mono_callback);
        do_action('mrkv_mono_plata_callback', $mrkv_mono_order, $mrkv_mono_response, 'subscription');

        if ( $is_success )
        {
            $mrkv_mono_order->update_meta_data( 'mrkv_mono_subscribe_status', 'success' );
            $mrkv_mono_order->save();
            $mrkv_mono_order->payment_complete();
        }
        else
        {
            if(isset($mrkv_mono_callback['failureReason']))
            {
                # Add message to order
                $mrkv_mono_order->add_order_note('failureReason: ' . wp_json_encode( $mrkv_mono_callback['failureReason'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ), $is_customer_note = 0, $added_by_user = false);
            }
            elseif(isset($mrkv_mono_callback['errText']))
            {
                # Add message to order
                $mrkv_mono_order->add_order_note('errText: ' . wp_json_encode( $mrkv_mono_callback['errText'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ), $is_customer_note = 0, $added_by_user = false);
            }
            $mrkv_mono_order->update_meta_data( 'mrkv_mono_subscribe_status', 'failed' );
            $new_status_name = wc_get_order_status_name('failed');
            $note_status = '[morkva plata] ' . __('Status changed to: ', 'morkva-monobank-extended') . $new_status_name;
            $mrkv_mono_order->update_status('failed', $note_status, true);
            $mrkv_mono_order->save();
        }
    }

    /**
     * Function status
     * @return string Status
     * */
    public function mrkv_mono_get_order_status_success() 
    {
        # Get status
        $new_order_status = ($this->get_option( 'monopay_order_status' ) && $this->get_option( 'monopay_order_status' ) != '') ? $this->get_option( 'monopay_order_status' ) : 'processing';
        # Return data
        return $new_order_status;

    }

    /**
     * Function can refund
     * @param object Order data
     * @return mixed Data
     * */
    public function mrkv_mono_can_refund_order( $order, $mrkv_mono_transaction_id ) 
    {
        # Get api key
        $mrkv_mono_has_api_creds = $this->mrkv_mono_getToken();
        # Return data
        return $order && $mrkv_mono_transaction_id && $mrkv_mono_has_api_creds;

    }

    /**
     * Function process refund
     * @var integer Order id
     * @var integer Order total
     * @var string Reason
     * @return Result 
     * */
    public function process_refund( $order_id, $amount = null, $reason = '' ) 
    {

        $mrkv_mono_order = wc_get_order( $order_id );
        $mrkv_mono_transaction_id = $mrkv_mono_order->get_transaction_id();

        $mono_subscribe_transaction_id = $mrkv_mono_order->get_meta('mrkv_mono_subscribe_invoice');

        if(!$mrkv_mono_transaction_id && $mono_subscribe_transaction_id){
            $mrkv_mono_transaction_id = $mono_subscribe_transaction_id;
        }

        if ( ! $this->mrkv_mono_can_refund_order( $mrkv_mono_order, $mrkv_mono_transaction_id ) ) {
            return new WP_Error( 'error', __( 'Refund failed.', 'morkva-monobank-extended' ) );
        }

        $mrkv_mono_token = $this->mrkv_mono_getToken();
        $mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);
        # Merchant reference of this refund: shown in the order note and in the monobank cabinet
        $mrkv_mono_refund_ref = $mrkv_mono_order->get_id() . '-' . time();
        $mrkv_mono_refund_order = array(
            "invoiceId" => $mrkv_mono_transaction_id,
            # Integer kopecks: 19.99 * 100 is 1998.9999... as a float
            "amount" => (int) round( (float) $amount * 100 ),
            "extRef" => $mrkv_mono_refund_ref
        );
        
        $mrkvmonoOrder = new Morkva_Mono_Order();
        $mrkvmonoOrder->mrkv_mono_setId($mrkv_mono_order->get_id());

        $mrkv_mono_payment->mrkv_mono_setRefundOrder($mrkv_mono_refund_order);
        $mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

        try {
            $mrkv_mono_result = $mrkv_mono_payment->mrkv_mono_cancel();
            if ( is_wp_error( $mrkv_mono_result ) ) {
                //$this->log( 'Refund Failed: ' . $result->get_error_message(), 'error' );
                return new WP_Error( 'error', $mrkv_mono_result->get_error_message() );
            }
            # invoice/cancel answers {"status": "processing|success|failure"} or {"errCode", "errText"}
            if ( isset( $mrkv_mono_result->status ) && in_array( $mrkv_mono_result->status, array( 'processing', 'success' ), true ) ) {
                // translators: %1$s: Refund amount, %2$s: Monobank transaction refund reference ID
                $mrkv_mono_order->add_order_note(
                    // translators: %1$s: Refund amount, %2$s: Monobank transaction refund reference ID
                    sprintf( __( 'Refunded %1$s - Refund ID: %2$s', 'morkva-monobank-extended' ), $amount, $mrkv_mono_refund_ref )
                );
                return true;
            }
            if ( ! empty( $mrkv_mono_result->errText ) ) {
                return new WP_Error( 'error', $mrkv_mono_result->errText );
            }
        } catch (\Exception $e) {
            return new WP_Error( 'error', $e->getMessage() );
        }
        return new WP_Error( 'error', __( 'Refund failed.', 'morkva-monobank-extended' ) );
    }

    /**
     * Return settigs mono token
     * @return string Token
     * */
    protected function mrkv_mono_getToken() 
    {
        # Check test mode
        if($this->get_option( 'enabled_test_mode' ) == 'yes' && $this->get_option( 'enabled_test_mode_admin' ) != 'yes')
        {
            # Return monopay token
            return $this->get_option( 'TEST_API_KEY' );
        }
        elseif($this->get_option( 'enabled_test_mode_admin' ) == 'yes' && ( current_user_can('editor') || current_user_can('administrator') ))
        {
            # Return monopay test token
            return $this->get_option( 'TEST_API_KEY' );
        }
        else
        {   
            # Return monopay test token
            return $this->mrkv_mono_token;
        }
    }

    /**
     * Add styles to settings
     * */
    public function mrkv_mono_style_settings(){
        # Add styles
        wp_enqueue_style( 'monopay-setting-style', MORKVAMONOGATEWAY_PATH . 'assets/css/monopay-setting-style.css', array(), MORKVAMONOGATEWAY_VERSION );
    }

    /**
     * Add scripts to settings
     * */
    public function mrkv_mono_scripts_settings(){
        wp_enqueue_script('monopay-setting-script', MORKVAMONOGATEWAY_PATH . 'assets/js/monopay-setting-script.js', array('jquery'), MORKVAMONOGATEWAY_VERSION, true);
        wp_localize_script('monopay-setting-script', 'MrkvMonoAdmin', array('logos' => self::logo_urls()));
    }

    /**
     * Return settigs mono token
     * @return string Token
     * */
    public function get_mrkv_mono_getToken() 
    {
        # Check test mode
        if($this->get_option( 'enabled_test_mode' ) == 'yes' && $this->get_option( 'enabled_test_mode_admin' ) != 'yes')
        {
            # Return monopay token
            return $this->get_option( 'TEST_API_KEY' );
        }
        elseif($this->get_option( 'enabled_test_mode_admin' ) == 'yes' && ( current_user_can('editor') || current_user_can('administrator') ))
        {
            # Return monopay test token
            return $this->get_option( 'TEST_API_KEY' );
        }
        else
        {   
            # Return monopay test token
            return $this->mrkv_mono_token;
        }
    }

    /**
     * Return hold status final
     * @return string hold status final
     * */
    public function get_mrkv_mono_hold_status_final()
    {
        if($this->get_option( 'hold_finale_status' ))
        {
            return $this->get_option( 'hold_finale_status' );
        }
        else
        {
            return '';
        }
    }

    /**
     * Return hold status cancel
     * @return string hold status cancel
     * */
    public function get_mrkv_mono_hold_cancel_status()
    {
        if($this->get_option( 'hold_cancel_status' ))
        {
            return $this->get_option( 'hold_cancel_status' );
        }
        else
        {
            return '';
        }
    }

    /**
     * Return hold enabled
     * @return string hold enabled
     * */
    public function get_mrkv_mono_hold_enabled()
    {
        if($this->get_option( 'use_holds' ) && $this->get_option( 'use_holds' ) == 'yes')
        {
            return true;
        }
        else
        {
            return false;
        }
    }

    /**
     * Subscription
     * @param object Order
     * */
    public function mrkv_mono_wps_subscription_payment($renewal_order, $wps_sfw_renewal_parent_order)
    {
        $parent_order = wc_get_order( $wps_sfw_renewal_parent_order );
        if ($parent_order && $parent_order->get_meta('mrkv_mopay_accuiring_card_token')) 
        {
            # Same basket as at checkout (items, shipping, fees), charge the renewal order total
            $mrkv_mono_basket_info = $this->mrkv_mono_get_basket_order( $renewal_order );

            # Set order data to send query
            $mrkvmonoOrder = new Morkva_Mono_Order();

            # Set data
            $mrkvmonoOrder->mrkv_mono_setCurrency($renewal_order->get_currency());
            $mrkvmonoOrder->mrkv_mono_setId($renewal_order->get_id());
            $mrkvmonoOrder->mrkv_mono_setReference($renewal_order->get_id());
            $mrkvmonoOrder->mrkv_mono_setAmount( round( $renewal_order->get_total() * 100 ) );
            $mrkvmonoOrder->mrkv_mono_setBasketOrder($mrkv_mono_basket_info);

            $email = $renewal_order->get_billing_email();

            if (is_email($email)) {
                $mrkvmonoOrder->mrkv_mono_setCustomerEmails([$email]);
            }

            $mrkv_mono_destination = $this->mrkv_mono_render_destination( $renewal_order );
            if ( $mrkv_mono_destination === '' ) {
                $mrkv_mono_destination = $renewal_order->get_billing_last_name() . ' ' .
                    $renewal_order->get_billing_first_name() . ' - ' .
                    $renewal_order->get_id();
            }
            $mrkvmonoOrder->mrkv_mono_setDestination( $mrkv_mono_destination );

            $mrkvmonoOrder->mrkv_mono_setRedirectUrl(home_url( '/checkout/order-received/' . $renewal_order->get_id() . '/?key=' . $renewal_order->get_order_key() ));
            $mrkvmonoOrder->mrkv_mono_setWebHookUrl(WC()->api_request_url('morkva-monopay-subscribe'));

            # Get user token
            $mrkv_mono_token = $this->mrkv_mono_getToken();

            # Create Payment object 
            $mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);

            $mrkvmonoOrder->mrkv_mono_setCardToken($parent_order->get_meta('mrkv_mopay_accuiring_card_token'));

            $mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

            # Create invoice
            $mrkv_mono_invoice = $mrkv_mono_payment->mrkv_mono_create_subscribe(MRKV_MONO_LOG::mrkv_mono_is_enabled());
            
            if(isset($mrkv_mono_invoice->status) && $mrkv_mono_invoice->status == 'success')
            {
                $renewal_order->update_meta_data( 'mrkv_mono_subscribe_invoice', $mrkv_mono_invoice->invoiceId );
                $renewal_order->update_meta_data( 'mrkv_mono_subscribe_status', 'success' );
                $renewal_order->save();
                return true;
            }
            elseif(isset($mrkv_mono_invoice->status) && $mrkv_mono_invoice->status == 'processing')
            {
                $renewal_order->update_meta_data( 'mrkv_mono_subscribe_invoice', $mrkv_mono_invoice->invoiceId );
                $renewal_order->update_meta_data( 'mrkv_mono_subscribe_status', 'processing' );
                $renewal_order->update_status('pending', __('Waiting for Mono callback', 'morkva-monobank-extended'));
                $renewal_order->save();
                return 'processing';

            }
            elseif(isset($mrkv_mono_invoice->failureReason))
            {
                # Add message to order
                $renewal_order->add_order_note('failureReason: ' . wp_json_encode( $mrkv_mono_invoice->failureReason, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ), $is_customer_note = 0, $added_by_user = false);
                return false;
            }
            elseif(isset($mrkv_mono_invoice->errText))
            {
                # Add message to order
                $renewal_order->add_order_note('errText: ' . wp_json_encode( $mrkv_mono_invoice->errText, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ), $is_customer_note = 0, $added_by_user = false);
                return false;
            }
        }
        
        return false;
    }

    /**
     * Hide payment method if "Test mode for administrator" is enabled and user is not an admin.
     * 
     * @param array $available_gateways
     * @return array
     */
    public function mrkv_filter_gateway_by_admin_test_mode($available_gateways)
    {
        if (is_admin() || !isset($available_gateways[$this->id])) {
            return $available_gateways;
        }

        $test_admin_only = $this->get_option('enabled_test_mode_admin');

        if ($test_admin_only === 'yes') {
            if (!current_user_can('manage_options') && !current_user_can('administrator')) {
                unset($available_gateways[$this->id]);
            }
        }

        return $available_gateways;
    }

    /**
    * Render payment destination template against an order.
    * Returns empty string if template is not set — caller decides fallback.
    *
    * @param WC_Order|WC_Subscription $order
    * @return string
    */
    private function mrkv_mono_render_destination( $order ): string {
        $template = (string) $this->get_option( 'payment_destination_template', '' );
        $template = trim( $template );

        if ( $template === '' ) {
            return '';
        }

        $replacements = array(
            '{order_id}'           => (string) $order->get_id(),
            '{billing_first_name}' => (string) $order->get_billing_first_name(),
            '{billing_last_name}'  => (string) $order->get_billing_last_name(),
        );

        return strtr( $template, $replacements );
    }

    /**
     * Verifies if shipping cost should be included in the Monobank payload.
     * Prevents logic errors when using WCUkrShipping with 'add_cost_to_order' => 'no'.
     *
     * @param \WC_Order $order
     * @return bool
     */
    private function should_include_shipping_to_monobank( $order ) 
    {
        $shipping_total = $order->get_shipping_total();
        if ( $shipping_total <= 0 ) {
            return false;
        }

        $shipping_methods = $order->get_shipping_methods();
        $shipping_method  = reset( $shipping_methods ); 
        
        if ( $shipping_method ) {
            $method_id   = $shipping_method->get_method_id(); 
            $instance_id = $shipping_method->get_instance_id();

            $wcus_methods = [
                'nova_poshta_shipping',
                'wcus_nova_poshta', 
                'wcus_ukrposhta', 
                'wcus_ukrposhta_address', 
                'wcus_rozetka_delivery', 
                'wcus_meest', 
                'wcus_meest_address', 
                'wcus_nova_post', 
                'wcus_nova_global_address'
            ];

            if ( in_array( $method_id, $wcus_methods, true ) ) {
                $shipping_options = get_option( 'woocommerce_' . $method_id . '_' . $instance_id . '_settings', [] );
                $add_cost_to_order = isset( $shipping_options['add_cost_to_order'] ) ? $shipping_options['add_cost_to_order'] : 'no';

                if ( 'no' === $add_cost_to_order ) {
                    return false;
                }
            }
        }

        return true;
    }
}
