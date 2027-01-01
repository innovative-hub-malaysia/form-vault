<?php
/**
 * A visitor sends a file with a Divi contact form.
 *
 * Divi 4 has no field for a file, and it sends its form without files. So a normal field of the type "Input Field" whose
 * Field ID is fv-file, or begins with fv-file- (for a second one), becomes one. A field of Divi has no CSS class of its own.
 *
 *   1. field() draws the button. Divi's own text field stays, out of sight, with the name of the file in it. So the check
 *      of Divi for required fields, its check of the form and its email work as always.
 *   2. The browser sends the file at once, and receive() keeps it in the folder "new" under a name that comes from a
 *      secret. Only this browser gets the secret.
 *   3. The form comes with the secret. claim() gives the file its last name when Divi accepts the form, just before the
 *      email. The secret is worth nothing after that.
 *   4. The enquiry gets the note DFV_Files::NOTE. From then on the file belongs to it, see DFV_Files.
 *
 * Anybody can send a file here, so: only from a page with such a field, only pictures and PDF, never the name or the
 * ending of the visitor, in a closed folder, and a file without an enquiry goes after a day.
 *
 * An enquiry is worth more than its file. When the website cannot take a file, the visitor can send the form without it,
 * and the field says so.
 *
 * @package FormVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class DFV_Upload
 */
class DFV_Upload {

	/** Folder for files without an enquiry, in the folder DFV_Files::OWN. */
	const WAITING = 'new';

	/** What may come: real kind of the file => ending. */
	const KINDS = array(
		'image/jpeg'      => 'jpg',
		'image/png'       => 'png',
		'application/pdf' => 'pdf',
	);

	const MAX_BYTES  = 10485760;
	const MAIL_BYTES = 5242880; // All files of one email together.

	/** Files without an enquiry: how many, and how much together, at one time. */
	const MAX_WAITING       = 300;
	const MAX_WAITING_BYTES = 524288000;

	/** Files from one IP address in one hour. */
	const MAX_PER_HOUR = 30;

	/** What the browser sends when the upload did not work and the visitor sends the form without the file. */
	const FAILED = 'failed';

	/**
	 * The files of this request: name of the field in the form => id of the field, name, kind (ending), token, path.
	 *
	 * @var array[]
	 */
	protected static $files = array();

	/** Is the next email the one of Divi's form? @var bool */
	protected static $mail = false;

	/**
	 * Hook registration. Only with Divi.
	 */
	public static function init() {
		add_filter( 'et_pb_contact_field_shortcode_output', array( __CLASS__, 'field' ) );
		add_filter( 'et_contact_page_headers', array( __CLASS__, 'before_mail' ) );
		add_filter( 'wp_mail', array( __CLASS__, 'attach' ) );
		add_action( 'wp_ajax_dfv_upload', array( __CLASS__, 'receive' ) );
		add_action( 'wp_ajax_nopriv_dfv_upload', array( __CLASS__, 'receive' ) );
	}

	/* ---------------------------------------------------------------- *
	 * The field
	 * ---------------------------------------------------------------- */

	/**
	 * Draw the button, and read what came with the form. Divi makes the fields before it looks at the form itself.
	 *
	 * @param mixed $html The field of Divi. Not a text in the Divi Builder.
	 * @return mixed
	 */
	public static function field( $html ) {
		if ( ! is_string( $html ) || ! preg_match( '~<input type="text"[^>]* name="(et_pb_contact_(fv-file(?:-[a-z0-9_-]+)?)_\d+)"[^>]*>~', $html, $m ) ) {
			return $html;
		}
		$input = $m[0];
		$name  = $m[1];
		$file  = self::read( $name, $m[2], false !== strpos( $input, ' data-required_mark="required"' ) );
		$title = preg_match( '~ placeholder="([^"]*)"~', $input, $p ) ? html_entity_decode( $p[1], ENT_QUOTES, 'UTF-8' ) : '';
		/* translators: %s: size, for example 10 MB. */
		$hint = sprintf( __( 'Choose a file: JPG, PNG or PDF, up to %s', 'form-vault' ), size_format( self::limit() ) );
		$pick = 'fv-' . $name;

		// No limit for the text that a visitor does not write himself.
		$text = preg_replace( '~ (value|pattern|title|minlength|maxlength)="[^"]*"~', '', $input );
		$text = str_replace( array( 'class="input"', '<input ' ), array( 'class="input fv-file-text"', '<input tabindex="-1" aria-hidden="true" autocomplete="off" value="' . esc_attr( $file ? $file['name'] : '' ) . '" ' ), $text );
		$box  = $text
			. '<input type="file" class="fv-file-pick" id="' . esc_attr( $pick ) . '" accept="' . esc_attr( implode( ',', array_keys( self::KINDS ) ) ) . '">'
			. '<input type="hidden" class="fv-file-token" name="dfv_file[' . esc_attr( $name ) . ']" value="' . esc_attr( $file ? $file['token'] : '' ) . '">'
			. '<label class="input fv-file-box" for="' . esc_attr( $pick ) . '"><span class="fv-file-title">' . esc_html( $title ) . '</span>'
			. '<span class="fv-file-say" role="status" data-hint="' . esc_attr( $hint ) . '">' . esc_html( $file ? $file['name'] : $hint ) . '</span></label>'
			. '<button type="button" class="fv-file-x" aria-label="' . esc_attr__( 'Remove the file', 'form-vault' ) . '"' . ( $file ? '' : ' hidden' ) . '>&times;</button>';
		self::script();
		return preg_replace( '~<p class="~', '$0fv-file ', str_replace( $input, $box, $html ), 1 );
	}

	/**
	 * The script and the styles, only on a page with such a field.
	 */
	protected static function script() {
		if ( wp_script_is( 'dfv-upload', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'dfv-upload', DFV_PLUGIN_URL . 'assets/css/dfv-upload.css', array(), DFV_VERSION );
		wp_enqueue_script( 'dfv-upload', DFV_PLUGIN_URL . 'assets/js/dfv-upload.js', array(), DFV_VERSION, true );
		wp_localize_script(
			'dfv-upload',
			'dfvUpload',
			array(
				'url'    => add_query_arg(
					array(
						'action' => 'dfv_upload',
						'proof'  => self::proof(),
					),
					admin_url( 'admin-ajax.php' )
				),
				'max'    => self::limit(),
				'kinds'  => array_keys( self::KINDS ),
				'failed' => self::FAILED,
				'say'    => array(
					'busy' => __( 'Uploading', 'form-vault' ),
					'wait' => __( 'Your file is still uploading. Please wait a moment, then send the form.', 'form-vault' ),
					'kind' => self::words( 'kind' ),
					'size' => self::words( 'size' ),
					'lost' => self::words( 'lost' ),
				),
			)
		);
	}

	/**
	 * What a visitor reads.
	 *
	 * @param string $what kind, size, lost.
	 * @return string
	 */
	protected static function words( $what ) {
		if ( 'kind' === $what ) {
			return __( 'This file cannot be used. Please choose a JPG, PNG or PDF file.', 'form-vault' );
		}
		if ( 'size' === $what ) {
			/* translators: %s: size, for example 10 MB. */
			return sprintf( __( 'This file is too big. The limit is %s.', 'form-vault' ), size_format( self::limit() ) );
		}
		return __( 'The file could not be uploaded. Try again, or send the form without it.', 'form-vault' );
	}

	/**
	 * The biggest file that this server takes.
	 *
	 * @return int Bytes.
	 */
	public static function limit() {
		return (int) min( self::MAX_BYTES, wp_max_upload_size() );
	}

	/**
	 * Only a page with such a field has this text, so a website without one takes no files. It never ends, because a cache
	 * can keep a page for weeks. It is not a secret.
	 *
	 * @return string
	 */
	protected static function proof() {
		return wp_hash( 'dfv_upload' );
	}

	/* ---------------------------------------------------------------- *
	 * The browser sends a file
	 * ---------------------------------------------------------------- */

	/**
	 * Keep a file until its form comes.
	 */
	public static function receive() {
		nocache_headers();
		$proof = isset( $_GET['proof'] ) && is_string( $_GET['proof'] ) ? sanitize_text_field( wp_unslash( $_GET['proof'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see proof().
		if ( ! hash_equals( self::proof(), $proof ) ) {
			self::refuse( 'lost', 403 );
		}
		if ( ! self::may_send() ) {
			self::refuse( 'lost', 429 );
		}
		$file  = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only tmp_name and error are used.
		$error = isset( $file['error'] ) && is_int( $file['error'] ) ? $file['error'] : UPLOAD_ERR_FORM_SIZE; // PHP gives nothing at all when it is over post_max_size.
		$path  = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			self::refuse( 'size', 413 );
		}
		if ( UPLOAD_ERR_OK !== $error || '' === $path || ! static::is_upload( $path ) ) {
			self::refuse( 'lost', 500 );
		}
		if ( filesize( $path ) > self::limit() ) {
			self::refuse( 'size', 413 );
		}
		$ending = self::kind( $path );
		if ( '' === $ending ) {
			self::refuse( 'kind', 415 );
		}
		$dir = self::folder();
		self::sweep();
		if ( '' === $dir || ! self::has_room( filesize( $path ) ) ) {
			self::refuse( 'lost', 507 );
		}
		$token = bin2hex( random_bytes( 16 ) );
		$to    = $dir . '/' . self::waiting_name( $token, $ending );
		if ( ! static::move( $path, $to ) ) {
			self::refuse( 'lost', 500 );
		}
		@chmod( $to, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- only for PHP of this website.
		wp_send_json_success( array( 'token' => $token ) );
	}

	/**
	 * Stop with a text for the visitor.
	 *
	 * @param string $what   See words().
	 * @param int    $status HTTP status.
	 */
	protected static function refuse( $what, $status ) {
		wp_send_json_error(
			array(
				'why'  => $what,
				'text' => self::words( $what ),
			),
			$status
		);
	}

	/**
	 * Did this file really come with the request?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	protected static function is_upload( $path ) {
		return is_uploaded_file( $path );
	}

	/**
	 * Move it.
	 *
	 * @param string $from Path.
	 * @param string $to   Path.
	 * @return bool
	 */
	protected static function move( $from, $to ) {
		return @move_uploaded_file( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.ForbiddenFunctions.Found -- false is handled. wp_handle_upload() would keep the name of the visitor, in an open folder.
	}

	/**
	 * What a file really is. The name and the kind that the browser says do not count.
	 *
	 * @param string $path Path.
	 * @return string Ending, empty when it is something else.
	 */
	public static function kind( $path ) {
		$data = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file on this server, not over the limit.
		if ( false !== stripos( $data, '<?php' ) ) {
			return '';
		}
		if ( 0 === strpos( $data, '%PDF-' ) ) {
			return 'pdf';
		}
		$picture = 0 === strpos( $data, "\xFF\xD8\xFF" ) || 0 === strpos( $data, "\x89PNG\r\n\x1A\n" ) ? @getimagesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it reads only the start.
		return $picture && $picture[0] > 0 && $picture[1] > 0 && isset( self::KINDS[ $picture['mime'] ] ) ? self::KINDS[ $picture['mime'] ] : '';
	}

	/**
	 * Not too many from one address. The address itself is not saved.
	 *
	 * @return bool
	 */
	protected static function may_send() {
		$key  = 'dfv_up_' . substr( wp_hash( 'dfv_upload|' . DFV_Capture::client_ip() . '|' . gmdate( 'YmdH' ) ), 0, 20 );
		$sent = (int) get_transient( $key );
		if ( $sent >= (int) apply_filters( 'dfv_uploads_per_hour', self::MAX_PER_HOUR ) ) {
			return false;
		}
		set_transient( $key, $sent + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Is there room for one more file without an enquiry?
	 *
	 * @param int $bytes Its size.
	 * @return bool
	 */
	protected static function has_room( $bytes ) {
		$all = self::waiting();
		return count( $all ) < self::MAX_WAITING && array_sum( array_map( 'filesize', $all ) ) + $bytes <= self::MAX_WAITING_BYTES;
	}

	/* ---------------------------------------------------------------- *
	 * The folder "new"
	 * ---------------------------------------------------------------- */

	/**
	 * The folder "new", made when it is not there. Both folders are closed.
	 *
	 * @return string Path, empty when it cannot be made.
	 */
	protected static function folder() {
		$own = DFV_Files::dir( DFV_Files::OWN );
		$new = $own . '/' . self::WAITING;
		if ( ! wp_mkdir_p( $new ) ) {
			return '';
		}
		$close = array(
			$own . '/.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n",
			$own . '/index.php' => "<?php\n// Files of visitors. Closed.\n",
			$new . '/index.php' => "<?php\n// Files of visitors. Closed.\n",
		);
		foreach ( $close as $path => $text ) {
			if ( ! is_file( $path ) && false === @file_put_contents( $path, $text ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- false is handled.
				return '';
			}
		}
		return $new;
	}

	/**
	 * Can everybody open our folder? Some servers do not read .htaccess. Asked once a day, when somebody looks at the settings.
	 *
	 * @return bool
	 */
	public static function is_open() {
		$open = get_transient( 'dfv_upload_open' );
		if ( false === $open ) {
			$answer = wp_remote_head( wp_upload_dir( null, false )['baseurl'] . '/' . DFV_Files::OWN . '/index.php', array( 'timeout' => 4 ) );
			$open   = 200 === (int) wp_remote_retrieve_response_code( $answer ) ? 'yes' : 'no';
			set_transient( 'dfv_upload_open', $open, DAY_IN_SECONDS );
		}
		return 'yes' === $open;
	}

	/**
	 * Name of a file in this folder. Who reads the folder does not get the secret.
	 *
	 * @param string $token  Secret.
	 * @param string $ending Ending.
	 * @return string
	 */
	protected static function waiting_name( $token, $ending ) {
		return hash( 'sha256', 'dfv' . $token ) . '.' . $ending;
	}

	/**
	 * The files in this folder. Everything with another name is not ours.
	 *
	 * @return string[] Paths.
	 */
	protected static function waiting() {
		$dir  = DFV_Files::dir( DFV_Files::OWN ) . '/' . self::WAITING;
		$list = is_dir( $dir ) ? (array) @scandir( $dir ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- empty is handled.
		$out  = array();
		foreach ( $list as $name ) {
			if ( preg_match( '/^[0-9a-f]{64}\.(jpg|png|pdf)$/D', (string) $name ) && is_file( "$dir/$name" ) && ! is_link( "$dir/$name" ) ) {
				$out[] = "$dir/$name";
			}
		}
		return $out;
	}

	/**
	 * Delete files whose form never came. Once a day, and with every upload.
	 *
	 * @param int $age Seconds.
	 */
	public static function sweep( $age = DAY_IN_SECONDS ) {
		foreach ( self::waiting() as $path ) {
			if ( filemtime( $path ) <= time() - $age ) {
				wp_delete_file( $path );
			}
		}
	}

	/* ---------------------------------------------------------------- *
	 * The form comes
	 * ---------------------------------------------------------------- */

	/**
	 * Read one field of the form that was sent, and give Divi the text for its email.
	 *
	 * @param string $name     Name of the field in the form.
	 * @param string $id       Its id in Divi.
	 * @param bool   $required Must it have something?
	 * @return array|null The file, null without one.
	 */
	protected static function read( $name, $id, $required ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Divi checks its own nonce before it uses the field.
		if ( isset( self::$files[ $name ] ) ) {
			return self::$files[ $name ]; // The page draws the same form twice.
		}
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return null;
		}
		$token = isset( $_POST['dfv_file'] ) && is_array( $_POST['dfv_file'] ) && isset( $_POST['dfv_file'][ $name ] ) && is_string( $_POST['dfv_file'][ $name ] ) ? sanitize_text_field( wp_unslash( $_POST['dfv_file'][ $name ] ) ) : '';
		$text  = self::clean_name( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) );
		// phpcs:enable
		$path = self::find( $token );
		if ( '' !== $path ) {
			$ending = (string) pathinfo( $path, PATHINFO_EXTENSION );
			$base   = preg_replace( '/\.(jpe?g|png|pdf)$/i', '', $text );

			self::$files[ $name ] = array(
				'id'    => $id,
				'name'  => ( '' === $base ? 'file' : $base ) . '.' . $ending,
				'kind'  => $ending,
				'token' => $token,
				'path'  => $path,
				'final' => '',
			);

			$_POST[ $name ] = wp_slash( self::$files[ $name ]['name'] );
			return self::$files[ $name ];
		}
		if ( '' === $text || DFV_Formtest::is_test( array() ) ) {
			return null; // Nothing chosen, or GuardNgin tests the form.
		}
		// A file was chosen and is not here. Tell it, do not lose it in silence: Divi asks again for a required field.
		/* translators: %s: name of a file. */
		$lost           = sprintf( __( '%s (this file did not arrive)', 'form-vault' ), $text );
		$_POST[ $name ] = $required && self::FAILED !== $token ? '' : wp_slash( $lost );
		return null;
	}

	/**
	 * The file to a secret.
	 *
	 * @param string $token Secret.
	 * @return string Path, empty when there is none.
	 */
	protected static function find( $token ) {
		if ( ! preg_match( '/^[0-9a-f]{32}$/D', $token ) ) {
			return '';
		}
		foreach ( self::KINDS as $ending ) {
			$path = DFV_Files::dir( DFV_Files::OWN ) . '/' . self::WAITING . '/' . self::waiting_name( $token, $ending );
			if ( is_file( $path ) && ! is_link( $path ) ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * The name of a file as a person may read it. It is only a text, never a name on the server.
	 *
	 * @param string $name Name from the browser.
	 * @return string
	 */
	protected static function clean_name( $name ) {
		$name = (string) preg_replace( '~[\x00-\x1f\x7f/\\\\:*?"<>|%\x{200b}-\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}]+~u', ' ', $name );
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ), ' .' );
		return mb_strlen( $name, 'UTF-8' ) > 100 ? mb_substr( $name, 0, 60, 'UTF-8' ) . '...' . mb_substr( $name, -30, null, 'UTF-8' ) : $name;
	}

	/**
	 * Divi has accepted the form: the files get their last names, in the folder of DFV_Files. Two requests with the same
	 * secret: only one gets the file.
	 */
	protected static function claim() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared. Divi has checked its nonce.
		$post = $_POST;
		foreach ( self::$files as $name => $file ) {
			if ( '' !== $file['final'] ) {
				continue;
			}
			// A field that the visitor did not see, because of the rules of the form, is not in this list of Divi.
			$form = 'et_pb_contact_email_fields_' . substr( (string) strrchr( $name, '_' ), 1 );
			$list = isset( $post[ $form ] ) && is_string( $post[ $form ] ) ? json_decode( str_replace( '\\', '', $post[ $form ] ), true ) : null;
			if ( is_array( $list ) && ! in_array( $name, array_column( $list, 'field_id' ), true ) ) {
				continue;
			}
			$final = 'fv-' . bin2hex( random_bytes( 16 ) ) . '.' . $file['kind'];
			$to    = DFV_Files::dir( DFV_Files::OWN ) . '/' . $final;
			if ( @rename( $file['path'], $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- false is handled.
				self::$files[ $name ]['final'] = $final;
				self::$files[ $name ]['path']  = $to;
			}
		}
	}

	/**
	 * Divi asks this just before its email, and only when it has accepted the form.
	 *
	 * @param mixed $headers Not changed.
	 * @return mixed
	 */
	public static function before_mail( $headers ) {
		if ( self::$files ) {
			self::claim();
			self::$mail = true;
		}
		return $headers;
	}

	/**
	 * Put the files into the email of Divi. What does not fit gets a line in the text.
	 *
	 * @param mixed $mail What WordPress is about to send.
	 * @return mixed
	 */
	public static function attach( $mail ) {
		if ( ! self::$mail || ! is_array( $mail ) ) {
			return $mail;
		}
		self::$mail = false;
		$with       = isset( $mail['attachments'] ) ? $mail['attachments'] : array();
		$with       = is_array( $with ) ? $with : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $with ) ) );
		$sum        = 0;
		foreach ( self::$files as $file ) {
			if ( '' === $file['final'] ) {
				continue;
			}
			$size = (int) filesize( $file['path'] );
			if ( $sum + $size > self::MAIL_BYTES ) {
				$mail['message'] = ( isset( $mail['message'] ) ? $mail['message'] : '' ) . "\r\n\r\n" . sprintf(
					/* translators: 1: name of a file, 2: its size, 3: address of a page. */
					__( 'The file "%1$s" (%2$s) is too big for an email. Download it here: %3$s', 'form-vault' ),
					$file['name'],
					size_format( $size ),
					admin_url( 'admin.php?page=dfv-submissions' )
				);
				continue;
			}
			$sum += $size;
			$name = $file['name'];
			for ( $n = 2; isset( $with[ $name ] ); $n++ ) {
				$name = $n . '-' . $file['name'];
			}
			$with[ $name ] = $file['path'];
		}
		$mail['attachments'] = $with;
		return $mail;
	}

	/**
	 * The files of the fields that Divi gives us.
	 *
	 * @param mixed $fields What the hook of Divi gives: id of the field => value and label.
	 * @return string[] Place of the field, 0 = the first => name of the file, see DFV_Files::of().
	 */
	public static function places( $fields ) {
		self::claim(); // When the email was stopped by another plugin.
		$ids   = array_column( self::$files, 'final', 'id' );
		$out   = array();
		$place = 0;
		foreach ( is_array( $fields ) ? $fields : array() as $id => $one ) {
			if ( ! isset( $one['value'] ) ) {
				continue; // DFV_Capture::labelled() leaves it out too.
			}
			if ( ! empty( $ids[ $id ] ) ) {
				$out[ $place ] = $ids[ $id ];
			}
			++$place;
		}
		return $out;
	}

	/**
	 * The enquiry was not saved, so nothing would ever delete its files: back to the folder "new", for a day.
	 */
	public static function give_back() {
		foreach ( self::$files as $name => $file ) {
			if ( '' !== $file['final'] ) {
				$to = DFV_Files::dir( DFV_Files::OWN ) . '/' . self::WAITING . '/' . self::waiting_name( bin2hex( random_bytes( 16 ) ), $file['kind'] );
				if ( @rename( $file['path'], $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- then it stays, and the settings count it.
					unset( self::$files[ $name ] );
				}
			}
		}
	}
}
