/* Repliva Chat block editor. Plain ES5 on the wp.* globals: no build step. */
( function ( blocks, blockEditor, components, element, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var RangeControl = components.RangeControl;
	var SelectControl = components.SelectControl;
	var Placeholder = components.Placeholder;

	blocks.registerBlockType( 'repliva/chat', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Chat', 'repliva' ) },
						el( RangeControl, {
							label: __( 'Height (px)', 'repliva' ),
							value: attributes.height,
							min: 200,
							max: 2000,
							step: 10,
							onChange: function ( value ) {
								setAttributes( { height: value || 600 } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Language', 'repliva' ),
							value: attributes.lang,
							options: [
								{ label: __( 'Site setting', 'repliva' ), value: '' },
								{ label: __( 'English', 'repliva' ), value: 'en' },
								{ label: __( 'French', 'repliva' ), value: 'fr' },
								{ label: __( 'Arabic', 'repliva' ), value: 'ar' },
							],
							onChange: function ( value ) {
								setAttributes( { lang: value } );
							},
						} )
					)
				),
				el(
					'div',
					{ style: { minHeight: Math.min( attributes.height, 320 ) + 'px' } },
					el( Placeholder, {
						icon: 'format-chat',
						label: __( 'Repliva Chat', 'repliva' ),
						instructions: __( 'The chat shows here on the published page.', 'repliva' ),
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element, window.wp.i18n );
