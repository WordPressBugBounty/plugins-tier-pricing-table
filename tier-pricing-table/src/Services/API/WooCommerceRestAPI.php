<?php namespace TierPricingTable\Services\API;

use TierPricingTable\Services\API\ProductFields\AmountTieredPricing;
use TierPricingTable\Services\API\ProductFields\FixedTieredPricing;
use TierPricingTable\Services\API\ProductFields\MinimumOrderQuantity;
use TierPricingTable\Services\API\ProductFields\PercentageTieredPricing;
use TierPricingTable\Services\API\ProductFields\ProductField;
use TierPricingTable\Services\API\ProductFields\RoleBasedPricingData;
use TierPricingTable\Services\API\ProductFields\TieredPricingProductSettings;
use TierPricingTable\Services\API\ProductFields\TieredPricingType;
use TierPricingTable\Core\ServiceContainerTrait;
use WP_Error;
use WP_REST_Request;

class WooCommerceRestAPI {
	
	use ServiceContainerTrait;
	
	/**
	 * The registered fields.
	 *
	 * @var ProductField[]
	 */
	protected $productFields = array();
	
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'registerRoutes' ) );
		
		// WooCommerce calls the fields' update callbacks after it has saved the product and ignores what they
		// return: invalid values are refused before the save instead (single, batch, product and variation requests)
		add_filter( 'woocommerce_rest_pre_insert_product_object', array( $this, 'validateRequest' ), 10, 2 );
		add_filter( 'woocommerce_rest_pre_insert_product_variation_object', array( $this, 'validateRequest' ), 10, 2 );
	}
	
	/**
	 * @param  \WC_Product|WP_Error  $product
	 * @param  WP_REST_Request  $request
	 *
	 * @return \WC_Product|WP_Error
	 */
	public function validateRequest( $product, $request ) {
		if ( is_wp_error( $product ) || ! $request instanceof WP_REST_Request ) {
			return $product;
		}
		
		foreach ( $this->productFields as $productField ) {
			if ( ! isset( $request[ $productField->getFieldSlug() ] ) ) {
				continue;
			}
			
			$valid = $productField->validateValue( $request[ $productField->getFieldSlug() ] );
			
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}
		
		return $product;
	}
	
	public function registerRoutes() {
		
		$productFields = apply_filters( 'tiered_pricing_table/api/product_fields', array(
			TieredPricingType::class,
			FixedTieredPricing::class,
			TieredPricingProductSettings::class,
			MinimumOrderQuantity::class,
			RoleBasedPricingData::class,
			PercentageTieredPricing::class,
			AmountTieredPricing::class,
		) );
		
		foreach ( $productFields as $productField ) {
			/**
			 * Variable type hinting
			 *
			 * @var ProductField $productField
			 */
			$productField = new $productField();
			
			$productField->register();
			
			$this->productFields[] = $productField;
		}
	}
}
