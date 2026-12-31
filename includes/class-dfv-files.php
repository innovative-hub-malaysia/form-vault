<?php
/**
 * The files that visitors sent through the old plugin "Advanced CF7 DB".
 *
 * That plugin kept a copy of each file in its folder in uploads. The import takes only the address of the file, so the
 * file stays where it is. The folder should be closed for the public, so here a person who may see the enquiries can
 * download a file, and the file is deleted together with its enquiry.
 *
 * Form Vault itself never stores a file, and it never touches another folder. A visitor can type any address into a text
 * field, so an address only counts when it is the whole text of a field, in an enquiry that came from that plugin, and
 * when the file is really in that folder.
 *
 * When both plugins were on, Form Vault saved the enquiry itself, with only the name of the file, and the import does not
 * copy it again. Then the import writes the note `_files` into that enquiry: name of the field => name of the file in the
 * folder. A visitor cannot write such a note, see DFV_Capture::field_key().
 *
 * @package FormVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class DFV_Files
 */
class DFV_Files {

	/** Folder of the old plugin, in the folder for uploads. It has no folders in it. */
	const FOLDER = 'advanced-cf7-upload';

	/** How the mark `_legacy_ref` of its enquiries begins, see DFV_Import::name(). */
	const REF = 'cf7db:';

	/**
	 * Option: files that have to go, because somebody deletes their enquiry. Name of the file => number of the enquiry.
	 * They are written here before the enquiry goes, and a name leaves the list with its file. So nothing is forgotten when
	 * PHP stops in the middle, or when a file cannot be deleted: the daily clean-up tries again.
	 */
	const LEFT_OPTION = 'dfv_files_left';

	/** Option: which files were deleted. Only the time and the number of the enquiry, no name. */
	const LOG_OPTION = 'dfv_files_log';

	/** Lines in the log. */
	const LOG_LINES = 200;

	/**
	 * The name of the file, when a text is the address of a file in that folder. The domain does not count: a website can
	 * move.
	 *
	 * @param mixed $value Text of a field.
	 * @return string Empty when it is something else.
	 */
	public static function name( $value ) {
		return is_string( $value ) && preg_match( '~^https?://[^\s?#\\\\]+/' . self::FOLDER . '/([^/]+)$~D', trim( $value ), $m ) && self::is_name( $m[1] ) ? $m[1] : '';
	}

	/**
	 * Can this be the name of a file of a visitor? Not a way into another folder, and not the files that close a folder.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	protected static function is_name( $name ) {
		return 1 === preg_match( '~^[^./\\\\?#\x00-\x20\x7f][^/\\\\?#\x00-\x20\x7f]*$~D', $name ) && ! preg_match( '/^index\.(php|html?)$/i', $name );
	}

	/**
	 * The files of an enquiry. Whether they are still there says path().
	 *
	 * @param array $row Submission.
	 * @return string[] Name of each file. The key is the place of its field among the fields of the form, 0 = the first
	 *                  one. The notes of Form Vault do not count, because they come and go.
	 */
	public static function of( array $row ) {
		$fields = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();
		$ref    = isset( $fields['_legacy_ref'] ) && is_string( $fields['_legacy_ref'] ) ? $fields['_legacy_ref'] : '';
		$out    = array();
		$note   = isset( $fields['_files'] ) && is_array( $fields['_files'] ) ? $fields['_files'] : array();
		$old    = isset( $row['source'] ) && 'legacy' === $row['source'] && 0 === strpos( $ref, self::REF );
		if ( ! $old && ! $note ) {
			return $out;
		}
		$place = 0;
		foreach ( $fields as $key => $value ) {
			if ( '_' === substr( (string) $key, 0, 1 ) ) {
				continue;
			}
			$name = $old ? self::name( $value ) : ( isset( $note[ $key ] ) && is_string( $note[ $key ] ) && self::is_name( $note[ $key ] ) ? $note[ $key ] : '' );
			if ( '' !== $name ) {
				$out[ $place ] = $name;
			}
			++$place;
		}
		return $out;
	}

	/**
	 * Form Vault saved this enquiry itself, and the old plugin has the files of it: write their names into it.
	 *
	 * @param int   $id  Number of the enquiry.
	 * @param array $old Fields of the same enquiry in the old plugin.
	 */
	public static function note( $id, array $old ) {
		$files = array_filter( array_map( array( __CLASS__, 'name' ), $old ) );
		$row   = $files ? DFV_Store::get( $id ) : null;
		if ( ! $row || ! empty( $row['broken'] ) || ! is_array( $row['fields'] ) ) {
			return;
		}
		$files = array_intersect_key( $files, $row['fields'] );
		if ( $files && ! isset( $row['fields']['_files'] ) ) {
			DFV_Store::update_fields( $id, array( 'fields' => $row['fields'] + array( '_files' => $files ) ) );
		}
	}

	/**
	 * Where a file is on the server.
	 *
	 * @param string $name Name from name().
	 * @return string Empty when it is not there, or when it is not a file in that folder itself.
	 */
	public static function path( $name ) {
		$dir  = realpath( wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER );
		$file = $dir ? $dir . '/' . $name : '';
		if ( '' === $file || is_link( $file ) || ! is_file( $file ) ) {
			return '';
		}
		$real = realpath( $file );
		return $real && dirname( $real ) === $dir ? $real : '';
	}

	/**
	 * Is that folder here? Only then a text says something about files.
	 *
	 * @return bool
	 */
	public static function here() {
		return is_dir( wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER );
	}

	/**
	 * Files that should be gone and are still there.
	 *
	 * @return int[] Name => number of the enquiry.
	 */
	public static function left() {
		$left = get_option( self::LEFT_OPTION );
		return is_array( $left ) ? array_map( 'intval', array_filter( $left, 'is_scalar' ) ) : array();
	}

	/**
	 * Before enquiries are deleted: write down their files. Call clean() after it.
	 *
	 * @param string $and Which submissions, see DFV_Store::files().
	 */
	public static function remember( $and ) {
		$new = DFV_Store::files( $and );
		if ( $new ) {
			update_option( self::LEFT_OPTION, self::left() + $new, false );
		}
	}

	/**
	 * After enquiries were deleted: delete the files that are written down. A file stays when an enquiry still has its
	 * address: when the database did not delete that enquiry, or when somebody typed the address of another person's file.
	 */
	public static function clean() {
		$left = self::left();
		$used = $left ? DFV_Store::files() : null;
		if ( null === $used ) {
			return; // Nothing to do, or the database did not answer. Then nobody knows if a file is still needed.
		}
		$stay = array();
		$log  = self::log();
		foreach ( $left as $name => $id ) {
			$name = (string) $name;
			// It was a good name when it was written down. An option can come from anywhere, so ask again.
			$file = isset( $used[ $name ] ) || ! self::is_name( $name ) ? '' : self::path( $name );
			if ( '' === $file ) {
				continue;
			}
			wp_delete_file( $file );
			clearstatcache();
			if ( file_exists( $file ) ) {
				$stay[ $name ] = $id;
			} else {
				$log[] = array(
					'time' => time(),
					'id'   => $id,
				);
			}
		}
		if ( $stay ) {
			update_option( self::LEFT_OPTION, $stay, false );
		} else {
			delete_option( self::LEFT_OPTION );
		}
		if ( self::log() !== $log ) {
			update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_LINES ), false );
		}
	}

	/**
	 * Which files were deleted.
	 *
	 * @return array[] List of time and id (number of the enquiry). Oldest first.
	 */
	public static function log() {
		$log = get_option( self::LOG_OPTION );
		return is_array( $log ) ? array_values(
			array_filter(
				$log,
				static function ( $line ) {
					return isset( $line['time'], $line['id'] ) && is_int( $line['time'] ) && is_int( $line['id'] );
				}
			)
		) : array();
	}

	/**
	 * How many files are in the folder, and how many of them belong to no enquiry here. Those stay: perhaps their enquiry
	 * was not copied yet, or somebody deleted it in the old plugin. A person decides about them.
	 *
	 * @return int[]|null all, alone. Null when the folder or the database cannot be read.
	 */
	public static function count() {
		$used = self::here() ? DFV_Store::files() : null;
		$list = null === $used ? false : @scandir( wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false is handled.
		if ( ! $list ) {
			return null;
		}
		$out = array(
			'all'   => 0,
			'alone' => 0,
		);
		foreach ( $list as $name ) {
			if ( self::is_name( $name ) && '' !== self::path( $name ) ) {
				++$out['all'];
				$out['alone'] += isset( $used[ $name ] ) ? 0 : 1;
			}
		}
		return $out;
	}

	/**
	 * What to tell a person when a file could not be deleted.
	 *
	 * @param string[]|null $of Only about these files. Null = all.
	 * @return string Empty when there is nothing to tell.
	 */
	public static function warning( $of = null ) {
		$left = array_map( 'strval', array_keys( self::left() ) );
		$left = null === $of ? $left : array_intersect( $left, $of );
		/* translators: 1: names of files, 2: a folder. */
		return $left ? sprintf( __( 'These files could not be deleted: %1$s. They are in the folder %2$s. Form Vault tries again every day.', 'form-vault' ), implode( ', ', $left ), 'uploads/' . self::FOLDER ) : '';
	}

	/**
	 * Send a file to the browser. Always as a download, whatever is in it: it comes from a stranger, and a page or a
	 * picture with a script in it must never open inside this website.
	 *
	 * @param string $path From path().
	 */
	public static function send( $path ) {
		$name = wp_basename( $path );
		while ( ob_get_level() && ob_end_clean() ) {
			continue; // What another plugin has printed so far would break the file.
		}
		if ( function_exists( 'ini_set' ) ) {
			@ini_set( 'zlib.output_compression', 'Off' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.Risky -- its length would be wrong.
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a big file and a slow line.
		}
		header_remove( 'Content-Encoding' );
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Content-Disposition: attachment; filename="' . preg_replace( '/[^A-Za-z0-9._-]/', '_', $name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- in pieces, so a big file needs no memory.
	}
}
