<?php
namespace URLTrims\ShortLinks;
defined( 'ABSPATH' ) || exit;

// Check the original and sanitized forms. Decode only the inspection copy.
function has_private_parameters( $url ) {
    $keys = array(
        'token', 'accesstoken', 'refreshtoken', 'idtoken', 'authtoken', 'bearer',
        'password', 'pass', 'passwd', 'pwd', 'auth', 'authorization', 'code',
        'key', 'apikey', 'secret', 'clientsecret', 'signature', 'sig', 'nonce',
        'wpnonce', 'ajaxnonce', 'session', 'sessionid', 'phpsessid', 'jwt',
        'xamzsignature', 'xamzcredential', 'xamzsecuritytoken', 'xgoogsignature',
        'xgoogcredential', 'resetkey', 'security', 'privatekey', 'accesstokenkey',
    );
    for ( $depth = 0; $depth < 5; ++$depth ) {
        if ( preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
            return true;
        }
        preg_match_all( '~[?&#;]([^?&#;=]*)=~', $url, $matches );
        foreach ( $matches[1] as $name ) {
            foreach ( preg_split( '/[\[\]]/', $name ) as $part ) {
                $key = strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', $part ) );
                if ( in_array( $key, $keys, true ) ) {
                    return true;
                }
            }
        }
        $decoded = rawurldecode( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( $decoded === $url ) {
            return false;
        }
        $url = $decoded;
    }
    return true;
}

function public_destination( $value ) {
    if ( ! is_string( $value ) || strlen( $value ) > 2048 || has_private_parameters( $value ) ) {
        return '';
    }
    $value = trim( $value );
    if ( ! preg_match( '~^https?://~i', $value ) || false !== strpos( $value, '\\' ) ) {
        return '';
    }
    $parts = wp_parse_url( $value );
    if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
        return '';
    }
    $url = esc_url_raw( $value, array( 'http', 'https' ) );
    if ( ! $url || strlen( $url ) > 2048 || has_private_parameters( $url ) || ! wp_http_validate_url( $url ) ) {
        return '';
    }
    return $url;
}
