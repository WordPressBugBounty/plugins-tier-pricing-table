<?php namespace TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts;

/**
 * The order discount in the Cart and Checkout blocks. The blocks show a coupon by its code where the classic cart shows
 * the rule's label: the Store API carries the code and the label of the applied discount with the cart (extensions →
 * tiered-pricing-order-discount → discounts), and a small script loaded with the blocks puts the label on the
 * discount through the blocks' "coupons" filter. The blocks give every coupon a remove button, with no way to leave it
 * out for one coupon; for the order discount it changes nothing (the cart applies the discount again), so the script
 * keeps the blocks' "has been removed" notice away from it.
 */
class OrderDiscountBlocks {

	/**
	 * The Store API namespace of the order discount data.
	 */
	const STORE_API_NAMESPACE = 'tiered-pricing-order-discount';

	/**
	 * Knows the discount applied in this calculation.
	 *
	 * @var OrderDiscountCoupon
	 */
	protected $coupon;

	public function __construct( OrderDiscountCoupon $coupon ) {
		$this->coupon = $coupon;

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->registerStoreApiData();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'registerStoreApiData' ) );
		}

		// the script is a dependency of the blocks' own scripts: it loads only where they do, and before they render
		add_action( 'woocommerce_blocks_cart_block_registration', array( $this, 'registerIntegration' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'registerIntegration' ) );
	}

	public function registerStoreApiData() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data( array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
			'namespace'       => self::STORE_API_NAMESPACE,
			'data_callback'   => array( $this, 'getStoreApiData' ),
			'schema_callback' => function () {
				return array(
					'discounts' => array(
						'description' => __( 'The cart rule discount applied to the cart: its coupon code and the label of its line.', 'tier-pricing-table' ),
						'type'        => 'array',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'code'  => array( 'type' => 'string' ),
								'label' => array( 'type' => 'string' ),
							),
						),
					),
				);
			},
			'schema_type'     => ARRAY_A,
		) );
	}

	/**
	 * The discount applied when the cart was calculated for this response, with the label the classic cart prints.
	 */
	public function getStoreApiData(): array {
		$discount = $this->coupon->getApplied();

		return array(
			'discounts' => $discount ? array( array( 'code' => $discount->getCode(), 'label' => $discount->getLabel() ) ) : array(),
		);
	}

	/**
	 * Registers the script with the Cart block and the Checkout block.
	 *
	 * @param  mixed  $registry  The block's IntegrationRegistry.
	 */
	public function registerIntegration( $registry ) {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) || $registry->is_registered( OrderDiscountBlocksIntegration::NAME ) ) {
			return;
		}

		$registry->register( new OrderDiscountBlocksIntegration() );
	}
}
