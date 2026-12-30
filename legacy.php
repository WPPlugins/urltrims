<?php
namespace URLTrims\ShortLinks;
defined( 'ABSPATH' ) || exit;

// Read-only compatibility for existing local aliases.
function domain_url( $code ) {
    return get_option( 'permalink_structure' ) ? home_url( '/go/' . $code ) : add_query_arg( 'ut_go', $code, home_url( '/' ) );
}

add_action( 'template_redirect', static function () {
    global $wp;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only redirect for legacy links, no state changes.
    $code = isset( $_GET['ut_go'] ) && is_string( $_GET['ut_go'] ) && '' === $wp->request ? sanitize_text_field( wp_unslash( $_GET['ut_go'] ) ) : '';
    if ( is_404() && preg_match( '#^go/([a-z0-9_-]{5,30})/?$#D', $wp->request, $matches ) ) {
        $code = $matches[1];
    }
    if ( ! preg_match( '/^[a-z0-9_-]{5,30}$/D', $code ) ) {
        return;
    }
    $id = absint( get_option( 'ut_go_' . $code ) );
    if ( ! $id || get_post_meta( $id, '_ut_domain', true ) !== $code ) {
        return;
    }
    nocache_headers();
    $url = destination( $id );
    if ( ! $url || $url === domain_url( $code ) ) {
        status_header( 404 );
        exit;
    }
    if ( wp_safe_redirect( $url, 302, 'URLTrims' ) ) {
        exit;
    }
}, 1 );
