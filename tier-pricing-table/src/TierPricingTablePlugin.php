<?php namespace TierPricingTable;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use TierPricingTable\Addons\Addons;
use TierPricingTable\Addons\RoleBasedPricing\RoleBasedPriceManager;
use TierPricingTable\Admin\Admin;
use TierPricingTable\Admin\Notifications\Notifications;
use TierPricingTable\Admin\Notifications\Notifications\ActivationNotification;
use TierPricingTable\Admin\WelcomePage\WelcomePage;
use TierPricingTable\Blocks\GutenbergBlocks;
use TierPricingTable\Core\AdminNotifier;
use TierPricingTable\Core\BundledTranslations;
use TierPricingTable\Core\Cache;
use TierPricingTable\Core\Install;
use TierPricingTable\Core\RestContext;
use TierPricingTable\Core\FileManager;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Frontend\Frontend;
use TierPricingTable\Integrations\Integrations;
use TierPricingTable\Services\API\WooCommerceRestAPI;
use TierPricingTable\Services\DebugService;
use TierPricingTable\Services\ProductPageService;
use TierPricingTable\Services\RegularPricingService;
use TierPricingTable\Services\SystemStatusReportService;
use TierPricingTable\Settings\Settings;
use WC_Product;
use WP_User;

/**
 * Class TierPricingTablePlugin
 *
 * @package TierPricingTable
 */
class TierPricingTablePlugin {
	
	use ServiceContainerTrait;
	
	/**
	 * License instance
	 */
	private Freemius $licence;
	
	const VERSION = '8.5.1';
	
	/**
	 * TierPricingTablePlugin constructor.
	 */
	public function __construct( string $mainFile ) {
		
		$this->licence = new Freemius( $mainFile );
		
		// Core
		$this->getContainer()->add( 'fileManager', new FileManager( $mainFile, 'tiered-pricing-table' ) );
		$this->getContainer()->add( 'adminNotifier', new AdminNotifier() );
		
		$this->saveActivationTime();
		$this->declareCompatibilities();
	}
	
	public function declareCompatibilities() {
		add_action( 'before_woocommerce_init', function () {
			if ( class_exists( FeaturesUtil::class ) ) {
				
				$mainFile = $this->getContainer()->getFileManager()->getMainFile();
				
				FeaturesUtil::declare_compatibility( 'custom_order_tables', $mainFile );
				FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $mainFile );
				// The block-based product editor (deprecated in WooCommerce 10.1, removed in 11.0) has no fields from this plugin.
				FeaturesUtil::declare_compatibility( 'product_block_editor', $mainFile, false );
			}
		} );
	}
	
	public function initializationHooks() {
		new BundledTranslations( $this->getContainer()->getFileManager()->getPluginDirectory() . 'languages' );

		add_action( 'init', array( $this, 'loadTextDomain' ), - 999 );
		add_filter( 'plugin_row_meta', array( $this, 'addPluginsMeta' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( $this->getContainer()->getFileManager()->getMainFile() ),
			array( $this, 'addPluginActions' ), 10, 4 );
	}
	
	public function checkRequirements(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		}
		
		// Check if WooCommerce is active
		if ( ! ( is_plugin_active( 'woocommerce/woocommerce.php' ) || is_plugin_active_for_network( 'woocommerce/woocommerce.php' ) ) ) {
			/* translators: %s: required plugin */
			$message = sprintf( __( '<b>Tiered Pricing Table</b> plugin requires %s to be installed and activated.',
				'tier-pricing-table' ),
				'<a target="_blank" href="https://wordpress.org/plugins/woocommerce/">WooCommerce</a>' );
			
			$this->getContainer()->getAdminNotifier()->push( $message, AdminNotifier::ERROR );
			
			return false;
		}
		
		// Check license
		if ( ! $this->licence->isValid() ) {
			return false;
		}
		
		return true;
	}
	
	/**
	 * Entry point when every requirement is passed
	 */
	public function run() {

		// the plugin's options in one query, the unsaved ones included (see OptionsPrimer)
		Core\OptionsPrimer::init();

		$this->getContainer()->add( 'settings', new Settings() );
		$this->getContainer()->add( 'cache', new Cache() );

		RestContext::init();
		Install::init();
		
		$this->initializationHooks();
		
		new Frontend();
		new Admin();
		
		new Addons();
		new Integrations();
		
		$this->getContainer()->initService( Notifications::class );
		
		// Init Services
		add_action( 'init', function () {
			$this->getContainer()->initService( DebugService::class );
			$this->getContainer()->initService( SystemStatusReportService::class );
			$this->getContainer()->initService( RegularPricingService::class );
			$this->getContainer()->initService( ProductPageService::class );
			$this->getContainer()->initService( WooCommerceRestAPI::class );
			$this->getContainer()->initService( GutenbergBlocks::class );
		} );
	}
	
	/**
	 * Add setting to plugin actions at plugins list
	 *
	 * @param  array  $actions
	 *
	 * @return array
	 */
	public function addPluginActions( array $actions ): array {
		if ( ! WelcomePage::isComplete() ) {
			$actions[] = '<a href="' . esc_url( WelcomePage::getURL() ) . '">' . __( 'Getting started',
					'tier-pricing-table' ) . '</a>';
		}
		$actions[] = '<a href="' . $this->getContainer()->getSettings()->getLink() . '">' . __( 'Settings',
				'tier-pricing-table' ) . '</a>';
		
		if ( ! tpt_fs()->can_use_premium_code() ) {
			$actions[] = '<a href="' . tpt_fs_activation_url() . '"><b>' . __( 'Upgrade to premium',
					'tier-pricing-table' ) . '</b></a>';
		}
		
		return $actions;
	}
	
	public function addPluginsMeta( $links, $file ) {
		
		if ( strpos( $file, 'tier-pricing-table' ) === false ) {
			return $links;
		}
		
		$links['docs'] = '<a target="_blank" href="' . self::getDocumentationURL() . '">' . __( 'Documentation',
				'tier-pricing-table' ) . '</a>';
		
		$links['contact-us'] = '<a href="' . self::getContactUsURL() . '"><b style="color: green">' . __( 'Contact us',
				'tier-pricing-table' ) . '</b></a>';
		
		if ( ! tpt_fs()->is_anonymous() && tpt_fs()->is_installed_on_site() ) {
			$links['account'] = '<a href="' . self::getAccountPageURL() . '"><b>' . __( 'Account',
					'tier-pricing-table' ) . '</b></a>';
		}
		
		return $links;
	}
	
	/**
	 * Load plugin translations, as load_plugin_textdomain() does: tell WordPress where the bundled files are, so it
	 * loads them when a string is first needed (since WordPress 6.7), or load them now (before 6.7, when WordPress
	 * loaded only what a plugin loaded itself). A language pack from WordPress.org comes first either way, see
	 * BundledTranslations.
	 */
	public function loadTextDomain() {
		global $wp_textdomain_registry, $l10n, $wp_version;
		
		$path = WP_PLUGIN_DIR . '/' . $this->getContainer()->getFileManager()->getPluginName() . '/languages';
		
		if ( $wp_textdomain_registry instanceof \WP_Textdomain_Registry ) {
			$wp_textdomain_registry->set_custom_path( 'tier-pricing-table', $path );
		}
		
		if ( version_compare( (string) $wp_version, '6.7', '<' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, as load_plugin_textdomain() applies it
			$locale = apply_filters( 'plugin_locale', determine_locale(), 'tier-pricing-table' );
			$mofile = 'tier-pricing-table-' . $locale . '.mo';
			
			if ( ! load_textdomain( 'tier-pricing-table', WP_LANG_DIR . '/plugins/' . $mofile, $locale ) ) {
				load_textdomain( 'tier-pricing-table', $path . '/' . $mofile, $locale );
			}
			
			return;
		}
		
		// a string asked for before this point left an empty entry: let WordPress try again
		if ( isset( $l10n['tier-pricing-table'] ) && $l10n['tier-pricing-table'] instanceof \NOOP_Translations ) {
			unset( $l10n['tier-pricing-table'] );
		}
	}
	
	/**
	 * Fired after plugin uninstallation.
	 * This function is used to remove the activation timestamp option.
	 */
	public static function uninstall() {
		delete_option( 'tpt_plugin_activation_timestamp' );
	}
	
	public static function getSupportedSimpleProductTypes(): array {
		return (array) apply_filters( 'tiered_pricing_table/supported_simple_product_types', array(
			'simple',
			'variation',
			'subscription',
			'subscription-variation',
		) );
	}
	
	public static function getSupportedVariableProductTypes(): array {
		return (array) apply_filters( 'tiered_pricing_table/supported_variable_product_types', array(
			'variable',
			'variable-subscription',
		) );
	}
	
	public static function getSupportedVariationProductTypes(): array {
		return (array) apply_filters( 'tiered_pricing_table/supported_variation_product_types', array(
			'variation',
			'subscription-variation',
		) );
	}
	
	public static function isSimpleProductSupported( WC_Product $product ): bool {
		return in_array( $product->get_type(), self::getSupportedSimpleProductTypes() );
	}
	
	public static function isVariableProductSupported( WC_Product $product ): bool {
		return in_array( $product->get_type(), self::getSupportedVariableProductTypes() );
	}
	
	public static function isVariationProductSupported( WC_Product $product ): bool {
		return in_array( $product->get_type(), self::getSupportedVariationProductTypes() );
	}
	
	/**
	 * Plugin activation: record the install and give a fresh store its first active tier colour.
	 */
	public function activate() {
		Install::run();
		ActivationNotification::setActive();

		// the kept answers about pricing rules and category tiers are worked out again (the plugin may have been
		// replaced by another version, which did not keep them up to date)
		delete_option( \TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalRulesIndex::OPTION );
		delete_option( \TierPricingTable\Addons\CategoryTiers\CategoryTierAddon::EXIST_OPTION );
		delete_option( \TierPricingTable\Addons\UserBasedPricing\CustomerPricesIndex::OPTION );
	}
	
	/**
	 * What the premium version adds, in the order of the readme. One list for every banner that
	 * shows it, so it cannot go stale in one place and not another.
	 *
	 * @return string[]
	 */
	public static function getPremiumFeatures(): array {
		return array(
			__( 'Percentage discounts by quantity', 'tier-pricing-table' ),
			__( 'Role and customer prices', 'tier-pricing-table' ),
			__( 'Payment and shipping methods by role', 'tier-pricing-table' ),
			__( 'Tax options by role', 'tier-pricing-table' ),
			__( 'Minimum, maximum and step quantities', 'tier-pricing-table' ),
			__( 'Custom table columns', 'tier-pricing-table' ),
			__( 'Clickable pricing table', 'tier-pricing-table' ),
			__( 'Totals on the product page', 'tier-pricing-table' ),
			__( 'Cart upsells', 'tier-pricing-table' ),
			__( 'Hide prices from guests', 'tier-pricing-table' ),
			__( 'Lowest price or a price range in the catalog', 'tier-pricing-table' ),
			__( 'Tiered price shown as a discount in the cart', 'tier-pricing-table' ),
		);
	}

	public static function getDocumentationURL(): string {
		return 'https://tiered-pricing.com/documentation/user/';
	}
	
	public static function getContactUsURL(): string {
		return admin_url( 'admin.php?page=tiered-pricing-table-contact-us' );
	}
	
	public static function getAccountPageURL(): string {
		return admin_url( 'admin.php?page=tiered-pricing-table-account' );
	}
	
	/**
	 * Uses for separate rules during the import
	 *
	 * @return string
	 */
	public static function getRulesSeparator(): string {
		return apply_filters( 'tiered_pricing_table/rules_separator', ',' );
	}
	
	/**
	 * Separator between the quantity and the price inside one rule ("20:100") in CSV export.
	 * Spreadsheets read "20:100" as a time; a store that edits exports in Excel can switch to "=",
	 * which the importer accepts next to ":" out of the box.
	 */
	public static function getRuleSeparator(): string {
		$separator = (string) apply_filters( 'tiered_pricing_table/rule_separator', ':' );
		
		return '' !== $separator ? $separator : ':';
	}
	
	/**
	 * Get current user the prices calculate for. Sometimes current user can be different from the logged-in user.
	 * For example, when admin creates an order for customer in administration panel
	 *
	 * @return WP_User
	 */
	public static function getCurrentUser(): WP_User {
		
		// a pricing scope (a product feed job priced as a visitor) is explicit: nothing changes it
		$scoped = Core\PricingContext::current();

		if ( $scoped ) {
			return $scoped;
		}

		if ( ! empty( $GLOBALS['tpt_current_user_id'] ) ) {
			$user = new WP_User( intval( $GLOBALS['tpt_current_user_id'] ) );
		} else {
			$user = wp_get_current_user();
		}
		
		return apply_filters( 'tiered_pricing_table/current_user', $user );
	}
	
	public static function getAvailablePricingLayouts() {
		return apply_filters( 'tiered_pricing_table/pricing_layouts', array(
			'table'            => __( 'Table', 'tier-pricing-table' ),
			'blocks'           => __( 'Blocks', 'tier-pricing-table' ),
			'options'          => __( 'Options', 'tier-pricing-table' ),
			'dropdown'         => __( 'Dropdown', 'tier-pricing-table' ),
			'horizontal-table' => __( 'Horizontal table', 'tier-pricing-table' ),
			'plain-text'       => __( 'Plain text', 'tier-pricing-table' ),
			'tooltip'          => __( 'Tooltip', 'tier-pricing-table' ),
		) );
	}
	
	/**
	 * Get current user roles
	 *
	 * @return array
	 */
	public static function getCurrentUserRoles(): array {
		$user = self::getCurrentUser();

		// a visitor who is not logged in has the guest pseudo role, so role-based rules can target visitors
		$roles = $user->ID ? (array) $user->roles : array( RoleBasedPriceManager::GUEST_ROLE );

		$userId = Core\PricingContext::isActive() ? $user->ID : get_current_user_id();

		return apply_filters( 'tiered_pricing_table/current_user_roles', $roles, $userId );
	}
	
	public function saveActivationTime() {
		if ( ! get_option( 'tpt_plugin_activation_timestamp', false ) ) {
			update_option( 'tpt_plugin_activation_timestamp', time() );
		}
	}
	
	public static function getPluginActivationDate(): ?int {
		return intval( get_option( 'tpt_plugin_activation_timestamp', 0 ) );
	}
}
