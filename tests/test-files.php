<?php
/**
 * The files of visitors in the folder of "Advanced CF7 DB": who can get one, and when one is deleted. All invented.
 *
 * @package FormVault
 */

/** The folder, with these files. */
function old_files( ...$names ) {
	wipe( ABSPATH . 'wp-content/uploads' );
	mkdir( ABSPATH . 'wp-content/uploads/advanced-cf7-upload', 0777, true );
	foreach ( array_merge( array( '.htaccess', 'index.php' ), $names ) as $name ) {
		file_put_contents( ABSPATH . "wp-content/uploads/advanced-cf7-upload/$name", "text of $name" );
	}
	file_put_contents( ABSPATH . 'wp-content/uploads/other.txt', 'x' );
}

/** What is in it now, without the files that close it. */
function files_there() {
	clearstatcache();
	$dir = ABSPATH . 'wp-content/uploads/';
	is_file( "$dir/other.txt" ) && is_file( "$dir/advanced-cf7-upload/.htaccess" ) && is_file( "$dir/advanced-cf7-upload/index.php" ) || same( 'nothing else is touched', true, false );
	return array_values( array_diff( scandir( "$dir/advanced-cf7-upload" ), array( '.', '..', '.htaccess', 'index.php' ) ) );
}

/** The address of a file as the old plugin wrote it. */
function file_url( $name ) {
	return "https://www.example.com/wp-content/uploads/advanced-cf7-upload/$name";
}

/** An enquiry that came from the old plugin. */
function lead_with_file( $fields, $gmt = '2024-03-01 01:30:00', $more = array() ) {
	static $n = 0;
	return DFV_Store::insert( $more + array( 'source' => 'legacy', 'form_id' => '12', 'status' => 'read', 'submitted_at' => $gmt, 'fields' => $fields + array( '_legacy_ref' => 'cf7db:advanced-cf7-db:' . ++$n ) ) );
}

/** Ask for a file as a browser does. Gives the text of wp_die(), or "sent: " and the name. */
function ask_file( $id, $field, $nonce = null, $caps = array( 'manage_options' ) ) {
	$GLOBALS['user']['caps'] = $caps;
	$_GET                    = array( 'id' => (string) $id, 'field' => (string) $field );
	$_REQUEST                = $_GET + array( '_wpnonce' => null === $nonce ? "nonce-dfv_file_{$id}_$field" : $nonce );
	return shown( array( 'DFV_Admin_List', 'handle_file' ) );
}

group( 'Files: what is an address of a file', static function () {
	$good = array( 'cv.pdf', 'My-cv-名2026123108.pdf', 'plan-2.txt', 'noend', 'a@b,c.jpg' );
	foreach ( $good as $name ) {
		same( "yes: $name", $name, DFV_Files::name( file_url( $name ) ) );
	}
	same( 'another domain, because the website moved', 'cv.pdf', DFV_Files::name( ' http://old.example.org/blog/files/advanced-cf7-upload/cv.pdf ' ) );
	foreach ( array(
		'', 'cv.pdf', 'uploads/advanced-cf7-upload/cv.pdf', '/advanced-cf7-upload/cv.pdf', 'file:///advanced-cf7-upload/cv.pdf',
		'See ' . file_url( 'cv.pdf' ), file_url( 'cv.pdf' ) . ' please', file_url( "a.pdf\n" . file_url( 'b.pdf' ) ),
		file_url( '' ), file_url( '.' ), file_url( '..' ), file_url( '../other.txt' ), file_url( '..\\other.txt' ), file_url( 'sub/cv.pdf' ), file_url( '%2e%2e%2fother.txt%00' ) . '/',
		file_url( '.htaccess' ), file_url( 'index.php' ), file_url( 'Index.HTML' ), file_url( 'cv.pdf?x=1' ), file_url( 'cv.pdf#x' ), file_url( "cv.pdf\0.txt" ), file_url( "cv\t.pdf" ),
		'https://www.example.com/wp-content/uploads/wpcf7_uploads/cv.pdf', 'https://www.example.com/?u=/advanced-cf7-upload/cv.pdf',
	) as $text ) {
		same( 'no: ' . json_encode( $text ), '', DFV_Files::name( $text ) );
	}
	same( 'no: a list', '', DFV_Files::name( array( file_url( 'cv.pdf' ) ) ) );

	old_files( 'cv.pdf' );
	$cv = array( 'your-name' => 'Ann', 'cv' => file_url( 'cv.pdf' ) );
	same( 'in an enquiry of that old plugin', array( 1 => 'cv.pdf' ), DFV_Files::of( DFV_Store::get( lead_with_file( $cv ) ) ) );
	same( 'marks of Form Vault do not move its place', array( 1 => 'cv.pdf' ), DFV_Files::of( array( 'source' => 'legacy', 'fields' => array( '_double' => 7, '_legacy_ref' => 'cf7db:advanced-cf7-db:1', '_mail' => 'sent' ) + $cv ) ) );
	same( 'not in an enquiry of the other old plugin', array(), DFV_Files::of( DFV_Store::get( lead_with_file( array( '_legacy_ref' => 'cpt:divi_cf_db:5' ) + $cv ) ) ) );
	same( 'not in a new enquiry, where a visitor types what he wants', array(), DFV_Files::of( DFV_Store::get( lead( $cv + array( 'legacy_ref' => 'cf7db:advanced-cf7-db:1', '_legacy_ref' => 'cf7db:advanced-cf7-db:1' ) ) ) ) );
} );

group( 'Files: only a file in that folder', static function () {
	old_files( 'cv.pdf' );
	$dir = ABSPATH . 'wp-content/uploads/advanced-cf7-upload';
	symlink( ABSPATH . 'wp-content/uploads/other.txt', "$dir/link.pdf" );
	mkdir( "$dir/folder.pdf" );
	same( 'the file', realpath( "$dir/cv.pdf" ), DFV_Files::path( 'cv.pdf' ) );
	same( 'not a link, a folder, a way out, or nothing', array( '', '', '', '', '' ), array_map( array( 'DFV_Files', 'path' ), array( 'link.pdf', 'folder.pdf', '../other.txt', '', 'gone.pdf' ) ) );
	same( 'the number counts only files', array( 'all' => 1, 'alone' => 1 ), DFV_Files::count() );
	lead_with_file( array( 'cv' => file_url( 'cv.pdf' ) ) );
	same( 'now it belongs to an enquiry', array( 'all' => 1, 'alone' => 0 ), DFV_Files::count() );
	$GLOBALS['wpdb']->fail = array( 'SELECT id, source, fields' => 'error' );
	same( 'the database does not answer: no number', null, DFV_Files::count() );
	wipe( ABSPATH . 'wp-content/uploads' );
	same( 'no folder', array( '', null, false ), array( DFV_Files::path( 'cv.pdf' ), DFV_Files::count(), DFV_Files::here() ) );
} );

group( 'Files: the page of an enquiry', static function () {
	old_files( 'cv.pdf', 'other-person.pdf' );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$id    = lead_with_file( array( 'your-name' => 'Ann', 'cv' => file_url( 'cv.pdf' ), 'photo' => file_url( 'gone.jpg' ) ) );
	$_GET  = array( 'view' => $id );
	$page  = shown( array( 'DFV_Admin_List', 'render' ) );
	$link  = "https://www.example.com/wp-admin/admin-post.php?action=dfv_file&#038;id=$id&#038;field=1&#038;_wpnonce=nonce-dfv_file_{$id}_1";
	same( 'a link with two numbers, the name of the file, and how big it is', 1, substr_count( $page, '<a href="' . $link . '">cv.pdf</a> <span class="fv-note">14 B</span>' ) );
	same( 'one that is gone: no link, and it says so', array( 1, 0 ), array( substr_count( $page, 'gone.jpg<br><span class="fv-note">This file is not on the website any more.' ), substr_count( $page, 'field=2' ) ) );
	same( 'the address is nowhere: it does not open', 0, substr_count( $page, 'advanced-cf7-upload' ) );
	same( 'the question before it is deleted says it', 1, substr_count( $page, 'Nobody can bring it back. Its file is deleted too.' ) );
	$_GET = array( 'view' => lead( array( 'your-name' => 'Ben', 'cv' => 'cv.pdf' ) ) );
	$page = shown( array( 'DFV_Admin_List', 'render' ) );
	same( 'a new enquiry has only the name of its file', array( 0, 0 ), array( substr_count( $page, 'dfv_file' ), substr_count( $page, 'file is deleted' ) ) );
	$_GET = array( 'pick' => 1 );
	same( 'the question about several', 1, substr_count( shown( array( 'DFV_Admin_List', 'render' ) ), 'Files of old enquiries are deleted with them.' ) );
	wipe( ABSPATH . 'wp-content/uploads' );
	same( 'a website without that folder: no word about files', 0, substr_count( shown( array( 'DFV_Admin_List', 'render' ) ), 'Files of old enquiries' ) );
} );

group( 'Files: who gets one', static function () {
	old_files( 'cv.pdf', 'secret.pdf' );
	$id = lead_with_file( array( 'your-name' => 'Ann', 'cv' => file_url( 'cv.pdf' ), 'gone' => file_url( 'gone.pdf' ), 'way' => file_url( '../other.txt' ) ) );
	same( 'not a visitor', true, 0 === strpos( ask_file( $id, 1, null, array() ), 'die: You do not have permission' ) );
	same( 'not somebody who only writes texts', true, 0 === strpos( ask_file( $id, 1, null, array( 'edit_posts' ) ), 'die: You do not have permission' ) );
	same( 'not without the link from the page', array( 'nonce', 'nonce' ), array( ask_file( $id, 1, '' ), ask_file( $id, 1, 'nonce-dfv_list_action' ) ) );
	same( 'the link of one file is not good for another one', 'nonce', ask_file( $id, 1, "nonce-dfv_file_{$id}_2" ) );
	$no = 'die: This file is not on the website any more.';
	same( 'a field without a file, a file that is gone, a way out, no such field, no such enquiry', array( $no, $no, $no, $no, $no ), array( ask_file( $id, 0 ), ask_file( $id, 2 ), ask_file( $id, 3 ), ask_file( $id, 9 ), ask_file( 999, 1 ) ) );
	$live = lead( array( 'cv' => file_url( 'secret.pdf' ) ) );
	same( 'not through an address that a visitor typed into a new enquiry', $no, ask_file( $live, 0 ) );

	// The whole answer, in a process of its own, because it ends the request.
	$code = 'require ' . var_export( __DIR__ . '/stubs.php', true ) . '; function nocache_headers() {} require ' . var_export( DFV_PLUGIN_DIR . 'includes/class-dfv-files.php', true ) . '; ob_start(); echo "dirt of another plugin"; DFV_Files::send( ' . var_export( DFV_Files::path( 'cv.pdf' ), true ) . ' );';
	same( 'the file and nothing else', 'text of cv.pdf', shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) ) );
} );

group( 'Files: an enquiry goes, and its file with it', static function () {
	old_files( 'a.pdf', 'b.pdf', 'c.pdf', 'd.pdf', '名.pdf', '2024', 'nobody.pdf' );
	$a = lead_with_file( array( 'n' => 'Ann', 'cv' => file_url( 'a.pdf' ), 'photo' => file_url( '名.pdf' ), 'x' => file_url( '2024' ) ) );
	$b = lead_with_file( array( 'n' => 'Ben', 'cv' => file_url( 'b.pdf' ) ) );
	$c = lead_with_file( array( 'n' => 'Cat', 'cv' => file_url( 'c.pdf' ), 'm' => file_url( 'b.pdf' ) ) ); // Cat typed the address of Ben's file.
	$d = lead_with_file( array( 'n' => 'Dan', 'cv' => file_url( 'd.pdf' ) ) );
	same( 'delete one: all its files, no other', array( true, array( 'b.pdf', 'c.pdf', 'd.pdf', 'nobody.pdf' ) ), array( DFV_Store::delete( $a ), files_there() ) );
	DFV_Store::delete( lead( array( 'n' => 'Eve', 'cv' => file_url( 'd.pdf' ) ) ) );
	same( 'an address that a visitor typed into a new enquiry deletes nothing', array( 'b.pdf', 'c.pdf', 'd.pdf', 'nobody.pdf' ), files_there() );
	DFV_Store::delete( $c );
	same( 'the file of another person stays, as long as that enquiry is there', array( 'b.pdf', 'd.pdf', 'nobody.pdf' ), files_there() );
	$_REQUEST = array( '_wpnonce' => 'nonce-dfv_list_action' );
	$_POST    = array( 'do' => 'spam', 'ids' => array( $b, $d ) );
	shown( array( 'DFV_Admin_List', 'handle_row_action' ) );
	same( 'spam: the file stays', array( 'b.pdf', 'd.pdf', 'nobody.pdf' ), files_there() );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$_POST                   = array( 'do' => 'delete', 'ids' => array( $b, $d ) );
	shown( array( 'DFV_Admin_List', 'handle_row_action' ) );
	same( 'several at once', array( array( 'nobody.pdf' ), 0, false ), array( files_there(), count( rows() ), get_option( 'dfv_files_left' ) ) );
	same( 'the log has the numbers of the enquiries, no names', array( $a, $a, $a, $c, $b, $d ), array_column( DFV_Files::log(), 'id' ) );
	same( 'only time and number', array( 'time', 'id' ), array_keys( DFV_Files::log()[0] ) );
	$_GET = array( 'tab' => 'data' );
	$page = html_entity_decode( strip_tags( shown( array( 'DFV_Settings_Page', 'render' ) ) ), ENT_QUOTES );
	same( 'the settings show it', array( 1, 6 ), array( substr_count( $page, 'Files in the folder uploads/advanced-cf7-upload: 1. They came through the old plugin "Advanced CF7 DB".Files that belong to no enquiry in Form Vault: 1. They stay.' ), substr_count( $page, ', deleted together with it' ) ) );
} );

group( 'Files: a file that somebody else needs', static function () {
	// On this server "PHOTO.JPG" may open photo.jpg.
	old_files( 'photo.jpg' );
	$ann = lead_with_file( array( 'n' => 'Ann', 'p' => file_url( 'photo.jpg' ) ) );
	$cat = lead_with_file( array( 'n' => 'Cat', 'm' => file_url( 'PHOTO.JPG' ) ) );
	same( 'the name in capitals is not this file', array( '', true ), array( DFV_Files::path( 'PHOTO.JPG' ), '' !== DFV_Files::path( 'photo.jpg' ) ) );
	DFV_Store::delete( $cat );
	same( 'so it stays', array( 'photo.jpg' ), files_there() );
	// The enquiry of Ann is cut off by a bad backup. Its file is still hers.
	foreach ( array( 3, 60 ) as $cut ) {
		old_files( '名 1.pdf', '名1.pdf' );
		$ann = lead_with_file( array( 'n' => 'Ann "x" \\', 'cv' => file_url( '名1.pdf' ), 'm' => str_repeat( 'x', 100 ) ) );
		$ben = lead_with_file( array( 'n' => 'Ben', 'cv' => file_url( '名1.pdf' ) ) );
		$GLOBALS['wpdb']->query( "UPDATE wp_dfv_submissions SET fields = substr( fields, 1, length( fields ) - $cut ) WHERE id = $ann" );
		same( "cut $cut: it cannot be read", true, DFV_Store::get( $ann )['broken'] );
		DFV_Store::delete( $ben );
		same( "cut $cut: the file stays", true, in_array( '名1.pdf', files_there(), true ) );
		DFV_Store::delete( $ann );
		same( "cut $cut: nobody guesses the files of such an enquiry", true, in_array( '名1.pdf', files_there(), true ) );
	}
	same( 'a very long text that cannot be read', array( 'a.pdf' ), array_values( array_intersect( array( 'a.pdf' ), DFV_Files::maybe( '{"m":"' . str_repeat( '\\u540d\\"', 300000 ) . '","_files":{"cv":"a.pdf"},"x":"y' ) ) ) );
} );

group( 'Files: every other way to delete', static function () {
	$old  = gmdate( 'Y-m-d H:i:s', time() - 6 * 366 * DAY_IN_SECONDS );
	$make = static function () use ( $old ) {
		old_files( 'old.pdf', 'new.pdf' );
		lead_with_file( array( 'e' => 'old@example.com', 'cv' => file_url( 'old.pdf' ) ), $old );
		lead_with_file( array( 'e' => 'new@example.com', 'cv' => file_url( 'new.pdf' ) ), '2026-06-01 02:00:00' );
	};
	$make();
	same( 'by age', array( 1, array( 'new.pdf' ) ), array( DFV_Store::delete_older( gmdate( 'Y-m-d H:i:s', time() - 5 * 366 * DAY_IN_SECONDS ), 500 ), files_there() ) );
	DFV_Store::delete_by( array( 'date_from' => '2026-06-01', 'date_to' => '2026-06-01' ) );
	same( 'by days', array(), files_there() );
	$make();
	DFV_Store::delete_by( array( 'date_from' => '2026-06-01', 'date_to' => '2026-06-01' ) );
	same( 'by days: only these', array( 'old.pdf' ), files_there() );
	$make();
	DFV_Store::delete_by( array( 'date_from' => '2026-02-30', 'date_to' => '2026-06-01' ) );
	same( 'a day that does not exist: nothing', array( 'new.pdf', 'old.pdf' ), files_there() );
	$r = DFV_Privacy::erase( 'new@example.com' );
	same( 'somebody asked to be erased', array( array( 'old.pdf' ), true, false, array() ), array( files_there(), $r['items_removed'], $r['items_retained'], $r['messages'] ) );
	DFV_Store::delete_by( array( 'all' => true ) );
	same( 'everything', array(), files_there() );

	// By the clean-up of WordPress: the wait is over.
	$make();
	DFV_Cleanup::wait();
	$plan = get_option( 'dfv_delete_plan' );
	update_option( 'dfv_delete_plan', array( 'start' => time() - 1 ) + $plan );
	DFV_Cleanup::run();
	same( 'by the daily clean-up', array( array( 'new.pdf' ), 1 ), array( files_there(), count( DFV_Files::log() ) - 0 >= 1 ? 1 : 0 ) );
} );

group( 'Files: when something fails', static function () {
	old_files( 'a.pdf', 'b.pdf' );
	$a = lead_with_file( array( 'e' => 'ann@example.com', 'cv' => file_url( 'a.pdf' ) ) );
	$b = lead_with_file( array( 'e' => 'ben@example.com', 'cv' => file_url( 'b.pdf' ) ) );
	$GLOBALS['wpdb']->fail = array( 'DELETE FROM' => 'error' );
	same( 'the database does not delete the enquiry: its file stays', array( false, array( 'a.pdf', 'b.pdf' ), false ), array( DFV_Store::delete( $a ), files_there(), get_option( 'dfv_files_left' ) ) );
	$GLOBALS['wpdb']->fail = array( 'SELECT id, source, fields' => 'error' );
	same( 'nobody knows its files: they stay', array( true, array( 'a.pdf', 'b.pdf' ) ), array( DFV_Store::delete( $a ), files_there() ) );
	$GLOBALS['wpdb']->fail = array();
	same( 'the screen counts it', array( 'all' => 2, 'alone' => 1 ), DFV_Files::count() );

	// PHP stopped after the enquiry was deleted.
	$c = lead_with_file( array( 'cv' => file_url( 'a.pdf' ) ) );
	DFV_Files::remember( "AND id = $c" );
	$GLOBALS['wpdb']->query( "DELETE FROM wp_dfv_submissions WHERE id = $c" );
	same( 'it is written down', array( 'a.pdf' => $c ), DFV_Files::left() );
	$GLOBALS['wpdb']->fail = array( 'SELECT id, source, fields' => 'error' );
	DFV_Files::clean();
	same( 'the database does not say who still needs it: it stays', array( array( 'a.pdf', 'b.pdf' ), array( 'a.pdf' => $c ) ), array( files_there(), DFV_Files::left() ) );
	$GLOBALS['wpdb']->fail = array();
	DFV_Cleanup::run();
	same( 'the daily clean-up does the rest', array( array( 'b.pdf' ), array() ), array( files_there(), DFV_Files::left() ) );
	// PHP stopped before the enquiry was deleted.
	DFV_Files::remember( "AND id = $b" );
	DFV_Cleanup::run();
	same( 'the enquiry is still there: its file stays', array( array( 'b.pdf' ), array() ), array( files_there(), DFV_Files::left() ) );

	// The server does not let us delete a file.
	add_filter( 'wp_delete_file', '__return_empty_string_for_test' );
	$r = DFV_Privacy::erase( 'ben@example.com' );
	same( 'a file cannot be deleted: the person who erases is told', array( true, true, 1, 1 ), array( $r['items_removed'], $r['items_retained'], count( $r['messages'] ), preg_match( '~could not be deleted: b\.pdf\. .*uploads/advanced-cf7-upload~', $r['messages'][0] ) ) );
	same( 'but not when it is about another person', array(), DFV_Privacy::erase( 'nobody@example.com' )['messages'] );
	$_REQUEST                = array( '_wpnonce' => 'nonce-dfv_list_action' );
	$_POST                   = array( 'do' => 'delete', 'ids' => array( lead( array( 'n' => 'x' ) ) ) );
	$GLOBALS['user']['caps'] = array( 'manage_options' );
	shown( array( 'DFV_Admin_List', 'handle_row_action' ) );
	same( 'it is not counted with those that stay', array( 'all' => 1, 'alone' => 0 ), DFV_Files::count() );
	same( 'also after a click', 1, preg_match( '/^1 enquiry deleted\. These files could not be deleted: b\.pdf\./', get_transient( 'dfv_said_0' )['text'] ) );
	remove_filter( 'wp_delete_file', '__return_empty_string_for_test' );
	DFV_Cleanup::run();
	same( 'the next day it works', array( array(), array(), '' ), array( files_there(), DFV_Files::left(), DFV_Files::warning() ) );

	// Somebody writes into the list of files.
	old_files( 'a.pdf' );
	update_option( 'dfv_files_left', array( '../other.txt' => 1, '.htaccess' => 1, 'index.php' => 1, '' => 1, 'a.pdf' => array() ) );
	DFV_Files::clean();
	same( 'a bad list deletes nothing', array( 'a.pdf' ), files_there() );
	wipe( ABSPATH . 'wp-content/uploads' );
} );

/** The server refuses. */
function __return_empty_string_for_test() {
	return '';
}

group( 'The table: InnoDB', static function () {
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	$GLOBALS['created'] = array();
	DFV_Install::install();
	same( 'a new table is InnoDB', array( 1, 1 ), array( count( $GLOBALS['created'] ), substr_count( $GLOBALS['created'][0], ') ENGINE=InnoDB ROW_FORMAT=DYNAMIC ' ) ) );
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	$GLOBALS['created'] = array();
	$GLOBALS['no_innodb'] = true;
	DFV_Install::install();
	$GLOBALS['no_innodb'] = false;
	same( 'a server without InnoDB: its own kind', array( 2, 0, true, false ), array( count( $GLOBALS['created'] ), substr_count( $GLOBALS['created'][1], 'ENGINE' ) + substr_count( $GLOBALS['created'][1], 'ROW_FORMAT' ), DFV_Install::table_exists(), get_option( 'dfv_install_error' ) ) );
} );
