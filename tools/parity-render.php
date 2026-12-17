<?php
/**
 * Render one front-end URL inside WP-CLI and print the response body.
 *
 * Run with WP-CLI: wp eval-file tools/parity-render.php /path/?query
 * Lets a parity check load a plugin for one process only (wp --require=...), without editing
 * the site or its database. The output is the HTML (or feed) a visitor would get.
 *
 * @package AceEvents
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride

$uri = $args[0] ?? '/';
$_SERVER['REQUEST_URI']    = $uri;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST']      = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$_SERVER['HTTPS']          = 'on';
$query                     = (string) wp_parse_url( $uri, PHP_URL_QUERY );
parse_str( $query, $_GET );
$_REQUEST = $_GET;
wp_set_current_user( 0 );

// Same random choices in every run, so rotating blocks cannot pass for a difference.
mt_srand( 20261215 );
srand( 20261215 );

add_filter( 'wp_redirect', static function ( $location, $status ) {
	echo "REDIRECT $status $location\n";
	exit;
}, PHP_INT_MAX, 2 );

if ( ! defined( 'WP_USE_THEMES' ) ) {
	define( 'WP_USE_THEMES', true );
}
wp();
if ( is_404() ) {
	echo "STATUS 404\n";
}
require ABSPATH . WPINC . '/template-loader.php';
