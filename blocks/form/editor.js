( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor || wp.editor;
	var C = wp.components;
	var data = window.WXFO_BLOCK || { forms: [], newUrl: '' };

	wp.blocks.registerBlockType( 'weaxen-forms/form', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = be.useBlockProps();

			var options = [ { value: 0, label: __( 'Choose a form…', 'weaxen-forms' ) } ].concat( data.forms.map( function ( f ) {
				return { value: f.id, label: f.title + ( 'published' === f.status ? '' : ' (' + __( 'draft', 'weaxen-forms' ) + ')' ) };
			} ) );

			var colours = [
				[ 'primary', __( 'Accent and button', 'weaxen-forms' ) ],
				[ 'btnText', __( 'Button text', 'weaxen-forms' ) ],
				[ 'label', __( 'Labels', 'weaxen-forms' ) ],
				[ 'inputBg', __( 'Field background', 'weaxen-forms' ) ],
				[ 'inputText', __( 'Field text', 'weaxen-forms' ) ],
				[ 'border', __( 'Field border', 'weaxen-forms' ) ]
			].map( function ( c ) {
				return { label: c[ 1 ], value: a[ c[ 0 ] ] || undefined, onChange: function ( v ) { var o = {}; o[ c[ 0 ] ] = v || ''; set( o ); } };
			} );

			var inspector = el( be.InspectorControls, null,
				el( C.PanelBody, { title: __( 'Form', 'weaxen-forms' ), initialOpen: true },
					el( C.SelectControl, { label: __( 'Form', 'weaxen-forms' ), value: a.formId, options: options, onChange: function ( v ) { set( { formId: parseInt( v, 10 ) || 0 } ); } } ),
					data.newUrl ? el( 'a', { href: data.newUrl, target: '_blank', rel: 'noopener' }, __( 'Create a new form', 'weaxen-forms' ) ) : null
				),
				be.PanelColorSettings ? el( be.PanelColorSettings, { title: __( 'Colours', 'weaxen-forms' ), initialOpen: false, colorSettings: colours } ) : null,
				el( C.PanelBody, { title: __( 'Shape and spacing', 'weaxen-forms' ), initialOpen: false },
					el( C.RangeControl, { label: __( 'Corner radius (px)', 'weaxen-forms' ), value: a.radius === '' ? undefined : parseInt( a.radius, 10 ), min: 0, max: 40, allowReset: true, onChange: function ( v ) { set( { radius: undefined === v ? '' : String( v ) } ); } } ),
					el( C.RangeControl, { label: __( 'Space between fields (px)', 'weaxen-forms' ), value: a.gap === '' ? undefined : parseInt( a.gap, 10 ), min: 0, max: 60, allowReset: true, onChange: function ( v ) { set( { gap: undefined === v ? '' : String( v ) } ); } } )
				)
			);

			var body;
			if ( ! a.formId ) {
				body = el( 'div', { className: 'wxfo-block-empty' },
					el( 'p', null, data.forms.length ? __( 'Choose which form to show.', 'weaxen-forms' ) : __( 'You have no forms yet.', 'weaxen-forms' ) ),
					data.forms.length ? el( C.SelectControl, { value: a.formId, options: options, onChange: function ( v ) { set( { formId: parseInt( v, 10 ) || 0 } ); } } ) : ( data.newUrl ? el( 'a', { className: 'components-button is-primary', href: data.newUrl, target: '_blank', rel: 'noopener' }, __( 'Create a form', 'weaxen-forms' ) ) : null )
				);
			} else {
				body = el( 'div', { className: 'wxfo-block-preview' }, el( wp.serverSideRender, { block: 'weaxen-forms/form', attributes: a } ) );
			}

			return el( 'div', blockProps, inspector, body );
		},
		save: function () { return null; }
	} );
}( window.wp ) );
