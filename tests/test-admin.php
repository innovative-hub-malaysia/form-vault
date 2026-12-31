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

group( 'CSV with other languages', static function () {
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'l' => array( 's' => 'google' ), 'f' => array( 'c' => '春节' ) ) ) );
	lead( array( 'name' => "陈美玲 Nur'Aisyah Çelik", 'm' => '=1+1' ) );
	$out = fopen( 'php://memory', 'w+' );
	DFV_Admin_List::write_csv( $out, DFV_Store::query( array() ) );
	rewind( $out );
	$text = stream_get_contents( $out );
	same( 'Excel sees that it is UTF-8', "\xEF\xBB\xBFid,submitted_at_gmt", substr( $text, 0, 22 ) );
	same( 'a person can read the names, the campaign too', array( 1, 1, 0 ), array( substr_count( $text, "陈美玲 Nur'Aisyah Çelik" ), substr_count( $text, '春节' ), substr_count( $text, '\\u' ) ) );
	same( 'two lines', 2, substr_count( $text, "\n" ) );
} );

group( 'The table is missing', static function () {
	same( 'it is there: no warning', '', shown( array( 'DFV_Plugin', 'install_error_notice' ) ) );
	$GLOBALS['user']['caps'] = array( 'activate_plugins' );
	same( 'nor for an administrator', '', shown( array( 'DFV_Plugin', 'install_error_notice' ) ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	same( 'it is not: wp-admin says that nothing is saved', 1, preg_match( '/notice-error.*new enquiries are NOT saved/s', shown( array( 'DFV_Plugin', 'install_error_notice' ) ) ) );
	$GLOBALS['user']['caps'] = array( 'edit_posts' );
	same( 'not for an editor', '', shown( array( 'DFV_Plugin', 'install_error_notice' ) ) );
} );

group( 'Two copies on the Plugins page', static function () {
	$row = static function ( $file ) { return apply_filters( 'plugin_row_meta', array( 'Version 2.0.0' ), $file ); };
	remove_filter( 'plugin_row_meta', array( 'DFV_Settings_Page', 'row_meta' ) );
	DFV_Copies::init();
	foreach ( array( 'form-vault/form-vault.php', 'divi-form-vault/divi-form-vault.php' ) as $i => $file ) {
		mkdir( WP_PLUGIN_DIR . '/' . dirname( $file ), 0777, true );
		file_put_contents( WP_PLUGIN_DIR . "/$file", '<?php' );
		same( ( $i + 1 ) . ' copy: the folder', $i ? 'Folder: divi-form-vault' : 'Version 2.0.0', current( array_reverse( $row( $file ) ) ) );
	}
	same( 'the other row too', array( 'Version 2.0.0', 'Folder: form-vault' ), $row( 'form-vault/form-vault.php' ) );
	same( 'not in the row of another plugin', array( 'Version 2.0.0' ), $row( 'akismet/akismet.php' ) );
	wipe( WP_PLUGIN_DIR . '/form-vault' );
	wipe( WP_PLUGIN_DIR . '/divi-form-vault' );
} );

group( 'Rights', static function () {
	lead( array( 'a' => 'b' ) );
	$_GET     = array( 'id' => 1, 'do' => 'delete' );
	$_POST    = array( 'mode' => 'range', 'from' => '2020-01-01', 'to' => '2099-01-01', 'tab' => 'data', 'keep_years' => '2', 'purge_on_uninstall' => '1' );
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
	same( 'nothing happened', array( 1, 5 ), array( count( rows() ), DFV_Settings::get( 'keep_years' ) ) );
	$_REQUEST = array( 'dfv_settings_nonce' => 'nonce-dfv_save_settings' );
	shown( $handlers['save'][0] );
	same( 'an administrator can', array( 2, true, false ), array( DFV_Settings::get( 'keep_years' ), DFV_Settings::get( 'purge_on_uninstall' ), DFV_Settings::get( 'store_ip' ) ) );
	$_POST = array( 'tab' => 'general', 'ga4_enabled' => '1' );
	shown( $handlers['save'][0] );
	same( 'the other tab does not change it', array( 2, true, false ), array( DFV_Settings::get( 'keep_years' ), DFV_Settings::get( 'ga4_enabled' ), DFV_Settings::get( 'ga4_cf7' ) ) );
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
	same( 'a test says so', 1, preg_match( '/Test<.*not counted, deleted after 30 days/', $list->column_state( $r[1] ) ) );
	same( 'a sent one has no note', 0, preg_match( '/Email|Test/', $list->column_state( $r[2] ) ) );
	$_GET = array( 'view' => 1 );
	same( 'detail: the only copy', 1, preg_match( '/Email of the form.*NOT sent/s', shown( array( 'DFV_Admin_List', 'render' ) ) ) );
	$_GET = array( 'view' => 2 );
	$html = shown( array( 'DFV_Admin_List', 'render' ) );
	same( 'detail of a test: why, until when, and the way out', 1, preg_match( '/Form test: .*will be deleted after ' . wp_date_kl( 30 ) . '.*Mark genuine/s', $html ) );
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
	$text = trim( strip_tags( $data ) );
	same( 'how long leads are kept, and how many are older', true, false !== strpos( $text, 'Leads older than 5 years are deleted for good, some every day.Submissions here: 1. The oldest one is of 2020-01-01. Older than 5 years now: 1.' ) );
	same( 'the choice is 5 years, each one with its number', 1, preg_match( '~<option value="5" selected[^>]*>5 years \(older now: 1\)</option>.*<option value="10">10 years \(older now: 0\)</option><option value="0">Keep until I delete them</option>~', $data ) );
	$_GET = array( 'tab' => 'data' );
	settings( array( 'keep_years' => 0 ) );
	$text = strip_tags( shown( array( 'DFV_Settings_Page', 'render' ) ) );
	same( 'kept until a person deletes them', array( true, false ), array( false !== strpos( $text, 'Leads are kept until a person deletes them.' ), strpos( $text, 'are deleted for good, some' ) ) );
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
