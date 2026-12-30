<?php
/**
 * Plugin Name: URLTrims
 * Description: Shorten public posts, share QR codes and view site-specific click reports with an optional URLTrims connection.
 * Version: 1.1.5
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: URLTrims
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: urltrims
 */

namespace URLTrims\ShortLinks;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.5';
require_once __DIR__ . '/privacy.php';
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/routing.php';
require_once __DIR__ . '/legacy.php';

function destination( $id ) {
    $post = get_post( $id );
    if ( ! $id || ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true )
        || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) {
        return '';
    }
    $url = public_destination( get_permalink( $post ) );
    return $url && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? $url : '';
}

function record( $id ) {
    $row = get_post_meta( $id, '_urltrims_link', true );
    return is_array( $row ) && isset( $row['url'], $row['slug'] ) && is_string( $row['slug'] )
        && preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $row['slug'] ) ? $row : array();
}

function ut_missing( $slug ) {
    return $slug && get_transient( 'urltrims_gone_' . md5( $slug ) );
}

function create_link( $id, $alias = '', $manual_url = '', $options = array() ) {
    $url = $id ? destination( $id ) : public_destination( $manual_url );
    if ( ! $url || ( '' !== $alias && ! preg_match( '/^[A-Za-z0-9_-]{5,30}$/D', $alias ) ) ) {
        return 'invalid';
    }
    $connection = (int) ( get_option( 'urltrims_account', array() )['id'] ?? 0 );
    $lock = 'urltrims_lock_' . ( $id ? $id : 'manual' );
    $expiry = (int) get_option( $lock, 0 );
    if ( $expiry && $expiry < time() ) {
        delete_option( $lock );
    }
    if ( ! add_option( $lock, time() + 60, '', false ) ) {
        return 'busy';
    }
    try {
        $old = $id ? record( $id ) : array();
        if ( ! $id ) {
            $history = get_option( 'urltrims_manual', array() );
            foreach ( $history as $entry ) {
                if ( ! $options && $connection === (int) ( $entry['connection'] ?? 0 ) && ! ut_missing( $entry['slug'] ) && $url === $entry['url'] && ( '' === $alias || $alias === $entry['slug'] ) ) {
                    return $entry;
                }
            }
        }
        if ( ! $options && $old && $old['url'] === $url && ! ut_missing( $old['slug'] ) ) {
            return 'exists';
        }
        if ( $options && $old && ! ut_missing( $old['slug'] ) && $old['url'] === $url ) { return 'existing'; }
        $data = service( $options ? 'create-options' : 'create', $options + array( 'url' => $url, 'alias' => $alias ) );
        if ( is_string( $data ) ) {
            return $data;
        }
        if ( ! isset( $data['slug'], $data['short_url'] ) || ! is_string( $data['slug'] )
            || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $data['slug'] )
            || 'https://urltrims.com/' . $data['slug'] !== $data['short_url'] ) {
            return 'failed';
        }
        if ( $connection ) {
            update_option( 'urltrims_report_generation', wp_generate_uuid4(), false );
        }
        $entry = array( 'connection' => $connection, 'slug' => $data['slug'], 'url' => $url );
        if ( ! $id ) {
            array_unshift( $history, $entry );
            return update_option( 'urltrims_manual', array_slice( $history, 0, 50 ), false ) ? $entry : 'failed';
        }
        if ( $old && ut_missing( $old['slug'] ) ) {
            add_post_meta( $id, '_urltrims_previous_link', $old );
        }
        return update_post_meta( $id, '_urltrims_link', $entry ) ? $entry : 'failed';
    } finally {
        delete_option( $lock );
    }
}

add_action( 'transition_post_status', static function ( $new, $old, $post ) {
    if ( 'publish' === $new && 'publish' !== $old && get_option( 'urltrims_auto' ) && ! record( $post->ID ) && in_array( $post->post_type, array( 'post', 'page' ), true ) && '' === $post->post_password && ! wp_next_scheduled( 'urltrims_create_public', array( $post->ID ) ) ) {
        wp_schedule_single_event( time() + 10, 'urltrims_create_public', array( $post->ID ) );
    }
}, 10, 3 );

add_action( 'urltrims_create_public', static function ( $id ) {
    if ( get_option( 'urltrims_auto' ) && ! record( $id ) ) {
        create_link( $id );
    }
} );

register_deactivation_hook( __FILE__, static function () {
    wp_unschedule_hook( 'urltrims_create_public' );
    wp_unschedule_hook( 'ut_domain_publish' );
    delete_option( 'ut_domain_auto' );
    delete_option( 'urltrims_auto' );
} );

if ( is_admin() ) {
    require_once __DIR__ . '/admin.php';
}
