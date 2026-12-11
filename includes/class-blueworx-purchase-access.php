<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives a buyer their LearnDash course when SureCart could not link the purchase to their account.
 *
 * Since 4.14.0 SureCart links a purchase to an existing account only when the buyer is signed in to
 * it, because a checkout email proves nothing about who typed it. Its LearnDash integration then skips
 * the purchase, so someone who paid while signed out never gets the course.
 *
 * This class does not make that link: the account must not gain the customer's orders, cards or
 * subscriptions. It only adds the course that was paid for, to the account with the customer's email.
 */
final class BlueWorx_Purchase_Access {

	private const PROVIDER    = 'surecart/learndash-course';
	private const META_PREFIX = '_blueworx_wso_purchase_';

	public function __construct() {
		// After SureCart's own integrations, which run at 9.
		add_action( 'surecart/purchase_created', array( $this, 'give_courses' ), 20 );
		add_action( 'surecart/purchase_invoked', array( $this, 'give_courses' ), 20 );
		add_action( 'surecart/purchase_revoked', array( $this, 'take_back_courses' ), 20 );
	}

	/**
	 * @param mixed $purchase The SureCart purchase.
	 */
	public function give_courses( $purchase ): void {
		if ( ! $this->is_unlinked_live_purchase( $purchase ) || ! function_exists( 'ld_update_course_access' ) || ! function_exists( 'sfwd_lms_has_access' ) ) {
			return;
		}

		$course_ids = $this->get_course_ids( $purchase );
		$user       = $course_ids ? $this->find_buyer( $purchase ) : null;
		if ( ! $user ) {
			return;
		}

		// SureCart can report the same purchase again, after the account has changed its email.
		$holders = $this->get_holders( $purchase );
		if ( $holders && ! in_array( $user->ID, $holders, true ) ) {
			return;
		}

		$ours  = $this->get_given_courses( $user->ID );
		$given = array();

		foreach ( $course_ids as $course_id ) {
			// Access the buyer already had from somewhere else is not ours to take back later.
			if ( ! in_array( $course_id, $ours, true ) && sfwd_lms_has_access( $course_id, $user->ID ) ) {
				continue;
			}

			ld_update_course_access( $user->ID, $course_id );
			$given[] = $course_id;
		}

		if ( $given ) {
			update_user_meta( $user->ID, self::META_PREFIX . sanitize_key( $purchase->id ), $given );
		}
	}

	/**
	 * @param mixed $purchase The SureCart purchase.
	 */
	public function take_back_courses( $purchase ): void {
		if ( ! is_object( $purchase ) || empty( $purchase->id ) || ! function_exists( 'ld_update_course_access' ) ) {
			return;
		}

		$meta_key = self::META_PREFIX . sanitize_key( $purchase->id );

		foreach ( $this->get_holders( $purchase ) as $user_id ) {
			$course_ids = (array) get_user_meta( $user_id, $meta_key, true );
			delete_user_meta( $user_id, $meta_key );

			// A course another purchase also paid for stays.
			foreach ( array_diff( $course_ids, $this->get_given_courses( $user_id ) ) as $course_id ) {
				ld_update_course_access( $user_id, (int) $course_id, true );
			}
		}
	}

	/**
	 * @param mixed $purchase The SureCart purchase.
	 */
	private function is_unlinked_live_purchase( $purchase ): bool {
		// Test-mode checkouts cost nothing, so they never open a course here.
		return is_object( $purchase )
			&& ! empty( $purchase->id )
			&& ! empty( $purchase->live_mode )
			&& empty( $purchase->revoked )
			&& method_exists( $purchase, 'getWPUser' )
			&& ! $purchase->getWPUser();
	}

	/**
	 * The courses set on the product in SureCart, by the same rules SureCart uses.
	 *
	 * @param object $purchase The SureCart purchase.
	 * @return int[]
	 */
	private function get_course_ids( object $purchase ): array {
		if ( empty( $purchase->product_id ) || ! class_exists( '\SureCart\Models\Integration' ) ) {
			return array();
		}

		$integrations = \SureCart\Models\Integration::where( 'model_id', $purchase->product_id )->andWhere( 'provider', self::PROVIDER )->get();
		if ( is_wp_error( $integrations ) ) {
			return array();
		}

		$price_id   = $purchase->price->id ?? $purchase->price ?? null;
		$variant_id = $purchase->variant->id ?? $purchase->variant ?? null;
		$course_ids = array();

		foreach ( (array) $integrations as $integration ) {
			if (
				( ! empty( $integration->price_id ) && $integration->price_id !== $price_id )
				|| ( ! empty( $integration->variant_id ) && $integration->variant_id !== $variant_id )
			) {
				continue;
			}

			$course_ids[] = absint( $integration->integration_id ?? 0 );
		}

		return array_values( array_unique( array_filter( $course_ids ) ) );
	}

	/**
	 * The account whose email is the SureCart customer's own email.
	 *
	 * @param object $purchase The SureCart purchase.
	 */
	private function find_buyer( object $purchase ): ?WP_User {
		$customer = $purchase->customer ?? null;

		if ( ! is_object( $customer ) || empty( $customer->email ) ) {
			if ( empty( $purchase->customer_id ) || ! class_exists( '\SureCart\Models\Customer' ) ) {
				return null;
			}
			$customer = \SureCart\Models\Customer::find( $purchase->customer_id );
		}

		if ( ! is_object( $customer ) || is_wp_error( $customer ) || ! is_email( $customer->email ?? '' ) ) {
			return null;
		}

		$user = get_user_by( 'email', $customer->email );

		return $user ? $user : null;
	}

	/**
	 * The accounts this class has given the purchase's courses to.
	 *
	 * @param object $purchase The SureCart purchase.
	 * @return int[]
	 */
	private function get_holders( object $purchase ): array {
		return array_map(
			'intval',
			get_users(
				array(
					'meta_key' => self::META_PREFIX . sanitize_key( $purchase->id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only for a purchase SureCart did not link, and for a refund.
					'fields'   => 'ID',
				)
			)
		);
	}

	/**
	 * Every course this class has given the user and not taken back.
	 *
	 * @return int[]
	 */
	private function get_given_courses( int $user_id ): array {
		$course_ids = array();

		foreach ( array_keys( (array) get_user_meta( $user_id ) ) as $meta_key ) {
			if ( strpos( (string) $meta_key, self::META_PREFIX ) === 0 ) {
				$course_ids = array_merge( $course_ids, array_map( 'intval', (array) get_user_meta( $user_id, $meta_key, true ) ) );
			}
		}

		return array_values( array_unique( $course_ids ) );
	}
}
