<?php
/**
 * Load Ace Events into one WP-CLI process without activating it:
 *   wp --require=tools/cli-load.php ...
 * Set ACE_EVENTS_DEFER in the environment ('all' or e.g. 'model,meta') to test host mode, and
 * ACE_EVENTS_HOST to a PHP file of host configuration to load once the site's plugins are in.
 *
 * @package AceEvents
 */

$defer = getenv( 'ACE_EVENTS_DEFER' );
if ( false !== $defer && ! defined( 'ACE_EVENTS_DEFER' ) ) {
	define( 'ACE_EVENTS_DEFER', $defer );
}
WP_CLI::add_wp_hook( 'muplugins_loaded', static function () {
	require dirname( __DIR__ ) . '/ace-events.php';
} );

$host = getenv( 'ACE_EVENTS_HOST' );
if ( $host ) {
	WP_CLI::add_wp_hook( 'plugins_loaded', static function () use ( $host ) {
		require $host;
	}, 15 );
}
