<?php

namespace TierPricingTable\Services\API\ProductFields;

use TierPricingTable\PriceManager;
use WC_Product;
class MinimumOrderQuantity extends ProductField {
    public function getFieldSlug() : string {
        return 'tiered_pricing_minimum_quantity';
    }

    public function getValue( array $product ) : ?int {
        return null;
    }

    public function updateValue( $value, WC_Product $product ) {
    }

    public function validateValue( $value ) {
        return true;
    }

    /**
     * A number, as the field is read (null: no minimum). A numeric string is accepted as well, as the field was
     * described as a string before.
     */
    public function getType() : array {
        return array('integer', 'string', 'null');
    }

    public function getDescription() : string {
        return 'Minimum order quantity: a whole number. 0 or an empty string removes it.';
    }

}
