<?php
/**
 * Employee Manager — frontend login & password setup.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides a frontend-only login experience so staff never touch wp-login.php:
 *  - a `[storesuite_employee_login]` shortcode rendering the login form;
 *  - the posted form signed in over wp_signon, with throttling;
 *  - a secure password-setup flow reached from the welcome email
 *    (`?action=setup&key=…&login=…`);
 *  - redirect + admin-block wiring so staff land on the dashboard.
 */
class LoginHandler {

	const PAGE_OPTION    = 'storesuite_employee_login_page_id';
	const LOGIN_NONCE    = 'storesuite_employee_login';
	const THROTTLE_MAX   = 6;
	const THROTTLE_BLOCK = 900; // 15 minutes.

	/**
	 * Register hooks. Called from Module::boot().
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'storesuite_employee_login', array( $this, 'render' ) );
		self::register_authentication();

		// Send non-logged-in dashboard visitors to our login page.
		add_filter( 'storesuite_login_redirect_url', array( $this, 'login_url' ) );

		// Keep staff roles out of wp-admin regardless of the general setting.
		if ( (bool) Settings::value( 'lock_wp_admin' ) ) {
			add_filter( 'storesuite_always_blocked_admin_roles', array( $this, 'blocked_roles' ) );
		}

		// Handle login + password-setup submissions early (before output).
		add_action( 'template_redirect', array( $this, 'maybe_handle_login' ) );
		add_action( 'template_redirect', array( $this, 'maybe_handle_password_setup' ) );
	}

	/**
	 * Keep account-level suspension in force even while the module is off.
	 *
	 * @return void
	 */
	public static function register_authentication() {
		add_filter( 'authenticate', array( self::class, 'refuse_suspended_employee' ), PHP_INT_MAX );
		add_filter( 'wp_is_application_passwords_available_for_user', array( self::class, 'allow_application_passwords' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Refuse sign-in after the account's credentials have been verified.
	 *
	 * @param \WP_User|\WP_Error|null $user Authentication result.
	 * @return \WP_User|\WP_Error|null
	 */
	public static function refuse_suspended_employee( $user ) {
		if ( $user instanceof \WP_User && ! self::allow_application_passwords( true, $user ) ) {
			return new \WP_Error( 'storesuite_employee_suspended', self::suspension_message() );
		}

		return $user;
	}

	/**
	 * Disable application passwords for suspended employees.
	 *
	 * Store owners are told apart by the capabilities their roles and account
	 * store, not by user_can(): this runs while WordPress is still working
	 * out the signed-in user, and capability filters that ask who is signed
	 * in would start this sign-in again, without end.
	 *
	 * @param bool     $allowed Current availability.
	 * @param \WP_User $user    Account being authenticated.
	 * @return bool
	 */
	public static function allow_application_passwords( $allowed, $user ) {
		return $allowed && ( ! PermissionsEnforcer::is_suspended( $user->ID ) || ! empty( $user->allcaps['manage_woocommerce'] ) );
	}

	/**
	 * Message shown when an employee tries to sign in during suspension.
	 *
	 * @return string
	 */
	public static function suspension_message() {
		return __( 'Your account is suspended. Please contact the store owner.', 'storesuite' );
	}

	/**
	 * Process a posted login form (works without JavaScript). Verifies nonce,
	 * throttles by IP, signs in, and redirects to the dashboard.
	 *
	 * @return void
	 */
	public function maybe_handle_login() {
		if ( ! isset( $_POST['storesuite_login_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['storesuite_login_nonce'] ) ), self::LOGIN_NONCE ) ) {
			return;
		}

		// Honeypot.
		if ( ! empty( $_POST['website'] ) ) {
			return;
		}

		$throttle = 'storesuite_login_throttle_' . md5( self::client_ip() );
		if ( (int) get_transient( $throttle ) >= self::THROTTLE_MAX ) {
			wp_safe_redirect( add_query_arg( 'login', 'throttled', $this->login_url() ) );
			exit;
		}

		$username = isset( $_POST['username'] ) ? sanitize_text_field( wp_unslash( $_POST['username'] ) ) : '';
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password.
		$remember = ! empty( $_POST['remember'] );

		$user = wp_signon(
			array(
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			if ( 'storesuite_employee_suspended' === $user->get_error_code() ) {
				wp_safe_redirect( add_query_arg( 'login', 'suspended', $this->login_url() ) );
				exit;
			}
			$attempts = (int) get_transient( $throttle );
			set_transient( $throttle, $attempts + 1, self::THROTTLE_BLOCK );
			wp_safe_redirect( add_query_arg( 'login', 'failed', $this->login_url() ) );
			exit;
		}

		delete_transient( $throttle );

		$redirect = ( user_can( $user, storesuite_permission_cap( 'access_dashboard' ) ) || user_can( $user, 'manage_woocommerce' ) )
			? storesuite_get_navigation_url()
			: wc_get_page_permalink( 'myaccount' );

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Create the login page on activation (idempotent).
	 *
	 * @return void
	 */
	public static function create_page() {
		$existing = (int) get_option( self::PAGE_OPTION );
		if ( $existing && 'page' === get_post_type( $existing ) && 'trash' !== get_post_status( $existing ) ) {
			return;
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Team Login', 'storesuite' ),
				'post_name'    => 'team-login',
				'post_content' => '[storesuite_employee_login]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);

		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_option( self::PAGE_OPTION, (int) $page_id );
		}
	}

	/**
	 * The login page URL, falling back to My Account if the page is missing.
	 *
	 * @param string $default_url Incoming default URL.
	 * @return string
	 */
	public function login_url( $default_url = '' ) {
		$page_id = (int) get_option( self::PAGE_OPTION );
		$url     = $page_id ? get_permalink( $page_id ) : '';

		if ( $url ) {
			return $url;
		}

		return $default_url ? $default_url : wc_get_page_permalink( 'myaccount' );
	}

	/**
	 * Add the staff roles to the wp-admin blocked list.
	 *
	 * @param string[] $roles Current blocked roles.
	 * @return string[]
	 */
	public function blocked_roles( $roles ) {
		$roles = is_array( $roles ) ? $roles : array();
		return array_values( array_unique( array_merge( $roles, array_keys( Roles::all() ) ) ) );
	}

	/**
	 * Shortcode: render the login form, the password-setup form, or a
	 * "you're signed in" panel.
	 *
	 * @return string
	 */
	public function render() {
		ob_start();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view branch; the setup key is validated in the template.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

		$template = __DIR__ . '/../templates/login-form.php';
		if ( file_exists( $template ) ) {
			$login_handler = $this;
			$login_view    = 'setup' === $action ? 'setup' : 'login';
			include $template;
		}

		return ob_get_clean();
	}

	/**
	 * Process a password-setup form submission from the welcome-email link.
	 *
	 * @return void
	 */
	public function maybe_handle_password_setup() {
		if ( ! isset( $_POST['storesuite_setup_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['storesuite_setup_nonce'] ) ), 'storesuite_password_setup' ) ) {
			return;
		}

		$login = isset( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
		$key   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$pass1 = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password.
		$pass2 = isset( $_POST['pass2'] ) ? (string) wp_unslash( $_POST['pass2'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password.

		$user = check_password_reset_key( $key, $login );
		if ( is_wp_error( $user ) ) {
			wp_safe_redirect( add_query_arg( 'setup', 'expired', $this->login_url() ) );
			exit;
		}

		if ( '' === $pass1 || $pass1 !== $pass2 ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'action' => 'setup',
						'key'    => rawurlencode( $key ),
						'login'  => rawurlencode( $login ),
						'err'    => 'mismatch',
					),
					$this->login_url()
				)
			);
			exit;
		}

		reset_password( $user, $pass1 );

		wp_safe_redirect( add_query_arg( 'setup', 'done', $this->login_url() ) );
		exit;
	}

	/**
	 * Best-effort client IP.
	 *
	 * @return string
	 */
	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Remove the login page on uninstall.
	 *
	 * @return void
	 */
	public static function remove_page() {
		$page_id = (int) get_option( self::PAGE_OPTION );
		if ( $page_id ) {
			wp_delete_post( $page_id, true );
		}
		delete_option( self::PAGE_OPTION );
	}
}
