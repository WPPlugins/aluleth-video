/* Aluleth Video admin: media pickers, subtitles rows, source switch, confirmations. */
( function () {
	'use strict';
	var L = window.alulethVideoAdmin || {};
	function pick( opts, done ) {
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		var frame = wp.media( { title: opts.title, button: { text: L.use }, library: opts.type ? { type: opts.type } : {}, multiple: false } );
		frame.on( 'select', function () {
			done( frame.state().get( 'selection' ).first().toJSON() );
		} );
		frame.open();
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-alvid-pick]' );
		if ( b ) {
			e.preventDefault();
			var what = b.getAttribute( 'data-alvid-pick' );
			var scope = b.closest( '.al-card' ) || document;
			if ( 'file' === what ) {
				pick( { title: L.chooseFile, type: [ 'video', 'audio' ] }, function ( a ) {
					scope.querySelector( '[data-alvid-file]' ).value = a.id;
					scope.querySelector( '[data-alvid-file-name]' ).textContent = a.filename || a.title;
					var t = document.getElementById( 'alvid-title' );
					if ( t && ! t.value ) {
						t.value = a.title || '';
					}
				} );
			} else if ( 'poster' === what ) {
				pick( { title: L.chooseImage, type: 'image' }, function ( a ) {
					var box = b.closest( 'section' ) || document;
					box.querySelector( '[data-alvid-poster]' ).value = a.id;
					var url = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
					var view = box.querySelector( '[data-alvid-poster-view]' );
					view.innerHTML = '';
					var img = document.createElement( 'img' );
					img.src = url;
					img.alt = '';
					view.appendChild( img );
					var clear = box.querySelector( '[data-alvid-clear]' );
					if ( clear ) {
						clear.hidden = false;
					}
				} );
			} else if ( 'track' === what ) {
				pick( { title: L.chooseTrack, type: '' }, function ( a ) {
					var list = document.querySelector( '[data-alvid-tracks]' );
					var tpl = document.querySelector( '[data-alvid-track-template]' );
					var i = list.children.length + Date.now() % 1000;
					var wrap = document.createElement( 'div' );
					wrap.innerHTML = tpl.innerHTML.replace( /__i__/g, String( i ) );
					var row = wrap.firstElementChild;
					row.querySelector( '[data-alvid-track-id]' ).value = a.id;
					row.querySelector( '[data-alvid-track-name]' ).textContent = a.filename || a.title;
					list.appendChild( row );
				} );
			}
			return;
		}
		var c = e.target.closest( '[data-alvid-clear]' );
		if ( c ) {
			e.preventDefault();
			var box = c.closest( 'section' ) || document;
			box.querySelector( '[data-alvid-poster]' ).value = '0';
			box.querySelector( '[data-alvid-poster-view]' ).innerHTML = '';
			c.hidden = true;
			return;
		}
		var r = e.target.closest( '[data-alvid-remove-track]' );
		if ( r ) {
			e.preventDefault();
			r.closest( '.alvid-track' ).remove();
			return;
		}
		var d = e.target.closest( '[data-alvid-confirm]' );
		if ( d && ! window.confirm( L.confirmDelete ) ) {
			e.preventDefault();
			return;
		}
		var code = e.target.closest( '.alvid-code' );
		if ( code && navigator.clipboard ) {
			navigator.clipboard.writeText( code.textContent ).then( function () {
				var old = code.textContent;
				code.textContent = L.copied;
				setTimeout( function () {
					code.textContent = old;
				}, 900 );
			} ).catch( function () {} );
		}
	} );
	// Show the fields of the chosen source and access.
	function sync() {
		var form = document.querySelector( '.alvid-form' );
		if ( ! form ) {
			return;
		}
		var kind = form.querySelector( 'input[name="source_kind"]:checked' );
		var k = kind ? kind.value : 'file';
		form.querySelectorAll( '[data-alvid-when]' ).forEach( function ( x ) {
			x.hidden = x.getAttribute( 'data-alvid-when' ) !== k;
		} );
		var access = form.querySelector( 'input[name="access"]:checked' );
		form.querySelectorAll( '[data-alvid-for]' ).forEach( function ( x ) {
			x.hidden = ! access || x.getAttribute( 'data-alvid-for' ) !== access.value;
		} );
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( 'input[name="source_kind"], input[name="access"]' ) ) {
			sync();
		}
	} );
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', sync );
	} else {
		sync();
	}
}() );
