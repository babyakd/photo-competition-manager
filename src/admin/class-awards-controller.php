<?php
/**
 * Awards controller for admin interface.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Form_Rendering;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Awards;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Results_Ranking;

/**
 * The Awards page, where the organiser enters the awards the judges decide
 * on. The judges look at it too, so it never says whose an image is.
 *
 * @since 0.7.0
 */
class Awards_Controller {

	use Form_Rendering;

	/**
	 * The admin page's slug.
	 */
	const PAGE = 'photo-competition-manager-awards';

	private const GROUP = 'photo_competition_awards';

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Awards.
	 *
	 * @var Awards
	 */
	private $awards;

	/**
	 * What competitions() found: the menu asks on every admin page, then the
	 * page itself does.
	 *
	 * @var array<int, object>|null
	 */
	private $giving_awards;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository $competitions Competitions repository.
	 * @param Results_Ranking|null    $ranking      Results ranking service.
	 */
	public function __construct( Competitions_Repository $competitions, ?Results_Ranking $ranking = null ) {
		$this->competitions = $competitions;
		$this->workflow     = new Competition_Workflow( $competitions, null, null, null, $ranking );
		$this->awards       = new Awards( $ranking, $this->workflow );
	}

	/**
	 * Register hooks for this controller.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

	/**
	 * The competitions the page works on: those that give awards, newest
	 * first. Without any there's no page.
	 *
	 * @return array<int, object>
	 */
	public function competitions(): array {
		$this->giving_awards ??= array_values( array_filter( $this->competitions->all( 100 ), array( Awards::class, 'enabled' ) ) );

		return $this->giving_awards;
	}

	/**
	 * Give the award clicked to the image selected, or empty it when no image is.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routing only; the nonce is checked below.
		if ( ! current_user_can( 'manage_photo_competitions' ) || 'give_award' !== $this->get_post_string( 'photo_competition_action' ) ) {
			return;
		}

		$competition_id = absint( $this->get_post_string( 'competition_id' ) );
		check_admin_referer( 'photo_comp_awards_' . $competition_id, 'photo_comp_awards_nonce' );

		$category = sanitize_text_field( $this->get_post_string( 'category' ) );
		$grade    = sanitize_text_field( $this->get_post_string( 'grade' ) );
		$back     = $this->group_url( $competition_id, $category, $grade );
		$result   = $this->awards->give( $competition_id, $category, $grade, sanitize_key( $this->get_post_string( 'award' ) ), absint( $this->get_post_string( 'entry_id' ) ) );

		if ( is_wp_error( $result ) ) {
			$this->notice_and_redirect( self::GROUP, $result, '', '', $back );
		}

		// The page shows the award in its slot, so it needs no notice.
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'photo-competition-manager' ) );
		}

		wp_enqueue_style( 'photo-competition-manager-awards', PHOTO_COMPETITION_MANAGER_URL . 'assets/css/awards.css', array(), PHOTO_COMPETITION_MANAGER_VERSION );
		wp_enqueue_style( 'photo-competition-manager-admin-awards', PHOTO_COMPETITION_MANAGER_URL . 'assets/css/admin-awards.css', array( 'photo-competition-manager-awards' ), PHOTO_COMPETITION_MANAGER_VERSION );
		wp_enqueue_script( 'photo-competition-manager-admin-awards', PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-awards.js', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );

		settings_errors( self::GROUP );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading query vars to render the page.
		$competition_id = isset( $_GET['competition'] ) ? absint( wp_unslash( $_GET['competition'] ) ) : 0;
		$competitions   = array_column( $this->competitions(), null, 'id' );

		// Opened from the menu, it shows the competition Results opens on if that gives awards.
		if ( ! $competition_id ) {
			$current        = $this->competitions->find_current_or_latest_opened();
			$competition_id = $current && isset( $competitions[ (int) $current->id ] ) ? (int) $current->id : (int) array_key_first( $competitions );
		}

		$competition = $competitions[ $competition_id ] ?? null;
		$data        = array( 'competition_id' => 0 );
		if ( $competition ) {
			$data = $this->screen_data( $competition );
		}
		$data['selector_html'] = $competitions ? $this->render_competition_selector( $competitions, $data['competition_id'], array( $this, 'group_url' ) ) : '';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo $this->render_template( 'admin/awards/awards-screen.php', $data );
	}

	/**
	 * What the page shows for a competition: its categories and grades, and
	 * the awards and shortlist of the one selected.
	 *
	 * @param object $competition Competition row.
	 * @return array<string, mixed>
	 */
	private function screen_data( object $competition ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading query vars to render the page.
		$category = isset( $_GET['category'] ) ? sanitize_text_field( wp_unslash( $_GET['category'] ) ) : '';
		$grade    = isset( $_GET['grade'] ) ? sanitize_text_field( wp_unslash( $_GET['grade'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$groups   = $this->awards->groups( $competition );
		$selected = Awards::find_group( $groups, $category, $grade ) ?? $groups[0] ?? null;

		$tabs = array();
		foreach ( $groups as $group ) {
			$tabs[] = array(
				'url'    => $this->group_url( (int) $competition->id, $group['category'], $group['grade'] ),
				'label'  => Awards::progress( $group ),
				'active' => $group === $selected,
			);
		}

		$can_change = $this->workflow->can_change_awards( $competition, $selected['regraded'] ?? false );
		$labels     = Awards::labels();
		$entries    = new Entries( $this->competitions, null, null, null, $this->workflow );

		$shortlist = array();
		foreach ( $selected['shortlist'] ?? array() as $entry ) {
			$shortlist[ (int) $entry['image']->id ] = $this->image( $entries, $competition, $entry ) + array( 'award' => $labels[ $entry['award'] ] ?? '' );
		}

		// An awarded image can have dropped off the shortlist since.
		$awards = array();
		foreach ( $selected['awards'] ?? array() as $award => $entry ) {
			$awards[ $award ] = array(
				'label' => $labels[ $award ],
				'image' => $entry ? $shortlist[ (int) $entry['image']->id ] ?? $this->image( $entries, $competition, $entry ) : null,
			);
		}

		return array(
			'competition_id' => (int) $competition->id,
			'tabs'           => $tabs,
			'category'       => $selected['category'] ?? '',
			'grade'          => $selected['grade'] ?? '',
			'locked'         => is_wp_error( $can_change ) ? $can_change->get_error_message() : '',
			'regraded'       => $selected['regraded'] ?? false,
			'awards'         => $awards,
			'shortlist'      => $shortlist,
			'action_url'     => $this->group_url( (int) $competition->id ),
		);
	}

	/**
	 * An entry's image as the judges may see it: entry files are named after
	 * the member, so it goes through the name-free permalink.
	 *
	 * @param Entries              $entries     Entries module.
	 * @param object               $competition Competition row.
	 * @param array<string, mixed> $entry       Ranked entry.
	 * @return array{id: int, number: int, score: int, thumb: string}
	 */
	private function image( Entries $entries, object $competition, array $entry ): array {
		$urls = $entries->public_urls( $competition, $entry['image'] );

		return array(
			'id'     => (int) $entry['image']->id,
			'number' => (int) $entry['image']->random_number,
			'score'  => (int) $entry['total_score'],
			'thumb'  => '' !== $urls['thumb'] ? $urls['thumb'] : $urls['full'],
		);
	}

	/**
	 * The page's address for a competition, or one of its categories and grades.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $grade          Grade slug.
	 * @return string
	 */
	private function group_url( int $competition_id, string $category = '', string $grade = '' ): string {
		$args = array(
			'page'        => self::PAGE,
			'competition' => $competition_id,
		);
		if ( '' !== $category ) {
			$args['category'] = rawurlencode( $category );
			$args['grade']    = rawurlencode( $grade );
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}
}
