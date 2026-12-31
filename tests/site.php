<?php
/**
 * One page load of a website, in a process of its own: loads the active plugins from a folder in their order, as
 * WordPress does, and prints what happened as JSON. Used by test-copies.php and test-zips.php.
 *
 *   php tests/site.php <plugins folder> '{"active":["a/a.php"],"activate":"b/b.php","delete":"b/b.php","purge":true,"home":"c/c.php"}'
 *
 * @package FormVault
 */

define( 'WP_PLUGIN_DIR', $argv[1] );
define( 'WPMU_PLUGIN_DIR', dirname( WP_PLUGIN_DIR ) . '/mu-plugins' );
define( 'WP_DEBUG', true );
define( 'WPCF7_VERSION', '6.2.7' );
require __DIR__ . '/stubs.php';
function get_locale() {
	return 'en_US';
}
function load_textdomain( $domain, $file ) {
	return false;
}
function wp_normalize_path( $p ) {
	return str_replace( '\\', '/', $p );
}

/** GitHub, for the update check. $todo['github'] says what works: release, no asset, only tags, only branch. */
class WP_Error {
	public $text;
	public function __construct( $code = '', $text = '' ) {
		$this->text = $text;
	}
}
function is_wp_error( $r ) {
	return $r instanceof WP_Error;
}
function wp_doing_cron() {
	return true;
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['response']['code'];
}
function wp_remote_retrieve_body( $r ) {
	return $r['body'];
}
function wp_remote_get( $url, $args = array() ) {
	$is = $GLOBALS['todo']['github'];
	preg_match( '~^https://api\.github\.com/repos/([\w-]+/([\w-]+))/(.*)$~', $url, $m );
	$zip  = "https://api.github.com/repos/$m[1]/zipball/";
	$name = 'no asset' === $is ? 'other.zip' : "$m[2]-9.0.0.zip";
	$body = null;
	if ( 'releases/latest' === $m[3] && in_array( $is, array( 'release', 'no asset' ), true ) ) {
		$body = array( 'tag_name' => 'v9.0.0', 'zipball_url' => $zip . 'v9.0.0', 'created_at' => '2027-01-01T00:00:00Z', 'assets' => array( array( 'name' => $name, 'browser_download_url' => "https://github.com/$m[1]/releases/download/v9.0.0/$name", 'download_count' => 0 ) ) );
	} elseif ( 'tags' === $m[3] && 'only branch' !== $is ) {
		$body = array( array( 'name' => 'v1.2.0', 'zipball_url' => $zip . 'v1.2.0' ), array( 'name' => 'v9.0.0', 'zipball_url' => $zip . 'v9.0.0' ) );
	} elseif ( 'branches/master' === $m[3] ) {
		$body = array( 'name' => 'master' );
	}
	return null === $body ? new WP_Error( 'http_request_failed', 'timed out' ) : array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $body ) );
}

fresh();
$todo                                = json_decode( $argv[2], true );
$GLOBALS['admin']                    = true;
$GLOBALS['user']['caps']             = array( 'activate_plugins', 'manage_options' );
$GLOBALS['options']['active_plugins'] = $todo['active'];
$GLOBALS['wpdb']->query( 'CREATE TABLE wp_dfv_submissions ( id INTEGER PRIMARY KEY AUTOINCREMENT, source TEXT, form_id TEXT, form_name TEXT, page_id INTEGER DEFAULT 0, page_url TEXT, page_title TEXT, fields TEXT, utm_source TEXT, utm_medium TEXT, utm_campaign TEXT, utm_term TEXT, utm_content TEXT, landing_page TEXT, referrer TEXT, device TEXT, user_agent TEXT, ip BLOB, user_id INTEGER DEFAULT 0, is_spam INTEGER DEFAULT 0, status TEXT, submitted_at TEXT )' );
$GLOBALS['wpdb']->query( "INSERT INTO wp_dfv_submissions ( source, fields, status, submitted_at ) VALUES ( 'divi', '{\"name\":\"Ann\"}', 'new', '2026-01-01 00:00:00' )" );
$GLOBALS['options']['dfv_db_version'] = '1.0.1';
$GLOBALS['options']['dfv_settings']   = array( 'purge_on_uninstall' => ! empty( $todo['purge'] ), 'auto_update' => true );

if ( isset( $todo['home'] ) ) {
	$GLOBALS['options']['form_vault_home'] = $todo['home'];
}

/** WordPress includes a plugin inside a function. */
function load_plugin( $file ) {
	include_once WP_PLUGIN_DIR . '/' . $file;
}
foreach ( $todo['active'] as $file ) {
	load_plugin( $file );
}
do_action( 'plugins_loaded' );
do_action( 'after_setup_theme' );
do_action( 'init' );
foreach ( isset( $todo['activate'] ) ? (array) $todo['activate'] : array() as $file ) {
	load_plugin( $file );
	do_action( 'activate_' . $file );
	$GLOBALS['options']['active_plugins'][] = $file;
}
if ( isset( $todo['deactivate'] ) ) {
	do_action( 'deactivate_' . $todo['deactivate'] );
	$GLOBALS['options']['active_plugins'] = array_values( array_diff( $GLOBALS['options']['active_plugins'], array( $todo['deactivate'] ) ) );
}

if ( isset( $todo['parent'] ) ) {
	add_filter( 'form_vault_menu_parent', static function () use ( $todo ) { return $todo['parent']; } );
}
do_action( 'admin_menu' );
ob_start();
do_action( 'admin_notices' );
$notice = trim( strip_tags( ob_get_clean() ) );

if ( isset( $todo['delete'] ) ) {
	// As uninstall_plugin() in WordPress. A list is deleted in one request, each folder before the next one.
	foreach ( (array) $todo['delete'] as $file ) {
		do_action( 'pre_uninstall_plugin', $file, array() );
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', isset( $todo['deleted_before'] ) ? $todo['deleted_before'] : $file );
		include_once WP_PLUGIN_DIR . '/' . dirname( $file ) . '/uninstall.php';
		is_array( $todo['delete'] ) && wipe( WP_PLUGIN_DIR . '/' . dirname( $file ) );
	}
}

$update = array();
foreach ( isset( $GLOBALS['hooks']['site_transient_update_plugins'][10] ) ? $GLOBALS['hooks']['site_transient_update_plugins'][10] : array() as $one ) {
	if ( 'injectUpdate' === $one[0][1] ) {
		$checker  = $one[0][0];
		$api      = $checker->getVcsApi();
		$read     = static function ( $what ) use ( $api ) {
			$p = new ReflectionProperty( $api, $what );
			PHP_VERSION_ID < 80100 && $p->setAccessible( true );
			return $p->getValue( $api );
		};
		$found    = isset( $todo['github'] ) ? $api->chooseReference( 'master' ) : null;
		$package  = $found ? $found->downloadUrl : '';
		$update[] = array( $read( 'repositoryName' ), $checker->slug, $checker->pluginFile, $read( 'assetFilterRegex' ), $read( 'releaseAssetPreference' ) === $api::REQUIRE_RELEASE_ASSETS, $package );
	}
}
$table = $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_dfv_submissions' );
echo "\n" . json_encode(
	array(
		'works'      => defined( 'DFV_PLUGIN_BASENAME' ) ? DFV_PLUGIN_BASENAME : '',
		'version'    => defined( 'DFV_VERSION' ) ? DFV_VERSION : '',
		'saves'      => count( isset( $GLOBALS['hooks']['wpcf7_mail_sent'][1] ) ? $GLOBALS['hooks']['wpcf7_mail_sent'][1] : array() ),
		'status'     => function_exists( 'form_vault_status' ) ? form_vault_status()['version'] : '',
		'notice'     => $notice,
		'leads'      => null === $table ? 'gone' : (int) $table,
		'settings'   => isset( $GLOBALS['options']['dfv_settings'] ),
		'timer'      => (bool) wp_next_scheduled( 'dfv_cleanup' ),
		'url'        => defined( 'DFV_PLUGIN_URL' ) ? DFV_PLUGIN_URL : '',
		'menu'       => array_map( static function ( $one ) { return $one[0] . '>' . $one[1]; }, $GLOBALS['menu'] ),
		'textdomain' => isset( $GLOBALS['textdomain'] ) ? $GLOBALS['textdomain'] : null,
		'update'     => $update,
		'errors'     => $GLOBALS['failed'],
	)
);
