<?php
/**
 * Edit History — the Edit History card on the product edit page.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists a product's latest recorded changes on its edit page, for users with
 * History view.
 */
class ProductCard {

	/**
	 * Changes listed at most.
	 */
	const LIMIT = 50;

	/**
	 * @return void
	 */
	public function register() {
		// Below the cards that hold the product's own fields.
		add_action( 'storesuite_product_form_after_main_cards', array( $this, 'render' ), 100 );
	}

	/**
	 * Print the card.
	 *
	 * @param \WC_Product|null $product Product being edited, null on the add form.
	 * @return void
	 */
	public function render( $product ) {
		if ( ! $product || ! storesuite_current_user_can( Module::AREA ) ) {
			return;
		}

		$storesuite_changes = self::changes( $product->get_id() );
		include dirname( __DIR__ ) . '/templates/product-card.php';
	}

	/**
	 * The latest changes of one product, newest first.
	 *
	 * @param int $product_id Product ID.
	 * @return array[] Each with `field`, `old`, `new`, `who`, `time` (ISO 8601), `when` and `undone` (whether its edit was taken back).
	 */
	private static function changes( $product_id ) {
		$tracker = ObjectTypes::get( 'product' );
		$changes = array();
		foreach ( EntryRepository::changes_to( 'product', $product_id, self::LIMIT ) as $change ) {
			$changes[] = HistoryPage::values( $tracker, $change )
				+ HistoryPage::byline( $change )
				+ array( 'undone' => null !== $change->undone_at );
		}

		return $changes;
	}
}
