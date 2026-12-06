<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Bogo;

use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderDiscount;
use TierPricingTable\Core\ServiceContainerTrait;
use WC_Cart;

/**
 * What is left to earn an offer's free items, told in the cart: "Buy 1 more Hoodie to get 1 free", "Add $20.00 more
 * to get 1 × Tote bag free". A row under the order total of the cart and the checkout and a line in the mini cart;
 * the Cart block shows them as notices (BogoBlocks). Offers show it when their "progress" option is on.
 */
class BogoMessages {

	use ServiceContainerTrait;

	/**
	 * @var BogoResolver
	 */
	protected $resolver;

	public function __construct( ?BogoResolver $resolver = null ) {
		$this->resolver = $resolver ? $resolver : new BogoResolver();

		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'renderRows' ), 12 );
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'renderRows' ), 12 );
		add_action( 'woocommerce_widget_shopping_cart_before_buttons', array( $this, 'renderNotices' ), 12 );
	}

	/**
	 * The messages for a cart, one per offer that can still give more and shows its progress.
	 *
	 * @param  bool  $html  Prices as HTML (classic pages) or as plain text (the Cart block).
	 *
	 * @return string[]
	 */
	public function getMessages( $cart = null, bool $html = true ): array {
		$cart = $cart instanceof WC_Cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );

		if ( ! $cart instanceof WC_Cart || $cart->is_empty() ) {
			return array();
		}

		$rules = array_filter( $this->resolver->getRules(), function ( $rule ) {
			return $rule->showsBogoProgress();
		} );

		if ( ! $rules ) {
			return array();
		}

		$messages = array();

		foreach ( ( new BogoResolver( array_values( $rules ) ) )->progressForLines( BogoResolver::linesOf( $cart ) ) as $progress ) {
			$progress = self::withinStock( $progress, $cart );

			if ( ! $progress ) {
				continue;
			}

			$message = self::messageFor( $progress, $html );

			if ( '' !== $message ) {
				$messages[] = $message;
			}
		}

		return (array) apply_filters( 'tiered_pricing_table/bogo/messages', $messages, $cart, $html );
	}

	/**
	 * A message promises only what the store can give: none for a free item that cannot be given (deleted, not
	 * published, not for sale, out of stock), and no more free items than the stock leaves once the customer has
	 * bought what the message asks for (more of the same product counts against its own stock).
	 *
	 * @param  array{rule: \TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule, remaining: float|int, basis: string, quantity: int, product_id: int}  $progress
	 */
	public static function withinStock( array $progress, WC_Cart $cart ): ?array {
		$product = wc_get_product( (int) $progress['product_id'] );

		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$morePaid = 'quantity' === $progress['basis'] && 'same' === $progress['rule']->getBogoReward() ? (int) $progress['remaining'] : 0;
		$left     = GiftLines::unitsLeftToGive( $product, $cart, $morePaid );

		if ( $left < 1 ) {
			return null;
		}

		$progress['quantity'] = min( (int) $progress['quantity'], $left );

		return $progress;
	}

	/**
	 * One message: the items or the amount still missing, and the free items they bring.
	 *
	 * @param  array{rule: \TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule, remaining: float|int, basis: string, quantity: int, product_id: int}  $progress
	 */
	public static function messageFor( array $progress, bool $html = true ): string {
		$rule     = $progress['rule'];
		$quantity = (int) $progress['quantity'];
		$name     = BogoSummary::productName( (int) $progress['product_id'] );
		$escape   = function ( string $text ) use ( $html ): string {
			return $html ? esc_html( $text ) : $text;
		};

		if ( 'amount' === $progress['basis'] ) {
			$amount = $html ? wc_price( (float) $progress['remaining'] ) : OrderDiscount::plainPrice( (float) $progress['remaining'] );

			/* translators: 1: amount, 2: the gift, e.g. "1 × Tote bag" */
			$message = sprintf( $escape( __( 'Add %1$s more to get %2$s free', 'tier-pricing-table' ) ), $amount, $escape( BogoSummary::gift( $quantity, (int) $progress['product_id'] ) ) );
		} elseif ( 'same' === $rule->getBogoReward() ) {
			/* translators: 1: number of items, 2: product name, 3: free items */
			$message = $escape( sprintf( _n( 'Buy %1$s more %2$s to get %3$s free', 'Buy %1$s more %2$s to get %3$s free', (int) $progress['remaining'], 'tier-pricing-table' ), number_format_i18n( (int) $progress['remaining'] ), $name, number_format_i18n( $quantity ) ) );
		} else {
			/* translators: 1: number of items, 2: the gift, e.g. "1 × Tote bag" */
			$message = $escape( sprintf( _n( 'Buy %1$s more item to get %2$s free', 'Buy %1$s more items to get %2$s free', (int) $progress['remaining'], 'tier-pricing-table' ), number_format_i18n( (int) $progress['remaining'] ), BogoSummary::gift( $quantity, (int) $progress['product_id'] ) ) );
		}

		return (string) apply_filters( 'tiered_pricing_table/bogo/message', $message, $progress, $html );
	}

	/**
	 * Rows under the order total of the cart totals and the checkout order review.
	 */
	public function renderRows() {
		foreach ( $this->getMessages() as $message ) {
			$this->getContainer()->getFileManager()->includeTemplate( 'addons/global-rules/order-discount-nudge-row.php', array( 'message' => $message ) );
		}
	}

	/**
	 * Lines above the mini cart's buttons.
	 */
	public function renderNotices() {
		foreach ( $this->getMessages() as $message ) {
			$this->getContainer()->getFileManager()->includeTemplate( 'addons/global-rules/order-discount-nudge-notice.php', array( 'message' => $message ) );
		}
	}
}
