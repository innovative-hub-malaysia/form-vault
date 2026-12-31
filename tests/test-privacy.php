<?php
/**
 * Personal data: how long, export, erase.
 *
 * @package FormVault
 */

group( 'Old leads', static function () {
	foreach ( array( 100, 400, 800 ) as $days ) {
		lead( array( 'days' => (string) $days ) );
		$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '" . gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) . "' WHERE id = " . (int) $GLOBALS['wpdb']->insert_id );
	}
	$left = static function () { return array_column( array_column( rows(), 'fields' ), 'days' ); };
	DFV_Cleanup::run();
	same( 'off by default', array( '100', '400', '800' ), $left() );
	foreach ( array( '', '1', 1, '30', 'abc', -365, '365abc', array( 365 ), null, true, 3.5 ) as $broken ) {
		settings( array( 'delete_after_days' => $broken ) );
		DFV_Cleanup::run();
		same( 'a broken setting deletes nothing: ' . json_encode( $broken ), 3, count( $left() ) );
	}
	same( 'older than two years', 1, DFV_Store::age( 730 )['count'] );
	settings( array( 'delete_after_days' => '730' ) );
	DFV_Cleanup::run();
	same( 'two years, chosen by a person', array( '100', '400' ), $left() );
	settings( array( 'delete_after_days' => 365 ) );
	DFV_Cleanup::run();
	same( 'one year', array( '100' ), $left() );
	foreach ( array( 0, 6, -1, '365', null ) as $n ) {
		DFV_Store::delete_older( $n );
	}
	same( 'the store refuses everything under 7 days', array( '100' ), $left() );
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
