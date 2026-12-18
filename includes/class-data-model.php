<?php
/**
 * Data model: events, venues (locations) and organisers (businesses), their taxonomies and meta.
 *
 * Post types (ace_event, ace_venue, ace_organiser), taxonomies and meta keys carry the plugin's
 * prefix. Public addresses keep plain words: /events/, /venues/, /organisers/ and the REST bases. Labels, rewrite
 * bases and any other registration arguments can be changed with the
 * `ace_events_post_type_args` and `ace_events_taxonomy_args` filters.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Data_Model {

	/** Capability type shared by every listing, so members can manage their own listings only. */
	const CAP_TYPE = array( 'ace_events_listing', 'ace_events_listings' );

	public static function init_types(): void {
		$priority = (int) apply_filters( 'ace_events_init_priority', 5, 'model' );
		add_action( 'init', array( __CLASS__, 'register_post_types' ), $priority );
		add_action( 'init', array( __CLASS__, 'register_taxonomies' ), $priority );
	}

	public static function init_meta(): void {
		add_action( 'init', array( __CLASS__, 'register_meta' ), (int) apply_filters( 'ace_events_init_priority', 5, 'meta' ) );
	}

	/** @return array<string,array> Post type => registration arguments. */
	public static function post_types(): array {
		$base = array(
			'public'          => true,
			'show_in_rest'    => true,
			'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'author' ),
			'capability_type' => self::CAP_TYPE,
			'map_meta_cap'    => true,
		);
		return array(
			'ace_event'     => $base + array(
				'labels'      => self::labels( __( 'Events', 'ace-events' ), __( 'Event', 'ace-events' ) ),
				'has_archive' => 'events',
				'rest_base'   => 'events',
				'rewrite'     => array( 'slug' => 'events', 'with_front' => false ),
				'menu_icon'   => 'dashicons-calendar-alt',
			),
			'ace_venue'  => $base + array(
				'labels'      => self::labels( __( 'Venues', 'ace-events' ), __( 'Venue', 'ace-events' ) ),
				'has_archive' => 'venues',
				'rest_base'   => 'venues',
				'rewrite'     => array( 'slug' => 'venues', 'with_front' => false ),
				'menu_icon'   => 'dashicons-location',
			),
			'ace_organiser' => $base + array(
				'labels'      => self::labels( __( 'Organisers', 'ace-events' ), __( 'Organiser', 'ace-events' ) ),
				'has_archive' => 'organisers',
				'rest_base'   => 'organisers',
				'rewrite'     => array( 'slug' => 'organisers', 'with_front' => false ),
				'menu_icon'   => 'dashicons-groups',
			),
		);
	}

	/** @return array<string,array> Taxonomy => [ object types, arguments ]. */
	public static function taxonomies(): array {
		$assign = array( 'assign_terms' => 'edit_ace_events_listings' );
		return array(
			'ace_event_category'    => array( array( 'ace_event' ), array(
				'labels'       => self::labels( __( 'Event categories', 'ace-events' ), __( 'Event category', 'ace-events' ) ),
				'hierarchical' => true,
				'capabilities' => $assign,
				'rewrite'      => array( 'slug' => 'event-category', 'with_front' => false ),
			) ),
			'ace_event_area'       => array( array( 'ace_event', 'ace_organiser', 'ace_venue' ), array(
				'labels'       => self::labels( __( 'Areas', 'ace-events' ), __( 'Area', 'ace-events' ) ),
				'hierarchical' => true,
				'capabilities' => $assign,
				'rewrite'      => array( 'slug' => 'area', 'with_front' => false ),
			) ),
			'ace_performer'          => array( array( 'ace_event' ), array(
				'labels'  => self::labels( __( 'Performers', 'ace-events' ), __( 'Performer', 'ace-events' ) ),
				'rewrite' => array( 'slug' => 'performers', 'with_front' => false ),
			) ),
			'ace_venue_type'          => array( array( 'ace_venue', 'ace_organiser' ), array(
				'labels'  => self::labels( __( 'Venue types', 'ace-events' ), __( 'Venue type', 'ace-events' ) ),
				'rewrite' => array( 'slug' => 'venue-type', 'with_front' => false ),
			) ),
			'ace_organiser_category' => array( array( 'ace_organiser' ), array(
				'labels'       => self::labels( __( 'Organiser categories', 'ace-events' ), __( 'Organiser category', 'ace-events' ) ),
				'hierarchical' => true,
				'rewrite'      => array( 'slug' => 'organiser-category', 'with_front' => false ),
			) ),
		);
	}

	public static function register_post_types(): void {
		self::register( array_keys( self::post_types() ) );
	}

	public static function register_taxonomies(): void {
		self::register( array_keys( self::taxonomies() ) );
	}

	/**
	 * Register the named post types and taxonomies, in the order given.
	 *
	 * A host that registers its own types at fixed points (host mode, piece 'model') calls this
	 * from those points, so rewrite rules and admin menus keep their order. Unknown names are skipped.
	 *
	 * @param string[] $names Post type or taxonomy names.
	 */
	public static function register( array $names ): void {
		$types = self::post_types();
		$taxes = self::taxonomies();
		foreach ( $names as $name ) {
			if ( isset( $types[ $name ] ) ) {
				register_post_type( $name, apply_filters( 'ace_events_post_type_args', $types[ $name ], $name ) );
			} elseif ( isset( $taxes[ $name ] ) ) {
				list( $objects, $args ) = $taxes[ $name ];
				$args = $args + array( 'public' => true, 'show_in_rest' => true, 'show_admin_column' => true );
				register_taxonomy( $name, $objects, apply_filters( 'ace_events_taxonomy_args', $args, $name ) );
			}
		}
	}

	/** @return array<string,array<string,string>> Post type => meta key => type. */
	public static function meta_keys(): array {
		return array(
			'ace_event'     => array(
				'ace_events_start_date'      => 'string',  // Y-m-d, site time zone.
				'ace_events_start_time'      => 'string',  // H:i, empty for all-day.
				'ace_events_end_date'        => 'string',
				'ace_events_end_time'        => 'string',
				'ace_events_venue_id'     => 'integer',
				'ace_events_venue'           => 'string',  // Free-text venue name when no location is linked.
				'ace_events_address'         => 'string',
				'ace_events_geo'    => 'geo',
				'ace_events_online'   => 'boolean',
				'ace_events_organiser_ids'    => 'ids',
				'ace_events_ticket_url'      => 'url',
				'ace_events_ticket_provider' => 'string',
				'ace_events_price_from'      => 'string',
				'ace_events_event_status'    => 'string',  // '', cancelled, postponed, rescheduled, sold-out.
				'ace_events_source_url'      => 'url',
			),
			'ace_venue'  => array(
				'ace_events_address'      => 'string',
				'ace_events_geo' => 'geo',
				'ace_events_website'      => 'url',
			),
			'ace_organiser' => array(
				'ace_events_venue_ids' => 'ids',
				'ace_events_website'      => 'url',
			),
		);
	}

	public static function register_meta(): void {
		foreach ( self::meta_keys() as $type => $keys ) {
			foreach ( $keys as $key => $kind ) {
				$args = self::meta_args( $kind ) + array(
					'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				);
				$args = apply_filters( 'ace_events_meta_args', $args, $key, $type );
				if ( is_array( $args ) ) { // Return false from the filter to leave a key unregistered.
					register_post_meta( $type, $key, $args );
				}
			}
		}
	}

	private static function meta_args( string $kind ): array {
		switch ( $kind ) {
			case 'geo':
				return array( 'single' => true, 'type' => 'object', 'show_in_rest' => array( 'schema' => array(
					'type'       => 'object',
					'properties' => array(
						'lat'     => array( 'type' => 'number' ),
						'lng'     => array( 'type' => 'number' ),
						'address' => array( 'type' => 'string' ),
					),
					// Keep extra keys (accuracy, source and so on) a site may store alongside.
					'additionalProperties' => true,
				) ) );
			case 'ids':
				return array( 'single' => true, 'type' => 'array', 'show_in_rest' => array( 'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				) ) );
			case 'url':
				return array( 'single' => true, 'type' => 'string', 'show_in_rest' => true, 'sanitize_callback' => 'esc_url_raw' );
			default:
				return array( 'single' => true, 'type' => $kind, 'show_in_rest' => true );
		}
	}

	/** Give administrators and editors every listing capability. Run on activation. */
	public static function grant_caps(): void {
		$caps = array( 'edit_ace_events_listings', 'edit_others_ace_events_listings', 'publish_ace_events_listings', 'read_private_ace_events_listings',
			'delete_ace_events_listings', 'delete_others_ace_events_listings', 'delete_published_ace_events_listings', 'delete_private_ace_events_listings',
			'edit_published_ace_events_listings', 'edit_private_ace_events_listings' );
		foreach ( array( 'administrator', 'editor' ) as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( $caps as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	private static function labels( string $plural, string $singular ): array {
		return array(
			'name'          => $plural,
			'singular_name' => $singular,
			'add_new_item'  => sprintf( /* translators: %s: singular name. */ __( 'Add %s', 'ace-events' ), $singular ),
			'edit_item'     => sprintf( /* translators: %s: singular name. */ __( 'Edit %s', 'ace-events' ), $singular ),
			'all_items'     => sprintf( /* translators: %s: plural name. */ __( 'All %s', 'ace-events' ), $plural ),
		);
	}
}
