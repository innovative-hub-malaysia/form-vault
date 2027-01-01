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

/** The file for Excel, line by line. */
function csv( $rows ) {
	$out = fopen( 'php://memory', 'w+' );
	DFV_CSV::write( $out, $rows );
	rewind( $out );
	$text  = stream_get_contents( $out );
	$cells = read_like_excel( substr( $text, 3 ) );
	$width = count( read_like_excel( strstr( substr( $text, 3 ), "\n", true ) . "\n" ) );
	return array( array_chunk( $cells, $width ), $text );
}

group( 'CSV', static function () {
	$bad  = '",=HYPERLINK("https://evil.example","x"),"';
	$out  = fopen( 'php://memory', 'w+' );
	$line = array( '1', wp_json_encode( array( 'm' => $bad ) ), '=1+1', '+60123', '-1', '@x', "\t=1", "\r=1", "\n=1", 'normal', 5 );
	DFV_CSV::line( $out, $line );
	rewind( $out );
	$cells = read_like_excel( stream_get_contents( $out ) );
	same( 'a visitor cannot start a new cell', count( $line ), count( $cells ) );
	same( 'no cell starts with a formula', array(), preg_grep( '/^[=+\-@\t\r\n]/', $cells ) );
	same( 'the text is still there', $bad, json_decode( $cells[1], true )['m'] );
	lead( array( '-1' => 'x', '=cmd' => '=1+1', 'name' => '=2+2' ) );
	list( $table ) = csv( rows() );
	same( 'nor the name of a field', array( array(), array() ), array( preg_grep( '/^[=+\-@]/', $table[0] ), preg_grep( '/^[=+\-@]/', $table[1] ) ) );
} );

group( 'CSV with other languages', static function () {
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'l' => array( 's' => 'google' ), 'f' => array( 'c' => '春节' ) ) ) );
	lead( array( 'name' => "陈美玲 Nur'Aisyah Çelik", 'm' => '=1+1' ) );
	list( , $text ) = csv( DFV_Store::query( array() ) );
	same( 'Excel sees that it is UTF-8', "\xEF\xBB\xBFDate,\"Email sent?\",Name,", substr( $text, 0, 27 ) );
	same( 'a person can read the names, the campaign too', array( 1, 1, 0 ), array( substr_count( $text, "陈美玲 Nur'Aisyah Çelik" ), substr_count( $text, '春节' ), substr_count( $text, '\\u' ) ) );
	same( 'two lines', 2, substr_count( $text, "\n" ) );
} );

group( 'CSV: one column for each field', static function () {
	lead( array( 'your-name' => 'Ann', 'your-email' => 'ann@example.com', 'your-message' => "Hello\nyou", 'company-name' => 'ACME' ), array( 'source' => 'cf7', 'mail' => 'failed', 'form_name' => 'Contact form 1', 'page_title' => 'Contact' ) );
	lead( array( 'first-name' => 'Tan', 'last-name' => 'Wei', 'phone' => '0123', 'size' => array( 'S', 'M' ), 'company_name' => 'Shop' ) );
	lead( array( 'name' => 'Spam', 'email' => 'none', 'm' => 'https://a.example https://b.example https://c.example' ) );
	lead( array( 'name' => 'IHTEST' ) );
	list( $table, $text ) = csv( rows() );
	$head = array_flip( $table[0] );
	$col  = static function ( $name ) use ( $table, $head ) {
		return array_column( array_slice( $table, 1 ), $head[ $name ] );
	};
	same( 'the first ones; an email field with another text has its own column', array( 'Date', 'Email sent?', 'Name', 'Email', 'Phone', 'Message', 'Company name', 'Size', 'Email', 'M', 'Form', 'Page', 'Number' ), array_slice( $table[0], 0, 13 ) );
	same( 'name, also from two fields', array( 'Ann', 'Tan Wei', 'Spam', 'IHTEST' ), $col( 'Name' ) );
	same( 'the same field of two forms is one column', array( 'ACME', 'Shop', '', '' ), $col( 'Company name' ) );
	same( 'a list of choices', array( '', 'S, M', '', '' ), $col( 'Size' ) );
	same( 'the email', array( 'Not sent', 'Not checked yet', '', '' ), $col( 'Email sent?' ) );
	same( 'spam and tests say so', array( '', '', 'Spam', 'Test' ), $col( 'Spam or test?' ) );
	same( 'a message with two lines is one cell', "Hello\nyou", $col( 'Message' )[0] );
	for ( $i = 0; $i < 80; $i++ ) {
		lead( array( 'x' . $i => 'bot' . $i ) );
	}
	list( $table, $text ) = csv( rows() );
	same( 'a bot cannot make a thousand columns, and nothing is lost', array( true, 80 ), array( count( $table[0] ) < 90, preg_match_all( '/bot\d+/', $text ) ) );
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
	$_POST    = array( 'id' => 1, 'do' => 'delete', 'mode' => 'range', 'from' => '2020-01-01', 'to' => '2099-01-01', 'tab' => 'data', 'keep_years' => '2', 'purge_on_uninstall' => '1' );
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
	same( 'no address that is open to visitors, except for a file, see test-upload.php', 0, preg_match( '/wp_ajax_(?!(nopriv_)?dfv_upload)|admin_post_nopriv|register_rest_route/', $hooks ) );
} );

/** Press a button on a screen of Form Vault. Gives the address of the next page. */
function press_button( $post ) {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$_REQUEST                = array( '_wpnonce' => 'nonce-dfv_list_action' );
	$_POST                   = array_map( 'addslashes_deep', $post );
	$to                      = shown( array( 'DFV_Admin_List', 'handle_row_action' ) );
	$_POST                   = array();
	return str_replace( 'go: https://www.example.com/wp-admin/admin.php?page=dfv-submissions', '', $to );
}
function addslashes_deep( $v ) {
	return is_array( $v ) ? array_map( 'addslashes_deep', $v ) : addslashes( (string) $v );
}

/** The list as a person reads it. */
function listed( $get = array() ) {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$_GET                    = $get;
	$html                    = shown( array( 'DFV_Admin_List', 'render' ) );
	$_GET                    = array();
	return $html;
}

/** The names in the list. */
function who_is_listed( $html ) {
	preg_match_all( '~<span class="fv-who"><b>(.*?)(?: <i.*?)?</b>~', $html, $m );
	return $m[1];
}

group( 'The list', static function () {
	$html = listed();
	same( 'nothing yet', array( 1, 1 ), array( substr_count( $html, 'No enquiry yet<' ), substr_count( $html, 'No enquiry yet.<' ) ) );
	lead( array( 'name' => str_repeat( '名', 100 ), 'message' => 'Hello' ), array( 'mail' => 'failed', 'source' => 'cf7', 'form_id' => '12', 'form_name' => 'Contact form 1' ) );
	lead( array( 'name' => 'IHTEST' ) );
	lead( array( 'name' => '<script>x</script>&', 'm' => "it's" ), array( 'mail' => 'sent', 'source' => 'cf7' ) );
	lead( array( 'name' => 'Maybe' ), array( 'mail' => 'unknown', 'source' => 'cf7' ) );
	lead( array( 'name' => 'Divi' ) );
	lead( array( 'name' => 'Links', 'm' => 'https://a.example https://b.example https://c.example' ) );
	$html = listed();
	same( 'without spam and tests, a long name is cut', array( str_repeat( '名', 57 ) . '...', 'x&amp;', 'Maybe', 'Divi' ), array_values( array_intersect( array( str_repeat( '名', 57 ) . '...', 'x&amp;', 'Maybe', 'Divi', 'IHTEST', 'Links' ), who_is_listed( $html ) ) ) );
	same( 'the card at the top', array( 1, 1, 1 ), array( substr_count( $html, '2 enquiries were not sent by email' ), substr_count( $html, 'For 1 of them it is not certain.' ), substr_count( $html, '1 enquiry is not checked yet.' ) ) );
	same( 'the numbers on the buttons', array( 'All 4', 'Not sent by email 2', 'Not checked yet 1', 'Spam 1', 'Tests 1' ), preg_match_all( '~class="fv-pill"[^>]*>([^<]+)<~', $html, $m ) ? $m[1] : array() );
	same( 'the states', array( 'Not sent' => 1, 'Sent' => 1, 'Maybe not sent' => 1, 'Not checked yet' => 1 ), array_count_values( preg_match_all( '~<strong[^>]*>([^<]+)</strong>~', $html, $m ) ? $m[1] : array() ) + array( 'Not sent' => 0 ) );
	same( 'new ones say so', 4, substr_count( $html, '>New<' ) );
	same( 'not sent by email', array( 2, 1, 0 ), array( count( who_is_listed( listed( array( 'mail' => 'unsent' ) ) ) ), substr_count( listed( array( 'mail' => 'unsent' ) ), 'Mark these 2 as done' ), substr_count( listed(), 'as done' ) ) );
	same( 'not checked yet', array( 'Divi' ), who_is_listed( listed( array( 'mail' => 'ask' ) ) ) );
	same( 'spam and tests, also with the links from "Numbers"', array( array( 'Links' ), array( 'IHTEST' ), 4 ), array( who_is_listed( listed( array( 'spam' => '1' ) ) ), who_is_listed( listed( array( 'spam' => '2' ) ) ), count( who_is_listed( listed( array( 'spam' => '0' ) ) ) ) ) );
	same( 'a word, a form', array( array( 'Maybe' ), 1 ), array( who_is_listed( listed( array( 's' => 'maybe' ) ) ), count( who_is_listed( listed( array( 'form' => '12' ) ) ) ) ) );
	$html = listed( array( 's' => '"><b>&x', 'form' => '12' ) );
	same( 'what a person searches is safe on the page', array( 0, 1 ), array( substr_count( $html, '"><b>&x' ), substr_count( $html, 'value="&quot;&gt;&amp;x"' ) ) );
	lead( array( 'name' => 'a&b c' ) );
	same( 'the file for Excel is of the same list', 1, preg_match( '~action=dfv_export_csv[^"]*s=a%26b(%20|\\+)c~', listed( array( 's' => 'a&b c' ) ) ) );
	DFV_Store::delete( 7 );
	same( 'nothing found, and the way back', 1, preg_match( '~Nothing found\.</b><a class="fv-btn" href="https://www.example.com/wp-admin/admin.php\?page=dfv-submissions">Show all enquiries~', listed( array( 's' => 'nobody' ) ) ) );
	DFV_Store::update_fields( 5, array( 'submitted_at' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ) );
	same( 'last 30 days, and two dates', array( 3, array( 'Divi' ) ), array( count( who_is_listed( listed( array( 'when' => '30' ) ) ) ), who_is_listed( listed( array( 'when' => 'dates', 'from' => wp_date_kl( -41 ), 'to' => wp_date_kl( -39 ) ) ) ) ) );
	same( 'old links with dates go on working', array( 'Divi' ), who_is_listed( listed( array( 'to' => wp_date_kl( -30 ) ) ) ) );
	same( 'forms by name', array( 12 => 'Contact form 1', 'f1' => 'f1' ), DFV_Store::forms() );
	for ( $i = 0; $i < 60; $i++ ) {
		lead( array( 'name' => "P$i" ) );
	}
	same( 'pages', array( 50, 14, 1, 1 ), array( count( who_is_listed( listed() ) ), count( who_is_listed( listed( array( 'paged' => 2 ) ) ) ), substr_count( listed(), 'Page 1 of 2' ), substr_count( listed( array( 'paged' => 99 ) ), 'Page 2 of 2' ) ) );
} );

group( 'All fine', static function () {
	lead( array( 'name' => 'Ann' ), array( 'mail' => 'sent', 'source' => 'cf7' ) );
	same( 'all sent', array( 1, 1 ), array( substr_count( listed(), '>All fine<' ), substr_count( listed(), 'Every enquiry was sent by email.' ) ) );
	lead( array( 'name' => 'Ben' ) );
	same( 'one is not checked: not "All fine"', array( 0, 1, 1 ), array( substr_count( listed(), '>All fine<' ), substr_count( listed(), '>Nothing to do now<' ), substr_count( listed(), '1 enquiry is not checked yet.' ) ) );
	form_vault_mark_checked( 0, time() );
	same( 'checked: no failure found, not "sent"', array( 1, 1, 0 ), array( substr_count( listed(), '>All fine<' ), substr_count( listed(), 'No failed emails found.' ), substr_count( listed(), 'Every enquiry was sent' ) ) );
	form_vault_mark_unsent( array(), 2 );
	same( 'one is not sent', array( 0, 1 ), array( substr_count( listed(), '>All fine<' ), substr_count( listed(), '1 enquiry was not sent by email' ) ) );
	press_button( array( 'do' => 'done', 'id' => 2 ) );
	same( 'done: nothing says that every email was sent', array( 1, 1 ), array( substr_count( listed(), '>All fine<' ), substr_count( listed(), 'No enquiry is waiting for you.' ) ) );
} );

group( 'One enquiry', static function () {
	lead( array( 'your-name' => 'Ann', 'your-message' => "a <b>\nc" ), array( 'mail' => 'failed', 'source' => 'cf7', 'form_name' => 'Contact form 1', 'page_title' => 'Contact', 'page_url' => 'https://www.example.com/contact/' ) );
	lead( array( 'name' => 'IHTEST' ) );
	lead( array( 'name' => 'Ben' ), array( 'mail' => 'stopped', 'source' => 'cf7' ) );
	$html = listed( array( 'view' => 1, 'mail' => 'unsent' ) );
	same( 'state, both steps, the text to copy', array( 1, 1, 1, 1 ), array( substr_count( $html, 'Not sent by email</b>' ), substr_count( $html, 'Copy the enquiry</button>' ), substr_count( $html, '>Done</button>' ), preg_match( '~<textarea[^>]*>[^<]*\nName: Ann\nMessage: a \nc\nForm: Contact form 1, on the page &quot;Contact&quot;</textarea>~', $html ) ) );
	same( 'back to the same list', 1, substr_count( $html, 'class="fv-back" href="https://www.example.com/wp-admin/admin.php?page=dfv-submissions&#038;mail=unsent"' ) );
	same( 'it is not new any more', 'read', rows()[0]['status'] );
	same( 'a test: why, until when, and the way out', 1, preg_match( '/Form test: .*will be deleted after ' . wp_date_kl( 30 ) . '.*This is a real enquiry<\/button>/s', listed( array( 'view' => 2 ) ) ) );
	same( 'another plugin stopped the email', 1, substr_count( listed( array( 'view' => 3 ) ), 'Another plugin of this website stopped the email' ) );
	same( 'a person makes the test a lead', array( '&view=2', 0 ), array( press_button( array( 'id' => 2, 'do' => 'genuine' ) ), (int) rows()[1]['is_spam'] ) );
	same( 'one that is gone', 1, substr_count( listed( array( 'view' => 99 ) ), 'This enquiry is not here any more' ) );
} );

group( 'Done, and Undo', static function () {
	foreach ( array( 'Ann', 'Ben', 'Eve' ) as $name ) {
		lead( array( 'name' => $name ), array( 'mail' => 'failed', 'source' => 'cf7' ) );
	}
	lead( array( 'name' => 'Sent' ), array( 'mail' => 'sent', 'source' => 'cf7' ) );
	same( 'one: back to the others', '&mail=unsent', press_button( array( 'do' => 'done', 'id' => 1 ) ) );
	$html = listed( array( 'mail' => 'unsent' ) );
	same( 'the message with Undo, once', array( 1, 0 ), array( preg_match( '~role="status"><span>Done</span>.*name="time" value="(\d+)"~', $html, $m ), substr_count( listed(), 'role="status"' ) ) );
	same( 'it left the list, and says why in the big one', array( array( 'Eve', 'Ben' ), 1 ), array( array_values( array_intersect( array( 'Eve', 'Ben', 'Ann' ), who_is_listed( $html ) ) ), substr_count( listed(), 'Not sent, done' ) ) );
	$seen = static function ( $more = array() ) {
		return preg_match( '~name="seen" value="([\d-]+)"~', listed( $more + array( 'mail' => 'unsent' ) ), $m ) ? $m[1] : '';
	};
	press_button( array( 'do' => 'done', 'back' => 'mail=unsent&s=ben', 'seen' => $seen( array( 's' => 'ben' ) ) ) );
	same( 'a list: only what the search shows', array( 'done', 'done', 'no', 'sent' ), array_map( array( 'DFV_Marks', 'state' ), rows() ) );
	$old = $seen();
	lead( array( 'name' => 'Zoe' ), array( 'mail' => 'failed', 'source' => 'cf7' ) );
	press_button( array( 'do' => 'done', 'id' => 3 ) );
	same( 'nothing when one came and one left: the number is the same, the people are not', array( '&mail=unsent', 'no', 1 ), array( press_button( array( 'do' => 'done', 'back' => 'mail=unsent', 'seen' => $old ) ), DFV_Marks::state( rows()[4] ), substr_count( listed(), 'The list changed in the meantime' ) ) );
	same( 'nothing without what the person saw', array( '&mail=unsent', 'no' ), array( press_button( array( 'do' => 'done', 'back' => 'mail=unsent' ) ), DFV_Marks::state( rows()[4] ) ) );
	press_button( array( 'do' => 'open', 'id' => 3 ) );
	DFV_Store::delete( 5 );
	press_button( array( 'do' => 'undo', 'time' => substr( $m[1], 0, 3 ) ) );
	same( 'a part of a time takes nothing back', array( 'done', 'done', 'no', 'sent' ), array_map( array( 'DFV_Marks', 'state' ), rows() ) );
	press_button( array( 'do' => 'undo', 'time' => $m[1] ) );
	same( 'Undo takes back only that click', array( 'no', 'done', 'no', 'sent' ), array_map( array( 'DFV_Marks', 'state' ), rows() ) );
	same( 'one that was sent cannot be done', array( 'sent', null ), array( press_button( array( 'do' => 'done', 'id' => 4 ) ) ? DFV_Marks::state( rows()[3] ) : '', isset( rows()[3]['fields']['_done'] ) ? 1 : null ) );
	press_button( array( 'do' => 'open', 'id' => 2 ) );
	same( 'open again', 'no', DFV_Marks::state( rows()[1] ) );
	same( 'the last ones: back to all', '', press_button( array( 'do' => 'done', 'back' => 'mail=unsent', 'seen' => $seen() ) ) );
	same( 'nothing is deleted', 4, count( rows() ) );
} );

group( 'Choose several', static function () {
	foreach ( array( 'Ann', 'Ben', 'Eve' ) as $name ) {
		lead( array( 'name' => $name ) );
	}
	$html = listed( array( 'pick' => 1 ) );
	same( 'boxes, only then', array( 3, 0 ), array( substr_count( $html, 'name="ids[]"' ), substr_count( listed(), 'name="ids[]"' ) ) );
	same( 'the Enter key in a box does nothing: the first button of the form is an empty one', 1, preg_match( '~<form[^>]*id="fv-several"[^>]*>(?:<input[^>]*>)*<button name="do" value="" hidden></button>~', $html ) );
	same( 'and that button changes nothing', array( '&s=a', array( 0, 0, 0 ) ), array( press_button( array( 'do' => '', 'ids' => array( 1, 2 ), 'back' => 's=a' ) ), array_map( 'intval', array_column( rows(), 'is_spam' ) ) ) );
	press_button( array( 'do' => 'spam', 'ids' => array( 1, 2 ), 'back' => 's=a' ) );
	same( 'spam', array( 1, 1, 0 ), array_map( 'intval', array_column( rows(), 'is_spam' ) ) );
	press_button( array( 'do' => 'read', 'ids' => array( 3 ) ) );
	press_button( array( 'do' => 'genuine', 'ids' => array( 2 ) ) );
	same( 'opened, not spam', array( 'read', 0 ), array( rows()[2]['status'], (int) rows()[1]['is_spam'] ) );
	press_button( array( 'do' => 'unread', 'ids' => array( 3 ) ) );
	press_button( array( 'do' => 'delete', 'ids' => array( 1, 3 ) ) );
	same( 'new, deleted', array( 'Ben' ), array_map( static function ( $r ) { return $r['fields']['name']; }, rows() ) );
	press_button( array( 'do' => 'delete' ) );
	press_button( array( 'do' => 'nonsense', 'ids' => array( 2 ) ) );
	same( 'nothing ticked: nothing happens', 1, count( rows() ) );
	same( 'the way back stays on this website', 0, strpos( press_button( array( 'do' => 'read', 'ids' => array( 2 ), 'back' => 'page=x&s=https://evil.example' ) ), '&s=https%3A%2F%2Fevil.example' ) );
} );

group( 'Which field is what', static function () {
	foreach ( array(
		array( array( 'message' => 'Hello', 'your-name' => 'Ann Lee', 'email' => 'ann@example.com' ), 'Ann Lee', 'Hello' ),
		array( array( 'company-name' => 'ACME', 'first-name' => 'Tan', 'last-name' => 'Wei' ), 'Tan Wei', 'ACME' ),
		array( array( 'email' => 'a@example.com', '姓名' => '陈美玲' ), '陈美玲', 'a@example.com' ),
		array( array( 'name' => ' ', 'empty' => '', 'phone' => '0123456789', '_mail' => 'sent' ), '0123456789', '' ),
		array( array( 'type-of-enquiry' => 'Sales', 'enquiry' => 'How much is it?', 'name' => 'Bo' ), 'Bo', 'How much is it?' ),
		array( array( 'colour' => 'red' ), 'red', '' ),
		array( array(), 'No name', '' ),
	) as $one ) {
		$read = DFV_Fields::read( $one[0] );
		same( "who and what: $one[1]", array( $one[1], $one[2] ), array( DFV_Fields::who( $read ), DFV_Fields::about( $read ) ) );
	}
	same( 'an email field with another text is not lost', array( '', array( 'email' => 'none' ) ), array( DFV_Fields::read( array( 'email' => 'none' ) )['email'], DFV_Fields::read( array( 'email' => 'none' ) )['rest'] ) );
	same( 'labels', array( 'Name', 'Company name', '姓名', 'Number in the old plugin' ), array_map( array( 'DFV_Fields', 'label' ), array( 'your-name', 'company_name', '姓名', '_legacy_ref' ) ) );
} );

group( 'Numbers', static function () {
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	same( 'nothing yet', 1, substr_count( shown( array( 'DFV_Admin_Analytics', 'render' ) ), 'No enquiry yet.' ) );
	lead( array( 'name' => 'Ann' ) );
	$old = array( 'source' => 'legacy', 'page_id' => 5, 'page_title' => 'Contact', 'submitted_at' => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ), 'fields' => array( 'name' => 'Ben' ) );
	DFV_Store::insert( $old );
	DFV_Store::insert( $old );
	DFV_Marks::fold();
	$html = shown( array( 'DFV_Admin_Analytics', 'render' ) );
	same( 'each enquiry once: 30 days, 7 days, new, spam, all', array( '2', '2', '2', '0', '2' ), preg_match_all( '~<span class="n">(\d+)</span>~', $html, $m ) ? $m[1] : array() );
	same( 'one that nobody opened', array( 1, array( 'Ben' ) ), array( substr_count( $html, '1 enquiry not opened for 3 days' ), who_is_listed( $html ) ) );
	same( 'the bars too', 1, preg_match( '~pg=5">Contact</a><span class="c">1<~', $html ) );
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
	same( 'how long leads are kept, and how many are older', true, false !== strpos( $text, 'Enquiries older than 5 years are deleted for good, some every day.Enquiries here: 1. The oldest one is of 2020-01-01. Older than 5 years now: 1.' ) );
	same( 'the choice is 5 years, each one with its number', 1, preg_match( '~<option value="5" selected[^>]*>5 years \(older now: 1\)</option>.*<option value="10">10 years \(older now: 0\)</option><option value="0">Keep until I delete them</option>~', $data ) );
	$_GET = array( 'tab' => 'data' );
	settings( array( 'keep_years' => 0 ) );
	$text = strip_tags( shown( array( 'DFV_Settings_Page', 'render' ) ) );
	same( 'kept until a person deletes them', array( true, false ), array( false !== strpos( $text, 'Enquiries are kept until a person deletes them.' ), strpos( $text, 'are deleted for good, some' ) ) );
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

	$want = array( 'Contact', 'Contact 2', 'Terms & Offers', 'About', 'About 2', 'uuid-f', 'Contact form 1', 'About (imported)', 'About (imported)', 'Contact', 'Terms & Offers', 'About', 'About' );
	list( $table ) = csv( rows() );
	same( 'the CSV', array_merge( array( 'Form' ), $want ), array_column( $table, array_search( 'Form', $table[0], true ) ) );
	$_GET = array( 'form' => 'page:9' );
	same( 'the filter finds the imported ones of a page, and only these', array( 'legacy', 'legacy' ), array_column( DFV_Store::query( DFV_Admin_List::current_filters() ), 'source' ) );
	$_GET = array( 'form' => 'uuid-e' );
	same( 'and a form by its ID', 1, count( DFV_Store::query( DFV_Admin_List::current_filters() ) ) );
	$_GET = array( 'view' => 5 );
	same( 'one lead', 1, preg_match( '~<dd>About 2, on the page &quot;About&quot;</dd>~', shown( array( 'DFV_Admin_List', 'render' ) ) ) );
	$_GET = array();
	$html = strstr( shown( array( 'DFV_Admin_Analytics', 'render' ) ), '>By form<' );
	same( 'By form: the names, the most used first, with a link to the list', array( 1, 1, 1 ), array( preg_match( '/form=uuid-foot">About and 2 more pages<.*?<span class="c">4<.*form=/', $html ), preg_match( '/form=uuid-a">Contact</', $html ), preg_match( '/form=12">Contact form 1</', $html ) ) );
	same( 'no saved name was changed', $saved, array_column( rows(), 'form_name' ) );
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
	$old( 'uuid-x', 5, 'Contact' );
	$divi( 'uuid-a', 5 );
	same( 'a saved name is never given to an older form', array( 'uuid-a' => 'Contact', 'uuid-x' => 'Contact 2' ), DFV_Store::forms() );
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
	$decode = new ReflectionMethod( 'DFV_Import_Other', 'decode_blob' );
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
