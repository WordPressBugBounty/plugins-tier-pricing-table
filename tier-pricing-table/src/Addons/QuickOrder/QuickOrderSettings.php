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

		// Right after Request a Quote (50), before Wholesale (55): both are ordering tools.
		add_filter( 'tiered_pricing_table/settings/sections_order', function ( $order ) {
			$order['quick-order'] = 52;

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

		// the other forms: posted as JSON by the customizer, each setting cleaned like the main form's
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . QuickOrderForms::getOptionId(), function ( $value, $field, $rawValue ) {
			return QuickOrderForms::sanitizePosted( $rawValue );
		}, 10, 3 );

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

		foreach ( array( 'my_account', 'my_account_slug', 'enabled' ) as $option ) {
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

		// "tpt_quick_order_create_page" for the main form, "...:<form>" for another one (a new form by its key)
		$parts = explode( ':', $button, 2 );

		if ( self::CREATE_PAGE_ACTION !== $parts[0] ) {
			return;
		}

		// an unknown key (a new form the save dropped) makes no page: never the main form's
		$formId = QuickOrderForms::resolveKey( $parts[1] ?? '' );

		if ( ! QuickOrderForms::exists( $formId ) ) {
			WC_Admin_Settings::add_error( __( 'Your settings were saved, but the form for the page was not found.', 'tier-pricing-table' ) );

			return;
		}

		if ( ! current_user_can( 'publish_pages' ) ) {
			WC_Admin_Settings::add_error( __( 'Your settings were saved, but you are not allowed to create pages.', 'tier-pricing-table' ) );

			return;
		}

		$pageId = self::createFormPage( $formId );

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
	public static function createFormPage( int $formId = QuickOrderForms::MAIN ): int {
		$pageId = QuickOrderForms::getPage( $formId );

		if ( $pageId ) {
			return $pageId;
		}

		$isMain     = QuickOrderForms::MAIN === $formId;
		$attributes = $isMain ? array( 'align' => 'wide' ) : array( 'form' => (string) $formId, 'align' => 'wide' );

		$pageId = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			// another form's page is named after the form
			'post_title'   => $isMain ? __( 'Quick order', 'tier-pricing-table' ) : QuickOrderForms::getName( $formId ),
			'post_content' => '<!-- wp:' . QuickOrderDisplay::BLOCK . ' ' . wp_json_encode( $attributes ) . ' /-->',
		) );

		if ( ! $pageId || is_wp_error( $pageId ) ) {
			return 0;
		}

		if ( $isMain ) {
			update_option( QuickOrderSettingsSection::getOptionID( 'page' ), (int) $pageId, false );
		} else {
			QuickOrderForms::setPage( $formId, (int) $pageId );
		}

		return (int) $pageId;
	}
}
