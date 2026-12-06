<?php namespace TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\TierPricingTablePlugin;

/**
 * The order discount's script in the Cart and Checkout blocks (see OrderDiscountBlocks). Made only when WooCommerce
 * registers the blocks, so its interface is loaded by then.
 */
class OrderDiscountBlocksIntegration implements IntegrationInterface {

	use ServiceContainerTrait;

	const NAME = 'tiered-pricing-order-discount';

	const HANDLE = 'tiered-pricing-table-order-discount-blocks';

	public function get_name() {
		return self::NAME;
	}

	public function initialize() {
		wp_register_script( self::HANDLE, $this->getContainer()->getFileManager()->locateJSAsset( 'frontend/order-discount-blocks' ), array( 'wc-blocks-checkout', 'wc-settings', 'wp-data' ), TierPricingTablePlugin::VERSION, true );
	}

	public function get_script_handles() {
		return array( self::HANDLE );
	}

	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Read by the script as the setting "tiered-pricing-order-discount_data".
	 */
	public function get_script_data() {
		return array( 'namespace' => OrderDiscountBlocks::STORE_API_NAMESPACE );
	}
}
