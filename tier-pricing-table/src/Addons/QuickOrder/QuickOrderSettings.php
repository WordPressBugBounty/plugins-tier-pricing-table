<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Settings\Settings;
use WC_Admin_Settings;

/**
 * Registers the Quick Order settings tab and its admin actions.
 */
class QuickOrderSettings {

	const CREATE_PAGE_ACTION = 'tpt_quick_order_create_page';

	public function __construct() {
		add_filter( 'tiered_pricing_table/settings/sections', function ( $sections ) {
			$sections[] = new QuickOrderSettingsSection();

			return $sections;
		}, 15 );

		// Right after Request a Quote: both are ordering tools.
		add_filter( 'tiered_pricing_table/settings/sections_order', function ( $order ) {
			$order['quick-order'] = 55;

			return $order;
		} );

		// "Create a page with the form" submits the settings form: the changes are saved first, then the page is made
		add_action( 'woocommerce_update_options_' . Settings::SETTINGS_PAGE, array( $this, 'createPageAfterSave' ), 20 );

		// "Open the cart" and "Go to checkout" are premium: in the free version they can be picked (a note explains
		// it, the preview shows them) but are not saved
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . QuickOrderSettingsSection::getOptionID( 'after_add' ), function ( $value ) {
			if ( 'stay' === $value || QuickOrderSettingsSection::canChooseAfterAdd() ) {
				return $value;
			}

			return QuickOrderSettingsSection::getStoredAfterAdd();
		} );

		// "Chosen roles" is premium: in the free version it can be picked (a note explains it) but is not saved
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . QuickOrderSettingsSection::getOptionID( 'audience' ), function ( $value ) {
			if ( QuickOrderSettingsSection::AUDIENCE_ROLES !== $value || QuickOrderSettingsSection::canChooseRoles() ) {
				return $value;
			}

			$stored = get_option( QuickOrderSettingsSection::getOptionID( 'audience' ), false );

			return false !== $stored ? $stored : QuickOrderSettingsSection::getDefaultAudience();
		} );

		// The My Account tab is a rewrite endpoint: WooCommerce rebuilds the rules on its next request.
		$flush = function () {
			update_option( 'woocommerce_queue_flush_rewrite_rules', 'yes' );
		};

		foreach ( array( 'my_account', 'enabled' ) as $option ) {
			add_action( 'update_option_' . QuickOrderSettingsSection::getOptionID( $option ), $flush );
			add_action( 'add_option_' . QuickOrderSettingsSection::getOptionID( $option ), $flush );
		}
		add_action( 'update_option_' . Settings::SETTINGS_PREFIX . '_addon_' . QuickOrderAddon::SLUG, $flush );
	}

	/**
	 * After the settings are saved by the "Create a page with the form" button.
	 */
	public function createPageAfterSave() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() checked the woocommerce-settings nonce
		$button = isset( $_POST['save'] ) ? sanitize_text_field( wp_unslash( $_POST['save'] ) ) : '';

		if ( self::CREATE_PAGE_ACTION !== $button ) {
			return;
		}

		if ( ! current_user_can( 'publish_pages' ) ) {
			WC_Admin_Settings::add_error( __( 'Your settings were saved, but you are not allowed to create pages.', 'tier-pricing-table' ) );

			return;
		}

		$pageId = self::createFormPage();

		if ( $pageId ) {
			/* translators: %s: page title */
			WC_Admin_Settings::add_message( sprintf( __( 'Page "%s" created.', 'tier-pricing-table' ), get_the_title( $pageId ) ) );
		} else {
			WC_Admin_Settings::add_error( __( 'The page could not be created.', 'tier-pricing-table' ) );
		}
	}

	/**
	 * A published page holding the Quick Order Form block, remembered as the form's page. An existing one is kept.
	 */
	public static function createFormPage(): int {
		$pageId = QuickOrderDisplay::getFormPage();

		if ( $pageId ) {
			return $pageId;
		}

		$pageId = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __( 'Quick order', 'tier-pricing-table' ),
			'post_content' => '<!-- wp:' . QuickOrderDisplay::BLOCK . ' {"align":"wide"} /-->',
		) );

		if ( ! $pageId || is_wp_error( $pageId ) ) {
			return 0;
		}

		update_option( QuickOrderSettingsSection::getOptionID( 'page' ), (int) $pageId, false );

		return (int) $pageId;
	}
}
