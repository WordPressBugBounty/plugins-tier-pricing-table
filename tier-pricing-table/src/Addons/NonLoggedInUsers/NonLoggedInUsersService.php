<?php namespace TierPricingTable\Addons\NonLoggedInUsers;

use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Settings\Settings;

/**
 * Class NonLoggedInUsersService
 *
 * Handle non-logged-in users prices and purchase ability.
 *
 * @package TierPricingTable\Addons\NonLoggedInUsers
 */
class NonLoggedInUsersService {
	
	use ServiceContainerTrait;
	
	/**
	 * NonLoggedInUsersService constructor.
	 */
	public function __construct() {
		
		if ( is_user_logged_in() ) {
			return;
		}
		
		if ( $this->isHidePrices() ) {
			
			add_filter( 'woocommerce_get_price_html', function () {
				return '<div class="tpt-hidden-price price"><span>' . $this->getPriceMessage() . '</span></div>';
			}, 9999 );
			
			add_filter( 'tiered_pricing_table/should_render_pricing_table', '__return_false' );

			// the prices are kept out of the page source and the Store API too, not only out of the visible price
			add_filter( 'woocommerce_structured_data_product', array( $this, 'removeOffers' ), 99 );
			add_filter( 'woocommerce_available_variation', array( $this, 'hideVariationPrices' ), 99 );
			add_filter( 'rest_request_after_callbacks', array( $this, 'hideStoreApiPrices' ), 99, 3 );
			// the Store API data block themes print into the page (WooCommerce's hydration skips the REST hooks)
			add_filter( 'woocommerce_hydration_request_after_callbacks', array( $this, 'hideStoreApiPrices' ), 99, 3 );
		}
		
		
		if ( $this->isPreventPurchase() ) {
			
			add_filter( 'woocommerce_add_to_cart_validation', function ( $valid ) {
				
				if ( $valid ) {
					wc_add_notice( $this->getPurchaseMessage(), 'error' );
				}
				
				return false;
			} );
		}
		
		$label = $this->getAddToCartLabel();
		
		if ( $label && $this->isPreventPurchase() ) {
			add_filter( 'woocommerce_product_single_add_to_cart_text', function () use ( $label ) {
				return $label;
			} );
			
			add_filter( 'woocommerce_product_add_to_cart_text', function () use ( $label ) {
				return $label;
			} );
		}
		
	}
	
	/**
	 * No offer (price, price range, price specification) in the product's structured data (JSON-LD).
	 *
	 * @param  mixed  $markup
	 *
	 * @return mixed
	 */
	public function removeOffers( $markup ) {
		if ( is_array( $markup ) ) {
			unset( $markup['offers'] );
		}

		return $markup;
	}

	/**
	 * No prices in the variation data of the add to cart form (its data-product_variations attribute and
	 * WooCommerce's get_variation request). The price HTML is the hidden-price message the product shows already.
	 *
	 * @param  mixed  $data
	 *
	 * @return mixed
	 */
	public function hideVariationPrices( $data ) {
		if ( is_array( $data ) ) {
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
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		// WordPress matches routes without regard to letter case; a hydrated request keeps its query in the route
		if ( ! preg_match( '#^/wc/store(?:/v\d+)?/products(?:[/?]|$)#', strtolower( (string) $request->get_route() ) ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) ) {
			return $response;
		}

		if ( array_key_exists( 'prices', $data ) || array_key_exists( 'price_range', $data ) ) {
			$data = $this->withoutPrices( $data );
		} else {
			foreach ( $data as $key => $item ) {
				if ( is_array( $item ) && array_key_exists( 'prices', $item ) ) {
					$data[ $key ] = $this->withoutPrices( $item );
				}
			}
		}

		$response->set_data( $data );

		return $response;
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
		// translators: %s: login page url
		$default = sprintf( __( '%s to see prices', 'tier-pricing-table' ),
			sprintf( '<a href="%s">%s</a>', wc_get_account_endpoint_url( 'dashboard' ),
				__( 'Log in', 'tier-pricing-table' ) ) );
		
		return get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_price_message', $default );
	}
}
