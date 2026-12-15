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

	var pick = document.getElementById( 'wcpp-product-pick' );
	if ( pick ) {
		pick.addEventListener( 'change', function () {
			var row = pick.parentNode.querySelector( '.wcpp-copy' );
			var out = document.getElementById( 'wcpp-link-product' );
			var wa = document.getElementById( 'wcpp-product-wa' );
			if ( ! pick.value ) {
				row.hidden = true;
				return;
			}
			var name = pick.options[ pick.selectedIndex ].dataset.name || '';
			out.value = pick.value;
			wa.href = 'https://wa.me/?text=' + encodeURIComponent( name + ': ' + pick.value );
			row.hidden = false;
		} );
	}
} )();
