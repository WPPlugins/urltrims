<?php
namespace URLTrims\ShortLinks;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function uninstall_site_data() {
    global $wpdb;
    foreach ( array( 'urltrims_create_public', 'ut_domain_publish' ) as $hook ) {
        wp_unschedule_hook( $hook );
    }
    foreach ( array( 'urltrims_account', 'urltrims_manual', 'urltrims_auto', 'ut_domain_auto', 'ut_report_generation', 'urltrims_report_generation' ) as $name ) {
        delete_option( $name );
    }
    foreach ( array( '_urltrims_link', '_urltrims_previous_link', '_ut_domain' ) as $key ) {
        delete_post_meta_by_key( $key );
    }

    // Only plugin-specific names with the expected suffixes. Use keyset pagination.
    $pattern = '^(urltrims_lock_(manual|[0-9]+)|ut_(go|hits)_[a-z0-9_-]{5,30}|_transient_(timeout_)?(ut|urltrims)_((gone|report|domain)_[a-f0-9]{32}|pending_[a-f0-9]{64}))$';
    $last = 0;
    do {
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT option_id, option_name FROM {$wpdb->options} WHERE option_id > %d AND option_name REGEXP %s ORDER BY option_id LIMIT 200",
            $last, $pattern
        ) );
        foreach ( $rows as $row ) {
            $last = (int) $row->option_id;
            if ( preg_match( '/' . $pattern . '/D', $row->option_name ) ) {
                delete_option( $row->option_name );
            }
        }
    } while ( $rows && 200 === count( $rows ) );
}

function uninstall_network_data() {
    if ( ! is_multisite() ) {
    uninstall_site_data();
    return;
}
$offset = 0;
do {
    $ids = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC' ) );
    foreach ( $ids as $id ) {
        switch_to_blog( $id );
        try {
            uninstall_site_data();
        } finally {
            restore_current_blog();
        }
    }
    $offset += count( $ids );
} while ( 100 === count( $ids ) );

}
uninstall_network_data();
