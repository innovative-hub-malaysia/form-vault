<?php
/**
 * What is known about the email of an enquiry, "done", and second copies of the old plugin.
 *
 * @package FormVault
 */

/** An enquiry of the old plugin. */
function legacy( $time, $fields, $more = array() ) {
	return DFV_Store::insert( $more + array( 'source' => 'legacy', 'status' => 'read', 'submitted_at' => gmdate( 'Y-m-d H:i:s', $time ), 'fields' => $fields ) );
}

/** Row id => state, without second copies. */
function states() {
	$out = array();
	foreach ( rows() as $row ) {
		$out[ (int) $row['id'] ] = DFV_Marks::state( $row );
	}
	return $out;
}

/** Second copy => first one. */
function copies_of() {
	$out = array();
	foreach ( rows( array( 'copies' => true ) ) as $row ) {
		if ( isset( $row['fields']['_double'] ) ) {
			$out[ (int) $row['id'] ] = $row['fields']['_double'];
		}
	}
	return $out;
}

group( 'Second copies', static function () {
	$t   = strtotime( '2024-08-04 03:00:00 UTC' );
	$ann = array( 'name' => 'Ann', 'email' => 'ann@example.com', 'message' => 'Hello' );
	legacy( $t, $ann + array( '_legacy_ref' => 'a:1' ) );                       // 1
	legacy( $t, array_reverse( $ann ) + array( 'phone' => '-', '_legacy_ref' => 'a:2' ) ); // 2: the same, in another order.
	legacy( $t, array( 'name' => 'Ben' ) + $ann );                              // 3: somebody else in this second.
	legacy( $t + 1, array( 'name' => 'Ben' ) + $ann );                          // 4: one second later.
	legacy( $t + 1, array( 'name' => 'Ann' ) );                                 // 5: only a part of the same texts.
	legacy( $t + 60, $ann );                                                    // 6: sent again after a minute.
	legacy( $t + 86400 * 3, $ann );                                             // 7: days later.
	legacy( $t + 600, $ann, array( 'is_spam' => 1 ) );                          // 8: a person marked only one as spam.
	legacy( $t + 600, $ann );                                                   // 9
	legacy( $t + 900, array( 'name' => '-' ) );                                 // 10: no text at all.
	legacy( $t + 900, array( 'name' => '' ) );                                  // 11
	lead( $ann );                                                               // 12: live, two at once are two.
	lead( $ann );                                                               // 13
	$all = rows( array( 'copies' => true ) );
	DFV_Marks::fold();
	same( 'only real copies', array( 2 => 1, 4 => 3 ), copies_of() );
	same( 'nothing is deleted, no text is changed', array_map( static function ( $r ) { return $r['fields']; }, $all ), array_map( static function ( $r ) { unset( $r['fields']['_double'] ); return $r['fields']; }, rows( array( 'copies' => true ) ) ) );
	same( 'the other columns neither', array_map( static function ( $r ) { unset( $r['fields'] ); return $r; }, $all ), array_map( static function ( $r ) { unset( $r['fields'] ); return $r; }, rows( array( 'copies' => true ) ) ) );
	$GLOBALS['wpdb']->fail = array( 'SELECT' => 'error' );
	DFV_Marks::fold();
	$GLOBALS['wpdb']->fail = array();
	same( 'the work is done once', 'done', get_option( 'dfv_folded' ) );
	$lead = array( 'is_spam' => 0 );
	same( 'each enquiry is counted once', array( 10, 10, 10, 2 ), array( DFV_Store::count( $lead ), count( DFV_Store::query( $lead ) ), array_sum( DFV_Store::group_count( 'source', $lead ) ), form_vault_status()['leads_30_days'] ) );
	same( 'also by day, by age and in all', array( 8, 9, 11 ), array( array_sum( DFV_Store::daily_counts( $lead + array( 'date_to' => '2025-01-01' ) ) ), DFV_Store::count_older( '2025-01-01 00:00:00' ), DFV_Store::age()['count'] ) );
	list( $table ) = csv( rows( array( 'date_to' => '2025-01-01' ) ) );
	same( 'and in the file for Excel', 10, count( $table ) );
	$html = listed( array( 'view' => 2 ) );
	same( 'a link to the second copy shows the first, with its number', array( 1, 1 ), array( preg_match( '~<dt>Number</dt><dd>1</dd>~', $html ), substr_count( $html, 'The second copy is kept, number 2.' ) ) );
	press_button( array( 'do' => 'spam', 'id' => 3 ) );
	same( 'spam: both', array( 1, 1 ), array( (int) DFV_Store::get( 3 )['is_spam'], (int) DFV_Store::get( 4 )['is_spam'] ) );
	press_button( array( 'do' => 'delete', 'id' => 1 ) );
	same( 'deleted: both', array( null, null, true ), array( DFV_Store::get( 1 ), DFV_Store::get( 2 ), null !== DFV_Store::get( 3 ) ) );
} );

group( 'Numbers that look alike', static function () {
	$t = strtotime( '2024-08-04 03:00:00 UTC' );
	for ( $i = 1; $i <= 24; $i++ ) {
		legacy( $t + 10 * (int) ( ( $i - 1 ) / 2 ), array( 'name' => 'P' . (int) ( ( $i - 1 ) / 2 ) ) );
	}
	DFV_Marks::fold();
	same( 'the copies of 1 are not the ones of 11 and 13', array( array( 2 ), array( 12 ), array( 14 ), array() ), array( DFV_Store::copies( 1 ), DFV_Store::copies( 11 ), DFV_Store::copies( 13 ), DFV_Store::copies( 2 ) ) );
	DFV_Store::delete( 1 );
	same( 'so only two rows go', 22, DFV_Store::count( array( 'copies' => true ) ) );
	same( 'a range counts what a person sees, and both copies go', array( 1, 20 ), array( DFV_Store::delete_by( array( 'id' => 3 ) ), DFV_Store::count( array( 'copies' => true ) ) ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2010-01-01 00:00:00' WHERE id = 5" );
	same( 'too old: the first goes, and its copy does not stay behind where nobody sees it', array( 1, null ), array( DFV_Store::delete_older( '2011-01-01 00:00:00', 100 ), DFV_Store::get( 6 ) ) );
} );

group( 'A copy of a copy', static function () {
	$t   = strtotime( '2024-08-04 03:00:00 UTC' );
	$ann = array( 'name' => 'Ann', 'message' => 'Hello' );
	legacy( $t, $ann );     // 1
	legacy( $t + 2, $ann ); // 2
	DFV_Marks::fold();
	form_vault_mark_unsent( array( $t ) );
	DFV_Marks::done( array( 'id' => 1 ) );
	legacy( $t - 1, $ann ); // 3: comes with a later import, and is the first one now.
	DFV_Marks::imported( gmdate( 'Y-m-d H:i:s', $t - 1 ) );
	DFV_Marks::fold();
	same( 'all belong to the first one, with what is known', array( array( 1 => 3, 2 => 3 ), array( 3 => 'done' ) ), array( copies_of(), states() ) );
	DFV_Store::delete( 3 );
	same( 'deleted: nothing stays behind where nobody sees it', 0, DFV_Store::count( array( 'copies' => true ) ) );
	legacy( $t, $ann, array( 'is_spam' => 1 ) ); // 4
	legacy( $t, $ann );                          // 5
	legacy( $t, $ann );                          // 6
	delete_option( 'dfv_folded' );
	DFV_Marks::fold();
	press_button( array( 'do' => 'genuine', 'id' => 4 ) );
	delete_option( 'dfv_folded' );
	DFV_Marks::fold();
	same( 'the same after "not spam"', array( 5 => 4, 6 => 4 ), copies_of() );
} );

group( 'Notes that a visitor writes inside a field', static function () {
	$divi = new DFV_Source_Divi();
	foreach ( array( '_double' => '1', '_done' => 'please', '_mail' => 'sent' ) as $name => $value ) {
		$divi->on_submit( array( 'name' => array( 'label' => 'Name', 'value' => 'Bob' ), 'message' => array( 'label' => 'Message', 'value' => array( $name => $value, 'b' => array( '_double' => 1 ) ) ) ), false, array() );
	}
	same( 'the text stays, its name goes', array( array( '1', '' ), array( 'please', '' ), array( 'sent', '' ) ), array_map( static function ( $r ) { return $r['fields']['message']; }, rows() ) );
	same( 'nobody is hidden, nothing counts as sent', array( 3, 3, 0 ), array( DFV_Store::count(), DFV_Store::count( array( 'mail' => 'ask' ) ), DFV_Store::count( array( 'mail' => 'sent' ) ) ) );
	form_vault_mark_unsent( array(), 2 );
	same( 'a failed email is seen', array( 1, 1 ), array( form_vault_status()['unsent']['open'], DFV_Store::count( array( 'mail' => 'open' ) ) ) );
} );

group( 'A text that was cut off', static function () {
	$t   = strtotime( '2024-08-04 03:00:00 UTC' );
	$cut = '{"name":"Ann","message":"Please call, it is urg';
	legacy( $t, array( 'name' => 'x' ) );
	legacy( $t, array( 'name' => 'y', 'message' => '{"_double":1}' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET fields = '$cut' WHERE id = 1" );
	DFV_Marks::fold();
	same( 'nothing is written over it', array( 1, $cut ), array( form_vault_mark_unsent( array( $t ) ), $GLOBALS['wpdb']->get_var( 'SELECT fields FROM wp_dfv_submissions WHERE id = 1' ) ) );
	legacy( strtotime( '2001-01-01 UTC' ), array( 'name' => 'old' ) );
	legacy( strtotime( '2001-01-01 UTC' ), array( 'name' => 'old' ) );
	delete_option( 'dfv_folded' );
	DFV_Marks::fold();
	same( 'the clean-up says what a person sees, and leaves the others', array( 1, 2 ), array( DFV_Store::delete_older( '2002-01-01 00:00:00', 100 ), DFV_Store::count( array( 'copies' => true ) ) ) );
} );

group( 'Many second copies', static function () {
	$t = strtotime( '2020-01-01 UTC' );
	for ( $i = 0; $i < 1100; $i++ ) {
		legacy( $t + 60 * (int) ( $i / 2 ), array( 'name' => 'P' . (int) ( $i / 2 ) ) ); // Pairs over the edge of a piece too.
	}
	legacy( $t - 60, array( 'name' => 'first' ) );
	DFV_Marks::fold();
	same( 'all of them', array( 551, 550 ), array( DFV_Store::count(), count( copies_of() ) ) );
	delete_option( 'dfv_folded' );
	DFV_Marks::fold();
	same( 'again: the same', array( 551, 550 ), array( DFV_Store::count(), count( copies_of() ) ) );
	update_option( 'dfv_folded', array( '2020-01-01 00:30:00', 0 ) );
	$GLOBALS['wpdb']->fail = array( 'SELECT id, source' => 'error' );
	DFV_Marks::fold();
	same( 'the database does not answer: the place is kept', array( '2020-01-01 00:30:00', 0 ), get_option( 'dfv_folded' ) );
} );

group( 'Not sent, sent, checked', static function () {
	$t = strtotime( '2024-08-04 03:00:00 UTC' );
	legacy( $t, array( 'name' => 'Ann' ) );      // 1
	legacy( $t + 1, array( 'name' => 'Ann' ) );  // 2: its copy.
	legacy( $t, array( 'name' => 'Ben' ) );      // 3
	legacy( $t + 60, array( 'name' => 'Eve' ) ); // 4
	DFV_Marks::fold();
	same( 'nothing is known', array( 1 => 'ask', 3 => 'ask', 4 => 'ask' ), states() );
	same( 'two people of that second', 2, form_vault_mark_unsent( array( $t, 5 ) ) );
	same( 'the time of the second copy counts for the first one', array( 1, 1 ), array( form_vault_mark_unsent( array( $t + 1 ) ), form_vault_mark_unsent( array(), 2 ) ) );
	same( 'each enquiry once', 2, form_vault_mark_unsent( array( $t, $t + 1 ) ) );
	same( 'state', array( 1 => 'no', 3 => 'no', 4 => 'ask' ), states() );
	same( 'the mark is on the first copy only', array( '_double' ), array_values( array_intersect( DFV_Marks::NAMES, array_keys( DFV_Store::get( 2 )['fields'] ) ) ) );
	same( 'sent: not when it failed', array( 1, 0 ), array( form_vault_mark_sent( array( $t + 60 ) ), form_vault_mark_sent( array( $t ) ) ) );
	same( 'state again', array( 1 => 'no', 3 => 'no', 4 => 'sent' ), states() );
	same( 'a later failure wins over sent', array( 1, 'no' ), array( form_vault_mark_unsent( array( $t + 60 ) ), states()[4] ) );
	$ok  = lead( array( 'name' => 'Form says sent' ), array( 'mail' => 'sent', 'source' => 'cf7' ) );
	$bad = lead( array( 'name' => 'Form is not sure' ), array( 'mail' => 'unknown', 'source' => 'cf7' ) );
	$t2  = lead( array( 'm' => 'IHTEST' ) );
	$say = lead( array( 'm' => '"_mail":"failed" "_double":1 "_done":5', '_done' => '5' ) );
	same( 'the word of Contact Form 7 stays; tests and unknown numbers are not touched', array( 0, 0, 0, 0, 0 ), array( form_vault_mark_unsent( array(), $ok ), form_vault_mark_sent( array(), $bad ), form_vault_mark_unsent( array(), $bad ), form_vault_mark_unsent( array(), $t2 ), form_vault_mark_unsent( array(), 999 ) ) );
	same( 'what a visitor writes is no mark', array( 'ask', 4 ), array( DFV_Marks::state( DFV_Store::get( $say ) ), DFV_Store::count( array( 'mail' => 'open' ) ) ) );
	$s = form_vault_status()['unsent'];
	same( 'the status: how many, the first, the last', array( 4, $t, true ), array( $s['open'], $s['first'], $s['last'] > time() - 100 ) );

	DFV_Marks::done( array( 'id' => 1 ) );
	same( 'done leaves the status', array( 3, 'done' ), array( form_vault_status()['unsent']['open'], states()[1] ) );
	same( 'marked again: counted, but not opened again', array( 2, 'done' ), array( form_vault_mark_unsent( array( $t ) ), states()[1] ) );
	DFV_Store::update_fields( 3, array( 'is_spam' => 1 ) );
	same( 'spam is not in the status', 2, form_vault_status()['unsent']['open'] );
	same( 'nothing about a person', 0, preg_match( '/ann|ben|eve|@/i', json_encode( form_vault_status() ) ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	same( 'no table', array( 0, 0, 0 ), array( form_vault_mark_unsent( array( $t ) ), form_vault_mark_sent( array( $t ) ), form_vault_status()['unsent']['open'] ) );
} );

group( 'Checked periods', static function () {
	$t = strtotime( '2024-08-04 03:00:00 UTC' );
	foreach ( array( 0, 100, 200, 300 ) as $i => $s ) {
		legacy( $t + $s, array( 'name' => "P$i" ) );
	}
	form_vault_mark_unsent( array( $t + 100 ) );
	same( 'saved', array( true, false ), array( form_vault_mark_checked( $t, $t + 150 ), form_vault_mark_checked( 5, 4 ) ) );
	same( 'no failure found is not "sent"; a failure stays', array( 1 => 'none', 2 => 'no', 3 => 'ask', 4 => 'ask' ), states() );
	same( 'the list asks the same', array( 3, 4 ), array_map( 'intval', array_column( rows( array( 'mail' => 'ask' ) ), 'id' ) ) );
	form_vault_mark_checked( $t + 300, $t + 400 );
	form_vault_mark_checked( $t + 151, $t + 180 );
	same( 'two periods, put together where they touch', array( array( $t, $t + 180 ), array( $t + 300, $t + 400 ) ), DFV_Marks::periods() );
	same( 'the one in between is not checked', array( 1 => 'none', 2 => 'no', 3 => 'ask', 4 => 'none' ), states() );
	form_vault_mark_checked( $t + 100, $t + 350 );
	same( 'one', array( array( $t, $t + 400 ) ), DFV_Marks::periods() );
	form_vault_mark_checked( 0, time() + 9999 );
	same( 'never the future: what comes later is not checked', true, DFV_Marks::periods()[0][1] <= time() );
	form_vault_mark_unsent( array( $t + 200 ) );
	same( 'a failure that is found later wins', 'no', states()[3] );
	delete_option( 'dfv_checked' );
	for ( $i = 0; $i < 130; $i++ ) {
		form_vault_mark_checked( 1000 * $i, 1000 * $i + 5 );
	}
	same( 'not more than 100', 100, count( DFV_Marks::periods() ) );
	update_option( 'dfv_checked', array( 'x', array( 1 ), array( '1', 2 ), array( 3, 4 ) ) );
	same( 'a broken option', array( array( 3, 4 ) ), DFV_Marks::periods() );
} );

group( 'A copy of a website from before', static function () {
	$t = strtotime( '2024-08-04 03:00:00 UTC' );
	legacy( $t, array( 'name' => 'Ann', 'email' => 'ann@example.com' ) );
	legacy( $t, array( 'name' => 'Ann', 'email' => 'ann@example.com', '_mail' => 'failed' ) );
	DFV_Marks::fold();
	same( 'what is known about the second copy goes to the first', array( 1 => 'no' ), states() );
	$data = DFV_Privacy::export( 'ann@example.com' )['data'];
	same( 'no mark in the copy for a person', 0, preg_match( '/"(mail|double|done)"/', json_encode( $data ) ) );
	same( 'erase: both are gone', array( true, 0 ), array( DFV_Privacy::erase( 'ann@example.com' )['items_removed'], DFV_Store::count( array( 'copies' => true ) ) ) );
	legacy( $t, array( 'name' => 'Eve' ) );
	legacy( $t, array( 'name' => 'Eve' ) );
	delete_option( 'dfv_folded' );
	DFV_Cleanup::run();
	same( 'the daily work finds copies too', 1, DFV_Store::count() );
} );
