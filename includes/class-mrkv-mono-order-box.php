<?php
/**
 * "Plata by mono" box on the order screen: the payment details monobank sent and the hold controls.
 * The plata logo is in the order header (mrkv_mono_order_header_logo()), the morkva mark in the box
 * title (assets/css/monopay-order.css).
 *
 * @package MorkvaMonobankExtended
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MRKV_MONO_ORDER_BOX' ) ) {

	/**
	 * One box for everything of the payment: details, "Check payment status", hold. The id is the one the
	 * box has had since the first versions, so a position the admin dragged it to is kept.
	 */
	class MRKV_MONO_ORDER_BOX {

		const BOX_ID = 'mrkv_monopay_order';

		/**
		 * Whether the box belongs on this order.
		 *
		 * @param WC_Order|false $order Order.
		 * @return bool
		 */
		public static function applies( $order ) {
			return $order instanceof WC_Order && 'morkva-monopay' === $order->get_payment_method();
		}

		/**
		 * Payment details monobank sent for the order (webhook or "Check payment status"): label => value,
		 * only the filled ones, in display order. The fee comes in kopecks.
		 *
		 * @param WC_Order $order Order.
		 * @return array<string,string>
		 */
		public static function values( $order ) {
			$statuses = array(
				'created'    => __( 'Created', 'morkva-monobank-extended' ),
				'processing' => __( 'Processing', 'morkva-monobank-extended' ),
				'hold'       => __( 'Hold', 'morkva-monobank-extended' ),
				'success'    => __( 'Success', 'morkva-monobank-extended' ),
				'failure'    => __( 'Failure', 'morkva-monobank-extended' ),
				'reversed'   => __( 'Reversed', 'morkva-monobank-extended' ),
				'expired'    => __( 'Expired', 'morkva-monobank-extended' ),
			);
			$methods  = array(
				'apple'  => 'Apple Pay',
				'google' => 'Google Pay',
			);

			$status = (string) $order->get_meta( 'mrkv_mopay_accuiring_status' );
			$method = (string) $order->get_meta( 'mrkv_mopay_accuiring_payment_method' );
			$fee    = (string) $order->get_meta( 'mrkv_mopay_accuiring_fee' );

			$rows = array(
				__( 'monobank status', 'morkva-monobank-extended' ) => isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status,
				__( 'Failure reason', 'morkva-monobank-extended' )  => (string) $order->get_meta( 'mrkv_mopay_accuiring_failure_reason' ),
				__( 'Card', 'morkva-monobank-extended' )            => (string) $order->get_meta( 'mrkv_mopay_accuiring_masked_pan' ),
				__( 'Payment system', 'morkva-monobank-extended' )  => (string) $order->get_meta( 'mrkv_mopay_accuiring_payment_system' ),
				__( 'Paid with', 'morkva-monobank-extended' )       => isset( $methods[ $method ] ) ? $methods[ $method ] : $method,
				__( 'Approval code', 'morkva-monobank-extended' )   => (string) $order->get_meta( 'mrkv_mopay_accuiring_approval_code' ),
				'RRN'                                                  => (string) $order->get_meta( 'mrkv_mopay_accuiring_rrn' ),
				__( 'Transaction ID', 'morkva-monobank-extended' )  => (string) $order->get_meta( 'mrkv_mopay_accuiring_tran_id' ),
				__( 'Terminal ID', 'morkva-monobank-extended' )     => (string) $order->get_meta( 'mrkv_mopay_accuiring_terminal' ),
				__( 'Fee', 'morkva-monobank-extended' )             => '' === $fee ? '' : number_format( (int) $fee / 100, 2, '.', '' ) . ' ' . $order->get_currency(),
				__( 'Invoice ID', 'morkva-monobank-extended' )      => (string) $order->get_meta( 'mrkv_mopay_accuiring_invoice_id' ),
				__( 'Reference', 'morkva-monobank-extended' )       => (string) $order->get_meta( 'mrkv_mopay_accuiring_reference' ),
			);

			return array_filter( $rows, 'strlen' );
		}

		/**
		 * Whether the order waits for the shop to finalize or cancel its hold.
		 *
		 * @param WC_Order $order Order.
		 * @return bool
		 */
		public static function is_held( $order ) {
			return 'hold' === $order->get_meta( 'mrkv_mopay_accuiring_use_holds' ) && $order->has_status( 'on-hold' );
		}

		/**
		 * Prints the box.
		 *
		 * @param WP_Post|WC_Order $object Order or its post.
		 */
		public static function render( $object ) {
			$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
			if ( ! $order ) {
				return;
			}

			do_action( 'mrkv_monobank_order_metabox_start', $order );

			$values = self::values( $order );

			if ( $values ) {
				echo '<table class="widefat striped mrkv-mono-box__details"><tbody>';
				foreach ( $values as $label => $value ) {
					echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
				}
				echo '</tbody></table>';
			} elseif ( ! self::is_held( $order ) ) {
				echo '<p>' . esc_html__( 'Payment details appear here once monobank confirms the payment.', 'morkva-monobank-extended' ) . '</p>';
			}

			if ( self::is_held( $order ) ) {
				self::hold_controls( $order );
			} else {
				self::status_button( $order );
			}

			do_action( 'mrkv_monobank_order_metabox_end', $order );
		}

		/**
		 * Moves this box right after "Order actions" among the "high" side boxes of the screen.
		 *
		 * @param string $screen_id Order edit screen id.
		 */
		public static function place_after_order_actions( $screen_id ) {
			global $wp_meta_boxes;

			$high = $wp_meta_boxes[ $screen_id ]['side']['high'] ?? null;
			if ( ! is_array( $high ) || ! isset( $high[ self::BOX_ID ], $high['woocommerce-order-actions'] ) ) {
				return;
			}

			$box = $high[ self::BOX_ID ];
			unset( $high[ self::BOX_ID ] );

			$sorted = array();
			foreach ( $high as $id => $other ) {
				$sorted[ $id ] = $other;
				if ( 'woocommerce-order-actions' === $id ) {
					$sorted[ self::BOX_ID ] = $box;
				}
			}

			$wp_meta_boxes[ $screen_id ]['side']['high'] = $sorted; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		/**
		 * A saved box order (the admin dragged boxes) that does not know this box yet gets it right under
		 * "Order actions". Nothing is written: once the admin moves the box, WordPress saves it and that
		 * order is kept as it is.
		 *
		 * @param mixed $order Saved order: context => comma-separated box ids, or false.
		 * @return mixed
		 */
		public static function place_in_saved_order( $order ) {
			if ( ! is_array( $order ) ) {
				return $order;
			}

			foreach ( $order as $ids ) {
				if ( in_array( self::BOX_ID, explode( ',', (string) $ids ), true ) ) {
					return $order;
				}
			}

			$side = isset( $order['side'] ) && '' !== $order['side'] ? explode( ',', (string) $order['side'] ) : array();
			$at   = array_search( 'woocommerce-order-actions', $side, true );

			# "Order actions" is not in the saved side order: it stays "high", and so does this box after it
			if ( false === $at ) {
				return $order;
			}

			array_splice( $side, $at + 1, 0, self::BOX_ID );
			$order['side'] = implode( ',', $side );

			return $order;
		}

		/**
		 * "Check payment status" for an unpaid order with a monobank invoice: action
		 * mrkv_mono_accuiring_status_check (MorkvaMonopayOrders), assets/js/monopay-order-box.js.
		 *
		 * @param WC_Order $order Order.
		 */
		public static function status_button( $order ) {
			if ( $order->is_paid() || '' === (string) $order->get_meta( 'mrkv_mopay_accuiring_invoice_id' ) ) {
				return;
			}

			printf(
				'<div class="mrkv-mono-status"><button type="button" class="button" data-mrkv-order="%1$s" data-mrkv-nonce="%2$s">%3$s</button><p class="mrkv-mono-status__result" aria-live="polite"></p></div>',
				esc_attr( (string) $order->get_id() ),
				esc_attr( wp_create_nonce( 'mrkv_mono_nonce' ) ),
				esc_html__( 'Check payment status', 'morkva-monobank-extended' )
			);
		}

		/**
		 * Finalize (the whole amount or less) or cancel the hold: actions mrkv_mono_final_payment_hold /
		 * mrkv_mono_cancel_payment_hold, assets/js/monopay-order-box.js.
		 *
		 * @param WC_Order $order Order.
		 */
		private static function hold_controls( $order ) {
			$amount = sprintf( '%.2f', intval( $order->get_meta( 'mrkv_mopay_accuiring_payment_amount' ) ) / 100 );
			?>
			<div class="mrkv-mono-hold" data-mrkv-order="<?php echo esc_attr( (string) $order->get_id() ); ?>" data-mrkv-nonce="<?php echo esc_attr( wp_create_nonce( 'mrkv_mono_nonce' ) ); ?>">
				<p><label for="mono_amount"><?php esc_html_e( 'Enter amount', 'morkva-monobank-extended' ); ?></label><br>
					<input type="text" id="mono_amount" name="finalization_amount" value="<?php echo esc_attr( $amount ); ?>" required></p>
				<p class="mrkv-mono-hold__buttons">
					<button type="button" class="button" data-mrkv-hold="cancel"><?php esc_html_e( 'Cancel hold', 'morkva-monobank-extended' ); ?></button>
					<button type="button" class="button button-primary" data-mrkv-hold="final"><?php esc_html_e( 'Finalize', 'morkva-monobank-extended' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'The payment is held for 9 days. After this period, the payment is automatically cancelled.', 'morkva-monobank-extended' ); ?></p>
			</div>
			<?php
		}
	}
}
