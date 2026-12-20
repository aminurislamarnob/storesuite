#!/usr/bin/env bash
#
# Provision a WordPress site for the StoreSuite Playwright suite.
#
# Requirements: a running WordPress install reachable by wp-cli, with the
# WooCommerce and StoreSuite plugin directories present under wp-content.
# Point WP_CLI at a wrapper for remote/wp-env use, e.g.:
#   WP_CLI="npx wp-env run cli wp" bash tests/pw/bin/e2e-provision.sh
set -euo pipefail

WP_CLI="${WP_CLI:-wp}"

# A media-library image titled "E2E Image", for the image pickers (ACF image
# field, Rank Math social images). Re-runnable: imported once.
seed_e2e_image() {
	# At least 200x200: Rank Math and Yoast drop smaller Open Graph images.
	# A unique marker keeps stray PHP notices on stdout from being mistaken for a match.
	if ! $WP_CLI eval 'echo get_posts( [ "post_type" => "attachment", "title" => "E2E Image", "fields" => "ids" ] ) ? "E2E_IMAGE_PRESENT" : "E2E_IMAGE_MISSING";' | grep -q E2E_IMAGE_PRESENT; then
		$WP_CLI media import "$( cd "$( dirname "$0" )/../../.." && pwd )/.wordpress-org/icon-256x256.png" --title="E2E Image"
	fi
}

$WP_CLI plugin activate woocommerce
# WooCommerce sends the first wp-admin load after its activation to its setup
# wizard and exits. WP-CLI 3 loads `wp plugin` commands as wp-admin, so that
# exit would silently end the next command; clear the redirect first.
$WP_CLI transient delete _wc_activation_redirect --context=cli
$WP_CLI plugin activate storesuite
if ! $WP_CLI plugin is-active storesuite --context=cli; then
	echo "StoreSuite did not activate." >&2
	exit 1
fi
$WP_CLI eval 'if ( ! pluginizelab_storesuite()->modules->activate( "inventory-manager" ) ) { WP_CLI::error( "Inventory Manager could not be activated." ); }'
$WP_CLI eval 'if ( ! pluginizelab_storesuite()->modules->activate( "customers" ) ) { WP_CLI::error( "Customer CRM could not be activated." ); }'
$WP_CLI eval 'if ( ! pluginizelab_storesuite()->modules->activate( "employee-manager" ) ) { WP_CLI::error( "Employee Manager could not be activated." ); }'
$WP_CLI eval 'if ( ! pluginizelab_storesuite()->modules->activate( "product-reviews" ) ) { WP_CLI::error( "Product Reviews could not be activated." ); }'
$WP_CLI eval 'if ( ! pluginizelab_storesuite()->modules->activate( "edit-history" ) ) { WP_CLI::error( "Edit History could not be activated." ); }'
# Optional: the ACF integration spec skips itself when the plugin is absent.
$WP_CLI plugin activate advanced-custom-fields || echo "ACF not installed; skipping."
# Optional: the shipment tracking spec skips itself when the plugin is absent.
$WP_CLI plugin activate woo-advanced-shipment-tracking || echo "Advanced Shipment Tracking not installed; skipping."

# Optional: Yoast SEO, for the product SEO specs (they skip themselves without it).
# Not fatal: current Yoast releases refuse to install on older WordPress versions,
# and those specs skipping is the right outcome there.
if [ "${E2E_WITH_YOAST:-false}" = "true" ]; then
	$WP_CLI plugin install wordpress-seo --activate \
		|| echo "Yoast SEO could not be installed here; the product SEO specs will skip."
	mu_dir="$( $WP_CLI eval 'echo WPMU_PLUGIN_DIR;' )"
	mkdir -p "$mu_dir"
	cp "$( dirname "$0" )/storesuite-e2e-yoast-image.php" "$mu_dir/storesuite-e2e-yoast-image.php"
	echo "Yoast image seed helper installed at $mu_dir/storesuite-e2e-yoast-image.php"
fi

# Optional: Rank Math SEO, for the Rank Math product and term SEO specs (they skip
# themselves unless Rank Math is the dashboard SEO editor, i.e. the only SEO
# plugin or chosen in the StoreSuite settings while Yoast is also active).
# Rank Math stays dormant until registration is skipped or connected.
if [ "${E2E_WITH_RANK_MATH:-false}" = "true" ]; then
	$WP_CLI plugin install seo-by-rank-math --activate \
		|| echo "Rank Math SEO could not be installed here; the Rank Math SEO specs will skip."
	$WP_CLI option update rank_math_registration_skip 1
	$WP_CLI option update rank_math_wizard_completed 1
	# Rank Math's "Add SEO Controls" is off for product taxonomies on install,
	# and their archive templates may never have been saved: switch the
	# controls on and save its own term defaults where missing.
	$WP_CLI eval '
		$titles = get_option( "rank-math-options-titles", array() );
		$titles = is_array( $titles ) ? $titles : array();
		foreach ( array( "product_cat", "product_tag", "product_brand" ) as $tax ) {
			$titles[ "tax_{$tax}_add_meta_box" ] = "on";
			$titles += array(
				"tax_{$tax}_title"       => "%term% %sep% %sitename%",
				"tax_{$tax}_description" => "%term_description%",
			);
		}
		update_option( "rank-math-options-titles", $titles );
	' || echo "Rank Math term SEO controls could not be switched on; the Rank Math term SEO specs will skip."
	# The Advanced tab (robots, canonical URL, breadcrumb title) needs Rank Math's
	# Advanced Mode; the breadcrumb title also needs its breadcrumbs.
	$WP_CLI eval '
		$general = get_option( "rank-math-options-general", array() );
		$general = is_array( $general ) ? $general : array();
		$general["setup_mode"]  = "advanced";
		$general["breadcrumbs"] = "on";
		update_option( "rank-math-options-general", $general );
	' || echo "Rank Math Advanced Mode could not be switched on; the Rank Math Advanced tab specs will skip."
	# The primary category select needs a primary taxonomy for products.
	$WP_CLI eval '
		$titles = get_option( "rank-math-options-titles", array() );
		$titles = is_array( $titles ) ? $titles : array();
		$titles["pt_product_primary_taxonomy"] = "product_cat";
		update_option( "rank-math-options-titles", $titles );
	' || echo "Rank Math primary taxonomy could not be set; the primary category specs will skip."
	# The social image specs pick this image (or upload one without it).
	seed_e2e_image
fi

# Optional: both supported PDF invoice plugins, for the invoice documents spec
# (it skips each plugin that is not active). PDF Invoices & Packing Slips turns
# its documents on during its first wp-admin visit, so that step runs here.
if [ "${E2E_WITH_PDF_INVOICES:-false}" = "true" ]; then
	$WP_CLI plugin install woocommerce-pdf-invoices-packing-slips --activate \
		|| echo "PDF Invoices & Packing Slips could not be installed here; its invoice spec will skip."
	$WP_CLI eval 'if ( class_exists( "\\WPO\\IPS\\Install" ) ) { ( new \WPO\IPS\Install() )->do_install(); }' \
		|| echo "PDF Invoices & Packing Slips setup did not run; its documents may be off."
	$WP_CLI plugin install print-invoices-packing-slip-labels-for-woocommerce --activate \
		|| echo "WebToffee PDF Invoices could not be installed here; its invoice spec will skip."
	# Keep WebToffee's banners closed: the one it shows after the first print
	# (set only while its option is missing) and its review request both widen
	# wp-admin past a phone screen, which the admin Settings specs check.
	$WP_CLI option update wt_pklist_banner_after_bulk_print_ipc 0
	$WP_CLI option update wt_pklist_review_request 3
fi

# Optional: a deterministic AI text generator, so the AI Generate specs run
# without a real provider (they skip themselves without it). Installed as a
# must-use plugin next to this site's wp-content.
if [ "${E2E_WITH_FAKE_AI:-false}" = "true" ]; then
	mu_dir="$( $WP_CLI eval 'echo WPMU_PLUGIN_DIR;' )"
	mkdir -p "$mu_dir"
	cp "$( dirname "$0" )/storesuite-e2e-fake-ai.php" "$mu_dir/storesuite-e2e-fake-ai.php"
	echo "Fake AI generator installed at $mu_dir/storesuite-e2e-fake-ai.php"
fi

$WP_CLI rewrite structure '/%postname%/'
$WP_CLI rewrite flush

$WP_CLI user create manager manager@example.com --role=shop_manager --user_pass=password || true
$WP_CLI user create customer customer@example.com --role=customer --user_pass=password || true

# One employee per ready-made staff role, for the role specs (utils/testData.ts
# `staff`). Re-runnable: an existing account keeps its record and gets the role
# and password back.
$WP_CLI eval '
$employees = "\\PluginizeLab\\StoreSuite\\Modules\\EmployeeManager\\EmployeeManager";
$roles     = "\\PluginizeLab\\StoreSuite\\Modules\\EmployeeManager\\Roles";
$analytics = $roles::CUSTOM_ROLE_PREFIX . "analytics_only";
$roles::upsert_role( $analytics, "Analytics Only", [ "analytics" => [ "view" ] ] );
$staff     = [
	"shop-manager"    => "storesuite_shop_manager",
	"product-editor"  => "storesuite_product_editor",
	"order-fulfiller" => "storesuite_order_fulfiller",
	"read-only"       => "storesuite_read_only",
	"analytics-only"  => $analytics,
];
foreach ( $staff as $name => $role ) {
	$email = "e2e-{$name}@example.com";
	$user  = get_user_by( "email", $email );
	$id    = $user
		? $employees::update( $user->ID, [ "role" => $role ] )
		: $employees::create( [ "email" => $email, "first_name" => "E2E", "last_name" => ucwords( str_replace( "-", " ", $name ) ), "role" => $role ] );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "{$email}: " . $id->get_error_message() );
	}
	wp_set_password( "password", $user ? $user->ID : $id );
}
echo "Staff seeded.\n";
'

$WP_CLI option update woocommerce_notify_low_stock_amount 3

# Wide per-page settings give the list specs headroom: every run adds an
# order, a coupon and a category, and the seeded rows must stay on page 1
# of a persistent site for many runs.
$WP_CLI eval '
$settings = get_option( "storesuite_settings", array() );
foreach ( array( "order", "coupon", "category" ) as $list ) {
	$settings[ "storesuite_{$list}_per_page" ] = "50";
}
update_option( "storesuite_settings", $settings );
echo "Per-page settings widened.\n";
'

# Application passwords for the REST API specs. They only work over plain
# HTTP when the environment type is "local". Re-runnable: an existing
# e2e-api password is deleted first (its secret is only shown at creation).
if ! $WP_CLI config has WP_ENVIRONMENT_TYPE; then
	$WP_CLI config set WP_ENVIRONMENT_TYPE local || true
fi
for wp_user in admin manager; do
	uuid=$( $WP_CLI user application-password list "$wp_user" --fields=uuid,name --format=csv 2>/dev/null | awk -F, '$2 == "e2e-api" { print $1 }' )
	if [ -n "$uuid" ]; then
		$WP_CLI user application-password delete "$wp_user" "$uuid" || true
	fi
done
echo "ADMIN_APP_PASSWORD=$( $WP_CLI user application-password create admin e2e-api --porcelain )"
echo "MANAGER_APP_PASSWORD=$( $WP_CLI user application-password create manager e2e-api --porcelain )"
echo "Copy the two lines above into tests/pw/.env."

# Seed the products and coupon that utils/testData.ts describes.
$WP_CLI eval '
$specs = [
	[ "Blue Hoodie", "45", "HOOD-1", 20 ],
	[ "Red Cap", "15", "CAP-1", 2 ],
	[ "Green Scarf", "25", "SCARF-1", null ],
	[ "Black Mug", "12", "MUG-1", 8 ],
	[ "Sticker Pack", "5", "STICK-1", 1 ],
];
foreach ( $specs as $s ) {
	if ( wc_get_product_id_by_sku( $s[2] ) ) {
		continue;
	}
	$p = new WC_Product_Simple();
	$p->set_name( $s[0] );
	$p->set_regular_price( $s[1] );
	$p->set_sku( $s[2] );
	if ( null !== $s[3] ) {
		$p->set_manage_stock( true );
		$p->set_stock_quantity( $s[3] );
	}
	$p->save();
}
if ( ! wc_get_coupon_id_by_code( "welcome10" ) ) {
	$c = new WC_Coupon();
	$c->set_code( "welcome10" );
	$c->set_amount( 10 );
	$c->set_discount_type( "percent" );
	$c->save();
}
$orders = [
	[ "processing", "checkout", "Alice" ],
	[ "completed",  "checkout", "Bob" ],
	[ "on-hold",    "pos",      "Carol" ],
];
$existing = wc_get_orders( [ "billing_last_name" => "Tester", "limit" => 1, "return" => "ids" ] );
if ( empty( $existing ) ) {
	$product = wc_get_product( wc_get_product_id_by_sku( "HOOD-1" ) );
	foreach ( $orders as $o ) {
		$order = wc_create_order( [ "status" => $o[0], "customer_id" => 0, "created_via" => $o[1] ] );
		$order->add_product( $product, 1 );
		$order->set_billing_first_name( $o[2] );
		$order->set_billing_last_name( "Tester" );
		$order->calculate_totals();
		$order->save();
	}
}
echo "Seeded.\n";
'

# Product reviews for the reviews spec (utils/testData.ts `seed.reviews`): two
# approved reviews and one pending review on Green Scarf. Re-runnable: each
# reviewer's review is added once; the spec puts the pending one back to
# pending itself. The Team activity log is switched on, so the spec can find
# its approval there.
$WP_CLI eval '
$product_id = wc_get_product_id_by_sku( "SCARF-1" );
$reviews    = [
	[ "Nadia Reviewer", "e2e-nadia@example.com", 5, 1, "Warm and soft, exactly as pictured." ],
	[ "Omar Reviewer", "e2e-omar@example.com", 4, 1, "A good scarf, if a little short." ],
	[ "Petra Reviewer", "e2e-petra@example.com", 2, 0, "The colour faded after one wash." ],
];
foreach ( $reviews as $r ) {
	$existing = get_comments( [ "post_id" => $product_id, "post_type" => "product", "type" => "review", "parent" => 0, "author_email" => $r[1], "status" => "any", "count" => true ] );
	if ( $existing ) {
		continue;
	}
	$id = wp_insert_comment( [
		"comment_post_ID"      => $product_id,
		"comment_type"         => "review",
		"comment_approved"     => $r[3],
		"comment_author"       => $r[0],
		"comment_author_email" => $r[1],
		"comment_content"      => $r[4],
	] );
	update_comment_meta( $id, "rating", $r[2] );
}
// The rating data WooCommerce stores on the product counts the ratings only
// once they are saved.
wp_update_comment_count_now( $product_id );
\PluginizeLab\StoreSuite\Modules\EmployeeManager\Settings::update( [ "enable_activity_log" => true ] );
echo "Reviews seeded.\n";
'

# The inventory run's products (utils/testData.ts `inventory`): two without
# stock management marked "Out of stock" by hand, two stock-managed ones at 0
# and one in stock. Re-runnable: each is put back to this state, so a run that
# stopped half-way leaves nothing behind.
$WP_CLI eval '
$specs = [
	[ "Stock Check Beanie", "STOCK-BEANIE", null ],
	[ "Stock Check Candle", "STOCK-CANDLE", 0 ],
	[ "Stock Check Kettle", "STOCK-KETTLE", null ],
	[ "Stock Check Lantern", "STOCK-LANTERN", 0 ],
	[ "Stock Check Mitten", "STOCK-MITTEN", 10 ],
];
foreach ( $specs as $s ) {
	$id = wc_get_product_id_by_sku( $s[1] );
	$p  = $id ? wc_get_product( $id ) : new WC_Product_Simple();
	$p->set_name( $s[0] );
	$p->set_regular_price( "10" );
	$p->set_sku( $s[1] );
	$p->set_status( "publish" );
	$p->set_backorders( "no" );
	$p->set_low_stock_amount( "" );
	if ( null === $s[2] ) {
		$p->set_manage_stock( false );
		$p->set_stock_status( "outofstock" );
	} else {
		$p->set_manage_stock( true );
		$p->set_stock_quantity( $s[2] );
	}
	$p->save();
}
echo "Inventory products seeded.\n";
'

# ACF field group covering every supported type, two conditional rules (equals
# and pattern) and one unsupported type, plus a media-library image for the
# image picker. Stored in
# the database (not a local group) so it survives without a must-use plugin.
if $WP_CLI plugin is-active advanced-custom-fields 2>/dev/null; then
	$WP_CLI eval '
$choices = [ "red" => "Red", "green" => "Green", "blue" => "Blue" ];
$fields  = [
	[ "key" => "field_e2e_text",      "label" => "E2E Text",      "name" => "e2e_text",      "type" => "text", "required" => 1, "instructions" => "Required text." ],
	[ "key" => "field_e2e_textarea",  "label" => "E2E Textarea",  "name" => "e2e_textarea",  "type" => "textarea", "rows" => 3 ],
	[ "key" => "field_e2e_number",    "label" => "E2E Number",    "name" => "e2e_number",    "type" => "number", "min" => 0, "max" => 100, "prepend" => "#" ],
	[ "key" => "field_e2e_range",     "label" => "E2E Range",     "name" => "e2e_range",     "type" => "range", "min" => 0, "max" => 10 ],
	[ "key" => "field_e2e_email",     "label" => "E2E Email",     "name" => "e2e_email",     "type" => "email" ],
	[ "key" => "field_e2e_url",       "label" => "E2E URL",       "name" => "e2e_url",       "type" => "url" ],
	[ "key" => "field_e2e_password",  "label" => "E2E Password",  "name" => "e2e_password",  "type" => "password" ],
	[ "key" => "field_e2e_color",     "label" => "E2E Colour",    "name" => "e2e_color",     "type" => "color_picker" ],
	[ "key" => "field_e2e_select",    "label" => "E2E Select",    "name" => "e2e_select",    "type" => "select", "choices" => $choices, "allow_null" => 1 ],
	[ "key" => "field_e2e_multi",     "label" => "E2E Multi",     "name" => "e2e_multi",     "type" => "select", "choices" => $choices, "multiple" => 1 ],
	[ "key" => "field_e2e_checkbox",  "label" => "E2E Checkbox",  "name" => "e2e_checkbox",  "type" => "checkbox", "choices" => $choices, "layout" => "horizontal" ],
	[ "key" => "field_e2e_radio",     "label" => "E2E Radio",     "name" => "e2e_radio",     "type" => "radio", "choices" => $choices, "layout" => "horizontal" ],
	[ "key" => "field_e2e_buttons",   "label" => "E2E Buttons",   "name" => "e2e_buttons",   "type" => "button_group", "choices" => $choices ],
	[ "key" => "field_e2e_switch",    "label" => "E2E Switch",    "name" => "e2e_switch",    "type" => "true_false", "message" => "Enable the extra field" ],
	[ "key" => "field_e2e_dependent", "label" => "E2E Dependent", "name" => "e2e_dependent", "type" => "text",
		"conditional_logic" => [ [ [ "field" => "field_e2e_switch", "operator" => "==", "value" => "1" ] ] ] ],
	[ "key" => "field_e2e_pattern",   "label" => "E2E Pattern",   "name" => "e2e_pattern",   "type" => "text",
		"conditional_logic" => [ [ [ "field" => "field_e2e_text", "operator" => "==pattern", "value" => "^premium" ] ] ] ],
	[ "key" => "field_e2e_date",      "label" => "E2E Date",      "name" => "e2e_date",      "type" => "date_picker" ],
	[ "key" => "field_e2e_datetime",  "label" => "E2E Datetime",  "name" => "e2e_datetime",  "type" => "date_time_picker" ],
	[ "key" => "field_e2e_time",      "label" => "E2E Time",      "name" => "e2e_time",      "type" => "time_picker" ],
	[ "key" => "field_e2e_wysiwyg",   "label" => "E2E Editor",    "name" => "e2e_wysiwyg",   "type" => "wysiwyg", "toolbar" => "basic", "tabs" => "all", "media_upload" => 0 ],
	[ "key" => "field_e2e_image",     "label" => "E2E Image",     "name" => "e2e_image",     "type" => "image", "preview_size" => "thumbnail" ],
	[ "key" => "field_e2e_message",   "label" => "E2E Message",   "name" => "",              "type" => "message", "message" => "Rendered message." ],
	[ "key" => "field_e2e_separator", "label" => "E2E Separator", "name" => "",              "type" => "separator" ],
	[ "key" => "field_e2e_related",   "label" => "E2E Related",   "name" => "e2e_related",   "type" => "relationship" ],
];
$group = [
	"key"      => "group_e2e_acf",
	"title"    => "E2E Custom Fields",
	"fields"   => $fields,
	"location" => [ [ [ "param" => "post_type", "operator" => "==", "value" => "product" ] ] ],
	"active"   => true,
];
// Re-runnable: importing without the ID would create a duplicate group.
$existing = acf_get_field_group( "group_e2e_acf" );
if ( $existing && ! empty( $existing["ID"] ) ) {
	$group["ID"] = $existing["ID"];
}
acf_import_field_group( $group );
echo "ACF field group seeded.\n";
'
	seed_e2e_image
fi

# One enabled carrier for the shipment tracking spec. Advanced Shipment
# Tracking fills its carrier table from a remote sync, so the spec uses its own
# row; it is stored as a custom carrier so that sync never removes it.
if $WP_CLI plugin is-active woo-advanced-shipment-tracking 2>/dev/null; then
	# The plugin finishes its upgrade on the first wp-admin load and then syncs
	# its carriers in a scheduled action; both download carrier logos with no
	# timeout. Run them here, as WP-CLI has no time limit: on the test server a
	# request past 30 seconds makes PHP stop the whole server.
	$WP_CLI eval --context=cli --exec='define( "WP_ADMIN", true );' \
		'echo "Advanced Shipment Tracking data version ", get_option( "wc_advanced_shipment_tracking" ), ".\n";'
	$WP_CLI action-scheduler run --hooks=ast_insert_shipping_provider --context=cli
	$WP_CLI eval '
global $wpdb;
WC_Advanced_Shipment_Tracking_Install::get_instance()->create_shippment_tracking_table();
$table = WC_Advanced_Shipment_Tracking_Actions::get_instance()->table;
if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ts_slug = %s", "e2e-carrier" ) ) ) {
	$wpdb->insert(
		$table,
		[
			"provider_name"         => "E2E Carrier",
			"ts_slug"               => "e2e-carrier",
			"provider_url"          => "https://example.com/track?n=%number%",
			"shipping_country"      => "Global",
			"shipping_country_name" => "Global",
			"shipping_default"      => 0,
			"display_in_order"      => 1,
		]
	);
}
echo "Shipment tracking carrier seeded.\n";
'
fi

echo "Provisioning complete."
