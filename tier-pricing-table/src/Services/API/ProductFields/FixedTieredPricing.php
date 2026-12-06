<?php namespace TierPricingTable\Services\API\ProductFields;

use TierPricingTable\PriceManager;
use WC_Product;

class FixedTieredPricing extends ProductField {
	
	public function getFieldSlug(): string {
		return 'tiered_pricing_fixed_rules';
	}
	
	/**
	 * The tiers the product editor would keep (a request with others is refused before this runs, see validateValue()).
	 */
	public function sanitizeValue( $value ): array {
		return TierRules::sanitize( $value, 'fixed' );
	}
	
	public function validateValue( $value ) {
		if ( ! TierRules::isValid( $value, 'fixed' ) ) {
			return $this->getInvalidValueError( TierRules::getRequirement( 'fixed' ) );
		}
		
		return true;
	}
	
	public function getValue( array $product ): array {
		return PriceManager::getFixedPriceRules( (int) $product['id'], 'edit' );
	}
	
	public function updateValue( $value, WC_Product $product ) {
		update_post_meta( $product->get_id(), '_fixed_price_rules', $this->sanitizeValue( $value ) );
	}
	
	public function getType(): string {
		return 'object';
	}
	
	public function getDescription(): string {
		return 'Tiered pricing fixed rules. Key is a quantity and value is a price. Minimum quantity is 2';
	}
}
