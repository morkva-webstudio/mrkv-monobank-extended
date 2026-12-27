<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Monobank may send the same callback several times at once, to different PHP workers. Each of them saw an unpaid
 * order, so it was paid twice: two order emails, CRM calls, fiscal receipts. This makes them go one by one.
 *
 * Call it before the order is read: the next worker then reads the order as the previous one left it.
 * MySQL releases the lock itself when the request ends.
 *
 * @param int $order_id Order ID
 * @return bool False: after 10 seconds another request still works on this order
 */
function mrkv_mono_lock_order( $order_id )
{
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', 'mrkv_mono_order_' . get_current_blog_id() . '_' . (int) $order_id ) );

    # NULL: this database has no named locks, take the payment as before
    if ( null === $result || '1' === (string) $result ) {
        return true;
    }

    MRKV_MONO_LOG::mrkv_mono_debug( 'Monobank order lock', array( 'Order' => $order_id, 'Error' => 'Order is busy in another request' ) );

    return false;
}

/**
 * Release the order lock before the request ends: the renewal charge holds it only until Monobank's answer is saved,
 * a cron run may charge many renewals.
 *
 * @param int $order_id Order ID
 */
function mrkv_mono_unlock_order( $order_id )
{
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'mrkv_mono_order_' . get_current_blog_id() . '_' . (int) $order_id ) );
}
