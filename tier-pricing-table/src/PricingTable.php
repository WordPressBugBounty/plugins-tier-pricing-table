<?php namespace TierPricingTable;

use TierPricingTable\Admin\ProductPage\AdvanceOptionsForVariableProduct;
use TierPricingTable\Admin\ProductPage\TieredPricingTab;
use TierPricingTable\Core\ServiceContainer;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Frontend\Frontend;
use TierPricingTable\Settings\Sections\GeneralSection\GeneralSection;
use TierPricingTable\Settings\Settings;
use WC_Product;
use WC_Product_Data_Store_CPT;
use WC_Product_Variable;
use WC_Product_Variation;

class PricingTable {

	use ServiceContainerTrait;

	private static $instance;

	private function __construct() {}

	public static function getInstance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Main function for rendering pricing table for product
	 *
	 * @param  int  $parentProductID
	 * @param  int  $variationID
	 * @param  array  $settings
	 */
	public function renderPricingTable( $parentProductID = 0, $variationID = null, array $settings = array() ) {

		if ( apply_filters( 'tiered_pricing_table/should_render_pricing_table', true, $parentProductID, $variationID,
						$settings ) === false ) {
			return;
		}

		$parentProduct = wc_get_product( $parentProductID );

		if ( ! $parentProduct ) {
			return;
		}

		$settings = self::sanitizeStyles( wp_parse_args( $settings, $this->getDefaultSettings( $parentProductID ) ) );

		// shortcode and block attributes arrive as strings: "yes" / "no" for the two switches the views test as booleans
		foreach ( array( 'show_discount_column', 'clickable_rows' ) as $switch ) {
			if ( isset( $settings[ $switch ] ) && is_string( $settings[ $switch ] ) ) {
				$settings[ $switch ] = wc_string_to_bool( $settings[ $switch ] );
			}
		}

		// If the product is variable, but no specific variation is passed - check for default
		if ( ! $variationID && TierPricingTablePlugin::isVariableProductSupported( $parentProduct ) ) {
			$variationID = $this->getDefaultVariation( $parentProduct );
		}

		$ajaxVariationsThreshold = apply_filters( 'tiered_pricing_table/ajax_variations_threshold', 10 );

		// Use variation if exists, otherwise the parent product is used
		$productId = $variationID ? $variationID : $parentProduct->get_id();
		$product   = wc_get_product( $productId );

		$supportedTypes = array_merge( TierPricingTablePlugin::getSupportedSimpleProductTypes(),
				TierPricingTablePlugin::getSupportedVariableProductTypes() );

		// Exit if product is not valid
		if ( ! $product || ! in_array( $parentProduct->get_type(), $supportedTypes ) ) {
			return;
		}

		$settings = apply_filters( 'tiered_pricing_table/display_settings', $settings, $productId );

		Frontend::enqueueAssets();

		if ( 'tooltip' === $settings['display_type'] ) {
			wp_enqueue_script( 'jquery-ui-tooltip' );
		}

		$hidden = ( 'tooltip' === $settings['display_type'] || ! $settings['display'] );

		do_action( 'tiered_pricing_table/before_rendering_tiered_pricing', $parentProduct, $variationID, $settings );

		$loadVariationByAjax = true;

		?>
		<div class="clear"></div>
		<div class="tpt__tiered-pricing <?php echo esc_attr( $hidden ? 'tpt__hidden' : '' ); ?>"
		     data-settings="<?php echo esc_attr( json_encode( $settings ) ); ?>"
		     data-display-context="<?php echo esc_attr( $settings['display_context'] ); ?>"
		     data-display-type="<?php echo esc_attr( $settings['display_type'] ); ?>"
		     data-product-id="<?php echo esc_attr( $parentProduct->get_id() ); ?>"
		     data-product-type="<?php echo esc_attr( $parentProduct->get_type() ); ?>"

				<?php if ( TierPricingTablePlugin::isVariableProductSupported( $parentProduct ) ) : ?>
					<?php
					$loadVariationByAjax       = count( $parentProduct->get_children() ) > $ajaxVariationsThreshold;
					$variableProductSamePrices = AdvanceOptionsForVariableProduct::isVariableProductSamePrices( $parentProduct->get_id() );
					?>
					data-load-variation-by-ajax="<?php echo esc_attr( wc_bool_to_string( $loadVariationByAjax ) ); ?>"
					data-variable-product-same-prices="<?php echo esc_attr( wc_bool_to_string( $variableProductSamePrices ) ); ?>"
				<?php endif; ?>>

			<?php $this->renderPricingTableHTML( $parentProduct, $product, $settings ); ?>
		</div>

		<?php if ( TierPricingTablePlugin::isVariableProductSupported( $parentProduct ) && ! $loadVariationByAjax ) : ?>
			<div class="tpt__tiered-pricing-preloaded-variations" style="display:none">
				<?php foreach ( $parentProduct->get_available_variations( 'objects' ) as $childProduct ) : ?>
					<div class="tiered-pricing-preloaded-variation"
					     data-variation-id="<?php echo esc_attr( $childProduct->get_id() ); ?>"
					     data-display-context="<?php echo esc_attr( $settings['display_context'] ); ?>">
						<?php $this->renderPricingTableHTML( $parentProduct, $childProduct, $settings ); ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
		/**
		 * After the pricing layout and its wrapper. The savings badge uses it for its "after the table" position.
		 *
		 * @param  WC_Product  $parentProduct
		 * @param  int|null  $variationID
		 * @param  array  $settings
		 */
		do_action( 'tiered_pricing_table/after_rendering_tiered_pricing', $parentProduct, $variationID, $settings );
	}

	/**
	 * The design styles become part of a template file name: only plain names (style-3) are kept, anything else
	 * (a path, a "..") becomes the default style. Every way into the layouts passes here: the shortcode, the block,
	 * the Elementor widget, the product page and the variation request.
	 *
	 * @param  array  $settings
	 *
	 * @return array
	 */
	public static function sanitizeStyles( array $settings ): array {
		foreach ( array( 'table_style', 'blocks_style', 'options_style', 'dropdown_style', 'plain_text_style' ) as $styleKey ) {
			if ( isset( $settings[ $styleKey ] ) && ! preg_match( '/^[a-z0-9_-]+$/', (string) $settings[ $styleKey ] ) ) {
				$settings[ $styleKey ] = 'default';
			}
		}

		return $settings;
	}

	/**
	 * Whether a layout template has a file (in the theme or the plugin), checked once per request.
	 */
	protected static function templateExists( string $template ): bool {
		static $exists = array();

		if ( ! isset( $exists[ $template ] ) ) {
			$file                = ServiceContainer::getInstance()->getFileManager()->locateTemplate( $template );
			$exists[ $template ] = is_string( $file ) && '' !== $file && is_file( $file );
		}

		return $exists[ $template ];
	}

	/**
	 * Render pricing table without wrapper
	 *
	 * @param  WC_Product  $parentProduct
	 * @param  WC_Product  $product
	 * @param  array  $settings
	 */
	public function renderPricingTableHTML(
			WC_Product $parentProduct,
			WC_Product $product,
			array $settings = array()
	) {

		$settings = self::sanitizeStyles( wp_parse_args( $settings, $this->getDefaultSettings( $parentProduct->get_id() ) ) );

		// Don't get rules from variable product when variation is empty
		if ( in_array( $parentProduct->get_type(),
						TierPricingTablePlugin::getSupportedVariableProductTypes() ) && ! ( $product instanceof WC_Product_Variation ) ) {
			// Empty rule
			$priceRule = new PricingRule( $product->get_id() );
		} else {
			$priceRule = PriceManager::getPricingRule( $product->get_id() );
		}

		// What the layout shows: the rule as it is, or, when the minimum quantity reaches the tiers, a rule that
		// starts at the minimum (see getTableView())
		$tableView = ! empty( $priceRule->getRules() ) ? self::getTableView( $priceRule, $product ) : null;

		// If there are tiers to show
		if ( $tableView && ! empty( $tableView['rule']->getRules() ) ) {

			$displayType        = $settings['display_type'];
			$availableTemplates = TierPricingTablePlugin::getAvailablePricingLayouts();

			$templateType = array_key_exists( $settings['display_type'], $availableTemplates ) ? $displayType : 'table';

			if ( 'tooltip' === $displayType ) {
				$templateType = 'table';
			}

			if ( 'table' === $displayType ) {
				$style = $settings['table_style'];

				if ( $style !== 'default' ) {
					$templateType = 'table-' . $style;
				} else {
					$templateType = 'table';
				}
			}

			if ( 'blocks' === $displayType ) {
				$style = $settings['blocks_style'];

				if ( $style !== 'default' ) {
					$templateType = 'blocks-' . $style;
				} else {
					$templateType = 'blocks';
				}
			}

			if ( 'options' === $displayType ) {
				$style = $settings['options_style'];

				if ( $style !== 'default' ) {
					$templateType = 'options-' . $style;
				} else {
					$templateType = 'options';
				}
			}

			// layouts with a single style option: dropdown, plain text
			$styledLayouts = array(
				'dropdown'   => 'dropdown_style',
				'plain-text' => 'plain_text_style',
			);

			if ( isset( $styledLayouts[ $displayType ] ) ) {
				$style        = $settings[ $styledLayouts[ $displayType ] ] ?? 'default';
				$templateType = 'default' !== $style && '' !== $style ? $displayType . '-' . $style : $displayType;
			}

			$template = "tiered-pricing-$templateType.php";

			// a style without a file (a mistyped shortcode attribute, a style a theme stopped providing): the layout's
			// own default style
			if ( ! self::templateExists( 'frontend/' . $template ) ) {
				$template = 'tiered-pricing-' . ( 'tooltip' !== $displayType && array_key_exists( $displayType, $availableTemplates ) ? $displayType : 'table' ) . '.php';
			}

			do_action( 'tiered_pricing_table/before_rendering_tiered_pricing/inner', $priceRule, $product, $settings );

			$this->getContainer()->getFileManager()->includeTemplate( 'frontend/' . $template, array(
					'pricing_rule'  => $tableView['rule'],
					'price_rules'   => $tableView['rule']->getRules(),
					// the price of the first row: the product's price, or the tier price at the minimum
					'real_price'    => $tableView['price'],
					'base_discount' => $tableView['discount'],
					'product_name'  => $product->get_name(),
					'product_id'    => $product->get_id(),
					'product'       => $product,
					'minimum'       => $priceRule->getMinimum( true ),
					'settings'      => $settings,
					'pricing_type'  => $priceRule->getType(),
					'id'            => $this->getUniqueTieredPricingId(),
			) );

			$this->renderMoreTiersLink( $parentProduct );
		} else {
			// Provide fallback data for products without pricing rules,
			// which allows the frontend JS (e.g. dynamic totals, you save, etc.)
			// to function for all products via the 'tiered_price_update' event.
			// A minimum quantity above every tier leaves one price, the last tier's: no table, but that price.
			$fallbackPrice = $tableView ? $tableView['price'] : $product->get_price();

			$price_incl_taxes = wc_get_price_including_tax( $product, array(
					'price' => $fallbackPrice,
			) );

			$price_excl_taxes = wc_get_price_excluding_tax( $product, array(
					'price' => $fallbackPrice,
			) );

			$sale_price = $product->get_sale_price();

			if ( $sale_price ) {
				$sale_price = wc_get_price_to_display( $product, array(
						'price' => $sale_price,
				) );
			}

			$regular_price = wc_get_price_to_display( $product, array(
					'price' => $product->get_regular_price(),
			) );

			$price = wc_get_price_to_display( $product, array(
					'price' => $product->get_price(),
			) );

			?>
			<div style="display:none;"
			     class="tiered-pricing-fallback-data"
			     data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
			     data-price-rules="{}"
			     data-minimum="<?php echo esc_attr( $priceRule->getMinimum( true ) ); ?>"
			     data-product-name="<?php echo esc_attr( $product->get_name() ); ?>"
			     data-regular-price="<?php echo esc_attr( $regular_price ); ?>"
			     data-sale-price="<?php echo esc_attr( $sale_price ); ?>"
			     data-price="<?php echo esc_attr( $price ); ?>"
			     data-product-price-suffix="<?php echo esc_attr( $product->get_price_suffix() ); ?>"
			     data-tiered-price="<?php echo esc_attr( wc_get_price_to_display( $product, array( 'price' => $fallbackPrice ) ) ); ?>"
			     data-tiered-price-exclude-taxes="<?php echo esc_attr( $price_excl_taxes ); ?>"
			     data-tiered-price-include-taxes="<?php echo esc_attr( $price_incl_taxes ); ?>"
			></div>
			<?php

			/**
			 * A product or variation is shown without a pricing layout (it has no tiers). Request a Quote prints a
			 * variation's quote button here, which no pricing layout carries.
			 *
			 * @param  WC_Product  $parentProduct
			 * @param  WC_Product  $product
			 * @param  array  $settings
			 */
			do_action( 'tiered_pricing_table/tiered_pricing/without_tiers', $parentProduct, $product, $settings );
		}
	}

	/**
	 * Discount of a tier as the store shows it: a percentage, the amount saved per item, or both.
	 *
	 * @param  float  $percent  Discount in percent, as the templates compute it.
	 * @param  PricingRule  $pricingRule
	 * @param  WC_Product  $product
	 * @param  int|null  $quantity  Tier quantity, or null for the base tier (its discount is the sale price).
	 * @param  array  $settings  Renderer settings.
	 * @param  string  $style  'plain' ("10%", "$4.50", "10% ($4.50)") or 'off' ("10% off", "$4.50 off", "10% off, save $4.50").
	 *
	 * @return string HTML
	 */
	/**
	 * Decimals shown on a percentage discount ("10.14%" with 2, "10%" with 0): none when the store rounds
	 * percentages to whole numbers (the "Round percentages" setting), two otherwise.
	 *
	 * @param  float  $percent  The discount percentage.
	 * @param  WC_Product|null  $product
	 * @param  PricingRule|null  $pricingRule
	 *
	 * @return int
	 */
	public static function discountDecimals( float $percent, ?WC_Product $product = null, ?PricingRule $pricingRule = null ): int {
		/**
		 * Filter the number of decimals of displayed percentage discounts.
		 *
		 * @param  int  $decimals  0 when the "Round percentages" setting is on, 2 otherwise.
		 * @param  float  $percent  The discount percentage before rounding.
		 * @param  WC_Product|null  $product
		 * @param  PricingRule|null  $pricingRule
		 */
		$default  = 'yes' === get_option( Settings::SETTINGS_PREFIX . 'round_discount_percentage', 'no' ) ? 0 : 2;
		$decimals = apply_filters( 'tiered_pricing_table/discount/decimals', $default, $percent, $product, $pricingRule );

		return max( 0, (int) $decimals );
	}

	public static function formatDiscount(
			float $percent,
			PricingRule $pricingRule,
			WC_Product $product,
			?int $quantity,
			array $settings,
			string $style = 'plain'
	): string {
		$format = $settings['discount_format'] ?? 'percentage';
		$format = in_array( $format, array( 'percentage', 'amount', 'both' ), true ) ? $format : 'percentage';

		$percentLabel = round( $percent, self::discountDecimals( $percent, $product, $pricingRule ) ) . '%';
		$amountLabel  = '';

		if ( 'percentage' !== $format ) {
			$saving = 0;

			if ( null === $quantity ) {
				if ( $product->is_on_sale() ) {
					$saving = (float) $product->get_regular_price() - (float) $product->get_sale_price();
				}
			} else {
				$base   = CalculationLogic::calculateDiscountBasedOnRegularPrice() ? $product->get_regular_price() : $product->get_price();
				$saving = (float) $base - (float) $pricingRule->getTierPrice( $quantity, false );
			}

			$amountLabel = wc_price( wc_get_price_to_display( $product, array( 'price' => max( 0, $saving ) ) ) );
		}

		if ( 'off' === $style ) {
			switch ( $format ) {
				case 'amount':
					// translators: %s: amount saved per item
					return sprintf( __( '%s off', 'tier-pricing-table' ), $amountLabel );
				case 'both':
					// translators: 1: discount percentage, 2: amount saved per item
					return sprintf( __( '%1$s off, save %2$s', 'tier-pricing-table' ), $percentLabel, $amountLabel );
				default:
					// translators: %s: discount percentage
					return sprintf( __( '%s off', 'tier-pricing-table' ), $percentLabel );
			}
		}

		switch ( $format ) {
			case 'amount':
				return $amountLabel;
			case 'both':
				return $percentLabel . ' (' . $amountLabel . ')';
			default:
				return $percentLabel;
		}
	}

	/**
	 * The "Spacing" and "Cell padding" options as a style attribute for a layout's root element: CSS
	 * variables the stylesheet reads for the gap between tiers and the padding inside table cells.
	 * Empty when neither option is set (each style keeps its own spacing and padding).
	 */
	public static function layoutStyleAttribute( array $settings ): string {
		$variables = array();

		foreach ( array( 'layout_spacing' => '--tiered-pricing-gap', 'cell_padding' => '--tiered-pricing-cell-padding' ) as $option => $variable ) {
			$value = $settings[ $option ] ?? '';

			if ( '' === $value || null === $value || ! is_numeric( $value ) ) {
				continue;
			}

			$variables[] = $variable . ': ' . max( 0, min( 80, (int) $value ) ) . 'px';
		}

		return $variables ? ' style="' . esc_attr( implode( '; ', $variables ) ) . '"' : '';
	}

	/**
	 * @deprecated 7.1.9 Use layoutStyleAttribute().
	 */
	public static function spacingAttribute( array $settings ): string {
		return self::layoutStyleAttribute( $settings );
	}

	/**
	 * Tiers the last rendered layout left out because of the "tiers per grid item" limit.
	 */
	protected static $hiddenTiers = 0;

	/**
	 * An option's total at its own quantity, as the Options layout shows it on the selected option (the product page's
	 * script updates it when the quantity changes; the layout preview and the page before any change show this one):
	 * the regular total struck through when the price is lower, and the total.
	 *
	 * @param  float  $unitPrice  The option's price per item, as displayed.
	 * @param  float  $regularUnitPrice  The regular price per item, as displayed.
	 * @param  int  $quantity  The option's quantity.
	 *
	 * @return array{original: string, discounted: string} HTML
	 */
	public static function optionTotals( float $unitPrice, float $regularUnitPrice, int $quantity ): array {
		$quantity = max( 1, $quantity );

		return array(
			'original'   => $regularUnitPrice > $unitPrice + 0.00001 ? '<del>' . wc_price( $regularUnitPrice * $quantity ) . '</del>' : '',
			'discounted' => wc_price( $unitPrice * $quantity ),
		);
	}

	/**
	 * Tier rows in the configured order (ascending by quantity, or the biggest discount first), cut to
	 * the "tiers per grid item" limit when one is set.
	 *
	 * @param  string[]  $rows  Rendered rows, ascending.
	 * @param  array  $settings  Renderer settings.
	 *
	 * @return string HTML (the rows were escaped when rendered)
	 */
	public static function orderTiers( array $rows, array $settings ): string {
		if ( 'desc' === ( $settings['tiers_order'] ?? 'asc' ) ) {
			$rows = array_reverse( $rows );
		}

		$limit             = (int) ( $settings['tiers_limit'] ?? 0 );
		self::$hiddenTiers = 0;

		if ( $limit > 0 && count( $rows ) > $limit ) {
			self::$hiddenTiers = count( $rows ) - $limit;
			$rows              = array_slice( $rows, 0, $limit );
		}

		return implode( '', $rows );
	}

	/**
	 * The "+N more tiers" link to the product page, after a layout the limit shortened.
	 */
	protected function renderMoreTiersLink( WC_Product $parentProduct ) {
		$hidden            = self::$hiddenTiers;
		self::$hiddenTiers = 0;

		if ( $hidden < 1 ) {
			return;
		}

		/* translators: %d: number of tiers not listed */
		$label = sprintf( _n( '+%d more tier', '+%d more tiers', $hidden, 'tier-pricing-table' ), $hidden );

		echo '<a class="tiered-pricing-more-tiers" href="' . esc_url( $parentProduct->get_permalink() ) . '">' . esc_html( $label ) . '</a>';
	}

	protected function getDefaultSettings( $productId = false ): array {
		$hasRules = true;

		if ( $productId ) {
			$product = wc_get_product( $productId );
			if ( $product ) {
				$hasRules = $this->productHasPricingRules( $product );
			}
		}

		$showTotalPrice = $hasRules ? $this->getContainer()->getSettings()->get( 'show_total_price',
						'no' ) === 'yes' : $this->getContainer()->getSettings()->get( 'show_total_price_non_tiered',
						'no' ) === 'yes';

		$settings = array(
				'display_context'       => 'product-page',
				'display'               => GeneralSection::isAutomaticDisplayEnabled(),
				'display_type'          => $this->getContainer()->getSettings()->get( 'display_type', 'table' ),
				'title'                 => $this->getContainer()->getSettings()->get( 'table_title', '' ),
				'table_class'           => $this->getContainer()->getSettings()->get( 'table_css_class', '' ),
				'quantity_column_title' => $this->getContainer()->getSettings()->get( 'head_quantity_text',
						__( 'Quantity', 'tier-pricing-table' ) ),
				'price_column_title'    => $this->getContainer()->getSettings()->get( 'head_price_text',
						__( 'Price', 'tier-pricing-table' ) ),
				'discount_column_title' => $this->getContainer()->getSettings()->get( 'head_discount_text',
						__( 'Discount', 'tier-pricing-table' ) ),
				'quantity_type'         => $this->getContainer()->getSettings()->get( 'quantity_type', 'range' ),
				'show_discount_column'  => $this->getContainer()->getSettings()->get( 'show_discount_column',
								'yes' ) === 'yes',
				'clickable_rows'        => $this->getContainer()->getSettings()->get( 'clickable_table_rows',
								'yes' ) === 'yes',
				'active_tier_color'     => $this->getContainer()->getSettings()->get( 'selected_quantity_color',
						'#3858e9' ),
				'discount_format'       => $this->getContainer()->getSettings()->get( 'discount_format', 'percentage' ),
				'layout_spacing'        => $this->getContainer()->getSettings()->get( 'layout_spacing', '' ),
				'cell_padding'          => $this->getContainer()->getSettings()->get( 'cell_padding', '' ),
				'discount_badge_color'  => $this->getContainer()->getSettings()->get( 'discount_badge_color', '' ),
				'active_tier_border'    => $this->getContainer()->getSettings()->get( 'table_active_border', 'no' ),
				'tiers_order'           => $this->getContainer()->getSettings()->get( 'tiers_order', 'asc' ),
				'tooltip_border'        => $this->getContainer()->getSettings()->get( 'tooltip_border',
								'yes' ) === 'yes',

				'table_style'    => GeneralSection::getPricingTableStyle(),
				'compact_layout' => $this->getContainer()->getSettings()->get( 'compact_layout', 'no' ),
				'blocks_style'   => GeneralSection::getPricingBlocksStyle(),
				'options_style'  => GeneralSection::getPricingOptionsStyle(),

				'dropdown_style'   => GeneralSection::getPricingDropdownStyle(),
				'plain_text_style' => GeneralSection::getPricingPlainTextStyle(),

				'options_show_total'                  => GeneralSection::isShowOptionTotal(),
				'options_show_original_product_price' => GeneralSection::isShowOriginalProductPrice(),
				'options_show_default_option'         => GeneralSection::isDefaultOptionEnabled(),

				'options_default_option_text' => GeneralSection::getDefaultOptionText(),
				'options_option_text'         => GeneralSection::getOptionText(),

				'plain_text_show_default_option' => GeneralSection::isPlainTextFirstTierEnabled(),
				'plain_text_highlight_active'    => GeneralSection::isPlainTextHighlightEnabled(),
				'plain_text_option_text'         => GeneralSection::getPlainTextTemplate(),
				'plain_text_default_option_text' => GeneralSection::getPlainTextFirstTierTemplate(),

				'update_price_on_product_page'  => $this->getContainer()->getSettings()->get( 'update_price_on_product_page',
								'yes' ) === 'yes',
				'show_tiered_price_as_discount' => $this->getContainer()->getSettings()->get( 'show_tiered_price_as_discount',
								'yes' ) === 'yes',
				'show_total_price'              => $showTotalPrice,
				// a new unit price lights up for a moment on the product page (setting, then the filter)
				'highlight_price_change'        => (bool) apply_filters( 'tiered_pricing_table/frontend/highlight_price_change',
						'no' !== $this->getContainer()->getSettings()->get( 'highlight_price_change', 'yes' ) ),
		);

		if ( $productId ) {
			$template = TieredPricingTab::getProductTemplate( $productId );

			if ( 'default' !== $template ) {
				$settings['display_type'] = $template;
			}
		}

		// the unit follows the layout that is actually rendered, including a per-product template
		$quantity_measurement = $this->getQuantityMeasurement( $settings['display_type'] );

		$settings['quantity_measurement_singular'] = $quantity_measurement['singular'];
		$settings['quantity_measurement_plural']   = $quantity_measurement['plural'];

		if ( $productId ) {
			$baseUnitName = TieredPricingTab::getProductBaseUnitName( $productId );

			if ( $baseUnitName['singular'] && $baseUnitName['plural'] ) {
				$settings['quantity_measurement_singular'] = $baseUnitName['singular'];
				$settings['quantity_measurement_plural']   = $baseUnitName['plural'];
			}
		}

		return $settings;
	}

	/**
	 * Quantity unit labels for a layout: tables and the tooltip share one option, blocks have their own
	 * (defaulting to pieces); the other layouts show no unit.
	 *
	 * @return array{singular: string, plural: string}
	 */
	public function getQuantityMeasurement( string $displayType ): array {
		$stored = array( 'singular' => '', 'plural' => '' );

		if ( in_array( $displayType, array( 'table', 'horizontal-table', 'tooltip' ), true ) ) {
			$stored = $this->getContainer()->getSettings()->get( 'table_quantity_measurement', $stored );
		} elseif ( 'blocks' === $displayType ) {
			$stored = $this->getContainer()->getSettings()->get( 'blocks_quantity_measurement', array(
					'singular' => _n( 'piece', 'pieces', 1, 'tier-pricing-table' ),
					'plural'   => _n( 'piece', 'pieces', 2, 'tier-pricing-table' ),
			) );
		}

		$stored = is_array( $stored ) ? $stored : array();

		return array(
				'singular' => (string) ( $stored['singular'] ?? '' ),
				'plural'   => (string) ( $stored['plural'] ?? '' ),
		);
	}

	protected function getUniqueTieredPricingId() {
		return preg_replace( '/[0-9]+/', '', strtolower( wp_generate_password( 20, false ) ) );
	}

	protected function getDefaultVariation( WC_Product_Variable $product ): ?int {

		$defaultVariation = AdvanceOptionsForVariableProduct::getDefaultVariation( $product->get_id() );

		if ( $defaultVariation ) {
			return $defaultVariation->get_id();
		}

		$defaultAttributes = $product->get_default_attributes();

		if ( ! empty( $defaultAttributes ) ) {

			$defaultAttributesKeys = array_map( function ( $attribute ) {
				return 'attribute_' . $attribute;
			}, array_keys( $defaultAttributes ) );

			$defaultAttributes = array_combine( $defaultAttributesKeys, $defaultAttributes );

			return ( new WC_Product_Data_Store_CPT() )->find_matching_product_variation( $product, $defaultAttributes );
		}

		return null;
	}

	public function productHasPricingRules( WC_Product $product ): bool {

		if ( TierPricingTablePlugin::isSimpleProductSupported( $product ) ) {
			$pricingRule = PriceManager::getPricingRule( $product->get_id() );

			return ! empty( $pricingRule->getRules() );
		}

		if ( TierPricingTablePlugin::isVariableProductSupported( $product ) && $product instanceof WC_Product_Variable ) {

			// Do not check if product has tiered pricing for variable product by default.
			// If a variable product has many variations, it can take many resources to check every variation for rules existing.
			// The downside is that the plugin will send an AJAX request for each variant selection on the product page even if a product does not have any tiered pricing
			if ( ! apply_filters( 'tiered_pricing_table/check_if_variable_product_has_rules', false, $product ) ) {
				return true;
			}

			$hasTieredPricing = $this->getContainer()->getCache()->getProductData( $product, 'product_has_rules' );

			if ( 'no' === $hasTieredPricing ) {
				return false;
			}

			if ( 'yes' === $hasTieredPricing ) {
				return true;
			}

			// Variation IDs with primed post and meta caches: no per-variation queries, no attribute or image work.
			foreach ( PriceManager::primeProducts( $product->get_visible_children() ) as $variationId ) {
				$pricingRule = PriceManager::getPricingRule( $variationId );
				
				if ( ! empty( $pricingRule->getRules() ) ) {
					$this->getContainer()->getCache()->setProductData( $product, 'product_has_rules', 'yes' );
					
					return true;
				}
			}

			$this->getContainer()->getCache()->setProductData( $product, 'product_has_rules', 'no' );
		}

		return false;
	}


	/**
	 * What a pricing layout shows for a rule. The layouts draw a first row from the minimum quantity up to the first
	 * tier at the product's price, then one row per tier. When the minimum reaches the tiers (a minimum of 6 and a
	 * first tier at 6), that first row would show a price nobody pays: the table starts at the minimum instead. The
	 * tier that applies at the minimum becomes the first row, with its price and discount, and the tiers that end
	 * below the minimum drop out.
	 *
	 * @return array{rule: PricingRule, price: float|string, discount: float|null} The rule to draw (a copy when
	 *     it changes), the price of the first row and its discount (null: the layout works it out as before).
	 */
	public static function getTableView( PricingRule $pricingRule, WC_Product $product ): array {
		$rules   = $pricingRule->getRules();
		$minimum = (int) $pricingRule->getMinimum( true );
		$view    = array(
			'rule'     => $pricingRule,
			'price'    => $product->get_price(),
			'discount' => null,
		);

		if ( empty( $rules ) || (int) array_keys( $rules )[0] > $minimum ) {
			return $view;
		}

		$priceAtMinimum = $pricingRule->getTierPrice( $minimum, false );

		if ( false === $priceAtMinimum ) {
			return $view;
		}

		$reached = array_filter( array_keys( $rules ), function ( $quantity ) use ( $minimum ) {
			return (int) $quantity <= $minimum;
		} );
		$tier    = max( $reached );

		$table = clone $pricingRule;
		$table->setRules( array_filter( $rules, function ( $quantity ) use ( $minimum ) {
			return (int) $quantity > $minimum;
		}, ARRAY_FILTER_USE_KEY ) );

		// the first row's discount, worked out like the layouts do for the other rows
		if ( $pricingRule->isPercentage() ) {
			$discount = (float) $rules[ $tier ];
		} else {
			$base     = CalculationLogic::calculateDiscountBasedOnRegularPrice() ? $product->get_regular_price() : $product->get_price();
			$discount = PriceManager::calculateDiscount( $base, $priceAtMinimum );
		}

		return apply_filters( 'tiered_pricing_table/table/view', array(
			'rule'     => $table,
			'price'    => $priceAtMinimum,
			'discount' => $discount,
		), $pricingRule, $product );
	}

}