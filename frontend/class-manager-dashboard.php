<?php
/**
 * WSL_Manager_Dashboard
 *
 * Tableau de bord front-end pour les responsables de magasin.
 * Shortcode : [store_manager_dashboard]
 *
 * Ce que le manager voit :
 *  - Liste de ses magasins (posts dont il est l'auteur)
 *  - Statut de sync de chaque magasin
 *  - Bouton "Synchroniser depuis Google Business Profile" par store
 *  - Lien pour modifier les informations supplémentaires (si access autorisé)
 */

defined( 'ABSPATH' ) || exit;

class WSL_Manager_Dashboard {

    public static function init(): void {
        add_shortcode( 'store_manager_dashboard', [ __CLASS__, 'render' ] );
        add_action( 'init', [ __CLASS__, 'handle_actions' ] );
    }

    // ── Shortcode ─────────────────────────────────────────────────────────────

    public static function render(): string {
        if ( ! is_user_logged_in() ) {
            return '<p>' . sprintf(
                /* translators: %s = lien "connecté" */
                esc_html__( 'Vous devez être %s pour accéder à cet espace.', 'gbp-store-locator' ),
                '<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'connecté', 'gbp-store-locator' ) . '</a>'
            ) . '</p>';
        }

        $user_id = get_current_user_id();

        // Les admins voient tous les magasins, les autres voient les leurs
        $is_admin = current_user_can( 'manage_options' );

        $query_args = [
            'post_type'      => 'store',
            'post_status'    => [ 'publish', 'draft' ],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];

        if ( ! $is_admin ) {
            $query_args['author'] = $user_id;
        }

        $stores = get_posts( $query_args );

        ob_start();

        // Messages de retour d'action
        if ( isset( $_GET['wsl_synced'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple affichage d'un message, sans traitement de données.
            echo '<div class="wsl-notice wsl-notice--success">✅ ' . esc_html__( 'Synchronisation effectuée.', 'gbp-store-locator' ) . '</div>';
        }
        if ( isset( $_GET['wsl_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple affichage d'un message, sans traitement de données.
            echo '<div class="wsl-notice wsl-notice--error">❌ ' . esc_html__( 'Erreur lors de la synchronisation.', 'gbp-store-locator' ) . '</div>';
        }
        ?>

        <div class="wsl-manager-dashboard">
            <h2><?php esc_html_e( 'Mes stores', 'gbp-store-locator' ); ?></h2>

            <?php if ( empty( $stores ) ) : ?>
                <p><?php esc_html_e( 'Aucun store associé à votre compte.', 'gbp-store-locator' ); ?></p>
            <?php else : ?>

            <table class="wsl-manager-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Store', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Statut', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Dernière sync', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'gbp-store-locator' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $stores as $store ) :
                    $place_id  = get_post_meta( $store->ID, '_wsl_place_id', true );
                    $status    = get_post_meta( $store->ID, '_wsl_sync_status', true );
                    $message   = get_post_meta( $store->ID, '_wsl_sync_message', true );
                    $last_sync = get_post_meta( $store->ID, '_wsl_last_sync', true );

                    $status_labels = [
                        'success' => '<span class="wsl-badge wsl-badge--open">✅ ' . esc_html__( 'OK', 'gbp-store-locator' ) . '</span>',
                        'error'   => '<span class="wsl-badge wsl-badge--closed">❌ ' . esc_html__( 'Erreur', 'gbp-store-locator' ) . '</span>',
                        'pending' => '<span style="color:orange">⏳ ' . esc_html__( 'En attente', 'gbp-store-locator' ) . '</span>',
                    ];
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $store->post_title ); ?></strong>
                            <?php if ( $store->post_status === 'draft' ) : ?>
                                <span style="color:#999"> <?php echo esc_html__( '(brouillon)', 'gbp-store-locator' ); ?></span>
                            <?php endif; ?>
                            <br>
                            <small>
                                <a href="<?php echo esc_url( get_permalink( $store->ID ) ); ?>" target="_blank"><?php esc_html_e( 'Voir →', 'gbp-store-locator' ); ?></a>
                            </small>
                        </td>
                        <td>
                            <?php echo $status ? wp_kses_post( $status_labels[ $status ] ?? esc_html( $status ) ) : '—'; ?>
                            <?php if ( $status === 'error' && $message ) : ?>
                                <br><small><?php echo esc_html( $message ); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo $last_sync ? esc_html( wp_date( 'd/m/Y H:i', strtotime( $last_sync ) ) ) : '—'; ?>
                        </td>
                        <td>
                            <?php if ( $place_id ) : ?>
                                <?php
                                $sync_url = wp_nonce_url(
                                    add_query_arg( [
                                        'wsl_action'  => 'sync',
                                        'wsl_post_id' => $store->ID,
                                    ], get_permalink() ),
                                    'wsl_sync_' . $store->ID
                                );
                                ?>
                                <a href="<?php echo esc_url( $sync_url ); ?>" class="wsl-btn" style="font-size:0.85em;padding:6px 12px">
                                    ↻ <?php esc_html_e( 'Synchroniser', 'gbp-store-locator' ); ?>
                                </a>
                            <?php else : ?>
                                <em style="color:#999"><?php esc_html_e( 'Place ID non configuré', 'gbp-store-locator' ); ?></em>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php endif; ?>
        </div>

        <?php
        return ob_get_clean();
    }

    // ── Gestion des actions ───────────────────────────────────────────────────

    public static function handle_actions(): void {
        if ( ! is_user_logged_in() ) return;
        if ( empty( $_GET['wsl_action'] ) ) return;

        $action  = sanitize_text_field( wp_unslash( $_GET['wsl_action'] ) );
        $post_id = isset( $_GET['wsl_post_id'] ) ? absint( wp_unslash( $_GET['wsl_post_id'] ) ) : 0;

        if ( $action !== 'sync' || ! $post_id ) return;

        // Vérification nonce
        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'wsl_sync_' . $post_id ) ) {
            wp_die( esc_html__( 'Action non autorisée.', 'gbp-store-locator' ) );
        }

        // Vérification que l'utilisateur a le droit (auteur ou admin)
        $post = get_post( $post_id );
        if ( ! $post || $post->post_type !== 'store' ) wp_die( esc_html__( 'Store introuvable.', 'gbp-store-locator' ) );

        if ( ! current_user_can( 'manage_options' ) && (int) $post->post_author !== get_current_user_id() ) {
            wp_die( esc_html__( 'Accès refusé.', 'gbp-store-locator' ) );
        }

        $place_id = get_post_meta( $post_id, '_wsl_place_id', true );
        $ok       = $place_id && WSL_GMB_Sync::sync_post( $post_id, $place_id );

        $redirect = get_permalink( get_option( 'wsl_manager_page_id' ) ) ?: get_permalink();
        wp_safe_redirect( add_query_arg( $ok ? 'wsl_synced' : 'wsl_error', '1', $redirect ) );
        exit;
    }
}
