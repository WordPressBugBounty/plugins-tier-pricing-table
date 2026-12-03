<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use WC_Order;

/**
 * The links in quote e-mails. Each carries a token made from the order's secret key, so whoever has the e-mail can
 * open the quote, and nobody can guess the link of another quote.
 */
class QuoteLinks {

	const QUERY_QUOTE = 'tpt-quote';
	const QUERY_TOKEN = 'tpt-token';

	public static function getToken( WC_Order $order ): string {
		return substr( hash_hmac( 'sha256', 'tpt-quote|' . $order->get_id() . '|' . $order->get_order_key(), wp_salt( 'auth' ) ), 0, 32 );
	}

	public static function isValidToken( WC_Order $order, $token ): bool {
		return is_string( $token ) && '' !== $token && '' !== (string) $order->get_order_key() && hash_equals( self::getToken( $order ), $token );
	}

	/**
	 * The quote page: the quote with its lines and totals, and the buttons to accept, decline or print it.
	 */
	public static function getViewUrl( WC_Order $order ): string {
		return add_query_arg( array(
			self::QUERY_QUOTE => $order->get_id(),
			self::QUERY_TOKEN => self::getToken( $order ),
		), home_url( '/' ) );
	}

	/**
	 * WooCommerce's payment page for the quote. The token lets a guest pay without typing their e-mail address again.
	 */
	public static function getPayUrl( WC_Order $order ): string {
		return add_query_arg( self::QUERY_TOKEN, self::getToken( $order ), $order->get_checkout_payment_url() );
	}

	/**
	 * The token of the current request, if any.
	 */
	public static function getRequestToken(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link token, checked against the order
		return isset( $_GET[ self::QUERY_TOKEN ] ) && is_string( $_GET[ self::QUERY_TOKEN ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_TOKEN ] ) ) : '';
	}

	/**
	 * Whether the visitor may see the quote: the link's token, the customer's own account, or a store manager.
	 */
	public static function canView( WC_Order $order, string $token = '' ): bool {
		if ( self::isValidToken( $order, $token ) ) {
			return true;
		}

		if ( is_user_logged_in() ) {
			if ( $order->get_customer_id() && $order->get_customer_id() === get_current_user_id() ) {
				return true;
			}

			return current_user_can( 'manage_woocommerce' );
		}

		return false;
	}
}
