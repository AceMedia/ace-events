<?php
/**
 * The single event page: a layout of header (date, title, venue), story (description) and a
 * details column, with a filter at every point so add-ons and host sites can add sections.
 *
 * Sites without their own template get a block (`ace-events/single`) and, on WordPress 6.7 and
 * later, a plugin template for single events that a theme template still overrides. A host that
 * already has a page defers the 'single' piece (no block, template or styles) and can call
 * `Single::render()` from its own template, filling the slots below.
 *
 * Order of work, so assets and shared state are touched in a stable order:
 * `ace_events_single_start` action, date, venue, description, `ace_events_single_prepare`
 * action, then the slots in page order: `cover`, `header_start`, `after_date`, `after_title`, `header_end`, `story_start`,
 * `story_end`, `aside`, `after_grid` (each the filter `ace_events_single_<slot>`, given the
 * HTML so far for that slot and the event ID), and finally `ace_events_single_html`.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Single {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'ace_events_single_aside', array( __CLASS__, 'details' ), 5, 2 );
		add_action( 'ace_events_single_start', array( __CLASS__, 'enqueue' ) );
	}

	public static function register(): void {
		wp_register_style( 'ace-events-single', plugins_url( 'assets/single.css', ACE_EVENTS_FILE ), array(), ACE_EVENTS_VERSION );
		register_block_type(
			'ace-events/single',
			array(
				'api_version'     => 3,
				'title'           => __( 'Event details', 'ace-events' ),
				'category'        => 'theme',
				'description'     => __( 'The current event: date, title, venue, description and details.', 'ace-events' ),
				'render_callback' => static function () {
					return self::render();
				},
			)
		);
		if ( function_exists( 'register_block_template' ) ) {
			register_block_template(
				'ace-events//single-ace_event',
				array(
					'title'       => __( 'Single event', 'ace-events' ),
					'description' => __( 'Shows one event. A theme template for single events takes precedence.', 'ace-events' ),
					'post_types'  => array( 'ace_event' ),
					'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group"><!-- wp:ace-events/single /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
				)
			);
		}
	}

	public static function enqueue(): void {
		wp_enqueue_style( 'ace-events-single' );
	}

	/**
	 * HTML for an event page, or for the queried single event.
	 *
	 * @param int $id Event ID; 0 for the queried event.
	 */
	public static function render( int $id = 0 ): string {
		if ( ! $id ) {
			if ( ! is_singular( 'ace_event' ) ) {
				return '';
			}
			$id = (int) get_queried_object_id();
		}
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		do_action( 'ace_events_single_start', $id );

		$date  = (string) apply_filters( 'ace_events_single_date', self::date_text( $id ), $id );
		$place = (string) apply_filters( 'ace_events_single_place', self::place_text( $id ), $id );
		$raw   = (string) get_post_field( 'post_content', $id );
		$desc  = has_blocks( $raw ) ? do_blocks( $raw ) : wpautop( do_shortcode( $raw ) );
		$desc  = (string) apply_filters( 'ace_events_single_description', $desc, $id );

		do_action( 'ace_events_single_prepare', $id );

		$classes = (array) apply_filters( 'ace_events_single_classes', array( 'ace-single-event' ), $id );
		$slot    = static function ( string $name ) use ( $id ): string {
			return (string) apply_filters( 'ace_events_single_' . $name, '', $id );
		};
		$header  = (string) apply_filters( 'ace_events_single_header_class', 'ace-single-event__header', $id );

		$html  = '<article class="' . esc_attr( implode( ' ', $classes ) ) . '" data-event="' . (int) $id . '">';
		$cover = $slot( 'cover' );
		if ( '' === $cover && has_post_thumbnail( $id ) && apply_filters( 'ace_events_single_show_image', true, $id ) ) {
			$cover = '<figure class="ace-single-event__cover">' . get_the_post_thumbnail(
				$id,
				'large',
				array(
					'alt'           => '',
					'loading'       => false,
					'fetchpriority' => 'high',
					'sizes'         => '(max-width: 1200px) 100vw, 1200px',
				)
			) . '</figure>';
		}
		$html .= $cover;
		$html .= '<header class="' . esc_attr( $header ) . '">';
		$html .= $slot( 'header_start' );
		if ( '' !== $date ) {
			$html .= '<p class="ace-single-event__date">' . esc_html( $date ) . '</p>';
		}
		$html .= $slot( 'after_date' );
		$html .= '<h1>' . esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) . '</h1>';
		$html .= $slot( 'after_title' );
		if ( '' !== $place ) {
			$html .= '<p class="ace-single-event__place"><span class="dashicons dashicons-location" aria-hidden="true"></span>' . esc_html( $place ) . '</p>';
		}
		$html .= $slot( 'header_end' );
		$html .= '</header><div class="ace-single-event__grid"><div class="ace-single-event__story">';
		$html .= $slot( 'story_start' );
		if ( '' !== $desc ) {
			$html .= '<section class="ace-single-event__description">' . $desc . '</section>';
		}
		$html .= $slot( 'story_end' );
		$html .= '</div>';
		$html .= $slot( 'aside' );
		$html .= '</div>';
		$html .= $slot( 'after_grid' );
		$html .= '</article>';

		return (string) apply_filters( 'ace_events_single_html', $html, $id );
	}

	/** "Date · time" in the site's formats, with the finish time when there is one. */
	public static function date_text( int $id ): string {
		$date = (string) get_post_meta( $id, 'ace_events_start_date', true );
		$time = (string) get_post_meta( $id, 'ace_events_start_time', true );
		if ( '' === $date ) {
			return '';
		}
		$ts   = strtotime( trim( $date . ' ' . $time ) );
		$text = $ts ? date_i18n( get_option( 'date_format' ) . ( $time ? ' · ' . get_option( 'time_format' ) : '' ), $ts ) : $date;
		$end  = trim( (string) get_post_meta( $id, 'ace_events_end_time', true ) );
		if ( '' === $end ) {
			return $text;
		}
		$end_ts = strtotime( $date . ' ' . $end );
		return $text . ' - ' . ( $end_ts ? date_i18n( get_option( 'time_format' ), $end_ts ) : $end );
	}

	/** The linked venue's name, else the event's own address. */
	public static function place_text( int $id ): string {
		$loc = (int) get_post_meta( $id, 'ace_events_venue_id', true );
		if ( $loc && 'publish' === get_post_status( $loc ) ) {
			return html_entity_decode( get_the_title( $loc ), ENT_QUOTES, 'UTF-8' );
		}
		return trim( (string) get_post_meta( $id, 'ace_events_address', true ) );
	}

	/** Default details column: when, where, price, tickets and calendar links. */
	public static function details( string $html, int $id ): string {
		$rows  = array();
		$when  = self::date_text( $id );
		$place = self::place_text( $id );
		$price = trim( (string) get_post_meta( $id, 'ace_events_price_from', true ) );
		if ( '' !== $when ) {
			$rows[] = array( __( 'When', 'ace-events' ), esc_html( $when ) );
		}
		if ( '' !== $place ) {
			$loc   = (int) get_post_meta( $id, 'ace_events_venue_id', true );
			$text  = esc_html( $place );
			$rows[] = array( __( 'Where', 'ace-events' ), $loc && 'publish' === get_post_status( $loc ) ? '<a href="' . esc_url( get_permalink( $loc ) ) . '">' . $text . '</a>' : $text );
		}
		if ( '' !== $price ) {
			$rows[] = array( __( 'Price', 'ace-events' ), esc_html( $price ) );
		}
		$out = '<aside class="ace-single-event__details"><dl>';
		foreach ( $rows as $row ) {
			$out .= '<dt>' . esc_html( $row[0] ) . '</dt><dd>' . $row[1] . '</dd>';
		}
		$out .= '</dl>';
		$tickets = (string) get_post_meta( $id, 'ace_events_ticket_url', true );
		if ( '' !== $tickets ) {
			$out .= '<p><a class="ace-single-event__tickets wp-element-button" href="' . esc_url( $tickets ) . '" rel="noopener">' . esc_html__( 'Tickets and information', 'ace-events' ) . '</a></p>';
		}
		if ( ! Host::defers( 'ical' ) ) {
			$out .= '<p><a class="ace-single-event__calendar" href="' . esc_url( Ical::url( 'single', $id ) ) . '">' . esc_html__( 'Add to calendar', 'ace-events' ) . '</a></p>';
		}
		return $html . $out . '</aside>';
	}
}
