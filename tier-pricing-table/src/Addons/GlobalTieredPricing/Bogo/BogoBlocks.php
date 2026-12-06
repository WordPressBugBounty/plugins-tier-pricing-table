<?php namespace TierPricingTable\Addons\GlobalTieredPricing\Bogo;

use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\TierPricingTablePlugin;

/**
 * The offers in the Cart and Checkout blocks. The Store API marks each free line (extensions → tiered-pricing-bogo
 * → gift) and carries the progress messages of the cart; a small script shows the messages as notices of the Cart
 * block and keeps the blocks' "was removed from your cart" and "quantity was changed" notices away from free lines,
 * which the offers add and remove on their own.
 */
class BogoBlocks {

	use ServiceContainerTrait;

	/**
	 * The Store API namespace of the offer data.
	 */
	const STORE_API_NAMESPACE = 'tiered-pricing-bogo';

	/**
	 * @var BogoMessages
	 */
	protected $messages;

	public function __construct( BogoMessages $messages ) {
		$this->messages = $messages;

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->registerStoreApiData();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'registerStoreApiData' ) );
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueueScript' ) );
	}

	public function registerStoreApiData() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data( array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
			'namespace'       => self::STORE_API_NAMESPACE,
			'data_callback'   => function () {
				return array( 'messages' => array_values( $this->messages->getMessages( null, false ) ) );
			},
			'schema_callback' => function () {
				return array(
					'messages' => array(
						'description' => __( 'What is left to get the free items of the offers.', 'tier-pricing-table' ),
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				);
			},
			'schema_type'     => ARRAY_A,
		) );

		woocommerce_store_api_register_endpoint_data( array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER,
			'namespace'       => self::STORE_API_NAMESPACE,
			'data_callback'   => function ( $item ) {
				return array( 'gift' => GiftLines::isGift( $item ) );
			},
			'schema_callback' => function () {
				return array(
					'gift' => array(
						'description' => __( 'Whether the line is a free item of an offer.', 'tier-pricing-table' ),
						'type'        => 'boolean',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				);
			},
			'schema_type'     => ARRAY_A,
		) );
	}

	/**
	 * Only on a page that holds the Cart or the Checkout block, and only while offers are in force.
	 */
	public function enqueueScript() {
		if ( ! is_singular() || ! function_exists( 'has_block' ) || ! ( has_block( 'woocommerce/cart' ) || has_block( 'woocommerce/checkout' ) ) ) {
			return;
		}

		if ( ! ( new BogoResolver() )->getRules() ) {
			return;
		}

		$handle = 'tiered-pricing-table-bogo-blocks';

		wp_enqueue_script( $handle, $this->getContainer()->getFileManager()->locateJSAsset( 'frontend/bogo-blocks' ), array( 'wp-data', 'wp-hooks', 'wp-notices' ), TierPricingTablePlugin::VERSION, true );
		wp_localize_script( $handle, 'tieredPricingBogo', array( 'namespace' => self::STORE_API_NAMESPACE ) );
	}
}
