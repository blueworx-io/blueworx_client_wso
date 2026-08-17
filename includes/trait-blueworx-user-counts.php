<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait BlueWorx_User_Counts {

	protected function cached_count_users(): array {
		$cached = get_transient( 'blueworx_labs_count_users' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$counts = count_users();
		$counts = is_array( $counts ) ? $counts : array();
		set_transient( 'blueworx_labs_count_users', $counts, 300 );

		return $counts;
	}
}
