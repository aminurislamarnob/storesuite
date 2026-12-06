<?php
/**
 * Product Reviews — REST controller.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The reviews routes under `storesuite/v1/reviews`.
 */
class RestController extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'storesuite/v1';
		$this->rest_base = 'reviews';
	}

	/**
	 * Register the routes. Called on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => $this->allow( 'view' ),
					'args'                => $this->list_args(),
				),
			)
		);

		// The product filter's own lookup: a user may hold Reviews view
		// without Products view.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/product-lookup',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'lookup_products' ),
					'permission_callback' => $this->allow( 'view' ),
					'args'                => array(
						'search'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'include' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
					),
				),
			)
		);

		// Ratings by product: the rating data WooCommerce stores on each
		// product that has a review.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/products',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_product_ratings' ),
					'permission_callback' => $this->allow( 'view' ),
					'args'                => $this->product_ratings_args(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/summary',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_summary' ),
					'permission_callback' => $this->allow( 'view' ),
					'args'                => array(
						// One product's summary; the store's without it.
						'product_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => $this->allow( 'view' ),
					'args'                => array(
						'id' => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => $this->allow( 'edit' ),
					'args'                => $this->edit_args(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => $this->allow( 'delete' ),
					'args'                => array(
						'id' => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/status',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'change_status' ),
					'permission_callback' => $this->allow( 'moderate' ),
					'args'                => array(
						'id'     => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
						'action' => array(
							'type'     => 'string',
							'enum'     => array_keys( ReviewModeration::ACTIONS ),
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_change_status' ),
					'permission_callback' => $this->allow( 'moderate' ),
					'args'                => array(
						// Restore is offered on one review only.
						'action' => array(
							'type'     => 'string',
							'enum'     => array( 'approve', 'unapprove', 'spam', 'trash' ),
							'required' => true,
						),
						// At most one list page of reviews.
						'ids'    => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'minItems' => 1,
							'maxItems' => 100,
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * A permission callback requiring one Reviews action. A refusal carries
	 * the `storesuite_forbidden` code, as the dashboard's AJAX refusals do.
	 * It never reads the request: WordPress may run it before validating
	 * the params.
	 *
	 * @param string $action Action key.
	 * @return callable
	 */
	private function allow( $action ) {
		return static function () use ( $action ) {
			if ( storesuite_current_user_can( Module::AREA, $action ) ) {
				return true;
			}

			return new WP_Error(
				'storesuite_forbidden',
				__( 'Permission denied', 'storesuite' ),
				array( 'status' => rest_authorization_required_code() )
			);
		};
	}

	/**
	 * Argument schema for the list route.
	 *
	 * @return array
	 */
	private function list_args() {
		return array(
			'page'     => array(
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			// Defaults to the "Reviews per page" setting.
			'per_page' => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 100,
				'sanitize_callback' => 'absint',
			),
			// A status tab; `all` is pending plus approved.
			'status'   => array(
				'type'    => 'string',
				'enum'    => array_keys( ReviewRepository::STATUSES ),
				'default' => 'all',
			),
			// Star rating, 1 to 5.
			'rating'   => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 5,
			),
			// Reviewed product ID.
			'product_id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			// Text to find in the review, the reviewer name or email.
			'search'     => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * Argument schema for the ratings by product route.
	 *
	 * @return array
	 */
	private function product_ratings_args() {
		return array(
			'page'     => array(
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			// Defaults to the "Reviews per page" setting.
			'per_page' => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 100,
				'sanitize_callback' => 'absint',
			),
			// Most reviews first by default.
			'orderby'  => array(
				'type'    => 'string',
				'enum'    => array_keys( ProductRatings::ORDERBY ),
				'default' => 'review_count',
			),
			'order'    => array(
				'type'    => 'string',
				'enum'    => array( 'asc', 'desc' ),
				'default' => 'desc',
			),
		);
	}

	/**
	 * Argument schema for the edit route. The text and the rating are
	 * checked by the handler (ReviewEditor::validate()), which says what is
	 * wrong in words a store owner reads; a null `sanitize_callback` keeps
	 * WordPress's own type check from answering first.
	 *
	 * @return array
	 */
	private function edit_args() {
		return array(
			'id'      => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			'content' => array(
				'description'       => __( 'The review text.', 'storesuite' ),
				'type'              => 'string',
				'sanitize_callback' => null,
			),
			'rating'  => array(
				'description'       => __( 'The star rating, 1 to 5.', 'storesuite' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 5,
				'sanitize_callback' => null,
			),
		);
	}

	/**
	 * GET a page of products that have reviews, with their average rating
	 * and review count.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_product_ratings( $request ) {
		$per_page = (int) $request->get_param( 'per_page' );

		$result = ProductRatings::query(
			array(
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => $per_page > 0 ? $per_page : Settings::per_page(),
				'orderby'  => (string) $request->get_param( 'orderby' ),
				'order'    => (string) $request->get_param( 'order' ),
			)
		);

		$response = rest_ensure_response( $result );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['total_pages'] );

		return $response;
	}

	/**
	 * GET a page of reviews.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		$per_page = (int) $request->get_param( 'per_page' );

		$result = ReviewRepository::query(
			array(
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => $per_page > 0 ? $per_page : Settings::per_page(),
				'status'   => (string) $request->get_param( 'status' ),
				'rating'     => (int) $request->get_param( 'rating' ),
				'product_id' => (int) $request->get_param( 'product_id' ),
				'search'     => (string) $request->get_param( 'search' ),
			)
		);

		$response = rest_ensure_response( $result );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['total_pages'] );

		return $response;
	}

	/**
	 * GET products for the product filter: `[ { id, name } ]`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function lookup_products( $request ) {
		return rest_ensure_response(
			ReviewRepository::lookup_products(
				(string) $request->get_param( 'search' ),
				(array) $request->get_param( 'include' )
			)
		);
	}

	/**
	 * GET the rating summary of the store, or of the product `product_id`
	 * names: `{ product, total, average, stars, pending }`, where `product`
	 * is `{ id, name }` or null and `stars` maps 5 down to 1 to the number
	 * of approved reviews giving that many stars.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_summary( $request ) {
		$summary = ReviewRepository::summary( (int) $request->get_param( 'product_id' ) );

		if ( null === $summary ) {
			return new WP_Error(
				'storesuite_review_product_not_found',
				__( 'This product does not exist.', 'storesuite' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response( $summary );
	}

	/**
	 * GET one review with its replies.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$review = ReviewRepository::find( (int) $request->get_param( 'id' ) );

		if ( ! $review ) {
			return $this->review_not_found();
		}

		return rest_ensure_response( ReviewRepository::format_thread( $review ) );
	}

	/**
	 * PUT a review's new text, star rating or both.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error The review with its replies, as GET returns it.
	 */
	public function update_item( $request ) {
		$review = ReviewRepository::find( (int) $request->get_param( 'id' ) );

		if ( ! $review ) {
			return $this->review_not_found();
		}

		$changes = array(
			'content' => $request->get_param( 'content' ),
			'rating'  => $request->get_param( 'rating' ),
		);
		$invalid = ReviewEditor::validate( $changes );

		if ( $invalid ) {
			return $invalid;
		}

		$saved = ReviewEditor::update( $review, $changes );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		/**
		 * Fires after a review's text or stars were changed from the
		 * dashboard. Edits made in WordPress admin do not fire it.
		 *
		 * @param int         $review_id Review (comment) ID.
		 * @param \WP_Comment $review    The saved review.
		 */
		do_action( 'storesuite_review_updated', (int) $saved->comment_ID, $saved );

		return rest_ensure_response( ReviewRepository::format_thread( $saved ) );
	}

	/**
	 * DELETE a review for good: `{ id, deleted, pending_count }`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$review = ReviewRepository::find( (int) $request->get_param( 'id' ) );

		if ( ! $review ) {
			return $this->review_not_found();
		}

		$deleted = ReviewDeletion::delete( $review );

		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}

		/**
		 * Fires after a review and its replies were deleted for good from
		 * the dashboard. Deletes made in WordPress admin do not fire it.
		 *
		 * @param int         $review_id Review (comment) ID.
		 * @param \WP_Comment $review    The review as it was before the delete.
		 */
		do_action( 'storesuite_review_deleted', (int) $review->comment_ID, $review );

		return rest_ensure_response(
			array(
				'id'            => (int) $review->comment_ID,
				'deleted'       => true,
				'pending_count' => ReviewRepository::pending_count(),
			)
		);
	}

	/**
	 * POST a status change on one review: `{ id, changed, status, review,
	 * pending_count }`, where `review` is the review as GET reviews/{id}
	 * returns it and `pending_count` the number of reviews still waiting for
	 * approval across the store (the sidebar badge).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function change_status( $request ) {
		$comment = $this->find_moderatable( (int) $request->get_param( 'id' ) );

		if ( ! $comment ) {
			return $this->review_not_found();
		}

		$result = ReviewModeration::apply( $comment, (string) $request->get_param( 'action' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'id'            => (int) $comment->comment_ID,
				'changed'       => $result['changed'],
				'status'        => $result['status'],
				'review'        => ReviewRepository::format_thread( $this->review_of( $comment ) ),
				'pending_count' => ReviewRepository::pending_count(),
			)
		);
	}

	/**
	 * POST one status change on several reviews: `{ results, pending_count }`.
	 * `results` holds one entry per review, in the order asked, a repeated
	 * ID once: `{ id, success: true, changed, status }`, or `{ id, success:
	 * false, code, message }` for an ID that names no review or a change that
	 * failed. Replies are never changed here.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function bulk_change_status( $request ) {
		$action  = (string) $request->get_param( 'action' );
		$ids     = array_unique( array_map( 'intval', (array) $request->get_param( 'ids' ) ) );
		$results = array();

		foreach ( $ids as $id ) {
			$review = ReviewRepository::find( $id );
			$result = $review ? ReviewModeration::apply( $review, $action ) : $this->review_not_found();

			if ( is_wp_error( $result ) ) {
				$results[] = array(
					'id'      => $id,
					'success' => false,
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				);
				continue;
			}

			$results[] = array(
				'id'      => $id,
				'success' => true,
				'changed' => $result['changed'],
				'status'  => $result['status'],
			);
		}

		return rest_ensure_response(
			array(
				'results'       => $results,
				'pending_count' => ReviewRepository::pending_count(),
			)
		);
	}

	/**
	 * The comment a status change may apply to: a review.
	 *
	 * @param int $id Comment ID.
	 * @return \WP_Comment|null
	 */
	private function find_moderatable( $id ) {
		return ReviewRepository::find( $id );
	}

	/**
	 * The review a moderated comment belongs to, as it is now: the review
	 * itself.
	 *
	 * @param \WP_Comment $comment A comment find_moderatable() returned.
	 * @return \WP_Comment
	 */
	private function review_of( $comment ) {
		return get_comment( (int) $comment->comment_ID );
	}

	/**
	 * The refusal for an ID that names no review.
	 *
	 * @return WP_Error
	 */
	private function review_not_found() {
		return new WP_Error(
			'storesuite_review_not_found',
			__( 'This review does not exist, or it is not a product review.', 'storesuite' ),
			array( 'status' => 404 )
		);
	}
}
