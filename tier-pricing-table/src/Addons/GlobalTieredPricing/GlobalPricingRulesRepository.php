<?php namespace TierPricingTable\Addons\GlobalTieredPricing;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\TierPricingTablePlugin;
use WC_Product;
use WP_User;

class GlobalPricingRulesRepository {
	
	protected static $instance;
	
	/**
	 * Pricing rules
	 *
	 * @var GlobalPricingRule[]|null
	 */
	protected $rules = null;
	
	protected $matchedPricingRules = array();
	
	public static function getInstance(): self {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		
		return self::$instance;
	}
	
	/**
	 * The product rules in force, in priority order. Cart rules discount the cart and offers add free items to
	 * it: neither prices products.
	 *
	 * @return GlobalPricingRule[]
	 */
	public function getPricingRules(): array {
		if ( null !== $this->rules ) {
			return $this->rules;
		}

		$rules = array_values( array_filter( GlobalTieredPricingCPT::getGlobalRules(), function ( GlobalPricingRule $rule ) {
			return $rule->isProductRule();
		} ) );

		// kept once read, "none" too once every module is loaded (a store with only cart rules or offers asks on
		// every price)
		if ( $rules || ( function_exists( 'did_action' ) && did_action( 'wp_loaded' ) ) ) {
			$this->rules = $rules;
		}

		return $rules;
	}
	
	/**
	 * The order-total rules in force, in priority order.
	 *
	 * @return GlobalPricingRule[]
	 */
	public function getOrderDiscountRules(): array {
		return array_values( array_filter( GlobalTieredPricingCPT::getGlobalRules(), function ( GlobalPricingRule $rule ) {
			return $rule->isOrderRule();
		} ) );
	}
	
	/**
	 * The offers in force (BOGO & gifts), in priority order.
	 *
	 * @return GlobalPricingRule[]
	 */
	public function getBogoRules(): array {
		return array_values( array_filter( GlobalTieredPricingCPT::getGlobalRules(), function ( GlobalPricingRule $rule ) {
			return $rule->isBogoRule();
		} ) );
	}
	
	/**
	 * Get matched pricing rule for product and user
	 *
	 * @param  WC_Product  $product
	 * @param  ?WP_User  $user
	 *
	 * @return ?GlobalPricingRule
	 */
	public function getMatchedPricingRule( WC_Product $product, ?WP_User $user = null ): ?GlobalPricingRule {
		
		$user = $user ? $user : TierPricingTablePlugin::getCurrentUser();
		
		// Cache, "no rule" included: most products match no rule, and their prices are read many times per page
		if ( ! array_key_exists( $product->get_id(), $this->matchedPricingRules[ $user->ID ] ?? array() ) ) {
			
			$matchedRule = null;
			
			foreach ( $this->getPricingRules() as $globalPricingRule ) {
				if ( $globalPricingRule->matchRequirements( $user, $product ) ) {
					$matchedRule = $globalPricingRule;
					break;
				}
			}
			
			$this->matchedPricingRules[ $user->ID ][ $product->get_id() ] = apply_filters( 'tiered_pricing_table/global_pricing/matched_pricing_rule',
				$matchedRule, $product, $user );
		}
		
		return $this->matchedPricingRules[ $user->ID ][ $product->get_id() ];
	}
	
}
