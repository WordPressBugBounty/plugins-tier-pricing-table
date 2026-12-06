<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Bogo;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use WC_Cart;
use WC_Order_Item_Product;
use WC_Product;

/**
 * The free lines offers (BOGO & gifts) put in the cart: each is a cart line of its own, marked with the offer's
 * rule id, priced at zero and locked. They never count towards tiered quantities, quantity limits, cart rules or
 * other offers.
 *
 * Once per totals pass, after the tiered prices and the cart rules, the free lines follow what the offers give:
 * missing ones are added, ones no offer gives any more are removed, the rest get the right quantity and a zero
 * price. Only this pass prices a free line, so a line no offer confirmed is never free. A free line the customer
 * removes declines that offer until the cart has no paid line any more (emptied, ordered, or cleared by hand).
 */
class GiftLines {

	/**
	 * The cart item data key that marks a free line; its value is the offer's rule id.
	 */
	const ITEM_KEY = 'tpt_bogo_rule';

	/**
	 * The offers the customer declined (removed their free line), kept in the WooCommerce session.
	 */
	const SESSION_KEY = 'tpt_bogo_declined';

	/**
	 * The order item meta that keeps the offer's rule id on a free line of an order.
	 */
	const ORDER_ITEM_META = '_tpt_bogo_rule';

	/**
	 * Set on the free line's product, so the plugin's price filters keep the zero price (as on a priced cart line).
	 */
	const PRICED_FLAG = 'tiered_pricing_cart_price_calculated';

	/**
	 * @var BogoResolver
	 */
	protected $resolver;

	/**
	 * A totals pass is changing the free lines.
	 *
	 * @var bool
	 */
	protected $busy = false;

	/**
	 * The offers work in this request (the pricing rules module is on).
	 *
	 * @var bool
	 */
	protected static $active = false;

	public function __construct( ?BogoResolver $resolver = null ) {
		$this->resolver = $resolver ? $resolver : new BogoResolver();

		self::$active = true;

		// after the tiered prices (99999) and the cart rules (100000): an amount offer counts what the customer pays
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'reconcile' ), 100001 );

		add_action( 'woocommerce_remove_cart_item', array( $this, 'rememberDecline' ), 10, 2 );
		add_action( 'woocommerce_cart_item_restored', array( $this, 'forgetDecline' ), 10, 2 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'forgetDeclines' ) );
		// WooCommerce runs no totals hooks for an empty cart: the last paid line removed by hand starts over here
		add_action( 'woocommerce_cart_item_removed', array( $this, 'forgetDeclinesWhenUnpaid' ), 10, 2 );

		// before WooCommerce checks the stock of the saved cart (priority 1): a free item sold out since goes quietly,
		// instead of a "not in stock" error for a line the customer never added
		add_action( 'woocommerce_check_cart_items', array( $this, 'fitToStock' ), 0 );
		// a paid item wins over a free one: an add to cart (classic or Store API) gets the stock the free lines hold
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'makeRoomFor' ), PHP_INT_MAX, 4 );

		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'lockQuantity' ), 100, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'lockStoreApiQuantity' ), 100, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( $this, 'fixStoreApiLimit' ), 100, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( $this, 'fixStoreApiLimit' ), 100, 3 );

		// after the tiered price display of the cart service (999)
		add_filter( 'woocommerce_cart_item_price', array( $this, 'renderPrice' ), 1000, 2 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'renderSubtotal' ), 1000, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'itemData' ), 20, 2 );

		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'saveOrderItemMeta' ), 10, 3 );
		// "Order again" marks free lines from GlobalTieredPricingAddon, which runs with the module off as well
	}

	/**
	 * Whether the offers work in this request.
	 */
	public static function isActive(): bool {
		return self::$active;
	}

	/**
	 * Whether a cart item (or the values an order line is created from) is a free line of an offer.
	 *
	 * @param  mixed  $item
	 */
	public static function isGift( $item ): bool {
		return is_array( $item ) && ! empty( $item[ self::ITEM_KEY ] );
	}

	/**
	 * The offer rule id of a free line.
	 */
	public static function ruleIdOf( array $item ): int {
		return (int) ( $item[ self::ITEM_KEY ] ?? 0 );
	}

	/**
	 * The product or variation id of a cart line.
	 */
	protected static function productIdOf( array $item ): int {
		return (int) ( ! empty( $item['variation_id'] ) ? $item['variation_id'] : ( $item['product_id'] ?? 0 ) );
	}

	/**
	 * Whether the cart holds a free line.
	 */
	public static function cartHasGifts( WC_Cart $cart ): bool {
		foreach ( $cart->cart_contents as $item ) {
			if ( self::isGift( $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the cart holds a line the customer pays for (not a free line).
	 */
	public static function hasPaidLines( WC_Cart $cart ): bool {
		foreach ( $cart->cart_contents as $item ) {
			if ( ! self::isGift( $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove every free line, with no hooks and no "undo": used when the offers do not work (the module is off).
	 */
	public static function removeAll( WC_Cart $cart ) {
		foreach ( $cart->cart_contents as $key => $item ) {
			if ( self::isGift( $item ) ) {
				unset( $cart->cart_contents[ $key ] );
			}
		}
	}

	/* --- the totals pass -------------------------------------------------------------------------- */

	/**
	 * Put the free lines in step with the offers.
	 *
	 * @param  mixed  $cart
	 */
	public function reconcile( $cart ) {
		// the same guard as the cart rules: no customer cart in wp-admin outside AJAX
		if ( $this->busy || ! $cart instanceof WC_Cart || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}

		// a cart without paid lines starts over: the offers the customer declined are offered again (a customer
		// who removes every line by hand never empties the cart through WooCommerce)
		if ( ! self::hasPaidLines( $cart ) ) {
			$this->forgetDeclines();
		}

		$rules = $this->resolver->getRules();

		// no offer and no free line: nothing to do, nothing read
		if ( ! $rules && ! self::cartHasGifts( $cart ) ) {
			return;
		}

		$this->busy = true;

		try {
			$this->sync( $cart, $rules ? $this->wanted( $cart ) : array() );
		} finally {
			$this->busy = false;
		}
	}

	/**
	 * What the offers give the cart, without the declined offers: rule id => product id => gift.
	 *
	 * @return array<int, array<int, array{rule: GlobalPricingRule, product_id: int, quantity: int, source_key: string}>>
	 */
	protected function wanted( WC_Cart $cart ): array {
		$declined = $this->getDeclined();
		$wanted   = array();

		foreach ( $this->resolver->resolve( $cart ) as $gift ) {
			$ruleId    = (int) $gift['rule']->getId();
			$productId = (int) $gift['product_id'];

			if ( in_array( $ruleId, $declined, true ) || $productId < 1 || (int) $gift['quantity'] < 1 ) {
				continue;
			}

			if ( isset( $wanted[ $ruleId ][ $productId ] ) ) {
				$wanted[ $ruleId ][ $productId ]['quantity'] += (int) $gift['quantity'];
			} else {
				$wanted[ $ruleId ][ $productId ] = $gift;
			}
		}

		return $wanted;
	}

	protected function sync( WC_Cart $cart, array $wanted ) {
		$existing = array();

		foreach ( $cart->cart_contents as $key => $item ) {
			if ( ! self::isGift( $item ) ) {
				continue;
			}

			$ruleId    = self::ruleIdOf( $item );
			$productId = self::productIdOf( $item );
			$product   = $item['data'] ?? null;

			// not given (any more), a second line for the same gift, or no product: the line goes
			if ( ! isset( $wanted[ $ruleId ][ $productId ] ) || isset( $existing[ $ruleId ][ $productId ] ) || ! $product instanceof WC_Product ) {
				unset( $cart->cart_contents[ $key ] );
				continue;
			}

			$quantity = $this->availableUnits( $product, (int) $wanted[ $ruleId ][ $productId ]['quantity'], $cart, (string) $key );

			if ( $quantity < 1 ) {
				unset( $cart->cart_contents[ $key ] );
				$existing[ $ruleId ][ $productId ] = false;
				continue;
			}

			$cart->cart_contents[ $key ]['quantity'] = $quantity;
			self::makeFree( $product );

			$existing[ $ruleId ][ $productId ] = (string) $key;
		}

		foreach ( $wanted as $ruleId => $gifts ) {
			foreach ( $gifts as $productId => $gift ) {
				if ( ! array_key_exists( $productId, $existing[ $ruleId ] ?? array() ) ) {
					$this->add( $cart, $gift );
				}
			}
		}
	}

	/**
	 * Zero price, kept by the plugin's price filters.
	 */
	protected static function makeFree( WC_Product $product ) {
		$product->set_price( 0 );
		$product->update_meta_data( self::PRICED_FLAG, 'yes' );
	}

	/**
	 * Whether a product can be given: a simple product or a variation the store sells.
	 */
	public static function canGive( $product ): bool {
		return $product instanceof WC_Product && $product->is_type( array( 'simple', 'variation' ) ) && $product->is_purchasable() && $product->is_in_stock();
	}

	/**
	 * How many of the wanted free items the stock allows, next to the other lines of the cart (managed stock
	 * without backorders only).
	 */
	protected function availableUnits( WC_Product $product, int $wanted, WC_Cart $cart, string $exceptKey ): int {
		if ( ! self::canGive( $product ) ) {
			return 0;
		}

		$stockId = $product->get_stock_managed_by_id();
		$inCart  = 0;

		foreach ( $cart->cart_contents as $key => $item ) {
			$other = $item['data'] ?? null;

			if ( (string) $key !== $exceptKey && $other instanceof WC_Product && $other->get_stock_managed_by_id() === $stockId ) {
				$inCart += (int) $item['quantity'];
			}
		}

		// one per order: none when the cart has it already
		if ( $product->is_sold_individually() ) {
			$wanted = $inCart > 0 ? 0 : min( 1, $wanted );
		}

		if ( $wanted < 1 || ! $product->managing_stock() || $product->backorders_allowed() ) {
			return max( 0, $wanted );
		}

		$stock = (int) $product->get_stock_quantity() - $inCart;

		if ( function_exists( 'wc_get_held_stock_quantity' ) ) {
			$stock -= (int) wc_get_held_stock_quantity( $product );
		}

		return max( 0, min( $wanted, $stock ) );
	}

	/**
	 * How many more items of a product an offer could still give: none when the product cannot be given, otherwise
	 * what its stock leaves after every line of the cart and the paid items the customer is about to add
	 * ($morePaid). PHP_INT_MAX when the stock is not counted (no managed stock, or backorders allowed).
	 */
	public static function unitsLeftToGive( WC_Product $product, WC_Cart $cart, int $morePaid = 0 ): int {
		if ( ! self::canGive( $product ) ) {
			return 0;
		}

		$stockId = $product->get_stock_managed_by_id();
		$inCart  = 0;

		foreach ( $cart->cart_contents as $item ) {
			$other = $item['data'] ?? null;

			if ( $other instanceof WC_Product && $other->get_stock_managed_by_id() === $stockId ) {
				$inCart += (int) $item['quantity'];
			}
		}

		if ( $product->is_sold_individually() ) {
			return $inCart + $morePaid > 0 ? 0 : 1;
		}

		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return PHP_INT_MAX;
		}

		$held = function_exists( 'wc_get_held_stock_quantity' ) ? (int) wc_get_held_stock_quantity( $product ) : 0;

		return max( 0, (int) $product->get_stock_quantity() - $held - $inCart - max( 0, $morePaid ) );
	}

	/**
	 * Why a product cannot be an offer's free item, for the rule editor; empty when it can be given.
	 */
	public static function giftProblem( int $productId ): string {
		$product = $productId > 0 ? wc_get_product( $productId ) : null;

		if ( ! $product instanceof WC_Product ) {
			/* translators: %d: product ID */
			return sprintf( __( 'product #%d no longer exists', 'tier-pricing-table' ), $productId );
		}

		$name   = wp_strip_all_tags( $product->get_name() );
		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : null;
		$status = $parent ? $parent->get_status() : $product->get_status();

		if ( 'trash' === $status || 'trash' === $product->get_status() ) {
			/* translators: %s: product name */
			return sprintf( __( '%s is in the trash', 'tier-pricing-table' ), $name );
		}

		if ( 'publish' !== $status || ( $parent && 'private' === $product->get_status() ) ) {
			/* translators: %s: product name */
			return sprintf( __( '%s is not published', 'tier-pricing-table' ), $name );
		}

		if ( ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			/* translators: %s: product name */
			return sprintf( __( '%s is not a simple product or a variation, the only kinds an offer can give', 'tier-pricing-table' ), $name );
		}

		if ( ! $product->is_purchasable() ) {
			/* translators: %s: product name */
			return sprintf( __( '%s has no price, so the store cannot sell it', 'tier-pricing-table' ), $name );
		}

		if ( ! $product->is_in_stock() ) {
			/* translators: %s: product name */
			return sprintf( __( '%s is out of stock', 'tier-pricing-table' ), $name );
		}

		return '';
	}

	/**
	 * The free lines within what the stock gives now, before WooCommerce checks the saved cart: a free item sold
	 * out (or no longer for sale) since the last totals pass is removed, a smaller stock shrinks it. No "undo" and
	 * no decline: the next totals pass gives what the offers and the stock allow.
	 */
	public function fitToStock() {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( $this->busy || ! $cart instanceof WC_Cart ) {
			return;
		}

		foreach ( $cart->cart_contents as $key => $item ) {
			if ( ! self::isGift( $item ) ) {
				continue;
			}

			$product  = $item['data'] ?? null;
			$quantity = $product instanceof WC_Product ? $this->availableUnits( $product, (int) $item['quantity'], $cart, (string) $key ) : 0;

			if ( $quantity < 1 ) {
				unset( $cart->cart_contents[ $key ] );
			} elseif ( $quantity < (int) $item['quantity'] ) {
				$cart->cart_contents[ $key ]['quantity'] = $quantity;
			}
		}
	}

	/**
	 * Before an add to cart is checked against the stock (WC_Cart::add_to_cart() and the Store API both filter the
	 * item data first): the free lines of the same stock give up what the paid items need. The next totals pass
	 * gives the free items the stock still allows. Free lines are never added this way, so their data passes.
	 *
	 * @param  mixed  $data
	 * @param  mixed  $productId
	 * @param  mixed  $variationId
	 * @param  mixed  $quantity
	 *
	 * @return mixed
	 */
	public function makeRoomFor( $data, $productId = 0, $variationId = 0, $quantity = 1 ) {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( $this->busy || self::isGift( $data ) || ! $cart instanceof WC_Cart || ! self::cartHasGifts( $cart ) ) {
			return $data;
		}

		$product = wc_get_product( (int) $variationId > 0 ? (int) $variationId : (int) $productId );

		if ( ! $product instanceof WC_Product || ! $product->managing_stock() || $product->backorders_allowed() ) {
			return $data;
		}

		$stockId = $product->get_stock_managed_by_id();
		$paid    = 0;
		$free    = array();

		foreach ( $cart->cart_contents as $key => $item ) {
			$other = $item['data'] ?? null;

			if ( ! $other instanceof WC_Product || $other->get_stock_managed_by_id() !== $stockId ) {
				continue;
			}

			if ( self::isGift( $item ) ) {
				$free[] = $key;
			} else {
				$paid += (int) $item['quantity'];
			}
		}

		if ( ! $free ) {
			return $data;
		}

		$held = function_exists( 'wc_get_held_stock_quantity' ) ? (int) wc_get_held_stock_quantity( $product ) : 0;
		$room = (int) $product->get_stock_quantity() - $held - $paid - max( 0, (int) $quantity );

		// the paid items would not fit even without the free ones: the add fails on its own, the free lines stay
		if ( $room < 0 ) {
			return $data;
		}

		foreach ( $free as $key ) {
			$units = (int) $cart->cart_contents[ $key ]['quantity'];

			if ( $units <= $room ) {
				$room -= $units;
			} elseif ( $room > 0 ) {
				$cart->cart_contents[ $key ]['quantity'] = $room;
				$room                                    = 0;
			} else {
				unset( $cart->cart_contents[ $key ] );
			}
		}

		return $data;
	}

	/**
	 * Add a free line straight into the cart, as "Order again" does: no add-to-cart hooks (another extension's
	 * fees or price changes have no business on a free item) and no totals run (this pass is one). The checks
	 * add_to_cart() makes (a product the store sells, stock, sold individually) are made before.
	 *
	 * @param  array{rule: GlobalPricingRule, product_id: int, quantity: int, source_key: string}  $gift
	 */
	protected function add( WC_Cart $cart, array $gift ) {
		$product  = wc_get_product( (int) $gift['product_id'] );
		$quantity = $product instanceof WC_Product ? $this->availableUnits( $product, (int) $gift['quantity'], $cart, '' ) : 0;

		if ( $quantity < 1 ) {
			return;
		}

		$parentId    = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
		$variationId = $product->get_parent_id() ? (int) $product->get_id() : 0;
		$attributes  = array();

		if ( $variationId ) {
			// more of the bought variation keeps the options chosen for it ("any size" variations included)
			$source     = (string) $gift['source_key'];
			$attributes = '' !== $source && isset( $cart->cart_contents[ $source ]['variation'] ) ? (array) $cart->cart_contents[ $source ]['variation'] : wc_get_product_variation_attributes( $variationId );
		}

		$itemData = array( self::ITEM_KEY => (int) $gift['rule']->getId() );
		$key      = $cart->generate_cart_id( $parentId, $variationId, $attributes, $itemData );

		self::makeFree( $product );

		$cart->cart_contents[ $key ] = array_merge( $itemData, array(
			'key'          => $key,
			'product_id'   => $parentId,
			'variation_id' => $variationId,
			'variation'    => $attributes,
			'quantity'     => $quantity,
			'data'         => $product,
			'data_hash'    => wc_get_cart_item_data_hash( $product ),
		) );

		$this->addedNotice( $product, $quantity );
	}

	/**
	 * "Free: 1 × Tote bag was added to your cart." on the classic pages; the Cart block shows the new line itself.
	 */
	protected function addedNotice( WC_Product $product, int $quantity ) {
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! function_exists( 'wc_add_notice' ) || ! apply_filters( 'tiered_pricing_table/bogo/added_notice', true, $product, $quantity ) ) {
			return;
		}

		/* translators: 1: quantity, 2: product name */
		$message = sprintf( __( 'Free: %1$s × %2$s was added to your cart.', 'tier-pricing-table' ), number_format_i18n( $quantity ), $product->get_name() );

		if ( ! wc_has_notice( $message, 'success' ) ) {
			wc_add_notice( $message, 'success' );
		}
	}

	/* --- declined offers -------------------------------------------------------------------------- */

	/**
	 * @return int[]
	 */
	protected function getDeclined(): array {
		$session = function_exists( 'WC' ) ? WC()->session : null;

		return $session ? array_map( 'intval', (array) $session->get( self::SESSION_KEY, array() ) ) : array();
	}

	protected function setDeclined( array $ruleIds ) {
		$session = function_exists( 'WC' ) ? WC()->session : null;

		if ( $session ) {
			$session->set( self::SESSION_KEY, array_values( array_unique( array_map( 'intval', $ruleIds ) ) ) );
		}
	}

	/**
	 * The customer removed a free line: the offer gives nothing more until the cart is emptied.
	 *
	 * @param  string  $key
	 * @param  mixed  $cart
	 */
	public function rememberDecline( $key, $cart ) {
		$item = $cart instanceof WC_Cart ? ( $cart->cart_contents[ $key ] ?? null ) : null;

		if ( self::isGift( $item ) ) {
			$this->setDeclined( array_merge( $this->getDeclined(), array( self::ruleIdOf( $item ) ) ) );
		}
	}

	/**
	 * "Undo" after removing a free line takes the offer back.
	 *
	 * @param  string  $key
	 * @param  mixed  $cart
	 */
	public function forgetDecline( $key, $cart ) {
		$item = $cart instanceof WC_Cart ? ( $cart->cart_contents[ $key ] ?? null ) : null;

		if ( self::isGift( $item ) ) {
			$this->setDeclined( array_diff( $this->getDeclined(), array( self::ruleIdOf( $item ) ) ) );
		}
	}

	/**
	 * @param  string  $key
	 * @param  mixed  $cart
	 */
	public function forgetDeclinesWhenUnpaid( $key, $cart ) {
		if ( $cart instanceof WC_Cart && ! self::hasPaidLines( $cart ) ) {
			$this->forgetDeclines();
		}
	}

	public function forgetDeclines() {
		if ( $this->getDeclined() ) {
			$this->setDeclined( array() );
		}
	}

	/* --- how a free line looks -------------------------------------------------------------------- */

	/**
	 * The quantity as text: a free line's quantity follows the offer.
	 *
	 * @param  string  $html
	 * @param  string  $key
	 * @param  array  $item
	 *
	 * @return string
	 */
	public function lockQuantity( $html, $key, $item = array() ) {
		if ( ! self::isGift( $item ) ) {
			return $html;
		}

		// no input: "Update cart" leaves a line without a posted quantity as it is
		return '<span class="tpt-bogo-gift-quantity">' . esc_html( number_format_i18n( (int) $item['quantity'] ) ) . '</span>';
	}

	/**
	 * @param  mixed  $editable
	 * @param  mixed  $product
	 * @param  mixed  $item
	 *
	 * @return mixed
	 */
	public function lockStoreApiQuantity( $editable, $product = null, $item = null ) {
		return self::isGift( $item ) ? false : $editable;
	}

	/**
	 * The Store API's minimum and maximum of a free line are its quantity.
	 *
	 * @param  mixed  $value
	 * @param  mixed  $product
	 * @param  mixed  $item
	 *
	 * @return mixed
	 */
	public function fixStoreApiLimit( $value, $product = null, $item = null ) {
		return self::isGift( $item ) ? (int) $item['quantity'] : $value;
	}

	/**
	 * The price the customer would pay, struck through, and "Free".
	 */
	protected function freeHtml( array $item, int $quantity ): string {
		$product = wc_get_product( self::productIdOf( $item ) );
		$cart    = function_exists( 'WC' ) ? WC()->cart : null;
		$free    = '<span class="tpt-bogo-gift-price">' . esc_html__( 'Free', 'tier-pricing-table' ) . '</span>';

		if ( ! $product instanceof WC_Product || ! $cart || '' === $product->get_price() ) {
			return $free;
		}

		$price = $cart->display_prices_including_tax()
			? wc_get_price_including_tax( $product, array( 'qty' => $quantity ) )
			: wc_get_price_excluding_tax( $product, array( 'qty' => $quantity ) );

		return (float) $price > 0 ? '<del>' . wc_price( $price ) . '</del> ' . $free : $free;
	}

	/**
	 * @param  string  $html
	 * @param  array  $item
	 *
	 * @return string
	 */
	public function renderPrice( $html, $item = array() ) {
		return self::isGift( $item ) ? $this->freeHtml( $item, 1 ) : $html;
	}

	/**
	 * @param  string  $html
	 * @param  array  $item
	 *
	 * @return string
	 */
	public function renderSubtotal( $html, $item = array() ) {
		return self::isGift( $item ) ? $this->freeHtml( $item, max( 1, (int) $item['quantity'] ) ) : $html;
	}

	/**
	 * The line's label: the offer's own, or what the offer is ("Buy 2, get 1 free"; for gift tiers, the tier that
	 * gives the line's product).
	 */
	public static function labelFor( int $ruleId, int $productId = 0 ): string {
		$rule = $ruleId > 0 && GlobalTieredPricingCPT::SLUG === get_post_type( $ruleId ) ? GlobalPricingRule::build( $ruleId ) : null;

		if ( ! $rule ) {
			return '';
		}

		return '' !== $rule->getBogoLabel() ? $rule->getBogoLabel() : BogoSummary::describeFor( $rule, $productId );
	}

	/**
	 * "Free gift: Buy 2, get 1 free" under the product name (cart, checkout, mini cart, Cart block).
	 *
	 * @param  array  $data
	 * @param  array  $item
	 *
	 * @return array
	 */
	public function itemData( $data, $item = array() ) {
		if ( ! self::isGift( $item ) ) {
			return $data;
		}

		$label = self::labelFor( self::ruleIdOf( $item ), self::productIdOf( $item ) );

		$data   = is_array( $data ) ? $data : array();
		$data[] = array(
			'key'   => __( 'Free gift', 'tier-pricing-table' ),
			'value' => '' !== $label ? $label : __( 'Yes', 'tier-pricing-table' ),
		);

		return $data;
	}

	/**
	 * The order keeps the offer on the free line: a "Free gift" line for the customer and the shop, the rule id
	 * hidden.
	 *
	 * @param  mixed  $item
	 * @param  string  $key
	 * @param  array  $values
	 */
	public function saveOrderItemMeta( $item, $key, $values ) {
		if ( ! $item instanceof WC_Order_Item_Product || ! self::isGift( $values ) ) {
			return;
		}

		$ruleId = self::ruleIdOf( $values );
		$label  = self::labelFor( $ruleId, self::productIdOf( $values ) );

		$item->add_meta_data( __( 'Free gift', 'tier-pricing-table' ), '' !== $label ? $label : __( 'Yes', 'tier-pricing-table' ), true );
		$item->add_meta_data( self::ORDER_ITEM_META, $ruleId, true );
	}

	/**
	 * "Order again" brings a free line back as a free line, which the next totals pass keeps only when an offer
	 * gives it again (never as a paid line). Hooked while the module is off as well: the module-off cleanup then
	 * removes the marked line on the next cart load.
	 *
	 * @param  array  $data
	 * @param  mixed  $item
	 *
	 * @return array
	 */
	public static function orderAgainItemData( $data, $item = null ) {
		if ( $item instanceof WC_Order_Item_Product && $item->get_meta( self::ORDER_ITEM_META ) ) {
			$data                   = is_array( $data ) ? $data : array();
			$data[ self::ITEM_KEY ] = (int) $item->get_meta( self::ORDER_ITEM_META );
		}

		return $data;
	}
}
