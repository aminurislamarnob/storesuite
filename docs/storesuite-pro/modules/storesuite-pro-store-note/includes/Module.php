<?php
/**
 * Store Note integration with the StoreSuite Modules screen.
 *
 * @package StoreSuitePro
 */

namespace PluginizeLab\StoreSuitePro\Modules\StoreNote;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes an administrator-only note and the settings that edit it.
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
	 * The base plugin wires the settings routes and admin assets.
	 *
	 * @return void
	 */
	public function boot() {}

	/**
	 * {@inheritDoc}
	 */
	public function get_admin_tabs() {
		return array(
			array(
				'to'    => '/' . $this->get_slug(),
				'label' => $this->get_name(),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_schema() {
		return array(
			'note' => array(
				'type'        => 'text',
				'label'       => __( 'Handoff note', 'storesuite-pro' ),
				'description' => __( 'Use a short note that other store administrators can read.', 'storesuite-pro' ),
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
