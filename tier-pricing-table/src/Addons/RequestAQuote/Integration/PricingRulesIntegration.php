<?php namespace TierPricingTable\Addons\RequestAQuote\Integration;

use TierPricingTable\Addons\LayoutConfigurator\PreviewProduct;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\RequestAQuote\Models\RequestQuoteForm;
use TierPricingTable\Forms\Form;
use TierPricingTable\PricingRule;

class PricingRulesIntegration {

	public function __construct() {
		// Unified Render for Quote Form Selector
		add_action( 'tiered_pricing_table/admin/tiered_pricing_rules_form/form_end', array( $this, 'renderFormSelect' ),
				10, 4 );

		// Product Level Integration (Saving)
		add_action( 'woocommerce_process_product_meta', array( $this, 'saveProductFormSelect' ) );

		// Variation Level Integration (Saving)
		add_action( 'woocommerce_save_product_variation', array( $this, 'saveVariationFormSelect' ), 10, 2 );

		// Global Rules Integration (Saving)
		add_action( 'tiered_pricing_table/global_pricing/before_updating', array( $this, 'saveGlobalFormSelect' ), 10,
				2 );

		// Role-based Integration (Saving)
		add_action( 'tiered_pricing_table/role_based_rules/save_role_based_rules', array( $this, 'saveRoleBasedMeta' ),
				10, 4 );

		// The product's Tiered Pricing tab says which quote form applies and leads to the field
		add_action( 'tiered_pricing_table/admin/pricing_tab_end', array( $this, 'renderProductTabSection' ) );

		// Inject to PricingRule
		add_filter( 'tiered_pricing_table/price/pricing_rule', array( $this, 'addRequestAQuoteToPricingRule' ), 99, 2 );
	}

	public function addRequestAQuoteToPricingRule( PricingRule $pricingRule, $productId ): PricingRule {
		// the layout configurator previews the pricing layout by itself: its sample product gets no quote entry
		if ( PreviewProduct::ID === (int) $productId ) {
			return $pricingRule;
		}

		// no quote form: no product can have one
		if ( ! get_option( RequestQuoteForm::OPTION, array() ) ) {
			return $pricingRule;
		}

		$pricingRule = $this->addChosenForm( $pricingRule, $productId );
		$formId      = (string) ( $pricingRule->data['tier_pricing_table_quote_form_id'] ?? '' );

		// nothing chosen on the product or its pricing rule, or a form deleted since: the forms' own settings
		if ( '' === $formId || ! RequestQuoteForm::get( $formId ) ) {
			$form = FormAssignment::findForProduct( (int) $productId );

			if ( $form ) {
				$pricingRule->data['tier_pricing_table_quote_form_id']               = $form->getId();
				$pricingRule->data['tier_pricing_table_quote_auto_open_quantity']    = '';
				$pricingRule->data['tier_pricing_table_quote_min_quantity']          = '';
				$pricingRule->data['tier_pricing_table_quote_integrated_label_text'] = '';
			}
		}

		return $pricingRule;
	}

	/**
	 * The form chosen for the product: by its role-based rule, its global pricing rule, the product itself or
	 * its parent product.
	 */
	protected function addChosenForm( PricingRule $pricingRule, $productId ): PricingRule {

		if ( $pricingRule->provider === 'role-based' && ! empty( $pricingRule->providerData['role'] ) ) {
			$role   = $pricingRule->providerData['role'];
			$formId = get_post_meta( $productId, "_{$role}__tier_pricing_table_quote_form_id", true );

			if ( ! $formId ) {
				$product = wc_get_product( $productId );
				if ( $product && $product->is_type( 'variation' ) ) {
					$parentId = $product->get_parent_id();
					$formId   = get_post_meta( $parentId, "_{$role}__tier_pricing_table_quote_form_id", true );
					if ( $formId ) {
						$pricingRule->data['tier_pricing_table_quote_form_id']               = $formId;
						$pricingRule->data['tier_pricing_table_quote_auto_open_quantity']    = get_post_meta( $parentId,
								"_{$role}__tier_pricing_table_quote_auto_open_quantity", true );
						$pricingRule->data['tier_pricing_table_quote_min_quantity']          = get_post_meta( $parentId, "_{$role}__tier_pricing_table_quote_min_quantity", true );
						$pricingRule->data['tier_pricing_table_quote_integrated_label_text'] = get_post_meta( $parentId,
								"_{$role}__tier_pricing_table_quote_integrated_label_text", true );

						return $pricingRule;
					}
				}
			} else {
				$pricingRule->data['tier_pricing_table_quote_form_id']               = $formId;
				$pricingRule->data['tier_pricing_table_quote_auto_open_quantity']    = get_post_meta( $productId,
						"_{$role}__tier_pricing_table_quote_auto_open_quantity", true );
				$pricingRule->data['tier_pricing_table_quote_min_quantity']          = get_post_meta( $productId, "_{$role}__tier_pricing_table_quote_min_quantity", true );
				$pricingRule->data['tier_pricing_table_quote_integrated_label_text'] = get_post_meta( $productId,
						"_{$role}__tier_pricing_table_quote_integrated_label_text", true );

				return $pricingRule;
			}
		}

		if ( $pricingRule->provider === 'global-rules' && ! empty( $pricingRule->providerData['rule_id'] ) ) {
			$ruleId = $pricingRule->providerData['rule_id'];
			$formId = get_post_meta( $ruleId, '_tier_pricing_table_quote_form_id', true );
			if ( $formId ) {
				$pricingRule->data['tier_pricing_table_quote_form_id']               = $formId;
				$pricingRule->data['tier_pricing_table_quote_auto_open_quantity']    = get_post_meta( $ruleId,
						'_tier_pricing_table_quote_auto_open_quantity', true );
				$pricingRule->data['tier_pricing_table_quote_min_quantity']          = get_post_meta( $ruleId, '_tier_pricing_table_quote_min_quantity', true );
				$pricingRule->data['tier_pricing_table_quote_integrated_label_text'] = get_post_meta( $ruleId,
						'_tier_pricing_table_quote_integrated_label_text', true );

				return $pricingRule;
			}
		}

		$formId = get_post_meta( $productId, '_tier_pricing_table_quote_form_id', true );
		if ( $formId ) {
			$pricingRule->data['tier_pricing_table_quote_form_id']               = $formId;
			$pricingRule->data['tier_pricing_table_quote_auto_open_quantity']    = get_post_meta( $productId,
					'_tier_pricing_table_quote_auto_open_quantity', true );
			$pricingRule->data['tier_pricing_table_quote_min_quantity']          = get_post_meta( $productId, '_tier_pricing_table_quote_min_quantity', true );
			$pricingRule->data['tier_pricing_table_quote_integrated_label_text'] = get_post_meta( $productId,
					'_tier_pricing_table_quote_integrated_label_text', true );

			return $pricingRule;
		}

		$product = wc_get_product( $productId );
		if ( $product && $product->is_type( 'variation' ) ) {
			$parentId = $product->get_parent_id();
			$formId   = get_post_meta( $parentId, '_tier_pricing_table_quote_form_id', true );
			if ( $formId ) {
				$pricingRule->data['tier_pricing_table_quote_form_id']               = $formId;
				$pricingRule->data['tier_pricing_table_quote_auto_open_quantity']    = get_post_meta( $parentId,
						'_tier_pricing_table_quote_auto_open_quantity', true );
				$pricingRule->data['tier_pricing_table_quote_min_quantity']          = get_post_meta( $parentId, '_tier_pricing_table_quote_min_quantity', true );
				$pricingRule->data['tier_pricing_table_quote_integrated_label_text'] = get_post_meta( $parentId,
						'_tier_pricing_table_quote_integrated_label_text', true );
			}
		}

		return $pricingRule;
	}

	/**
	 * "Request a quote" in the product's Tiered Pricing tab: the form this product shows and where it comes
	 * from, with a link to the field (it sits with the product's tiered prices, in another tab).
	 *
	 * @param  int  $productId
	 */
	public function renderProductTabSection( $productId ) {
		$forms = RequestQuoteForm::getAll();

		if ( empty( $forms ) ) {
			return;
		}

		$chosen    = RequestQuoteForm::get( (string) get_post_meta( $productId, '_tier_pricing_table_quote_form_id', true ) );
		$inherited = $chosen ? null : FormAssignment::findForProduct( (int) $productId, null, true );

		if ( $chosen ) {
			/* translators: %s: quote form name */
			$summary = sprintf( __( 'Form "%s", chosen on this product', 'tier-pricing-table' ), $chosen->getName() );
		} elseif ( $inherited ) {
			/* translators: %s: quote form name */
			$summary = sprintf( __( 'Form "%s", from the form\'s own settings', 'tier-pricing-table' ), $inherited->getName() );
		} else {
			$summary = __( 'No quote form on this product', 'tier-pricing-table' );
		}

		$formsUrl = admin_url( 'admin.php?page=wc-settings&tab=' . \TierPricingTable\Settings\Settings::SETTINGS_PAGE . '&section=request-a-quote' );
		?>
		<div class="tpt-product-section" id="tpt-product-section-quote">
			<?php \TierPricingTable\Admin\ProductPage\TieredPricingTab::renderSectionHeader( esc_html__( 'Request a Quote', 'tier-pricing-table' ), 'quote', esc_html( $summary ) ); ?>

			<div class="tpt-product-section__content">
				<div class="options_group" style="padding: 12px 16px;">
					<p style="margin: 0 0 10px;">
						<?php esc_html_e( 'A quote form can show itself on all products or on some categories and products (set in the form), or you choose it here for this product. A form chosen on the product wins.', 'tier-pricing-table' ); ?>
					</p>
					<p style="margin: 0;">
						<button type="button" class="button" data-tpt-quote-go-to-field>
							<?php esc_html_e( 'Choose a form for this product', 'tier-pricing-table' ); ?>
						</button>
						<a class="button button-link" style="margin-left: 8px;" href="<?php echo esc_url( $formsUrl ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Manage quote forms', 'tier-pricing-table' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<script>
			jQuery(function ($) {
				// the field sits with the product's tiered prices: open that tab and go to it
				$(document).on('click', '[data-tpt-quote-go-to-field]', function () {
					var $field = $('.tpt-quote-form-select').filter(function () {
						return !$(this).closest('.woocommerce_variation, .tpt-role-customer-pricing').length;
					}).first();

					if (!$field.length) {
						$field = $('.tpt-quote-form-select').first();
					}

					var panelId = $field.closest('.panel').attr('id');

					if (panelId) {
						$('.product_data_tabs a[href="#' + panelId + '"]').trigger('click');
					}

					if ($field.length) {
						$field[0].scrollIntoView({block: 'center'});
						$field.trigger('focus');
					}
				});
			});
		</script>
		<?php
	}

	public function renderFormSelect( $entityId, $role = null, $loop = null, $prefix = '' ) {

		$place = $this->classifyPlace( $entityId, $role, $loop );

		if ( 'user' === $place ) {
			return;
		}

		$currentFormId = $role ? get_post_meta( $entityId, "_{$role}__tier_pricing_table_quote_form_id",
				true ) : get_post_meta( $entityId, '_tier_pricing_table_quote_form_id', true );

		$inherited = $this->getInheritedFormLabel( $entityId, $place );

		if ( 'global' === $place ) {
			?>
			<style>

				select[name^="tiered_pricing_quote_"] {
					width: 75% !important;
				}
			</style>
			<div class="tpt-global-pricing-title">
				<?php esc_html_e( 'Request a Quote', 'tier-pricing-table' ); ?>
			</div>
			<?php
			$this->renderSelectField( $currentFormId, $entityId, $role, $loop, $prefix, $inherited );
		} else {
			?>
			<hr style="border:none; border-top: 1px solid #ededed;">
			<?php
			$this->renderSelectField( $currentFormId, $entityId, $role, $loop, $prefix, $inherited );
		}

	}

	public function saveProductFormSelect( $productId ) {
		$this->saveMeta( $productId );
	}

	public function saveVariationFormSelect( $variationId, $loop ) {
		$formId = Form::getFieldValue( 'quote_form_id', null, $loop, '' );
		if ( ! is_null( $formId ) ) {
			if ( $formId !== '' ) {
				update_post_meta( $variationId, '_tier_pricing_table_quote_form_id', sanitize_text_field( $formId ) );
			} else {
				delete_post_meta( $variationId, '_tier_pricing_table_quote_form_id' );
			}
		}

		$autoOpen = Form::getFieldValue( 'quote_auto_open_quantity', null, $loop, '' );
		if ( ! is_null( $autoOpen ) ) {
			if ( $autoOpen !== '' ) {
				update_post_meta( $variationId, '_tier_pricing_table_quote_auto_open_quantity',
						sanitize_text_field( $autoOpen ) );
			} else {
				delete_post_meta( $variationId, '_tier_pricing_table_quote_auto_open_quantity' );
			}
		}

		$minQuantity = Form::getFieldValue( 'quote_min_quantity', null, $loop, '' );
		if ( ! is_null( $minQuantity ) ) {
			if ( absint( $minQuantity ) > 1 ) {
				update_post_meta( $variationId, '_tier_pricing_table_quote_min_quantity', absint( $minQuantity ) );
			} else {
				delete_post_meta( $variationId, '_tier_pricing_table_quote_min_quantity' );
			}
		}

		$label = Form::getFieldValue( 'quote_integrated_label_text', null, $loop, '' );
		if ( ! is_null( $label ) ) {
			if ( $label !== '' ) {
				update_post_meta( $variationId, '_tier_pricing_table_quote_integrated_label_text',
						sanitize_text_field( $label ) );
			} else {
				delete_post_meta( $variationId, '_tier_pricing_table_quote_integrated_label_text' );
			}
		}
	}

	public function saveGlobalFormSelect( $pricingRule, $ruleId ) {
		$this->saveMeta( $ruleId );
	}

	public function saveRoleBasedMeta( $productId, $data, $role, $loop = null ) {

		$formId = Form::getFieldValue( 'quote_form_id', $role, $loop, '', $data );
		if ( ! is_null( $formId ) ) {
			update_post_meta( $productId, "_{$role}__tier_pricing_table_quote_form_id",
					sanitize_text_field( $formId ) );
		} else {
			delete_post_meta( $productId, "_{$role}__tier_pricing_table_quote_form_id" );
		}

		$autoOpen = Form::getFieldValue( 'quote_auto_open_quantity', $role, $loop, '', $data );
		if ( ! is_null( $autoOpen ) ) {
			update_post_meta( $productId, "_{$role}__tier_pricing_table_quote_auto_open_quantity",
					sanitize_text_field( $autoOpen ) );
		} else {
			delete_post_meta( $productId, "_{$role}__tier_pricing_table_quote_auto_open_quantity" );
		}

		$minQuantity = Form::getFieldValue( 'quote_min_quantity', $role, $loop, '', $data );
		if ( ! is_null( $minQuantity ) && absint( $minQuantity ) > 1 ) {
			update_post_meta( $productId, "_{$role}__tier_pricing_table_quote_min_quantity", absint( $minQuantity ) );
		} else {
			delete_post_meta( $productId, "_{$role}__tier_pricing_table_quote_min_quantity" );
		}

		$label = Form::getFieldValue( 'quote_integrated_label_text', $role, $loop, '', $data );
		if ( ! is_null( $label ) ) {
			update_post_meta( $productId, "_{$role}__tier_pricing_table_quote_integrated_label_text",
					sanitize_text_field( $label ) );
		} else {
			delete_post_meta( $productId, "_{$role}__tier_pricing_table_quote_integrated_label_text" );
		}
	}

	/**
	 * What a product or a variation gets when its own form field is left empty: its product's form (for a
	 * variation), else the form whose own settings cover it.
	 *
	 * @return string '' when nothing applies.
	 */
	protected function getInheritedFormLabel( $entityId, string $place ): string {
		if ( ! in_array( $place, array( 'product', 'loop' ), true ) ) {
			return '';
		}

		if ( 'loop' === $place ) {
			$variation = wc_get_product( $entityId );
			$parentId  = $variation ? (int) $variation->get_parent_id() : 0;
			$form      = $parentId ? RequestQuoteForm::get( (string) get_post_meta( $parentId, '_tier_pricing_table_quote_form_id', true ) ) : null;

			if ( $form ) {
				/* translators: %s: quote form name */
				return sprintf( __( 'From the product: %s', 'tier-pricing-table' ), $form->getName() );
			}
		}

		$form = FormAssignment::findForProduct( (int) $entityId, null, true );

		if ( ! $form ) {
			return '';
		}

		return $form->getShowOnRoles()
			/* translators: %s: quote form name */
			? sprintf( __( 'From the form settings: %s (some customer roles)', 'tier-pricing-table' ), $form->getName() )
			/* translators: %s: quote form name */
			: sprintf( __( 'From the form settings: %s', 'tier-pricing-table' ), $form->getName() );
	}

	private function renderSelectField( $currentFormId, $entityId, $role = null, $loop = null, $prefix = '', string $inherited = '' ) {
		$forms = RequestQuoteForm::getAll();

		if ( empty( $forms ) ) {
			return; // No forms created yet
		}

		$options = array(
				'' => '' !== $inherited ? $inherited : __( 'None', 'tier-pricing-table' ),
		);

		// what each form does by itself, for the line that sums up the settings in force here
		$formsData = array();

		foreach ( $forms as $form ) {
			$options[ $form->getId() ]   = $form->getName();
			$formData                    = $form->toArray();
			$formsData[ $form->getId() ] = array(
					'display_position' => $form->getDisplayPosition(),
					'label'            => (string) ( $formData['integrated_label_text'] ?? '' ),
					'auto_open'        => (string) ( $formData['auto_open_quantity'] ?? '' ),
					'min'              => (string) ( $formData['min_quantity'] ?? '' ),
			);
		}

		$idSuffix = $role ? '_' . $role : '';
		$idSuffix .= ! is_null( $loop ) ? '_' . $loop : '';

		$formIdFieldId = '_tiered_pricing_quote_form_id' . $idSuffix;

		$nameFormId   = Form::getFieldName( 'quote_form_id', $role, $loop, $prefix );
		$nameLabel    = Form::getFieldName( 'quote_integrated_label_text', $role, $loop, $prefix );
		$nameAutoOpen = Form::getFieldName( 'quote_auto_open_quantity', $role, $loop, $prefix );
		$nameMinQty   = Form::getFieldName( 'quote_min_quantity', $role, $loop, $prefix );

		$labelVal    = $role ? get_post_meta( $entityId, "_{$role}__tier_pricing_table_quote_integrated_label_text",
				true ) : get_post_meta( $entityId, '_tier_pricing_table_quote_integrated_label_text', true );
		$autoOpenVal = $role ? get_post_meta( $entityId, "_{$role}__tier_pricing_table_quote_auto_open_quantity",
				true ) : get_post_meta( $entityId, '_tier_pricing_table_quote_auto_open_quantity', true );
		$minQtyVal   = $role ? get_post_meta( $entityId, "_{$role}__tier_pricing_table_quote_min_quantity",
				true ) : get_post_meta( $entityId, '_tier_pricing_table_quote_min_quantity', true );

		$current     = $formsData[ $currentFormId ] ?? null;
		$integrated  = $current && 'integrated' === $current['display_position'];
		$hasOverride = ( $integrated && '' !== (string) $labelVal ) || '' !== (string) $autoOpenVal || '' !== (string) $minQtyVal;

		// "Change for this product / variation / role / rule"
		$place      = $this->classifyPlace( $entityId, $role, $loop );
		$changeText = array(
				'loop'   => __( 'Change for this variation', 'tier-pricing-table' ),
				'role'   => __( 'Change for this role', 'tier-pricing-table' ),
				'global' => __( 'Change for this rule', 'tier-pricing-table' ),
		)[ $place ] ?? __( 'Change for this product', 'tier-pricing-table' );

		$token = wp_unique_id( 'tpt-quote-overrides-' );

		woocommerce_wp_select( array(
				'id'      => $formIdFieldId,
				'name'    => $nameFormId,
				'value'   => $currentFormId,
				'options' => $options,
				'label'   => __( 'Request a Quote Form', 'tier-pricing-table' ),
				'class'   => 'select short tpt-quote-form-select',
		) );

		$wrapperStyle = $current ? '' : 'display:none;';
		echo '<div id="tpt-quote-entity-settings-wrapper' . esc_attr( $idSuffix ) . '" class="tpt-quote-settings-wrapper" data-tpt-quote-overrides="' . esc_attr( $token ) . '" style="' . esc_attr( $wrapperStyle ) . '">';

		// one line with the settings in force; the fields open from it
		?>
		<style>
			.tpt-quote-overrides[hidden], .tpt-quote-overrides-toggle[hidden] { display: none !important; }
			.tpt-quote-overrides-summary__text { color: #50575e; margin-right: 6px; }
			/* the line belongs to the form choice above it: no row spacing of its own */
			.tpt-quote-settings-wrapper p.form-field.tpt-quote-overrides-summary { margin-top: -6px !important; margin-bottom: 6px !important; padding-top: 0 !important; padding-bottom: 0 !important; line-height: 20px; }
		</style>
		<p class="form-field tpt-quote-overrides-summary">
			<span class="tpt-quote-overrides-summary__text"><?php echo esc_html( $current ? self::summarizeSettings( $current, $labelVal, $autoOpenVal, $minQtyVal, $hasOverride ) : '' ); ?></span>
			<button type="button" class="button-link tpt-quote-overrides-toggle" aria-expanded="<?php echo $hasOverride ? 'true' : 'false'; ?>"
					aria-controls="<?php echo esc_attr( $token ); ?>"<?php echo $hasOverride ? ' hidden' : ''; ?>>
				<?php echo esc_html( $changeText ); ?>
			</button>
		</p>
		<div class="tpt-quote-overrides" id="<?php echo esc_attr( $token ); ?>"<?php echo $hasOverride ? '' : ' hidden'; ?>>
		<?php

		$labelStyle = $integrated ? '' : 'display:none;';
		echo '<div id="tpt-quote-integrated-label-wrapper' . esc_attr( $idSuffix ) . '" class="tpt-quote-label-wrapper" style="' . esc_attr( $labelStyle ) . '">';
		woocommerce_wp_text_input( array(
				'id'          => '_tier_pricing_table_quote_integrated_label_text' . $idSuffix,
				'name'        => $nameLabel,
				'value'       => $labelVal,
				'placeholder' => $current ? self::formValuePlaceholder( $current['label'] ) : '',
				'class'       => 'short tpt-quote-override',
				'label'       => __( 'Row label', 'tier-pricing-table' ),
				'description' => __( 'The text of the quote row in the pricing layout.', 'tier-pricing-table' ),
				'desc_tip'    => false,
				'custom_attributes' => array( 'data-tpt-quote-setting' => 'label' ),
		) );
		echo '</div>';

		woocommerce_wp_text_input( array(
				'id'                => '_tier_pricing_table_quote_auto_open_quantity' . $idSuffix,
				'name'              => $nameAutoOpen,
				'value'             => $autoOpenVal,
				'type'              => 'number',
				'placeholder'       => $current ? self::formValuePlaceholder( $current['auto_open'] ) : '',
				'class'             => 'short tpt-quote-override',
				'custom_attributes' => array( 'min' => '1', 'data-tpt-quote-setting' => 'auto_open' ),
				'label'             => __( 'Open the form from', 'tier-pricing-table' ),
				'description'       => __( 'The form opens by itself at this quantity or more.', 'tier-pricing-table' ),
				'desc_tip'          => false,
		) );

		woocommerce_wp_text_input( array(
				'id'                => '_tier_pricing_table_quote_min_quantity' . $idSuffix,
				'name'              => $nameMinQty,
				'value'             => $minQtyVal,
				'type'              => 'number',
				'placeholder'       => $current ? self::formValuePlaceholder( $current['min'] ) : '',
				'class'             => 'short tpt-quote-override',
				'custom_attributes' => array( 'min' => '2', 'step' => '1', 'data-tpt-quote-setting' => 'min' ),
				'label'             => __( 'Quote minimum', 'tier-pricing-table' ),
				'description'       => __( 'The form starts here, and requests for fewer are refused.', 'tier-pricing-table' ),
				'desc_tip'          => false,
		) );

		echo '</div></div>';

		?>
		<script>
			jQuery(document).ready(function ($) {
				if (typeof window.tptQuoteFormsData === 'undefined') {
					window.tptQuoteFormsData = <?php echo wp_json_encode( $formsData ); ?>;
					window.tptQuoteFormsText = <?php echo wp_json_encode( array(
							'uses'      => __( 'From the form', 'tier-pricing-table' ),
							'changed'   => __( 'Changed here', 'tier-pricing-table' ),
							/* translators: %s: the text of the quote row */
							'label'     => __( 'row "%s"', 'tier-pricing-table' ),
							/* translators: %s: a quantity */
							'autoOpen'  => __( 'opens at %s', 'tier-pricing-table' ),
							/* translators: %s: a quantity */
							'min'       => __( 'quotes from %s', 'tier-pricing-table' ),
							/* translators: %s: the form's own value of a setting */
							'formValue' => __( 'Form: %s', 'tier-pricing-table' ),
							'formNone'  => __( 'Form: none', 'tier-pricing-table' ),
					) ); ?>;

					// the line under the form choice: the settings in force here, changed or from the form
					window.tptQuoteSummarize = function ($wrapper, formId) {
						var form = window.tptQuoteFormsData[formId];
						var text = window.tptQuoteFormsText;

						if (!form) {
							return;
						}

						var integrated = form.display_position === 'integrated';
						var own = function (key) {
							return $.trim($wrapper.find('[data-tpt-quote-setting="' + key + '"]').val() || '');
						};
						var value = function (key, formKey) {
							return own(key) || form[formKey] || '';
						};
						var changed = (integrated && own('label')) || own('auto_open') || own('min');
						var parts = [];

						if (integrated && value('label', 'label')) {
							parts.push(text.label.replace('%s', value('label', 'label')));
						}
						if (value('auto_open', 'auto_open')) {
							parts.push(text.autoOpen.replace('%s', value('auto_open', 'auto_open')));
						}
						if (value('min', 'min')) {
							parts.push(text.min.replace('%s', value('min', 'min')));
						}

						$wrapper.find('.tpt-quote-overrides-summary__text').text((changed ? text.changed : text.uses) + (parts.length ? ': ' + parts.join(', ') + '.' : '.'));

						// empty fields show what the form does
						$.each({ label: 'label', auto_open: 'auto_open', min: 'min' }, function (key, formKey) {
							$wrapper.find('[data-tpt-quote-setting="' + key + '"]').attr('placeholder', form[formKey] ? text.formValue.replace('%s', form[formKey]) : text.formNone);
						});
					};

					$(document).on('change', '.tpt-quote-form-select', function () {
						var val = $(this).val();
						var $selectP = $(this).closest('p.form-field');
						var $wrapper = $selectP.nextAll('.tpt-quote-settings-wrapper').first();
						var $labelWrapper = $wrapper.find('.tpt-quote-label-wrapper');

						if (val && window.tptQuoteFormsData[val]) {
							$wrapper.show();
							$labelWrapper.toggle(window.tptQuoteFormsData[val].display_position === 'integrated');
							window.tptQuoteSummarize($wrapper, val);
						} else {
							$wrapper.hide();
						}
					});

					$(document).on('input change', '.tpt-quote-override', function () {
						var $wrapper = $(this).closest('.tpt-quote-settings-wrapper');
						var formId = $wrapper.prevAll('p.form-field').find('.tpt-quote-form-select').first().val();

						window.tptQuoteSummarize($wrapper, formId);
					});

					$(document).on('click', '.tpt-quote-overrides-toggle', function () {
						var $button = $(this);
						var $fields = $('#' + $button.attr('aria-controls'));

						$fields.prop('hidden', false);
						$button.attr('aria-expanded', 'true').prop('hidden', true);
						$fields.find('input:visible').first().trigger('focus');
					});
				}

				// this block's own form choice (the same field can be printed twice, for simple and variable products)
				var $wrapper = $('[data-tpt-quote-overrides="<?php echo esc_js( $token ); ?>"]');

				$wrapper.prevAll('p.form-field').find('.tpt-quote-form-select').first().trigger('change');
			});
		</script>
		<?php
	}

	/**
	 * The line under the form choice: the settings in force here, changed on this product (or rule) or the form's.
	 *
	 * @param  array  $form  What the form does by itself: display_position, label, auto_open and min.
	 */
	protected static function summarizeSettings( array $form, $label, $autoOpen, $min, bool $changed ): string {
		$parts = array();
		$label = '' !== (string) $label ? (string) $label : $form['label'];

		if ( 'integrated' === $form['display_position'] && '' !== $label ) {
			/* translators: %s: the text of the quote row */
			$parts[] = sprintf( __( 'row "%s"', 'tier-pricing-table' ), $label );
		}

		$autoOpen = '' !== (string) $autoOpen ? (string) $autoOpen : $form['auto_open'];

		if ( '' !== $autoOpen ) {
			/* translators: %s: a quantity */
			$parts[] = sprintf( __( 'opens at %s', 'tier-pricing-table' ), $autoOpen );
		}

		$min = '' !== (string) $min ? (string) $min : $form['min'];

		if ( '' !== $min ) {
			/* translators: %s: a quantity */
			$parts[] = sprintf( __( 'quotes from %s', 'tier-pricing-table' ), $min );
		}

		$intro = $changed ? __( 'Changed here', 'tier-pricing-table' ) : __( 'From the form', 'tier-pricing-table' );

		return $intro . ( $parts ? ': ' . implode( ', ', $parts ) . '.' : '.' );
	}

	/**
	 * An empty override shows what the form does instead.
	 */
	protected static function formValuePlaceholder( string $value ): string {
		/* translators: %s: the form's own value of a setting */
		return '' !== $value ? sprintf( __( 'Form: %s', 'tier-pricing-table' ), $value ) : __( 'Form: none', 'tier-pricing-table' );
	}

	private function saveMeta( $postId ) {
		$prefix = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- a product or rule save: WooCommerce or the rule form verified the nonce
		if ( isset( $_POST['product-type'] ) && 'variable' === $_POST['product-type'] ) {
			$prefix = '_variable';
		}

		$formId = Form::getFieldValue( 'quote_form_id', null, null, $prefix );
		if ( ! is_null( $formId ) ) {
			if ( $formId !== '' ) {
				update_post_meta( $postId, '_tier_pricing_table_quote_form_id', sanitize_text_field( $formId ) );

				// Save overrides
				$autoOpen = Form::getFieldValue( 'quote_auto_open_quantity', null, null, $prefix );
				if ( ! is_null( $autoOpen ) ) {
					update_post_meta( $postId, '_tier_pricing_table_quote_auto_open_quantity',
							sanitize_text_field( $autoOpen ) );
				}

				$minQuantity = Form::getFieldValue( 'quote_min_quantity', null, null, $prefix );
				if ( ! is_null( $minQuantity ) ) {
					if ( absint( $minQuantity ) > 1 ) {
						update_post_meta( $postId, '_tier_pricing_table_quote_min_quantity', absint( $minQuantity ) );
					} else {
						delete_post_meta( $postId, '_tier_pricing_table_quote_min_quantity' );
					}
				}

				$label = Form::getFieldValue( 'quote_integrated_label_text', null, null, $prefix );
				if ( ! is_null( $label ) ) {
					update_post_meta( $postId, '_tier_pricing_table_quote_integrated_label_text',
							sanitize_text_field( $label ) );
				}
			} else {
				delete_post_meta( $postId, '_tier_pricing_table_quote_form_id' );
				delete_post_meta( $postId, '_tier_pricing_table_quote_auto_open_quantity' );
				delete_post_meta( $postId, '_tier_pricing_table_quote_min_quantity' );
				delete_post_meta( $postId, '_tier_pricing_table_quote_integrated_label_text' );
			}
		}
	}

	protected function classifyPlace( $entityId, $role, $loop ) {
		if ( $role ) {
			if ( strpos( $role, 'user_' ) === 0 ) {
				return 'user';
			}

			return 'role';
		} elseif ( get_post_type( $entityId ) == GlobalTieredPricingCPT::SLUG ) {
			return 'global';
		} elseif ( is_numeric( $loop ) ) {
			// the first variation is loop 0
			return 'loop';
		} else {
			return 'product';
		}
	}
}
