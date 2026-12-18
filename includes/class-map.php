<?php
/**
 * Events map: upcoming events pinned at their venues, drawn in the browser from the
 * read-only events feed with the bundled Leaflet library. Map tiles come from
 * OpenStreetMap by default (see the readme's external services note).
 *
 * Use the `[ace_events_venue_map]` shortcode or the `ace-events/map` block. `[ace_events_map]`
 * still works where no other plugin has claimed that name.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Map {

	const DEFAULTS = array(
		'height'   => '420px',
		'count'    => 50,
		'category' => '',
		'area'     => '',
	);

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		$vendor = ACE_EVENTS_URL . 'assets/vendor/leaflet/';
		wp_register_style( 'ace-events-leaflet', $vendor . 'leaflet.css', array(), '1.9.4' );
		wp_register_script( 'ace-events-leaflet', $vendor . 'leaflet.js', array(), '1.9.4', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_register_style( 'ace-events-map', ACE_EVENTS_URL . 'assets/map.css', array( 'ace-events-leaflet' ), ACE_EVENTS_VERSION );
		wp_register_script( 'ace-events-map', ACE_EVENTS_URL . 'assets/map.js', array( 'ace-events-leaflet' ), ACE_EVENTS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		add_shortcode( 'ace_events_venue_map', array( __CLASS__, 'shortcode' ) );
		if ( ! shortcode_exists( 'ace_events_map' ) ) { // Earlier name; never take it from another plugin.
			add_shortcode( 'ace_events_map', array( __CLASS__, 'shortcode' ) );
		}
		register_block_type(
			'ace-events/map',
			array(
				'api_version'     => 3,
				'title'           => __( 'Events map', 'ace-events' ),
				'category'        => 'widgets',
				'attributes'      => array(
					'height'   => array( 'type' => 'string', 'default' => self::DEFAULTS['height'] ),
					'count'    => array( 'type' => 'integer', 'default' => self::DEFAULTS['count'] ),
					'category' => array( 'type' => 'string', 'default' => '' ),
					'area'     => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts = array() ): string {
		return self::render( shortcode_atts( self::DEFAULTS, (array) $atts, 'ace_events_venue_map' ) );
	}

	/** The feed address the map reads, or '' when there is none (the host deferred the feed and named no other). */
	public static function feed_url( array $atts ): string {
		$base = Host::defers( 'rest' ) ? '' : rest_url( Rest::NS . '/events' );
		$base = (string) apply_filters( 'ace_events_map_feed_url', $base, $atts );
		if ( '' === $base ) {
			return '';
		}
		$args = array_filter(
			array(
				'per_page' => max( 1, min( 50, (int) $atts['count'] ) ),
				'category' => sanitize_title( (string) $atts['category'] ),
				'area'     => sanitize_title( (string) $atts['area'] ),
			)
		);
		return add_query_arg( $args, $base );
	}

	public static function render( $atts = array() ): string {
		$atts = shortcode_atts( self::DEFAULTS, (array) $atts );
		$feed = self::feed_url( $atts );
		if ( '' === $feed ) {
			return '';
		}
		$height = preg_match( '/^\d{2,4}(px|vh|rem|em)$/', (string) $atts['height'] ) ? $atts['height'] : self::DEFAULTS['height'];
		$tiles  = (array) apply_filters(
			'ace_events_map_tiles',
			array(
				'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
				'max_zoom'    => 19,
			)
		);
		wp_enqueue_style( 'ace-events-map' );
		wp_enqueue_script( 'ace-events-map' );
		$config = array(
			'feed'        => $feed,
			'tiles'       => (string) ( $tiles['url'] ?? '' ),
			'attribution' => wp_kses( (string) ( $tiles['attribution'] ?? '' ), array( 'a' => array( 'href' => array() ) ) ),
			'maxZoom'     => (int) ( $tiles['max_zoom'] ?? 19 ),
			'empty'       => __( 'No upcoming events with a mapped venue.', 'ace-events' ),
			'failed'      => __( 'The map could not load events just now.', 'ace-events' ),
			'more'        => __( 'Details', 'ace-events' ),
		);
		$html = sprintf(
			'<div class="ace-events-map" data-ace-events-map="%2$s" role="region" aria-label="%3$s"><div class="ace-events-map__canvas" style="height:%1$s"></div><p class="ace-events-map__status" aria-live="polite">%4$s</p></div>',
			esc_attr( $height ),
			esc_attr( (string) wp_json_encode( $config ) ),
			esc_attr__( 'Map of upcoming events', 'ace-events' ),
			esc_html__( 'Loading the map…', 'ace-events' )
		);
		return (string) apply_filters( 'ace_events_map_html', $html, $atts );
	}
}
