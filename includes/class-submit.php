<?php
/**
 * Public event submission: a form anyone can fill in without an account. Each submission is
 * saved as a pending event for an editor to review, guarded by a nonce, a hidden honeypot field,
 * a minimum fill-in time and an hourly limit per visitor, and announced to the site by email.
 *
 * Use the `[ace_events_submit]` shortcode or the `ace-events/submit` block.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Submit {

	const ACTION      = 'ace_events_submit';
	const HONEYPOT    = 'ace_events_website';
	const MIN_SECONDS = 4;
	const PER_HOUR    = 5;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'handle' ) );
	}

	public static function register(): void {
		wp_register_style( 'ace-events-submit', ACE_EVENTS_URL . 'assets/submit.css', array(), ACE_EVENTS_VERSION );
		add_shortcode( 'ace_events_submit', array( __CLASS__, 'shortcode' ) );
		register_block_type(
			'ace-events/submit',
			array(
				'api_version'     => 3,
				'title'           => __( 'Event submission form', 'ace-events' ),
				'category'        => 'widgets',
				'render_callback' => static function () {
					return self::form();
				},
			)
		);
	}

	/** @param array|string $atts Shortcode attributes (unused). */
	public static function shortcode( $atts = array() ): string {
		unset( $atts );
		return self::form();
	}

	/** Field definitions, filterable: name => [ label, type, required ]. */
	public static function fields(): array {
		$fields = array(
			'title'       => array( __( 'Event name', 'ace-events' ), 'text', true ),
			'start_date'  => array( __( 'Date', 'ace-events' ), 'date', true ),
			'start_time'  => array( __( 'Start time', 'ace-events' ), 'time', false ),
			'venue'       => array( __( 'Venue and address', 'ace-events' ), 'text', true ),
			'description' => array( __( 'About the event', 'ace-events' ), 'textarea', true ),
			'ticket_url'  => array( __( 'Tickets or more information (web address)', 'ace-events' ), 'url', false ),
			'name'        => array( __( 'Your name', 'ace-events' ), 'text', false ),
			'email'       => array( __( 'Your email', 'ace-events' ), 'email', true ),
		);
		return (array) apply_filters( 'ace_events_submit_fields', $fields );
	}

	/** The form, or a thank-you / error notice after a submission. */
	public static function form(): string {
		if ( ! post_type_exists( 'ace_event' ) ) {
			return '';
		}
		// Read-only status flags set by our own redirect; nothing is changed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['ace_events_submitted'] ) ? sanitize_key( wp_unslash( $_GET['ace_events_submitted'] ) ) : '';
		$notice = '';
		if ( 'ok' === $status ) {
			$notice = '<p class="ace-events-submit__notice is-success" role="status">' . esc_html__( 'Thank you. Your event has been sent and will appear once it has been checked.', 'ace-events' ) . '</p>';
		} elseif ( '' !== $status ) {
			$notice = '<p class="ace-events-submit__notice is-error" role="alert">' . esc_html( self::error_text( $status ) ) . '</p>';
		}

		wp_enqueue_style( 'ace-events-submit' );
		$html  = '<form class="ace-events-submit" method="post" action="">';
		$html .= wp_nonce_field( self::ACTION, '_ace_events_nonce', true, false );
		$html .= '<input type="hidden" name="ace_events_action" value="' . esc_attr( self::ACTION ) . '">';
		$html .= '<input type="hidden" name="ace_events_t" value="' . esc_attr( self::stamp( time() ) ) . '">';
		$html .= '<p class="ace-events-submit__trap" aria-hidden="true" style="position:absolute;left:-9999px"><label>' . esc_html__( 'Leave this empty', 'ace-events' ) . ' <input type="text" name="' . esc_attr( self::HONEYPOT ) . '" tabindex="-1" autocomplete="off"></label></p>';
		foreach ( self::fields() as $name => $field ) {
			list( $label, $type, $required ) = array_pad( (array) $field, 3, false );
			$id    = 'ace-events-' . sanitize_html_class( $name );
			$req   = $required ? ' required' : '';
			$html .= '<p class="ace-events-submit__field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( $required ? ' <span aria-hidden="true">*</span>' : '' ) . '</label> ';
			if ( 'textarea' === $type ) {
				$html .= '<textarea id="' . esc_attr( $id ) . '" name="ace_events[' . esc_attr( $name ) . ']" rows="6"' . $req . '></textarea>';
			} else {
				$html .= '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="ace_events[' . esc_attr( $name ) . ']"' . $req . '>';
			}
			$html .= '</p>';
		}
		$html .= '<p><button type="submit">' . esc_html__( 'Send event', 'ace-events' ) . '</button></p></form>';
		return (string) apply_filters( 'ace_events_submit_form', $notice . $html );
	}

	public static function error_text( string $code ): string {
		$texts = array(
			'missing' => __( 'Please fill in every required field.', 'ace-events' ),
			'date'    => __( 'Please give a valid date that has not already passed.', 'ace-events' ),
			'email'   => __( 'Please give a valid email address.', 'ace-events' ),
			'limit'   => __( 'Too many submissions from you just now. Please try again later.', 'ace-events' ),
		);
		return $texts[ $code ] ?? __( 'Sorry, that did not go through. Please try again.', 'ace-events' );
	}

	/** Handle a posted form, then redirect back to the page it came from. */
	public static function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
		if ( ! isset( $_POST['ace_events_action'] ) || self::ACTION !== $_POST['ace_events_action'] || ! post_type_exists( 'ace_event' ) ) {
			return;
		}
		$result = self::process( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		// The form posts to its own page, so wp_get_referer() (which drops a referer equal to the
		// current address) would send everyone home. Take the raw referer and keep it on this site.
		$back   = wp_validate_redirect( (string) wp_get_raw_referer(), home_url( '/' ) );
		$back   = remove_query_arg( 'ace_events_submitted', $back );
		wp_safe_redirect( add_query_arg( 'ace_events_submitted', is_int( $result ) ? 'ok' : $result, $back ), 303 );
		exit;
	}

	/**
	 * Check and save one submission.
	 *
	 * @param array $data Unslashed form data.
	 * @return int|string The pending event's ID, or an error code ('nonce', 'spam', 'missing', 'date', 'email', 'limit', 'save').
	 */
	public static function process( array $data, ?int $now = null ) {
		$now = $now ?? time();
		if ( ! wp_verify_nonce( (string) ( $data['_ace_events_nonce'] ?? '' ), self::ACTION ) ) {
			return 'nonce';
		}
		$started = self::unstamp( (string) ( $data['ace_events_t'] ?? '' ) );
		if ( '' !== trim( (string) ( $data[ self::HONEYPOT ] ?? '' ) ) || ! $started || $now - $started < self::MIN_SECONDS ) {
			return 'spam';
		}
		$in     = is_array( $data['ace_events'] ?? null ) ? $data['ace_events'] : array();
		$clean  = array();
		foreach ( self::fields() as $name => $field ) {
			$raw = is_scalar( $in[ $name ] ?? null ) ? (string) $in[ $name ] : '';
			$type = $field[1] ?? 'text';
			if ( 'textarea' === $type ) {
				$value = sanitize_textarea_field( $raw );
			} elseif ( 'url' === $type ) {
				$value = esc_url_raw( trim( $raw ), array( 'http', 'https' ) );
			} elseif ( 'email' === $type ) {
				$value = sanitize_email( $raw );
			} else {
				$value = sanitize_text_field( $raw );
			}
			if ( ! empty( $field[2] ) && '' === $value ) {
				return 'email' === $type && '' !== trim( $raw ) ? 'email' : 'missing';
			}
			$clean[ $name ] = $value;
		}
		if ( isset( $clean['email'] ) && '' !== $clean['email'] && ! is_email( $clean['email'] ) ) {
			return 'email';
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) ( $clean['start_date'] ?? '' ), wp_timezone() );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $clean['start_date'] || $clean['start_date'] < wp_date( 'Y-m-d', $now ) ) {
			return 'date';
		}
		if ( isset( $clean['start_time'] ) && '' !== $clean['start_time'] && ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $clean['start_time'] ) ) {
			$clean['start_time'] = '';
		}

		$key   = 'ace_events_submit_' . md5( self::visitor() );
		$count = (int) get_transient( $key );
		if ( $count >= (int) apply_filters( 'ace_events_submit_per_hour', self::PER_HOUR ) ) {
			return 'limit';
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		$postarr = array(
			'post_type'    => 'ace_event',
			'post_status'  => 'pending',
			'post_title'   => $clean['title'] ?? '',
			'post_content' => isset( $clean['description'] ) ? wpautop( esc_html( $clean['description'] ) ) : '',
			'post_author'  => get_current_user_id(),
			'meta_input'   => array_filter(
				array(
					'ace_events_start_date'                 => $clean['start_date'],
					'ace_events_start_time'                 => $clean['start_time'] ?? '',
					'ace_events_address'                    => $clean['venue'] ?? '',
					'ace_events_ticket_url'                 => $clean['ticket_url'] ?? '',
					'_ace_events_submitter'      => $clean['name'] ?? '',
					'_ace_events_submitter_mail' => $clean['email'] ?? '',
				),
				'strlen'
			),
		);
		$postarr = (array) apply_filters( 'ace_events_submit_postarr', $postarr, $clean );
		$id      = wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return 'save';
		}
		do_action( 'ace_events_submitted', $id, $clean );
		self::notify( $id, $clean );
		return (int) $id;
	}

	/** Tell the site's reviewers a new event is waiting. */
	private static function notify( int $id, array $clean ): void {
		$to = apply_filters( 'ace_events_submit_notify_to', get_option( 'admin_email' ), $id );
		if ( ! $to ) {
			return;
		}
		/* translators: %s: event name */
		$subject = sprintf( __( 'New event to review: %s', 'ace-events' ), $clean['title'] ?? '' );
		$lines   = array(
			$clean['title'] ?? '',
			( $clean['start_date'] ?? '' ) . ( empty( $clean['start_time'] ) ? '' : ' ' . $clean['start_time'] ),
			$clean['venue'] ?? '',
			'',
			/* translators: 1: submitter name, 2: submitter email */
			sprintf( __( 'Sent by %1$s <%2$s>', 'ace-events' ), $clean['name'] ?? '', $clean['email'] ?? '' ),
			'',
			__( 'Review it here:', 'ace-events' ) . ' ' . admin_url( 'post.php?post=' . $id . '&action=edit' ),
		);
		$headers = array();
		if ( ! empty( $clean['email'] ) ) {
			$headers[] = 'Reply-To: ' . $clean['email'];
		}
		wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
	}

	/** A signed form-start time, so the minimum fill-in time cannot be faked. */
	public static function stamp( int $time ): string {
		return $time . '.' . substr( hash_hmac( 'sha256', (string) $time, wp_salt( 'nonce' ) ), 0, 16 );
	}

	private static function unstamp( string $stamp ): int {
		$time = (int) strtok( $stamp, '.' );
		return $time > 0 && hash_equals( self::stamp( $time ), $stamp ) ? $time : 0;
	}

	private static function visitor(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) apply_filters( 'ace_events_submit_visitor', $ip );
	}
}
