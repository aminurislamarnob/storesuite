<?php
/**
 * Store Note integration with the StoreSuite Settings screen.
 *
 * @package StoreSuitePro
 */

namespace PluginizeLab\StoreSuitePro\Modules\StoreNote;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An administrator-only handoff note, edited in its own section of
 * StoreSuite's Settings screen (`#/settings/storesuite-pro-store-note`).
 *
 * The module needs no browser script: StoreSuite renders the section from
 * `get_settings_section()` and `get_settings_schema()`.
 */
final class Module extends BaseModule {

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return basename( $this->get_path() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Store Note', 'storesuite-pro' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Keep a short handoff note for store administrators.', 'storesuite-pro' );
	}

	/**
	 * StoreSuite renders and saves the settings; there is nothing to hook.
	 *
	 * @return void
	 */
	public function boot() {}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon() {
		return 'document';
	}

	/**
	 * Sidebar entry for the Settings screen.
	 *
	 * @return array
	 */
	public function get_settings_section() {
		return array(
			'label'       => __( 'Store Note', 'storesuite-pro' ),
			'title'       => __( 'Store Note', 'storesuite-pro' ),
			'description' => __( 'Leave a handoff note that every store administrator can read here.', 'storesuite-pro' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_schema() {
		return array(
			'note' => array(
				'type'        => 'textarea',
				'label'       => __( 'Handoff note', 'storesuite-pro' ),
				'description' => __( 'Plain text. Line breaks are kept.', 'storesuite-pro' ),
				'placeholder' => __( 'For example: the courier changes on Monday; check the pending orders first.', 'storesuite-pro' ),
				'default'     => '',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings() {
		return Settings::get();
	}

	/**
	 * {@inheritDoc}
	 */
	public function update_settings( array $data ) {
		return Settings::update( $data );
	}
}
