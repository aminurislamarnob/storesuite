<?php
/**
 * StoreSuite component reference with local fixtures.
 *
 * @package StoreSuite
 */

if ( 'cli-server' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.EnqueuedResources -- This standalone document serves the checkout's assets through its own loopback router.
$storesuite_reference_rows = array(
	array(
		'id'          => 1,
		'name'        => 'Drinkware',
		'slug'        => 'drinkware',
		'description' => 'Cups and mugs',
	),
	array(
		'id'          => 2,
		'name'        => 'Kitchen linens',
		'slug'        => 'kitchen-linens',
		'description' => 'Aprons and tea towels',
	),
	array(
		'id'          => 3,
		'name'        => 'Tableware',
		'slug'        => 'tableware',
		'description' => 'Plates and bowls',
	),
);

$storesuite_reference_orders = array(
	array(
		'number'       => '1042',
		'customer'     => 'Alice Martin',
		'email'        => 'alice@example.com',
		'total'        => '$48.00',
		'status_label' => 'Processing',
		'status_badge' => 'info',
		'refundable'   => true,
	),
	array(
		'number'       => '1043',
		'customer'     => 'Ben Carter',
		'email'        => 'ben@example.com',
		'total'        => '$19.00',
		'status_label' => 'Refunded',
		'status_badge' => 'default',
		'refundable'   => false,
	),
);
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>StoreSuite component reference</title>
	<script id="storesuite-theme-mode">
		( function () {
			try {
				var storedMode = localStorage.getItem( 'storesuite_theme_mode' );
				var prefersDark = window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' ).matches;
				var mode = ( storedMode === 'dark' || storedMode === 'light' ) ? storedMode : ( prefersDark ? 'dark' : 'light' );
				document.documentElement.setAttribute( 'data-theme', mode );
			} catch ( error ) {
				document.documentElement.setAttribute( 'data-theme', 'light' );
			}
		} )();
	</script>
	<link rel="stylesheet" href="/assets/frontend/bootstrap-grid.min.css">
	<link rel="stylesheet" href="/assets/frontend/style.css">
	<link rel="stylesheet" href="/assets/frontend/responsive.css">
	<link rel="stylesheet" href="/assets/frontend/library/sweetalert2.min.css">
	<link rel="stylesheet" href="/reference.css">
</head>
<body>
	<?php storesuite_get_template_part( 'dashboard-icons' ); ?>
	<div class="my-storesuite-container">
		<div class="my-storesuite-wrapper storesuite-reference-wrapper">
			<main class="my-storesuite-page-content storesuite-reference">
				<header class="storesuite-reference-heading">
					<h1>StoreSuite component reference</h1>
					<button type="button" class="storesuite-theme-toggle" aria-label="Toggle dark mode" title="Toggle dark mode" aria-pressed="false">
						<svg class="storesuite-theme-toggle-moon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><g><path d="M13.273,5.865l.831,.303c.328,.12,.586,.373,.707,.693l.307,.82c.146,.391,.519,.65,.936,.65h0c.417,0,.79-.258,.937-.649l.307-.818c.122-.322,.38-.576,.708-.695l.831-.303c.395-.144,.657-.52,.657-.939s-.263-.795-.657-.939l-.831-.303c-.328-.12-.586-.373-.707-.694l-.308-.82c-.146-.391-.52-.649-.937-.649h0c.417,0-.79,.259-.936,.65l-.306,.817c-.122,.322-.38,.576-.708,.695l-.831,.303c-.395,.144-.657,.52-.657,.939s.263,.795,.657,.939Z"/><path d="M22.386,12.003c-.402-.168-.87-.056-1.151,.279-.928,1.106-2.507,1.621-4.968,1.621-3.814,0-6.179-1.03-6.179-6.158,0-2.397,.532-4.019,1.626-4.957,.33-.284,.439-.749,.269-1.15-.17-.4-.571-.646-1.015-.604C5.285,1.572,1,6.277,1,11.977c0,6.062,4.944,10.994,11.022,10.994,5.72,0,10.438-4.278,10.973-9.951,.042-.436-.205-.848-.609-1.017Zm-10.363,8.967c-4.975,0-9.022-4.035-9.022-8.994,0-3.827,2.362-7.105,5.78-8.402-.464,1.134-.692,2.517-.692,4.17,0,7.312,4.668,8.158,8.179,8.158,1.216,0,2.761-.094,4.177-.673-1.306,3.396-4.588,5.74-8.421,5.74Z"/></g><g><circle cx="18.49" cy="11.349" r="1"/><circle cx="13.99" cy="10.766" r="1"/></g></svg>
						<svg class="storesuite-theme-toggle-sun" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M12,17c-2.76,0-5-2.24-5-5s2.24-5,5-5,5,2.24,5,5-2.24,5-5,5Zm0-8c-1.65,0-3,1.35-3,3s1.35,3,3,3,3-1.35,3-3-1.35-3-3-3Zm1-5V1c0-.55-.45-1-1-1s-1,.45-1,1v3c0,.55,.45,1,1,1s1-.45,1-1Zm0,19v-3c0-.55-.45-1-1-1s-1,.45-1,1v3c0,.55,.45,1,1,1s1-.45,1-1ZM5,12c0-.55-.45-1-1-1H1c-.55,0-1,.45-1,1s.45,1,1,1h3c.55,0,1-.45,1-1Zm19,0c0-.55-.45-1-1-1h-3c-.55,0-1,.45-1,1s.45,1,1,1h3c.55,0,1-.45,1-1ZM6.71,6.71c.39-.39,.39-1.02,0-1.41l-2-2c-.39-.39-1.02-.39-1.41,0s-.39,1.02,0,1.41l2,2c.2,.2,.45,.29,.71,.29s.51-.1,.71-.29Zm14,14c.39-.39,.39-1.02,0-1.41l-2-2c-.39-.39-1.02-.39-1.41,0s-.39,1.02,0,1.41l2,2c.2,.2,.45,.29,.71,.29s.51-.1,.71-.29Zm-16,0l2-2c.39-.39,.39-1.02,0-1.41s-1.02-.39-1.41,0l-2,2c-.39,.39-.39,1.02,0,1.41,.2,.2,.45,.29,.71,.29s.51-.1,.71-.29ZM18.71,6.71l2-2c.39-.39,.39-1.02,0-1.41s-1.02-.39-1.41,0l-2,2c-.39,.39-.39,1.02,0,1.41,.2,.2,.45,.29,.71,.29s.51-.1,.71-.29Z"/></svg>
					</button>
				</header>
				<p>Try these dashboard controls with sample data.</p>
				<section aria-labelledby="reference-list-title">
					<div class="storesuite-dashboard-title-wrapper">
						<div class="storesuite-dashboard-title">
							<h2 id="reference-list-title" class="storesuite-page-main-title">Categories</h2>
						</div>
						<?php
						storesuite_get_template_part(
							'shared/list-add-button',
							'',
							array(
								'url'   => '#reference-form',
								'label' => 'Add category',
								'class' => 'storesuite-title-action',
							)
						);
						?>
					</div>
					<div class="storesuite-table-header-part">
						<div class="row align-items-center g-2">
							<div class="col-md-auto storesuite-toolbar-bulk">
								<?php storesuite_get_template_part( 'shared/list-bulk-actions', '', array( 'object_type' => 'category' ) ); ?>
							</div>
							<div class="col-md storesuite-toolbar-search">
								<form id="reference-search" class="storesuite-search-form" role="search">
									<?php storesuite_get_template_part( 'shared/list-search-input', '', array( 'label' => 'Search categories' ) ); ?>
								</form>
							</div>
							<div class="col-md-auto text-md-end storesuite-toolbar-actions">
								<div class="row justify-content-end">
									<div class="col-auto storesuite-toolbar-add">
										<?php
										storesuite_get_template_part(
											'shared/list-add-button',
											'',
											array(
												'url'   => '#reference-form',
												'label' => 'Add category',
											)
										);
										?>
									</div>
									<div class="col-auto">
										<button type="button" class="my-storesuite-button storesuite-filter-toggle" id="storesuite-filter-toggle" aria-label="Filter categories">
											<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 4h20L15 13v5l-6 3v-8z" fill="none" stroke="currentColor" stroke-width="2" /></svg>
											<span class="storesuite-button-label">Filter</span>
										</button>
									</div>
								</div>
							</div>
						</div>
					</div>
					<div class="storesuite-form-group storesuite-reference-controls">
						<label for="reference-list-response">Next list response</label>
						<select id="reference-list-response" class="storesuite-form-control">
							<option value="ready">Sample categories</option>
							<option value="empty">Empty collection</option>
							<option value="fail">Fail once</option>
						</select>
						<button type="submit" class="my-storesuite-button my-storesuite-button-light" form="reference-search">Run search</button>
					</div>
					<p id="reference-list-loading" role="status" hidden>Loading categories…</p>
					<div id="reference-list-error" class="storesuite-notice storesuite-notice-error" hidden>
						<p role="alert">Could not load categories.</p>
						<p class="storesuite-notice-actions"><button type="button" class="my-storesuite-button my-storesuite-button-light" id="reference-retry">Retry</button></p>
					</div>
					<div class="storesuite-table-responsive" role="region" aria-label="Category results" aria-busy="false" id="reference-results">
						<table class="my-storesuite-tbl my-storesuite-product-list-table storesuite-list-table" role="table" aria-label="Sample categories">
							<thead>
								<tr>
									<th scope="col" class="check-column"><?php storesuite_get_template_part( 'shared/list-bulk-checkbox', '', array( 'is_all' => true ) ); ?></th>
									<th scope="col">Category</th><th scope="col">Description</th><th scope="col" class="text-right">Actions</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $storesuite_reference_rows as $storesuite_reference_index => $storesuite_reference_row ) : ?>
									<tr class="storesuite-list-row" role="row" data-reference-id="<?php echo esc_attr( (string) $storesuite_reference_row['id'] ); ?>" data-reference-slug="<?php echo esc_attr( $storesuite_reference_row['slug'] ); ?>" data-reference-row="<?php echo esc_attr( $storesuite_reference_row['name'] ); ?>">
										<td class="check-column"><?php storesuite_get_template_part( 'shared/list-bulk-checkbox', '', array( 'value' => $storesuite_reference_row['id'] ) ); ?></td>
										<td data-title="Category" data-reference-cell="name"><?php echo esc_html( $storesuite_reference_row['name'] ); ?></td>
										<td data-title="Description" data-reference-cell="description"><?php echo esc_html( $storesuite_reference_row['description'] ); ?></td>
										<td data-title="Actions" class="text-right">
											<?php
											storesuite_get_template_part(
												'shared/row-actions',
												'',
												array(
													'row_key'        => 'reference-' . $storesuite_reference_index,
													'row_label'      => $storesuite_reference_row['name'],
													'render_actions' => static function () use ( $storesuite_reference_row ) {
														?>
														<li><a class="dropdown-link" href="#reference-form" data-reference-edit="<?php echo esc_attr( $storesuite_reference_row['name'] ); ?>">Edit</a></li>
														<li><button type="button" class="inline-button dropdown-link storesuite-item-quick-edit" data-object-type="category" data-id="<?php echo esc_attr( (string) $storesuite_reference_row['id'] ); ?>">Quick edit</button></li>
														<li><button type="button" class="inline-button dropdown-link" data-reference-preview="<?php echo esc_attr( $storesuite_reference_row['description'] ); ?>">Preview</button></li>
														<?php
													},
												)
											);
									?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<div id="reference-empty" hidden>
							<?php
							storesuite_get_template_part(
								'not-found',
								'',
								array(
									'title' => 'No categories yet.',
									'desc'  => 'Add a category to start organizing products.',
								)
							);
							?>
						</div>
						<div id="reference-no-match" hidden>
							<?php
							storesuite_get_template_part(
								'not-found',
								'',
								array(
									'title' => 'No matching categories.',
									'desc'  => 'Try a different search or change the filters.',
								)
							);
							?>
						</div>
					</div>
					<p role="status" id="reference-preview"></p>
				</section>
				<section aria-labelledby="reference-orders-title">
					<div class="storesuite-dashboard-title-wrapper">
						<div class="storesuite-dashboard-title">
							<h2 id="reference-orders-title" class="storesuite-page-main-title">Orders</h2>
						</div>
						<?php
						storesuite_get_template_part(
							'shared/list-add-button',
							'',
							array(
								'url'   => '#reference-form',
								'label' => 'Add order',
								'class' => 'storesuite-title-action',
							)
						);
						?>
					</div>
					<div class="storesuite-table-header-part">
						<div class="row align-items-center g-2">
							<div class="col-md-auto storesuite-toolbar-bulk">
								<div class="storesuite-form-group d-flex align-items-center storesuite-bulk-order-actions mb-0">
									<select id="reference-order-bulk-action" class="storesuite-form-control" aria-label="Bulk order actions">
										<option value="-1">Bulk actions</option>
										<option value="processing">Change status to processing</option>
										<option value="completed">Change status to completed</option>
									</select>
									<button type="button" id="reference-order-bulk-apply" class="my-storesuite-button" disabled>Apply</button>
								</div>
							</div>
							<div class="col-md storesuite-toolbar-search">
								<form id="reference-order-search" role="search" class="storesuite-search-form storesuite-order-search-form">
									<?php
									storesuite_get_template_part(
										'shared/list-search-input',
										'',
										array(
											'label'    => 'Search orders',
											'input_id' => 'reference-order-search-input',
										)
									);
									?>
									<div class="storesuite-order-search-filters">
										<select id="reference-order-search-filter" name="search-filter" class="storesuite-form-control" aria-label="Search By">
											<option value="all">All</option>
											<option value="order_id">Order ID</option>
											<option value="customer_email">Customer Email</option>
											<option value="customers">Customers</option>
										</select>
										<button type="submit" class="my-storesuite-button">Search</button>
									</div>
								</form>
							</div>
							<div class="col-md-auto text-md-end storesuite-toolbar-actions">
								<div class="row justify-content-end">
									<div class="col-auto storesuite-toolbar-add">
										<?php
										storesuite_get_template_part(
											'shared/list-add-button',
											'',
											array(
												'url'   => '#reference-form',
												'label' => 'Add order',
											)
										);
										?>
									</div>
								</div>
							</div>
						</div>
					</div>
					<div class="storesuite-table-responsive" role="region" aria-label="Order results" id="reference-order-results">
						<table class="my-storesuite-tbl my-storesuite-product-list-table storesuite-list-table" role="table" aria-label="Sample orders">
							<thead>
								<tr>
									<th scope="col" class="check-column">
										<label class="my-storesuite-checkbox">
											<input type="checkbox" id="cb-select-all-orders" class="my-storesuite-checkbox-input" aria-label="Select all">
											<span class="my-storesuite-checkbox-back"></span>
											<span class="my-storesuite-tick">
												<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
													<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"></path>
												</svg>
											</span>
										</label>
									</th>
									<th scope="col">Order</th>
									<th scope="col">Customer</th>
									<th scope="col">Status</th>
									<th scope="col">Total</th>
									<th scope="col" class="text-right">Actions</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $storesuite_reference_orders as $storesuite_reference_order ) : ?>
									<tr
										class="storesuite-list-row"
										role="row"
										data-order-number="<?php echo esc_attr( $storesuite_reference_order['number'] ); ?>"
										data-order-customer="<?php echo esc_attr( $storesuite_reference_order['customer'] ); ?>"
										data-order-email="<?php echo esc_attr( $storesuite_reference_order['email'] ); ?>"
									>
										<td class="check-column">
											<label class="my-storesuite-checkbox">
												<input type="checkbox" name="bulk_order_ids[]" value="<?php echo esc_attr( $storesuite_reference_order['number'] ); ?>" class="my-storesuite-checkbox-input" aria-label="Select item">
												<span class="my-storesuite-checkbox-back"></span>
												<span class="my-storesuite-tick">
													<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
														<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"></path>
													</svg>
												</span>
											</label>
										</td>
										<td data-title="Order"><a href="#reference-orders-title" data-reference-order-view="<?php echo esc_attr( $storesuite_reference_order['number'] ); ?>">#<?php echo esc_html( $storesuite_reference_order['number'] ); ?></a></td>
										<td data-title="Customer"><?php echo esc_html( $storesuite_reference_order['customer'] . ' (' . $storesuite_reference_order['email'] . ')' ); ?></td>
										<td data-title="Status">
											<span class="storesuite-badge storesuite-badge-<?php echo esc_attr( $storesuite_reference_order['status_badge'] ); ?>" data-order-status-badge>
												<?php echo esc_html( $storesuite_reference_order['status_label'] ); ?>
											</span>
										</td>
										<td data-title="Total"><?php echo esc_html( $storesuite_reference_order['total'] ); ?></td>
										<td data-title="Actions" class="text-right">
											<?php
											storesuite_get_template_part(
												'shared/row-actions',
												'',
												array(
													'row_key'        => 'order-' . $storesuite_reference_order['number'],
													'row_label'      => 'order #' . $storesuite_reference_order['number'],
													'render_actions' => static function () use ( $storesuite_reference_order ) {
														?>
														<li><a class="dropdown-link" href="#reference-orders-title" data-reference-order-view="<?php echo esc_attr( $storesuite_reference_order['number'] ); ?>"><svg width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><use href="#storesuite-icon-view"></use></svg>View</a></li>
														<li><a class="dropdown-link" href="#reference-form" data-reference-edit="<?php echo esc_attr( 'Order #' . $storesuite_reference_order['number'] ); ?>"><svg width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><use href="#storesuite-icon-edit"></use></svg>Edit</a></li>
														<?php if ( $storesuite_reference_order['refundable'] ) : ?>
															<li><button type="button" class="inline-button dropdown-link" data-reference-order-print="<?php echo esc_attr( $storesuite_reference_order['number'] ); ?>"><svg width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><use href="#storesuite-icon-printer"></use></svg>Print invoice</button></li>
														<?php else : ?>
															<li><button type="button" class="inline-button dropdown-link" disabled>Refund issued</button></li>
														<?php endif; ?>
														<?php
													},
												)
											);
									?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<div id="reference-order-no-match" hidden>
							<?php
							storesuite_get_template_part(
								'not-found',
								'',
								array(
									'title' => 'No matching orders.',
									'desc'  => 'Try a different search term or Search By field.',
								)
							);
							?>
						</div>
					</div>
					<p role="status" id="reference-order-status"></p>
				</section>
				<section aria-labelledby="reference-form-title" id="reference-form">
					<h2 id="reference-form-title">Long form with sticky actions</h2>
					<form id="reference-category-form" data-storesuite-dirty-form novalidate>
						<div class="storesuite-card storesuite-card-with-header storesuite-mb-24" data-storesuite-dirty-fields>
							<h3 class="storesuite-card-title">Sample category</h3>
							<div class="storesuite-card-content">
								<div class="storesuite-form-group">
									<label for="reference-category-name">Category name</label>
									<input type="text" id="reference-category-name" name="name" value="Drinkware" class="storesuite-form-control" aria-describedby="reference-category-name-help" required>
									<small id="reference-category-name-help" class="storesuite-form-text">Shown in storefront navigation.</small>
								</div>
								<div class="storesuite-form-group">
									<label for="reference-category-description">Description</label>
									<textarea id="reference-category-description" name="description" rows="4" class="storesuite-form-control">Cups and mugs</textarea>
								</div>
							</div>
						</div>
						<div class="storesuite-form-group storesuite-reference-controls">
							<label for="reference-save-response">Next save response</label>
							<select id="reference-save-response" class="storesuite-form-control">
								<option value="ready">Success</option>
								<option value="fail">Fail once</option>
							</select>
						</div>
						<div class="storesuite-notice storesuite-notice-error" id="reference-save-error" role="alert" hidden>Could not save the sample category.</div>
						<p id="reference-save-status" role="status"></p>
						<div class="storesuite-form-submission-group">
							<div class="storesuite-button-group">
								<button type="submit" class="my-storesuite-button" data-storesuite-form-submit>Save category</button>
								<a href="#reference-list-title" class="my-storesuite-button my-storesuite-button-light">Back to sample list</a>
							</div>
						</div>
						<?php storesuite_get_template_part( 'shared/dirty-form-actions' ); ?>
					</form>
				</section>
				<section aria-labelledby="reference-short-title">
					<h2 id="reference-short-title">Short form with actions at the bottom</h2>
					<form id="reference-short-form" class="storesuite-card" novalidate>
						<div class="storesuite-form-group">
							<label for="reference-note">Internal note</label>
							<input type="text" id="reference-note" class="storesuite-form-control" required>
						</div>
						<div class="storesuite-form-submission-group">
							<div class="storesuite-button-group">
								<button type="submit" class="my-storesuite-button">Save note</button>
								<button type="reset" class="my-storesuite-button my-storesuite-button-light">Clear</button>
							</div>
						</div>
						<p id="reference-note-status" role="status"></p>
					</form>
				</section>
				<div class="storesuite-filter-offcanvas-overlay" id="storesuite-filter-overlay" hidden aria-hidden="true">
					<div class="storesuite-filter-offcanvas" id="storesuite-filter-offcanvas" role="dialog" aria-modal="true" aria-labelledby="reference-filter-title" tabindex="-1">
						<div class="storesuite-filter-offcanvas-header">
							<h3 id="reference-filter-title">Filter categories</h3>
							<button type="button" class="storesuite-filter-close" aria-label="Close">
								<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" /></svg>
							</button>
						</div>
						<div class="storesuite-filter-offcanvas-body">
							<form id="reference-filter" class="storesuite-filters-form-offcanvas">
								<div class="storesuite-form-group">
									<label for="reference-category">Category</label>
									<select id="reference-category" class="storesuite-form-control">
										<option value="">All categories</option>
										<?php foreach ( $storesuite_reference_rows as $storesuite_reference_row ) : ?>
											<option><?php echo esc_html( $storesuite_reference_row['name'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="storesuite-filter-offcanvas-footer">
									<button type="submit" class="my-storesuite-button">Apply filters</button>
									<button type="reset" class="my-storesuite-button storesuite-button-neutral-panel">Reset</button>
								</div>
							</form>
						</div>
					</div>
				</div>
				<?php storesuite_get_template_part( 'shared/list-quick-edit-modal' ); ?>
			</main>
		</div>
	</div>
	<script src="/jquery.min.js"></script>
	<script src="/assets/frontend/global.js"></script>
	<script src="/assets/frontend/script.js"></script>
	<script src="/assets/frontend/library/sweetalert2.min.js"></script>
	<?php if ( is_file( dirname( __DIR__, 2 ) . '/assets/frontend/form-validation.js' ) ) : ?>
		<script src="/assets/frontend/form-validation.js"></script>
	<?php endif; ?>
	<script src="/assets/frontend/dirty-form-actions.js"></script>
	<script src="/reference.js"></script>
	<script src="/assets/frontend/taxonomy-list.js"></script>
</body>
</html>
