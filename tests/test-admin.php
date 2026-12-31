<?php
/**
 * wp-admin: CSV, rights, list, settings, import.
 *
 * @package FormVault
 */

/** Read a CSV as Excel and Google Sheets do: a quote is only written as two quotes, a backslash is a normal character. */
function read_like_excel( $text ) {
	$cells = array();
	$cell  = '';
	$open  = false;
	for ( $i = 0, $n = strlen( $text ); $i < $n; $i++ ) {
		$c = $text[ $i ];
		if ( $open ) {
			if ( '"' === $c && $i + 1 < $n && '"' === $text[ $i + 1 ] ) {
				$cell .= '"';
				$i++;
			} elseif ( '"' === $c ) {
				$open = false;
			} else {
				$cell .= $c;
			}
		} elseif ( '"' === $c ) {
			$open = true;
		} elseif ( ',' === $c || "\n" === $c ) {
			$cells[] = $cell;
			$cell    = '';
		} else {
			$cell .= $c;
		}
	}
	return $cells;
}

group( 'CSV', static function () {
	$bad  = '",=HYPERLINK("https://evil.example","x"),"';
	$out  = fopen( 'php://memory', 'w+' );
	$line = array_map( array( 'DFV_Admin_List', 'csv_safe' ), array( '1', wp_json_encode( array( 'm' => $bad ) ), '=1+1', '+60123', '-1', '@x', "\t=1", "\r=1", "\n=1", 'normal', 5 ) );
	DFV_Admin_List::csv_line( $out, $line );
	rewind( $out );
	$cells = read_like_excel( stream_get_contents( $out ) );
	same( 'a visitor cannot start a new cell', count( $line ), count( $cells ) );
	same( 'no cell starts with a formula', array(), preg_grep( '/^[=+\-@\t\r\n]/', $cells ) );
	same( 'the text is still there', $bad, json_decode( $cells[1], true )['m'] );
} );

group( 'Rights', static function () {
	lead( array( 'a' => 'b' ) );
	$_GET     = array( 'id' => 1, 'do' => 'delete' );
	$_POST    = array( 'mode' => 'range', 'from' => '2020-01-01', 'to' => '2099-01-01', 'tab' => 'data', 'delete_after_days' => '365', 'purge_on_uninstall' => '1' );
	$handlers = array(
		'row action' => array( array( 'DFV_Admin_List', 'handle_row_action' ), 'dfv_list_action', '_wpnonce' ),
		'export'     => array( array( 'DFV_Admin_List', 'handle_export' ), 'dfv_list_action', '_wpnonce' ),
		'delete'     => array( array( 'DFV_Settings_Page', 'handle_delete' ), 'dfv_privacy_action', '_wpnonce' ),
		'save'       => array( array( 'DFV_Settings_Page', 'handle_save' ), 'dfv_save_settings', 'dfv_settings_nonce' ),
	);
	foreach ( $handlers as $name => $h ) {
		$_REQUEST                = array( $h[2] => 'nonce-' . $h[1] );
		$GLOBALS['user']['caps'] = array( 'edit_posts' );
		same( "$name: not for an editor", 0, strpos( shown( $h[0] ), 'die: ' ) );
		$_REQUEST                = array();
		$GLOBALS['user']['caps'] = array( 'manage_options' );
		same( "$name: not without the secret of the page", 'nonce', shown( $h[0] ) );
	}
	same( 'nothing happened', array( 1, 0 ), array( count( rows() ), DFV_Settings::get( 'delete_after_days' ) ) );
	$_REQUEST = array( 'dfv_settings_nonce' => 'nonce-dfv_save_settings' );
	shown( $handlers['save'][0] );
	same( 'an administrator can', array( 365, true, false ), array( DFV_Settings::get( 'delete_after_days' ), DFV_Settings::get( 'purge_on_uninstall' ), DFV_Settings::get( 'store_ip' ) ) );
	$_POST = array( 'tab' => 'general', 'ga4_enabled' => '1' );
	shown( $handlers['save'][0] );
	same( 'the other tab does not change it', array( 365, true, false ), array( DFV_Settings::get( 'delete_after_days' ), DFV_Settings::get( 'ga4_enabled' ), DFV_Settings::get( 'ga4_cf7' ) ) );
	$hooks = '';
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( DFV_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		$hooks .= file_get_contents( $f->getPathname() );
	}
	same( 'no address that is open to visitors', 0, preg_match( '/wp_ajax_|admin_post_nopriv|register_rest_route/', $hooks ) );
} );

group( 'List', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	lead( array( 'name' => str_repeat( '名', 100 ) ), array( 'mail' => 'failed', 'source' => 'cf7', 'form_id' => '12', 'form_name' => 'Contact form 1' ) );
	lead( array( 'name' => 'IHTEST' ) );
	lead( array( 'name' => '<script>x</script>&' ), array( 'mail' => 'sent' ) );
	$list = new DFV_List_Table();
	$r    = rows();
	same( 'a long Chinese name is shown', true, false !== strpos( $list->column_lead( $r[0] ), str_repeat( '名', 87 ) . '...' ) );
	same( 'the email did not go out', true, false !== strpos( $list->column_state( $r[0] ), 'Email not sent' ) );
	same( 'a test says so', 1, preg_match( '/Test<.*not counted, deleted after 7 days/', $list->column_state( $r[1] ) ) );
	same( 'a sent one has no note', 0, preg_match( '/Email|Test/', $list->column_state( $r[2] ) ) );
	$_GET = array( 'view' => 1 );
	same( 'detail: the only copy', 1, preg_match( '/Email of the form.*NOT sent/s', shown( array( 'DFV_Admin_List', 'render' ) ) ) );
	$_GET = array( 'view' => 2 );
	$html = shown( array( 'DFV_Admin_List', 'render' ) );
	same( 'detail of a test: why, until when, and the way out', 1, preg_match( '/Form test: .*will be deleted after ' . wp_date_kl( 7 ) . '.*Mark genuine/s', $html ) );
	$_GET                 = array( 'id' => 2, 'do' => 'genuine' );
	$_REQUEST['_wpnonce'] = 'nonce-dfv_list_action';
	shown( array( 'DFV_Admin_List', 'handle_row_action' ) );
	same( 'a person makes it a lead', 0, (int) rows()[1]['is_spam'] );
	same( 'forms by name', array( 12 => 'Contact form 1', 'f1' => 'f1' ), DFV_Store::forms() );
	$_GET = array( 'spam' => '2' );
	same( 'filter for tests', 0, count( DFV_Store::query( DFV_Admin_List::current_filters() ) ) );
} );

/** Day in Kuala Lumpur, some days from now. */
function wp_date_kl( $days ) {
	return ( new DateTimeImmutable( "+$days days", wp_timezone() ) )->format( 'Y-m-d' );
}

group( 'Settings', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	lead( array( 'a' => 'b' ) );
	$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET submitted_at = '2020-01-01 00:00:00'" );
	foreach ( array( 'general', 'data', 'guide' ) as $tab ) {
		$_GET  = array( 'tab' => $tab );
		$$tab  = shown( array( 'DFV_Settings_Page', 'render' ) );
	}
	same( 'which forms were found', true, false !== strpos( $general, 'Found: Contact Form 7.' ) );
	same( 'how long leads are kept today', true, false !== strpos( $data, 'Now: leads are kept until a person deletes them. Submissions here: 1. The oldest one is of 2020-01-01.' ) );
	same( 'what a choice would delete', true, false !== strpos( $data, '2 years (would delete now: 1)' ) );
	same( 'no old promise', 0, preg_match( '/never deletes anything|ever auto-deleted|deleted automatically/', $general . $data . $guide ) );
	same( 'one text domain', array( 'form-vault' ), array_keys( $GLOBALS['domains'] ) );
	same( 'no form at all', true, false !== strpos( (string) shown_notice(), 'No supported form found' ) );
} );

/** The notice without any form. */
function shown_notice() {
	$GLOBALS['user']['caps'] = array( 'activate_plugins' );
	return shown( array( 'DFV_Plugin', 'no_form_notice' ) );
}

/** A class that must not come to life through the text of a visitor. */
class Danger {
	public static $ran = false;
	public function __wakeup() {
		self::$ran = true;
	}
	public function __destruct() {
		self::$ran = true;
	}
}

group( 'Import', static function () {
	$decode = new ReflectionMethod( 'DFV_Import', 'decode_blob' );
	$array  = new ReflectionMethod( 'DFV_Import', 'to_array' );
	if ( PHP_VERSION_ID < 80100 ) {
		$decode->setAccessible( true );
		$array->setAccessible( true );
	}
	foreach ( array( 'O:6:"Danger":0:{}', 'a:1:{s:1:"x";O:6:"Danger":0:{}}' ) as $text ) {
		$decode->invoke( null, $text );
		$array->invoke( null, $text );
	}
	same( 'no object from the old plugin', false, Danger::$ran );
	same( 'normal data as before', array( 'name' => 'Ann' ), $decode->invoke( null, serialize( array( 'x' => array( 'label' => 'Name', 'value' => 'Ann' ) ) ) ) );
} );
