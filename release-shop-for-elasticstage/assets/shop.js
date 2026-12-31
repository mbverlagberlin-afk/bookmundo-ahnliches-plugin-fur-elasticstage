// Zählt Klicks auf Kaufbuttons; der Link selbst funktioniert auch ohne JavaScript.
function esshopCount( e ) {
	const a = e.target.closest && e.target.closest( 'a[data-esshop]' );
	if ( ! a || ( e.type === 'auxclick' && e.button !== 1 ) ) {
		return;
	}
	const body = new URLSearchParams( { id: a.dataset.esshop, format: a.dataset.format } );
	navigator.sendBeacon( window.esshopClick, body );
}
document.addEventListener( 'click', esshopCount );
document.addEventListener( 'auxclick', esshopCount );
