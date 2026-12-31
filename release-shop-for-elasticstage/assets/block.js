( function ( wp ) {
	const el = wp.element.createElement;
	const { SelectControl, PanelBody, RangeControl, Disabled } = wp.components;
	const { InspectorControls, useBlockProps } = wp.blockEditor;

	wp.blocks.registerBlockType( 'esshop/shop', {
		edit( { attributes: a, setAttributes } ) {
			const releases = wp.data.useSelect(
				( s ) => s( 'core' ).getEntityRecords( 'postType', 'esshop_release', { per_page: 100, status: 'publish', _fields: 'id,title' } ),
				[]
			);
			const ctl = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
			const options = [ { label: '– auswählen –', value: 0 } ].concat(
				( releases || [] ).map( ( r ) => ( { label: r.title.raw || r.title.rendered, value: r.id } ) )
			);
			return el( 'div', useBlockProps(),
				el( InspectorControls, null,
					el( PanelBody, { title: 'Anzeige' },
						el( SelectControl, { ...ctl, label: 'Ansicht', value: a.view, onChange: ( view ) => setAttributes( { view } ), options: [
							{ label: 'Kompletter Shop', value: 'shop' },
							{ label: 'Einzelnes Release', value: 'release' },
							{ label: 'Nur Kaufbuttons', value: 'button' },
						] } ),
						a.view === 'shop' && el( RangeControl, { ...ctl, label: 'Anzahl (0 = alle)', min: 0, max: 24, value: a.limit, onChange: ( v ) => setAttributes( { limit: v || 0 } ) } ),
						a.view !== 'shop' && el( SelectControl, { ...ctl, label: 'Release', value: a.release, options, onChange: ( v ) => setAttributes( { release: Number( v ) } ) } ),
						a.view === 'button' && el( SelectControl, { ...ctl, label: 'Format', value: a.format, onChange: ( format ) => setAttributes( { format } ), options: [
							{ label: 'Alle', value: '' }, { label: 'Vinyl', value: 'vinyl' }, { label: 'CD', value: 'cd' },
						] } )
					)
				),
				el( Disabled, null, el( wp.serverSideRender, { block: 'esshop/shop', attributes: a } ) )
			);
		},
		save: () => null,
	} );
} )( window.wp );
