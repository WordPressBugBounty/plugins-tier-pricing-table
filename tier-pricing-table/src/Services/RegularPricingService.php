<?php namespace TierPricingTable\Services;

/*
 * Class PricingService
 *
 * Service adjusts regular and sale price based on data in Pricing Rule.
 * Built-in addons like role-based and global rules can modify regular and sale prices.
 *
 * @package TierPricingTable\Services
 */

use TierPricingTable\CalculationLogic;
use TierPricingTable\Core\Cache;
use TierPricingTable\Core\CustomerCacheKey;
use TierPricingTable\Forms\Form;
use TierPricingTable\PriceManager;
use TierPricingTable\TierPricingTablePlugin;
use WC_Product;

class RegularPricingService {
	
	protected $cachedPrices = array(
		'regular' => array(),
		'sale'    => array(),
		'price'   => array(),
	);
	
	public function __construct() {
		
		// The service should be enabled by addons. This is useful to do not run those services when all pricing addons are disabled
		if ( ! apply_filters( 'tiered_pricing_table/services/pricing_service_enabled', false ) ) {
			return;
		}
		
		/**
		 * The priority of the product price filters below. The role, customer and rule prices they put in are in the
		 * store's currency: a currency switcher that converts the price at the same priority but was hooked earlier
		 * (CURCY, U2Code Multicurrency) would convert the product's own price and then see it replaced unconverted.
		 * Those integrations lower it, so the price is complete before it is converted.
		 *
		 * @param  int  $priority
		 */
		$priority = (int) apply_filters( 'tiered_pricing_table/services/regular_pricing/priority', 99 );

		add_filter( 'woocommerce_product_get_regular_price', array(
			$this,
			'adjustRegularPrice',
		), $priority, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array(
			$this,
			'adjustSalePrice',
		), $priority, 2 );
		add_filter( 'woocommerce_product_get_price', array( $this, 'adjustPrice' ), $priority, 2 );
		
		// Variations
		add_filter( 'woocommerce_product_variation_get_regular_price', array(
			$this,
			'adjustRegularPrice',
		), $priority, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array(
			$this,
			'adjustSalePrice',
		), $priority, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array(
			$this,
			'adjustPrice',
		), $priority, 2 );
		
		// Variable (price range)
		add_filter( 'woocommerce_variation_prices_price', array( $this, 'adjustPrice' ), $priority, 3 );
		// Variation
		add_filter( 'woocommerce_variation_prices_regular_price', array(
			$this,
			'adjustRegularPrice',
		), $priority, 3 );
		add_filter( 'woocommerce_variation_prices_sale_price', array(
			$this,
			'adjustSalePrice',
		), $priority, 3 );
		
		// Price caching: WooCommerce keeps a variable product's price range per role, and apart for a customer
		// whose prices differ from their role's (named in a pricing rule, or with customer prices)
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $hash, $product ) {
			
			$hash[] = md5( serialize( TierPricingTablePlugin::getCurrentUserRoles() ) );
			$hash[] = 'tpt-keys:' . Cache::KEY_FORMAT;
			
			$customer = CustomerCacheKey::get();
			
			if ( '' !== $customer ) {
				$hash[] = $customer;
			}
			
			return $hash;
		}, 99, 2 );
	}
	
	protected function getPrice( ?WC_Product $product, $specific = false, $originalPrice = false ) {
		
		$newPrice = $this->_getPrice( $product, $specific, $originalPrice );
		
		return apply_filters( 'tiered_pricing_table/services/regular_pricing/price', $newPrice, $product, $specific,
			$originalPrice );
	}
	
	protected function _getPrice( ?WC_Product $product, $specific = false, $originalPrice = false ) {
		
		if ( ! $product ) {
			return null;
		}
		
		$pricingRule = PriceManager::getPricingRule( $product->get_id() );
		
		$pricingType  = $pricingRule->pricingData['pricing_type'] ?? null;
		$discount     = $pricingRule->pricingData['discount'] ?? null;
		$discountType = $pricingRule->pricingData['discount_type'] ?? 'sale_price';
		$salePrice    = $pricingRule->pricingData['sale_price'] ?? null;
		$regularPrice = $pricingRule->pricingData['regular_price'] ?? null;
		
		if ( is_null( $discount ) && 'percentage' === $pricingType ) {
			return null;
		}
		
		if ( is_null( $salePrice ) && is_null( $regularPrice ) && 'flat' === $pricingType ) {
			return null;
		}
		
		if ( 'percentage' === $pricingType ) {
			
			// Do not modify the regular price if discount type is "sale_price". Adjust the sale price only.
			if ( 'sale_price' === $discountType && 'regular' === $specific ) {
				return null;
			}
			
			if ( CalculationLogic::calculateDiscountBasedOnRegularPrice() ) {
				$originalPrice = $product->get_regular_price( 'edit' );
			} else {
				$originalPrice = $originalPrice ? $originalPrice : $product->get_price( 'edit' );
			}
			
			// Calculate price based on percentage discount
			if ( $discount && $originalPrice > 0 ) {
				$discountedPrice = $originalPrice - ( ( $originalPrice / 100 ) * $discount );
				
				if ( CalculationLogic::roundPrice() ) {
					$discountedPrice = round( $discountedPrice, max( 2, wc_get_price_decimals() ) );
				}
				
				return $discountedPrice;
			}
		} else {
			if ( $specific ) {
				if ( 'sale' === $specific && ! Form::isEmpty( $salePrice ) ) {
					return $salePrice;
				} elseif ( 'regular' === $specific && ! Form::isEmpty( $regularPrice ) ) {
					return $regularPrice;
				}
			} else {
				if ( ! Form::isEmpty( $salePrice ) ) {
					return $salePrice;
				} elseif ( ! Form::isEmpty( $regularPrice ) ) {
					return $regularPrice;
				}
			}
		}
		
		return null;
	}
	
	/**
	 * Whether WooCommerce has loaded the product's meta data already (WC_Data::$meta_data is null until then).
	 */
	protected static function metaWasRead( WC_Product $product ): bool {
		static $check = null;

		if ( null === $check ) {
			$check = \Closure::bind( static function ( \WC_Data $data ): bool {
				return null !== $data->meta_data;
			}, null, \WC_Data::class );
		}

		return $check( $product );
	}

	public function adjustPrice( $originalPrice, ?WC_Product $product ) {

		if ( ! $product ) {
			return $originalPrice;
		}

		if ( ! TierPricingTablePlugin::isSimpleProductSupported( $product ) ) {
			return $originalPrice;
		}

		// the flag is set in memory on cart items (which loads their meta first): a product whose meta was never
		// loaded cannot have it, and asking would make WooCommerce query that product's meta to find it missing
		if ( self::metaWasRead( $product ) && $product->get_meta( 'tiered_pricing_cart_price_calculated' ) === 'yes' ) {
			return $originalPrice;
		}
		
		if ( ! $originalPrice && ! apply_filters( 'tiered_pricing_table/services/pricing/override_zero_prices',
				true ) ) {
			return $originalPrice;
		}
		
		$newPrice = $this->getPrice( $product, null, $originalPrice );
		
		return ! is_null( $newPrice ) ? $newPrice : $originalPrice;
	}
	
	public function adjustSalePrice( $price, ?WC_Product $product ) {
		
		if ( ! $product ) {
			return $price;
		}
		
		$newPrice = $this->getPrice( $product, 'sale' );

		if ( ! is_null( $newPrice ) ) {
			return (float) $newPrice;
		}

		// A rule that sets only a regular price replaces the product's own sale too: get_price() returns the rule's
		// regular price, so the product is not on sale. Keeping WooCommerce's sale price here would advertise it
		// (strikethrough, structured data, Google feeds) while the cart charges the rule price.
		if ( '' !== (string) $price && TierPricingTablePlugin::isSimpleProductSupported( $product ) && $this->ruleReplacesSale( $product ) ) {
			return '';
		}

		return $price;
	}

	/**
	 * Whether the product's pricing rule sets a fixed regular price and no sale price.
	 */
	protected function ruleReplacesSale( WC_Product $product ): bool {
		$pricingRule = PriceManager::getPricingRule( $product->get_id() );

		$pricingType  = $pricingRule->pricingData['pricing_type'] ?? null;
		$salePrice    = $pricingRule->pricingData['sale_price'] ?? null;
		$regularPrice = $pricingRule->pricingData['regular_price'] ?? null;

		$replaces = 'flat' === $pricingType && Form::isEmpty( $salePrice ) && ! Form::isEmpty( $regularPrice );

		return (bool) apply_filters( 'tiered_pricing_table/services/regular_pricing/rule_replaces_sale', $replaces, $product, $pricingRule );
	}
	
	public function adjustRegularPrice( $price, ?WC_Product $product ) {
		
		if ( ! $product ) {
			return $price;
		}
		
		$newPrice = $this->getPrice( $product, 'regular' );
		
		return ! is_null( $newPrice ) ? (float) $newPrice : $price;
	}
}
