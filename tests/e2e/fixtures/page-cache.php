<?php
/**
 * Test-only page cache that ignores cookies (SPEC F13 criterion 2, L1). tests/ never ships (.distignore).
 *
 * tests/e2e/page-cache.spec.ts copies this file into the tests site's wp-content/mu-plugins and removes
 * it, and its folder, afterwards. It behaves like the worst cache in front of a store: a CDN or page cache
 * that keys pages by URL alone. On a front-end GET it serves the stored copy of that URL to anyone,
 * logged in or not. Otherwise it stores the page (status 200) unless `DONOTCACHEPAGE` is defined.
 *
 * It ignores the response's `Cache-Control` on purpose: WordPress core already sends `no-store, private`
 * for every logged-in user, so a cache that honoured it would refuse a dealer's page even without our
 * plugin, and the spec could not tell whether `Prices\Cache` works. The spec checks the header itself.
 *
 * Each response gets `X-Test-Cache: hit` or `miss`, sent before the page is built. Stored copies are
 * wp-content/uploads/perfwhole-page-cache/<md5 of the request URI>.html.
 *
 * @package Performant\WholesalePrices
 */

if ( defined( 'WP_CLI' ) || defined( 'DOING_CRON' ) || defined( 'DOING_AJAX' ) || ! perfwhole_page_cache_applies() ) {
	return;
}

/**
 * Whether this request is a front-end page a URL-keyed cache would hold.
 */
function perfwhole_page_cache_applies(): bool {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	$uri    = perfwhole_page_cache_uri();
	if ( 'GET' !== $method || '' === $uri ) {
		return false;
	}
	return ! preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-cron\.php|xmlrpc\.php)|[?&]rest_route=#', $uri );
}

/**
 * The request URI, the cache's only key.
 */
function perfwhole_page_cache_uri(): string {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- used only as a hash input.
	return isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
}

/**
 * The file that holds this URI's copy.
 */
function perfwhole_page_cache_file(): string {
	return WP_CONTENT_DIR . '/uploads/perfwhole-page-cache/' . md5( perfwhole_page_cache_uri() ) . '.html';
}

/**
 * Whether the page just built forbids a shared copy.
 */
function perfwhole_page_cache_forbidden(): bool {
	if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
		return true;
	}
	return 200 !== http_response_code();
}

/**
 * Output buffer callback: store the finished page when it may be shared, and send it on unchanged.
 *
 * @param string $html The page.
 */
function perfwhole_page_cache_store( string $html ): string {
	if ( '' !== $html && ! perfwhole_page_cache_forbidden() ) {
		$file = perfwhole_page_cache_file();
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test fixture, no filesystem API this early.
	}
	return $html;
}

$perfwhole_page_cache_file = perfwhole_page_cache_file();
if ( is_readable( $perfwhole_page_cache_file ) ) {
	header( 'X-Test-Cache: hit' );
	header( 'Content-Type: text/html; charset=UTF-8' );
	readfile( $perfwhole_page_cache_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test fixture.
	exit;
}

header( 'X-Test-Cache: miss' );
ob_start( 'perfwhole_page_cache_store' );
