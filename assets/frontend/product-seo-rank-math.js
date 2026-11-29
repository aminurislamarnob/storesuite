/* global jQuery, StoreSuite_ProductRankMathSeo, StoreSuiteSeoPreview, tinymce */
/**
 * Rank Math SEO card on the StoreSuite product form.
 *
 * Thin adapter over the shared snippet-preview engine (seo-preview.js): it
 * knows where the product form keeps its title, slug, descriptions and
 * permalink, and how Rank Math falls back when the meta description is
 * empty. Reads the localized StoreSuite_ProductRankMathSeo global enqueued
 * by RankMathSeoIntegration.
 *
 * @param {Function} $ jQuery.
 */
( function ( $ ) {
	const productRankMathSeo = {
		// The global's name is set by wp_localize_script() and follows the plugin's PHP naming.
		/* eslint-disable camelcase */
		config:
			typeof StoreSuite_ProductRankMathSeo !== 'undefined'
				? StoreSuite_ProductRankMathSeo
				: null,
		/* eslint-enable camelcase */
		cardSelector: '#storesuite-rank-math-seo',
		titleSelector: '#storesuite_rank_math_title',
		descSelector: '#storesuite_rank_math_description',
		keyphraseSelector: '#storesuite_rank_math_focus_keyword',

		/**
		 * Bind the product form fields that feed the preview.
		 *
		 * @param {Function} render Re-renders the preview.
		 */
		bindSources( render ) {
			$(
				'#product_title, #product_slug, #product_short_description, #_sku'
			).on( 'input change', render );

			// The description editor initialises after this script runs.
			$( window ).on( 'load', function () {
				const editor =
					typeof tinymce !== 'undefined'
						? tinymce.get( 'product_description' )
						: null;
				if ( editor ) {
					editor.on( 'keyup change', render );
				}
				render();
			} );
			$( '#product_description' ).on( 'input change', render );
		},

		getDescriptionText() {
			const editor =
				typeof tinymce !== 'undefined'
					? tinymce.get( 'product_description' )
					: null;
			const html =
				editor && ! editor.isHidden()
					? editor.getContent()
					: $( '#product_description' ).val() || '';
			return this.stripTags( html );
		},

		getContext() {
			const title = ( $( '#product_title' ).val() || '' ).trim();
			const shortDesc = this.stripTags(
				$( '#product_short_description' ).val() || ''
			);
			const excerpt = this.truncate(
				shortDesc || this.getDescriptionText(),
				this.config.descMaxLength
			);
			const keywords = ( this.$keyphrase.val() || '' )
				.split( ',' )
				.map( function ( keyword ) {
					return keyword.trim();
				} )
				.filter( Boolean );

			// Values Rank Math reads from the stored product (price, brand...)
			// come resolved from the server; these follow the live form.
			return $.extend( {}, this.config.replacements, {
				title,
				seo_title: title,
				excerpt,
				seo_description: excerpt,
				wc_shortdesc: shortDesc,
				wc_sku: ( $( '#_sku' ).val() || '' ).trim(),
				// Rank Math's %focuskw% is the primary (first) keyword.
				focuskw: keywords[ 0 ] || '',
				keywords: keywords.join( ', ' ),
				id: $( 'input[name="product_id"]' ).val() || '',
			} );
		},

		/**
		 * Rank Math's fallback for an empty meta description on a product:
		 * the short description, then the description template for products,
		 * then the start of the long description.
		 *
		 * @param {Object} context Variable values from getContext().
		 * @return {string} The description Rank Math would output.
		 */
		getInheritedDescription( context ) {
			if ( context.wc_shortdesc ) {
				return context.wc_shortdesc;
			}

			const fromTemplate = this.truncate(
				this.replaceVariables(
					this.config.descTemplate || '',
					context
				),
				this.config.descMaxLength
			);
			if ( fromTemplate ) {
				return fromTemplate;
			}

			return this.truncate( this.getDescriptionText(), 156 );
		},

		/**
		 * Rank Math shares the product image when no social image is chosen.
		 *
		 * @return {string} Image URL, '' without one.
		 */
		getFallbackImage() {
			return ( $( '#product_thumbnail_url' ).val() || '' ).trim();
		},

		getUrlParts() {
			const base =
				$( '.storesuite-permalink-prefix' ).first().text().trim() ||
				this.config.homeUrl;
			const slug =
				( $( '#product_slug' ).val() || '' ).trim() ||
				this.slugify( ( $( '#product_title' ).val() || '' ).trim() );
			const parts = base
				.replace( /^https?:\/\//, '' )
				.split( '/' )
				.filter( Boolean );

			if ( slug ) {
				parts.push( slug );
			}
			return parts;
		},
	};

	/**
	 * Keep the primary term select in step with the product's term field:
	 * it offers only the terms currently selected there (saved or not), and
	 * falls back to "None" when the chosen term is removed. The server checks
	 * the final assignment again on save.
	 *
	 * @param {jQuery} $primary The primary term select.
	 */
	function syncPrimaryTerm( $primary ) {
		const $source = $( $primary.data( 'primaryTermSource' ) );
		if ( ! $source.length ) {
			return;
		}

		const $none = $primary.find( 'option' ).first().clone();

		function rebuild() {
			const current = String( $primary.val() || '0' );
			const terms = $source
				.find( 'option:selected' )
				.map( function () {
					return {
						id: String( $( this ).val() || '' ),
						name: $( this ).text().trim(),
					};
				} )
				.get()
				.filter( function ( term ) {
					return term.id !== '' && term.id !== '0';
				} )
				.sort( function ( a, b ) {
					return a.name.localeCompare( b.name );
				} );

			$primary.empty().append( $none.clone() );
			terms.forEach( function ( term ) {
				$primary.append(
					$( '<option>' ).val( term.id ).text( term.name )
				);
			} );

			const keep = terms.some( function ( term ) {
				return term.id === current;
			} );
			$primary.val( keep ? current : '0' );
		}

		$source.on( 'change', rebuild );
		rebuild();
	}

	$( function () {
		StoreSuiteSeoPreview.create( productRankMathSeo );

		$( productRankMathSeo.cardSelector )
			.find( 'select[data-primary-term-source]' )
			.each( function () {
				syncPrimaryTerm( $( this ) );
			} );
	} );
} )( jQuery );
