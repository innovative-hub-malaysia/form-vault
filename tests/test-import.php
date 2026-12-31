<?php
/**
 * The import from the plugin "Divi Contact Form DB". Every person in here is invented.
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
	$GLOBALS['wpdb']->query( 'ALTER TABLE wp_dfv_submissions RENAME TO away' );
	ini_set( 'error_log', '/dev/null' );
	press();
	ini_restore( 'error_log' );
	$GLOBALS['wpdb']->query( 'ALTER TABLE away RENAME TO wp_dfv_submissions' );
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
