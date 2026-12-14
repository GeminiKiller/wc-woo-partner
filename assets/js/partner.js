( function () {
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.wcpp-copy-btn' );
		if ( ! btn ) {
			return;
		}
		var input = document.getElementById( btn.dataset.target );
		if ( ! input ) {
			return;
		}
		var value = input.value.trim();
		if ( btn.dataset.build ) {
			if ( ! value ) {
				input.focus();
				return;
			}
			try {
				var url = new URL( value, window.location.origin );
				url.searchParams.set( 'ref', input.dataset.code );
				value = url.toString();
				input.value = value;
			} catch ( err ) {
				return;
			}
		}
		var done = function () {
			var label = btn.textContent;
			btn.textContent = ( window.wcppPartner && window.wcppPartner.copied ) || 'Copied!';
			setTimeout( function () { btn.textContent = label; }, 1500 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( value ).then( done );
		} else {
			input.select();
			document.execCommand( 'copy' );
			done();
		}
	} );
} )();
