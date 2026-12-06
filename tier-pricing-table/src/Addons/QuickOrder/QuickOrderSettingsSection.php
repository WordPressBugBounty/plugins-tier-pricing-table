<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Addons\NonLoggedInUsers\Roles;
use TierPricingTable\Addons\NonLoggedInUsers\Wholesale\Settings\Settings as WholesaleSettings;
use TierPricingTable\Settings\CustomOptions\TPTCheckboxListOption;
use TierPricingTable\Settings\CustomOptions\TPTSwitchOption;
use TierPricingTable\Settings\Sections\SectionAbstract;
use TierPricingTable\Settings\Settings;

/**
 * The Quick Order settings tab. Listed only while the add-on is on, so stores that don't use the form never see it.
 */
class QuickOrderSettingsSection extends SectionAbstract {

	const AUDIENCE_EVERYONE  = 'everyone';
	const AUDIENCE_LOGGED_IN = 'logged-in';
	const AUDIENCE_ROLES     = 'roles';

	const START_SEARCH = 'search';
	const START_SHEET  = 'sheet';

	/**
	 * How the order sheet shows its products: lines in a table, or product cards in a grid.
	 */
	const LAYOUT_LIST = 'list';
	const LAYOUT_GRID = 'grid';

	/**
	 * After "Add to cart": stay on the form, open the cart, or go to checkout.
	 */
	const AFTER_ADD = array( 'stay', 'cart', 'checkout' );

	/**
	 * The order sheet's sort orders: the shop's own order (menu order, then name), name, SKU, price.
	 */
	const SHEET_ORDERS = array( 'default', 'name', 'sku', 'price' );

	/**
	 * The products a form covers: every product, the products in chosen categories, or chosen products.
	 */
	const PRODUCT_SCOPE_ALL        = 'all';
	const PRODUCT_SCOPE_CATEGORIES = 'categories';
	const PRODUCT_SCOPE_PRODUCTS   = 'products';
	const PRODUCT_SCOPES           = array( 'all', 'categories', 'products' );

	const SHEET_PAGE_SIZE_DEFAULT = 20;
	const SHEET_PAGE_SIZE_MIN     = 5;
	const SHEET_PAGE_SIZE_MAX     = 100;

	/**
	 * Product cards per row (fewer where the form is too narrow for them).
	 */
	const GRID_COLUMNS_DEFAULT = 4;
	const GRID_COLUMNS_MIN     = 2;
	const GRID_COLUMNS_MAX     = 6;

	public static function getOptionID( string $option ): string {
		return Settings::SETTINGS_PREFIX . 'quick_order_' . $option;
	}

	public static function get( string $option, $default = null ) {
		return get_option( self::getOptionID( $option ), $default );
	}

	public function getName(): string {
		return __( 'Quick Order', 'tier-pricing-table' );
	}

	public function getSlug(): string {
		return 'quick-order';
	}

	public function getSettings(): array {
		$settings = array(
			// while the saved form is off: what the form does and the ways to start, in place of everything below
			array(
				'type' => QuickOrderEmptyState::FIELD_TYPE,
			),
			array(
				'title' => __( 'Quick order form', 'tier-pricing-table' ),
				'desc'  => __( 'A one-page order form for bulk and repeat buyers. Every line shows the price the customer gets at that quantity, with their role and customer prices, quantity steps and limits applied.',
					'tier-pricing-table' ),
				'type'  => 'title',
				'id'    => self::getOptionID( 'section_form' ),
			),
			array(
				'title'   => __( 'Enable the quick order form', 'tier-pricing-table' ),
				'id'      => self::getOptionID( 'enabled' ),
				'type'    => TPTSwitchOption::FIELD_TYPE,
				'default' => self::getDefaultEnabled() ? 'yes' : 'no',
				'desc'    => __( 'Shows the form where you place it (a block, the shortcode or a page) and runs its product search and add to cart. Switch it on to see and set up the options below; nothing goes live until you save.',
					'tier-pricing-table' ),
			),
			// the other forms (saved from the customizer's hidden input), before the main form's options: a form added
			// in this save gets its id here, and the My Account tab may already point at it
			array(
				'id'   => QuickOrderForms::getOptionId(),
				'type' => 'tpt_saved_only',
			),
			// the customizer: every other option, in tabs, next to a live preview of the form
			array(
				'title' => __( 'Form settings', 'tier-pricing-table' ),
				'id'    => self::getOptionID( 'audience' ),
				'type'  => QuickOrderCustomizer::FIELD_TYPE,
			),
		);

		// the other options are saved from the customizer's hidden inputs; rendered by nothing
		foreach ( QuickOrderCustomizer::getDefaults() as $key => $default ) {
			if ( 'audience' === $key ) {
				continue;
			}

			$settings[] = array(
				'id'      => self::getOptionID( $key ),
				'type'    => 'tpt_saved_only',
				'default' => $default,
			);
		}

		$settings[] = array(
			'type' => 'sectionend',
			'id'   => self::getOptionID( 'section_form' ),
		);

		return $settings;
	}

	/* --- values the form reads ------------------------------------------------------------------- */

	/**
	 * The form is off until the store switches it on, even with the module on: no page, no My Account tab, no
	 * live search or add to cart.
	 */
	public static function isEnabled(): bool {
		return 'yes' === self::get( 'enabled', self::getDefaultEnabled() ? 'yes' : 'no' );
	}

	/**
	 * Before the switch is saved, it is on for a store that already set the form up (a form page or the My
	 * Account tab), so such a store keeps working.
	 */
	protected static function getDefaultEnabled(): bool {
		return 'yes' === get_option( self::getOptionID( 'my_account' ) ) || (int) get_option( self::getOptionID( 'page' ), 0 ) > 0;
	}

	public static function getAudience(): string {
		$audience = self::getStoredAudience();

		// "Chosen roles" saved with a premium licence that is gone: logged-in customers, never everyone
		if ( self::AUDIENCE_ROLES === $audience && ! self::canChooseRoles() ) {
			return self::AUDIENCE_LOGGED_IN;
		}

		return $audience;
	}

	/**
	 * The saved choice, as it is (it may be "Chosen roles" without the premium version).
	 */
	public static function getStoredAudience(): string {
		$audience = (string) self::get( 'audience', self::getDefaultAudience() );

		return in_array( $audience, array( self::AUDIENCE_EVERYONE, self::AUDIENCE_LOGGED_IN, self::AUDIENCE_ROLES ), true ) ? $audience : self::AUDIENCE_EVERYONE;
	}

	/**
	 * Limiting the form to chosen roles needs the premium version.
	 */
	public static function canChooseRoles(): bool {
		return tpt_fs()->can_use_premium_code();
	}

	/**
	 * The roles that may use the form, when it is limited to chosen roles.
	 *
	 * @return string[]
	 */
	public static function getRoles(): array {
		return TPTCheckboxListOption::toArray( self::get( 'roles', self::getDefaultRolesValue() ) );
	}

	public static function getDeniedMessage(): string {
		$message = (string) self::get( 'denied_message', self::getDefaultDeniedMessage() );

		return '' !== trim( $message ) ? $message : self::getDefaultDeniedMessage();
	}

	public static function getStart(): string {
		return self::START_SHEET === self::get( 'start', self::START_SEARCH ) ? self::START_SHEET : self::START_SEARCH;
	}

	/**
	 * How the order sheet shows its products (the stored choice: a form that starts with a search box keeps lines).
	 */
	public static function getLayout(): string {
		return self::LAYOUT_GRID === self::get( 'layout', self::LAYOUT_LIST ) ? self::LAYOUT_GRID : self::LAYOUT_LIST;
	}

	/**
	 * The form shows product cards: an order sheet with the grid layout.
	 */
	public static function isGridLayout(): bool {
		return self::START_SHEET === self::getStart() && self::LAYOUT_GRID === self::getLayout();
	}

	/**
	 * "Add to cart" waits until the order reaches the minimums that count several lines together (an order rule's
	 * minimum quantity, a variable product's minimum in any mix). Off: the form shows what is missing, and the cart
	 * asks for it before the checkout, as before.
	 */
	public static function isMinimumHoldEnabled(): bool {
		return 'yes' === self::get( 'minimum_hold', 'no' );
	}

	/**
	 * The categories the form is limited to (none: every product).
	 *
	 * @return int[]
	 */
	public static function getCategories(): array {
		return array_values( array_filter( array_map( 'intval', TPTCheckboxListOption::toArray( self::get( 'categories', '' ) ) ) ) );
	}

	/**
	 * Which products the form covers. A store that limited the form to categories before this choice existed
	 * keeps its categories.
	 */
	public static function getProductScope(): string {
		$scope = (string) self::get( 'product_scope', '' );

		if ( in_array( $scope, self::PRODUCT_SCOPES, true ) ) {
			return $scope;
		}

		return self::getCategories() ? self::PRODUCT_SCOPE_CATEGORIES : self::PRODUCT_SCOPE_ALL;
	}

	/**
	 * The products chosen for the form (used when the form covers chosen products).
	 *
	 * @return int[]
	 */
	public static function getProducts(): array {
		return array_values( array_unique( array_filter( array_map( 'absint', TPTCheckboxListOption::toArray( self::get( 'products', '' ) ) ) ) ) );
	}

	/**
	 * The form the My Account tab shows (the main form unless the tab was moved to another form).
	 */
	public static function getMyAccountFormId(): int {
		return self::getStoredMyAccountFormId();
	}

	protected static function getStoredMyAccountFormId(): int {
		$id = self::get( 'my_account_form', QuickOrderForms::MAIN );

		return is_numeric( $id ) ? (int) $id : QuickOrderForms::MAIN;
	}

	/**
	 * The product details the lines show: image, sku, stock.
	 *
	 * @return string[]
	 */
	public static function getColumns(): array {
		return array_values( array_intersect( TPTCheckboxListOption::toArray( self::get( 'columns', 'image,sku' ) ), array( 'image', 'sku', 'stock' ) ) );
	}

	public static function isPasteEnabled(): bool {
		return 'yes' === self::get( 'paste', 'yes' );
	}

	public static function isNextTierEnabled(): bool {
		return 'yes' === self::get( 'next_tier', 'yes' );
	}

	/**
	 * Plus and minus buttons beside each quantity.
	 */
	public static function isQuantityButtonsEnabled(): bool {
		return 'yes' === self::get( 'qty_buttons', 'yes' );
	}

	/**
	 * The My Account tab is on, and the form it shows still exists (a deleted form's tab is gone, never moved to
	 * another form, whose customers and products may differ).
	 */
	public static function isMyAccountEnabled(): bool {
		return self::isEnabled() && 'yes' === self::get( 'my_account', 'no' ) && QuickOrderForms::exists( self::getStoredMyAccountFormId() );
	}

	/**
	 * Out-of-stock products stay in the form (greyed out, not orderable) unless the store hides them from its
	 * catalog (WooCommerce → Settings → Products → Inventory).
	 */
	public static function showsOutOfStock(): bool {
		return 'yes' !== get_option( 'woocommerce_hide_out_of_stock_items', 'no' );
	}

	public static function getMyAccountTitle(): string {
		$title = trim( (string) self::get( 'my_account_title', '' ) );

		return '' !== $title ? $title : __( 'Quick order', 'tier-pricing-table' );
	}

	/**
	 * The tab's address in My Account (my-account/<slug>/): "quick-order" unless the store chose another, in its own
	 * language for example.
	 */
	public static function getMyAccountSlug(): string {
		// read as saved: WooCommerce's list of addresses (checked on save) asks for this one
		$slug = sanitize_title( (string) self::get( 'my_account_slug', '' ) );

		return '' !== $slug ? $slug : QuickOrderDisplay::ENDPOINT;
	}

	/**
	 * A slug as WooCommerce writes its own My Account addresses. One that another My Account page uses keeps the saved
	 * slug; an empty one is the default.
	 */
	public static function sanitizeMyAccountSlug( string $value ): string {
		$slug = function_exists( 'wc_sanitize_endpoint_slug' ) ? wc_sanitize_endpoint_slug( $value ) : sanitize_title( $value );

		if ( '' !== $slug && in_array( $slug, self::getTakenAccountSlugs(), true ) ) {
			return sanitize_title( (string) self::get( 'my_account_slug', '' ) );
		}

		return QuickOrderDisplay::ENDPOINT === $slug ? '' : $slug;
	}

	/**
	 * The addresses of WooCommerce's (and other plugins') My Account pages and actions, which the tab cannot take.
	 *
	 * @return string[]
	 */
	public static function getTakenAccountSlugs(): array {
		$vars = function_exists( 'WC' ) && WC()->query ? WC()->query->get_query_vars() : array();

		unset( $vars[ QuickOrderDisplay::ENDPOINT ] );

		return array_values( array_filter( array_map( 'strval', $vars ) ) );
	}

	/**
	 * What buyers see after adding to the cart. "Open the cart" and "Go to checkout" saved with a premium licence
	 * that is gone: buyers stay on the form.
	 */
	public static function getAfterAdd(): string {
		$value = self::getStoredAfterAdd();

		return 'stay' === $value || self::canChooseAfterAdd() ? $value : 'stay';
	}

	/**
	 * The saved choice, as it is (it may be a premium one without the premium version).
	 */
	public static function getStoredAfterAdd(): string {
		$value = (string) self::get( 'after_add', 'stay' );

		return in_array( $value, self::AFTER_ADD, true ) ? $value : 'stay';
	}

	/**
	 * Sending buyers on to the cart or checkout after adding needs the premium version.
	 */
	public static function canChooseAfterAdd(): bool {
		return tpt_fs()->can_use_premium_code();
	}

	public static function getSheetPageSize(): int {
		return self::clampPageSize( self::get( 'sheet_page_size', self::SHEET_PAGE_SIZE_DEFAULT ) );
	}

	/**
	 * A page size within the limits; anything unusable is the default.
	 *
	 * @param  mixed  $value
	 */
	public static function clampPageSize( $value ): int {
		$size = is_numeric( $value ) ? (int) $value : 0;

		return $size > 0 ? min( self::SHEET_PAGE_SIZE_MAX, max( self::SHEET_PAGE_SIZE_MIN, $size ) ) : self::SHEET_PAGE_SIZE_DEFAULT;
	}

	/**
	 * How many product cards a row of the grid holds at most.
	 */
	public static function getGridColumns(): int {
		return self::clampGridColumns( self::get( 'grid_columns', self::GRID_COLUMNS_DEFAULT ) );
	}

	/**
	 * @param  mixed  $value
	 */
	public static function clampGridColumns( $value ): int {
		$columns = is_numeric( $value ) ? (int) $value : 0;

		return $columns > 0 ? min( self::GRID_COLUMNS_MAX, max( self::GRID_COLUMNS_MIN, $columns ) ) : self::GRID_COLUMNS_DEFAULT;
	}

	public static function getSheetOrder(): string {
		$value = (string) self::get( 'sheet_order', 'default' );

		return in_array( $value, self::SHEET_ORDERS, true ) ? $value : 'default';
	}

	/**
	 * The form's texts: the store's own where it wrote one, the default otherwise.
	 *
	 * @return array<string, string>
	 */
	public static function getTexts(): array {
		$texts = array();

		foreach ( self::getDefaultTexts() as $key => $default ) {
			$custom = trim( (string) self::get( 'text_' . $key, '' ) );

			$texts[ $key ] = '' !== $custom ? $custom : $default;
		}

		return $texts;
	}

	/**
	 * @return array<string, string>
	 */
	public static function getDefaultTexts(): array {
		return array(
			'add_to_cart' => __( 'Add to cart', 'tier-pricing-table' ),
			'search'      => __( 'Search by product name or SKU', 'tier-pricing-table' ),
			'empty'       => __( 'Search for a product above, or paste a list, to start your order.', 'tier-pricing-table' ),
			'product'     => __( 'Product', 'tier-pricing-table' ),
			'quantity'    => __( 'Quantity', 'tier-pricing-table' ),
			'price'       => __( 'Price', 'tier-pricing-table' ),
			'total'       => __( 'Total', 'tier-pricing-table' ),
		);
	}

	/* --- defaults ---------------------------------------------------------------------------------- */

	/**
	 * A store that runs wholesale registration starts with the form for its wholesale accounts (in the free
	 * version, for logged-in customers: "Chosen roles" is premium).
	 */
	public static function getDefaultAudience(): string {
		if ( ! self::hasWholesaleRole() ) {
			return self::AUDIENCE_EVERYONE;
		}

		return self::canChooseRoles() ? self::AUDIENCE_ROLES : self::AUDIENCE_LOGGED_IN;
	}

	/**
	 * The roles chosen before anything is saved: the wholesale role when wholesale registration is on.
	 */
	public static function getDefaultRolesValue(): string {
		return self::hasWholesaleRole() ? WholesaleSettings::getRole() : '';
	}

	protected static function hasWholesaleRole(): bool {
		return class_exists( WholesaleSettings::class ) && WholesaleSettings::isEnabled() && '' !== WholesaleSettings::getRole();
	}

	/**
	 * The message that fits who can use the form.
	 */
	protected static function getDefaultDeniedMessage(): string {
		if ( self::AUDIENCE_LOGGED_IN === self::getAudience() ) {
			return __( 'Log in to use the quick order form.', 'tier-pricing-table' );
		}

		return __( 'The quick order form is available to business accounts.', 'tier-pricing-table' );
	}

	/**
	 * The roles a store can choose, without administrators.
	 *
	 * @return array<string, string>
	 */
	public static function getRoleChoices(): array {
		$options = Roles::getOptions();

		unset( $options['administrator'] );

		return $options;
	}
}
