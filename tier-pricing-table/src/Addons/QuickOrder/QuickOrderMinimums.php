<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Addons\GlobalTieredPricing\Bogo\GiftLines;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscountCartService;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscountResolver;
use TierPricingTable\PriceManager;
use TierPricingTable\PricingRule;
use TierPricingTable\TierPricingTablePlugin;
use WC_Cart;
use WC_Product;
use WP_User;

/**
 * The minimums that count several lines together, which the cart checks before the checkout:
 *
 * - an order rule's minimum quantity: every line the rule covers (all lines for a rule without product
 *   conditions), counted as the cart counts them (lines with a price);
 * - a variable product's minimum "in any mix of options": the variations of that product together.
 *
 * The form gets them per item, with what the cart already holds, so it can show how many more reach them.
 */
class QuickOrderMinimums {

	const TYPE_ORDER   = 'order';
	const TYPE_PRODUCT = 'product';

	/**
	 * @var OrderDiscountResolver|null
	 */
	protected $resolver;

	/**
	 * @var WC_Cart|null
	 */
	protected $cart;

	/**
	 * @var WP_User|null
	 */
	protected $user;

	/**
	 * The order rules with a minimum quantity that cover this customer; null until read.
	 *
	 * @var GlobalPricingRule[]|null
	 */
	protected $rules;

	/**
	 * The cart as the order rules count it; null until read.
	 *
	 * @var array|null
	 */
	protected $lines;

	/**
	 * Items in the cart by parent product id; null until read.
	 *
	 * @var array<int, int>|null
	 */
	protected $parentQuantities;

	public function __construct( ?OrderDiscountResolver $resolver = null, ?WC_Cart $cart = null, ?WP_User $user = null ) {
		$this->resolver = $resolver;
		$this->cart     = $cart;
		$this->user     = $user;
	}

	/**
	 * The minimums an item counts towards.
	 *
	 * @return array<int, array{key: string, type: string, minimum: int, inCart: int, name: string}>
	 */
	public function forItem( WC_Product $product, ?PricingRule $pricingRule = null ): array {
		$minimums = array();

		foreach ( $this->getRules() as $rule ) {
			if ( ! $rule->matchesProduct( $product ) ) {
				continue;
			}

			$minimums[] = array(
				'key'     => self::TYPE_ORDER . '-' . $rule->getId(),
				'type'    => self::TYPE_ORDER,
				'minimum' => (int) $rule->getEffectiveOrderMinimum()['quantity'],
				'inCart'  => $this->getRuleCartQuantity( $rule ),
				'name'    => '',
			);
		}

		$parentId = (int) $product->get_parent_id();

		if ( $parentId && $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
			$parentRule = PriceManager::getPricingRule( $parentId );

			if ( $parentRule->isMixAndMatchMinQuantity() && (int) $parentRule->getMinimum() > 1 ) {
				$minimums[] = array(
					'key'     => self::TYPE_PRODUCT . '-' . $parentId,
					'type'    => self::TYPE_PRODUCT,
					'minimum' => (int) $parentRule->getMinimum(),
					'inCart'  => $this->getParentCartQuantity( $parentId ),
					'name'    => wp_strip_all_tags( get_the_title( $parentId ) ),
				);
			}
		}

		return (array) apply_filters( 'tiered_pricing_table/quick_order/minimums', $minimums, $product );
	}

	/**
	 * What the cart holds now towards each minimum: every order rule of this customer, and the variable products
	 * named. For the form after it added lines.
	 *
	 * @param  int[]  $parentIds
	 *
	 * @return array<string, int>
	 */
	public function getCartTotals( array $parentIds ): array {
		$this->lines            = null;
		$this->parentQuantities = null;

		$totals = array();

		foreach ( $this->getRules() as $rule ) {
			$totals[ self::TYPE_ORDER . '-' . $rule->getId() ] = $this->getRuleCartQuantity( $rule );
		}

		foreach ( array_unique( array_filter( array_map( 'intval', $parentIds ) ) ) as $parentId ) {
			$totals[ self::TYPE_PRODUCT . '-' . $parentId ] = $this->getParentCartQuantity( $parentId );
		}

		return $totals;
	}

	/**
	 * The order rules with a minimum quantity for this customer. None while the order rules are off (the cart then
	 * checks no minimum order either).
	 *
	 * @return GlobalPricingRule[]
	 */
	protected function getRules(): array {
		if ( null !== $this->rules ) {
			return $this->rules;
		}

		$this->rules = array();

		if ( ! $this->resolver && ! OrderDiscountCartService::isActive() ) {
			return $this->rules;
		}

		$resolver = $this->getResolver();
		$user     = $this->user ? $this->user : TierPricingTablePlugin::getCurrentUser();

		foreach ( $resolver->getRules() as $rule ) {
			if ( (int) $rule->getEffectiveOrderMinimum()['quantity'] > 0 && $rule->matchesUser( $user ) ) {
				$this->rules[] = $rule;
			}
		}

		return $this->rules;
	}

	protected function getResolver(): OrderDiscountResolver {
		if ( ! $this->resolver ) {
			$this->resolver = new OrderDiscountResolver();
		}

		return $this->resolver;
	}

	protected function getCart(): ?WC_Cart {
		if ( $this->cart ) {
			return $this->cart;
		}

		return function_exists( 'WC' ) && WC()->cart instanceof WC_Cart ? WC()->cart : null;
	}

	/**
	 * The items of the cart an order rule counts (the cart's own count: lines with a price).
	 */
	protected function getRuleCartQuantity( GlobalPricingRule $rule ): int {
		if ( null === $this->lines ) {
			$cart        = $this->getCart();
			$this->lines = $cart ? OrderDiscountResolver::linesOf( $cart ) : array();
		}

		return $this->lines ? (int) OrderDiscountResolver::counted( $rule, $this->lines )['quantity'] : 0;
	}

	/**
	 * The items of the cart that are variations of a product (the cart's own count for "any mix of options").
	 */
	protected function getParentCartQuantity( int $parentId ): int {
		if ( null === $this->parentQuantities ) {
			$this->parentQuantities = array();
			$cart                   = $this->getCart();

			foreach ( $cart ? $cart->get_cart_contents() : array() as $cartItem ) {
				$product = $cartItem['data'] ?? null;

				if ( ! $product instanceof WC_Product || ! $product->get_parent_id() || GiftLines::isGift( $cartItem ) ) {
					continue;
				}

				$parent = (int) $product->get_parent_id();

				$this->parentQuantities[ $parent ] = ( $this->parentQuantities[ $parent ] ?? 0 ) + (int) ( $cartItem['quantity'] ?? 0 );
			}
		}

		return $this->parentQuantities[ $parentId ] ?? 0;
	}
}
