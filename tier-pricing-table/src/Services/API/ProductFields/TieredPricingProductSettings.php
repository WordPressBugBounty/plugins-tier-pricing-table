<?php namespace TierPricingTable\Services\API\ProductFields;

use TierPricingTable\Admin\ProductPage\AdvanceOptionsForVariableProduct;
use TierPricingTable\Admin\ProductPage\TieredPricingTab;
use WC_Product;

class TieredPricingProductSettings extends ProductField {
	
	public function getFieldSlug(): string {
		return 'tiered_pricing_product_settings';
	}
	
	public function getValue( array $product ): array {
		
		$layout              = TieredPricingTab::getProductTemplate( $product['id'] );
		$productBaseUnitName = TieredPricingTab::getProductBaseUnitName( $product['id'] );
		$defaultVariationId  = AdvanceOptionsForVariableProduct::getDefaultVariation( $product['id'], 'edit' );
		
		return array(
			'layout'            => $layout,
			'base_unit_name'    => $productBaseUnitName,
			'default_variation' => $defaultVariationId,
		);
	}
	
	/**
	 * Only the settings sent change: a request with the layout alone keeps the base unit name and the default variation.
	 */
	public function updateValue( $value, WC_Product $product ) {
		$value = is_array( $value ) ? $value : array();
		
		if ( array_key_exists( 'layout', $value ) ) {
			TieredPricingTab::updateProductTemplate( $product->get_id(), is_string( $value['layout'] ) ? $value['layout'] : '' );
		}
		
		if ( array_key_exists( 'base_unit_name', $value ) ) {
			$baseUnitName = is_array( $value['base_unit_name'] ) ? $value['base_unit_name'] : array();
			
			TieredPricingTab::updateProductBaseUnitName( $product->get_id(), array(
				'singular' => sanitize_text_field( (string) ( $baseUnitName['singular'] ?? '' ) ),
				'plural'   => sanitize_text_field( (string) ( $baseUnitName['plural'] ?? '' ) ),
			) );
		}
		
		if ( array_key_exists( 'default_variation', $value ) ) {
			AdvanceOptionsForVariableProduct::updateDefaultVariation( $product->get_id(), (int) $value['default_variation'] );
		}
	}
	
	public function getType(): string {
		return 'object';
	}
	
	public function getDescription(): string {
		return 'Additional settings for tiered pricing.';
	}
}
