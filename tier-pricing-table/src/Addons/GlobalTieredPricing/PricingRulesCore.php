<?php namespace TierPricingTable\Addons\GlobalTieredPricing;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\PricingTestLinks;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\MinimumsMigration;

/**
 * What every pricing rule type shares: the rules screen (WooCommerce → Pricing rules) with its editor and list, the
 * searches of the editor's Products and Users & Roles tabs, the "Test" links, the rules repository and the one-time
 * migration of older cart minimums. It starts with the first rule type module that is on (Product pricing rules,
 * Cart rules, BOGO & gifts), once.
 */
class PricingRulesCore {

	/**
	 * @var bool
	 */
	protected static $booted = false;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		new LookupService();
		new GlobalTieredPricingCPT();
		new PricingTestLinks();

		// the cart minimums of older versions become cart rules once, whichever rule type modules are on
		new MinimumsMigration();

		GlobalPricingRulesRepository::getInstance();
	}

	/**
	 * Whether a rule type module is on, so the rules screen exists in this request.
	 */
	public static function isBooted(): bool {
		return self::$booted;
	}
}
