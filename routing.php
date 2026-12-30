<?php
namespace URLTrims\ShortLinks;
defined( 'ABSPATH' ) || exit;

function grant_state_key() {
    return 'urltrims_pending_' . hash( 'sha256', get_current_user_id() . '|' . wp_get_session_token() );
}

function finish_connection( $result ) {
    wp_safe_redirect( add_query_arg( array( 'page' => 'urltrims-settings', 'connected' => $result ), admin_url( 'admin.php' ) ) );
    exit;
}

add_action( 'admin_post_urltrims_begin', static function () {
    check_admin_referer( 'urltrims_begin' );
    if ( ! current_user_can( 'manage_options' ) || ! is_ssl() || ! function_exists( 'sodium_crypto_secretbox' )
        || site_address() . '/wp-admin/admin-post.php' !== admin_url( 'admin-post.php' ) ) {
        finish_connection( 'unsupported' );
    }
    $state = bin2hex( random_bytes( 32 ) );
    $verifier = bin2hex( random_bytes( 32 ) );
    set_transient( grant_state_key(), array( $state, $verifier, wp_create_nonce( 'urltrims_finish_' . $state ) ), 600 );
    $params = array( 'site' => site_address(), 'state' => $state, 'challenge' => hash( 'sha256', $verifier ) );
    // Fixed HTTPS authorization endpoint. Only the public challenge leaves WordPress.
    wp_redirect( 'https://urltrims.com/admin/wp-v1/start?' . http_build_query( $params ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
    exit;
} );

add_action( 'admin_post_urltrims_finish', static function () {
    header( 'Referrer-Policy: no-referrer' );
    if ( ! current_user_can( 'manage_options' ) || ! is_ssl() ) { finish_connection( 'expired' ); }
    $pair = get_transient( grant_state_key() );
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Random single-use state bound to this administrator session.
    $state = isset( $_GET['state'] ) && is_string( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
    $code = isset( $_GET['code'] ) && is_string( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ( ! current_user_can( 'manage_options' ) || ! is_ssl() || ! is_array( $pair ) || ! isset( $pair[0], $pair[1], $pair[2] )
        || ! is_string( $pair[0] ) || ! is_string( $pair[1] ) || ! is_string( $pair[2] )
        || ! hash_equals( $pair[0], $state ) || ! wp_verify_nonce( $pair[2], 'urltrims_finish_' . $state )
        || ! preg_match( '/^[a-f0-9]{64}$/D', $code ) || ! delete_transient( grant_state_key() ) ) {
        finish_connection( 'expired' );
    }
    $prev = get_option( 'urltrims_account', array() );
    $r = wp_safe_remote_post( 'https://urltrims.com/admin/wp-v1/exchange', array(
        'user-agent' => 'URLTrims/' . VERSION, 'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 2048,
        'headers' => array( 'Content-Type' => 'application/json' ),
        'body' => wp_json_encode( array( 'site' => site_address(), 'code' => $code, 'verifier' => $pair[1], 'expected' => absint( $prev['id'] ?? 0 ) ) ),
    ) );
    $data = json_decode( wp_remote_retrieve_body( $r ), true );
    $key = $data['key'] ?? '';
    if ( 200 !== wp_remote_retrieve_response_code( $r ) || ! is_string( $key ) || ! preg_match( '/^utwe_[0-9a-f]{64}$/D', $key ) ) {
        finish_connection( 'expired' );
    }
    $res = service( 'verify', array(), $key );
    if ( ! is_array( $res ) || empty( $res['account'] ) || empty( $res['id'] ) ) {
        finish_connection( 'failed' );
    }
    if ( $prev && (int) $prev['id'] !== (int) $res['id'] ) {
        finish_connection( 'different' );
    }
    $nonce = random_bytes( 24 );
    $saved = update_option( 'urltrims_account', array(
        'cipher' => base64_encode( $nonce . sodium_crypto_secretbox( $key, $nonce, secret_key() ) ),
        'account' => sanitize_text_field( $res['account'] ), 'id' => absint( $res['id'] ), 'edit' => true,
    ), false );
    if ( ! $saved ) {
        finish_connection( 'failed' );
    }
    delete_option( 'urltrims_auto' );
    delete_option( 'ut_domain_auto' );
    finish_connection( 'yes' );
} );

function connection_button() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only message.
    $flag = isset( $_GET['connected'] ) ? sanitize_key( wp_unslash( $_GET['connected'] ) ) : '';
    if ( $flag ) {
        echo '<p role="status">' . ( 'yes' === $flag ? esc_html__( 'Connected. You can now edit account links in My Links.', 'urltrims' ) : esc_html__( 'Connection not completed. Use the same account and an HTTPS site with a standard admin path, or try the manual key option.', 'urltrims' ) ) . '</p>';
    }
    if ( ! empty( get_option( 'urltrims_account', array() )['edit'] ) ) {
        return;
    }
    ?>
    <form class="utr-connect" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'urltrims_begin' ); ?>
        <input type="hidden" name="action" value="urltrims_begin">
        <h3><?php esc_html_e( 'Connect your account', 'urltrims' ); ?></h3>
        <p><?php esc_html_e( 'Share this site address with URLTrims to approve link creation, analytics and editing. Approval replaces the site key and pauses automatic creation. Guest links remain separate.', 'urltrims' ); ?></p>
        <button type="submit" class="ut-main"><?php esc_html_e( 'Continue with URLTrims →', 'urltrims' ); ?></button>
    </form>
    <?php
}

function routing_url( $value ) {
    $url = public_destination( $value );
    if ( ! $url ) {
        wp_send_json_error( 'invalid' );
    }
    return $url;
}

add_action( 'wp_ajax_urltrims_route', static function () {
    check_ajax_referer( 'urltrims_studio' );
    $account = get_option( 'urltrims_account', array() );
    if ( ! current_user_can( 'manage_options' ) || empty( $account['edit'] ) ) {
        wp_send_json_error( 'denied', 403 );
    }
    $slug = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
    $id = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
    $save = isset( $_POST['op'] ) && 'save' === $_POST['op'];
    if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $slug ) || ( $id && ! allowed( $id ) ) ) {
        wp_send_json_error( 'invalid' );
    }
    $args = array( 'slug' => $slug );
    if ( $save ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- public_destination checks the original URL for private data before esc_url_raw and wp_http_validate_url.
        $args['url'] = routing_url( isset( $_POST['url'] ) ? wp_unslash( $_POST['url'] ) : '' );
        $args['version'] = isset( $_POST['version'] ) ? absint( $_POST['version'] ) : 0;
        foreach ( array( 'geo' => 50, 'ab' => 20 ) as $kind => $max ) {
            if ( ! isset( $_POST[ $kind ] ) ) {
                continue;
            }
            $rows = json_decode( wp_unslash( $_POST[ $kind ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is validated below.
            if ( ! is_array( $rows ) || count( $rows ) > $max ) {
                wp_send_json_error( 'invalid' );
            }
            $args[ $kind ] = array();
            foreach ( $rows as $row ) {
                if ( ! is_array( $row ) ) {
                    wp_send_json_error( 'invalid' );
                }
                $line = array( 'url' => routing_url( $row['url'] ?? '' ) );
                $field = 'geo' === $kind ? 'percent' : 'weight';
                $line[ $field ] = (int) ( $row[ $field ] ?? 0 );
                if ( $line[ $field ] < 1 || $line[ $field ] > 100 ) {
                    wp_send_json_error( 'invalid' );
                }
                if ( 'geo' === $kind ) {
                    $line['country'] = strtoupper( sanitize_text_field( $row['country'] ?? '' ) );
                    if ( ! preg_match( '/^[A-Z]{2}$/D', $line['country'] ) ) {
                        wp_send_json_error( 'invalid' );
                    }
                }
                $args[ $kind ][] = $line;
            }
        }
    }
    $data = service( $save ? 'save-link' : 'read-link', $args );
    if ( ! is_array( $data ) || ( $data['slug'] ?? '' ) !== $slug || empty( $data['version'] ) || empty( $data['url'] ) ) {
        wp_send_json_error( is_string( $data ) ? $data : 'failed' );
    }
    if ( $save ) {
        $dest = esc_url_raw( $data['url'] );
        $list = get_option( 'urltrims_manual', array() );
        foreach ( $list as $i => $entry ) {
            if ( $entry['slug'] === $slug && (int) $entry['connection'] === (int) $account['id'] ) {
                $list[ $i ]['url'] = $dest;
            }
        }
        update_option( 'urltrims_manual', $list, false );
        if ( $id ) {
            $entry = record( $id );
            if ( ( $entry['slug'] ?? '' ) === $slug && (int) $entry['connection'] === (int) $account['id'] ) {
                $entry['target'] = $dest;
                update_post_meta( $id, '_urltrims_link', $entry );
            }
        }
        update_option( 'urltrims_report_generation', wp_generate_uuid4(), false );
    }
    wp_send_json_success( $data );
} );

