<?php namespace TierPricingTable\Addons\NonLoggedInUsers;

use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Settings\Settings;
use WC_Product;

/**
 * Class NonLoggedInUsersService
 *
 * Handle non-logged-in users prices and purchase ability, for every product or for the chosen products and
 * categories (GuestScope). With "Show prices only for", logged-in customers without one of the chosen roles go
 * without the hidden prices too, with their own message, and cannot buy those products.
 *
 * @package TierPricingTable\Addons\NonLoggedInUsers
 */
class NonLoggedInUsersService {

	use ServiceContainerTrait;

	/**
	 * Store API requests that work out the price filter range with the hidden products left out.
	 *
	 * @var bool
	 */
	protected $excluding = false;

	/**
	 * NonLoggedInUsersService constructor.
	 */
	public function __construct() {

		// a logged-in customer who gets every price (no roles chosen, one of them, or a shop manager)
		if ( is_user_logged_in() && ! GuestScope::isHiddenVisitor() ) {
			return;
		}

		if ( $this->isHidePrices() ) {

			add_filter( 'woocommerce_get_price_html', function ( $html, $product = null ) {
				if ( ! $this->hidesPriceOf( $product ) ) {
					return $html;
				}

				return '<div class="tpt-hidden-price price"><span>' . $this->getPriceMessage() . '</span></div>';
			}, 9999, 2 );

			add_filter( 'tiered_pricing_table/should_render_pricing_table', function ( $render, $productId = 0, $variationId = 0 ) {
				return $this->hidesPriceOf( (int) ( $productId ? $productId : $variationId ) ) ? false : $render;
			}, 10, 3 );

			// the prices are kept out of the page source and the Store API too, not only out of the visible price
			add_filter( 'woocommerce_structured_data_product', array( $this, 'removeOffers' ), 99, 2 );
			add_filter( 'woocommerce_available_variation', array( $this, 'hideVariationPrices' ), 99, 3 );
			add_filter( 'rest_request_after_callbacks', array( $this, 'hideStoreApiPrices' ), 99, 3 );
			// the Store API data block themes print into the page (WooCommerce's hydration skips the REST hooks)
			add_filter( 'woocommerce_hydration_request_after_callbacks', array( $this, 'hideStoreApiPrices' ), 99, 3 );

			// a logged-in customer without a chosen role cannot buy what they do not get the price of (a guest keeps
			// "Require login to purchase")
			add_filter( 'woocommerce_is_purchasable', array( $this, 'blockPurchase' ), 99, 2 );
			add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'blockPurchase' ), 99, 2 );
			// WooCommerce prints a variable product's options and button even when it cannot be bought
			add_action( 'woocommerce_variable_add_to_cart', array( $this, 'skipVariableForm' ), 1 );

			// only some products hidden: the price filter range is worked out without them
			if ( GuestScope::isSelected() ) {
				add_filter( 'rest_request_before_callbacks', array( $this, 'startPriceRange' ), 10, 3 );
				add_filter( 'woocommerce_hydration_dispatch_request', array( $this, 'startHydratedPriceRange' ), 10, 2 );
			}
		}


		if ( $this->isPreventPurchase() ) {

			add_filter( 'woocommerce_add_to_cart_validation', function ( $valid, $productId = 0 ) {

				if ( ! GuestScope::requiresLoginFor( (int) $productId ) ) {
					return $valid;
				}

				if ( $valid ) {
					wc_add_notice( $this->getPurchaseMessage(), 'error' );
				}

				return false;
			}, 10, 2 );

			// a link to the login page instead of the quantity box and the button
			if ( ! is_user_logged_in() && GuestLoginLink::isEnabled() ) {
				new GuestLoginLink();
			}
		}

		$label = $this->getAddToCartLabel();

		if ( $label && $this->isPreventPurchase() ) {
			$relabel = function ( $text, $product = null ) use ( $label ) {
				if ( is_user_logged_in() ) {
					return $text;
				}

				return ! $product instanceof WC_Product || GuestScope::covers( $product ) ? $label : $text;
			};

			add_filter( 'woocommerce_product_single_add_to_cart_text', $relabel, 10, 2 );
			add_filter( 'woocommerce_product_add_to_cart_text', $relabel, 10, 2 );
		}

	}

	/**
	 * Whether the price of a product is hidden from this visitor. A call without a product (code that does not pass
	 * one) is answered for every product: hidden when all prices are.
	 *
	 * @param  WC_Product|int|null  $product
	 */
	protected function hidesPriceOf( $product ): bool {
		if ( ! GuestScope::isHiddenVisitor() ) {
			return false;
		}

		if ( ! $product instanceof WC_Product && (int) $product < 1 ) {
			return ! GuestScope::isSelected();
		}

		return GuestScope::coversPriceOf( $product );
	}

	/**
	 * A logged-in customer without a chosen role: the products whose price they do not get are not purchasable, so
	 * WooCommerce leaves out the add to cart form and button, refuses them and takes them out of the cart.
	 *
	 * @param  mixed  $purchasable
	 * @param  WC_Product|null  $product
	 *
	 * @return mixed
	 */
	public function blockPurchase( $purchasable, $product = null ) {
		if ( $purchasable && $product instanceof WC_Product && is_user_logged_in() && $this->hidesPriceOf( $product ) ) {
			return false;
		}

		return $purchasable;
	}

	/**
	 * A logged-in customer without a chosen role gets no add to cart form for a variable product they cannot buy:
	 * WooCommerce's own one is left out for this product only (a simple product's form already checks purchasable).
	 */
	public function skipVariableForm() {
		global $product;

		if ( ! $product instanceof WC_Product || ! is_user_logged_in() || ! $this->hidesPriceOf( $product ) ) {
			return;
		}

		$priority = has_action( 'woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart' );

		if ( false === $priority ) {
			return;
		}

		remove_action( 'woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', $priority );

		// back for the next product the page renders
		$restore = function () use ( $priority, &$restore ) {
			add_action( 'woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', $priority );
			remove_action( 'woocommerce_variable_add_to_cart', $restore, PHP_INT_MAX );
		};

		add_action( 'woocommerce_variable_add_to_cart', $restore, PHP_INT_MAX );
	}

	/**
	 * No offer (price, price range, price specification) in the product's structured data (JSON-LD).
	 *
	 * @param  mixed  $markup
	 * @param  WC_Product|null  $product
	 *
	 * @return mixed
	 */
	public function removeOffers( $markup, $product = null ) {
		if ( is_array( $markup ) && $this->hidesPriceOf( $product ) ) {
			unset( $markup['offers'] );
		}

		return $markup;
	}

	/**
	 * No prices in the variation data of the add to cart form (its data-product_variations attribute and
	 * WooCommerce's get_variation request). The price HTML is the hidden-price message the product shows already.
	 *
	 * @param  mixed  $data
	 * @param  WC_Product|null  $product  The variable product.
	 * @param  WC_Product|null  $variation
	 *
	 * @return mixed
	 */
	public function hideVariationPrices( $data, $product = null, $variation = null ) {
		if ( is_array( $data ) && $this->hidesPriceOf( $product ? $product : $variation ) ) {
			$data['display_price']         = '';
			$data['display_regular_price'] = '';
			$data['price_html']            = '';
		}

		return $data;
	}

	/**
	 * No prices in the Store API's product routes: the products, a product, and the price range of the product
	 * filters. The cart keeps its prices (a visitor who may buy sees what the cart costs).
	 *
	 * @param  mixed  $response
	 * @param  mixed  $handler
	 * @param  mixed  $request
	 *
	 * @return mixed
	 */
	public function hideStoreApiPrices( $response, $handler = null, $request = null ) {
		if ( ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		if ( $this->isPriceRangeRoute( $request ) ) {
			$this->stopPriceRange();
		}

		if ( ! $response instanceof \WP_REST_Response || ! self::isProductsRoute( $request ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) ) {
			return $response;
		}

		if ( array_key_exists( 'prices', $data ) ) {
			if ( $this->hidesPriceOfItem( $data ) ) {
				$data = $this->withoutPrices( $data );
			}
		} elseif ( array_key_exists( 'price_range', $data ) ) {
			// every price hidden: no range at all; only some: the range was worked out without them
			if ( ! GuestScope::isSelected() && GuestScope::isHiddenVisitor() ) {
				$data = $this->withoutPrices( $data );
			}
		} else {
			foreach ( $data as $key => $item ) {
				if ( is_array( $item ) && array_key_exists( 'prices', $item ) && $this->hidesPriceOfItem( $item ) ) {
					$data[ $key ] = $this->withoutPrices( $item );
				}
			}
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * A Store API request for the product filters' data: the products whose prices are hidden stay out of its
	 * queries (the price range, and with it the counts of the same request).
	 *
	 * @param  mixed  $response
	 * @param  mixed  $handler
	 * @param  mixed  $request
	 *
	 * @return mixed
	 */
	public function startPriceRange( $response, $handler = null, $request = null ) {
		if ( $request instanceof \WP_REST_Request && $this->isPriceRangeRoute( $request ) && ! $this->excluding && GuestScope::isHiddenVisitor() ) {
			$this->excluding = true;
			add_action( 'pre_get_posts', array( GuestScope::class, 'excludeFromQuery' ) );
		}

		return $response;
	}

	/**
	 * The same for the requests WooCommerce answers while it renders a block page (hydration).
	 *
	 * @param  mixed  $result  Null to let WooCommerce run the route.
	 * @param  mixed  $request
	 *
	 * @return mixed
	 */
	public function startHydratedPriceRange( $result, $request = null ) {
		$this->startPriceRange( null, null, $request );

		return $result;
	}

	protected function stopPriceRange() {
		if ( $this->excluding ) {
			remove_action( 'pre_get_posts', array( GuestScope::class, 'excludeFromQuery' ) );
			$this->excluding = false;
		}
	}

	protected function isPriceRangeRoute( \WP_REST_Request $request ): bool {
		return (bool) preg_match( '#^/wc/store(?:/v\d+)?/products/collection-data(?:[/?]|$)#', strtolower( (string) $request->get_route() ) );
	}

	protected static function isProductsRoute( \WP_REST_Request $request ): bool {
		// WordPress matches routes without regard to letter case; a hydrated request keeps its query in the route
		return (bool) preg_match( '#^/wc/store(?:/v\d+)?/products(?:[/?]|$)#', strtolower( (string) $request->get_route() ) );
	}

	/**
	 * A Store API product or variation: its own ID, or its product's.
	 */
	protected function hidesPriceOfItem( array $item ): bool {
		$parentId = (int) ( $item['parent'] ?? 0 );

		return $this->hidesPriceOf( $parentId > 0 ? $parentId : (int) ( $item['id'] ?? 0 ) );
	}

	protected function withoutPrices( array $item ): array {
		if ( isset( $item['prices'] ) ) {
			$prices = (array) $item['prices'];

			foreach ( array( 'price', 'regular_price', 'sale_price' ) as $key ) {
				if ( array_key_exists( $key, $prices ) ) {
					$prices[ $key ] = '';
				}
			}

			if ( array_key_exists( 'price_range', $prices ) ) {
				$prices['price_range'] = null;
			}

			$item['prices'] = is_object( $item['prices'] ) ? (object) $prices : $prices;
		}

		// the products' collection data: the lowest and highest price for the price filter
		if ( array_key_exists( 'price_range', $item ) ) {
			$item['price_range'] = null;
		}

		return $item;
	}

	public function isPreventPurchase(): bool {
		return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_prevent_purchase', 'no' ) === 'yes';
	}

	public function getAddToCartLabel(): string {
		return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_add_to_cart_label', '' );
	}

	public function getPurchaseMessage(): string {
		// translators: %s: account page link
		$default = sprintf( __( 'Please enter %s to make a purchase', 'tier-pricing-table' ),
			sprintf( '<a href="%s">%s</a>', wc_get_account_endpoint_url( 'dashboard' ),
				__( 'your account', 'tier-pricing-table' ) ) );

		return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_purchase_message', $default );
	}

	public function isHidePrices(): bool {
		return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_hide_prices', 'no' ) === 'yes';
	}

	public function getPriceMessage(): string {
		// a logged-in customer without a chosen role ("Show prices only for")
		if ( is_user_logged_in() ) {
			return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_other_roles_message', self::getOtherRolesMessageDefault() );
		}

		// translators: %s: login page url
		$default = sprintf( __( '%s to see prices', 'tier-pricing-table' ),
			sprintf( '<a href="%s">%s</a>', wc_get_account_endpoint_url( 'dashboard' ),
				__( 'Log in', 'tier-pricing-table' ) ) );

		return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_price_message', $default );
	}

	public static function getOtherRolesMessageDefault(): string {
		return __( 'Prices are available to wholesale customers only.', 'tier-pricing-table' );
	}
}
