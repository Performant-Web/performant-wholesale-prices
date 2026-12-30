/* Editor placeholder for the Wholesale break table block (SPEC §11). It fetches and shows no price. */
( function ( wp ) {
	var el = wp.element.createElement;
	wp.blocks.registerBlockType( 'performant-wholesale/break-table', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps( { className: 'perfwhole-breaks-placeholder' } ),
				wp.i18n.__(
					'Wholesale break table. Dealers see their quantity prices and margin here; everyone else sees nothing.',
					'performant-wholesale-prices-for-woocommerce'
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
