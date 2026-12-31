( function () {
	const body = document.querySelector( '#esshop-tracks tbody' );
	if ( ! body ) {
		return;
	}
	const tpl = document.getElementById( 'esshop-track-tpl' );
	const sum = document.getElementById( 'esshop-sum' );
	let next = body.rows.length;

	function total() {
		const sec = { A: 0, B: 0 };
		for ( const row of body.rows ) {
			const m = /^(\d{1,3}):([0-5]\d)$/.exec( row.querySelector( '[name$="[time]"]' ).value.trim() );
			if ( m ) {
				sec[ row.querySelector( 'select' ).value ] += 60 * m[ 1 ] + Number( m[ 2 ] );
			}
		}
		const f = ( s ) => Math.floor( s / 60 ) + ':' + String( s % 60 ).padStart( 2, '0' );
		sum.textContent = 'Seite A ' + f( sec.A ) + ' · Seite B ' + f( sec.B ) + ' · Gesamt ' + f( sec.A + sec.B );
	}

	document.getElementById( 'esshop-add' ).addEventListener( 'click', function () {
		const last = body.rows[ body.rows.length - 1 ];
		const side = last ? last.querySelector( 'select' ).value : 'A';
		body.insertAdjacentHTML( 'beforeend', tpl.innerHTML.replaceAll( '__i__', next++ ) );
		const row = body.rows[ body.rows.length - 1 ];
		row.querySelector( 'select' ).value = side;
		row.querySelector( '[name$="[title]"]' ).focus();
		total();
	} );
	body.addEventListener( 'click', function ( e ) {
		if ( e.target.classList.contains( 'esshop-del' ) ) {
			e.target.closest( 'tr' ).remove();
			total();
		}
	} );
	body.addEventListener( 'input', total );
	total();

	let frame;
	document.getElementById( 'esshop-audio-pick' ).addEventListener( 'click', function () {
		if ( ! frame ) {
			frame = wp.media( { title: 'Hörprobe wählen', library: { type: 'audio' }, multiple: false } );
			frame.on( 'select', function () {
				document.getElementById( 'esshop-audio' ).value = frame.state().get( 'selection' ).first().toJSON().url;
			} );
		}
		frame.open();
	} );
} )();
