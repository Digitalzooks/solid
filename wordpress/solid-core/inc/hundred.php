<?php
/**
 * The SOLID 100: a ranked list of the most-searched men right now.
 * Editors paste the list on one admin screen; the SOLID 100 page and the homepage block read it from there.
 */
defined( 'ABSPATH' ) || exit;

/** Saved list: array( 'text' => raw pasted lines, 'updated' => label such as "December 2026" ). */
function solid_100_data() {
	$d = get_option( 'solid_100', array() );
	return array(
		'text'    => (string) ( $d['text'] ?? '' ),
		'updated' => (string) ( $d['updated'] ?? '' ),
	);
}

/**
 * Parse the pasted list into rows: name, who (known for), why (trending because), url.
 * Accepts one man per line, columns split by tabs (pasted from a spreadsheet) or by "|".
 * A leading rank column and a header row are ignored; the order of the lines is the ranking.
 */
function solid_100_parse( $text ) {
	$rows = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		if ( '' === trim( $line ) ) {
			continue;
		}
		$cols = array_map( 'trim', explode( false !== strpos( $line, "\t" ) ? "\t" : '|', $line ) );
		if ( count( $cols ) > 1 && preg_match( '/^#?\d+\.?$/', $cols[0] ) ) {
			array_shift( $cols );
		}
		if ( '' === $cols[0] || ( empty( $rows ) && in_array( strtolower( $cols[0] ), array( 'name', 'names', 'rank' ), true ) ) ) {
			continue;
		}
		$url = '';
		foreach ( $cols as $i => $c ) {
			if ( $i > 0 && preg_match( '#^https?://#i', $c ) ) {
				$url = $c;
				unset( $cols[ $i ] );
			}
		}
		$cols   = array_values( $cols );
		$rows[] = array(
			'name' => $cols[0],
			'who'  => $cols[1] ?? '',
			'why'  => $cols[2] ?? '',
			'url'  => $url,
		);
		if ( 100 === count( $rows ) ) {
			break;
		}
	}
	return $rows;
}

function solid_100_rows() {
	static $rows = null;
	if ( null === $rows ) {
		$rows = solid_100_parse( solid_100_data()['text'] );
	}
	return $rows;
}

/** One ranked entry. $big = Top 10 style. */
function solid_100_item( $r, $n, $big = false ) {
	$name = solid_e( $r['name'] );
	if ( $r['url'] ) {
		$ext  = 0 !== strpos( $r['url'], home_url() ) && 0 !== strpos( $r['url'], '/' );
		$name = '<a href="' . esc_url( $r['url'] ) . '"' . ( $ext ? ' target="_blank" rel="noopener"' : '' ) . '>' . $name . '</a>';
	}
	return '<li class="t100__i"><span class="t100__n">' . sprintf( '%02d', $n ) . '</span><div class="t100__b">'
		. '<h3 class="t100__name">' . $name . '</h3>'
		. ( $r['who'] ? '<p class="t100__who">' . solid_e( $r['who'] ) . '</p>' : '' )
		. ( $r['why'] && $big ? '<p class="t100__why">' . solid_e( $r['why'] ) . '</p>' : '' )
		. '</div></li>';
}

/* ───────── Admin screen ───────── */

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'The SOLID 100', 'SOLID 100', 'edit_others_posts', 'solid-100', 'solid_100_screen', 'dashicons-chart-line', 21 );
	}
);

function solid_100_screen() {
	if ( isset( $_POST['solid_100_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['solid_100_nonce'] ), 'solid_100' ) && current_user_can( 'edit_others_posts' ) ) {
		update_option(
			'solid_100',
			array(
				'text'    => sanitize_textarea_field( wp_unslash( $_POST['solid_100_text'] ?? '' ) ), // phpcs:ignore
				'updated' => sanitize_text_field( wp_unslash( $_POST['solid_100_updated'] ?? '' ) ), // phpcs:ignore
			),
			false
		);
		do_action( 'litespeed_purge_all' );
		echo '<div class="notice notice-success is-dismissible"><p>The SOLID 100 is saved and live on the site.</p></div>';
	}
	$d    = solid_100_data();
	$rows = solid_100_parse( $d['text'] );
	echo '<div class="wrap"><h1>The SOLID 100</h1>';
	echo '<p style="max-width:760px">Paste the list below, <strong>one man per line, in ranked order</strong> (line 1 is number 1). You can copy rows straight from Google Sheets, or separate the columns with a <code>|</code>. Columns, in this order:</p>';
	echo '<ol style="max-width:760px"><li><strong>Name</strong> (required)</li><li><strong>Who he is</strong>, e.g. Musician, Founder of Paystack</li><li><strong>Why he is trending</strong>, one short line (shown for the Top 10)</li><li><strong>Link</strong> (optional), e.g. a SOLID story about him</li></ol>';
	echo '<p><code>Full Name | Musician | One short line on why he is in the news | https://thesolidmag.com/story/…</code></p>';
	echo '<form method="post">';
	wp_nonce_field( 'solid_100', 'solid_100_nonce' );
	echo '<p><label for="solid_100_updated"><strong>Last updated</strong> (shown above the list, e.g. December 2026)</label><br><input type="text" id="solid_100_updated" name="solid_100_updated" value="' . esc_attr( $d['updated'] ) . '" class="regular-text"></p>';
	echo '<p><label for="solid_100_text"><strong>The list</strong></label><br><textarea id="solid_100_text" name="solid_100_text" rows="24" style="width:100%;max-width:1100px;font-family:monospace">' . esc_textarea( $d['text'] ) . '</textarea></p>';
	submit_button( 'Save the list' );
	echo '</form>';
	echo '<h2>Preview (' . count( $rows ) . ' of 100)</h2>';
	if ( $rows ) {
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:50px">#</th><th>Name</th><th>Who he is</th><th>Why he is trending</th><th>Link</th></tr></thead><tbody>';
		foreach ( $rows as $i => $r ) {
			echo '<tr><td>' . (int) ( $i + 1 ) . '</td><td>' . esc_html( $r['name'] ) . '</td><td>' . esc_html( $r['who'] ) . '</td><td>' . esc_html( $r['why'] ) . '</td><td>' . ( $r['url'] ? '<a href="' . esc_url( $r['url'] ) . '" target="_blank">Open</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p>No names yet. Until the list is added, the SOLID 100 page says the list is coming soon.</p>';
	}
	echo '</div>';
}
