<?php
/**
 * The Offer tab of a "BOGO & gifts" rule: what the customer buys, what they get free, and the free line in the cart.
 *
 * @var \TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule $rule
 * @var bool $premium Whether the premium options can be used.
 * @var array $tiers The gift tiers: rows with "from", "product" and "quantity".
 * @var bool $tiers_editable Whether the tiers can be changed (on the free plan: one tier at most).
 * @var array $reward_product The chosen product of the "product" reward: id => name, empty for none.
 * @var string $default_label The free line's label when none is set.
 * @var \TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Tabs\BogoOffer $tab
 */

use TierPricingTable\Addons\GlobalTieredPricing\CPT\Form\Tabs\BogoOffer;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\GlobalTieredPricing\OrderDiscounts\OrderRulesSettingsSection;

if ( ! defined( 'WPINC' ) ) {
	die;
}

$trigger      = $rule->getBogoTrigger();
$reward       = $rule->getBogoReward();
$premiumAttrs = $premium ? '' : 'disabled';
$tierRows     = $tiers ? $tiers : array( array( 'from' => '', 'product' => 0, 'quantity' => 1 ) );
// only simple products and variations can be given: the search leaves out every other type (bundles and other
// extensions' types included); variations still come up under their variable product
$giftTypes    = implode( ',', array_diff( array_keys( wc_get_product_types() ), array( 'simple' ) ) );
?>
<div class="tpt-bogo-offer" data-trigger="<?php echo esc_attr( $trigger ); ?>" data-reward="<?php echo esc_attr( $reward ); ?>">

	<?php if ( $premium ) : ?>
		<input type="hidden" name="<?php echo esc_attr( BogoOffer::PREMIUM_MARKER ); ?>" value="1">
	<?php endif; ?>

	<?php $tab->renderSectionTitle( __( 'The customer buys', 'tier-pricing-table' ) ); ?>

	<div class="tiered-pricing-form-block">
		<label for="tpt_bogo_trigger"><?php esc_html_e( 'Free items for', 'tier-pricing-table' ); ?></label>
		<select name="tpt_bogo_trigger" id="tpt_bogo_trigger">
			<option value="quantity" <?php selected( 'quantity', $trigger ); ?>><?php esc_html_e( 'A number of items bought', 'tier-pricing-table' ); ?></option>
			<option value="amount" <?php selected( 'amount', $trigger ); ?>><?php esc_html_e( 'An amount spent', 'tier-pricing-table' ); ?></option>
		</select>
	</div>

	<div class="tpt-bogo-offer__for-quantity">
		<p class="form-field">
			<label for="tpt_bogo_buy"><?php esc_html_e( 'Buy', 'tier-pricing-table' ); ?></label>
			<input type="number" class="short" min="1" step="1" name="tpt_bogo_buy" id="tpt_bogo_buy" value="<?php echo esc_attr( (string) $rule->getBogoBuy() ); ?>" placeholder="2">
			<span class="description"><?php esc_html_e( 'items of the products on the Products tab (any product when it is empty).', 'tier-pricing-table' ); ?></span>
		</p>
	</div>

	<div class="tpt-bogo-offer__for-amount">
		<?php
		// the tax setting lives on the Cart rules settings page, which exists while the Cart rules module is on
		$settingsLink = GlobalPricingRule::isKindEnabled( GlobalPricingRule::KIND_ORDER )
			? '<a href="' . esc_url( OrderRulesSettingsSection::url( 'order-discount' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Cart rules settings', 'tier-pricing-table' ) . '</a>'
			: esc_html__( 'Cart rules settings', 'tier-pricing-table' );

		$tab->renderHint( sprintf(
			/* translators: %s: link "Cart rules settings" */
			esc_html__( 'The amount is what the customer pays for the products on the Products tab (the whole cart when it is empty), after tiered prices and before shipping. Whether it includes tax is set on the %s page, the same as for cart rules. Free items never count.', 'tier-pricing-table' ),
			$settingsLink
		), array( 'show_icon' => false ) );
		?>
	</div>

	<?php $tab->renderSectionTitle( __( 'The customer gets free', 'tier-pricing-table' ) ); ?>

	<div class="tpt-bogo-offer__for-quantity">
		<div class="tiered-pricing-form-block">
			<label for="tpt_bogo_reward"><?php esc_html_e( 'Free item', 'tier-pricing-table' ); ?></label>
			<select name="tpt_bogo_reward" id="tpt_bogo_reward" <?php echo esc_attr( $premiumAttrs ); ?>>
				<option value="same" <?php selected( 'same', $reward ); ?>><?php esc_html_e( 'More of the product bought', 'tier-pricing-table' ); ?></option>
				<option value="product" <?php selected( 'product', $reward ); ?>><?php echo esc_html( $premium ? __( 'A chosen product', 'tier-pricing-table' ) : __( 'A chosen product (premium)', 'tier-pricing-table' ) ); ?></option>
			</select>
		</div>

		<div class="tpt-bogo-offer__for-product">
			<div class="tiered-pricing-form-block">
				<label for="tpt_bogo_reward_product"><?php esc_html_e( 'Product', 'tier-pricing-table' ); ?></label>
				<select class="wc-product-search" style="width: 100%" id="tpt_bogo_reward_product" name="tpt_bogo_reward_product"
						data-placeholder="<?php esc_attr_e( 'Search products&hellip;', 'tier-pricing-table' ); ?>"
						data-action="woocommerce_json_search_products_and_variations" data-exclude_type="<?php echo esc_attr( $giftTypes ); ?>"
						data-allow_clear="true" <?php echo esc_attr( $premiumAttrs ); ?>>
					<?php foreach ( $reward_product as $productId => $name ) : ?>
						<option value="<?php echo esc_attr( $productId ); ?>" selected><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>

		<p class="form-field">
			<label for="tpt_bogo_get"><?php esc_html_e( 'Get', 'tier-pricing-table' ); ?></label>
			<input type="number" class="short" min="1" step="1" name="tpt_bogo_get" id="tpt_bogo_get" value="<?php echo esc_attr( (string) $rule->getBogoGet() ); ?>" placeholder="1">
			<span class="description"><?php esc_html_e( 'items free.', 'tier-pricing-table' ); ?></span>
		</p>

		<div class="tpt-bogo-offer__for-same">
			<?php $tab->renderHint( __( 'Items are counted per product, with the variations of a product together. The free items are of the cheapest variation in the cart. Once per order, the product whose free item costs least gets it.', 'tier-pricing-table' ), array( 'show_icon' => false ) ); ?>
		</div>

		<?php $tab->renderSectionTitle( __( 'Repeat', 'tier-pricing-table' ), array( 'only_for_premium' => true ) ); ?>

		<div class="tiered-pricing-form-block">
			<label for="tpt_bogo_repeat"><?php esc_html_e( 'How often', 'tier-pricing-table' ); ?></label>
			<label class="tpt-bogo-offer__check">
				<input type="checkbox" name="tpt_bogo_repeat" id="tpt_bogo_repeat" value="yes" <?php checked( $rule->isBogoRepeat() ); ?> <?php echo esc_attr( $premiumAttrs ); ?>>
				<?php esc_html_e( 'Give the free items again for every "Buy" quantity (buy 4, get 2) instead of once per order', 'tier-pricing-table' ); ?>
			</label>
		</div>

		<p class="form-field tpt-bogo-offer__for-repeat">
			<label for="tpt_bogo_limit"><?php esc_html_e( 'At most', 'tier-pricing-table' ); ?></label>
			<input type="number" class="short" min="1" step="1" name="tpt_bogo_limit" id="tpt_bogo_limit" value="<?php echo esc_attr( (string) $rule->getBogoLimit() ); ?>" placeholder="<?php esc_attr_e( 'No limit', 'tier-pricing-table' ); ?>" <?php echo esc_attr( $premiumAttrs ); ?>>
			<span class="description"><?php esc_html_e( 'free items per order.', 'tier-pricing-table' ); ?></span>
		</p>
	</div>

	<div class="tpt-bogo-offer__for-amount">
		<?php if ( $tiers_editable ) : ?>
			<input type="hidden" name="<?php echo esc_attr( BogoOffer::TIERS_MARKER ); ?>" value="1">
		<?php endif; ?>

		<div class="tiered-pricing-form-block">
			<label><?php esc_html_e( 'Gifts', 'tier-pricing-table' ); ?></label>

			<div class="tpt-bogo-tiers" data-next-index="<?php echo esc_attr( count( $tierRows ) ); ?>">
				<div class="tpt-bogo-tiers__head" aria-hidden="true">
					<span><?php esc_html_e( 'Spend from', 'tier-pricing-table' ); ?></span>
					<span><?php esc_html_e( 'Free product', 'tier-pricing-table' ); ?></span>
					<span><?php esc_html_e( 'Quantity', 'tier-pricing-table' ); ?></span>
					<span></span>
				</div>
				<div class="tpt-bogo-tiers__rows">
					<?php foreach ( array_values( $tierRows ) as $index => $row ) : ?>
						<?php $product = BogoOffer::productOption( (int) $row['product'] ); ?>
						<div class="tpt-bogo-tiers__row">
							<input type="text" class="wc_input_price" name="tpt_bogo_tiers[<?php echo esc_attr( $index ); ?>][from]"
								   value="<?php echo esc_attr( '' === (string) $row['from'] ? '' : wc_format_localized_price( $row['from'] ) ); ?>"
								   placeholder="<?php esc_attr_e( 'Amount', 'tier-pricing-table' ); ?>" aria-label="<?php esc_attr_e( 'Spend from', 'tier-pricing-table' ); ?>" <?php disabled( ! $tiers_editable ); ?>>
							<select class="wc-product-search" style="width: 100%" name="tpt_bogo_tiers[<?php echo esc_attr( $index ); ?>][product]"
									data-placeholder="<?php esc_attr_e( 'Search products&hellip;', 'tier-pricing-table' ); ?>"
									data-action="woocommerce_json_search_products_and_variations" data-exclude_type="<?php echo esc_attr( $giftTypes ); ?>"
									aria-label="<?php esc_attr_e( 'Free product', 'tier-pricing-table' ); ?>" <?php disabled( ! $tiers_editable ); ?>>
								<?php foreach ( $product as $productId => $name ) : ?>
									<option value="<?php echo esc_attr( $productId ); ?>" selected><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="number" min="1" step="1" name="tpt_bogo_tiers[<?php echo esc_attr( $index ); ?>][quantity]"
								   value="<?php echo esc_attr( (string) max( 1, (int) $row['quantity'] ) ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'tier-pricing-table' ); ?>" <?php disabled( ! $tiers_editable ); ?>>
							<button type="button" class="notice-dismiss tpt-bogo-tiers__remove" aria-label="<?php esc_attr_e( 'Remove this gift', 'tier-pricing-table' ); ?>" <?php disabled( ! $tiers_editable || ! $premium ); ?>></button>
						</div>
					<?php endforeach; ?>
				</div>

				<template class="tpt-bogo-tiers__template">
					<div class="tpt-bogo-tiers__row">
						<input type="text" class="wc_input_price" name="tpt_bogo_tiers[__INDEX__][from]" value="" placeholder="<?php esc_attr_e( 'Amount', 'tier-pricing-table' ); ?>" aria-label="<?php esc_attr_e( 'Spend from', 'tier-pricing-table' ); ?>">
						<select class="wc-product-search" style="width: 100%" name="tpt_bogo_tiers[__INDEX__][product]"
								data-placeholder="<?php esc_attr_e( 'Search products&hellip;', 'tier-pricing-table' ); ?>"
								data-action="woocommerce_json_search_products_and_variations" data-exclude_type="<?php echo esc_attr( $giftTypes ); ?>"
								aria-label="<?php esc_attr_e( 'Free product', 'tier-pricing-table' ); ?>"></select>
						<input type="number" min="1" step="1" name="tpt_bogo_tiers[__INDEX__][quantity]" value="1" aria-label="<?php esc_attr_e( 'Quantity', 'tier-pricing-table' ); ?>">
						<button type="button" class="notice-dismiss tpt-bogo-tiers__remove" aria-label="<?php esc_attr_e( 'Remove this gift', 'tier-pricing-table' ); ?>"></button>
					</div>
				</template>

				<div class="tpt-bogo-tiers__buttons">
					<button type="button" class="button tpt-bogo-tiers__add" <?php disabled( ! $premium ); ?>><?php esc_html_e( 'Add a gift tier', 'tier-pricing-table' ); ?></button>
				</div>
			</div>

			<p class="tpt-bogo-tiers__note tpt-bogo-tiers__duplicate" role="alert" hidden>
				<?php esc_html_e( 'Two gifts have the same amount. Saving keeps only the last of them: give each gift its own amount.', 'tier-pricing-table' ); ?>
			</p>

			<?php if ( ! $premium ) : ?>
				<p class="tpt-bogo-tiers__note"><?php esc_html_e( 'More gift tiers (spend $50 for one gift, $100 for a bigger one) are a premium feature.', 'tier-pricing-table' ); ?></p>
			<?php endif; ?>

			<p class="tpt-bogo-tiers__note">
				<?php esc_html_e( 'The highest amount reached gives its gift. An amount of 0 gives the gift with any order of the counted products.', 'tier-pricing-table' ); ?>
			</p>
		</div>
	</div>

	<?php $tab->renderSectionTitle( __( 'In the cart', 'tier-pricing-table' ) ); ?>

	<p class="form-field">
		<label for="tpt_bogo_label"><?php esc_html_e( 'Free line label', 'tier-pricing-table' ); ?></label>
		<input type="text" class="short" name="tpt_bogo_label" id="tpt_bogo_label" value="<?php echo esc_attr( $rule->getBogoLabel() ); ?>" placeholder="<?php echo esc_attr( $default_label ); ?>">
		<?php echo wp_kses_post( wc_help_tip( __( 'Shown as "Free gift: …" under the free item in the cart, at checkout and in e-mails. Leave it empty to describe the offer.', 'tier-pricing-table' ) ) ); ?>
	</p>

	<div class="tiered-pricing-form-block">
		<label for="tpt_bogo_progress"><?php esc_html_e( 'Progress message', 'tier-pricing-table' ); ?></label>
		<label class="tpt-bogo-offer__check">
			<input type="checkbox" name="tpt_bogo_progress" id="tpt_bogo_progress" value="yes" <?php checked( $rule->isBogoProgressEnabled() ); ?>>
			<?php esc_html_e( 'Tell the customer in the cart what is left to get the free items ("Buy 1 more to get 1 free")', 'tier-pricing-table' ); ?>
		</label>
	</div>

	<?php $tab->renderHint( __( 'Free items are added to the cart as lines of their own, at no cost, with the quantity locked. They never count towards tiered prices, cart rules or other offers. When the customer removes one, the offer gives nothing more until the cart is emptied. Every offer that matches the cart gives its free items.', 'tier-pricing-table' ) ); ?>
</div>

<style>
	.tpt-bogo-offer[data-trigger="quantity"] .tpt-bogo-offer__for-amount,
	.tpt-bogo-offer[data-trigger="amount"] .tpt-bogo-offer__for-quantity,
	.tpt-bogo-offer[data-reward="same"] .tpt-bogo-offer__for-product,
	.tpt-bogo-offer[data-reward="product"] .tpt-bogo-offer__for-same,
	.tpt-bogo-offer:not(.tpt-bogo-offer--repeat) .tpt-bogo-offer__for-repeat {
		display: none;
	}

	.tpt-bogo-offer .tpt-bogo-offer__check {
		display: block;
		float: none;
		width: auto;
		margin: 0;
		font-size: 12px;
	}

	.tpt-bogo-offer .tpt-bogo-offer__check input {
		margin-right: 4px;
	}

	/* every field is as wide as the editor's text fields (75% of the field column, the whole column on narrow
	   screens): the selects, the product search and the gift tiers, whose remove buttons stand outside on the right */
	.tpt-global-pricing-rule-form .tpt-bogo-offer #tpt_bogo_trigger,
	.tpt-global-pricing-rule-form .tpt-bogo-offer #tpt_bogo_reward,
	.tpt-global-pricing-rule-form .tpt-bogo-offer .tiered-pricing-form-block > .select2-container {
		max-width: 75%;
		width: 75% !important;
	}

	.tpt-bogo-offer .tpt-bogo-tiers {
		width: calc(75% + 32px);
		max-width: 100%;
	}

	.woocommerce_options_panel .tpt-bogo-offer p.tpt-bogo-tiers__note {
		max-width: 75%;
	}

	@media screen and (max-width: 1248px) {
		.tpt-global-pricing-rule-form .tpt-bogo-offer #tpt_bogo_trigger,
		.tpt-global-pricing-rule-form .tpt-bogo-offer #tpt_bogo_reward,
		.tpt-global-pricing-rule-form .tpt-bogo-offer .tiered-pricing-form-block > .select2-container {
			max-width: 100%;
			width: 100% !important;
		}

		.tpt-bogo-offer .tpt-bogo-tiers,
		.woocommerce_options_panel .tpt-bogo-offer p.tpt-bogo-tiers__note {
			width: 100%;
			max-width: 100%;
		}
	}

	.tpt-bogo-tiers__head,
	.tpt-bogo-tiers__row {
		display: grid;
		grid-template-columns: minmax(72px, 1fr) minmax(120px, 2.4fr) 72px 24px;
		gap: 8px;
		align-items: center;
	}

	.tpt-bogo-tiers__head {
		margin-bottom: 4px;
		font-size: 12px;
		color: #646970;
	}

	.tpt-bogo-tiers__row {
		margin-bottom: 8px;
	}

	/* the editor sizes every text and number field at 75%: in a tier row they fill their cell */
	.tpt-global-pricing-rule-form .tpt-bogo-offer .tpt-bogo-tiers__row input[type="text"],
	.tpt-global-pricing-rule-form .tpt-bogo-offer .tpt-bogo-tiers__row input[type="number"] {
		width: 100% !important;
		min-width: 0;
		margin: 0;
	}

	.tpt-bogo-tiers__remove.notice-dismiss {
		position: static;
		padding: 2px;
	}

	.tpt-bogo-tiers__remove[disabled] {
		visibility: hidden;
	}

	.tpt-bogo-tiers__buttons {
		display: flex;
		gap: 10px;
		align-items: center;
		flex-wrap: wrap;
		margin-top: 4px;
	}

	/* the notes under the gift tiers: block paragraphs in the field column, not the options panel's inline
	   descriptions (their padded first line) or its label-column padding */
	.woocommerce_options_panel .tpt-bogo-offer p.tpt-bogo-tiers__note {
		display: block;
		float: none;
		clear: both;
		margin: 8px 0 0;
		padding: 0;
		font-size: 12px;
		line-height: 1.5;
		color: #646970;
	}

	.woocommerce_options_panel .tpt-bogo-offer p.tpt-bogo-tiers__note + p.tpt-bogo-tiers__note {
		margin-top: 4px;
	}

	/* two rows with the same amount: saving keeps one of them */
	.woocommerce_options_panel .tpt-bogo-offer p.tpt-bogo-tiers__duplicate {
		color: #b32d2e;
	}

	.woocommerce_options_panel .tpt-bogo-offer p.tpt-bogo-tiers__duplicate[hidden] {
		display: none;
	}

	.tpt-bogo-offer .tpt-bogo-tiers__row--duplicate input[type="text"] {
		border-color: #d63638;
		box-shadow: 0 0 0 1px #d63638;
	}
</style>

<script>
	jQuery( function ( $ ) {
		var $offer = $( '.tpt-bogo-offer' );
		var $tiers = $offer.find( '.tpt-bogo-tiers' );

		var sync = function () {
			$offer.attr( 'data-trigger', $( '#tpt_bogo_trigger' ).val() );
			$offer.attr( 'data-reward', $( '#tpt_bogo_reward' ).val() );
			$offer.toggleClass( 'tpt-bogo-offer--repeat', $( '#tpt_bogo_repeat' ).is( ':checked' ) );
		};

		$offer.on( 'change', '#tpt_bogo_trigger, #tpt_bogo_reward, #tpt_bogo_repeat', sync );
		sync();

		// an amount as the store writes it ("1,234.50" or "1.234,50"), or null
		var decimal = ( window.woocommerce_admin && window.woocommerce_admin.mon_decimal_point ) || '.';
		var amountOf = function ( value ) {
			var parts = String( value || '' ).trim().split( decimal );
			var number;

			if ( ! parts[ 0 ] && parts.length < 2 ) {
				return null;
			}

			number = parseFloat( parts[ 0 ].replace( /[^0-9-]/g, '' ) + ( parts.length > 1 ? '.' + parts[ 1 ].replace( /[^0-9]/g, '' ) : '' ) );

			return isNaN( number ) ? null : number;
		};

		// two gifts at the same amount: the rows are marked and a note says that saving keeps one of them
		var checkDuplicates = function () {
			var byAmount = {};
			var duplicate = false;
			var $rows = $tiers.find( '.tpt-bogo-tiers__rows .tpt-bogo-tiers__row' );

			$rows.removeClass( 'tpt-bogo-tiers__row--duplicate' );

			$rows.each( function () {
				var amount = amountOf( $( this ).find( 'input[type="text"]' ).val() );

				if ( null !== amount ) {
					byAmount[ amount ] = ( byAmount[ amount ] || [] ).concat( this );
				}
			} );

			$.each( byAmount, function ( amount, rows ) {
				if ( rows.length > 1 ) {
					duplicate = true;
					$( rows ).addClass( 'tpt-bogo-tiers__row--duplicate' );
				}
			} );

			$offer.find( '.tpt-bogo-tiers__duplicate' ).prop( 'hidden', ! duplicate );
		};

		$tiers.on( 'input change', '.tpt-bogo-tiers__rows input[type="text"]', checkDuplicates );
		checkDuplicates();

		$tiers.on( 'click', '.tpt-bogo-tiers__add', function () {
			var index = parseInt( $tiers.attr( 'data-next-index' ), 10 ) || 0;
			var html = $tiers.find( '.tpt-bogo-tiers__template' ).html().replace( /__INDEX__/g, String( index ) );

			$tiers.attr( 'data-next-index', index + 1 );
			$tiers.find( '.tpt-bogo-tiers__rows' ).append( html );
			$( document.body ).trigger( 'wc-enhanced-select-init' );
		} );

		$tiers.on( 'click', '.tpt-bogo-tiers__remove', function () {
			var $row = $( this ).closest( '.tpt-bogo-tiers__row' );

			// the last row is emptied instead of removed, so a new gift can still be entered
			if ( $tiers.find( '.tpt-bogo-tiers__row' ).length > 1 ) {
				$row.remove();
			} else {
				$row.find( 'input[type="text"]' ).val( '' );
				$row.find( 'select' ).val( null ).trigger( 'change' );
				$row.find( 'input[type="number"]' ).val( '1' );
			}

			checkDuplicates();
		} );
	} );
</script>
