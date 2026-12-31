<?php
/**
 * Personal data: how long, export, erase.
 *
 * @package FormVault
 */

/** A lead from some time ago, for example "6 years". */
function old_lead( $age, $more = array() ) {
	$id = lead( array( 'age' => $age ) + $more );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '" . gmdate( 'Y-m-d H:i:s', strtotime( "-$age" ) ) . "' WHERE id = " . (int) $id );
	return $id;
}

/** The leads that are still there. */
function left() {
	return array_column( array_column( rows(), 'fields' ), 'age' );
}

/** A page load of the plugin. */
function page_load() {
	remove_filter( 'admin_notices', array( 'DFV_Cleanup', 'notice' ) );
	remove_filter( 'dfv_cleanup', array( 'DFV_Cleanup', 'run' ) );
	forget_settings();
	DFV_Cleanup::init();
}

/** So many days go by for the first deletion. */
function days_later( $days ) {
	update_option( 'dfv_delete_from', get_option( 'dfv_delete_from' ) - $days * DAY_IN_SECONDS );
}

group( 'New website', static function () {
	settings( null );
	DFV_Settings::maybe_seed_defaults();
	page_load();
	same( '5 years is on', array( 5, true ), array( DFV_Cleanup::years(), DFV_Cleanup::start() <= time() ) );
	foreach ( array( '6 years', '4 years', '1 hour' ) as $age ) {
		old_lead( $age );
	}
	do_action( 'dfv_cleanup' );
	same( 'older than 5 years goes', array( '4 years', '1 hour' ), left() );
	same( 'one line with date and numbers', array( array( 'time', 'leads', 'tests' ), 1, 0 ), array( array_keys( DFV_Cleanup::log()[0] ), DFV_Cleanup::log()[0]['leads'], DFV_Cleanup::log()[0]['tests'] ) );
	do_action( 'dfv_cleanup' );
	same( 'a day without a deletion writes no line', 1, count( DFV_Cleanup::log() ) );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$_GET                    = array( 'tab' => 'data' );
	same( 'the line is on the settings page', true, false !== strpos( shown( array( 'DFV_Settings_Page', 'render' ) ), gmdate( 'Y-m-d', time() + 8 * HOUR_IN_SECONDS ) . ': leads 1, form tests 0' ) );
	settings( array( 'keep_years' => '3' ) );
	do_action( 'dfv_cleanup' );
	same( 'three years, chosen by a person', array( '1 hour' ), left() );
} );

group( 'Website from 1.x', static function () {
	$old = DFV_Settings::defaults();
	unset( $old['keep_years'], $old['ga4_cf7'] );
	$old['store_ip'] = false;
	update_option( 'dfv_settings', $old );
	old_lead( '6 years', array( 'name' => 'Ann Private' ) );
	old_lead( '59 months' );
	$border = old_lead( '4 years' );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '" . gmdate( 'Y-m-d H:i:s', strtotime( '-5 years', time() + 10 * DAY_IN_SECONDS ) ) . "' WHERE id = $border" );
	DFV_Cleanup::run();
	same( 'the timer before the first page load deletes nothing', 3, count( left() ) );
	page_load();
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$start                   = (int) get_option( 'dfv_delete_from' );
	same( '5 years, first deletion after 30 days', array( 5, true ), array( DFV_Cleanup::years(), abs( $start - time() - 30 * DAY_IN_SECONDS ) < 5 ) );
	do_action( 'dfv_cleanup' );
	same( 'nothing is deleted today', 3, count( left() ) );
	$notice = shown( 'do_action', 'admin_notices' );
	same( 'notice: time, date, number on that day', 1, preg_match( '/older than 5 years will be deleted, starting on ' . ( new DateTimeImmutable( "@$start" ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' ) . '\..*too old on that day: 2\./', $notice ) );
	same( 'notice: export and setting', array( true, true ), array( false !== strpos( $notice, 'action=dfv_export_csv' ), false !== strpos( $notice, 'page=dfv-settings' ) ) );
	$_GET = array( 'tab' => 'data' );
	same( 'the settings page says it too', true, false !== strpos( shown( array( 'DFV_Settings_Page', 'render' ) ), 'Until then nothing is deleted.' ) );
	$GLOBALS['screen'] = 'edit-post';
	same( 'not on every screen', '', shown( 'do_action', 'admin_notices' ) );
	$GLOBALS['screen']       = 'plugins';
	$GLOBALS['user']['caps'] = array( 'edit_posts' );
	same( 'not for an editor', '', shown( 'do_action', 'admin_notices' ) );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	days_later( 29 );
	page_load();
	do_action( 'dfv_cleanup' );
	same( 'day 29: nothing is deleted, and the date does not move', array( 3, $start - 29 * DAY_IN_SECONDS ), array( count( left() ), (int) get_option( 'dfv_delete_from' ) ) );
	days_later( 2 );
	page_load();
	do_action( 'dfv_cleanup' );
	same( 'day 31: the old one goes', 2, count( left() ) );
	same( 'the notice is gone', '', shown( 'do_action', 'admin_notices' ) );
	same( 'nothing about a person in the log', 0, preg_match( '/ann|private|@/i', json_encode( get_option( 'dfv_cleanup_log' ) ) ) );
} );

group( 'The own time of a website', static function () {
	foreach ( array( 2, 0 ) as $own ) {
		$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
		delete_option( 'dfv_delete_from' );
		settings( array( 'keep_years' => $own ) );
		old_lead( '3 years' );
		old_lead( '1 year' );
		page_load();
		do_action( 'dfv_cleanup' );
		same( "$own stays, and also waits", array( $own, 2 ), array( DFV_Cleanup::years(), count( left() ) ) );
		$GLOBALS['user']['caps'] = array( 'manage_options' );
		same( "$own: notice", $own ? 1 : 0, substr_count( shown( 'do_action', 'admin_notices' ), 'older than 2 years' ) );
		days_later( 31 );
		do_action( 'dfv_cleanup' );
		same( "$own: after the wait", $own ? array( '1 year' ) : array( '3 years', '1 year' ), left() );
	}
} );

group( 'Nothing by mistake', static function () {
	page_load();
	old_lead( '12 years' );
	foreach ( array( '', '11', 11, 'abc', -5, '5 years', array( 5 ), null, true, 3.5 ) as $broken ) {
		settings( array( 'keep_years' => $broken ) );
		do_action( 'dfv_cleanup' );
		same( 'a broken setting deletes nothing: ' . json_encode( $broken ), 1, count( left() ) );
	}
	settings( array() );
	foreach ( array( '', 'soon', '-1', false ) as $broken ) {
		update_option( 'dfv_delete_from', $broken );
		do_action( 'dfv_cleanup' );
		same( 'a broken start deletes nothing: ' . json_encode( $broken ), 1, count( left() ) );
	}
	page_load();
	same( 'and is set again, with the wait', true, DFV_Cleanup::start() > time() + 29 * DAY_IN_SECONDS );
	foreach ( array( '', 'abc', '2026-02-30 00:00:00', gmdate( 'Y-m-d H:i:s' ), '2099-01-01 00:00:00', null ) as $before ) {
		same( 'the store refuses ' . json_encode( $before ), 0, DFV_Store::delete_older( $before, 500 ) );
	}
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '1970-01-01 00:00:00'" );
	update_option( 'dfv_delete_from', time() - 5 );
	do_action( 'dfv_cleanup' );
	same( 'a lead with a broken date stays', 1, count( left() ) );
	delete_option( 'dfv_delete_from' );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	page_load();
	same( 'a table that cannot be read sets no start', 0, DFV_Cleanup::start() );
} );

group( 'Small pieces', static function () {
	page_load();
	$GLOBALS['wpdb']->query( "WITH RECURSIVE n(i) AS ( SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 1203 ) INSERT INTO wp_dfv_submissions ( source, fields, is_spam, submitted_at ) SELECT 'divi', '{\"age\":\"' || i || '\"}', 0, datetime( '2015-01-01', '+' || ( 2000 - i ) || ' minutes' ) FROM n" );
	old_lead( '1 year' );
	$seen = array();
	for ( $day = 0; $day < 4; $day++ ) {
		do_action( 'dfv_cleanup' );
		$seen[] = count( rows() );
	}
	same( '500 a day', array( 704, 204, 1, 1 ), $seen );
	same( 'one line for each day', array( 500, 500, 203 ), array_column( DFV_Cleanup::log(), 'leads' ) );
	$GLOBALS['wpdb']->query( "WITH RECURSIVE n(i) AS ( SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 501 ) INSERT INTO wp_dfv_submissions ( source, fields, is_spam, submitted_at ) SELECT 'divi', '{\"age\":\"' || i || '\"}', 0, datetime( '2015-01-01', '+' || ( 2000 - i ) || ' minutes' ) FROM n" );
	do_action( 'dfv_cleanup' );
	same( 'the oldest ones first', array( '1 year', '1' ), left() );
	update_option( 'dfv_cleanup_log', array_fill( 0, 60, array( 'time' => 1, 'leads' => 1, 'tests' => 0 ) ) );
	do_action( 'dfv_cleanup' );
	same( 'the log stays short', array( 60, true ), array( count( DFV_Cleanup::log() ), DFV_Cleanup::log()[59]['time'] > 1 ) );
} );

group( 'Import of old leads', static function () {
	page_load();
	$GLOBALS['wpdb']->query( 'CREATE TABLE wp_old ( id INTEGER PRIMARY KEY, name TEXT, date TEXT )' );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_old VALUES ( 1, 'Ann', '2014-05-05 10:00:00' )" );
	add_filter( 'dfv_legacy_source', static function () { return array( 'type' => 'table', 'name' => 'wp_old' ); } );
	$r = DFV_Import::run();
	same( 'the old lead is there with its date', array( 1, 'legacy', '2014-05-05 10:00:00' ), array( $r['imported'], rows()[0]['source'], rows()[0]['submitted_at'] ) );
	do_action( 'dfv_cleanup' );
	same( 'and does not go the next day', array( 1, true ), array( count( rows() ), DFV_Cleanup::start() > time() + 29 * DAY_IN_SECONDS ) );
} );

group( 'Files', static function () {
	page_load();
	$file = ABSPATH . 'wpcf7_uploads/cv.pdf';
	is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0777, true );
	file_put_contents( $file, 'x' );
	$form = new WPCF7_ContactForm( array( 'file' => 'cv' ) );
	$s    = new WPCF7_Submission();
	list( $s->form, $s->posted, $s->files ) = array( $form, array( 'cv' => 'a94a8fe5' ), array( 'cv' => array( $file ) ) );
	WPCF7_Submission::$instance = $s;
	$source = new DFV_Source_CF7();
	$source->on_sent();
	WPCF7_Submission::$instance = null;
	same( 'Form Vault keeps no file, only its name', array( array( 'cv' => 'cv.pdf', '_mail' => 'sent' ) ), array_column( rows(), 'fields' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2015-01-01 00:00:00'" );
	do_action( 'dfv_cleanup' );
	same( 'the lead goes, the file of the form plugin is not touched', array( 0, true ), array( count( rows() ), is_file( $file ) ) );
} );

group( 'Delete a range', static function () {
	lead( array( 'a' => 'b' ) );
	foreach ( array( array( 'garbage', '2099-01-01' ), array( '2026-02-30', '2099-01-01' ), array( '2020-01-01', '' ), array( '', '2099-01-01' ) ) as $r ) {
		same( 'a day that does not exist deletes nothing: ' . implode( ' ', $r ), 0, DFV_Store::delete_by( array( 'date_from' => $r[0], 'date_to' => $r[1] ) ) );
	}
	same( 'a real range', 1, DFV_Store::delete_by( array( 'date_from' => '2020-01-01', 'date_to' => '2099-01-01' ) ) );
} );

group( 'Export and erase', static function () {
	lead( array( 'name' => 'Ann', 'email' => 'Ann@Example.com ' ), array( 'mail' => 'sent' ) );
	lead( array( 'name' => 'Joann', 'email' => 'joann@example.com' ) );
	lead( array( 'name' => 'Bob', 'email' => 'bob@example.com', 'message' => 'please write to ann@example.com', 'phone' => '' ) );
	$GLOBALS['user']['id'] = 7;
	lead( array( 'question' => 'sent while logged in' ) );
	$GLOBALS['user']['id'] = 0;
	lead( array( 'emails' => array( 'x', 'ann@example.com' ) ) );
	$GLOBALS['users'] = array( 'ann@example.com' => 7 );
	DFV_Privacy::init();
	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
	$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
	$out       = call_user_func( $exporters['form-vault']['callback'], 'ann@example.com', 1 );
	same( 'export: field, list, user', array( 'form-vault-1', 'form-vault-4', 'form-vault-5' ), array_column( $out['data'], 'item_id' ) );
	same( 'finished', true, $out['done'] );
	$data = array_column( $out['data'][0]['data'], 'value', 'name' );
	same( 'with address and page data', array( 'Ann', '203.0.113.9', false ), array( $data['name'], $data['IP address'], isset( $data['mail'] ) ) );
	$out = call_user_func( $erasers['form-vault']['callback'], 'ANN@example.com', 1 );
	same( 'erase', array( true, false, true ), array( $out['items_removed'], $out['items_retained'], $out['done'] ) );
	same( 'the others stay', array( 'Joann', 'Bob' ), array_column( array_column( rows(), 'fields' ), 'name' ) );
	foreach ( array( '', '%', 'nobody', '@' ) as $bad ) {
		call_user_func( $erasers['form-vault']['callback'], $bad, 1 );
	}
	same( 'no address deletes nothing', 2, count( rows() ) );
} );
