<?php
/**
 * The WordPress functions that the tested code needs, as strict as the real ones, not kinder. The table is a real one,
 * in SQLite, so every query of the plugin really runs.
 *
 * @package FormVault
 */

error_reporting( E_ALL );
defined( 'ABSPATH' ) || define( 'ABSPATH', str_replace( '\\', '/', realpath( sys_get_temp_dir() ) ) . '/form-vault-tests-' . getmypid() . '/' );
defined( 'WP_PLUGIN_DIR' ) || define( 'WP_PLUGIN_DIR', ABSPATH . 'wp-content/plugins' );
define( 'ARRAY_A', 'ARRAY_A' );
foreach ( array( 'MINUTE' => 60, 'HOUR' => 3600, 'DAY' => 86400, 'WEEK' => 604800 ) as $k => $v ) {
	define( $k . '_IN_SECONDS', $v );
}
$GLOBALS['failed'] = 0;
set_error_handler(
	static function ( $no, $text, $file, $line ) {
		if ( ! ( error_reporting() & $no ) ) {
			return true; // Silenced on purpose with @.
		}
		echo "PHP: $text in " . basename( $file ) . ":$line\n";
		$GLOBALS['failed']++;
		return true;
	}
);

/** Everything a page load starts with. */
function fresh() {
	$GLOBALS['hooks']   = array();
	$GLOBALS['options'] = array();
	$GLOBALS['cron']    = array();
	$GLOBALS['posts']   = array( 5 => array( 'Contact', 'publish' ), 6 => array( 'Secret plan', 'draft' ) );
	$GLOBALS['user']    = array( 'id' => 0, 'caps' => array() );
	$GLOBALS['users']   = array();
	$GLOBALS['inline']  = '';
	$GLOBALS['transients'] = array();
	$GLOBALS['meta']    = array();
	$GLOBALS['locks']   = array();
	$GLOBALS['menu']    = array();
	$GLOBALS['screen']  = 'dashboard';
	$_GET               = array();
	$_POST              = array();
	$_REQUEST           = array();
	$_COOKIE            = array();
	$_SERVER            = array( 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/contact/', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone) Mobile' );
	$GLOBALS['wpdb']    = new WPDB_On_SQLite();
	$GLOBALS['created'] = array(); // Every CREATE TABLE.
}

// Hooks.
function add_filter( $tag, $call, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $tag ][ $priority ][] = array( $call, $args );
	ksort( $GLOBALS['hooks'][ $tag ] );
	return true;
}
function add_action( $tag, $call, $priority = 10, $args = 1 ) {
	return add_filter( $tag, $call, $priority, $args );
}
function has_filter( $tag, $call = false ) {
	foreach ( isset( $GLOBALS['hooks'][ $tag ] ) ? $GLOBALS['hooks'][ $tag ] : array() as $priority => $list ) {
		foreach ( $list as $one ) {
			if ( false === $call ) {
				return true;
			}
			if ( $one[0] === $call ) {
				return $priority;
			}
		}
	}
	return false;
}
function has_action( $tag, $call = false ) {
	return has_filter( $tag, $call );
}
function remove_filter( $tag, $call, $priority = 10 ) {
	foreach ( isset( $GLOBALS['hooks'][ $tag ][ $priority ] ) ? $GLOBALS['hooks'][ $tag ][ $priority ] : array() as $i => $one ) {
		if ( $one[0] === $call ) {
			unset( $GLOBALS['hooks'][ $tag ][ $priority ][ $i ] );
			return true;
		}
	}
	return false;
}
function apply_filters( $tag, $value, ...$more ) {
	foreach ( isset( $GLOBALS['hooks'][ $tag ] ) ? $GLOBALS['hooks'][ $tag ] : array() as $list ) {
		foreach ( $list as $one ) {
			$value = call_user_func_array( $one[0], array_slice( array_merge( array( $value ), $more ), 0, $one[1] ) );
		}
	}
	return $value;
}
function do_action( $tag, ...$more ) {
	do_action_ref_array( $tag, $more );
}
function do_action_ref_array( $tag, $more ) {
	$GLOBALS['did'][ $tag ] = true;
	foreach ( isset( $GLOBALS['hooks'][ $tag ] ) ? $GLOBALS['hooks'][ $tag ] : array() as $list ) {
		foreach ( $list as $one ) {
			call_user_func_array( $one[0], array_slice( $more, 0, $one[1] ) );
		}
	}
}
function did_action( $tag ) {
	return empty( $GLOBALS['did'][ $tag ] ) ? 0 : 1;
}

// Options. WordPress gives numbers back as text after a new page load.
function get_option( $k, $d = false ) {
	$v = array_key_exists( $k, $GLOBALS['options'] ) ? $GLOBALS['options'][ $k ] : $d;
	return apply_filters( "option_$k", $v );
}
function update_option( $k, $v, $a = null ) {
	$GLOBALS['options'][ $k ] = is_scalar( $v ) ? (string) $v : $v;
	return true;
}
function add_option( $k, $v ) {
	return array_key_exists( $k, $GLOBALS['options'] ) ? false : update_option( $k, $v );
}
function delete_option( $k ) {
	unset( $GLOBALS['options'][ $k ] );
	return true;
}
function get_site_option( $k, $d = false ) {
	return $d;
}
function get_transient( $k ) {
	return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ] : false;
}
function set_transient( $k, $v, $time = 0 ) {
	$GLOBALS['transients'][ $k ] = $v;
	return true;
}
function delete_transient( $k ) {
	unset( $GLOBALS['transients'][ $k ] );
}

// Timer.
function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false;
}
function wp_schedule_event( $time, $how, $hook ) {
	$GLOBALS['cron'][ $hook ] = $time;
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['cron'][ $hook ] );
}

// Text.
function wp_check_invalid_utf8( $t ) {
	return preg_match( '//u', (string) $t ) ? (string) $t : '';
}
function sanitize_textarea_field( $t ) {
	$t = wp_check_invalid_utf8( $t );
	return trim( preg_replace( '/%[a-f0-9]{2}/i', '', strip_tags( $t ) ) );
}
function sanitize_text_field( $t ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', sanitize_textarea_field( $t ) ) );
}
function sanitize_key( $k ) {
	return is_scalar( $k ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ) : '';
}
function sanitize_title( $t ) {
	$t = preg_replace_callback( '/[^\x00-\x7F]/', static function ( $m ) { return strtolower( rawurlencode( $m[0] ) ); }, strtolower( strip_tags( $t ) ) );
	return trim( preg_replace( array( '/[^%a-z0-9 _-]/', '/\s+/' ), array( '', '-' ), $t ), '-' );
}
function esc_html( $t ) {
	return htmlspecialchars( wp_check_invalid_utf8( $t ), ENT_QUOTES, 'UTF-8', false );
}
function esc_attr( $t ) {
	return esc_html( $t );
}
function esc_textarea( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
}
function esc_js( $t ) {
	return str_replace( "\n", '\\n', addslashes( esc_html( $t ) ) );
}
function esc_url( $u ) {
	return str_replace( array( '&', "'", '"', '<', '>' ), array( '&#038;', '&#039;', '', '', '' ), (string) $u );
}
function esc_url_raw( $u ) {
	return preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', (string) $u );
}
function __( $t, $domain = '' ) {
	$GLOBALS['domains'][ $domain ] = true;
	return $t;
}
function _n( $one, $many, $n, $domain = '' ) {
	return 1 === (int) $n ? __( $one, $domain ) : __( $many, $domain );
}
function esc_html__( $t, $domain = '' ) {
	return esc_html( __( $t, $domain ) );
}
function esc_attr__( $t, $domain = '' ) {
	return esc_attr( __( $t, $domain ) );
}
function esc_html_e( $t, $domain = '' ) {
	echo esc_html__( $t, $domain );
}
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}
function wp_unslash( $v ) {
	return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v );
}
function wp_parse_args( $a, $d ) {
	return array_merge( $d, $a );
}
function wp_parse_url( $u, $part = -1 ) {
	return parse_url( $u, $part );
}
function get_file_data( $file, $headers ) {
	$text = (string) file_get_contents( $file );
	foreach ( $headers as $key => $name ) {
		$headers[ $key ] = preg_match( '/^ \* ' . preg_quote( $name, '/' ) . ':\s*(.*)$/m', $text, $m ) ? trim( $m[1] ) : '';
	}
	return $headers;
}
function wp_basename( $p ) {
	return urldecode( basename( str_replace( array( '%2F', '%5C' ), '/', urlencode( $p ) ) ) );
}
function absint( $n ) {
	return abs( (int) $n );
}
function is_email( $e ) {
	return is_string( $e ) && filter_var( $e, FILTER_VALIDATE_EMAIL ) ? $e : false;
}
function is_serialized( $v ) {
	return is_string( $v ) && ( 'N;' === trim( $v ) || preg_match( '/^[aOs]:\d+:.*[;}]$/s', trim( $v ) ) || preg_match( '/^[bid]:[0-9.E+-]+;$/', trim( $v ) ) );
}
function maybe_unserialize( $v ) {
	return is_serialized( $v ) ? @unserialize( trim( $v ) ) : $v;
}
function get_current_screen() {
	return (object) array( 'id' => $GLOBALS['screen'] );
}
function wp_strip_all_tags( $t ) {
	return trim( strip_tags( (string) $t ) );
}
function wp_kses( $t, $allowed ) {
	return strip_tags( $t, '<' . implode( '><', array_keys( $allowed ) ) . '>' );
}
function wp_kses_post( $t ) {
	return wp_kses( $t, array( 'strong' => array() ) );
}
function number_format_i18n( $n ) {
	return number_format( $n );
}
function selected( $a, $b, $echo = true ) {
	return (string) $a === (string) $b ? " selected='selected'" : '';
}
function checked( $a, $b, $echo = true ) {
	return (string) $a === (string) $b ? " checked='checked'" : '';
}

// Dates.
function wp_timezone() {
	return new DateTimeZone( isset( $GLOBALS['zone'] ) ? $GLOBALS['zone'] : 'Asia/Kuala_Lumpur' );
}
function current_time( $type, $gmt = 0 ) {
	return gmdate( 'Y-m-d H:i:s' );
}
function get_gmt_from_date( $s, $f = 'Y-m-d H:i:s' ) {
	$d = date_create_immutable( $s, wp_timezone() );
	return $d ? $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( $f ) : gmdate( $f, 0 );
}
function get_date_from_gmt( $s, $f = 'Y-m-d H:i:s' ) {
	$d = date_create_immutable( $s, new DateTimeZone( 'UTC' ) );
	return $d ? $d->setTimezone( wp_timezone() )->format( $f ) : gmdate( $f, 0 );
}

// Site, pages, users.
function home_url( $p = '' ) {
	return 'https://www.example.com' . $p;
}
function admin_url( $p = '' ) {
	return 'https://www.example.com/wp-admin/' . $p;
}
function is_ssl() {
	return true;
}
function is_admin() {
	return ! empty( $GLOBALS['admin'] );
}
function is_multisite() {
	return false;
}
function get_the_ID() {
	return 5;
}
function get_the_title( $id ) {
	return isset( $GLOBALS['posts'][ $id ] ) ? $GLOBALS['posts'][ $id ][0] : '';
}
function get_post( $id ) {
	$row = $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_posts WHERE ID = ' . (int) $id );
	return $row ? (object) $row : null;
}
function update_meta_cache( $type, $ids ) {
	$GLOBALS['wpdb']->get_results( 'SELECT 1 /* FROM wp_postmeta */' );
	if ( $GLOBALS['wpdb']->last_error ) {
		$GLOBALS['no_meta'] = array_fill_keys( $ids, true ); // WordPress remembers "nothing" for them.
	}
}
function wp_cache_delete( $id, $group ) {
	unset( $GLOBALS['no_meta'][ $id ] );
}
function get_post_meta( $id, $key = '', $single = false ) {
	$all = isset( $GLOBALS['no_meta'][ $id ] ) ? array() : ( isset( $GLOBALS['meta'][ $id ] ) ? $GLOBALS['meta'][ $id ] : array() );
	return '' === $key ? array_map( static function ( $v ) { return array( maybe_serialize( $v ) ); }, $all ) : ( isset( $all[ $key ] ) ? $all[ $key ] : '' );
}
function maybe_serialize( $v ) {
	return is_array( $v ) ? serialize( $v ) : (string) $v;
}
function is_post_publicly_viewable( $id ) {
	return isset( $GLOBALS['posts'][ $id ] ) && 'publish' === $GLOBALS['posts'][ $id ][1];
}
function get_permalink( $id ) {
	return isset( $GLOBALS['posts'][ $id ] ) ? home_url( '/page-' . $id . '/' ) : false;
}
function get_current_user_id() {
	return $GLOBALS['user']['id'];
}
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['user']['caps'], true );
}
function get_user_by( $by, $value ) {
	return isset( $GLOBALS['users'][ $value ] ) ? (object) array( 'ID' => $GLOBALS['users'][ $value ] ) : false;
}
function wp_get_theme() {
	return new class() {
		public function get( $k ) {
			return isset( $GLOBALS['theme'] ) ? $GLOBALS['theme'] : 'Twenty';
		}
		public function get_template() {
			return strtolower( $this->get( 'Name' ) );
		}
	};
}

// Plugins.
function plugin_basename( $f ) {
	return ltrim( str_replace( str_replace( '\\', '/', WP_PLUGIN_DIR ), '', str_replace( '\\', '/', $f ) ), '/' );
}
function deactivate_plugins( $file ) {
	update_option( 'active_plugins', array_values( array_diff( get_option( 'active_plugins', array() ), array( $file ) ) ) );
}
function plugin_dir_path( $f ) {
	return dirname( $f ) . '/';
}
function plugin_dir_url( $f ) {
	return 'https://www.example.com/wp-content/plugins/' . dirname( plugin_basename( $f ) ) . '/';
}
function register_activation_hook( $f, $call ) {
	add_action( 'activate_' . plugin_basename( $f ), $call );
}
function register_deactivation_hook( $f, $call ) {
	add_action( 'deactivate_' . plugin_basename( $f ), $call );
}
function load_plugin_textdomain( $domain, $old, $path ) {
	$GLOBALS['textdomain'] = array( $domain, $path );
	return is_dir( WP_PLUGIN_DIR . '/' . $path );
}
function wp_add_inline_script( $handle, $js, $where = 'after' ) {
	$GLOBALS['inline'] .= $js;
}

// Admin.
class WP_Stop extends Exception {}
function wp_die( $t = '', $title = '', $args = array() ) {
	throw new WP_Stop( 'die: ' . $t );
}
function check_admin_referer( $action, $name = '_wpnonce' ) {
	if ( ! isset( $_REQUEST[ $name ] ) || $_REQUEST[ $name ] !== 'nonce-' . $action ) {
		throw new WP_Stop( 'nonce' );
	}
}
function wp_verify_nonce( $nonce, $action ) {
	return $nonce === 'nonce-' . $action ? 1 : false;
}
function wp_create_nonce( $action ) {
	return 'nonce-' . $action;
}
function wp_nonce_url( $u, $a ) {
	return $u . '&_wpnonce=nonce-' . $a;
}
function wp_nonce_field( $a = '', $n = '_wpnonce' ) {
	echo '<input name="' . $n . '" value="nonce-' . $a . '">';
}
function wp_safe_redirect( $u ) {
	throw new WP_Stop( 'go: ' . $u );
}
function add_query_arg( $a, $u ) { // The real one writes the values as they are, without encoding them.
	foreach ( $a as $k => $v ) {
		$u .= ( strpos( $u, '?' ) ? '&' : '?' ) . $k . '=' . $v;
	}
	return $u;
}
function wp_delete_file( $file ) {
	$file = apply_filters( 'wp_delete_file', $file );
	if ( ! empty( $file ) ) {
		@unlink( $file );
	}
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['response']['code'];
}
function size_format( $bytes, $decimals = 0 ) {
	return $bytes < 1024 ? "$bytes B" : round( $bytes / 1024 ) . ' KB';
}
function wp_upload_dir( $time = null, $create = true ) {
	return array( 'basedir' => ABSPATH . 'wp-content/uploads', 'baseurl' => home_url( '/wp-content/uploads' ) );
}
function add_menu_page( $title, $menu, $cap, $slug, $call = '', $icon = '', $position = null ) {
	$GLOBALS['menu'][] = array( '', $slug, $menu );
}
function add_submenu_page( $parent, $title, $menu, $cap, $slug, $call = '', $position = null ) {
	$GLOBALS['menu'][] = array( $parent, $slug, $menu );
}
function submit_button( $t = '' ) {
	echo '<button>' . esc_html( $t ) . '</button>';
}

/** Delete a test folder. */
function wipe( $dir ) {
	foreach ( is_dir( $dir ) ? array_diff( scandir( $dir ), array( '.', '..' ) ) : array() as $f ) {
		is_dir( "$dir/$f" ) && ! is_link( "$dir/$f" ) ? wipe( "$dir/$f" ) : unlink( "$dir/$f" );
	}
	is_dir( $dir ) && rmdir( $dir );
}
is_dir( ABSPATH . 'wp-admin/includes' ) || mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/upgrade.php', '<?php function dbDelta( $sql ) { global $wpdb; $wpdb->query( str_replace( "CREATE TABLE", "CREATE TABLE IF NOT EXISTS", $sql ) ); }' );
file_put_contents( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php', '<?php class WP_Upgrader { public static function create_lock( $name, $time = null ) { if ( isset( $GLOBALS["locks"][ $name ] ) && $GLOBALS["locks"][ $name ] > time() - $time ) { return false; } $GLOBALS["locks"][ $name ] = time(); return true; } public static function release_lock( $name ) { unset( $GLOBALS["locks"][ $name ] ); return true; } }' );
register_shutdown_function( static function () {
	wipe( rtrim( ABSPATH, '/' ) );
} );

/**
 * $wpdb on SQLite. Refuses a row like the real one: a text that is too long, a broken character, and in an older table
 * (utf8 with 3 bytes) an emoji.
 */
class WPDB_On_SQLite {
	public $prefix     = 'wp_';
	public $posts      = 'wp_posts';
	public $last_error = '';
	public $insert_id  = 0;
	public $old_table  = false;
	public $show_errors = false; // WP_DEBUG and WP_DEBUG_DISPLAY.
	public $suppress_errors = false;
	public $fail       = array(); // Part of a query => 'error' or 'empty'. INSERT => number of rows until PHP is killed.
	private $db;
	public function __construct() {
		$this->db = new PDO( 'sqlite::memory:' );
		$this->db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->db->exec( 'CREATE TABLE wp_posts ( ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_title TEXT, post_content TEXT DEFAULT \'\', post_excerpt TEXT DEFAULT \'\', post_parent INTEGER DEFAULT 0, post_date TEXT, post_date_gmt TEXT )' );
	}
	public function suppress_errors( $on = true ) {
		$was                   = $this->suppress_errors;
		$this->suppress_errors = (bool) $on;
		return $was;
	}
	private function print_error() {
		if ( $this->show_errors && ! $this->suppress_errors ) {
			echo '<div id="error">WordPress database error: ' . $this->last_error . '</div>';
		}
	}
	public function get_charset_collate() {
		return '';
	}
	public function esc_like( $t ) {
		return addcslashes( $t, '_%\\' );
	}
	public function prepare( $sql, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		$db   = $this->db;
		if ( substr_count( $sql, '%s' ) + substr_count( $sql, '%d' ) !== count( $args ) ) {
			trigger_error( 'wpdb::prepare: wrong number of values', E_USER_WARNING );
		}
		return preg_replace_callback(
			'/%[sd]/',
			static function ( $m ) use ( &$args, $db ) {
				$v = array_shift( $args );
				return '%d' === $m[0] ? (string) (int) $v : $db->quote( (string) $v );
			},
			$sql
		);
	}
	private function run( $sql ) {
		$this->last_error = '';
		foreach ( $this->fail as $part => $how ) {
			if ( false !== strpos( $sql, $part ) ) {
				$this->last_error = 'error' === $how ? 'MySQL server has gone away' : '';
				return false;
			}
		}
		if ( preg_match( "/^SHOW TABLES LIKE ('.*')$/", $sql, $m ) ) {
			$sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE $m[1]";
		}
		if ( preg_match( '/^DESCRIBE `(\w+)`$/', $sql, $m ) ) {
			$sql = "SELECT name AS Field, type AS Type, CASE pk WHEN 1 THEN 'PRI' ELSE '' END AS Key, '' AS Extra FROM pragma_table_info( '$m[1]' )";
		}
		if ( 0 === strpos( $sql, 'CREATE TABLE' ) ) {
			$GLOBALS['created'][] = $sql;
			if ( ! empty( $GLOBALS['no_innodb'] ) && strpos( $sql, 'ENGINE=InnoDB' ) ) {
				$this->last_error = 'InnoDB storage engine is disabled';
				return false;
			}
			$sql = str_replace( 'ENGINE=InnoDB ROW_FORMAT=DYNAMIC', '', $sql );
			$sql = preg_replace( array( '/BIGINT UNSIGNED NOT NULL AUTO_INCREMENT/', '/,\s*PRIMARY KEY  \(id\)/', '/,\s*KEY \w+ \(\w+\)/' ), array( 'INTEGER PRIMARY KEY AUTOINCREMENT', '', '' ), $sql );
		}
		// MySQL takes the backslash for this by itself.
		$sql = preg_replace( "/( LIKE '(?:[^']|'')*')/", "$1 ESCAPE '\\'", $sql );
		try {
			return $this->db->query( $sql );
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return false;
		}
	}
	public function query( $sql ) {
		$r = $this->run( $sql );
		return $r ? $r->rowCount() : false;
	}
	public function get_results( $sql, $how = '' ) {
		$r = $this->run( $sql );
		return $r ? $r->fetchAll( PDO::FETCH_ASSOC ) : array(); // The real one too: only last_error tells that it failed.
	}
	public function get_row( $sql, $how = '' ) {
		$r = $this->get_results( $sql );
		return $r ? $r[0] : null;
	}
	public function get_col( $sql ) {
		return array_map( 'current', (array) $this->get_results( $sql ) );
	}
	public function get_var( $sql ) {
		$r = $this->get_row( $sql );
		return $r ? reset( $r ) : null;
	}
	public function insert( $table, $row, $formats ) {
		if ( isset( $this->fail['INSERT'] ) && 0 === $this->fail['INSERT']-- ) {
			throw new Exception( 'killed' );
		}
		$size = array( 'source' => 32, 'device' => 32, 'status' => 20, 'form_id' => 191, 'form_name' => 191, 'utm_source' => 191, 'utm_medium' => 191, 'utm_campaign' => 191, 'utm_term' => 191, 'utm_content' => 191 );
		foreach ( $row as $col => $v ) {
			if ( 'ip' === $col || ! is_string( $v ) ) {
				continue;
			}
			if ( ! preg_match( '//u', $v ) || ( isset( $size[ $col ] ) && mb_strlen( $v, 'UTF-8' ) > $size[ $col ] ) || ( $this->old_table && preg_match( '/[\x{10000}-\x{10FFFF}]/u', $v ) ) ) {
				$this->last_error = "Processing the value for the following field failed: $col";
				return false;
			}
		}
		try {
			$s = $this->db->prepare( "INSERT INTO $table (" . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $row ), '?' ) ) . ')' );
			$s->execute( array_values( $row ) );
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			$this->print_error();
			return false;
		}
		$this->insert_id = (int) $this->db->lastInsertId();
		return 1;
	}
	public function update( $table, $set, $where, $f = null, $wf = null ) {
		$s = $this->db->prepare( "UPDATE $table SET " . implode( ' = ?, ', array_keys( $set ) ) . ' = ? WHERE id = ?' );
		$s->execute( array_merge( array_values( $set ), array( $where['id'] ) ) );
		return $s->rowCount();
	}
	public function delete( $table, $where, $f = null ) {
		return $this->query( "DELETE FROM $table WHERE id = " . (int) $where['id'] );
	}
}

/** Contact Form 7: the same steps in the same order as WPCF7_Submission::proceed() in 5.4.2 and 6.2.7. */
class WPCF7_ContactForm {
	public $tags;
	public $settings = array();
	public function __construct( $tags = null ) {
		$this->tags = $tags ? $tags : array( 'text*' => 'your-name', 'email*' => 'your-email', 'textarea' => 'your-message' );
	}
	public function id() {
		return 12;
	}
	public function title() {
		return 'Contact form 1';
	}
	public function scan_form_tags( $cond = null ) {
		$out = array();
		foreach ( $this->tags as $type => $name ) {
			$base = trim( preg_replace( '/#.*/', '', $type ), '*' );
			if ( isset( $cond['feature'] ) && 'do-not-store' === $cond['feature'] && ! in_array( $base, array( 'quiz', 'captchar' ), true ) ) {
				continue;
			}
			$out[] = (object) array( 'type' => $type, 'basetype' => $base, 'name' => $name );
		}
		return $out;
	}
}
class WPCF7_Submission {
	public static $instance;
	public $status = 'init';
	public $form;
	public $posted;
	public $files  = array();
	public $meta   = array( 'container_post_id' => 5, 'url' => 'https://www.example.com/contact/?utm_source=x', 'do_not_store' => false );
	public static function get_instance() {
		return self::$instance;
	}
	public function get_status() {
		return $this->status;
	}
	public function get_contact_form() {
		return $this->form;
	}
	public function get_meta( $k ) {
		return isset( $this->meta[ $k ] ) ? $this->meta[ $k ] : null;
	}
	public function get_posted_data() {
		return $this->posted;
	}
	public function uploaded_files() {
		return $this->files;
	}
}
function wp_make_link_relative( $link ) {
	return preg_replace( '|^(https?:)?//[^/]+(/?.*)|i', '$2', $link );
}
