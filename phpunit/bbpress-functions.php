<?php
/**
 * Stand-ins for the bbPress functions the mu-plugins check for, since the tests don't load bbPress.
 *
 * @package WordPressdotorg\MU_Plugins
 */

declare( strict_types = 1 );

if ( ! function_exists( 'bbp_current_user_can_publish_topics' ) ) {
	/**
	 * Whether the current user can publish forum topics.
	 *
	 * @return bool
	 */
	function bbp_current_user_can_publish_topics(): bool {
		return wp_get_current_user()->has_cap( 'publish_topics' );
	}

	/**
	 * Whether the current user can publish forum replies.
	 *
	 * @return bool
	 */
	function bbp_current_user_can_publish_replies(): bool {
		return wp_get_current_user()->has_cap( 'publish_replies' );
	}
}
