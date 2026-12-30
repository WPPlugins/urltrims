<?php
namespace URLTrims\ShortLinks;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function () {
    add_menu_page( 'URLTrims', 'URLTrims', 'manage_options', 'urltrims', __NAMESPACE__ . '\\screen', 'dashicons-admin-links', 58 );
    foreach ( array( 'urltrims' => __( 'My Links', 'urltrims' ), 'urltrims-analytics' => __( 'Analytics', 'urltrims' ), 'urltrims-settings' => __( 'Settings', 'urltrims' ) ) as $slug => $title ) {
        add_submenu_page( 'urltrims', $title, $title, 'manage_options', $slug, 'urltrims' === $slug ? '' : __NAMESPACE__ . '\\screen' );
    }
} );

function tool( $id = 0 ) {
    return add_query_arg( array( 'page' => 'urltrims', 'item' => absint( $id ) ), admin_url( 'admin.php' ) );
}

function allowed( $id ) {
    return current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $id );
}

require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/dashboard.php';

add_action( 'add_meta_boxes', static function () {
    if ( current_user_can( 'manage_options' ) ) {
        add_meta_box( 'urltrims-panel', 'URLTrims', __NAMESPACE__ . '\\panel', array( 'post', 'page' ), 'side' );
    }
} );

function row_action( $actions, $post ) {
    if ( 'publish' === $post->post_status && '' === $post->post_password && allowed( $post->ID ) ) {
        $actions['urltrims'] = '<a href="' . esc_url( tool( $post->ID ) ) . '">URLTrims</a>';
    }
    return $actions;
}

add_filter( 'page_row_actions', __NAMESPACE__ . '\\row_action', 10, 2 );

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    if ( ! in_array( $hook, array( 'toplevel_page_urltrims', 'urltrims_page_urltrims-analytics', 'urltrims_page_urltrims-settings' ), true ) ) {
        return;
    }
    wp_enqueue_style( 'urltrims', plugins_url( 'studio.css', __FILE__ ), array(), VERSION );
    wp_enqueue_script( 'urltrims', plugins_url( 'studio.js', __FILE__ ), array( 'wp-i18n' ), VERSION, true );
    wp_set_script_translations( 'urltrims', 'urltrims' );
    wp_enqueue_script( 'urltrims-routing', plugins_url( 'routing.js', __FILE__ ), array( 'urltrims', 'wp-i18n' ), VERSION, true );
    wp_set_script_translations( 'urltrims-routing', 'urltrims' );
} );

add_action( 'wp_ajax_urltrims_studio', static function () {
    check_ajax_referer( 'urltrims_studio' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'access', 403 );
    }
    $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
    if ( 'trash' === $op || 'forget' === $op ) { studio_remove( 'forget' === $op, sanitize_text_field( wp_unslash( $_POST['slugs'] ?? '' ) ), absint( $_POST['item'] ?? 0 ) ); }
    if ( 'auto' === $op ) {
        update_option( 'urltrims_auto', empty( $_POST['enabled'] ) ? 0 : 1, false );
        wp_send_json_success( (bool) get_option( 'urltrims_auto' ) );
    }
    if ( 'qr' === $op || 'check' === $op ) {
        $slug = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
        if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $slug ) ) {
            wp_send_json_error( 'invalid' );
        }
        $r = wp_safe_remote_get( 'https://urltrims.com/api/qr/' . $slug, array(
            'redirection' => 0, 'timeout' => 12, 'limit_response_size' => 512000, 'user-agent' => 'URLTrims/' . VERSION,
        ) );
        $cache = 'urltrims_gone_' . md5( $slug );
        if ( 404 === wp_remote_retrieve_response_code( $r ) && 0 === strpos( (string) wp_remote_retrieve_header( $r, 'content-type' ), 'application/json' ) ) {
            set_transient( $cache, 1, 15 * MINUTE_IN_SECONDS );
            wp_send_json_error( 'gone' );
        }
        $png = wp_remote_retrieve_body( $r );
        if ( 200 !== wp_remote_retrieve_response_code( $r ) || 0 !== strpos( $png, "\x89PNG\r\n\x1a\n" ) ) {
            wp_send_json_error( 'qr' );
        }
        delete_transient( $cache );
        wp_send_json_success( 'check' === $op ? true : base64_encode( $png ) );
    }
    $id = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- public_destination checks the original URL for private data before esc_url_raw and wp_http_validate_url.
    $url = public_destination( wp_unslash( $_POST['url'] ?? '' ) );
    $alias = isset( $_POST['alias'] ) ? sanitize_text_field( wp_unslash( $_POST['alias'] ) ) : '';
    if ( 'create' !== $op || empty( $_POST['consent'] ) || ! $url
        || ( $id && ( ! allowed( $id ) || destination( $id ) !== $url ) ) ) {
        wp_send_json_error( 'invalid' );
    }
    $json = wp_unslash( $_POST['options'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- studio_options validates each decoded field before use.
    $result = create_link( $id, $alias, $url, studio_options( $json ) );
    if ( 'exists' === $result ) {
        $result = record( $id );
    }
    if ( ! is_array( $result ) ) {
        wp_send_json_error( $result );
    }
    wp_send_json_success( $result );
} );

function link_row( $id, $title, $url, $row ) {
    $stale = $row && $url !== $row['url'];
    $shown = $row['target'] ?? $url;
    ?>
    <article data-owner="<?php echo empty( $row['connection'] ) ? 'guest' : ( (int) $row['connection'] === (int) ( get_option( 'urltrims_account', array() )['id'] ?? 0 ) ? 'site' : 'other' ); ?>" data-id="<?php echo absint( $id ); ?>" data-url="<?php echo esc_attr( $url ); ?>" data-slug="<?php echo esc_attr( $row['slug'] ?? '' ); ?>">
        <div class="ut-info"><strong><?php echo esc_html( $title ); ?></strong><small title="<?php echo esc_attr( $shown ); ?>"><?php echo esc_html( $shown ); ?></small></div>
        <?php if ( $stale ) : ?>
            <small class="ut-alert"><?php esc_html_e( 'Address changed. Existing links still use the old URL.', 'urltrims' ); ?></small>
        <?php endif; ?>
        <?php if ( $row && ut_missing( $row['slug'] ) ) : ?>
            <small class="ut-alert"><?php echo esc_html( 'urltrims.com/' . $row['slug'] ); ?> · <?php esc_html_e( 'Unavailable', 'urltrims' ); ?></small>
            <button type="button" data-use><?php esc_html_e( 'Create replacement', 'urltrims' ); ?></button>
        <?php elseif ( $row && ! $stale ) : ?>
            <button type="button" data-copy><?php echo esc_html( 'urltrims.com/' . $row['slug'] ); ?> <span class="dashicons dashicons-admin-page"></span></button>
            <button type="button" data-qr><?php esc_html_e( 'QR code', 'urltrims' ); ?></button>
            <?php stats_button( $row ); ?>
            <?php if ( ! empty( $row['connection'] ) && (int) $row['connection'] === (int) ( get_option( 'urltrims_account', array() )['id'] ?? 0 ) ) : ?>
                <?php if ( ! empty( get_option( 'urltrims_account', array() )['edit'] ) ) : ?>
                    <button type="button" class="utr-edit"><?php esc_html_e( 'Edit link', 'urltrims' ); ?></button>
                <?php else : ?>
                <a class="ut-manage" href="https://urltrims.com/admin/#links" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage ↗', 'urltrims' ); ?></a>
                <?php endif; ?>
            <?php else : ?>
                <small><?php echo empty( $row['connection'] ) ? esc_html__( 'Guest', 'urltrims' ) : esc_html__( 'Other connection', 'urltrims' ); ?></small>
            <?php endif; ?>
        <?php else : ?>
            <button type="button" data-use><?php echo $stale ? esc_html__( 'Replace link', 'urltrims' ) : esc_html__( 'Shorten', 'urltrims' ); ?></button>
        <?php endif; ?>
    </article>
    <?php
}

function screen() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters and pagination.
    $id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
    $page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
    $search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
    $manual = empty( $_GET['posts'] );
    $view = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'urltrims';
    $account = get_option( 'urltrims_account', array() );
    $settings = admin_url( 'admin.php?page=urltrims-settings' );
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $selected = $id && allowed( $id ) ? destination( $id ) : '';
    $auto = get_option( 'urltrims_auto' );
    ?>
    <div class="wrap" id="ut-studio" data-edit="<?php echo empty( $account[ 'edit' ] ) ? '' : '1'; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'urltrims_studio' ) ); ?>">

        <header><h1><span class="dashicons dashicons-admin-links"></span> URLTrims</h1>
        <?php if ( 'urltrims' === $view ) : ?>
            <button id="ut-new" class="ut-main" type="button" aria-haspopup="dialog"><?php esc_html_e( '+ New link', 'urltrims' ); ?></button>
        <?php else : ?>
            <a href="<?php echo esc_url( tool() ); ?>"><?php esc_html_e( 'Back to My Links', 'urltrims' ); ?></a>
        <?php endif; ?></header>
        <?php if ( 'urltrims-settings' === $view ) : ?>
            <h2><?php esc_html_e( 'Settings', 'urltrims' ); ?></h2>
            <?php connection_button(); account_box(); ?>
            <section id="ut-prefs">
                <h3><?php esc_html_e( 'Automation', 'urltrims' ); ?></h3>
            <label><input type="checkbox" id="ut-auto" <?php checked( $auto, 1 ); ?>> <?php esc_html_e( 'Send public post and page URLs to URLTrims automatically on publication, including other authors’ posts. Password-protected content is skipped.', 'urltrims' ); ?></label>
            </section>
            <div id="ut-status" role="status"></div>
        <?php elseif ( 'urltrims-analytics' === $view ) : ?>
            <h2><?php esc_html_e( 'Site analytics', 'urltrims' ); ?></h2>
            <?php if ( $account ) : ?>
                <section class="uta" id="uta-summary" aria-live="polite"></section>
            <?php else : ?>
                <section class="ut-empty"><h3><?php esc_html_e( 'Track clicks on new links', 'urltrims' ); ?></h3>
                <p><?php esc_html_e( 'Connect your account to see daily clicks, countries and devices. Guest links stay separate.', 'urltrims' ); ?></p>
                <a class="button" href="<?php echo esc_url( $settings . '#connect' ); ?>"><?php esc_html_e( 'Connect URLTrims', 'urltrims' ); ?></a></section>
            <?php endif; ?>
        <?php else : ?>
        <div class="ut-heading"><h2><?php esc_html_e( 'My Links', 'urltrims' ); ?></h2>
        <a href="<?php echo esc_url( $account ? $settings : $settings . '#connect' ); ?>"><?php echo $account ? esc_html( $account['account'] ) : esc_html__( 'Guest mode · Connect URLTrims', 'urltrims' ); ?></a></div>
        <?php if ( $account ) : ?><section id="uta-summary" class="uta ut-overview" aria-live="polite"></section><?php endif; ?>
        <div role="status" id="ut-notice"></div>
        <dialog id="ut-drawer" aria-labelledby="ut-heading">
            <button id="ut-dismiss" type="button"><?php esc_html_e( 'Close', 'urltrims' ); ?></button>
            <h2 id="ut-heading"><?php esc_html_e( 'New link', 'urltrims' ); ?></h2>
            <form id="ut-form" data-item="<?php echo $selected ? absint( $id ) : 0; ?>">
                <label><?php esc_html_e( 'Destination URL', 'urltrims' ); ?><input type="url" required id="ut-url" maxlength="2048" placeholder="https://example.com/article" value="<?php echo esc_attr( $selected ); ?>" <?php wp_readonly( (bool) $selected ); ?>></label>
                <details id="ut-custom"><summary><?php esc_html_e( 'Custom short link (optional)', 'urltrims' ); ?></summary>
                <label><?php esc_html_e( '5–30 letters, numbers, hyphens or underscores', 'urltrims' ); ?><input id="ut-alias" pattern="[A-Za-z0-9_\-]{5,30}" maxlength="30" placeholder="<?php esc_attr_e( '5-30 characters', 'urltrims' ); ?>"></label>
                </details>
                <div class="ut-preview"><?php esc_html_e( 'Short link preview', 'urltrims' ); ?><strong id="ut-preview" dir="ltr"></strong></div>
                <p><?php echo $account ? esc_html__( 'Saved to your connected account.', 'urltrims' ) : esc_html__( 'Guest links cannot be edited later.', 'urltrims' ); ?></p>
                <label class="ut-consent"><input type="checkbox" required id="ut-consent"> <?php esc_html_e( 'Send the URL, alias and selected options to URLTrims.', 'urltrims' ); ?> <a href="https://urltrims.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms and privacy', 'urltrims' ); ?></a></label>
                <button class="ut-main" type="submit"><?php esc_html_e( 'Create link', 'urltrims' ); ?></button>
            </form>
            <div id="ut-status" role="status"></div>
        <article id="ut-out" hidden><input readonly aria-label="<?php esc_attr_e( 'Short link', 'urltrims' ); ?>"><button data-copy><?php esc_html_e( 'Copy link', 'urltrims' ); ?></button><button data-qr><?php esc_html_e( 'QR code', 'urltrims' ); ?></button><button id="ut-again"><?php esc_html_e( 'Create another', 'urltrims' ); ?></button></article>
            <?php if ( $account ) : ?>
                <details class="ut-more"><summary><?php esc_html_e( 'More account tools', 'urltrims' ); ?></summary>
                <p><?php esc_html_e( 'After creation, use Edit link to change destinations and enabled routing options. For social previews and expiry, open your account. Manual keys require reconnection to enable editing.', 'urltrims' ); ?></p>
                <a href="https://urltrims.com/admin/#links" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage links in URLTrims ↗', 'urltrims' ); ?></a></details>
            <?php endif; ?>
        </dialog>
        <section class="ut-library">
            <nav><a <?php if ( $manual ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( tool() ); ?>"><?php esc_html_e( 'Saved links', 'urltrims' ); ?></a>
            <a <?php if ( ! $manual ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( add_query_arg( 'posts', 1, tool() ) ); ?>"><?php esc_html_e( 'Posts & pages', 'urltrims' ); ?></a>
            <button type="button" id="ut-check" class="button"><?php esc_html_e( 'Check links', 'urltrims' ); ?></button><form method="get"><input type="hidden" name="page" value="urltrims"><input type="hidden" name="posts" value="<?php echo (int) ! $manual; ?>"><input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" aria-label="<?php esc_attr_e( 'Search', 'urltrims' ); ?>" placeholder="<?php esc_attr_e( 'Search', 'urltrims' ); ?>"><button><?php esc_html_e( 'Find', 'urltrims' ); ?></button></form></nav>
            <?php
            $count = 0;
            if ( $manual && 1 === $page ) {
                foreach ( get_option( 'urltrims_manual', array() ) as $entry ) {
                    if ( '' === $search || false !== stripos( $entry['url'] . ' ' . $entry['slug'], $search ) ) {
                        link_row( 0, wp_parse_url( $entry['url'], PHP_URL_HOST ), $entry['url'], $entry );
                        ++$count;
                    }
                }
            }
            $query = new \WP_Query( array(
                    'meta_key' => $manual ? '_urltrims_link' : '',
                    'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'has_password' => false,
                    'posts_per_page' => 12, 'paged' => $page, 's' => $search, 'ignore_sticky_posts' => true,
                ) );
                foreach ( $query->posts as $post ) {
                    if ( allowed( $post->ID ) ) {
                        link_row( $post->ID, get_the_title( $post ), destination( $post->ID ), record( $post->ID ) );
                        ++$count;
                    }
                }
                if ( $query->max_num_pages > 1 ) {
                    echo '<footer>' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', add_query_arg( array( 's' => $search, 'posts' => (int) ! $manual ), tool() ) ), 'current' => $page, 'total' => $query->max_num_pages ) ) ) . '</footer>';
                }
            if ( ! $count ) {
                echo '<p>' . esc_html__( 'No links found. Select + New link or choose a published post.', 'urltrims' ) . '</p>';
            }
            ?>
        </section>
        <dialog id="ut-dialog"><button id="ut-close"><?php esc_html_e( 'Close', 'urltrims' ); ?></button><h2><?php esc_html_e( 'QR code', 'urltrims' ); ?></h2><img alt="<?php esc_attr_e( 'Short link QR code', 'urltrims' ); ?>"><p></p><a class="button"><?php esc_html_e( 'Download PNG', 'urltrims' ); ?></a></dialog>
        <?php endif; ?>
    </div>
    <?php
}

