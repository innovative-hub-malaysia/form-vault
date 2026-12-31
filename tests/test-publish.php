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
$pair = sodium_crypto_sign_keypair(); // For this test only.
$env  = array(
	'GUARDNGIN_SIGNING_KEY' => base64_encode( sodium_crypto_sign_secretkey( $pair ) ),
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
$new = static function () use ( $sh, $box, $pair ) {
	$sh( 'rm -rf source github' );
	$r    = $sh( 'git clone -q --no-tags ' . escapeshellarg( dirname( __DIR__ ) ) . ' source' );
	$sign = "$box/source/bin/sign-release.php";
	file_put_contents( $sign, preg_replace( "~(const PUBLIC_KEY = ')[^']+~", '${1}' . base64_encode( sodium_crypto_sign_publickey( $pair ) ), file_get_contents( $sign ), 1, $n ) );
	$n && $sh( 'git -C source commit -qam key' );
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
/** Are both files .sig in the new repository, each good for the zip that is there, and has the old repository none? */
$signed = static function () use ( $box, $pair ) {
	$good = array();
	foreach ( array( 'divi-form-vault', 'form-vault' ) as $slug ) {
		$zip = glob( "$box/github/$slug/assets/$slug-*.zip" );
		$sig = $zip ? "$box/github/form-vault/assets/" . basename( $zip[0] ) . '.sig' : '';
		if ( ! is_file( $sig ) || ! preg_match( '~-([\d.]+)\.zip$~', $zip[0], $m ) || ! sodium_crypto_sign_verify_detached( base64_decode( file_get_contents( $sig ) ), "$slug release\n$m[1]\n" . hash_file( 'sha256', $zip[0] ), sodium_crypto_sign_publickey( $pair ) ) ) {
			return false;
		}
		$good[] = $sig;
	}
	return glob( "$box/github/*/assets/*.sig" ) === $good;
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
same( 'both zips are signed in the new repository, the old repository has only its zip', array( true, 1 ), array( $signed(), count( glob( "$box/github/divi-form-vault/assets/*" ) ) ) );
same( 'the key is not printed', false, strpos( $r[1], $env['GUARDNGIN_SIGNING_KEY'] ) );
same( 'the new one first', array( 'release create form-vault', 'release create divi-form-vault' ), $log() );
$r = $publish();
same( 'again: nothing changes', array( '', $all, array() ), array( $r[0] ? $r[1] : '', $there(), $log() ) );

$sig       = glob( "$box/github/form-vault/assets/form-*.sig" )[0];
$old       = glob( "$box/github/form-vault/assets/divi-*.sig" )[0];
$new_draft = json_decode( file_get_contents( "$box/github/form-vault/release.json" ), true );
// gh sends the files at the same time, and the small ones are there first.
$zip = glob( "$box/github/form-vault/assets/*.zip" )[0];
foreach ( array( 'both signatures' => array( $zip ), 'one signature' => array( $zip, $old ), 'the other signature' => array( $zip, $sig ) ) as $name => $gone ) {
	file_put_contents( "$box/github/form-vault/release.json", json_encode( array( 'draft' => true ) + $new_draft ) );
	array_map( 'unlink', $gone );
	$r = $publish();
	same( "a draft with $name and no zip gets the rest", array( '', true, $all, array( 'release upload form-vault', 'release edit form-vault' ) ), array( $r[0] ? $r[1] : '', $signed(), $there(), $log() ) );
}
$good = file_get_contents( $zip );
unlink( $zip );
$r = $publish();
same( 'a public Release without its zip: stop', array( 1, true, array() ), array( $r[0], false !== strpos( $r[1], 'does not have the file' ), $log() ) );
file_put_contents( $zip, $good );
// A file twice in the zip: unzip can show the good one, WordPress takes the last one.
$z = new ZipArchive();
$z->open( $zip );
$z->addFromString( 'form-vault/readme.tx2', 'x' );
$z->close();
file_put_contents( $zip, str_replace( 'form-vault/readme.tx2', 'form-vault/readme.txt', file_get_contents( $zip ) ) );
$r = $publish();
same( 'a file twice in the zip: stop', array( 1, true, array() ), array( $r[0], false !== strpos( $r[1], 'a file in it twice' ), $log() ) );
file_put_contents( $zip, $good );
$sh( 'git -C source config tar.umask 0077 && git -C source config core.autocrlf true' );
$r = $publish();
same( 'another computer with other settings of git: the same zips', array( '', $all, array() ), array( $r[0] ? $r[1] : '', $there(), $log() ) );
$sh( 'cp source/build/form-vault-*.zip other.zip' );
same( 'bit by bit', md5( $good ), md5_file( "$box/other.zip" ) );
$sh( 'git -C source config --unset tar.umask; git -C source config --unset core.autocrlf' );

// Without the signature of the old zip, as 2.2.0.
$old = glob( "$box/github/form-vault/assets/divi-*.sig" )[0];
unlink( $old );
$r = $publish();
same( 'a Release without the signature of the old zip gets it', array( '', true, array( 'release upload form-vault' ) ), array( $r[0] ? $r[1] : '', $signed(), $log() ) );
// A Release from before the signatures, as 2.0.0: it gets them for the zips that are there. A build from before 2.3.0 has
// other times in it, so the signature of a new build would be wrong.
$sig = glob( "$box/github/form-vault/assets/form-*.sig" )[0];
foreach ( array( 'form-vault', 'divi-form-vault' ) as $slug ) {
	$zip = glob( "$box/github/$slug/assets/$slug-*.zip" )[0];
	$was = md5_file( $zip );
	$sh( 'rm -rf again && mkdir again && cd again && unzip -q ' . escapeshellarg( $zip ) . ' && touch ' . "$slug/readme.txt" . ' && rm ' . escapeshellarg( $zip ) . ' && zip -qrX ' . escapeshellarg( $zip ) . " $slug" );
	same( "$slug: a zip with other times is another one", false, md5_file( $zip ) === $was );
}
unlink( $sig );
unlink( $old );
$r = $publish();
same( 'a Release without a signature gets both', array( '', true, array( 'release upload form-vault' ) ), array( $r[0] ? $r[1] : '', $signed(), $log() ) );
$new_draft = json_decode( file_get_contents( "$box/github/form-vault/release.json" ), true );
file_put_contents( "$box/github/form-vault/release.json", json_encode( array( 'draft' => true ) + $new_draft ) );
unlink( $sig );
$r = $publish();
same( 'a draft without a signature gets it before it is published', array( '', true, $all, array( 'release upload form-vault', 'release edit form-vault' ) ), array( $r[0] ? $r[1] : '', $signed(), $there(), $log() ) );
foreach ( array( $sig, $old ) as $one ) {
	$good = file_get_contents( $one );
	file_put_contents( $one, base64_encode( str_repeat( 'x', 64 ) ) );
	$r = $publish();
	same( 'a wrong signature: stop, ' . substr( basename( $one ), 0, 4 ), array( 1, true, array() ), array( $r[0], false !== strpos( $r[1], 'wrong signature' ), $log() ) );
	file_put_contents( $one, $good );
}

// Without the key, or with another one, nothing is published.
foreach ( array( 'no key' => '', 'another key' => base64_encode( sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ) ) ) as $name => $key ) {
	$new();
	$r = $sh( 'GUARDNGIN_SIGNING_KEY=' . escapeshellarg( $key ) . ' bash source/bin/build-release.sh --publish' );
	same( "$name: stop, nothing is pushed", array( 1, array(), array( 0, '', 0 ), array( 0, '', 0 ) ), array_merge( array( $r[0], $log() ), array_values( $there() ) ) );
}

// The first run stops after the Release in the new repository.
$new();
file_put_contents( "$box/github/fail", 'release create divi-form-vault' );
$r = $publish();
same( 'it stops in the middle', array( 1, array( 1, 'public', 1 ), array( 1, 'draft', 0 ) ), array( $r[0], $there()['form-vault'], $there()['divi-form-vault'] ) );
unlink( "$box/github/fail" );
$log();
sleep( 2 ); // The second run builds the old zip again, some time later. Its signature is public already.
$draft = json_decode( file_get_contents( "$box/github/divi-form-vault/release.json" ), true );
unlink( "$box/github/divi-form-vault/release.json" );
$r = $publish();
same( 'the second run finishes in the old repository, and the signatures are right', array( '', $all, array( 'release create divi-form-vault' ), true ), array( $r[0] ? $r[1] : '', $there(), $log(), $signed() ) );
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
