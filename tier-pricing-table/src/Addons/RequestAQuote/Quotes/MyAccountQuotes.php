<?php namespace TierPricingTable\Addons\RequestAQuote\Quotes;

use TierPricingTable\Addons\RequestAQuote\CPT\QuoteRequestCPT;
use TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest;

/**
 * My Account → Quotes: the customer's quote requests with where each stands, the quote's total and the buttons to
 * view, accept and pay.
 */
class MyAccountQuotes {

	const ENDPOINT = 'quotes';

	/**
	 * Bumped when the endpoint changes, so WordPress's address rules are rebuilt once.
	 */
	const REWRITE_VERSION = '1';

	const PER_PAGE = 20;

	public function __construct() {
		if ( ! QuoteSettings::isMyAccountEnabled() ) {
			return;
		}

		add_filter( 'woocommerce_get_query_vars', function ( $vars ) {
			$vars[ self::ENDPOINT ] = self::ENDPOINT;

			return $vars;
		} );

		add_action( 'init', array( $this, 'maybeFlushRewriteRules' ), 99 );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'addMenuItem' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'getTitle' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render' ) );
	}

	public function getTitle(): string {
		return __( 'Quotes', 'tier-pricing-table' );
	}

	/**
	 * The new address (my-account/quotes) works only once WordPress rebuilds its address rules.
	 */
	public function maybeFlushRewriteRules() {
		if ( self::REWRITE_VERSION === get_option( 'tier_pricing_table_quotes_endpoint' ) ) {
			return;
		}

		update_option( 'tier_pricing_table_quotes_endpoint', self::REWRITE_VERSION, true );
		flush_rewrite_rules( false );
	}

	/**
	 * "Quotes" comes after "Orders", for customers who have sent a request.
	 *
	 * @param  mixed  $items
	 */
	public function addMenuItem( $items ) {
		$items = is_array( $items ) ? $items : array();

		if ( ! is_user_logged_in() || ! $this->hasQuotes( get_current_user_id() ) ) {
			return $items;
		}

		$result = array();

		foreach ( $items as $key => $label ) {
			$result[ $key ] = $label;

			if ( 'orders' === $key ) {
				$result[ self::ENDPOINT ] = $this->getTitle();
			}
		}

		if ( ! isset( $result[ self::ENDPOINT ] ) ) {
			$result = array_slice( $result, 0, 1, true ) + array( self::ENDPOINT => $this->getTitle() ) + array_slice( $result, 1, null, true );
		}

		return $result;
	}

	protected function hasQuotes( int $userId ): bool {
		return (bool) $this->query( $userId, 1, 1 )->found_posts;
	}

	/**
	 * @param  mixed  $page
	 */
	public function render( $page = 1 ) {
		$userId = get_current_user_id();
		$page   = max( 1, absint( $page ) );

		if ( ! $userId ) {
			return;
		}

		$query = $this->query( $userId, $page, self::PER_PAGE );
		$rows  = array();

		foreach ( $query->posts as $post ) {
			$rows[] = $this->getRow( new QuoteRequest( $post ) );
		}

		QuoteViews::include( 'frontend/quotes/my-account-quotes.php', array(
			'rows'        => $rows,
			'page'        => $page,
			'pages'       => (int) $query->max_num_pages,
			'pageUrl'     => function ( int $number ): string {
				return wc_get_endpoint_url( self::ENDPOINT, $number > 1 ? (string) $number : '' );
			},
		) );
	}

	protected function query( int $userId, int $page, int $perPage ): \WP_Query {
		return new \WP_Query( array(
			'post_type'      => QuoteRequestCPT::POST_TYPE,
			'post_status'    => array_keys( QuoteRequestCPT::getStatusLabels() ),
			'posts_per_page' => $perPage,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the customer's quotes are found by their own meta
			'meta_query'     => array(
				array(
					'key'   => '_user_id',
					'value' => $userId,
					'type'  => 'NUMERIC',
				),
			),
		) );
	}

	/**
	 * One request as the customer sees it.
	 *
	 * @return array{number: int, date: string, products: string, status: string, state: string, total: string, validUntil: string, viewUrl: string, payUrl: string, payLabel: string, orderUrl: string}
	 */
	protected function getRow( QuoteRequest $request ): array {
		$order = $request->getOrderId() ? QuoteOrder::get( $request->getOrderId() ) : null;
		$sent  = $order && QuoteOrder::isSent( $order );
		$state = $sent ? QuotePage::getState( $order ) : 'waiting';

		if ( ! $sent && in_array( $request->getStatus(), array( QuoteRequestCPT::STATUS_REJECTED, QuoteRequestCPT::STATUS_DECLINED, QuoteRequestCPT::STATUS_EXPIRED ), true ) ) {
			$state = 'withdrawn';
		}

		if ( ! $sent && QuoteRequestCPT::STATUS_ORDERED === $request->getStatus() ) {
			$state = 'ordered';
		}

		$labels = array(
			'waiting'   => __( 'Waiting for our quote', 'tier-pricing-table' ),
			'open'      => __( 'Ready to accept', 'tier-pricing-table' ),
			'accepted'  => __( 'Waiting for payment', 'tier-pricing-table' ),
			'ordered'   => __( 'Ordered', 'tier-pricing-table' ),
			'declined'  => __( 'Declined', 'tier-pricing-table' ),
			'expired'   => __( 'Expired', 'tier-pricing-table' ),
			'withdrawn' => __( 'Closed', 'tier-pricing-table' ),
			'draft'     => __( 'Waiting for our quote', 'tier-pricing-table' ),
		);

		$payUrl   = '';
		$payLabel = '';

		if ( $order && 'open' === $state ) {
			$payUrl   = QuoteLinks::getPayUrl( $order );
			$payLabel = __( 'Accept and pay', 'tier-pricing-table' );
		} elseif ( $order && 'accepted' === $state ) {
			$payUrl   = QuoteLinks::getPayUrl( $order );
			$payLabel = __( 'Pay', 'tier-pricing-table' );
		}

		return array(
			'number'     => $request->getId(),
			'date'       => (string) get_the_date( '', $request->getId() ),
			'products'   => $request->getSummaryName(),
			'status'     => $labels[ $state ] ?? '',
			'state'      => $state,
			'total'      => $sent ? $order->get_formatted_order_total() : '',
			'validUntil' => $sent && 'open' === $state ? QuoteOrder::getValidUntil( $order ) : '',
			'viewUrl'    => $sent ? QuoteLinks::getViewUrl( $order ) : '',
			'payUrl'     => $payUrl,
			'payLabel'   => $payLabel,
			'orderUrl'   => $order && 'ordered' === $state ? $order->get_view_order_url() : '',
		);
	}
}
