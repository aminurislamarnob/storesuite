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
	 * Render the first page of the History page for the current user.
	 *
	 * @return string HTML.
	 */
	protected function history_page() {
		global $wp;

		$kept_vars      = $wp->query_vars;
		$wp->query_vars = array(
			'pagename'     => 'storesuite-dashboard',
			'edit-history' => '',
		);

		try {
			return do_shortcode( '[storesuite_dashboard]' );
		} finally {
			$wp->query_vars = $kept_vars;
		}
	}

	/**
	 * The entries a page of the History page lists, in order.
	 *
	 * @param string|null $html The rendered page; null opens it now.
	 * @return array[] Each with summary, action, who, when, changes (object, field, old, new), undone (whether it is
	 *                 marked so) and undo (the entry its Undo button undoes, null without one).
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
				'changes' => $changes,
				'undone'  => (bool) $xpath->query( './/*[' . $has_class( 'storesuite-badge' ) . '][normalize-space() = "Undone"]', $row )->length,
				'undo'    => $xpath->evaluate( 'string( .//button[' . $has_class( 'storesuite-history-undo' ) . ']/@data-entry-id )', $row ) ?: null,
			);
		}

		return $entries;
	}
}
