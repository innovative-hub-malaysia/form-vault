<?php
/**
 * Form tests, and the functions for GuardNgin.
 *
 * @package FormVault
 */

group( 'The word', static function () {
	add_action( 'dfv_submission_captured', static function () { $GLOBALS['told'] = 1 + ( isset( $GLOBALS['told'] ) ? $GLOBALS['told'] : 0 ); } );
	add_action( 'dfv_test_captured', static function () { $GLOBALS['told_test'] = 1 + ( isset( $GLOBALS['told_test'] ) ? $GLOBALS['told_test'] : 0 ); } );
	$GLOBALS['told']      = 0;
	$GLOBALS['told_test'] = 0;
	foreach ( array( 'IHTEST', ' ihtest please ignore', array( 'x', 'IHTEST' ) ) as $v ) {
		lead( array( 'name' => 'Ann', 'm' => $v ) );
	}
	same( 'three tests', array( 3, 0, 0 ), array( DFV_Store::count( array( 'is_spam' => 2 ) ), DFV_Store::count( array( 'is_spam' => 0 ) ), DFV_Store::count( array( 'is_spam' => 1 ) ) ) );
	same( 'visible in the list without a filter', 3, DFV_Store::count() );
	same( 'nobody is told, no GA4 event', array( 0, 3, '' ), array( $GLOBALS['told'], $GLOBALS['told_test'], $GLOBALS['inline'] ) );
	lead( array( 'name' => 'My IHTEST', 'm' => 'IHTESTING' ) );
	same( 'the word in the middle, or as a part of another one, is a lead', 1, DFV_Store::count( array( 'is_spam' => 0 ) ) );
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'f' => array( 's' => 'IHTEST' ), 'l' => array( 's' => 'IHTEST' ) ) ) );
	lead( array( 'name' => 'Bob' ) );
	same( 'a link with the word cannot hide a lead', 2, DFV_Store::count( array( 'is_spam' => 0 ) ) );
} );

group( 'Thirty days', static function () {
	lead( array( 'm' => 'IHTEST old' ) );
	lead( array( 'm' => 'IHTEST rescued' ) );
	lead( array( 'm' => 'real' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '" . gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ) . "'" );
	lead( array( 'm' => 'IHTEST new' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '" . gmdate( 'Y-m-d H:i:s', time() - 29 * DAY_IN_SECONDS ) . "' WHERE id = 4" );
	DFV_Store::update_fields( 2, array( 'is_spam' => 0 ) );
	DFV_Cleanup::run();
	same( 'only the old test is gone', array( 'IHTEST rescued', 'real', 'IHTEST new' ), array_column( array_column( rows(), 'fields' ), 'm' ) );
	DFV_Cleanup::init();
	same( 'the timer starts by itself', true, wp_next_scheduled( 'dfv_cleanup' ) > time() );
} );

group( 'Status', static function () {
	same( 'empty', array( 'version' => '9.0.0', 'sources' => array( 'cf7' ), 'healthy' => true, 'saves_since' => 0, 'leads_30_days' => 0, 'last_lead' => 0, 'oldest_lead' => 0, 'unsent' => array( 'open' => 0, 'first' => 0, 'last' => 0 ) ), form_vault_status() );
	DFV_Install::remember_start();
	lead( array( 'name' => 'Ann Private', 'email' => 'ann@example.com' ) );
	lead( array( 'name' => 'Ann Private' ) );
	lead( array( 'name' => 'Ann Private' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2025-01-01 00:00:00' WHERE id = 1" );
	$last = gmdate( 'Y-m-d H:i:s', time() - 3600 );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '$last' WHERE id = 3" );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '" . gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ) . "' WHERE id = 2" );
	lead( array( 'm' => 'IHTEST' ) );
	$s = form_vault_status();
	same( 'figures without the test', array( 2, strtotime( "$last UTC" ), strtotime( '2025-01-01 UTC' ) ), array( $s['leads_30_days'], $s['last_lead'], $s['oldest_lead'] ) );
	same( 'nothing about a person', 0, preg_match( '/ann|private|@/i', json_encode( $s ) ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	$s = form_vault_status();
	same( 'no table', array( false, 0 ), array( $s['healthy'], $s['leads_30_days'] ) );
	same( 'no table, no test', false, form_vault_has_test( 12, 0 ) );
} );

group( 'Did the test arrive', static function () {
	$start = time();
	same( 'not yet', false, form_vault_has_test( 'f1', $start ) );
	lead( array( 'm' => 'a real one' ) );
	same( 'a lead is not a test', false, form_vault_has_test( 'f1', $start ) );
	lead( array( 'm' => 'IHTEST' ) );
	same( 'yes', true, form_vault_has_test( 'f1', $start ) );
	same( 'not of another form, not of another time', array( false, false ), array( form_vault_has_test( 'f2', $start ), form_vault_has_test( 'f1', time() + 60 ) ) );
} );

/** As in GuardNgin: it knows its own test by a secret. */
class GuardNgin_Formtest {
	public static $answer = false;
	public static function is_test() {
		if ( 'error' === self::$answer ) {
			throw new Error( 'another version' );
		}
		return self::$answer;
	}
}

group( 'With GuardNgin', static function () {
	GuardNgin_Formtest::$answer = true;
	lead( array( 'name' => 'No word here' ) );
	GuardNgin_Formtest::$answer = false;
	lead( array( 'm' => 'IHTEST' ) ); // GuardNgin looks for the word only in Contact Form 7, this one is of Divi.
	lead( array( 'm' => 'real' ) );
	GuardNgin_Formtest::$answer = 'error';
	lead( array( 'm' => 'real too' ) );
	GuardNgin_Formtest::$answer = false;
	same( 'test, test, lead, lead', array( 2, 2, 0, 0 ), array_map( 'intval', array_column( rows(), 'is_spam' ) ) );
} );

// GuardNgin does not test a form at all when a plugin that is connected to it has a timer and could send an email
// later (GuardNgin_Check_Forms::timer_and_mail). This plugin has a timer, so these words must be nowhere, not even in
// a comment. One exception: the filter that puts the file of a visitor into the email of Divi. It sends nothing itself, and
// GuardNgin knows it since 1.5.17.
$found = array();
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $f ) {
	$path = str_replace( '\\', '/', $f->getPathname() );
	if ( preg_match( '~/(tests|build|\.git)/~', $path ) || ! preg_match( '~\.(php|inc|phtml)$~i', $path ) ) {
		continue;
	}
	if ( preg_match( '~wp_mail|PHPMailer|(?<![\w>:$-])mail\s*\(~i', str_replace( "add_filter( 'wp_mail', array( __CLASS__, 'attach' ) );", '', file_get_contents( $path ) ) ) ) {
		$found[] = basename( $path );
	}
}
same( 'no word that makes GuardNgin refuse the form test', array(), $found );
