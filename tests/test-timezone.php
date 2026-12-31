<?php
/**
 * The tests of 1.1.1 for the timezone, which have their own small stubs.
 *
 * @package FormVault
 */

exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/timezone-test.php' ), $lines, $code );
same( 'timezone-test.php' . ( $code ? ': ' . implode( ' ', preg_grep( '/^FAIL/', $lines ) ) : '' ), 0, $code );
