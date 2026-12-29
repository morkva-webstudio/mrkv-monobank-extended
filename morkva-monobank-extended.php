<?php
/**
 * Plugin Name: morkva Payment Gateway for Plata by Mono
 * Description: Card payments via Plata by Mono (monobank) for WooCommerce: block checkout, holds, refunds, subscriptions.
 * Version: 1.7.0
 * Tested up to: 7.2
 * Requires at least: 5.2
 * Requires PHP: 7.4
 * WC tested up to: 11.3
 * Author: morkva
 * Author URI: https://morkva.co.ua
 * Text Domain: morkva-monobank-extended
 * Domain Path: /languages
 * License: GPLv2
 * Requires Plugins: woocommerce
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */

# This prevents a public user from directly accessing your .php files
if (! defined('ABSPATH')) 
{
    # Exit if accessed directly
    exit;
}

add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

# "Settings" on the Plugins screen (the plugin has no menu item of its own)
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'mrkv_mono_free_action_links');

/**
 * "Settings" link first in the plugin row on the Plugins screen
 *
 * @param array $links Plugin action links
 * @return array
 */
function mrkv_mono_free_action_links($links)
{
    $url = admin_url('admin.php?page=wc-settings&tab=checkout&section=morkva-monopay');
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'morkva-monobank-extended') . '</a>');
    return $links;
}

# Define constant of plugin direction and path
define('MORKVAMONOGATEWAY_DIR', plugin_dir_path(__FILE__));
define('MORKVAMONOGATEWAY_PATH', plugin_dir_url(__FILE__));
define('MORKVAMONOGATEWAY_VERSION', '1.7.0');

# Require centralized debug logging (WC logger only, never a file in the plugin dir)
require_once MORKVAMONOGATEWAY_DIR . 'includes/class-mrkv-mono-log.php';
require_once MORKVAMONOGATEWAY_DIR . 'includes/class-mrkv-mono-sidebar.php';
require_once MORKVAMONOGATEWAY_DIR . 'includes/class-mrkv-mono-order-box.php';

# Plata logo at the right of the order screen header (WooCommerce 9.9+)
add_action('woocommerce_admin_order_data_header_right', 'mrkv_mono_order_header_logo');

/**
 * Plata logo in the order header, for orders paid with Plata by mono
 *
 * @param WC_Order $order Order
 */
function mrkv_mono_order_header_logo($order)
{
    if (!MRKV_MONO_ORDER_BOX::applies($order))
    {
        return;
    }

    printf(
        '<img class="mrkv-mono-order-logo" src="%1$s" alt="Plata by mono" title="%2$s" style="display:block;height:28px;width:auto;margin-left:auto;" />',
        esc_url(MORKVAMONOGATEWAY_PATH . 'assets/images/plata_light_bg.png'),
        esc_attr($order->get_payment_method_title())
    );
}

# Callbacks of one order are handled one by one
require_once MORKVAMONOGATEWAY_DIR . 'includes/mrkv-mono-order-lock.php';

# Add payment method to site
add_action( 'plugins_loaded', 'mrkv_mono_init_mono_gateway_class', 11 );
add_action( 'init', 'mrkv_mono_true_load_plugin_textdomain' );
add_filter( 'woocommerce_payment_gateways', 'mrkv_mono_add_mono_gateway_class' );

/**
 * Load translate 
 * */
function mrkv_mono_true_load_plugin_textdomain() 
{
    # Get languages path
    $plugin_path = dirname( plugin_basename( __FILE__ ) ) . '/languages/';
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
    load_plugin_textdomain( 'morkva-monobank-extended', false, $plugin_path );
}

/**
 * Include gateway morkva monopay class
 * 
 * */
function mrkv_mono_init_mono_gateway_class() 
{
    if ( ! class_exists( 'WC_Payment_Gateway' ) )
    {
        return;
    }

    # Require monopay class
    require_once MORKVAMONOGATEWAY_DIR . 'includes/class-wc-morkva-mono-gateway.php';
}

/**
 * Add Morkva monopay Gateway to Woocommerce
 * @param array All exist methods
 * @return array All exist methods
 * 
 * */
function mrkv_mono_add_mono_gateway_class( $methods ) 
{
    # Include Morkva Monopay
    $methods[] = 'WC_Gateway_Morkva_Mono';

    # Return all methods
    return $methods;
}

/**
 * Load all classes monopay connection
 * 
 * */
function mrkv_mono_loadMonoLibrary() 
{
    require_once MORKVAMONOGATEWAY_DIR . 'includes/classes/Morkva_Mono_Payment.php';
    require_once MORKVAMONOGATEWAY_DIR . 'includes/classes/Morkva_Mono_Order.php';
    require_once MORKVAMONOGATEWAY_DIR . 'includes/classes/Morkva_Mono_Response.php';
}

# Add filter block supports
add_action( 'woocommerce_blocks_loaded', 'morkva_mono_gateway_block_support' );

/**
 * Check woo blocks support
 * */
function morkva_mono_gateway_block_support()
{
    if ( !class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) 
    {
        return;
    }

    # Including Mono gateway blocks
    require_once MORKVAMONOGATEWAY_DIR . 'includes/blocks/class-wc-gateway-mono-blocks.php';

    # Registering the PHP class we have just included
    add_action(
        'woocommerce_blocks_payment_method_type_registration',
        function( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) 
        {
            # Register an instance of WC_Gateway_Morkva_Mono_Blocks
            $payment_method_registry->register( new WC_Gateway_Morkva_Mono_Blocks );
        }
    );
}

/**
 * Hook include checkout
 * */
add_action( 'wp_loaded', 'mrkv_mono_include_checkout' );
/**
 * Function include checkout
 * */
function mrkv_mono_include_checkout()
{
    # Order metaboxes and AJAX handlers call wc_get_order() and friends
    if ( ! class_exists( 'WC_Payment_Gateway' ) )
    {
        return;
    }

    require_once MORKVAMONOGATEWAY_DIR . 'includes/class-morkva-mono-orders.php';

    # Create widget monopay orders
    new MorkvaMonopayOrders();
}

# Regular payments with Subscriptions For WooCommerce (WP Swings)
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
if ( in_array( 'subscriptions-for-woocommerce/subscriptions-for-woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) )
{
    require_once MORKVAMONOGATEWAY_DIR . 'includes/class-morkva-mono-subscribe.php';

    new MorkvaMonopaySubscribe();
}

# Include styles
add_action('admin_head', 'mrkv_mono_style_settings_checkout');
/**
 * Add styles to settings
 * */
function mrkv_mono_style_settings_checkout()
{
    $section = filter_input( INPUT_GET, 'section', FILTER_DEFAULT );
    $section = $section ? (string) $section : '';
    # Check if payment settings
    if( 'morkva-monopay' === $section ){

        # Add styles
        wp_enqueue_style( 'monopay-setting-checkout-style', MORKVAMONOGATEWAY_PATH . 'assets/css/monopay-setting-style.css', array(), MORKVAMONOGATEWAY_VERSION );
    }
}

# Add all styles and scripts for widget
add_action('wp_enqueue_scripts', 'mrkv_mono_register_styles_func');

function mrkv_mono_register_styles_func()
{
    if(class_exists( 'WooCommerce' ) && function_exists( 'is_checkout' ) && is_checkout() )
    {
        # Add styles
        wp_enqueue_style( 'monopay-checkout', MORKVAMONOGATEWAY_PATH . 'assets/css/monopay-checkout.css', array(), MORKVAMONOGATEWAY_VERSION );
    }
}