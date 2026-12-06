<?php namespace TierPricingTable\Addons\GlobalTieredPricing;

use TierPricingTable\Settings\Settings;

use TierPricingTable\Addons\GlobalTieredPricing\Bogo\GiftLines;
use TierPricingTable\Addons\AbstractAddon;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalRulesIndex;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;

class GlobalTieredPricingAddon extends AbstractAddon {
	
	/**
	 * The module's slug, kept from when it held every rule type (the stored on/off choice stays valid).
	 */
	const SLUG = 'global-tier-pricing';
	
	public function getName(): string {
		return __( 'Product pricing rules', 'tier-pricing-table' );
	}
	
	public function __construct() {
		parent::__construct();

		GlobalPricingRule::setKindEnabled( GlobalPricingRule::KIND_PRODUCT, $this->isEnabled() );

		// the cached list of rule ids follows every change of the rules, also while the module is off
		GlobalRulesIndex::watch( GlobalTieredPricingCPT::SLUG );
		foreach ( array( $this->getSlug(), 'cart-rules', 'bogo-gifts' ) as $module ) {
			add_action( 'update_option_' . Settings::SETTINGS_PREFIX . '_addon_' . $module, array( GlobalRulesIndex::class, 'clear' ) );
		}

		// while the BOGO & gifts module is off no offer gives anything: free lines left in a cart go, rather than turn
		// into paid lines the customer cannot change
		add_action( 'woocommerce_cart_loaded_from_session', function ( $cart ) {
			if ( ! GiftLines::isActive() && $cart instanceof \WC_Cart ) {
				GiftLines::removeAll( $cart );
			}
		}, 20 );

		// "Order again" keeps a free line marked as one whether the module is on or not: on, the offers decide; off,
		// the cleanup above removes it, so a once free item never comes back as a paid line
		add_filter( 'woocommerce_order_again_cart_item_data', array( GiftLines::class, 'orderAgainItemData' ), 10, 2 );
	}

	/**
	 * Product prices from rules: the rules screen (shared with cart rules and offers, PricingRulesCore) and the
	 * pricing of products by the product rules in force.
	 */
	public function run() {
		
		PricingRulesCore::boot();
		
		// Enable pricing service
		add_filter( 'tiered_pricing_table/services/pricing_service_enabled', '__return_true' );

		// any product may get tiers while active pricing rules exist
		add_filter( 'tiered_pricing_table/price/store_has_tiered_prices', function ( $has ) {
			return $has || (bool) GlobalRulesIndex::getIds( GlobalTieredPricingCPT::SLUG );
		} );

		new GlobalTieredPricingCartManager();
		new PricingService();
		
		add_action( 'tiered_pricing_table/admin/pricing_tab_end', array(
			$this,
			'showMessageOnProductsTieredPricingTab',
		), 999 );
		
		// The set of rules in force changes with schedules and priorities, so cached prices must change with it:
		// WooCommerce's variable price ranges and the plugin's own product data are keyed by this fingerprint.
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $hash ) {
			if ( is_array( $hash ) ) {
				$hash[] = 'tpt-rules:' . self::getActiveRulesFingerprint();
			}
			
			return $hash;
		} );
		
		add_filter( 'tiered_pricing_table/cache/product_cache_key_salt', function ( $salt ) {
			return $salt . '|rules:' . self::getActiveRulesFingerprint();
		} );
		
		// a customer a rule in force names (included or excluded) can see other prices than the rest of their role
		add_filter( 'tiered_pricing_table/cache/customer_specific_prices', function ( $specific, $userId ) {
			return $specific || self::isCustomerNamed( (int) $userId );
		}, 10, 2 );
	}
	
	/**
	 * The rules in force right now with their priorities, as one string.
	 */
	public static function getActiveRulesFingerprint(): string {
		// asked for every variation price hash: worked out again only when the rules in force change
		static $rulesSeen = null, $fingerprint = '';

		$rules = GlobalTieredPricingCPT::getGlobalRules();

		if ( $rules !== $rulesSeen ) {
			$rulesSeen   = $rules;
			$fingerprint = implode( ',', array_map( function ( GlobalPricingRule $rule ) {
				return $rule->getId() . ':' . $rule->getPriority();
			}, $rules ) );
		}

		return $fingerprint;
	}
	
	/**
	 * Whether a pricing rule in force names the customer among its customers or its excluded customers. Cart
	 * rules and offers change the cart only, which is not cached.
	 *
	 * @param  int  $userId
	 * @param  GlobalPricingRule[]|null  $rules  The rules to look in; the rules in force when null.
	 */
	public static function isCustomerNamed( int $userId, ?array $rules = null ): bool {
		if ( $userId < 1 ) {
			return false;
		}

		// the rules in force: the people they name, collected once while those rules stay the same
		if ( null === $rules ) {
			static $rulesSeen = null, $named = array();

			$rules = GlobalTieredPricingCPT::getGlobalRules();

			if ( $rules !== $rulesSeen ) {
				$rulesSeen = $rules;
				$named     = array();

				foreach ( $rules as $rule ) {
					if ( $rule->isProductRule() ) {
						foreach ( array_merge( (array) $rule->getIncludedUsers(), (array) $rule->getExcludedUsers() ) as $id ) {
							$named[ (int) $id ] = true;
						}
					}
				}
			}

			return isset( $named[ $userId ] );
		}

		foreach ( $rules as $rule ) {
			if ( ! $rule->isProductRule() ) {
				continue;
			}
			
			foreach ( array( $rule->getIncludedUsers(), $rule->getExcludedUsers() ) as $users ) {
				if ( in_array( $userId, array_map( 'intval', (array) $users ), true ) ) {
					return true;
				}
			}
		}
		
		return false;
	}
	
	public function showMessageOnProductsTieredPricingTab() {
		$globalRules = GlobalTieredPricingCPT::getGlobalRules( false );
		
		if ( empty( $globalRules ) ) {
			$this->getContainer()->getFileManager()->includeTemplate( 'addons/global-rules/tiered-pricing-tab.php' );
		}
	}
	
	public function getDescription(): string {
		return __( 'Price whole categories, tags or brands at once, by role or customer. Under WooCommerce → Pricing rules, next to cart rules and BOGO offers.', 'tier-pricing-table' );
	}
	
	public function getIcon(): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.95-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/></svg>';
	}
	
	public function getSlug(): string {
		return self::SLUG;
	}

	public function getGroup(): string {
		return self::GROUP_PRICING;
	}
}
