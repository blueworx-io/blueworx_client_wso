<?php
/**
 * Puts the site's pages under the shared page lock.
 *
 * The lock itself is the foundation's copy in blueworx-page-lock/, which locks every new page. This
 * class only handles what that copy cannot know about: pages that already existed when the lock
 * arrived, and the names of the blocks it offers on a locked page.
 *
 * @package BlueWorx_Client_WSO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Locks the pages already built from the sections, once, and tells the lock which blocks are ours.
 */
class BlueWorx_Page_Lock_Setup {

	/**
	 * Option holding the plugin version that last locked the existing pages.
	 *
	 * @var string
	 */
	const DONE_OPTION = 'blueworx_wso_page_lock_done';

	/**
	 * Hooks setup.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_run' ) );
		add_filter( 'blueworx_page_lock_section_namespaces', array( $this, 'section_namespaces' ) );
		// After the lock's own list, at 10.
		add_filter( 'allowed_block_types_all', array( $this, 'only_our_sections' ), 20, 2 );
	}

	/**
	 * The one block namespace this plugin's sections use. Without this the lock would offer every block
	 * outside WordPress's own, including those of any other plugin on the site.
	 *
	 * @return string[]
	 */
	public function section_namespaces(): array {
		return array( 'wso' );
	}

	/**
	 * The lock also offers WordPress's own blocks on a locked page. WSO's pages are made of our sections only.
	 *
	 * @param bool|string[] $allowed Blocks offered so far.
	 * @param object        $context Editor context.
	 * @return bool|string[]
	 */
	public function only_our_sections( $allowed, $context ) {
		if ( ! is_array( $allowed ) || empty( $context->post ) || ! \Blueworx\PageLock\v1\Lock::applies( $context->post->ID ) ) {
			return $allowed;
		}

		return array_values(
			array_filter(
				$allowed,
				static function ( $name ) {
					return 0 === strpos( (string) $name, 'wso/' );
				}
			)
		);
	}

	/**
	 * Locks the existing section pages once per plugin version, the first time an administrator opens
	 * wp-admin. Only an administrator may write the lock, so it cannot run for anyone else.
	 */
	public function maybe_run(): void {
		if ( ! current_user_can( 'manage_options' ) || get_option( self::DONE_OPTION ) === BLUEWORX_CLIENT_WSO_VERSION ) {
			return;
		}

		self::lock_section_pages();
		update_option( self::DONE_OPTION, BLUEWORX_CLIENT_WSO_VERSION, false );
	}

	/**
	 * Locks every page already holding one of the sections, including those in the bin.
	 *
	 * A page an administrator has since unlocked on purpose is left alone: this only adds the lock to
	 * pages that have no setting at all. Must run as an administrator, or the lock refuses the write.
	 *
	 * @return int How many pages were locked.
	 */
	public static function lock_section_pages(): int {
		if ( ! current_user_can( 'manage_options' ) ) {
			return 0;
		}

		$locked = 0;
		// The bin too: a page restored from it keeps its ID, so the lock for new pages would never reach it.
		foreach ( BlueWorx_Blocks::pages_using_sections( true ) as $page ) {
			if ( metadata_exists( 'post', $page->ID, '_blueworx_page_lock' ) ) {
				continue;
			}
			update_post_meta( $page->ID, '_blueworx_page_lock', true );
			++$locked;
		}

		return $locked;
	}
}
