<?php
/**
 * Coupon permission tests: staff holding exactly the Coupons action a
 * request needs get it done, and see only the controls they can use.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Coupon;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Runs the coupon requests as staff with the Employee Manager's capability
 * grants on, as on a live site.
 */
class CouponPermissionsTest extends StoreSuiteAjaxTestCase {

	/**
	 * Whether `manage_woocommerce` was held when a coupon was last written.
	 *
	 * @var bool|null
	 */
	private $owner_cap_at_save;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the grants and record the capability writes run with.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();

		$this->owner_cap_at_save = null;
		$record                  = function () {
			$this->owner_cap_at_save = current_user_can( 'manage_woocommerce' );
		};
		add_action( 'woocommerce_new_coupon', $record );
		add_action( 'woocommerce_update_coupon', $record );
		add_action( 'wp_trash_post', $record );
	}

	/**
	 * A coupon to work on.
	 *
	 * @param string $code Coupon code.
	 * @return int
	 */
	private function coupon( $code = 'spring10' ) {
		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_amount( 10 );

		return $coupon->save();
	}

	public function test_staff_add_edit_and_delete_coupons_with_exactly_those_actions() {
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );
		$added = $this->do_ajax( 'storesuite_add_coupon', array( 'coupon_code' => 'summer5' ), '_storesuite_add_coupon_', 'storesuite_add_coupon_nonce' );
		$this->assertTrue( $added['success'], wp_json_encode( $added ) );
		$this->assertFalse( $this->owner_cap_at_save, 'Coupons are no longer lent manage_woocommerce.' );

		$this->sign_in_as_staff( 'coupons.view', 'coupons.edit' );
		$edited = $this->do_ajax(
			'storesuite_edit_coupon',
			array(
				'coupon_id'   => $added['data']['coupon_id'],
				'coupon_code' => 'summer6',
			),
			'_storesuite_edit_coupon_',
			'storesuite_edit_coupon_nonce'
		);
		$this->assertTrue( $edited['success'], wp_json_encode( $edited ) );
		$this->assertSame( 'summer6', ( new \WC_Coupon( $added['data']['coupon_id'] ) )->get_code() );
		$this->assertFalse( $this->owner_cap_at_save );

		$bulk_edit = $this->do_ajax(
			'storesuite_bulk_edit_coupons',
			array(
				'post'    => array( $added['data']['coupon_id'] ),
				'_status' => 'draft',
			),
			'storesuite_bulk_edit_coupons'
		);
		$this->assertSame( 1, $bulk_edit['data']['updated'], 'The per-coupon edit check passes on the granted WooCommerce capabilities.' );
		$this->assertSame( 'draft', get_post_status( $added['data']['coupon_id'] ) );

		$trash = $this->do_ajax( 'storesuite_bulk_trash_coupons', array( 'coupon_ids' => array( $added['data']['coupon_id'] ) ), 'storesuite_bulk_trash_coupons' );
		$this->assertSame( 'storesuite_forbidden', $trash['data']['code'], 'Edit alone does not trash.' );

		$this->sign_in_as_staff( 'coupons.view', 'coupons.delete' );
		$deleted = $this->do_ajax( 'storesuite_delete_coupon', array( 'coupon_id' => $added['data']['coupon_id'] ), '_storesuite_delete_coupon_', 'storesuite_delete_coupon_nonce' );
		$this->assertTrue( $deleted['success'], wp_json_encode( $deleted ) );
		$this->assertSame( 'trash', get_post_status( $added['data']['coupon_id'] ) );

		$other = $this->coupon();
		$bulk  = $this->do_ajax( 'storesuite_bulk_trash_coupons', array( 'coupon_ids' => array( $other ) ), 'storesuite_bulk_trash_coupons' );
		$this->assertTrue( $bulk['success'], wp_json_encode( $bulk ) );
		$this->assertSame( 'trash', get_post_status( $other ), 'The per-coupon delete check passes on the granted WooCommerce capabilities.' );
	}

	public function test_view_only_staff_see_a_read_only_list() {
		$id = $this->coupon();
		$this->sign_in_as_staff( 'coupons.view' );
		$edit_url = esc_url( storesuite_get_navigation_url( 'edit-coupon' ) . $id );

		$html = $this->render_list();
		$this->assertMatchesRegularExpression( '#<td class="tbl-coupon-code"[^>]*>\s*spring10\s*</td>#', $html, 'The code shows as plain text.' );
		$this->assertStringNotContainsString( $edit_url, $html );
		$this->assertStringNotContainsString( esc_url( storesuite_get_navigation_url( 'add-new-coupon' ) ), $html );
		$this->assertStringNotContainsString( 'storesuite-delete-coupon', $html );
		$this->assertStringNotContainsString( '<option value="edit">', $html );
		$this->assertStringNotContainsString( '<option value="trash">', $html );
		$this->assertStringNotContainsString( 'bulk-action-selector-coupons', $html, 'No bulk menu without a bulk action.' );
		$this->assertStringNotContainsString( 'storesuite-coupon-doaction', $html, 'No Apply button.' );
		$this->assertStringNotContainsString( 'cb-select-all-coupons', $html, 'Nothing to select rows for.' );
		$this->assertStringNotContainsString( 'name="bulk_coupon_ids[]"', $html, 'Nothing to select rows for.' );
		$this->assertStringContainsString( 'storesuite-column-manager-toggle', $html, 'The Columns menu needs no more than view.' );
		$this->assertStringNotContainsString( 'data-title="Actions"', $html, 'No Actions column: a coupon row has no View action.' );
		$this->assertStringNotContainsString( 'storesuite-duplicate-item', $html, 'No Duplicate.' );

		$this->sign_in_as_staff( 'coupons.view', 'coupons.edit' );
		$html = $this->render_list();
		$this->assertStringContainsString( $edit_url, $html );
		$this->assertStringContainsString( '<option value="edit">', $html );
		$this->assertStringContainsString( 'storesuite-coupon-doaction', $html );
		$this->assertStringContainsString( 'cb-select-all-coupons', $html );
		$this->assertStringContainsString( 'name="bulk_coupon_ids[]"', $html );
		$this->assertStringContainsString( 'data-title="Actions"', $html );
		$this->assertStringNotContainsString( 'storesuite-delete-coupon', $html );
		$this->assertStringNotContainsString( 'storesuite-duplicate-item', $html );

		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );
		$html = $this->render_list();
		$this->assertStringContainsString( 'data-title="Actions"', $html, 'Duplicate is a row action of its own.' );
		$this->assertMatchesRegularExpression( '#<button[^>]*storesuite-duplicate-item[^>]*data-object="coupon"[^>]*data-id="' . $id . '"[^>]*>Duplicate</button>#', $html );
		$this->assertStringNotContainsString( 'bulk-action-selector-coupons', $html, 'Duplicate is not a bulk action.' );
		$this->assertStringNotContainsString( 'cb-select-all-coupons', $html );
		$this->assertStringNotContainsString( 'name="bulk_coupon_ids[]"', $html );

		$this->sign_in_as_staff( 'coupons.view', 'coupons.delete', 'coupons.create' );
		$html = $this->render_list();
		$this->assertStringContainsString( 'storesuite-delete-coupon', $html );
		$this->assertStringContainsString( '<option value="trash">', $html );
		$this->assertStringContainsString( esc_url( storesuite_get_navigation_url( 'add-new-coupon' ) ), $html );
	}

	/**
	 * The coupons list as the current user sees it.
	 *
	 * @return string
	 */
	private function render_list() {
		ob_start();
		storesuite_get_template_part( 'coupons/coupons' );
		return ob_get_clean();
	}
}
