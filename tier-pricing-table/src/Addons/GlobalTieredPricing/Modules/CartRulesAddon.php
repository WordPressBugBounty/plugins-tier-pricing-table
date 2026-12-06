<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Modules;

use TierPricingTable\Addons\AbstractAddon;
use TierPricingTable\Addons\GlobalTieredPricing\PricingRulesCore;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\FreeShippingBar;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscountBlocks;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscountCartService;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderRulesCustomizer;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderRulesSettingsSection;

/**
 * Cart rules, a type of pricing rule: a discount on the cart subtotal or item count, free shipping with its progress
 * bar, and a minimum order. Each rule type is a module of its
 * own, switched on and off by itself; the rules screen they share starts with the first one that is on. Switched off, its
 * rules are kept and skipped.
 */
class CartRulesAddon extends AbstractAddon {

	const SLUG = 'cart-rules';

	public function __construct() {
		parent::__construct();

		$enabled = $this->isEnabled();

		GlobalPricingRule::setKindEnabled( GlobalPricingRule::KIND_ORDER, $enabled );

		// switched off, the free shipping bar's shortcode shows nothing: unregistered, a page or widget holding it
		// would print the raw tag to visitors (the bar's block renders nothing on its own)
		if ( ! $enabled ) {
			add_shortcode( FreeShippingBar::SHORTCODE, '__return_empty_string' );
		}
	}

	public function run() {
		// the rules screen, shared with the other rule types
		PricingRulesCore::boot();

		// a discount on the cart as an automatic coupon (labelled in the Cart and Checkout blocks too), the minimum
		// order and the free shipping bar
		$cartService = new OrderDiscountCartService();
		new OrderDiscountBlocks( $cartService->getCoupon() );
		new FreeShippingBar();

		// the store-wide options of the cart rules: the "Cart rules settings" section, listed in the settings
		// navigation only while it is open, reached from the rule editor and the rules list, a customizer with
		// a live preview
		new OrderRulesCustomizer();
		add_filter( 'tiered_pricing_table/settings/sections', function ( $sections ) {
			$sections[] = new OrderRulesSettingsSection();

			return $sections;
		} );
	}

	public function getName(): string {
		return __( 'Cart rules', 'tier-pricing-table' );
	}

	public function getDescription(): string {
		return __( 'A discount on the cart subtotal or item count, free shipping with a progress bar and a minimum order. Under WooCommerce → Pricing rules.', 'tier-pricing-table' );
	}

	public function getIcon(): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49A1.003 1.003 0 0 0 20 4H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/></svg>';
	}

	public function getSlug(): string {
		return self::SLUG;
	}

	public function getGroup(): string {
		return self::GROUP_PRICING;
	}
}
