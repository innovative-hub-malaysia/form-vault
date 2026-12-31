<?php
/**
 * The import from the plugins "Divi Contact Form DB" and "Advanced CF7 DB". Every person in here is invented.
 *
 * @package FormVault
 */

/**
 * One entry, saved as version 1.9.1 of that plugin saves it: one post, and one meta value with the fields, the page and
 * everything that the browser sent.
 */
function old_entry( $id, $fields, $day = '2024-03-01 09:30:00', $more = array() ) {
	$more += array( 'status' => 'publish', 'page' => 5, 'title' => 'Contact', 'user' => 0, 'form' => 0, 'broken' => false );
	$data  = array();
	$asked = array();
	$post  = array( 'et_pb_contactform_submit_' . $more['form'] => 'et_contact_proccess', '_wpnonce-et-pb-contact-form-submitted-' . $more['form'] => '0a1b2c3d4e', '_wp_http_referer' => '/contact/', 'et_pb_contact_et_number_' . $more['form'] => '' );
	$email = false;
	foreach ( $fields as $label => $value ) {
		$name          = 'et_pb_contact_field' . ( count( $asked ) + 1 ) . '_' . $more['form'];
		$asked[]       = array( 'field_id' => $name, 'original_id' => substr( $name, 14, -2 ), 'required_mark' => 'required', 'field_type' => strpos( $value, '@' ) ? 'email' : 'input', 'field_label' => trim( $label, '~' ) );
		$data[]        = array( 'label' => trim( $label, '~' ), 'value' => $value );
		$post[ $name ] = $value;
		$email         = strpos( $value, '@' ) ? $value : $email;
	}
	$post[ 'et_pb_contact_email_fields_' . $more['form'] ] = json_encode( $asked );
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'INSERT INTO wp_posts ( ID, post_type, post_status, post_title, post_date, post_date_gmt ) VALUES ( %d, %s, %s, %s, %s, %s )', $id, 'divi_cf_db', $more['status'], $day, $day, get_gmt_from_date( $day ) ) );
	$GLOBALS['meta'][ $id ] = array(
		'sb_divi_cfd'       => array(
			'data'            => $more['broken'] ? array() : $data,
			'extra'           => array( 'submitted_on' => $more['title'], 'submitted_on_id' => $more['page'], 'submitted_by' => $more['user'] ? 'Nadia' : false, 'submitted_by_id' => $more['user'] ),
			'fields_original' => $more['broken'] ? null : $asked,
			'post'            => $post,
		),
		'sb_divi_cfd_read'  => 0,
		'sb_divi_cfd_email' => $more['broken'] ? false : $email,
	);
}

/** One press of the button, with the pages that follow by themselves. Gives the number of pages. */
function press( $most = 50 ) {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	for ( $n = 1; $n <= $most; $n++ ) {
		$_REQUEST = array( '_wpnonce' => 'nonce-dfv_run_import' );
		$to       = shown( array( 'DFV_Onboarding', 'handle_import' ) );
		if ( false === strpos( $to, 'tab=data' ) || empty( DFV_Import::state()['running'] ) ) {
			break;
		}
	}
	return $n;
}

/** What wp-admin says after it, as plain text. */
function import_notice() {
	return html_entity_decode( strip_tags( shown( array( 'DFV_Onboarding', 'maybe_notice' ) ) ), ENT_QUOTES );
}

/** The part of the Data & Privacy tab about the import. */
function import_part() {
	$_GET['tab'] = 'data';
	return (string) strstr( shown( array( 'DFV_Settings_Page', 'render' ) ), 'id="dfv_import"' );
}

group( 'Import: one entry', static function () {
	old_entry( 101, array( 'Name' => "Nur'Aisyah", 'Email Address' => 'aisyah@example.com', 'Phone / Tel. No' => '1', 'Message' => "Line 1\nLine 2 \"quoted\" C:\\temp <b>x</b>", '电话' => '0123', 'Message~' => 'second', '' => 'no label' ), '2024-03-01 09:30:00', array( 'user' => 7 ) );
	$before = array( $GLOBALS['meta'], $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_posts' ) );
	press();
	$r = rows()[0];
	same( 'every field, none twice under one name', array( 'name' => "Nur'Aisyah", 'email-address' => 'aisyah@example.com', 'phone-tel-no' => '1', 'message' => "Line 1\nLine 2 \"quoted\" C:\\temp <b>x</b>", '电话' => '0123', 'message_2' => 'second', 'field' => 'no label', '_legacy_ref' => 'cpt:divi_cf_db:101' ), $r['fields'] );
	same( 'the date of the enquiry, page, user', array( '2024-03-01 01:30:00', '5', 'Contact', 'https://www.example.com/page-5/', '7', 'read' ), array_map( 'strval', array( $r['submitted_at'], $r['page_id'], $r['page_title'], $r['page_url'], $r['user_id'], $r['status'] ) ) );
	same( 'the old plugin still has everything as it was', $before, array( $GLOBALS['meta'], $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_posts' ) ) );
	same( 'an old enquiry is no new lead for GA4', '', $GLOBALS['inline'] );
} );

group( 'Import: many entries', static function () {
	DFV_Cleanup::init();
	update_option( 'dfv_delete_plan', array( 'start' => time() - 1 ) + get_option( 'dfv_delete_plan' ) ); // The first wait is over.
	$GLOBALS['wpdb']->query( 'BEGIN' );
	for ( $i = 1; $i <= 655; $i++ ) {
		old_entry( $i * 3, array( 'Name' => "Person $i", 'Email' => "p$i@example.com" ), gmdate( 'Y-m-d H:i:s', strtotime( '2017-01-01 UTC' ) + $i * 5 * DAY_IN_SECONDS ) );
	}
	update_option( 'dfv_onboarding_pending', 1 );
	update_option( 'active_plugins', array( 'akismet/akismet.php', 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$offer                   = import_notice();
	same( 'the offer: how many, a copy, and that the old plugin is switched off after it', array( 1, 1, 1 ), array( preg_match( '/655 enquiries/', $offer ), preg_match( '/copied/', $offer ), preg_match( '/switched off/', $offer ) ) );
	do_action( 'dfv_cleanup' );
	import_part();
	same( 'nothing happens before a person presses the button', 0, count( rows() ) );

	press( 1 );
	$n = count( rows() );
	same( 'one page load takes one piece', array( true, true ), array( $n > 0, $n <= 200 ) );
	same( 'the notice about the deletion is there after the first piece', 30, wait_days() );
	same( 'the old plugin is still on', 2, count( get_option( 'active_plugins' ) ) );
	$part = import_part();
	same( 'the page says how far it is and has a button to go on', array( true, 1 ), array( false !== strpos( $part, "$n of 655" ), preg_match( '/>Continue</', $part ) ) );
	same( 'somebody who only opens this page starts nothing', 0, substr_count( $part, '<script' ) );
	$_GET['go'] = 'nonce-dfv_run_import';
	same( 'after the press it goes on by itself', 1, substr_count( import_part(), '<script' ) );
	$_GET['go'] = 'wrong';
	same( 'not through a link from outside', 0, substr_count( import_part(), '<script' ) );

	$GLOBALS['wpdb']->query( 'DELETE FROM wp_posts WHERE ID = 3' ); // Somebody deletes an old one in the middle of it.
	old_entry( 5000, array( 'Name' => 'Late', 'Email' => 'late@example.com' ), gmdate( 'Y-m-d H:i:s' ) );
	$pages = press();
	same( 'all of them, in pieces', array( 656, true ), array( count( rows() ), $pages >= 3 ) );
	same( 'none twice', 656, count( array_unique( array_map( static function ( $r ) { return $r['fields']['_legacy_ref']; }, rows() ) ) ) );
	$text = import_notice();
	same( 'the end: 656 of 656, and the old plugin is off', array( true, 1, array( 'akismet/akismet.php' ) ), array( false !== strpos( $text, '656 of 656' ), preg_match( '/switched off/', $text ), get_option( 'active_plugins' ) ) );
	same( 'the notice comes once', '', import_notice() );
	same( 'the button is not there while nothing runs', 0, preg_match( '/>Continue</', import_part() ) );

	press();
	same( 'pressed again: no entry twice', 656, count( rows() ) );
	same( 'and it says so, without the one that was deleted there', 1, preg_match( '/655 of 655.*New now: 0/', import_notice() ) );

	$old = DFV_Store::count_older( gmdate( 'Y-m-d H:i:s', strtotime( '-5 years' ) ) );
	same( 'some are older than 5 years', true, $old > 100 );
	same( 'the notice with the date and the number', 1, preg_match( '/will be deleted, starting on ' . wp_date_kl( 30 ) . '/', shown( array( 'DFV_Cleanup', 'notice' ) ) ) );
	do_action( 'dfv_cleanup' );
	same( 'no old one goes at once', 656, count( rows() ) );
	$GLOBALS['wpdb']->query( 'COMMIT' );
} );

group( 'Import: two windows at the same time', static function () {
	old_entry( 1, array( 'Name' => 'Ann' ) );
	$GLOBALS['locks']['dfv_import'] = time();
	press();
	same( 'the second one waits', array( 0, 1 ), array( count( rows() ), preg_match( '/already running/', import_notice() ) ) );
	unset( $GLOBALS['locks']['dfv_import'] );
	press();
	same( 'then it works, and the lock is open again', array( 1, array() ), array( count( rows() ), $GLOBALS['locks'] ) );
} );

group( 'Import: while both plugins were on', static function () {
	$now = get_date_from_gmt( gmdate( 'Y-m-d H:i:s' ) );
	lead( array( 'name' => 'Ann', 'email' => 'ann@example.com', 'message' => "Hello  there\r\nyou <b>all</b>" ) );
	old_entry( 1, array( 'Name' => 'Ann', 'Email' => 'ann@example.com', 'Message' => "Hello  there\r\nyou <b>all</b>", 'Phone' => '-' ), $now );
	old_entry( 2, array( 'Name' => 'Ann', 'Email' => 'ann@example.com', 'Message' => 'Another one' ), $now );
	old_entry( 3, array( 'Name' => 'Ann', 'Email' => 'ann@example.com', 'Message' => "Hello  there\r\nyou <b>all</b>" ), '2024-03-01 09:30:00' );
	press();
	same( 'the same enquiry is not there twice, two others are', array( 'divi', 'legacy', 'legacy' ), array_column( rows(), 'source' ) );
	same( 'the one that Form Vault saved itself counts', 1, preg_match( '/3 of 3.*New now: 2/', import_notice() ) );
	press();
	same( 'again: nothing new', 3, count( rows() ) );
} );

group( 'Import: entries that are not normal', static function () {
	old_entry( 1, array( 'Name' => 'Ben', 'Email' => 'ben@example.com' ), '2024-03-01 09:30:00', array( 'broken' => true ) );
	old_entry( 2, array( 'Name' => 'Trash' ), '2024-03-01 09:30:00', array( 'status' => 'trash' ) );
	old_entry( 3, array(), '2024-03-01 09:30:00', array( 'page' => 0, 'title' => '' ) );
	old_entry( 4, array( 'Name' => 'Draft' ), '2024-03-01 09:30:00', array( 'status' => 'draft' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_posts SET post_date_gmt = '0000-00-00 00:00:00' WHERE ID = 4" );
	update_option( 'active_plugins', array( 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	press();
	$r = rows();
	same( 'the old plugin could not read the names of the fields: the values are there all the same', array( 'field1' => 'Ben', 'field2' => 'ben@example.com', '_legacy_ref' => 'cpt:divi_cf_db:1' ), $r[0]['fields'] );
	same( 'one in the trash stays there, an empty one too', array( 'cpt:divi_cf_db:1', 'cpt:divi_cf_db:4' ), array_map( static function ( $x ) { return $x['fields']['_legacy_ref']; }, $r ) );
	same( 'without a GMT date: the local one, turned into GMT', '2024-03-01 01:30:00', $r[1]['submitted_at'] );
	$text = import_notice();
	same( 'it says that one is missing and why, and does not switch the old plugin off', array( 1, 1, 1 ), array( preg_match( '/2 of 3/', $text ), preg_match( '/1 .*no text/', $text ), count( get_option( 'active_plugins' ) ) ) );
	same( 'the page says it too, and names the trash', array( 1, 1 ), array( preg_match( '/2 of 3/', import_part() ), preg_match( '/trash[^.]*: 1\./', import_part() ) ) );
} );

group( 'Import: the table refuses', static function () {
	old_entry( 1, array( 'Name' => 'Ann' ) );
	update_option( 'active_plugins', array( 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	$GLOBALS['wpdb']->query( "CREATE TRIGGER full BEFORE INSERT ON wp_dfv_submissions BEGIN SELECT RAISE( ABORT, 'the disk is full' ); END" );
	ini_set( 'error_log', '/dev/null' );
	press();
	ini_restore( 'error_log' );
	$GLOBALS['wpdb']->query( 'DROP TRIGGER full' );
	same( 'it says 0 of 1, the old plugin stays on', array( 1, 1 ), array( preg_match( '/0 of 1/', import_notice() ), count( get_option( 'active_plugins' ) ) ) );
	press();
	same( 'the next press brings it', array( 1, 1 ), array( count( rows() ), preg_match( '/1 of 1/', import_notice() ) ) );
} );

group( 'Import: what was deleted stays deleted', static function () {
	for ( $i = 1; $i <= 6; $i++ ) {
		old_entry( $i, array( 'Name' => "Person $i", 'Email' => "p$i@example.com" ), "2024-03-0$i 09:30:00" );
	}
	$now = get_date_from_gmt( gmdate( 'Y-m-d H:i:s' ) );
	lead( array( 'name' => 'Both', 'email' => 'both@example.com' ) ); // Saved by both plugins.
	old_entry( 7, array( 'Name' => 'Both', 'Email' => 'both@example.com' ), $now );
	press();
	import_notice();
	$ids = array_column( rows(), 'id' );
	DFV_Store::delete( $ids[1] );                                                                    // By hand.
	DFV_Store::delete_by( array( 'date_from' => '2024-03-02', 'date_to' => '2024-03-02' ) );            // A range of days.
	DFV_Privacy::erase( 'p3@example.com', 1 );                                                         // A person asked for it.
	DFV_Store::delete_older( '2024-03-04 23:59:59', 1 );                                             // The clean-up.
	DFV_Privacy::erase( 'both@example.com', 1 );
	same( 'two are left', 2, count( rows() ) );
	update_option( 'active_plugins', array( 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	old_entry( 8, array( 'Name' => 'New one' ), '2024-03-08 09:30:00' );
	press();
	same( 'pressed again: only the new one comes', array( 'Person 5', 'Person 6', 'New one' ), array_map( static function ( $r ) { return $r['fields']['name']; }, rows() ) );
	same( 'and it says so', 1, preg_match( '/3 of 8 old enquiries are in Form Vault\. Deleted in Form Vault, so not copied again: 5\. New now: 1\./', import_notice() ) );
	same( 'nothing is missing, so the old plugin is off', array(), get_option( 'active_plugins' ) );
	same( 'the memory has only numbers', array( 'cpt:divi_cf_db' => array_fill_keys( range( 1, 8 ), 1 ) ), get_option( 'dfv_import_copied' ) );
} );

/** Names in the vault. */
function names() {
	return array_map( static function ( $r ) { return $r['fields']['name']; }, rows() );
}

/** A website where version 1 copied five entries. One more came after it. */
function version_1( $state = array() ) {
	for ( $i = 1; $i <= 6; $i++ ) {
		old_entry( $i, array( 'Name' => "P$i", 'Email' => "p$i@example.com" ), "2024-03-0$i 09:30:00", array( 'status' => 2 === $i ? 'trash' : 'publish' ) );
		if ( $i < 6 ) {
			DFV_Store::insert( array( 'source' => 'legacy', 'fields' => array( 'name' => "P$i", 'email' => "p$i@example.com", '_legacy_ref' => "cpt:divi_cf_db:$i" ) ) );
		}
	}
	update_option( 'dfv_import_state', $state + array( 'done' => true, 'imported' => 5, 'skipped' => 0, 'dup' => 0, 'unmappable' => 0, 'failed' => 0, 'last_run' => '2024-03-05 12:00:00', 'diag' => array() ) );
}

/** Deleted while version 1 was there, which remembered nothing. */
function gone_in_version_1( $where ) {
	$GLOBALS['wpdb']->query( "DELETE FROM wp_dfv_submissions WHERE $where" );
}

group( 'Import: deleted before the update from version 1', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	version_1();
	gone_in_version_1( 'id IN ( 1, 5 )' ); // The oldest, and the one with the highest number.
	DFV_Onboarding::init();
	same( 'the text can promise it', 1, preg_match( '/never brings back a copied enquiry that you deleted here/', import_part() ) );
	press();
	same( 'version 1 had copied everything: only the new one comes', array( 'P2', 'P3', 'P4', 'P6' ), names() );
} );

group( 'Import: all deleted before the update from version 1', static function () {
	version_1();
	gone_in_version_1( '1 = 1' );
	DFV_Onboarding::init();
	press();
	same( 'only the new one comes', array( 'P6' ), names() );
} );

group( 'Import: deleted before the update, and version 1 did not save when it ran', static function () {
	version_1( array( 'last_run' => '' ) );
	gone_in_version_1( 'id = 3' );
	DFV_Onboarding::init();
	press();
	same( 'known all the same, a higher one is still here', array( 'P1', 'P2', 'P4', 'P5', 'P6' ), names() );
} );

group( 'Import: an old entry was deleted in the old plugin after version 1 copied it', static function () {
	version_1();
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_posts WHERE ID = 1' ); // Now the new one is the fifth.
	DFV_Onboarding::init();
	press();
	same( 'the new one is not taken for a copied one', array( 'P1', 'P2', 'P3', 'P4', 'P5', 'P6' ), names() );
} );

group( 'Import: more old entries than version 1 had copied', static function () {
	version_1( array( 'imported' => 1, 'dup' => 3 ) );
	gone_in_version_1( 'id IN ( 1, 5 )' ); // Number 5 has an old date, but it came later.
	DFV_Onboarding::init();
	press();
	same( 'one that was never copied is not taken for a deleted one', array( 'P2', 'P3', 'P4', 'P5', 'P6' ), names() );
} );

foreach ( array( 'failed' => 'one was refused', 'unmappable' => 'one could not be read', 'done' => 'it never reached the end', 'skipped' => 'an older state without the reason' ) as $key => $why ) {
	group( "Import: version 1 was not complete, $why", static function () use ( $key ) {
		$GLOBALS['user']['caps'] = array( 'manage_options' );
		version_1( array( $key => 'done' === $key ? false : 1 ) );
		gone_in_version_1( 'id = 3' );
		DFV_Onboarding::init();
		$part = import_part();
		same( 'no promise, but a warning', array( 0, 1 ), array( preg_match( '/never brings back/', $part ), preg_match( '/deleted in Form Vault before the update to version 2 can come back/', $part ) ) );
		press();
		same( 'nothing is guessed: it comes back', 1, count( array_keys( names(), 'P3' ) ) );
		DFV_Privacy::erase( 'p3@example.com' );
		press();
		same( 'from now on it stays away, and the promise is true', array( 0, 1 ), array( count( array_keys( names(), 'P3' ) ), preg_match( '/never brings back/', import_part() ) ) );
	} );
}

group( 'Import: the clean-up deletes before anybody opened wp-admin', static function () {
	version_1();
	DFV_Store::delete_older( '2024-03-04 23:59:59', 500 ); // Dates of today, so nothing.
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2020-01-01 00:00:00' WHERE id = 3" );
	DFV_Store::delete_older( '2020-02-01 00:00:00', 500 );
	DFV_Onboarding::init();
	press();
	same( 'remembered all the same, and the others too', array( 'P1', 'P2', 'P4', 'P5', 'P6' ), names() );
} );

foreach ( array( 'error' => 'fails', 'empty' => 'gives nothing' ) as $how => $what ) {
	foreach ( array( 'ORDER BY ID ASC LIMIT' => 'the next entries', 'COUNT(*) FROM wp_posts' => 'the number of entries', 'FROM wp_postmeta' => 'the fields', "source = 'legacy' AND id >" => 'the copied ones', "source <> 'legacy' AND submitted_at >=" => 'the live ones' ) as $part => $read ) {
		if ( 'empty' === $how && preg_match( '/source|postmeta/', $part ) ) {
			continue; // Nothing copied, nothing live and no fields are normal.
		}
		group( "Import: a read $what: $read", static function () use ( $part, $how ) {
			$old = 'sb_divi_contact_form_db/index.php';
			update_option( 'active_plugins', array( $old ) );
			for ( $i = 1; $i <= 450; $i++ ) {
				old_entry( $i, array( 'Name' => "P$i" ) );
			}
			press( 1 );
			$GLOBALS['wpdb']->fail = array( $part => $how );
			$_REQUEST              = array( '_wpnonce' => 'nonce-dfv_run_import' );
			$to                    = shown( array( 'DFV_Onboarding', 'handle_import' ) );
			$GLOBALS['wpdb']->fail = array();
			same( 'no end: the old plugin stays on, 200 copies, the page has "Continue" and does not go on by itself', array( array( $old ), 200, 0, 1 ), array( get_option( 'active_plugins' ), count( rows() ), preg_match( '/go=/', $to ), preg_match( '/>Continue</', import_part() ) ) );
			same( 'an error, not a result', array( 1, 0 ), array( preg_match( '/The import stopped, because the database did not answer/', $text = import_notice() ), preg_match( '/ of \d+ old/', $text ) ) );
			press();
			same( '"Continue" brings the rest', array( 450, 1, array() ), array( count( rows() ), preg_match( '/450 of 450/', import_notice() ), get_option( 'active_plugins' ) ) );
			same( 'none twice', 450, count( array_unique( names() ) ) );
		} );
	}
}

group( 'Import: the database does not answer at the first page after the update', static function () {
	version_1();
	gone_in_version_1( 'id = 3' );
	foreach ( array( "source = 'legacy' AND id >", 'COUNT(*) FROM wp_posts', 'SELECT ID, post_date, post_date_gmt FROM' ) as $part ) {
		$GLOBALS['wpdb']->fail = array( $part => 'error' );
		DFV_Onboarding::init();
		same( "not remembered as nothing: $part", false, get_option( 'dfv_import_copied' ) );
	}
	$GLOBALS['wpdb']->fail = array();
	DFV_Onboarding::init();
	press();
	same( 'the next page learns it', false, in_array( 'P3', names(), true ) );
} );

group( 'Import: an entry that appears behind it', static function () {
	update_option( 'active_plugins', array( 'sb_divi_contact_form_db/index.php' ) );
	for ( $i = 1; $i <= 250; $i++ ) {
		old_entry( $i, array( 'Name' => "P$i" ), '2024-03-01 09:30:00', array( 'status' => 9 === $i ? 'trash' : 'publish' ) );
	}
	press( 1 );
	$GLOBALS['wpdb']->query( "UPDATE wp_posts SET post_status = 'publish' WHERE ID = 9" ); // Out of the trash, in the middle of it.
	press();
	same( 'the number at the end tells it, and the old plugin stays on', array( 1, 1 ), array( preg_match( '/249 of 250 old enquiries.*1 came during the import/', import_notice() ), count( get_option( 'active_plugins' ) ) ) );
	press();
	same( 'the next press brings it', array( 250, array() ), array( count( rows() ), get_option( 'active_plugins' ) ) );
} );

group( 'Import: PHP is killed in the middle', static function () {
	DFV_Onboarding::init();
	$now = get_date_from_gmt( gmdate( 'Y-m-d H:i:s' ) );
	lead( array( 'name' => 'Both', 'email' => 'both@example.com' ) ); // Saved by both plugins.
	for ( $i = 1; $i <= 60; $i++ ) {
		old_entry( $i, array( 'Name' => "P$i", 'Email' => "p$i@example.com" ) );
	}
	old_entry( 61, array( 'Name' => 'Both', 'Email' => 'both@example.com' ), $now );
	$GLOBALS['wpdb']->fail = array( 'INSERT' => 40 );
	try {
		press( 1 );
	} catch ( Exception $e ) {
		same( 'killed after 40', 41, count( rows() ) );
	}
	$GLOBALS['wpdb']->fail = array();
	$GLOBALS['locks']      = array();
	$memory                = get_option( 'dfv_import_copied' );
	same( 'the memory has the first 25, and the one that was there before', 26, count( $memory['cpt:divi_cf_db'] ) );
	foreach ( array( 'p7@example.com', 'p39@example.com', 'both@example.com' ) as $person ) { // Number 39 was not in the memory.
		DFV_Privacy::erase( $person );
	}
	press();
	same( 'nobody who was erased comes back, nothing else is missing', array( 58, array() ), array( count( rows() ), array_intersect( names(), array( 'P7', 'P39', 'Both' ) ) ) );
	same( 'and it says so', 1, preg_match( '/58 of 61 .*not copied again: 3\./', import_notice() ) );
} );

foreach ( array(
	'all'            => static function () { DFV_Store::delete_by( array( 'all' => true ) ); },
	'a range'        => static function () { DFV_Store::delete_by( array( 'date_from' => '2024-01-01', 'date_to' => '2024-12-31' ) ); },
	'the clean-up'   => static function () { DFV_Store::delete_older( '2024-12-31 00:00:00', 500 ); },
	'a live one too' => static function () { DFV_Privacy::erase( 'both@example.com' ); },
) as $what => $delete ) {
	group( "Import: PHP is killed before it saves anything, then somebody deletes: $what", static function () use ( $delete ) {
		DFV_Onboarding::init();
		lead( array( 'name' => 'Both', 'email' => 'both@example.com' ) );
		for ( $i = 1; $i <= 20; $i++ ) {
			old_entry( $i, array( 'Name' => "P$i" ) );
		}
		old_entry( 21, array( 'Name' => 'Both', 'Email' => 'both@example.com' ), get_date_from_gmt( gmdate( 'Y-m-d H:i:s' ) ) );
		$GLOBALS['wpdb']->fail = array( 'INSERT' => 10 );
		try {
			press( 1 );
		} catch ( Exception $e ) {
			$GLOBALS['locks'] = array();
		}
		$GLOBALS['wpdb']->fail = array();
		$before                = names();
		$delete();
		$gone = array_diff( $before, names() );
		press();
		same( 'none of them comes back, the others come', array( true, array(), 21 - count( $gone ) ), array( count( $gone ) > 0, array_values( array_intersect( $gone, names() ) ), count( rows() ) ) );
	} );
}

group( 'Import: the offer', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	old_entry( 1, array( 'Name' => 'Ann' ) );
	update_option( 'dfv_onboarding_pending', 1 );
	same( 'what to do when somebody asked to be erased, before the click', array( 1, 1 ), array( preg_match( '/asked to be erased\? Delete their enquiry in the old plugin too\./', import_notice() ), preg_match( '/asked to be erased\? Delete their enquiry in the old plugin too\./', import_part() ) ) );
} );

group( 'Import: a website that did it with version 1', static function () {
	old_entry( 1, array( 'Name' => 'Ann' ) );
	old_entry( 2, array( 'Name' => 'Bob' ) );
	foreach ( array( 1 => 'Ann', 2 => 'Bob' ) as $id => $name ) {
		DFV_Store::insert( array( 'source' => 'legacy', 'fields' => array( 'name' => $name, '_legacy_ref' => "cpt:divi_cf_db:$id" ) ) );
	}
	update_option( 'dfv_import_state', array( 'done' => true, 'imported' => 2, 'skipped' => 0 ) );
	DFV_Onboarding::init(); // The first page of wp-admin after the update.
	DFV_Store::delete( 1 );
	DFV_Onboarding::init();
	press();
	same( 'one that is deleted after the update stays away', array( 'Bob' ), array_map( static function ( $r ) { return $r['fields']['name']; }, rows() ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	delete_option( 'dfv_import_copied' );
	DFV_Onboarding::init();
	same( 'without the table it learns nothing', false, get_option( 'dfv_import_copied' ) );
} );

group( 'Import: rights', static function () {
	old_entry( 1, array( 'Name' => 'Ann' ) );
	$_REQUEST                = array( '_wpnonce' => 'nonce-dfv_run_import' );
	$GLOBALS['user']['caps'] = array( 'edit_posts' );
	same( 'not for an editor', 0, strpos( shown( array( 'DFV_Onboarding', 'handle_import' ) ), 'die: ' ) );
	$_REQUEST                = array();
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	same( 'not without the secret of the page', 'nonce', shown( array( 'DFV_Onboarding', 'handle_import' ) ) );
	same( 'nothing happened', 0, count( rows() ) );
} );

group( 'Import: another plugin does it', static function () {
	$none = array( 'found' => 0, 'plugins' => array(), 'readable' => true, 'running' => false, 'done' => false, 'complete' => false, 'moved' => 0, 'left' => 0 );
	same( 'nothing there', array( $none, $none + array( 'ok' => false ) ), array( form_vault_import_status(), form_vault_import_step() ) );
	for ( $i = 1; $i <= 250; $i++ ) {
		old_entry( $i, array( 'Name' => "Person $i", 'Email' => "p$i@example.com" ), gmdate( 'Y-m-d H:i:s', time() - $i * DAY_IN_SECONDS ) );
	}
	update_option( 'dfv_onboarding_pending', 1 );
	update_option( 'active_plugins', array( 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' ) );
	$have = array( 'found' => 250, 'plugins' => array( 'Divi Contact Form DB' ) );
	same( 'only looking starts nothing', array( array_replace( $none, $have ), 0 ), array( form_vault_import_status(), count( rows() ) ) );
	same( 'the first piece', array_replace( $none, $have, array( 'running' => true, 'moved' => 200, 'ok' => true ) ), form_vault_import_step() );
	$GLOBALS['locks']['dfv_import'] = time();
	same( 'in another window at the same time: not now', array( false, 200 ), array( form_vault_import_step()['ok'], count( rows() ) ) );
	unset( $GLOBALS['locks']['dfv_import'] );
	$end = form_vault_import_step();
	same( 'the last one', array_replace( $none, $have, array( 'done' => true, 'complete' => true, 'moved' => 250, 'ok' => true ) ), $end );
	same( 'the same when asked later', array_diff_key( $end, array( 'ok' => 1 ) ), form_vault_import_status() );
	same( 'the offer in wp-admin is gone, the old plugin is the work of the other plugin', array( false, 1 ), array( get_option( 'dfv_onboarding_pending' ), count( get_option( 'active_plugins' ) ) ) );
	old_entry( 300, array( 'Name' => 'Late' ) );
	same( 'one that came later: not complete', array( 251, false ), array( form_vault_import_status()['found'], form_vault_import_status()['complete'] ) );
	old_entry( 301, array(), '2024-03-01 09:30:00', array( 'broken' => true ) );
	form_vault_import_step();
	$end = form_vault_import_step();
	same( 'one that cannot be read: done, not complete, and how many', array( true, false, 251, 1 ), array( $end['done'], $end['complete'], $end['moved'], $end['left'] ) );
	same( 'nothing about a person in it', array(), array_filter( $end, 'is_string' ) );
} );

group( 'The end of an import', static function () {
	$GLOBALS['ended'] = 0;
	add_action( 'form_vault_import_complete', static function () { $GLOBALS['ended']++; } );
	old_entry( 1, array( 'Name' => 'Ann', 'Message' => 'Hello' ), '2024-08-04 11:00:00' );
	old_entry( 2, array( 'Name' => 'Ann', 'Message' => 'Hello', 'Phone' => '-' ), '2024-08-04 11:00:00' );
	old_entry( 3, array( 'Name' => 'Ben', 'Message' => 'Hello' ), '2024-08-04 11:00:01' );
	form_vault_mark_checked( 0, time() );
	press();
	same( 'other plugins hear about it, also after the button', 1, $GLOBALS['ended'] );
	same( 'two copies are one enquiry, three rows', array( 2, 3 ), array( DFV_Store::count(), DFV_Store::count( array( 'copies' => true ) ) ) );
	same( 'new old ones are not checked, whatever was known before', 2, DFV_Store::count( array( 'mail' => 'ask' ) ) );
	form_vault_mark_checked( 0, time() );
	form_vault_import_step();
	same( 'again, nothing new: what is checked stays', array( 2, 0 ), array( $GLOBALS['ended'], DFV_Store::count( array( 'mail' => 'ask' ) ) ) );
	old_entry( 4, array( 'Name' => 'Ben', 'Message' => 'Hello' ), '2024-08-04 11:00:02' );
	form_vault_import_step();
	same( 'a late second copy is found too', array( 2, 4, 3 ), array( DFV_Store::count(), DFV_Store::count( array( 'copies' => true ) ), $GLOBALS['ended'] ) );
	same( 'the status of the import counts rows', 4, form_vault_import_status()['moved'] );
	DFV_Store::delete( rows()[0]['id'] );
	form_vault_import_step();
	same( 'both copies are deleted together and stay away', array( 1, 2 ), array( DFV_Store::count(), DFV_Store::count( array( 'copies' => true ) ) ) );
	old_entry( 5, array( 'Name' => 'Eve', 'Message' => '' ), '2024-08-05 11:00:00' );
	$GLOBALS['wpdb']->fail = array( 'INSERT' => 0 );
	try {
		form_vault_import_step();
	} catch ( Exception $e ) {
		same( 'the server stops', 'killed', $e->getMessage() );
	}
	$GLOBALS['wpdb']->fail = array();
	same( 'nobody is told that it is complete', 4, $GLOBALS['ended'] );
} );

/** The tables of "Advanced CF7 DB". */
function cf7db_tables() {
	$GLOBALS['wpdb']->query( 'CREATE TABLE wp_cf7_vdata ( id INTEGER PRIMARY KEY, created TEXT )' );
	$GLOBALS['wpdb']->query( 'CREATE TABLE wp_cf7_vdata_entry ( id INTEGER PRIMARY KEY AUTOINCREMENT, cf7_id INTEGER, data_id INTEGER, name TEXT, value TEXT )' );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_posts ( ID, post_type, post_status, post_title ) VALUES ( 12, 'wpcf7_contact_form', 'publish', 'Contact form 1' )" );
}

/**
 * One entry of it, as version 2.1.8 saves it at this moment (GMT). $more: form, own = other values for its own fields (null =
 * none), created = another time or null for no line, codes = as version 1.8.7: HTML codes, and the "local" time is GMT.
 */
function cf7db_entry( $id, $fields, $gmt = '2024-03-01 01:30:00', $more = array() ) {
	$more += array( 'form' => 12, 'own' => array(), 'created' => $gmt, 'codes' => false );
	$codes = static function ( $t ) { return htmlspecialchars( $t, ENT_COMPAT, 'UTF-8' ); };
	if ( null !== $more['created'] ) {
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'INSERT INTO wp_cf7_vdata VALUES ( %d, %s )', $id, $more['created'] ) );
	}
	$own = array( 'submit_time' => $more['codes'] ? $gmt : get_date_from_gmt( $gmt ), 'submit_ip' => '198.51.100.7' );
	foreach ( $fields + array_filter( $more['own'] + $own, 'is_string' ) as $name => $value ) {
		$value = is_array( $value ) ? implode( "\n", $value ) : $value;
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'INSERT INTO wp_cf7_vdata_entry ( cf7_id, data_id, name, value ) VALUES ( %d, %d, %s, %s )', $more['form'], $id, $codes( $name ), $more['codes'] ? $codes( $value ) : $value ) );
	}
}

/** Everything in both tables. */
function cf7db_all() {
	return array( $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_cf7_vdata' ), $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_cf7_vdata_entry' ) );
}

group( 'Import from Advanced CF7 DB: one entry', static function () {
	cf7db_tables();
	cf7db_entry( 7, array( 'your-name' => "Nur'Aisyah", 'Your-Email' => 'aisyah@example.com', '电话' => '0123', 'topic' => array( 'Price', 'Visit' ), 'your-message' => "Line 1\nLine 2 \"quoted\" C:\\temp", 'empty' => '', '_wpcf7_container_post' => '5', 'g-recaptcha-response' => 'xyz', '_double' => '1' ), '2024-03-01 01:30:00' );
	$before = cf7db_all();
	press();
	$r = rows()[0];
	same( 'every field with the name that a new enquiry has, nothing of the protection against robots', array( 'your-name' => "Nur'Aisyah", 'your-email' => 'aisyah@example.com', '电话' => '0123', 'topic' => "Price\nVisit", 'your-message' => "Line 1\nLine 2 \"quoted\" C:\\temp", 'empty' => '', 'double' => '1', '_legacy_ref' => 'cf7db:advanced-cf7-db:7' ), $r['fields'] );
	same( 'date, form, IP address', array( '2024-03-01 01:30:00', '12', 'Contact form 1', '198.51.100.7', 'read', 'legacy' ), array_map( 'strval', array( $r['submitted_at'], $r['form_id'], $r['form_name'], $r['ip'], $r['status'], $r['source'] ) ) );
	same( 'nothing is changed in the old tables', $before, cf7db_all() );
	lead( array( 'your-name' => 'Ben' ), array( 'source' => 'cf7', 'form_id' => '12', 'form_name' => 'Contact form 1' ) );
	same( 'old and new enquiries of a form stand together', array( 12 => 'Contact form 1' ), DFV_Store::forms() );
	same( 'nobody knows about its email', 'ask', DFV_Marks::state( DFV_Store::get( 1 ) ) );
} );

group( 'Import from Advanced CF7 DB: when it was', static function () {
	cf7db_tables();
	$one = array( 'your-name' => 'Ann' );
	cf7db_entry( 1, $one + array( 'm' => 'version 2.1.8' ), '2024-03-01 17:30:00' );
	cf7db_entry( 2, $one + array( 'm' => 'version 1.8.7' ), '2022-02-03 17:47:50', array( 'codes' => true ) );
	cf7db_entry( 3, $one + array( 'm' => 'some seconds later' ), '2022-02-03 17:47:50', array( 'codes' => true, 'created' => '2022-02-03 17:48:31' ) );
	cf7db_entry( 4, $one + array( 'm' => 'from a file' ), '2020-05-01 02:00:00', array( 'created' => '2024-06-01 03:00:00' ) );
	cf7db_entry( 5, $one + array( 'm' => 'no time of its own' ), '2024-03-02 01:00:00', array( 'own' => array( 'submit_time' => null ) ) );
	cf7db_entry( 6, $one + array( 'm' => 'broken time' ), '2024-03-03 01:00:00', array( 'own' => array( 'submit_time' => '03/03/2024 9am' ) ) );
	cf7db_entry( 7, $one + array( 'm' => 'no line in the first table' ), '2024-03-04 01:00:00', array( 'created' => null ) );
	cf7db_entry( 8, $one + array( 'm' => 'no time at all' ), '2024-03-04 01:00:00', array( 'created' => null, 'own' => array( 'submit_time' => null ) ) );
	press();
	same( 'the moment of each one, GMT', array( '2024-03-01 17:30:00', '2022-02-03 17:47:50', '2022-02-03 17:48:31', '2020-05-01 02:00:00', '2024-03-02 01:00:00', '2024-03-03 01:00:00', '2024-03-04 01:00:00', '1970-01-01 00:00:00' ), array_column( rows(), 'submitted_at' ) );
	same( 'all eight, the one without a line in the first table too', 1, preg_match( '/8 of 8/', import_notice() ) );
	same( 'the clean-up does not count the one without a date', 1, DFV_Store::count_older( gmdate( 'Y-m-d H:i:s', strtotime( '2021-01-01 UTC' ) ) ) );
} );

group( 'Import from Advanced CF7 DB: codes of HTML', static function () {
	cf7db_tables();
	cf7db_entry( 1, array( 'a&b' => 'Tan & Sons', 'm' => "5 < 6 \"x\" it's" ), '2022-02-03 01:00:00', array( 'codes' => true ) );
	cf7db_entry( 2, array( 'm' => 'Tan &amp; Sons &#039;x&#039;' ) ); // Version 1.8.7 with PHP 8.1.
	cf7db_entry( 3, array( 'm' => 'I wrote &amp; and <b>' ) );      // A newer version: this is what the visitor wrote.
	cf7db_entry( 4, array( 'm' => 'R&D &lt;3' ) );
	press();
	same( 'only what that plugin made is turned back', array( array( 'ab' => 'Tan & Sons', 'm' => "5 < 6 \"x\" it's" ), array( 'm' => "Tan & Sons 'x'" ), array( 'm' => 'I wrote &amp; and <b>' ), array( 'm' => 'R&D &lt;3' ) ), array_map( static function ( $r ) { return array_diff_key( $r['fields'], array( '_legacy_ref' => 1 ) ); }, rows() ) );
} );

group( 'Import from Advanced CF7 DB: entries that are not normal', static function () {
	cf7db_tables();
	settings( array( 'store_ip' => false ) );
	cf7db_entry( 1, array( 'your-name' => '', 'm' => ' ' ) );
	cf7db_entry( 2, array( 'm' => 'form is gone' ), '2024-03-01 01:30:00', array( 'form' => 99 ) );
	cf7db_entry( 3, array( 'm' => 'form is a page now' ), '2024-03-02 01:30:00', array( 'form' => 13 ) );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_posts ( ID, post_type, post_status, post_title ) VALUES ( 13, 'page', 'draft', 'Secret plan' )" );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_cf7_vdata VALUES ( 4, '2024-03-02 01:30:00' )" ); // Without a field: that plugin does not show it either.
	press();
	same( 'one is empty, two are there', array( 2, 1 ), array( count( rows() ), preg_match( '/2 of 3.*1 not copied, because there is no text/', import_notice() ) ) );
	same( 'name of a form that is not there', array( 'Form 99', 'Form 13' ), array_column( rows(), 'form_name' ) );
	same( 'no IP address when the settings say so', array( '', '' ), array_map( 'strval', array_column( rows(), 'ip' ) ) );
	settings( array() );
	cf7db_entry( 5, array( 'm' => 'two addresses' ), '2024-03-02 01:30:00', array( 'own' => array( 'submit_ip' => 'unknown, 198.51.100.9, 10.0.0.1' ) ) );
	cf7db_entry( 6, array( 'm' => 'no address' ), '2024-03-02 02:30:00', array( 'own' => array( 'submit_ip' => '<b>' ) ) );
	press();
	same( 'the first real address', array( '198.51.100.9', '' ), array_slice( array_map( 'strval', array_column( rows(), 'ip' ) ), 2 ) );
} );

group( 'Import from Advanced CF7 DB: many, the button, and again', static function () {
	cf7db_tables();
	$GLOBALS['wpdb']->query( 'BEGIN' );
	for ( $i = 1; $i <= 450; $i++ ) {
		cf7db_entry( $i * 2, array( 'your-name' => "Person $i", 'your-email' => "p$i@example.com" ), gmdate( 'Y-m-d H:i:s', time() - $i * DAY_IN_SECONDS ) );
	}
	$GLOBALS['wpdb']->query( 'COMMIT' );
	update_option( 'dfv_onboarding_pending', 1 );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$offer                   = import_notice();
	same( 'the offer names the plugin and the number', array( 1, 0, 0 ), array( preg_match( '/The old plugin "Advanced CF7 DB" saved 450 enquiries here\./', $offer ), substr_count( $offer, 'Divi' ), substr_count( $offer, 'switched off' ) ) );
	same( 'no word about files when there are none', 0, substr_count( $offer, 'advanced-cf7-upload' ) );
	mkdir( ABSPATH . 'wp-content/uploads/advanced-cf7-upload', 0777, true );
	same( 'with files: keep the folder', array( 1, 0 ), array( substr_count( import_notice(), 'stay in the folder uploads/advanced-cf7-upload, so keep that folder.' ), substr_count( import_notice(), 'only in the email' ) ) );
	update_option( 'active_plugins', array( 'advanced-cf7-db/advanced-cf7-db.php', 'sb_divi_contact_form_db/sb_divi_contact_form_db.php', 'contact-form-7/wp-contact-form-7.php' ) );
	same( 'it is on, and it keeps files: the offer says that Form Vault does not', 1, substr_count( import_notice(), 'a file that a visitor sends is only in the email' ) );
	wipe( ABSPATH . 'wp-content/uploads' );
	same( 'it is on: the offer says that it will be switched off', 1, substr_count( import_notice(), 'the old plugin is switched off' ) );
	press( 1 );
	same( 'the first piece', array( 200, true, 1 ), array( count( rows() ), DFV_Import::state()['running'], substr_count( import_part(), 'Copying: 200 of 450.' ) ) );
	$GLOBALS['wpdb']->fail = array( 'cf7_vdata WHERE id IN' => 'error' );
	press( 1 );
	same( 'the database does not answer: nothing more, and no wrong date', array( 200, 1 ), array( count( rows() ), preg_match( '/did not answer/', import_notice() ) ) );
	$GLOBALS['wpdb']->fail = array( 'SELECT cf7_id, data_id' => 'empty' );
	press( 1 );
	same( 'an empty answer is not the end', array( 200, true ), array( count( rows() ), DFV_Import::state()['running'] ) );
	$GLOBALS['wpdb']->fail = array( 'SELECT DISTINCT data_id' => 'empty' );
	press( 1 );
	same( 'the same for the numbers', array( 200, true ), array( count( rows() ), DFV_Import::state()['running'] ) );
	$GLOBALS['wpdb']->fail = array();
	get_transient( 'dfv_import_result' ) && import_notice();
	press();
	same( 'all of them, each once', array( 450, 450 ), array( count( rows() ), count( array_unique( array_map( static function ( $r ) { return $r['fields']['_legacy_ref']; }, rows() ) ) ) ) );
	same( 'it says so, and only this old plugin is off', array( 1, array( 'sb_divi_contact_form_db/sb_divi_contact_form_db.php', 'contact-form-7/wp-contact-form-7.php' ) ), array( preg_match( '/450 of 450.*The old plugin is switched off now/', import_notice() ), get_option( 'active_plugins' ) ) );
	DFV_Store::delete( rows()[0]['id'] );
	cf7db_entry( 1000, array( 'your-name' => 'New one' ) );
	press();
	same( 'again: only the new one, and the deleted one stays away', array( 450, 1 ), array( count( rows() ), preg_match( '/450 of 451.*not copied again: 1\. New now: 1/', import_notice() ) ) );
} );

group( 'Import from Advanced CF7 DB: while both plugins were on', static function () {
	cf7db_tables();
	$now = gmdate( 'Y-m-d H:i:s' );
	lead( array( 'your-name' => 'Ann', 'topic' => array( 'Price', 'Visit, today' ), 'm' => "Hello\nyou" ), array( 'source' => 'cf7', 'form_id' => '12' ) );
	cf7db_entry( 1, array( 'your-name' => 'Ann', 'topic' => array( 'Price', 'Visit, today' ), 'm' => "Hello\nyou" ), $now );
	cf7db_entry( 2, array( 'your-name' => 'Ann', 'topic' => array( 'Price' ), 'm' => 'Another one' ), $now );
	press();
	same( 'the same enquiry is not there twice', array( 'cf7', 'legacy' ), array_column( rows(), 'source' ) );
} );

group( 'Import from Advanced CF7 DB: a real form while both plugins were on', static function () {
	cf7db_tables();
	$now  = gmdate( 'Y-m-d H:i:s' );
	$url  = 'https://www.example.com/wp-content/uploads/advanced-cf7-upload/';
	$form = new WPCF7_ContactForm( array( 'text*' => 'your-name', 'file' => 'cv', 'captchar' => 'captcha-170', 'quiz' => 'quiz-7', 'checkbox' => 'topic' ) );
	$post = array( 'your-name' => 'Ann', 'cv' => 'a fingerprint', 'captcha-170' => 'XK4P', 'quiz-7' => '7', 'topic' => array( 'Price', 'Visit' ) );
	$file = static function ( $name ) { return array( 'files' => array( 'cv' => array( "/var/www/uploads/wpcf7_uploads/0123/$name" ) ) ); };
	visitor( 'mail_sent', $post, array( 'form' => $form ) + $file( 'My-cv 名.pdf' ) );
	cf7db_entry( 1, array( 'cv' => $url . 'My-cv-名2026123108.pdf' ) + $post, $now );
	press();
	same( 'with a file and a captcha: not there twice', array( 'cf7' ), array_column( rows(), 'source' ) );
	// The enquiry of Form Vault has only the name of the file. The import writes down which file in the folder it is.
	$id   = (int) rows()[0]['id'];
	$dir  = ABSPATH . 'wp-content/uploads/advanced-cf7-upload';
	mkdir( $dir, 0777, true );
	file_put_contents( "$dir/My-cv-名2026123108.pdf", 'x' );
	file_put_contents( "$dir/other.pdf", 'x' );
	$once = rows();
	press();
	same( 'again: nothing changes', $once, rows() );
	same( 'its file is known', array( array( 1 => 'My-cv-名2026123108.pdf' ), array( 'all' => 2, 'alone' => 1 ) ), array( DFV_Files::of( DFV_Store::get( $id ) ), DFV_Files::count() ) );
	$_GET = array( 'view' => $id );
	$page = shown( array( 'DFV_Admin_List', 'render' ) );
	same( 'and it can be downloaded', array( 1, 0 ), array( substr_count( $page, '">My-cv-名2026123108.pdf</a>' ), substr_count( $page, '_files' ) ) );
	$csv = shown( array( 'DFV_Admin_List', 'handle_export' ) );
	same( 'the note is not in the file for Excel', 0, substr_count( $csv, '2026123108' ) );
	DFV_Store::delete( $id );
	clearstatcache();
	same( 'and it goes with the enquiry', array( false, true ), array( is_file( "$dir/My-cv-名2026123108.pdf" ), is_file( "$dir/other.pdf" ) ) );
	wipe( ABSPATH . 'wp-content/uploads' );
	visitor( 'mail_sent', array( '_files' => 'x', '_files[cv]' => 'other.pdf' ) + $post, array( 'form' => new WPCF7_ContactForm( array( 'text*' => 'your-name', 'text' => '_files' ) ) ) );
	same( 'a visitor cannot write this note', array(), DFV_Files::of( rows()[0] ) );
	DFV_Store::delete( rows()[0]['id'] );
	// The address of another person's file in a text field: both plugins save the same text.
	mkdir( $dir, 0777, true );
	file_put_contents( "$dir/victim.pdf", 'x' );
	foreach ( array( $url . 'victim.pdf', 'https://<b>/advanced-cf7-upload/victim.pdf', " {$url}victim.pdf\n" ) as $i => $text ) {
		$typed = array( 'your-name' => "Mallory $i", 'your-message' => $text );
		visitor( 'mail_sent', $typed, array( 'form' => new WPCF7_ContactForm( array( 'text*' => 'your-name', 'textarea' => 'your-message' ) ) ) );
		$mine = (int) max( array_column( rows(), 'id' ) );
		cf7db_entry( 5 + $i, $typed, $now );
		press();
		same( "typed address $i: no note", array( array(), false ), array( DFV_Files::of( DFV_Store::get( $mine ) ), isset( DFV_Store::get( $mine )['fields']['_files'] ) ) );
		DFV_Store::delete( $mine );
		clearstatcache();
		same( "typed address $i: the file stays", true, is_file( "$dir/victim.pdf" ) );
	}
	foreach ( rows() as $row ) {
		DFV_Store::delete( $row['id'] );
	}
	wipe( ABSPATH . 'wp-content/uploads' );
	$there = static function ( $what, $fields, $more = array() ) use ( $now, $post, $url ) {
		static $id = 10;
		$n = count( rows() );
		cf7db_entry( ++$id, $fields + array( 'cv' => $url . 'my-cv-名-2.pdf' ) + $post, $now, $more );
		press();
		same( "$what: there", $n + 1, count( rows() ) );
	};
	$there( 'another person', array( 'your-name' => 'Ben' ) );
	$there( 'another form', array(), array( 'form' => 13 ) );
	$there( 'another file', array( 'cv' => $url . 'passport2026123108.pdf' ) );
	$there( 'a text that only the old plugin has', array( 'cf-branch' => 'Penang' ) );
	$there( 'only a file and nothing to compare', array( 'your-name' => '', 'topic' => '' ) );
	visitor( 'mail_sent', array( 'your-name' => 'Eve', 'cv' => '' ) + $post, array( 'form' => $form ) );
	$there( 'the file is only in the old one', array( 'your-name' => 'Eve' ) );
	visitor( 'mail_sent', array( 'your-name' => 'Tim' ) + $post, array( 'form' => $form ) + $file( '???.pdf' ) );
	$there( 'the name of the file cannot be compared', array( 'your-name' => 'Tim' ) );
} );

group( 'Import from Advanced CF7 DB: the file of a visitor', static function () {
	cf7db_tables();
	$dir = ABSPATH . 'wp-content/uploads/advanced-cf7-upload';
	mkdir( $dir, 0777, true );
	file_put_contents( "$dir/cv-名2026123108.pdf", 'x' );
	cf7db_entry( 4, array( 'your-name' => 'Ann', 'cv' => 'https://www.example.com/wp-content/uploads/advanced-cf7-upload/cv-名2026123108.pdf' ) );
	press();
	same( 'the import leaves it where it is, and finds it', array( array( 1 => 'cv-名2026123108.pdf' ), true ), array( DFV_Files::of( rows()[0] ), is_file( "$dir/cv-名2026123108.pdf" ) ) );
	$before = cf7db_all();
	DFV_Store::delete( rows()[0]['id'] );
	clearstatcache();
	same( 'it goes with the enquiry, and the tables of the old plugin stay as they are', array( false, $before ), array( is_file( "$dir/cv-名2026123108.pdf" ), cf7db_all() ) );
	press();
	same( 'the enquiry does not come back', 0, count( rows() ) );
	wipe( ABSPATH . 'wp-content/uploads' );
} );

group( 'Import from Advanced CF7 DB: what a visitor cannot do', static function () {
	cf7db_tables();
	cf7db_entry( 1, array( 'your-name' => 'Ann', 'submit_user_id' => '1' ) );
	cf7db_entry( 2, array( 'm' => 'Hello' ), '', array( 'created' => null, 'own' => array( 'submit_time' => null ) ) );
	cf7db_entry( 3, array( 'm' => 'Hello' ), '', array( 'created' => null, 'own' => array( 'submit_time' => null ) ) );
	press();
	same( 'make himself a user of the website', array( 0, '1' ), array( (int) rows()[0]['user_id'], rows()[0]['fields']['submit_user_id'] ) );
	same( 'two without any date are not one', 3, DFV_Store::count() );
} );

group( 'Import: two old plugins', static function () {
	cf7db_tables();
	for ( $i = 1; $i <= 3; $i++ ) {
		old_entry( $i, array( 'Name' => "D$i" ), "2024-03-0$i 09:30:00" );
		cf7db_entry( $i, array( 'name' => "C$i" ), "2023-03-0$i 01:30:00" );
	}
	update_option( 'dfv_onboarding_pending', 1 );
	$plugins = array( 'advanced-cf7-db/advanced-cf7-db.php', 'sb_divi_contact_form_db/sb_divi_contact_form_db.php' );
	update_option( 'active_plugins', $plugins );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	same( 'the offer names both', 1, preg_match( '/"Divi Contact Form DB" saved 3 enquiries here\. The old plugin "Advanced CF7 DB" saved 3 enquiries here\./', import_notice() ) );
	same( 'both are in the numbers', array( 6, array( 'Divi Contact Form DB', 'Advanced CF7 DB' ) ), array( form_vault_import_status()['found'], form_vault_import_status()['plugins'] ) );
	$GLOBALS['ended'] = 0;
	add_action( 'form_vault_import_complete', static function () { $GLOBALS['ended']++; } );
	press( 1 );
	$s = form_vault_import_status();
	same( 'the first one is done: it goes on', array( array( 'D1', 'D2', 'D3' ), true, false, false, 3, 0 ), array( names(), $s['running'], $s['done'], $s['complete'], $s['moved'], $GLOBALS['ended'] ) );
	old_entry( 4, array( 'Name' => 'D4' ), '2024-03-04 09:30:00' ); // One that came to the first one in the meantime.
	$pages = press();
	same( 'one click for all, the late one too', array( array( 'D1', 'D2', 'D3', 'C1', 'C2', 'C3', 'D4' ), 2, 1 ), array( names(), $pages, $GLOBALS['ended'] ) );
	same( 'both are off', array( 1, array() ), array( preg_match( '/7 of 7.*The old plugins are switched off now/', import_notice() ), get_option( 'active_plugins' ) ) );
	$s = form_vault_import_status();
	same( 'complete', array( 7, true, true, 7, 0 ), array( $s['found'], $s['done'], $s['complete'], $s['moved'], $s['left'] ) );
	press();
	same( 'again: nothing twice', 7, count( rows() ) );
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_posts' );
	same( 'the old entries of one are deleted: still complete', array( 3, true ), array( form_vault_import_status()['found'], form_vault_import_status()['complete'] ) );
} );

group( 'Import: an old plugin that nobody knew at the time of the first import', static function () {
	old_entry( 1, array( 'Name' => 'D1' ) );
	old_entry( 2, array( 'Name' => 'D2' ) );
	press();
	$state = get_option( 'dfv_import_state' );
	unset( $state['ends'] ); // As version 2.1.0 saved it.
	update_option( 'dfv_import_state', $state );
	same( 'the update alone changes nothing', array( true, true, 2 ), array( form_vault_import_status()['done'], form_vault_import_status()['complete'], form_vault_import_status()['moved'] ) );
	cf7db_tables();
	cf7db_entry( 1, array( 'name' => 'C1' ) );
	$s = form_vault_import_status();
	same( 'now there is more to do, and what was moved counts', array( 3, false, false, 2 ), array( $s['found'], $s['done'], $s['complete'], $s['moved'] ) );
	same( 'the settings offer it', 1, substr_count( import_part(), 'Advanced CF7 DB&quot; saved 1 enquiry here' ) );
	press();
	same( 'only the new one is copied', array( array( 'D1', 'D2', 'C1' ), 1 ), array( names(), preg_match( '/3 of 3.*New now: 1/', import_notice() ) ) );
	same( 'complete', true, form_vault_import_status()['complete'] );
	$GLOBALS['wpdb']->fail = array( 'COUNT( DISTINCT data_id )' => 'error' );
	same( 'the database does not answer: it says so', array( false, false ), array( form_vault_import_status()['readable'], form_vault_import_status()['complete'] ) );
} );

group( 'Import: only one of the two tables', static function () {
	cf7db_tables();
	cf7db_entry( 1, array( 'name' => 'C1' ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_cf7_vdata' );
	same( 'nothing is offered', 0, form_vault_import_status()['found'] );
} );
