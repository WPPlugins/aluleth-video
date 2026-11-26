/* Aluleth Video player. No dependency; hls.js is loaded only for HLS streams in browsers without native HLS. */
( function () {
	'use strict';
	var G = window.alulethVideo || { i18n: {} };
	var T = G.i18n || {};
	var hlsLoading = null;

	function el( tag, cls, attrs ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( k ) {
				e.setAttribute( k, attrs[ k ] );
			} );
		}
		return e;
	}
	function btn( cls, label ) {
		var b = el( 'button', 'alvid__btn ' + cls, { type: 'button', 'aria-label': label, title: label } );
		b.appendChild( el( 'span', 'alvid__icon', { 'aria-hidden': 'true' } ) );
		return b;
	}
	function time( s ) {
		s = Math.max( 0, Math.floor( s || 0 ) );
		var h = Math.floor( s / 3600 ), m = Math.floor( ( s % 3600 ) / 60 ), x = s % 60;
		return ( h ? h + ':' + ( m < 10 ? '0' : '' ) : '' ) + m + ':' + ( x < 10 ? '0' : '' ) + x;
	}
	function rand( n ) {
		var a = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', out = '', i;
		var buf = window.crypto && window.crypto.getRandomValues ? window.crypto.getRandomValues( new Uint8Array( n ) ) : null;
		for ( i = 0; i < n; i++ ) {
			out += a.charAt( buf ? buf[ i ] % a.length : Math.floor( Math.random() * a.length ) );
		}
		return out;
	}
	function browserId() {
		var id = '';
		try {
			id = window.localStorage.getItem( 'alvid_b' ) || '';
			if ( ! /^[A-Za-z0-9]{24}$/.test( id ) ) {
				id = rand( 24 );
				window.localStorage.setItem( 'alvid_b', id );
			}
		} catch ( e ) {
			id = id || rand( 24 );
		}
		return id;
	}
	function loadHls() {
		if ( window.Hls ) {
			return Promise.resolve( window.Hls );
		}
		if ( ! hlsLoading ) {
			hlsLoading = new Promise( function ( ok, ko ) {
				var s = document.createElement( 'script' );
				s.src = G.hls;
				s.onload = function () {
					ok( window.Hls );
				};
				s.onerror = ko;
				document.head.appendChild( s );
			} );
		}
		return hlsLoading;
	}
	function post( url, data ) {
		var body = new URLSearchParams();
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( url, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	function Player( fig ) {
		this.fig = fig;
		try {
			this.c = JSON.parse( fig.getAttribute( 'data-alvid' ) || '{}' );
		} catch ( e ) {
			this.c = {};
		}
		this.session = rand( 12 );
		this.pending = 0;
		this.started = false;
		var self = this;
		var big = fig.querySelector( '.alvid__big' );
		if ( big ) {
			big.addEventListener( 'click', function () {
				self.start( true );
			} );
		}
		if ( this.c.noMenu ) {
			fig.addEventListener( 'contextmenu', function ( e ) {
				e.preventDefault();
			} );
		}
		if ( this.c.autoplay && 'IntersectionObserver' in window ) {
			var io = new IntersectionObserver( function ( en ) {
				if ( en[ 0 ].isIntersecting ) {
					io.disconnect();
					self.start( false );
				}
			}, { threshold: 0.5 } );
			io.observe( fig );
		}
	}

	Player.prototype.start = function ( byUser ) {
		if ( this.started ) {
			return;
		}
		this.started = true;
		var c = this.c;
		if ( 'youtube' === c.source || 'vimeo' === c.source ) {
			return this.embed();
		}
		this.build();
		this.load( byUser );
	};

	Player.prototype.embed = function () {
		var c = this.c, src, self = this, origin;
		if ( 'youtube' === c.source ) {
			// enablejsapi: the YouTube player tells the page where it is and when it ends (courses, stats).
			origin = 'https://www.youtube-nocookie.com';
			src = origin + '/embed/' + encodeURIComponent( c.remote ) + '?autoplay=1&rel=0&playsinline=1&modestbranding=1&enablejsapi=1&origin=' + encodeURIComponent( location.origin ) + ( c.start ? '&start=' + c.start : '' ) + ( c.loop ? '&loop=1&playlist=' + encodeURIComponent( c.remote ) : '' ) + ( c.muted ? '&mute=1' : '' );
		} else {
			var parts = String( c.remote ).split( ':' );
			origin = 'https://player.vimeo.com';
			src = origin + '/video/' + encodeURIComponent( parts[ 0 ] ) + '?autoplay=1&dnt=1&api=1&player_id=alvid' + encodeURIComponent( this.session ) + ( parts[ 1 ] ? '&h=' + encodeURIComponent( parts[ 1 ] ) : '' ) + ( c.loop ? '&loop=1' : '' ) + ( c.muted ? '&muted=1' : '' ) + ( c.start ? '#t=' + c.start + 's' : '' );
		}
		var stage = this.fig.querySelector( '.alvid__stage' );
		var frame = el( 'iframe', 'alvid__frame', { src: src, title: c.title || '', allow: 'autoplay; fullscreen; picture-in-picture; encrypted-media', referrerpolicy: 'strict-origin-when-cross-origin' } );
		stage.innerHTML = '';
		stage.appendChild( frame );
		this.frame = frame;
		this.remote = { t: 0, d: 0, playing: false, ended: false };
		this.fig.classList.add( 'is-playing', 'is-embed' );
		if ( this.c.stats ) {
			this.beat( 0, 0, 0, true );
		}
		var send = function ( msg ) {
			try {
				frame.contentWindow.postMessage( 'youtube' === c.source ? JSON.stringify( msg ) : msg, origin );
			} catch ( e ) {}
		};
		var tries = 0, heard = false;
		this.onRemote = function ( e ) {
			if ( e.origin !== origin || e.source !== frame.contentWindow ) {
				return;
			}
			var d = e.data;
			if ( 'string' === typeof d ) {
				try {
					d = JSON.parse( d );
				} catch ( x ) {
					return;
				}
			}
			if ( ! d || 'object' !== typeof d ) {
				return;
			}
			heard = true;
			if ( 'youtube' === c.source ) {
				var info = d.info || {};
				if ( ( 'infoDelivery' === d.event || 'initialDelivery' === d.event ) && info && 'object' === typeof info ) {
					if ( 'number' === typeof info.duration && info.duration > 0 ) {
						self.remote.d = info.duration;
					}
					if ( 'number' === typeof info.currentTime ) {
						self.remoteTime( info.currentTime );
					}
					if ( 'number' === typeof info.playerState ) {
						self.remoteState( info.playerState );
					}
				} else if ( 'onStateChange' === d.event ) {
					self.remoteState( 'number' === typeof info ? info : info.playerState );
				}
				return;
			}
			// Vimeo.
			if ( 'ready' === d.event ) {
				[ 'timeupdate', 'play', 'pause', 'ended' ].forEach( function ( ev ) {
					send( { method: 'addEventListener', value: ev } );
				} );
				return;
			}
			var data = d.data || {};
			if ( 'timeupdate' === d.event || 'playProgress' === d.event ) {
				if ( data.duration > 0 ) {
					self.remote.d = data.duration;
				}
				self.remoteState( 1 );
				self.remoteTime( 'number' === typeof data.seconds ? data.seconds : self.remote.t );
			} else if ( 'play' === d.event ) {
				self.remoteState( 1 );
			} else if ( 'pause' === d.event ) {
				self.remoteState( 2 );
			} else if ( 'ended' === d.event || 'finish' === d.event ) {
				self.remoteState( 0 );
			}
		};
		window.addEventListener( 'message', this.onRemote );
		document.addEventListener( 'visibilitychange', function () {
			if ( 'hidden' === document.visibilityState ) {
				self.flush( true );
			}
		} );
		frame.addEventListener( 'load', function () {
			if ( 'youtube' !== c.source ) {
				return;
			}
			// YouTube talks once the page says it listens (as its own iframe_api does).
			var hello = setInterval( function () {
				if ( heard || ++tries > 40 || ! self.frame ) {
					clearInterval( hello );
					if ( heard ) {
						send( { event: 'command', func: 'addEventListener', args: [ 'onStateChange' ], id: self.session, channel: 'widget' } );
					}
					return;
				}
				send( { event: 'listening', id: self.session, channel: 'widget' } );
			}, 250 );
		} );
	};

	// Where a YouTube or Vimeo video is: seconds watched since the last beat, as for files.
	Player.prototype.remoteTime = function ( t ) {
		var r = this.remote;
		if ( ! r ) {
			return;
		}
		var step = t - r.t;
		if ( r.playing && step > 0 && step < 3 ) {
			this.pending += step;
		}
		r.t = t;
	};
	// 1 playing, 2 paused, 0 ended (the codes of YouTube; Vimeo events are turned into them).
	Player.prototype.remoteState = function ( state ) {
		var r = this.remote, self = this;
		if ( ! r ) {
			return;
		}
		if ( 1 === state && ! r.playing ) {
			r.playing = true;
			r.ended = false;
			clearInterval( this.timer );
			this.timer = setInterval( function () {
				self.flush( false );
			}, 15000 );
		} else if ( 2 === state && r.playing ) {
			r.playing = false;
			clearInterval( this.timer );
			this.flush( false );
		} else if ( 0 === state && ! r.ended ) {
			r.playing = false;
			r.ended = true;
			clearInterval( this.timer );
			if ( r.d ) {
				r.t = r.d;
			}
			this.flush( false, true );
			this.emit( 'ended' );
		}
	};

	Player.prototype.build = function () {
		var self = this, c = this.c, fig = this.fig;
		var audio = 'audio' === c.kind;
		var m = el( audio ? 'audio' : 'video', 'alvid__media', { preload: 'metadata', playsinline: '', 'webkit-playsinline': '', controlslist: 'nodownload', disableremoteplayback: '' } );
		if ( c.loop ) {
			m.loop = true;
		}
		if ( c.muted ) {
			m.muted = true;
		}
		( c.tracks || [] ).forEach( function ( t, i ) {
			m.appendChild( el( 'track', '', { kind: 'subtitles', src: t.src, srclang: t.lang, label: t.label } ) );
		} );
		this.m = m;
		var holder = audio ? fig.querySelector( '.alvid__bar' ) : fig.querySelector( '.alvid__stage' );
		var poster = holder.querySelector( '.alvid__poster' );
		if ( ! audio ) {
			holder.insertBefore( m, holder.firstChild );
			var big = holder.querySelector( '.alvid__big' );
			if ( big ) {
				big.hidden = true;
			}
			var name = holder.querySelector( '.alvid__name' );
			if ( name ) {
				name.hidden = true;
			}
			if ( poster ) {
				poster.classList.add( 'is-behind' );
			}
			m.addEventListener( 'click', function () {
				self.toggle();
			} );
			m.addEventListener( 'dblclick', function () {
				self.full();
			} );
		} else {
			fig.appendChild( m );
			var ab = holder.querySelector( '.alvid__big' );
			if ( ab ) {
				ab.hidden = true;
			}
		}
		if ( c.logo && c.logo.src && ! audio ) {
			var logo = el( c.logo.link ? 'a' : 'span', 'alvid__logo' );
			if ( c.logo.link ) {
				logo.href = c.logo.link;
				logo.target = '_blank';
				logo.rel = 'noopener';
			}
			var li = el( 'img', '', { src: c.logo.src, alt: '' } );
			logo.appendChild( li );
			holder.appendChild( logo );
		}
		this.spinner = el( 'span', 'alvid__spinner', { 'aria-hidden': 'true' } );
		holder.appendChild( this.spinner );
		this.msg = el( 'p', 'alvid__msg', { role: 'status' } );
		this.msg.hidden = true;
		holder.appendChild( this.msg );
		this.controls();
		fig.classList.add( 'is-ready' );
		fig.setAttribute( 'tabindex', '0' );
		if ( c.keyboard ) {
			fig.addEventListener( 'keydown', function ( e ) {
				self.key( e );
			} );
		}
		[ 'play', 'pause', 'ended', 'timeupdate', 'progress', 'loadedmetadata', 'volumechange', 'ratechange', 'waiting', 'playing', 'canplay', 'error' ].forEach( function ( ev ) {
			m.addEventListener( ev, function ( e ) {
				self.on( ev, e );
			} );
		} );
		document.addEventListener( 'visibilitychange', function () {
			if ( 'hidden' === document.visibilityState ) {
				self.flush( true );
			}
		} );
		window.addEventListener( 'pagehide', function () {
			self.flush( true );
		} );
		if ( c.sticky && ! audio && 'IntersectionObserver' in window ) {
			this.stickyWatch();
		}
		this.emit( 'ready' );
	};

	// Events for add-ons, on the figure: alvid:ready, alvid:hls, alvid:source (detail.player).
	Player.prototype.emit = function ( name, more ) {
		var detail = { player: this };
		Object.keys( more || {} ).forEach( function ( k ) {
			detail[ k ] = more[ k ];
		} );
		try {
			this.fig.dispatchEvent( new window.CustomEvent( 'alvid:' + name, { bubbles: true, detail: detail } ) );
		} catch ( e ) {}
	};

	Player.prototype.controls = function () {
		var self = this, c = this.c, m = this.m;
		var bar = el( 'div', 'alvid__controls' );
		var row = el( 'div', 'alvid__row' );
		this.row = row;
		this.bPlay = btn( 'alvid__play', T.play );
		this.bPlay.addEventListener( 'click', function () {
			self.toggle();
		} );
		var bBack = btn( 'alvid__back', T.back10 );
		bBack.addEventListener( 'click', function () {
			self.seekBy( -10 );
		} );
		var bFwd = btn( 'alvid__fwd', T.fwd10 );
		bFwd.addEventListener( 'click', function () {
			self.seekBy( 10 );
		} );
		this.tNow = el( 'span', 'alvid__time' );
		this.tNow.textContent = '0:00';
		this.tAll = el( 'span', 'alvid__time alvid__time--all' );
		this.tAll.textContent = '';
		// Progress.
		var prog = el( 'div', 'alvid__progress', { role: 'slider', tabindex: '0', 'aria-label': T.seek, 'aria-valuemin': '0', 'aria-valuenow': '0', 'aria-valuemax': '0' } );
		this.buf = el( 'span', 'alvid__buffered' );
		this.fill = el( 'span', 'alvid__fill' );
		this.tip = el( 'span', 'alvid__tip' );
		prog.appendChild( this.buf );
		prog.appendChild( this.fill );
		prog.appendChild( this.tip );
		this.prog = prog;
		var seekAt = function ( x ) {
			var r = prog.getBoundingClientRect();
			return Math.min( 1, Math.max( 0, ( x - r.left ) / r.width ) ) * ( m.duration || 0 );
		};
		var dragging = false;
		prog.addEventListener( 'pointerdown', function ( e ) {
			dragging = true;
			prog.setPointerCapture( e.pointerId );
			m.currentTime = seekAt( e.clientX );
		} );
		prog.addEventListener( 'pointermove', function ( e ) {
			var t = seekAt( e.clientX );
			var r = prog.getBoundingClientRect();
			self.tip.textContent = time( t ) + ( self.chapterAt( t ) ? ' · ' + self.chapterAt( t ) : '' );
			self.tip.style.left = Math.min( r.width - 20, Math.max( 20, e.clientX - r.left ) ) + 'px';
			prog.classList.add( 'is-hover' );
			if ( dragging ) {
				m.currentTime = t;
			}
		} );
		prog.addEventListener( 'pointerup', function () {
			dragging = false;
		} );
		prog.addEventListener( 'pointerleave', function () {
			prog.classList.remove( 'is-hover' );
		} );
		prog.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowLeft' === e.key || 'ArrowRight' === e.key ) {
				e.preventDefault();
				e.stopPropagation();
				self.seekBy( 'ArrowLeft' === e.key ? -5 : 5 );
			}
		} );
		// Volume.
		this.bMute = btn( 'alvid__mute', T.mute );
		this.bMute.addEventListener( 'click', function () {
			m.muted = ! m.muted;
			if ( ! m.muted && 0 === m.volume ) {
				m.volume = 0.6;
			}
		} );
		this.vol = el( 'input', 'alvid__volume', { type: 'range', min: '0', max: '1', step: '0.05', 'aria-label': T.volume } );
		this.vol.value = m.muted ? 0 : m.volume;
		this.vol.addEventListener( 'input', function () {
			m.volume = parseFloat( self.vol.value );
			m.muted = 0 === m.volume;
		} );
		row.appendChild( this.bPlay );
		if ( 'audio' !== c.kind ) {
			row.appendChild( bBack );
			row.appendChild( bFwd );
		}
		row.appendChild( this.bMute );
		row.appendChild( this.vol );
		row.appendChild( this.tNow );
		row.appendChild( el( 'span', 'alvid__sep' ) ).textContent = '/';
		row.appendChild( this.tAll );
		row.appendChild( el( 'span', 'alvid__grow' ) );
		// Chapters.
		if ( c.chapters && c.chapters.length ) {
			this.menuButton( row, 'alvid__chapters', T.chapters, function () {
				return c.chapters.map( function ( ch ) {
					return { label: time( ch[ 0 ] ) + '  ' + ch[ 1 ], on: self.chapterAt( m.currentTime ) === ch[ 1 ], go: function () {
						m.currentTime = ch[ 0 ];
						if ( m.paused ) {
							self.play();
						}
					} };
				} );
			} );
		}
		// Subtitles.
		if ( c.tracks && c.tracks.length ) {
			this.menuButton( row, 'alvid__cc', T.captions, function () {
				var items = [ { label: T.off, on: self.track() < 0, go: function () {
					self.setTrack( -1 );
				} } ];
				Array.prototype.forEach.call( m.textTracks, function ( t, i ) {
					items.push( { label: t.label || t.language, on: self.track() === i, go: function () {
						self.setTrack( i );
					} } );
				} );
				return items;
			} );
		}
		// Speed.
		if ( c.speeds && c.speeds.length > 1 ) {
			this.menuButton( row, 'alvid__speed', T.speed, function () {
				return c.speeds.map( function ( s ) {
					return { label: 1 === s ? T.normal : s + '×', on: m.playbackRate === s, go: function () {
						m.playbackRate = s;
					} };
				} );
			} );
		}
		if ( 'audio' !== c.kind && document.pictureInPictureEnabled && m.requestPictureInPicture ) {
			var bPip = btn( 'alvid__pip', T.pip );
			bPip.addEventListener( 'click', function () {
				if ( document.pictureInPictureElement ) {
					document.exitPictureInPicture();
				} else {
					m.requestPictureInPicture().catch( function () {} );
				}
			} );
			row.appendChild( bPip );
		}
		if ( 'audio' !== c.kind ) {
			this.bFull = btn( 'alvid__full', T.fullscreen );
			this.bFull.addEventListener( 'click', function () {
				self.full();
			} );
			row.appendChild( this.bFull );
			document.addEventListener( 'fullscreenchange', function () {
				var on = document.fullscreenElement === self.fig;
				self.fig.classList.toggle( 'is-full', on );
				self.bFull.setAttribute( 'aria-label', on ? T.exitFull : T.fullscreen );
				self.bFull.title = on ? T.exitFull : T.fullscreen;
			} );
		}
		bar.appendChild( prog );
		bar.appendChild( row );
		this.bar = bar;
		( 'audio' === c.kind ? this.fig : this.fig.querySelector( '.alvid__stage' ) ).appendChild( bar );
		// Chapter marks.
		this.marks = function () {
			if ( ! m.duration || ! c.chapters || prog.querySelector( '.alvid__mark' ) ) {
				return;
			}
			c.chapters.forEach( function ( ch ) {
				if ( ch[ 0 ] > 0 && ch[ 0 ] < m.duration ) {
					var k = el( 'span', 'alvid__mark' );
					k.style.left = ( 100 * ch[ 0 ] / m.duration ) + '%';
					prog.appendChild( k );
				}
			} );
		};
		// Controls hide while playing.
		var idle;
		var wake = function () {
			self.fig.classList.remove( 'is-idle' );
			clearTimeout( idle );
			idle = setTimeout( function () {
				if ( ! m.paused && ! self.fig.querySelector( '.alvid__menu:not([hidden])' ) ) {
					self.fig.classList.add( 'is-idle' );
				}
			}, 2600 );
		};
		this.fig.addEventListener( 'pointermove', wake );
		this.fig.addEventListener( 'focusin', wake );
		this.wake = wake;
	};

	Player.prototype.menuButton = function ( row, cls, label, items ) {
		var self = this;
		var wrap = el( 'span', 'alvid__menuwrap' );
		var b = btn( cls, label );
		b.setAttribute( 'aria-haspopup', 'true' );
		b.setAttribute( 'aria-expanded', 'false' );
		var menu = el( 'div', 'alvid__menu', { role: 'menu', 'aria-label': label } );
		menu.hidden = true;
		var close = function () {
			menu.hidden = true;
			b.setAttribute( 'aria-expanded', 'false' );
		};
		b.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			var open = menu.hidden;
			self.fig.querySelectorAll( '.alvid__menu' ).forEach( function ( x ) {
				x.hidden = true;
			} );
			if ( ! open ) {
				return close();
			}
			menu.innerHTML = '';
			var head = el( 'p', 'alvid__menuhead' );
			head.textContent = label;
			menu.appendChild( head );
			items().forEach( function ( it ) {
				var o = el( 'button', 'alvid__item' + ( it.on ? ' is-on' : '' ), { type: 'button', role: 'menuitemradio', 'aria-checked': it.on ? 'true' : 'false' } );
				o.textContent = it.label;
				o.addEventListener( 'click', function ( ev ) {
					ev.stopPropagation();
					it.go();
					close();
					b.focus();
				} );
				menu.appendChild( o );
			} );
			menu.hidden = false;
			b.setAttribute( 'aria-expanded', 'true' );
			var first = menu.querySelector( '.is-on' ) || menu.querySelector( '.alvid__item' );
			if ( first ) {
				first.focus();
			}
		} );
		menu.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				e.stopPropagation();
				close();
				b.focus();
			}
		} );
		document.addEventListener( 'click', close );
		wrap.appendChild( b );
		wrap.appendChild( menu );
		row.appendChild( wrap );
	};

	Player.prototype.chapterAt = function ( t ) {
		var name = '';
		( this.c.chapters || [] ).forEach( function ( ch ) {
			if ( t >= ch[ 0 ] ) {
				name = ch[ 1 ];
			}
		} );
		return name;
	};
	Player.prototype.track = function () {
		var on = -1;
		Array.prototype.forEach.call( this.m.textTracks, function ( t, i ) {
			if ( 'showing' === t.mode ) {
				on = i;
			}
		} );
		return on;
	};
	Player.prototype.setTrack = function ( n ) {
		Array.prototype.forEach.call( this.m.textTracks, function ( t, i ) {
			t.mode = i === n ? 'showing' : 'disabled';
		} );
		this.fig.classList.toggle( 'has-cc', n >= 0 );
	};

	Player.prototype.load = function ( byUser ) {
		var self = this, c = this.c;
		this.spin( true );
		var go = function ( src, type ) {
			self.setSource( src, type ).then( function () {
				if ( byUser || c.autoplay ) {
					self.play();
				}
			} );
		};
		if ( c.streamed ) {
			this.fetchSource().then( function ( d ) {
				go( d.src, d.type );
			} ).catch( function ( msg ) {
				self.fail( msg );
			} );
		} else {
			go( c.src, c.type );
		}
	};

	Player.prototype.fetchSource = function () {
		var self = this;
		return post( G.ajax, { action: 'aluleth_video_source', video: this.c.id } ).then( function ( r ) {
			if ( ! r || ! r.success ) {
				throw ( r && r.data && r.data.message ) || T.error;
			}
			self.extra = r.data;
			if ( 'function' === typeof window.alulethVideoSource ) {
				window.alulethVideoSource( self, r.data );
			}
			self.emit( 'source', { data: r.data } );
			return r.data;
		} );
	};

	Player.prototype.setSource = function ( src, type, startAt ) {
		var self = this, m = this.m;
		var hls = 'hls' === type || 'application/x-mpegurl' === String( type ).toLowerCase() || 'application/vnd.apple.mpegurl' === String( type ).toLowerCase() || /\.m3u8(\?|$)/i.test( src );
		if ( this.hls ) {
			this.hls.destroy();
			this.hls = null;
		}
		// hls.js where the browser has Media Source (qualities, keys and errors under our control), the
		// browser's own HLS otherwise (iPhone).
		var mse = !! ( window.MediaSource || window.ManagedMediaSource );
		var native = !! m.canPlayType( 'application/vnd.apple.mpegurl' );
		if ( hls && ( mse || ! native ) ) {
			return loadHls().then( function ( Hls ) {
				if ( ! Hls || ! Hls.isSupported() ) {
					if ( native ) {
						m.src = src;
						return;
					}
					throw new Error( 'hls' );
				}
				var h = new Hls( { startPosition: startAt > 0 ? startAt : -1, xhrSetup: function ( xhr, url ) {
					// The cookie of protected videos goes to this site only (streaming services answer *).
					xhr.withCredentials = 0 === String( url ).indexOf( location.origin + '/' );
				} } );
				self.hls = h;
				h.loadSource( src );
				h.attachMedia( m );
				self.emit( 'hls', { hls: h, Hls: Hls } );
				// A part of the stream arrived: the links work (again).
				h.on( Hls.Events.FRAG_LOADED, function () {
					self.renewOk = true;
				} );
				h.on( Hls.Events.ERROR, function ( ev, d ) {
					if ( h !== self.hls || ! d ) {
						return;
					}
					var code = d.response && d.response.code ? d.response.code : 0;
					// A link that ran out (410 on this site, 401/403 at a signed streaming service) or a
					// request refused (404: no longer given to this viewer): ask for fresh links once, at
					// the first refused part, and go on at the same place.
					var auth = d.type === Hls.ErrorTypes.NETWORK_ERROR && ( 401 === code || 403 === code || 404 === code || 410 === code );
					if ( auth || ( d.fatal && d.type === Hls.ErrorTypes.NETWORK_ERROR ) ) {
						if ( ! self.renew() ) {
							self.stopStream();
							self.fail( 410 === code ? T.expired : T.error );
						}
					} else if ( d.fatal ) {
						self.fail( T.error );
					}
				} );
			} ).catch( function () {
				self.fail( T.error );
			} );
		}
		m.src = src;
		return Promise.resolve();
	};

	/*
	 * Fresh links for a streamed video whose links stopped working (they last "Link lifetime"
	 * minutes): the video is asked again through the same endpoint as the first time, which checks
	 * again that the viewer may watch it, then plays on from the same second. Bounded: one renewal
	 * at a time, and another only after the new links delivered a part of the video (or after the
	 * video moved on); a refusal (access removed, video unpublished) is shown and never retried.
	 * Returns false when no renewal is allowed now (the caller shows the error).
	 */
	Player.prototype.renew = function () {
		var self = this, m = this.m;
		if ( ! this.c.streamed || this.disposed || ! m ) {
			return false;
		}
		if ( this.renewing ) {
			return true;
		}
		if ( false === this.renewOk ) {
			return false;
		}
		var at = m.currentTime || this.resumeAt || 0;
		var rate = m.playbackRate || 1;
		var playing = ! m.paused || this.fig.classList.contains( 'is-playing' );
		this.renewing = true;
		this.renewOk = false;
		this.renewAt = at;
		this.renews = ( this.renews || 0 ) + 1;
		this.spin( true );
		if ( this.hls ) {
			this.hls.stopLoad(); // the old links are not tried again meanwhile
		}
		this.fetchSource().then( function ( d ) {
			if ( self.disposed ) {
				return;
			}
			self.resumeAt = at;
			// A new source resets the speed: the viewer's speed is kept.
			m.defaultPlaybackRate = rate;
			return self.setSource( d.src, d.type, at ).then( function () {
				self.renewing = false;
				m.playbackRate = rate;
				self.emit( 'renewed', { at: at, count: self.renews } );
				if ( playing ) {
					self.play();
				}
			} );
		} ).catch( function ( msg ) {
			self.renewing = false;
			self.resumeAt = 0;
			self.stopStream();
			self.fail( 'string' === typeof msg ? msg : T.expired );
		} );
		return true;
	};

	// The site refused: nothing more is asked for this source and what is buffered does not play on.
	Player.prototype.stopStream = function () {
		if ( this.hls ) {
			this.hls.stopLoad();
		}
		if ( this.m ) {
			this.m.pause();
		}
	};

	Player.prototype.play = function () {
		var self = this, p = this.m.play();
		if ( p && p.catch ) {
			p.catch( function () {
				self.spin( false );
				self.fig.classList.add( 'is-paused' );
			} );
		}
	};
	Player.prototype.toggle = function () {
		if ( ! this.m ) {
			return this.start( true );
		}
		if ( this.m.paused ) {
			this.play();
		} else {
			this.m.pause();
		}
	};
	Player.prototype.seekBy = function ( s ) {
		if ( this.m && this.m.duration ) {
			this.m.currentTime = Math.min( this.m.duration, Math.max( 0, this.m.currentTime + s ) );
			this.wake && this.wake();
		}
	};
	Player.prototype.full = function () {
		var f = this.fig;
		if ( document.fullscreenElement ) {
			document.exitFullscreen();
		} else if ( f.requestFullscreen ) {
			f.requestFullscreen().catch( function () {} );
		} else if ( this.m && this.m.webkitEnterFullscreen ) {
			this.m.webkitEnterFullscreen();
		}
	};
	Player.prototype.spin = function ( on ) {
		if ( this.spinner ) {
			this.fig.classList.toggle( 'is-loading', !! on );
		}
	};
	Player.prototype.fail = function ( msg ) {
		this.spin( false );
		if ( this.msg ) {
			this.msg.textContent = 'string' === typeof msg ? msg : T.error;
			this.msg.hidden = false;
		}
		this.fig.classList.add( 'is-error' );
	};

	Player.prototype.on = function ( ev ) {
		var m = this.m, self = this;
		if ( 'play' === ev ) {
			this.fig.classList.add( 'is-playing' );
			this.fig.classList.remove( 'is-paused', 'is-error' );
			this.label( this.bPlay, T.pause );
			this.last = m.currentTime;
			this.wake();
			clearInterval( this.timer );
			this.timer = setInterval( function () {
				self.flush( false );
			}, 15000 );
		} else if ( 'pause' === ev || 'ended' === ev ) {
			this.fig.classList.remove( 'is-playing' );
			this.fig.classList.add( 'is-paused' );
			this.label( this.bPlay, T.play );
			clearInterval( this.timer );
			if ( 'ended' === ev ) {
				this.flush( false, true );
				this.emit( 'ended' );
			} else {
				this.flush( false );
			}
		} else if ( 'timeupdate' === ev ) {
			if ( this.resumeAt ) {
				return; // the new source is not at its place yet: the time shown stays where it was
			}
			var t = m.currentTime, d = m.duration || 0;
			if ( false === this.renewOk && ! this.renewing && t > ( this.renewAt || 0 ) + 2 ) {
				this.renewOk = true;
			}
			if ( ! m.paused && 'number' === typeof this.last ) {
				var step = t - this.last;
				if ( step > 0 && step < 3 ) {
					this.pending += step / ( m.playbackRate || 1 );
				}
			}
			this.last = t;
			this.tNow.textContent = time( t );
			this.fill.style.width = d ? ( 100 * t / d ) + '%' : '0';
			this.prog.setAttribute( 'aria-valuenow', Math.floor( t ) );
			this.prog.setAttribute( 'aria-valuetext', time( t ) + ' / ' + time( d ) );
		} else if ( 'progress' === ev ) {
			if ( m.buffered.length && m.duration ) {
				this.buf.style.width = ( 100 * m.buffered.end( m.buffered.length - 1 ) / m.duration ) + '%';
			}
		} else if ( 'loadedmetadata' === ev ) {
			this.tAll.textContent = time( m.duration );
			this.prog.setAttribute( 'aria-valuemax', Math.floor( m.duration || 0 ) );
			if ( this.resumeAt ) {
				m.currentTime = this.resumeAt;
				this.resumeAt = 0;
				if ( m.defaultPlaybackRate && m.playbackRate !== m.defaultPlaybackRate ) {
					m.playbackRate = m.defaultPlaybackRate;
				}
			} else if ( this.c.start && ! this.didStart ) {
				m.currentTime = this.c.start;
			}
			this.didStart = true;
			this.marks();
		} else if ( 'volumechange' === ev ) {
			this.vol.value = m.muted ? 0 : m.volume;
			this.label( this.bMute, m.muted ? T.unmute : T.mute );
			this.fig.classList.toggle( 'is-muted', m.muted || 0 === m.volume );
		} else if ( 'waiting' === ev ) {
			this.spin( true );
		} else if ( 'playing' === ev || 'canplay' === ev ) {
			this.spin( false );
			this.msg.hidden = true;
		} else if ( 'error' === ev ) {
			// The file or the browser's own HLS (iPhone): a protected link that expired is renewed
			// the same way, and goes on where it stopped. With hls.js, its own errors decide.
			if ( this.hls ) {
				return;
			}
			if ( m.error && 4 === m.error.code && ! this.didStart ) {
				this.fail( T.error ); // The source itself cannot be played.
				return;
			}
			if ( ! this.renew() ) {
				this.fail( this.c.streamed ? T.expired : T.error );
			}
		}
	};
	Player.prototype.label = function ( b, text ) {
		if ( b ) {
			b.setAttribute( 'aria-label', text );
			b.title = text;
		}
	};

	Player.prototype.key = function ( e ) {
		var m = this.m;
		if ( ! m || e.altKey || e.ctrlKey || e.metaKey || /^(INPUT|TEXTAREA|SELECT)$/.test( e.target.tagName ) ) {
			return;
		}
		if ( e.target.closest && e.target.closest( '.alvid__menu' ) ) {
			return;
		}
		var k = e.key, done = true;
		if ( ' ' === k || 'k' === k ) {
			if ( 'BUTTON' === e.target.tagName && ' ' === k ) {
				return;
			}
			this.toggle();
		} else if ( 'ArrowLeft' === k || 'j' === k ) {
			this.seekBy( 'j' === k ? -10 : -5 );
		} else if ( 'ArrowRight' === k || 'l' === k ) {
			this.seekBy( 'l' === k ? 10 : 5 );
		} else if ( 'ArrowUp' === k || 'ArrowDown' === k ) {
			m.muted = false;
			m.volume = Math.min( 1, Math.max( 0, m.volume + ( 'ArrowUp' === k ? 0.1 : -0.1 ) ) );
		} else if ( 'm' === k ) {
			m.muted = ! m.muted;
		} else if ( 'f' === k ) {
			this.full();
		} else if ( 'c' === k && m.textTracks.length ) {
			this.setTrack( this.track() < 0 ? 0 : -1 );
		} else if ( '>' === k || '<' === k ) {
			var s = this.c.speeds || [ 1 ], i = s.indexOf( m.playbackRate );
			i = Math.min( s.length - 1, Math.max( 0, ( i < 0 ? s.indexOf( 1 ) : i ) + ( '>' === k ? 1 : -1 ) ) );
			m.playbackRate = s[ i ];
		} else if ( /^[0-9]$/.test( k ) && m.duration ) {
			m.currentTime = m.duration * parseInt( k, 10 ) / 10;
		} else {
			done = false;
		}
		if ( done ) {
			e.preventDefault();
			this.wake && this.wake();
		}
	};

	Player.prototype.stickyWatch = function () {
		var self = this, fig = this.fig;
		var ph = el( 'div', 'alvid__placeholder' );
		var close = btn( 'alvid__unstick', T.close );
		close.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			self.noSticky = true;
			self.unstick();
		} );
		this.unstick = function () {
			if ( fig.classList.contains( 'is-sticky' ) ) {
				fig.classList.remove( 'is-sticky' );
				if ( ph.parentNode ) {
					ph.parentNode.removeChild( ph );
				}
			}
		};
		var io = new IntersectionObserver( function ( en ) {
			var out = ! en[ 0 ].isIntersecting;
			var target = fig.classList.contains( 'is-sticky' ) ? ph : fig;
			if ( en[ 0 ].target !== target ) {
				return;
			}
			if ( out && ! self.noSticky && self.m && ! self.m.paused && ! document.fullscreenElement ) {
				ph.style.height = fig.offsetHeight + 'px';
				fig.parentNode.insertBefore( ph, fig );
				fig.classList.add( 'is-sticky' );
				io.unobserve( fig );
				io.observe( ph );
			} else if ( ! out && fig.classList.contains( 'is-sticky' ) ) {
				io.unobserve( ph );
				self.unstick();
				io.observe( fig );
			}
		}, { threshold: 0 } );
		io.observe( fig );
		fig.querySelector( '.alvid__stage' ).appendChild( close );
	};

	// Beats go to the site for the statistics, and for what Pro keeps for signed-in viewers (where
	// they stopped, lessons finished) even when the statistics are off.
	Player.prototype.tracked = function () {
		return !! ( this.c.beats || this.c.stats );
	};
	Player.prototype.flush = function ( leaving, ended ) {
		var at = this.m ? [ this.m.currentTime, this.m.duration || 0 ] : ( this.remote ? [ this.remote.t, this.remote.d ] : null );
		if ( ! this.tracked() || ! at || this.disposed ) {
			return;
		}
		var w = this.pending;
		if ( w < 1 && ! leaving && ! ended && this.sentOnce ) {
			return;
		}
		this.pending = 0;
		this.beat( w, at[ 0 ], at[ 1 ], leaving, ended );
	};
	Player.prototype.beat = function ( w, p, d, beacon, ended ) {
		if ( ! this.tracked() || ! G.beat ) {
			return;
		}
		this.sentOnce = true;
		var data = { v: this.c.id, b: browserId(), s: this.session, w: Math.round( w ), p: Math.round( p ), d: Math.round( d ), pg: this.c.page || 0, t: this.c.bt || '' };
		if ( ended ) {
			data.e = 1;
		}
		var body = JSON.stringify( data );
		if ( beacon && navigator.sendBeacon ) {
			navigator.sendBeacon( G.beat, new Blob( [ body ], { type: 'application/json' } ) );
			return;
		}
		fetch( G.beat, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true } ).catch( function () {} );
	};

	// The player is taken off the page (a playlist shows the next video): its timers stop and the
	// last seconds are counted. Pro adds its own clean-up (devices, watermark).
	Player.prototype.dispose = function () {
		if ( this.disposed ) {
			return;
		}
		this.disposed = true;
		clearInterval( this.timer );
		if ( this.m ) {
			this.flush( true );
			this.m.pause();
		} else if ( this.remote ) {
			this.flush( true );
		}
		if ( this.onRemote ) {
			window.removeEventListener( 'message', this.onRemote );
			this.onRemote = null;
		}
		if ( this.hls ) {
			this.hls.destroy();
			this.hls = null;
		}
		this.frame = null;
		this.emit( 'dispose' );
	};

	function init( root ) {
		( root || document ).querySelectorAll( 'figure.alvid[data-alvid]:not([data-alvid-ready])' ).forEach( function ( f ) {
			f.setAttribute( 'data-alvid-ready', '1' );
			f.alvid = new Player( f );
		} );
	}
	window.alulethVideoInit = init;
	window.AlulethVideoPlayer = Player;
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
}() );
