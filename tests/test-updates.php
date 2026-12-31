<?php
/**
 * The signature of an update: what is installed and what is not. GitHub is a list of answers here.
 *
 * @package FormVault
 */

class_exists( 'WP_Error' ) || eval( 'class WP_Error { public $code; public $text; public function __construct( $code = "", $text = "" ) { $this->code = $code; $this->text = $text; } public function get_error_message() { return $this->text; } } function is_wp_error( $r ) { return $r instanceof WP_Error; }' );
function get_site_transient( $name ) {
	return $GLOBALS['offers'];
}
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['asked'][] = $url;
	return isset( $GLOBALS['net'][ $url ] ) ? $GLOBALS['net'][ $url ] : array( 'response' => array( 'code' => 404 ), 'body' => 'Not Found' );
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['response']['code'];
}
function wp_remote_retrieve_body( $r ) {
	return $r['body'];
}
function download_url( $url, $time = 0 ) {
	$GLOBALS['asked'][] = $url;
	if ( ! isset( $GLOBALS['net'][ $url ] ) ) {
		return new WP_Error( 'http_404', 'Not Found' );
	}
	$file = tempnam( sys_get_temp_dir(), 'fv' );
	file_put_contents( $file, $GLOBALS['net'][ $url ] );
	return $GLOBALS['got_file'] = $file;
}

$pair = sodium_crypto_sign_keypair(); // For this test only.
foreach ( array( 'New' => 'form-vault', 'Old' => 'divi-form-vault' ) as $which => $slug ) {
	eval( "class {$which}_Updates extends DFV_Updates { const PUBLIC_KEY = '" . base64_encode( sodium_crypto_sign_publickey( $pair ) ) . "'; protected static function slug() { return '$slug'; } }" );
}

/** The update of one folder. $change gets the answers of the internet before the question. */
$try = static function ( $slug, $change = null, $extra = array( 'plugin' => DFV_PLUGIN_BASENAME ), $reply = false, $version = '9.1.0' ) use ( $pair ) {
	$zip   = "https://github.com/innovative-hub-malaysia/$slug/releases/download/v9.1.0/$slug-9.1.0.zip";
	$sig   = "https://github.com/innovative-hub-malaysia/form-vault/releases/download/v9.1.0/$slug-9.1.0.zip.sig";
	$sign  = static function ( $text ) use ( $pair ) { return array( 'response' => array( 'code' => 200 ), 'body' => base64_encode( sodium_crypto_sign_detached( $text, sodium_crypto_sign_secretkey( $pair ) ) ) . "\n" ); };
	$net   = array( $zip => 'the zip', $sig => $sign( "$slug release\n9.1.0\n" . hash( 'sha256', 'the zip' ) ) );
	$offer = $zip;
	$change && $change( $net, $zip, $sig, $sign, $offer );
	$GLOBALS['net']    = $net;
	$GLOBALS['asked']  = array();
	$GLOBALS['got_file']   = '';
	$GLOBALS['offers'] = (object) array( 'response' => array( DFV_PLUGIN_BASENAME => (object) array( 'new_version' => $version ) ) );
	$is   = call_user_func( array( 'form-vault' === $slug ? 'New_Updates' : 'Old_Updates', 'download' ), $reply, $offer, null, $extra );
	clearstatcache();
	$left = $GLOBALS['got_file'] && is_file( $GLOBALS['got_file'] );
	$text = is_wp_error( $is ) ? $is->text : ( is_string( $is ) && is_file( $is ) ? 'file: ' . file_get_contents( $is ) : $is );
	$GLOBALS['got_file'] && $left && unlink( $GLOBALS['got_file'] );
	return is_wp_error( $is ) && $left ? "$text AND THE FILE IS STILL THERE" : $text;
};
$no = static function ( $why ) { return "Form Vault was not updated: $why. Nothing changed on this website."; };

foreach ( array( 'form-vault', 'divi-form-vault' ) as $slug ) {
	$other = 'form-vault' === $slug ? 'divi-form-vault' : 'form-vault';
	same( "$slug: signed, so it is installed", 'file: the zip', $try( $slug ) );
	same( "$slug: the signature is asked first, in the new repository", array( "https://github.com/innovative-hub-malaysia/form-vault/releases/download/v9.1.0/$slug-9.1.0.zip.sig", "https://github.com/innovative-hub-malaysia/$slug/releases/download/v9.1.0/$slug-9.1.0.zip" ), $GLOBALS['asked'] );
	same( "$slug: no signature", $no( 'its signature is missing' ), $try( $slug, static function ( &$net, $zip, $sig ) { unset( $net[ $sig ] ); } ) );
	same( "$slug: GitHub does not answer", $no( 'its signature is missing' ), $try( $slug, static function ( &$net, $zip, $sig ) { $net[ $sig ] = new WP_Error( 'http', 'timed out' ); } ) );
	same( "$slug: another zip", $no( 'its signature is wrong' ), $try( $slug, static function ( &$net, $zip ) { $net[ $zip ] = 'a bad zip'; } ) );
	same( "$slug: a page of GitHub in place of the signature", $no( 'its signature is wrong' ), $try( $slug, static function ( &$net, $zip, $sig ) { $net[ $sig ]['body'] = '<html>'; } ) );
	same( "$slug: nothing in it", $no( 'its signature is wrong' ), $try( $slug, static function ( &$net, $zip, $sig ) { $net[ $sig ]['body'] = ''; } ) );
	same( "$slug: signed for another version", $no( 'its signature is wrong' ), $try( $slug, static function ( &$net, $zip, $sig, $sign ) use ( $slug ) { $net[ $sig ] = $sign( "$slug release\n9.0.9\n" . hash( 'sha256', 'the zip' ) ); } ) );
	same( "$slug: signed for the other folder", $no( 'its signature is wrong' ), $try( $slug, static function ( &$net, $zip, $sig, $sign ) use ( $other ) { $net[ $sig ] = $sign( "$other release\n9.1.0\n" . hash( 'sha256', 'the zip' ) ); } ) );
	same( "$slug: signed for GuardNgin", $no( 'its signature is wrong' ), $try( $slug, static function ( &$net, $zip, $sig, $sign ) { $net[ $sig ] = $sign( "guardngin release\n9.1.0\n" . hash( 'sha256', 'the zip' ) ); } ) );
	same( "$slug: the download fails", 'Not Found', $try( $slug, static function ( &$net, $zip ) { unset( $net[ $zip ] ); } ) );
	foreach ( array( "https://github.com/innovative-hub-malaysia/$other/releases/download/v9.1.0/$other-9.1.0.zip", "https://github.com/innovative-hub-malaysia/$slug/releases/download/v9.0.9/$slug-9.0.9.zip", "https://api.github.com/repos/innovative-hub-malaysia/$slug/zipball/v9.1.0", "https://example.com/$slug/releases/download/v9.1.0/$slug-9.1.0.zip", "http://github.com/innovative-hub-malaysia/$slug/releases/download/v9.1.0/$slug-9.1.0.zip", '' ) as $bad ) {
		same( "$slug: not our zip: $bad", array( $no( 'GitHub gave no complete answer, please try again later' ), array() ), array( $try( $slug, static function ( &$net, $zip, $sig, $sign, &$offer ) use ( $bad ) { $offer = $bad; } ), $GLOBALS['asked'] ) );
	}
	same( "$slug: the repository has another owner, and the signature is still ours", 'file: the zip', $try( $slug, static function ( &$net, $zip, $sig, $sign, &$offer ) { $offer = str_replace( 'innovative-hub-malaysia', 'another-owner', $zip ); $net[ $offer ] = $net[ $zip ]; } ) );
	foreach ( array( DFV_VERSION, '2.2.0', '' ) as $v ) {
		same( "$slug: version '$v' is not newer", $no( 'the offered version is not newer' ), $try( $slug, null, array( 'plugin' => DFV_PLUGIN_BASENAME ), false, $v ) );
	}
	$file = tempnam( sys_get_temp_dir(), 'fv' );
	file_put_contents( $file, 'the zip' );
	same( "$slug: a file that another plugin has downloaded is looked at too", array( 'file: the zip', 1 ), array( $try( $slug, null, array( 'plugin' => DFV_PLUGIN_BASENAME ), $file ), count( $GLOBALS['asked'] ) ) );
	file_put_contents( $file, 'a bad zip' );
	same( "$slug: a bad one is deleted", array( $no( 'its signature is wrong' ), false ), array( $try( $slug, null, array( 'plugin' => DFV_PLUGIN_BASENAME ), $file ), is_file( $file ) ) );
}
same( 'WordPress asks us last, and says which plugin it is about', 1, substr_count( file_get_contents( DFV_PLUGIN_DIR . 'includes/class-dfv-updates.php' ), "add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), PHP_INT_MAX, 4 );" ) );
same( 'another plugin is not our business', array( false, array() ), array( $try( 'form-vault', null, array( 'plugin' => 'other/other.php' ) ), $GLOBALS['asked'] ) );
same( 'a theme, a new installation, or nothing', array( false, false, false ), array( $try( 'form-vault', null, array( 'theme' => 'x' ) ), $try( 'form-vault', null, array( 'type' => 'plugin', 'action' => 'install' ) ), $try( 'form-vault', null, null ) ) );
$stop = new WP_Error( 'x', 'stopped by another plugin' );
same( 'what another plugin has stopped stays stopped', 'stopped by another plugin', $try( 'form-vault', null, array( 'plugin' => DFV_PLUGIN_BASENAME ), $stop ) );

preg_match( "/PUBLIC_KEY = '([^']+)'/", file_get_contents( DFV_PLUGIN_DIR . 'bin/sign-release.php' ), $m );
same( 'one key for signing and for looking', $m[1], DFV_Updates::PUBLIC_KEY );
