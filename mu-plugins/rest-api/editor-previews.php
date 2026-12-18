<?php
/**
 * Offer the block editor's link, feed and embed previews only to people who write on the site.
 *
 * @package WordPressdotorg\MU_Plugins
 */

declare( strict_types = 1 );

namespace WordPressdotorg\MU_Plugins\REST_API;

add_filter( 'rest_dispatch_request', __NAMESPACE__ . '\restrict_editor_previews', 10, 3 );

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

	return new \WP_Error(
		'rest_forbidden',
		__( 'Sorry, you are not allowed to do that.', 'wporg' ),
		array( 'status' => 403 )
	);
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

	// Ask the roles themselves, since some sites grant post editing to any account on the fly.
	foreach ( wp_get_current_user()->roles as $role ) {
		if ( get_role( $role )->has_cap( 'edit_posts' ) ) {
			return true;
		}
	}

	return false;
}
