/**
 * Zinn Translate language suggestion banner.
 *
 * A full-page cache serves one HTML to every visitor, so the decision "does this visitor
 * prefer another language we publish?" is made here, in the browser, from navigator.languages.
 * The server prints only the list of published alternates (see Zinn_Translate_Banner).
 */
( function ( root ) {
	'use strict';

	var KEY = 'zinnTranslateBannerDismissed';

	function primary( tag ) {
		return String( tag ).toLowerCase().split( /[-_]/ )[ 0 ];
	}

	/**
	 * The option to suggest, or null. Walks the visitor's languages in preference order and
	 * stops at the first one the page is ALREADY in (nothing to suggest) or one we publish.
	 */
	function pick( options, accepted, currentTag ) {
		var cur = primary( currentTag );
		var i, j, tag, exact, loose;
		for ( i = 0; i < accepted.length; i++ ) {
			tag = String( accepted[ i ] ).toLowerCase().replace( '_', '-' );
			if ( primary( tag ) === cur ) {
				return null;
			}
			exact = null;
			loose = null;
			for ( j = 0; j < options.length; j++ ) {
				if ( options[ j ].hreflang.toLowerCase() === tag ) {
					exact = options[ j ];
				} else if ( ! loose && primary( options[ j ].hreflang ) === primary( tag ) ) {
					loose = options[ j ];
				}
			}
			if ( exact || loose ) {
				return exact || loose;
			}
		}
		return null;
	}

	function show( doc, option, storage ) {
		var bar = doc.createElement( 'div' );
		bar.className = 'zinn-translate-banner';
		bar.setAttribute( 'role', 'region' );
		bar.setAttribute( 'lang', option.hreflang );
		bar.setAttribute( 'dir', option.dir );
		var text = doc.createElement( 'span' );
		text.textContent = option.text + ' ';
		var link = doc.createElement( 'a' );
		link.href = option.url;
		link.setAttribute( 'hreflang', option.hreflang );
		link.textContent = option.label;
		link.addEventListener( 'click', function () {
			storage.setItem( KEY, '1' );
		} );
		var close = doc.createElement( 'button' );
		close.type = 'button';
		close.setAttribute( 'aria-label', option.close );
		close.textContent = '×';
		close.addEventListener( 'click', function () {
			storage.setItem( KEY, '1' );
			bar.remove();
		} );
		bar.appendChild( text );
		bar.appendChild( link );
		bar.appendChild( close );
		doc.body.insertBefore( bar, doc.body.firstChild );
		return bar;
	}

	function run( win ) {
		var cfg = win.zinnTranslateBanner;
		if ( ! cfg || ! cfg.options || ! cfg.options.length ) {
			return null;
		}
		var storage;
		try {
			storage = win.localStorage;
			if ( storage.getItem( KEY ) ) {
				return null;
			}
		} catch {
			return null;
		}
		var accepted = win.navigator.languages && win.navigator.languages.length ? win.navigator.languages : [ win.navigator.language || '' ];
		var option = pick( cfg.options, accepted, cfg.current );
		return option ? show( win.document, option, storage ) : null;
	}

	if ( root.document && root.zinnTranslateBanner ) {
		run( root );
	}
	root.zinnTranslateBannerApi = { pick: pick, run: run };
}( globalThis ) );
