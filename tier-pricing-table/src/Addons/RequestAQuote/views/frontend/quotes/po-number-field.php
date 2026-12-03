<?php
/**
 * The purchase order number field on the payment page of a quote.
 *
 * This template can be overridden by copying it to yourtheme/tiered-pricing-table/frontend/quotes/po-number-field.php.
 *
 * @var string $name
 * @var string $value
 * @var bool $required
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="form-row form-row-wide tpt-po-number-field" style="margin-bottom: 1em;">
	<label for="<?php echo esc_attr( $name ); ?>">
		<?php esc_html_e( 'Purchase order number', 'tier-pricing-table' ); ?>
		<?php if ( $required ) : ?>
			<abbr class="required" title="<?php esc_attr_e( 'required', 'tier-pricing-table' ); ?>">*</abbr>
		<?php else : ?>
			<span class="optional">(<?php esc_html_e( 'optional', 'tier-pricing-table' ); ?>)</span>
		<?php endif; ?>
	</label>
	<input type="text" class="input-text" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>"
	       value="<?php echo esc_attr( $value ); ?>" maxlength="100" autocomplete="off" <?php echo $required ? 'required' : ''; ?>>
</p>
