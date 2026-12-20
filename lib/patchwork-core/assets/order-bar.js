/**
 * Places the Patchwork bar (printed as a template in the footer) at the top of the
 * order items box. WooCommerce rebuilds that box when items change, so the bar is put
 * back whenever it goes missing.
 */
( function () {
	var tpl = document.getElementById( 'pwc-order-bar-tpl' );
	var box = document.querySelector( '#woocommerce-order-items .inside' );
	if ( ! tpl || ! box ) return;
	var place = function () {
		if ( box.querySelector( '#pwc-order-bar' ) ) return;
		box.insertBefore( tpl.content.cloneNode( true ), box.firstChild );
		document.dispatchEvent( new CustomEvent( 'patchwork:order-bar' ) );
	};
	place();
	new MutationObserver( place ).observe( box, { childList: true } );
} )();
