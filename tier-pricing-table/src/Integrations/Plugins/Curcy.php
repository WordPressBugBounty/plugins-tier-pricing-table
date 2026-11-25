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
		// Amount-off tiers are stored in the base currency: convert the amounts, the product price is converted by CURCY.
		add_filter( 'tiered_pricing_table/price/pricing_rule', function ( PricingRule $pricingRule ) {
			if ( $pricingRule->isAmount() && function_exists( 'wmc_get_price' ) ) {
				$pricingRule->setRules( array_map( 'wmc_get_price', $pricingRule->getRules() ) );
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
				
				if ( $price ) {
					return PriceManager::getPriceByRules( $totalQuantity, $cartItem['data']->get_id(), 'edit', 'cart',
						false );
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
