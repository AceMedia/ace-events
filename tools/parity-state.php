<?php
/**
 * Parity snapshot of a site's registrations, routing and REST output, as JSON on stdout.
 *
 * Run with WP-CLI: wp eval-file tools/parity-state.php [rest-paths-file]
 * The optional file lists REST paths (one per line, e.g. /wp/v2/events?per_page=20) to request
 * as a visitor. Used to prove that installing or wiring Ace Events changes nothing on a host site.
 *
 * @package AceEvents
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride, WordPress.PHP.DevelopmentFunctions

$norm = static function ( $value ) use ( &$norm ) {
	if ( $value instanceof Closure ) {
		$r = new ReflectionFunction( $value );
		return 'closure@' . str_replace( ABSPATH, '', (string) $r->getFileName() ) . ':' . $r->getStartLine();
	}
	if ( is_object( $value ) ) {
		$value = get_object_vars( $value );
	}
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $k => $v ) {
			$out[ $k ] = $norm( $v );
		}
		return $out;
	}
	return $value;
};

$callback_name = static function ( $cb ) use ( $norm ) {
	if ( is_string( $cb ) ) {
		return $cb;
	}
	if ( $cb instanceof Closure ) {
		return $norm( $cb );
	}
	if ( is_array( $cb ) ) {
		return ( is_object( $cb[0] ) ? get_class( $cb[0] ) : $cb[0] ) . '::' . $cb[1];
	}
	return is_object( $cb ) ? get_class( $cb ) : gettype( $cb );
};

global $wp_filter, $wp_rewrite, $wp_roles;

$state = array();

foreach ( get_post_types( array(), 'objects' ) as $name => $obj ) {
	$state['post_types'][ $name ] = $norm( $obj );
}
foreach ( get_taxonomies( array(), 'objects' ) as $name => $obj ) {
	$state['taxonomies'][ $name ] = $norm( $obj );
}
$state['meta'] = $norm( get_registered_meta_keys( 'post' ) );
foreach ( array_keys( (array) get_post_types() ) as $type ) {
	$keys = get_registered_meta_keys( 'post', $type );
	if ( $keys ) {
		$state['meta_by_type'][ $type ] = $norm( $keys );
	}
}
foreach ( $wp_roles->roles as $role => $data ) {
	$caps = array_keys( array_filter( $data['capabilities'] ) );
	sort( $caps );
	$state['roles'][ $role ] = $caps;
}

// Rewrite rules generated now, in order, from the live registrations (not the stored option).
$state['rewrite_rules'] = $wp_rewrite->rewrite_rules();
$state['rewrite_rules'] = apply_filters( 'rewrite_rules_array', $state['rewrite_rules'] );
$state['rewrite_order'] = array_keys( $state['rewrite_rules'] ); // Order decides which rule wins.
$state['permastructs']  = $norm( $wp_rewrite->extra_permastructs );

foreach ( $wp_filter as $hook => $obj ) {
	foreach ( $obj->callbacks as $priority => $cbs ) {
		foreach ( $cbs as $cb ) {
			$state['hooks'][ $hook ][] = $priority . ' ' . $callback_name( $cb['function'] );
		}
	}
}

// Collections can order tied rows differently between runs; compare them by ID.
$sort_rows = static function ( $data ) {
	if ( is_array( $data ) && array_is_list( $data ) && isset( $data[0]['id'] ) ) {
		usort( $data, static fn( $a, $b ) => $a['id'] <=> $b['id'] );
	}
	return $data;
};

wp_set_current_user( 0 );
mt_srand( 20261215 );
$server = rest_get_server();
$state['rest_routes'] = array_keys( $server->get_routes() );
$paths = isset( $args[0] ) && is_readable( $args[0] ) ? array_filter( array_map( 'trim', file( $args[0] ) ) ) : array();
foreach ( $paths as $path ) {
	$parts = wp_parse_url( $path );
	$req   = new WP_REST_Request( 'GET', $parts['path'] );
	if ( ! empty( $parts['query'] ) ) {
		parse_str( $parts['query'], $q );
		$req->set_query_params( $q );
	}
	$res = rest_do_request( $req );
	$state['rest'][ $path ] = array(
		'status' => $res->get_status(),
		'data'   => $sort_rows( $server->response_to_data( $res, false ) ),
	);
}

echo wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
