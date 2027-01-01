<?php
/**
 * A visitor sends a file with a Divi form. The field is written like Divi 4.27 does it. All invented.
 *
 * @package FormVault
 */

function wp_hash( $t ) {
	return md5( 'salt' . $t );
}
function wp_salt() {
	return 'salt';
}
function wp_max_upload_size() {
	return $GLOBALS['server_limit'];
}
function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || @mkdir( $dir, 0777, true );
}
function wp_send_json_success( $data ) {
	throw new WP_Stop( 'ok ' . $data['token'] );
}
function wp_send_json_error( $data, $status ) {
	throw new WP_Stop( $status . ' ' . $data['why'] );
}
function wp_slash( $t ) {
	return addslashes( $t );
}
function wp_enqueue_script( $name ) {
	$GLOBALS['scripts'][] = $name;
}
function wp_enqueue_style() {}
function nocache_headers() {}
function wp_remote_head( $url ) {
	$GLOBALS['asked'][] = $url;
	return array( 'response' => array( 'code' => $GLOBALS['head'] ) );
}

/** Without a web server there is no real upload. The folder and everything else is real. */
class Upload_For_Test extends DFV_Upload {
	protected static function is_upload( $path ) {
		return 0 === strpos( basename( $path ), 'php' ) && is_file( $path );
	}
	protected static function move( $from, $to ) {
		return rename( $from, $to );
	}
	public static function next_page() {
		self::$files = array();
		self::$mail  = null;
		$_POST       = array();
	}
	public static function proof_for_test() {
		return self::proof();
	}
}

const PNG = "\x89PNG\r\n\x1A\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x02\0\0\0\x90wS\xDE\0\0\0\x0CIDATx\x9Cc\xF8\xCF\xC0\0\0\x03\x01\x01\0\xC9\xFE\x92\xEF\0\0\0\0IEND\xAEB`\x82";
const PDF = "%PDF-1.4\n%%EOF\n";

/** A new website with Divi. */
function with_upload() {
	wipe( ABSPATH . 'wp-content/uploads' );
	$GLOBALS['server_limit'] = 64000000;
	$GLOBALS['scripts']      = array();
	$GLOBALS['asked']        = array();
	$_SERVER['REMOTE_ADDR']  = '192.0.2.1';
	Upload_For_Test::next_page();
	Upload_For_Test::init();
	( new DFV_Source_Divi() )->register();
}

/** The browser sends a file. Gives "ok" and the secret, or the status and the reason. */
function send_file( $data, $proof = null, $error = UPLOAD_ERR_OK ) {
	$path = ABSPATH . 'php' . bin2hex( random_bytes( 4 ) );
	file_put_contents( $path, $data );
	$_GET   = array( 'proof' => null === $proof ? Upload_For_Test::proof_for_test() : $proof );
	$_FILES = array( 'file' => array( 'name' => '../../evil.php', 'type' => 'image/png', 'tmp_name' => $path, 'error' => $error, 'size' => 1 ) );
	$say    = shown( array( 'Upload_For_Test', 'receive' ) );
	is_file( $path ) && unlink( $path );
	return $say;
}

/** What is in our folder, without the files that close it. */
function own_files( $sub = '' ) {
	clearstatcache();
	$dir = ABSPATH . 'wp-content/uploads/form-vault-files' . $sub;
	return is_dir( $dir ) ? array_values( array_diff( scandir( $dir ), array( '.', '..', '.htaccess', 'index.php', 'check.pdf', 'new' ) ) ) : array();
}

/** One field as Divi writes it. */
function divi_field( $id, $required = true, $title = 'Your IC', $type = 'text', $form = 0 ) {
	$name  = "et_pb_contact_{$id}_$form";
	$value = isset( $_POST[ $name ] ) ? esc_attr( sanitize_text_field( $_POST[ $name ] ) ) : '';
	$html  = '<p class="et_pb_contact_field et_pb_contact_field_2" data-id="' . $id . '" data-type="input"><label for="' . $name . '" class="et_pb_contact_form_label">' . $title . '</label><input type="' . $type . '" id="' . $name . '" class="input" value="' . $value . '" name="' . $name . '" data-required_mark="' . ( $required ? 'required' : 'not_required' ) . '" data-field_type="input" data-original_id="' . $id . '" placeholder="' . $title . '" pattern=".{2,5}" title="Only 5" maxlength="5"></p>';
	return apply_filters( 'et_pb_contact_field_shortcode_output', $html, 'et_pb_contact_field' );
}

/**
 * The visitor sends the form, in the order of Divi: first its fields, then its check, its email, its hook.
 *
 * @param array $files    Id of the field => text and secret.
 * @param array $more     hidden (ids that the visitor did not see), refuse, no_mail, optional, labels (id => what the browser says), number (of the form, for Divi's hook).
 * @return array html, mail (null = none), id.
 */
function divi_form( $files, $more = array() ) {
	Upload_For_Test::next_page();
	$list  = array();
	$given = array( 'name' => 'Ann' );
	foreach ( $files as $id => $one ) {
		$_POST[ "et_pb_contact_{$id}_0" ]             = addslashes( $one[0] );
		$_POST['dfv_file'][ "et_pb_contact_{$id}_0" ] = $one[1];
	}
	$out = array( 'html' => '', 'mail' => null, 'id' => null );
	foreach ( $files as $id => $one ) {
		$out['html'] .= divi_field( $id, empty( $more['optional'] ) );
		if ( ! in_array( $id, isset( $more['hidden'] ) ? $more['hidden'] : array(), true ) ) {
			$list[]       = array( 'field_id' => "et_pb_contact_{$id}_0", 'original_id' => $id );
			$given[ $id ] = trim( sanitize_text_field( $_POST[ "et_pb_contact_{$id}_0" ] ) );
		}
	}
	$_POST['et_pb_contact_email_fields_0'] = addslashes( json_encode( $list ) );
	$error = ! empty( $more['refuse'] ) || ( empty( $more['optional'] ) && in_array( '', $given, true ) );
	if ( ! $error && empty( $more['no_mail'] ) ) {
		$GLOBALS['et_pb_contact_form_num'] = 0;
		apply_filters( 'et_contact_page_headers', array() );
		$out['mail'] = apply_filters( 'wp_mail', array( 'to' => 'x', 'message' => 'Hello', 'attachments' => array() ) );
	}
	$fields = array();
	foreach ( $given as $id => $value ) {
		$fields[ $id ] = array( 'label' => isset( $more['labels'][ $id ] ) ? $more['labels'][ $id ] : ( 'name' === $id ? 'Name' : 'File ' . $id ), 'value' => $value );
	}
	$before = DFV_Store::count();
	do_action( 'et_pb_contact_form_submit', $fields, $error, array( 'contact_form_id' => 'f1', 'contact_form_number' => array_key_exists( 'number', $more ) ? $more['number'] : 0 ) );
	DFV_Upload::settle(); // WordPress does it at the end of the request.
	$all       = rows();
	$out['id'] = DFV_Store::count() > $before ? (int) end( $all )['id'] : null;
	return $out;
}

group( 'Upload: which field', static function () {
	with_upload();
	$html = divi_field( 'fv-file', true, 'Ann &amp; &quot;Bob&quot;' );
	same( 'a button for a file', array( true, true, true ), array( false !== strpos( $html, '<p class="fv-file et_pb' ), false !== strpos( $html, 'type="file"' ), false !== strpos( $html, 'accept="image/jpeg,image/png,application/pdf"' ) ) );
	same( 'its title is not broken', true, false !== strpos( $html, '<span class="fv-file-title">Ann &amp; &quot;Bob&quot;</span>' ) );
	same( 'the field of Divi stays, without its limits', array( 1, 1, 0, 0 ), array( substr_count( $html, 'name="et_pb_contact_fv-file_0"' ), substr_count( $html, 'data-required_mark="required"' ), substr_count( $html, 'maxlength' ), substr_count( $html, 'pattern' ) ) );
	same( 'the folder is ready and closed before the first file comes', true, is_file( ABSPATH . 'wp-content/uploads/form-vault-files/.htaccess' ) );
	same( 'script on this page', array( 'dfv-upload' ), $GLOBALS['scripts'] );
	same( 'a second one', true, false !== strpos( divi_field( 'fv-file-photo_2' ), 'type="file"' ) );
	$GLOBALS['scripts'] = array();
	foreach ( array( 'name', 'my-fv-file', 'fv-files', 'fv_file' ) as $id ) {
		same( "not $id", false, strpos( divi_field( $id ), 'type="file"' ) );
	}
	same( 'not a select or the builder', array( false, array( 'x' ) ), array( strpos( divi_field( 'fv-file', true, 'A', 'radio' ), 'type="file"' ), DFV_Upload::field( array( 'x' ) ) ) );
	same( 'no script on other pages', array(), $GLOBALS['scripts'] );
	$GLOBALS['server_limit'] = 2097152;
	same( 'the limit of the server counts', 2097152, DFV_Upload::limit() );
} );

group( 'Upload: what may come', static function () {
	with_upload();
	same( 'not without a page that has such a field', array( '403 lost', '403 lost' ), array( send_file( PNG, 'x' ), send_file( PNG, '' ) ) );
	same( 'nothing made', false, is_dir( ABSPATH . 'wp-content/uploads/form-vault-files' ) );
	foreach ( array(
		'a page'              => '<html><script>x</script>',
		'a program'           => '<?php echo 1;',
		'nothing'             => '',
		'a picture with PHP'  => PNG . '<?php echo 1;',
		'a PDF with PHP'      => PDF . '<?PHP echo 1;',
		'only the first part' => "\x89PNG\r\n\x1A\nhello",
		'GIF'                 => "GIF89a\x01\0\x01\0\0\0\0;",
		'SVG'                 => '<svg xmlns="http://www.w3.org/2000/svg"/>',
		'text before a PDF'   => 'x' . PDF,
	) as $what => $data ) {
		same( "not $what", '415 kind', send_file( $data ) );
	}
	same( 'nothing kept', array(), own_files( '/new' ) );
	$ok = send_file( PNG );
	same( 'a picture', 1, preg_match( '/^ok [0-9a-f]{32}$/', $ok ) );
	$there = own_files( '/new' );
	same( 'no name and no ending of the visitor, and not the secret', array( 1, 1, false ), array( count( $there ), preg_match( '/^[0-9a-f]{64}\.png$/', $there[0] ), strpos( $there[0], substr( $ok, 3 ) ) ) );
	$dir = ABSPATH . 'wp-content/uploads/form-vault-files';
	same( 'by chance two signs of PHP in a picture', 'ok', substr( send_file( PNG . '<?= 12 and <? more' ), 0, 2 ) );
	same( 'the browser cannot work out the name', false, is_file( "$dir/new/" . hash( 'sha256', 'dfv' . substr( $ok, 3 ) ) . '.png' ) );
	same( 'closed', array( true, true, true, '0600' ), array( false !== strpos( file_get_contents( "$dir/.htaccess" ), 'Require all denied' ), is_file( "$dir/index.php" ), is_file( "$dir/new/index.php" ), substr( sprintf( '%o', fileperms( "$dir/new/{$there[0]}" ) ), -4 ) ) );
	same( 'too big for PHP', array( '413 size', '413 size', '500 lost' ), array( send_file( PDF, null, UPLOAD_ERR_INI_SIZE ), send_file( PDF, null, UPLOAD_ERR_FORM_SIZE ), send_file( PDF, null, UPLOAD_ERR_PARTIAL ) ) );
	$_FILES = array();
	same( 'over post_max_size PHP gives nothing', '413 size', shown( array( 'Upload_For_Test', 'receive' ) ) );
	$GLOBALS['server_limit'] = 100;
	same( 'too big for us', '413 size', send_file( PDF . str_repeat( 'x', 100 ) ) );
	$_FILES = array( 'file' => array( 'name' => array( 'a' ), 'tmp_name' => array( '/etc/passwd' ), 'error' => array( 0 ), 'size' => array( 1 ) ) );
	same( 'a list instead of a file', '413 size', shown( array( 'Upload_For_Test', 'receive' ) ) );
	$_FILES = array( 'file' => array( 'name' => 'a', 'tmp_name' => '/etc/passwd', 'error' => 0, 'size' => 1 ) );
	same( 'a file that did not come with the request', '500 lost', shown( array( 'Upload_For_Test', 'receive' ) ) );
} );

group( 'Upload: not too many', static function () {
	with_upload();
	$send = static function ( $times ) {
		for ( $n = 0; $n < $times; $n++ ) {
			$last = send_file( PDF );
		}
		return substr( $last, 0, 2 );
	};
	same( '20 in an hour', array( 'ok', '429 lost' ), array( $send( 20 ), send_file( PDF ) ) );
	same( 'no address is written down', false, strpos( json_encode( $GLOBALS['transients'] ), '192.0.2' ) );
	$_SERVER['REMOTE_ADDR'] = '192.0.2.2';
	same( 'somebody else can', 'ok', $send( 1 ) );
	$per_day = static function () {
		return array( 'Ymd' => 3 );
	};
	add_filter( 'dfv_uploads_per_ip', $per_day );
	$_SERVER['REMOTE_ADDR'] = '192.0.2.3';
	same( 'in a day', array( 'ok', '429 lost' ), array( $send( 3 ), send_file( PDF ) ) );
	remove_filter( 'dfv_uploads_per_ip', $per_day );

	$_SERVER['REMOTE_ADDR'] = '192.0.2.4';
	$own = ABSPATH . 'wp-content/uploads/form-vault-files';
	for ( $n = 24; $n < 1000; $n++ ) { // Half of them with an enquiry: these count too.
		file_put_contents( $n % 2 ? "$own/new/" . hash( 'sha256', $n ) . '.pdf' : "$own/fv-" . md5( $n ) . '.pdf', PDF );
	}
	same( '1,000 in a day: full', '507 lost', send_file( PDF ) );
	foreach ( array_slice( own_files( '/new' ), 0, 100 ) as $name ) {
		touch( "$own/new/$name", time() - DAY_IN_SECONDS - 5 );
	}
	file_put_contents( "$own/new/note.txt", 'x' );
	touch( "$own/new/note.txt", 1 );
	$there = count( own_files( '/new' ) );
	same( 'after a day they go by themselves', array( 'ok', $there - 99 ), array( $send( 1 ), count( own_files( '/new' ) ) ) );
	$big = fopen( "$own/fv-" . md5( 'big' ) . '.pdf', 'w' );
	ftruncate( $big, 1073741824 );
	fclose( $big );
	same( '1 GB in a day: full', '507 lost', send_file( PDF ) );
	touch( "$own/fv-" . md5( 'big' ) . '.pdf', time() - DAY_IN_SECONDS - 5 );
	same( 'the next day there is room', 'ok', $send( 1 ) );
	same( 'a file with an enquiry does not go', true, is_file( "$own/fv-" . md5( 'big' ) . '.pdf' ) );
	DFV_Upload::sweep( -5 );
	same( 'only files with our names', array( 'note.txt' ), own_files( '/new' ) );
} );

group( 'Upload: the enquiry gets its file', static function () {
	with_upload();
	$a   = substr( send_file( PDF ), 3 );
	$b   = substr( send_file( PNG ), 3 );
	$got = divi_form( array( 'fv-file' => array( "My \"IC\" ../名.PDF.exe", $a ), 'fv-file-2' => array( 'photo.jpg', $b ) ) );
	same( 'names in the email, the real ending', array( 'My IC .. 名.PDF.exe.pdf', 'photo.png' ), array_keys( $got['mail']['attachments'] ) );
	$row  = DFV_Store::get( $got['id'] );
	$note = $row['fields']['_files'];
	same( 'the note', array( 'file-fv-file', 'file-fv-file-2' ), array_keys( $note ) );
	same( 'places', array( 1, 2 ), array_keys( DFV_Files::of( $row ) ) );
	same( 'its name on the server is ours', 1, preg_match( '/^fv-[0-9a-f]{32}\.pdf$/', $note['file-fv-file'] ) );
	same( 'moved', array( array(), 2 ), array( own_files( '/new' ), count( own_files() ) ) );
	same( 'the email has the same file', DFV_Files::path( $note['file-fv-file'] ), realpath( reset( $got['mail']['attachments'] ) ) );
	same( 'only one email', array(), apply_filters( 'wp_mail', array( 'message' => 'other', 'attachments' => array() ) )['attachments'] );

	$again = divi_form( array( 'fv-file' => array( 'x.pdf', $a ) ) );
	same( 'the secret is worth nothing now', array( null, null, 2 ), array( $again['mail'], $again['id'], count( own_files() ) ) );

	$GLOBALS['user']['caps'] = array( 'manage_options' );
	$_GET = array( 'view' => $got['id'] );
	$page = shown( array( 'DFV_Admin_List', 'render' ) );
	same( 'the page shows the name of the visitor, not ours', array( true, false ), array( false !== strpos( $page, 'photo.png</a>' ), strpos( $page, $note['file-fv-file-2'] ) ) );
	same( 'nobody else can download', true, false !== strpos( ask_file( $got['id'], 1, null, array() ), 'permission' ) );
	same( 'the count', array( 'all' => 2, 'alone' => 0 ), DFV_Files::count( DFV_Files::OWN ) );
	DFV_Store::delete( $got['id'] );
	same( 'deleted with the enquiry', array( array(), 2 ), array( own_files(), count( DFV_Files::log() ) ) );
} );

group( 'Upload: no file without an enquiry', static function () {
	with_upload();
	$a   = substr( send_file( PDF ), 3 );
	$got = divi_form( array( 'message' => array( 'hello', '' ), 'email' => array( 'a@b.c', '' ), 'fv-file' => array( 'ic.pdf', $a ) ), array( 'labels' => array( 'name' => 'x_message', 'email' => 'x', 'message' => 'x', 'fv-file' => 'x' ) ) );
	$row = DFV_Store::get( $got['id'] );
	same( 'names of fields that push one another away', array( 1, array( 'all' => 1, 'alone' => 0 ) ), array( count( DFV_Files::of( $row ) ), DFV_Files::count( DFV_Files::OWN ) ) );
	same( 'it stands at its name', 'ic.pdf', $row['fields'][ key( $row['fields']['_files'] ) ] );
	DFV_Store::delete( $got['id'] );
	same( 'deleted with it', array(), own_files() );

	$no_file = static function ( $submission ) {
		$submission['fields'] = array( 'name' => 'Ann' );
		return $submission;
	};
	add_filter( 'dfv_capture_submission', $no_file );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', substr( send_file( PDF ), 3 ) ) ) );
	remove_filter( 'dfv_capture_submission', $no_file );
	same( 'the website takes the field out: the file has a field of its own', array( 1, 'ic.pdf' ), array( count( DFV_Files::of( DFV_Store::get( $got['id'] ) ) ), DFV_Store::get( $got['id'] )['fields']['file'] ) );
	DFV_Store::delete( $got['id'] );

	$no_note = static function ( $submission ) {
		unset( $submission['files'] );
		return $submission;
	};
	add_filter( 'dfv_capture_submission', $no_note );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', substr( send_file( PDF ), 3 ) ) ) );
	remove_filter( 'dfv_capture_submission', $no_note );
	same( 'the website does not want the file: it goes after a day', array( true, array(), 1 ), array( $got['id'] > 0, own_files(), count( own_files( '/new' ) ) ) );
	DFV_Upload::sweep( -5 );

	foreach ( array( null, array( 1 ) ) as $number ) { // Another Divi does not say the number of the form.
		$got = divi_form( array( 'fv-file' => array( 'ic.pdf', substr( send_file( PDF ), 3 ) ) ), array( 'number' => $number ) );
		same( 'no number of the form: the enquiry still has the file', 1, count( DFV_Files::of( DFV_Store::get( $got['id'] ) ) ) );
		DFV_Store::delete( $got['id'] );
	}

	// Two forms on a page with the same Field ID, both in one request. Divi accepts only the first.
	Upload_For_Test::next_page();
	foreach ( array( PDF, PNG ) as $form => $data ) {
		$_POST[ "et_pb_contact_fv-file_$form" ]             = "f$form";
		$_POST['dfv_file'][ "et_pb_contact_fv-file_$form" ] = substr( send_file( $data ), 3 );
		divi_field( 'fv-file', true, 'File', 'text', $form );
	}
	$GLOBALS['et_pb_contact_form_num'] = 0;
	apply_filters( 'et_contact_page_headers', array() );
	$mail = apply_filters( 'wp_mail', array( 'message' => '', 'attachments' => array() ) );
	do_action( 'et_pb_contact_form_submit', array( 'fv-file' => array( 'label' => 'File', 'value' => 'f0.pdf' ) ), false, array( 'contact_form_number' => 0 ) );
	do_action( 'et_pb_contact_form_submit', array( 'fv-file' => array( 'label' => 'File', 'value' => 'f1.png' ) ), true, array( 'contact_form_number' => 1 ) );
	DFV_Upload::settle();
	$all = rows();
	$row = DFV_Store::get( end( $all )['id'] );
	same( 'each form has only its own file', array( array( 'f0.pdf' ), 'pdf', 1, 1 ), array( array_keys( $mail['attachments'] ), substr( $row['fields']['_files']['file'], -3 ), count( own_files() ), count( own_files( '/new' ) ) ) );

	// Another plugin ends the page between the email and the enquiry.
	Upload_For_Test::next_page();
	$_POST = array( 'et_pb_contact_fv-file_0' => 'x', 'dfv_file' => array( 'et_pb_contact_fv-file_0' => substr( send_file( PDF ), 3 ) ) );
	divi_field( 'fv-file' );
	apply_filters( 'et_contact_page_headers', array() );
	same( 'the email has its name', 2, count( own_files() ) );
	DFV_Upload::settle();
	same( 'no enquiry: it waits again, for a day', array( 1, 2 ), array( count( own_files() ), count( own_files( '/new' ) ) ) );
} );

group( 'Upload: Divi says no, or something is missing', static function () {
	with_upload();
	$a   = substr( send_file( PDF ), 3 );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', $a ) ), array( 'refuse' => true ) );
	same( 'the file waits, and the form still has it', array( 1, true, true ), array( count( own_files( '/new' ) ), false !== strpos( $got['html'], 'value="' . $a . '"' ), false !== strpos( $got['html'], 'value="ic.pdf"' ) ) );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', $a ) ), array( 'hidden' => array( 'fv-file' ) ) );
	same( 'a field that was not seen: no file', array( array(), 1, false ), array( $got['mail']['attachments'], count( own_files( '/new' ) ), isset( DFV_Store::get( $got['id'] )['fields']['_files'] ) ) );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', $a ) ), array( 'no_mail' => true ) );
	same( 'another plugin stopped the email: the enquiry still has it', 1, count( DFV_Files::of( DFV_Store::get( $got['id'] ) ) ) );

	$old = str_repeat( 'a', 32 );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', $old ) ) );
	same( 'too old, and required: Divi asks again', array( null, true ), array( $got['id'], false !== strpos( $got['html'], 'class="fv-file-token" name="dfv_file[et_pb_contact_fv-file_0]" value=""' ) ) );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', $old ) ), array( 'optional' => true ) );
	same( 'too old, not required: it says so', 'ic.pdf (this file did not arrive)', DFV_Store::get( $got['id'] )['fields']['file-fv-file'] );
	$got = divi_form( array( 'fv-file' => array( 'ic.pdf', 'failed' ) ) );
	same( 'the upload failed: the enquiry is not lost', 'ic.pdf (this file did not arrive)', DFV_Store::get( $got['id'] )['fields']['file-fv-file'] );
	$got = divi_form( array( 'fv-file' => array( '', '' ) ), array( 'optional' => true ) );
	same( 'nothing chosen', '', DFV_Store::get( $got['id'] )['fields']['file-fv-file'] );

	if ( ! class_exists( 'GuardNgin_Formtest', false ) ) {
		eval( 'class GuardNgin_Formtest { public static $answer = false; public static function is_test() { return self::$answer; } }' );
	}
	GuardNgin_Formtest::$answer = true;
	$got = divi_form( array( 'fv-file' => array( 'IHTEST', '' ) ) );
	GuardNgin_Formtest::$answer = false;
	same( 'the form test of GuardNgin has no file', array( 'IHTEST', DFV_Store::TEST ), array( DFV_Store::get( $got['id'] )['fields']['file-fv-file'], (int) DFV_Store::get( $got['id'] )['is_spam'] ) );

	foreach ( array( '../x', $old . "\n", strtoupper( $old ), '', array( 'x' ) ) as $bad ) {
		$got = divi_form( array( 'fv-file' => array( 'ic.pdf', $bad ) ), array( 'optional' => true ) );
		same( 'a bad secret: ' . json_encode( $bad ), false, isset( DFV_Store::get( $got['id'] )['fields']['_files'] ) );
	}
	$own = DFV_Store::get( lead( array( '_files' => 'fv-' . $old . '.pdf', 'x' => 'https://www.example.com/wp-content/uploads/form-vault-files/fv-' . $old . '.pdf' ) ) );
	same( 'a visitor cannot write a file into his enquiry', array(), DFV_Files::of( $own ) );
	same( 'nor through an old one', '', DFV_Files::name( file_url( 'fv-' . $old . '.pdf' ) ) );
} );

group( 'Upload: too big for an email, and a full database', static function () {
	with_upload();
	$big = substr( send_file( PDF . str_repeat( 'x', 4000000 ) ), 3 );
	$two = substr( send_file( PDF . str_repeat( 'y', 2000000 ) ), 3 );
	$got = divi_form( array( 'fv-file' => array( 'a.pdf', $big ), 'fv-file-2' => array( 'b.pdf', $two ) ) );
	same( 'over 5 MB together: the second one is a line', array( array( 'a.pdf' ), true ), array( array_keys( $got['mail']['attachments'] ), false !== strpos( $got['mail']['message'], '"b.pdf"' ) ) );
	same( 'with the address of the enquiries', true, false !== strpos( $got['mail']['message'], 'wp-admin/admin.php?page=' . DFV_Admin_List::MENU_SLUG ) );
	same( 'the enquiry has both', 2, count( DFV_Files::of( DFV_Store::get( $got['id'] ) ) ) );

	$one = substr( send_file( PDF ), 3 );
	add_filter( 'dfv_capture_submission', '__return_empty_array_for_test' );
	divi_form( array( 'fv-file' => array( 'c.pdf', $one ) ) );
	remove_filter( 'dfv_capture_submission', '__return_empty_array_for_test' );
	same( 'not saved: the file goes after a day, like one without a form', array( 1, 2 ), array( count( own_files( '/new' ) ), count( own_files() ) ) );

	foreach ( array( 403 => 'no', 404 => 'unknown', 200 => 'yes', 0 => 'unknown', 401 => 'unknown', 500 => 'unknown' ) as $code => $open ) {
		delete_transient( 'dfv_upload_open' );
		$GLOBALS['head']  = $code;
		$GLOBALS['asked'] = array();
		same( "is the folder open? The server says $code", array( $open, $open, 1 ), array( DFV_Upload::is_open(), DFV_Upload::is_open(), count( $GLOBALS['asked'] ) ) );
	}
	same( 'asked with an ending like the others', '/check.pdf', strrchr( $GLOBALS['asked'][0], '/' ) );
	wipe( ABSPATH . 'wp-content/uploads' );
} );
function __return_empty_array_for_test() {
	return array();
}
