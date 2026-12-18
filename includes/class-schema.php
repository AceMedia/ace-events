<?php
/**
 * schema.org Event data (JSON-LD) for single event pages.
 *
 * Ace Events prints one script tag in the page head. A site that collects schema into one graph
 * (an SEO plugin) can defer the 'schema' piece and pass `Schema::event_node()` to it instead.
 * Every part has a filter, so a host can keep its own pricing, address and extra properties:
 * `ace_events_schema_price`, `ace_events_schema_offer`, `ace_events_schema_place`,
 * `ace_events_schema_performers`, `ace_events_default_image`, `ace_events_currency` and,
 * last, `ace_events_schema_event` for the whole node.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public static function init(): void {
		add_action( 'wp_head', array( __CLASS__, 'print_event' ), 20 );
	}

	/** Print the Event node for the queried single event, if there is one. */
	public static function print_event(): void {
		$node = self::event_node();
		if ( $node ) {
			echo wp_get_inline_script_tag( (string) wp_json_encode( array( '@context' => 'https://schema.org' ) + $node, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ), array( 'type' => 'application/ld+json' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & hex-escaped, inside a core-built tag.
		}
	}

	/**
	 * The schema.org Event node (no @context) for an event, or the queried single event.
	 *
	 * @param int|array $id Event ID; any other value (such as a graph context array) means the queried event.
	 */
	public static function event_node( $id = 0 ): ?array {
		if ( ! is_int( $id ) || ! $id ) {
			if ( ! is_singular( 'ace_event' ) ) {
				return null;
			}
			$id = (int) get_queried_object_id();
		}
		if ( ! $id || 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
			return null;
		}
		$start = self::iso( get_post_meta( $id, 'ace_events_start_date', true ), get_post_meta( $id, 'ace_events_start_time', true ) );
		if ( ! $start ) {
			return null; // An event with no date is not a valid Event.
		}
		$url  = get_permalink( $id );
		$data = array(
			'@type'               => 'Event',
			'@id'                 => $url . '#event',
			'name'                => self::text( get_the_title( $id ) ),
			'startDate'           => $start,
			'endDate'             => self::end( $id ),
			'eventStatus'         => self::status( $id ),
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => $url,
		);

		$desc = self::description( $id );
		if ( $desc ) {
			$data['description'] = $desc;
		}
		$img = get_the_post_thumbnail_url( $id, 'large' ) ?: self::default_image();
		if ( $img ) {
			$data['image'] = array( $img );
		}

		$performers = (array) apply_filters( 'ace_events_schema_performers', self::performers( $id ), $id );
		if ( $performers ) {
			$data['performer'] = 1 === count( $performers ) ? $performers[0] : $performers;
		}

		if ( get_post_meta( $id, 'ace_events_online', true ) ) {
			$data['eventAttendanceMode'] = 'https://schema.org/OnlineEventAttendanceMode';
			$vurl = (string) ( get_post_meta( $id, 'ace_events_ticket_url', true ) ?: get_post_meta( $id, 'ace_events_source_url', true ) ?: $url );
			$data['location'] = array( '@type' => 'VirtualLocation', 'url' => esc_url_raw( $vurl ) );
		} else {
			$data['location'] = apply_filters( 'ace_events_schema_place', self::place( $id ), $id );
		}

		$offer = apply_filters( 'ace_events_schema_offer', self::offer( $id ), $id );
		if ( $offer ) {
			$data['offers'] = $offer;
		}

		return self::prune( (array) apply_filters( 'ace_events_schema_event', $data, $id ) );
	}

	/** Scheduled unless the event says otherwise: its status field, or a title that says so. */
	public static function status( int $id ): string {
		$flag  = strtolower( (string) get_post_meta( $id, 'ace_events_event_status', true ) );
		$title = strtolower( (string) get_the_title( $id ) );
		foreach ( array( 'cancelled' => '\bcancell?ed\b', 'postponed' => '\bpostponed\b', 'rescheduled' => '\brescheduled\b' ) as $word => $rx ) {
			if ( $flag === $word || preg_match( '/' . $rx . '/', $title ) ) {
				return 'https://schema.org/Event' . ucfirst( $word );
			}
		}
		return 'https://schema.org/EventScheduled';
	}

	/** Date (all-day) or date-time in the site's time zone, as ISO 8601. */
	public static function iso( $date, $time ): string {
		$date = trim( (string) $date );
		$time = trim( (string) $time );
		if ( '' === $date ) {
			return '';
		}
		try {
			$dt = new \DateTimeImmutable( $date . ( $time ? ' ' . $time : ' 00:00' ), wp_timezone() );
		} catch ( \Exception $e ) {
			return '';
		}
		return $time ? $dt->format( 'c' ) : $dt->format( 'Y-m-d' );
	}

	/** End from explicit finish details; a timed finish before the start runs past midnight. */
	public static function end( int $id ): string {
		$ed = trim( (string) get_post_meta( $id, 'ace_events_end_date', true ) );
		$et = trim( (string) get_post_meta( $id, 'ace_events_end_time', true ) );
		$sd = trim( (string) get_post_meta( $id, 'ace_events_start_date', true ) );
		$st = trim( (string) get_post_meta( $id, 'ace_events_start_time', true ) );
		if ( '' !== $ed ) {
			return self::iso( $ed, $et );
		}
		if ( '' === $et || '' === $sd ) {
			return '';
		}
		$finish = self::iso( $sd, $et );
		$start  = '' !== $st ? self::iso( $sd, $st ) : '';
		if ( '' !== $finish && '' !== $start && $finish < $start ) {
			return ( new \DateTimeImmutable( $finish ) )->setTimezone( wp_timezone() )->modify( '+1 day' )->format( 'c' );
		}
		return $finish;
	}

	private static function description( int $id ): string {
		$ex = get_the_excerpt( $id );
		if ( ! $ex ) {
			$ex = wp_strip_all_tags( get_post_field( 'post_content', $id ) );
		}
		$ex = html_entity_decode( trim( preg_replace( '/\s+/', ' ', $ex ) ), ENT_QUOTES, 'UTF-8' );
		return $ex ? wp_html_excerpt( $ex, 300, '…' ) : '';
	}

	/** The site icon, else the custom logo, so every event can show a thumbnail. */
	private static function default_image(): string {
		$img = get_site_icon_url( 1200 );
		if ( ! $img ) {
			$logo = get_theme_mod( 'custom_logo' );
			if ( $logo ) {
				$img = wp_get_attachment_image_url( $logo, 'full' );
			}
		}
		return (string) apply_filters( 'ace_events_default_image', $img ?: '' );
	}

	/** Performers from the performers taxonomy, each linked to its archive. */
	public static function performers( int $id ): array {
		$out   = array();
		$seen  = array();
		$terms = taxonomy_exists( 'ace_performer' ) ? get_the_terms( $id, 'ace_performer' ) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$name = self::text( $term->name );
			if ( '' === $name || isset( $seen[ strtolower( $name ) ] ) ) {
				continue;
			}
			$seen[ strtolower( $name ) ] = true;
			$link  = get_term_link( $term );
			$out[] = array( '@type' => 'PerformingGroup', 'name' => $name ) + ( is_wp_error( $link ) ? array() : array( 'url' => $link ) );
		}
		return $out;
	}

	/** Place from the linked venue, the event's own address and its map position. */
	public static function place( int $id ): ?array {
		$loc  = (int) get_post_meta( $id, 'ace_events_venue_id', true );
		$addr = trim( (string) get_post_meta( $id, 'ace_events_address', true ) );
		$name = '';
		$geo  = null;
		if ( $loc && 'publish' === get_post_status( $loc ) ) {
			$name     = self::text( get_the_title( $loc ) );
			$loc_addr = trim( (string) get_post_meta( $loc, 'ace_events_address', true ) );
			if ( '' === $addr || $addr === $loc_addr ) {
				$addr = $loc_addr;
				$geo  = get_post_meta( $loc, 'ace_events_geo', true );
			}
		}
		if ( ! is_array( $geo ) ) {
			$geo = get_post_meta( $id, 'ace_events_geo', true );
		}
		if ( '' === $name ) {
			$name = self::text( (string) get_post_meta( $id, 'ace_events_venue', true ) );
		}
		if ( '' === $name && '' !== $addr ) {
			$name = trim( (string) strtok( $addr, ',' ) );
		}
		$place = array( '@type' => 'Place', 'name' => $name );
		if ( $addr ) {
			$place['address'] = array( '@type' => 'PostalAddress', 'streetAddress' => $addr );
		}
		if ( is_array( $geo ) && ! empty( $geo['lat'] ) && ! empty( $geo['lng'] ) ) {
			$place['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $geo['lat'], 'longitude' => (float) $geo['lng'] );
		}
		return '' !== $name || isset( $place['address'] ) || isset( $place['geo'] ) ? $place : null;
	}

	/** Price as a number string ('0' when free), or null when unknown. */
	public static function price( int $id ): ?string {
		$price  = trim( (string) get_post_meta( $id, 'ace_events_price_from', true ) );
		$amount = null;
		if ( preg_match( '/^free(\s+entry)?$/iu', $price ) ) {
			$amount = '0';
		} elseif ( preg_match( '/^(?:from\s+)?\D{0,3}\s*([0-9]+(?:,[0-9]{3})*(?:\.[0-9]{1,2})?)(?=$|[^0-9.])/iu', $price, $m ) ) {
			$amount = str_replace( ',', '', $m[1] );
			$amount = (float) $amount > 0 ? $amount : '0';
		}
		$amount = apply_filters( 'ace_events_schema_price', $amount, $id );
		return null === $amount ? null : (string) $amount;
	}

	/** Offer from the ticket link and price; none once the event is over or cancelled. */
	public static function offer( int $id ): ?array {
		$url    = trim( (string) get_post_meta( $id, 'ace_events_ticket_url', true ) );
		$text   = trim( (string) get_post_meta( $id, 'ace_events_price_from', true ) );
		$amount = self::price( $id );
		if ( '' === $url && null === $amount ) {
			return null;
		}
		$last = self::end( $id ) ?: self::iso( get_post_meta( $id, 'ace_events_start_date', true ), '23:59' );
		if ( ( $last && strtotime( $last ) < time() ) || 'https://schema.org/EventCancelled' === self::status( $id ) ) {
			return null;
		}
		$offer = array( '@type' => 'Offer', 'url' => $url ?: get_permalink( $id ) );
		if ( false !== stripos( $text, 'sold out' ) ) {
			$offer['availability'] = 'https://schema.org/SoldOut';
		}
		if ( null !== $amount ) {
			$offer['price']         = $amount;
			$offer['priceCurrency'] = (string) apply_filters( 'ace_events_currency', 'GBP', $id );
		}
		return $offer;
	}

	private static function text( $s ): string {
		return html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
	}

	/** Drop empty values so the output stays lean. */
	public static function prune( array $arr ): array {
		foreach ( $arr as $k => $v ) {
			if ( is_array( $v ) ) {
				$v         = self::prune( $v );
				$arr[ $k ] = $v;
			}
			if ( '' === $v || null === $v || array() === $v ) {
				unset( $arr[ $k ] );
			}
		}
		return $arr;
	}
}
