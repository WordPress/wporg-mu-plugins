<?php
/**
 * Block Name: Latest News
 * Description: A block for use across the whole wp.org network.
 *
 * @package wporg
 */

namespace WordPressdotorg\MU_Plugins\Latest_News;

/**
 * Determines whether we can switch blogs.
 *
 * @return boolean
 */
function should_switch_to_blog() {
	return function_exists( 'is_multisite' ) && is_multisite();
}

/**
 * Renders the `wporg/latest-news` block on server.
 *
 * @param array $attributes The block attributes.
 *
 * @return string Returns the block content with received post items.
 */
function render_block( $attributes ) {
	$defaults      = array(
		'perPage'   => 3,
		'postTypes' => array( 'post' ),
		'taxonomy'  => '',
		'termSlug'  => '',
	);
	$attributes    = wp_parse_args( $attributes, $defaults );
	$blog_switched = false;

	// The switched-to site's types aren't registered here to check viewability, so only known public types are allowed.
	$post_types = array_values( array_intersect( array_map( 'sanitize_key', (array) $attributes['postTypes'] ), array( 'post', 'podcast' ) ) );
	if ( ! $post_types ) {
		$post_types = array( 'post' );
	}

	$taxonomy  = in_array( $attributes['taxonomy'], array( 'category', 'post_tag' ), true ) ? $attributes['taxonomy'] : '';
	$term_slug = $taxonomy ? sanitize_title( $attributes['termSlug'] ) : '';

	$blog_id = isset( $attributes['blogId'] ) ? (int) $attributes['blogId'] : 0;

	/*
	 * Fail closed on an unknown id: switching would re-point $wpdb at a missing table
	 * prefix, and falling through would render the current site's posts as news.
	 * A site that isn't available to visitors fails the same way.
	 *
	 * @todo Prevent switch if Rosetta, Rosetta should use local posts.
	 */
	if ( should_switch_to_blog() && $blog_id ) {
		$site = get_site( $blog_id );
		if ( ! $site || (int) $site->public < 0 || $site->archived || $site->deleted || $site->spam ) {
			return '';
		}
		switch_to_blog( $blog_id );
		$blog_switched = true;
	}

	// finally guarantees restore; an unrestored switch leaks into the rest of the page's queries and capability checks.
	try {
		// Members-only sites are locked by a plugin, not by their visibility setting.
		if ( $blog_switched && in_array( 'subscribers-only.php', (array) get_option( 'active_plugins', array() ), true ) ) {
			return '';
		}

		$cache_key = 'wporg-latest-news-' . $attributes['perPage'];
		if ( array( 'post' ) !== $post_types ) {
			$cache_key .= '-' . implode( '-', $post_types );
		}
		if ( $term_slug ) {
			$cache_key .= '-' . md5( $taxonomy . ':' . $term_slug );
		}
		$posts = get_transient( $cache_key );
		if ( ! $posts ) {
			$query_args = array(
				'numberposts' => $attributes['perPage'],
				'post_type'   => $post_types,
				'post_status' => 'publish',
			);
			if ( $term_slug ) {
				$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => $term_slug,
					),
				);
			}
			$posts = wp_get_recent_posts( $query_args );

			if ( empty( $posts ) ) {
				return __( 'No posts found.', 'wporg' );
			}

			// Set Cache
			set_transient( $cache_key, $posts, HOUR_IN_SECONDS );
		}

		$class_name = '';
		if ( 0 === count( $posts ) % 4 ) {
			$class_name = 'is-4-column';
		} elseif ( 0 === count( $posts ) % 3 ) {
			$class_name = 'is-3-column';
		} elseif ( 0 === count( $posts ) % 2 ) {
			$class_name = 'is-2-column';
		}

		$list_items = '';

		foreach ( $posts as $post ) {
			// A type registered only on the switched-to site would get the post permastruct, so let that site redirect by ID.
			$permalink = post_type_exists( $post['post_type'] ) ? get_permalink( $post['ID'] ) : home_url( '?p=' . $post['ID'] );

			$title_element = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $permalink ),
				esc_html( $post['post_title'] )
			);

			$category_element = '';
			$category         = get_the_category( $post['ID'] );

			if ( ! empty( $category ) ) {
				if ( isset( $category[0] ) ) {
					$category_element = sprintf(
						'<a href="%1$s" class="wp-block-wporg-latest-news__category">%2$s</a>',
						esc_url( get_category_link( $category[0]->term_id ) ),
						esc_html( $category[0]->name )
					);
				}
			}

			// Parse the cached date string directly: a stale post ID in the transient must not break rendering.
			$date         = new \DateTimeImmutable( $post['post_date'], wp_timezone() );
			$date_element = sprintf(
				'<time datetime="%1$s">%2$s</time>',
				esc_attr( $date->format( 'c' ) ),
				esc_html( wp_date( get_option( 'date_format' ), $date->getTimestamp(), null ) )
			);

			$list_items .= sprintf(
				'<li><div class="wp-block-wporg-latest-news__title">%1$s</div> <div class="wp-block-wporg-latest-news__details">%2$s %3$s %4$s</div></li>',
				$title_element,
				$category_element,
				! empty( $category_element ) ? '<span>·</span>' : '',
				$date_element,
			);
		}

		$popular_categories = '';

		if ( $attributes['showCategories'] ) {
			// Get the most popular categories.
			$cache_key               = 'wporg-latest-news-popular-categories';
			$popular_categories_list = get_transient( $cache_key );

			if ( ! $popular_categories_list ) {
				$popular_categories_list = get_categories(
					array(
						'orderby'    => 'count',
						'order'      => 'DESC',
						'number'     => 3,
						'hide_empty' => false,
					)
				);

				// Set Cache
				set_transient( $cache_key, $popular_categories_list, HOUR_IN_SECONDS );
			}

			if ( ! empty( $popular_categories_list ) ) {
				$popular_categories = '<div class="wp-block-wporg-latest-news__popular-categories">Popular categories: ';

				foreach ( $popular_categories_list as $category ) {
					$popular_categories .= sprintf(
						'<a href="%1$s">%2$s</a>, ',
						esc_url( get_category_link( $category->term_id ) ),
						esc_html( $category->name )
					);
				}

				$popular_categories  = rtrim( $popular_categories, ', ' );
				$popular_categories .= '.</div>';
			}
		}

		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => $class_name ) );

		return sprintf(
			'<ul %1$s>%2$s</ul>%3$s',
			$wrapper_attributes,
			$list_items,
			$popular_categories
		);
	} finally {
		if ( $blog_switched ) {
			restore_current_blog();
		}
	}
}

/**
 * Registers the block using the metadata loaded from the `block.json` file.
 * Behind the scenes, it registers also all assets so they can be enqueued
 * through the block editor in the corresponding context.
 *
 * @see https://developer.wordpress.org/reference/functions/register_block_type/
 */
function block_init() {
	register_block_type(
		__DIR__ . '/build',
		array(
			'render_callback' => __NAMESPACE__ . '\render_block',
		)
	);

	register_block_style(
		'wporg/latest-news',
		array(
			'name'  => 'cards',
			'label' => __( 'Cards', 'wporg' ),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\block_init' );
