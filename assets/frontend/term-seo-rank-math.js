/* global jQuery, StoreSuite_TermRankMathSeo, StoreSuiteSeoPreview */
/**
 * Rank Math SEO card on the StoreSuite category, tag and brand forms.
 *
 * Thin adapter over the shared snippet-preview engine (seo-preview.js). The
 * term's name, description and slug come live from the form, so typing in
 * them updates the preview; the localized values only fill in what the form
 * cannot supply. Reads the StoreSuite_TermRankMathSeo global enqueued by
 * RankMathSeoTermIntegration.
 *
 * @param {Function} $ jQuery.
 */
( function ( $ ) {
	// The global's name is set by wp_localize_script() and follows the plugin's PHP naming.
	/* eslint-disable camelcase */
	const config =
		typeof StoreSuite_TermRankMathSeo !== 'undefined'
			? StoreSuite_TermRankMathSeo
			: null;
	/* eslint-enable camelcase */
	const fields = ( config && config.fields ) || {};
	const PREFIX = '#storesuite_rank_math_term_';

	const termRankMathSeo = {
		config,
		cardSelector: '#storesuite-rank-math-term-seo',
		titleSelector: PREFIX + 'title',
		descSelector: PREFIX + 'description',
		keyphraseSelector: PREFIX + 'focus_keyword',

		/**
		 * Bind the term form fields that feed the preview.
		 *
		 * @param {Function} render Re-renders the preview.
		 */
		bindSources( render ) {
			$(
				[ fields.name, fields.slug, fields.description ]
					.filter( Boolean )
					.join( ',' )
			).on( 'input change', render );
		},

		/**
		 * A live form value, or '' when the form has no such field.
		 *
		 * @param {string} selector Field selector.
		 * @return {string} Trimmed value.
		 */
		getFieldValue( selector ) {
			const $field = selector ? $( selector ) : $();
			return ( $field.length ? $field.val() || '' : '' ).trim();
		},

		getContext() {
			const name = this.getFieldValue( fields.name );
			// Rank Math cuts %term_description% at its description length.
			const description = this.truncate(
				this.stripTags( this.getFieldValue( fields.description ) ),
				this.config.descMaxLength
			);
			const keywords = this.splitKeywords( this.$keyphrase.val() );

			// Values Rank Math reads from the stored term come resolved from
			// the server; these follow the live form.
			return $.extend( {}, this.config.replacements, {
				term: name,
				term_description: description,
				// Rank Math's %focuskw% is the primary (first) keyword.
				focuskw: keywords[ 0 ] || '',
				keywords: keywords.join( ', ' ),
			} );
		},

		/**
		 * On category archives Rank Math (with WooCommerce) adds the
		 * category image to the Facebook tags only, so a Facebook share
		 * without its own image shows it; X shares the default image.
		 *
		 * @param {string} network `facebook` or `twitter`.
		 * @return {string} Image URL, '' without one.
		 */
		getFallbackImage( network ) {
			const field = this.config.termImageField;

			// The form keeps the image's attachment ID next to its URL field.
			return 'facebook' === network && field
				? this.getShareImage( field.replace( /_url$/, '_id' ), field )
				: '';
		},

		getUrlParts() {
			const name = this.getFieldValue( fields.name );

			return this.buildUrlParts(
				this.config.urlBase || this.config.homeUrl,
				this.getFieldValue( fields.slug ) || this.slugify( name )
			);
		},
	};

	$( function () {
		StoreSuiteSeoPreview.create( termRankMathSeo );
	} );
} )( jQuery );
