<?php
namespace URLTrims\ShortLinks;

defined( 'ABSPATH' ) || exit;

add_filter( 'manage_post_posts_columns', static function ( $columns ) {
    if ( current_user_can( 'manage_options' ) ) {
        $columns['urltrims_short'] = 'URLTrims';
    }
    return $columns;
} );

add_action( 'manage_post_posts_custom_column', static function ( $column, $id ) {
    if ( 'urltrims_short' === $column ) {
        panel( get_post( $id ) );
    }
}, 10, 2 );

function panel( $post ) {
    if ( ! $post || ! allowed( $post->ID ) ) {
        return;
    }
    if ( 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) {
        echo '<span class="description">' . esc_html__( 'Public posts only', 'urltrims' ) . '</span>';
        return;
    }
    $url = destination( $post->ID );
    if ( ! $url ) { return; }
    $row = record( $post->ID );
    $stale = $row && $url !== $row['url'];
    $slug = $row && ! $stale ? $row['slug'] : '';
    ?>
    <div class="urltrims-inline" data-item="<?php echo absint( $post->ID ); ?>" data-url="<?php echo esc_attr( $url ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>">
        <?php if ( $stale ) : ?>
        <small class="ut-stale"><?php esc_html_e( 'Permalink changed. The old link still points to the previous address.', 'urltrims' ); ?></small>
        <?php endif; ?>
        <button type="button" class="button ut-make" <?php if ( $slug ) { echo 'hidden'; } ?>><?php esc_html_e( 'Create short link', 'urltrims' ); ?></button>
        <div class="ut-ready" <?php if ( ! $slug ) { echo 'hidden'; } ?>>
            <input type="text" readonly aria-label="<?php esc_attr_e( 'Short link', 'urltrims' ); ?>" value="<?php echo esc_attr( $slug ? 'https://urltrims.com/' . $slug : '' ); ?>">
            <button type="button" class="button button-small ut-copy"><?php esc_html_e( 'Copy', 'urltrims' ); ?></button>
            <button type="button" class="button button-small ut-qr"><?php esc_html_e( 'QR code', 'urltrims' ); ?></button>
            <?php if ( $slug ) { stats_button( $row ); } ?>
        </div>
        <small role="status"></small>
    </div>
    <?php
}

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    $screen = get_current_screen();
    if ( ! current_user_can( 'manage_options' ) || ! $screen || ! in_array( $hook, array( 'edit.php', 'post.php', 'post-new.php' ), true )
        || ( 'post' !== $screen->post_type && ! ( 'page' === $screen->post_type && 'edit.php' !== $hook ) ) ) {
        return;
    }
    wp_enqueue_style( 'urltrims-inline', plugins_url( 'posts.css', __FILE__ ), array(), VERSION );
    wp_enqueue_script( 'urltrims-inline', plugins_url( 'posts.js', __FILE__ ), array( 'wp-i18n' ), VERSION, true );
    wp_set_script_translations( 'urltrims-inline', 'urltrims' );
    add_action( 'admin_footer', __NAMESPACE__ . '\\link_dialog' );
} );

function link_dialog() {
    ?>
    <dialog id="urltrims-post-dialog" aria-labelledby="ut-post-title" data-nonce="<?php echo esc_attr( wp_create_nonce( 'urltrims_studio' ) ); ?>">
        <button type="button" class="button-link ut-dismiss"><?php esc_html_e( 'Close', 'urltrims' ); ?></button>
        <h2 id="ut-post-title">URLTrims</h2>
        <p class="ut-target"></p>
        <form>
            <label><?php esc_html_e( 'Custom short code (optional)', 'urltrims' ); ?><input type="text" pattern="[a-zA-Z0-9_\-]{5,30}" maxlength="30" placeholder="<?php esc_attr_e( '5-30 letters, numbers, hyphens or underscores', 'urltrims' ); ?>"></label>
            <p class="ut-code-preview" dir="ltr"></p>
            <p><strong><?php echo esc_html( get_option( 'urltrims_account', array() )['account'] ?? __( 'Guest mode', 'urltrims' ) ); ?></strong></p>
            <p><?php esc_html_e( 'This sends the published URL and alias to URLTrims.', 'urltrims' ); ?> <a href="https://urltrims.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms and privacy', 'urltrims' ); ?></a></p>
            <button class="button button-primary" type="submit"><?php esc_html_e( 'Send to URLTrims and create link', 'urltrims' ); ?></button>
        </form>
        <div class="ut-image" hidden><img alt="<?php esc_attr_e( 'Short link QR code', 'urltrims' ); ?>"><a class="button"><?php esc_html_e( 'Download PNG', 'urltrims' ); ?></a></div>
        <p role="status"></p>
    </dialog>
    <?php
}

