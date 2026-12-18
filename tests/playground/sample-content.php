<?php
/**
 * Sample venues and events for a Playground site: the directory's Live Preview and local tests.
 * Run after Ace Events is active. Safe to run twice: it only adds content to an empty site.
 *
 * @package AceEvents
 */

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/wordpress/wp-load.php';
}

if ( get_posts( array( 'post_type' => 'ace_event', 'numberposts' => 1, 'post_status' => 'any' ) ) ) {
	return;
}
$venues = array(
	array( 'Riverside Hall', '12 Mill Lane', 53.9575, -1.0790 ),
	array( 'The Old Library', '3 Church Street', 53.9622, -1.0830 ),
	array( 'Park Bandstand', 'Rowntree Park', 53.9484, -1.0832 ),
);
$ids = array();
foreach ( $venues as $v ) {
	$id = wp_insert_post( array( 'post_type' => 'ace_venue', 'post_status' => 'publish', 'post_title' => $v[0] ) );
	update_post_meta( $id, 'ace_events_address', $v[1] );
	update_post_meta( $id, 'ace_events_geo', array( 'lat' => $v[2], 'lng' => $v[3] ) );
	$ids[] = $id;
}
$events = array(
	array( 'Folk night', 2, '19:30', 0, 'Free', 'Local players and a singaround in the back room. Bring an instrument or just listen.' ),
	array( 'Book swap', 4, '11:00', 1, '', 'Bring a book, take a book. Children’s corner and tea all morning.' ),
	array( 'Brass band in the park', 6, '14:00', 2, 'Free', 'The town band plays an afternoon of marches and film themes from the bandstand.' ),
	array( 'Quiz night', 9, '20:00', 0, 'From £3', 'Teams of up to six. Proceeds go to the hall’s new roof.' ),
	array( 'Poetry open mic', 12, '19:00', 1, '£2 on the door', 'Five minutes each, all styles welcome. Sign up on the night.' ),
);
foreach ( $events as $e ) {
	wp_insert_post( array(
		'post_type'    => 'ace_event',
		'post_status'  => 'publish',
		'post_title'   => $e[0],
		'post_content' => $e[5],
		'meta_input'   => array(
			'ace_events_start_date' => wp_date( 'Y-m-d', strtotime( '+' . $e[1] . ' days' ) ),
			'ace_events_start_time' => $e[2],
			'ace_events_venue_id'   => $ids[ $e[3] ],
			'ace_events_price_from' => $e[4],
			'ace_events_end_time'   => gmdate( 'H:i', strtotime( $e[2] ) + 2 * HOUR_IN_SECONDS ),
			'ace_events_ticket_url' => 'https://example.org/tickets',
		),
	) );
}
$page = wp_insert_post( array(
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'What’s on',
	'post_name'    => 'whats-on',
	'post_content' => "<!-- wp:shortcode -->[ace_events_venue_map]<!-- /wp:shortcode -->\n<!-- wp:shortcode -->[ace_events_list when=\"upcoming\"]<!-- /wp:shortcode -->\n<!-- wp:shortcode -->[ace_events_submit]<!-- /wp:shortcode -->",
) );
update_option( 'date_format', 'l j F Y' );
update_option( 'time_format', 'g:ia' );
update_option( 'timezone_string', 'Europe/London' );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $page );
flush_rewrite_rules();
