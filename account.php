<?php
namespace URLTrims\ShortLinks;
defined( 'ABSPATH' ) || exit;

function site_address() {
    return untrailingslashit( home_url() );
}

function secret_key() {
    return hash( 'sha256', wp_salt( 'auth' ) . '|urltrims|' . site_address(), true );
}

function site_token() {
    $config = get_option( 'urltrims_account', array() );
    if ( ! $config ) {
        return '';
    }
    $raw = base64_decode( $config['cipher'] ?? '', true );
    if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || 109 !== strlen( (string) $raw ) ) {
        return false;
    }
    return sodium_crypto_secretbox_open( substr( $raw, 24 ), substr( $raw, 0, 24 ), secret_key() );
}

function service( $op, $args = array(), $key = null ) {
    $key = null === $key ? site_token() : $key;
    if ( false === $key || ( ! $key && 'create' !== $op ) ) {
        return 'auth';
    }
    $headers = array( 'Content-Type' => 'application/json' );
    $path = 'api/shorten';
    if ( $key ) {
        $headers['Authorization'] = 'Bearer ' . $key;
        $args['site'] = site_address();
        $path = 'admin/wp-v1/' . $op;
    }
    $r = wp_safe_remote_post( 'https://urltrims.com/' . $path, array(
        'redirection' => 0, 'timeout' => 12, 'limit_response_size' => 262144,
        'user-agent' => 'URLTrims/' . VERSION, 'headers' => $headers, 'body' => wp_json_encode( $args ),
    ) );
    if ( is_wp_error( $r ) ) {
        return 'network';
    }
    $status = (int) wp_remote_retrieve_response_code( $r );
    $errors = array( 400 => 'invalid', 401 => 'auth', 403 => 'denied', 409 => 'taken', 429 => 'limit', 404 => 'missing' );
    if ( isset( $errors[ $status ] ) ) {
        return $errors[ $status ];
    }
    $data = json_decode( wp_remote_retrieve_body( $r ), true );
    return ( in_array( $op, array( 'create', 'create-options' ), true ) ? 201 : 200 ) === $status && is_array( $data ) ? $data : 'failed';
}

add_action( 'wp_ajax_urltrims_account', static function () {
    check_ajax_referer( 'urltrims_studio' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'denied', 403 );
    }
    $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
    $config = get_option( 'urltrims_account', array() );
    if ( 'connect' === $op ) {
        $key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
        if ( ! is_ssl() || 0 !== strpos( site_address(), 'https://' ) || ! function_exists( 'sodium_crypto_secretbox' ) ) {
            wp_send_json_error( 'requirements' );
        }
        if ( ! preg_match( '/^utwp_[a-f0-9]{64}$/D', $key ) ) {
            wp_send_json_error( 'auth' );
        }
        $res = service( 'verify', array(), $key );
        if ( ! is_array( $res ) || empty( $res['account'] ) || empty( $res['id'] ) ) {
            wp_send_json_error( is_string( $res ) ? $res : 'auth' );
        }
        if ( $config && (int) $config['id'] !== (int) $res['id'] ) {
            wp_send_json_error( 'disconnect' );
        }
        $nonce = random_bytes( 24 );
        $saved = update_option( 'urltrims_account', array(
            'cipher' => base64_encode( $nonce . sodium_crypto_secretbox( $key, $nonce, secret_key() ) ),
            'account' => sanitize_text_field( $res['account'] ), 'id' => absint( $res['id'] ),
        ), false );
        if ( ! $saved ) {
            wp_send_json_error( 'failed' );
        }
        delete_option( 'urltrims_auto' );
        wp_send_json_success();
    }
    if ( 'disconnect' === $op ) {
        $res = service( 'disconnect' );
        if ( empty( $res['revoked'] ) && 'auth' !== $res ) {
            wp_send_json_error( is_string( $res ) ? $res : 'failed' );
        }
        delete_option( 'ut_domain_auto' );
        delete_option( 'urltrims_account' );
        delete_option( 'urltrims_auto' );
        wp_send_json_success( 'auth' === $res ? 'check' : 'done' );
    }
    if ( ! $config || ! in_array( $op, array( 'report', 'detail' ), true ) ) {
        wp_send_json_error( 'auth' );
    }
    $list = isset( $_POST['slugs'] ) ? sanitize_text_field( wp_unslash( $_POST['slugs'] ) ) : '';
    $slugs = array_slice( array_values( preg_grep( '/^[a-zA-Z0-9_-]{1,64}$/D', explode( ',', $list ) ) ), 0, 200 );
    sort( $slugs );
    $args = 'detail' === $op ? array( 'slug' => $slugs[0] ?? '' ) : array( 'slugs' => $slugs );
    $cache = 'urltrims_report_' . md5( $config['cipher'] . $op . wp_json_encode( $args ) . get_option( 'urltrims_report_generation', 0 ) );
    $data = 'report' === $op ? false : get_transient( $cache );
    if ( false === $data ) {
        $data = service( $op, $args );
        if ( ! is_array( $data ) || ! isset( $data['human_clicks'] ) ) {
            wp_send_json_error( is_string( $data ) ? $data : 'failed' );
        }
        $data['updated'] = time();
        if ( 'detail' === $op ) { set_transient( $cache, $data, 30 ); }
    }
    wp_send_json_success( $data );
} );

function account_box() {
    $config = get_option( 'urltrims_account', array() );
    ?>
    <div class="uta" id="uta-home">
        <div class="uta-strip">
            <strong><?php echo $config ? esc_html( $config['account'] ) : esc_html__( 'Guest mode', 'urltrims' ); ?></strong>
            <span><?php echo $config ? esc_html__( 'Site analytics · IST', 'urltrims' ) : esc_html__( 'Create links and QR codes without signing in.', 'urltrims' ); ?></span>
            <button type="button" class="button" id="uta-open" aria-controls="uta-setup" aria-expanded="false"><?php echo $config ? esc_html__( 'Manage connection', 'urltrims' ) : esc_html__( 'Use a manual site key', 'urltrims' ); ?></button>
        </div>
        <div id="uta-setup" hidden>
            <p><?php esc_html_e( 'Track clicks on new links in your URLTrims account. Existing guest links stay separate. Connecting turns off automatic creation until you enable it again.', 'urltrims' ); ?></p>
            <div class="uta-steps">
                <div>
                    <strong><?php esc_html_e( '1. Get a site key', 'urltrims' ); ?></strong>
                    <p><?php esc_html_e( 'Open URLTrims, sign in and generate a key for this exact address.', 'urltrims' ); ?></p>
                    <code><?php echo esc_html( site_address() ); ?></code>
                    <p><?php esc_html_e( 'Opening setup shares this address with URLTrims. A new key replaces the previous one for this site.', 'urltrims' ); ?></p>
                    <a class="button" href="<?php echo esc_url( add_query_arg( 'site', rawurlencode( site_address() ), 'https://urltrims.com/admin/wordpress' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get site key ↗', 'urltrims' ); ?></a>
                </div>
                <div>
                    <strong><label for="uta-key"><?php esc_html_e( '2. Return here and paste your site key', 'urltrims' ); ?></label></strong>
                    <p id="uta-help"><?php esc_html_e( 'Copy the key before leaving URLTrims. It appears only once and expires after 180 days. Keep it private.', 'urltrims' ); ?></p>
                    <input type="password" autocomplete="off" id="uta-key" placeholder="utwp_…" aria-describedby="uta-help" spellcheck="false" autocapitalize="none">
                    <button type="button" class="button button-primary" id="uta-connect"><?php esc_html_e( 'Verify and connect', 'urltrims' ); ?></button>
                    <p role="status"></p>
                </div>
            </div>
            <p><a href="https://urltrims.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms and privacy', 'urltrims' ); ?></a></p>
            <?php if ( $config ) : ?><button type="button" class="button" id="uta-disconnect"><?php esc_html_e( 'Disconnect and revoke', 'urltrims' ); ?></button><?php endif; ?>
            
        </div>
        
    </div>
    <?php
}

function stats_button( $row ) {
    $config = get_option( 'urltrims_account', array() );
    if ( $config && ! empty( $row['connection'] ) && (int) $row['connection'] === (int) $config['id'] ) {
        echo '<button type="button" class="button button-small uta-detail" data-code="' . esc_attr( $row['slug'] ) . '">' . esc_html__( 'Analytics', 'urltrims' ) . '</button>';
    }
}

add_action( 'admin_enqueue_scripts', static function () {
    if ( ! wp_script_is( 'urltrims', 'enqueued' ) && ! wp_script_is( 'urltrims-inline', 'enqueued' ) ) {
        return;
    }
    wp_enqueue_style( 'urltrims-insights', plugins_url( 'insights.css', __FILE__ ), array(), VERSION );
    wp_enqueue_script( 'urltrims-insights', plugins_url( 'insights.js', __FILE__ ), array( 'wp-i18n' ), VERSION, true );
    wp_set_script_translations( 'urltrims-insights', 'urltrims' );
}, 30 );

