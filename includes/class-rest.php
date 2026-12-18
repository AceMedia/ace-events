<?php
/**
 * A read-only events feed for other sites and apps: GET ace-events/v1/events and
 * ace-events/v1/events/<id>. Published events only, no sign-in needed, nothing private.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Rest {

	const NS = 'ace-events/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'list_events' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
					'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 50 ),
					'from'     => array( 'type' => 'string', 'format' => 'date', 'description' => 'Earliest date (Y-m-d); default today.' ),
					'to'       => array( 'type' => 'string', 'format' => 'date', 'description' => 'Latest start date (Y-m-d).' ),
					'category' => array( 'type' => 'string', 'description' => 'Category slug.' ),
					'area'     => array( 'type' => 'string', 'description' => 'Area slug.' ),
					'venue'    => array( 'type' => 'integer', 'description' => 'Venue (location) ID.' ),
					'search'   => array( 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/events/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_event' ),
				'permission_callback' => '__return_true',
				'args'                => array( 'id' => array( 'type' => 'integer' ) ),
			)
		);
	}

	/** Query arguments for a feed request; hosts can adjust them with `ace_events_rest_query_args`. */
	public static function query_args( \WP_REST_Request $req ): array {
		$from = (string) $req['from'];
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : wp_date( 'Y-m-d' );
		$meta = array(
			'relation' => 'OR',
			array( 'key' => 'ace_events_start_date', 'value' => $from, 'compare' => '>=', 'type' => 'DATE' ),
			array( 'key' => 'ace_events_end_date', 'value' => $from, 'compare' => '>=', 'type' => 'DATE' ),
		);
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $req['to'] ) ) {
			$meta = array( 'relation' => 'AND', $meta, array( 'key' => 'ace_events_start_date', 'value' => (string) $req['to'], 'compare' => '<=', 'type' => 'DATE' ) );
		}
		if ( $req['venue'] ) {
			$meta = array( 'relation' => 'AND', $meta, array( 'key' => 'ace_events_venue_id', 'value' => (int) $req['venue'] ) );
		}
		$args = array(
			'post_type'      => 'ace_event',
			'post_status'    => 'publish',
			'posts_per_page' => (int) $req['per_page'],
			'paged'          => (int) $req['page'],
			'meta_query'     => array( 'ace_start' => array( 'key' => 'ace_events_start_date', 'type' => 'DATE' ), $meta ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'orderby'        => array( 'ace_start' => 'ASC', 'ID' => 'ASC' ),
			'has_password'   => false,
		);
		$tax = array();
		foreach ( array( 'category' => 'ace_event_category', 'area' => 'ace_event_area' ) as $param => $taxonomy ) {
			if ( $req[ $param ] && taxonomy_exists( $taxonomy ) ) {
				$tax[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => sanitize_title( (string) $req[ $param ] ) );
			}
		}
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( $req['search'] ) {
			$args['s'] = sanitize_text_field( (string) $req['search'] );
		}
		return (array) apply_filters( 'ace_events_rest_query_args', $args, $req );
	}

	public static function list_events( \WP_REST_Request $req ) {
		if ( ! post_type_exists( 'ace_event' ) ) {
			return new \WP_Error( 'ace_events_no_events', __( 'Events are not available.', 'ace-events' ), array( 'status' => 404 ) );
		}
		$q     = new \WP_Query( self::query_args( $req ) );
		$items = array_map( array( __CLASS__, 'item' ), $q->posts );
		$res   = rest_ensure_response( $items );
		$res->header( 'X-WP-Total', (string) (int) $q->found_posts );
		$res->header( 'X-WP-TotalPages', (string) (int) $q->max_num_pages );
		return $res;
	}

	public static function get_event( \WP_REST_Request $req ) {
		$post = get_post( (int) $req['id'] );
		if ( ! $post || 'ace_event' !== $post->post_type || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return new \WP_Error( 'ace_events_not_found', __( 'Event not found.', 'ace-events' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::item( $post ) );
	}

	/** One event as public data; hosts can add or remove fields with `ace_events_rest_item`. */
	public static function item( $post ): array {
		$post = get_post( $post );
		$id   = $post->ID;
		$m    = static function ( $key ) use ( $id ) {
			return (string) get_post_meta( $id, 'ace_events_' . $key, true );
		};
		$venue = null;
		$vid   = (int) get_post_meta( $id, 'ace_events_venue_id', true );
		$vpost = $vid ? get_post( $vid ) : null;
		if ( $vpost && 'publish' === $vpost->post_status ) {
			$geo   = get_post_meta( $vid, 'ace_events_geo', true );
			$venue = array(
				'id'      => $vid,
				'name'    => get_the_title( $vpost ),
				'address' => (string) get_post_meta( $vid, 'ace_events_address', true ),
				'lat'     => is_array( $geo ) && isset( $geo['lat'] ) ? (float) $geo['lat'] : null,
				'lng'     => is_array( $geo ) && isset( $geo['lng'] ) ? (float) $geo['lng'] : null,
				'url'     => get_permalink( $vpost ),
			);
		} elseif ( '' !== $m( 'venue' ) || '' !== $m( 'address' ) ) {
			$venue = array( 'id' => null, 'name' => $m( 'venue' ), 'address' => $m( 'address' ), 'lat' => null, 'lng' => null, 'url' => null );
		}
		$terms = static function ( $taxonomy ) use ( $id ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				return array();
			}
			$list = get_the_terms( $id, $taxonomy );
			return is_array( $list ) ? array_map( static function ( $t ) {
				return array( 'slug' => $t->slug, 'name' => $t->name );
			}, $list ) : array();
		};
		$image = get_post_thumbnail_id( $id );
		$item  = array(
			'id'         => $id,
			'title'      => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'url'        => get_permalink( $post ),
			'summary'    => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'start_date' => $m( 'start_date' ),
			'start_time' => $m( 'start_time' ),
			'end_date'   => $m( 'end_date' ),
			'end_time'   => $m( 'end_time' ),
			'status'     => $m( 'event_status' ),
			'online'     => (bool) get_post_meta( $id, 'ace_events_online', true ),
			'venue'      => $venue,
			'categories' => $terms( 'ace_event_category' ),
			'areas'      => $terms( 'ace_event_area' ),
			'tickets'    => '' === $m( 'ticket_url' ) ? null : array( 'url' => $m( 'ticket_url' ), 'price_from' => $m( 'price_from' ) ),
			'image'      => $image ? wp_get_attachment_image_url( $image, 'large' ) : null,
			'modified'   => get_post_modified_time( 'c', true, $post ),
		);
		return (array) apply_filters( 'ace_events_rest_item', $item, $post );
	}
}
