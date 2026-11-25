<?php

namespace TierPricingTable\Addons\GlobalTieredPricing;

use TierPricingTable\PricingRule;
use TierPricingTable\Addons\TieredPricingCart\CartOptionsSubsection;
class PricingService {
    public function __construct() {
        /**
         * Main function to filter the tiered pricing rules
         *
         * @priority 30
         */
        add_filter(
            'tiered_pricing_table/price/pricing_rule',
            function ( PricingRule $pricingRule, $productId ) {
                // no pricing rules: nothing to match (the rule list costs no query, see GlobalRulesIndex)
                if ( !GlobalPricingRulesRepository::getInstance()->getPricingRules() ) {
                    return $pricingRule;
                }
                $product = wc_get_product( $productId );
                if ( !$product ) {
                    return $pricingRule;
                }
                $globalPricingRule = GlobalPricingRulesRepository::getInstance()->getMatchedPricingRule( $product );
                if ( !$globalPricingRule ) {
                    return $pricingRule;
                }
                $priority = $globalPricingRule->getSettings()->getPriorityType();
                // If priority is set to default, use the global settings
                if ( 'default' === $priority ) {
                    $priority = ( CartOptionsSubsection::globalRulesOverrideProductLevelRules() ? 'override' : 'prefer-product' );
                }
                $pricingRule->logPricingModification( '[global rule]: Matched global pricing rule #' . $globalPricingRule->getId() . ' (priority ' . $globalPricingRule->getPriority() . ') with priority type: ' . $priority );
                $pricingRule = apply_filters(
                    'tiered_pricing_table/global_pricing/before_adjusting_pricing_rule',
                    $pricingRule,
                    $globalPricingRule,
                    $productId,
                    $priority
                );
                if ( 'flexible' === $priority ) {
                    $pricingRule = $this->addFlexibleGlobalPricing( $pricingRule, $globalPricingRule );
                } elseif ( 'prefer-product' === $priority ) {
                    // Do not modify if there are pricing rules set (in product or role-based or category-based)
                    if ( !empty( $pricingRule->getRules() ) || $pricingRule->isSetForShopper() ) {
                        $pricingRule->logPricingModification( '[global rule]: There is pricing at product-level - do not modify the rule' );
                        return $pricingRule;
                    } else {
                        $pricingRule = $this->addPricing( $pricingRule, $globalPricingRule );
                        $pricingRule->logPricingModification( '[global rule]: Pricing rule was fully overridden by global pricing rule data.' );
                    }
                } else {
                    $pricingRule->logPricingModification( '[global rule]: Pricing rule was fully overridden by global pricing rule data.' );
                    $pricingRule = $this->addPricing( $pricingRule, $globalPricingRule );
                }
                return apply_filters(
                    'tiered_pricing_table/global_pricing/after_adjusting_pricing_rule',
                    $pricingRule,
                    $globalPricingRule,
                    $productId,
                    $priority
                );
            },
            30,
            2
        );
    }

    public function addFlexibleGlobalPricing( PricingRule $pricingRule, GlobalPricingRule $globalPricingRule ) : PricingRule {
        $previousProvider = $pricingRule->provider;
        $updateRegularPricing = false;
        $updateTieredPricing = false;
        /**
         * Regular prices
         */
        if ( $globalPricingRule->getSettings()->getRegularPricingPriority() === 'prefer-role-based-product' ) {
            if ( !$pricingRule->isSetForShopper() ) {
                $updateRegularPricing = true;
            }
        } else {
            $updateRegularPricing = true;
        }
        /**
         * Quantity Limits
         */
        $updateMinimum = false;
        $updateMixAndMatch = false;
        if ( $globalPricingRule->getSettings()->getQuantityLimitsPriority() === 'prefer-role-based-product' ) {
            if ( !$pricingRule->isSetForShopper() ) {
                $updateMinimum = true;
                $updateMixAndMatch = true;
            }
        } elseif ( $globalPricingRule->getSettings()->getQuantityLimitsPriority() === 'prefer-product' ) {
            if ( empty( $pricingRule->getMinimum() ) ) {
                $updateMinimum = true;
            }
            if ( get_post_meta( $pricingRule->getProductId(), '_tiered_price_mix_and_match_minimum', true ) === '' ) {
                $updateMixAndMatch = true;
            }
        } else {
            $updateMinimum = true;
            $updateMixAndMatch = true;
        }
        /**
         * Tiered Pricing
         */
        if ( $globalPricingRule->getSettings()->getTieredPricingPriority() === 'prefer-role-based-product' ) {
            if ( !$pricingRule->isSetForShopper() ) {
                $updateTieredPricing = true;
            }
        } elseif ( $globalPricingRule->getSettings()->getTieredPricingPriority() === 'prefer-product' ) {
            if ( empty( $pricingRule->getRules() ) ) {
                $updateTieredPricing = true;
            }
        } else {
            $updateTieredPricing = true;
        }
        $setsBasePrice = false;
        if ( $updateRegularPricing ) {
            if ( $this->applyBasePricing( $pricingRule, $globalPricingRule ) ) {
                $setsBasePrice = true;
                $pricingRule->logPricingModification( '[global rule]: Regular pricing was updated by global rule' );
            }
            // the tax settings are free
            $pricingRule->pricingData['tax_status'] = $globalPricingRule->getTaxStatus();
            $pricingRule->pricingData['tax_class'] = $globalPricingRule->getTaxClass();
        }
        if ( $updateMinimum || $updateMixAndMatch ) {
        }
        if ( $updateTieredPricing ) {
            $pricingRule->setRules( $globalPricingRule->getTieredPricingRules() );
            $pricingRule->setType( $globalPricingRule->getTieredPricingType() );
            $pricingRule->logPricingModification( '[global rule]: Tiered Pricing was updated by global rule' );
        }
        $pricingRule->provider = 'global-rules';
        $pricingRule->providerData['rule_id'] = $globalPricingRule->getId();
        $this->recordDecidedParts(
            $pricingRule,
            $previousProvider,
            $setsBasePrice,
            $updateTieredPricing
        );
        // If tiered pricing is used from global rule or if mix and match is allowed for product-level tiered pricing
        if ( $updateTieredPricing || $globalPricingRule->getSettings()->isAllowTieredPricingMixAndMatch() ) {
            $pricingRule->providerData['applying_type'] = $globalPricingRule->getApplyingType();
        } else {
            $pricingRule->providerData['applying_type'] = 'individual';
        }
        return $pricingRule;
    }

    /**
     * The rule's base price: flat regular and sale prices in every version, a percentage discount with premium only.
     *
     * @return bool whether the rule's base pricing was applied
     */
    protected function applyBasePricing( PricingRule $pricingRule, GlobalPricingRule $globalPricingRule ) : bool {
        if ( 'percentage' === $globalPricingRule->getPricingType() && !tpt_fs()->can_use_premium_code() ) {
            return false;
        }
        $pricingRule->pricingData['sale_price'] = $globalPricingRule->getSalePrice();
        $pricingRule->pricingData['regular_price'] = $globalPricingRule->getRegularPrice();
        $pricingRule->pricingData['discount'] = $globalPricingRule->getDiscount();
        $pricingRule->pricingData['discount_type'] = $globalPricingRule->getDiscountType();
        $pricingRule->pricingData['pricing_type'] = $globalPricingRule->getPricingType();
        return true;
    }

    /**
     * Main function to filter pricing rules with global pricing rule data
     *
     * @param  PricingRule  $pricingRule
     * @param  GlobalPricingRule  $globalPricingRule
     *
     * @return PricingRule
     */
    public function addPricing( PricingRule $pricingRule, GlobalPricingRule $globalPricingRule ) : PricingRule {
        $previousProvider = $pricingRule->provider;
        $setsBasePrice = $this->applyBasePricing( $pricingRule, $globalPricingRule );
        // the tax settings are free
        $pricingRule->pricingData['tax_status'] = $globalPricingRule->getTaxStatus();
        $pricingRule->pricingData['tax_class'] = $globalPricingRule->getTaxClass();
        $pricingRule->setRules( $globalPricingRule->getTieredPricingRules() );
        $pricingRule->setType( $globalPricingRule->getTieredPricingType() );
        $pricingRule->provider = 'global-rules';
        $pricingRule->providerData['rule_id'] = $globalPricingRule->getId();
        $pricingRule->providerData['applying_type'] = $globalPricingRule->getApplyingType();
        $this->recordDecidedParts(
            $pricingRule,
            $previousProvider,
            $setsBasePrice,
            true
        );
        return $pricingRule;
    }

    /**
     * Which parts of the price the rule set. With "flexible" priority the rule can leave the base price, the
     * tiers or both to the product's own or role pricing and still be the provider (it may set the quantity
     * limits or join the tiers across products), so the Pricing test reads this to credit each part to its
     * real source.
     */
    protected function recordDecidedParts(
        PricingRule $pricingRule,
        string $previousProvider,
        bool $base,
        bool $tiers
    ) {
        if ( 'global-rules' !== $previousProvider ) {
            $pricingRule->providerData['previous_provider'] = $previousProvider;
        }
        $pricingRule->providerData['decided'] = array(
            'base'  => $base,
            'tiers' => $tiers,
        );
    }

}
