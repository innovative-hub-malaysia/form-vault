<?php
/**
 * Marks leads whose email did not go out, for form_vault_mark_unsent().
 *
 * Contact Form 7 tells this itself. For a Divi form, and for the enquiries of the old plugin, another plugin finds it out
 * from the records of the mail plugins and says when.
 *
 * @package FormVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class DFV_Unsent
 */
class DFV_Unsent {

	/**
	 * Mark the leads that were saved in these seconds. "Divi Contact Form DB" saved many enquiries twice in the same
	 * second: the second copy gets the number of the first one, so it is not counted and shown twice. Nothing is deleted.
	 *
	 * @param int[] $times Unix times.
	 * @return int Enquiries, each one once.
	 */
	public static function mark( array $times ) {
		$count = 0;
		foreach ( array_chunk( array_unique( array_map( 'intval', $times ) ), 200 ) as $some ) {
			$same = array();
			foreach ( DFV_Store::query( array( 'seconds' => $some, 'is_spam' => DFV_Store::LEAD, 'orderby' => 'id', 'order' => 'ASC' ) ) as $row ) {
				$same[ $row['submitted_at'] ][] = $row;
			}
			foreach ( $same as $rows ) {
				$first = array();
				foreach ( $rows as $row ) {
					if ( isset( $row['fields']['_mail'] ) && 'failed' !== $row['fields']['_mail'] ) {
						continue; // The form knows better.
					}
					$of = 0;
					foreach ( $first as $one ) {
						$of = 'legacy' === $row['source'] && 'legacy' === $one['source'] && DFV_Import::same_texts( $row['fields'], $one['fields'] ) ? (int) $one['id'] : $of;
					}
					if ( ! $of ) {
						$first[] = $row;
						++$count;
					}
					self::one( $row, $of );
				}
			}
		}
		return $count;
	}

	/**
	 * Mark one lead.
	 *
	 * @param array $row Row.
	 * @param int   $of  Number of the first copy, 0 = this is the only one or the first one.
	 */
	public static function one( array $row, $of = 0 ) {
		$new = array( '_mail' => 'failed' ) + ( $of ? array( '_double' => $of ) : array() );
		if ( array_intersect_key( $row['fields'], $new ) !== $new ) {
			DFV_Store::update_fields( $row['id'], array( 'fields' => array_merge( $row['fields'], $new ) ) );
		}
	}
}
