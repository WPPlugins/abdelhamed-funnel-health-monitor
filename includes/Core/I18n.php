<?php
/**
 * Bilingual Internationalization Manager (English default + built-in Arabic RTL).
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class I18n {

	/**
	 * Cached Arabic dictionary.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $ar_map = null;

	/**
	 * Initialization hook (WordPress 4.6+ auto-loads WordPress.org translations;
	 * built-in Arabic RTL dictionary loads on demand via load_arabic_map()).
	 */
	public static function init(): void {
		// WordPress 4.6+ auto-loads plugin translations automatically.
	}

	/**
	 * Determine effective UI language ('ar' or 'en').
	 */
	public static function get_language(): string {
		$settings = Settings::get_all();
		$mode     = $settings['general']['ui_language'] ?? 'auto';

		if ( 'ar' === $mode ) {
			return 'ar';
		}

		if ( 'en' === $mode ) {
			return 'en';
		}

		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return ( is_string( $locale ) && str_starts_with( strtolower( $locale ), 'ar' ) ) ? 'ar' : 'en';
	}

	/**
	 * Whether active Abdelhamed Funnel Health Monitor UI should render RTL.
	 */
	public static function is_rtl(): bool {
		return 'ar' === self::get_language();
	}

	/**
	 * Translate string using WordPress .mo first, falling back to built-in Arabic dictionary.
	 */
	public static function translate( string $text ): string {
		$lang = self::get_language();

		if ( 'en' === $lang ) {
			return $text;
		}

		// Try standard WordPress loaded .mo translation if available (PCP-compliant lookup).
		if ( function_exists( 'get_translations_for_domain' ) ) {
			$translations  = get_translations_for_domain( AFHM_TEXT_DOMAIN );
			$wp_translated = $translations->translate( $text );
			if ( is_string( $wp_translated ) && $wp_translated !== $text ) {
				return $wp_translated;
			}
		}

		$map = self::load_arabic_map();
		return $map[ $text ] ?? $text;
	}

	/**
	 * Load built-in Arabic dictionary once per request.
	 *
	 * @return array<string, string>
	 */
	private static function load_arabic_map(): array {
		if ( null === self::$ar_map ) {
			$file = AFHM_DIR . 'includes/Core/arabic-dictionary.php';
			if ( is_readable( $file ) ) {
				$loaded       = require $file;
				self::$ar_map = is_array( $loaded ) ? $loaded : array();
			} else {
				self::$ar_map = array();
			}
		}

		return self::$ar_map;
	}

	/**
	 * Reset cached dictionary (useful in tests).
	 */
	public static function reset_cache(): void {
		self::$ar_map = null;
	}
}
