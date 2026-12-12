<?php
/**
 * Tests for member meta.
 *
 * @package PhotoCompetitionManager\Tests\Repository
 */

namespace PhotoCompetitionManager\Tests\Repository;

use PhotoCompetitionManager\Repository\Member_Meta;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use WP_UnitTestCase;

/**
 * Per-member settings are kept with WordPress's metadata API.
 *
 * @covers \PhotoCompetitionManager\Repository\Member_Meta
 */
class Member_Meta_Test extends WP_UnitTestCase {

	public function test_wordpress_reads_back_a_members_meta(): void {
		$member_id = Member_Fixtures::insert_with_grade( 'Jane Doe', 'jane@example.com', 'beginner' );

		$this->assertNotFalse( update_metadata( 'photocomp_member', $member_id, 'colour', 'blue' ) );

		$this->assertSame( 'blue', get_metadata( 'photocomp_member', $member_id, 'colour', true ) );
	}

	public function test_the_accessor_reads_and_writes_the_same_meta_as_wordpress(): void {
		$meta      = new Member_Meta();
		$member_id = Member_Fixtures::insert_with_grade( 'Jane Doe', 'jane@example.com', 'beginner' );

		$meta->update( $member_id, 'colour', 'blue' );
		update_metadata( 'photocomp_member', $member_id, 'size', 'large' );

		$this->assertSame( 'blue', get_metadata( 'photocomp_member', $member_id, 'colour', true ) );
		$this->assertSame( 'large', $meta->get( $member_id, 'size' ) );
	}
}
