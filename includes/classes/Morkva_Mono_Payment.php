<?php
# Include namespaces
namespace MorkvaMonoGateway;

/**
 * Class Morkva_Mono_Payment file
 * */
class Morkva_Mono_Payment 
{
    /**
     * @var string Monopay token
     * */
    private $mrkv_mono_token;

    /**
     * @param object Order object
     * */
    protected $mrkv_mono_order;

    /**
     * @param string Order refund
     * */
    protected $mrkv_mono_refund_order = null;

    /**
     * @var string Api url
     * */
    const MRKV_MONO_API_URL = "https://api.monobank.ua/api/merchant";

    /**
     * Constructor for the gateway
     * */
    public function __construct($token) 
    {
        # Set data
        $this->mrkv_mono_token = $token;
    }

    /**
     * Send request to mono
     * @var string Endpoint url
     * @param array All request data
     * @var integer Invoice id
     * 
     * @return array Request response
     * */
    protected function mrkv_mono_apiRequest($endpoint, $post_fields, $invoice_id = null, $enabled_debug_log = false) 
    {
        # Create request url 
        $mrkv_mono_url = self::MRKV_MONO_API_URL . $endpoint;

        # Check endpoint
        if ($endpoint == "/invoice/status" && $invoice_id) 
        {
            # Change url
            $mrkv_mono_url .= "/$invoice_id";
        }

        # Create request header
        $mrkv_mono_headers = array(
            'Content-type'  => 'application/json',
            'X-Token' => $this->mrkv_mono_token,
            'X-Cms' => 'morkva'
        );

        $mrkv_mono_body = apply_filters('mrkv_mono_plata_body_args', $post_fields, $this->mrkv_mono_order->mrkv_mono_getId(), $endpoint, 'morkva-monopay');
        $mrkv_mono_headers = apply_filters('mrkv_mono_plata_header_args', $mrkv_mono_headers, $this->mrkv_mono_order->mrkv_mono_getId(), $endpoint, 'morkva-monopay');

        # Create request args
        $mrkv_mono_args = array(
            'headers' => $mrkv_mono_headers,
            'timeout' => 45,
        );

        if ($endpoint === "/invoice/status") {
            if (!empty($mrkv_mono_body) && is_array($mrkv_mono_body)) {
                $mrkv_mono_url = add_query_arg($mrkv_mono_body, $mrkv_mono_url);
            }
            
            $mrkv_mono_request = wp_safe_remote_get($mrkv_mono_url, $mrkv_mono_args);
        } else {
            $mrkv_mono_args['body'] = json_encode($mrkv_mono_body);
            $mrkv_mono_request = wp_safe_remote_post($mrkv_mono_url, $mrkv_mono_args);
        }

        if($enabled_debug_log)
        {
            \MRKV_MONO_LOG::mrkv_mono_debug('Monobank Request', array(
                'URL'    => $mrkv_mono_url,
                'Body'   => $mrkv_mono_body,
                'Answer' => $mrkv_mono_request,
            ));
        }

        # Check request status
        if ($mrkv_mono_request === false) 
        {
            # Show error
            throw new \Exception("Connection error");
        }

        # Transport failure (timeout, DNS, SSL): a WP_Error has no ['body']. Callers check is_wp_error() or treat it as
        # an empty answer; an exception here would be uncaught in the hold cancel calls.
        if ( is_wp_error( $mrkv_mono_request ) )
        {
            return $mrkv_mono_request;
        }

        # Return answer
        return json_decode($mrkv_mono_request['body']);
    }

    /**
     * Set order data
     * @param object Order data
     * */
    public function mrkv_mono_setOrder($order) 
    {
        # Set data
        $this->mrkv_mono_order = $order;
    }

    /**
     * Create request
     * @return array Request response
     * */
    public function mrkv_mono_create($enabled_debug_log = false) 
    {   
        # Create request body
        $mrkv_mono_body = array(
            'amount' => $this->mrkv_mono_order->mrkv_mono_getAmount(),
            'ccy' => $this->mrkv_mono_order->mrkv_mono_getCurrency(),
            'merchantPaymInfo' => array(
                'reference' => $this->mrkv_mono_order->mrkv_mono_getReference(),
                'destination' => $this->mrkv_mono_order->mrkv_mono_getDestination(),
                'customerEmails' => $this->mrkv_mono_order->mrkv_mono_getCustomerEmails(),
                'discounts' => $this->mrkv_mono_order->mrkv_mono_getDiscounts(),
                'basketOrder' => $this->mrkv_mono_order->mrkv_mono_getBasketOrder(),
            ),
            'redirectUrl' => $this->mrkv_mono_order->mrkv_mono_getRedirectUrl(),
            'webHookUrl' => $this->mrkv_mono_order->mrkv_mono_getWebHookUrl(),
            'paymentType' => $this->mrkv_mono_order->mrkv_mono_hold_payment()
        );

        # Send data to request
        $mrkv_mono_response = $this->mrkv_mono_apiRequest("/invoice/create", $mrkv_mono_body, null, $enabled_debug_log);

        # Return response
        return $mrkv_mono_response;
    }

    /**
     * Create request
     * @return array Request response
     * */
    public function mrkv_mono_create_subscribe($enabled_debug_log = false) 
    {   
        # Create request body
        $mrkv_mono_body = array(
            'cardToken' => $this->mrkv_mono_order->mrkv_mono_getCardToken(),
            'amount' => $this->mrkv_mono_order->mrkv_mono_getAmount(),
            'ccy' => $this->mrkv_mono_order->mrkv_mono_getCurrency(),
            'merchantPaymInfo' => array(
                'reference' => $this->mrkv_mono_order->mrkv_mono_getReference(),
                'destination' => $this->mrkv_mono_order->mrkv_mono_getDestination(),
                'customerEmails' => $this->mrkv_mono_order->mrkv_mono_getCustomerEmails(),
                'basketOrder' => $this->mrkv_mono_order->mrkv_mono_getBasketOrder(),
            ),
            'redirectUrl' => $this->mrkv_mono_order->mrkv_mono_getRedirectUrl(),
            'webHookUrl' => $this->mrkv_mono_order->mrkv_mono_getWebHookUrl(),
            'initiationKind' => "merchant"
        );

        # Send data to request
        $mrkv_mono_response = $this->mrkv_mono_apiRequest("/wallet/payment", $mrkv_mono_body, null, $enabled_debug_log);

        # Return response
        return $mrkv_mono_response;
    }

    /**
     * Get status
     * */
    public function mrkv_mono_getStatus() {}

    /**
     * Set Refund order
     * @var string Refund order
     * */
    public function mrkv_mono_setRefundOrder($refund_order) 
    {
        # Set data
        $this->mrkv_mono_refund_order = $refund_order;
    }

    /**
     * Send cancel request
     * @return array Request response
     * */
    public function mrkv_mono_cancel() 
    {   
        # Send request
        $mrkv_mono_response = $this->mrkv_mono_apiRequest("/invoice/cancel", $this->mrkv_mono_refund_order, null, class_exists( 'MRKV_MONO_LOG' ) && \MRKV_MONO_LOG::mrkv_mono_is_enabled());

        # Return response
        return $mrkv_mono_response;
    }

    public function mrkv_mono_finalize_hold($hold_data) {
        $mrkv_mono_response = $this->mrkv_mono_apiRequest("/invoice/finalize", $hold_data);
        return $mrkv_mono_response;
    }

    public function mrkv_mono_hold_cancel($cancel_data) {
        return $this->mrkv_mono_apiRequest("/invoice/cancel", $cancel_data);
    }

    public function mrkv_mono_get_invoice_status($invoice_id) 
    {
        if (empty($invoice_id)) {
            return false;
        }

        try {
            $response = $this->mrkv_mono_apiRequest('/invoice/status', array('invoiceId' => $invoice_id));
            return $response;
        } catch (\Exception $e) {
            return false;
        }
    }
}