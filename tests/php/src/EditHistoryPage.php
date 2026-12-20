<?php
/**
 * Reads the History page the way a user does.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Test;

/**
 * Opens the dashboard's History page and reads its entries, for test classes
 * that use the StoreSuiteFixtures trait.
 */
trait EditHistoryPage {

	/**
	 * Switch the Edit history module on for this request.
	 */
	protected function switch_module_on() {
		( require STORESUITE_DIR . '/modules/edit-history/module.php' )->boot();
	}

	/**
	 * Render a page of the dashboard for the current user.
	 *
	 * @param string $endpoint Endpoint.
	 * @param mixed  $value    Its value, e.g. a product ID.
	 * @return string HTML.
	 */
	protected function dashboard_page( $endpoint, $value = '' ) {
		global $wp;

		$kept_vars      = $wp->query_vars;
		$wp->query_vars = array(
			'pagename' => 'storesuite-dashboard',
			$endpoint  => $value,
		);

		try {
			return do_shortcode( '[storesuite_dashboard]' );
		} finally {
			$wp->query_vars = $kept_vars;
		}
	}

	/**
	 * Render the first page of the History page for the current user.
	 *
	 * @return string HTML.
	 */
	protected function history_page() {
		return $this->dashboard_page( 'edit-history' );
	}

	/**
	 * The entries a page of the History page lists, in order.
	 *
	 * @param string|null $html The rendered page; null opens it now.
	 * @return array[] Each with summary, action, who, when, heading (the line that opens the changes), changes (object,
	 *                 field, old, new), undone (whether it is marked so) and undo (the entry its Undo button undoes, null
	 *                 without one).
	 */
	protected function history_entries( $html = null ) {
		$document = new \DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . ( $html ?? $this->history_page() ) );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $document );

		$has_class = static function ( $name ) {
			return 'contains( concat( " ", normalize-space( @class ), " " ), " ' . $name . ' " )';
		};
		$text      = static function ( $query, $context ) use ( $xpath ) {
			$node = $xpath->query( $query, $context )->item( 0 );
			return $node ? trim( preg_replace( '/\s+/u', ' ', $node->textContent ) ) : null;
		};

		$entries = array();
		foreach ( $xpath->query( '//table[' . $has_class( 'storesuite-history-table' ) . ']/tbody/tr' ) as $row ) {
			$changes = array();
			foreach ( $xpath->query( './/li[' . $has_class( 'storesuite-history-change' ) . ']', $row ) as $change ) {
				$changes[] = array(
					$text( 'ancestor::*[' . $has_class( 'storesuite-history-record' ) . ']/*[' . $has_class( 'storesuite-history-object' ) . ']', $change ),
					$text( './/*[' . $has_class( 'storesuite-history-field' ) . ']', $change ),
					$text( './/del', $change ),
					$text( './/ins', $change ),
				);
			}

			$entries[] = array(
				'summary' => $text( './/*[' . $has_class( 'storesuite-history-summary' ) . ']', $row ),
				'action'  => $text( './/*[' . $has_class( 'storesuite-badge' ) . ']', $row ),
				'who'     => $text( './td[@data-title="Who"]', $row ),
				'when'    => $text( './/time', $row ),
				'heading' => $text( './/details/summary', $row ),
				'changes' => $changes,
				'undone'  => (bool) $xpath->query( './/*[' . $has_class( 'storesuite-badge' ) . '][normalize-space() = "Undone"]', $row )->length,
				'undo'    => $xpath->evaluate( 'string( .//button[' . $has_class( 'storesuite-history-undo' ) . ']/@data-entry-id )', $row ) ?: null,
			);
		}

		return $entries;
	}
}
