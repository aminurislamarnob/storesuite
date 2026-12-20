( function ( $ ) {
	var StoreSuiteGlobal = {
		init: function () {
			this.handleSidebarCollapseToggle();
			this.handleSubmenuToggle();
			this.handleDropdown();
			this.handleRowActions();
			this.handleToolbarMenus();
			this.handleThemeToggle();
			this.forgetOneTimeQueryArgs();
		},

		// The result of a bulk action is in the address for one page load only:
		// a reload, which the product bulk actions end with, must not repeat it.
		forgetOneTimeQueryArgs: function () {
			var url = new URL( window.location.href );
			var args = ( window.storeSuiteGlobal || {} ).oneTimeQueryArgs || [];
			var present = args.filter( function ( arg ) {
				return url.searchParams.has( arg );
			} );

			if ( ! present.length ) {
				return;
			}

			present.forEach( function ( arg ) {
				url.searchParams.delete( arg );
			} );
			window.history.replaceState( window.history.state, '', url.href );
		},

		handleThemeToggle: function () {
			var themePreferenceStorageKey = 'storesuite_theme_mode';
			var $themeToggle = $( '.storesuite-theme-toggle' );
			var $root = $( document.documentElement );

			if ( ! $themeToggle.length ) {
				return;
			}

			function persistThemePreference( mode ) {
				try {
					localStorage.setItem( themePreferenceStorageKey, mode );
				} catch ( storageError ) {}
			}

			function currentMode() {
				return $root.attr( 'data-theme' ) === 'dark' ? 'dark' : 'light';
			}

			// Dark styles for the TinyMCE content iframe. WordPress bundles
			// TinyMCE 4 (lightgray skin) with no dark skin, and its init
			// serialization mangles a server-side content_style that contains
			// quotes — so we inject the stylesheet straight into the iframe and
			// gate it on a data-theme attribute we toggle here.
			function buildEditorDarkCss() {
				var s = 'html[data-theme=dark] body.mce-content-body';
				return (
					s + '{background-color:#243449;color:rgb(203 213 225);}' +
					s + ' h1,' + s + ' h2,' + s + ' h3,' + s + ' h4,' + s + ' h5,' + s + ' h6{color:#f1f5f9;}' +
					s + ' a{color:#3b6ce0;}' +
					s + ' blockquote{border-left-color:rgb(51 65 85);color:rgb(148 163 184);}' +
					s + ' hr{border-color:rgb(51 65 85);}' +
					s + ' table td,' + s + ' table th{border-color:rgb(51 65 85);}' +
					s + ' code,' + s + ' pre{background-color:#172033;color:rgb(203 213 225);}'
				);
			}

			// Mirror the dashboard theme onto a single TinyMCE content iframe.
			function themeEditor( editor ) {
				var doc = editor.getDoc && editor.getDoc();
				if ( ! doc || ! doc.documentElement ) {
					return;
				}
				if ( ! doc.getElementById( 'storesuite-editor-dark' ) ) {
					var style = doc.createElement( 'style' );
					style.id = 'storesuite-editor-dark';
					style.textContent = buildEditorDarkCss();
					( doc.head || doc.documentElement ).appendChild( style );
				}
				doc.documentElement.setAttribute( 'data-theme', currentMode() );
			}

			// Editors initialize asynchronously, so handle both editors that are
			// already up and ones that init later (including after a toggle).
			function syncEditorsTheme() {
				if ( ! window.tinymce || ! window.tinymce.editors ) {
					return;
				}
				window.tinymce.editors.forEach( function ( editor ) {
					if ( editor.initialized ) {
						themeEditor( editor );
					} else {
						editor.on( 'init', function () {
							themeEditor( editor );
						} );
					}
				} );
			}

			// The sidebar logo and icon can each have a dark variant. Both URLs
			// ride along on the image as data attributes so the swap is a src
			// change rather than a re-render.
			function applyBrandingImages( mode ) {
				$( '.storesuite-sidebar-logo [data-storesuite-dark-src]' ).attr(
					'src',
					function () {
						return (
							$( this ).data(
								mode === 'dark'
									? 'storesuiteDarkSrc'
									: 'storesuiteLightSrc'
							) || $( this ).attr( 'src' )
						);
					}
				);
			}

			function applyThemeMode( mode ) {
				$root.attr( 'data-theme', mode );
				$themeToggle.attr(
					'aria-pressed',
					mode === 'dark' ? 'true' : 'false'
				);
				applyBrandingImages( mode );
				syncEditorsTheme();
			}

			// TinyMCE (wp-tinymce.js) often loads after this script, so polling
			// avoids missing editors that initialize later — e.g. when the page
			// is reloaded while dark mode is active.
			function whenTinymceReady( onReady ) {
				if ( window.tinymce ) {
					onReady();
					return;
				}
				var attempts = 0;
				var poll = setInterval( function () {
					attempts++;
					if ( window.tinymce ) {
						clearInterval( poll );
						onReady();
					} else if ( attempts > 50 ) {
						clearInterval( poll );
					}
				}, 100 );
			}

			// Reflect the theme resolved by the inline head script on load.
			applyThemeMode( currentMode() );

			// Theme existing editors plus any added after TinyMCE is ready.
			whenTinymceReady( function () {
				syncEditorsTheme();
				window.tinymce.on( 'AddEditor', function ( event ) {
					event.editor.on( 'init', function () {
						themeEditor( event.editor );
					} );
				} );
			} );

			$themeToggle.on( 'click', function () {
				var nextMode = currentMode() === 'dark' ? 'light' : 'dark';
				applyThemeMode( nextMode );
				persistThemePreference( nextMode );
			} );
		},

		handleSubmenuToggle: function () {
			$( document ).on(
				'click',
				'ul.storesuite-dashboard-menu li.has-submenu > a',
				function ( e ) {
					// In collapsed sidebar submenus appear as CSS hover flyouts — don't intercept.
					if (
						$( '.my-storesuite-container' ).hasClass(
							'storesuite-sidebar-collapsed'
						)
					) {
						return;
					}
					e.preventDefault();
					var $li = $( this ).closest( 'li' );
					var $submenu = $li.children( '.submenu' );
					if ( $li.hasClass( 'is-open' ) ) {
						$submenu.stop( true, false ).slideUp( 250, function () {
							$li.removeClass( 'is-open' );
							$submenu.css( 'display', '' );
						} );
					} else {
						$li.addClass( 'is-open' );
						$submenu
							.stop( true, false )
							.hide()
							.slideDown( 250, function () {
								$submenu.css( 'display', '' );
							} );
					}
				}
			);
		},

		handleSidebarCollapseToggle: function () {
			var collapsedPreferenceStorageKey = 'storesuite_sidebar_collapsed';
			var minViewportWidthForCollapsedSidebar = 768;
			var maxTabletViewportWidth = 1024;
			var $dashboardContainer = $( '.my-storesuite-container' );
			var $sidebarCollapseToggle = $( '.storesuite-sidebar-trigger' );

			if (
				! $dashboardContainer.length ||
				! $sidebarCollapseToggle.length
			) {
				return;
			}

			function isViewportWideEnoughForCollapsedSidebar() {
				// Use the layout viewport (clientWidth) so this matches the CSS
				// media queries; window.innerWidth tracks the visual viewport and
				// can diverge under zoom / dev tools, desyncing JS from CSS.
				return (
					document.documentElement.clientWidth >=
					minViewportWidthForCollapsedSidebar
				);
			}

			function applySidebarCollapsedState( isCollapsed ) {
				$dashboardContainer.toggleClass(
					'storesuite-sidebar-collapsed',
					isCollapsed
				);
				$sidebarCollapseToggle.attr(
					'aria-expanded',
					isCollapsed ? 'false' : 'true'
				);
			}

			function isTabletViewport() {
				var viewportWidth = document.documentElement.clientWidth;
				return (
					viewportWidth >= minViewportWidthForCollapsedSidebar &&
					viewportWidth <= maxTabletViewportWidth
				);
			}

			function persistCollapsedPreference( isCollapsed ) {
				try {
					// '0' is stored explicitly (instead of removing the key) so an
					// expanded choice survives the collapsed-by-default tablet range.
					localStorage.setItem(
						collapsedPreferenceStorageKey,
						isCollapsed ? '1' : '0'
					);
				} catch ( storageError ) {}
			}

			function readCollapsedPreferenceFromStorage() {
				var storedPreference = null;
				try {
					storedPreference = localStorage.getItem(
						collapsedPreferenceStorageKey
					);
				} catch ( storageError ) {}
				if ( '1' === storedPreference ) {
					return true;
				}
				if ( '0' === storedPreference ) {
					return false;
				}
				// No explicit choice: collapse on tablets, expand on desktop.
				return isTabletViewport();
			}

			function applyMobileOpenState( isOpen ) {
				$dashboardContainer.toggleClass(
					'storesuite-sidebar-mobile-open',
					isOpen
				);
				$sidebarCollapseToggle.attr(
					'aria-expanded',
					isOpen ? 'true' : 'false'
				);
			}

			function syncSidebarCollapsedState() {
				if ( ! isViewportWideEnoughForCollapsedSidebar() ) {
					// Narrow viewport: drop the desktop collapse, start closed.
					applySidebarCollapsedState( false );
					applyMobileOpenState( false );
					return;
				}
				// Wide viewport: drop the off-canvas state, restore preference.
				$dashboardContainer.removeClass(
					'storesuite-sidebar-mobile-open'
				);
				applySidebarCollapsedState(
					readCollapsedPreferenceFromStorage()
				);
			}

			function handleSidebarToggleInteraction( event ) {
				event.preventDefault();

				// Narrow viewport: the trigger opens/closes the off-canvas drawer.
				if ( ! isViewportWideEnoughForCollapsedSidebar() ) {
					applyMobileOpenState(
						! $dashboardContainer.hasClass(
							'storesuite-sidebar-mobile-open'
						)
					);
					return;
				}

				var shouldBeCollapsed = ! $dashboardContainer.hasClass(
					'storesuite-sidebar-collapsed'
				);
				applySidebarCollapsedState( shouldBeCollapsed );
				persistCollapsedPreference( shouldBeCollapsed );
			}

			// Close the off-canvas drawer when tapping the backdrop (outside
			// the sidebar and away from the trigger).
			function handleOutsideClickToClose( event ) {
				if (
					isViewportWideEnoughForCollapsedSidebar() ||
					! $dashboardContainer.hasClass(
						'storesuite-sidebar-mobile-open'
					)
				) {
					return;
				}
				var $target = $( event.target );
				if (
					$target.closest( '.my-storesuite-sidebar' ).length ||
					$target.closest( '.storesuite-sidebar-trigger' ).length
				) {
					return;
				}
				applyMobileOpenState( false );
			}

			syncSidebarCollapsedState();
			$( window ).on( 'resize', syncSidebarCollapsedState );
			$sidebarCollapseToggle.on(
				'click',
				handleSidebarToggleInteraction
			);
			$( document ).on( 'click', handleOutsideClickToClose );
		},

		handleDropdown: function () {
			const dropdown =
				'.storesuite-dropdown:not(.storesuite-row-actions)';
			const menu = '.storesuite-dropdown-menu';

			$( document ).on(
				'click',
				dropdown + ' .storesuite-dropdown-icon',
				function () {
					const $menu = $( this ).closest( dropdown ).find( menu );
					$( dropdown )
						.find( menu )
						.not( $menu )
						.stop( true, false )
						.slideUp( 200 );
					$menu.stop( true, false ).slideToggle( 200 );
				}
			);

			$( document ).on( 'click', function ( event ) {
				if ( ! $( event.target ).closest( dropdown ).length ) {
					$( dropdown )
						.find( menu )
						.stop( true, false )
						.slideUp( 200 );
				}
			} );
		},

		handleRowActions() {
			const disclosure = '.storesuite-row-actions';
			const trigger = '.storesuite-row-actions-trigger';
			const expandedTrigger = trigger + '[aria-expanded="true"]';
			const menuItemSelector = 'a[href], button:not(:disabled)';
			const $document = $( document );
			const releases = new WeakMap();

			function getMenuItems( menu ) {
				return Array.from(
					menu.querySelectorAll( menuItemSelector )
				).filter( function ( item ) {
					return ! item.hidden && item.offsetParent !== null;
				} );
			}

			function setExpanded( $button, expanded ) {
				const menu = $button
					.attr( 'aria-expanded', expanded ? 'true' : 'false' )
					.siblings( '.storesuite-dropdown-menu' )
					.prop( 'hidden', ! expanded )[ 0 ];

				if ( ! menu ) {
					return null;
				}
				if ( releases.has( menu ) ) {
					releases.get( menu )();
					releases.delete( menu );
				}
				if ( expanded ) {
					releases.set( menu, floatRowMenu( $button[ 0 ], menu ) );
				}
				return menu;
			}

			$document.on( 'click', trigger, function () {
				const $button = $( this );
				setExpanded( $button, ! $button.is( expandedTrigger ) );
			} );

			$document.on( 'click', function ( event ) {
				const $current = $( event.target )
					.closest( disclosure )
					.children( trigger );

				$( expandedTrigger )
					.not( $current )
					.each( function () {
						setExpanded( $( this ), false );
					} );
			} );

			$document.on(
				'keydown storesuite:close-row-actions',
				disclosure,
				function ( event ) {
					const $container = $( this );
					const $trigger = $container.children( trigger );
					if ( ! $trigger.length ) {
						return;
					}

					if (
						event.type === 'storesuite:close-row-actions' ||
						event.key === 'Escape'
					) {
						const $openButton =
							$container.children( expandedTrigger );
						if ( ! $openButton.length ) {
							return;
						}

						event.preventDefault();
						event.stopPropagation();
						$openButton[ 0 ].focus();
						setExpanded( $openButton, false );
						return;
					}

					if ( event.type !== 'keydown' ) {
						return;
					}

					const isArrowDown = event.key === 'ArrowDown';
					const isArrowUp = event.key === 'ArrowUp';
					const isHome = event.key === 'Home';
					const isEnd = event.key === 'End';
					if ( ! isArrowDown && ! isArrowUp && ! isHome && ! isEnd ) {
						return;
					}

					const isOpen = $trigger.is( expandedTrigger );
					const onTrigger = event.target === $trigger[ 0 ];

					if ( onTrigger && ( isArrowDown || isArrowUp ) ) {
						event.preventDefault();
						const menu = isOpen
							? $trigger.siblings(
									'.storesuite-dropdown-menu'
							  )[ 0 ]
							: setExpanded( $trigger, true );
						if ( ! menu ) {
							return;
						}
						const items = getMenuItems( menu );
						if ( items.length ) {
							items[ isArrowDown ? 0 : items.length - 1 ].focus();
						}
						return;
					}

					if ( ! isOpen || onTrigger ) {
						return;
					}

					const menu = $trigger.siblings(
						'.storesuite-dropdown-menu'
					)[ 0 ];
					if ( ! menu || ! menu.contains( event.target ) ) {
						return;
					}

					const items = getMenuItems( menu );
					if ( ! items.length ) {
						return;
					}

					event.preventDefault();
					const currentIndex = items.indexOf( event.target );
					if ( isHome ) {
						items[ 0 ].focus();
					} else if ( isEnd ) {
						items[ items.length - 1 ].focus();
					} else if ( isArrowDown ) {
						items[ ( currentIndex + 1 ) % items.length ].focus();
					} else if ( isArrowUp ) {
						items[
							( currentIndex - 1 + items.length ) % items.length
						].focus();
					}
				}
			);
		},

		// A menu in a list's toolbar: the element right after its
		// `.storesuite-toolbar-menu-toggle` button. Its content stays usable
		// while it is open; a click elsewhere or Escape closes it.
		handleToolbarMenus() {
			const toggles = '.storesuite-toolbar-menu-toggle';
			const releases = new WeakMap();

			function openToggles() {
				return document.querySelectorAll(
					toggles + '[aria-expanded="true"]'
				);
			}

			function setOpen( toggle, open ) {
				const menu = toggle.nextElementSibling;

				toggle.setAttribute( 'aria-expanded', String( open ) );
				menu.hidden = ! open;

				if ( releases.has( menu ) ) {
					releases.get( menu )();
					releases.delete( menu );
				}
				if ( open ) {
					releases.set( menu, floatRowMenu( toggle, menu ) );
				}
			}

			document.addEventListener( 'click', function ( event ) {
				const clicked = event.target.closest( toggles );

				openToggles().forEach( function ( toggle ) {
					if (
						toggle !== clicked &&
						! toggle.nextElementSibling.contains( event.target )
					) {
						setOpen( toggle, false );
					}
				} );

				if ( clicked ) {
					setOpen(
						clicked,
						clicked.getAttribute( 'aria-expanded' ) !== 'true'
					);
				}
			} );

			document.addEventListener( 'keydown', function ( event ) {
				if ( event.key !== 'Escape' || event.isComposing ) {
					return;
				}
				openToggles().forEach( function ( toggle ) {
					setOpen( toggle, false );
					toggle.focus();
				} );
			} );
		},
	};

	/**
	 * Float an open row menu over the page, under its trigger (over it when
	 * the window has more room above), so the menu neither stretches its row
	 * nor is cut off by the table's scroll box or phone viewport edge.
	 *
	 * @param {HTMLElement} trigger The button that opened the menu.
	 * @param {HTMLElement} menu    The open menu.
	 * @return {Function} Puts the menu back in the layout and stops following the trigger.
	 */
	function floatRowMenu( trigger, menu ) {
		const gap = 4;
		const margin = 8;
		let floating = false;

		function unclamp() {
			[ 'max-height', 'overflow-y', 'box-sizing' ].forEach(
				function ( property ) {
					menu.style.removeProperty( property );
				}
			);
		}

		function clear() {
			[ 'position', 'top', 'left', 'right', 'bottom', 'z-index' ].forEach(
				function ( property ) {
					menu.style.removeProperty( property );
				}
			);
			unclamp();
			floating = false;
		}

		function place() {
			if ( menu.hidden || ! trigger.isConnected ) {
				release();
				return;
			}

			unclamp();
			const anchor = trigger.getBoundingClientRect();
			const height = menu.offsetHeight;
			const roomBelow = window.innerHeight - margin - anchor.bottom - gap;
			const roomAbove = anchor.top - gap - margin;
			// Below when it fits there; otherwise on the side with more room.
			const below =
				height <= roomBelow ||
				( height > roomAbove && roomBelow >= roomAbove );
			const room = Math.max( 0, below ? roomBelow : roomAbove );

			// A menu taller than the window allows scrolls, so every item stays reachable.
			if ( height > room ) {
				menu.style.boxSizing = 'border-box';
				menu.style.maxHeight = room + 'px';
				menu.style.overflowY = 'auto';
			}

			menu.style.position = 'fixed';
			menu.style.zIndex = '1000';
			menu.style.top =
				( below
					? anchor.bottom + gap
					: anchor.top - gap - Math.min( height, room ) ) + 'px';
			const maxLeft = Math.max(
				margin,
				window.innerWidth - margin - menu.offsetWidth
			);
			menu.style.left =
				Math.min(
					maxLeft,
					Math.max( margin, anchor.right - menu.offsetWidth )
				) + 'px';
			menu.style.right = 'auto';
			menu.style.bottom = 'auto';
		}

		// The layout decides whether the menu floats: check it afresh when
		// the window size changes, since a breakpoint may have been crossed.
		function update() {
			clear();
			floating = window.getComputedStyle( menu ).position === 'absolute';
			if ( floating ) {
				place();
			}
		}

		function follow() {
			if ( floating ) {
				place();
			}
		}

		function release() {
			window.removeEventListener( 'scroll', follow, true );
			window.removeEventListener( 'resize', update );
			clear();
		}

		update();
		window.addEventListener( 'scroll', follow, true );
		window.addEventListener( 'resize', update );

		return release;
	}

	// The Team app's React row menus share the placement.
	window.StoreSuiteRowActions = { float: floatRowMenu };

	StoreSuiteGlobal.init();
} )( jQuery );
