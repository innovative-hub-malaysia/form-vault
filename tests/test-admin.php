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

group( 'A form without a name', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$GLOBALS['posts'][8]     = array( 'Terms &#038; Offers', 'publish' );
	$GLOBALS['posts'][9]     = array( 'About', 'publish' );
	$divi = static function ( $id, $page, $number = 0 ) {
		( new DFV_Source_Divi() )->on_submit( array( 'name' => array( 'label' => 'Name', 'value' => 'Ann' ) ), false, array( 'contact_form_id' => 'et_pb_contact_form_' . $number, 'contact_form_number' => $number, 'contact_form_unique_id' => $id, 'post_id' => $page ) );
	};
	$old = static function ( $id, $page, $title, $more = array() ) {
		return DFV_Store::insert( $more + array( 'source' => 'divi', 'form_id' => $id, 'form_name' => '', 'page_id' => $page, 'page_title' => $title, 'fields' => array( 'name' => 'Bob' ) ) );
	};
	$divi( 'uuid-a', 5 );
	$divi( 'uuid-b', 5, 1 );
	$divi( 'uuid-c', 8 );
	same( 'a new lead has the title of the page, the second form a number', array( 'Contact', 'Contact 2', 'Terms & Offers' ), array_column( rows(), 'form_name' ) );
	$old( 'uuid-d', 9, 'About' );
	$old( 'uuid-e', 9, 'About' );
	$old( 'uuid-f', 0, '' );
	$old( '12', 5, 'Contact', array( 'source' => 'cf7', 'form_name' => 'Contact form 1' ) );
	$old( '', 9, 'About', array( 'source' => 'legacy' ) ); // From the import.
	$old( '', 9, 'About', array( 'source' => 'legacy', 'is_spam' => 1 ) );
	foreach ( array( 5, 8, 9, 9 ) as $page ) {
		$old( 'uuid-foot', $page, get_the_title( $page ) ); // In the footer of every page.
	}
	$saved = array_column( rows(), 'form_name' );
	$want  = array( 'uuid-a' => 'Contact', 'uuid-b' => 'Contact 2', 'uuid-c' => 'Terms & Offers', 'uuid-d' => 'About', 'uuid-e' => 'About 2', 'uuid-f' => 'uuid-f', 12 => 'Contact form 1', 'page:9' => 'About (imported)', 'uuid-foot' => 'About and 2 more pages' );
	$is    = DFV_Store::forms();
	ksort( $want );
	ksort( $is );
	same( 'the filter: each form has a name of its own', $want, $is );

	$list = new DFV_List_Table();
	$list->prepare_items();
	$names = array();
	foreach ( rows() as $row ) {
		$names[] = html_entity_decode( $list->column_form( $row ) );
	}
	$want = array( 'Contact', 'Contact 2', 'Terms & Offers', 'About', 'About 2', 'uuid-f', 'Contact form 1', 'About (imported)', 'About (imported)', 'Contact', 'Terms & Offers', 'About', 'About' );
	same( 'the list', $want, $names );
	$out = fopen( 'php://memory', 'w+' );
	DFV_Admin_List::write_csv( $out, rows() );
	rewind( $out );
	$cells = array_chunk( read_like_excel( substr( stream_get_contents( $out ), 3 ) ), 21 );
	same( 'the CSV', array_merge( array( 'form_name' ), $want ), array_column( $cells, 6 ) );
	$_GET = array( 'form' => 'page:9' );
	same( 'the filter finds the imported ones of a page, and only these', array( 'legacy', 'legacy' ), array_column( DFV_Store::query( DFV_Admin_List::current_filters() ), 'source' ) );
	$_GET = array( 'form' => 'uuid-e' );
	same( 'and a form by its ID', 1, count( DFV_Store::query( DFV_Admin_List::current_filters() ) ) );
	$_GET = array( 'view' => 5 );
	same( 'one lead', 1, preg_match( '/<td>About 2 uuid-e</', shown( array( 'DFV_Admin_List', 'render' ) ) ) );
	$_GET = array();
	$html = strstr( shown( array( 'DFV_Admin_Analytics', 'render' ) ), '>By form<' );
	same( 'By form: the names, the most used first, with a link to the list', array( 1, 1, 1 ), array( preg_match( '/form=uuid-foot" title="About and 2 more pages".*?<span class="c">4<.*form=/', $html ), preg_match( '/form=uuid-a" title="Contact"/', $html ), preg_match( '/form=12" title="Contact form 1"/', $html ) ) );
	same( 'no saved name was changed', $saved, array_column( rows(), 'form_name' ) );
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
	$old( 'uuid-x', 5, 'Contact' );
	$divi( 'uuid-a', 5 );
	same( 'a saved name is never given to an older form', array( 'uuid-a' => 'Contact', 'uuid-x' => 'Contact 2' ), DFV_Store::forms() );
} );

group( 'The list is empty', static function () {
	$list = new DFV_List_Table();
	$_GET = array( 's' => 'nobody' );
	same( 'really none, also with a filter', 1, preg_match( '/^No submissions yet\./', shown( array( $list, 'no_items' ) ) ) );
	lead( array( 'name' => 'Ann' ) );
	same( 'a search without a result, and the way back to all', 'Nothing found. <a href="https://www.example.com/wp-admin/admin.php?page=dfv-submissions">Clear the filter and show all</a>', shown( array( $list, 'no_items' ) ) );
} );

group( 'The list on a phone', static function () {
	$list = new DFV_List_Table();
	foreach ( array(
		'Ann Lee'      => array( 'message' => 'Hello', 'your-name' => 'Ann Lee', 'email' => 'ann@example.com' ),
		'Tan Wei'      => array( 'company-name' => 'ACME', 'first-name' => 'Tan', 'last-name' => 'Wei' ),
		'陈美玲'       => array( 'email' => 'a@example.com', '姓名' => '陈美玲' ),
		'0123456789'   => array( 'name' => ' ', 'empty' => '', 'phone' => '0123456789', '_mail' => 'sent' ),
		'&lt;b&gt;x'   => array( 'name' => '<b>x' ),
	) as $want => $fields ) {
		DFV_Store::insert( array( 'source' => 'divi', 'fields' => $fields ) );
		$r    = rows();
		$html = $list->column_submitted( end( $r ) );
		same( "the date and the name: $want", array( 1, $want ), array( preg_match( '/\d{4}-\d\d-\d\d \d\d:\d\d/', $html ), preg_match( '~<span class="dfv-who">(.*?)</span>~', $html, $m ) ? $m[1] : '' ) );
	}
	DFV_Store::insert( array( 'source' => 'divi', 'fields' => array( 'name' => str_repeat( '名', 100 ) ) ) );
	$r = rows();
	same( 'a long one is cut', true, false !== strpos( $list->column_submitted( end( $r ) ), str_repeat( '名', 57 ) . '...<' ) );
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
