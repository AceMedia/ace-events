<?php
/**
 * iCalendar (RFC 5545) feeds for upcoming events.
 *
 * /feeds/events.ics               all upcoming events (?category=, ?area=, ?venue= narrow it)
 * /feeds/event-<id>.ics           one event
 * /feeds/category-<slug>.ics      one event category
 * /feeds/area-<slug>.ics          one area
 * /feeds/performer-<slug>.ics     one performer
 * /feeds/venue-<id>.ics           one venue or organiser
 *
 * Times are written in UTC, converted from the site time zone; events with no start time are
 * all-day. Hosts can add feed kinds (`ace_events_ical_routes`, `ace_events_ical_feed`) and adjust
 * queries, names and each event through the filters documented on each method.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Ical {

	/** Most events one feed will hold. */
	const LIMIT = 200;

	/** Content lines are folded at this many octets (RFC 5545 allows 75). */
	const FOLD = 73;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrites' ), 5 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		// Before the canonical redirect, so /feeds/x.ics is never sent to a trailing slash.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_output' ), 1 );
		add_filter( 'redirect_canonical', static function ( $redirect ) {
			return get_query_var( 'ace_ics' ) ? false : $redirect;
		} );
	}

	/** @return array<string,array{0:string,1:string}> Kind => [ regex, query ], in rule order. */
	public static function routes(): array {
		$routes = array(
			'events'    => array( '^feeds/events\.ics/?$', 'index.php?ace_ics=events' ),
			'single'    => array( '^feeds/event-([0-9]+)\.ics/?$', 'index.php?ace_ics=single&ace_ics_id=$matches[1]' ),
			'category'  => array( '^feeds/category-([a-z0-9-]+)\.ics/?$', 'index.php?ace_ics=category&ace_ics_slug=$matches[1]' ),
			'area'      => array( '^feeds/area-([a-z0-9-]+)\.ics/?$', 'index.php?ace_ics=area&ace_ics_slug=$matches[1]' ),
			'performer' => array( '^feeds/performer-([a-z0-9-]+)\.ics/?$', 'index.php?ace_ics=performer&ace_ics_slug=$matches[1]' ),
			'venue'     => array( '^feeds/venue-([0-9]+)\.ics/?$', 'index.php?ace_ics=venue&ace_ics_id=$matches[1]' ),
		);
		return (array) apply_filters( 'ace_events_ical_routes', $routes );
	}

	public static function rewrites(): void {
		foreach ( self::routes() as $route ) {
			add_rewrite_rule( $route[0], $route[1], 'top' );
		}
	}

	public static function query_vars( array $vars ): array {
		$vars[] = 'ace_ics';
		$vars[] = 'ace_ics_id';
		$vars[] = 'ace_ics_slug';
		return $vars;
	}

	/** Feed URL for a kind and key. */
	public static function url( string $kind, $key = '' ): string {
		$map = array( 'single' => 'event-', 'category' => 'category-', 'area' => 'area-', 'performer' => 'performer-', 'venue' => 'venue-' );
		if ( empty( $map[ $kind ] ) ) {
			return home_url( '/feeds/events.ics' );
		}
		return home_url( '/feeds/' . $map[ $kind ] . $key . '.ics' );
	}

	/** The webcal:// twin of a feed URL, so a tap subscribes instead of downloading. */
	public static function webcal( string $url ): string {
		return (string) preg_replace( '#^https?://#i', 'webcal://', $url );
	}

	public static function site_name(): string {
		return (string) apply_filters( 'ace_events_calendar_name', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	}

	public static function maybe_output(): void {
		$kind = (string) get_query_var( 'ace_ics' );
		if ( '' === $kind ) {
			return;
		}
		$feed = apply_filters( 'ace_events_ical_feed', null, $kind );
		if ( ! is_array( $feed ) ) {
			$feed = self::feed( $kind );
		}
		if ( null === $feed['ids'] ) {
			nocache_headers();
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Not found';
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		$file = (string) apply_filters( 'ace_events_ical_filename', sanitize_title( self::site_name() ) . '.ics', $kind );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $file ) . '"' );
		echo self::build( $feed['ids'], $feed['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- iCalendar, escaped per RFC 5545.
		exit;
	}

	/**
	 * The events and calendar name for a built-in feed kind. An unknown term or place gives an
	 * empty calendar (subscribers keep working); a missing single event gives ids null (404).
	 *
	 * @return array{ids: int[]|null, name: string}
	 */
	public static function feed( string $kind ): array {
		$site = self::site_name();
		$ids  = array();
		$name = $site;

		if ( 'single' === $kind ) {
			$id = (int) get_query_var( 'ace_ics_id' );
			if ( ! self::is_exportable( $id ) ) {
				return array( 'ids' => null, 'name' => $site );
			}
			return array( 'ids' => array( $id ), 'name' => (string) get_the_title( $id ) ?: $site );
		}

		if ( in_array( $kind, array( 'category', 'area', 'performer' ), true ) ) {
			$tax  = array( 'category' => 'ace_event_category', 'area' => 'ace_event_area', 'performer' => 'ace_performer' )[ $kind ];
			$slug = sanitize_title( (string) get_query_var( 'ace_ics_slug' ) );
			$term = $slug ? get_term_by( 'slug', $slug, $tax ) : null;
			if ( $term ) {
				$ids  = self::upcoming_ids( $kind, array( 'tax_query' => array( array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => $slug ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				$name = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) . ' - ' . $site;
			}
		} elseif ( 'venue' === $kind ) {
			$pid  = (int) get_query_var( 'ace_ics_id' );
			$type = $pid ? get_post_type( $pid ) : '';
			if ( 'ace_venue' === $type ) {
				$ids = self::upcoming_ids( $kind, array( 'meta_query' => array( array( 'key' => 'ace_events_venue_id', 'value' => $pid, 'compare' => '=', 'type' => 'NUMERIC' ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			} elseif ( 'ace_organiser' === $type ) {
				// business_ids is a serialised list of integers: match the ";i:<id>;" member.
				$ids = self::upcoming_ids( $kind, array( 'meta_query' => array( array( 'key' => 'ace_events_organiser_ids', 'value' => ':' . $pid . ';', 'compare' => 'LIKE' ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
			if ( 'ace_venue' === $type || 'ace_organiser' === $type ) {
				$name = html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) . ' - ' . $site;
			}
		} else {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only filters.
			$extra = array();
			$cat   = ! empty( $_GET['category'] ) ? sanitize_title( wp_unslash( $_GET['category'] ) ) : '';
			$area  = ! empty( $_GET['area'] ) ? sanitize_title( wp_unslash( $_GET['area'] ) ) : '';
			if ( $cat ) {
				$extra['tax_query'][] = array( 'taxonomy' => 'ace_event_category', 'field' => 'slug', 'terms' => $cat ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
			if ( $area ) {
				$extra['tax_query'][] = array( 'taxonomy' => 'ace_event_area', 'field' => 'slug', 'terms' => $area ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
			if ( ! empty( $_GET['venue'] ) ) {
				$extra['meta_query'][] = array( 'key' => 'ace_events_venue_id', 'value' => absint( $_GET['venue'] ), 'compare' => '=', 'type' => 'NUMERIC' ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
			// phpcs:enable
			$ids = self::upcoming_ids( 'events', $extra );
			if ( $cat ) {
				$name = ucwords( str_replace( '-', ' ', $cat ) ) . ' - ' . $site;
			} elseif ( $area ) {
				/* translators: 1: area name, 2: site name. */
				$name = sprintf( __( "What's on in %1\$s - %2\$s", 'ace-events' ), ucwords( str_replace( '-', ' ', $area ) ), $site );
			}
		}
		return array( 'ids' => $ids, 'name' => (string) apply_filters( 'ace_events_ical_calendar_name', $name, $kind ) );
	}

	/** Only a published, unprotected event may be exported on its own. */
	public static function is_exportable( int $id ): bool {
		return $id > 0 && 'ace_event' === get_post_type( $id ) && 'publish' === get_post_status( $id ) && ! post_password_required( $id );
	}

	/**
	 * Published events starting today or later, soonest first.
	 *
	 * @param string $kind  Feed kind, passed to `ace_events_ical_query_args`.
	 * @param array  $extra Extra `meta_query` clauses and/or a `tax_query`.
	 * @return int[]
	 */
	public static function upcoming_ids( string $kind = 'events', array $extra = array() ): array {
		$args = array(
			'post_type'      => 'ace_event',
			'post_status'    => 'publish',
			'posts_per_page' => self::LIMIT,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'ace_events_start_date', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array( array( 'key' => 'ace_events_start_date', 'value' => current_time( 'Y-m-d' ), 'compare' => '>=', 'type' => 'DATE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( ! empty( $extra['meta_query'] ) ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['meta_query'] = array_merge( $args['meta_query'], $extra['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		if ( ! empty( $extra['tax_query'] ) ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['tax_query'] = $extra['tax_query']; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return get_posts( apply_filters( 'ace_events_ical_query_args', $args, $kind ) );
	}

	/** Build a VCALENDAR document for the given event IDs. */
	public static function build( array $ids, string $calname ): string {
		$tz     = wp_timezone();
		$utc    = new \DateTimeZone( 'UTC' );
		$now    = gmdate( 'Ymd\THis\Z' );
		$domain = (string) apply_filters( 'ace_events_ical_uid_domain', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$decode = (bool) apply_filters( 'ace_events_ical_decode_text', true );
		$out    = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:' . apply_filters( 'ace_events_ical_prodid', '-//' . self::site_name() . '//EN' ),
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::esc( $calname ),
			'X-WR-TIMEZONE:' . $tz->getName(),
		);
		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$date = (string) get_post_meta( $id, 'ace_events_start_date', true );
			if ( ! $date ) {
				continue;
			}
			$st    = (string) get_post_meta( $id, 'ace_events_start_time', true );
			$ed    = (string) get_post_meta( $id, 'ace_events_end_date', true ) ?: $date;
			$et    = (string) get_post_meta( $id, 'ace_events_end_time', true );
			$lines = array( 'BEGIN:VEVENT', 'UID:event-' . $id . '@' . $domain, 'DTSTAMP:' . $now );
			try {
				if ( $st ) {
					$s = new \DateTime( $date . ' ' . $st, $tz );
					$e = new \DateTime( $ed . ' ' . ( $et ?: $st ), $tz );
					if ( ! $et ) {
						$e->modify( '+2 hours' );
					}
					$lines[] = 'DTSTART:' . $s->setTimezone( $utc )->format( 'Ymd\THis\Z' );
					$lines[] = 'DTEND:' . $e->setTimezone( $utc )->format( 'Ymd\THis\Z' );
				} else {
					$s       = new \DateTime( $date, $tz );
					$e       = ( new \DateTime( $ed, $tz ) )->modify( '+1 day' );
					$lines[] = 'DTSTART;VALUE=DATE:' . $s->format( 'Ymd' );
					$lines[] = 'DTEND;VALUE=DATE:' . $e->format( 'Ymd' );
				}
			} catch ( \Exception $ex ) {
				continue;
			}
			$url  = (string) get_permalink( $id );
			$loc  = (string) apply_filters( 'ace_events_ical_location', self::location( $id ), $id );
			$tkt  = (string) apply_filters( 'ace_events_ical_ticket_url', (string) get_post_meta( $id, 'ace_events_ticket_url', true ), $id );
			$desc = trim( wp_strip_all_tags( get_the_excerpt( $id ) ) );
			if ( $decode ) {
				$desc = html_entity_decode( $desc, ENT_QUOTES, 'UTF-8' );
			}
			$desc = '' !== $desc ? $desc . "\n\n" . $url : $url;
			if ( '' !== $tkt ) {
				/* translators: %s: ticket or information link. */
				$desc .= "\n" . sprintf( __( 'Tickets / more info: %s', 'ace-events' ), $tkt );
			}
			$desc = (string) apply_filters( 'ace_events_ical_description', $desc, $id, $tkt );

			$lines[] = 'SUMMARY:' . self::esc( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $loc ) {
				$lines[] = 'LOCATION:' . self::esc( $loc );
			}
			$lines[] = 'DESCRIPTION:' . self::esc( $desc );
			$lines[] = 'URL:' . self::esc( $url );
			$lines[] = 'STATUS:' . apply_filters( 'ace_events_ical_status', self::status( $id ), $id );
			$mod     = get_post_modified_time( 'U', true, $id );
			if ( $mod ) {
				$lines[] = 'LAST-MODIFIED:' . gmdate( 'Ymd\THis\Z', (int) $mod );
			}
			$lines[] = 'END:VEVENT';
			$out     = array_merge( $out, (array) apply_filters( 'ace_events_ical_vevent', $lines, $id ) );
		}
		$out[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $out ) ) . "\r\n";
	}

	/** CONFIRMED, TENTATIVE (postponed) or CANCELLED, from event_status or a "cancelled" title. */
	public static function status( int $id ): string {
		$flag = strtolower( (string) get_post_meta( $id, 'ace_events_event_status', true ) );
		if ( 'cancelled' === $flag || 'canceled' === $flag || preg_match( '/\bcancell?ed\b/i', (string) get_the_title( $id ) ) ) {
			return 'CANCELLED';
		}
		return 'postponed' === $flag ? 'TENTATIVE' : 'CONFIRMED';
	}

	/** "Online", or the venue name and address (without repeating a name the address holds). */
	public static function location( int $id ): string {
		if ( get_post_meta( $id, 'ace_events_online', true ) ) {
			return 'Online';
		}
		$venue = (string) get_post_meta( $id, 'ace_events_venue', true );
		$addr  = (string) get_post_meta( $id, 'ace_events_address', true );
		if ( '' === $venue && '' === $addr ) {
			$place = (int) get_post_meta( $id, 'ace_events_venue_id', true );
			if ( $place ) {
				$venue = html_entity_decode( get_the_title( $place ), ENT_QUOTES, 'UTF-8' );
				$addr  = (string) get_post_meta( $place, 'ace_events_address', true );
			}
		}
		if ( $venue && false !== stripos( $addr, $venue ) ) {
			return $addr;
		}
		return trim( $venue . ( $venue && $addr ? ', ' : '' ) . $addr );
	}

	/** Escape a TEXT value (RFC 5545 3.3.11). */
	public static function esc( $s ): string {
		$s = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\;', '\\,' ), (string) $s );
		return str_replace( array( "\r\n", "\n", "\r" ), '\\n', $s );
	}

	/** Fold a content line without splitting a UTF-8 character. */
	public static function fold( string $line ): string {
		if ( strlen( $line ) <= self::FOLD ) {
			return $line;
		}
		$out = '';
		$len = 0;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			$bytes = strlen( $char );
			if ( $len + $bytes > self::FOLD ) {
				$out .= "\r\n ";
				$len  = 1;
			}
			$out .= $char;
			$len += $bytes;
		}
		return $out;
	}
}
