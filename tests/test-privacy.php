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

/** So many days go by, with the daily clean-up on each of them. */
function days_later( $days ) {
	$plan = get_option( 'dfv_delete_plan' );
	update_option( 'dfv_delete_plan', array( 'start' => $plan['start'] - $days * DAY_IN_SECONDS ) + $plan );
	update_option( 'dfv_cleanup_log', array_map( static function ( $line ) use ( $days ) {
		return array( 'time' => $line['time'] - $days * DAY_IN_SECONDS ) + $line;
	}, DFV_Cleanup::log() ) );
}

/** So many days go by without a clean-up. Everything that has a date gets older. */
function nobody_comes( $days ) {
	days_later( $days );
	$plan = get_option( 'dfv_delete_plan' );
	update_option( 'dfv_delete_plan', array(
		'ran'   => $plan['ran'] - $days * DAY_IN_SECONDS,
		'limit' => $plan['years'] ? gmdate( 'Y-m-d H:i:s', strtotime( $plan['limit'] . ' UTC' ) - $days * DAY_IN_SECONDS ) : '',
	) + $plan );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = datetime( submitted_at, '-$days days' )" );
}

/** A person saves the tab Data & Privacy. */
function choose( $years ) {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$_REQUEST                = array( 'dfv_settings_nonce' => 'nonce-dfv_save_settings' );
	$_POST                   = array( 'tab' => 'data', 'keep_years' => (string) $years );
	shown( array( 'DFV_Settings_Page', 'handle_save' ) );
}

/** Whole days until the first deletion. */
function wait_days() {
	return (int) round( ( DFV_Cleanup::start() - time() ) / DAY_IN_SECONDS );
}

group( 'New website', static function () {
	settings( null );
	DFV_Settings::maybe_seed_defaults();
	page_load();
	same( '5 years is on, the wait too', array( 5, 30 ), array( DFV_Cleanup::years(), wait_days() ) );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	same( 'no leads, no notice', '', shown( 'do_action', 'admin_notices' ) );
	days_later( 31 );
	update_option( 'dfv_delete_plan', array( 'limit' => DFV_Cleanup::limit( 5, time() - DAY_IN_SECONDS ) ) + get_option( 'dfv_delete_plan' ) );
	foreach ( array( '5 years -2 hours', '4 years', '1 hour' ) as $age ) {
		old_lead( $age ); // The first one got too old since the clean-up of yesterday.
	}
	do_action( 'dfv_cleanup' );
	same( 'a lead that gets older than 5 years goes', array( '4 years', '1 hour' ), left() );
	same( 'one line with date and numbers', array( array( 'time', 'leads', 'tests' ), 1, 0 ), array( array_keys( DFV_Cleanup::log()[0] ), DFV_Cleanup::log()[0]['leads'], DFV_Cleanup::log()[0]['tests'] ) );
	do_action( 'dfv_cleanup' );
	same( 'a day without a deletion writes no line', 1, count( DFV_Cleanup::log() ) );
	$_GET = array( 'tab' => 'data' );
	same( 'the line is on the settings page', true, false !== strpos( shown( array( 'DFV_Settings_Page', 'render' ) ), gmdate( 'Y-m-d', time() + 8 * HOUR_IN_SECONDS ) . ': leads 1, form tests 0' ) );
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
	$start                   = DFV_Cleanup::start();
	same( '5 years, first deletion after 30 days', array( 5, 30 ), array( DFV_Cleanup::years(), wait_days() ) );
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
	same( 'day 29: nothing is deleted, and the date does not move', array( 3, $start - 29 * DAY_IN_SECONDS ), array( count( left() ), DFV_Cleanup::start() ) );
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
		delete_option( 'dfv_delete_plan' );
		settings( array( 'keep_years' => $own ) );
		old_lead( '3 years' );
		old_lead( '1 year' );
		page_load();
		do_action( 'dfv_cleanup' );
		same( "$own stays, and also waits", array( $own, 2 ), array( DFV_Cleanup::years(), count( left() ) ) );
		$GLOBALS['user']['caps'] = array( 'manage_options' );
		same( "$own: notice", $own ? 1 : 0, substr_count( shown( 'do_action', 'admin_notices' ), 'leads older than 2 years' ) );
		days_later( 31 );
		do_action( 'dfv_cleanup' );
		same( "$own: after the wait", $own ? array( '1 year' ) : array( '3 years', '1 year' ), left() );
	}
} );

group( 'Nothing by mistake', static function () {
	old_lead( '12 years' );
	page_load();
	days_later( 31 );
	foreach ( array( '', '11', 11, 'abc', -5, '5 years', array( 5 ), null, true, 3.5 ) as $broken ) {
		settings( array( 'keep_years' => $broken ) );
		do_action( 'dfv_cleanup' );
		same( 'a broken setting deletes nothing: ' . json_encode( $broken ), 1, count( left() ) );
	}
	settings( array() );
	page_load();
	days_later( 31 );
	$good = get_option( 'dfv_delete_plan' );
	foreach ( array( '', 'soon', false, array(), array( 'start' => 'soon' ) + $good, array( 'start' => 0 ) + $good, array( 'limit' => 'x' ) + $good, array( 'rest' => null ) + $good, array_diff_key( $good, array( 'ran' => 1 ) ), array_diff_key( $good, array( 'gap' => 1 ) ) ) as $broken ) {
		update_option( 'dfv_delete_plan', $broken );
		do_action( 'dfv_cleanup' );
		same( 'a broken plan deletes nothing and starts the wait: ' . json_encode( $broken ), array( 1, 30 ), array( count( left() ), wait_days() ) );
	}
	foreach ( array( '', 'abc', '2026-02-30 00:00:00', gmdate( 'Y-m-d H:i:s' ), '2099-01-01 00:00:00', null ) as $before ) {
		same( 'the store refuses ' . json_encode( $before ), 0, DFV_Store::delete_older( $before, 500 ) );
	}
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '1970-01-01 00:00:00'" );
	days_later( 31 );
	do_action( 'dfv_cleanup' );
	same( 'a lead with a broken date stays', 1, count( left() ) );
} );

group( 'Another time', static function () {
	old_lead( '3 years' );
	old_lead( '1 hour' );
	page_load();
	days_later( 40 );
	do_action( 'dfv_cleanup' );
	choose( 2 );
	same( 'shorter: 30 days, and the notice', array( 30, 1 ), array( wait_days(), preg_match( '/older than 2 years .*on that day: 1\./', shown( 'do_action', 'admin_notices' ) ) ) );
	do_action( 'dfv_cleanup' );
	same( 'nothing goes the next night', 2, count( left() ) );
	days_later( 10 );
	choose( 2 );
	same( 'saved again without a change: no new wait', 20, wait_days() );
	choose( 1 );
	same( 'shorter again: 30 days again', 30, wait_days() );
	days_later( 40 );
	choose( 4 );
	same( 'longer: no wait', -10, wait_days() );
	do_action( 'dfv_cleanup' );
	same( 'longer: the lead of 3 years stays', 2, count( left() ) );
	choose( 0 );
	do_action( 'dfv_cleanup' );
	choose( 2 );
	same( 'from "keep" to a number of years: the date is there at once', 30, wait_days() );
	do_action( 'dfv_cleanup' );
	same( 'from "keep" to a number of years', array( 30, 2 ), array( wait_days(), count( left() ) ) );
	days_later( 31 );
	settings( array( 'keep_years' => 1 ) );
	do_action( 'dfv_cleanup' );
	same( 'changed in the database, not on the page', array( 30, 2 ), array( wait_days(), count( left() ) ) );
	days_later( 31 );
	do_action( 'dfv_cleanup' );
	same( 'after the wait', array( '1 hour' ), left() );
} );

group( 'Old leads appear later', static function () {
	page_load();
	days_later( 60 );
	do_action( 'dfv_cleanup' );
	old_lead( '6 years' );
	do_action( 'dfv_cleanup' );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	same( 'an empty vault gets old leads: 30 days, and the notice', array( 1, 30, 1 ), array( count( left() ), wait_days(), preg_match( '/on that day: 1\./', shown( 'do_action', 'admin_notices' ) ) ) );
	days_later( 20 );
	do_action( 'dfv_cleanup' );
	old_lead( '7 years' );
	do_action( 'dfv_cleanup' );
	same( 'more of them during the wait: 30 days again', array( 2, 30 ), array( count( left() ), wait_days() ) );
	days_later( 31 );
	do_action( 'dfv_cleanup' );
	same( 'after the wait', array(), left() );

	// A backup from 8 months ago is put back: all of it is old, the plan too.
	old_lead( '62 months' );
	$plan = get_option( 'dfv_delete_plan' );
	update_option( 'dfv_delete_plan', array( 'limit' => DFV_Cleanup::limit( 5, strtotime( '-8 months' ) ), 'ran' => strtotime( '-8 months' ), 'rest' => 0 ) + $plan );
	page_load();
	do_action( 'dfv_cleanup' );
	same( 'an old backup of the database: 30 days', array( 1, 30 ), array( count( left() ), wait_days() ) );
	days_later( 31 );
	do_action( 'dfv_cleanup' );
	same( 'after the wait it goes', 0, count( left() ) );
	foreach ( array( 31 => array( 1, 30 ), -31 => array( 1, 30 ), 29 => array( 0, -1 ) ) as $days => $want ) {
		old_lead( '62 months' );
		update_option( 'dfv_delete_plan', array( 'ran' => time() - $days * DAY_IN_SECONDS, 'rest' => 1 ) + get_option( 'dfv_delete_plan' ) );
		do_action( 'dfv_cleanup' );
		same( "$days days without a clean-up", $want, array( count( left() ), wait_days() ) );
		days_later( 31 );
		do_action( 'dfv_cleanup' );
	}
	old_lead( '7 years' );
	choose( 6 );
	do_action( 'dfv_cleanup' );
	same( 'a longer time does not hide a new old lead', array( 1, 30 ), array( count( left() ), wait_days() ) );
	days_later( 61 );
	update_option( 'dfv_delete_plan', array( 'ran' => time() - 40 * DAY_IN_SECONDS ) + get_option( 'dfv_delete_plan' ) );
	choose( 7 );
	choose( 8 );
	settings( array( 'keep_years' => 8 ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2012-01-01 00:00:00'" );
	update_option( 'dfv_delete_plan', array( 'rest' => 1 ) + get_option( 'dfv_delete_plan' ) );
	do_action( 'dfv_cleanup' );
	same( 'nor days without a clean-up', array( 1, 30 ), array( count( left() ), wait_days() ) );
} );

/** Many old rows at once, the oldest one last. */
function many( $count, $spam = 0, $from = '2015-01-01' ) {
	$GLOBALS['wpdb']->query( "WITH RECURSIVE n(i) AS ( SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < $count ) INSERT INTO wp_dfv_submissions ( source, fields, is_spam, submitted_at ) SELECT 'divi', '{\"age\":\"' || i || '\"}', $spam, datetime( '$from', '+' || ( 2000 - i ) || ' minutes' ) FROM n" );
}

group( 'Small pieces', static function () {
	many( 1003 );
	many( 200, 2, gmdate( 'Y-m-d', time() - 40 * DAY_IN_SECONDS ) );
	old_lead( '1 year' );
	page_load();
	days_later( 31 );
	$seen = array();
	for ( $day = 0; $day < 4; $day++ ) {
		do_action( 'dfv_cleanup' );
		do_action( 'dfv_cleanup' );
		$seen[] = count( rows() );
		days_later( 1 );
	}
	same( '500 a day, leads and tests together, also when it runs twice', array( 704, 204, 1, 1 ), $seen );
	same( 'one line for each day', array( array( 300, 500, 203 ), array( 200, 0, 0 ) ), array( array_column( DFV_Cleanup::log(), 'leads' ), array_column( DFV_Cleanup::log(), 'tests' ) ) );
	many( 501 );
	DFV_Cleanup::wait();
	days_later( 31 );
	do_action( 'dfv_cleanup' );
	same( 'the oldest ones first', array( '1 year', '1' ), left() );
	update_option( 'dfv_cleanup_log', array_fill( 0, 60, array( 'time' => 1, 'leads' => 1, 'tests' => 0 ) ) );
	do_action( 'dfv_cleanup' );
	same( 'the log stays short', array( 60, true ), array( count( DFV_Cleanup::log() ), DFV_Cleanup::log()[59]['time'] > 1 ) );
} );

group( 'Few visitors', static function () {
	$first = array();
	$left  = array();
	$early = array();
	foreach ( array( 1, 4, 10, 35, 60, 200 ) as $every ) {
		$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
		delete_option( 'dfv_delete_plan' );
		delete_option( 'dfv_cleanup_log' );
		many( 1503 );
		old_lead( '58 months' );
		old_lead( '1 day' );
		page_load();
		$first[ $every ] = 0;
		$early[ $every ] = 0;
		for ( $day = $every; $day <= 1200; $day += $every ) {
			nobody_comes( $every );
			$before = count( rows() );
			$start  = DFV_Cleanup::start();
			do_action( 'dfv_cleanup' );
			if ( count( rows() ) < $before ) {
				$first[ $every ]  = $first[ $every ] ?: $day;
				$early[ $every ] += $start > time() ? 1 : 0;
			}
		}
		$left[ $every ] = count( rows() );
	}
	same( 'a clean-up every 1, 4, 10, 35, 60 or 200 days: the first deletion comes after one wait, or after two', array( 1 => 30, 4 => 32, 10 => 30, 35 => 70, 60 => 120, 200 => 400 ), $first );
	same( 'no deletion while a wait runs', 0, array_sum( $early ) );
	same( 'the leads that are too old are gone', array( 1 => 1, 4 => 1, 10 => 1, 35 => 1, 60 => 1, 200 => 5 ), $left );

	$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
	delete_option( 'dfv_delete_plan' );
	many( 1503 );
	page_load();
	$left = array();
	foreach ( array( 5, 35, 3, 75, 2, 160, 4, 330 ) as $days ) {
		nobody_comes( $days );
		do_action( 'dfv_cleanup' );
		$left[] = count( rows() );
	}
	same( 'sometimes a few days, sometimes many: at most one new wait before each deletion', array( 1503, 1503, 1503, 1003, 503, 503, 503, 3 ), $left );
} );

group( 'Off for a long time', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$told = static function () {
		return array( count( left() ), wait_days(), 1 === preg_match( '/on that day: 1\./', shown( 'do_action', 'admin_notices' ) ) );
	};
	old_lead( '6 years' );
	page_load();
	nobody_comes( 40 );
	do_action( 'dfv_cleanup' );
	same( 'switched off just after the installation: the wait starts again, with the notice', array( 1, 30, true ), $told() );
	nobody_comes( 5 );
	do_action( 'dfv_cleanup' );
	same( 'the wait goes on, it does not start again', array( 1, 25, true ), $told() );
	nobody_comes( 26 );
	do_action( 'dfv_cleanup' );
	same( 'then the lead goes', 0, count( left() ) );

	// A daily website for months, then a backup from 8 months ago is put back: all of its dates are old.
	nobody_comes( 100 );
	update_option( 'dfv_delete_plan', array( 'ran' => time() ) + get_option( 'dfv_delete_plan' ) );
	old_lead( '58 months' );
	nobody_comes( 240 );
	do_action( 'dfv_cleanup' );
	same( 'an old backup: one wait, with the notice', array( 1, 30, true ), $told() );
	nobody_comes( 31 );
	do_action( 'dfv_cleanup' );
	same( 'then the lead goes, only one wait', 0, count( left() ) );

	// Known: a backup that was made in such a wait gets no second one, because no deletion came in between.
	nobody_comes( 40 );
	do_action( 'dfv_cleanup' );
	same( '40 days without a clean-up: a wait', 30, wait_days() );
	old_lead( '58 months' );
	nobody_comes( 240 );
	do_action( 'dfv_cleanup' );
	same( 'an old backup from the time of that wait', 0, count( left() ) );

	// Also not when a person chose a shorter time in it.
	nobody_comes( 40 );
	old_lead( '4 years' );
	do_action( 'dfv_cleanup' );
	choose( 3 );
	same( 'a shorter time in that wait: 30 days, and the notice', array( 1, 30, true ), $told() );
	nobody_comes( 40 );
	do_action( 'dfv_cleanup' );
	same( 'after them the lead goes', 0, count( left() ) );
	choose( 5 );

	// A visit in the wait, or a longer time to keep the leads, changes nothing about that.
	nobody_comes( 70 );
	old_lead( '9 years' );
	do_action( 'dfv_cleanup' );
	nobody_comes( 20 );
	do_action( 'dfv_cleanup' );
	choose( 6 );
	nobody_comes( 61 );
	do_action( 'dfv_cleanup' );
	same( 'one visit in the wait: the lead goes after it', 0, count( left() ) );
	choose( 5 );
	nobody_comes( 31 );
	do_action( 'dfv_cleanup' );

	nobody_comes( -700 );
	old_lead( '6 years' );
	do_action( 'dfv_cleanup' );
	same( 'the clock of the server was two years ahead: a normal wait', array( 1, 30, true ), $told() );
	nobody_comes( -700 );
	do_action( 'dfv_cleanup' );
	same( 'also when it happens again', 30, wait_days() );
} );

group( 'Import of old leads', static function () {
	page_load();
	days_later( 60 );
	$GLOBALS['wpdb']->query( 'CREATE TABLE wp_old ( id INTEGER PRIMARY KEY, name TEXT, date TEXT )' );
	$GLOBALS['wpdb']->query( "INSERT INTO wp_old VALUES ( 1, 'Ann', '2014-05-05 10:00:00' )" );
	add_filter( 'dfv_legacy_source', static function () { return array( 'type' => 'table', 'name' => 'wp_old' ); } );
	$r = DFV_Import::run();
	same( 'the old lead is there with its date', array( 1, 'legacy', '2014-05-05 10:00:00' ), array( $r['imported'], rows()[0]['source'], rows()[0]['submitted_at'] ) );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	same( 'the notice is there at once', array( 30, 1 ), array( wait_days(), preg_match( '/on that day: 1\./', shown( 'do_action', 'admin_notices' ) ) ) );
	do_action( 'dfv_cleanup' );
	same( 'and it does not go the next day', 1, count( rows() ) );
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
	DFV_Cleanup::wait();
	days_later( 31 );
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
	lead( array( 'name' => 'Client', 'text' => 'I typed this for client@example.com' ) );
	$GLOBALS['user']['id'] = 0;
	lead( array( 'emails' => array( 'x', 'ann@example.com' ) ) );
	$GLOBALS['users'] = array( 'ann@example.com' => 7 );
	DFV_Privacy::init();
	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
	$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
	$out       = call_user_func( $exporters['form-vault']['callback'], 'ann@example.com', 1 );
	same( 'export: field, list, user, but not the data of another person', array( 'form-vault-1', 'form-vault-6', 'form-vault-4' ), array_column( $out['data'], 'item_id' ) );
	same( 'finished', true, $out['done'] );
	$data = array_column( $out['data'][0]['data'], 'value', 'name' );
	same( 'with address and page data', array( 'Ann', '203.0.113.9', false ), array( $data['name'], $data['IP address'], isset( $data['mail'] ) ) );
	$out = call_user_func( $erasers['form-vault']['callback'], 'ANN@example.com', 1 );
	same( 'erase', array( true, true, true ), array( $out['items_removed'], $out['items_retained'], $out['done'] ) );
	same( 'only those with the address itself are gone', array( '2', '3', '4', '5' ), array_map( 'strval', array_column( rows(), 'id' ) ) );
	same( 'the ones of the user are in the message', array( 1, 1 ), array( count( $out['messages'] ), preg_match( '/#4 \(\d{4}-\d\d-\d\d\), #5 \(\d{4}-\d\d-\d\d\)/', $out['messages'][0] ) ) );
	$out = call_user_func( $erasers['form-vault']['callback'], 'joann@example.com', 1 );
	same( 'nothing kept, no message', array( true, false, array() ), array( $out['items_removed'], $out['items_retained'], $out['messages'] ) );
	foreach ( array( '', '%', 'nobody', '@' ) as $bad ) {
		call_user_func( $erasers['form-vault']['callback'], $bad, 1 );
	}
	same( 'no address deletes nothing', 3, count( rows() ) );
} );
