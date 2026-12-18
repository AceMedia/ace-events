<?php
/**
 * Host mode: lets a site that already has its own events code install Ace Events with no effect,
 * then hand pieces over one at a time.
 *
 * Pieces: 'model' (post types and taxonomies), 'meta' (registered meta), 'ical' (feeds), 'schema' (event JSON-LD),
 * 'single' (the single event page's block, template and styles), 'list' (listings), 'submit' (the public submission form), 'rest' (the read-only events feed), 'map' (the events map), 'editor' (the details panel in the block editor), 'import' (the importer from The Events Calendar).
 * A host defers pieces with the `ace_events_defer` filter (an array of piece names, or true for
 * all) or, before plugins load, the ACE_EVENTS_DEFER constant ('all' or a comma-separated list).
 * Deferred pieces register no hooks, routes, meta or capabilities.
 *
 * @package AceEvents
 */

namespace AceEvents;

defined( 'ABSPATH' ) || exit;

final class Host {

	const PIECES = array( 'model', 'meta', 'ical', 'schema', 'single', 'list', 'submit', 'rest', 'map', 'editor', 'import' );

	/** @return string[] Deferred piece names. */
	public static function deferred(): array {
		$value = defined( 'ACE_EVENTS_DEFER' ) ? ACE_EVENTS_DEFER : array();
		if ( is_string( $value ) ) {
			$value = 'all' === $value ? true : array_filter( array_map( 'trim', explode( ',', $value ) ) );
		}
		$value = apply_filters( 'ace_events_defer', $value );
		if ( true === $value ) {
			return self::PIECES;
		}
		return array_values( array_intersect( self::PIECES, (array) $value ) );
	}

	public static function defers( string $piece ): bool {
		return in_array( $piece, self::deferred(), true );
	}

	/** Whether Ace Events may grant listing capabilities to roles. Off when the host owns the model. */
	public static function manages_caps(): bool {
		return (bool) apply_filters( 'ace_events_manage_caps', ! self::defers( 'model' ) );
	}

	/**
	 * Put $replacement where $original sits on a hook, keeping its place among callbacks of the
	 * same priority. Lets a host hand a registration routine to Ace Events without moving it.
	 *
	 * @return bool False when $original is not attached at that priority.
	 */
	public static function swap_callback( string $hook, $original, callable $replacement, int $priority = 10 ): bool {
		global $wp_filter;
		if ( ! isset( $wp_filter[ $hook ] ) || false === has_filter( $hook, $original ) ) {
			return false;
		}
		$id  = _wp_filter_build_unique_id( $hook, $original, $priority );
		$cbs = $wp_filter[ $hook ]->callbacks[ $priority ] ?? array();
		if ( ! isset( $cbs[ $id ] ) ) {
			return false;
		}
		$out = array();
		foreach ( $cbs as $key => $cb ) {
			if ( $key === $id ) {
				$out[ _wp_filter_build_unique_id( $hook, $replacement, $priority ) ] = array(
					'function'      => $replacement,
					'accepted_args' => $cb['accepted_args'],
				);
			} else {
				$out[ $key ] = $cb;
			}
		}
		$wp_filter[ $hook ]->callbacks[ $priority ] = $out; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return true;
	}
}
