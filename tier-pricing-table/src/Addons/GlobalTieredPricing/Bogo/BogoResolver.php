<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Bogo;

use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRulesRepository;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscountResolver;
use TierPricingTable\TierPricingTablePlugin;
use WC_Cart;
use WC_Product;
use WP_User;

/**
 * What the offers (BOGO & gifts) give a cart: the free items each offer earns from the paid lines, and what is
 * left to earn the next ones. Every offer that matches the customer and counts a paid line applies, each on its
 * own; the free lines never count.
 *
 * A "quantity" offer counts the items of the lines matching its products. With the same product as the reward it
 * counts per product (the variations of a product together) and gives the free items of the cheapest variation in
 * the cart; once per order it rewards the product whose free item costs least. With a chosen product as the reward
 * it counts all matching lines together. An "amount" offer counts the amount of the matching lines (after tiered
 * prices, with or without tax as the cart rules count it) and gives the gift of the highest tier reached.
 */
class BogoResolver {

	/**
	 * Offers handed in (tests), otherwise the offers in force.
	 *
	 * @var GlobalPricingRule[]|null
	 */
	protected $rules;

	public function __construct( ?array $rules = null ) {
		$this->rules = $rules;
	}

	/**
	 * The offers to consider, in priority order.
	 *
	 * @return GlobalPricingRule[]
	 */
	public function getRules(): array {
		return is_array( $this->rules ) ? $this->rules : GlobalPricingRulesRepository::getInstance()->getBogoRules();
	}

	/**
	 * The paid lines of a cart as the offers count them: the product, the quantity, the amount paid (see
	 * OrderDiscountResolver::linesOf(); free lines and zero-priced lines are left out).
	 *
	 * @return array<int, array{key: string, product: WC_Product, quantity: int, amount: float}>
	 */
	public static function linesOf( WC_Cart $cart ): array {
		return (array) apply_filters( 'tiered_pricing_table/bogo/lines', OrderDiscountResolver::linesOf( $cart ), $cart );
	}

	/**
	 * The free items the cart has earned.
	 *
	 * @return array<int, array{rule: GlobalPricingRule, product_id: int, quantity: int, source_key: string}>
	 */
	public function resolve( WC_Cart $cart, ?WP_User $user = null ): array {
		return $this->resolveLines( self::linesOf( $cart ), $user );
	}

	/**
	 * The free items lines earn: one entry per offer and free product. "source_key" names the paid line a free item
	 * of the same product copies (its variation attributes), empty for a chosen product.
	 *
	 * @param  array  $lines  As linesOf() returns them.
	 *
	 * @return array<int, array{rule: GlobalPricingRule, product_id: int, quantity: int, source_key: string}>
	 */
	public function resolveLines( array $lines, ?WP_User $user = null ): array {
		$user  = $user ? $user : TierPricingTablePlugin::getCurrentUser();
		$gifts = array();

		if ( ! $lines ) {
			return $gifts;
		}

		foreach ( $this->getRules() as $rule ) {
			if ( ! $rule->isBogoRule() || ! $rule->matchesUser( $user ) ) {
				continue;
			}

			$counted = self::countedLines( $rule, $lines );

			if ( ! $counted ) {
				continue;
			}

			$earned = $rule->isBogoAmountTrigger() ? self::amountGifts( $rule, $counted ) : self::quantityGifts( $rule, $counted );

			foreach ( $earned as $gift ) {
				$gifts[] = $gift;
			}
		}

		return (array) apply_filters( 'tiered_pricing_table/bogo/gifts', $gifts, $lines, $user );
	}

	/**
	 * What is left to earn each offer's next free items, for the progress messages: one entry per offer that
	 * matches the customer and counts a paid line, and can still give more.
	 *
	 * @param  array  $lines  As linesOf() returns them.
	 *
	 * @return array<int, array{rule: GlobalPricingRule, remaining: float|int, basis: string, quantity: int, product_id: int}>
	 */
	public function progressForLines( array $lines, ?WP_User $user = null ): array {
		$user     = $user ? $user : TierPricingTablePlugin::getCurrentUser();
		$progress = array();

		foreach ( $this->getRules() as $rule ) {
			if ( ! $rule->isBogoRule() || ! $rule->matchesUser( $user ) ) {
				continue;
			}

			$counted = self::countedLines( $rule, $lines );

			if ( ! $counted ) {
				continue;
			}

			$next = $rule->isBogoAmountTrigger() ? self::nextAmountGift( $rule, $counted ) : self::nextQuantityGift( $rule, $counted );

			if ( $next ) {
				$progress[] = array_merge( array( 'rule' => $rule ), $next );
			}
		}

		return (array) apply_filters( 'tiered_pricing_table/bogo/progress', $progress, $lines, $user );
	}

	/**
	 * The lines an offer counts: those matching its products (every line without product conditions).
	 */
	public static function countedLines( GlobalPricingRule $rule, array $lines ): array {
		return array_values( array_filter( $lines, function ( array $line ) use ( $rule ) {
			return $line['product'] instanceof WC_Product && (int) $line['quantity'] > 0 && $rule->matchesProduct( $line['product'] );
		} ) );
	}

	/**
	 * Free items for a bought quantity: once ("buy 2, get 1") or for every bought quantity ("buy 4, get 2").
	 */
	public static function rewardedUnits( int $bought, int $buy, int $get, bool $repeat ): int {
		if ( $buy < 1 || $get < 1 || $bought < $buy ) {
			return 0;
		}

		$sets = $repeat ? intdiv( $bought, $buy ) : 1;

		return $sets * $get;
	}

	/**
	 * The lines of one product (variations together), by parent id.
	 *
	 * @return array<int, array<int, array>>
	 */
	protected static function byProduct( array $lines ): array {
		$groups = array();

		foreach ( $lines as $line ) {
			$product  = $line['product'];
			$parentId = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();

			$groups[ $parentId ][] = $line;
		}

		return $groups;
	}

	/**
	 * The line of a group whose unit costs least (the first one on a tie).
	 */
	protected static function cheapestLine( array $lines ): array {
		$cheapest = null;

		foreach ( $lines as $line ) {
			$unit = (float) $line['amount'] / max( 1, (int) $line['quantity'] );

			if ( null === $cheapest || $unit < $cheapest['unit'] ) {
				$cheapest = array( 'unit' => $unit, 'line' => $line );
			}
		}

		return $cheapest['line'];
	}

	protected static function boughtOf( array $lines ): int {
		return (int) array_sum( array_map( function ( array $line ) {
			return (int) $line['quantity'];
		}, $lines ) );
	}

	protected static function quantityGifts( GlobalPricingRule $rule, array $counted ): array {
		$buy    = (int) $rule->getBogoBuy();
		$get    = (int) $rule->getBogoGet();
		$repeat = $rule->isBogoRepeat();
		$limit  = $repeat ? $rule->getBogoLimit() : null;

		if ( $buy < 1 || $get < 1 ) {
			return array();
		}

		// a chosen product: every counted item counts towards it
		if ( 'product' === $rule->getBogoReward() ) {
			$units = self::rewardedUnits( self::boughtOf( $counted ), $buy, $get, $repeat );
			$units = null === $limit ? $units : min( $units, $limit );

			if ( $units < 1 || $rule->getBogoRewardProduct() < 1 ) {
				return array();
			}

			return array( array( 'rule' => $rule, 'product_id' => $rule->getBogoRewardProduct(), 'quantity' => $units, 'source_key' => '' ) );
		}

		// the same product: per product, the free items of its cheapest variation in the cart
		$candidates = array();

		foreach ( self::byProduct( $counted ) as $group ) {
			$units = self::rewardedUnits( self::boughtOf( $group ), $buy, $get, $repeat );

			if ( $units < 1 ) {
				continue;
			}

			$line = self::cheapestLine( $group );

			$candidates[] = array(
				'unit'  => (float) $line['amount'] / max( 1, (int) $line['quantity'] ),
				'gift'  => array( 'rule' => $rule, 'product_id' => (int) $line['product']->get_id(), 'quantity' => $units, 'source_key' => (string) $line['key'] ),
			);
		}

		if ( ! $candidates ) {
			return array();
		}

		// the cheapest free items first: once per order that is the one reward, and a limit cuts the dearest ones
		usort( $candidates, function ( array $a, array $b ) {
			return $a['unit'] <=> $b['unit'];
		} );

		if ( ! $repeat ) {
			return array( $candidates[0]['gift'] );
		}

		$gifts = array();
		$left  = $limit;

		foreach ( $candidates as $candidate ) {
			$gift = $candidate['gift'];

			if ( null !== $left ) {
				if ( $left < 1 ) {
					break;
				}

				$gift['quantity'] = min( $gift['quantity'], $left );
				$left            -= $gift['quantity'];
			}

			$gifts[] = $gift;
		}

		return $gifts;
	}

	/**
	 * The counted amount of the lines, rounded as prices are.
	 */
	protected static function amountOf( array $lines ): float {
		return round( (float) array_sum( array_map( function ( array $line ) {
			return (float) $line['amount'];
		}, $lines ) ), wc_get_price_decimals() );
	}

	/**
	 * The tier the amount reaches (the highest), or null.
	 */
	public static function reachedTier( GlobalPricingRule $rule, float $amount ): ?array {
		$reached = null;

		foreach ( $rule->getBogoTiers() as $tier ) {
			if ( $amount + 0.00001 >= (float) $tier['from'] ) {
				$reached = $tier;
			}
		}

		return $reached;
	}

	protected static function amountGifts( GlobalPricingRule $rule, array $counted ): array {
		$tier = self::reachedTier( $rule, self::amountOf( $counted ) );

		if ( ! $tier ) {
			return array();
		}

		return array( array( 'rule' => $rule, 'product_id' => (int) $tier['product'], 'quantity' => (int) $tier['quantity'], 'source_key' => '' ) );
	}

	protected static function nextAmountGift( GlobalPricingRule $rule, array $counted ): ?array {
		$amount = self::amountOf( $counted );

		foreach ( $rule->getBogoTiers() as $tier ) {
			if ( $amount + 0.00001 < (float) $tier['from'] ) {
				return array(
					'remaining'  => round( (float) $tier['from'] - $amount, wc_get_price_decimals() ),
					'basis'      => 'amount',
					'quantity'   => (int) $tier['quantity'],
					'product_id' => (int) $tier['product'],
				);
			}
		}

		return null;
	}

	protected static function nextQuantityGift( GlobalPricingRule $rule, array $counted ): ?array {
		$buy    = (int) $rule->getBogoBuy();
		$get    = (int) $rule->getBogoGet();
		$repeat = $rule->isBogoRepeat();
		$limit  = $repeat ? $rule->getBogoLimit() : null;

		if ( $buy < 1 || $get < 1 ) {
			return null;
		}

		$sameProduct = 'same' === $rule->getBogoReward();
		// the same product counts per product: the progress follows the product closest to its next free items
		$groups = $sameProduct ? array_values( self::byProduct( $counted ) ) : array( $counted );
		$given  = 0;
		$best   = null;

		foreach ( $groups as $group ) {
			$bought = self::boughtOf( $group );
			$given += self::rewardedUnits( $bought, $buy, $get, $repeat );

			if ( ! $repeat && $bought >= $buy ) {
				continue;
			}

			$remaining = $buy - ( $bought % $buy );

			if ( null === $best || $remaining < $best['remaining'] ) {
				$best = array(
					'remaining'  => $remaining,
					'product_id' => $sameProduct ? (int) self::cheapestLine( $group )['product']->get_id() : (int) $rule->getBogoRewardProduct(),
				);
			}
		}

		// once per order: nothing more to earn after the first reward; with a limit, nothing past it
		if ( ! $best || ( ! $repeat && $given > 0 ) || ( null !== $limit && $given >= $limit ) ) {
			return null;
		}

		return array(
			'remaining'  => (int) $best['remaining'],
			'basis'      => 'quantity',
			'quantity'   => null === $limit ? $get : min( $get, $limit - $given ),
			'product_id' => $best['product_id'],
		);
	}
}
