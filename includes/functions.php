<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get template part for store suite
 *
 * Looks at the theme directory first
 */
use Automattic\WooCommerce\Enums\OrderStatus;

function storesuite_get_template_part( $slug, $name = '', $args = array() ) {
	$defaults = array(
		'pro' => false,
	);

	$args = wp_parse_args( $args, $defaults );

	if ( $args && is_array( $args ) ) {
		extract( $args ); // phpcs:ignore
	}

	$template = '';

	// Look in yourtheme/my-storesuite/slug-name.php and yourtheme/my-storesuite/slug.php
	$template_path = ! empty( $name ) ? "{$slug}-{$name}.php" : "{$slug}.php";
	$template      = locate_template( array( pluginizelab_storesuite()->template_path() . $template_path ) );

	/**
	 * Change template directory path filter
	 */
	$template_path = apply_filters( 'storesuite_set_template_path', STORESUITE_TEMPLATE_DIR, $template, $args );

	// Get default slug-name.php
	if ( ! $template && $name && file_exists( $template_path . "/{$slug}-{$name}.php" ) ) {
		$template = $template_path . "/{$slug}-{$name}.php";
	}

	if ( ! $template && ! $name && file_exists( $template_path . "/{$slug}.php" ) ) {
		$template = $template_path . "/{$slug}.php";
	}

	// Allow 3rd party plugin filter template file from their plugin
	$template = apply_filters( 'storesuite_get_template_part', $template, $slug, $name );

	if ( $template ) {
		include $template;
	}
}

/**
 * The empty-list illustration (`templates/not-found-image.php`) as markup,
 * for the React apps' empty states.
 *
 * @param string $icon What is missing: products, orders, customers, …
 *                     (see the template).
 * @return string
 */
function storesuite_get_not_found_image( $icon = '' ) {
	ob_start();
	storesuite_get_template_part( 'not-found-image', '', array( 'icon' => $icon ) );
	return (string) ob_get_clean();
}

/**
 * Storesuite_is_endpoint_url - Check if an endpoint is showing.
 *
 * @param string|false $endpoint Whether endpoint.
 * @return bool
 */
if ( ! function_exists( 'storesuite_is_endpoint_url' ) ) {
	function storesuite_is_endpoint_url( $endpoint = false ) {
		global $wp;

		$storesuite_endpoints = pluginizelab_storesuite()->get_storesuite_query()->query_vars;

		if ( false !== $endpoint ) {
			if ( ! isset( $storesuite_endpoints[ $endpoint ] ) ) {
				return false;
			} else {
				$endpoint_var = $storesuite_endpoints[ $endpoint ];
			}

			return isset( $wp->query_vars[ $endpoint_var ] );
		} else {
			foreach ( $storesuite_endpoints as $key => $value ) {
				if ( isset( $wp->query_vars[ $key ] ) ) {
					return true;
				}
			}

			return false;
		}
	}
}

/**
 * Get user-friendly post status based on post
 *
 * @param string $status
 *
 * @return string|array
 */
function storesuite_get_post_status( $status = '' ) {
	$statuses = apply_filters(
		'storesuite_get_post_status',
		array(
			'publish' => __( 'Online', 'storesuite' ),
			'draft'   => __( 'Draft', 'storesuite' ),
			'pending' => __( 'Pending Review', 'storesuite' ),
			'private' => __( 'Private', 'storesuite' ),
			'future'  => __( 'Scheduled', 'storesuite' ),
		)
	);

	if ( $status ) {
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : '';
	}

	return $statuses;
}

/**
 * Get user-friendly post status class based on post
 *
 * @param string $status
 *
 * @return string|array
 */
function storesuite_get_post_status_class( $status = '' ) {
	$statuses = apply_filters(
		'storesuite_get_post_status_class',
		array(
			'publish' => 'success',
			'draft'   => 'default',
			'pending' => 'warning',
			'private' => 'secondary',
			'future'  => 'info',
		)
	);

	if ( $status ) {
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : '';
	}

	return $statuses;
}

/**
 * Get user-friendly order status class based on order status
 *
 * @param string $status
 *
 * @return string|array
 */
function storesuite_get_order_status_class( $status = '' ) {
	$statuses = apply_filters(
		'storesuite_get_order_status_class',
		array(
			OrderStatus::PENDING    => 'warning',
			OrderStatus::DRAFT      => 'default',
			OrderStatus::FAILED     => 'danger',
			OrderStatus::ON_HOLD    => 'info',
			OrderStatus::COMPLETED  => 'success',
			OrderStatus::PROCESSING => 'success',
			OrderStatus::REFUNDED   => 'info',
			OrderStatus::CANCELLED  => 'danger',
			OrderStatus::TRASH      => 'danger',
			OrderStatus::NEW        => 'default',
			OrderStatus::AUTO_DRAFT => 'default',
		)
	);

	if ( $status ) {
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : '';
	}

	return $statuses;
}

/**
 * Get user friendly post status label based class
 *
 * @param string $status
 *
 * @return string|array
 */
function storesuite_get_post_status_label_class( $status = '' ) {
	$labels = apply_filters(
		'storesuite_get_post_status_label_class',
		array(
			'publish' => 'storesuite-label-success',
			'draft'   => 'storesuite-label-default',
			'pending' => 'storesuite-label-danger',
			'future'  => 'storesuite-label-warning',
		)
	);

	if ( $status ) {
		return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
	}

	return $labels;
}


/**
 * Get product type
 *
 * @param object $product
 *
 * @return string
 */
function storesuite_get_product_type( $product ) {
	$product_type = $product->get_type();
	if ( $product_type === 'grouped' ) {
		echo '<span class="product-type grouped">' . esc_html__( 'Grouped', 'storesuite' ) . '</span>';
	} elseif ( $product_type === 'external' ) {
		echo '<span class="product-type external">' . esc_html__( 'External', 'storesuite' ) . '</span>';
	} elseif ( $product_type === 'simple' ) {
		if ( $product->is_virtual() ) {
			echo '<span class="product-type virtual">' . esc_html__( 'Virtual', 'storesuite' ) . '</span>';
		} elseif ( $product->is_downloadable() ) {
			echo '<span class="product-type downloadable">' . esc_html__( 'Downloadable', 'storesuite' ) . '</span>';
		} else {
			echo '<span class="product-type simple">' . esc_html__( 'Simple', 'storesuite' ) . '</span>';
		}
	} elseif ( $product_type === 'variable' ) {
		echo '<span class="product-type variable">' . esc_html__( 'Variable', 'storesuite' ) . '</span>';
	}
}

function storesuite_get_option_by_key( $key ) {
	$storesuite_settings = get_option( 'storesuite_settings', array() );
	if ( ! empty( $storesuite_settings ) && array_key_exists( $key, $storesuite_settings ) ) {
		return $storesuite_settings[ $key ];
	}
	return '';
}

/**
 * Give integrations a chance to refuse a category, tag or brand form save
 * before the term is created or updated.
 *
 * Runs after the form's nonce, capability and required-field checks. A
 * WP_Error returned by the filter ends the request with every error message,
 * so nothing is written.
 *
 * @param string $taxonomy Taxonomy of the form's term.
 * @param string $context  'add' or 'edit'.
 * @param int    $term_id  Term being edited, 0 on the add form.
 *
 * @return void
 */
function storesuite_abort_if_invalid_term( $taxonomy, $context, $term_id = 0 ) {
	/**
	 * Filters the pre-save validation result for the category, tag and brand forms.
	 *
	 * Return a WP_Error to abort the save. Add one message per failing field.
	 *
	 * @param \WP_Error|null $error    Null to allow the save.
	 * @param string         $taxonomy Taxonomy of the form's term.
	 * @param string         $context  'add' or 'edit'.
	 * @param int            $term_id  Term being edited, 0 on the add form.
	 */
	$error = apply_filters( 'storesuite_term_pre_save_validation', null, (string) $taxonomy, (string) $context, absint( $term_id ) );

	if ( ! is_wp_error( $error ) || ! $error->has_errors() ) {
		return;
	}

	$messages = $error->get_error_messages();

	wp_send_json_error(
		array(
			// The term forms show this one text; it lists every problem.
			'error'   => implode( ' ', $messages ),
			'errors'  => $messages,
			'context' => $context,
		)
	);
}

/**
 * Whether an AI feature is enabled: text or images for a product form field,
 * or the product search on the Products list.
 *
 * Controlled from the admin "AI" settings page. Each field defaults to enabled
 * until a merchant explicitly turns it off, so existing installs keep their
 * current behaviour.
 *
 * @param string $field Field key: title, description, short_description,
 *                      featured, gallery, bundle or product_search.
 * @return bool
 */
function storesuite_is_ai_field_enabled( $field ) {
	$option_map = array(
		'title'             => 'storesuite_ai_field_title',
		'description'       => 'storesuite_ai_field_description',
		'short_description' => 'storesuite_ai_field_short_description',
		'featured'          => 'storesuite_ai_field_featured_image',
		'gallery'           => 'storesuite_ai_field_gallery_image',
		'bundle'            => 'storesuite_ai_field_bundle',
		'product_search'    => 'storesuite_ai_field_product_search',
	);

	if ( ! isset( $option_map[ $field ] ) ) {
		return false;
	}

	return 'no' !== storesuite_get_option_by_key( $option_map[ $field ] );
}

/**
 * Whether dashboard notifications are enabled for a given event type.
 *
 * Controlled from the admin "Notifications" settings page. Each event
 * defaults to enabled until a merchant explicitly turns it off. Checked at
 * insert time, so disabled events are never recorded.
 *
 * @param string $type Event type: new_order, new_customer, product_review,
 *                     low_stock or out_of_stock (one setting covers both).
 * @return bool
 */
function storesuite_is_notification_enabled( $type ) {
	$option_map = array(
		'new_order'      => 'storesuite_notification_new_order',
		'new_customer'   => 'storesuite_notification_new_customer',
		'product_review' => 'storesuite_notification_product_review',
		'low_stock'      => 'storesuite_notification_stock',
		'out_of_stock'   => 'storesuite_notification_stock',
	);

	if ( ! isset( $option_map[ $type ] ) ) {
		return false;
	}

	return 'no' !== storesuite_get_option_by_key( $option_map[ $type ] );
}


/**
 * Get navigation URL for the store suite dashboard.
 *
 * @param string $name Endpoint name.
 *
 * @return string URL
 */
function storesuite_get_navigation_url( $name = '' ) {
	// Get the page ID from options.
	$page_id = (int) storesuite_get_option_by_key( 'storesuite_dashboard_page_id' );

	// If page ID is not found, return an empty string.
	if ( ! $page_id ) {
		return '';
	}

	// Get the permalink for the page.
	$url = get_permalink( $page_id );

	// If the permalink retrieval fails, return an empty string.
	if ( ! $url ) {
		return '';
	}

	// Trim the trailing slash and append the endpoint name if provided.
	$url = rtrim( $url, '/' );

	if ( ! empty( $name ) ) {
		$url .= '/' . trailingslashit( $name );
	}

	// Apply a filter to the URL before returning it.
	return apply_filters( 'storesuite_get_navigation_url', esc_url( $url ), $name );
}

/**
 * A day as a date field sends it.
 *
 * @param mixed $value Candidate day.
 * @return string The day as YYYY-MM-DD, or '' when the value is not a calendar day written that way.
 */
function storesuite_sanitize_day( $value ) {
	$is_day = is_string( $value )
		&& preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts )
		&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );

	return $is_day ? $value : '';
}

/**
 * Keys in a dashboard address that are for one page load only: the result of
 * a bulk action, which the Products and Orders lists report. Links built from
 * the current address leave them out, and the browser forgets them once the
 * page is shown.
 *
 * @return string[]
 */
function storesuite_one_time_query_args() {
	/**
	 * Filters the keys in a dashboard address that are for one page load only.
	 *
	 * @param string[] $keys Query keys.
	 */
	return apply_filters( 'storesuite_one_time_query_args', array( 'updated', 'skipped', 'locked', 'trashed', 'trash_locked' ) );
}

/**
 * Whether WooCommerce's Point of Sale feature is enabled.
 *
 * WooCommerce 11 made the feature always-on and deprecated querying it through
 * FeaturesUtil, so the flag is only read on older versions.
 *
 * The flag is older than the class that stores a product's POS visibility
 * (missing on WooCommerce 10.4, for example). Without that class the
 * "Available for POS" switch cannot be saved, so the feature counts as off.
 *
 * @return bool
 */
function storesuite_is_pos_feature_enabled() {
	if ( ! class_exists( '\Automattic\WooCommerce\Internal\ProductFeed\Integrations\POSCatalog\POSProductVisibilitySync' ) ) {
		return false;
	}

	if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '11.0', '>=' ) ) {
		return true;
	}

	return class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' )
		&& \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'point_of_sale' );
}

/**
 * Check if it's a store suite dashboard page
 *
 * The answer is kept for the rest of the request.
 *
 * @param bool $refresh Work the answer out again (tests changing the page).
 * @return bool
 */
function storesuite_is_dashboard_page( $refresh = false ) {
	static $cached = null;
	if ( null !== $cached && ! $refresh ) {
		return $cached;
	}

	$page_id = (int) storesuite_get_option_by_key( 'storesuite_dashboard_page_id' );
	$cached  = ( $page_id && is_page( $page_id ) ) || wc_post_content_has_shortcode( 'storesuite_dashboard' );

	return $cached;
}


/**
 * Get id query var
 *
 * @return bool
 */
function storesuite_get_id_from_query_vars( $query_var ) {
	global $wp;
	$query_var_parts = explode( '/', $wp->query_vars[ $query_var ] );

	if ( isset( $query_var_parts[1] ) ) {
		return $query_var_parts[1];
	}

	return null;
}

/**
 * Check if the current page is a store suite page by endpoint
 *
 * @param string $endpoint
 *
 * @return bool
 */
function storesuite_is_page( $endpoint ) {
	if ( empty( $endpoint ) ) {
		return false;
	}

	if ( ! storesuite_is_dashboard_page() ) {
		return false;
	}

	global $wp;

	$query_var = $wp->query_vars;
	return array_key_exists( $endpoint, $query_var );
}


/**
 * Custom WooCommerce logger
 *
 * @param string $message
 * @param string $level
 * @return void
 */
function storesuite_log( $message, $level = 'debug' ) {
	if ( ! function_exists( 'wc_get_logger' ) ) {
		return;
	}

	$logger  = wc_get_logger();
	$context = array( 'source' => 'storesuite' );
	$logger->log( $level, $message, $context );
}

/**
 * The WordPress capability behind a StoreSuite permission.
 *
 * A permission is an area plus an action (see Permission\Registry), stored
 * as `storesuite_{area}_{action}`, for example `storesuite_orders_refund`.
 * Signing in to the dashboard is the base permission `access_dashboard`,
 * stored as `storesuite_access_dashboard` whatever the action.
 *
 * @param string $area   Area key, e.g. `products`, or `access_dashboard`.
 * @param string $action Action key: `view`, `create`, `moderate`, `edit`,
 *                       `reply`, `delete`, `refund` or `export`.
 * @return string
 */
function storesuite_permission_cap( $area, $action = 'view' ) {
	return \PluginizeLab\StoreSuite\Permission\Registry::cap( $area, $action );
}

/**
 * Whether an active module lets staff accounts into the dashboard (Employee
 * Manager does). Without one, only store owners get in.
 *
 * @return bool
 */
function storesuite_staff_access_is_enabled() {
	$modules = pluginizelab_storesuite()->modules;
	return $modules && $modules->grants_staff_access();
}

/**
 * Check whether the current user may take an action in a StoreSuite area.
 *
 * Users who can `manage_woocommerce` (store owners: admins and shop managers)
 * pass every check, and the `storesuite_user_can` filter never runs for them,
 * so they never lose access. For everyone else the result is the
 * `storesuite_{area}_{action}` capability (see storesuite_permission_cap()),
 * passed through the filter, so a staff module can restrict individual
 * permissions further (for example, refuse suspended staff).
 *
 * The check is exact: no action implies another here. Staff role saves add
 * `view` to every area holding another action instead.
 *
 * @param string $area      Area key (see Permission\Registry), or
 *                          `access_dashboard` for signing in to the dashboard.
 * @param string $action    Action key. Defaults to `view`.
 * @param int    $object_id Optional object the check applies to (order ID,
 *                          ...), passed to the filter.
 * @return bool
 */
function storesuite_current_user_can( $area, $action = 'view', $object_id = 0 ) {
	// Store owners are all-powerful and always pass, regardless of the filter.
	if ( current_user_can( 'manage_woocommerce' ) ) {
		return true;
	}

	if ( ! storesuite_staff_access_is_enabled() ) {
		return false;
	}

	$allowed = current_user_can( storesuite_permission_cap( $area, $action ) );

	/**
	 * Filter the result of a StoreSuite permission check.
	 *
	 * Only runs for users without `manage_woocommerce`; store owners pass
	 * before it and cannot be restricted through it.
	 *
	 * @param bool   $allowed   Whether the current user holds the permission.
	 * @param string $area      Area key, e.g. `products`, or `access_dashboard`.
	 * @param string $action    Action key, e.g. `view` or `refund`.
	 * @param int    $user_id   Current user ID.
	 * @param int    $object_id Optional object ID the check applies to.
	 */
	return (bool) apply_filters( 'storesuite_user_can', $allowed, $area, $action, get_current_user_id(), $object_id );
}

/**
 * End a dashboard AJAX request refused for a missing permission.
 *
 * The JSON carries `code` `storesuite_forbidden`, so callers (and the
 * permission coverage test) can tell a refusal from other errors. Handlers
 * check the permission before the nonce, so a refused request does nothing.
 *
 * @param string $message Optional. What to tell the user instead of the general message.
 * @return void
 */
function storesuite_ajax_forbidden( $message = '' ) {
	$message = '' !== $message ? $message : __( 'You do not have permission to perform this action.', 'storesuite' );

	wp_send_json_error(
		array(
			'error'   => $message,
			'message' => $message,
			'code'    => 'storesuite_forbidden',
		)
	);
}

/**
 * End a dashboard AJAX request unless the current user holds a permission.
 *
 * @param string $area      Area key.
 * @param string $action    Action key.
 * @param int    $object_id Optional object the request acts on.
 * @return void
 */
function storesuite_ajax_require( $area, $action, $object_id = 0 ) {
	if ( ! storesuite_current_user_can( $area, $action, $object_id ) ) {
		storesuite_ajax_forbidden();
	}
}

/**
 * End a dashboard form submission unless the current user holds a
 * permission. Call it before the nonce check, like storesuite_ajax_require().
 *
 * @param string $area      Area key.
 * @param string $action    Action key.
 * @param int    $object_id Optional object ID.
 * @return void
 */
function storesuite_form_require( $area, $action, $object_id = 0 ) {
	if ( ! storesuite_current_user_can( $area, $action, $object_id ) ) {
		storesuite_form_forbidden();
	}
}

/**
 * End a dashboard form post the current user may not send, with a 403
 * "Permission denied" page. Form handlers call it before verifying their
 * nonce.
 *
 * @return void
 */
function storesuite_form_forbidden() {
	wp_die(
		esc_html__( 'You do not have permission to perform this action.', 'storesuite' ),
		esc_html__( 'Permission denied', 'storesuite' ),
		array(
			'response'  => 403,
			'back_link' => true,
		)
	);
}

/**
 * Redirect to login page if user not logged in
 *
 * @return void
 */
function storesuite_redirect_if_not_logged_in() {
	if ( ! is_user_logged_in() ) {
		/**
		 * Filter the URL non-logged-in visitors of the dashboard are sent to.
		 *
		 * Defaults to the WooCommerce My Account page. A frontend-login module
		 * can point this at its own login page instead.
		 *
		 * @param string $redirect_url Login page URL.
		 */
		$redirect_url = apply_filters( 'storesuite_login_redirect_url', wc_get_page_permalink( 'myaccount' ) );
		wp_safe_redirect( $redirect_url );
		exit();
	}
}

/**
 * Redirect to homepage, If the current user is not manager.
 *
 * @param string $redirect
 */
function storesuite_redirect_if_not_manager( $redirect = '' ) {
	if ( ! storesuite_current_user_can( 'access_dashboard' ) ) {
		$redirect = empty( $redirect ) ? home_url( '/' ) : $redirect;

		wp_safe_redirect( $redirect );
		exit();
	}
}

/**
 * Print the attributes that tie a list's `<th>` or `<td>` to its column in
 * the "Columns" menu, with `hidden` when the current user hid the column.
 *
 * @param string $list_key   List key (see ListTable\ColumnManager::lists()).
 * @param string $column_key Column key.
 * @return void
 */
function storesuite_list_column_attrs( $list_key, $column_key ) {
	$hidden = in_array( $column_key, \PluginizeLab\StoreSuite\ListTable\ColumnManager::hidden( $list_key ), true );

	echo ' data-list-column="' . esc_attr( $list_key . '.' . $column_key ) . '"' . ( $hidden ? ' hidden' : '' );
}
