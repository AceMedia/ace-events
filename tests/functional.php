<?php
/**
 * Functional checks for the data model and iCalendar feeds. Run with `wp eval-file`.
 *
 * @package AceEvents
 */

$fail = 0;
$check = static function ( $ok, $label ) use ( &$fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

foreach ( array( 'ace_event', 'ace_venue', 'ace_organiser' ) as $type ) {
	$check( post_type_exists( $type ) && get_post_type_object( $type )->show_in_rest, "post type $type in REST" );
}
foreach ( array( 'ace_event_category', 'ace_event_area', 'ace_performer', 'ace_venue_type', 'ace_organiser_category' ) as $tax ) {
	$check( taxonomy_exists( $tax ), "taxonomy $tax" );
}
$check( 0 === (int) wp_count_terms( array( 'taxonomy' => 'ace_event_area', 'hide_empty' => false ) ), 'no seeded areas' );
$check( get_role( 'administrator' )->has_cap( 'edit_others_ace_events_listings' ), 'administrator can edit listings' );

wp_set_current_user( 1 );
$venue = wp_insert_post( array( 'post_type' => 'ace_venue', 'post_status' => 'publish', 'post_title' => 'The Hall' ) );
update_post_meta( $venue, 'ace_events_address', '1 High Street, Town' );
$area  = wp_insert_term( 'Old Town', 'ace_event_area' );
$event = wp_insert_post( array(
	'post_type'    => 'ace_event',
	'post_status'  => 'publish',
	'post_title'   => 'Folk night, with friends; all welcome',
	'post_excerpt' => str_repeat( 'Long description é ', 10 ),
	'meta_input'   => array(
		'ace_events_start_date' => wp_date( 'Y-m-d', strtotime( '+3 days' ) ),
		'ace_events_start_time' => '19:30',
		'ace_events_venue_id' => $venue,
		'ace_events_ticket_url' => 'https://example.org/tickets',
	),
) );
wp_set_object_terms( $event, array( $area['term_id'] ), 'ace_event_area' );
$past = wp_insert_post( array( 'post_type' => 'ace_event', 'post_status' => 'publish', 'post_title' => 'Past', 'meta_input' => array( 'ace_events_start_date' => '2020-01-01' ) ) );

$res  = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/events/' . $event ) );
$data = $res->get_data();
$check( 200 === $res->get_status() && 'https://example.org/tickets' === ( $data['meta']['ace_events_ticket_url'] ?? '' ), 'REST exposes event meta' );
$check( (int) ( $data['meta']['ace_events_venue_id'] ?? 0 ) === $venue, 'REST exposes location_id' );

$ids = AceEvents\Ical::upcoming_ids();
$check( in_array( $event, $ids, true ) && ! in_array( $past, $ids, true ), 'upcoming excludes past events' );
$area_ids = AceEvents\Ical::upcoming_ids( 'area', array( 'tax_query' => array( array( 'taxonomy' => 'ace_event_area', 'field' => 'slug', 'terms' => 'old-town' ) ) ) );
$check( array( $event ) === $area_ids, 'area filter' );

$ics = AceEvents\Ical::build( array( $event ), AceEvents\Ical::site_name() );
$check( 0 === strpos( $ics, "BEGIN:VCALENDAR\r\n" ) && false !== strpos( $ics, "END:VCALENDAR\r\n" ), 'calendar wrapper' );
$check( false !== strpos( $ics, 'SUMMARY:Folk night\, with friends\; all welcome' ), 'TEXT escaping' );
$check( false !== strpos( $ics, 'LOCATION:The Hall\, 1 High Street\, Town' ), 'venue location' );
$check( (bool) preg_match( '/DTSTART:\d{8}T\d{6}Z/', $ics ), 'timed DTSTART in UTC' );
$long = true;
foreach ( explode( "\r\n", $ics ) as $line ) {
	$long = $long && strlen( $line ) <= 75 && mb_check_encoding( $line, 'UTF-8' );
}
$check( $long, 'lines folded at 75 octets on character boundaries' );

// Event JSON-LD.
$node = AceEvents\Schema::event_node( $event );
$check( is_array( $node ) && 'Event' === $node['@type'], 'schema Event node' );
$check( (bool) preg_match( '/^\d{4}-\d{2}-\d{2}T19:30:00[+-]\d{2}:\d{2}$/', $node['startDate'] ?? '' ), 'schema start in site time zone' );
$check( 'The Hall' === ( $node['location']['name'] ?? '' ) && '1 High Street, Town' === ( $node['location']['address']['streetAddress'] ?? '' ), 'schema venue place' );
$check( 'https://example.org/tickets' === ( $node['offers']['url'] ?? '' ) && ! isset( $node['offers']['price'] ), 'schema offer without a price' );
update_post_meta( $event, 'ace_events_price_from', 'From £12.50' );
$node = AceEvents\Schema::event_node( $event );
$check( '12.50' === ( $node['offers']['price'] ?? '' ) && 'GBP' === ( $node['offers']['priceCurrency'] ?? '' ), 'schema price and currency' );
update_post_meta( $event, 'ace_events_event_status', 'cancelled' );
$node = AceEvents\Schema::event_node( $event );
$check( 'https://schema.org/EventCancelled' === $node['eventStatus'] && ! isset( $node['offers'] ), 'schema cancelled event has no offer' );
$undated = wp_insert_post( array( 'post_type' => 'ace_event', 'post_status' => 'publish', 'post_title' => 'Date to be confirmed' ) );
$check( null === AceEvents\Schema::event_node( $undated ), 'schema skips events without a date' );
wp_delete_post( $undated, true );
$check( 'https://schema.org/EventScheduled' === AceEvents\Schema::status( $venue ), 'schema status default' );
update_post_meta( $event, 'ace_events_start_time', '22:00' );
update_post_meta( $event, 'ace_events_end_time', '02:00' );
$check( AceEvents\Schema::end( $event ) > AceEvents\Schema::iso( get_post_meta( $event, 'ace_events_start_date', true ), '22:00' ), 'schema overnight finish runs to the next day' );
ob_start();
AceEvents\Schema::print_event();
$check( '' === ob_get_clean(), 'no JSON-LD outside a single event page' );

// Single event page.
$page = AceEvents\Single::render( $event );
$check( false !== strpos( $page, '<article class="ace-single-event" data-event="' . $event . '">' ), 'single page frame' );
$check( false !== strpos( $page, '<h1>Folk night, with friends; all welcome</h1>' ), 'single page title' );
$check( false !== strpos( $page, 'ace-single-event__place' ) && false !== strpos( $page, 'The Hall' ), 'single page venue' );
$check( false !== strpos( $page, 'ace-single-event__details' ) && false !== strpos( $page, 'https://example.org/tickets' ), 'single page details and tickets' );
$check( false !== strpos( $page, '/feeds/event-' . $event . '.ics' ), 'single page calendar link' );
$slotted = static function ( $html ) { return $html . '<p class="added">Added</p>'; };
add_filter( 'ace_events_single_story_end', $slotted );
$check( false !== strpos( AceEvents\Single::render( $event ), '<p class="added">Added</p></div>' ), 'single page slot adds a section' );
remove_filter( 'ace_events_single_story_end', $slotted );
$check( '' === AceEvents\Single::render( 0 ), 'single page empty outside an event' );
$check( false === strpos( AceEvents\Single::render( $event ), 'ace-single-event__cover' ), 'single page has no cover without an image' );
update_post_meta( $event, 'ace_events_start_date', '2030-06-01' );
update_post_meta( $event, 'ace_events_start_time', '19:30' );
update_post_meta( $event, 'ace_events_end_time', '21:30' );
$check( false !== strpos( AceEvents\Single::date_text( $event ), ' - ' . date_i18n( get_option( 'time_format' ), strtotime( '2030-06-01 21:30' ) ) ), 'end time uses the site time format' );
$ace_img = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Cover', 'post_status' => 'inherit' ), 'cover.png', $event );
update_post_meta( $ace_img, '_wp_attached_file', 'cover.png' );
set_post_thumbnail( $event, $ace_img );
$check( false !== strpos( AceEvents\Single::render( $event ), '<figure class="ace-single-event__cover"><img' ), 'single page shows the featured image' );
add_filter( 'ace_events_single_show_image', '__return_false' );
$check( false === strpos( AceEvents\Single::render( $event ), 'ace-single-event__cover' ), 'featured image can be turned off' );
remove_filter( 'ace_events_single_show_image', '__return_false' );
delete_post_thumbnail( $event );
wp_delete_attachment( $ace_img, true );
$check( WP_Block_Type_Registry::get_instance()->is_registered( 'ace-events/single' ), 'single event block registered' );

// Listings: upcoming and past scope, the ItemList, filters, the empty message, a card swap.
$list = AceEvents\Listings::render( array( 'when' => 'upcoming', 'heading' => 'Coming up', 'showcount' => '1' ) );
$check( false !== strpos( $list, '<h2 class="ace-grid-heading">Coming up <span class="ace-grid-count">1 event</span></h2>' ), 'list heading and count' );
$check( false !== strpos( $list, 'data-event-id="' . $event . '"' ) && false === strpos( $list, 'data-event-id="' . $past . '"' ), 'upcoming list leaves out past events' );
$check( false !== strpos( $list, '"@type":"ItemList"' ) && false !== strpos( $list, 'data-when="upcoming"' ), 'list ItemList and scope marker' );
$check( false !== strpos( $list, 'The Hall' ), 'list card names the venue' );
$past_list = AceEvents\Listings::render( array( 'when' => 'past' ) );
$check( false !== strpos( $past_list, 'data-event-id="' . $past . '"' ) && false === strpos( $past_list, 'data-event-id="' . $event . '"' ), 'past list' );
$_GET['area'] = 'nowhere';
$check( false !== strpos( AceEvents\Listings::render( array( 'when' => 'upcoming' ) ), '<p class="ace-empty">' ), 'area filter can empty the list' );
$check( '' === AceEvents\Listings::render( array( 'when' => 'upcoming', 'empty' => 'hide' ) ), 'empty="hide" drops the section' );
$_GET['area'] = 'old-town';
$check( false !== strpos( AceEvents\Listings::render( array( 'when' => 'upcoming' ) ), 'data-event-id="' . $event . '"' ), 'area filter keeps matches' );
unset( $_GET['area'] );
$swap = static function ( $html, $post ) { return '<b>' . $post->ID . '</b>'; };
add_filter( 'ace_events_list_card', $swap, 10, 2 );
$check( false !== strpos( AceEvents\Listings::render( array( 'when' => 'upcoming' ) ), '<div class="ace-grid"><b>' . $event . '</b></div>' ), 'card filter replaces cards' );
remove_filter( 'ace_events_list_card', $swap, 10 );
$tomorrow = AceEvents\Listings::window( 'tomorrow' );
$check( $tomorrow[0] === $tomorrow[1] && $tomorrow[0] === wp_date( 'Y-m-d', strtotime( '+1 day' ) ), 'tomorrow window' );
$month = AceEvents\Listings::window( '2031-02' );
$check( array( '2031-02-01', '2031-02-28' ) === $month, 'named month window' );
$check( array( '', '' ) === AceEvents\Listings::window( 'someday' ), 'unknown period has no bounds' );
$check( false !== strpos( do_shortcode( '[ace_events_list when="upcoming"]' ), 'data-event-id="' . $event . '"' ), 'list shortcode' );
$check( WP_Block_Type_Registry::get_instance()->is_registered( 'ace-events/list' ), 'list block registered' );

// Host hand-over: a callback swapped in place keeps its position among same-priority callbacks.
$first  = static function () {};
$second = static function () {};
$third  = static function () {};
add_action( 'ace_events_test_hook', $first, 7 );
add_action( 'ace_events_test_hook', $second, 7 );
add_action( 'ace_events_test_hook', $third, 7 );
$swapped = static function () {};
$check( AceEvents\Host::swap_callback( 'ace_events_test_hook', $second, $swapped, 7 ), 'swap_callback finds the callback' );
$order = array_column( $GLOBALS['wp_filter']['ace_events_test_hook']->callbacks[7], 'function' );
$check( array( $first, $swapped, $third ) === $order, 'swap_callback keeps the position' );
$check( ! AceEvents\Host::swap_callback( 'ace_events_test_hook', $second, $swapped, 7 ), 'swap_callback reports a missing callback' );
remove_all_actions( 'ace_events_test_hook' );

// The registrar takes names in order and skips unknown ones.
$args_seen = array();
$spy = static function ( $args, $name ) use ( &$args_seen ) {
	$args_seen[] = $name;
	return $args;
};
add_filter( 'ace_events_post_type_args', $spy, 10, 2 );
add_filter( 'ace_events_taxonomy_args', $spy, 10, 2 );
AceEvents\Data_Model::register( array( 'ace_performer', 'no_such_type', 'ace_event' ) );
remove_filter( 'ace_events_post_type_args', $spy, 10 );
remove_filter( 'ace_events_taxonomy_args', $spy, 10 );
$check( array( 'ace_performer', 'ace_event' ) === $args_seen, 'register() follows the order given' );

// Event details panel in the block editor.
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
$editor_for = static function ( $type ) {
	wp_dequeue_script( 'ace-events-editor' );
	wp_deregister_script( 'ace-events-editor' );
	WP_Screen::get( $type )->set_current_screen();
	AceEvents\Editor::enqueue();
	return wp_script_is( 'ace-events-editor', 'enqueued' ) ? (string) wp_scripts()->get_inline_script_data( 'ace-events-editor', 'before' ) : '';
};
$cfg = $editor_for( 'ace_event' );
$check( false !== strpos( $cfg, '"ace_events_start_date"' ) && false !== strpos( $cfg, '"ace_events_venue_id"' ) && false !== strpos( $cfg, '"ace_events_ticket_url"' ), 'details panel for events lists date, venue and tickets' );
$check( false !== strpos( $editor_for( 'ace_venue' ), '"ace_events_geo"' ), 'details panel for venues has the map position' );
$check( '' === $editor_for( 'post' ), 'no details panel on ordinary posts' );
$hide = static function ( $f ) { unset( $f['ace_organiser'] ); return $f; };
add_filter( 'ace_events_editor_fields', $hide );
$check( '' === $editor_for( 'ace_organiser' ), 'details panel fields can be removed' );
remove_filter( 'ace_events_editor_fields', $hide );

// Events map.
$check( shortcode_exists( 'ace_events_venue_map' ) && shortcode_exists( 'ace_events_map' ) && WP_Block_Type_Registry::get_instance()->is_registered( 'ace-events/map' ), 'map shortcode and block' );
$mapped = do_shortcode( '[ace_events_venue_map area="old-town" count="500" height="bogus"]' );
preg_match( '/data-ace-events-map="([^"]+)"/', $mapped, $mm );
$cfg = $mm ? json_decode( html_entity_decode( $mm[1], ENT_QUOTES ), true ) : array();
$check( isset( $cfg['feed'] ) && false !== strpos( $cfg['feed'], 'ace-events/v1/events' ) && false !== strpos( $cfg['feed'], 'area=old-town' ) && false !== strpos( $cfg['feed'], 'per_page=50' ), 'map reads the feed with filters and a capped count' );
$check( false !== strpos( $mapped, 'height:420px' ), 'map refuses a bad height' );
$check( wp_script_is( 'ace-events-map', 'enqueued' ) && wp_style_is( 'ace-events-leaflet', 'enqueued' ), 'map loads its script and Leaflet' );
$check( 0 === strpos( $cfg['tiles'] ?? '', 'https://tile.openstreetmap.org/' ), 'map uses OpenStreetMap tiles by default' );
$nofeed = static function () { return ''; };
add_filter( 'ace_events_map_feed_url', $nofeed );
$check( '' === do_shortcode( '[ace_events_venue_map]' ), 'no map without a feed' );
remove_filter( 'ace_events_map_feed_url', $nofeed );

// Read-only events feed.
$check( isset( rest_get_server()->get_routes()['/ace-events/v1/events'] ), 'feed route registered' );
wp_set_object_terms( $event, array( $area['term_id'] ), 'ace_event_area' );
$draft = wp_insert_post( array( 'post_type' => 'ace_event', 'post_status' => 'draft', 'post_title' => 'Hidden draft', 'meta_input' => array( 'ace_events_start_date' => wp_date( 'Y-m-d', strtotime( '+2 days' ) ) ) ) );
wp_set_current_user( 0 );
$res  = rest_do_request( new WP_REST_Request( 'GET', '/ace-events/v1/events' ) );
$data = $res->get_data();
$ids  = wp_list_pluck( $data, 'id' );
$check( 200 === $res->get_status() && in_array( $event, $ids, true ), 'feed lists the upcoming event' );
$check( ! in_array( $past, $ids, true ) && ! in_array( $draft, $ids, true ), 'feed leaves out past and draft events' );
$one = $data[ array_search( $event, $ids, true ) ];
$check( get_post_meta( $event, 'ace_events_start_time', true ) === $one['start_time'] && 'The Hall' === $one['venue']['name'] && 'https://example.org/tickets' === $one['tickets']['url'], 'feed item has time, venue and tickets' );
$check( array( 'old-town' ) === wp_list_pluck( $one['areas'], 'slug' ), 'feed item has areas' );
$check( isset( $res->get_headers()['X-WP-Total'] ), 'feed sends totals' );
$r = new WP_REST_Request( 'GET', '/ace-events/v1/events' ); $r->set_param( 'area', 'no-such-area' );
$check( array() === rest_do_request( $r )->get_data(), 'feed area filter' );
$r = new WP_REST_Request( 'GET', '/ace-events/v1/events' ); $r->set_param( 'per_page', 500 );
$check( 400 === rest_do_request( $r )->get_status(), 'feed caps per_page' );
$check( 200 === rest_do_request( new WP_REST_Request( 'GET', '/ace-events/v1/events/' . $event ) )->get_status(), 'single event in feed' );
$check( 404 === rest_do_request( new WP_REST_Request( 'GET', '/ace-events/v1/events/' . $draft ) )->get_status(), 'draft not in feed' );
wp_set_current_user( 1 );
wp_delete_post( $draft, true );

// Public submission form.
$check( shortcode_exists( 'ace_events_submit' ), 'submission shortcode' );
$check( WP_Block_Type_Registry::get_instance()->is_registered( 'ace-events/submit' ), 'submission block registered' );
$form = do_shortcode( '[ace_events_submit]' );
$check( false !== strpos( $form, 'name="ace_events[title]"' ) && false !== strpos( $form, 'ace_events_website' ), 'form has fields and honeypot' );
wp_set_current_user( 0 );
$_SERVER['REMOTE_ADDR'] = '192.0.2.7';
$now   = time();
$base  = array(
	'_ace_events_nonce' => wp_create_nonce( AceEvents\Submit::ACTION ),
	'ace_events_t'      => AceEvents\Submit::stamp( $now - 30 ),
	'ace_events'        => array(
		'title' => 'Garden open day', 'start_date' => wp_date( 'Y-m-d', strtotime( '+5 days' ) ), 'start_time' => '10:00',
		'venue' => 'Allotments, Mill Lane', 'description' => "Tea <b>and</b> cake", 'ticket_url' => 'https://example.org/garden',
		'name' => 'Sam', 'email' => 'sam@example.org',
	),
);
$mails = array();
$catch = static function ( $pre, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
add_filter( 'pre_wp_mail', $catch, 10, 2 );
$check( 'nonce' === AceEvents\Submit::process( array( '_ace_events_nonce' => 'x' ) + $base, $now ), 'bad nonce refused' );
$check( 'spam' === AceEvents\Submit::process( array( 'ace_events_website' => 'http://spam' ) + $base, $now ), 'honeypot refused' );
$check( 'spam' === AceEvents\Submit::process( array( 'ace_events_t' => AceEvents\Submit::stamp( $now - 1 ) ) + $base, $now ), 'too quick refused' );
$check( 'spam' === AceEvents\Submit::process( array( 'ace_events_t' => ( $now - 30 ) . '.forged' ) + $base, $now ), 'forged time refused' );
$bad = $base; $bad['ace_events']['title'] = '';
$check( 'missing' === AceEvents\Submit::process( $bad, $now ), 'missing field refused' );
$bad = $base; $bad['ace_events']['start_date'] = '2001-01-01';
$check( 'date' === AceEvents\Submit::process( $bad, $now ), 'past date refused' );
$bad = $base; $bad['ace_events']['email'] = 'not an email';
$check( 'email' === AceEvents\Submit::process( $bad, $now ), 'bad email refused' );
$got = AceEvents\Submit::process( $base, $now );
$check( is_int( $got ) && 'pending' === get_post_status( $got ) && 'ace_event' === get_post_type( $got ), 'saved as a pending event' );
$check( '10:00' === get_post_meta( $got, 'ace_events_start_time', true ) && 'Allotments, Mill Lane' === get_post_meta( $got, 'ace_events_address', true ), 'time and venue saved' );
$check( false === strpos( get_post_field( 'post_content', $got ), '<b>' ), 'description saved as plain text' );
$check( 1 === count( $mails ) && false !== strpos( $mails[0]['subject'], 'Garden open day' ), 'reviewer emailed' );
$ids = array( $got );
for ( $i = 0; $i < 4; $i++ ) {
	$ids[] = AceEvents\Submit::process( $base, $now );
}
$check( 'limit' === AceEvents\Submit::process( $base, $now ), 'sixth in an hour refused' );
remove_filter( 'pre_wp_mail', $catch, 10 );
delete_transient( 'ace_events_submit_' . md5( '192.0.2.7' ) );
foreach ( $ids as $id ) {
	if ( is_int( $id ) ) {
		wp_delete_post( $id, true );
	}
}
wp_set_current_user( 1 );

// JSON-LD must not let a title close its script tag.
$nasty = wp_insert_post( array( 'post_type' => 'ace_event', 'post_status' => 'publish', 'post_title' => 'Gig </script><b id="x">', 'meta_input' => array( 'ace_events_start_date' => wp_date( 'Y-m-d', strtotime( '+4 days' ) ) ) ) );
$listed = do_shortcode( '[ace_events_list]' );
$check( false !== strpos( $listed, 'application/ld+json' ) && false === strpos( $listed, '</script><b id="x">' ), 'listing JSON-LD escapes a closing script tag' );
ob_start();
$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $nasty, 'post_type' => 'ace_event' ) );
$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
AceEvents\Schema::print_event();
$head = ob_get_clean();
$check( false !== strpos( $head, 'application/ld+json' ) && false === strpos( $head, '</script><b' ), 'event JSON-LD escapes a closing script tag' );
wp_delete_post( $nasty, true );

wp_delete_post( $event, true );
wp_delete_post( $past, true );
wp_delete_post( $venue, true );
wp_delete_term( $area['term_id'], 'ace_event_area' );

// Importer from The Events Calendar, using rows shaped like that plugin's, with it absent.
$tv = wp_insert_post( array( 'post_type' => 'tribe_venue', 'post_title' => 'Test Hall', 'post_status' => 'publish', 'meta_input' => array( '_VenueAddress' => '2 High Street', '_VenueCity' => 'Testford', '_VenueLat' => '51.5', '_VenueLng' => '-0.1' ) ) );
$to = wp_insert_post( array( 'post_type' => 'tribe_organizer', 'post_title' => 'Test Crew', 'post_status' => 'publish', 'meta_input' => array( '_OrganizerWebsite' => 'https://example.org/crew' ) ) );
$te = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_title' => 'Imported gig', 'post_name' => 'imported-gig', 'post_status' => 'publish', 'meta_input' => array( '_EventStartDate' => '2031-04-10 14:00:00', '_EventStartDateUTC' => '2031-04-10 18:00:00', '_EventEndDate' => '2031-04-10 15:00:00', '_EventEndDateUTC' => '2031-04-10 19:00:00', '_EventTimezone' => 'America/New_York', '_EventVenueID' => $tv, '_EventCost' => '5', '_EventURL' => 'https://example.org/t' ) ) );
add_post_meta( $te, '_EventOrganizerID', $to );
$ta = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_title' => 'Imported fair', 'post_status' => 'publish', 'meta_input' => array( '_EventAllDay' => 'yes', '_EventStartDate' => '2031-05-03 00:00:00', '_EventEndDate' => '2031-05-03 23:59:59' ) ) );
$zone = get_option( 'timezone_string' );
update_option( 'timezone_string', 'Europe/London' );
$first  = AceEvents\Import_Tec::run();
$second = AceEvents\Import_Tec::run();
$imap = array_intersect_key( AceEvents\Import_Tec::map( 'tribe_events' ), array_flip( array( $te, $ta ) ) );
$vmap = array_intersect_key( AceEvents\Import_Tec::map( 'tribe_venue' ), array( $tv => 1 ) );
$omap = array_intersect_key( AceEvents\Import_Tec::map( 'tribe_organizer' ), array( $to => 1 ) );
$check( 4 === count( $imap ) + count( $vmap ) + count( $omap ) && 0 === $first['left'] && 0 === $second['done'], 'importer copies each item once' );
$gig  = $imap[ $te ] ?? 0;
$check( '19:00' === get_post_meta( $gig, 'ace_events_start_time', true ) && '2031-04-10' === get_post_meta( $gig, 'ace_events_start_date', true ), 'importer moves times into the site zone' );
$check( (int) get_post_meta( $gig, 'ace_events_venue_id', true ) === ( $vmap[ $tv ] ?? -1 ) && array( $omap[ $to ] ?? -1 ) === get_post_meta( $gig, 'ace_events_organiser_ids', true ), 'importer links venue and organiser' );
$check( '5' === get_post_meta( $gig, 'ace_events_price_from', true ) && 'imported-gig' === get_post_field( 'post_name', $gig ), 'importer keeps price and slug' );
$geo = get_post_meta( $vmap[ $tv ] ?? 0, 'ace_events_geo', true );
$check( is_array( $geo ) && 51.5 === $geo['lat'], 'importer keeps venue coordinates' );
$check( '' === get_post_meta( $imap[ $ta ] ?? 0, 'ace_events_start_time', true ) && '2031-05-03' === get_post_meta( $imap[ $ta ] ?? 0, 'ace_events_start_date', true ), 'importer keeps all-day events all day' );
$check( 'tribe_events' === get_post_type( $te ) && '2031-04-10 14:00:00' === get_post_meta( $te, '_EventStartDate', true ), 'importer leaves the originals alone' );
update_option( 'timezone_string', $zone );
foreach ( array_merge( array_values( $imap ), array_values( $vmap ), array_values( $omap ), array( $te, $ta, $tv, $to ) ) as $gone ) {
	wp_delete_post( $gone, true );
}
delete_option( 'ace_events_tec_skipped' );

echo $fail ? "$fail FAIL\n" : "all passed\n";
