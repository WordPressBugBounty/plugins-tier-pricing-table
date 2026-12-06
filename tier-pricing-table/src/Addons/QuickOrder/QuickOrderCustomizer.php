<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Addons\ProductCatalogLoop\Settings\ProductCatalogLoopSettingsSection;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Settings\CustomOptions\TPTCheckboxListOption;
use TierPricingTable\TierPricingTablePlugin;

/**
 * Quick Order customizer: the form's options in tabs and cards, like the Pricing Display customizer on the General
 * tab, next to a live preview of the real form (its template, script and styles, the store's stylesheets, real
 * products and the store manager's prices) drawn with the values on the screen, before they are saved. Rendered by
 * a React app built with the layout configurator's package (js-source/quick-order-customizer.js there,
 * `npm run build` in src/Addons/LayoutConfigurator).
 *
 * Every option keeps its own id and is submitted through hidden inputs inside the field, so WooCommerce's
 * settings save path is unchanged; the values are sanitised per option here.
 *
 * The preview is a storefront request (home_url( '/?tpt-quick-order-preview=1' )), so the store's own
 * stylesheets load as on a real page; only the form's script runs in it, never the theme's or other plugins'
 * scripts. Its own requests (search, sheet, lookup) carry a nonce that lets them list the categories being
 * edited; adding to the cart from the preview is refused.
 */
class QuickOrderCustomizer {

	use ServiceContainerTrait;

	const FIELD_TYPE = 'tpt_quick_order_customizer';

	const SCRIPT_HANDLE = 'tiered-pricing/settings/quick-order-customizer';

	const NONCE = 'tpt_quick_order_preview';

	/**
	 * The admin-ajax action of the "Chosen products" picker.
	 */
	const PRODUCT_SEARCH_ACTION = 'tpt_quick_order_choose_products';

	/**
	 * The picker lists a few variations per product, so one product's options do not push the others out.
	 */
	const CHOOSE_VARIATIONS_PER_PRODUCT = 8;

	/**
	 * The storefront address that draws the preview: home_url( '/?tpt-quick-order-preview=1' ).
	 */
	const PAGE_PARAM = 'tpt-quick-order-preview';

	/**
	 * Query parameters the preview adds to the form's requests: the nonce, and the categories being edited.
	 */
	const PREVIEW_PARAM = 'tpt_qo_preview';

	const CATEGORIES_PARAM = 'tpt_qo_categories';

	const SCOPE_PARAM = 'tpt_qo_scope';

	const PRODUCTS_PARAM = 'tpt_qo_products';

	const VIEWS = array( 'allowed', 'denied' );

	/**
	 * The options the customizer carries (key without prefix). The on/off switch stays above it.
	 */
	const KEYS = array(
		'audience',
		'roles',
		'denied_message',
		'start',
		'layout',
		'grid_columns',
		'sheet_page_size',
		'sheet_order',
		'product_scope',
		'categories',
		'products',
		'columns',
		'paste',
		'next_tier',
		'qty_buttons',
		'minimum_hold',
		'after_add',
		'my_account',
		'my_account_title',
		'my_account_slug',
		'my_account_form',
		'name',
		'text_add_to_cart',
		'text_search',
		'text_empty',
		'text_product',
		'text_quantity',
		'text_price',
		'text_total',
	);

	/**
	 * Query parameters the preview adds to the order sheet's requests: its page size and order being edited.
	 */
	const PAGE_SIZE_PARAM = 'tpt_qo_per_page';

	const ORDER_PARAM = 'tpt_qo_order';

	const LAYOUT_PARAM = 'tpt_qo_layout';

	public function __construct() {
		add_action( 'woocommerce_admin_field_' . self::FIELD_TYPE, array( $this, 'render' ) );

		// the keys, not the defaults: the defaults are translated, which must wait for init
		foreach ( self::KEYS as $key ) {
			add_filter( 'woocommerce_admin_settings_sanitize_option_' . QuickOrderSettingsSection::getOptionID( $key ), function ( $value, $field, $rawValue ) use ( $key ) {
				return self::sanitize( $key, $rawValue );
			}, 5, 3 );
		}

		// before the admin bar is set up (priority 0), so the preview has none
		add_action( 'template_redirect', array( $this, 'maybeRenderPreview' ), - 1 );

		// before the form's own handlers (priority 10)
		foreach ( array( 'search', 'lookup', 'sheet' ) as $endpoint ) {
			add_action( 'wc_ajax_tpt_quick_order_' . $endpoint, array( $this, 'applyPreviewRequest' ), 1 );
		}

		add_action( 'wc_ajax_tpt_quick_order_add', array( $this, 'refusePreviewAdd' ), 1 );

		add_action( 'wp_ajax_' . self::PRODUCT_SEARCH_ACTION, array( $this, 'searchProductsToChoose' ) );
	}

	/**
	 * The "Chosen products" picker: products a quick order form can show, and single variations of them, by name or
	 * SKU. Hidden, private and unsupported products are left out (the form would leave them out too). Each product
	 * comes before its variations, and a few variations per product leave room for other products.
	 */
	public function searchProductsToChoose() {
		check_ajax_referer( self::PRODUCT_SEARCH_ACTION, 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json( array(), 403 );
		}

		$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		$ids  = strlen( $term ) >= 2 ? \WC_Data_Store::load( 'product' )->search_products( $term, '', true, false, 100 ) : array();

		$products   = array();
		$variations = array();

		foreach ( array_filter( array_map( 'intval', (array) $ids ) ) as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product || ! self::isChoosable( $product ) ) {
				continue;
			}

			if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
				$parentId = $product->get_parent_id();

				if ( count( $variations[ $parentId ] ?? array() ) < self::CHOOSE_VARIATIONS_PER_PRODUCT ) {
					$variations[ $parentId ][ $id ] = self::getChoiceName( $product );
				}

				continue;
			}

			$products[ $id ] = self::getChoiceName( $product );
		}

		// each product, then its variations; variations found without their product (by their own SKU) last
		$found = array();

		foreach ( $products as $id => $name ) {
			$found[ $id ] = $name;
			$found       += $variations[ $id ] ?? array();
			unset( $variations[ $id ] );
		}

		foreach ( $variations as $list ) {
			$found += $list;
		}

		wp_send_json( (object) array_slice( $found, 0, 20, true ) );
	}

	/**
	 * A product or variation a form for chosen products can list: published and visible, of a supported type (a
	 * variation: of a published, visible, supported product).
	 */
	protected static function isChoosable( \WC_Product $product ): bool {
		$supported = array_diff(
			array_merge( TierPricingTablePlugin::getSupportedSimpleProductTypes(), TierPricingTablePlugin::getSupportedVariableProductTypes() ),
			TierPricingTablePlugin::getSupportedVariationProductTypes()
		);

		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
			$parent = wc_get_product( $product->get_parent_id() );

			return 'publish' === $product->get_status() && $parent && self::isChoosable( $parent );
		}

		return 'publish' === $product->get_status() && $product->is_visible() && $product->is_type( $supported );
	}

	/**
	 * How the picker names a choice (the name is how it finds the choice again, so each is unique): a variation by its
	 * product, its options and its own SKU or its id (WooCommerce leaves the options out of the title of a product
	 * with many attributes, and a variation without a SKU shows its product's); a variable product with "all options"
	 * (choosing it lists every variation).
	 */
	protected static function getChoiceName( \WC_Product $product ): string {
		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariationProductTypes() ) ) {
			$parent     = wc_get_product( $product->get_parent_id() );
			$options    = wp_strip_all_tags( wc_get_formatted_variation( $product, true, false, false ) );
			$sku        = (string) $product->get_sku( 'edit' );
			$identifier = '' !== $sku ? $sku : '#' . $product->get_id();
			$name       = $parent ? $parent->get_name() : $product->get_name();

			return wp_strip_all_tags( sprintf( '%1$s (%2$s)', '' !== $options ? $name . ' – ' . $options : $name, $identifier ) );
		}

		$name = wp_strip_all_tags( $product->get_formatted_name() );

		if ( $product->is_type( TierPricingTablePlugin::getSupportedVariableProductTypes() ) ) {
			/* translators: %s: a variable product's name (and SKU) */
			return sprintf( __( '%s, all options', 'tier-pricing-table' ), $name );
		}

		return $name;
	}

	/* --- the options ------------------------------------------------------------------------------- */

	/**
	 * The options' defaults (key without prefix => default).
	 */
	public static function getDefaults(): array {
		return array(
			'audience'         => QuickOrderSettingsSection::getDefaultAudience(),
			'roles'            => QuickOrderSettingsSection::getDefaultRolesValue(),
			'denied_message'   => '',
			'start'            => QuickOrderSettingsSection::START_SEARCH,
			'layout'           => QuickOrderSettingsSection::LAYOUT_LIST,
			'grid_columns'     => (string) QuickOrderSettingsSection::GRID_COLUMNS_DEFAULT,
			'sheet_page_size'  => (string) QuickOrderSettingsSection::SHEET_PAGE_SIZE_DEFAULT,
			'sheet_order'      => 'default',
			// every product, unless a store limited the form to categories before this choice existed
			'product_scope'    => QuickOrderSettingsSection::PRODUCT_SCOPE_ALL,
			'categories'       => '',
			'products'         => '',
			'columns'          => 'image,sku',
			'paste'            => 'yes',
			'next_tier'        => 'yes',
			'qty_buttons'      => 'yes',
			'minimum_hold'     => 'no',
			'after_add'        => 'stay',
			'my_account'       => 'no',
			'my_account_title' => __( 'Quick order', 'tier-pricing-table' ),
			// the tab's address: empty is "quick-order"
			'my_account_slug'  => '',
			// the form the My Account tab shows (0: the main form); the main form's name (shown with several forms)
			'my_account_form'  => '0',
			'name'             => '',
			// the texts: empty keeps the default (shown as the field's placeholder)
			'text_add_to_cart' => '',
			'text_search'      => '',
			'text_empty'       => '',
			'text_product'     => '',
			'text_quantity'    => '',
			'text_price'       => '',
			'text_total'       => '',
		);
	}

	/**
	 * The stored values by key, as strings; a missing option is its default.
	 */
	public static function getValues(): array {
		$values = array();

		foreach ( self::getDefaults() as $key => $default ) {
			$stored = get_option( QuickOrderSettingsSection::getOptionID( $key ), null );

			if ( 'product_scope' === $key ) {
				$values[ $key ] = QuickOrderSettingsSection::getProductScope();
			} elseif ( is_null( $stored ) || false === $stored ) {
				$values[ $key ] = (string) $default;
			} else {
				$values[ $key ] = is_array( $stored ) ? implode( ',', $stored ) : (string) $stored;
			}
		}

		return $values;
	}

	/**
	 * A posted value as the option stores it (lists as comma-separated keys or ids).
	 *
	 * @param  string  $key
	 * @param  mixed   $raw  The posted value (already unslashed by WooCommerce).
	 */
	public static function sanitize( string $key, $raw ): string {
		$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';

		if ( 0 === strpos( $key, 'text_' ) ) {
			return sanitize_text_field( $value );
		}

		switch ( $key ) {
			case 'after_add':
				return in_array( $value, QuickOrderSettingsSection::AFTER_ADD, true ) ? $value : 'stay';
			case 'sheet_page_size':
				return (string) QuickOrderSettingsSection::clampPageSize( $value );
			case 'sheet_order':
				return in_array( $value, QuickOrderSettingsSection::SHEET_ORDERS, true ) ? $value : 'default';
			case 'audience':
				$choices = array( QuickOrderSettingsSection::AUDIENCE_EVERYONE, QuickOrderSettingsSection::AUDIENCE_LOGGED_IN, QuickOrderSettingsSection::AUDIENCE_ROLES );

				return in_array( $value, $choices, true ) ? $value : QuickOrderSettingsSection::getDefaultAudience();
			case 'start':
				return QuickOrderSettingsSection::START_SHEET === $value ? QuickOrderSettingsSection::START_SHEET : QuickOrderSettingsSection::START_SEARCH;
			case 'layout':
				return QuickOrderSettingsSection::LAYOUT_GRID === $value ? QuickOrderSettingsSection::LAYOUT_GRID : QuickOrderSettingsSection::LAYOUT_LIST;
			case 'grid_columns':
				return (string) QuickOrderSettingsSection::clampGridColumns( $value );
			case 'roles':
				return implode( ',', array_values( array_intersect( array_map( 'sanitize_key', TPTCheckboxListOption::toArray( is_array( $raw ) ? $raw : $value ) ), array_keys( QuickOrderSettingsSection::getRoleChoices() ) ) ) );
			case 'columns':
				return implode( ',', array_values( array_intersect( array( 'image', 'sku', 'stock' ), TPTCheckboxListOption::toArray( is_array( $raw ) ? $raw : $value ) ) ) );
			case 'categories':
				return implode( ',', self::sanitizeCategories( is_array( $raw ) ? $raw : TPTCheckboxListOption::toArray( $value ) ) );
			case 'product_scope':
				return in_array( $value, QuickOrderSettingsSection::PRODUCT_SCOPES, true ) ? $value : QuickOrderSettingsSection::PRODUCT_SCOPE_ALL;
			case 'products':
				return implode( ',', array_values( array_unique( array_filter( array_map( 'absint', TPTCheckboxListOption::toArray( is_array( $raw ) ? $raw : $value ) ) ) ) ) );
			case 'name':
				return sanitize_text_field( $value );
			case 'my_account_form':
				// a form added in the same save is named by the key the settings screen gave it; a form that is gone
				// keeps no tab (-1), it never falls back to the main form
				$formId = QuickOrderForms::resolveKey( $value );

				return (string) ( QuickOrderForms::exists( $formId ) ? $formId : - 1 );
			case 'denied_message':
				return wp_kses_post( $value );
			case 'my_account_title':
				return sanitize_text_field( $value );
			case 'my_account_slug':
				return QuickOrderSettingsSection::sanitizeMyAccountSlug( $value );
			default: // paste, next_tier, qty_buttons, minimum_hold, my_account
				return 'yes' === $value ? 'yes' : 'no';
		}
	}

	/**
	 * Category ids (WooCommerce's category search may send slugs).
	 *
	 * @return int[]
	 */
	protected static function sanitizeCategories( array $raw ): array {
		$ids = array();

		foreach ( array_filter( $raw, 'is_scalar' ) as $value ) {
			if ( is_numeric( $value ) ) {
				$ids[] = absint( $value );
				continue;
			}

			$term = get_term_by( 'slug', sanitize_title( (string) $value ), 'product_cat' );

			if ( $term && ! is_wp_error( $term ) ) {
				$ids[] = (int) $term->term_id;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/* --- the settings screen ----------------------------------------------------------------------- */

	/**
	 * A form's page and the other places that show it, for the "Where it shows" tab.
	 *
	 * @return array{page: array|null, places: array, notShown: bool}
	 */
	protected static function getPlacement( int $formId ): array {
		$pageId = QuickOrderForms::getPage( $formId );
		$places = array_values( array_filter( QuickOrderDisplay::getFormPlaces( $formId ), function ( $place ) use ( $pageId ) {
			return ! $pageId || get_permalink( $pageId ) !== $place['url'];
		} ) );

		return array(
			'page'     => $pageId ? array(
				'title'   => get_the_title( $pageId ),
				'url'     => get_permalink( $pageId ),
				'editUrl' => current_user_can( 'edit_post', $pageId ) ? (string) get_edit_post_link( $pageId, 'raw' ) : '',
			) : null,
			'places'   => $places,
			// the saved form is on, but shoppers cannot reach it anywhere
			'notShown'  => QuickOrderSettingsSection::isEnabled() && ! QuickOrderDisplay::isShownAnywhere( $formId ),
			// found in a template, synced pattern or widget (no page to link to)
			'elsewhere' => QuickOrderDisplay::isShownElsewhere( $formId ),
		);
	}

	/**
	 * The other forms for the settings screen: their settings (a missing one is its default) and where they show.
	 */
	protected static function getFormsConfig(): array {
		$defaults = self::getDefaults();
		$forms    = array();

		foreach ( QuickOrderForms::getAll() as $form ) {
			$values = array();

			foreach ( QuickOrderForms::FORM_KEYS as $key ) {
				$values[ $key ] = array_key_exists( $key, $form['values'] ) ? $form['values'][ $key ] : (string) ( $defaults[ $key ] ?? '' );
			}

			$forms[] = array_merge( array(
				'key'    => (string) $form['id'],
				'id'     => $form['id'],
				'name'   => QuickOrderForms::getName( $form['id'] ),
				'values' => $values,
			), self::getPlacement( $form['id'] ) );
		}

		return $forms;
	}

	/**
	 * The forms as the hidden input carries them (the settings screen keeps it up to date).
	 */
	protected static function getFormsInputValue(): string {
		// the screen posts only the forms it changed or added, and the ones it deleted
		return '{"forms":[],"deleted":[]}';
	}

	/**
	 * The form and tab the screen opens on: the ones being edited when the settings were saved, or the form a page
	 * was just created for (a form added in that save by its new number).
	 *
	 * @return array{form: string, tab: string}
	 */
	protected static function getInitialView(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read after WooCommerce saved the settings (its nonce checked)
		$view = array(
			'form' => 'main',
			'tab'  => 'form',
		);

		if ( empty( $_POST ) ) {
			return $view;
		}

		$button = isset( $_POST['save'] ) ? sanitize_text_field( wp_unslash( $_POST['save'] ) ) : '';
		$key    = isset( $_POST['tpt_qo_editing'] ) ? sanitize_key( wp_unslash( $_POST['tpt_qo_editing'] ) ) : 'main';
		$tab    = isset( $_POST['tpt_qo_tab'] ) ? sanitize_key( wp_unslash( $_POST['tpt_qo_tab'] ) ) : 'form';
		// phpcs:enable

		if ( 0 === strpos( $button, QuickOrderSettings::CREATE_PAGE_ACTION . ':' ) ) {
			$key = substr( $button, strlen( QuickOrderSettings::CREATE_PAGE_ACTION ) + 1 );
			$tab = 'placement';
		}

		$formId = QuickOrderForms::resolveKey( $key );

		$view['form'] = QuickOrderForms::MAIN !== $formId && QuickOrderForms::exists( $formId ) ? (string) $formId : 'main';
		$view['tab']  = in_array( $tab, array( 'form', 'access', 'placement' ), true ) ? $tab : 'form';

		return $view;
	}

	public function getConfig(): array {
		$main      = self::getPlacement( QuickOrderForms::MAIN );
		$places    = $main['places'];
		$forms     = self::getFormsConfig();
		$chosenIds = array( 'categories' => array(), 'products' => array() );

		foreach ( array_merge( array( self::getValues() ), wp_list_pluck( $forms, 'values' ) ) as $formValues ) {
			$chosenIds['categories'] = array_merge( $chosenIds['categories'], TPTCheckboxListOption::toArray( $formValues['categories'] ?? '' ) );
			$chosenIds['products']   = array_merge( $chosenIds['products'], TPTCheckboxListOption::toArray( $formValues['products'] ?? '' ) );
		}

		return array(
			'prefix'           => QuickOrderSettingsSection::getOptionID( '' ),
			'enabledId'        => QuickOrderSettingsSection::getOptionID( 'enabled' ),
			'values'           => self::getValues(),
			'defaults'         => self::getDefaults(),
			'audiences'        => array(
				QuickOrderSettingsSection::AUDIENCE_EVERYONE  => array( __( 'Everyone', 'tier-pricing-table' ), __( 'Guests too', 'tier-pricing-table' ) ),
				QuickOrderSettingsSection::AUDIENCE_LOGGED_IN => array( __( 'Logged-in customers', 'tier-pricing-table' ), __( 'Any account', 'tier-pricing-table' ) ),
				QuickOrderSettingsSection::AUDIENCE_ROLES     => array( __( 'Chosen roles', 'tier-pricing-table' ), __( 'Wholesale accounts, for example', 'tier-pricing-table' ) ),
			),
			'starts'           => array(
				QuickOrderSettingsSection::START_SEARCH => array( __( 'A search box', 'tier-pricing-table' ), __( 'Buyers add the products they need', 'tier-pricing-table' ) ),
				QuickOrderSettingsSection::START_SHEET  => array( __( 'An order sheet', 'tier-pricing-table' ), __( 'Every product listed, buyers fill in quantities', 'tier-pricing-table' ) ),
			),
			'layouts'          => array(
				QuickOrderSettingsSection::LAYOUT_LIST => array( __( 'A list', 'tier-pricing-table' ), __( 'Compact lines, quick to fill in', 'tier-pricing-table' ) ),
				QuickOrderSettingsSection::LAYOUT_GRID => array( __( 'Product cards', 'tier-pricing-table' ), __( 'Large images, for picking designs', 'tier-pricing-table' ) ),
			),
			'columns'          => array(
				'image' => __( 'Image', 'tier-pricing-table' ),
				'sku'   => __( 'SKU', 'tier-pricing-table' ),
				'stock' => __( 'Stock', 'tier-pricing-table' ),
			),
			'afterAdd'         => array(
				'stay'     => array( __( 'Stay on the form', 'tier-pricing-table' ), __( 'A message with links to the cart and checkout', 'tier-pricing-table' ) ),
				'cart'     => array( __( 'Open the cart', 'tier-pricing-table' ), __( 'Buyers check the cart before paying', 'tier-pricing-table' ) ),
				'checkout' => array( __( 'Go to checkout', 'tier-pricing-table' ), __( 'The fastest way to place the order', 'tier-pricing-table' ) ),
			),
			'sheetOrders'      => array(
				'default' => __( 'Shop order', 'tier-pricing-table' ),
				'name'    => __( 'Name', 'tier-pricing-table' ),
				'sku'     => __( 'SKU', 'tier-pricing-table' ),
				'price'   => __( 'Price', 'tier-pricing-table' ),
			),
			'pageSize'         => array(
				'min' => QuickOrderSettingsSection::SHEET_PAGE_SIZE_MIN,
				'max' => QuickOrderSettingsSection::SHEET_PAGE_SIZE_MAX,
			),
			'gridColumns'      => array(
				'min' => QuickOrderSettingsSection::GRID_COLUMNS_MIN,
				'max' => QuickOrderSettingsSection::GRID_COLUMNS_MAX,
			),
			'textDefaults'     => QuickOrderSettingsSection::getDefaultTexts(),
			// the My Account tab's address: the account page's, the default slug, the slugs other pages use
			'accountUrl'         => trailingslashit( (string) wc_get_page_permalink( 'myaccount' ) ),
			'accountSlugDefault' => QuickOrderDisplay::ENDPOINT,
			// WordPress writes some letters by the site's language (German ü: "ue")
			'accountSlugLocale'  => get_locale(),
			'takenAccountSlugs'  => QuickOrderSettingsSection::getTakenAccountSlugs(),
			'roles'            => (object) QuickOrderSettingsSection::getRoleChoices(),
			'canChooseRoles'   => QuickOrderSettingsSection::canChooseRoles(),
			'canChooseAfterAdd' => QuickOrderSettingsSection::canChooseAfterAdd(),
			'upgradeUrl'       => function_exists( 'tpt_fs_activation_url' ) ? tpt_fs_activation_url() : '',
			// the message shown when the field is left empty, per audience
			'deniedDefaults'   => array(
				QuickOrderSettingsSection::AUDIENCE_LOGGED_IN => __( 'Log in to use the quick order form.', 'tier-pricing-table' ),
				QuickOrderSettingsSection::AUDIENCE_ROLES     => __( 'The quick order form is available to business accounts.', 'tier-pricing-table' ),
			),
			'categoryNames'    => (object) ProductCatalogLoopSettingsSection::getCategoryNames( array_unique( $chosenIds['categories'] ) ),
			'productNames'     => (object) self::getProductNames( array_unique( array_map( 'absint', $chosenIds['products'] ) ) ),
			// only products a quick order form can show (published, visible in the catalog, a supported type)
			'productSearch'    => array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => self::PRODUCT_SEARCH_ACTION,
				'nonce'  => wp_create_nonce( self::PRODUCT_SEARCH_ACTION ),
			),
			'initialView'      => self::getInitialView(),
			'scopes'           => array(
				QuickOrderSettingsSection::PRODUCT_SCOPE_ALL        => array( __( 'All products', 'tier-pricing-table' ), __( 'Everything this customer may buy', 'tier-pricing-table' ) ),
				QuickOrderSettingsSection::PRODUCT_SCOPE_CATEGORIES => array( __( 'Categories', 'tier-pricing-table' ), __( 'Your trade range, for example', 'tier-pricing-table' ) ),
				QuickOrderSettingsSection::PRODUCT_SCOPE_PRODUCTS   => array( __( 'Chosen products', 'tier-pricing-table' ), __( 'A short list buyers reorder', 'tier-pricing-table' ) ),
			),
			// the other forms; adding one is premium (saved ones keep working and can be changed)
			'forms'            => $forms,
			'formKeys'         => QuickOrderForms::FORM_KEYS,
			'formsInputId'     => QuickOrderForms::getOptionId(),
			'defaultMainName'  => QuickOrderForms::getDefaultMainName(),
			'canAddForms'      => QuickOrderForms::canAddForms(),
			'categorySearch'   => array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => 'woocommerce_json_search_categories',
				'nonce'  => wp_create_nonce( 'search-categories' ),
			),
			'page'             => $main['page'],
			'places'           => $places,
			// the saved form is on, but shoppers cannot reach it anywhere
			'notShown'         => $main['notShown'],
			'elsewhere'        => $main['elsewhere'],
			'canCreatePage'    => current_user_can( 'publish_pages' ),
			'createPageAction' => QuickOrderSettings::CREATE_PAGE_ACTION,
			'shortcode'        => QuickOrderDisplay::SHORTCODE,
			'preview'          => array(
				'url'   => add_query_arg( self::PAGE_PARAM, '1', home_url( '/' ) ),
				'nonce' => wp_create_nonce( self::NONCE ),
			),
		);
	}

	/**
	 * Product names by id, for the chosen products.
	 *
	 * @param  int[]  $ids
	 *
	 * @return array<int, string>
	 */
	protected static function getProductNames( array $ids ): array {
		$names = array();

		foreach ( array_filter( $ids ) as $id ) {
			$product = wc_get_product( $id );

			if ( $product ) {
				$names[ $id ] = self::getChoiceName( $product );
			}
		}

		return $names;
	}

	public function enqueueAssets() {
		$package   = dirname( __DIR__ ) . '/LayoutConfigurator/';
		$assetFile = file_exists( $package . 'build/quick-order-customizer.asset.php' ) ? include $package . 'build/quick-order-customizer.asset.php' : array( 'dependencies' => array(), 'version' => TierPricingTablePlugin::VERSION );
		$anchor    = $package . 'LayoutConfigurator.php';

		wp_enqueue_script( self::SCRIPT_HANDLE, plugins_url( 'build/quick-order-customizer.js', $anchor ), $assetFile['dependencies'], $assetFile['version'], true );
		wp_set_script_translations( self::SCRIPT_HANDLE, 'tier-pricing-table', $this->getContainer()->getFileManager()->getPluginDirectory() . 'languages' );

		// the configurator's stylesheet (the shared cards, fields and preview frame) and the customizer's own
		foreach ( array( 'style-index.css', 'quick-order-customizer.css' ) as $index => $file ) {
			if ( file_exists( $package . 'build/' . $file ) ) {
				wp_enqueue_style( self::SCRIPT_HANDLE . '-' . $index, plugins_url( 'build/' . $file, $anchor ), array( 'wp-components' ), $assetFile['version'] );
			}
		}

		wp_enqueue_style( 'wp-components' );
		$config = $this->getConfig();

		// the empty screen (the saved form is off): its example and its ways to start
		if ( QuickOrderEmptyState::isShown() ) {
			$config['empty'] = QuickOrderEmptyState::getConfig();
		}

		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.tptQuickOrderCustomizer = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * The field: the hidden inputs that carry the options and the root the app renders into.
	 *
	 * @param  mixed  $field  The field definition.
	 */
	public function render( $field ) {
		$this->enqueueAssets();

		$values = self::getValues();
		?>
		<?php
		// WooCommerce renders fields inside <table class="form-table">, whose fixed layout keeps a spanning
		// cell inside the label column. The customizer needs the full width, so it closes the table, renders
		// as a block and reopens the table for what follows.
		?>
		</table>
		<div id="tpt-quick-order-customizer" class="tpt-quick-order-customizer"<?php echo QuickOrderSettingsSection::isEnabled() ? '' : ' hidden'; ?>>
			<?php foreach ( $values as $key => $value ) : ?>
				<input type="hidden"
					   name="<?php echo esc_attr( QuickOrderSettingsSection::getOptionID( $key ) ); ?>"
					   id="<?php echo esc_attr( QuickOrderSettingsSection::getOptionID( $key ) ); ?>"
					   value="<?php echo esc_attr( $value ); ?>"
					   data-tpt-qoc-option="<?php echo esc_attr( $key ); ?>">
			<?php endforeach; ?>
			<input type="hidden"
				   name="<?php echo esc_attr( QuickOrderForms::getOptionId() ); ?>"
				   id="<?php echo esc_attr( QuickOrderForms::getOptionId() ); ?>"
				   value="<?php echo esc_attr( self::getFormsInputValue() ); ?>"
				   data-tpt-qoc-forms>
			<div class="tpt-quick-order-customizer__app" data-tpt-qoc-root>
				<p class="tpt-quick-order-customizer__loading"><?php esc_html_e( 'Loading the quick order form settings…', 'tier-pricing-table' ); ?></p>
			</div>
		</div>
		<table class="form-table">
		<?php
	}

	/* --- the preview page ------------------------------------------------------------------------- */

	/**
	 * The preview for the values posted from the settings screen, drawn on the storefront.
	 */
	public function maybeRenderPreview() {
		// phpcs:disable WordPress.Security.NonceVerification -- the posted nonce is checked right here
		if ( ! isset( $_GET[ self::PAGE_PARAM ] ) ) {
			return;
		}

		nocache_headers();

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			status_header( 403 );
			exit;
		}

		$view     = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'allowed';
		$view     = in_array( $view, self::VIEWS, true ) ? $view : 'allowed';
		$defaults = self::getDefaults();
		$values   = array();

		foreach ( $defaults as $key => $default ) {
			$name = QuickOrderSettingsSection::getOptionID( $key );
			$raw  = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : $default; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised next

			$values[ $key ] = self::sanitize( $key, $raw );
		}
		// phpcs:enable

		show_admin_bar( false );

		$this->override( $values );

		$body = 'denied' === $view ? $this->renderDenied() : $this->renderForm( $values );

		echo $this->getDocument( $body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
		exit;
	}

	/**
	 * For this request, the form reads these values in place of the saved ones (and is on).
	 */
	protected function override( array $values ) {
		$values['enabled'] = 'yes';

		foreach ( $values as $option => $value ) {
			add_filter( 'pre_option_' . QuickOrderSettingsSection::getOptionID( $option ), function () use ( $value ) {
				return $value;
			}, 99 );
		}
	}

	/**
	 * The form as a customer who may use it sees it, with two sample lines when it starts with a search box.
	 */
	protected function renderForm( array $values ): string {
		$query = array(
			self::PREVIEW_PARAM    => wp_create_nonce( self::NONCE ),
			self::CATEGORIES_PARAM => $values['categories'],
			self::SCOPE_PARAM      => $values['product_scope'],
			self::PRODUCTS_PARAM   => $values['products'],
			self::PAGE_SIZE_PARAM  => $values['sheet_page_size'],
			self::ORDER_PARAM      => $values['sheet_order'],
			// the cards' larger images come with the order sheet's products
			self::LAYOUT_PARAM     => QuickOrderSettingsSection::START_SHEET === $values['start'] ? $values['layout'] : QuickOrderSettingsSection::LAYOUT_LIST,
		);

		$afterAdd = array(
			'stay'     => __( 'This is a preview: nothing is added to the cart or the quote list.', 'tier-pricing-table' ),
			'cart'     => __( 'This is a preview: nothing is added. After adding, buyers go to the cart.', 'tier-pricing-table' ),
			'checkout' => __( 'This is a preview: nothing is added. After adding, buyers go to checkout.', 'tier-pricing-table' ),
		);
		$previewOnly = $afterAdd[ $values['after_add'] ] ?? $afterAdd['stay'];

		$sampleLines = QuickOrderSettingsSection::START_SEARCH === $values['start'] ? $this->getSampleLines() : array();

		$filter = function ( array $config ) use ( $query, $sampleLines, $previewOnly, $afterAdd, $values ) {
			// appended by hand: add_query_arg() would encode the %%endpoint%% placeholder the script replaces
			$config['endpoint'] .= ( false === strpos( $config['endpoint'], '?' ) ? '?' : '&' ) . http_build_query( $query );
			$config['draftKey']  = '';
			// what the customizer changes in place (quick-order.js applyPreview()), without loading the form again
			$config['preview'] = array(
				'lines'             => $sampleLines,
				'paste'             => 'yes' === $values['paste'],
				'afterAddMessages'  => $afterAdd,
				'canChooseAfterAdd' => QuickOrderSettingsSection::canChooseAfterAdd(),
			);

			$config['i18n']['previewOnly'] = $previewOnly;

			return $config;
		};

		// the paste entry is always printed in the preview, so switching it shows or hides it in place
		$paste = function () {
			return 'yes';
		};

		add_filter( 'tiered_pricing_table/quick_order/config', $filter );
		add_filter( 'pre_option_' . QuickOrderSettingsSection::getOptionID( 'paste' ), $paste, 100 );

		$html = ( new QuickOrderDisplay() )->render( 'preview' );

		remove_filter( 'pre_option_' . QuickOrderSettingsSection::getOptionID( 'paste' ), $paste, 100 );
		remove_filter( 'tiered_pricing_table/quick_order/config', $filter );

		return $html;
	}

	/**
	 * What a guest sees when the form is not for everyone: the message and, for a form that needs an account,
	 * the log in link.
	 */
	protected function renderDenied(): string {
		$loginUrl = QuickOrderSettingsSection::AUDIENCE_EVERYONE !== QuickOrderSettingsSection::getAudience() ? wc_get_page_permalink( 'myaccount' ) : '';

		ob_start();

		$this->getContainer()->getFileManager()->includeTemplate( 'frontend/quick-order/denied.php', array(
			'message'  => QuickOrderSettingsSection::getDeniedMessage(),
			'loginUrl' => $loginUrl,
		) );

		return (string) ob_get_clean();
	}

	/**
	 * Two lines from the first products the form covers, products with tiers first: one below its first tier
	 * (so the next tier hint shows) and one at a tier.
	 *
	 * @return array<int, array{entry: array, qty: int}>
	 */
	protected function getSampleLines(): array {
		$tiered = array();
		$plain  = array();

		foreach ( ( new QuickOrderService() )->getSampleEntries( 8 ) as $entry ) {
			$item = 'variable' === ( $entry['type'] ?? '' ) ? ( $entry['variations'][0] ?? null ) : $entry;

			if ( ! $item ) {
				continue;
			}

			if ( 'variable' === $entry['type'] ) {
				$entry['selected'] = $item['id'];
			}

			if ( ! empty( $item['prices']['tiers'] ) ) {
				$tiered[] = array( $entry, $item );
			} else {
				$plain[] = array( $entry, $item );
			}

			if ( count( $tiered ) >= 2 ) {
				break;
			}
		}

		$lines = array();

		foreach ( array_slice( array_merge( $tiered, $plain ), 0, 2 ) as $index => $pair ) {
			list( $entry, $item ) = $pair;

			$firstTier = (int) ( $item['prices']['tiers'][0][0] ?? 0 );
			$minimum   = max( 1, (int) $item['min'] );

			if ( $firstTier > 1 ) {
				$quantity = 0 === $index ? max( $minimum, (int) ceil( $firstTier / 2 ) ) : max( $minimum, $firstTier );
			} else {
				$quantity = $minimum;
			}

			$lines[] = array(
				'entry' => $entry,
				'qty'   => $quantity,
			);
		}

		return $lines;
	}

	/**
	 * A full document for the preview frame: the store's stylesheets (as the theme and plugins enqueue them for a
	 * storefront page), the form, jQuery and the form's script. No other script is printed. Links open in a new
	 * tab, so the preview never leaves the settings screen.
	 */
	protected function getDocument( string $body ): string {
		$fileManager = $this->getContainer()->getFileManager();
		$version     = TierPricingTablePlugin::VERSION;

		do_action( 'wp_enqueue_scripts' );

		ob_start();

		if ( function_exists( 'wp_print_font_faces' ) ) {
			wp_print_font_faces();
		}

		wp_print_styles();

		$styles = (string) ob_get_clean();

		// the frame is a document of its own, outside the page's enqueued scripts: WordPress's script tag helper
		$scripts = wp_get_script_tag( array( 'src' => includes_url( 'js/jquery/jquery.min.js' ) ) )
		           . wp_get_script_tag( array( 'src' => add_query_arg( 'ver', $version, $fileManager->locateJSAsset( 'frontend/quick-order' ) ) ) );

		$classes = 'woocommerce woocommerce-page tpt-quick-order-preview';

		// WooCommerce's stylesheet treats a page by these body classes (its button styles step aside for a block
		// theme that styles buttons), so the preview gets them as a real page does
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$classes .= ' woocommerce-uses-block-theme';
		}

		if ( function_exists( 'wc_block_theme_has_styles_for_element' ) && wc_block_theme_has_styles_for_element( 'button' ) ) {
			$classes .= ' woocommerce-block-theme-has-button-styles';
		}

		// the form sits in page content, as on a page with the block or the shortcode (themes style it there)
		return '<!doctype html><html><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1">'
		       . '<meta name="robots" content="noindex"><base target="_blank">' . $styles
		       . '<style>html,body{margin:0!important;background:#fff}body{padding:24px 20px 120px}.tpt-quick-order-preview .hentry{margin:0!important;padding:0!important;border:0!important}.tpt-quick-order-denied{margin:0}</style>'
		       . '</head><body class="' . esc_attr( $classes ) . ' page"><div id="primary" class="content-area"><main id="main" class="site-main">'
		       . '<article class="page type-page status-publish hentry"><div class="entry-content"><div class="woocommerce">'
		       . $body . '</div></div></article></main></div>' . $scripts . '</body></html>';
	}

	/* --- the preview's own requests ---------------------------------------------------------------- */

	/**
	 * A search, lookup or sheet request from the preview: the form is on and lists the categories being edited.
	 * Only for store managers with the preview's nonce; any other request is left as it is.
	 */
	public function applyPreviewRequest() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the parameter is the nonce, checked here
		$nonce = isset( $_GET[ self::PREVIEW_PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PREVIEW_PARAM ] ) ) : '';

		if ( '' === $nonce || ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}

		$read = function ( string $param ): string {
			return isset( $_GET[ $param ] ) ? sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) : '';
		};
		// phpcs:enable

		$values = array(
			'categories'      => self::sanitize( 'categories', $read( self::CATEGORIES_PARAM ) ),
			'product_scope'   => self::sanitize( 'product_scope', $read( self::SCOPE_PARAM ) ),
			'products'        => self::sanitize( 'products', $read( self::PRODUCTS_PARAM ) ),
			'sheet_page_size' => self::sanitize( 'sheet_page_size', $read( self::PAGE_SIZE_PARAM ) ),
			'sheet_order'     => self::sanitize( 'sheet_order', $read( self::ORDER_PARAM ) ),
			'layout'          => self::sanitize( 'layout', $read( self::LAYOUT_PARAM ) ),
		);

		// the grid is sent only for a preview of an order sheet
		if ( QuickOrderSettingsSection::LAYOUT_GRID === $values['layout'] ) {
			$values['start'] = QuickOrderSettingsSection::START_SHEET;
		}

		$this->override( $values );
	}

	/**
	 * The preview never adds to the cart (the form's script does not send it; this covers anything else).
	 */
	public function refusePreviewAdd() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nothing is done but refusing
		if ( isset( $_GET[ self::PREVIEW_PARAM ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This is a preview: nothing is added to the cart or the quote list.', 'tier-pricing-table' ) ), 400 );
		}
	}
}
