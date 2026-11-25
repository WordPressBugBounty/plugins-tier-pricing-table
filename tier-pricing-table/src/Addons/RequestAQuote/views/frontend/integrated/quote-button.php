<?php

	use TierPricingTable\Addons\RequestAQuote\Models\RequestQuoteForm;

	/**
	 * Request a Quote Button Template.
	 *
	 * This template can be overridden by copying it to yourtheme/tiered-pricing-table/integrated/quote-button.php.
	 *
	 * @var RequestQuoteForm $form
	 * @var int $productId
 * @var int $parentId
	 * @var string $classes
	 * @var string $idAttr
	 * @var string $autoOpenQty
	 * @var int $minQty  the smallest quantity a quote can be requested for (templates copied from older versions pass none)
	 * @var string $style
	 * @var string $content
	 */

	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}
?>
<a href="#" class="<?php echo esc_attr( $classes ); ?>"
   id="<?php echo esc_attr( $idAttr ); ?>"
   role="button"
   data-form-id="<?php echo esc_attr( $form->getId() ); ?>"
   data-product-id="<?php echo esc_attr( $productId ); ?>"
   data-parent-id="<?php echo esc_attr( $parentId ?? $productId ); ?>"
   data-auto-open-quantity="<?php echo esc_attr( $autoOpenQty ); ?>"
   data-min-quantity="<?php echo esc_attr( isset( $minQty ) ? (string) (int) $minQty : '' ); ?>"
   style="<?php echo esc_attr( $style ); ?>">
	<?php echo wp_kses_post( $content ); ?>
</a>
