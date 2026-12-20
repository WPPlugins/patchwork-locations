/* Patchwork Locations — product screen: when a product's stock is split by
 * location, WooCommerce's stock field is the total of the location fields. */
( function ( $ ) {
	function total( $box ) {
		var sum = 0;
		$box.find( 'input[type=number]' ).each( function () { sum += parseInt( this.value || '0', 10 ) || 0; } );
		return sum;
	}
	function stockField( $box ) {
		var $variation = $box.closest( '.woocommerce_variation' );
		return $variation.length ? $variation.find( 'input[name^="variable_stock["]' ) : $( '#_stock' );
	}
	function bind( $box ) {
		if ( $box.data( 'pwlBound' ) ) return;
		$box.data( 'pwlBound', 1 );
		var $stock = stockField( $box );
		if ( String( $box.data( 'managed' ) ) === '1' ) {
			$stock.prop( 'readonly', true );
		}
		$box.on( 'input change', 'input[type=number]', function () {
			$stock.prop( 'readonly', true ).val( total( $box ) ).trigger( 'change' );
		} );
	}
	function init() { $( '.patchwork-location-stock' ).each( function () { bind( $( this ) ); } ); }
	$( init );
	$( document.body ).on( 'woocommerce_variations_loaded woocommerce_variations_added', init );
} )( jQuery );
