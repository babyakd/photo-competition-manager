<?php
/**
 * Tests for Awards_Controller.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Admin_Screen;
use PhotoCompetitionManager\Admin\Awards_Controller;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Tests\Entry_Files;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Awards_Controller
 */
class Awards_Controller_Test extends Admin_Controller_Test_Case {

	use Entry_Files;

	/**
	 * A competition that gives awards.
	 *
	 * @var int
	 */
	private $competition_id;

	/**
	 * Two beginners' entries, the higher score first.
	 *
	 * @var int[]
	 */
	private $entries;

	/**
	 * The only advanced entry.
	 *
	 * @var int
	 */
	private $advanced_entry;

	public function set_up(): void {
		parent::set_up();

		$this->competition_id = $this->create_competition( 'Awards Night', true );
		$this->entries        = array(
			Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Ann Winner', 'beginner', array( 9 ) ),
			Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Bob Second', 'beginner', array( 6 ) ),
		);
		$this->advanced_entry = Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Cat Advanced', 'advanced', array( 7 ) );
	}

	public function test_the_page_shows_a_grades_shortlist_best_first_without_names(): void {
		$this->write_entry_files( $this->entries[0] );

		$html = $this->render_page();

		$this->assertSame( 2, $this->count_matching( $html, '//input[@name="entry_id"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '(//input[@name="entry_id"])[1][@value="' . $this->entries[0] . '"]' ) );
		$this->assertSame( 5, $this->count_matching( $html, '//button[@name="award"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(., "Colour: Beginner (0/2)")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(., "Colour: Advanced (0/1)")]' ) );
		$this->assertDoesNotMatchRegularExpression( '/Ann Winner|Bob Second|entry-\d+/', $html, 'The judges mustn\'t learn whose an image is.' );
	}

	public function test_an_award_posted_from_the_page_is_given_and_shown(): void {
		$location = $this->post_award( 'gold', $this->entries[1] );

		$this->assertStringContainsString( 'grade=beginner', $location );
		$html = $this->render_page();
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(., "Colour: Beginner (1/2)")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//button[@value="gold"][@data-filled="1"]' ) );
	}

	public function test_posting_a_filled_award_with_no_image_empties_it(): void {
		$this->post_award( 'gold', $this->entries[1] );

		$this->post_award( 'gold', null );

		$this->assertSame( 0, $this->count_matching( $this->render_page(), '//button[@data-filled="1"]' ) );
	}

	/**
	 * Scores can change after awards are given, as when a category is voted on again.
	 */
	public function test_an_awarded_image_that_has_left_the_shortlist_keeps_its_slot_until_emptied(): void {
		$this->post_award( 'gold', $this->entries[1] );
		for ( $n = 1; $n <= 4; $n++ ) {
			Entry_Fixtures::insert_scored_entry( $this->competition_id, 'colour', 'Late Scorer ' . $n, 'beginner', array( 9 ) );
		}

		$html = $this->render_page();
		$this->assertSame( 0, $this->count_matching( $html, '//input[@name="entry_id"][@value="' . $this->entries[1] . '"]' ), 'It is off the shortlist.' );
		$this->assertSame( 1, $this->count_matching( $html, '//button[@value="gold"][@data-filled="1"][contains(., "6")]' ) );

		$this->post_award( 'gold', null );
		$this->assertSame( 0, $this->count_matching( $this->render_page(), '//button[@data-filled="1"]' ) );
	}

	public function test_an_award_without_a_valid_nonce_isnt_given(): void {
		$this->set_post( $this->award_fields( 'gold', $this->entries[0] ) );

		try {
			( new Awards_Controller( new Competitions_Repository() ) )->handle_actions();
			$this->fail( 'It was accepted.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 0, $this->count_matching( $this->render_page(), '//button[@data-filled="1"]' ) );
		}
	}

	public function test_someone_who_cant_manage_competitions_cant_give_awards(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->set_post( $this->award_fields( 'gold', $this->entries[0] ) );
		$this->set_post_nonce( 'photo_comp_awards_' . $this->competition_id, 'photo_comp_awards_nonce' );

		( new Awards_Controller( new Competitions_Repository() ) )->handle_actions();

		wp_set_current_user( $this->admin_id );
		$this->assertSame( 0, $this->count_matching( $this->render_page(), '//button[@data-filled="1"]' ) );
	}

	public function test_once_results_are_published_the_page_is_read_only(): void {
		( new Awards() )->give( $this->competition_id, 'colour', 'beginner', 'gold', $this->entries[0] );
		( new Awards() )->give( $this->competition_id, 'colour', 'beginner', 'silver', $this->entries[1] );
		( new Awards() )->give( $this->competition_id, 'colour', 'advanced', 'gold', $this->advanced_entry );
		Workflow_Fixtures::publish_results( $this->competition_id );

		$html = $this->render_page();

		$this->assertSame( 2, $this->count_matching( $html, '//button[@data-filled="1"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//button[@name="award"][not(ancestor::fieldset[@disabled])]' ) );
		$this->assertStringContainsString( 'Results have been published', $html );
	}

	public function test_a_grade_corrected_after_publishing_can_have_its_awards_fixed_on_the_page(): void {
		( new Awards() )->give( $this->competition_id, 'colour', 'beginner', 'gold', $this->entries[0] );
		( new Awards() )->give( $this->competition_id, 'colour', 'beginner', 'silver', $this->entries[1] );
		( new Awards() )->give( $this->competition_id, 'colour', 'advanced', 'gold', $this->advanced_entry );
		Workflow_Fixtures::publish_results( $this->competition_id );
		( new Competitions_Repository() )->update( $this->competition_id, array( 'close_date' => '2020-02-01 00:00:00' ) );
		$winner = (int) ( new Images_Repository() )->find( $this->entries[0] )->member_id;
		( new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() ) )->correct_grades( ( new Competitions_Repository() )->find( $this->competition_id ), array( $winner => 'advanced' ) );

		$this->assertSame( 5, $this->count_matching( $this->render_page(), '//button[@name="award"][not(ancestor::fieldset[@disabled])]' ) );

		$this->post_award( 'gold', $this->entries[1] );
		$this->assertSame( 1, $this->count_matching( $this->render_page(), '//button[@value="gold"][@data-filled="1"][contains(., "6")]' ) );
	}

	public function test_the_page_offers_only_competitions_that_give_awards(): void {
		$this->create_competition( 'Plain Night', false );

		$html = $this->render_page( array() );

		$this->assertStringContainsString( 'Awards Night', $html );
		$this->assertStringNotContainsString( 'Plain Night', $html );
	}

	public function test_the_awards_menu_item_follows_results_only_while_a_competition_gives_awards(): void {
		$titles = $this->menu_titles();
		$this->assertSame( 'Awards', $titles[ array_search( 'Results', $titles, true ) + 1 ] );

		( new Competitions_Repository() )->update( $this->competition_id, array( 'settings' => $this->settings( false ) ) );
		$this->assertNotContains( 'Awards', $this->menu_titles() );
	}

	/**
	 * The titles in the plugin's submenu.
	 *
	 * @return string[]
	 */
	private function menu_titles(): array {
		global $submenu;

		( new Admin_Screen() )->register_menu();
		$titles = array_column( $submenu['photo-competition-manager'], 0 );
		// The menu is a global other tests read too.
		unset( $submenu['photo-competition-manager'] );

		return $titles;
	}

	/**
	 * Create a competition with a Colour category.
	 *
	 * @param string $title Title.
	 * @param bool   $give  Whether it gives awards.
	 * @return int
	 */
	private function create_competition( string $title, bool $give ): int {
		return (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => sanitize_title( $title ),
				'open_date'  => $give ? '2020-01-01 00:00:00' : '2019-01-01 00:00:00',
				'close_date' => $give ? null : '2019-02-01 00:00:00',
				'settings'   => $this->settings( $give ),
			)
		);
	}

	/**
	 * Competition settings.
	 *
	 * @param bool $give Whether it gives awards.
	 * @return array<string, mixed>
	 */
	private function settings( bool $give ): array {
		return array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			),
			'voting'     => array( 'give_awards' => $give ),
		);
	}

	/**
	 * The fields the page posts for a Beginner award.
	 *
	 * @param string   $award    Award clicked.
	 * @param int|null $entry_id Image selected, if any.
	 * @return array<string, mixed>
	 */
	private function award_fields( string $award, ?int $entry_id ): array {
		return array(
			'photo_competition_action' => 'give_award',
			'competition_id'           => $this->competition_id,
			'category'                 => 'colour',
			'grade'                    => 'beginner',
			'award'                    => $award,
		) + ( $entry_id ? array( 'entry_id' => $entry_id ) : array() );
	}

	/**
	 * Post a Beginner award from the page.
	 *
	 * @param string   $award    Award clicked.
	 * @param int|null $entry_id Image selected, if any.
	 * @return string Redirect location.
	 */
	private function post_award( string $award, ?int $entry_id ): string {
		$this->reset_request();
		$this->set_post( $this->award_fields( $award, $entry_id ) );
		$this->set_post_nonce( 'photo_comp_awards_' . $this->competition_id, 'photo_comp_awards_nonce' );

		return $this->capture_redirect( array( new Awards_Controller( new Competitions_Repository() ), 'handle_actions' ) );
	}

	/**
	 * The rendered page, by default for the Beginner grade.
	 *
	 * @param array<string, mixed>|null $query Query arguments.
	 * @return string
	 */
	private function render_page( ?array $query = null ): string {
		$this->reset_request();
		$this->set_query(
			$query ?? array(
				'competition' => $this->competition_id,
				'category'    => 'colour',
				'grade'       => 'beginner',
			)
		);

		ob_start();
		( new Awards_Controller( new Competitions_Repository() ) )->render();

		return (string) ob_get_clean();
	}
}
