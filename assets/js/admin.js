( function () {
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.wcpp-copy' );
		if ( ! btn ) {
			return;
		}
		var text = btn.getAttribute( 'data-copy' );
		var done = function () {
			var label = btn.textContent;
			btn.textContent = '✓';
			setTimeout( function () { btn.textContent = label; }, 1200 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( done );
		} else {
			var t = document.createElement( 'textarea' );
			t.value = text;
			document.body.appendChild( t );
			t.select();
			document.execCommand( 'copy' );
			document.body.removeChild( t );
			done();
		}
	} );
} )();
