/**
 * Editor side of the AI Connect Entries and AI Connect Business Info blocks. Both are rendered by PHP; here they get a
 * live preview and their settings in the sidebar. Plain JavaScript, no build step.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var ServerSideRender = wp.serverSideRender;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var TextControl = wp.components.TextControl;
	var __ = wp.i18n.__;
	var data = window.wpzoomAiBlocks || { types: [], layouts: [] };

	wp.blocks.registerBlockType( 'wpzoom-ai-connect/entries', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = function ( key ) {
				return function ( value ) {
					var next = {};
					next[ key ] = value;
					props.setAttributes( next );
				};
			};
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Entries', 'wpzoom-ai-connect' ) },
						el( SelectControl, {
							label: __( 'Content type', 'wpzoom-ai-connect' ),
							value: a.type,
							options: [ { value: '', label: __( 'Choose…', 'wpzoom-ai-connect' ) } ].concat( data.types ),
							onChange: set( 'type' ),
						} ),
						el( SelectControl, {
							label: __( 'Layout', 'wpzoom-ai-connect' ),
							value: a.layout,
							options: data.layouts.map( function ( l ) {
								return { value: l, label: l.charAt( 0 ).toUpperCase() + l.slice( 1 ) };
							} ),
							onChange: set( 'layout' ),
						} ),
						el( RangeControl, { label: __( 'Columns', 'wpzoom-ai-connect' ), value: a.columns, min: 1, max: 4, onChange: set( 'columns' ) } ),
						el( RangeControl, { label: __( 'How many', 'wpzoom-ai-connect' ), value: a.limit, min: 1, max: 100, onChange: set( 'limit' ) } ),
						el( SelectControl, {
							label: __( 'Order', 'wpzoom-ai-connect' ),
							value: a.orderby,
							options: [
								{ value: 'manual', label: __( 'By the Order field', 'wpzoom-ai-connect' ) },
								{ value: 'newest', label: __( 'Newest first', 'wpzoom-ai-connect' ) },
								{ value: 'title', label: __( 'By title', 'wpzoom-ai-connect' ) },
							],
							onChange: set( 'orderby' ),
						} ),
						el( TextControl, {
							label: __( 'Fields to show', 'wpzoom-ai-connect' ),
							help: __( 'Field keys, separated by commas', 'wpzoom-ai-connect' ),
							value: ( a.fields || [] ).join( ', ' ),
							onChange: function ( value ) {
								props.setAttributes( {
									fields: value
										.split( ',' )
										.map( function ( s ) {
											return s.trim();
										} )
										.filter( Boolean ),
								} );
							},
						} )
					)
				),
				el( 'div', useBlockProps(), el( ServerSideRender, { block: 'wpzoom-ai-connect/entries', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		},
	} );

	wp.blocks.registerBlockType( 'wpzoom-ai-connect/business', {
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Business info', 'wpzoom-ai-connect' ) },
						el( SelectControl, {
							label: __( 'Show', 'wpzoom-ai-connect' ),
							value: props.attributes.show,
							options: [
								{ value: 'all', label: __( 'Contact details and hours', 'wpzoom-ai-connect' ) },
								{ value: 'contact', label: __( 'Contact details', 'wpzoom-ai-connect' ) },
								{ value: 'hours', label: __( 'Opening hours', 'wpzoom-ai-connect' ) },
							],
							onChange: function ( value ) {
								props.setAttributes( { show: value } );
							},
						} )
					)
				),
				el( 'div', useBlockProps(), el( ServerSideRender, { block: 'wpzoom-ai-connect/business', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
