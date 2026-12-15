/* Weaxen Forms builder. Plain JavaScript, no build step. All text goes in through textContent. */
( function () {
	'use strict';

	var cfg = window.WXFO;
	var root = document.getElementById( 'wxfo-app' );

	if ( ! cfg || ! root ) {
		return;
	}

	var form = JSON.parse( JSON.stringify( cfg.form ) );
	var types = {};
	cfg.types.forEach( function ( t ) { types[ t.key ] = t; } );

	var sel = null;      // selected field id, or null for form settings.
	var tab = 'field';
	var dirty = false;
	var saving = false;
	var refs = {};

	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( null === v || false === v || undefined === v ) { return; }
			if ( 'class' === k ) { el.className = v; }
			else if ( 'text' === k ) { el.textContent = v; }
			else if ( 0 === k.indexOf( 'on' ) ) { el.addEventListener( k.slice( 2 ), v ); }
			else if ( true === v ) { el.setAttribute( k, '' ); }
			else { el.setAttribute( k, v ); }
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( null === c || undefined === c ) { return; }
			el.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c );
		} );
		return el;
	}

	function uid() { return 'f' + Math.random().toString( 36 ).slice( 2, 10 ); }

	function slug( s ) {
		s = String( s || '' ).normalize ? String( s || '' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ) : String( s || '' );
		return s.toLowerCase().replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 36 );
	}

	function uniqueName( base, ownId ) {
		var b = slug( base ) || 'field';
		var taken = {};
		form.fields.forEach( function ( f ) { if ( f.id !== ownId && f.name ) { taken[ f.name ] = 1; } } );
		var n = b;
		var i = 2;
		while ( taken[ n ] || 0 === n.indexOf( 'wxfo' ) ) { n = b + '_' + i; i++; }
		return n;
	}

	/* A field was renamed: conditions, formulas and the auto-reply that pointed at the old name follow it. */
	function renameField( f, raw ) {
		var old = f.name;
		var nu = uniqueName( raw || f.label || f.type, f.id );
		if ( nu === old ) { return nu; }
		f.name = nu;
		form.fields.forEach( function ( o ) {
			if ( o.logic && o.logic.rules ) { o.logic.rules.forEach( function ( r ) { if ( r.field === old ) { r.field = nu; } } ); }
			if ( o.formula ) { o.formula = o.formula.split( '{' + old + '}' ).join( '{' + nu + '}' ); }
		} );
		if ( form.settings.reply_field === old ) { form.settings.reply_field = nu; }
		return nu;
	}

	/* Answerable fields above a field: all a condition or formula may look at. */
	function above( id ) {
		var out = [];
		for ( var i = 0; i < form.fields.length; i++ ) {
			var f = form.fields[ i ];
			if ( f.id === id ) { break; }
			if ( f.name && types[ f.type ] && types[ f.type ].input ) { out.push( f ); }
		}
		return out;
	}
	function find( id ) { for ( var i = 0; i < form.fields.length; i++ ) { if ( form.fields[ i ].id === id ) { return i; } } return -1; }
	function mark() { dirty = true; if ( refs.state ) { refs.state.textContent = 'Unsaved changes'; refs.state.className = 'wxfo-state is-dirty'; } }

	function defaultParts() {
		return {
			first: { show: 1, required: 1, label: 'First name', placeholder: '' },
			middle: { show: 0, required: 0, label: 'Middle name', placeholder: '' },
			last: { show: 1, required: 1, label: 'Last name', placeholder: '' }
		};
	}

	function make( type ) {
		var t = types[ type ];
		var f = { id: uid(), type: type, label: t.label, width: 100 };
		if ( t.input ) { f.required = 0; }
		if ( t.options ) { f.options = [ { label: 'Option 1', value: 'Option 1' }, { label: 'Option 2', value: 'Option 2' } ]; }
		if ( 'heading' === type ) { f.label = 'Heading'; }
		if ( 'paragraph' === type ) { f.label = ''; f.text = 'Some explanatory text.'; }
		if ( 'divider' === type ) { f.label = ''; }
		if ( 'consent' === type ) { f.label = 'I agree to the terms.'; }
		if ( 'hidden' === type ) { f.label = 'Hidden value'; f.value = ''; }
		if ( 'step' === type ) { f.label = 'Step ' + ( form.fields.filter( function ( x ) { return 'step' === x.type; } ).length + 2 ); }
		if ( 'file' === type ) { f.label = 'Upload a file'; f.types = cfg.defaultTypes; f.max_mb = Math.min( 5, cfg.maxMb ); }
		if ( 'calc' === type ) { f.label = 'Total'; f.formula = ''; f.decimals = 2; f.prefix = ''; f.suffix = ''; }
		if ( 'name' === type ) { f.label = 'Name'; f.parts = defaultParts(); f.required = 1; }
		if ( 'tel' === type ) { f.label = 'Phone'; f.country = ''; }
		if ( 'date' === type ) { f.label = 'Date'; f.format = 'd/m/Y'; f.no_past = 0; f.min = ''; f.max = ''; }
		if ( t.input ) { f.name = uniqueName( f.label || type, f.id ); }
		return f;
	}

	function add( type, at ) {
		var f = make( type );
		var i = ( undefined === at ) ? ( sel && find( sel ) > -1 ? find( sel ) + 1 : form.fields.length ) : at;
		form.fields.splice( i, 0, f );
		sel = f.id; tab = 'field';
		mark(); paint();
	}

	/* ---------- canvas ---------- */

	function preview( f ) {
		var t = types[ f.type ];
		var box = h( 'div', { class: 'wxfo-pv' } );
		if ( 'heading' === f.type ) { box.appendChild( h( 'div', { class: 'wxfo-pv-h', text: f.label || 'Heading' } ) ); return box; }
		if ( 'paragraph' === f.type ) { box.appendChild( h( 'div', { class: 'wxfo-pv-p', text: f.text || '' } ) ); return box; }
		if ( 'divider' === f.type ) { box.appendChild( h( 'hr' ) ); return box; }
		if ( 'step' === f.type ) { box.appendChild( h( 'div', { class: 'wxfo-pv-step', text: 'Step break: ' + ( f.label || '' ) } ) ); return box; }
		if ( 'hidden' === f.type ) { box.appendChild( h( 'div', { class: 'wxfo-pv-hidden', text: 'Hidden: ' + ( f.name || '…' ) + ' = ' + ( f.value || '(empty)' ) } ) ); return box; }
		if ( 'consent' === f.type ) {
			box.appendChild( h( 'div', { class: 'wxfo-pv-check' }, [ h( 'span', { class: 'wxfo-pv-box' } ), h( 'span', { text: ( f.label || '' ) + ( f.required ? ' *' : '' ) } ) ] ) );
			return box;
		}
		box.appendChild( h( 'div', { class: 'wxfo-pv-l', text: ( f.label || t.label ) + ( f.required ? ' *' : '' ) + ( f.logic && f.logic.rules && f.logic.rules.length ? '  ⎇ conditional' : '' ) } ) );
		if ( 'name' === f.type ) {
			var pr = h( 'div', { class: 'wxfo-pv-row' } );
			var ps = f.parts || defaultParts();
			[ 'first', 'middle', 'last' ].forEach( function ( k ) {
				if ( ps[ k ] && parseInt( ps[ k ].show, 10 ) ) {
					pr.appendChild( h( 'div', { class: 'wxfo-pv-part' }, [ h( 'div', { class: 'wxfo-pv-sl', text: ps[ k ].label + ( parseInt( ps[ k ].required, 10 ) ? ' *' : '' ) } ), h( 'div', { class: 'wxfo-pv-i', text: ps[ k ].placeholder || '' } ) ] ) );
				}
			} );
			box.appendChild( pr );
		} else if ( 'tel' === f.type ) {
			box.appendChild( h( 'div', { class: 'wxfo-pv-i', text: '▾  +  ' + ( f.placeholder || 'Phone number' ) } ) );
		} else if ( 'date' === f.type ) {
			box.appendChild( h( 'div', { class: 'wxfo-pv-i', text: ( f.placeholder || 'Choose a date' ) + '   📅' } ) );
		} else if ( 'file' === f.type ) {
			box.appendChild( h( 'div', { class: 'wxfo-pv-i', text: 'Choose a file (' + ( f.types || '' ) + ', up to ' + ( f.max_mb || 5 ) + ' MB)' } ) );
		} else if ( 'calc' === f.type ) {
			box.appendChild( h( 'div', { class: 'wxfo-pv-i', text: ( f.prefix || '' ) + ( 0 ).toFixed( parseInt( f.decimals, 10 ) || 0 ) + ( f.suffix || '' ) } ) );
		} else if ( 'radio' === f.type || 'checkbox' === f.type ) {
			( f.options || [] ).slice( 0, 4 ).forEach( function ( o ) {
				box.appendChild( h( 'div', { class: 'wxfo-pv-check' }, [ h( 'span', { class: 'wxfo-pv-box' + ( 'radio' === f.type ? ' is-round' : '' ) } ), h( 'span', { text: o.label } ) ] ) );
			} );
		} else {
			box.appendChild( h( 'div', { class: 'wxfo-pv-i' + ( 'textarea' === f.type ? ' is-tall' : '' ), text: f.placeholder || ( 'select' === f.type ? 'Choose…' : '' ) } ) );
		}
		if ( f.help ) { box.appendChild( h( 'div', { class: 'wxfo-pv-help', text: f.help } ) ); }
		return box;
	}

	function drop( e, i ) {
		e.preventDefault();
		var d = e.dataTransfer.getData( 'text/plain' ) || '';
		var at = i;
		if ( null !== i && e.currentTarget && e.currentTarget.getBoundingClientRect ) {
			var r = e.currentTarget.getBoundingClientRect();
			if ( e.clientY > r.top + r.height / 2 ) { at = i + 1; }
		}
		if ( null === at ) { at = form.fields.length; }
		clearMarks();
		if ( 0 === d.indexOf( 'new:' ) && types[ d.slice( 4 ) ] ) {
			add( d.slice( 4 ), at );
		} else if ( 0 === d.indexOf( 'move:' ) ) {
			var from = find( d.slice( 5 ) );
			if ( from < 0 ) { return; }
			var item = form.fields.splice( from, 1 )[ 0 ];
			if ( from < at ) { at--; }
			form.fields.splice( at, 0, item );
			mark(); paint();
		}
	}

	function clearMarks() {
		Array.prototype.forEach.call( root.querySelectorAll( '.is-over-top,.is-over-bottom,.is-over' ), function ( n ) {
			n.classList.remove( 'is-over-top', 'is-over-bottom', 'is-over' );
		} );
	}

	function paintCanvas() {
		var c = refs.canvas;
		c.textContent = '';
		var s = form.settings.style || {};
		c.style.setProperty( '--wxfo-primary', s.primary || '#2563eb' );
		if ( s.radius ) { c.style.setProperty( '--wxfo-radius', s.radius + 'px' ); }
		if ( s.gap ) { c.style.setProperty( '--wxfo-gap', s.gap + 'px' ); }

		if ( ! form.fields.length ) {
			c.appendChild( h( 'div', { class: 'wxfo-hint', text: 'Drag a field here, or click one on the left.' } ) );
		}

		form.fields.forEach( function ( f, i ) {
			var row = h( 'div', {
				class: 'wxfo-item w' + f.width + ( f.id === sel ? ' is-selected' : '' ),
				draggable: 'true',
				'data-id': f.id,
				onclick: function () { sel = f.id; tab = 'field'; paint(); },
				ondragstart: function ( e ) { e.dataTransfer.setData( 'text/plain', 'move:' + f.id ); e.dataTransfer.effectAllowed = 'move'; },
				ondragover: function ( e ) {
					e.preventDefault();
					var r = e.currentTarget.getBoundingClientRect();
					clearMarks();
					e.currentTarget.classList.add( e.clientY > r.top + r.height / 2 ? 'is-over-bottom' : 'is-over-top' );
				},
				ondragleave: function ( e ) { e.currentTarget.classList.remove( 'is-over-top', 'is-over-bottom' ); },
				ondrop: function ( e ) { e.stopPropagation(); drop( e, i ); }
			}, [ preview( f ) ] );

			var tools = h( 'div', { class: 'wxfo-tools' }, [
				tool( '↑', 'Move up', function () { move( i, -1 ); } ),
				tool( '↓', 'Move down', function () { move( i, 1 ); } ),
				tool( '⧉', 'Duplicate', function () { dup( i ); } ),
				tool( '✕', 'Delete', function () { del( i ); } )
			] );
			row.appendChild( tools );
			c.appendChild( row );
		} );

		var btn = h( 'div', { class: 'wxfo-submit-pv a-' + ( form.settings.button_align || 'left' ) }, [ h( 'span', { text: form.settings.button_text || 'Send' } ) ] );
		c.appendChild( btn );
	}

	function tool( glyph, title, fn ) {
		return h( 'button', { type: 'button', class: 'wxfo-tool', title: title, 'aria-label': title, text: glyph, onclick: function ( e ) { e.stopPropagation(); fn(); } } );
	}

	function move( i, d ) {
		var j = i + d;
		if ( j < 0 || j >= form.fields.length ) { return; }
		var t = form.fields[ i ]; form.fields[ i ] = form.fields[ j ]; form.fields[ j ] = t;
		mark(); paint();
	}

	function dup( i ) {
		var c = JSON.parse( JSON.stringify( form.fields[ i ] ) );
		c.id = uid();
		if ( c.name ) { c.name = uniqueName( c.name + '_copy', c.id ); }
		form.fields.splice( i + 1, 0, c );
		sel = c.id; mark(); paint();
	}

	function del( i ) {
		if ( ! window.confirm( 'Remove this field? Entries already saved keep their answers.' ) ) { return; }
		var wasSel = form.fields[ i ].id === sel;
		form.fields.splice( i, 1 );
		if ( wasSel ) { sel = null; tab = 'form'; }
		mark(); paint();
	}

	/* ---------- inspector ---------- */

	function row( label, control, hint ) {
		return h( 'label', { class: 'wxfo-row' }, [ h( 'span', { class: 'wxfo-row-l', text: label } ), control, hint ? h( 'span', { class: 'wxfo-row-h', text: hint } ) : null ] );
	}

	function text( obj, key, o ) {
		o = o || {};
		var el = h( o.area ? 'textarea' : 'input', { type: o.area ? null : ( o.type || 'text' ), rows: o.area ? ( o.rows || 3 ) : null, maxlength: o.max || null } );
		el.value = undefined === obj[ key ] || null === obj[ key ] ? '' : obj[ key ];
		el.addEventListener( 'input', function () { obj[ key ] = el.value; mark(); if ( ! o.quiet ) { paintCanvas(); } } );
		return el;
	}

	function check( obj, key, label, after ) {
		var el = h( 'input', { type: 'checkbox' } );
		el.checked = !! parseInt( obj[ key ] || 0, 10 );
		el.addEventListener( 'change', function () { obj[ key ] = el.checked ? 1 : 0; mark(); paintCanvas(); if ( after ) { after(); } } );
		return h( 'label', { class: 'wxfo-check' }, [ el, h( 'span', { text: label } ) ] );
	}

	function select( obj, key, opts, after ) {
		var el = h( 'select' );
		opts.forEach( function ( o ) { el.appendChild( h( 'option', { value: o[ 0 ], text: o[ 1 ] } ) ); } );
		el.value = obj[ key ] || opts[ 0 ][ 0 ];
		el.addEventListener( 'change', function () { obj[ key ] = el.value; mark(); paintCanvas(); if ( after ) { after(); } } );
		return el;
	}

	function optionsEditor( f ) {
		var el = h( 'textarea', { rows: 6 } );
		el.value = ( f.options || [] ).map( function ( o ) { return o.value === o.label ? o.label : o.label + ' | ' + o.value; } ).join( '\n' );
		el.addEventListener( 'input', function () {
			f.options = el.value.split( '\n' ).map( function ( line ) {
				var p = line.split( '|' );
				var l = ( p[ 0 ] || '' ).trim();
				var v = p.length > 1 ? p.slice( 1 ).join( '|' ).trim() : l;
				return l ? { label: l, value: v || l } : null;
			} ).filter( Boolean );
			mark(); paintCanvas();
		} );
		return el;
	}

	function nameRow( f ) {
		var el = h( 'input', { type: 'text', maxlength: '40' } );
		el.value = f.name || '';
		el.addEventListener( 'change', function () {
			var nu = renameField( f, el.value );
			el.value = nu;
			mark(); paintCanvas();
		} );
		return row( 'Field name', el, 'Used in emails, exports and conditions. Letters, numbers and underscores. If you rename it, conditions and formulas that use it follow.' );
	}

	function inspectField( box, f ) {
		var t = types[ f.type ];
		if ( 'divider' !== f.type && 'paragraph' !== f.type ) {
			var lab = { consent: 'Consent text', heading: 'Heading text', step: 'Step title' }[ f.type ] || 'Label';
			box.appendChild( row( lab, text( f, 'label', { max: 300 } ) ) );
		}
		if ( 'step' === f.type ) {
			box.appendChild( h( 'p', { class: 'wxfo-note', text: 'Everything below this break goes on the next step. Visitors see Back and Next buttons and a progress bar. Fields above the first break make step 1.' } ) );
			return;
		}
		if ( 'paragraph' === f.type ) { box.appendChild( row( 'Text', text( f, 'text', { area: true, rows: 5, max: 2000 } ) ) ); }
		if ( t.input ) {
			box.appendChild( nameRow( f ) );
			if ( 'hidden' !== f.type && 'calc' !== f.type && 'name' !== f.type ) { box.appendChild( check( f, 'required', 'Required' ) ); }
		}
		if ( 'hidden' === f.type ) { box.appendChild( row( 'Value', text( f, 'value', { max: 300 } ) ) ); }
		if ( [ 'text', 'email', 'tel', 'number', 'textarea', 'date', 'select' ].indexOf( f.type ) > -1 && 'name' !== f.type ) {
			box.appendChild( row( 'select' === f.type ? 'First option text' : 'Placeholder', text( f, 'placeholder', { max: 200 } ) ) );
		}
		if ( 'name' === f.type ) { partsEditor( box, f ); }
		if ( 'tel' === f.type ) {
			var names = null;
			try { names = new Intl.DisplayNames( [ 'en' ], { type: 'region' } ); } catch ( e ) { names = null; }
			var opts = cfg.countries.map( function ( c ) { var n = names ? names.of( c.toUpperCase() ) : c.toUpperCase(); return [ c, n && n !== c.toUpperCase() ? n : c.toUpperCase() ]; } );
			opts.sort( function ( a, b ) { return a[ 1 ] < b[ 1 ] ? -1 : 1; } );
			opts.unshift( [ '', 'Follow the site language (' + cfg.siteCountry.toUpperCase() + ')' ] );
			box.appendChild( row( 'Starting country', select( f, 'country', opts ), 'Visitors can pick any country from the flag list. The number is saved in international form, for example +2348031234567.' ) );
		}
		if ( 'date' === f.type ) {
			var fm = Object.keys( cfg.dateFormats ).map( function ( k ) { return [ k, cfg.dateFormats[ k ] ]; } );
			box.appendChild( row( 'Date format shown', select( f, 'format', fm ), 'Visitors pick from a calendar. The date is always saved as YYYY-MM-DD.' ) );
			box.appendChild( check( f, 'no_past', 'Do not allow past dates' ) );
			box.appendChild( h( 'div', { class: 'wxfo-inline' }, [ row( 'Earliest', text( f, 'min', { type: 'date' } ) ), row( 'Latest', text( f, 'max', { type: 'date' } ) ) ] ) );
		}
		if ( 'number' === f.type ) {
			box.appendChild( row( 'Minimum', text( f, 'min', { type: 'number' } ) ) );
			box.appendChild( row( 'Maximum', text( f, 'max', { type: 'number' } ) ) );
		}
		if ( 'file' === f.type ) {
			box.appendChild( row( 'Allowed file types', text( f, 'types', { max: 200 } ), 'Comma-separated. Only these can ever be allowed: ' + cfg.safeTypes.join( ', ' ) + '. Files are stored privately and only you can download them.' ) );
			box.appendChild( row( 'Largest file (MB)', text( f, 'max_mb', { type: 'number' } ), 'Your server allows up to ' + cfg.maxMb + ' MB.' ) );
		}
		if ( 'calc' === f.type ) {
			var names = above( f.id ).map( function ( x ) { return '{' + x.name + '}'; } );
			box.appendChild( row( 'Formula', text( f, 'formula', { area: true, rows: 3, max: 300 } ), 'Use + - * / and brackets. Refer to fields above this one: ' + ( names.length ? names.join( ' ' ) : 'none yet' ) + '. Example: {price} * {quantity}. Dividing by zero gives 0. The server works the total out again on every submission.' ) );
			box.appendChild( row( 'Decimal places', select( f, 'decimals', [ [ '0', '0' ], [ '1', '1' ], [ '2', '2' ], [ '3', '3' ], [ '4', '4' ] ], function () { f.decimals = parseInt( f.decimals, 10 ); } ) ) );
			f.decimals = parseInt( f.decimals, 10 ) || 0;
			box.appendChild( h( 'div', { class: 'wxfo-inline' }, [ row( 'Before', text( f, 'prefix', { max: 10 } ) ), row( 'After', text( f, 'suffix', { max: 10 } ) ) ] ) );
		}
		if ( t.options ) { box.appendChild( row( 'Options', optionsEditor( f ), 'One per line. To store a different value from what people see, write: Label | value. For calculations, make the value a number.' ) ); }
		if ( t.input && 'hidden' !== f.type ) { box.appendChild( row( 'Help text', text( f, 'help', { max: 300 } ) ) ); }
		box.appendChild( row( 'Width', select( f, 'width', [ [ 100, 'Full width' ], [ 50, 'Half' ], [ 33, 'Third' ] ].map( function ( o ) { return [ String( o[ 0 ] ), o[ 1 ] ]; } ), function () { f.width = parseInt( f.width, 10 ); } ) ) );
		f.width = parseInt( f.width, 10 ) || 100;
		if ( 'hidden' !== f.type ) { logicEditor( box, f ); }
	}

	/* Name: first and last by default, middle on request, and any single part on its own. At least one stays on. */
	function partsEditor( box, f ) {
		f.parts = f.parts || defaultParts();
		var wrap = h( 'div', { class: 'wxfo-parts' } );
		[ [ 'first', 'First name' ], [ 'middle', 'Middle name' ], [ 'last', 'Last name' ] ].forEach( function ( o ) {
			var p = f.parts[ o[ 0 ] ] = f.parts[ o[ 0 ] ] || defaultParts()[ o[ 0 ] ];
			var on = h( 'input', { type: 'checkbox' } );
			on.checked = !! parseInt( p.show, 10 );
			on.addEventListener( 'change', function () {
				var shown = Object.keys( f.parts ).filter( function ( k ) { return parseInt( f.parts[ k ].show, 10 ); } ).length;
				if ( ! on.checked && shown <= 1 ) { on.checked = true; return; }
				p.show = on.checked ? 1 : 0;
				sync( f ); mark(); paintCanvas(); paintInspector();
			} );
			var part = h( 'div', { class: 'wxfo-part' }, [ h( 'label', { class: 'wxfo-check' }, [ on, h( 'span', { text: 'Show ' + o[ 1 ].toLowerCase() } ) ] ) ] );
			if ( parseInt( p.show, 10 ) ) {
				var req = h( 'input', { type: 'checkbox' } );
				req.checked = !! parseInt( p.required, 10 );
				req.addEventListener( 'change', function () { p.required = req.checked ? 1 : 0; sync( f ); mark(); paintCanvas(); } );
				part.appendChild( h( 'label', { class: 'wxfo-check' }, [ req, h( 'span', { text: 'Required' } ) ] ) );
				part.appendChild( row( 'Label', text( p, 'label', { max: 60 } ) ) );
				part.appendChild( row( 'Placeholder', text( p, 'placeholder', { max: 100 } ) ) );
			}
			wrap.appendChild( part );
		} );
		box.appendChild( wrap );
	}

	function sync( f ) {
		f.required = Object.keys( f.parts ).some( function ( k ) { return parseInt( f.parts[ k ].show, 10 ) && parseInt( f.parts[ k ].required, 10 ); } ) ? 1 : 0;
	}

	/* Conditional logic: show this field only when other answers match. Rules look at fields above only. */
	function logicEditor( box, f ) {
		var prior = above( f.id );
		var on = !! ( f.logic && f.logic.rules && f.logic.rules.length );
		box.appendChild( h( 'h3', { text: 'Conditional logic' } ) );

		if ( ! prior.length ) {
			box.appendChild( h( 'p', { class: 'wxfo-note', text: 'Add a field above this one, then you can show this field only for certain answers.' } ) );
			return;
		}

		var cb = h( 'input', { type: 'checkbox' } );
		cb.checked = on;
		cb.addEventListener( 'change', function () {
			if ( cb.checked ) { f.logic = { match: 'all', rules: [ { field: prior[ 0 ].name, op: 'is', value: '' } ] }; } else { delete f.logic; }
			mark(); paintCanvas(); paintInspector();
		} );
		box.appendChild( h( 'label', { class: 'wxfo-check' }, [ cb, h( 'span', { text: 'Show this field only if…' } ) ] ) );

		if ( ! on ) { return; }

		var match = h( 'select' );
		[ [ 'all', 'All of these are true' ], [ 'any', 'Any of these is true' ] ].forEach( function ( o ) { match.appendChild( h( 'option', { value: o[ 0 ], text: o[ 1 ] } ) ); } );
		match.value = f.logic.match || 'all';
		match.addEventListener( 'change', function () { f.logic.match = match.value; mark(); } );
		box.appendChild( match );

		f.logic.rules.forEach( function ( r, i ) {
			var fs = h( 'select' );
			prior.forEach( function ( p ) { fs.appendChild( h( 'option', { value: p.name, text: p.label || p.name } ) ); } );
			fs.value = r.field;
			fs.addEventListener( 'change', function () { r.field = fs.value; r.value = ''; mark(); paintInspector(); } );

			var os = h( 'select' );
			Object.keys( cfg.ops ).forEach( function ( k ) { os.appendChild( h( 'option', { value: k, text: cfg.ops[ k ] } ) ); } );
			os.value = r.op;
			os.addEventListener( 'change', function () { r.op = os.value; if ( 'filled' === r.op || 'empty' === r.op ) { r.value = ''; } mark(); paintInspector(); } );

			var src = null;
			prior.forEach( function ( p ) { if ( p.name === r.field ) { src = p; } } );
			var val = null;
			if ( 'filled' !== r.op && 'empty' !== r.op ) {
				if ( src && src.options && src.options.length ) {
					val = h( 'select' );
					val.appendChild( h( 'option', { value: '', text: 'Choose…' } ) );
					src.options.forEach( function ( o ) { val.appendChild( h( 'option', { value: o.value, text: o.label } ) ); } );
					val.value = r.value || '';
					val.addEventListener( 'change', function () { r.value = val.value; mark(); } );
				} else {
					val = h( 'input', { type: 'text', maxlength: '200', placeholder: 'Value' } );
					val.value = r.value || '';
					val.addEventListener( 'input', function () { r.value = val.value; mark(); } );
				}
			}

			var rm = h( 'button', { type: 'button', class: 'button button-small', text: 'Remove', onclick: function () {
				f.logic.rules.splice( i, 1 );
				if ( ! f.logic.rules.length ) { delete f.logic; }
				mark(); paintCanvas(); paintInspector();
			} } );
			box.appendChild( h( 'div', { class: 'wxfo-rule' }, [ fs, os, val, rm ] ) );
		} );

		if ( f.logic.rules.length < 6 ) {
			box.appendChild( h( 'button', { type: 'button', class: 'button button-small', text: 'Add a condition', onclick: function () {
				f.logic.rules.push( { field: prior[ 0 ].name, op: 'is', value: '' } );
				mark(); paintInspector();
			} } ) );
		}
		box.appendChild( h( 'p', { class: 'wxfo-note', text: 'A hidden field is not checked and not saved, even if it is marked required.' } ) );
	}

	function inspectForm( box ) {
		var s = form.settings;
		s.style = s.style || {};
		var emailFields = form.fields.filter( function ( f ) { return 'email' === f.type; } );

		box.appendChild( h( 'h3', { text: 'Button' } ) );
		box.appendChild( row( 'Button text', text( s, 'button_text', { max: 60 } ) ) );
		box.appendChild( row( 'Alignment', select( s, 'button_align', [ [ 'left', 'Left' ], [ 'center', 'Centre' ], [ 'right', 'Right' ], [ 'full', 'Full width' ] ] ) ) );

		box.appendChild( h( 'h3', { text: 'After sending' } ) );
		var conf = h( 'div' );
		function confPaint() {
			conf.textContent = '';
			if ( 'redirect' === s.confirm_type ) { conf.appendChild( row( 'Redirect to', text( s, 'confirm_url', { type: 'url', quiet: true } ), 'Full address, starting with https://' ) ); }
			else { conf.appendChild( row( 'Message', text( s, 'confirm_message', { area: true, max: 1000, quiet: true } ) ) ); }
		}
		box.appendChild( row( 'Show', select( s, 'confirm_type', [ [ 'message', 'A message' ], [ 'redirect', 'Redirect to a page' ] ], confPaint ) ) );
		box.appendChild( conf ); confPaint();

		box.appendChild( h( 'h3', { text: 'Notification to you' } ) );
		box.appendChild( check( s, 'notify_on', 'Email me each submission' ) );
		box.appendChild( row( 'Send to', text( s, 'notify_to', { quiet: true } ), 'Comma-separated. Blank means the site admin email.' ) );
		box.appendChild( row( 'Subject', text( s, 'notify_subject', { max: 190, quiet: true } ) ) );

		box.appendChild( h( 'h3', { text: 'Reply to the visitor' } ) );
		box.appendChild( check( s, 'reply_on', 'Send an automatic reply' ) );
		var rf = h( 'select' );
		rf.appendChild( h( 'option', { value: '', text: emailFields.length ? 'Choose the email field' : 'Add an Email field first' } ) );
		emailFields.forEach( function ( f ) { rf.appendChild( h( 'option', { value: f.name || '', text: f.label || f.name } ) ); } );
		rf.value = s.reply_field || '';
		rf.addEventListener( 'change', function () { s.reply_field = rf.value; mark(); } );
		box.appendChild( row( 'Send it to', rf, 'New fields get their name when you save. If this is empty, save first and choose again.' ) );
		box.appendChild( row( 'Subject', text( s, 'reply_subject', { max: 190, quiet: true } ) ) );
		box.appendChild( row( 'Message', text( s, 'reply_message', { area: true, rows: 5, max: 3000, quiet: true } ), 'Tags: {site_name} {form_title} {all_fields} {field:name}' ) );

		if ( form.fields.some( function ( x ) { return 'step' === x.type; } ) ) {
			box.appendChild( h( 'h3', { text: 'Steps' } ) );
			box.appendChild( row( 'Progress', select( s, 'steps_progress', [ [ 'bar', 'Bar and text' ], [ 'none', 'Text only' ] ] ) ) );
			box.appendChild( h( 'div', { class: 'wxfo-inline' }, [ row( 'Next button', text( s, 'steps_next', { max: 30, quiet: true } ) ), row( 'Back button', text( s, 'steps_prev', { max: 30, quiet: true } ) ) ] ) );
		}

		box.appendChild( h( 'h3', { text: 'Spam protection' } ) );
		box.appendChild( h( 'p', { class: 'wxfo-note', text: 'Every form already has a hidden trap, a timing check and a rate limit.' } ) );
		box.appendChild( check( s, 'captcha', 'Also ask for a human check (Turnstile or reCAPTCHA)' ) );
		if ( ! cfg.captchaReady ) {
			box.appendChild( h( 'p', { class: 'wxfo-note' }, [ 'Not set up yet, so it does nothing. ', h( 'a', { href: cfg.settingsUrl, target: '_blank', rel: 'noopener', text: 'Add your keys in Settings' } ), '.' ] ) );
		}

		box.appendChild( h( 'h3', { text: 'Privacy' } ) );
		box.appendChild( check( s, 'store_ip', 'Store the visitor IP address with each entry' ) );

		box.appendChild( h( 'h3', { text: 'Style' } ) );
		var col = h( 'input', { type: 'color' } );
		col.value = s.style.primary || '#2563eb';
		col.addEventListener( 'input', function () { s.style.primary = col.value; mark(); paintCanvas(); } );
		var reset = h( 'button', { type: 'button', class: 'button button-small', text: 'Use theme default', onclick: function () { s.style.primary = ''; mark(); paint(); } } );
		box.appendChild( row( 'Accent colour', h( 'span', { class: 'wxfo-inline' }, [ col, reset ] ) ) );
		box.appendChild( row( 'Corner radius (px)', text( s.style, 'radius', { type: 'number' } ) ) );
		box.appendChild( row( 'Spacing between fields (px)', text( s.style, 'gap', { type: 'number' } ) ) );
		box.appendChild( h( 'p', { class: 'wxfo-note', text: 'Every form exposes CSS variables (--wxfo-primary, --wxfo-radius, --wxfo-gap), so your theme or page builder can restyle it too.' } ) );
	}

	function paintInspector() {
		var b = refs.inspector;
		b.textContent = '';
		var i = sel ? find( sel ) : -1;
		var head = h( 'div', { class: 'wxfo-tabs' }, [
			h( 'button', { type: 'button', class: 'wxfo-tabbtn' + ( 'field' === tab && i > -1 ? ' is-on' : '' ), disabled: i < 0, text: 'Field', onclick: function () { tab = 'field'; paintInspector(); } } ),
			h( 'button', { type: 'button', class: 'wxfo-tabbtn' + ( 'form' === tab || i < 0 ? ' is-on' : '' ), text: 'Form settings', onclick: function () { tab = 'form'; paintInspector(); } } )
		] );
		b.appendChild( head );
		var body = h( 'div', { class: 'wxfo-inspect-body' } );
		if ( i > -1 && 'form' !== tab ) { inspectField( body, form.fields[ i ] ); } else { inspectForm( body ); }
		b.appendChild( body );
	}

	/* ---------- palette ---------- */

	function paintPalette() {
		var p = refs.palette;
		p.textContent = '';
		Object.keys( cfg.groups ).forEach( function ( g ) {
			var list = cfg.types.filter( function ( t ) { return t.group === g; } );
			if ( ! list.length ) { return; }
			p.appendChild( h( 'h3', { text: cfg.groups[ g ] } ) );
			var grid = h( 'div', { class: 'wxfo-grid' } );
			list.forEach( function ( t ) {
				grid.appendChild( h( 'button', {
					type: 'button', class: 'wxfo-pal', draggable: 'true', text: t.label,
					onclick: function () { add( t.key ); },
					ondragstart: function ( e ) { e.dataTransfer.setData( 'text/plain', 'new:' + t.key ); e.dataTransfer.effectAllowed = 'copy'; }
				} ) );
			} );
			p.appendChild( grid );
		} );
	}

	/* ---------- save ---------- */

	function save() {
		if ( saving ) { return; }
		saving = true;
		refs.save.disabled = true;
		refs.state.textContent = 'Saving…';
		var selIndex = sel ? find( sel ) : -1;

		window.fetch( cfg.rest + form.id, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( { title: form.title, status: form.status, fields: form.fields, settings: form.settings } )
		} ).then( function ( r ) {
			return r.json().then( function ( j ) { return { ok: r.ok, j: j }; } );
		} ).then( function ( r ) {
			saving = false; refs.save.disabled = false;
			if ( ! r.ok ) { refs.state.textContent = ( r.j && r.j.message ) || 'Could not save. Reload the page and try again.'; refs.state.className = 'wxfo-state is-bad'; return; }
			form = r.j;
			sel = selIndex > -1 && form.fields[ selIndex ] ? form.fields[ selIndex ].id : null;
			dirty = false;
			paint();
			refs.state.textContent = 'Saved';
			refs.state.className = 'wxfo-state is-ok';
		} ).catch( function () {
			saving = false; refs.save.disabled = false;
			refs.state.textContent = 'Could not reach the site. Check your connection and try again.';
			refs.state.className = 'wxfo-state is-bad';
		} );
	}

	/* ---------- shell ---------- */

	function paint() {
		paintPalette();
		paintCanvas();
		paintInspector();
		refs.code.textContent = '[weaxen_form id="' + form.id + '"]';
		refs.status.value = form.status;
		refs.title.value = form.title;
	}

	function build() {
		root.textContent = '';
		refs.title = h( 'input', { type: 'text', class: 'wxfo-title', maxlength: '190', 'aria-label': 'Form name' } );
		refs.title.addEventListener( 'input', function () { form.title = refs.title.value; mark(); } );
		refs.status = h( 'select', { 'aria-label': 'Status' }, [ h( 'option', { value: 'draft', text: 'Draft' } ), h( 'option', { value: 'published', text: 'Published' } ) ] );
		refs.status.addEventListener( 'change', function () { form.status = refs.status.value; mark(); } );
		refs.state = h( 'span', { class: 'wxfo-state' } );
		refs.save = h( 'button', { type: 'button', class: 'button button-primary', text: 'Save', onclick: save } );
		refs.code = h( 'code', { class: 'wxfo-code', title: 'Click to copy', onclick: function () {
			if ( navigator.clipboard ) { navigator.clipboard.writeText( refs.code.textContent ); refs.state.textContent = 'Shortcode copied'; refs.state.className = 'wxfo-state is-ok'; }
		} } );

		var bar = h( 'div', { class: 'wxfo-bar' }, [
			h( 'a', { href: cfg.listUrl, class: 'wxfo-back', text: '← All forms' } ),
			refs.title, refs.status, refs.code,
			h( 'a', { href: cfg.entriesUrl, class: 'button', text: 'Entries' } ),
			refs.state, refs.save
		] );

		refs.palette = h( 'div', { class: 'wxfo-palette' } );
		refs.canvas = h( 'div', {
			class: 'wxfo-canvas',
			ondragover: function ( e ) { e.preventDefault(); },
			ondrop: function ( e ) { drop( e, null ); },
			onclick: function ( e ) { if ( e.target === refs.canvas ) { sel = null; tab = 'form'; paintCanvas(); paintInspector(); } }
		} );
		refs.inspector = h( 'div', { class: 'wxfo-inspector' } );

		root.appendChild( bar );
		root.appendChild( h( 'div', { class: 'wxfo-cols' }, [ refs.palette, h( 'div', { class: 'wxfo-stage' }, [ refs.canvas ] ), refs.inspector ] ) );
		tab = form.fields.length ? 'form' : 'form';
		paint();
	}

	window.addEventListener( 'beforeunload', function ( e ) { if ( dirty ) { e.preventDefault(); e.returnValue = ''; } } );
	build();
}() );
