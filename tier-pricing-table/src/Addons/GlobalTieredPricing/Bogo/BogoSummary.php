<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Bogo;

use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscount;
use WC_Product;

/**
 * An offer in words, as plain text: "Buy 2, get 1 free", "Buy 3, get 1 × Tote bag free", "Spend $50, get 1 × Tote
 * bag free". The rules list, the Pricing test and the free line's default label use it.
 */
class BogoSummary {

	/**
	 * The product's name, or "(deleted product)".
	 */
	public static function productName( int $productId ): string {
		$product = $productId > 0 ? wc_get_product( $productId ) : null;

		return $product instanceof WC_Product ? html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ) : __( '(deleted product)', 'tier-pricing-table' );
	}

	/**
	 * "1 × Tote bag".
	 */
	public static function gift( int $quantity, int $productId ): string {
		/* translators: 1: quantity, 2: product name */
		return sprintf( __( '%1$s × %2$s', 'tier-pricing-table' ), number_format_i18n( $quantity ), self::productName( $productId ) );
	}

	/**
	 * One gift tier: "Spend $50.00, get 1 × Tote bag free", or "1 × Tote bag free with every order" from zero.
	 *
	 * @param  array{from: float, product: int, quantity: int}  $tier
	 */
	public static function describeTier( array $tier ): string {
		return (float) $tier['from'] > 0
			/* translators: 1: amount, 2: the gift, e.g. "1 × Tote bag" */
			? sprintf( __( 'Spend %1$s, get %2$s free', 'tier-pricing-table' ), OrderDiscount::plainPrice( (float) $tier['from'] ), self::gift( (int) $tier['quantity'], (int) $tier['product'] ) )
			/* translators: %s: the gift, e.g. "1 × Tote bag" */
			: sprintf( __( '%s free with every order', 'tier-pricing-table' ), self::gift( (int) $tier['quantity'], (int) $tier['product'] ) );
	}

	/**
	 * What a free line of the offer says: the offer, or for gift tiers the tier that gives this product.
	 */
	public static function describeFor( GlobalPricingRule $rule, int $productId ): string {
		if ( $rule->isBogoAmountTrigger() && count( $rule->getBogoTiers() ) > 1 ) {
			$match = null;

			foreach ( $rule->getBogoTiers() as $tier ) {
				if ( (int) $tier['product'] === $productId ) {
					$match = $tier;
				}
			}

			if ( $match ) {
				return self::describeTier( $match );
			}
		}

		return self::describe( $rule );
	}

	public static function describe( GlobalPricingRule $rule ): string {
		if ( $rule->isBogoAmountTrigger() ) {
			$tiers = $rule->getBogoTiers();

			if ( ! $tiers ) {
				return '';
			}

			if ( 1 === count( $tiers ) ) {
				return self::describeTier( $tiers[0] );
			}

			$parts = array_map( function ( array $tier ) {
				/* translators: 1: amount, 2: the gift, e.g. "1 × Tote bag" */
				return sprintf( __( 'from %1$s: %2$s', 'tier-pricing-table' ), OrderDiscount::plainPrice( (float) $tier['from'] ), self::gift( (int) $tier['quantity'], (int) $tier['product'] ) );
			}, $tiers );

			/* translators: %s: the tiers, e.g. "from $50: 1 × Tote bag; from $100: 1 × Mug" */
			return sprintf( __( 'Free gifts %s', 'tier-pricing-table' ), implode( '; ', $parts ) );
		}

		$buy = (int) $rule->getBogoBuy();
		$get = (int) $rule->getBogoGet();

		if ( $buy < 1 || $get < 1 ) {
			return '';
		}

		$text = 'product' === $rule->getBogoReward()
			/* translators: 1: items to buy, 2: the gift, e.g. "1 × Tote bag" */
			? sprintf( __( 'Buy %1$s, get %2$s free', 'tier-pricing-table' ), number_format_i18n( $buy ), self::gift( $get, $rule->getBogoRewardProduct() ) )
			/* translators: 1: items to buy, 2: free items */
			: sprintf( __( 'Buy %1$s, get %2$s free', 'tier-pricing-table' ), number_format_i18n( $buy ), number_format_i18n( $get ) );

		if ( $rule->isBogoRepeat() ) {
			/* translators: 1: the offer, e.g. "Buy 2, get 1 free", 2: items to buy */
			$text = sprintf( __( '%1$s, for every %2$s bought', 'tier-pricing-table' ), $text, number_format_i18n( $buy ) );

			if ( $rule->getBogoLimit() ) {
				/* translators: 1: the offer, e.g. "Buy 2, get 1 free, for every 2 bought", 2: most free items per order */
				$text = sprintf( __( '%1$s (up to %2$s free per order)', 'tier-pricing-table' ), $text, number_format_i18n( (int) $rule->getBogoLimit() ) );
			}
		}

		return $text;
	}
}
