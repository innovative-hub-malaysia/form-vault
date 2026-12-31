<?php
/**
 * The two zips of bin/build-release.sh, built from the last commit.
 *
 * @package FormVault
 */

function_exists( 'site' ) || require __DIR__ . '/test-copies.php';

$out = ABSPATH . 'zips';
exec( 'bash ' . escapeshellarg( dirname( __DIR__ ) . '/bin/build-release.sh' ) . ' --out ' . escapeshellarg( $out ) . ' 2>&1', $lines, $code );
same( 'the build works', '', $code ? implode( "\n", $lines ) : '' );
$code = array();
foreach ( array( 'form-vault', 'divi-form-vault' ) as $slug ) {
	$path = glob( "$out/$slug-*.zip" );
	$path = $path ? $path[0] : '';
	$zip  = new ZipArchive();
	same( "$slug: zip", true, true === $zip->open( $path ) );
	$names = array();
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$names[] = $zip->getNameIndex( $i );
	}
	same( "$slug: one folder", array(), array_values( preg_grep( "~^$slug/~", $names, PREG_GREP_INVERT ) ) );
	same( "$slug: its main file and not the other one", array( "$slug/$slug.php" ), array_values( preg_grep( '~/(divi-)?form-vault\.php$~', $names ) ) );
	same( "$slug: no tests, no build tools", array(), array_values( preg_grep( '~/(tests|bin|build)/|QA-CHECKLIST|\.git(attributes|ignore)$~', $names ) ) );
	$plugins = ABSPATH . "unpacked-$slug";
	$zip->extractTo( $plugins );
	$zip->close();
	$main = (string) file_get_contents( "$plugins/$slug/$slug.php" );
	preg_match_all( '/^ \* ([A-Z][\w ]+):\s+(.+)$/m', $main, $m );
	$head = array_combine( $m[1], $m[2] );
	same( "$slug: header", array( 'Form Vault', "https://github.com/innovative-hub-malaysia/$slug/", 'form-vault', '5.8', '7.4' ), array( $head['Plugin Name'], $head['Update URI'], $head['Text Domain'], $head['Requires at least'], $head['Requires PHP'] ) );
	same( "$slug: short description without a name of a builder in the title", true, strlen( $head['Description'] ) <= 200 );
	preg_match( '/-([\d.]+)\.zip$/', $path, $v );
	same( "$slug: version", $head['Version'], $v[1] );

	$r = site( $plugins, array( 'active' => array( "$slug/$slug.php" ) ) );
	same( "$slug: works, no notice, the old lead is there", array( "$slug/$slug.php", $v[1], 1, '', 1 ), array( $r['works'], $r['version'], $r['saves'], $r['notice'], $r['leads'] ) );
	same( "$slug: texts", array( 'form-vault', "$slug/languages" ), $r['textdomain'] );
	same( "$slug: folder for the texts is there", true, is_dir( "$plugins/$slug/languages" ) );
	$u = $r['update'][0];
	same( "$slug: one place for updates", array( 1, $slug, $slug, "$slug/$slug.php", true ), array( count( $r['update'] ), $u[0], $u[1], $u[2], $u[4] ) );
	$takes = array();
	foreach ( array( 'form-vault-2.0.1.zip', 'divi-form-vault-2.0.1.zip', 'Source code (zip)', 'form-vault-2.0.1.zip.sig' ) as $name ) {
		if ( preg_match( $u[3], $name ) ) {
			$takes[] = $name;
		}
	}
	same( "$slug: takes only its own zip", array( "$slug-2.0.1.zip" ), $takes );

	$code[ $slug ] = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$plugins/$slug", FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		$code[ $slug ][ str_replace( "$plugins/$slug", '', $f->getPathname() ) ] = md5_file( $f->getPathname() );
	}
	unset( $code[ $slug ][ "/$slug.php" ] );
	ksort( $code[ $slug ] );
	$code[ $slug ]['main'] = md5( str_replace( "/$slug/\n", "/X/\n", $main ) );
}
same( 'one code in both', $code['form-vault'], $code['divi-form-vault'] );
