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

// Version 1.2.0 takes the source archive of the tag when GitHub does not answer the question for the latest release. So
// the tag in the old repository is a commit with exactly the files of the old zip. GitHub puts them in a folder like this.
$commit = preg_match( '/^tag for divi-form-vault: ([0-9a-f]{40})$/m', implode( "\n", $lines ), $m ) ? $m[1] : '';
$git    = 'git -C ' . escapeshellarg( dirname( __DIR__ ) );
$box    = ABSPATH . 'github';
$folder = 'innovative-hub-malaysia-divi-form-vault-' . substr( $commit, 0, 7 );
mkdir( $box );
exec( "$git archive --format=tar --prefix=$folder/ $commit | tar -x -C " . escapeshellarg( $box ) );
exec( 'diff -r ' . escapeshellarg( "$box/$folder" ) . ' ' . escapeshellarg( ABSPATH . 'unpacked-divi-form-vault/divi-form-vault' ) . ' 2>&1', $diff, $differs );
same( 'tag of the old repository: exactly the files of the zip', array( 0, array() ), array( $differs, $diff ) );
same( 'it is on no branch', array(), array_filter( explode( "\n", (string) shell_exec( "$git branch -a --contains $commit" ) ) ) );
same( 'the same commit when it is built again', 1, substr_count( (string) shell_exec( 'bash ' . escapeshellarg( dirname( __DIR__ ) . '/bin/build-release.sh' ) . ' --out ' . escapeshellarg( $out ) ), $commit ?: 'none' ) );
// 1.2.0 itself gives the folder its right name after the download.
rename( "$box/$folder", "$box/divi-form-vault" );
$r = site( $box, array( 'active' => array( 'divi-form-vault/divi-form-vault.php' ) ) );
same( 'it works in the old folder, with the old lead', array( 'divi-form-vault/divi-form-vault.php', 1, 1 ), array( $r['works'], $r['saves'], $r['leads'] ) );

same( 'one code in both', $code['form-vault'], $code['divi-form-vault'] );
