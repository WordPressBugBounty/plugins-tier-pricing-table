<?php namespace TierPricingTable\Integrations\Plugins;

use TierPricingTable\PriceManager;
use TierPricingTable\PricingRule;

class Curcy extends PluginIntegrationAbstract {

	public function getPluginFolders(): array {
		return array( 'woo-multi-currency', 'woocommerce-multi-currency', 'curcy-multi-currency', 'woo-multi-currency-pro' );
	}

	protected function isPluginLoaded(): bool {
		return defined( 'WOOMULTI_CURRENCY_F_VERSION' ) || defined( 'WOOMULTI_CURRENCY_VERSION' ) || class_exists( 'WOOMULTI_CURRENCY', false );
	}

	public function run() {
		// CURCY converts the product price at priority 99, hooked before this plugin's role, customer and rule prices
		// (also at 99): those would replace the converted price unconverted. Put them in first.
		add_filter( 'tiered_pricing_table/services/regular_pricing/priority', function () {
			return 98;
		} );

		// Amount-off tiers are stored in the base currency: convert the amounts, the product price is converted by CURCY.
		// The cart starts from the amounts as stored (see below).
		add_filter( 'tiered_pricing_table/price/pricing_rule', function ( PricingRule $pricingRule ) {
			if ( $pricingRule->isAmount() && function_exists( 'wmc_get_price' ) ) {
				$pricingRule->convertRules( 'wmc_get_price' );
			}
			
			return $pricingRule;
		}, 9999 );
		
		add_filter( 'tiered_pricing_table/price/price_by_rules',
			function ( $productPrice, $quantity, $productId, $context, $place, PricingRule $pricingRule ) {
				
				if ( ! function_exists( 'wmc_get_price' ) ) {
					return $productPrice;
				}
				
				if ( $pricingRule->isPercentage() || $pricingRule->isAmount() ) {
					return $productPrice;
				}
				
				if ( $productPrice && 'view' === $context ) {
					return wmc_get_price( $productPrice );
				}
				
				return $productPrice;
				
			}, 10, 10 );
		
		add_filter( 'tiered_pricing_table/cart/product_cart_price',
			function ( $price, $cartItem, $cartItemKey, $totalQuantity ) {
				
				if ( ! function_exists( 'wmc_get_price' ) ) {
					return $price;
				}
				
				// The cart price in the base currency ("edit" context), CURCY converts it. So the amounts off are
				// the stored ones too: the converted amounts would be converted a second time.
				if ( $price ) {
					$productId = $cartItem['data']->get_id();

					return PriceManager::getPriceByRules( $totalQuantity, $productId, 'edit', 'cart', false,
						PriceManager::getPricingRule( $productId )->getInStoreCurrency() );
				}
				
				return $price;
			}, 10, 4 );
		
		add_filter( 'tiered_pricing_table/cart/recalculate_cart_item_subtotal', function ( $state ) {
			if ( function_exists( 'wmc_get_price' ) ) {
				return false;
			}
			
			return $state;
		} );
		
		// Add currency dependency to variable product price
		add_filter( 'woocommerce_get_variation_prices_hash', function ( $hash ) {
			
			if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Data' ) ) {
				return $hash;
			}
			
			$setting = \WOOMULTI_CURRENCY_F_Data::get_ins();
			
			$hash[] = $setting->get_current_currency();
			
			return $hash;
		}, 10, 2 );
	}
	
	public function getTitle(): string {
		return  'CURCY Multicurrency';
	}
	
	public function getIconURL(): string {
		return $this->getContainer()->getFileManager()->locateAsset( 'admin/integrations/curcy-icon.png' );
	}
	
	public function getAuthorURL(): string {
		return 'https://ru.wordpress.org/plugins/woo-multi-currency/';
	}
	
	public function getDescription(): string {
		return __( 'Convert and display tiered pricing correctly when using the CURCY multicurrency plugin.', 'tier-pricing-table' );
	}
	
	public function getSlug(): string {
		return 'curcy';
	}
	
	public function getIntegrationCategory(): string {
		return 'multicurrency';
	}
	
	protected function isActiveByDefault(): bool {
		return true;
	}
}
