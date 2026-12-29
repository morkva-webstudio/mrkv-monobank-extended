<?php
if ( ! defined( 'ABSPATH' ) ) exit;
use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Utilities\OrderUtil;
# Include namespaces
use MorkvaMonoGateway\Morkva_Mono_Order;
use MorkvaMonoGateway\Morkva_Mono_Payment;

# Check if class exist
if (!class_exists('MorkvaMonopayOrders'))
{
	/**
	 * Class for add widget orders
	 */
	class MorkvaMonopayOrders
	{
		/**
		 * Set while the "Finalize" button of the box finalizes a hold: the status change that follows must not
		 * finalize it a second time (mrkv_monopay_finalize_hold / mrkv_mono_return_payment).
		 */
		private static $mrkv_mono_hold_finalizing = false;

		/**
		 * Constructor for add orders data
		 * */
		function __construct()
		{
			add_action('add_meta_boxes', array( $this, 'mrkv_monopay_add_meta_boxes' ), 10, 2);
			add_action('woocommerce_order_status_changed', array($this, 'mrkv_monopay_finalize_hold'), 10, 4);

			add_action( 'wp_ajax_mrkv_mono_accuiring_status_check', array( $this, 'mrkv_mono_accuiring_status_check_func' ) );

			add_action( 'wp_ajax_mrkv_mono_cancel_payment_hold', array( $this, 'mrkv_mono_cancel_payment_hold_func' ) );

			add_action( 'wp_ajax_mrkv_mono_final_payment_hold', array( $this, 'mrkv_mono_final_payment_hold_func' ) );

			add_action('mrkv_mono_plata_settings_sidebar', [$this, 'mrkv_mono_plata_settings_sidebar_func']);

			if ( ! wp_next_scheduled( 'mrkv_mono_delete_old_logs_event' ) ) {
				wp_schedule_event( time(), 'twicedaily', 'mrkv_mono_delete_old_logs_event' );
			}

			add_action( 'mrkv_mono_delete_old_logs_event', [$this, 'mrkv_mono_clean_logs'] );
		}

		public function mrkv_mono_clean_logs() {
			$log_dir = defined( 'WC_LOG_DIR' ) ? WC_LOG_DIR : WP_CONTENT_DIR . '/uploads/wc-logs/';
			$source  = MRKV_MONO_LOG::SOURCE;
			$files = glob( $log_dir . $source . '*.log' );

			if ( ! empty( $files ) && is_array( $files ) ) {
				# A customer may report a failed payment days later, so keep a week of history
				$expires_before = time() - ( MRKV_MONO_LOG::RETENTION_DAYS * DAY_IN_SECONDS );

				foreach ( $files as $file ) {
					if ( file_exists( $file ) ) {
						$file_modified_time = filemtime( $file );

						if ( $file_modified_time < $expires_before ) {
							@unlink( $file );
						}
					}
				}
			}
		}

		/**
		 * Right sidebar on the settings screen (review, Pro, other plugins).
		 */
		public function mrkv_mono_plata_settings_sidebar_func()
		{
			MRKV_MONO_SIDEBAR::render();
		}

		public function mrkv_monopay_finalize_hold($order_id, $old_status, $new_status, $order)
		{
			# Get payment method
            $payment_method = $order->get_payment_method();

            # Check monopay method
            if('morkva-monopay' == $payment_method && ! self::$mrkv_mono_hold_finalizing)
            {
            	$wc_gateways      = WC()->payment_gateways();
	    		$payment_gateways = $wc_gateways->get_available_payment_gateways();

	    		if ( !isset( $payment_gateways['morkva-monopay'] ) ) {
	    			return;
	    		}

	    		$mono_payment_gateway = $payment_gateways['morkva-monopay'];

	    		if($mono_payment_gateway && $mono_payment_gateway->get_mrkv_mono_hold_enabled())
	    		{
	    			$status_hold = $mono_payment_gateway->get_mrkv_mono_hold_status_final();
	    			$is_finalize_hold = false;

	    			if($status_hold)
	    			{
	    				if ($new_status == $status_hold) 
	    				{
					        $is_finalize_hold = true;
					    }
	    			}
	    			elseif($new_status == 'completed')
	    			{
	    				$is_finalize_hold = true;
	    			}

	    			if($is_finalize_hold)
	    			{
	    				$mrkv_mono_token = $mono_payment_gateway->get_mrkv_mono_getToken();

	    				$payment_amount = intval($order->get_meta('mrkv_mopay_accuiring_payment_amount'));
			        	$payment_amount = sprintf('%.2f', $payment_amount / 100);
	    				$finalization_amount = floatval($payment_amount);

	    				$mrkvmonoOrder = new Morkva_Mono_Order();
						$mrkvmonoOrder->mrkv_mono_setId($order->get_id());

						$mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);
						$mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

				        try {
				            $result = $mrkv_mono_payment->mrkv_mono_finalize_hold(array(
				                "invoiceId" => $order->get_meta('mrkv_mopay_accuiring_invoice_id'),
				                "amount" => (int)((float)$finalization_amount * 100 + 0.5),
				            ));

				            if (is_wp_error($result)) {
				                return new WP_Error('error', $result->get_error_message());
				            }
				            if (isset($result) && is_object($result) && isset($result->errText)) {
				                $order->add_order_note(__('Failed to finalize invoice: ', 'morkva-monobank-extended') . $result->errText);
				            }
				            else
				            {
				            	$order->add_order_note(__('Hold finalized', 'morkva-monobank-extended'));
								$status_force = function() use ($new_status) { return $new_status; };
    							add_filter('woocommerce_payment_complete_order_status', $status_force, 999);
				            	$order->payment_complete($order->get_meta('mrkv_mopay_accuiring_invoice_id'));
								remove_filter('woocommerce_payment_complete_order_status', $status_force, 999);
				            }
				        } catch (\Exception $e) {
				            $order->add_order_note(__('Hold cancellation error: ', 'morkva-monobank-extended') . $e->getMessage());
				            return;
				        }
	    			}

					$status_cancel_hold = $mono_payment_gateway->get_mrkv_mono_hold_cancel_status();
	    			$is_cancel_hold = false;

	    			if($status_cancel_hold)
	    			{
	    				if ($new_status == $status_cancel_hold) 
	    				{
					        $is_cancel_hold = true;
					    }
	    			}
	    			elseif($new_status == 'cancelled')
	    			{
	    				$is_cancel_hold = true;
	    			}
					
					if($is_cancel_hold)
	    			{
						$mrkv_mono_token = $mono_payment_gateway->get_mrkv_mono_getToken();

						$mrkvmonoOrder = new Morkva_Mono_Order();
						$mrkvmonoOrder->mrkv_mono_setId($order->get_id());

						$mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);
						$mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

						# After the finalization the same request is a refund, so ask Monobank whether the money is still on hold
						$mrkv_mono_invoice = $mrkv_mono_payment->mrkv_mono_get_invoice_status($order->get_meta('mrkv_mopay_accuiring_invoice_id'));

						if(isset($mrkv_mono_invoice->status) && $mrkv_mono_invoice->status == 'hold')
						{
							$mrkv_mono_payment->mrkv_mono_hold_cancel(array("invoiceId" => $order->get_meta('mrkv_mopay_accuiring_invoice_id'),
								"extRef" => (string)$order_id,));

							$order->add_order_note(__('Hold canceled', 'morkva-monobank-extended'));
						}
						elseif(!isset($mrkv_mono_invoice->status) && $order->get_meta('mrkv_mopay_accuiring_status') == 'hold')
						{
							$order->add_order_note(__('Hold cancellation error: ', 'morkva-monobank-extended') . ($mrkv_mono_invoice->errText ?? 'no invoice status from Monobank'));
						}
					}
	    		}
            }
		}

		public function mrkv_mono_cancel_payment_hold_func()
		{
			$order_id = isset($_POST['order_id']) ? sanitize_text_field( wp_unslash($_POST['order_id'])) : 0;

			if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field( wp_unslash($_POST['nonce'])), 'mrkv_mono_nonce')) {
		        wp_send_json_error(__('Invalid nonce.', 'morkva-monobank-extended'), 403);
		        wp_die();
		    }
			
			if (!current_user_can('edit_shop_orders')) {
				wp_send_json_error(__('You do not have permission to edit orders.', 'morkva-monobank-extended'), 403);
			}
			if(!$order_id)
			{
	            wp_send_json_error(__('Invalid order ID.', 'morkva-monobank-extended'), 400);
	            wp_die();
            }

	        $order = wc_get_order($order_id);
	        if ($order) 
	        {
	            $order_status = $order->get_status();
		        if ($order_status == 'on-hold') 
		        {
		        	# Get token by mono gateway
		    		$wc_gateways      = WC()->payment_gateways();
		    		$payment_gateways = $wc_gateways->payment_gateways();
		    		$mono_payment_gateway = $payment_gateways['morkva-monopay'];
		    		$mrkv_mono_token = $mono_payment_gateway->get_mrkv_mono_getToken();

					$mrkvmonoOrder = new Morkva_Mono_Order();
					$mrkvmonoOrder->mrkv_mono_setId($order->get_id());

					$mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);
					$mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

		    		$mrkv_mono_payment->mrkv_mono_hold_cancel(array("invoiceId" => $order->get_meta('mrkv_mopay_accuiring_invoice_id'),
                		"extRef" => (string)$order_id,));

		    		$order->add_order_note(__('Hold canceled', 'morkva-monobank-extended'));
		        }
	        }
		}

		public function mrkv_mono_final_payment_hold_func()
		{
			$order_id = isset($_POST['order_id']) ? sanitize_text_field( wp_unslash($_POST['order_id'])) : 0;

			if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field( wp_unslash($_POST['nonce'])), 'mrkv_mono_nonce')) {
		        wp_send_json_error(__('Invalid nonce.', 'morkva-monobank-extended'), 403);
		        wp_die();
		    }
			
			if (!current_user_can('edit_shop_orders')) {
				wp_send_json_error(__('You do not have permission to edit orders.', 'morkva-monobank-extended'), 403);
			}
			if(!$order_id)
			{
	            wp_send_json_error(__('Invalid order ID.', 'morkva-monobank-extended'), 400);
	            wp_die();
            }

	        $order = wc_get_order($order_id);
	        if ($order) 
	        {
	            $order_status = $order->get_status();
		        if ($order_status == 'on-hold') 
		        {
		        	# Get token by mono gateway
		    		$wc_gateways      = WC()->payment_gateways();
		    		$payment_gateways = $wc_gateways->payment_gateways();
		    		$mono_payment_gateway = $payment_gateways['morkva-monopay'] ?? null;

					if ( ! $mono_payment_gateway ) {
						return;
					}

		    		$mrkv_mono_token = $mono_payment_gateway->get_mrkv_mono_getToken();

		    		$mrkvmonoOrder = new Morkva_Mono_Order();
					$mrkvmonoOrder->mrkv_mono_setId($order->get_id());

					$mrkv_mono_payment = new Morkva_Mono_Payment($mrkv_mono_token);
					$mrkv_mono_payment->mrkv_mono_setOrder($mrkvmonoOrder);

		    		$finalization_amount = isset($_POST['finalization_amount']) ? floatval($_POST['finalization_amount']) : 0;
			        try {
			            $result = $mrkv_mono_payment->mrkv_mono_finalize_hold(array(
			                "invoiceId" => $order->get_meta('mrkv_mopay_accuiring_invoice_id'),
			                "amount" => (int)((float)$finalization_amount * 100 + 0.5),
			            ));

			            if (is_wp_error($result)) {
			                return new WP_Error('error', $result->get_error_message());
			            }
			            if (isset($result) && is_object($result) && isset($result->errText)) {
			                $order->add_order_note(__('Failed to finalize invoice: ', 'morkva-monobank-extended') . $result->errText);
			            }
			            else
			            {
			            	$order->add_order_note(__('Hold finalized', 'morkva-monobank-extended'));
			            	# The money is taken: the payment status and the charged amount (kopecks), as the "success" webhook
			            	# would write them; that webhook is dropped as the order is paid by now.
			            	$mrkv_mono_final_kopecks = (int)((float)$finalization_amount * 100 + 0.5);
			            	$order->update_meta_data('mrkv_mopay_accuiring_status', 'success');
			            	$order->update_meta_data('mrkv_mopay_accuiring_payment_amount', $mrkv_mono_final_kopecks);
			            	$order->update_meta_data('mrkv_mopay_accuiring_payment_amount_final', $mrkv_mono_final_kopecks);
			            	# The status of the "Hold finalization status" setting, as when the hold is finalized by a status change
			            	$mrkv_mono_final_status = $mono_payment_gateway->get_mrkv_mono_hold_status_final() ?: 'completed';
			            	$mrkv_mono_force_status = function() use ($mrkv_mono_final_status) { return $mrkv_mono_final_status; };
			            	add_filter('woocommerce_payment_complete_order_status', $mrkv_mono_force_status, 999);
			            	self::$mrkv_mono_hold_finalizing = true;
			            	try {
			            		$order->payment_complete($order->get_meta('mrkv_mopay_accuiring_invoice_id'));
			            	} finally {
			            		self::$mrkv_mono_hold_finalizing = false;
			            		remove_filter('woocommerce_payment_complete_order_status', $mrkv_mono_force_status, 999);
			            	}
			            }
			        } catch (\Exception $e) {
			            $order->add_order_note(__('Hold cancellation error: ', 'morkva-monobank-extended') . $e->getMessage());
			            return;
			        }
		        }
	        }
		}

		/**
		 * Check mono accuiring status
		 * */
		public function mrkv_mono_accuiring_status_check_func()
		{
			if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field( wp_unslash($_POST['nonce'])), 'mrkv_mono_nonce')) {
		        wp_send_json_error(__('Invalid nonce.', 'morkva-monobank-extended'), 403);
		        wp_die();
		    }
			
			if (!current_user_can('edit_shop_orders')) {
				wp_send_json_error(__('You do not have permission to edit orders.', 'morkva-monobank-extended'), 403);
			}

			if(isset($_POST['order_id']))
			{
				# Get token by mono gateway
	    		$wc_gateways      = WC()->payment_gateways();
	    		$payment_gateways = $wc_gateways->payment_gateways();
	    		$mono_payment_gateway = $payment_gateways['morkva-monopay'] ?? null;

				if ( ! $mono_payment_gateway ) {
					return;
				}
				
	    		$mrkv_mono_token = $mono_payment_gateway->get_mrkv_mono_getToken();

				# Create request header
		        $mrkv_mono_headers = array(
		            'Content-type'  => 'application/json',
		            'X-Token' => $mrkv_mono_token,
		            'X-Cms' => 'morkva'
		        );

				# Create request args
		        $mrkv_mono_args = array(
		            'method'      => 'GET',
		            'headers'     => $mrkv_mono_headers,
		            'user-agent'  => 'WooCommerce/' . WC()->version,
		        );

		        $mrkv_mono_order_id = sanitize_text_field( wp_unslash($_POST['order_id']) );

		        $mrkv_mono_order = wc_get_order($mrkv_mono_order_id);

		        $invoice_number = $mrkv_mono_order->get_meta('mrkv_mopay_accuiring_invoice_id');

		        $response = wp_remote_get('https://api.monobank.ua/api/merchant/invoice/status?invoiceId=' . $invoice_number, $mrkv_mono_args);


		        if( 200 === wp_remote_retrieve_response_code( $response ) ) 
		        {
					$response = json_decode( wp_remote_retrieve_body( $response ), true );

					if(isset($response['status']))
					{
		                $mrkv_mono_callback = $response;

		                if(isset($mrkv_mono_callback['status']))
		                {
		                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_status',  $mrkv_mono_callback['status']);
		                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_status',  $mrkv_mono_callback['status'] );
		                }
		                if(isset($mrkv_mono_callback['reference']))
		                {
		                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_reference',  $mrkv_mono_callback['reference']);
		                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_reference',  $mrkv_mono_callback['reference'] );
		                }
		                if(isset($mrkv_mono_callback['invoiceId']))
		                {
		                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_invoice_id',  $mrkv_mono_callback['invoiceId']);
		                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_invoice_id',  $mrkv_mono_callback['invoiceId'] );
		                }
		                if(isset($mrkv_mono_callback['failureReason']))
		                {
		                    $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_failure_reason',  $mrkv_mono_callback['failureReason']);
		                    update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_failure_reason',  $mrkv_mono_callback['failureReason'] );
		                }
		                if(isset($mrkv_mono_callback['paymentInfo']))
		                {
		                    if(isset($mrkv_mono_callback['paymentInfo']['maskedPan']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_masked_pan',  $mrkv_mono_callback['paymentInfo']['maskedPan']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_masked_pan',  $mrkv_mono_callback['paymentInfo']['maskedPan'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['approvalCode']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_approval_code',  $mrkv_mono_callback['paymentInfo']['approvalCode']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_approval_code',  $mrkv_mono_callback['paymentInfo']['approvalCode'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['rrn']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_rrn',  $mrkv_mono_callback['paymentInfo']['rrn']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_rrn',  $mrkv_mono_callback['paymentInfo']['rrn'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['tranId']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_tran_id',  $mrkv_mono_callback['paymentInfo']['tranId']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_tran_id',  $mrkv_mono_callback['paymentInfo']['tranId'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['terminal']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_terminal',  $mrkv_mono_callback['paymentInfo']['terminal']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_terminal',  $mrkv_mono_callback['paymentInfo']['terminal'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['paymentSystem']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_system',  $mrkv_mono_callback['paymentInfo']['paymentSystem']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_system',  $mrkv_mono_callback['paymentInfo']['paymentSystem'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['paymentMethod']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_payment_method',  $mrkv_mono_callback['paymentInfo']['paymentMethod']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_payment_method',  $mrkv_mono_callback['paymentInfo']['paymentMethod'] );
		                    }
		                    if(isset($mrkv_mono_callback['paymentInfo']['fee']))
		                    {
		                        $mrkv_mono_order->update_meta_data( 'mrkv_mopay_accuiring_fee',  $mrkv_mono_callback['paymentInfo']['fee']);
		                        update_post_meta( $mrkv_mono_order_id, 'mrkv_mopay_accuiring_fee',  $mrkv_mono_callback['paymentInfo']['fee'] );
		                    }
		                }

		                if($response['status'] == 'success')
		                {
		                	$new_status_name = wc_get_order_status_name($mono_payment_gateway->mrkv_mono_get_order_status_success());
                    		$note_status = '[morkva plata] ' . __('Status changed to: ', 'morkva-monobank-extended') . $new_status_name;
		                	# Update order status
                			$mrkv_mono_order->update_status($mono_payment_gateway->mrkv_mono_get_order_status_success(), $note_status, true);
		                }

		                $mrkv_mono_order->save();
					}
				}
			}

			wp_die();
		}

		/**
		 * "Plata by mono" box on the order screen (HPOS and posts), for orders paid with Plata by mono
		 *
		 * @param string $post_type Screen id
		 * @param WP_Post|WC_Order $post Order or its post
		 */
		public function mrkv_monopay_add_meta_boxes($post_type, $post)
		{
			if ( ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order_screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
			if ( $post_type !== $order_screen && 'shop_order' !== $post_type ) {
				return;
			}

			$order = $post instanceof \WC_Order ? $post : ( $post instanceof \WP_Post ? wc_get_order( $post->ID ) : false );
			if ( ! MRKV_MONO_ORDER_BOX::applies( $order ) ) {
				return;
			}

			# Second in the side column, under WooCommerce's "Order actions". WooCommerce registers its own
			# "high" side boxes (actions, attribution, customer history) before this hook, so the box is
			# moved right after "Order actions"; an admin who has dragged boxes has a saved order without
			# this box, and WordPress would put it above (high) or below (default) all of it — placed there
			# on the fly as well. The hold controls are in this box too (no separate "Hold payment" box).
			add_meta_box( MRKV_MONO_ORDER_BOX::BOX_ID, 'Plata by mono', array( 'MRKV_MONO_ORDER_BOX', 'render' ), $post_type, 'side', 'high' );
			add_filter( 'get_user_option_meta-box-order_' . $post_type, array( 'MRKV_MONO_ORDER_BOX', 'place_in_saved_order' ) );
			MRKV_MONO_ORDER_BOX::place_after_order_actions( $post_type );

			# Meta boxes are added before the admin header prints the styles, so this still lands in <head>
			wp_enqueue_style( 'mrkv-mono-order', MORKVAMONOGATEWAY_PATH . 'assets/css/monopay-order.css', array(), MORKVAMONOGATEWAY_VERSION );
			wp_enqueue_script( 'mrkv-mono-order', MORKVAMONOGATEWAY_PATH . 'assets/js/monopay-order-box.js', array(), MORKVAMONOGATEWAY_VERSION, true );
			wp_localize_script(
				'mrkv-mono-order',
				'MrkvMonoOrder',
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'checking' => __( 'Checking…', 'morkva-monobank-extended' ),
				)
			);
		}
	}
}