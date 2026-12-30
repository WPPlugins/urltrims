<?php
namespace URLTrims\ShortLinks;
defined( 'ABSPATH' ) || exit;

function studio_options( $json ) {
    if ( '' === $json ) { return array(); }
    $cfg = get_option( 'urltrims_account', array() );
    if ( empty( $cfg['edit'] ) || ! is_ssl() ) { wp_send_json_error( 'auth' ); }
    if ( ! is_string( $json ) ) { wp_send_json_error( 'invalid' ); }
    $raw = json_decode( $json, true );
    if ( ! is_array( $raw ) ) { wp_send_json_error( 'invalid' ); }
    $args = array();
    if ( isset( $raw['password'] ) ) {
        $pass = $raw['password'];
        if ( ! is_string( $pass ) || strlen( $pass ) < 8 || strlen( $pass ) > 72 || trim( $pass ) === '' ) { wp_send_json_error( 'password' ); }
        $args['password'] = $pass;
    }
    if ( isset( $raw['expires'] ) ) {
        $time = is_string( $raw['expires'] ) ? strtotime( $raw['expires'] ) : false;
        if ( ! $time || $time <= time() ) { wp_send_json_error( 'expiry' ); }
        $args['expires'] = gmdate( 'c', $time );
    }
    $rules = array();
    foreach ( array( 'android','ios','desktop' ) as $key ) {
        if ( ! empty( $raw[$key] ) ) { $rules[$key] = routing_url( $raw[$key] ); }
    }
    foreach ( array( 'ab'=>20, 'geo'=>50 ) as $key=>$max ) {
        if ( empty( $raw[$key] ) ) { continue; }
        if ( ! is_array( $raw[$key] ) || count( $raw[$key] ) > $max ) { wp_send_json_error( 'invalid' ); }
        $field = 'ab' === $key ? 'weight' : 'percent';
        foreach ( $raw[$key] as $row ) {
            $n = (int) ( $row[$field] ?? 0 );
            if ( $n < 1 || $n > 100 ) { wp_send_json_error( 'invalid' ); }
            $line = array( 'url'=>routing_url( $row['url'] ?? '' ), $field=>$n );
            if ( 'geo' === $key ) {
                $line['country'] = strtoupper( sanitize_text_field( $row['country'] ?? '' ) );
                if ( ! preg_match( '/^[A-Z]{2}$/D', $line['country'] ) ) { wp_send_json_error( 'invalid' ); }
            }
            $rules[$key][] = $line;
        }
    }
    if ( $rules ) { $args['routing'] = $rules; }
    return $args;
}

function studio_remove( $local, $codes, $item_id ) {
    $cfg = get_option( 'urltrims_account', array() );
    $slugs = array_unique( explode( ',', $codes ) );
    if ( ! $slugs || count( $slugs ) > 100 || preg_grep( '/^[a-zA-Z0-9_-]{1,64}$/D', $slugs, PREG_GREP_INVERT ) ) { wp_send_json_error( 'invalid' ); }
    if ( $local ) {
        $history = get_option( 'urltrims_manual', array() );
        $id = $item_id;
        if ( $id ) {
            $old = record( $id );
            if ( ! allowed( $id ) || ! empty( $old['connection'] ) || ( $old['slug'] ?? '' ) !== $slugs[0] ) { wp_send_json_error( 'denied' ); }
            add_post_meta( $id, '_urltrims_previous_link', $old );
            delete_post_meta( $id, '_urltrims_link', $old );
        } else {
            foreach ( $history as $i=>$entry ) {
                if ( empty( $entry['connection'] ) && $entry['slug'] === $slugs[0] ) { unset( $history[$i] ); }
            }
            update_option( 'urltrims_manual', array_values( $history ), false );
        }
    } else {
        if ( empty( $cfg['edit'] ) ) { wp_send_json_error( 'auth' ); }
        $res = service( 'trash', array( 'slugs'=>array_values( $slugs ) ) );
        if ( ! is_array( $res ) || ( $res['removed'] ?? 0 ) !== count( $slugs ) ) { wp_send_json_error( 'trash' ); }
        foreach ( $slugs as $slug ) { set_transient( 'urltrims_gone_' . md5( $slug ), 1, 15 * MINUTE_IN_SECONDS ); }
        update_option( 'urltrims_report_generation', wp_generate_uuid4(), false );
    }
    wp_send_json_success( true );
}
