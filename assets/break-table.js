/* Swaps the "Buy more, pay less" table when a variation is chosen (SPEC F4). */
jQuery( function ( $ ) {
	var $slot = $( '.perfwhole-breaks-slot' );
	var $margin = $( '.perfwhole-margin-slot' );
	$( '.variations_form' )
		.on( 'found_variation', function ( event, variation ) {
			$slot.html( variation.perfwhole_breaks || '' );
			$margin.html( variation.perfwhole_margin || '' );
		} )
		.on( 'reset_data', function () {
			$slot.empty();
			$margin.empty();
		} );
} );
