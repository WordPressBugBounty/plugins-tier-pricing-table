<?php

namespace TierPricingTable\Services\API\ProductFields;

use TierPricingTable\Addons\RoleBasedPricing\RoleBasedPriceManager;
use TierPricingTable\Addons\RoleBasedPricing\RoleBasedPricingRule;
use WC_Product;
class RoleBasedPricingData extends ProductField {
    public function getFieldSlug() : string {
        return 'tiered_pricing_roles_data';
    }

    public function sanitizeValue( $value, $productId ) : array {
        $value = ( is_array( $value ) ? $value : array() );
        $sanitizedValue = array();
        foreach ( $value as $role => $roleData ) {
            if ( RoleBasedPriceManager::isAvailableRole( (string) $role ) ) {
                $roleBasedRule = RoleBasedPricingRule::build( $productId, $role );
                $sanitizedValue[$role] = wp_parse_args( $roleData, $roleBasedRule->asArray() );
                // the tiers the product editor would keep, under either key name (see buildFromArray())
                foreach ( self::getTierKeys() as $key => $type ) {
                    if ( isset( $sanitizedValue[$role][$key] ) ) {
                        $sanitizedValue[$role][$key] = TierRules::sanitize( $sanitizedValue[$role][$key], $type );
                    }
                }
            }
        }
        return $sanitizedValue;
    }

    public function validateValue( $value ) {
        return true;
    }

    /**
     * The keys a role's tiers come under: the names this field has always read, and the names it returns.
     *
     * @return array<string, string> Key => tier type.
     */
    protected static function getTierKeys() : array {
        return array(
            'fixed_tiered_pricing_rules'      => 'fixed',
            'percentage_tiered_pricing_rules' => 'percentage',
            'amount_tiered_pricing_rules'     => 'amount',
            'fixed_rules'                     => 'fixed',
            'percentage_rules'                => 'percentage',
            'amount_rules'                    => 'amount',
        );
    }

    public function getValue( array $product ) : array {
        return array();
    }

    public function updateValue( $value, WC_Product $product ) {
    }

    public function getType() : string {
        return 'object';
    }

    public function getDescription() : string {
        return 'Roles pricing data: role => the rule as read (see RoleBasedPricingRule::asArray()). Writes accept that shape as well as the older key names fixed_tiered_pricing_rules, percentage_tiered_pricing_rules, amount_tiered_pricing_rules and minimum_order_quantity. The roles sent replace the roles stored.';
    }

}
