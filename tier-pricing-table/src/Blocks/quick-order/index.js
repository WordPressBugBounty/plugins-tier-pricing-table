/**
 * The Quick Order Form block: rendered by PHP on the store. The editor shows a still preview of the form
 * (the live form needs the customer's cart and prices) with a link to its settings. A store with several forms
 * chooses the form here (window.tptQuickOrderForms lists them).
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	var sprintf = i18n.sprintf;

	function getForms() {
		var data = window.tptQuickOrderForms || {};

		return Array.isArray( data.forms ) ? data.forms : [];
	}

	blocks.registerBlockType( 'tiered-pricing-table/quick-order', {
		edit: function ( props ) {
			var blockProps = blockEditor.useBlockProps();
			var settingsUrl = ( window.ajaxurl || '/wp-admin/admin-ajax.php' ).replace( 'admin-ajax.php', 'admin.php?page=wc-settings&tab=tiered_pricing_table_settings&section=quick-order' );
			var forms = getForms();
			var chosen = String( props.attributes.form || '' );
			var chosenId = '' === chosen || 'main' === chosen ? '0' : chosen;
			var current = forms.filter( function ( form ) {
				return String( form.id ) === chosenId;
			} )[ 0 ];
			var missing = ! current && forms.length > 0;
			var options = forms.map( function ( form ) {
				return { label: form.name, value: String( form.id ) };
			} );

			if ( missing ) {
				options.unshift( { label: __( 'Choose a form', 'tier-pricing-table' ), value: chosenId } );
			}

			var picker = forms.length > 1 || missing ? el( components.SelectControl, {
				label: __( 'Form', 'tier-pricing-table' ),
				value: chosenId,
				options: options,
				onChange: function ( value ) {
					props.setAttributes( { form: '0' === value ? '' : value } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true
			} ) : null;

			return el(
				element.Fragment,
				null,
				picker ? el( blockEditor.InspectorControls, null, el( components.PanelBody, { title: __( 'Quick order form', 'tier-pricing-table' ) }, picker ) ) : null,
				el(
					'div',
					blockProps,
					el(
						components.Placeholder,
						{
							icon: 'list-view',
							label: forms.length > 1 && current ? sprintf( /* translators: %s: form name */ __( 'Quick Order Form: %s', 'tier-pricing-table' ), current.name ) : __( 'Quick Order Form', 'tier-pricing-table' ),
							instructions: __( 'Customers search by name or SKU, paste a list or upload a CSV, see the tier price of every line and add everything to the cart at once. The form shows on the store; who can use it, the products and the columns are set in the Quick Order settings.', 'tier-pricing-table' )
						},
						missing ? el( 'p', { className: 'tpt-quick-order-block__missing' }, __( 'This form no longer exists, so shoppers see nothing here. Choose another form.', 'tier-pricing-table' ) ) : null,
						missing && picker ? el( 'div', { style: { width: '100%', maxWidth: '360px', marginBottom: '12px' } }, picker ) : null,
						! missing && forms.length > 1 ? el( 'p', { style: { width: '100%', margin: '0 0 12px' } }, __( 'Choose the form in the block settings.', 'tier-pricing-table' ) ) : null,
						el(
							components.ExternalLink,
							{ href: settingsUrl },
							__( 'Quick Order settings', 'tier-pricing-table' )
						)
					)
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
