<?php
/**
 * The old and the new folder on one website. The old one also as the real version 1.2.0 from the history of git.
 *
 * @package FormVault
 */

/** One page load in its own process. */
function site( $dir, $todo ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/site.php' ) . ' ' . escapeshellarg( $dir ) . ' ' . escapeshellarg( json_encode( $todo ) ) . ' 2>&1', $lines, $code );
	$out = json_decode( (string) end( $lines ), true );
	if ( 0 !== $code || ! is_array( $out ) || $out['errors'] ) {
		same( 'a page load without an error: ' . json_encode( $todo ), '', implode( "\n", $lines ) );
		return array_fill_keys( array( 'works', 'version', 'saves', 'status', 'notice', 'leads', 'settings', 'timer', 'url', 'menu', 'textdomain', 'update' ), null );
	}
	return $out;
}

/** The plugin of this working tree, as one of the two zips has it. */
function put_copy( $dir, $slug ) {
	$from = dirname( __DIR__ );
	mkdir( "$dir/$slug", 0777, true );
	foreach ( array( 'includes', 'lib', 'languages', 'assets', 'uninstall.php' ) as $part ) {
		exec( 'cp -R ' . escapeshellarg( "$from/$part" ) . ' ' . escapeshellarg( "$dir/$slug/" ) );
	}
	copy( "$from/form-vault.php", "$dir/$slug/$slug.php" );
}

$new  = 'form-vault/form-vault.php';
$old  = 'divi-form-vault/divi-form-vault.php';
$dir  = ABSPATH . 'copies';
$dir1 = ABSPATH . 'copies120';
put_copy( $dir, 'form-vault' );
put_copy( $dir, 'divi-form-vault' );
put_copy( $dir1, 'form-vault' );
exec( 'git -C ' . escapeshellarg( dirname( __DIR__ ) ) . ' archive --format=tar --prefix=divi-form-vault/ 3a40977 | tar -x -C ' . escapeshellarg( $dir1 ), $x, $code );
same( 'version 1.2.0 is in the history of git', true, is_file( "$dir1/$old" ) );
$twice = 'Switch off the one in the folder divi-form-vault.';

preg_match( "/DFV_VERSION', '([^']+)'/", file_get_contents( dirname( __DIR__ ) . '/includes/boot.php' ), $m );
$version = $m[1];
foreach ( array( 'both new' => $dir, 'old one is 1.2.0' => $dir1 ) as $name => $d ) {
	foreach ( array( array( $old, $new ), array( $new, $old ) ) as $order ) {
		$r = site( $d, array( 'active' => $order ) );
		same( "$name, $order[0] first: it works, alone", $order[0], $r['works'] );
		same( "$name, $order[0] first: wp-admin says it once", 1, substr_count( (string) $r['notice'], $twice ) );
		same( "$name, $order[0] first: the question of WordPress about the data", 1, substr_count( (string) $r['notice'], 'your leads stay' ) );
		same( "$name, $order[0] first: update an old version first, delete at the end", $dir === $d ? 0 : 1, preg_match( '/1\. Update .*2\. Switch off .*3\. .*4\. Delete .*1\.2\.0/s', (string) $r['notice'] ) );
		if ( $dir === $d || $new === $order[0] ) {
			same( "$name, $order[0] first: one set of hooks, timer, functions", array( 1, true, $version ), array( $r['saves'], $r['timer'], $r['status'] ) );
		}
	}
	same( "$name: new one switched on while the old one works", $old, site( $d, array( 'active' => array( $old ), 'activate' => $new ) )['works'] );
	same( "$name: old one switched on while the new one works", $new, site( $d, array( 'active' => array( $new ), 'activate' => $old ) )['works'] );
	same( "$name: both at once", $old, site( $d, array( 'active' => array(), 'activate' => array( $old, $new ) ) )['works'] );
	same( "$name: both at once, the other way", $new, site( $d, array( 'active' => array(), 'activate' => array( $new, $old ) ) )['works'] );
	$r = site( $d, array( 'active' => array( $new ) ) );
	same( "$name: old one switched off", array( $new, '', 1, true ), array( $r['works'], $r['notice'], $r['leads'], $r['timer'] ) );
	foreach ( array( false, true ) as $purge ) {
		$r = site( $d, array( 'active' => array( $new ), 'delete' => $old, 'purge' => $purge ) );
		same( "$name: old one deleted, delete all data " . ( $purge ? 'on' : 'off' ), array( 1, true ), array( $r['leads'], $r['settings'] ) );
	}
	$r = site( $d, array( 'active' => array( $old ), 'delete' => $new, 'purge' => true ) );
	same( "$name: new one deleted while the old one stays", array( 1, true ), array( $r['leads'], $r['settings'] ) );
}

$r = site( $dir, array( 'active' => array(), 'delete' => $old, 'purge' => true ) );
same( 'none is active, old one deleted: the leads stay', array( 1, true ), array( $r['leads'], $r['settings'] ) );
rename( "$dir/form-vault/form-vault.php", "$dir/form-vault/x" );
$r = site( $dir, array( 'active' => array(), 'delete' => $old, 'purge' => true ) );
same( 'the folder form-vault is there, half uploaded: the leads stay', array( 1, true ), array( $r['leads'], $r['settings'] ) );
rename( "$dir/form-vault/x", "$dir/form-vault/form-vault.php" );
$r = site( $dir, array( 'active' => array( $old, $new ), 'deactivate' => $new ) );
same( 'switching off the idle one does not stop the timer', true, $r['timer'] );

wipe( "$dir/divi-form-vault" );
$r = site( $dir, array( 'active' => array(), 'delete' => $new, 'purge' => false ) );
same( 'the last one deleted: the leads stay', array( 1, true ), array( $r['leads'], $r['settings'] ) );
$r = site( $dir, array( 'active' => array(), 'delete' => $new, 'purge' => true ) );
same( 'the last one deleted, delete all data on: a person wanted that', array( 'gone', false ), array( $r['leads'], $r['settings'] ) );
$r = site( $dir, array( 'active' => array(), 'delete' => $new, 'deleted_before' => 'another/another.php', 'purge' => true ) );
same( 'the same, together with another plugin', array( 'gone', false ), array( $r['leads'], $r['settings'] ) );

// Another plugin has Form Vault inside. The single one is deleted, with "Delete all data on uninstall" on.
$other = 'other/other.php';
put_copy( "$dir/other", 'vault' );
rename( "$dir/other/vault/vault.php", "$dir/other/vault/form-vault.php" );
file_put_contents( "$dir/$other", "<?php\nrequire_once __DIR__ . '/vault/form-vault.php';\n" );
$stay = array( 1, true );
foreach ( array(
	'switched on'                             => array( array( $other ), $other, $stay ),
	'switched on, it did not write the option' => array( array( $other ), null, $stay ),
	'switched off'                            => array( array(), $other, $stay ),
	'on, and it is the only one that works'   => array( array( $other, $new ), $other, $stay ),
	'the option names the single one itself'  => array( array(), $new, array( 'gone', false ) ),
	'the option is broken'                    => array( array(), array( 'x' ), array( 'gone', false ) ),
	'the option is empty'                     => array( array(), '', array( 'gone', false ) ),
) as $name => $one ) {
	$r = site( $dir, array( 'active' => $one[0], 'delete' => $new, 'purge' => true ) + ( null === $one[1] ? array() : array( 'home' => $one[1] ) ) );
	same( "inside another plugin, $name", $one[2], array( $r['leads'], $r['settings'] ) );
}

// The way that is written in README.md, "Inside another plugin": it loads boot.php, and there is no main file of ours.
$menu = array( '>dfv-submissions', 'dfv-submissions>dfv-submissions', 'dfv-submissions>dfv-analytics', 'dfv-submissions>dfv-settings' );
$r    = site( $dir, array( 'active' => array( $new ) ) );
same( 'alone: its own menu, address and folder for the texts', array( $menu, 'https://www.example.com/wp-content/plugins/form-vault/', 'form-vault/languages' ), array( $r['menu'], $r['url'], $r['textdomain'][1] ) );
unlink( "$dir/other/vault/form-vault.php" );
file_put_contents( "$dir/$other", "<?php\nrequire_once __DIR__ . '/vault/includes/boot.php';\n" );
$r = site( $dir, array( 'active' => array( $other ), 'parent' => 'other' ) );
same( 'boot.php inside another plugin: it works, with one set of hooks, the timer and no notice', array( $version, $version, 1, true, '', 1 ), array( $r['version'], $r['status'], $r['saves'], $r['timer'], $r['notice'], $r['leads'] ) );
same( 'boot.php: address of its files, folder for the texts', array( 'https://www.example.com/wp-content/plugins/other/vault/', 'other/vault/languages' ), array( $r['url'], $r['textdomain'][1] ) );
same( 'boot.php: the screens are in the menu of the other plugin', array( 'other>dfv-submissions', 'other>dfv-analytics', 'other>dfv-settings' ), $r['menu'] );
same( 'boot.php: no updates of its own, they come with the other plugin', array(), $r['update'] );
foreach ( array( array( $new, $other ), array( $other, $new ) ) as $order ) {
	$r = site( $dir, array( 'active' => $order ) );
	same( "boot.php and the single one, $order[0] first: one works", array( 1, $menu, $version, $new === $order[0] ? 1 : 0 ), array( $r['saves'], $r['menu'], $r['status'], count( $r['update'] ) ) );
}
foreach ( array(
	'the other one works'       => array( array( $other ), $other ),
	'it did not write the option' => array( array( $other ), null ),
	'the other one is off'      => array( array(), $other ),
) as $name => $one ) {
	$r = site( $dir, array( 'active' => $one[0], 'delete' => $new, 'purge' => true ) + ( null === $one[1] ? array() : array( 'home' => $one[1] ) ) );
	same( "boot.php, the single one is deleted, $name: the enquiries stay", $stay, array( $r['leads'], $r['settings'] ) );
}
put_copy( $dir, 'divi-form-vault' );
rename( "$dir/form-vault", "$dir1/keep" );
$r = site( $dir, array( 'active' => array(), 'delete' => $old, 'purge' => true, 'home' => $other ) );
same( 'the same for the old folder', $stay, array( $r['leads'], $r['settings'] ) );
rename( "$dir1/keep", "$dir/form-vault" );
wipe( "$dir/divi-form-vault" );
$r = site( $dir, array( 'active' => array( $new ), 'delete' => $new, 'purge' => true ) );
same( 'the one that is deleted works in this moment, and no other plugin has it: a person wanted that', array( 'gone', false ), array( $r['leads'], $r['settings'] ) );
wipe( "$dir/other" );
$r = site( $dir, array( 'active' => array(), 'delete' => $new, 'purge' => true, 'home' => $other ) );
same( 'the other plugin was deleted: a person wanted that', array( 'gone', false ), array( $r['leads'], $r['settings'] ) );

// Version 2.0.0 in the old folder and this one, both deleted in one request. The class of the first one stays loaded.
$dir2 = ABSPATH . 'copies200';
foreach ( array(
	'2.0.0 first, a person wanted that'                       => array( array( $old, $new ), array(), array( 'gone', false, false ) ),
	'this one first, a person wanted that'                    => array( array( $new, $old ), array(), array( 'gone', false, false ) ),
	'2.0.0 first, another plugin that is off has it inside'   => array( array( $old, $new ), array( 'home' => $other ), array( 1, true, false ) ),
	'2.0.0 works while both are deleted, a person wanted that' => array( array( $old, $new ), array( 'active' => array( $old ) ), array( 'gone', false, false ) ),
) as $name => $one ) {
	put_copy( $dir2, 'form-vault' );
	exec( 'git -C ' . escapeshellarg( dirname( __DIR__ ) ) . ' archive --format=tar --prefix=divi-form-vault/ 4299fb4 | tar -x -C ' . escapeshellarg( $dir2 ) );
	rename( "$dir2/divi-form-vault/form-vault.php", "$dir2/$old" );
	mkdir( "$dir2/other" );
	touch( "$dir2/$other" );
	$r = site( $dir2, $one[1] + array( 'active' => array(), 'delete' => $one[0], 'purge' => true ) );
	same( "both deleted at once, $name", $one[2], array( $r['leads'], $r['settings'], $r['timer'] ) );
	wipe( $dir2 );
}

// GitHub does not answer the question for the latest release: no update then. The source archive of a tag or a branch
// has another main file than an old website.
put_copy( $dir, 'divi-form-vault' );
foreach ( array( 'divi-form-vault', 'form-vault' ) as $slug ) {
	$want = array( 'release' => "https://github.com/innovative-hub-malaysia/$slug/releases/download/v9.0.0/$slug-9.0.0.zip", 'no asset' => '', 'only tags' => '', 'only branch' => '' );
	foreach ( $want as $github => $package ) {
		same( "$slug, GitHub: $github", $package, site( $dir, array( 'active' => array( "$slug/$slug.php" ), 'github' => $github ) )['update'][0][5] );
	}
}
same( 'version 1.2.0 does take the archive of the tag', 'https://api.github.com/repos/innovative-hub-malaysia/divi-form-vault/zipball/v9.0.0', site( $dir1, array( 'active' => array( $old ), 'github' => 'only tags' ) )['update'][0][5] );

// A folder with another name keeps the updates of its main file.
rename( "$dir1/divi-form-vault", "$dir1/away" );
put_copy( $dir1, 'divi-form-vault' );
rename( "$dir1/divi-form-vault", "$dir1/divi-form-vault-1" );
same( 'folder divi-form-vault-1', array( 'divi-form-vault', 'divi-form-vault' ), array_slice( (array) site( $dir1, array( 'active' => array( 'divi-form-vault-1/divi-form-vault.php' ) ) )['update'][0], 0, 2 ) );
