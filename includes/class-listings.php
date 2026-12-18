<?php
/**
 * Event listings: a grid of upcoming or past events with an ItemList (JSON-LD), page links
 * and an empty message. Used for the events archive, category and area archives, and
 * anywhere a block (`ace-events/list`) or shortcode (`[ace_events_list]`) is placed.
 *
 * Everything runs through one context array (`$ctx`): the attributes, the time scope, the
 * page, then the query arguments and the query itself. Each stage has a filter, so add-ons
 * and host sites can narrow the query, swap the results, replace the cards or add sections.
 *
 * Order of work: `ace_events_list_context`, `ace_events_list_start` action, query arguments
 * (time scope, then `ace_events_list_scope_args`, then the archive term and the ?category,
 * ?area and ?from filters with `ace_events_list_url_tax` and `ace_events_list_url_meta`, then
 * the period, then `ace_events_list_query_args`), the query, `ace_events_list_results`,
 * `ace_events_list_ready` action, the ItemList (`ace_events_list_schema`), the cards
 * (`ace_events_list_card`), page links (`ace_events_list_page_links`), then
 * `ace_events_list_parts` and `ace_events_list_html`.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Listings {

	const DEFAULTS = array(
		'count'     => 12,
		'heading'   => '',
		'intro'     => '',
		'when'      => '',
		'period'    => '',
		'ongoing'   => '',
		'since'     => '',
		'paginate'  => '',
		'pagevar'   => '',
		'showcount' => '',
		'columns'   => '',
		'empty'     => '',
		'category'  => '',
		'area'      => '',
	);

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register(): void {
		wp_register_style( 'ace-events-list', plugins_url( 'assets/list.css', ACE_EVENTS_FILE ), array(), ACE_EVENTS_VERSION );
		register_block_type(
			'ace-events/list',
			array(
				'api_version'     => 3,
				'title'           => __( 'Event list', 'ace-events' ),
				'category'        => 'widgets',
				'description'     => __( 'Upcoming or past events as a grid, with page links.', 'ace-events' ),
				'attributes'      => array(
					'count'   => array( 'type' => 'number', 'default' => 12 ),
					'when'    => array( 'type' => 'string', 'default' => '' ),
					'period'  => array( 'type' => 'string', 'default' => '' ),
					'heading' => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => static function ( $attributes ) {
					return self::render( (array) $attributes );
				},
			)
		);
		add_shortcode( 'ace_events_list', array( __CLASS__, 'shortcode' ) );
		if ( function_exists( 'register_block_template' ) ) {
			$content = '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group"><!-- wp:query-title {"type":"archive"} /--><!-- wp:term-description /--><!-- wp:ace-events/list {"count":12} /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
			register_block_template(
				'ace-events//archive-ace_event',
				array(
					'title'       => __( 'Events archive', 'ace-events' ),
					'description' => __( 'Lists upcoming events. A theme template for the events archive takes precedence.', 'ace-events' ),
					'content'     => $content,
				)
			);
			foreach ( array( 'ace_event_category', 'ace_event_area' ) as $tax ) {
				register_block_template(
					'ace-events//taxonomy-' . $tax,
					array(
						'title'       => 'ace_event_category' === $tax ? __( 'Event category', 'ace-events' ) : __( 'Event area', 'ace-events' ),
						'description' => __( 'Lists upcoming events in one term. A theme template takes precedence.', 'ace-events' ),
						'content'     => $content,
					)
				);
			}
		}
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		return self::render( shortcode_atts( self::DEFAULTS, (array) $atts, 'ace_events_list' ) );
	}

	/** Taxonomies whose archives list upcoming events, paged, unless `when` says otherwise. */
	public static function discovery_archive(): bool {
		$taxes = (array) apply_filters( 'ace_events_list_discovery_taxonomies', array( 'ace_event_category', 'ace_event_area' ) );
		return is_post_type_archive( 'ace_event' ) || ( $taxes && is_tax( $taxes ) );
	}

	/**
	 * A named period as a [from, to] pair of Y-m-d dates in the site's time zone; empty
	 * strings for no bound. Periods: today, tomorrow, weekend, week, nextweek, month, or a
	 * calendar month as YYYY-MM (the current month starts today).
	 */
	public static function window( string $period ): array {
		$tz    = wp_timezone();
		$now   = new \DateTime( 'now', $tz );
		$today = $now->format( 'Y-m-d' );
		switch ( $period ) {
			case 'today':
				return array( $today, $today );
			case 'tomorrow':
				$t = ( clone $now )->modify( '+1 day' )->format( 'Y-m-d' );
				return array( $t, $t );
			case 'weekend':
				$dow  = (int) $now->format( 'N' );
				$from = $dow >= 5 ? $today : ( clone $now )->modify( '+' . ( 5 - $dow ) . ' days' )->format( 'Y-m-d' );
				$to   = ( clone $now )->modify( 'sunday this week' )->format( 'Y-m-d' );
				return array( $from, max( $from, $to ) );
			case 'nextweek':
				return array( ( clone $now )->modify( 'monday next week' )->format( 'Y-m-d' ), ( clone $now )->modify( 'sunday next week' )->format( 'Y-m-d' ) );
			case 'week':
				return array( $today, ( clone $now )->modify( 'sunday this week' )->format( 'Y-m-d' ) );
			case 'month':
				return array( $today, ( clone $now )->modify( 'last day of this month' )->format( 'Y-m-d' ) );
		}
		if ( preg_match( '/^(20\d\d)-(0[1-9]|1[0-2])$/', $period, $m ) ) {
			$first = new \DateTime( $m[1] . '-' . $m[2] . '-01', $tz );
			$last  = ( clone $first )->modify( 'last day of this month' );
			$from  = $first->format( 'Y-m' ) === $now->format( 'Y-m' ) ? $today : $first->format( 'Y-m-d' );
			return array( $from, $last->format( 'Y-m-d' ) );
		}
		return array( '', '' );
	}

	/** The context for one list: attributes, time scope and page. */
	public static function context( array $atts ): array {
		$atts = array_merge( self::DEFAULTS, $atts );
		$when = in_array( $atts['when'], array( 'upcoming', 'past' ), true ) ? $atts['when'] : '';
		$ctx  = array(
			'atts'      => $atts,
			'when'      => $when,
			'paginate'  => filter_var( $atts['paginate'], FILTER_VALIDATE_BOOLEAN ),
			'pagevar'   => preg_match( '/^[a-z_]+$/', (string) $atts['pagevar'] ) ? $atts['pagevar'] : '',
			'showcount' => filter_var( $atts['showcount'], FILTER_VALIDATE_BOOLEAN ),
			'columns'   => in_array( (int) $atts['columns'], array( 2, 3, 4 ), true ) ? (int) $atts['columns'] : 0,
			'discovery' => self::discovery_archive(),
			'marker'    => '',
		);
		if ( $ctx['discovery'] && '' === $ctx['when'] ) {
			$ctx['when']     = 'upcoming';
			$ctx['paginate'] = true;
		}
		$ctx = (array) apply_filters( 'ace_events_list_context', $ctx );

		$pv          = $ctx['pagevar'];
		$ctx['paged'] = $pv
			? max( 1, isset( $_GET[ $pv ] ) ? absint( wp_unslash( $_GET[ $pv ] ) ) : 1 ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public page number.
			: max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		// A plain upcoming list is a complete "what's next": it never pages unless asked to.
		if ( 'upcoming' === $ctx['when'] && ! $ctx['paginate'] ) {
			$ctx['paged'] = 1;
		}
		return $ctx;
	}

	/** WP_Query arguments for a list context. */
	public static function query_args( array $ctx ): array {
		$atts  = $ctx['atts'];
		$today = current_time( 'Y-m-d' );
		$args  = array(
			'post_type'      => 'ace_event',
			'post_status'    => 'publish',
			'posts_per_page' => (int) $atts['count'],
			'paged'          => $ctx['paged'],
			'meta_key'       => 'ace_events_start_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- ordering by date.
			'orderby'        => 'meta_value',
			'order'          => 'DESC',
		);
		if ( 'upcoming' === $ctx['when'] ) {
			$starts = array( 'key' => 'ace_events_start_date', 'value' => $today, 'compare' => '>=' );
			// Ordered by start date, so anything already running leads the list.
			$args['meta_query'][] = filter_var( $atts['ongoing'], FILTER_VALIDATE_BOOLEAN )
				? array( 'relation' => 'OR', $starts, array( 'key' => 'ace_events_end_date', 'value' => $today, 'compare' => '>=' ) )
				: $starts;
			$args['order'] = 'ASC';
		} elseif ( 'past' === $ctx['when'] ) {
			$args['meta_query'][] = array( 'key' => 'ace_events_start_date', 'value' => $today, 'compare' => '<' );
			if ( absint( $atts['since'] ) ) {
				$args['meta_query'][] = array( 'key' => 'ace_events_start_date', 'value' => gmdate( 'Y-m-d', current_time( 'timestamp' ) - absint( $atts['since'] ) * DAY_IN_SECONDS ), 'compare' => '>=' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local days back.
			}
		}
		$args = (array) apply_filters( 'ace_events_list_scope_args', $args, $ctx );

		if ( is_tax() ) {
			$obj = get_queried_object();
			if ( $obj && isset( $obj->taxonomy, $obj->term_id ) ) {
				$args['tax_query'] = array( array( 'taxonomy' => $obj->taxonomy, 'field' => 'term_id', 'terms' => $obj->term_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			}
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public listing filters.
		$tax  = $args['tax_query'] ?? array();
		$cat  = isset( $_GET['category'] ) ? sanitize_title( wp_unslash( $_GET['category'] ) ) : sanitize_title( (string) $atts['category'] );
		$area = isset( $_GET['area'] ) ? sanitize_title( wp_unslash( $_GET['area'] ) ) : sanitize_title( (string) $atts['area'] );
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		// phpcs:enable
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $from ) ) {
			$from = '';
		}
		if ( $cat ) {
			$tax[] = array( 'taxonomy' => 'ace_event_category', 'field' => 'slug', 'terms' => $cat );
		}
		if ( $area ) {
			$tax[] = array( 'taxonomy' => 'ace_event_area', 'field' => 'slug', 'terms' => $area );
		}
		$tax = (array) apply_filters( 'ace_events_list_url_tax', $tax, $ctx );
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( $from ) {
			$args['meta_query'][] = array( 'key' => 'ace_events_start_date', 'value' => $from, 'compare' => '>=' );
		}
		$args = (array) apply_filters( 'ace_events_list_url_meta', $args, $ctx );

		list( $pf, $pt ) = self::window( (string) $atts['period'] );
		if ( $pf ) {
			$args['meta_query'][] = array( 'key' => 'ace_events_start_date', 'value' => $pf, 'compare' => '>=' );
			$args['meta_query'][] = array( 'key' => 'ace_events_start_date', 'value' => $pt, 'compare' => '<=' );
			$args['order']        = 'ASC';
		}
		return (array) apply_filters( 'ace_events_list_query_args', $args, $ctx );
	}

	/** A plain card: image, date, title and venue. */
	public static function card( \WP_Post $post ): string {
		$id    = $post->ID;
		$thumb = get_the_post_thumbnail_url( $id, 'medium_large' );
		$date  = Single::date_text( $id );
		$place = Single::place_text( $id );
		return '<a class="ace-gcard" href="' . esc_url( get_permalink( $id ) ) . '" data-event-id="' . (int) $id . '">'
			. '<span class="ace-gcard__media' . ( $thumb ? '' : ' ace-gcard__media--empty' ) . '"' . ( $thumb ? ' style="background-image:url(' . esc_url( $thumb ) . ')"' : '' ) . '></span>'
			. '<span class="ace-gcard__body">'
			. ( '' !== $date ? '<span class="ace-gcard__date">' . esc_html( $date ) . '</span>' : '' )
			. '<span class="ace-gcard__title">' . esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) . '</span>'
			. ( '' !== $place ? '<span class="ace-gcard__meta">' . esc_html( $place ) . '</span>' : '' )
			. '</span></a>';
	}

	/** ItemList data for the events shown, or an empty array. */
	public static function schema( array $ctx ): array {
		$q = $ctx['query'];
		if ( ! $q->have_posts() ) {
			return array();
		}
		$items = array();
		$pos   = 1;
		foreach ( $q->posts as $p ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $pos++,
				'url'      => get_permalink( $p ),
				'name'     => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		$kind = 'past' === $ctx['when'] ? 'previous' : 'upcoming';
		$url  = '';
		if ( is_tax() ) {
			$url = get_term_link( get_queried_object() );
			if ( is_wp_error( $url ) ) {
				$url = '';
			}
		} elseif ( is_post_type_archive( 'ace_event' ) ) {
			$url = get_post_type_archive_link( 'ace_event' );
		} elseif ( is_page() ) {
			$url = get_permalink( get_queried_object_id() );
		}
		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'@id'             => $url ? trailingslashit( $url ) . '#' . $kind . '-events' : home_url( '/#' . $kind . '-events' ),
			'name'            => $ctx['atts']['heading'] ? $ctx['atts']['heading'] : ( 'past' === $ctx['when'] ? __( 'Previous events', 'ace-events' ) : __( 'Upcoming events', 'ace-events' ) ),
			'itemListElement' => $items,
		);
	}

	/** Page links for a list, or an empty array. */
	public static function page_links( array $ctx ): array {
		$q = $ctx['query'];
		if ( ( 'upcoming' === $ctx['when'] && ! $ctx['paginate'] ) || $q->max_num_pages <= 1 ) {
			return array();
		}
		$total = (int) apply_filters( 'ace_events_list_max_pages', (int) $q->max_num_pages, $ctx );
		if ( $ctx['paged'] > $total ) {
			$total = 0;
		}
		$links = apply_filters( 'ace_events_list_page_links', null, $total, $ctx );
		if ( is_array( $links ) ) {
			return $links;
		}
		if ( $ctx['pagevar'] ) {
			$links = array();
			for ( $n = 1; $n <= $total; $n++ ) {
				$links[] = $n === $ctx['paged']
					? '<span aria-current="page" class="page-numbers current">' . $n . '</span>'
					: '<a class="page-numbers" href="' . esc_url( add_query_arg( $ctx['pagevar'], $n ) ) . '">' . $n . '</a>';
			}
			return $links;
		}
		return (array) paginate_links(
			array(
				'total'     => $total,
				'current'   => $ctx['paged'],
				'type'      => 'array',
				'prev_text' => '‹ ' . __( 'Previous', 'ace-events' ),
				'next_text' => __( 'Next', 'ace-events' ) . ' ›',
			)
		);
	}

	/** HTML for a list of events. See the file header for the order of work. */
	public static function render( array $atts = array() ): string {
		$ctx = self::context( $atts );
		do_action( 'ace_events_list_start', $ctx );
		if ( wp_style_is( 'ace-events-list', 'registered' ) ) {
			wp_enqueue_style( 'ace-events-list' );
		}

		$ctx['args']  = self::query_args( $ctx );
		$ctx['query'] = new \WP_Query( $ctx['args'] );
		$ctx          = (array) apply_filters( 'ace_events_list_results', $ctx );
		if ( empty( $ctx['query'] ) ) {
			return '';
		}
		$q = $ctx['query'];
		if ( 'hide' === $ctx['atts']['empty'] && ! $q->have_posts() ) {
			return '';
		}
		do_action( 'ace_events_list_ready', $ctx );

		$atts   = $ctx['atts'];
		$schema = (array) apply_filters( 'ace_events_list_schema', self::schema( $ctx ), $ctx );
		$count  = (int) $q->found_posts;
		$tag    = (string) apply_filters( 'ace_events_list_heading_tag', 'h2', $ctx );

		$parts = array(
			'open'          => '<section class="ace-grid-wrap' . ( $ctx['columns'] ? ' ace-grid-wrap--max' . $ctx['columns'] : '' ) . '">',
			'heading'       => '',
			'intro'         => $atts['intro'] ? '<p class="ace-grid-intro">' . esc_html( $atts['intro'] ) . '</p>' : '',
			'before_list'   => '',
			'schema'        => $schema ? wp_get_inline_script_tag( (string) wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), array( 'type' => 'application/ld+json' ) ) : '',
			'archive_open'  => '<div class="ace-archive" data-pt="events"' . ( $ctx['marker'] || $ctx['when'] ? ' data-when="' . esc_attr( $ctx['marker'] ? $ctx['marker'] : $ctx['when'] ) . '"' : '' ) . ' aria-busy="false">',
			'grid'          => '',
			'pagination'    => '',
			'after_list'    => '',
			'empty'         => '',
			'archive_close' => '</div>',
			'close'         => '</section>',
		);
		if ( $atts['heading'] ) {
			$parts['heading'] = '<' . tag_escape( $tag ) . ' class="ace-grid-heading">' . esc_html( $atts['heading'] )
				/* translators: %s: number of events. */
				. ( $ctx['showcount'] && $count ? ' <span class="ace-grid-count">' . esc_html( sprintf( _n( '%s event', '%s events', $count, 'ace-events' ), number_format_i18n( $count ) ) ) . '</span>' : '' )
				. '</' . tag_escape( $tag ) . '>';
		}
		if ( $q->have_posts() ) {
			$cards = '';
			foreach ( $q->posts as $p ) {
				$cards .= (string) apply_filters( 'ace_events_list_card', self::card( $p ), $p, $ctx );
			}
			$parts['grid'] = '<div class="ace-grid">' . $cards . '</div>';
			$links         = self::page_links( $ctx );
			if ( $links ) {
				$parts['pagination'] = '<nav class="ace-pagination">' . implode( '', $links ) . '</nav>';
			}
		} else {
			$text           = '' !== $atts['empty'] ? $atts['empty'] : (string) apply_filters( 'ace_events_list_empty_text', __( 'No events to show yet.', 'ace-events' ), $ctx );
			$parts['empty'] = '<p class="ace-empty">' . esc_html( $text ) . '</p>';
		}
		wp_reset_postdata();
		$parts = (array) apply_filters( 'ace_events_list_parts', $parts, $ctx );
		return (string) apply_filters( 'ace_events_list_html', implode( '', $parts ), $ctx );
	}
}
