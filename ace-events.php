<?php
/**
 * Plugin Name:       Ace Events
 * Description:       Community events for WordPress: events, venues and organisers, with submission, listings and calendar feeds.
 * Version:           0.14.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            AceMedia
 * Author URI:        https://acemedia.ninja
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ace-events
 *
 * @package AceEvents
 */

defined( 'ABSPATH' ) || exit;

define( 'ACE_EVENTS_VERSION', '0.14.0' );
define( 'ACE_EVENTS_FILE', __FILE__ );
define( 'ACE_EVENTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACE_EVENTS_URL', plugin_dir_url( __FILE__ ) );

require_once ACE_EVENTS_DIR . 'includes/class-host.php';
require_once ACE_EVENTS_DIR . 'includes/class-data-model.php';
require_once ACE_EVENTS_DIR . 'includes/class-ical.php';
require_once ACE_EVENTS_DIR . 'includes/class-schema.php';
require_once ACE_EVENTS_DIR . 'includes/class-single.php';
require_once ACE_EVENTS_DIR . 'includes/class-listings.php';
require_once ACE_EVENTS_DIR . 'includes/class-submit.php';
require_once ACE_EVENTS_DIR . 'includes/class-rest.php';
require_once ACE_EVENTS_DIR . 'includes/class-map.php';
require_once ACE_EVENTS_DIR . 'includes/class-editor.php';
require_once ACE_EVENTS_DIR . 'includes/class-import-tec.php';

add_action( 'plugins_loaded', static function () {
	if ( ! AceEvents\Host::defers( 'model' ) ) {
		AceEvents\Data_Model::init_types();
	}
	if ( ! AceEvents\Host::defers( 'meta' ) ) {
		AceEvents\Data_Model::init_meta();
	}
	if ( ! AceEvents\Host::defers( 'ical' ) ) {
		AceEvents\Ical::init();
	}
	if ( ! AceEvents\Host::defers( 'schema' ) ) {
		AceEvents\Schema::init();
	}
	if ( ! AceEvents\Host::defers( 'single' ) ) {
		AceEvents\Single::init();
	}
	if ( ! AceEvents\Host::defers( 'list' ) ) {
		AceEvents\Listings::init();
	}
	if ( ! AceEvents\Host::defers( 'submit' ) ) {
		AceEvents\Submit::init();
	}
	if ( ! AceEvents\Host::defers( 'rest' ) ) {
		AceEvents\Rest::init();
	}
	if ( ! AceEvents\Host::defers( 'map' ) ) {
		AceEvents\Map::init();
	}
	if ( ! AceEvents\Host::defers( 'editor' ) ) {
		AceEvents\Editor::init();
	}
	if ( ! AceEvents\Host::defers( 'import' ) ) {
		AceEvents\Import_Tec::init();
	}
}, 20 );

register_activation_hook( __FILE__, static function () {
	if ( AceEvents\Host::manages_caps() ) {
		AceEvents\Data_Model::grant_caps();
	}
	if ( AceEvents\Host::defers( 'model' ) && AceEvents\Host::defers( 'ical' ) ) {
		return; // The host owns registration and routing: leave its rewrite rules alone.
	}
	if ( ! AceEvents\Host::defers( 'model' ) ) {
		AceEvents\Data_Model::register_post_types();
		AceEvents\Data_Model::register_taxonomies();
	}
	if ( ! AceEvents\Host::defers( 'ical' ) ) {
		AceEvents\Ical::rewrites();
	}
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, static function () {
	if ( ! ( AceEvents\Host::defers( 'model' ) && AceEvents\Host::defers( 'ical' ) ) ) {
		flush_rewrite_rules();
	}
} );
