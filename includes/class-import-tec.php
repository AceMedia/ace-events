<?php
/**
 * Copy events, venues, organisers and categories across from The Events Calendar.
 *
 * Reads the other plugin's rows straight from the database, so it works with that plugin
 * active or switched off, and never changes or deletes them. Each copy remembers where it
 * came from, so running it again only brings over what is new.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

class Import_Tec {

	const SOURCE = '_ace_events_tec_id';
	const TERM   = '_ace_events_tec_term';
	const BATCH  = 100;

	/** @var array<string,string> Their post type => ours. */
	const TYPES = array(
		'tribe_venue'     => 'ace_venue',
		'tribe_organizer' => 'ace_organiser',
		'tribe_events'    => 'ace_event',
	);

	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_importer' ) );
		add_action( 'admin_post_ace_events_import_tec', array( __CLASS__, 'handle' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_links' ), 1 );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'ace-events import-tec', array( __CLASS__, 'cli' ) );
		}
	}

	/** Anything to bring over at all? */
	public static function has_source(): bool {
		return array_sum( self::counts() ) > 0;
	}

	/**
	 * How many of each are there, and how many are already across.
	 *
	 * @return array<string,int> Their post type => total, plus "<type>_done".
	 */
	public static function counts(): array {
		global $wpdb;
		$in  = implode( ',', array_fill( 0, count( self::STATUSES ), '%s' ) );
		$out = array();
		foreach ( array_keys( self::TYPES ) as $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only %s placeholders.
			$out[ $type ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ($in)", array_merge( array( $type ), self::STATUSES ) ) );
			$out[ $type . '_done' ] = count( self::map( $type ) );
		}
		return $out;
	}

	/**
	 * Their ID => our ID for everything already brought over from one post type.
	 *
	 * @return array<int,int>
	 */
	public static function map( string $type ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value AS theirs, pm.post_id AS ours FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s", self::SOURCE, self::TYPES[ $type ] ) );
		$map  = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row->theirs ] = (int) $row->ours;
		}
		return $map;
	}

	/**
	 * Bring over up to $limit items: venues first, then organisers, then events.
	 *
	 * @return array{done:int,left:int,skipped:array<int,string>}
	 */
	public static function run( int $limit = self::BATCH ): array {
		global $wpdb;
		$done    = 0;
		$skipped = array();
		$in      = implode( ',', array_fill( 0, count( self::STATUSES ), '%s' ) );
		$failed  = (array) get_option( 'ace_events_tec_skipped', array() );
		self::copy_terms();
		foreach ( array_keys( self::TYPES ) as $type ) {
			$have = self::map( $type );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only %s placeholders.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ($in) ORDER BY ID", array_merge( array( $type ), self::STATUSES ) ) );
			foreach ( array_map( 'intval', $ids ) as $id ) {
				if ( isset( $have[ $id ] ) || isset( $failed[ $id ] ) ) {
					continue;
				}
				if ( $done >= $limit ) {
					break 2;
				}
				$new = self::copy_post( $id, $type );
				if ( is_wp_error( $new ) ) {
					$skipped[ $id ] = $new->get_error_message();
					$failed[ $id ]  = $new->get_error_message();
					update_option( 'ace_events_tec_skipped', $failed, false );
				}
				++$done;
			}
		}
		$left = 0;
		$c    = self::counts();
		foreach ( array_keys( self::TYPES ) as $type ) {
			$left += max( 0, $c[ $type ] - $c[ $type . '_done' ] );
		}
		$left = max( 0, $left - count( $failed ) );
		return array( 'done' => $done, 'left' => $left, 'skipped' => $skipped );
	}

	/** @return int|\WP_Error Our new post ID. */
	private static function copy_post( int $id, string $type ) {
		$src = get_post( $id );
		if ( ! $src ) {
			return new \WP_Error( 'missing', __( 'Not found.', 'ace-events' ) );
		}
		$m   = static function ( string $key ) use ( $id ): string {
			return trim( (string) get_post_meta( $id, $key, true ) );
		};
		$new = wp_insert_post(
			wp_slash(
				array(
					'post_type'     => self::TYPES[ $type ],
					'post_title'    => $src->post_title,
					'post_content'  => $src->post_content,
					'post_excerpt'  => $src->post_excerpt,
					'post_status'   => $src->post_status,
					'post_author'   => (int) $src->post_author,
					'post_date'     => $src->post_date,
					'post_date_gmt' => $src->post_date_gmt,
					'post_name'     => $src->post_name,
					'post_password' => $src->post_password,
				)
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		update_post_meta( $new, self::SOURCE, $id );
		$thumb = (int) get_post_thumbnail_id( $id );
		if ( $thumb ) {
			set_post_thumbnail( $new, $thumb );
		}

		if ( 'tribe_venue' === $type ) {
			$region  = $m( '_VenueStateProvince' ) ?: ( $m( '_VenueState' ) ?: $m( '_VenueProvince' ) );
			$address = implode( ', ', array_filter( array( $m( '_VenueAddress' ), $m( '_VenueCity' ), $region, $m( '_VenueZip' ), $m( '_VenueCountry' ) ) ) );
			self::set( $new, 'ace_events_address', $address );
			self::set( $new, 'ace_events_website', esc_url_raw( $m( '_VenueURL' ) ) );
			$lat = $m( '_VenueLat' );
			$lng = $m( '_VenueLng' );
			if ( is_numeric( $lat ) && is_numeric( $lng ) && ( (float) $lat || (float) $lng ) ) {
				update_post_meta( $new, 'ace_events_geo', array( 'lat' => (float) $lat, 'lng' => (float) $lng, 'address' => $address ) );
			}
		} elseif ( 'tribe_organizer' === $type ) {
			self::set( $new, 'ace_events_website', esc_url_raw( $m( '_OrganizerWebsite' ) ) );
		} else {
			self::copy_event_meta( $id, (int) $new );
		}
		self::copy_post_terms( $id, (int) $new );

		/** Fires after one item comes over from The Events Calendar, for extra fields. */
		do_action( 'ace_events_imported_tec', (int) $new, $id, $type );
		return (int) $new;
	}

	private static function copy_event_meta( int $id, int $new ): void {
		$m      = static function ( string $key ) use ( $id ): string {
			return trim( (string) get_post_meta( $id, $key, true ) );
		};
		$all    = in_array( strtolower( $m( '_EventAllDay' ) ), array( 'yes', '1', 'true' ), true );
		$start  = self::local( $m( '_EventStartDate' ), $m( '_EventStartDateUTC' ), $all );
		$end    = self::local( $m( '_EventEndDate' ), $m( '_EventEndDateUTC' ), $all );
		if ( $start ) {
			self::set( $new, 'ace_events_start_date', $start->format( 'Y-m-d' ) );
			self::set( $new, 'ace_events_start_time', $all ? '' : $start->format( 'H:i' ) );
		}
		if ( $end ) {
			self::set( $new, 'ace_events_end_date', $end->format( 'Y-m-d' ) );
			self::set( $new, 'ace_events_end_time', $all ? '' : $end->format( 'H:i' ) );
		}

		$venues = self::map( 'tribe_venue' );
		$venue  = (int) $m( '_EventVenueID' );
		if ( isset( $venues[ $venue ] ) ) {
			update_post_meta( $new, 'ace_events_venue_id', $venues[ $venue ] );
		}
		$orgs = self::map( 'tribe_organizer' );
		$ids  = array();
		foreach ( (array) get_post_meta( $id, '_EventOrganizerID', false ) as $org ) {
			if ( isset( $orgs[ (int) $org ] ) ) {
				$ids[] = $orgs[ (int) $org ];
			}
		}
		if ( $ids ) {
			update_post_meta( $new, 'ace_events_organiser_ids', array_values( array_unique( $ids ) ) );
		}

		self::set( $new, 'ace_events_price_from', $m( '_EventCost' ) );
		self::set( $new, 'ace_events_ticket_url', esc_url_raw( $m( '_EventURL' ) ) );
		if ( 'yes' === strtolower( $m( '_tribe_events_is_virtual' ) ) || 'yes' === strtolower( $m( '_EventIsVirtual' ) ) ) {
			update_post_meta( $new, 'ace_events_online', true );
		}
		$status = strtolower( $m( '_tribe_events_status' ) );
		if ( in_array( $status, array( 'canceled', 'cancelled' ), true ) ) {
			update_post_meta( $new, 'ace_events_event_status', 'cancelled' );
		} elseif ( 'postponed' === $status ) {
			update_post_meta( $new, 'ace_events_event_status', 'postponed' );
		}
	}

	/**
	 * Their stored time as a time in this site's zone. The UTC copy wins when there is one,
	 * so an event saved in another zone still lands at the right hour here.
	 */
	private static function local( string $local, string $utc, bool $all_day ): ?\DateTimeImmutable {
		$zone = wp_timezone();
		try {
			if ( ! $all_day && '' !== $utc ) {
				return ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone );
			}
			return '' !== $local ? new \DateTimeImmutable( $local, $zone ) : null;
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/** Event categories, keeping names, slugs, descriptions and the tree. */
	private static function copy_terms(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.description, tt.parent FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY tt.parent, t.term_id", 'tribe_events_cat' ) );
		$map  = self::term_map();
		$todo = (array) $rows;
		for ( $pass = 0; $todo && $pass < 10; $pass++ ) {
			$later = array();
			foreach ( $todo as $row ) {
				if ( isset( $map[ (int) $row->term_id ] ) ) {
					continue;
				}
				$parent = (int) $row->parent;
				if ( $parent && ! isset( $map[ $parent ] ) ) {
					$later[] = $row;
					continue;
				}
				$found = get_term_by( 'slug', $row->slug, 'ace_event_category' );
				$made  = $found ? array( 'term_id' => $found->term_id ) : wp_insert_term( $row->name, 'ace_event_category', array(
					'slug'        => $row->slug,
					'description' => $row->description,
					'parent'      => $parent ? $map[ $parent ] : 0,
				) );
				if ( ! is_wp_error( $made ) ) {
					update_term_meta( (int) $made['term_id'], self::TERM, (int) $row->term_id );
					$map[ (int) $row->term_id ] = (int) $made['term_id'];
				}
			}
			$todo = $later;
		}
	}

	/** @return array<int,int> Their term ID => ours. */
	private static function term_map(): array {
		$map = array();
		foreach ( get_terms( array( 'taxonomy' => 'ace_event_category', 'hide_empty' => false, 'meta_key' => self::TERM ) ) as $term ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-off import.
			$map[ (int) get_term_meta( $term->term_id, self::TERM, true ) ] = (int) $term->term_id;
		}
		return $map;
	}

	private static function copy_post_terms( int $id, int $new ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$theirs = $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = %s", $id, 'tribe_events_cat' ) );
		if ( ! $theirs ) {
			return;
		}
		$map  = self::term_map();
		$ours = array();
		foreach ( $theirs as $term ) {
			if ( isset( $map[ (int) $term ] ) ) {
				$ours[] = $map[ (int) $term ];
			}
		}
		if ( $ours ) {
			wp_set_object_terms( $new, $ours, 'ace_event_category' );
		}
	}

	private static function set( int $post, string $key, string $value ): void {
		if ( '' !== $value ) {
			update_post_meta( $post, $key, $value );
		}
	}

	/** Old /event/slug/ links land on the new page once The Events Calendar is off. */
	public static function redirect_old_links(): void {
		if ( ! is_404() || post_type_exists( 'tribe_events' ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$base = trim( (string) apply_filters( 'ace_events_tec_old_base', 'event' ), '/' );
		if ( ! preg_match( '#(?:^|/)' . preg_quote( $base, '#' ) . '/([^/]+)(?:/[0-9-]+)?$#', $path, $hit ) ) {
			return;
		}
		$found = get_posts(
			array(
				'post_type'      => 'ace_event',
				'name'           => sanitize_title( $hit[1] ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only on a 404.
			)
		);
		if ( $found ) {
			wp_safe_redirect( get_permalink( $found[0] ), 301 );
			exit;
		}
	}

	/** List it under Tools, Import, beside the other importers. */
	public static function register_importer(): void {
		if ( function_exists( 'register_importer' ) && defined( 'WP_LOAD_IMPORTERS' ) ) {
			register_importer( 'ace-events-tec', __( 'The Events Calendar', 'ace-events' ), __( 'Copy events, venues, organisers and categories into Ace Events.', 'ace-events' ), array( __CLASS__, 'page' ) );
		}
	}

	public static function menu(): void {
		add_management_page(
			__( 'Import from The Events Calendar', 'ace-events' ),
			__( 'Events Calendar import', 'ace-events' ),
			'manage_options',
			'ace-events-import-tec',
			array( __CLASS__, 'page' )
		);
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c     = self::counts();
		$names = array(
			'tribe_events'    => __( 'Events', 'ace-events' ),
			'tribe_venue'     => __( 'Venues', 'ace-events' ),
			'tribe_organizer' => __( 'Organisers', 'ace-events' ),
		);
		$left  = 0;
		echo '<div class="wrap"><h1>' . esc_html__( 'Import from The Events Calendar', 'ace-events' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after our own redirect.
		$note = isset( $_GET['imported'] ) ? absint( $_GET['imported'] ) : null;
		if ( null !== $note ) {
			/* translators: %d: number of items. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( 'Brought over %d item.', 'Brought over %d items.', $note, 'ace-events' ), $note ) ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Moving over from The Events Calendar? This copies your events, venues, organisers and event categories into Ace Events, with their images, dates, prices and links.', 'ace-events' ) . '</p>';
		echo '<p>' . esc_html__( 'Nothing in The Events Calendar gets changed or deleted, so you can switch back whenever you like. Run it as often as you want: it only brings over what is not already here.', 'ace-events' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:32rem"><thead><tr><th>' . esc_html__( 'Type', 'ace-events' ) . '</th><th>' . esc_html__( 'Found', 'ace-events' ) . '</th><th>' . esc_html__( 'Already here', 'ace-events' ) . '</th></tr></thead><tbody>';
		foreach ( $names as $type => $label ) {
			$left += max( 0, $c[ $type ] - $c[ $type . '_done' ] );
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( number_format_i18n( $c[ $type ] ) ) . '</td><td>' . esc_html( number_format_i18n( $c[ $type . '_done' ] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( ! $left ) {
			echo '<p><strong>' . esc_html( $c['tribe_events'] ? __( 'All done. Everything is across.', 'ace-events' ) : __( 'No Events Calendar content found on this site.', 'ace-events' ) ) . '</strong></p>';
			if ( $c['tribe_events'] ) {
				echo '<p>' . esc_html__( 'Happy with it? Switch off The Events Calendar. Old event links redirect to the new pages for you.', 'ace-events' ) . '</p>';
			}
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'ace_events_import_tec' );
			echo '<input type="hidden" name="action" value="ace_events_import_tec">';
			/* translators: %d: number of items. */
			submit_button( sprintf( _n( 'Bring over %d item', 'Bring over %d items', $left, 'ace-events' ), $left ) );
			echo '<p class="description">' . esc_html__( 'Big calendars go across in batches. Keep clicking until it says all done.', 'ace-events' ) . '</p></form>';
		}
		echo '<p class="description">' . esc_html__( 'Recurring events come across as the separate dates that already exist as posts. Tickets, RSVPs and tags stay in their own plugins.', 'ace-events' ) . '</p></div>';
	}

	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ace-events' ), 403 );
		}
		check_admin_referer( 'ace_events_import_tec' );
		$result = self::run();
		wp_safe_redirect( add_query_arg( 'imported', $result['done'], admin_url( 'tools.php?page=ace-events-import-tec' ) ) );
		exit;
	}

	/**
	 * Copy events, venues, organisers and categories across from The Events Calendar.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Count what would come over and stop.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Named arguments.
	 */
	public static function cli( $args, $assoc ): void {
		$c = self::counts();
		foreach ( array_keys( self::TYPES ) as $type ) {
			\WP_CLI::log( sprintf( '%s: %d found, %d already here', $type, $c[ $type ], $c[ $type . '_done' ] ) );
		}
		if ( ! empty( $assoc['dry-run'] ) ) {
			return;
		}
		$total = 0;
		do {
			$r      = self::run();
			$total += $r['done'];
			foreach ( $r['skipped'] as $id => $why ) {
				\WP_CLI::warning( sprintf( 'Skipped %d: %s', $id, $why ) );
			}
		} while ( $r['done'] && $r['left'] );
		\WP_CLI::success( sprintf( 'Brought over %d item(s).', $total ) );
	}
}
