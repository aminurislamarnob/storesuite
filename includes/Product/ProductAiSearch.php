<?php
/**
 * AI product search of the Products list.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a sentence such as "out-of-stock hoodies under $10" into the address
 * of the Products list with the matching filters.
 */
class ProductAiSearch {

	/**
	 * The AJAX action of the search box, and its nonce action.
	 */
	const ACTION = 'storesuite_ai_product_search';

	/**
	 * The longest sentence, in characters.
	 */
	const MAX_LENGTH = 300;

	/**
	 * How many categories, and how many brands, the model is told about.
	 */
	const MAX_TERMS = 200;

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_search' ) );
	}

	/**
	 * Whether the Products list offers the search: text AI is available and
	 * the search is not switched off on the AI settings page.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return ProductAI::is_text_supported() && storesuite_is_ai_field_enabled( 'product_search' );
	}

	/**
	 * AJAX: answer a sentence (`sentence`) with the filters it asks for and
	 * the Products list address that carries them.
	 *
	 * @return void
	 */
	public function handle_search() {
		storesuite_ajax_require( 'products', 'view' );
		check_ajax_referer( self::ACTION, 'security' );

		if ( ! self::is_available() ) {
			self::refuse( 'unavailable', __( 'AI product search is not available.', 'storesuite' ) );
		}

		// Only the model reads the sentence. Text sanitizing would cut "price <10 and >5" as a tag.
		$sentence = isset( $_POST['sentence'] ) && is_string( $_POST['sentence'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['sentence'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$sentence = trim( preg_replace( '/\s+/u', ' ', $sentence ) );

		if ( '' === $sentence ) {
			self::refuse( 'empty', __( 'Type what you are looking for first.', 'storesuite' ) );
		}
		if ( mb_strlen( $sentence ) > self::MAX_LENGTH ) {
			/* translators: %d: number of characters. */
			self::refuse( 'too_long', sprintf( __( 'Use up to %d characters.', 'storesuite' ), self::MAX_LENGTH ) );
		}

		$choices = self::choices();
		$answer  = ProductAI::generate_text( $sentence, self::instruction( $choices ), 'product_search' );

		if ( ! is_string( $answer ) || '' === trim( $answer ) ) {
			if ( is_wp_error( $answer ) ) {
				storesuite_log( 'AI product search: ' . $answer->get_error_message(), 'error' );
			}
			self::refuse( 'failed', __( 'The AI provider did not answer. Please try again.', 'storesuite' ) );
		}

		/**
		 * Filter what an AI product search filters the Products list by.
		 *
		 * @param array<string,mixed> $filters  Checked values by their key in the list's address;
		 *                                      empty when the sentence named nothing the list can use.
		 * @param string              $sentence What the user typed.
		 */
		$filters = (array) apply_filters( 'storesuite_ai_product_search_filters', self::read_answer( $answer, $choices ), $sentence );

		if ( ! $filters ) {
			self::refuse( 'no_filters', __( 'This could not be turned into filters. Try naming a category, brand, product type, stock status, product status, price or creation date.', 'storesuite' ) );
		}

		wp_send_json_success(
			array(
				'filters' => $filters,
				'url'     => add_query_arg( urlencode_deep( $filters ), storesuite_get_navigation_url( 'products' ) ),
			)
		);
	}

	/**
	 * End the request with a message for the user.
	 *
	 * @param string $reason  Why, for code.
	 * @param string $message Why, for the user.
	 * @return void
	 */
	private static function refuse( $reason, $message ) {
		wp_send_json_error(
			array(
				'reason'  => $reason,
				'message' => $message,
			)
		);
	}

	/**
	 * The values of this store a sentence can name, by address key.
	 *
	 * @return array<string,array<int|string,string>> Address key => ( value => name ).
	 */
	private static function choices() {
		return array(
			'product_cat'   => self::terms( 'product_cat' ),
			'product_brand' => self::terms( 'product_brand' ),
			'product_type'  => wc_get_product_types(),
			'stock_status'  => wc_get_product_stock_status_options(),
		);
	}

	/**
	 * A taxonomy's terms, those with the most products when there are too many.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int,string> Term ID => name.
	 */
	private static function terms( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'     => $taxonomy,
				'hide_empty'   => false,
				'hierarchical' => false,
				'orderby'      => 'count',
				'order'        => 'DESC',
				'number'       => self::MAX_TERMS,
				'fields'       => 'id=>name',
			)
		);

		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * What the model is told to do with a sentence.
	 *
	 * @param array $choices See choices().
	 * @return string
	 */
	private static function instruction( array $choices ) {
		$statuses = array();
		foreach ( ProductManager::ALLOWED_STATUSES as $status ) {
			$statuses[ $status ] = storesuite_get_post_status( $status );
		}

		return implode(
			"\n",
			array(
				'You turn a request about the products of an online store into filters for its product list. The request can be in any language.',
				'Answer with one JSON object and nothing else. Use only the keys below, and leave out every key the request does not ask for. Never invent a value. When no key fits, answer {}.',
				'- "search_by": the words to find in product names, descriptions and SKUs, in their singular form. Only words that no other key covers.',
				'- "product_cat": the ID of one of these categories: ' . self::describe( $choices['product_cat'] ),
				'- "product_brand": the ID of one of these brands: ' . self::describe( $choices['product_brand'] ),
				'- "product_type": one of these product types: ' . self::describe( $choices['product_type'] ),
				'- "stock_status": one of these stock statuses: ' . self::describe( $choices['stock_status'] ),
				'- "post_status": one of these product statuses: ' . self::describe( $statuses ),
				'- "price_min" and "price_max": the lowest and highest price, as plain numbers in ' . get_woocommerce_currency() . ' with a dot for decimals.',
				'- "date_from" and "date_to": the first and last day on which the product was created, as YYYY-MM-DD. Today is ' . current_time( 'Y-m-d' ) . '.',
				'- "orderby": what to sort by, one of ' . implode( ', ', Products::SORT_COLUMNS ) . ' (title is the name, date is the creation date, stock is the quantity), with "order": asc or desc.',
				'Match category and brand names loosely (singular or plural, spelling, language), and answer with the ID.',
				'Example, in a store without a category for hoodies: "out-of-stock hoodies under $10, newest first" gives {"search_by":"hoodie","stock_status":"outofstock","price_max":10,"orderby":"date","order":"desc"}',
			)
		);
	}

	/**
	 * Values and their names, for the instruction.
	 *
	 * @param array<int|string,string> $names Value => name.
	 * @return string
	 */
	private static function describe( array $names ) {
		return wp_json_encode( array_map( 'html_entity_decode', $names ), JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * The filters in the model's answer that the list can use. The answer is
	 * not trusted: whatever is not a value of this store is left out.
	 *
	 * @param string $answer  Model's answer.
	 * @param array  $choices See choices().
	 * @return array<string,string> Filter values by address key.
	 */
	private static function read_answer( $answer, array $choices ) {
		// Models wrap the object in a code fence or a sentence now and then.
		$object = preg_match( '/\{.*\}/s', $answer, $match ) ? json_decode( $match[0], true ) : null;
		$values = array_filter(
			is_array( $object ) ? $object : array(),
			static function ( $value ) {
				return is_string( $value ) || is_int( $value ) || is_float( $value );
			}
		);

		// The list takes any category, brand, type and stock status from its address.
		foreach ( $choices as $key => $names ) {
			if ( isset( $values[ $key ] ) && ! isset( $names[ (string) $values[ $key ] ] ) ) {
				unset( $values[ $key ] );
			}
		}

		foreach ( array( 'price_min', 'price_max' ) as $key ) {
			$values[ $key ] = self::normalize_price( $values[ $key ] ?? '' );
		}
		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			$values[ $key ] = self::normalize_date( $values[ $key ] ?? '' );
		}
		$values['order'] = strtolower( $values['order'] ?? '' );

		$checked = Products::get_filters_from_address( $values );
		$filters = array(
			'search_by'     => sanitize_text_field( mb_substr( $values['search_by'] ?? '', 0, self::MAX_LENGTH ) ),
			'product_cat'   => $checked['category'],
			'product_brand' => $checked['brand'],
			'product_type'  => $checked['product_type'],
			'stock_status'  => $checked['stock_status'],
			'post_status'   => $checked['status'],
			'price_min'     => $checked['price_min'],
			'price_max'     => $checked['price_max'],
			'date_from'     => $checked['date_from'],
			'date_to'       => $checked['date_to'],
			'orderby'       => $checked['orderby'],
			'order'         => $checked['order'],
		);

		return array_filter( array_map( 'strval', $filters ), 'strlen' );
	}

	/**
	 * A price as a plain number, without a currency or thousands separators.
	 *
	 * @param string|int|float $value Price the model answered.
	 * @return string|int|float The value as it was when it does not hold exactly one price.
	 */
	private static function normalize_price( $value ) {
		if ( ! is_numeric( $value ) && preg_match( '/\A[^\d-]*(\d[\d.,]*)\D*\z/', $value, $match ) ) {
			return wc_format_decimal( $match[1] );
		}

		return $value;
	}

	/**
	 * A date as YYYY-MM-DD, without a time.
	 *
	 * @param string|int|float $value Date the model answered.
	 * @return string The value as it was when it is not a date in that order.
	 */
	private static function normalize_date( $value ) {
		return preg_replace_callback(
			'/\A(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?\z/s',
			static function ( $parts ) {
				return sprintf( '%s-%02d-%02d', $parts[1], $parts[2], $parts[3] );
			},
			(string) $value
		);
	}
}
