<?php

namespace TierPricingTable\Addons\RoleBasedPricing;

use TierPricingTable\Core\ProductData;
use TierPricingTable\PriceManager;
use TierPricingTable\PricingRule;
class PricingService {
    public function __construct() {
        /**
         * Main function to filter the tiered pricing rules
         *
         * @priority 20
         */
        add_filter(
            'tiered_pricing_table/price/pricing_rule',
            array($this, 'addPricing'),
            20,
            2
        );
    }

    /**
     * Main function to filter pricing rules with role-based pricing rule data
     *
     * @param  PricingRule  $pricingRule
     * @param $productId
     *
     * @return PricingRule
     */
    /**
     * The keys that mark a role price are all the plugin's (code may add its own through the filter).
     */
    protected static function ruleKeysAreOwn() : bool {
        static $own = null;
        if ( null === $own ) {
            $keys = (array) apply_filters( 'tiered_pricing_table/role_based_rules/rule_exists_meta', array('_tiered_price_rules_type', '_tiered_price_pricing_type'), 'role' );
            $own = ProductData::areOwnKeys( array_map( function ( $key ) {
                return '_role' . $key;
            }, $keys ) );
        }
        return $own;
    }

    public function addPricing( PricingRule $pricingRule, $productId ) : PricingRule {
        // role prices are product data: none on a product (or its parent) without data of the plugin
        if ( !ProductData::has( (int) $productId ) && self::ruleKeysAreOwn() ) {
            return $pricingRule;
        }
        $product = wc_get_product( $productId );
        if ( !$product ) {
            return $pricingRule;
        }
        $roleBasedRule = RoleBasedPricingRulesRepository::getInstance()->getCurrentUserRule( $product );
        if ( !$roleBasedRule ) {
            return $pricingRule;
        }
        // the tiers (free tiered pricing types only in the free version): they replace the product's tiers. In the
        // free version a rule without usable tiers leaves the product's tiers as they are.
        $premium = false;
        $tieredPricingType = $roleBasedRule->getTieredPricingType();
        $tieredRules = ( PriceManager::isPricingTypeAvailable( $tieredPricingType ) ? $roleBasedRule->getTieredPricingRules() : array() );
        if ( $premium || !empty( $tieredRules ) ) {
            $pricingRule->setType( $tieredPricingType );
            $pricingRule->setRules( $tieredRules );
        }
        // taxes are free
        $pricingRule->pricingData['tax_status'] = $roleBasedRule->getTaxStatus();
        $pricingRule->pricingData['tax_class'] = $roleBasedRule->getTaxClass();
        $pricingRule->provider = 'role-based';
        $pricingRule->providerData['role'] = $roleBasedRule->getRole();
        $pricingRule->logPricingModification( '[role-based]: Pricing rule is overridden by the rule for: ' . $roleBasedRule->getRole() );
        do_action(
            'tiered_pricing_table/role_based_pricing/after_adjusting_pricing_rule',
            $pricingRule,
            $roleBasedRule,
            $productId
        );
        return $pricingRule;
    }

}
