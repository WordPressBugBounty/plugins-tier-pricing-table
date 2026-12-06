<?php namespace TierPricingTable\Addons\PluginsRecommendations;

use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalRulesIndex;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\NonLoggedInUsers\Wholesale\Settings\Settings as WholesaleSettings;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;
use TierPricingTable\Admin\PluginInstaller\PluginInstaller;
use TierPricingTable\Admin\Tips\Tip;
use TierPricingTable\Core\ProductData;
use TierPricingTable\TierPricingTablePlugin;
use WC_Order;
use WC_Order_Item_Product;

/**
 * A line on the order screen, "PDF invoices and packing slips for this order: Paperwork (free)", that opens a short
 * window suggesting Paperwork, installed and activated with one click. It names the plugin it suggests: no button
 * pretends the store can already issue an invoice.
 *
 * Shown once per store: opening the window or closing the line ends it (the store's seen tips). Only for users who can
 * install or activate plugins, while Paperwork is not active and no other invoice plugin is, and only on orders where
 * this plugin played a part (a quote, a wholesale customer, a product with prices of the plugin, or pricing rules in
 * force), the orders B2B buyers expect an invoice for.
 */
class PaperworkHint extends Tip {

	const SLUG = 'paperwork-hint';

	const PLUGIN_SLUG = 'paperwork-for-woocommerce';

	/**
	 * Folders of invoice plugins: a store with one of them active issues its invoices already.
	 */
	const INVOICE_PLUGINS = array(
		'woocommerce-pdf-invoices-packing-slips',             // PDF Invoices & Packing Slips (WP Overnight)
		'woocommerce-pdf-ips-pro',                            // its Professional extension
		'print-invoices-packing-slip-labels-for-woocommerce', // WebToffee
		'woocommerce-pip',                                    // Print Invoices & Packing Lists
		'woocommerce-delivery-notes',                         // Print Invoice & Delivery Notes
		'woocommerce-pdf-invoice',                            // WooCommerce PDF Invoice
		'yith-woocommerce-pdf-invoice',
		'yith-woocommerce-pdf-invoice-premium',
		'woocommerce-germanized-pro',
		'sliced-invoices',
	);

	public function __construct() {
		parent::__construct();

		// the order screen's General column, on both the posts and the HPOS screen
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render' ), 99 );

		add_filter( 'tiered_pricing_table/admin/tips/get_tip_by_slug', function ( $tip, $slug ) {
			return self::SLUG === $slug ? $this : $tip;
		}, 10, 2 );
	}

	public function getSlug(): string {
		return self::SLUG;
	}

	/**
	 * Paperwork as the installer describes it, or null when the hint is not for this user and store.
	 */
	protected function getPlugin(): ?array {
		if ( $this->isSeen() || ! current_user_can( 'activate_plugins' ) || self::hasOtherInvoicePlugin() ) {
			return null;
		}

		$plugins = PluginInstaller::plugins();

		if ( empty( $plugins[ self::PLUGIN_SLUG ] ) ) {
			return null;
		}

		$plugin = PluginInstaller::describe( $plugins[ self::PLUGIN_SLUG ] );

		// one click or nothing: a user who can only be sent to WordPress.org gets no hint
		if ( ! in_array( $plugin['action'], array( 'install', 'activate' ), true ) ) {
			return null;
		}

		return $plugin;
	}

	/**
	 * Whether an invoice plugin is active (on this site or network-wide).
	 */
	public static function hasOtherInvoicePlugin(): bool {
		$folders = (array) apply_filters( 'tiered_pricing_table/admin/paperwork_hint/invoice_plugins', self::INVOICE_PLUGINS );
		$active  = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( $active as $plugin ) {
			if ( in_array( strtok( (string) $plugin, '/' ), $folders, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the plugin played a part in the order: it came from a quote, the customer is a wholesale customer, a
	 * product has prices of the plugin, or pricing rules are in force.
	 */
	public static function isRelevant( WC_Order $order ): bool {
		$relevant = '' !== (string) $order->get_meta( QuoteOrder::META_REQUEST );

		if ( ! $relevant ) {
			$user = $order->get_user();
			$role = WholesaleSettings::getRole();

			$relevant = $user && '' !== $role && in_array( $role, (array) $user->roles, true );
		}

		if ( ! $relevant ) {
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof WC_Order_Item_Product && ProductData::has( (int) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() ) ) ) {
					$relevant = true;
					break;
				}
			}
		}

		if ( ! $relevant ) {
			$relevant = (bool) GlobalRulesIndex::getIds( GlobalTieredPricingCPT::SLUG );
		}

		return (bool) apply_filters( 'tiered_pricing_table/admin/paperwork_hint/relevant_order', $relevant, $order );
	}

	/**
	 * @param  WC_Order|mixed  $order
	 */
	public function render( $order ) {
		if ( ! $order instanceof WC_Order || ! (bool) apply_filters( 'tiered_pricing_table/admin/paperwork_hint/show', true ) ) {
			return;
		}

		$plugin = $this->getPlugin();

		if ( ! $plugin || ! self::isRelevant( $order ) ) {
			return;
		}

		$fileManager = $this->getContainer()->getFileManager();

		PluginInstaller::enqueue();

		wp_enqueue_script( 'tiered-pricing-table-paperwork-hint', $fileManager->locateJSAsset( 'admin/paperwork-hint' ),
			array( PluginInstaller::SCRIPT_HANDLE ), TierPricingTablePlugin::VERSION, true );

		$fileManager->includeTemplate( 'admin/tips/paperwork-hint.php', array(
			'plugin'      => $plugin,
			'text'        => PluginInstaller::getText( self::PLUGIN_SLUG ),
			// what the free plugin does beyond the line above it
			'features'    => array(
				__( 'Attached to the order emails and downloadable from My Account', 'tier-pricing-table' ),
				__( 'Proforma invoices, receipts and delivery notes too', 'tier-pricing-table' ),
				__( 'Print in bulk from the orders list', 'tier-pricing-table' ),
				__( 'Every document kept exactly as it was issued', 'tier-pricing-table' ),
			),
			'learnMore'   => $plugin['site_url'] . '?utm_source=tiered-pricing-table&utm_medium=plugin&utm_campaign=paperwork-hint',
			'settingsUrl' => $plugin['settings_url'],
			'seenUrl'     => $this->getMarkAsSeenURL(),
		) );
	}
}
