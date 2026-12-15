<?php
/**
 * REST controller for saved templates.
 *
 * @package WP_Carousel_Free
 */

namespace ShapedPlugin\WPCarouselFree\Admin\Dashboard;

defined( 'ABSPATH' ) || exit;

/**
 * Serves `/wp/v2/sp_wpcp_template` to the people who edit templates, and no one else.
 *
 * Core's posts controller never looks at `public`: it returns every published post of a
 * REST-enabled type to anyone, logged out included. A template is site-building content
 * that is only ever shown through its shortcode, so reading it over REST takes the same
 * permission as editing it, as core does for reusable blocks (`wp_block`).
 */
class Saved_Templates_REST_Controller extends \WP_REST_Posts_Controller {

	/**
	 * Allow listing templates only to users who can edit them.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$post_type = get_post_type_object( $this->post_type );
		if ( ! $post_type || ! current_user_can( $post_type->cap->edit_posts ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to view saved templates.', 'wp-carousel-free' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return parent::get_items_permissions_check( $request );
	}

	/**
	 * Allow reading a template only to users who can edit it.
	 *
	 * @param \WP_Post $post Post object.
	 * @return bool
	 */
	public function check_read_permission( $post ) {
		return current_user_can( 'edit_post', $post->ID ) && parent::check_read_permission( $post );
	}
}
