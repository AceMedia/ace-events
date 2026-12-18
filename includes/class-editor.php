<?php
/**
 * Event details panel: a block editor sidebar panel for the date, time, venue, tickets and
 * status of an event, and the address, map position and website of a venue or organiser.
 * Plain script on WordPress's own editor packages; no build step.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Editor {

	public static function init(): void {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/** Fields per post type: meta key => [ label, control ]. Controls: date, time, text, url, textarea, toggle, venue, status, geo. */
	public static function fields(): array {
		$fields = array(
			'ace_event'     => array(
				'ace_events_start_date'    => array( __( 'Start date', 'ace-events' ), 'date' ),
				'ace_events_start_time'    => array( __( 'Start time (empty for all day)', 'ace-events' ), 'time' ),
				'ace_events_end_date'      => array( __( 'End date', 'ace-events' ), 'date' ),
				'ace_events_end_time'      => array( __( 'End time', 'ace-events' ), 'time' ),
				'ace_events_venue_id'   => array( __( 'Venue', 'ace-events' ), 'venue' ),
				'ace_events_venue'         => array( __( 'Venue name (when not listed)', 'ace-events' ), 'text' ),
				'ace_events_address'       => array( __( 'Address (when not listed)', 'ace-events' ), 'textarea' ),
				'ace_events_online' => array( __( 'Online event', 'ace-events' ), 'toggle' ),
				'ace_events_ticket_url'    => array( __( 'Tickets web address', 'ace-events' ), 'url' ),
				'ace_events_price_from'    => array( __( 'Price (for example "From £5" or "Free")', 'ace-events' ), 'text' ),
				'ace_events_event_status'  => array( __( 'Status', 'ace-events' ), 'status' ),
			),
			'ace_venue'  => array(
				'ace_events_address'      => array( __( 'Address', 'ace-events' ), 'textarea' ),
				'ace_events_geo' => array( __( 'Map position', 'ace-events' ), 'geo' ),
				'ace_events_website'      => array( __( 'Website', 'ace-events' ), 'url' ),
			),
			'ace_organiser' => array(
				'ace_events_website' => array( __( 'Website', 'ace-events' ), 'url' ),
			),
		);
		return (array) apply_filters( 'ace_events_editor_fields', $fields );
	}

	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$type   = $screen && ! empty( $screen->post_type ) ? $screen->post_type : '';
		$all    = self::fields();
		if ( '' === $type || empty( $all[ $type ] ) || ! post_type_supports( $type, 'custom-fields' ) ) {
			return;
		}
		$registered = get_registered_meta_keys( 'post', $type );
		$fields     = array();
		foreach ( $all[ $type ] as $key => $field ) {
			if ( ! empty( $registered[ $key ]['show_in_rest'] ) ) {
				$fields[] = array( 'key' => $key, 'label' => (string) $field[0], 'control' => (string) $field[1] );
			}
		}
		if ( ! $fields ) {
			return;
		}
		wp_enqueue_script(
			'ace-events-editor',
			ACE_EVENTS_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n' ),
			ACE_EVENTS_VERSION,
			true
		);
		wp_add_inline_script(
			'ace-events-editor',
			'window.aceEventsEditor = ' . wp_json_encode(
				array(
					'title'    => 'ace_event' === $type ? __( 'Event details', 'ace-events' ) : __( 'Details', 'ace-events' ),
					'fields'   => $fields,
					'none'     => __( 'Not listed', 'ace-events' ),
					'lat'      => __( 'Latitude', 'ace-events' ),
					'lng'      => __( 'Longitude', 'ace-events' ),
					'statuses' => array(
						array( 'value' => '', 'label' => __( 'Going ahead', 'ace-events' ) ),
						array( 'value' => 'cancelled', 'label' => __( 'Cancelled', 'ace-events' ) ),
						array( 'value' => 'postponed', 'label' => __( 'Postponed', 'ace-events' ) ),
						array( 'value' => 'rescheduled', 'label' => __( 'Rescheduled', 'ace-events' ) ),
						array( 'value' => 'sold-out', 'label' => __( 'Sold out', 'ace-events' ) ),
					),
				)
			) . ';',
			'before'
		);
	}
}
