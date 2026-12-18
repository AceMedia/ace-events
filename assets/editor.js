/* Ace Events details panel for the block editor. */
( function ( wp, config ) {
	'use strict';
	if ( ! wp || ! config || ! wp.plugins || ! wp.editor || ! wp.editor.PluginDocumentSettingPanel ) {
		return;
	}
	var el = wp.element.createElement;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var useEntityProp = wp.coreData.useEntityProp;

	function VenuePicker( props ) {
		var venues = useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'postType', 'ace_venue', { per_page: 100, orderby: 'title', order: 'asc', status: 'publish', _fields: 'id,title' } );
		}, [] );
		var options = [ { value: '0', label: config.none } ].concat( ( venues || [] ).map( function ( v ) {
			return { value: String( v.id ), label: v.title && v.title.rendered ? v.title.rendered.replace( /<[^>]*>/g, '' ) : '#' + v.id };
		} ) );
		return el( c.SelectControl, {
			label: props.label,
			value: String( props.value || 0 ),
			options: options,
			onChange: function ( v ) { props.onChange( parseInt( v, 10 ) || 0 ); },
			__nextHasNoMarginBottom: true,
		} );
	}

	function Geo( props ) {
		var geo = props.value && 'object' === typeof props.value ? props.value : {};
		function set( part, v ) {
			var next = Object.assign( {}, geo );
			var n = parseFloat( v );
			if ( isNaN( n ) ) {
				delete next[ part ];
			} else {
				next[ part ] = n;
			}
			props.onChange( next );
		}
		return el( 'fieldset', null,
			el( 'legend', null, props.label ),
			el( c.TextControl, { label: config.lat, type: 'number', step: 'any', value: undefined === geo.lat ? '' : String( geo.lat ), onChange: function ( v ) { set( 'lat', v ); }, __nextHasNoMarginBottom: true } ),
			el( c.TextControl, { label: config.lng, type: 'number', step: 'any', value: undefined === geo.lng ? '' : String( geo.lng ), onChange: function ( v ) { set( 'lng', v ); }, __nextHasNoMarginBottom: true } )
		);
	}

	function control( field, value, onChange ) {
		var base = { label: field.label, __nextHasNoMarginBottom: true };
		switch ( field.control ) {
			case 'venue':
				return el( VenuePicker, { label: field.label, value: value, onChange: onChange } );
			case 'geo':
				return el( Geo, { label: field.label, value: value, onChange: onChange } );
			case 'toggle':
				return el( c.ToggleControl, Object.assign( base, { checked: !! value, onChange: onChange } ) );
			case 'status':
				return el( c.SelectControl, Object.assign( base, { value: value || '', options: config.statuses, onChange: onChange } ) );
			case 'textarea':
				return el( c.TextareaControl, Object.assign( base, { value: value || '', rows: 3, onChange: onChange } ) );
			default:
				return el( c.TextControl, Object.assign( base, {
					type: { date: 'date', time: 'time', url: 'url' }[ field.control ] || 'text',
					value: value || '',
					onChange: onChange,
				} ) );
		}
	}

	function Panel() {
		var type = useSelect( function ( select ) { return select( 'core/editor' ).getCurrentPostType(); }, [] );
		var entity = useEntityProp( 'postType', type, 'meta' );
		var meta = entity[ 0 ] || {};
		var setMeta = entity[ 1 ];
		return el( wp.editor.PluginDocumentSettingPanel, { name: 'ace-events-details', title: config.title },
			el( c.Flex, { direction: 'column', gap: 4 }, config.fields.map( function ( field ) {
				return el( c.FlexItem, { key: field.key }, control( field, meta[ field.key ], function ( v ) {
					var change = {};
					change[ field.key ] = v;
					setMeta( Object.assign( {}, meta, change ) );
				} ) );
			} ) )
		);
	}

	wp.plugins.registerPlugin( 'ace-events-details', { render: Panel } );
}( window.wp, window.aceEventsEditor ) );
