<?php
/**
 * Member meta.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Per-member settings that aren't part of who the member is, kept in their
 * own table through WordPress's metadata API, so callers don't spell the
 * meta type everywhere.
 *
 * @since 0.7.0
 */
class Member_Meta {

	/**
	 * Meta type: core reads it from `$wpdb->photocomp_membermeta`, keyed by `photocomp_member_id`.
	 */
	const TYPE = 'photocomp_member';

	/**
	 * Tell `$wpdb` where the meta table is, for the current site.
	 *
	 * Run when the plugin loads, and again whenever the site switches, since
	 * the table name carries the site's prefix.
	 *
	 * @return void
	 */
	public static function register_table(): void {
		global $wpdb;

		$wpdb->photocomp_membermeta = $wpdb->prefix . 'photocomp_membermeta';
	}

	/**
	 * A member's value for a key.
	 *
	 * @param int    $member_id Member ID.
	 * @param string $key       Meta key.
	 * @return mixed The value, or '' when the member has none.
	 */
	public function get( int $member_id, string $key ) {
		return get_metadata( self::TYPE, $member_id, $key, true );
	}

	/**
	 * Set a member's value for a key.
	 *
	 * @param int    $member_id Member ID.
	 * @param string $key       Meta key.
	 * @param mixed  $value     Value.
	 * @return int|bool The new meta ID, true when updated, false on failure or no change.
	 */
	public function update( int $member_id, string $key, $value ) {
		return update_metadata( self::TYPE, $member_id, $key, $value );
	}
}
