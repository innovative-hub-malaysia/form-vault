<?php
/**
 * Sign the zip of a release: php bin/sign-release.php <folder>/form-vault-2.0.1.zip
 *
 * The same for the zip of the old folder, divi-form-vault-2.0.1.zip. GuardNgin installs Form Vault by itself, and Form
 * Vault updates itself, both only with this signature. It is the same key as for GuardNgin.
 * The private key comes only from the environment variable GUARDNGIN_SIGNING_KEY and is never printed.
 * Writes <zip>.sig next to the zip.
 *
 * What is signed: a first line of its own, so that a signature of GuardNgin or of the other folder never passes, the
 * version, so that an old zip cannot come back as a new one, and the fingerprint of the zip.
 *
 * @package FormVault
 */

/** Public part of the key, the same as DFV_Updates::PUBLIC_KEY and GuardNgin_Updates::PUBLIC_KEY. */
const PUBLIC_KEY = 'MKZAOxkaoIEmvlnHNmPo6AXb8LH+hJkvQHo0mKKNn7w=';

/** Stop with a reason. */
function stop( $why ) {
	fwrite( STDERR, "Not signed: $why\n" );
	exit( 1 );
}

$secret = base64_decode( trim( (string) getenv( 'GUARDNGIN_SIGNING_KEY' ) ), true );
putenv( 'GUARDNGIN_SIGNING_KEY' );
if ( ! is_string( $secret ) || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen( $secret ) ) {
	stop( 'GUARDNGIN_SIGNING_KEY is not set, or it is not a private key.' );
}
if ( ! hash_equals( PUBLIC_KEY, base64_encode( sodium_crypto_sign_publickey_from_secretkey( $secret ) ) ) ) {
	stop( 'the websites do not know this key.' );
}
$zip  = isset( $argv[1] ) ? $argv[1] : '';
$open = new ZipArchive();
if ( ! is_file( $zip ) || true !== $open->open( $zip ) ) {
	stop( 'the zip cannot be opened.' );
}
$slug = preg_match( '~^((?:divi-)?form-vault)-[\d.]+\.zip$~D', basename( $zip ), $m ) ? $m[1] : '';
$main = (string) $open->getFromName( "$slug/$slug.php" );
$open->close();
if ( ! preg_match( '~^ \* Version:\s*([\d.]+)\s*$~m', $main, $m ) || basename( $zip ) !== $slug . '-' . $m[1] . '.zip' ) {
	stop( 'the version in the zip and its file name are not the same.' );
}
$signature = sodium_crypto_sign_detached( $slug . " release\n" . $m[1] . "\n" . hash_file( 'sha256', $zip ), $secret );
sodium_memzero( $secret );
file_put_contents( $zip . '.sig', base64_encode( $signature ) . "\n" ) || stop( 'the signature could not be written.' );
fwrite( STDOUT, "signed $zip\n" );
