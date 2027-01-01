<?php
/**
 * The capture core and the store: no lead is lost because of its content.
 *
 * @package FormVault
 */

group( 'Divi as before', static function () {
	$divi = new DFV_Source_Divi();
	$divi->register();
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'l' => array( 's' => 'google', 'c' => 'spring' ), 'f' => array( 's' => 'news' ), 'lp' => 'https://www.example.com/land/', 'r' => 'https://search.example/' ) ) );
	do_action( 'et_pb_contact_form_submit', array( 'name' => array( 'label' => 'Your Name', 'value' => 'Ann' ), 'email' => array( 'label' => 'E-Mail', 'value' => 'ann@example.com' ) ), false, array( 'contact_form_id' => 'et_1', 'title' => 'Contact us' ) );
	do_action( 'et_pb_contact_form_submit', array( 'name' => array( 'label' => 'Your Name', 'value' => 'Bob' ) ), true, array() );
	$r = rows();
	same( 'one lead, not the one with a mistake', 1, count( $r ) );
	same( 'source and form', array( 'divi', 'et_1', 'Contact us' ), array( $r[0]['source'], $r[0]['form_id'], $r[0]['form_name'] ) );
	same( 'names of the fields as in 1.2.0', array( 'your-name' => 'Ann', 'e-mail' => 'ann@example.com', '_first_touch' => '{"utm_source":"news"}' ), $r[0]['fields'] );
	same( 'campaign, page, device', array( 'google', 'spring', 'https://www.example.com/land/', 'mobile', '203.0.113.9' ), array( $r[0]['utm_source'], $r[0]['utm_campaign'], $r[0]['landing_page'], $r[0]['device'], $r[0]['ip'] ) );
	same( 'GA4 event with the old name', 1, substr_count( $GLOBALS['inline'], '"lead_source":"divi_form_vault"' ) );
} );

group( 'Divi gives its texts with the backslashes of WordPress', static function () {
	$divi = new DFV_Source_Divi();
	$text = 'He said "hello" at O\'Hara, C:\\temp';
	$divi->on_submit( array( 'name' => array( 'label' => 'Name', 'value' => addslashes( "Nur'Aisyah" ) ), 'email' => array( 'label' => 'Email', 'value' => addslashes( "o'neil@example.com" ) ), 'message' => array( 'label' => 'Message', 'value' => addslashes( $text ) ), 'box' => array( 'label' => 'Box', 'value' => array( addslashes( "it's" ) ) ) ), false, array() );
	same( 'the lead has the text of the visitor', array( 'name' => "Nur'Aisyah", 'email' => "o'neil@example.com", 'message' => $text, 'box' => array( "it's" ) ), rows()[0]['fields'] );
} );

group( 'Names of fields', static function () {
	lead( array( '姓名' => '张三', 'Tel.1' => '1', 'tel1' => '2', '???' => 'x', 'Größe' => 'L', 0 => 'zero' ) );
	same( 'no field is lost', array( '姓名' => '张三', 'tel1' => '1', 'tel1_2' => '2', 'field' => 'x', 'größe' => 'L', 0 => 'zero' ), rows()[0]['fields'] );
	lead( array( '_mail' => 'sent', '!_double' => '1', '__done' => '5', '_' => 'y', 'mail' => 'z' ) );
	same( 'a visitor cannot write a note of Form Vault, and no text is lost', array( 'mail' => 'sent', 'double' => '1', 'done' => '5', 'field' => 'y', 'mail_2' => 'z' ), rows()[1]['fields'] );
	same( 'found by a Chinese name', 1, DFV_Store::count( array( 'search' => '张三' ) ) );
	same( 'not found by another one', 0, DFV_Store::count( array( 'search' => '王芳' ) ) );
} );

group( 'Labels of a Divi form', static function () {
	$divi = new DFV_Source_Divi();
	$divi->on_submit( array(
		'a' => array( 'label' => '姓名', 'value' => '张三' ),
		'b' => array( 'label' => '电话 / Phone No.', 'value' => '1' ),
		'c' => array( 'label' => '姓名', 'value' => 'again' ),
		'd' => array( 'label' => 'Your E-mail / Tel. No', 'value' => '2' ),
		'e' => array( 'label' => '？', 'value' => '3' ),
	), false, array() );
	same( 'a Chinese label stays, an English one is as before', array( '姓名' => '张三', '电话-phone-no' => '1', '姓名_c' => 'again', 'your-e-mail-tel-no' => '2', 'e' => '3' ), rows()[0]['fields'] );
	same( 'e-mail is one word', array( 'Email', 'Email tel no', 'Email address', 'Home mail' ), array_map( array( 'DFV_Fields', 'label' ), array( 'e-mail', 'your-e-mail-tel-no', 'your-e_mail-address', 'home-mail' ) ) );
	same( 'the list knows the name', '张三', DFV_Fields::who( DFV_Fields::read( rows()[0]['fields'] ) ) );
} );

group( 'Texts that WordPress would refuse', static function () {
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'l' => array( 's' => 'x' . str_repeat( '中', 120 ) ) ) ) );
	same( 'a long campaign in Chinese', true, (bool) lead( array( 'a' => 'b' ) ) );
	same( 'is kept', 121, mb_strlen( rows()[0]['utm_source'] ) );
	same( 'a long form name', true, (bool) lead( array( 'a' => 'b' ), array( 'form_name' => str_repeat( 'é', 300 ) ) ) );
	same( 'cut to the column', 191, mb_strlen( rows()[1]['form_name'] ) );
	$GLOBALS['wpdb']->old_table = true;
	same( 'an emoji and an old table', true, (bool) lead( array( 'a' => 'hi 😀' ), array( 'page_title' => 'Offer 😀 now' ) ) );
	$r = rows()[2];
	same( 'the field has it, the title goes without', array( 'hi 😀', 'Offer  now' ), array( $r['fields']['a'], $r['page_title'] ) );
	lead( array( 'long' => str_repeat( 'a', 9999 ) . '中文' ) );
	same( 'a long text is cut between two letters', str_repeat( 'a', 9999 ) . '中', rows()[3]['fields']['long'] );
	lead( array( 'many' => range( 1, 30 ) ) );
	same( 'more than 20 choices', 30, count( rows()[4]['fields']['many'] ) );
} );

group( 'Spam and figures', static function () {
	lead( array( 'm' => 'https://a.example https://b.example https://c.example' ) );
	lead( array( 'm' => 'hello' ) );
	same( 'spam is saved and not counted', array( 1, 1 ), array( DFV_Store::count( array( 'is_spam' => 0 ) ), DFV_Store::count( array( 'is_spam' => 1 ) ) ) );
	same( 'one GA4 event', 1, substr_count( $GLOBALS['inline'], 'dfvLeadEvent' ) );
} );

group( 'Another plugin gives nothing back on our filter', static function () {
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'l' => array( 's' => 'google' ) ) ) );
	$null = static function () {};
	add_filter( 'dfv_capture_attribution', $null, 5 );
	lead( array( 'a' => 'b' ) );
	remove_filter( 'dfv_capture_attribution', $null, 5 );
	same( 'saved, with its campaign', array( 'b', 'google' ), array( rows()[0]['fields']['a'], rows()[0]['utm_source'] ) );
} );

group( 'Since when', static function () {
	lead( array( 'a' => 'b' ), array() );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2026-03-01 00:00:00'" );
	DFV_Install::remember_start();
	same( 'a website from before 2.0.0: its first lead', strtotime( '2026-03-01 UTC' ), (int) get_option( 'dfv_saving_since' ) );
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
	DFV_Install::remember_start();
	same( 'stays when that lead is deleted', strtotime( '2026-03-01 UTC' ), (int) get_option( 'dfv_saving_since' ) );
	delete_option( 'dfv_saving_since' );
	DFV_Install::remember_start();
	same( 'a new website: now', true, abs( time() - (int) get_option( 'dfv_saving_since' ) ) < 5 );
} );
