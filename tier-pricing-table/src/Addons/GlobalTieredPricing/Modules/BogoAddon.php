<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Modules;

use TierPricingTable\Addons\AbstractAddon;
use TierPricingTable\Addons\GlobalTieredPricing\PricingRulesCore;
use TierPricingTable\Addons\GlobalTieredPricing\Bogo\BogoBlocks;
use TierPricingTable\Addons\GlobalTieredPricing\Bogo\BogoMessages;
use TierPricingTable\Addons\GlobalTieredPricing\Bogo\GiftLines;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;

/**
 * BOGO & gifts, a type of pricing rule: buy a number of items or spend an amount, get products free. A module of its
 * own, so a store can keep product pricing rules without it. Switched off, its offers are kept and
 * skipped, and free lines left in carts go.
 */
class BogoAddon extends AbstractAddon {

	const SLUG = 'bogo-gifts';

	public function __construct() {
		parent::__construct();

		GlobalPricingRule::setKindEnabled( GlobalPricingRule::KIND_BOGO, $this->isEnabled() );
	}

	public function run() {
		// the rules screen, shared with the other rule types
		PricingRulesCore::boot();

		// free lines in the cart, the messages towards them, and both in the Cart and Checkout blocks
		new GiftLines();
		new BogoBlocks( new BogoMessages() );
	}

	public function getName(): string {
		return __( 'BOGO & gifts', 'tier-pricing-table' );
	}

	public function getDescription(): string {
		return __( 'Buy 2, get 1 free, or a free gift from an amount spent: free items in the cart. Under WooCommerce → Pricing rules.', 'tier-pricing-table' );
	}

	public function getIcon(): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M20 6h-2.18c.11-.31.18-.65.18-1 0-1.66-1.34-3-3-3-1.05 0-1.96.54-2.5 1.35l-.5.67-.5-.68C10.96 2.54 10.05 2 9 2 7.34 2 6 3.34 6 5c0 .35.07.69.18 1H4c-1.11 0-1.99.89-1.99 2L2 19c0 1.11.89 2 2 2h16c1.11 0 2-.89 2-2V8c0-1.11-.89-2-2-2zm-5-2c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zM9 4c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm11 15H4v-2h16v2zm0-5H4V8h5.08L7 10.83 8.62 12 11 8.76l1-1.36 1 1.36L15.38 12 17 10.83 14.92 8H20v6z"/></svg>';
	}

	public function getSlug(): string {
		return self::SLUG;
	}

	public function getGroup(): string {
		return self::GROUP_PRICING;
	}
}
