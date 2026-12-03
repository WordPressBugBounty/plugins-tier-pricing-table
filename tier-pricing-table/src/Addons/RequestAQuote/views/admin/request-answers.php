<?php
/**
 * What the customer filled in: every answer as a label over its value (long texts across the box), e-mail
 * addresses and phone numbers as links, files to download, and where the request came from.
 *
 * @var array[] $answers  label, value, wide (bool), href ('' for none), file (bool)
 * @var string $formName  The form it was sent with ('' when unknown)
 * @var string $formUrl
 * @var string $source    How it was sent (one product, the quote list, the order screen)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="tpt-quote-answers">
	<?php if ( $answers ) : ?>
		<dl class="tpt-quote-answers__grid">
			<?php foreach ( $answers as $tptAnswer ) : ?>
				<div class="tpt-quote-answers__field<?php echo $tptAnswer['wide'] ? ' tpt-quote-answers__field--wide' : ''; ?>">
					<dt><?php echo esc_html( $tptAnswer['label'] ); ?></dt>
					<dd>
						<?php if ( '' === $tptAnswer['value'] ) : ?>
							<span class="tpt-quote-answers__empty">&mdash;</span>
						<?php elseif ( '' !== $tptAnswer['href'] ) : ?>
							<a href="<?php echo esc_url( $tptAnswer['href'] ); ?>"<?php echo $tptAnswer['file'] ? ' class="tpt-quote-answers__file"' : ''; ?>><?php if ( $tptAnswer['file'] ) : ?><span class="dashicons dashicons-paperclip" aria-hidden="true"></span><?php endif; ?><span class="tpt-quote-answers__value"><?php echo esc_html( $tptAnswer['value'] ); ?></span></a>
						<?php else : ?>
							<span class="tpt-quote-answers__value"><?php echo esc_html( $tptAnswer['value'] ); ?></span>
						<?php endif; ?>
					</dd>
				</div>
			<?php endforeach; ?>
		</dl>
	<?php else : ?>
		<p class="tpt-quote-answers__none"><?php esc_html_e( 'The customer sent no other details.', 'tier-pricing-table' ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $formName || '' !== $source ) : ?>
		<p class="tpt-quote-answers__source">
			<?php if ( '' !== $source ) : ?>
				<span><?php echo esc_html( $source ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $formName ) : ?>
				<span>
					<?php esc_html_e( 'Form:', 'tier-pricing-table' ); ?>
					<?php if ( '' !== $formUrl ) : ?>
						<a href="<?php echo esc_url( $formUrl ); ?>"><?php echo esc_html( $formName ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $formName ); ?>
					<?php endif; ?>
				</span>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</div>
