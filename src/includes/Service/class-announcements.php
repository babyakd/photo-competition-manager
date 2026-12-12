<?php
/**
 * Whether members get announcements.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Member_Meta;

/**
 * An announcement is an email about a competition that hasn't opened yet. A
 * member can stop them, which stops no other email. The choice is kept as
 * member meta, so a member who has never made one gets them.
 *
 * @since 0.7.0
 */
class Announcements {

	/**
	 * Meta key for stopping every announcement: '1' while stopped. A narrower
	 * choice, such as one competition type, would be a key of its own.
	 */
	const META_KEY = 'announcements_stopped';

	/**
	 * Member meta.
	 *
	 * @var Member_Meta
	 */
	private $meta;

	/**
	 * Constructor.
	 *
	 * @param Member_Meta|null $meta Member meta.
	 */
	public function __construct( ?Member_Meta $meta = null ) {
		$this->meta = $meta ?? new Member_Meta();
	}

	/**
	 * Whether a member may be sent announcements: they're active and haven't
	 * stopped them.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @return bool
	 */
	public function may_send( object $member ): bool {
		return (bool) (int) $member->active && ! $this->stopped( $member );
	}

	/**
	 * Whether a member has stopped announcements.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @return bool
	 */
	public function stopped( object $member ): bool {
		return '1' === $this->meta->get( (int) $member->id, self::META_KEY );
	}

	/**
	 * Which of some members have stopped announcements, in one query.
	 *
	 * @since 0.7.0
	 *
	 * @param array<int, object> $members Member rows.
	 * @return int[] Their IDs.
	 */
	public function stopped_among( array $members ): array {
		$this->meta->prime( array_map( 'intval', wp_list_pluck( $members, 'id' ) ) );

		return array_map( 'intval', array_values( wp_list_pluck( array_filter( $members, array( $this, 'stopped' ) ), 'id' ) ) );
	}

	/**
	 * Stop announcements for a member, or start them again.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @param bool   $on     Whether they get announcements.
	 * @return bool False if it couldn't be saved.
	 */
	public function set( object $member, bool $on ): bool {
		// Saving the choice they already have isn't a failure, though the metadata API returns false for it.
		return $this->stopped( $member ) === ! $on
			|| false !== $this->meta->update( (int) $member->id, self::META_KEY, $on ? '0' : '1' );
	}
}
