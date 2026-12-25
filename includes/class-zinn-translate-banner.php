<?php
/**
 * The language suggestion banner: "Read this page in <language>?", offered in that language.
 *
 * ⛔ The text is in the language being OFFERED, not the page's: a visitor whose browser asks
 * for French and lands on an English page cannot read an English "switch to French" offer.
 * So the text is read from the OFFERED language's own catalogue (languages/*.l10n.php), not from
 * the page's locale. Those catalogues come from the batched pipeline (§2.19, translate_many);
 * there is no hand-written table.
 *
 * The visitor's preference is decided in the browser (assets/banner.js): a cached page is one
 * HTML for everybody. The server prints only the published alternates, so nothing here
 * varies per visitor.
 *
 * @package ZinnTranslate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the banner data and script on the front end, only when there is something to offer.
 */
final class Zinn_Translate_Banner {

	public const CONTEXT = 'language banner';

	/** The offer, in English: the msgid every catalogue is keyed on. */
	public const OFFER = 'Read this page in';

	/** The close label, in English: the msgid every catalogue is keyed on. */
	public const CLOSE = 'Close';

	/**
	 * The two strings in ENGLISH, the catalogue keys.
	 *
	 * ⛔ Never _x() here. On a site whose own language is not English, _x() has already
	 * translated them into THAT language, so no catalogue key matched and every visitor was
	 * offered the site's language instead of their own (ANS-127, zinnfloodtest.click, Arabic
	 * site: a German offer in Arabic inside lang="de"). The _x() calls in gettext_strings()
	 * exist only so `wp i18n make-pot` extracts them.
	 *
	 * @return array{0: string, 1: string} The offer and the close label, in English.
	 */
	public static function source(): array {
		return array( self::OFFER, self::CLOSE );
	}

	/**
	 * The same two strings as gettext sees them; this is what `wp i18n make-pot` extracts.
	 *
	 * @return array{0: string, 1: string} The offer and the close label in the site's language.
	 */
	public static function gettext_strings(): array {
		return array(
			_x( 'Read this page in', 'language banner', 'zinn-translate' ),
			_x( 'Close', 'language banner', 'zinn-translate' ),
		);
	}

	/**
	 * The catalogue file shipped for a language, or an empty string.
	 *
	 * @param string $code Language code.
	 * @return string Path of the .l10n.php file.
	 */
	private static function catalogue( string $code ): string {
		// Filipino ships as WordPress locale tl (engine/hosting/wp_credentials.py maps fil -> tl).
		$wanted = 'fil' === $code ? 'tl' : str_replace( '-', '_', $code );
		$files  = array();
		foreach ( (array) glob( dirname( __DIR__ ) . '/languages/zinn-translate-*.l10n.php' ) as $path ) {
			$files[] = substr( basename( (string) $path, '.l10n.php' ), strlen( 'zinn-translate-' ) );
		}
		$locale = Zinn_Translate_Locale_Switch::pick( $wanted, $files );
		return '' === $locale ? '' : dirname( __DIR__ ) . '/languages/zinn-translate-' . $locale . '.l10n.php';
	}

	/**
	 * The offer text for a language, in that language, from the plugin's own translated catalogue.
	 *
	 * The catalogues come from the batched pipeline (scripts/wp-i18n-translate.py,
	 * LlmTranslator.translate_many); nothing is typed by hand. No catalogue: English.
	 *
	 * @param string $code Language code.
	 * @return array{0: string, 1: string} The offer and the close label.
	 */
	public static function text( string $code ): array {
		$source = self::source();
		$file   = self::catalogue( $code );
		if ( '' === $file || ! is_readable( $file ) ) {
			return $source;
		}
		$data     = include $file;
		$messages = is_array( $data ) && isset( $data['messages'] ) ? (array) $data['messages'] : array();
		$offer    = (string) ( $messages[ self::CONTEXT . "\x04" . $source[0] ] ?? '' );
		$close    = (string) ( $messages[ self::CONTEXT . "\x04" . $source[1] ] ?? '' );
		return array( '' === $offer ? $source[0] : $offer, '' === $close ? $source[1] : $close );
	}

	/**
	 * The alternates the banner may offer, given the switcher's entries.
	 *
	 * @param array<int, array{code: string, label: string, url: string, current: bool, dir: string}> $entries Switcher entries.
	 * @return array<int, array{code: string, hreflang: string, url: string, label: string, text: string, close: string, dir: string}> Options.
	 */
	public static function options( array $entries ): array {
		$options = array();
		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['current'] ) ) {
				continue;
			}
			$code      = (string) $entry['code'];
			$text      = self::text( $code );
			$options[] = array(
				'code'     => $code,
				'hreflang' => Zinn_Translate_Locales::hreflang( $code ),
				'url'      => (string) $entry['url'],
				'label'    => Zinn_Translate_Locales::native_name( $code ),
				'text'     => $text[0],
				'close'    => $text[1],
				'dir'      => (string) $entry['dir'],
			);
		}
		return $options;
	}

	/**
	 * Register the front-end hook.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Ship the script and its data, and only on a front-end page with something to offer.
	 *
	 * ⛔ CLAUDE.md §2.22: no alternates, no script. The banner is on by default and off with
	 * the `zinn_translate_language_banner` filter or the `language_banner` option set to 0.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( is_admin() || is_feed() || is_embed() ) {
			return;
		}
		if ( ! apply_filters( 'zinn_translate_language_banner', Zinn_Translate_Options::flag( 'language_banner' ) ) ) {
			return;
		}
		$options = self::options( Zinn_Translate_Switcher::entries() );
		if ( array() === $options ) {
			return;
		}
		$current = Zinn_Translate_Router::current();
		$tag     = '' === $current ? Zinn_Translate_Options::source_locale() : $current;
		wp_register_style(
			'zinn-translate-banner',
			plugins_url( 'assets/banner.css', ZINN_TRANSLATE_FILE ),
			array(),
			ZINN_TRANSLATE_VERSION
		);
		wp_enqueue_style( 'zinn-translate-banner' );
		wp_register_script(
			'zinn-translate-banner',
			plugins_url( 'assets/banner.js', ZINN_TRANSLATE_FILE ),
			array(),
			ZINN_TRANSLATE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'zinn-translate-banner',
			'window.zinnTranslateBanner=' . wp_json_encode(
				array(
					'current' => Zinn_Translate_Locales::hreflang( $tag ),
					'options' => $options,
				)
			) . ';',
			'before'
		);
		wp_enqueue_script( 'zinn-translate-banner' );
	}
}
