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

	var addMsg = document.getElementById( 'wcpp-add-message' );
	if ( addMsg ) {
		addMsg.addEventListener( 'click', function () {
			var list = document.getElementById( 'wcpp-messages' );
			var rows = list.querySelectorAll( '.wcpp-msg-row' );
			var copy = rows[ rows.length - 1 ].cloneNode( true );
			var i = rows.length;
			copy.querySelectorAll( 'input, textarea' ).forEach( function ( el ) {
				el.value = '';
				el.name = el.name.replace( /messages\[\d+\]/, 'messages[' + i + ']' );
			} );
			list.appendChild( copy );
			copy.querySelector( 'textarea' ).focus();
		} );
	}

	var ids = document.getElementById( 'wcpp-banner-ids' );
	var list = document.getElementById( 'wcpp-banner-list' );
	if ( ids && list ) {
		var sync = function () {
			ids.value = Array.prototype.map.call( list.querySelectorAll( '.wcpp-banner' ), function ( el ) {
				return el.dataset.id;
			} ).join( ',' );
		};
		list.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'wcpp-banner-remove' ) ) {
				e.target.parentNode.remove();
				sync();
			}
		} );
		var frame;
		document.getElementById( 'wcpp-add-banners' ).addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var l10n = window.wcppAdmin || {};
			frame = frame || wp.media( {
				title: l10n.mediaTitle,
				button: { text: l10n.mediaButton },
				library: { type: 'image' },
				multiple: true
			} );
			frame.off( 'select' ).on( 'select', function () {
				frame.state().get( 'selection' ).each( function ( att ) {
					var a = att.toJSON();
					if ( list.querySelector( '[data-id="' + a.id + '"]' ) ) {
						return;
					}
					var src = ( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
					var div = document.createElement( 'div' );
					div.className = 'wcpp-banner';
					div.dataset.id = a.id;
					var img = document.createElement( 'img' );
					img.src = src;
					img.alt = '';
					var btn = document.createElement( 'button' );
					btn.type = 'button';
					btn.className = 'wcpp-banner-remove';
					btn.setAttribute( 'aria-label', l10n.remove || 'Remove' );
					btn.textContent = '×';
					div.appendChild( img );
					div.appendChild( btn );
					list.appendChild( div );
				} );
				sync();
			} );
			frame.open();
		} );
	}
} )();
