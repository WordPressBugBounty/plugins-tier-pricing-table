<?php namespace TierPricingTable\Addons\QuickOrder;

use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\TierPricingTablePlugin;
use WC_AJAX;

/**
 * Where the form shows: the [tiered_pricing_quick_order] shortcode, the Quick Order Form block and, when switched
 * on, a My Account tab. Its script and styles load only on the pages that render the form.
 */
class QuickOrderDisplay {

	use ServiceContainerTrait;

	const SHORTCODE = 'tiered_pricing_quick_order';
	const BLOCK     = 'tiered-pricing-table/quick-order';
	const ENDPOINT  = 'quick-order';

	const SCRIPT_HANDLE = 'tiered-pricing-table-quick-order';
	const STYLE_HANDLE  = 'tiered-pricing-table-quick-order';

	/**
	 * Forms rendered on this page, for their ids.
	 *
	 * @var int
	 */
	protected static $instances = 0;

	public function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'renderShortcode' ) );

		if ( did_action( 'init' ) ) {
			$this->registerBlock();
		} else {
			add_action( 'init', array( $this, 'registerBlock' ) );
		}

		if ( QuickOrderSettingsSection::isMyAccountEnabled() ) {
			// the tab is known by its key everywhere (menu, title, content); its address can be the store's own
			add_filter( 'woocommerce_get_query_vars', function ( $vars ) {
				$vars[ self::ENDPOINT ] = QuickOrderSettingsSection::getMyAccountSlug();

				return $vars;
			} );

			add_filter( 'woocommerce_account_menu_items', array( $this, 'addMyAccountTab' ) );
			add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', function () {
				return QuickOrderSettingsSection::getMyAccountTitle();
			} );
			add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', function () {
				// the form the tab is set to show
				echo $this->render( 'my-account', QuickOrderSettingsSection::getMyAccountFormId() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template
			} );
		}
	}

	/**
	 * [tiered_pricing_quick_order] shows the main form, [tiered_pricing_quick_order form="2"] another one.
	 *
	 * @param  mixed  $atts
	 */
	public function renderShortcode( $atts = array() ): string {
		$atts = is_array( $atts ) ? $atts : array();
		$form = isset( $atts['form'] ) && is_scalar( $atts['form'] ) ? sanitize_text_field( (string) $atts['form'] ) : '';

		// the attribute only picks a form ("main" or a form number); the form's markup is escaped in its template
		return $this->render( 'shortcode', QuickOrderForms::parseId( $form ) ); // nosemgrep
	}

	public function registerBlock() {
		if ( ! function_exists( 'register_block_type' ) || \WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			return;
		}

		// the block's form picker lists the forms (the editor script is registered by block.json)
		add_action( 'enqueue_block_editor_assets', array( $this, 'printBlockEditorData' ) );

		register_block_type( dirname( __DIR__, 2 ) . '/Blocks/quick-order', array(
			'render_callback' => function ( $attributes = array() ) {
				$formId  = QuickOrderForms::parseId( is_array( $attributes ) ? ( $attributes['form'] ?? '' ) : '' );
				$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '';

				return '<div ' . $wrapper . '>' . $this->render( 'block', $formId ) . '</div>';
			},
		) );
	}

	/**
	 * The forms for the block's form picker.
	 */
	public function printBlockEditorData() {
		$blockType = \WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK );
		$handles   = $blockType && ! empty( $blockType->editor_script_handles ) ? $blockType->editor_script_handles : array();

		if ( ! $handles ) {
			return;
		}

		wp_add_inline_script( $handles[0], 'window.tptQuickOrderForms = ' . wp_json_encode( array( 'forms' => QuickOrderForms::getChoices() ) ) . ';', 'before' );
	}

	/**
	 * The tab sits before "Log out", for the customers who may use the form.
	 *
	 * @param  mixed  $items
	 */
	public function addMyAccountTab( $items ) {
		$items = is_array( $items ) ? $items : array();

		$canUse = QuickOrderForms::run( QuickOrderSettingsSection::getMyAccountFormId(), function () {
			return ( new QuickOrderService() )->canUse();
		} );

		if ( ! $canUse ) {
			return $items;
		}

		$tab    = array( self::ENDPOINT => QuickOrderSettingsSection::getMyAccountTitle() );
		$logout = array_search( 'customer-logout', array_keys( $items ), true );

		if ( false === $logout ) {
			return $items + $tab;
		}

		return array_slice( $items, 0, $logout, true ) + $tab + array_slice( $items, $logout, null, true );
	}

	/**
	 * A form, or the message for customers who may not use it. A form that no longer exists shows nothing (a store
	 * manager sees why): never another form, whose customers and products may differ.
	 *
	 * @param  string  $context  shortcode, block, my-account or preview.
	 * @param  int  $formId  The form (the main form is 0, -1 is no form).
	 */
	public function render( string $context, int $formId = QuickOrderForms::MAIN ): string {

		if ( is_admin() && ! wp_doing_ajax() ) {
			return '';
		}

		if ( ! QuickOrderForms::exists( $formId ) ) {
			return $this->renderMissingForm( $formId );
		}

		return (string) QuickOrderForms::run( $formId, function () use ( $context ) {
			return $this->renderForm( $context );
		} );
	}

	/**
	 * A block or shortcode that names a form the store deleted.
	 */
	protected function renderMissingForm( int $formId ): string {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}

		ob_start();

		$this->getContainer()->getFileManager()->includeTemplate( 'frontend/quick-order/denied.php', array(
			'message'  => sprintf(
				$formId > 0
					/* translators: %s: link to the Quick Order settings */
					? __( 'This quick order form no longer exists, so shoppers see nothing here. Choose another form in the block settings, or change the shortcode. %s (only store managers see this note).', 'tier-pricing-table' )
					/* translators: %s: link to the Quick Order settings */
					: __( 'The shortcode names a quick order form that does not exist, so shoppers see nothing here. Use form="main" or a form\'s number. %s (only store managers see this note).', 'tier-pricing-table' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=tiered_pricing_table_settings&section=quick-order' ) ) . '">' . esc_html__( 'Quick Order settings', 'tier-pricing-table' ) . '</a>'
			),
			'loginUrl' => '',
		) );

		return (string) ob_get_clean();
	}

	/**
	 * The running form (its settings are in place), or the message for customers who may not use it.
	 */
	protected function renderForm( string $context ): string {

		$service = new QuickOrderService();

		ob_start();

		// Switched off: nothing for shoppers; a store manager sees why the block or shortcode is empty.
		if ( ! QuickOrderSettingsSection::isEnabled() ) {
			if ( current_user_can( 'manage_woocommerce' ) ) {
				$this->getContainer()->getFileManager()->includeTemplate( 'frontend/quick-order/denied.php', array(
					'message'  => sprintf(
						/* translators: %s: link to the Quick Order settings */
						__( 'The quick order form is switched off, so shoppers do not see it. %s (only store managers see this note).', 'tier-pricing-table' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=tiered_pricing_table_settings&section=quick-order' ) ) . '">' . esc_html__( 'Switch it on', 'tier-pricing-table' ) . '</a>'
					),
					'loginUrl' => '',
				) );
			}

			return (string) ob_get_clean();
		}

		if ( ! $service->canUse() ) {
			$this->getContainer()->getFileManager()->includeTemplate( 'frontend/quick-order/denied.php', array(
				'message'  => QuickOrderSettingsSection::getDeniedMessage(),
				'loginUrl' => is_user_logged_in() ? '' : wc_get_page_permalink( 'myaccount' ),
			) );

			return (string) ob_get_clean();
		}

		$this->enqueueAssets();

		++self::$instances;

		$this->getContainer()->getFileManager()->includeTemplate( 'frontend/quick-order/form.php', array(
			'formId'   => 'tpt-quick-order-' . self::$instances,
			'context'  => $context,
			'columns'  => QuickOrderSettingsSection::getColumns(),
			'paste'    => QuickOrderSettingsSection::isPasteEnabled(),
			'start'    => QuickOrderSettingsSection::getStart(),
			'texts'    => QuickOrderSettingsSection::getTexts(),
			'accent'   => $this->getAccentColor(),
			'config'   => $this->getConfig(),
		) );

		return (string) ob_get_clean();
	}

	public function enqueueAssets() {
		$fileManager = $this->getContainer()->getFileManager();

		wp_enqueue_style( self::STYLE_HANDLE, $fileManager->locateCSSAsset( 'frontend/quick-order' ), array(), TierPricingTablePlugin::VERSION );
		wp_enqueue_script( self::SCRIPT_HANDLE, $fileManager->locateJSAsset( 'frontend/quick-order' ), array( 'jquery' ), TierPricingTablePlugin::VERSION, true );
	}

	protected function getConfig(): array {
		$formId   = QuickOrderForms::getCurrentId();
		$endpoint = WC_AJAX::get_endpoint( '%%endpoint%%' );

		// another form's requests name it (added by hand: add_query_arg() would encode the placeholder)
		if ( QuickOrderForms::MAIN !== $formId ) {
			$endpoint .= ( false === strpos( $endpoint, '?' ) ? '?' : '&' ) . QuickOrderForms::REQUEST_PARAM . '=' . $formId;
		}

		$config = array(
			'endpoint'    => $endpoint,
			'nonce'       => wp_create_nonce( QuickOrderEndpoints::NONCE ),
			'start'       => QuickOrderSettingsSection::getStart(),
			'columns'     => QuickOrderSettingsSection::getColumns(),
			'nextTier'    => QuickOrderSettingsSection::isNextTierEnabled(),
			'qtyButtons'  => QuickOrderSettingsSection::isQuantityButtonsEnabled(),
			'layout'      => QuickOrderSettingsSection::isGridLayout() ? QuickOrderSettingsSection::LAYOUT_GRID : QuickOrderSettingsSection::LAYOUT_LIST,
			'gridColumns' => QuickOrderSettingsSection::getGridColumns(),
			'minimumHold' => QuickOrderSettingsSection::isMinimumHoldEnabled(),
			'cartUrl'     => wc_get_cart_url(),
			'checkoutUrl' => wc_get_checkout_url(),
			'afterAdd'    => QuickOrderSettingsSection::getAfterAdd(),
			// each form keeps its own unfinished order (the main form's key is the one it always had)
			'draftKey'    => 'tpt-quick-order-' . md5( (string) get_current_user_id() . '|' . home_url() ) . ( QuickOrderForms::MAIN !== $formId ? '-' . $formId : '' ),
			'currency'    => array(
				'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'decimals'          => wc_get_price_decimals(),
				'decimalSeparator'  => wc_get_price_decimal_separator(),
				'thousandSeparator' => wc_get_price_thousand_separator(),
				'format'            => get_woocommerce_price_format(),
				'trimZeros'         => (bool) apply_filters( 'woocommerce_price_trim_zeros', false ),
			),
			'i18n'        => array(
				'searching'      => __( 'Searching…', 'tier-pricing-table' ),
				'noResults'      => __( 'No products match your search.', 'tier-pricing-table' ),
				'chooseOption'   => __( 'Choose an option', 'tier-pricing-table' ),
				/* translators: %s: product name */
				'optionsFor'     => __( 'Options for %s', 'tier-pricing-table' ),
				/* translators: %s: product SKU */
				'sku'            => __( 'SKU: %s', 'tier-pricing-table' ),
				/* translators: %s: product name */
				'quantityOf'     => __( 'Quantity of %s', 'tier-pricing-table' ),
				'decrease'       => __( 'Decrease quantity', 'tier-pricing-table' ),
				'increase'       => __( 'Increase quantity', 'tier-pricing-table' ),
				/* translators: %s: product name */
				'remove'         => __( 'Remove %s', 'tier-pricing-table' ),
				/* translators: %d: number of items */
				'items'          => __( '%d items', 'tier-pricing-table' ),
				'item'           => __( '1 item', 'tier-pricing-table' ),
				/* translators: 1: quantity to add, 2: unit price at the next tier */
				'nextTier'       => __( 'Add %1$d more for %2$s each', 'tier-pricing-table' ),
				'tierReached'    => __( 'Best price reached', 'tier-pricing-table' ),
				/* translators: %d: quantity in the cart */
				'inCart'         => __( '%d already in your cart', 'tier-pricing-table' ),
				/* translators: %d: minimum quantity */
				'minimum'        => __( 'Minimum %d', 'tier-pricing-table' ),
				/* translators: %d: pack size */
				'step'           => __( 'In packs of %d', 'tier-pricing-table' ),
				/* translators: %d: minimum quantity of a product, counted over all its options */
				'minimumMix'     => __( 'Minimum %d in any mix of options', 'tier-pricing-table' ),
				/* translators: 1: quantity still to add, 2: minimum quantity */
				'minimumOrder'   => __( 'Add %1$d more to reach the minimum of %2$d.', 'tier-pricing-table' ),
				/* translators: 1: quantity still to add, 2: minimum quantity, 3: product name */
				'minimumProduct' => __( 'Add %1$d more of %3$s to reach its minimum of %2$d.', 'tier-pricing-table' ),
				/* translators: %d: minimum quantity */
				'minimumReached' => __( 'Minimum of %d reached.', 'tier-pricing-table' ),
				/* translators: %s: unit price */
				'each'           => __( '%s each', 'tier-pricing-table' ),
				/* translators: %d: maximum quantity */
				'maximum'        => __( 'Up to %d', 'tier-pricing-table' ),
				/* translators: %d: the quantity the line was changed to */
				'adjusted'       => __( 'Changed to %d to match the order rules', 'tier-pricing-table' ),
				'adding'         => __( 'Adding to cart…', 'tier-pricing-table' ),
				/* translators: %d: number of products */
				'added'          => __( '%d products added to your cart.', 'tier-pricing-table' ),
				'addedOne'       => __( '1 product added to your cart.', 'tier-pricing-table' ),
				'someFailed'     => __( 'Some products were not added. See the messages in the order.', 'tier-pricing-table' ),
				'viewCart'       => __( 'View cart', 'tier-pricing-table' ),
				'checkout'       => __( 'Checkout', 'tier-pricing-table' ),
				/* translators: %s: list of SKUs */
				'notFound'       => __( 'Not found: %s', 'tier-pricing-table' ),
				/* translators: %s: the SKUs of products that are out of stock, separated by commas */
				'outOfStock'     => __( 'Out of stock: %s', 'tier-pricing-table' ),
				/* translators: %d: number of products */
				'pasteAdded'     => __( '%d products added to the order.', 'tier-pricing-table' ),
				'pasteAddedOne'  => __( '1 product added to the order.', 'tier-pricing-table' ),
				'pasteEmpty'     => __( 'Paste at least one line: a SKU, then a quantity.', 'tier-pricing-table' ),
				// translators: %s: the SKUs of the lines without a quantity.
				'noQuantity'     => __( 'No quantity on the line, 1 added: %s', 'tier-pricing-table' ),
				'error'          => __( 'Something went wrong. Try again.', 'tier-pricing-table' ),
				'loading'        => __( 'Loading products…', 'tier-pricing-table' ),
				'sheetEmpty'     => __( 'There are no products to order here yet.', 'tier-pricing-table' ),
				'restored'       => __( 'Your unfinished order was restored.', 'tier-pricing-table' ),
				'clear'          => __( 'Clear', 'tier-pricing-table' ),
				'toCart'         => __( 'Added to your cart. Opening the cart…', 'tier-pricing-table' ),
				'toCheckout'     => __( 'Added to your cart. Opening checkout…', 'tier-pricing-table' ),
			),
		);

		/**
		 * The form's settings for its script (the settings screen's preview changes them).
		 */
		return (array) apply_filters( 'tiered_pricing_table/quick_order/config', $config );
	}

	protected function getAccentColor(): string {
		$color = (string) $this->getContainer()->getSettings()->get( 'selected_quantity_color', '#3858e9' );

		return sanitize_hex_color( $color ) ? $color : '#3858e9';
	}

	/**
	 * The places that show the form, for "View the form" in the settings: the form's page first, then published
	 * posts and pages with the block or the shortcode, then the My Account tab. A form placed in a theme template,
	 * a synced pattern or a widget is not found.
	 *
	 * @return array<int, array{title: string, url: string, path: string}>
	 */
	public static function getFormPlaces( int $formId = QuickOrderForms::MAIN ): array {
		$ids    = array();
		$pageId = QuickOrderForms::getPage( $formId );

		if ( $pageId ) {
			$ids[] = $pageId;
		}

		foreach ( QuickOrderForms::getPlacements()['posts'][ $formId ] ?? array() as $postId ) {
			if ( ! in_array( $postId, $ids, true ) ) {
				$ids[] = $postId;
			}
		}

		$home   = untrailingslashit( home_url() );
		$places = array();

		foreach ( array_slice( $ids, 0, 10 ) as $id ) {
			$url   = (string) get_permalink( $id );
			$title = trim( wp_strip_all_tags( get_the_title( $id ) ) );

			$places[] = array(
				'title' => '' !== $title ? $title : __( '(no title)', 'tier-pricing-table' ),
				'url'   => $url,
				'path'  => 0 === strpos( $url, $home ) ? substr( $url, strlen( $home ) ) : '',
			);
		}

		if ( QuickOrderSettingsSection::isMyAccountEnabled() && QuickOrderSettingsSection::getMyAccountFormId() === $formId && function_exists( 'wc_get_account_endpoint_url' ) ) {
			$places[] = array(
				/* translators: %s: title of the My Account tab */
				'title' => sprintf( __( 'My Account: %s', 'tier-pricing-table' ), QuickOrderSettingsSection::getMyAccountTitle() ),
				'url'   => wc_get_account_endpoint_url( self::ENDPOINT ),
				'path'  => '',
			);
		}

		return $places;
	}

	/**
	 * Whether shoppers can reach a form anywhere: a page or post with the block or the shortcode, the My Account
	 * tab, or a place the settings do not link to (a synced pattern, an edited theme template, a widget).
	 */
	public static function isShownAnywhere( int $formId = QuickOrderForms::MAIN ): bool {
		return (bool) self::getFormPlaces( $formId ) || isset( QuickOrderForms::getPlacements()['elsewhere'][ $formId ] );
	}

	/**
	 * Whether a form is in a template, synced pattern or widget (found, but with no page to link to).
	 */
	public static function isShownElsewhere( int $formId = QuickOrderForms::MAIN ): bool {
		return isset( QuickOrderForms::getPlacements()['elsewhere'][ $formId ] );
	}

	/**
	 * The page made with "Create a page with the form", while it is still there.
	 */
	public static function getFormPage(): int {
		$pageId = (int) get_option( QuickOrderSettingsSection::getOptionID( 'page' ), 0 );

		if ( ! $pageId || ! in_array( get_post_status( $pageId ), array( 'publish', 'private', 'draft' ), true ) ) {
			return 0;
		}

		return $pageId;
	}
}
