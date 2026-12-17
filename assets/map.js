/* Ace Events map: pins upcoming events at their venues, read from the events feed. */
( function () {
	'use strict';

	function text( tag, value, cls ) {
		var el = document.createElement( tag );
		if ( cls ) {
			el.className = cls;
		}
		el.textContent = value;
		return el;
	}

	function when( item ) {
		var parts = [ item.start_date ];
		if ( item.start_time ) {
			parts.push( item.start_time );
		}
		return parts.join( ' ' );
	}

	function popup( group, more ) {
		var box = document.createElement( 'div' );
		var list = document.createElement( 'ul' );
		box.className = 'ace-events-map__popup';
		box.appendChild( text( 'strong', group.venue.name || group.venue.address || '' ) );
		group.items.forEach( function ( item ) {
			var li = document.createElement( 'li' );
			var a = text( 'a', item.title );
			a.href = item.url;
			li.appendChild( a );
			li.appendChild( document.createTextNode( ' ' ) );
			li.appendChild( text( 'span', when( item ) ) );
			list.appendChild( li );
		} );
		box.appendChild( list );
		if ( group.venue.url ) {
			var link = text( 'a', more );
			link.href = group.venue.url;
			box.appendChild( link );
		}
		return box;
	}

	function start( root ) {
		var config, status, map, layer;
		try {
			config = JSON.parse( root.getAttribute( 'data-ace-events-map' ) );
		} catch ( e ) {
			return;
		}
		status = root.querySelector( '.ace-events-map__status' );
		map = window.L.map( root.querySelector( '.ace-events-map__canvas' ), { scrollWheelZoom: false } );
		window.L.tileLayer( config.tiles, { maxZoom: config.maxZoom, attribution: config.attribution } ).addTo( map );
		map.setView( [ 54, -2 ], 5 );

		fetch( config.feed, { headers: { Accept: 'application/json' } } )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( r.status );
				}
				return r.json();
			} )
			.then( function ( items ) {
				var groups = {};
				var keys;
				( Array.isArray( items ) ? items : [] ).forEach( function ( item ) {
					var v = item.venue;
					if ( ! v || 'number' !== typeof v.lat || 'number' !== typeof v.lng ) {
						return;
					}
					var key = v.id ? 'v' + v.id : v.lat + ',' + v.lng;
					( groups[ key ] = groups[ key ] || { venue: v, items: [] } ).items.push( item );
				} );
				keys = Object.keys( groups );
				if ( ! keys.length ) {
					status.textContent = config.empty;
					return;
				}
				layer = window.L.featureGroup( keys.map( function ( key ) {
					var g = groups[ key ];
					return window.L.marker( [ g.venue.lat, g.venue.lng ], { title: g.venue.name || '' } ).bindPopup( popup( g, config.more ) );
				} ) ).addTo( map );
				map.fitBounds( layer.getBounds(), { padding: [ 30, 30 ], maxZoom: 15 } );
				status.textContent = '';
			} )
			.catch( function () {
				status.textContent = config.failed;
			} );
	}

	function boot() {
		if ( ! window.L ) {
			return;
		}
		window.L.Icon.Default.imagePath = ( function () {
			var s = document.querySelector( 'script[src*="vendor/leaflet/leaflet.js"]' );
			return s ? s.src.replace( /leaflet\.js.*$/, 'images/' ) : '';
		}() );
		document.querySelectorAll( '[data-ace-events-map]' ).forEach( start );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
