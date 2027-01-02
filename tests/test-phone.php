<?php
/**
 * A phone number with a country code in a Divi form. All numbers are invented.
 *
 * @package FormVault
 */

function_exists( 'divi_field' ) || require __DIR__ . '/test-upload.php';

function get_locale() {
	return $GLOBALS['locale'];
}

class Phone_For_Test extends DFV_Phone {
	public static function next_page() {
		self::$done = array();
		$_POST      = array();
	}
	public static function first_for_test( $id ) {
		return implode( ' ', self::first( $id ) );
	}
	public static function list_for_test() {
		return self::countries();
	}
}

group( 'Phone: the whole number', static function () {
	$n = 0;
	foreach ( array(
		// Inside the country.
		array( 'MY', '12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '012-345 6789', '+60 12-345 6789 (Malaysia)' ),
		array( 'MY', '0123456789', '+60 123456789 (Malaysia)' ),
		array( 'MY', '(012) 345 6789', '+60 (12) 345 6789 (Malaysia)' ),
		array( 'MY', '(0)12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', ' 0 12 345 6789 ', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '０１２３４５６７８９', '+60 123456789 (Malaysia)' ),
		array( 'SG', '8123 4567', '+65 8123 4567 (Singapore)' ),
		array( 'US', '(415) 555-0123', '+1 (415) 555-0123 (United States)' ),
		array( 'BS', '242 359 1234', '+1 242 359 1234 (Bahamas)' ),
		// Italy keeps its 0, and who does not know it gets the number as it was written.
		array( 'IT', '06 1234 5678', '+39 06 1234 5678 (Italy)' ),
		array( 'CI', '07 12 34 56 78', "+225 07 12 34 56 78 (Côte d'Ivoire)" ),
		// Another first digit than 0.
		array( 'RU', '8 (916) 123-45-67', '+7 (916) 123-45-67 (Russia)' ),
		array( 'RU', '812 123 45 67', '+7 812 123 45 67 (Russia)' ),
		array( 'HU', '06 30 123 4567', '+36 30 123 4567 (Hungary)' ),
		array( 'HU', '30 123 4567', '+36 30 123 4567 (Hungary)' ),
		// With a country code.
		array( 'MY', '+60 12-345 6789', '+60 12-345 6789 (Malaysia)' ),
		array( 'MY', '+60123456789', '+60 123456789 (Malaysia)' ),
		array( 'MY', '+60 (0)12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '+60 012-345 6789', '+60 12-345 6789 (Malaysia)' ),
		array( 'MY', '(+60) 12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '＋60 12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '0060 12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '0060123456789', '+60 123456789 (Malaysia)' ),
		array( 'MY', '+65 8123 4567', '+65 8123 4567 (Singapore)' ),
		array( 'MY', '006581234567', '+65 81234567 (Singapore)' ),
		array( 'MY', '+39 06 1234 5678', '+39 06 1234 5678' ), // Italy or the Vatican.
		array( 'IT', '+39 06 1234 5678', '+39 06 1234 5678 (Italy)' ),
		array( 'MY', '+44 (0)20 7946 0123', '+44 20 7946 0123' ), // England or Jersey.
		array( 'GB', '+44 (0)20 7946 0123', '+44 20 7946 0123 (United Kingdom)' ),
		array( 'MY', '+1 416 555 0123', '+1 416 555 0123' ), // Canada or the USA.
		array( 'CA', '+1 416 555 0123', '+1 416 555 0123 (Canada)' ),
		array( 'MY', '001 416 555 0123', '+1 416 555 0123' ),
		array( 'SG', '001 60 12 345 6789', '001 60 12 345 6789' ), // So does Singapore begin a call to Malaysia.
		array( 'AU', '0011 60 12 345 6789', '0011 60 12 345 6789' ),
		array( 'MY', '+999 123', '+999 123' ),
		// The code without a plus.
		array( 'MY', '60123456789', '+60 123456789 (Malaysia)' ),
		array( 'MY', '60 12-345 6789', '+60 12-345 6789 (Malaysia)' ),
		array( 'MY', '60 012-345 6789', '+60 12-345 6789 (Malaysia)' ),
		array( 'SG', '65 8123 4567', '+65 8123 4567 (Singapore)' ),
		array( 'US', '1 415 555 0123', '+1 415 555 0123 (United States)' ),
		array( 'IN', '91 98765 43210', '+91 98765 43210 (India)' ),
		array( 'CN', '8613812345678', '+86 13812345678 (China)' ),
		// Not the code: numbers that begin with the same digits.
		array( 'SG', '6512 3456', '+65 6512 3456 (Singapore)' ),
		array( 'IN', '9123456789', '+91 9123456789 (India)' ),
		// Not sure: as it was written, and the country beside it.
		array( 'MY', '6041234567', '6041234567 (Malaysia, +60)' ),
		array( 'SG', '6512 3456 / 9123 4567', '6512 3456 / 9123 4567 (Singapore, +65)' ),
		array( 'MY', 'HP: 012-345 6789', 'HP: 012-345 6789 (Malaysia, +60)' ),
		array( 'MY', 'IHTEST', 'IHTEST (Malaysia, +60)' ),
		array( 'MY', '٠١٢٣', '٠١٢٣ (Malaysia, +60)' ),
		// Too short or too long for the country.
		array( 'MY', '0812-3456-7890', '0812-3456-7890 (Malaysia, +60)' ), // From Indonesia.
		array( 'MY', '0 8123 4567 890', '0 8123 4567 890 (Malaysia, +60)' ),
		array( 'MY', '345 6789', '345 6789 (Malaysia, +60)' ),
		array( 'MY', '012-345 6789 / 013-222 3333', '012-345 6789 / 013-222 3333 (Malaysia, +60)' ),
		array( 'MY', '012-345 6789 ext 12', '012-345 6789 ext 12 (Malaysia, +60)' ),
		array( 'SG', '012-345 6789', '012-345 6789 (Singapore, +65)' ),
		array( 'SG', '1800 123 4567', '1800 123 4567 (Singapore, +65)' ),
		// The shortest and the longest real ones, mobile and landline.
		array( 'MY', '011-1234 5678', '+60 11-1234 5678 (Malaysia)' ),
		array( 'MY', '03-3123 4567', '+60 3-3123 4567 (Malaysia)' ),
		array( 'MY', '088-123 456', '+60 88-123 456 (Malaysia)' ),
		array( 'MY', '1300 88 1234', '+60 1300 88 1234 (Malaysia)' ),
		array( 'SG', '6123 4567', '+65 6123 4567 (Singapore)' ),
		array( 'ID', '0812-3456-7890', '+62 812-3456-7890 (Indonesia)' ),
		array( 'ID', '0812-3456-78901', '+62 812-3456-78901 (Indonesia)' ),
		array( 'ID', '0811 123 456', '+62 811 123 456 (Indonesia)' ),
		array( 'ID', '021 1234 5678', '+62 21 1234 5678 (Indonesia)' ),
		array( 'ID', '0622 12345', '+62 622 12345 (Indonesia)' ),
		array( 'TH', '081 234 5678', '+66 81 234 5678 (Thailand)' ),
		array( 'TH', '02 123 4567', '+66 2 123 4567 (Thailand)' ),
		array( 'TH', '053 123 456', '+66 53 123 456 (Thailand)' ),
		array( 'BN', '712 3456', '+673 712 3456 (Brunei)' ),
		array( 'BN', '212 3456', '+673 212 3456 (Brunei)' ),
		// 011 is how the USA and Canada begin a call to another country, and a mobile number in Malaysia.
		array( 'US', '011 44 20 7946 0123', '+44 20 7946 0123' ),
		array( 'CA', '011 60 12 345 6789', '+60 12 345 6789 (Malaysia)' ),
		array( 'US', '011-65-8123-4567', '+65 8123-4567 (Singapore)' ),
		array( 'US', '011 999 123', '011 999 123' ),
		// Sent again with what we wrote.
		array( 'MY', '+60 12 345 6789 (Malaysia)', '+60 12 345 6789 (Malaysia)' ),
		array( 'SG', '+60 12 345 6789 (Malaysia)', '+60 12 345 6789 (Malaysia)' ),
		array( 'MY', '6041234567 (Malaysia, +60)', '6041234567 (Malaysia, +60)' ),
		array( 'MY', '012 345 6789 (Malaysia)', '+60 12 345 6789 (Malaysia)' ),
		array( 'CI', "+225 07 12 34 56 78 (Côte d'Ivoire)", "+225 07 12 34 56 78 (Côte d'Ivoire)" ),
		array( 'MY', '012 345 6789 (office)', '+60 12 345 6789 (office) (Malaysia)' ),
		// Nothing is refused.
		array( 'MY', '1', '1 (Malaysia, +60)' ),
		array( 'MY', '0', '0 (Malaysia, +60)' ),
		array( 'MY', '+', '+ (Malaysia, +60)' ),
		array( 'MY', '+60', '+60' ),
		array( 'MY', '', '' ),
	) as $t ) {
		same( "{$t[0]} {$t[1]}", $t[2], DFV_Phone::whole( $t[1], $t[0] ) );
		++$n;
	}
	same( 'all of them', 87, $n );
} );

group( 'Without the PHP extension mbstring: WordPress has only mb_substr and mb_strlen of its own', static function () {
	$code = 'define( "ABSPATH", "/" ); function __( $t ) { return $t; } foreach ( array( "class-dfv-phone", "admin/class-dfv-fields" ) as $f ) { require ' . var_export( DFV_PLUGIN_DIR, true ) . ' . "includes/$f.php"; }'
		. ' echo DFV_Phone::whole( "０１２-345 6789", "MY" ), "|", DFV_Fields::label( "your-name" );';
	same( 'a phone number and the name of a field', '+60 12-345 6789 (Malaysia)|Name', shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d disable_functions=mb_convert_kana,mb_strtoupper -r ' . escapeshellarg( $code ) . ' 2>/dev/null' ) );
	$bad = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( DFV_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		foreach ( 'php' === $file->getExtension() ? file( $file->getPathname() ) : array() as $n => $line ) {
			if ( preg_match( '~\bmb_(?!substr\b|strlen\b)\w+\s*\(~', $line ) && false === strpos( $line, 'function_exists' ) ) {
				$bad[] = $file->getFilename() . ':' . ( $n + 1 );
			}
		}
	}
	same( 'nothing else that can be missing', array(), $bad );
} );

group( 'Phone: whatever a visitor writes, no digit is lost and no code is there twice', static function () {
	$bad = array();
	foreach ( Phone_For_Test::list_for_test() as $code => $c ) {
		$number = str_pad( '7', $c['max'], '23456789' );
		foreach ( array( $number, '+' . $c['dial'] . $number, '00' . $c['dial'] . $number, '+' . $c['dial'] . ' ' . $number ) as $text ) {
			$is = DFV_Phone::whole( $text, $code );
			if ( "+{$c['dial']} $number ({$c['name']})" !== $is && "$text ({$c['name']}, +{$c['dial']})" !== $is ) {
				$bad[] = "$code $text: $is";
			}
		}
	}
	same( 'every country', array(), $bad );
} );

group( 'Phone: the list', static function () {
	$all = Phone_For_Test::list_for_test();
	same( 'countries', 244, count( $all ) );
	$bad  = array();
	$zero = array();
	foreach ( $all as $code => $c ) {
		if ( ! preg_match( '/^[A-Z]{2}$/', $code ) || ! preg_match( '/^[1-9]\d{0,2}$/', $c['dial'] ) || ! in_array( $c['zero'], array( '', '0', '8', '06' ), true ) || (int) $c['min'] < 4 || (int) $c['max'] < (int) $c['min'] || preg_match( '/[|;()]/', $c['name'] ) ) {
			$bad[] = $code;
		}
		$zero[ $c['dial'] ][ $c['zero'] ] = true;
	}
	same( 'each one is complete', array(), $bad );
	same( 'one rule for the 0 for one code', array(), array_keys( array_filter( $zero, static function ( $z ) { return count( $z ) > 1; } ) ) );
	same( 'a flag for each one: 16 in a row, 32 x 24', array( 512, 384 ), array_slice( (array) getimagesize( DFV_PLUGIN_DIR . 'assets/img/dfv-flags.webp' ), 0, 2 ) );
} );

group( 'Phone: the first country', static function () {
	$GLOBALS['locale'] = 'en_US';
	foreach ( array( '-sg' => 'SG', '-sg-office' => 'SG', '-my-sg-id' => 'MY SG ID', '-sg-sg' => 'SG', '-SG_2' => 'MY' ) as $id => $want ) {
		same( "fv-phone$id", $want, Phone_For_Test::first_for_test( $id ) );
	}
	foreach ( array(
		array( 'Asia/Kuala_Lumpur', 'en_US', 'MY' ),
		array( 'Asia/Singapore', 'en_US', 'SG' ),
		array( 'Europe/Berlin', 'en_GB', 'DE' ),
		array( '+08:00', 'en_US', 'MY' ),
		array( '+08:00', 'ms_MY', 'MY' ),
		array( '+08:00', 'de_DE_formal', 'DE' ),
		array( '+08:00', 'th', 'MY' ),
		array( 'UTC', 'en_US', 'MY' ),
		array( 'UTC', 'zh_TW', 'TW' ),
	) as $t ) {
		$GLOBALS['zone']   = $t[0];
		$GLOBALS['locale'] = $t[1];
		same( "$t[0] $t[1]", $t[2], Phone_For_Test::first_for_test( '-office' ) );
	}
	unset( $GLOBALS['zone'] );
} );

/** With the hook, on a new page. */
function with_phone() {
	with_upload();
	Phone_For_Test::next_page();
	Phone_For_Test::init();
	$GLOBALS['locale'] = 'en_US';
}

group( 'Phone: which field', static function () {
	with_phone();
	$html = divi_field( 'fv-phone', true, 'Contact &amp; number' );
	same( 'a button, out of sight without the script', 1, preg_match( '~<p class="fv-phone et_pb[^>]*>.*</label><button type="button" class="input fv-phone-code" hidden~', $html ) );
	same( 'the field of Divi stays what its script looks for, beside its label', 1, preg_match( '~</label><button[^>]*>(<span[^>]*></span>)+</button><input type="hidden"[^>]*><input inputmode="tel" autocomplete="tel" type="text" id="et_pb_contact_fv-phone_0" class="input" value="" name="et_pb_contact_fv-phone_0" data-required_mark="required" data-field_type="input" data-original_id="fv-phone" placeholder="Contact &amp; number"></p>$~', $html ) );
	same( 'no country before the script', true, false !== strpos( $html, 'name="dfv_phone[et_pb_contact_fv-phone_0]" value=""' ) );
	same( 'nothing that closes the paragraph', 0, preg_match( '~<(div|ul|li|p)\b~', substr( $html, 3 ) ) );
	same( 'script', array( 'dfv-phone' ), $GLOBALS['scripts'] );
	preg_match( '~data-fv="([^"]*)"~', $html, $m );
	$config = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
	same( 'the list for the script', array( 244, 'AF|Afghanistan|93|', array( 'MY' ) ), array( count( explode( ';', $config['list'] ) ), strtok( $config['list'], ';' ), $config['first'] ) );
	same( 'a second one', true, false !== strpos( divi_field( 'fv-phone-office_2' ), 'fv-phone-code' ) );
	$GLOBALS['scripts'] = array();
	foreach ( array( 'phone', 'my-fv-phone', 'fv-phones', 'fv_phone', 'name' ) as $id ) {
		same( "not $id", false, strpos( divi_field( $id ), 'fv-phone-code' ) );
	}
	same( 'not another type of field', false, strpos( divi_field( 'fv-phone', true, 'X', 'radio' ), 'fv-phone-code' ) );
	same( 'not in the Divi Builder', array( 1 ), DFV_Phone::field( array( 1 ) ) );
	same( 'no script on a page without one', array(), $GLOBALS['scripts'] );
} );

group( 'Phone: the form comes', static function () {
	with_phone();
	$name  = 'et_pb_contact_fv-phone_0';
	$_POST = array( $name => '07 12 34 56 78', 'dfv_phone' => array( $name => 'CI' ) );
	$html  = divi_field( 'fv-phone' );
	same( 'Divi reads the whole number', "+225 07 12 34 56 78 (Côte d\\'Ivoire)", $_POST[ $name ] );
	same( 'the page shows what the visitor wrote, and his country', array( true, true ), array( false !== strpos( $html, ' value="07 12 34 56 78" ' ), false !== strpos( $html, 'value="CI"' ) ) );
	divi_field( 'fv-phone' );
	same( 'the same form again on the page: not twice', "+225 07 12 34 56 78 (Côte d\\'Ivoire)", $_POST[ $name ] );
	foreach ( array( 'without the script' => '', 'a country that is not there' => 'XX', 'an attack' => '"><b>', 'a list' => array( 'MY' ) ) as $what => $country ) {
		Phone_For_Test::next_page();
		$_POST = array( $name => '012-345 6789', 'dfv_phone' => array( $name => $country ) );
		$html  = divi_field( 'fv-phone' );
		same( $what, array( '012-345 6789', true ), array( $_POST[ $name ], false !== strpos( $html, 'class="fv-phone-country" name="dfv_phone[' . $name . ']" value=""' ) ) );
	}
	Phone_For_Test::next_page();
	$_POST = array( $name => '', 'dfv_phone' => array( $name => 'MY' ) );
	divi_field( 'fv-phone' );
	same( 'empty stays empty, so Divi asks for it', '', $_POST[ $name ] );
	Phone_For_Test::next_page();
	$_POST = array( $name => array( 'x' ), 'dfv_phone' => 'x' );
	divi_field( 'fv-file' );
	same( 'not a text: left alone', array( 'x' ), $_POST[ $name ] );
	Phone_For_Test::next_page();
} );

group( 'Phone: WP Rocket keeps the styles of the fields', static function () {
	$list = DFV_Phone::keep_styles( array( '.theirs' ) );
	same( 'what is there stays', '.theirs', $list[0] );
	same( 'the files and the selectors', 3, count( $list ) );
	same( 'the address fits our files', 1, preg_match( '~' . $list[1] . '~', DFV_PLUGIN_URL . 'assets/css/dfv-phone.css' ) );
	same( 'a selector of the list of countries', 1, preg_match( '~^' . $list[2] . '$~', '.et_pb_contact p .fv-phone-pop' ) );
	same( 'nothing there before', 2, count( DFV_Phone::keep_styles( null ) ) );
} );
