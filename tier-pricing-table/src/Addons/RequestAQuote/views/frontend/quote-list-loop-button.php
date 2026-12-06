<?php
	/**
	 * "Add to quote" on shop and category pages.
	 *
	 * This template can be overridden by copying it to yourtheme/tiered-pricing-table/quote-list-loop-button.php.
	 *
	 * @var WC_Product $product
	 * @var int $quantity The quantity added (the product's smallest quote quantity).
	 * @var string $text
	 * @var string $classes The button's style classes.
	 * @var string $tag a, or button next to a block grid's Add to cart button (the same element, so it looks alike).
	 */

	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}
?>
<div class="tpt-add-to-quote-wrap">
<?php if ( 'button' === ( $tag ?? 'a' ) ) : ?>
	<?php // a narrow card shows the icon only (quote-list.css), the text stays for screen readers and as the tooltip ?>
	<button type="button"
	   class="<?php echo esc_attr( $classes ?? 'button wp-element-button tpt-quote-button tpt-quote-button--outline' ); ?> tpt-add-to-quote tpt-add-to-quote--loop"
	   title="<?php echo esc_attr( $text ); ?>"
	   data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
	   data-quantity="<?php echo esc_attr( $quantity ); ?>"><svg class="tpt-add-to-quote__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg><span class="tpt-add-to-quote__label"><?php echo esc_html( $text ); ?></span></button>
<?php else : ?>
	<a href="<?php echo esc_url( $product->get_permalink() ); ?>"
	   class="<?php echo esc_attr( $classes ?? 'button wp-element-button tpt-quote-button tpt-quote-button--outline' ); ?> tpt-add-to-quote tpt-add-to-quote--loop"
	   data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
	   data-quantity="<?php echo esc_attr( $quantity ); ?>"
	   role="button"><?php echo esc_html( $text ); ?></a>
<?php endif; ?>
</div>
