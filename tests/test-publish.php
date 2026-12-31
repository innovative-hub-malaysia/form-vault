<?php
/**
 * bin/build-release.sh --publish, from the last commit, with two repositories on this computer and a program gh that
 * writes files. Git may use no network here.
 *
 * @package FormVault
 */

$box = ABSPATH . 'publish';
mkdir( "$box/bin", 0777, true );
file_put_contents( "$box/bin/gh", "#!/bin/sh\nexec " . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fake-gh.php' ) . ' "$@"' . "\n" );
chmod( "$box/bin/gh", 0755 );
$env = array(
	'PATH'                => "$box/bin:" . getenv( 'PATH' ),
	'HOME'                => $box,
	'TMPDIR'              => $box,
	'FAKE_GH'             => "$box/github",
	'GIT_CONFIG_NOSYSTEM' => '1',
	'GIT_CONFIG_GLOBAL'   => '/dev/null',
	'GIT_CONFIG_COUNT'    => '3',
	'GIT_CONFIG_KEY_0'    => "url.$box/github/.insteadOf",
	'GIT_CONFIG_VALUE_0'  => 'https://github.com/innovative-hub-malaysia/',
	'GIT_CONFIG_KEY_1'    => 'protocol.allow',
	'GIT_CONFIG_VALUE_1'  => 'never',
	'GIT_CONFIG_KEY_2'    => 'protocol.file.allow',
	'GIT_CONFIG_VALUE_2'  => 'always',
	'GIT_AUTHOR_NAME'     => 'Test',
	'GIT_AUTHOR_EMAIL'    => 'test@example.com',
	'GIT_COMMITTER_NAME'  => 'Test',
	'GIT_COMMITTER_EMAIL' => 'test@example.com',
);

/** Run a command with these programs and settings. Returns the exit code and what it printed. */
$sh = static function ( $command ) use ( $env, $box ) {
	$p = proc_open( "$command 2>&1", array( 1 => array( 'pipe', 'w' ) ), $pipes, $box, $env );
	$t = stream_get_contents( $pipes[1] );
	$code = proc_close( $p );
	clearstatcache(); // The command may have deleted a file that PHP still remembers.
	return array( $code, $t );
};

/** A new computer with the source code, and two repositories on GitHub without a Release. */
$new = static function () use ( $sh, $box ) {
	$sh( 'rm -rf source github' );
	$r = $sh( 'git clone -q --no-tags ' . escapeshellarg( dirname( __DIR__ ) ) . ' source' );
	foreach ( array( 'form-vault', 'divi-form-vault' ) as $slug ) {
		mkdir( "$box/github/$slug/assets", 0777, true );
		$sh( "git init -q --bare github/$slug.git" );
	}
	return $r;
};
$publish = static function () use ( $sh ) { return $sh( 'bash source/bin/build-release.sh --publish' ); };

/** What is on GitHub: for each repository the number of tags, and "draft" or "public" with the files. */
$there = static function () use ( $sh, $box ) {
	$out = array();
	foreach ( array( 'form-vault', 'divi-form-vault' ) as $slug ) {
		$r            = is_file( "$box/github/$slug/release.json" ) ? json_decode( file_get_contents( "$box/github/$slug/release.json" ), true ) : null;
		$out[ $slug ] = array( substr_count( $sh( "git -C github/$slug.git tag" )[1], "\n" ), $r ? ( $r['draft'] ? 'draft' : 'public' ) : '', count( glob( "$box/github/$slug/assets/$slug-*.zip" ) ) );
	}
	return $out;
};
$log = static function () use ( $box ) {
	$t = is_file( "$box/github/log" ) ? file( "$box/github/log", FILE_IGNORE_NEW_LINES ) : array();
	is_file( "$box/github/log" ) && unlink( "$box/github/log" );
	return $t;
};
$all = array( 'form-vault' => array( 1, 'public', 1 ), 'divi-form-vault' => array( 1, 'public', 1 ) );

same( 'publish: a copy of the source code', array( 0, '' ), $new() );
$r = $publish();
same( 'publish: one Release in each repository', array( '', $all ), array( $r[0] ? $r[1] : '', $there() ) );
same( 'the new one first', array( 'release create form-vault', 'release create divi-form-vault' ), $log() );
$r = $publish();
same( 'again: nothing changes', array( '', $all, array() ), array( $r[0] ? $r[1] : '', $there(), $log() ) );

// The first run stops after the Release in the new repository.
$new();
file_put_contents( "$box/github/fail", 'release create divi-form-vault' );
$r = $publish();
same( 'it stops in the middle', array( 1, array( 1, 'public', 1 ), array( 1, 'draft', 0 ) ), array( $r[0], $there()['form-vault'], $there()['divi-form-vault'] ) );
unlink( "$box/github/fail" );
$log();
$draft = json_decode( file_get_contents( "$box/github/divi-form-vault/release.json" ), true );
unlink( "$box/github/divi-form-vault/release.json" );
$r = $publish();
same( 'the second run finishes in the old repository', array( '', $all, array( 'release create divi-form-vault' ) ), array( $r[0] ? $r[1] : '', $there(), $log() ) );
file_put_contents( "$box/github/divi-form-vault/release.json", json_encode( $draft ) );
unlink( glob( "$box/github/divi-form-vault/assets/*.zip" )[0] );
$r = $publish();
same( 'a draft without the zip gets it and is published', array( '', $all, array( 'release upload divi-form-vault', 'release edit divi-form-vault' ) ), array( $r[0] ? $r[1] : '', $there(), $log() ) );
file_put_contents( "$box/github/divi-form-vault/release.json", json_encode( $draft ) );
$r = $publish();
same( 'a draft with the zip is published', array( '', $all, array( 'release edit divi-form-vault' ) ), array( $r[0] ? $r[1] : '', $there(), $log() ) );

file_put_contents( "$box/github/divi-form-vault/release.json", json_encode( $draft ) );
file_put_contents( "$box/github/fail", 'release view divi-form-vault' );
$r = $publish();
same( 'GitHub does not say what is in a draft: stop', array( 1, array() ), array( $r[0], $log() ) );
$zip  = glob( "$box/github/form-vault/assets/*.zip" )[0];
$good = file_get_contents( $zip );
$new();
file_put_contents( "$box/github/fail", 'release list divi-form-vault' );
$r = $publish();
same( 'GitHub does not say if there is a Release: stop, nothing is pushed', array( 1, array(), array( 0, '', 0 ), array( 0, '', 0 ) ), array_merge( array( $r[0], $log() ), array_values( $there() ) ) );

// An existing Release with something else in it.
foreach ( array( 'another file' => 'extra.txt', 'a changed file' => 'form-vault/readme.txt' ) as $name => $file ) {
	$new();
	file_put_contents( $zip, $good );
	$z = new ZipArchive();
	$z->open( $zip );
	$z->addFromString( $file, 'x' );
	$z->close();
	file_put_contents( "$box/github/form-vault/release.json", json_encode( array( 'draft' => false ) + $draft ) );
	$r = $publish();
	same( "an existing Release with $name: stop, nothing is pushed", array( 1, true, array(), 0, 0 ), array( $r[0], false !== strpos( $r[1], 'another zip' ), $log(), $there()['form-vault'][0], $there()['divi-form-vault'][0] ) );
}
file_put_contents( $zip, $good );
file_put_contents( dirname( $zip ) . '/divi-form-vault-9.zip', 'x' );
$r = $publish();
same( 'an existing Release with a second file: stop', array( 1, array() ), array( $r[0], $log() ) );
array_map( 'unlink', glob( dirname( $zip ) . '/*' ) );
$r = $publish();
same( 'an existing Release without the zip: stop', array( 1, array() ), array( $r[0], $log() ) );

// The tag on this computer is from another commit.
foreach ( array( 'git tag', 'git tag -a -m x' ) as $tag ) {
	$new();
	$sh( "cd source && $tag " . $draft['tag'] . ' HEAD~1' );
	$r = $publish();
	same( "$tag on another commit: stop, nothing is pushed", array( 1, true, array( 0, '', 0 ), array( 0, '', 0 ) ), array_merge( array( $r[0], false !== strpos( $r[1], 'not the last commit' ) ), array_values( $there() ) ) );
	$sh( "cd source && $tag -f " . $draft['tag'] );
	$r = $publish();
	same( "$tag on the last commit: go on", array( '', $all ), array( $r[0] ? $r[1] : '', $there() ) );
}
