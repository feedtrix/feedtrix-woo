<?php

defined( 'ABSPATH' ) || exit;

/**
 * "AI-ready store" badge in the store footer (ai_badge switch, off by default).
 *
 * Shown only when the store owner turns it on (in WordPress or in the FeedTrix dashboard) and the store
 * is connected to FeedTrix. The badge links to the store's public AI readiness report on feedtrix.com.
 * No scripts, images or requests to other servers: plain HTML and inline SVG.
 */
final class FeedTrix_Badge {

	public const REPORT_URL = 'https://feedtrix.com/audit/';

	/** @var FeedTrix_Settings */
	private $settings;

	public function __construct( FeedTrix_Settings $settings ) {
		$this->settings = $settings;
	}

	public function register(): void {
		if ( ! $this->settings->ai_badge_enabled() || ! $this->settings->is_connected() ) {
			return;
		}
		add_action( 'wp_footer', array( $this, 'render' ), 20 );
	}

	public function render(): void {
		if ( is_admin() || wp_doing_ajax() || is_embed() ) {
			return;
		}
		echo self::html( (string) wp_parse_url( home_url(), PHP_URL_HOST ), __( 'AI-ready store', 'feedtrix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in html()
	}

	/** Badge markup: link to the store's report, styles inline so the theme cannot break it. */
	public static function html( string $host, string $label ): string {
		$host = strtolower( preg_replace( '/^www\./i', '', $host ) );
		if ( '' === $host ) {
			return '';
		}
		$url = self::REPORT_URL . rawurlencode( $host ) . '?utm_source=badge&utm_medium=plugin&utm_campaign=ai-ready';

		return '<div class="feedtrix-badge" style="display:flex;justify-content:center;padding:12px 0;clear:both">'
			. '<a href="' . esc_url( $url ) . '" target="_blank" rel="nofollow noopener" title="' . esc_attr( $label . ' · FeedTrix' ) . '"'
			. ' style="display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:999px;background:#0F172A;color:#fff;font:600 13px/1.2 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;text-decoration:none;box-shadow:0 1px 2px rgba(0,0,0,.15)">'
			. '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#38BDF8" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.6 1.9 3.2-.1 1 3 2.6 1.9-1 3 1 3-2.6 1.9-1 3-3.2-.1L12 21l-2.6-1.9-3.2.1-1-3L2.6 14.3l1-3-1-3 2.6-1.9 1-3 3.2.1z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>'
			. '<span>' . esc_html( $label ) . '</span><span style="opacity:.6;font-weight:500">· FeedTrix</span></a></div>';
	}
}
