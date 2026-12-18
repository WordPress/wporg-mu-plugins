<?php
/**
 * Register the network REST API endpoints and filters.
 */

namespace WordPressdotorg\MU_Plugins\REST_API;

add_action( 'rest_api_init', __NAMESPACE__ . '\initialize_rest_endpoints' );
add_action( 'rest_api_init', __NAMESPACE__ . '\initialize_rest_contexts' );
add_filter( 'rest_user_query', __NAMESPACE__ . '\modify_user_query_parameters', 10, 2 );
add_filter( 'rest_dispatch_request', __NAMESPACE__ . '\restrict_editor_previews', 10, 3 );

/**
 * Turn on API endpoints.
 *
 * @return void
 */
function initialize_rest_endpoints() {
	require_once __DIR__ . '/endpoints/class-wporg-rest-users-controller.php';

	$users_controller = new Users_Controller();
	$users_controller->register_routes();

	// The Site Quality controller is only needed on the main site. Note: domain check is due to this plugin running on multiple networks.
	if ( 1 === get_current_blog_id() && function_exists( 'get_blog_details' ) && 'wordpress.org' === get_blog_details()->domain ) {
		require_once __DIR__ . '/endpoints/class-wporg-site-quality-controller.php';
	}

	if ( defined( 'WPORG_THEME_DIRECTORY_BLOGID' ) && WPORG_THEME_DIRECTORY_BLOGID === get_current_blog_id() ) {
		require_once __DIR__ . '/endpoints/class-wporg-base-locale-banner-controller.php';
		require_once __DIR__ . '/endpoints/class-wporg-themes-locale-banner-controller.php';
		$locale_banner_controller = new Themes_Locale_Banner_Controller();
		$locale_banner_controller->register_routes();
	}

	if ( class_exists( 'WordPressdotorg\Plugin_Directory\Plugin_Directory' ) ) {
		require_once __DIR__ . '/endpoints/class-wporg-base-locale-banner-controller.php';
		require_once __DIR__ . '/endpoints/class-wporg-plugins-locale-banner-controller.php';
		$locale_banner_controller = new Plugins_Locale_Banner_Controller();
		$locale_banner_controller->register_routes();
	}
}

/**
 * Enable extra contexts.
 */
function initialize_rest_contexts() {
	require_once __DIR__ . '/extras/class-wporg-export-context.php';

	$export_context = new Export_Context();
	$export_context->init();
}

/**
 * Tweak the user query to allow for getting users who aren't blog members.
 *
 * @param array            $prepared_args
 * @param \WP_REST_Request $request
 *
 * @return array
 */
function modify_user_query_parameters( $prepared_args, $request ) {
	// Only for this specific endpoint.
	if ( '/wporg/v1' !== substr( $request->get_route(), 0, 9 ) ) {
		return $prepared_args;
	}

	$prepared_args['blog_id'] = 0; // Avoid check for blog membership.
	unset( $prepared_args['has_published_posts'] ); // Avoid another check for blog membership.

	return $prepared_args;
}

/**
 * Refuse the link, feed and embed previews to people without a writing role on the current site.
 *
 * @param mixed            $result  Dispatch result; null lets the route's callback run.
 * @param \WP_REST_Request $request The request.
 * @param string           $route   The route pattern the request matched.
 *
 * @return mixed The dispatch result, or an error when the preview is refused.
 */
function restrict_editor_previews( mixed $result, \WP_REST_Request $request, string $route ): mixed {
	$is_preview = in_array( $route, array( '/wp-block-editor/v1/url-details', '/oembed/1.0/proxy' ), true )
		|| ( str_starts_with( $route, '/wp/v2/block-renderer/' ) && 'core/rss' === $request['name'] );

	if ( ! $is_preview || can_preview_in_editor() ) {
		return $result;
	}

	// The support forums open embeds to everyone who can post there, but only from known providers.
	if (
		'/oembed/1.0/proxy' === $route
		&& function_exists( 'bbp_current_user_can_publish_topics' )
		&& ( bbp_current_user_can_publish_topics() || bbp_current_user_can_publish_replies() )
	) {
		$request['discover'] = false;
		return $result;
	}

	return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'wporg' ), array( 'status' => 403 ) );
}

/**
 * Whether the current user writes on the current site, or is a super admin.
 *
 * @return bool
 */
function can_preview_in_editor(): bool {
	if ( is_super_admin() ) {
		return true;
	}

	// Ask the roles themselves, since some sites grant post capabilities to any account on the fly.
	foreach ( wp_get_current_user()->roles as $role ) {
		if ( get_role( $role )->has_cap( 'edit_posts' ) ) {
			return true;
		}
	}

	return false;
}
