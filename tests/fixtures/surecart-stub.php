<?php
/**
 * A stand-in for the few SureCart and LearnDash calls the upgrade flow makes. Neither plugin is in the
 * test site. Loaded by the test-only mu-plugin (tests/global-setup.js) only while the
 * wso_test_surecart option is set, and reads its subscriptions from that option. Never shipped.
 */

namespace SureCart\Models {

	class User {
		public static function current() {
			return new self();
		}
		public function customerIds() {
			$id = get_user_meta( get_current_user_id(), 'wso_test_customer', true );
			return $id ? array( 'live' => $id ) : array();
		}
	}

	abstract class Wso_Test_Query {
		protected $query = array();
		public static function where( $query ) {
			$self        = new static();
			$self->query = $query;
			return $self;
		}
		public function with( $expand ) {
			return $this;
		}
	}

	class Subscription extends Wso_Test_Query {
		public function get() {
			$data = get_option( 'wso_test_surecart' );
			if ( ! empty( $data['error'] ) ) {
				return new \WP_Error( 'down', 'SureCart did not answer' );
			}
			$found = array();
			foreach ( $data['subscriptions'] as $row ) {
				if ( in_array( $row['customer'], $this->query['customer_ids'], true ) && in_array( $row['status'], $this->query['status'], true ) ) {
					$found[] = self::make( $row );
				}
			}
			return $found;
		}
		private static function make( array $row ) {
			$sub                        = new self();
			$sub->id                    = $row['id'];
			$sub->status                = $row['status'];
			$sub->cancel_at_period_end  = ! empty( $row['cancelling'] );
			$sub->current_period_end_at = $row['ends'] ?? '2027-03-12T09:00:00+00:00';
			$sub->price                 = (object) array(
				'id'      => 'price-of-' . $row['product'],
				'product' => (object) array( 'id' => $row['product'] ),
			);
			$sub->current_period        = (object) array( 'checkout' => (object) array(
				'paid_amount'         => isset( $row['paid'] ) ? 1450 : 0,
				'paid_display_amount' => $row['paid'] ?? '$0',
			) );
			return $sub;
		}
		public function canBeSwitched() {
			return 'active' === $this->status && ! $this->cancel_at_period_end;
		}
	}

	class Price extends Wso_Test_Query {
		public function get() {
			$amounts = array(
				'f91439df-659f-4f04-a4fc-13d1a4416d9e' => '$12',
				'fb7747a0-3ae0-4b4a-8af3-737e249078a1' => '$20',
				'a01e734e-a9e2-413c-a6b3-50ba8969f36a' => '$40',
				'425bbceb-aa96-4db5-b726-cd0fdda70f68' => '$80',
				'b9cc3deb-b32f-46f8-b896-fc19a9acbc3b' => '$15',
				'eed26a2c-4a9b-4432-a5dd-30fdd5061aa9' => '$25',
				'8c23ac08-fdf7-4dbc-9ed0-4ee54a9f75c0' => '$6',
				'b050c47d-9577-4a46-b4c8-37c2dc2122cc' => '$15',
			);
			$prices  = array();
			if ( ! empty( get_option( 'wso_test_surecart' )['no_prices'] ) ) {
				return new \WP_Error( 'down', 'SureCart did not answer' );
			}
			foreach ( $amounts as $product => $amount ) {
				if ( in_array( $product, $this->query['product_ids'], true ) ) {
					$once     = 'b050c47d-9577-4a46-b4c8-37c2dc2122cc' === $product;
					$was      = get_option( 'wso_test_surecart' )['was'] ?? '';
					$prices[] = (object) array(
						'id'                       => 'price-of-' . $product,
						'product'                  => $product,
						'display_amount'           => $amount,
						'amount'                   => 100 * (int) substr( $amount, 1 ),
						'is_on_sale'               => (bool) $was,
						'scratch_display_amount'   => $was,
						'recurring_interval'       => $once ? null : 'year',
						'recurring_interval_count' => $once ? null : 1,
						'ad_hoc'                   => false,
						'archived'                 => false,
					);
				}
			}
			return $prices;
		}
	}
}

namespace {

	class SureCart {
		public static function account() {
			$when = get_option( 'wso_test_surecart' )['upgrades'] ?? 'immediate';
			return (object) array( 'subscription_protocol' => (object) array( 'upgrade_behavior' => $when ) );
		}
	}

	function ld_update_course_access( $user_id, $course_id, $remove = false ) {
		if ( $remove ) {
			return delete_user_meta( $user_id, 'course_' . $course_id . '_access_from' );
		}
		return (bool) update_user_meta( $user_id, 'course_' . $course_id . '_access_from', time() );
	}

	function sfwd_lms_has_access( $course_id, $user_id ) {
		return (bool) get_user_meta( $user_id, 'course_' . $course_id . '_access_from', true );
	}

	function learndash_get_course_certificate_link( $course_id, $user_id ) {
		return home_url( '/certificate-' . $course_id . '/' );
	}

	// Puts a dashboard screen together the way SureCart's DashboardPage block does.
	add_shortcode(
		'wso_test_dashboard',
		function ( $atts ) {
			$list    = $atts['list'] ?? 'sc-subscriptions-list';
			$content = "<$list id=\"customer-list\">Plans</$list>";
			$before  = apply_filters( 'surecart/dashboard/block/before', '', array(), $content );
			$after   = apply_filters( 'surecart/dashboard/block/after', '', array(), $content );
			if ( 'confirm' === ( $_GET['action'] ?? '' ) && 'subscription' === ( $_GET['model'] ?? '' ) ) {
				$content = '<sc-upcoming-invoice id="customer-upcoming-invoice">New Plan</sc-upcoming-invoice>';
			}
			return '<sc-spacing class="sc-customer-dashboard" style="display:block">' . $before . $content . $after . '</sc-spacing>';
		}
	);
}
