<?php
/**
 * The program gh for test-publish.php: the Releases are files in the folder $FAKE_GH, nothing goes to GitHub.
 *
 *   <folder>/<repository>/release.json   {"tag":..., "draft":...}, when there is a Release
 *   <folder>/<repository>/assets/        its files
 *   <folder>/fail                        text: the command that has to fail, for example "release create divi-form-vault"
 *   <folder>/log                         what was changed
 *
 * It knows only the calls of bin/build-release.sh and fails on everything else.
 *
 * @package FormVault
 */

$dir  = getenv( 'FAKE_GH' );
$args = array_slice( $argv, 1 );

function stop( $text ) {
	fwrite( STDERR, "fake gh: $text\n" );
	exit( 1 );
}

/** The value after an option. */
function option( $name ) {
	global $args;
	$at = array_search( $name, $args, true );
	return false === $at ? null : $args[ $at + 1 ];
}

if ( 'api' === $args[0] ) {
	preg_match( '~^repos/innovative-hub-malaysia/([\w-]+)$~', $args[1], $m ) && '.name' === option( '--jq' ) || stop( 'unknown question' );
	exit( "$m[1]\n" );
}
$what = "$args[0] $args[1]";
$repo = basename( (string) option( '--repo' ) );
$home = "$dir/$repo";
is_dir( "$home/assets" ) || stop( "no repository $repo" );
$release = is_file( "$home/release.json" ) ? json_decode( file_get_contents( "$home/release.json" ), true ) : null;
$fails   = is_file( "$dir/fail" ) && trim( file_get_contents( "$dir/fail" ) ) === "$what $repo";
$files   = array_map( 'basename', glob( "$home/assets/*" ) );
if ( 'release list' === $what ) {
	$fails && stop( 'no answer' );
	exit( $release && strpos( option( '--jq' ), '"' . $release['tag'] . '"' ) ? ( $release['draft'] ? "true\n" : "false\n" ) : '' );
}
$tag = $args[2];
if ( 'release create' !== $what ) {
	$release && $release['tag'] === $tag || stop( 'release not found' );
}
switch ( $what ) {
	case 'release view':
		$fails && stop( 'no answer' );
		'assets' === option( '--json' ) && '.assets[].name' === option( '--jq' ) || stop( 'unknown question' );
		exit( $files ? implode( "\n", $files ) . "\n" : '' );
	case 'release download':
		in_array( option( '--pattern' ), $files, true ) || stop( 'no assets match the file pattern' );
		is_dir( option( '--dir' ) ) || mkdir( option( '--dir' ), 0777, true );
		copy( "$home/assets/" . option( '--pattern' ), option( '--dir' ) . '/' . option( '--pattern' ) );
		exit( 0 );
	case 'release create':
		$release && stop( 'a release with the same tag name already exists' );
		exec( 'git -C ' . escapeshellarg( "$home.git" ) . ' rev-parse -q --verify ' . escapeshellarg( "refs/tags/$tag" ), $out, $code );
		$code && stop( 'tag does not exist' );
		if ( $fails ) {
			// A connection that breaks in the upload leaves a draft without the file.
			file_put_contents( "$home/release.json", json_encode( array( 'tag' => $tag, 'draft' => true ) ) );
			stop( 'connection lost' );
		}
		// Files come before the options.
		for ( $n = 3; '-' !== $args[ $n ][0]; $n++ ) {
			copy( $args[ $n ], "$home/assets/" . basename( $args[ $n ] ) ) || stop( 'no file' );
		}
		$release = array( 'tag' => $tag, 'draft' => false );
		break;
	case 'release upload':
		for ( $n = 3; '-' !== $args[ $n ][0]; $n++ ) {
			in_array( basename( $args[ $n ] ), $files, true ) && stop( 'the file is there already' );
			copy( $args[ $n ], "$home/assets/" . basename( $args[ $n ] ) ) || stop( 'no file' );
		}
		break;
	case 'release edit':
		in_array( '--draft=false', $args, true ) || stop( 'unknown change' );
		$release['draft'] = false;
		break;
	default:
		stop( "unknown command $what" );
}
file_put_contents( "$home/release.json", json_encode( $release ) );
file_put_contents( "$dir/log", "$what $repo\n", FILE_APPEND );
