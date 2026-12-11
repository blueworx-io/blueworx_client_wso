const { test, expect } = require('@playwright/test');
const { wpEval } = require('./helpers');

// Course access after a purchase SureCart could not link to an account.
//
// Since 4.14.0 SureCart links a purchase to an existing account only when the
// buyer is signed in to it. Its LearnDash integration then skips the purchase,
// so the buyer pays and never gets the course. SureCart and LearnDash are not in
// the harness, so these specs stand in for the few calls the plugin makes to
// them, and fire the actions SureCart fires.

const PRODUCT = 'prod-tournament';
const COURSE = 4886;

const STUBS = `
  eval( 'namespace SureCart\\\\Models;
    class Customer {
      public static function find( $id ) {
        if ( isset( $GLOBALS["customers"][ $id ] ) ) { return (object) array( "id" => $id, "email" => $GLOBALS["customers"][ $id ] ); }
        return new \\\\WP_Error( "not_found", "No customer" );
      }
    }
    class Integration {
      private $product = "";
      private $provider = "";
      public static function where( $field, $value ) { $q = new self(); $q->product = $value; return $q; }
      public function andWhere( $field, $value ) { $this->provider = $value; return $this; }
      public function get() {
        return array_values( array_filter( $GLOBALS["integrations"], function ( $i ) {
          return $i->model_id === $this->product && $i->provider === $this->provider;
        } ) );
      }
    }' );
  function ld_update_course_access( $user_id, $course_id, $remove = false ) {
    if ( $remove ) { return delete_user_meta( $user_id, 'course_' . $course_id . '_access_from' ); }
    return (bool) update_user_meta( $user_id, 'course_' . $course_id . '_access_from', time() );
  }
  function sfwd_lms_has_access( $course_id, $user_id ) {
    return (bool) get_user_meta( $user_id, 'course_' . $course_id . '_access_from', true );
  }
  class Wso_Test_Purchase {
    public $linked = null;
    public function __construct( array $values ) { foreach ( $values as $key => $value ) { $this->$key = $value; } }
    public function getWPUser() { return $this->linked; }
  }
  function wso_purchase( array $values = array() ) {
    return new Wso_Test_Purchase( array_merge( array(
      'id' => 'purchase-1', 'live_mode' => true, 'revoked' => false, 'product_id' => '${PRODUCT}',
      'customer_id' => 'cust-1', 'customer' => 'cust-1', 'price' => 'price-1', 'variant' => null,
    ), $values ) );
  }
  $GLOBALS['customers'] = array( 'cust-1' => 'Buyer@Example.test' );
  $GLOBALS['integrations'] = array(
    (object) array( 'id' => 1, 'model_id' => '${PRODUCT}', 'provider' => 'surecart/learndash-course', 'integration_id' => '${COURSE}', 'price_id' => null, 'variant_id' => null ),
  );
  require_once ABSPATH . 'wp-admin/includes/user.php';
  foreach ( array( 'buyer@example.test', 'other@example.test' ) as $email ) {
    $old = get_user_by( 'email', $email );
    if ( $old ) { wp_delete_user( $old->ID ); }
  }
  $buyer = wp_insert_user( array( 'user_login' => 'wsobuyer', 'user_pass' => wp_generate_password(), 'user_email' => 'buyer@example.test' ) );
  $has = function ( $course = ${COURSE} ) use ( $buyer ) { return sfwd_lms_has_access( $course, $buyer ); };
`;

// Runs the snippet with the stand-ins above and returns what it puts in $out.
function run(snippet) {
  return JSON.parse(wpEval(`${STUBS} $out = array(); ${snippet} echo wp_json_encode( $out );`));
}

test.describe('Course access after a purchase', () => {
  test('a paid purchase SureCart did not link gives the course to the account with that email', () => {
    expect(run(`
      $out['before'] = $has();
      do_action( 'surecart/purchase_created', wso_purchase() );
      $out['after'] = $has();
    `)).toEqual({ before: false, after: true });
  });

  test('a purchase SureCart did link is left to SureCart', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase( array( 'linked' => get_userdata( $buyer ) ) ) );
      $out['has'] = $has();
    `)).toEqual({ has: false });
  });

  test('test-mode and revoked purchases give nothing', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase( array( 'live_mode' => false ) ) );
      $out['test_mode'] = $has();
      do_action( 'surecart/purchase_created', wso_purchase( array( 'revoked' => true ) ) );
      $out['revoked'] = $has();
    `)).toEqual({ test_mode: false, revoked: false });
  });

  test('only the courses set for that product and price are given', () => {
    expect(run(`
      $GLOBALS['integrations'][] = (object) array( 'id' => 2, 'model_id' => '${PRODUCT}', 'provider' => 'surecart/learndash-course', 'integration_id' => '11', 'price_id' => 'price-2', 'variant_id' => null );
      $GLOBALS['integrations'][] = (object) array( 'id' => 3, 'model_id' => 'another', 'provider' => 'surecart/learndash-course', 'integration_id' => '12', 'price_id' => null, 'variant_id' => null );
      $GLOBALS['integrations'][] = (object) array( 'id' => 4, 'model_id' => '${PRODUCT}', 'provider' => 'surecart/user-role', 'integration_id' => '13', 'price_id' => null, 'variant_id' => null );
      do_action( 'surecart/purchase_created', wso_purchase() );
      $out = array( $has(), $has( 11 ), $has( 12 ), $has( 13 ) );
    `)).toEqual([true, false, false, false]);
  });

  test('an unknown customer, or an email with no account, changes nothing', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase( array( 'customer_id' => 'nobody', 'customer' => 'nobody' ) ) );
      $GLOBALS['customers']['cust-2'] = 'other@example.test';
      do_action( 'surecart/purchase_created', wso_purchase( array( 'customer_id' => 'cust-2', 'customer' => 'cust-2' ) ) );
      $out['has'] = $has();
      $out['created'] = (bool) email_exists( 'other@example.test' );
    `)).toEqual({ has: false, created: false });
  });

  test('the account is not linked to the SureCart customer', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase() );
      $out['link'] = get_user_meta( $buyer, 'sc_customer_ids', true );
    `)).toEqual({ link: '' });
  });

  test('a refunded purchase takes back the course it gave', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase() );
      do_action( 'surecart/purchase_created', wso_purchase() );
      $out['given'] = $has();
      do_action( 'surecart/purchase_revoked', wso_purchase( array( 'revoked' => true ) ) );
      $out['refunded'] = $has();
    `)).toEqual({ given: true, refunded: false });
  });

  test('a refund never takes away access the buyer already had', () => {
    expect(run(`
      ld_update_course_access( $buyer, ${COURSE} );
      do_action( 'surecart/purchase_created', wso_purchase() );
      do_action( 'surecart/purchase_revoked', wso_purchase( array( 'revoked' => true ) ) );
      $out['has'] = $has();
    `)).toEqual({ has: true });
  });

  test('a refund of one of two purchases of a course leaves the other in place', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase() );
      do_action( 'surecart/purchase_created', wso_purchase( array( 'id' => 'purchase-2' ) ) );
      do_action( 'surecart/purchase_revoked', wso_purchase( array( 'revoked' => true ) ) );
      $out['one_left'] = $has();
      do_action( 'surecart/purchase_revoked', wso_purchase( array( 'id' => 'purchase-2', 'revoked' => true ) ) );
      $out['none_left'] = $has();
    `)).toEqual({ one_left: true, none_left: false });
  });

  test('a restored purchase gives the course back', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase() );
      do_action( 'surecart/purchase_revoked', wso_purchase( array( 'revoked' => true ) ) );
      do_action( 'surecart/purchase_invoked', wso_purchase() );
      $out['has'] = $has();
    `)).toEqual({ has: true });
  });

  test('one purchase never gives the course to a second account', () => {
    expect(run(`
      do_action( 'surecart/purchase_created', wso_purchase() );
      wp_update_user( array( 'ID' => $buyer, 'user_email' => 'moved@example.test' ) );
      $second = wp_insert_user( array( 'user_login' => 'wsosecond', 'user_pass' => wp_generate_password(), 'user_email' => 'buyer@example.test' ) );
      do_action( 'surecart/purchase_created', wso_purchase() );
      $out['first'] = $has();
      $out['second'] = sfwd_lms_has_access( ${COURSE}, $second );
      wp_delete_user( $second );
      wp_delete_user( $buyer );
    `)).toEqual({ first: true, second: false });
  });
});
