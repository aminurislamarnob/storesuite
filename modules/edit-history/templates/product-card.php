<?php
/**
 * Edit History — the card on the product edit page.
 *
 * @package StoreSuite
 *
 * @var array[] $storesuite_changes The product's latest changes (see ProductCard::changes()).
 */

use PluginizeLab\StoreSuite\Modules\EditHistory\Module;
use PluginizeLab\StoreSuite\Modules\EditHistory\ProductCard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="storesuite-card storesuite-card-with-header storesuite-mb-24 storesuite-history-card">
	<h3 class="storesuite-card-title" id="storesuite-history-card-title"><?php esc_html_e( 'Edit History', 'storesuite' ); ?></h3>
	<div class="storesuite-card-content">
		<p class="storesuite-history-note">
			<?php
			/* translators: %s: number of changes the card lists at most */
			printf( esc_html__( 'Lists inline edits, bulk edits and undos of them only, up to the last %s changes. Changes made on this page, in WP Admin or by an import are not listed.', 'storesuite' ), esc_html( number_format_i18n( ProductCard::LIMIT ) ) );
			?>
		</p>
		<?php if ( $storesuite_changes ) : ?>
		<div class="storesuite-history-scroll" role="region" aria-labelledby="storesuite-history-card-title" tabindex="0">
			<ul class="storesuite-history-changes">
				<?php foreach ( $storesuite_changes as $storesuite_change ) : ?>
				<li class="storesuite-history-change">
					<span class="storesuite-history-field"><?php echo esc_html( $storesuite_change['field'] ); ?></span>
					<span class="storesuite-history-values">
						<del><?php echo esc_html( '' !== $storesuite_change['old'] ? $storesuite_change['old'] : '—' ); ?></del>
						<span aria-hidden="true">&rarr;</span>
						<ins><?php echo esc_html( '' !== $storesuite_change['new'] ? $storesuite_change['new'] : '—' ); ?></ins>
						<?php if ( $storesuite_change['undone'] ) : ?>
						<span class="storesuite-badge"><?php esc_html_e( 'Undone', 'storesuite' ); ?></span>
						<?php endif; ?>
					</span>
					<span class="storesuite-history-byline">
						<span class="storesuite-history-who"><?php echo esc_html( $storesuite_change['who'] ); ?></span>
						<span aria-hidden="true">&middot;</span>
						<time datetime="<?php echo esc_attr( $storesuite_change['time'] ); ?>"><?php echo esc_html( $storesuite_change['when'] ); ?></time>
					</span>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php else : ?>
		<p class="storesuite-history-empty"><?php esc_html_e( 'No changes recorded yet.', 'storesuite' ); ?></p>
		<?php endif; ?>
		<a class="storesuite-history-link" href="<?php echo esc_url( storesuite_get_navigation_url( Module::ENDPOINT ) ); ?>"><?php esc_html_e( 'View full history', 'storesuite' ); ?></a>
	</div>
</div>
