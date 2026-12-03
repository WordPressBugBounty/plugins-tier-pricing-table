<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use WC_Order;

/**
 * A quote is a WooCommerce order: lines, shipping, fees and tax are edited in the order editor, and the customer
 * pays on WooCommerce's payment page. This class reads and writes what makes an order a quote.
 */
class QuoteOrder {

	/**
	 * The order status of a quote that is being prepared or waits for the customer (stored as "wc-tpt-quote").
	 */
	const STATUS = 'tpt-quote';

	const META_REQUEST     = '_tpt_quote_request_id';
	const META_VALID_UNTIL = '_tpt_quote_valid_until';
	const META_MESSAGE     = '_tpt_quote_message';
	const META_SENT_AT     = '_tpt_quote_sent_at';
	const META_REMINDED_AT = '_tpt_quote_reminded_at';
	const META_PO_NUMBER   = '_tpt_po_number';

	/**
	 * The order of an id, or the order itself.
	 *
	 * @param  mixed  $order
	 */
	public static function get( $order ): ?WC_Order {
		if ( $order instanceof WC_Order ) {
			return $order;
		}

		$order = $order ? wc_get_order( $order ) : null;

		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * The quote request the order belongs to (0 for orders that are not quotes).
	 */
	public static function getRequestId( WC_Order $order ): int {
		return (int) $order->get_meta( self::META_REQUEST );
	}

	/**
	 * An order made from a quote request, or a quote the store started on the order screen.
	 */
	public static function isQuote( WC_Order $order ): bool {
		return self::getRequestId( $order ) > 0 || $order->has_status( self::STATUS );
	}

	/**
	 * A quote the customer can still accept: in the Quote status, sent, and not past its end date.
	 */
	public static function isOpen( WC_Order $order ): bool {
		return $order->has_status( self::STATUS ) && self::isSent( $order ) && ! self::isExpired( $order );
	}

	public static function isSent( WC_Order $order ): bool {
		return (int) $order->get_meta( self::META_SENT_AT ) > 0;
	}

	/**
	 * The last day the quote can be accepted (Y-m-d), or '' for a quote without an end date.
	 */
	public static function getValidUntil( WC_Order $order ): string {
		$date = (string) $order->get_meta( self::META_VALID_UNTIL );

		return self::isDate( $date ) ? $date : '';
	}

	/**
	 * Past the end of its last day, in the store's time zone. Worked out from the date every time: scheduled jobs
	 * can run late.
	 */
	public static function isExpired( WC_Order $order, ?int $now = null ): bool {
		$date = self::getValidUntil( $order );

		return '' !== $date && ( $now ?? time() ) >= self::getExpiryTimestamp( $date );
	}

	/**
	 * The moment a quote valid until this date expires: the start of the next day in the store's time zone.
	 */
	public static function getExpiryTimestamp( string $date ): int {
		try {
			$end = new \DateTimeImmutable( $date . ' 00:00:00', wp_timezone() );

			return $end->modify( '+1 day' )->getTimestamp();
		} catch ( \Exception $e ) {
			return 0;
		}
	}

	/**
	 * Today plus the days a new quote stays open, or '' when quotes have no end date by default.
	 */
	public static function getDefaultValidUntil( ?int $days = null ): string {
		$days = $days ?? QuoteSettings::getValidDays();

		if ( $days <= 0 ) {
			return '';
		}

		return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+' . $days . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Today in the store's time zone (Y-m-d).
	 */
	public static function getToday(): string {
		return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
	}

	public static function isDate( string $date ): bool {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		list( $year, $month, $day ) = array_map( 'intval', explode( '-', $date ) );

		return checkdate( $month, $day, $year );
	}

	/**
	 * The date as the store writes dates.
	 */
	public static function formatDate( string $date ): string {
		if ( ! self::isDate( $date ) ) {
			return '';
		}

		return wp_date( (string) get_option( 'date_format' ), self::getExpiryTimestamp( $date ) - DAY_IN_SECONDS / 2 );
	}

	public static function getMessage( WC_Order $order ): string {
		return (string) $order->get_meta( self::META_MESSAGE );
	}

	public static function getPoNumber( WC_Order $order ): string {
		return (string) $order->get_meta( self::META_PO_NUMBER );
	}
}
