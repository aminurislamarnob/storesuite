/* global jQuery */
/**
 * Shared snippet-preview engine for the StoreSuite SEO cards (Yoast SEO and
 * Rank Math SEO).
 *
 *   - "Insert variable": a suggestion menu for snippet variables, opened
 *     from the button or by typing % in the SEO title / meta description.
 *   - Google preview: a live mobile/desktop search snippet built from the SEO
 *     fields and the values the adapter reads from its form.
 *   - Progress bars using the SEO plugin's limits (Yoast: title width in px;
 *     Rank Math: characters) and description length.
 *   - Tabs and social image pickers. Only the attachment ID is submitted; the
 *     server looks the URL up itself.
 *
 * Each page type (product, term) supplies a thin adapter through
 * StoreSuiteSeoPreview.create( adapter ). The adapter provides:
 *
 *   config             Localized data (templates, limits, variables, i18n...).
 *   cardSelector       The SEO card.
 *   titleSelector      The SEO title input.
 *   descSelector       The meta description textarea.
 *   keyphraseSelector  The focus keyphrase input.
 *   cornerstoneSelector The cornerstone checkbox.
 *   getContext()       Variable values for replaceVariables(); must include
 *                      focuskw, and excerpt unless getFallbackText() is given.
 *   getUrlParts()      Breadcrumb parts of the previewed URL.
 *   bindSources( render ) Optional: bind the form fields that feed the preview.
 *   getFallbackText( context ) Optional: the page text Google shows without a
 *                      meta description; defaults to context.excerpt.
 *   getInheritedDescription( context ) Optional: the description shown when
 *                      the override is empty; defaults to config.descTemplate.
 *   getFallbackImage( network ) Optional: URL of the image the page shares
 *                      on `facebook` or `twitter` when no social image is
 *                      chosen (e.g. the product image).
 *
 * Social previews render when the card has .storesuite-seo-social-preview
 * elements and config.social is set (see renderSocial()).
 *
 * Optional config keys: variableDelimiter ('%%' for Yoast, '%' for Rank
 * Math) and titleMeasure ('px', the default, or 'chars').
 *
 * Adapter methods run with the engine as `this`, so they can use its helpers
 * (stripTags, slugify, truncate...).
 *
 * @param {Function} $ jQuery.
 */
( function ( $ ) {
	const StoreSuiteSeoPreview = {
		// Yoast's %%var%% syntax; config.variableDelimiter '%' switches to Rank Math's %var%.
		VARIABLE_PATTERN: /%%([a-z_]+)%%/g,
		// A lone % (not part of a finished %%var%%) followed by the partial name being typed.
		TRIGGER_PATTERN: /(^|[^%])%([a-z_]*)$/,
		VARIABLE_DELIMITER: '%%',
		// Yoast measures the SEO title as Google renders it on desktop.
		TITLE_FONT: '20px Arial, sans-serif',

		/**
		 * Build a preview instance from an adapter and start it.
		 *
		 * @param {Object} adapter Context adapter, see the file header.
		 * @return {Object} The running instance.
		 */
		create( adapter ) {
			const instance = Object.assign( Object.create( this ), adapter );
			instance.init();
			return instance;
		},

		init() {
			this.$card = $( this.cardSelector );

			if ( ! this.config || ! this.$card.length ) {
				return;
			}

			if ( this.config.variableDelimiter === '%' ) {
				this.VARIABLE_DELIMITER = '%';
				this.VARIABLE_PATTERN = /%([a-z0-9_]+)%/g;
				// Single-% syntax: a % that starts a word opens the menu, so a
				// finished %var% or "100%" does not.
				this.TRIGGER_PATTERN = /(^|\s)%([a-z0-9_]*)$/;
			}

			this.$title = $( this.titleSelector );
			this.$desc = $( this.descSelector );
			this.$keyphrase = $( this.keyphraseSelector );
			this.$preview = this.$card.find( '.storesuite-seo-preview' );
			this.$menu = null;
			this.$menuField = null;
			this.menuTrigger = null;

			this.$social = this.config.social
				? this.$card.find( '.storesuite-seo-social-preview' )
				: $();

			this.bindTabs();
			this.bindImagePickers();
			this.bindPreview();
			this.bindSocial();
			this.bindVariableMenu();
			this.bindPrimaryTerms();
			this.render();
		},

		/* ---------------------------------------------------------------
		 * Primary term selects
		 * ------------------------------------------------------------- */

		/**
		 * Keep each primary term select (select[data-primary-term-source])
		 * in step with the form's term field it names: it offers only the
		 * terms currently selected there (saved or not), and falls back to
		 * "None" when the chosen term is removed. The server checks the
		 * final assignment again on save.
		 */
		bindPrimaryTerms() {
			const self = this;

			this.$card
				.find( 'select[data-primary-term-source]' )
				.each( function () {
					const $primary = $( this );
					const source = $primary.data( 'primaryTermSource' );

					if ( ! $( source ).length ) {
						return;
					}

					const $none = $primary.find( 'option' ).first().clone();

					const rebuild = function () {
						const current = String( $primary.val() || '0' );
						const terms = self.getSelectedTerms( source );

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
					};

					$( source ).on( 'change', rebuild );
					rebuild();
				} );
		},

		/* ---------------------------------------------------------------
		 * Tabs (only rendered when the card has more than one)
		 * ------------------------------------------------------------- */

		bindTabs() {
			const self = this;

			/**
			 * Select a tab and show its panel. Roving tabindex keeps one tab in the order.
			 *
			 * @param {Object} $tab jQuery object of the tab button.
			 */
			const activate = function ( $tab ) {
				if ( ! $tab.length ) {
					return;
				}

				const tab = $tab.attr( 'data-seo-tab' );

				self.closeMenu();
				self.$card
					.find( '.storesuite-seo-tab' )
					.removeClass( 'is-active' )
					.attr( 'aria-selected', 'false' )
					.attr( 'tabindex', '-1' );
				$tab.addClass( 'is-active' )
					.attr( 'aria-selected', 'true' )
					.attr( 'tabindex', '0' )
					.trigger( 'focus' );
				self.$card.find( '.storesuite-seo-panel' ).each( function () {
					const active = $( this ).attr( 'data-seo-panel' ) === tab;
					$( this )
						.toggleClass( 'is-active', active )
						.prop( 'hidden', ! active );
				} );
			};

			this.$card.on( 'click', '.storesuite-seo-tab', function () {
				activate( $( this ) );
			} );

			this.$card.on(
				'keydown',
				'.storesuite-seo-tab',
				function ( event ) {
					const $tabs = self.$card.find( '.storesuite-seo-tab' );
					const index = $tabs.index( this );
					let next = null;

					if (
						'ArrowRight' === event.key ||
						'ArrowDown' === event.key
					) {
						next = $tabs.eq( ( index + 1 ) % $tabs.length );
					} else if (
						'ArrowLeft' === event.key ||
						'ArrowUp' === event.key
					) {
						next = $tabs.eq(
							( index - 1 + $tabs.length ) % $tabs.length
						);
					} else if ( 'Home' === event.key ) {
						next = $tabs.eq( 0 );
					} else if ( 'End' === event.key ) {
						next = $tabs.eq( $tabs.length - 1 );
					} else {
						return;
					}

					event.preventDefault();
					activate( next );
				}
			);
		},

		/* ---------------------------------------------------------------
		 * Social image pickers
		 * ------------------------------------------------------------- */

		bindImagePickers() {
			const self = this;

			this.$card.on(
				'click',
				'.storesuite-seo-image-select',
				function () {
					if ( typeof wp === 'undefined' || ! wp.media ) {
						return;
					}

					const $picker = $( this ).closest(
						'.storesuite-seo-image'
					);
					const frame = wp.media( {
						library: { type: 'image' },
						multiple: false,
					} );

					frame.on( 'select', function () {
						const image = frame
							.state()
							.get( 'selection' )
							.first()
							.toJSON();
						const preview =
							( image.sizes &&
								( image.sizes.medium || image.sizes.full ) ) ||
							image;

						self.setImage( $picker, image.id, preview.url );
					} );
					frame.open();
				}
			);

			this.$card.on(
				'click',
				'.storesuite-seo-image-remove',
				function () {
					self.setImage(
						$( this ).closest( '.storesuite-seo-image' ),
						'',
						''
					);
				}
			);
		},

		setImage( $picker, id, url ) {
			const $select = $picker.find( '.storesuite-seo-image-select' );
			const hasImage = !! id || !! url;

			$picker.toggleClass( 'has-image', hasImage );
			$picker
				.find( '.storesuite-seo-image-preview' )
				.empty()
				.append( url ? $( '<img>', { src: url, alt: '' } ) : null );
			$select.text(
				$select.attr(
					hasImage ? 'data-replace-label' : 'data-select-label'
				)
			);
			// The attachment ID and the keep/remove marker are separate fields.
			// An empty ID with no marker is not Remove for a URL-only image.
			$picker
				.find( '.storesuite-seo-image-id' )
				.val( id )
				.trigger( 'change' );
			$picker
				.find( '.storesuite-seo-image-marker' )
				.val( id || url ? '' : 'remove' );
		},

		/* ---------------------------------------------------------------
		 * Live values (helpers for adapters)
		 * ------------------------------------------------------------- */

		stripTags( html ) {
			const template = document.createElement( 'template' );
			template.innerHTML = html;
			return ( template.content.textContent || '' )
				.replace( /\s+/g, ' ' )
				.trim();
		},

		slugify( text ) {
			return text
				.toLowerCase()
				.replace( /[^a-z0-9\s-]/g, '' )
				.trim()
				.replace( /[\s-]+/g, '-' );
		},

		/**
		 * Cut text to a length at a word boundary.
		 *
		 * @param {string} text Text to shorten.
		 * @param {number} max  Maximum length.
		 * @return {string} The text, shortened only when longer than max.
		 */
		truncate( text, max ) {
			return text.length > max
				? text.substring( 0, max ).replace( /\s+\S*$/, '' )
				: text;
		},

		/**
		 * Focus keywords typed as one comma-separated value, as Rank Math stores them.
		 *
		 * @param {string} value Field value.
		 * @return {string[]} Trimmed keywords, the primary one first, empty ones dropped.
		 */
		splitKeywords( value ) {
			return ( value || '' )
				.split( ',' )
				.map( function ( keyword ) {
					return keyword.trim();
				} )
				.filter( Boolean );
		},

		/**
		 * The terms selected in one of the form's term fields.
		 *
		 * @param {string} selector The term select.
		 * @return {Object[]} `{ id, name }` per selected term, by name; "none" options are left out.
		 */
		getSelectedTerms( selector ) {
			return $( selector )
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
		},

		/**
		 * A form image at a size fit for a share card. The forms keep a
		 * 150px thumbnail URL next to the attachment ID, so the large URL
		 * comes from the server for the stored image, or from the media
		 * library for one picked since; the thumbnail is the last resort.
		 *
		 * @param {string} idSelector  Hidden field holding the attachment ID.
		 * @param {string} urlSelector Hidden field holding the thumbnail URL.
		 * @return {string} Image URL, '' without an image.
		 */
		getShareImage( idSelector, urlSelector ) {
			const id = String( $( idSelector ).val() || '' );
			const thumbnail = String( $( urlSelector ).val() || '' ).trim();
			const known = ( this.config.social || {} ).shareImages || {};

			if ( ! thumbnail || ! id || '0' === id ) {
				return thumbnail;
			}
			if ( known[ id ] ) {
				return known[ id ];
			}

			const media =
				typeof wp !== 'undefined' && wp.media && wp.media.attachment
					? wp.media.attachment( id )
					: null;
			const sizes = media ? media.get( 'sizes' ) : null;
			const size = sizes && ( sizes.large || sizes.full );

			return size && size.url ? size.url : thumbnail;
		},

		/**
		 * The page text Google shows when there is no meta description.
		 *
		 * @param {Object} context Variable values from getContext().
		 * @return {string} Text, '' when there is none.
		 */
		getPageText( context ) {
			return this.getFallbackText
				? this.getFallbackText( context )
				: context.excerpt || '';
		},

		/**
		 * Breadcrumb parts of a previewed URL: the base URL's host and path
		 * segments, then the live slug.
		 *
		 * @param {string} base Base URL the slug is appended to.
		 * @param {string} slug Slug, '' when there is none yet.
		 * @return {string[]} URL parts.
		 */
		buildUrlParts( base, slug ) {
			const parts = ( base || '' )
				.replace( /^https?:\/\//, '' )
				.split( '/' )
				.filter( Boolean );

			if ( slug ) {
				parts.push( slug );
			}
			return parts;
		},

		/**
		 * Replace the variables the form can resolve. Unknown variables are
		 * left as typed; the SEO plugin resolves them when the page is rendered.
		 *
		 * @param {string} text    Text containing %%variables%%.
		 * @param {Object} context Variable values keyed by name.
		 * @return {string} Text with the known variables replaced.
		 */
		replaceVariables( text, context ) {
			return text
				.replace( this.VARIABLE_PATTERN, function ( match, name ) {
					return Object.prototype.hasOwnProperty.call( context, name )
						? context[ name ]
						: match;
				} )
				.replace( /\s+/g, ' ' )
				.trim();
		},

		/**
		 * Yoast drops separators left dangling at either end when a variable
		 * resolves to nothing, e.g. "%%title%% %%sep%% %%sitename%%" with no title yet.
		 *
		 * @param {string} text Resolved title.
		 * @return {string} Title without leading or trailing separators.
		 */
		trimSeparators( text ) {
			const sep = this.config.replacements.sep;
			if ( ! sep ) {
				return text;
			}
			const escaped = sep.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
			return text
				.replace(
					new RegExp(
						'^(\\s*' +
							escaped +
							'\\s*)+|(\\s*' +
							escaped +
							'\\s*)+$',
						'g'
					),
					''
				)
				.trim();
		},

		/* ---------------------------------------------------------------
		 * Google preview + progress bars
		 * ------------------------------------------------------------- */

		bindPreview() {
			const self = this;
			const render = function () {
				self.render();
			};

			this.$card.on( 'input change', 'input, textarea', render );
			// A successful add clears the form with reset(), which fires no input
			// events; redraw once the fields hold their reset values.
			this.$card.closest( 'form' ).on( 'reset', function () {
				setTimeout( render, 0 );
			} );
			if ( this.bindSources ) {
				this.bindSources( render );
			}

			this.$card.on( 'click', '.storesuite-seo-mode-switch', function () {
				const desktop = self.$preview.attr( 'data-mode' ) !== 'desktop';
				self.$preview.attr(
					'data-mode',
					desktop ? 'desktop' : 'mobile'
				);
				$( this )
					.attr( 'aria-checked', desktop ? 'true' : 'false' )
					.attr(
						'aria-label',
						desktop
							? self.config.i18n.switchToMobile
							: self.config.i18n.switchToDesktop
					);
				self.render();
			} );
		},

		measureTitleWidth( text ) {
			if ( ! this.canvasContext ) {
				this.canvasContext = document
					.createElement( 'canvas' )
					.getContext( '2d' );
			}
			this.canvasContext.font = this.TITLE_FONT;
			return Math.round( this.canvasContext.measureText( text ).width );
		},

		escapeHtml( text ) {
			return $( '<div>' ).text( text ).html();
		},

		/**
		 * Bold the focus keyphrase words in the description, as Google does
		 * for the searcher's query.
		 *
		 * Matches on the raw text and escapes each piece, so a keyphrase can
		 * never match inside an HTML entity. Word boundaries are checked by
		 * hand: a lookbehind regex would throw on Safari before 16.4, and this
		 * file ships untranspiled.
		 *
		 * @param {string} text      Plain-text description.
		 * @param {string} keyphrase Focus keyphrase.
		 * @return {string} Escaped HTML with the keyphrase words wrapped in <strong>.
		 */
		highlightKeyphrase( text, keyphrase ) {
			const words = keyphrase
				.split( /\s+/ )
				.filter( function ( word ) {
					return word.length > 1;
				} )
				.map( function ( word ) {
					return word.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
				} );

			if ( ! words.length ) {
				return this.escapeHtml( text );
			}

			const pattern = new RegExp( words.join( '|' ), 'giu' );
			const wordChar = /[\p{L}\p{N}]/u;
			let html = '';
			let last = 0;
			let match;

			while ( ( match = pattern.exec( text ) ) !== null ) {
				const start = match.index;
				const end = start + match[ 0 ].length;
				const before = start > 0 ? text[ start - 1 ] : '';
				const after = end < text.length ? text[ end ] : '';

				// Only whole words: skip a match glued to letters or digits.
				if ( wordChar.test( before ) || wordChar.test( after ) ) {
					continue;
				}

				html +=
					this.escapeHtml( text.substring( last, start ) ) +
					'<strong>' +
					this.escapeHtml( match[ 0 ] ) +
					'</strong>';
				last = end;
			}

			return html + this.escapeHtml( text.substring( last ) );
		},

		setProgress( field, value, max, state ) {
			const $bar = this.$card.find(
				'[data-seo-field="' + field + '"] .storesuite-seo-progress'
			);
			$bar.attr( {
				'data-state': state,
				'aria-valuenow': value,
				'aria-valuemax': max,
			} );
			$bar.children( 'span' ).css(
				'width',
				Math.min( 100, ( value / max ) * 100 ) + '%'
			);
		},

		render() {
			const config = this.config;
			const context = this.getContext();
			const isCornerstone = $( this.cornerstoneSelector ).is(
				':checked'
			);
			let title = this.replaceVariables(
				( this.$title.val() || '' ).trim() || config.titleTemplate,
				context
			);
			title = this.trimSeparators( title );
			const inheritedDesc = this.getInheritedDescription
				? this.getInheritedDescription( context )
				: config.descTemplate;
			const desc = this.replaceVariables(
				( this.$desc.val() || '' ).trim() || inheritedDesc || '',
				context
			);
			const urlParts = this.getUrlParts();
			const isDesktop = this.$preview.attr( 'data-mode' ) === 'desktop';

			// Progress bars score what will be output, not the Google fallback below.
			const titleWidth =
				config.titleMeasure === 'chars'
					? title.length
					: this.measureTitleWidth( title );
			let titleState = 'good';
			if ( ! titleWidth || titleWidth > config.titleMaxWidth ) {
				titleState = 'bad';
			} else if ( titleWidth < config.titleMinWidth ) {
				// Yoast scores a short title orange, but allows it on cornerstone content.
				titleState = isCornerstone ? 'good' : 'ok';
			}
			this.setProgress(
				'title',
				titleWidth,
				config.titleMaxWidth,
				titleState
			);

			let descState = 'good';
			if ( ! desc.length ) {
				descState = 'bad';
			} else if (
				desc.length < config.descMinLength ||
				desc.length > config.descMaxLength
			) {
				// Yoast holds cornerstone content to the stricter standard.
				descState = isCornerstone ? 'bad' : 'ok';
			}
			this.setProgress(
				'metadesc',
				desc.length,
				config.descMaxLength,
				descState
			);

			// Without a description Google picks text from the page itself.
			const pageText = this.getPageText( context );
			let shownDesc = desc || pageText;
			const $desc = this.$preview.find( '.storesuite-seo-snippet-desc' );
			if ( shownDesc.length > config.descMaxLength ) {
				shownDesc =
					shownDesc
						.substring( 0, config.descMaxLength )
						.replace( /\s+\S*$/, '' ) + ' ...';
			}
			$desc.toggleClass( 'is-placeholder', ! shownDesc ).html(
				shownDesc
					? this.highlightKeyphrase(
							shownDesc,
							// Yoast only bolds the keyphrase in its desktop preview.
							isDesktop ? context.focuskw : ''
					  )
					: this.escapeHtml( config.i18n.descFallback )
			);

			this.$preview
				.find( '.storesuite-seo-snippet-title' )
				.toggleClass( 'is-placeholder', ! title )
				.text( title || config.i18n.titleFallback );
			this.$preview
				.find( '.storesuite-seo-snippet-sitename' )
				.text( config.replacements.sitename );
			this.$preview
				.find( '.storesuite-seo-snippet-url' )
				.text(
					isDesktop ? urlParts.join( ' › ' ) : urlParts[ 0 ] || ''
				);

			const $icon = this.$preview.find( '.storesuite-seo-snippet-icon' );
			if ( config.siteIcon && ! $icon.children().length ) {
				$icon.append( $( '<img>', { src: config.siteIcon, alt: '' } ) );
			}

			if ( this.$social.length ) {
				this.renderSocial(
					title,
					desc || pageText || context.term_description || '',
					context
				);
			}
		},

		/* ---------------------------------------------------------------
		 * Social previews (Facebook / X)
		 * ------------------------------------------------------------- */

		bindSocial() {
			const self = this;

			if ( ! this.$social.length ) {
				return;
			}

			// The form's own image (the fallback) changes outside the card:
			// re-render when a tab is shown. Picked images trigger a change.
			this.$card.on( 'click', '.storesuite-seo-tab', function () {
				self.render();
			} );
			this.$card.on(
				'change',
				'.storesuite-seo-social-use-facebook',
				function () {
					$( this )
						.closest( '[data-social-network]' )
						.find( '.storesuite-seo-social-fields' )
						.prop( 'hidden', this.checked );
				}
			);
		},

		/**
		 * The overrides typed or picked for one network.
		 *
		 * @param {string} network `facebook` or `twitter`.
		 * @param {Object} context Variable values for replaceVariables().
		 * @return {Object} title, desc and image ('' when not overridden).
		 */
		getSocialOverrides( network, context ) {
			const $network = this.$card.find(
				'[data-social-network="' + network + '"]'
			);
			const value = function ( field ) {
				return (
					$network
						.find(
							'[data-seo-field="' + network + '_' + field + '"]'
						)
						.find( 'input[type="text"], textarea' )
						.val() || ''
				).trim();
			};
			const $img = $network.find( '.storesuite-seo-image-preview img' );

			return {
				title: this.trimSeparators(
					this.replaceVariables( value( 'title' ), context )
				),
				desc: this.replaceVariables( value( 'description' ), context ),
				image: $img.length ? $img.attr( 'src' ) || '' : '',
			};
		},

		/**
		 * Render the Facebook and X previews with the SEO plugin's per-network
		 * fallbacks: an empty override shows what the page will share instead,
		 * and the empty fields show it as their placeholder.
		 *
		 * @param {string} seoTitle Resolved SEO title (override or template).
		 * @param {string} seoDesc  Resolved meta description, or the page text.
		 * @param {Object} context  Variable values for replaceVariables().
		 */
		renderSocial( seoTitle, seoDesc, context ) {
			const social = this.config.social;

			// Without the General tab its fields are not on the form: use the stored values.
			if ( ! this.$title.length ) {
				seoTitle = this.trimSeparators(
					this.replaceVariables(
						social.seoTitle || this.config.titleTemplate,
						context
					)
				);
			}
			if ( ! this.$desc.length ) {
				const inherited = this.getInheritedDescription
					? this.getInheritedDescription( context )
					: this.config.descTemplate;
				seoDesc =
					this.replaceVariables(
						social.seoDescription || inherited || '',
						context
					) ||
					this.getPageText( context ) ||
					context.term_description ||
					'';
			}

			// What a network shares without an image of its own; it can differ
			// per network (Rank Math adds a category's image to Facebook only).
			const self = this;
			const pageImage = function ( network ) {
				return (
					( self.getFallbackImage &&
						self.getFallbackImage( network ) ) ||
					social.defaultImage ||
					''
				);
			};
			const facebook = this.getSocialOverrides( 'facebook', context );
			const shared = {
				facebook: {
					title: facebook.title || seoTitle,
					desc: facebook.desc || seoDesc,
					image: facebook.image || pageImage( 'facebook' ),
				},
			};
			const useFacebook = this.$card
				.find( '.storesuite-seo-social-use-facebook' )
				.is( ':checked' );
			// With the switch on, X shares the Facebook overrides, but falls
			// back to its own image when Facebook has none chosen.
			const twitter = useFacebook
				? facebook
				: this.getSocialOverrides( 'twitter', context );

			shared.twitter = {
				title: twitter.title || seoTitle,
				desc: twitter.desc || seoDesc,
				image: twitter.image || pageImage( 'twitter' ),
			};

			this.setSocialPlaceholders( 'facebook', seoTitle, seoDesc );
			this.setSocialPlaceholders( 'twitter', seoTitle, seoDesc );

			this.$social.each( function () {
				const $preview = $( this );
				const network = $preview.attr( 'data-social-preview' );
				const data = shared[ network ];

				if ( ! data ) {
					return;
				}

				if ( 'twitter' === network ) {
					$preview.attr( 'data-card-type', social.twitterCardType );
				}

				const $image = $preview.find( '.storesuite-seo-social-image' );
				if ( $image.find( 'img' ).attr( 'src' ) !== data.image ) {
					$image
						.empty()
						.toggleClass( 'is-placeholder', ! data.image )
						.append(
							data.image
								? $( '<img>', { src: data.image, alt: '' } )
								: $( '<span>', {
										text: social.i18n.noImage,
								  } )
						);
				}

				$preview
					.find( '.storesuite-seo-social-domain' )
					.text( social.domain );
				$preview
					.find( '.storesuite-seo-social-title' )
					.toggleClass( 'is-placeholder', ! data.title )
					.text( data.title || self.config.i18n.titleFallback );
				$preview
					.find( '.storesuite-seo-social-desc' )
					.text( self.truncate( data.desc, 200 ) );
			} );
		},

		setSocialPlaceholders( network, title, desc ) {
			const $network = this.$card.find(
				'[data-social-network="' + network + '"]'
			);
			$network
				.find( '[data-seo-field="' + network + '_title"] input' )
				.attr( 'placeholder', title );
			$network
				.find(
					'[data-seo-field="' + network + '_description"] textarea'
				)
				.attr( 'placeholder', desc );
		},

		/* ---------------------------------------------------------------
		 * "Insert variable" menu
		 * ------------------------------------------------------------- */

		bindVariableMenu() {
			const self = this;

			this.$card.on(
				'click',
				'.storesuite-seo-insert-variable',
				function ( event ) {
					event.preventDefault();
					const $input = $( this )
						.closest( '.storesuite-seo-field' )
						.find( 'input[type="text"], textarea' );

					if ( self.$menu && self.$menuField.is( $input ) ) {
						self.closeMenu();
						return;
					}
					// A field that wasn't being edited gets the variable at its end.
					if (
						$input[ 0 ].ownerDocument.activeElement !== $input[ 0 ]
					) {
						$input.trigger( 'focus' );
						$input[ 0 ].setSelectionRange(
							$input.val().length,
							$input.val().length
						);
					}
					self.openMenu( $input, '', null );
				}
			);

			// Keep the field focused (and its caret where it was) when the button is pressed.
			this.$card.on(
				'mousedown',
				'.storesuite-seo-insert-variable',
				function ( event ) {
					event.preventDefault();
				}
			);

			this.$card.on(
				'input',
				'.storesuite-seo-field input[type="text"], .storesuite-seo-field textarea',
				function () {
					const before = this.value.substring(
						0,
						this.selectionStart
					);
					const match = before.match( self.TRIGGER_PATTERN );

					if ( match ) {
						self.openMenu( $( this ), match[ 2 ], {
							start: before.length - match[ 2 ].length - 1,
							end: before.length,
						} );
					} else if ( self.menuTrigger ) {
						self.closeMenu();
					}
				}
			);

			this.$card.on(
				'keydown',
				'.storesuite-seo-field input[type="text"], .storesuite-seo-field textarea',
				function ( event ) {
					if ( ! self.$menu ) {
						return;
					}
					const $options = self.$menu.find( '[role="option"]' );
					const getActiveIndex = function () {
						return $options.index(
							$options.filter( '.is-active' )
						);
					};

					if (
						event.key === 'ArrowDown' ||
						event.key === 'ArrowUp'
					) {
						event.preventDefault();
						if ( $options.length ) {
							const step = event.key === 'ArrowDown' ? 1 : -1;
							self.setActiveOption(
								$options.eq(
									( getActiveIndex() +
										step +
										$options.length ) %
										$options.length
								)
							);
						}
					} else if ( event.key === 'Enter' || event.key === 'Tab' ) {
						const index = getActiveIndex();
						if ( index > -1 ) {
							event.preventDefault();
							self.insertVariable(
								$options.eq( index ).attr( 'data-variable' )
							);
						}
					} else if ( event.key === 'Escape' ) {
						event.preventDefault();
						event.stopPropagation();
						self.closeMenu();
					}
				}
			);

			// mousedown, so the field keeps focus and its caret position.
			this.$card.on(
				'mousedown',
				'.storesuite-seo-variable-menu [role="option"]',
				function ( event ) {
					event.preventDefault();
					self.insertVariable( $( this ).attr( 'data-variable' ) );
				}
			);

			$( document ).on( 'mousedown', function ( event ) {
				if (
					self.$menu &&
					! $( event.target ).closest(
						'.storesuite-seo-variable-menu, .storesuite-seo-insert-variable'
					).length &&
					! self.$menuField.is( event.target )
				) {
					self.closeMenu();
				}
			} );
		},

		setActiveOption( $option ) {
			this.$menu
				.find( '[role="option"]' )
				.removeClass( 'is-active' )
				.attr( 'aria-selected', 'false' );
			$option.addClass( 'is-active' ).attr( 'aria-selected', 'true' );

			if ( $option.length && $option[ 0 ].scrollIntoView ) {
				$option[ 0 ].scrollIntoView( { block: 'nearest' } );
			}
		},

		/**
		 * @param {Object}      $input  jQuery object of the field the variable goes into.
		 * @param {string}      filter  Partial variable name typed after %.
		 * @param {Object|null} trigger Range of the typed "%partial" to replace, null when opened from the button.
		 */
		openMenu( $input, filter, trigger ) {
			const self = this;
			const needle = filter.toLowerCase();
			const matches = this.config.variables.filter(
				function ( variable ) {
					return (
						! needle ||
						variable.name.indexOf( needle ) === 0 ||
						variable.label.toLowerCase().indexOf( needle ) > -1
					);
				}
			);

			this.closeMenu();

			const listId =
				( $input.attr( 'id' ) || 'storesuite-seo-field' ) +
				'-variables';
			const $menu = $( '<ul>', {
				class: 'storesuite-seo-variable-menu',
				role: 'listbox',
				id: listId,
			} );

			if ( ! matches.length ) {
				$menu.append(
					$( '<li>', {
						class: 'storesuite-seo-variable-empty',
						text: this.config.i18n.noMatches,
					} )
				);
			}

			matches.forEach( function ( variable ) {
				$menu.append(
					$( '<li>', {
						role: 'option',
						'aria-selected': 'false',
						'data-variable': variable.name,
						class: variable.recommended ? 'is-recommended' : '',
					} )
						.append(
							$( '<span>', {
								class: 'storesuite-seo-variable-label',
								text: variable.label,
							} )
						)
						.append(
							$( '<code>', {
								text:
									self.VARIABLE_DELIMITER +
									variable.name +
									self.VARIABLE_DELIMITER,
							} )
						)
				);
			} );

			this.$menu = $menu;
			this.$menuField = $input;
			this.menuTrigger = trigger;

			$input
				.closest( '.storesuite-seo-field' )
				.addClass( 'has-variable-menu' )
				.find( '.storesuite-seo-insert-variable' )
				.attr( 'aria-expanded', 'true' )
				.attr( 'aria-controls', listId );
			$input.after( $menu );
			self.setActiveOption( $menu.find( '[role="option"]' ).first() );
		},

		closeMenu() {
			if ( ! this.$menu ) {
				return;
			}
			this.$menuField
				.closest( '.storesuite-seo-field' )
				.removeClass( 'has-variable-menu' )
				.find( '.storesuite-seo-insert-variable' )
				.attr( 'aria-expanded', 'false' )
				.removeAttr( 'aria-controls' );
			this.$menu.remove();
			this.$menu = null;
			this.$menuField = null;
			this.menuTrigger = null;
		},

		insertVariable( name ) {
			const input = this.$menuField[ 0 ];
			const trigger = this.menuTrigger;
			const start = trigger ? trigger.start : input.selectionStart;
			const end = trigger ? trigger.end : input.selectionEnd;
			const before = input.value.substring( 0, start );
			const after = input.value.substring( end );
			let token =
				this.VARIABLE_DELIMITER + name + this.VARIABLE_DELIMITER;

			// Keep variables from running into neighbouring words.
			if ( before && ! /\s$/.test( before ) ) {
				token = ' ' + token;
			}
			if ( ! after || ! /^\s/.test( after ) ) {
				token += ' ';
			}

			input.value = before + token + after;
			input.selectionStart = input.selectionEnd =
				before.length + token.length;

			this.closeMenu();
			// Lets the preview and the form's unsaved-changes bar react.
			$( input )
				.trigger( 'input' )
				.trigger( 'change' )
				.trigger( 'focus' );
		},
	};

	window.StoreSuiteSeoPreview = StoreSuiteSeoPreview;
} )( jQuery );
