<?php
/**
 * Base class for StoreSuite modules.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Abstracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every StoreSuite module extends this class.
 *
 * A module is a self-contained feature (staff management, customer management,
 * etc.) that lives under the plugin's `modules/` directory and can be activated
 * or deactivated independently via the admin Modules screen.
 *
 * Subclasses must define the static metadata methods. The `boot()` method is
 * called by the ModuleManager when the module is active and StoreSuite has
 * finished loading. Activation and deactivation hooks let modules run one-shot
 * setup or teardown work (creating tables, scheduling cron, flushing rewrites).
 */
abstract class Module {

	const ADMIN_SCRIPT_ENTRY = 'assets/build/admin';

	/**
	 * Absolute path to the module's bootstrap file.
	 *
	 * @var string
	 */
	protected $file = '';

	/**
	 * Constructor.
	 *
	 * @param string $file Absolute path to the module's bootstrap file
	 *                     (e.g. `modules/employee-manager/module.php`). Stored
	 *                     so the module can resolve its own directory/URL.
	 */
	public function __construct( $file = '' ) {
		$this->file = $file;
	}

	/**
	 * Unique slug for the module (kebab-case).
	 *
	 * Used as the directory name under `modules/` and as the identifier stored
	 * in the active-modules option.
	 *
	 * @return string
	 */
	abstract public function get_slug();

	/**
	 * Human-readable module name.
	 *
	 * @return string
	 */
	abstract public function get_name();

	/**
	 * Short description shown on the Modules admin screen.
	 *
	 * @return string
	 */
	public function get_description() {
		return '';
	}

	/**
	 * Admin icon key for the module's card on the Modules screen. Its
	 * Settings section uses the same icon unless `get_settings_section()`
	 * names another one.
	 *
	 * Keys are listed in `src/Components/sectionIcons.js` (`users`,
	 * `inventory`, `document`, …). Unknown keys render the puzzle icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'puzzle';
	}

	/**
	 * Optional video walkthrough URL shown as a play button on the Modules card.
	 *
	 * @return string
	 */
	public function get_video_url() {
		return '';
	}

	/**
	 * Optional documentation URL shown as a docs button on the Modules card.
	 *
	 * @return string
	 */
	public function get_doc_url() {
		return '';
	}

	/**
	 * Module version.
	 *
	 * @return string
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Optional list of plugin slugs the module depends on
	 * (e.g. `array( 'woocommerce/woocommerce.php' )`).
	 *
	 * @return array
	 */
	public function get_requires() {
		return array();
	}

	/**
	 * Module directory path (no trailing slash).
	 *
	 * @return string
	 */
	public function get_path() {
		return untrailingslashit( dirname( $this->file ) );
	}

	/**
	 * Module directory URL (no trailing slash).
	 *
	 * @return string
	 */
	public function get_url() {
		return untrailingslashit( plugins_url( '', $this->file ) );
	}

	/**
	 * Register hooks and services. Called by ModuleManager when the module is
	 * runnable. During normal startup this runs on `storesuite_loaded` before
	 * StoreSuite creates its classes on `init` priority 4.
	 *
	 * @return void
	 */
	abstract public function boot();

	/**
	 * Register the hooks that must stay in force while the module is off,
	 * such as keeping suspended staff signed out. The Manager runs this for
	 * every discovered module, active or not, before it boots the active
	 * ones. Keep it to what must outlive deactivation; the module decides
	 * whether it was ever set up.
	 *
	 * @return void
	 */
	public function boot_always() {}

	/**
	 * Does this module let staff accounts into the dashboard while it is
	 * active? With no active module that does, only store owners get in.
	 *
	 * @return bool
	 */
	public function grants_staff_access() {
		return false;
	}

	/**
	 * What the Modules screen tells the administrator before deactivating
	 * this module. An empty string deactivates it without asking.
	 *
	 * @return string
	 */
	public function get_deactivation_warning() {
		return '';
	}

	/**
	 * One-shot setup work (create tables, seed options, schedule cron).
	 * Called when the user activates the module from the admin screen.
	 *
	 * @return void
	 */
	public function activate() {}

	/**
	 * One-shot teardown work. Called when the user deactivates the module.
	 *
	 * Deactivation is intentionally non-destructive — a module that owns a DB
	 * table or options should leave that data intact here so it survives a
	 * toggle off/on. Destructive cleanup belongs in `uninstall()`.
	 *
	 * @return void
	 */
	public function deactivate() {}

	/**
	 * Permanent teardown. Called from the plugin's root `uninstall.php` (via
	 * `Module\Manager::uninstall_all()`) when StoreSuite itself is deleted.
	 * This is where a module drops its tables and deletes its options — the
	 * one place data removal is expected.
	 *
	 * StoreSuite tears down modules from its own `modules/` directory.
	 * Companion plugins own teardown for the modules they contribute.
	 *
	 * @return void
	 */
	public function uninstall() {}

	/**
	 * Does this module expose configurable settings? While the module is
	 * active and runnable, its schema fields appear in the admin Settings
	 * screen (`#/settings/*`): in the module's own section at
	 * `#/settings/{slug}`, or inside a built-in section for fields that name
	 * one. The Modules screen then shows a "Settings" shortcut on its card.
	 *
	 * @return bool
	 */
	public function has_settings() {
		return false;
	}

	/**
	 * Sidebar metadata for the module's own Settings section (`#/settings/{slug}`).
	 *
	 * Every key is optional; an omitted key falls back to the default shown:
	 *
	 *   array(
	 *       'label'       => get_name(),               // Settings sidebar label
	 *       'title'       => '{Module name} Settings', // form header heading
	 *       'description' => get_description(),        // form header subtitle
	 *       'icon'        => get_icon(),               // admin icon key
	 *       'priority'    => 50,                       // order after built-in sections
	 *   )
	 *
	 * The section is only added when at least one schema field belongs to it
	 * (see the `section` key in `get_settings_schema()`).
	 *
	 * @return array
	 */
	public function get_settings_section() {
		return array();
	}

	/**
	 * Schema describing the module's settings fields. Used by the React app
	 * to render a form generically. Subclasses override this — see
	 * `Settings::get_schema()` in `docs/sample-module/staff-manager/` for an
	 * example.
	 *
	 * Each field is keyed by setting name with the shape:
	 *   array(
	 *       'type'        => 'toggle' | 'text' | 'textarea' | 'number' | 'select',
	 *       'label'       => 'Human label',
	 *       'description' => 'Optional help text',
	 *       'default'     => mixed,
	 *       'options'     => array( value => label ),   // select only
	 *       'min'         => int,                       // number only
	 *       'max'         => int,                       // number only
	 *       'placeholder' => 'Optional placeholder',    // text, textarea, number
	 *       'link'        => array( 'url' => '…', 'label' => '…' ), // optional
	 *       'section'     => 'pagination',              // optional, see below
	 *   )
	 *
	 * `section` places the field inside a built-in Settings section instead
	 * of the module's own one: `general`, `pagination`, `ai` or
	 * `notifications`. Fields without it (or naming the module's slug) stay
	 * in `#/settings/{slug}`. When every field names a built-in section the
	 * module gets no section of its own. Either way the values are read with
	 * `get_settings()` and saved with `update_settings()`, so they stay in
	 * the module's own storage.
	 *
	 * @return array
	 */
	public function get_settings_schema() {
		return array();
	}

	/**
	 * Current setting values, merged with defaults from the schema.
	 *
	 * @return array
	 */
	public function get_settings() {
		return array();
	}

	/**
	 * Persist settings. Implementations should sanitize against the schema
	 * and return the canonical post-save values.
	 *
	 * @param array $data Raw input.
	 * @return array Saved values.
	 */
	public function update_settings( array $data ) {
		unset( $data );
		return $this->get_settings();
	}

	/**
	 * Top-level navigation tabs the module wants to inject into the StoreSuite
	 * admin app while it is active. Each entry has the shape:
	 *
	 * Array shape:
	 *   array(
	 *       'to'    => '/staff-manager',          // React Router path
	 *       'label' => __( 'Staff', 'storesuite' ),
	 *   )
	 *
	 * The React app fetches the modules list, picks up active modules' tabs,
	 * and renders them after the built-in tabs. The matching React route must
	 * be registered in `admin.js`.
	 *
	 * @return array
	 */
	public function get_admin_tabs() {
		return array();
	}

	/**
	 * Enqueue the module's admin React bundle on the StoreSuite settings page.
	 *
	 * The admin entry is `assets/build/admin.js` relative to the module's
	 * bootstrap file. A matching `admin.asset.php` supplies dependencies
	 * and a version. Older bundled modules can still use `script.js`.
	 *
	 * StoreSuite only calls this for runnable modules on its settings page.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {
		$slug         = $this->get_slug();
		$bundled_dir  = 'modules/' . $slug;
		$bundled_path = STORESUITE_DIR . '/' . $bundled_dir;
		$path         = '' === $this->file ? $bundled_path : $this->get_path();
		$entry        = self::ADMIN_SCRIPT_ENTRY;

		if ( $path === $bundled_path && ! is_file( $path . '/' . $entry . '.js' ) ) {
			$entry = 'assets/build/script';
		}

		$file = $path . '/' . $entry . '.js';
		if ( ! is_file( $file ) ) {
			return;
		}

		$url        = '' === $this->file ? STORESUITE_PLUGIN_URL . $bundled_dir : $this->get_url();
		$asset_file = $path . '/' . $entry . '.asset.php';
		$asset      = is_file( $asset_file ) ? include $asset_file : array();
		$deps = array_values(
			array_unique(
				array_merge(
					array( 'storesuite-admin-page', 'wp-hooks' ),
					(array) ( $asset['dependencies'] ?? array() )
				)
			)
		);

		wp_enqueue_script(
			'storesuite-module-' . $slug,
			$url . '/' . $entry . '.js',
			$deps,
			$asset['version'] ?? filemtime( $file ),
			true
		);
	}
}
