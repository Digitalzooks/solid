<?php
/**
 * The SOLID 100 is published as a story in the "The Solid 100" category (slug solid-100).
 * The SOLID 100 page (menu, header and footer links) opens the latest of those stories,
 * and the homepage SOLID 100 block shows its featured image and links to it.
 *
 * The older pasted-list tools below are kept for the SOLID 100 page fallback but no longer
 * appear in the admin menu.
 */
defined( 'ABSPATH' ) || exit;

/** Category for SOLID 100 stories. */
function solid_100_category() {
	return get_category_by_slug( 'solid-100' );
}

/** The latest published SOLID 100 story, or null. */
function solid_100_latest() {
	static $post = false;
	if ( false === $post ) {
		$cat  = solid_100_category();
		$got  = $cat ? get_posts(
			array(
				'cat'                 => $cat->term_id,
				'numberposts'         => 1,
				'post_status'         => 'publish',
				'ignore_sticky_posts' => true,
			)
		) : array();
		$post = $got ? $got[0] : null;
	}
	return $post;
}

/** The SOLID 100 page always opens the latest SOLID 100 story (temporary redirect, so it follows each new edition). */
add_action(
	'template_redirect',
	function () {
		if ( is_page( 'the-solid-100' ) ) {
			$p = solid_100_latest();
			if ( $p ) {
				wp_safe_redirect( get_permalink( $p ), 302 );
				exit;
			}
		}
	}
);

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
		$head = array( 'name', 'names', 'full name', 'rank', '#', 's/n', 'sn', 'no', 'no.', 'position' );
		if ( '' === $cols[0] || ( empty( $rows ) && ( in_array( strtolower( $cols[0] ), $head, true ) || 'name' === strtolower( $cols[1] ?? '' ) ) ) ) {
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

/* ───────── Spreadsheet upload ───────── */

/** Text of a shared-string or inline-string node (plain or rich text). */
function solid_100_xml_text( $node ) {
	$t = isset( $node->t ) ? (string) $node->t : '';
	if ( isset( $node->r ) ) {
		foreach ( $node->r as $run ) {
			$t .= (string) $run->t;
		}
	}
	return $t;
}

/** Rows of the first sheet of an Excel (.xlsx) file. */
function solid_100_read_xlsx( $path ) {
	$fail = new WP_Error( 'xlsx', 'That Excel file could not be read. Please save it again as .xlsx or as a CSV file, then upload it.' );
	if ( ! class_exists( 'ZipArchive' ) ) {
		return $fail;
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return $fail;
	}
	$sheet = 'xl/worksheets/sheet1.xml';
	$wb    = (string) $zip->getFromName( 'xl/workbook.xml' );
	$rels  = (string) $zip->getFromName( 'xl/_rels/workbook.xml.rels' );
	if ( preg_match( '/<(?:\w+:)?sheet\b[^>]*\br:id="([^"]+)"/', $wb, $m )
		&& preg_match( '/<Relationship\b[^>]*\bId="' . preg_quote( $m[1], '/' ) . '"[^>]*>/', $rels, $rm )
		&& preg_match( '/\bTarget="([^"]+)"/', $rm[0], $tm ) ) {
		$t     = ltrim( $tm[1], '/' );
		$sheet = 0 === strpos( $t, 'xl/' ) ? $t : 'xl/' . $t;
	}
	$strings = array();
	$ss      = $zip->getFromName( 'xl/sharedStrings.xml' );
	if ( $ss ) {
		$x = simplexml_load_string( $ss, 'SimpleXMLElement', LIBXML_NONET );
		if ( $x ) {
			foreach ( $x->si as $si ) {
				$strings[] = solid_100_xml_text( $si );
			}
		}
	}
	$xml = $zip->getFromName( $sheet );
	$zip->close();
	$x = $xml ? simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET ) : false;
	if ( ! $x || ! isset( $x->sheetData ) ) {
		return $fail;
	}
	$rows = array();
	foreach ( $x->sheetData->row as $row ) {
		$r    = array();
		$next = 0;
		foreach ( $row->c as $c ) {
			$col = $next;
			if ( preg_match( '/^([A-Z]+)/', (string) $c['r'], $cm ) ) {
				$col = 0;
				foreach ( str_split( $cm[1] ) as $ch ) {
					$col = $col * 26 + ord( $ch ) - 64;
				}
				--$col;
			}
			$type = (string) $c['t'];
			if ( 's' === $type ) {
				$v = $strings[ (int) $c->v ] ?? '';
			} elseif ( 'inlineStr' === $type ) {
				$v = solid_100_xml_text( $c->is );
			} else {
				$v = (string) $c->v;
			}
			$r[ $col ] = $v;
			$next      = $col + 1;
		}
		if ( $r ) {
			$rows[] = array_replace( array_fill( 0, max( array_keys( $r ) ) + 1, '' ), $r );
		}
	}
	return $rows;
}

/** Rows of a CSV or tab-separated file (comma, semicolon or tab; UTF-8, UTF-16 or Windows-1252). */
function solid_100_read_csv( $path ) {
	$raw = (string) file_get_contents( $path ); // phpcs:ignore
	if ( 0 === strncmp( $raw, "\xFF\xFE", 2 ) || 0 === strncmp( $raw, "\xFE\xFF", 2 ) ) {
		$raw = mb_convert_encoding( $raw, 'UTF-8', 'UTF-16' );
	} elseif ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
		$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
	}
	$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
	$first = (string) strtok( $raw, "\n" );
	$count = array(
		"\t" => substr_count( $first, "\t" ),
		';'  => substr_count( $first, ';' ),
		','  => substr_count( $first, ',' ),
	);
	arsort( $count );
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore
	fwrite( $fh, $raw ); // phpcs:ignore
	rewind( $fh );
	$rows = array();
	while ( false !== ( $r = fgetcsv( $fh, 0, (string) key( $count ), '"', '' ) ) ) { // phpcs:ignore
		if ( array( null ) !== $r ) {
			$rows[] = $r;
		}
	}
	fclose( $fh ); // phpcs:ignore
	return $rows;
}

/** Turn an uploaded spreadsheet into list text (one man per line, columns split by tabs). */
function solid_100_file_to_text( $file ) {
	$tmp = (string) ( $file['tmp_name'] ?? '' );
	if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! $tmp || ! is_uploaded_file( $tmp ) ) {
		return new WP_Error( 'upload', 'The file did not upload. Please try again.' );
	}
	if ( filesize( $tmp ) > 5 * MB_IN_BYTES ) {
		return new WP_Error( 'size', 'That file is too large. It should be under 5 MB.' );
	}
	$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
	if ( 'xlsx' === $ext ) {
		$rows = solid_100_read_xlsx( $tmp );
	} elseif ( in_array( $ext, array( 'csv', 'tsv', 'txt' ), true ) ) {
		$rows = solid_100_read_csv( $tmp );
	} else {
		return new WP_Error( 'type', 'Please upload an Excel file (.xlsx) or a CSV file (.csv). Older Excel files (.xls) need to be saved as .xlsx first.' );
	}
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	$clean = array();
	foreach ( $rows as $r ) {
		$r = array_map(
			function ( $c ) {
				return trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $c ) ) );
			},
			(array) $r
		);
		if ( '' !== implode( '', $r ) ) {
			$clean[] = $r;
		}
	}
	// Ignore empty columns on the left (a list that starts in column B, say).
	$skip = PHP_INT_MAX;
	foreach ( $clean as $r ) {
		foreach ( $r as $i => $c ) {
			if ( '' !== $c ) {
				$skip = min( $skip, $i );
				break;
			}
		}
	}
	$lines = array();
	foreach ( $clean as $r ) {
		$r = array_slice( $r, $skip );
		while ( $r && '' === end( $r ) ) {
			array_pop( $r );
		}
		$lines[] = implode( "\t", $r );
	}
	if ( ! $lines ) {
		return new WP_Error( 'empty', 'There are no names in that file.' );
	}
	return implode( "\n", $lines );
}

/** Download the current list (or just the column headings) as a CSV file to fill in. */
add_action(
	'admin_post_solid_100_csv',
	function () {
		if ( ! current_user_can( 'edit_others_posts' ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'solid_100_csv' ) ) { // phpcs:ignore
			wp_die( 'You are not allowed to do that.' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="solid-100.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore -- so Excel reads accents correctly
		fputcsv( $out, array( 'Name', 'Who he is', 'Why he is trending', 'Link' ), ',', '"', '' );
		foreach ( solid_100_rows() as $r ) {
			fputcsv( $out, array( $r['name'], $r['who'], $r['why'], $r['url'] ), ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore
		exit;
	}
);

/* ───────── Admin screen ───────── */

// The list screen is no longer in the admin menu: the SOLID 100 is now a story in The Solid 100 category.

function solid_100_screen() {
	if ( isset( $_POST['solid_100_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['solid_100_nonce'] ), 'solid_100' ) && current_user_can( 'edit_others_posts' ) ) {
		$text    = sanitize_textarea_field( wp_unslash( $_POST['solid_100_text'] ?? '' ) ); // phpcs:ignore
		$updated = sanitize_text_field( wp_unslash( $_POST['solid_100_updated'] ?? '' ) ); // phpcs:ignore
		$file    = $_FILES['solid_100_file'] ?? null; // phpcs:ignore
		$error   = null;
		$from    = '';
		if ( $file && UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
			$got = solid_100_file_to_text( $file );
			if ( is_wp_error( $got ) ) {
				$error = $got->get_error_message();
			} else {
				$text = $got;
				$from = sanitize_file_name( (string) $file['name'] );
				if ( '' === $updated ) {
					$updated = date_i18n( 'F Y' );
				}
			}
		}
		if ( $error ) {
			echo '<div class="notice notice-error"><p><strong>Nothing was saved.</strong> ' . esc_html( $error ) . '</p></div>';
		} else {
			update_option( 'solid_100', array( 'text' => $text, 'updated' => $updated ), false );
			do_action( 'litespeed_purge_all' );
			$n = count( solid_100_parse( $text ) );
			echo '<div class="notice notice-success is-dismissible"><p>' . ( $from ? 'Uploaded ' . esc_html( $from ) . ': ' . (int) $n . ' ' . ( 1 === $n ? 'name' : 'names' ) . ' found. ' : '' ) . 'The SOLID 100 is saved and live on the site. Check the preview below.</p></div>';
		}
	}
	$d    = solid_100_data();
	$rows = solid_100_parse( $d['text'] );
	echo '<div class="wrap"><h1>The SOLID 100</h1>';
	$csv = wp_nonce_url( admin_url( 'admin-post.php?action=solid_100_csv' ), 'solid_100_csv' );
	echo '<p style="max-width:760px">Upload a spreadsheet, or paste the list in the box below. Either way, put <strong>one man per row, in ranked order</strong> (the first row is number 1), with these columns in this order:</p>';
	echo '<ol style="max-width:760px"><li><strong>Name</strong> (required)</li><li><strong>Who he is</strong>, e.g. Musician, Founder of Paystack</li><li><strong>Why he is trending</strong>, one short line (shown for the Top 10)</li><li><strong>Link</strong> (optional), e.g. a SOLID story about him</li></ol>';
	echo '<p style="max-width:760px">A heading row (Name, Who he is…) and a rank column are fine; they are ignored.</p>';
	echo '<form method="post" enctype="multipart/form-data">';
	wp_nonce_field( 'solid_100', 'solid_100_nonce' );
	echo '<div style="max-width:1060px;margin:18px 0;padding:16px 20px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #c8102e">';
	echo '<h2 style="margin:0 0 6px">Upload a spreadsheet</h2>';
	echo '<p style="margin:0 0 12px">Excel (.xlsx) or CSV (.csv). From Google Sheets, use <em>File → Download → Microsoft Excel</em> or <em>Comma-separated values</em>. Only the first sheet is read. The upload replaces the whole list.</p>';
	echo '<p style="margin:0 0 12px"><input type="file" name="solid_100_file" accept=".xlsx,.csv,.tsv,.txt"></p>';
	echo '<p style="margin:0"><a href="' . esc_url( $csv ) . '">Download the current list as a spreadsheet</a> (just the column headings if the list is empty), to fill in or update.</p>';
	echo '</div>';
	echo '<p><label for="solid_100_updated"><strong>Last updated</strong> (shown above the list, e.g. December 2026; filled in with this month if you upload a file and leave it empty)</label><br><input type="text" id="solid_100_updated" name="solid_100_updated" value="' . esc_attr( $d['updated'] ) . '" class="regular-text"></p>';
	echo '<p><label for="solid_100_text"><strong>Or paste the list</strong> (columns split by tabs, as copied from a spreadsheet, or by <code>|</code>)</label><br><textarea id="solid_100_text" name="solid_100_text" rows="24" style="width:100%;max-width:1100px;font-family:monospace">' . esc_textarea( $d['text'] ) . '</textarea></p>';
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
