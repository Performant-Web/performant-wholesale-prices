/* Swaps the "Buy more, pay less" table when a variation is chosen (SPEC F4). */
jQuery( function ( $ ) {
	var $slot = $( '.perfwhole-breaks-slot' );
	$( '.variations_form' )
		.on( 'found_variation', function ( event, variation ) {
			$slot.html( variation.perfwhole_breaks || '' );
		} )
		.on( 'reset_data', function () {
			$slot.empty();
		} );
} );
