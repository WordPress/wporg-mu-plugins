<?php
/**
 * Tests for who gets the block editor's link, feed and embed previews.
 *
 * @package WordPressdotorg\MU_Plugins
 */

declare( strict_types = 1 );

require_once __DIR__ . '/bbpress-functions.php';

/**
 * Checks that the previews answer only people with a writing role on the site.
 */
class Test_Editor_Previews extends WP_UnitTestCase {

	/**
	 * Hands every post capability to every account, the way some sites hand out post editing on the fly.
	 *
	 * @var callable
	 */
	private $grant_post_caps;

	/**
	 * Boot the REST server and grant every post capability to everyone.
	 */
	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$this->grant_post_caps = static function ( array $allcaps ): array {
			foreach ( (array) get_post_type_object( 'post' )->cap as $cap ) {
				$allcaps[ $cap ] = true;
			}
			return $allcaps;
		};
		add_filter( 'user_has_cap', $this->grant_post_caps );
	}

	/**
	 * Remove the grant and the forum role, and reset the REST server.
	 */
	public function tear_down(): void {
		remove_filter( 'user_has_cap', $this->grant_post_caps );
		remove_role( 'forum_poster' );

		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Log in someone whose role lets them post in the forums, but not write posts.
	 *
	 * @param string $forum_cap The forum posting capability the role holds.
	 */
	private function log_in_forum_poster( string $forum_cap = 'publish_replies' ): void {
		add_role(
			'forum_poster',
			'Forum Poster',
			array(
				'read'     => true,
				$forum_cap => true,
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'forum_poster' ) ) );
	}

	/**
	 * Request an embed preview of a post on this site, which core answers without fetching anything.
	 *
	 * @return WP_REST_Response
	 */
	private function request_embed_preview(): WP_REST_Response {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Embedded post' ) );

		$request = new WP_REST_Request( 'GET', '/oembed/1.0/proxy' );
		$request->set_param( 'url', get_permalink( $post_id ) );

		return rest_do_request( $request );
	}

	/**
	 * Someone without a role on the site gets none of the previews, even with every post capability granted.
	 *
	 * @dataProvider data_preview_requests
	 *
	 * @param string $route  The preview route.
	 * @param array  $params The request parameters.
	 */
	public function test_refuses_previews_without_a_role( string $route, array $params ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => '' ) ) );

		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->as_error()->get_error_code() );
	}

	/**
	 * The three preview requests.
	 *
	 * @return array[]
	 */
	public function data_preview_requests(): array {
		return array(
			'link preview'  => array( '/wp-block-editor/v1/url-details', array( 'url' => home_url( '/' ) ) ),
			'feed preview'  => array(
				'/wp/v2/block-renderer/core/rss',
				array(
					'context'    => 'edit',
					'attributes' => array( 'feedURL' => home_url( '/feed/' ) ),
				),
			),
			'embed preview' => array( '/oembed/1.0/proxy', array( 'url' => home_url( '/?p=1' ) ) ),
		);
	}

	/**
	 * A subscriber's role doesn't include writing, so the grants don't earn them previews either.
	 */
	public function test_refuses_previews_to_a_subscriber(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( 403, $this->request_embed_preview()->get_status() );
	}

	/**
	 * Roles that write on the site keep the previews.
	 *
	 * @dataProvider data_writing_roles
	 *
	 * @param string $role The user's role.
	 */
	public function test_offers_previews_to_writing_roles( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$response = $this->request_embed_preview();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Embedded post', $response->get_data()->title );
	}

	/**
	 * Roles that include writing posts.
	 *
	 * @return array[]
	 */
	public function data_writing_roles(): array {
		return array(
			'contributor' => array( 'contributor' ),
			'author'      => array( 'author' ),
		);
	}

	/**
	 * Someone who can post in the forums keeps embed previews, from known providers only.
	 *
	 * @dataProvider data_forum_posting_caps
	 *
	 * @param string $forum_cap The forum posting capability the role holds.
	 */
	public function test_offers_embeds_to_forum_posters( string $forum_cap ): void {
		$this->log_in_forum_poster( $forum_cap );
		$post_id = self::factory()->post->create( array( 'post_title' => 'Embedded post' ) );

		$request = new WP_REST_Request( 'GET', '/oembed/1.0/proxy' );
		$request->set_param( 'url', get_permalink( $post_id ) );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertFalse( $request['discover'] );
	}

	/**
	 * Either forum posting capability on its own.
	 *
	 * @return array[]
	 */
	public function data_forum_posting_caps(): array {
		return array(
			'topics only'  => array( 'publish_topics' ),
			'replies only' => array( 'publish_replies' ),
		);
	}

	/**
	 * Posting in the forums doesn't earn link or feed previews.
	 *
	 * @dataProvider data_link_and_feed_previews
	 *
	 * @param string $route  The preview route.
	 * @param array  $params The request parameters.
	 */
	public function test_refuses_link_and_feed_previews_to_forum_posters( string $route, array $params ): void {
		$this->log_in_forum_poster();

		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );

		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	/**
	 * The link and feed preview requests.
	 *
	 * @return array[]
	 */
	public function data_link_and_feed_previews(): array {
		return array_slice( $this->data_preview_requests(), 0, 2 );
	}

	/**
	 * A super admin keeps the previews on sites where they have no role.
	 *
	 * @group ms-required
	 */
	public function test_offers_previews_to_a_super_admin(): void {
		$this->skipWithoutMultisite();

		$user_id = self::factory()->user->create( array( 'role' => '' ) );
		grant_super_admin( $user_id );
		wp_set_current_user( $user_id );

		$this->assertSame( 200, $this->request_embed_preview()->get_status() );
	}
}
