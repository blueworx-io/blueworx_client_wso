<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets WSO look at a draft page without signing in.
 *
 * The Pages list has a "Private link" under each draft. Anyone with the link sees the saved draft; it stays a
 * draft, hidden from search engines and from everyone else. The link stops working once the page is published.
 */
final class BlueWorx_Draft_Preview {

	private const QUERY_KEY = 'wso-draft';
	private const STATUSES  = array( 'draft', 'pending' );

	/** @var string The page's real status, while it is being read. */
	private $status = '';

	public function __construct() {
		add_filter( 'posts_results', array( $this, 'open' ), 10, 2 );
		add_filter( 'the_posts', array( $this, 'restore_status' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_link' ), 10, 2 );
	}

	/**
	 * Lets the main query show the draft. WordPress checks the status straight after this, so the page is
	 * called published for that check only: restore_status() puts it back before anything is cached.
	 *
	 * @param WP_Post[] $posts Posts found.
	 * @param WP_Query  $query The query.
	 * @return WP_Post[]
	 */
	public function open( $posts, $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_page() || 1 !== count( $posts ) ) {
			return $posts;
		}

		$key  = isset( $_GET[ self::QUERY_KEY ] ) && is_string( $_GET[ self::QUERY_KEY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_KEY ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Compared with the page's own key below.
		$page = reset( $posts );
		if ( 'page' !== $page->post_type || ! in_array( $page->post_status, self::STATUSES, true ) || ! hash_equals( self::get_key( $page->ID ), $key ) ) {
			return $posts;
		}

		$this->status      = $page->post_status;
		$page              = clone $page;
		$page->post_status = 'publish';

		nocache_headers();
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		remove_action( 'template_redirect', 'redirect_canonical' );

		return array( $page );
	}

	/**
	 * @param WP_Post[] $posts Posts found.
	 * @param WP_Query  $query The query.
	 * @return WP_Post[]
	 */
	public function restore_status( $posts, $query ) {
		if ( '' !== $this->status && $query->is_main_query() && $posts ) {
			$posts[0]->post_status = $this->status;
			$this->status          = '';
		}

		return $posts;
	}

	/**
	 * @param string[] $actions Links under the page's name.
	 * @param WP_Post  $page    The page.
	 * @return string[]
	 */
	public function add_link( $actions, $page ) {
		if ( 'page' === $page->post_type && in_array( $page->post_status, self::STATUSES, true ) && current_user_can( 'edit_post', $page->ID ) ) {
			$url = add_query_arg(
				array(
					'page_id'       => $page->ID,
					self::QUERY_KEY => self::get_key( $page->ID ),
				),
				home_url( '/' )
			);

			$actions['wso_private_link'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Private link', 'blueworx-client-wso' ) . '</a>';
		}

		return $actions;
	}

	private static function get_key( int $page_id ): string {
		return substr( wp_hash( 'wso-draft-' . $page_id ), 0, 20 );
	}
}
