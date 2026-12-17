<?php
/**
 * Parity snapshot of the admin screens an administrator sees: the menu and submenus, and the
 * list-table columns for every post type and taxonomy screen. JSON on stdout.
 *
 * Run with WP-CLI: wp eval-file tools/parity-admin.php
 * Database writes are refused for the whole run, so admin hooks cannot change the site.
 *
 * @package AceEvents
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride, WordPress.PHP.DevelopmentFunctions

add_filter(
	'query',
	static function ( $sql ) {
		return preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql ) ? '' : $sql;
	}
);

$admins = get_users( array( 'role' => 'administrator', 'orderby' => 'ID', 'number' => 1 ) );
wp_set_current_user( $admins ? $admins[0]->ID : 1 );

require_once ABSPATH . 'wp-admin/includes/admin.php';
global $menu, $submenu, $_wp_submenu_nopriv, $_wp_menu_nopriv, $pagenow, $typenow, $taxnow;
$pagenow = 'index.php';
set_current_screen( 'dashboard' );
require ABSPATH . 'wp-admin/menu.php';

$strip = static function ( $rows ) {
	$out = array();
	foreach ( (array) $rows as $pos => $row ) {
		$out[] = $pos . ' | ' . implode( ' | ', array_map( static fn( $v ) => is_scalar( $v ) ? wp_strip_all_tags( (string) $v ) : '', array_slice( (array) $row, 0, 3 ) ) );
	}
	return $out;
};

$state = array( 'menu' => $strip( $menu ) );
ksort( $submenu );
foreach ( $submenu as $parent => $rows ) {
	$state['submenu'][ $parent ] = $strip( $rows );
}

foreach ( get_post_types( array( 'show_ui' => true ) ) as $type ) {
	$typenow = $type;
	$screen  = WP_Screen::get( 'edit-' . $type );
	$table   = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => $screen ) );
	$state['post_columns'][ $type ] = $table ? $table->get_columns() : null;
}
foreach ( get_taxonomies( array( 'show_ui' => true ) ) as $tax ) {
	$taxnow = $tax;
	$screen = WP_Screen::get( 'edit-' . $tax );
	$table  = _get_list_table( 'WP_Terms_List_Table', array( 'screen' => $screen ) );
	$state['term_columns'][ $tax ] = $table ? $table->get_columns() : null;
}

echo wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
