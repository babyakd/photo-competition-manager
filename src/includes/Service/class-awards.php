<?php
/**
 * The judges' awards in each category and grade of a competition.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

/**
 * Works out which images the judges pick from in each category and grade, and
 * gives their awards. The awards themselves are kept in the competition's
 * workflow, so Competition_Workflow reads and writes them, and locks them.
 *
 * @since 0.7.0
 */
class Awards {

	/**
	 * A category and grade's awards, best first.
	 */
	const AWARDS = array( 'gold', 'silver', 'bronze', 'honourable_1', 'honourable_2' );

	/**
	 * Results ranking.
	 *
	 * @var Results_Ranking
	 */
	private $ranking;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Results_Ranking|null      $ranking  Results ranking.
	 * @param Competition_Workflow|null $workflow Competition workflow.
	 */
	public function __construct( ?Results_Ranking $ranking = null, ?Competition_Workflow $workflow = null ) {
		$this->ranking  = $ranking ?? new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$this->workflow = $workflow ?? new Competition_Workflow();
	}

	/**
	 * Whether the competition gives awards.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function enabled( object $competition ): bool {
		// Off by default, so the defaults needn't be filled in: the admin menu asks this of every competition.
		return ! empty( Competition_Settings::decode( $competition->settings )['voting']['give_awards'] );
	}

	/**
	 * Each award's name.
	 *
	 * @since 0.7.0
	 *
	 * @return array<string, string> Award => name.
	 */
	public static function labels(): array {
		return array(
			'gold'         => __( 'Gold', 'photo-competition-manager' ),
			'silver'       => __( 'Silver', 'photo-competition-manager' ),
			'bronze'       => __( 'Bronze', 'photo-competition-manager' ),
			'honourable_1' => __( 'Honourable Mention', 'photo-competition-manager' ),
			'honourable_2' => __( 'Honourable Mention', 'photo-competition-manager' ),
		);
	}

	/**
	 * Each category's grades with images to give awards to, in the order
	 * results show them. Ungraded entries are left out, as they are from
	 * every result members see, and so are recorded entries since deleted.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition   Competition row.
	 * @param string $only_category Slug of the only category wanted, or '' for them all.
	 * @return array<int, array{category: string, grade: string, label: string, shortlist: array<int, array<string, mixed>>, awards: array<string, array<string, mixed>|null>, holders: array<string, int[]>, given: int, needed: int, regraded: bool}>
	 *         The shortlist, and each award's holder or null, are entries as Results_Ranking::rank_category() gives them,
	 *         each with the `award` it holds, or ''. Correcting a member's grade can bring in an award the grade has
	 *         already given: `holders` has every entry ID with each award, and one that two entries hold counts as not given.
	 *         It's complete once `given` reaches `needed`: every award, or one per image when it has fewer.
	 *         `regraded` says an image has moved into or out of the grade since the awards were locked, so they may change.
	 */
	public function groups( object $competition, string $only_category = '' ): array {
		$groups = array();
		$given  = $this->workflow->awards( $competition );
		$locked = $this->workflow->grades_when_awards_locked( $competition );

		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ) as $category ) {
			if ( '' !== $only_category && $only_category !== (string) $category['slug'] ) {
				continue;
			}

			$grades   = $this->ranking->rank_category( (int) $competition->id, (string) $category['slug'] );
			$regraded = array();
			foreach ( self::grades_by_entry( $grades ) as $entry_id => $slug ) {
				if ( isset( $locked[ $entry_id ] ) && $locked[ $entry_id ] !== $slug ) {
					$regraded[ $slug ]                = true;
					$regraded[ $locked[ $entry_id ] ] = true;
				}
			}

			foreach ( $grades as $grade ) {
				$entries = array_values( array_filter( $grade['entries'], static fn( array $entry ): bool => null !== $entry['image'] ) );

				if ( $grade['ungraded'] || ! $entries ) {
					continue;
				}

				$awards  = array_fill_keys( self::AWARDS, null );
				$holders = array_fill_keys( self::AWARDS, array() );
				foreach ( $entries as $index => $entry ) {
					$entry['award']    = $given[ (int) $entry['image']->id ] ?? '';
					$entries[ $index ] = $entry;
					if ( '' !== $entry['award'] ) {
						$holders[ $entry['award'] ][] = (int) $entry['image']->id;
						$awards[ $entry['award'] ]    = 1 === count( $holders[ $entry['award'] ] ) ? $entry : null;
					}
				}

				$groups[] = array(
					'category'  => (string) $category['slug'],
					'grade'     => $grade['slug'],
					/* translators: 1: category name, 2: grade name */
					'label'     => sprintf( __( '%1$s: %2$s', 'photo-competition-manager' ), $category['label'], $grade['label'] ),
					'shortlist' => self::shortlist( $entries ),
					'awards'    => $awards,
					'holders'   => $holders,
					'given'     => count( array_filter( $awards ) ),
					'needed'    => min( count( self::AWARDS ), count( $entries ) ),
					'regraded'  => isset( $regraded[ $grade['slug'] ] ),
				);
			}
		}

		return $groups;
	}

	/**
	 * The group of one category and grade.
	 *
	 * @since 0.7.0
	 *
	 * @param array<int, array<string, mixed>> $groups   What groups() returned.
	 * @param string                           $category Category slug.
	 * @param string                           $grade    Grade slug.
	 * @return array<string, mixed>|null
	 */
	public static function find_group( array $groups, string $category, string $grade ): ?array {
		foreach ( $groups as $group ) {
			if ( $category === $group['category'] && $grade === $group['grade'] ) {
				return $group;
			}
		}

		return null;
	}

	/**
	 * The categories and grades still missing awards, each with how many it
	 * has, e.g. "Colour: Beginner (3/5)". Those whose awards are locked are
	 * left out, as nobody can give them.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return string[]
	 */
	public function missing( object $competition ): array {
		$missing = array();
		foreach ( $this->groups( $competition ) as $group ) {
			if ( $group['given'] < $group['needed'] && true === $this->workflow->can_change_awards( $competition, $group['regraded'] ) ) {
				$missing[] = self::progress( $group );
			}
		}

		return $missing;
	}

	/**
	 * The grade each image is judged in, ungraded ones included.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string> Entry ID => grade slug, '' for ungraded.
	 */
	public function grades( object $competition ): array {
		$grades = array();
		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ) as $category ) {
			$grades += self::grades_by_entry( $this->ranking->rank_category( (int) $competition->id, (string) $category['slug'] ) );
		}

		return $grades;
	}

	/**
	 * A category and grade with how many of its awards are given.
	 *
	 * @since 0.7.0
	 *
	 * @param array{label: string, given: int, needed: int} $group One of groups().
	 * @return string
	 */
	public static function progress( array $group ): string {
		/* translators: 1: category and grade, e.g. "Colour: Beginner", 2: awards given, 3: awards to give */
		return sprintf( __( '%1$s (%2$d/%3$d)', 'photo-competition-manager' ), $group['label'], $group['given'], $group['needed'] );
	}

	/**
	 * Give one of a category and grade's awards to an image on its shortlist,
	 * or empty it. An image holds one award at most, so one it already has
	 * moves, and whichever image had this award loses it.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $grade          Grade slug.
	 * @param string $award          One of AWARDS.
	 * @param int    $entry_id       Entry ID, or 0 to empty the award.
	 * @return true|WP_Error 'competition_not_found', 'unknown_award', 'not_shortlisted', 'no_awards' or 'awards_locked'.
	 */
	public function give( int $competition_id, string $category, string $grade, string $award, int $entry_id ) {
		$competition = ( new Competitions_Repository() )->find( $competition_id );
		if ( ! $competition ) {
			return new WP_Error( 'competition_not_found', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$group = self::find_group( $this->groups( $competition, $category ), $category, $grade );
		if ( ! $group || ! in_array( $award, self::AWARDS, true ) ) {
			return new WP_Error( 'unknown_award', __( 'There\'s no such award to give. Reload the Awards page.', 'photo-competition-manager' ) );
		}

		$changes = array_fill_keys( $group['holders'][ $award ], null );
		if ( $entry_id ) {
			$shortlisted = array_map( static fn( array $entry ): int => (int) $entry['image']->id, $group['shortlist'] );
			if ( ! in_array( $entry_id, $shortlisted, true ) ) {
				return new WP_Error( 'not_shortlisted', __( 'That image isn\'t on the shortlist any more. Reload the Awards page.', 'photo-competition-manager' ) );
			}
			$changes[ $entry_id ] = $award;
		}

		return $this->workflow->change_awards( $competition_id, $changes, $group['regraded'] );
	}

	/**
	 * The grade of each image in a ranked category.
	 *
	 * @param array<int, array<string, mixed>> $grades What Results_Ranking::rank_category() returned.
	 * @return array<int, string> Entry ID => grade slug, '' for ungraded.
	 */
	private static function grades_by_entry( array $grades ): array {
		$by_entry = array();
		foreach ( $grades as $grade ) {
			foreach ( $grade['entries'] as $entry ) {
				if ( $entry['image'] ) {
					$by_entry[ (int) $entry['image']->id ] = (string) $grade['slug'];
				}
			}
		}

		return $by_entry;
	}

	/**
	 * The images the judges pick from: every image at each score, highest
	 * first, until there's at least one for each award. Ties are never split.
	 *
	 * @param array<int, array{total_score: int}> $entries Entries, highest score first.
	 * @return array<int, array{total_score: int}>
	 */
	private static function shortlist( array $entries ): array {
		$last = $entries[ count( self::AWARDS ) - 1 ] ?? end( $entries );

		return array_values( array_filter( $entries, static fn( array $entry ): bool => $entry['total_score'] >= $last['total_score'] ) );
	}
}
