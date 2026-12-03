<?php namespace TierPricingTable\Addons\NonLoggedInUsers;

use TierPricingTable\Addons\NonLoggedInUsers\Visibility\ClosedStoreService;
use TierPricingTable\Settings\Settings;
use WC_Product;
use WP_Block;

/**
 * "Login link instead of the buy button" (with "Require login to purchase"): guests get a link to the login page where
 * the quantity box and the add to cart button would be, on the product page and on product cards, for the products
 * the guest options apply to. After the login they come back to the product. Everything else around the button (the
 * tiered pricing, the quote button, the variation choice) stays.
 *
 * The address, the text and the attributes of the link: filter tiered_pricing_table/guests/login_link.
 *
 * @since 8.4.9
 */
class GuestLoginLink {

	const OPTION = 'non_logged_in_users_login_link';

	const FORM_BLOCK = 'woocommerce/add-to-cart-with-options';

	/**
	 * The product whose classic add to cart form is being printed.
	 *
	 * @var int
	 */
	protected $formProductId = 0;

	/**
	 * Where the swap in a classic form stands: '' (none), 'quantity', 'between' or 'button'.
	 *
	 * @var string
	 */
	protected $state = '';

	/**
	 * The output buffer level of the part being swapped.
	 *
	 * @var int
	 */
	protected $bufferLevel = 0;

	/**
	 * How many Add to Cart + Options blocks are rendering: WooCommerce fires the classic hooks inside its own output
	 * buffers there, so the classic swap stays out.
	 *
	 * @var int
	 */
	protected $blockDepth = 0;

	public static function isEnabled(): bool {
		return 'yes' === get_option( Settings::SETTINGS_PREFIX . self::OPTION, 'no' );
	}

	public function __construct() {
		// product cards: classic templates and the Product Button block (WooCommerce runs this filter for both); late,
		// so it replaces what other code made of the button
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'filterLoopLink' ), 999, 2 );
		// the quantity box this plugin adds to product cards
		add_filter( 'tiered_pricing_table/catalog/show_quantity_field', array( $this, 'filterQuantityField' ), 10, 2 );

		// the product page, classic templates (and the legacy Add to Cart Form block): the quantity box and the button
		// go, the hooks around them keep their output
		add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'rememberFormProduct' ), PHP_INT_MIN );
		add_action( 'woocommerce_before_add_to_cart_quantity', array( $this, 'startQuantity' ), PHP_INT_MAX );
		add_action( 'woocommerce_after_add_to_cart_quantity', array( $this, 'endQuantity' ), PHP_INT_MIN );
		add_action( 'woocommerce_after_add_to_cart_quantity', array( $this, 'startButton' ), PHP_INT_MAX );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'endButton' ), PHP_INT_MIN );

		// the product page, Add to Cart + Options block: its quantity selector and its button
		add_filter( 'pre_render_block', array( $this, 'enterFormBlock' ), PHP_INT_MAX, 2 );
		add_filter( 'render_block_' . self::FORM_BLOCK, array( $this, 'leaveFormBlock' ), 1 );
		add_filter( 'render_block_woocommerce/add-to-cart-with-options-quantity-selector', array( $this, 'filterQuantityBlock' ), 10, 3 );
		add_filter( 'render_block_woocommerce/product-button', array( $this, 'filterFormButtonBlock' ), 8, 3 );
	}

	/**
	 * Whether the product's buy controls become the login link for this visitor: a guest, a product the guest
	 * options apply to, one that could be added to the cart (not out of stock, not an external or grouped product).
	 *
	 * @param  WC_Product|mixed  $product
	 */
	public function replaces( $product ): bool {
		if ( ! $product instanceof WC_Product || is_user_logged_in() ) {
			return false;
		}

		if ( $product->is_type( array( 'external', 'grouped' ) ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return false;
		}

		return GuestScope::requiresLoginFor( $product );
	}

	/* --- product cards ------------------------------------------------------------------------------- */

	/**
	 * @param  string|mixed  $html
	 * @param  WC_Product|null  $product
	 *
	 * @return string|mixed
	 */
	public function filterLoopLink( $html, $product = null ) {
		if ( ! is_string( $html ) || ! $this->replaces( $product ) ) {
			return $html;
		}

		// the Product Button block: the link takes the place of its button, in the block's wrapper
		if ( false !== strpos( $html, 'wc-block-components-product-button__button' ) ) {
			return $this->replaceBlockButton( $html, $product, 'loop' );
		}

		return self::renderLink( $this->getLink( $product, 'loop', $this->buttonClasses( 'button' ) ) );
	}

	/**
	 * @param  bool|mixed  $show
	 * @param  WC_Product|null  $product
	 *
	 * @return bool|mixed
	 */
	public function filterQuantityField( $show, $product = null ) {
		return $show && $this->replaces( $product ) ? false : $show;
	}

	/* --- the product page, classic templates --------------------------------------------------------- */

	public function rememberFormProduct() {
		global $product;

		$this->formProductId = $product instanceof WC_Product ? $product->get_id() : 0;
	}

	public function startQuantity() {
		if ( '' !== $this->state || $this->blockDepth > 0 ) {
			return;
		}

		global $product;

		// the form's own product only: a grouped product's rows fire the same hooks for each of its products
		if ( ! $product instanceof WC_Product || $product->get_id() !== $this->formProductId || ! $this->replaces( $product ) ) {
			return;
		}

		ob_start();
		$this->bufferLevel = ob_get_level();
		$this->state       = 'quantity';
	}

	public function endQuantity() {
		if ( 'quantity' !== $this->state ) {
			return;
		}

		// another buffer opened inside: the quantity box stays rather than closing the wrong buffer
		if ( ob_get_level() !== $this->bufferLevel ) {
			$this->state = '';

			return;
		}

		ob_end_clean();
		$this->state = 'between';
	}

	public function startButton() {
		if ( 'between' !== $this->state ) {
			return;
		}

		ob_start();
		$this->bufferLevel = ob_get_level();
		$this->state       = 'button';
	}

	public function endButton() {
		if ( 'button' !== $this->state ) {
			return;
		}

		$this->state = '';

		if ( ob_get_level() !== $this->bufferLevel ) {
			return;
		}

		ob_end_clean();

		global $product;

		if ( $product instanceof WC_Product ) {
			echo self::renderLink( $this->getLink( $product, 'single', $this->buttonClasses( 'button alt' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderLink()
		}
	}

	/* --- the product page, Add to Cart + Options block --------------------------------------------- */

	/**
	 * @param  string|null  $preRender
	 * @param  array|mixed  $parsedBlock
	 *
	 * @return string|null
	 */
	public function enterFormBlock( $preRender, $parsedBlock ) {
		if ( null === $preRender && is_array( $parsedBlock ) && self::FORM_BLOCK === ( $parsedBlock['blockName'] ?? '' ) ) {
			$this->blockDepth++;
		}

		return $preRender;
	}

	/**
	 * @param  string|mixed  $content
	 *
	 * @return string|mixed
	 */
	public function leaveFormBlock( $content ) {
		if ( $this->blockDepth > 0 ) {
			$this->blockDepth--;
		}

		return $content;
	}

	/**
	 * @param  string|mixed  $content
	 * @param  array|mixed  $block
	 * @param  WP_Block|mixed  $instance
	 *
	 * @return string|mixed
	 */
	public function filterQuantityBlock( $content, $block = null, $instance = null ) {
		return $this->replaces( $this->getBlockProduct( $instance ) ) ? '' : $content;
	}

	/**
	 * The Product Button block inside the Add to Cart + Options block (the one of a product card goes through the
	 * woocommerce_loop_add_to_cart_link filter).
	 *
	 * @param  string|mixed  $content
	 * @param  array|mixed  $block
	 * @param  WP_Block|mixed  $instance
	 *
	 * @return string|mixed
	 */
	public function filterFormButtonBlock( $content, $block = null, $instance = null ) {
		if ( ! is_string( $content ) || ! $instance instanceof WP_Block || empty( $instance->context['woocommerce/isDescendantOfAddToCartWithOptions'] ) ) {
			return $content;
		}

		$product = $this->getBlockProduct( $instance );

		return $this->replaces( $product ) ? $this->replaceBlockButton( $content, $product, 'single' ) : $content;
	}

	/**
	 * @param  WP_Block|mixed  $instance
	 */
	protected function getBlockProduct( $instance ): ?WC_Product {
		$productId = $instance instanceof WP_Block ? (int) ( $instance->context['postId'] ?? 0 ) : 0;

		if ( $productId > 0 ) {
			$product = wc_get_product( $productId );

			return $product instanceof WC_Product ? $product : null;
		}

		global $product;

		return $product instanceof WC_Product ? $product : null;
	}

	/* --- the link ------------------------------------------------------------------------------------ */

	/**
	 * The Product Button block's button (a <button> or an <a>) becomes the link, with the block's button classes and
	 * style, so it looks like the button it replaces.
	 */
	protected function replaceBlockButton( string $html, WC_Product $product, string $context ): string {
		if ( ! preg_match( '/<(button|a)\b[^>]*\bwc-block-components-product-button__button\b[^>]*>.*?<\/\1>/s', $html, $match, PREG_OFFSET_CAPTURE ) ) {
			return $html;
		}

		$tags    = new \WP_HTML_Tag_Processor( $match[0][0] );
		$classes = '';
		$style   = '';

		if ( $tags->next_tag() ) {
			$classes = (string) $tags->get_attribute( 'class' );
			$style   = (string) $tags->get_attribute( 'style' );
		}

		$link = self::renderLink( $this->getLink( $product, $context, self::blockLinkClasses( $classes, 'single' === $context ), $style ) );

		return substr_replace( $html, $link, $match[0][1], strlen( $match[0][0] ) );
	}

	/**
	 * The link's address, text and attributes, after the filter.
	 *
	 * @return array{url: string, text: string, attributes: array<string, mixed>}|mixed
	 */
	protected function getLink( WC_Product $product, string $context, string $classes, string $style = '' ) {
		$attributes = array(
			'class' => trim( $classes . ' tpt-guest-login-link' ),
			'rel'   => 'nofollow',
		);

		if ( '' !== $style ) {
			$attributes['style'] = $style;
		}

		$link = array(
			// the login page, and back to the product after the login
			'url'        => ClosedStoreService::getLoginUrl( (string) $product->get_permalink() ),
			'text'       => self::getText(),
			'attributes' => $attributes,
		);

		/**
		 * The login link guests get instead of the quantity box and the add to cart button ("Require login to
		 * purchase" with "Login link instead of the buy button"). Return an empty url to show no link.
		 *
		 * @since 8.4.9
		 *
		 * @param  array  $link  url, text, and attributes (name => value; the class included; no event handlers).
		 * @param  WC_Product  $product
		 * @param  string  $context  'loop' (product cards) or 'single' (the product page).
		 */
		return apply_filters( 'tiered_pricing_table/guests/login_link', $link, $product, $context );
	}

	/**
	 * The link's text: the guest add-to-cart label, or "Log in to buy".
	 */
	public static function getText(): string {
		$label = trim( (string) get_option( Settings::SETTINGS_PREFIX . 'non_logged_in_users_add_to_cart_label', '' ) );

		return '' !== $label ? $label : __( 'Log in to buy', 'tier-pricing-table' );
	}

	/**
	 * The link as HTML. Attribute names are checked, values escaped; event handler attributes are left out.
	 *
	 * @param  array|mixed  $link
	 */
	public static function renderLink( $link ): string {
		if ( ! is_array( $link ) || empty( $link['url'] ) || ! is_string( $link['url'] ) ) {
			return '';
		}

		$html       = '<a href="' . esc_url( $link['url'] ) . '"';
		$attributes = isset( $link['attributes'] ) && is_array( $link['attributes'] ) ? $link['attributes'] : array();

		foreach ( $attributes as $name => $value ) {
			$name = strtolower( (string) $name );

			if ( 'href' === $name || 0 === strpos( $name, 'on' ) || ! preg_match( '/^[a-z][a-z0-9_.:-]*$/', $name ) ) {
				continue;
			}

			if ( null === $value || false === $value || is_array( $value ) || is_object( $value ) ) {
				continue;
			}

			$html .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}

		return $html . '>' . esc_html( (string) ( $link['text'] ?? '' ) ) . '</a>';
	}

	/**
	 * The Product Button block's button classes without the ones that make it an add to cart button (WooCommerce's
	 * scripts act on those). In the product form the block's own button class goes too: WooCommerce greys out that
	 * button while the form is incomplete (a variable product before its options are chosen).
	 */
	public static function blockLinkClasses( string $classes, bool $inForm = false ): string {
		$drop = array( 'add_to_cart_button', 'ajax_add_to_cart', 'single_add_to_cart_button', 'wc-interactive', 'disabled' );
		$kept = array();

		if ( $inForm ) {
			$drop[] = 'wc-block-components-product-button__button';
		}

		foreach ( preg_split( '/\s+/', trim( $classes ) ) as $class ) {
			if ( '' !== $class && ! in_array( $class, $drop, true ) && 0 !== strpos( $class, 'product_type_' ) ) {
				$kept[] = $class;
			}
		}

		return implode( ' ', array_unique( $kept ) );
	}

	/**
	 * The theme's button classes (block themes add their element class, as WooCommerce does for its buttons).
	 */
	protected function buttonClasses( string $classes ): string {
		$element = function_exists( 'wc_wp_theme_get_element_class_name' ) ? (string) wc_wp_theme_get_element_class_name( 'button' ) : '';

		return trim( $classes . ' ' . $element );
	}
}
