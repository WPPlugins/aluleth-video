/**
 * Aluleth Video – "Video player" block, editor side.
 *
 * This is the source file, written by hand in plain JavaScript (wp.element.createElement, no JSX):
 * there is no build step and nothing is generated or minified. block.json loads it as it is.
 */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var data = window.alulethVideoBlock || { videos: [], add: '' };
	wp.blocks.registerBlockType( 'aluleth-video/player', {
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = wp.blockEditor.useBlockProps();
			var options = [ { value: 0, label: __( 'Choose a video…', 'aluleth-video' ) } ].concat( data.videos.map( function ( v ) {
				return { value: v.id, label: v.title };
			} ) );
			var picker = el( wp.components.SelectControl, {
				label: __( 'Video', 'aluleth-video' ),
				value: a.id,
				options: options,
				onChange: function ( id ) {
					props.setAttributes( { id: parseInt( id, 10 ) || 0 } );
				},
				__nextHasNoMarginBottom: true
			} );
			var inspector = el( wp.blockEditor.InspectorControls, {},
				el( wp.components.PanelBody, { title: __( 'Video', 'aluleth-video' ) },
					picker,
					el( wp.components.TextControl, {
						label: __( 'Largest width (for example 720px)', 'aluleth-video' ),
						value: a.width,
						onChange: function ( w ) {
							props.setAttributes( { width: w } );
						},
						__nextHasNoMarginBottom: true
					} ),
					data.add ? el( 'p', {}, el( 'a', { href: data.add, target: '_blank', rel: 'noopener' }, __( 'Add a video', 'aluleth-video' ) ) ) : null
				)
			);
			if ( ! a.id ) {
				return el( 'div', blockProps, inspector, el( wp.components.Placeholder, { icon: 'video-alt3', label: __( 'Video player', 'aluleth-video' ), instructions: data.videos.length ? __( 'Choose a video of Aluleth Video.', 'aluleth-video' ) : __( 'Add a first video in Aluleth › Video.', 'aluleth-video' ) }, data.videos.length ? picker : ( data.add ? el( 'a', { className: 'components-button is-primary', href: data.add, target: '_blank', rel: 'noopener' }, __( 'Add a video', 'aluleth-video' ) ) : null ) ) );
			}
			return el( 'div', blockProps, inspector, el( wp.serverSideRender, { block: 'aluleth-video/player', attributes: a } ) );
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
