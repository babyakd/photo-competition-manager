<?php
/**
 * REST endpoint the member page saves the announcements toggle through.
 *
 * @package PhotoCompetitionManager\API
 */

namespace PhotoCompetitionManager\API;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Member_Page_Link;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST photo-comp/v1/member-announcements turns announcements on or off for a
 * member. The member's page key authorises it, as it does the page; there's no
 * login.
 *
 * @since 0.7.0
 */
class Member_Announcements_API {

	/**
	 * Route, under the namespace it shares with Member_Visibility_API.
	 */
	const ROUTE = '/member-announcements';

	/**
	 * The route's URL, for the member page.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( Member_Visibility_API::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Register the route.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Member_Visibility_API::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => array( $this, 'can_save' ),
				'args'                => array(
					'key' => array(
						'type'     => 'string',
						'required' => true,
					),
					'on'  => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Allow the request while the key is a member's.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_save( WP_REST_Request $request ) {
		$member = ( new Member_Page_Link() )->member( (string) $request->get_param( 'key' ) );
		if ( $member ) {
			// Passed on to save(), as Member_Visibility_API does.
			$request->set_param( '_member', $member );
			return true;
		}

		return new WP_Error( 'invalid_member_key', __( "This link has expired or isn't valid.", 'photo-competition-manager' ), array( 'status' => 403 ) );
	}

	/**
	 * Save the choice.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		if ( ! ( new Announcements() )->set( $request->get_param( '_member' ), (bool) $request->get_param( 'on' ) ) ) {
			return new WP_Error( 'not_saved', __( "That choice couldn't be saved.", 'photo-competition-manager' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( array( 'saved' => true ) );
	}
}
