<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use TierPricingTable\Addons\RequestAQuote\CPT\QuoteRequestCPT;
use WC_Order;

/**
 * The quote page the e-mail links to: the quote as a document (lines, totals, end date, the store's message) with
 * buttons to accept and pay, decline or print it. It is a page of its own, outside the theme, so it looks the same
 * on every store and prints cleanly.
 */
class QuotePage {

	public function __construct() {
		add_action( 'template_redirect', array( $this, 'maybeRender' ), 5 );
	}

	public function maybeRender() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link with its own token
		if ( ! isset( $_GET[ QuoteLinks::QUERY_QUOTE ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = QuoteOrder::get( absint( $_GET[ QuoteLinks::QUERY_QUOTE ] ) );
		$token = QuoteLinks::getRequestToken();

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );

		if ( ! $order || ! QuoteOrder::getRequestId( $order ) || ! QuoteLinks::canView( $order, $token ) ) {
			status_header( 404 );
			$this->output( 'invalid', null, $token );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the link's secret token is the permission (no other site can know it)
		$action = isset( $_POST['tpt_quote_action'] ) ? sanitize_key( wp_unslash( $_POST['tpt_quote_action'] ) ) : '';

		if ( 'POST' === $method && 'decline' === $action ) {
			$this->handleDecline( $order, $token );
		}

		status_header( 200 );
		$this->output( self::getState( $order ), $order, $token );
	}

	/**
	 * Declining needs a click on the page (a POST): e-mail scanners that open every link never decline a quote.
	 */
	protected function handleDecline( WC_Order $order, string $token ) {
		// the token, not a login: a signed-in customer cannot be made to decline from another site, and a store
		// manager looking at the quote never declines it for the customer
		if ( ! QuoteLinks::isValidToken( $order, $token ) || self::isStoreView( $order ) ) {
			wp_safe_redirect( QuoteLinks::getViewUrl( $order ), 303 );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reason = isset( $_POST['tpt_quote_reason'] ) && is_string( $_POST['tpt_quote_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tpt_quote_reason'] ) ) : '';

		if ( in_array( self::getState( $order ), array( 'open', 'accepted' ), true ) ) {
			( new QuoteService() )->decline( $order, $reason );
		}

		wp_safe_redirect( QuoteLinks::getViewUrl( $order ), 303 );
		exit;
	}

	/**
	 * A store manager looking at a customer's quote (the Preview link): the customer's buttons are not theirs to use.
	 */
	public static function isStoreView( WC_Order $order ): bool {
		return is_user_logged_in() && current_user_can( 'manage_woocommerce' ) && $order->get_customer_id() !== get_current_user_id();
	}

	/**
	 * Where the quote stands, for the customer: open, accepted (not paid yet), ordered, declined, expired,
	 * withdrawn, or not sent yet (a store manager's preview).
	 */
	public static function getState( WC_Order $order ): string {
		$request = ( new QuoteService() )->getRequest( $order );
		$status  = $request ? $request->getStatus() : '';

		if ( $order->has_status( array( 'processing', 'completed', 'on-hold', 'refunded' ) ) ) {
			return 'ordered';
		}

		if ( $order->has_status( 'cancelled' ) ) {
			if ( QuoteRequestCPT::STATUS_DECLINED === $status ) {
				return 'declined';
			}

			return QuoteRequestCPT::STATUS_EXPIRED === $status ? 'expired' : 'withdrawn';
		}

		if ( ! QuoteOrder::isSent( $order ) ) {
			return 'draft';
		}

		if ( QuoteOrder::isExpired( $order ) && $order->has_status( array( QuoteOrder::STATUS, 'pending', 'failed' ) ) ) {
			return 'expired';
		}

		if ( $order->has_status( QuoteOrder::STATUS ) ) {
			return 'open';
		}

		if ( $order->has_status( array( 'pending', 'failed' ) ) ) {
			return 'accepted';
		}

		return 'withdrawn';
	}

	/**
	 * @param  string  $state
	 * @param  WC_Order|null  $order
	 * @param  string  $token
	 */
	protected function output( string $state, ?WC_Order $order, string $token ) {
		$request = $order ? ( new QuoteService() )->getRequest( $order ) : null;

		// the decline form posts back to the link with its token
		$formUrl = $order ? QuoteLinks::getViewUrl( $order ) : '';

		QuoteViews::include( 'frontend/quotes/quote-page.php', array(
			'state'      => $state,
			'order'      => $order,
			'requestId'  => $order ? QuoteOrder::getRequestId( $order ) : 0,
			'validUntil' => $order ? QuoteOrder::getValidUntil( $order ) : '',
			'message'    => $order ? QuoteOrder::getMessage( $order ) : '',
			'sentAt'     => $order ? (int) $order->get_meta( QuoteOrder::META_SENT_AT ) : 0,
			'reason'     => $request ? (string) $request->getMeta( '_decline_reason' ) : '',
			'payUrl'     => $order ? QuoteLinks::getPayUrl( $order ) : '',
			'formUrl'    => $formUrl,
			'store'      => $this->getStoreDetails(),
			'accent'     => $this->getAccentColor(),
			'storeView'  => $order && self::isStoreView( $order ),
		) );

		exit;
	}

	/**
	 * The store's name, logo, address and e-mail, as its WooCommerce e-mails show them.
	 *
	 * @return array{name: string, logo: string, address: string, email: string}
	 */
	protected function getStoreDetails(): array {
		$address = WC()->countries ? WC()->countries->get_formatted_address( array(
			'address_1' => WC()->countries->get_base_address(),
			'address_2' => WC()->countries->get_base_address_2(),
			'city'      => WC()->countries->get_base_city(),
			'state'     => WC()->countries->get_base_state(),
			'postcode'  => WC()->countries->get_base_postcode(),
			'country'   => WC()->countries->get_base_country(),
		) ) : '';

		return array(
			'name'    => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'logo'    => (string) get_option( 'woocommerce_email_header_image', '' ),
			'address' => (string) $address,
			'email'   => (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ),
		);
	}

	/**
	 * The colour of the store's e-mails, for the buttons; a dark default when it is too light to read white text on.
	 */
	protected function getAccentColor(): string {
		$color = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '' ) );

		if ( ! $color || strlen( $color ) !== 7 ) {
			return '#2c3338';
		}

		list( $r, $g, $b ) = sscanf( $color, '#%02x%02x%02x' );

		// relative luminance above 0.5: white text would not read
		return ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255 > 0.6 ? '#2c3338' : $color;
	}
}
