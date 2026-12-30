/* Herbax Shipping: order box, orders list, booking many, settings page. Text always goes in as text, never as HTML. */
( function () {
	'use strict';
	var D = window.hxshipData, W = D.words;

	function el( tag, props, kids ) {
		var n = document.createElement( tag );
		Object.keys( props || {} ).forEach( function ( k ) { n[ k ] = props[ k ]; } );
		( kids || [] ).forEach( function ( k ) { if ( k ) { n.append( k ); } } );
		return n;
	}
	function out( pair, cls ) {
		return pair && /^https:\/\//.test( pair[ 1 ] ) ? el( 'a', { href: pair[ 1 ], textContent: pair[ 0 ], target: '_blank', rel: 'noopener noreferrer', className: cls || '' } ) : ( pair ? el( 'span', { textContent: pair[ 0 ] } ) : null );
	}
	function pill( v ) { return v.pill ? el( 'span', { className: 'hxship-pill is-' + v.tone, textContent: v.pill } ) : null; }
	function labelUrl( ids ) { return D.label.replace( 'IDS', ids.join( ',' ) ); }
	function ask( action, more ) {
		var body = new URLSearchParams( Object.assign( { action: 'hxship_' + action, nonce: D.nonce }, more ) );
		return fetch( D.url, { method: 'POST', credentials: 'same-origin', keepalive: true, body: body } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
			return { ok: !! r.success, data: r.data && typeof r.data === 'object' ? r.data : { text: W.failed } };
		} ).catch( function () { return { ok: false, data: { text: W.failed } }; } );
	}

	/* One order. */
	document.querySelectorAll( '.hxship-box' ).forEach( function ( box ) {
		var id = box.dataset.order;
		function say( text, bad ) { return text ? el( 'p', { className: bad ? 'hxship-bad' : 'hxship-ok', textContent: text } ) : null; }
		function wait() { box.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = true; } ); box.append( el( 'p', { textContent: W.wait } ) ); }
		function load( text, bad ) {
			ask( 'order', { order: id } ).then( function ( r ) { if ( r.ok ) { draw( r.data.view, text, bad ); } else { box.replaceChildren( say( r.data.text, true ) ); } } );
		}
		function after( r ) { if ( r.data.view ) { draw( r.data.view, r.data.text, ! r.ok ); } else { box.replaceChildren( say( r.data.text, ! r.ok ) ); } }
		function button( what ) {
			if ( what === 'label' ) { return el( 'a', { className: 'button button-primary', href: labelUrl( [ id ] ), textContent: W.label } ); }
			return el( 'button', { type: 'button', className: what === 'cancel' ? 'button hxship-danger' : 'button', textContent: W[ what ], onclick: function () {
				if ( what === 'cancel' && ! window.confirm( W.sure ) ) { return; }
				wait();
				if ( what === 'prices' ) { prices(); return; }
				ask( what, { order: id } ).then( function ( r ) {
					if ( what === 'look' && r.ok ) { box.replaceChildren( say( r.data.text ) ); window.setTimeout( load, 60000 ); return; }
					after( r );
				} );
			} } );
		}
		function draw( v, text, bad ) {
			box.replaceChildren();
			box.append( el( 'div', { className: 'hxship-head' }, [ pill( v ), out( v.link ) ] ) );
			if ( text ) { box.append( say( text, bad ) ); }
			v.lines.forEach( function ( l ) { box.append( el( 'p', { textContent: l } ) ); } );
			box.append( el( 'div', { className: 'hxship-acts' }, v.do.map( button ).concat( out( v.open ) ) ) );
		}
		function prices() {
			ask( 'prices', { order: id } ).then( function ( r ) {
				if ( ! r.ok ) { load( r.data.text, true ); return; }
				box.replaceChildren();
				r.data.options.forEach( function ( o ) {
					box.append( el( 'div', { className: 'hxship-opt' }, [
						el( 'span', {}, [ el( 'strong', { textContent: o.name } ), el( 'small', { textContent: o.note } ) ] ),
						o.price === null ? null : el( 'button', { type: 'button', className: 'button button-primary', textContent: o.button, disabled: o.price > r.data.balance, onclick: function () {
							wait();
							ask( 'book', { order: id, courier: o.courier, price: o.price } ).then( after );
						} } )
					] ) );
				} );
				box.append( el( 'p', {}, [ r.data.text + ' ', out( r.data.money ) ] ) );
			} );
		}
		load();
	} );

	/* The orders list: one question for the whole page. */
	var cells = Array.prototype.slice.call( document.querySelectorAll( '.hxship-cell' ) );
	if ( cells.length ) {
		ask( 'cells', { orders: cells.map( function ( c ) { return c.dataset.order; } ).join( ',' ) } ).then( function ( r ) {
			cells.forEach( function ( c ) {
				var v = r.ok && r.data.cells[ c.dataset.order ];
				c.replaceChildren();
				if ( v && v.pill ) { c.append( pill( v ) ); if ( v.link ) { c.append( out( v.link ) ); } } else { c.textContent = '-'; }
			} );
		} );
	}
	var notice = document.querySelector( '[data-hxship-problem]' );
	if ( notice ) {
		notice.addEventListener( 'click', function ( e ) { if ( e.target.classList.contains( 'notice-dismiss' ) ) { ask( 'hide', { problem: notice.dataset.hxshipProblem } ); } } );
	}

	/* Booking many: prices first, three at a time; then one booking after the other. */
	var many = document.getElementById( 'hxship-many' );
	if ( many ) {
		var go = document.getElementById( 'hxship-go' ), rows = Array.prototype.slice.call( many.querySelectorAll( 'tr[data-order]' ) ), queue = rows.slice(), busy = false;
		var balance = many.dataset.balance === '' ? null : Number( many.dataset.balance );
		var chosen = function () { return rows.filter( function ( t ) { return t.hxOpt; } ); };
		var sum = function () {
			var some = chosen(), total = some.reduce( function ( a, t ) { return a + t.hxOpt.price; }, 0 ), short = balance !== null && total > balance;
			document.getElementById( 'hxship-total' ).textContent = W.total.replace( '%1$s', some.length ).replace( '%2$s', total.toFixed( 2 ) );
			document.getElementById( 'hxship-short' ).hidden = ! short;
			go.disabled = busy || queue.length > 0 || rows.some( function ( t ) { return t.hxWait; } ) || ! some.length || short;
		};
		var price = function () {
			var t = queue.shift(), pick;
			if ( ! t ) { sum(); return; }
			t.hxWait = true; pick = t.querySelector( '.hxship-pick' );
			ask( 'prices', { order: t.dataset.order } ).then( function ( r ) {
				var can = r.ok ? r.data.options.filter( function ( o ) { return o.price !== null; } ).sort( function ( a, b ) { return a.price - b.price; } ) : [], menu;
				t.hxWait = false; pick.replaceChildren();
				if ( ! can.length ) { pick.textContent = W.none; t.querySelector( '.hxship-out' ).textContent = r.ok ? ( r.data.options[ 0 ] || {} ).note || '' : r.data.text; } else {
					menu = el( 'select', { ariaLabel: '#' + t.dataset.order }, can.map( function ( o, i ) { return el( 'option', { value: i, textContent: o.name + ', Rs ' + o.price.toFixed( 2 ) } ); } ).concat( el( 'option', { value: '', textContent: W.skip } ) ) );
					menu.onchange = function () { t.hxOpt = menu.value === '' ? null : can[ menu.value ]; sum(); };
					t.hxOpt = can[ 0 ]; pick.append( menu );
				}
				sum(); price();
			} );
		};
		sum(); price(); price(); price();
		var warn = function ( e ) { e.preventDefault(); e.returnValue = W.leave; };
		go.onclick = function () {
			var list = chosen(), all = list.length, done = [];
			busy = true; go.disabled = true; window.addEventListener( 'beforeunload', warn );
			many.querySelectorAll( 'select' ).forEach( function ( s ) { s.disabled = true; } );
			( function next() {
				var t = list.shift(), res;
				if ( ! t ) {
					window.removeEventListener( 'beforeunload', warn );
					go.hidden = true; document.getElementById( 'hxship-short' ).hidden = true;
					document.getElementById( 'hxship-total' ).textContent = W.done.replace( '%1$s', done.length ).replace( '%2$s', all );
					if ( done.length ) { var p = document.getElementById( 'hxship-print' ); p.href = labelUrl( done ); p.hidden = false; }
					return;
				}
				res = t.querySelector( '.hxship-out' ); res.className = 'hxship-out'; res.textContent = W.booking;
				ask( 'book', { order: t.dataset.order, courier: t.hxOpt.courier, price: t.hxOpt.price } ).then( function ( r ) {
					if ( r.ok ) { done.push( t.dataset.order ); res.replaceChildren( el( 'span', { className: 'hxship-pill is-good', textContent: W.booked } ), ' ', out( r.data.view && r.data.view.link ) || '' ); } else { res.className += ' hxship-bad'; res.textContent = r.data.text; }
					next();
				} );
			}() );
		};
	}

	/* Settings page. */
	var rates = document.querySelector( '.hxship input[name="rates"]' );
	if ( rates ) {
		var show = function () {
			var mode = document.querySelector( '.hxship input[name="mode"]:checked' ).value;
			document.querySelector( '.hxship-more' ).hidden = ! rates.checked;
			document.querySelectorAll( '.hxship [data-mode]' ).forEach( function ( n ) { n.hidden = n.dataset.mode !== mode; } );
		};
		document.querySelectorAll( '.hxship input[name="mode"], .hxship input[name="rates"]' ).forEach( function ( n ) { n.addEventListener( 'change', show ); } );
		show();
		var wrong = document.querySelector( '.hxship [aria-invalid]' );
		if ( wrong ) { wrong.focus(); }
	}
	var tryIt = document.getElementById( 'hxship-try' );
	if ( tryIt ) {
		tryIt.addEventListener( 'submit', function ( e ) {
			var say = document.getElementById( 'hxship-try-out' ), b = tryIt.querySelector( 'button' );
			e.preventDefault(); b.disabled = true; say.className = ''; say.textContent = W.wait;
			ask( 'try', { pincode: tryIt.elements.pincode.value, grams: tryIt.elements.grams.value } ).then( function ( r ) { b.disabled = false; say.className = r.ok ? 'hxship-ok' : 'hxship-bad'; say.textContent = r.data.text; } );
		} );
	}
	var status = document.getElementById( 'hxship-status' ), looks = 0;
	if ( status && status.dataset.tone === 'busy' ) {
		var timer = window.setInterval( function () {
			looks += 1;
			if ( looks > 20 ) { window.clearInterval( timer ); return; }
			// Reload only when nothing has been typed or switched meanwhile.
			ask( 'status' ).then( function ( r ) { if ( r.ok && r.data.tone !== 'busy' && ! status.dataset.touched ) { window.clearInterval( timer ); window.location.reload(); } } );
		}, 15000 );
		document.querySelector( '.hxship' ).addEventListener( 'input', function () { status.dataset.touched = '1'; } );
	}
}() );
