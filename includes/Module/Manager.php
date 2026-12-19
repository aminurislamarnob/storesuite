<?php
/**
 * Module discovery and lifecycle manager.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Module;

use PluginizeLab\StoreSuite\Abstracts\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discovers modules under `modules/<slug>/module.php`, tracks which ones the
 * site administrator has activated, and boots them after StoreSuite is loaded.
 *
 * Active module slugs are persisted in the `storesuite_active_modules` option
 * (a plain array of slugs). Use `is_active()` and `get_active()` to read
 * selections for discovered modules, and `get_runnable()` for runtime work.
 */
class Manager {

	const ACTIVE_OPTION = 'storesuite_active_modules';

	const REGISTRATION_ACTION = 'storesuite_collect_modules';

	/**
	 * Map of slug => Module instance for every module discovered on disk.
	 *
	 * @var Module[]
	 */
	private $modules = array();

	/**
	 * Prototype instances cached per resolved bootstrap file path.
	 *
	 * `include_once` returns a bootstrap's Module only on its first inclusion
	 * in a PHP process and `true` thereafter. Caching a clone lets repeated
	 * Manager instances (e.g. `uninstall.php` or tests) obtain fresh instances
	 * without re-executing bootstrap files.
	 *
	 * @var array<string, Module>
	 */
	private static $bootstrap_modules = array();

	/**
	 * Whether discovery has run yet.
	 *
	 * @var bool
	 */
	private $discovered = false;

	/**
	 * Wire the manager into the StoreSuite lifecycle.
	 */
	public function __construct() {
		// Discover and boot modules before StoreSuite creates its init-time classes.
		add_action( 'storesuite_loaded', array( $this, 'boot_active' ) );
	}

	/**
	 * Root directory holding all bundled modules.
	 *
	 * @return string
	 */
	public function get_modules_dir() {
		/**
		 * Filter the modules directory. Useful for tests or for sites that want
		 * to load modules from a custom location.
		 *
		 * @param string $dir Absolute path, no trailing slash.
		 */
		return untrailingslashit( apply_filters( 'storesuite_modules_dir', STORESUITE_DIR . '/modules' ) );
	}

	/**
	 * Scan the modules directory and build the registry.
	 *
	 * Each subdirectory containing a `module.php` is loaded; the bootstrap is
	 * expected to return a Module instance. Third-party code can contribute
	 * modules through the collection action or the legacy registration filter.
	 *
	 * @return void
	 */
	public function discover() {
		if ( $this->discovered ) {
			return;
		}
		$this->discovered = true;

		$dir = $this->get_modules_dir();

		// Collect extension modules even when the bundled directory is absent.
		if ( is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/*/module.php' ) as $bootstrap ) {
				$resolved = realpath( $bootstrap );
				$key      = false !== $resolved ? $resolved : $bootstrap;

				// `include_once` returns the bootstrap's Module only on its first
				// inclusion in a PHP process; subsequent includes return `true`.
				$module = include_once $bootstrap;

				if ( $module instanceof Module ) {
					self::$bootstrap_modules[ $key ] = clone $module;
				} elseif ( true === $module && isset( self::$bootstrap_modules[ $key ] ) ) {
					$module = clone self::$bootstrap_modules[ $key ];
				}

				$this->register_module( $module );
			}
		}

		$contributions = array();
		$collect       = static function ( $module ) use ( &$contributions ) {
			$contributions[] = $module;
		};

		/**
		 * Collect extension modules after bundled discovery, before module boot.
		 *
		 * Call the collector during this action to contribute a Module instance.
		 * A slug already registered by StoreSuite or an earlier contribution wins.
		 *
		 * @param callable $collect Receives a Module instance.
		 */
		do_action( self::REGISTRATION_ACTION, $collect );

		foreach ( $contributions as $module ) {
			$this->register_module( $module );
		}

		/**
		 * Contribute additional modules through the legacy registration filter.
		 *
		 * The registry keeps bundled modules and modules added by the collection
		 * action even if the returned array omits or replaces those entries.
		 *
		 * @param Module[] $modules Map of slug => Module instance.
		 */
		$registered = apply_filters( 'storesuite_register_modules', $this->modules );

		if ( is_array( $registered ) && $registered !== $this->modules ) {
			foreach ( $registered as $module ) {
				$this->register_module( $module );
			}
		}
	}

	/**
	 * Validate a discovered/registered value and add it to the registry.
	 *
	 * Silently ignores anything that isn't a `Module` with a non-empty slug,
	 * and never lets a later registration clobber an already-registered slug.
	 *
	 * @param mixed $module Candidate module instance.
	 * @return void
	 */
	private function register_module( $module ) {
		if ( ! $module instanceof Module ) {
			return;
		}

		$slug = $module->get_slug();
		if ( empty( $slug ) || isset( $this->modules[ $slug ] ) ) {
			return;
		}

		$this->modules[ $slug ] = $module;
	}

	/**
	 * Run every discovered module's always-on hooks, then boot every active
	 * module. Fires a per-module action so other code can hang behavior on a
	 * specific module being loaded.
	 *
	 * @return void
	 */
	public function boot_active() {
		foreach ( $this->get_all() as $module ) {
			$module->boot_always();
		}

		foreach ( $this->get_runnable() as $module ) {
			$module->boot();

			/**
			 * Fired after a single module finishes booting.
			 *
			 * @param Module $module The module instance.
			 */
			do_action( 'storesuite_module_' . $module->get_slug() . '_loaded', $module );
		}

		/**
		 * Fired after all active modules are loaded.
		 *
		 * @param Manager $manager The module manager.
		 */
		do_action( 'storesuite_modules_loaded', $this );
	}

	/**
	 * Every discovered module, keyed by slug.
	 *
	 * @return Module[]
	 */
	public function get_all() {
		$this->discover();
		return $this->modules;
	}

	/**
	 * Discovered modules selected by the administrator, keyed by slug.
	 *
	 * @return Module[]
	 */
	public function get_active() {
		$active = $this->get_active_slugs();
		return array_intersect_key( $this->get_all(), array_flip( $active ) );
	}

	/**
	 * Selected modules whose requirements are currently met, keyed by slug.
	 *
	 * @return Module[]
	 */
	public function get_runnable() {
		return array_filter(
			$this->get_active(),
			function ( $module ) {
				return ! $this->get_missing_requirements( $module->get_slug() );
			}
		);
	}

	/**
	 * Read the full selection, including modules from absent providers.
	 *
	 * @return string[]
	 */
	private function get_saved_slugs() {
		return (array) get_option( self::ACTIVE_OPTION, array() );
	}

	/**
	 * Selected slugs that are currently registered.
	 *
	 * @return string[]
	 */
	public function get_active_slugs() {
		return array_values( array_intersect( $this->get_saved_slugs(), array_keys( $this->get_all() ) ) );
	}

	/**
	 * Does an active module let staff accounts into the dashboard?
	 *
	 * @return bool
	 */
	public function grants_staff_access() {
		foreach ( $this->get_active() as $module ) {
			if ( $module->grants_staff_access() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is the module active?
	 *
	 * @param string $slug Module slug.
	 * @return bool
	 */
	public function is_active( $slug ) {
		return in_array( $slug, $this->get_active_slugs(), true );
	}

	/**
	 * Activate a module: persist the slug and run its `activate()` hook.
	 *
	 * @param string $slug Module slug.
	 * @return bool True if the module is selected, false on failure.
	 */
	public function activate( $slug ) {
		$modules = $this->get_all();
		if ( ! isset( $modules[ $slug ] ) ) {
			return false;
		}

		// Refuse activation when a declared dependency plugin is missing.
		if ( $this->get_missing_requirements( $slug ) ) {
			return false;
		}

		$saved = $this->get_saved_slugs();
		if ( ! in_array( $slug, $saved, true ) ) {
			$saved[] = $slug;
			if ( ! update_option( self::ACTIVE_OPTION, array_values( $saved ) ) ) {
				return false;
			}

			$modules[ $slug ]->activate();
			$this->flag_rewrite_flush();

			do_action( 'storesuite_module_activated', $slug, $modules[ $slug ] );
		}

		return true;
	}

	/**
	 * Plugin dependencies a module declares (via `get_requires()`) that are not
	 * currently active. Empty array means every requirement is satisfied.
	 *
	 * @param string $slug Module slug.
	 * @return string[] Plugin basenames (e.g. `woocommerce/woocommerce.php`) that are missing.
	 */
	public function get_missing_requirements( $slug ) {
		$modules = $this->get_all();
		if ( ! isset( $modules[ $slug ] ) ) {
			return array();
		}

		$missing = array();
		foreach ( (array) $modules[ $slug ]->get_requires() as $plugin ) {
			if ( $plugin && ! $this->is_plugin_active( (string) $plugin ) ) {
				$missing[] = (string) $plugin;
			}
		}

		return $missing;
	}

	/**
	 * Thin wrapper over core `is_plugin_active()`, loading the admin plugin
	 * helpers on the front end where they aren't included by default.
	 *
	 * @param string $plugin Plugin basename.
	 * @return bool
	 */
	private function is_plugin_active( $plugin ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $plugin );
	}

	/**
	 * Run every discovered module's non-destructive `deactivate()` teardown
	 * without changing `storesuite_active_modules`. Used on uninstall when data
	 * is preserved so background schedules stop cleanly.
	 *
	 * @return void
	 */
	public function deactivate_all() {
		foreach ( $this->get_all() as $module ) {
			$module->deactivate();
		}
	}

	/**
	 * Run every discovered module's `uninstall()` teardown. Intended to be
	 * called from the plugin's root `uninstall.php` when StoreSuite is deleted,
	 * giving each module a chance to drop its tables and options.
	 *
	 * @return void
	 */
	public function uninstall_all() {
		foreach ( $this->get_all() as $module ) {
			$module->uninstall();
		}
	}

	/**
	 * Deactivate a module: remove the slug and run its `deactivate()` hook.
	 *
	 * @param string $slug Module slug.
	 * @return bool True on success, false on failure.
	 */
	public function deactivate( $slug ) {
		$modules = $this->get_all();
		if ( ! isset( $modules[ $slug ] ) ) {
			return false;
		}

		$saved = $this->get_saved_slugs();
		if ( in_array( $slug, $saved, true ) ) {
			if ( ! update_option( self::ACTIVE_OPTION, array_values( array_diff( $saved, array( $slug ) ) ) ) ) {
				return false;
			}

			$modules[ $slug ]->deactivate();
			$this->flag_rewrite_flush();

			do_action( 'storesuite_module_deactivated', $slug, $modules[ $slug ] );
		}

		return true;
	}

	/**
	 * Ask StoreSuite to flush rewrite rules on the next request.
	 *
	 * Modules can register their own rewrite endpoints during `boot()`. Those
	 * rules only become routable after `flush_rewrite_rules()` runs, so any
	 * activation/deactivation toggles need to trigger one. We reuse the
	 * existing `storesuite_flush_rewrite_rules` option that
	 * `StoreSuite::maybe_flush_rewrite_rules()` handles on `init`.
	 */
	private function flag_rewrite_flush() {
		update_option( 'storesuite_flush_rewrite_rules', 1 );
	}
}
