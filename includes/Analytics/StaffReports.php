<?php
/**
 * StoreSuite's report access rules for staff.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Analytics;

defined( 'ABSPATH' ) || exit;

class StaffReports {

	/**
	 * Report tabs and the additional area required to see their records.
	 *
	 * @var array<string,string>
	 */
	const REPORTS = array(
		'overview'   => '',
		'revenue'    => '',
		'products'   => '',
		'categories' => '',
		'variations' => '',
		'taxes'      => '',
		'stock'      => '',
		'customers'  => 'customers',
		'orders'     => 'orders',
		'coupons'    => 'coupons',
		'downloads'  => 'orders',
	);

	/**
	 * Whether WooCommerce is building the overview's aggregate indicators.
	 *
	 * @var bool
	 */
	private $aggregating = false;

	/**
	 * Return the staff report keys, or 'all' for store owners.
	 *
	 * @return string[]|string
	 */
	public static function available() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return 'all';
		}

		if ( ! storesuite_current_user_can( 'analytics' ) ) {
			return array();
		}

		return array_keys( array_filter( self::REPORTS, array( self::class, 'can_view_area' ) ) );
	}

	/**
	 * Return the staff report export keys, or 'all' for store owners.
	 *
	 * @return string[]|string
	 */
	public static function exports() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return 'all';
		}

		return storesuite_current_user_can( 'analytics' ) && storesuite_current_user_can( 'customers', 'export' )
			? array( 'customers' )
			: array();
	}

	/**
	 * Filter leaderboard data and preloaded definitions by the same rules.
	 *
	 * @param array $boards Leaderboards from WooCommerce.
	 * @return array
	 */
	public static function filter_leaderboards( array $boards ) {
		$reports = self::available();
		if ( 'all' === $reports || ! current_user_can( storesuite_permission_cap( 'access_dashboard' ) ) ) {
			return $boards;
		}

		return array_values(
			array_filter(
				$boards,
				static function ( $board ) use ( $reports ) {
					return in_array( ( (array) $board )['id'] ?? '', $reports, true );
				}
			)
		);
	}

	/**
	 * Whether a view requires no extra permission, or the user has it.
	 *
	 * @param string $area Additional area.
	 * @return bool
	 */
	private static function can_view_area( $area ) {
		return '' === $area || storesuite_current_user_can( $area );
	}

	/**
	 * Scope WooCommerce's reports capability to individual Analytics endpoints.
	 *
	 * @param array $endpoints Registered REST endpoints.
	 * @return array
	 */
	public function scope_endpoints( array $endpoints ) {
		foreach ( $endpoints as $route => &$handlers ) {
			if ( ! preg_match( '~^/wc-analytics/(?:reports|customers|leaderboards)(?:/|$)~', $route ) ) {
				continue;
			}

			foreach ( $handlers as &$handler ) {
				if ( ! isset( $handler['permission_callback'] ) ) {
					continue;
				}

				$permission                     = $handler['permission_callback'];
				$handler['permission_callback'] = function ( $request ) use ( $permission ) {
					return $this->check_permission( $request, $permission );
				};

				if ( self::is_export_route( $route ) ) {
					$callback            = $handler['callback'];
					$handler['callback'] = $this->staff_export_callback( $callback );
				}

				if ( '/wc-analytics/reports/performance-indicators' === $route ) {
					$callback            = $handler['callback'];
					$handler['callback'] = function ( $request ) use ( $callback ) {
						$previous          = $this->aggregating;
						$this->aggregating = true;
						try {
							return call_user_func( $callback, $request );
						} finally {
							$this->aggregating = $previous;
						}
					};
				}
			}
			unset( $handler );
		}

		return $endpoints;
	}

	/**
	 * Whether a registered route is WooCommerce's report export route, whatever
	 * its type pattern (WooCommerce 11.4 added hyphens to it).
	 *
	 * @param string $route Registered route pattern.
	 * @return bool
	 */
	private static function is_export_route( $route ) {
		return (bool) preg_match( '~^/wc-analytics/reports/\(\?P<type>[^)]+\)/export$~D', $route );
	}

	/**
	 * Bind the WooCommerce job ID while an approved staff export is queued.
	 *
	 * @param callable $callback WooCommerce export handler.
	 * @return callable
	 */
	private function staff_export_callback( $callback ) {
		return static function ( $request ) use ( $callback ) {
			if ( current_user_can( 'manage_woocommerce' ) || ! in_array( 'customers', self::exports(), true ) ) {
				return call_user_func( $callback, $request );
			}

			$sign = array( StaffReportDownloads::class, 'sign_export_id' );
			add_filter( 'woocommerce_admin_export_id', $sign, PHP_INT_MAX, 0 );
			try {
				return call_user_func( $callback, $request );
			} finally {
				remove_filter( 'woocommerce_admin_export_id', $sign, PHP_INT_MAX );
			}
		};
	}

	/**
	 * Apply report rules only to dashboard staff, then run WooCommerce's check.
	 *
	 * @param \WP_REST_Request $request    REST request.
	 * @param callable         $permission WooCommerce's permission callback.
	 * @return bool|\WP_Error
	 */
	private function check_permission( $request, $permission ) {
		if ( current_user_can( 'manage_woocommerce' ) || ! current_user_can( storesuite_permission_cap( 'access_dashboard' ) ) ) {
			return call_user_func( $permission, $request );
		}

		if ( ! storesuite_current_user_can( 'analytics' ) || ! $this->can_access_route( $request ) ) {
			return new \WP_Error( 'storesuite_forbidden', __( 'You do not have permission to access this report.', 'storesuite' ), array( 'status' => rest_authorization_required_code() ) );
		}

		// Older WooCommerce versions check Settings read for leaderboards.
		$leaderboard = 0 === strpos( strtolower( $request->get_route() ), '/wc-analytics/leaderboards' );
		$grant       = static function ( $allowed, $context, $id, $object_type ) use ( $leaderboard ) {
			return $allowed || ( 'read' === $context && ( 'reports' === $object_type || ( $leaderboard && 'settings' === $object_type ) ) );
		};
		add_filter( 'woocommerce_rest_check_permissions', $grant, 21, 4 );
		try {
			return call_user_func( $permission, $request );
		} finally {
			remove_filter( 'woocommerce_rest_check_permissions', $grant, 21 );
		}
	}

	/**
	 * Authorize only the known report routes and methods.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return bool
	 */
	private function can_access_route( $request ) {
		$route = strtolower( $request->get_route() );
		if ( preg_match( '~^/wc-analytics/reports/customers/export(?:/[a-z0-9]+/status)?$~D', $route ) ) {
			return 'customers' === $request->get_param( 'type' ) && in_array( 'customers', self::exports(), true );
		}

		if ( ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}

		if ( preg_match( '~^/wc-analytics/customers(?:/[0-9-]+)?$~D', $route ) ) {
			return self::can_view_area( 'customers' );
		}

		if ( preg_match( '~^/wc-analytics/leaderboards(?:/(\w+))?$~D', $route, $leaderboard ) ) {
			if ( 'allowed' === ( $leaderboard[1] ?? '' ) ) {
				return true;
			}
			$id = $request->get_param( 'leaderboard' );
			return ( ! isset( $leaderboard[1] ) || in_array( $leaderboard[1], self::available(), true ) )
				&& ( null === $id || in_array( $id, self::available(), true ) );
		}

		if ( '/wc-analytics/reports' === $route || preg_match( '~^/wc-analytics/reports/performance-indicators(?:/allowed)?$~D', $route ) ) {
			return true;
		}

		if ( ! preg_match( '~^/wc-analytics/reports/([a-z]+)(/stats|/files)?$~D', $route, $parts ) || ! isset( self::REPORTS[ $parts[1] ] ) ) {
			return false;
		}

		// Grouping stats by coupon labels each group with its coupon code.
		if ( 'coupon' === $request->get_param( 'segmentby' ) && ! self::can_view_area( 'coupons' ) ) {
			return false;
		}

		$aggregate = $this->aggregating && '/stats' === ( $parts[2] ?? '' ) && in_array( $parts[1], array( 'orders', 'coupons', 'downloads' ), true );
		return $aggregate || self::can_view_area( self::REPORTS[ $parts[1] ] );
	}
}
