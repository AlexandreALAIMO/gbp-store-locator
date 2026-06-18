<?php
/**
 * WSL_Meta_Boxes
 *
 * Meta boxes sur l'écran d'édition du CPT "store" :
 *
 *  1. "Google Business Profile" — champ Place ID + bouton Valider + bouton Sync
 *  2. "Localisation"            — lat/lng + adresse (remplie automatiquement par sync)
 *  3. "Informations"           — téléphone, site web (remplis par sync, modifiables)
 *  4. "Statut de sync"         — dernière sync, statut, message d'erreur
 */

defined( 'ABSPATH' ) || exit;

class WSL_Meta_Boxes {

    /** IDs des meta boxes du plugin (sert au dépliage forcé à la création). */
    private const BOX_IDS = [ 'wsl-gmb', 'wsl-location', 'wsl-contact', 'wsl-display', 'wsl-sync-status' ];

    public static function init(): void {
        add_action( 'add_meta_boxes',    [ __CLASS__, 'register' ] );
        add_action( 'save_post_store',   [ __CLASS__, 'save' ], 10, 2 );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_action( 'wp_ajax_wsl_validate_place_id', [ __CLASS__, 'ajax_validate' ] );
        add_action( 'wp_ajax_wsl_sync_post',         [ __CLASS__, 'ajax_sync' ] );

        // Garde les boîtes de configuration dépliées sur l'écran de création.
        add_filter( 'get_user_option_closedpostboxes_store', [ __CLASS__, 'force_open_on_create' ] );
    }

    // ── Dépliage des meta boxes à la création ─────────────────────────────────

    /**
     * Sur post-new.php, retire nos boîtes de la liste « repliées » mémorisée par
     * l'utilisateur : la configuration d'un nouveau store doit être visible
     * d'emblée. Les écrans d'édition conservent la préférence de l'utilisateur.
     *
     * @param mixed $closed Liste des meta boxes repliées (ou false si aucune).
     * @return mixed
     */
    public static function force_open_on_create( $closed ) {
        global $pagenow;
        if ( $pagenow !== 'post-new.php' || ! is_array( $closed ) ) {
            return $closed;
        }
        return array_values( array_diff( $closed, self::BOX_IDS ) );
    }

    // ── Enregistrement des meta boxes ─────────────────────────────────────────

    public static function register(): void {
        $boxes = [
            [ 'wsl-gmb',          __( 'Google Business Profile', 'gbp-store-locator' ), 'render_gmb' ],
            [ 'wsl-location',     __( 'Localisation GPS', 'gbp-store-locator' ),        'render_location' ],
            [ 'wsl-contact',      __( 'Informations contact', 'gbp-store-locator' ),    'render_contact' ],
            [ 'wsl-display',      __( 'Affichage de la page', 'gbp-store-locator' ),    'render_display' ],
            [ 'wsl-sync-status',  __( 'Statut synchronisation', 'gbp-store-locator' ),  'render_sync_status' ],
        ];

        foreach ( $boxes as [ $id, $title, $method ] ) {
            add_meta_box(
                $id,
                $title,
                [ __CLASS__, $method ],
                'store',
                'normal',
                'high'
            );
        }
    }

    // ── Scripts (AJAX pour valider Place ID) ──────────────────────────────────

    public static function enqueue( string $hook ): void {
        global $post_type;
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) return;
        if ( $post_type !== 'store' ) return;

        wp_enqueue_script(
            'wsl-meta-boxes',
            WSL_PLUGIN_URL . 'assets/js/admin.js',
            [ 'jquery' ],
            WSL_VERSION,
            true
        );

        wp_localize_script( 'wsl-meta-boxes', 'wslAdmin', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'wsl_admin' ),
            'i18n'    => WSL_Admin::admin_js_i18n(),
        ] );
    }

    // ── Rendu : GMB ───────────────────────────────────────────────────────────

    public static function render_gmb( WP_Post $post ): void {
        wp_nonce_field( 'wsl_meta_save_' . $post->ID, 'wsl_meta_nonce' );
        $place_id  = get_post_meta( $post->ID, '_wsl_place_id', true );
        $reference = get_post_meta( $post->ID, '_wsl_reference', true );
        ?>
        <table class="form-table" style="margin:0">
            <tr>
                <th style="width:140px"><label for="wsl_reference"><?php esc_html_e( 'Référence interne', 'gbp-store-locator' ); ?></label></th>
                <td>
                    <input type="text" id="wsl_reference" name="wsl_reference"
                        value="<?php echo esc_attr( $reference ); ?>"
                        class="regular-text"
                        placeholder="<?php esc_attr_e( 'ex : MAG-001, Paris-Centre…', 'gbp-store-locator' ); ?>">
                    <p class="description">
                        <?php
                        printf(
                            /* translators: %s = « non synchronisé » en gras */
                            esc_html__( 'Identifiant libre, %s avec Google. Utile pour distinguer deux stores portant le même nom sur leur fiche.', 'gbp-store-locator' ),
                            '<strong>' . esc_html__( 'non synchronisé', 'gbp-store-locator' ) . '</strong>'
                        );
                        ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th style="width:140px"><label for="wsl_place_id"><?php esc_html_e( 'Place ID Google', 'gbp-store-locator' ); ?></label></th>
                <td>
                    <input type="text" id="wsl_place_id" name="wsl_place_id"
                        value="<?php echo esc_attr( $place_id ); ?>"
                        class="regular-text"
                        placeholder="ChIJ...">
                    <button type="button" class="button" id="wsl-validate-place-id">
                        🔍 <?php esc_html_e( 'Valider', 'gbp-store-locator' ); ?>
                    </button>
                    <span id="wsl-place-id-result" style="margin-left:8px;font-style:italic;"></span>
                    <p class="description">
                        <?php
                        printf(
                            /* translators: %s = lien « Place ID Finder » */
                            esc_html__( 'Trouvez votre Place ID sur %s ou dans l’URL de votre fiche Google Maps.', 'gbp-store-locator' ),
                            '<a href="https://developers.google.com/maps/documentation/javascript/examples/places-placeid-finder" target="_blank">Place ID Finder</a>'
                        );
                        ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php if ( $place_id ) : ?>
        <p style="margin-top:10px">
            <button type="button" class="button button-primary" id="wsl-sync-now"
                data-post-id="<?php echo (int) $post->ID; ?>">
                ↻ <?php esc_html_e( 'Synchroniser depuis Google Business Profile', 'gbp-store-locator' ); ?>
            </button>
            <span id="wsl-sync-result" style="margin-left:10px;font-style:italic;"></span>
        </p>
        <?php endif; ?>
        <?php
    }

    // ── Rendu : Localisation ──────────────────────────────────────────────────

    public static function render_location( WP_Post $post ): void {
        $lat    = get_post_meta( $post->ID, '_wsl_lat', true );
        $lng    = get_post_meta( $post->ID, '_wsl_lng', true );
        $street = get_post_meta( $post->ID, '_wsl_address_street', true );
        $city   = get_post_meta( $post->ID, '_wsl_address_city', true );
        $zip    = get_post_meta( $post->ID, '_wsl_address_zip', true );
        $country= get_post_meta( $post->ID, '_wsl_address_country', true );
        ?>
        <table class="form-table" style="margin:0">
            <tr>
                <th><label><?php esc_html_e( 'Latitude / Longitude', 'gbp-store-locator' ); ?></label></th>
                <td>
                    <input type="text" name="wsl_lat" value="<?php echo esc_attr( $lat ); ?>"
                        class="small-text" placeholder="48.8566">
                    &nbsp;/&nbsp;
                    <input type="text" name="wsl_lng" value="<?php echo esc_attr( $lng ); ?>"
                        class="small-text" placeholder="2.3522">
                    <p class="description"><?php esc_html_e( 'Rempli automatiquement par la synchronisation.', 'gbp-store-locator' ); ?></p>
                </td>
            </tr>
            <tr>
                <th><label><?php esc_html_e( 'Rue', 'gbp-store-locator' ); ?></label></th>
                <td><input type="text" name="wsl_address_street" value="<?php echo esc_attr( $street ); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label><?php esc_html_e( 'Ville', 'gbp-store-locator' ); ?></label></th>
                <td><input type="text" name="wsl_address_city" value="<?php echo esc_attr( $city ); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label><?php esc_html_e( 'Code postal', 'gbp-store-locator' ); ?></label></th>
                <td><input type="text" name="wsl_address_zip" value="<?php echo esc_attr( $zip ); ?>" class="small-text"></td>
            </tr>
            <tr>
                <th><label><?php esc_html_e( 'Pays (ISO)', 'gbp-store-locator' ); ?></label></th>
                <td><input type="text" name="wsl_address_country" value="<?php echo esc_attr( $country ); ?>" class="small-text" placeholder="FR"></td>
            </tr>
        </table>
        <?php
    }

    // ── Rendu : Contact ───────────────────────────────────────────────────────

    public static function render_contact( WP_Post $post ): void {
        $phone   = get_post_meta( $post->ID, '_wsl_phone', true );
        $website = get_post_meta( $post->ID, '_wsl_website', true );
        ?>
        <table class="form-table" style="margin:0">
            <tr>
                <th><label for="wsl_phone"><?php esc_html_e( 'Téléphone', 'gbp-store-locator' ); ?></label></th>
                <td><input type="text" id="wsl_phone" name="wsl_phone" value="<?php echo esc_attr( $phone ); ?>" class="regular-text" placeholder="01 23 45 67 89"></td>
            </tr>
            <tr>
                <th><label for="wsl_website"><?php esc_html_e( 'Site web', 'gbp-store-locator' ); ?></label></th>
                <td><input type="url" id="wsl_website" name="wsl_website" value="<?php echo esc_attr( $website ); ?>" class="regular-text" placeholder="https://"></td>
            </tr>
        </table>
        <?php
    }

    // ── Rendu : Affichage ─────────────────────────────────────────────────────

    public static function render_display( WP_Post $post ): void {
        $layout = get_post_meta( $post->ID, '_wsl_layout', true ) ?: 'default';

        // Helper : lit la méta ou retourne true si vide (afficher par défaut)
        $checked = function ( string $key ) use ( $post ): bool {
            $v = get_post_meta( $post->ID, $key, true );
            return $v === '' ? true : (bool) $v;
        };

        $sections = [
            'show_photo'    => __( 'Photo / image mise en avant', 'gbp-store-locator' ),
            'show_contact'  => __( 'Boutons contact (tél, site, itinéraire)', 'gbp-store-locator' ),
            'show_hours'    => __( 'Horaires d’ouverture', 'gbp-store-locator' ),
            'show_map'      => __( 'Mini-carte', 'gbp-store-locator' ),
            'show_services' => __( 'Tags de services', 'gbp-store-locator' ),
            'show_reviews'  => __( 'Avis Google', 'gbp-store-locator' ),
            'show_content'  => __( 'Contenu éditeur (blocs Gutenberg, page builder)', 'gbp-store-locator' ),
        ];
        ?>
        <table class="form-table" style="margin:0">
            <tr>
                <th><label for="wsl_layout"><?php esc_html_e( 'Layout', 'gbp-store-locator' ); ?></label></th>
                <td>
                    <select id="wsl_layout" name="wsl_layout">
                        <option value="default"   <?php selected( $layout, 'default' ); ?>><?php esc_html_e( 'Défaut — sidebar + contenu principal', 'gbp-store-locator' ); ?></option>
                        <option value="compact"   <?php selected( $layout, 'compact' ); ?>><?php esc_html_e( 'Compact — 1 colonne centrée', 'gbp-store-locator' ); ?></option>
                        <option value="fullwidth" <?php selected( $layout, 'fullwidth' ); ?>><?php esc_html_e( 'Pleine largeur — hero + grille', 'gbp-store-locator' ); ?></option>
                    </select>
                    <p class="description">
                        <?php
                        printf(
                            /* translators: 1: exemple de shortcode, 2: chemin de template */
                            esc_html__( 'Surchargeable via %1$s ou en créant %2$s dans le thème.', 'gbp-store-locator' ),
                            '<code>[store_page layout="compact"]</code>',
                            '<code>wsl/layouts/default.php</code>'
                        );
                        ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Sections visibles', 'gbp-store-locator' ); ?></th>
                <td>
                    <?php foreach ( $sections as $key => $label ) : ?>
                    <label style="display:block;margin-bottom:6px">
                        <input type="hidden"   name="wsl_<?php echo esc_attr( $key ); ?>" value="0">
                        <input type="checkbox" name="wsl_<?php echo esc_attr( $key ); ?>" value="1"
                               <?php checked( $checked( '_wsl_' . $key ) ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </label>
                    <?php endforeach; ?>
                    <p class="description">
                        <?php
                        printf(
                            /* translators: %s = exemple de shortcode */
                            esc_html__( 'Ces valeurs s’appliquent à la page individuelle du store. Surchargeable par attribut dans %s.', 'gbp-store-locator' ),
                            '<code>[store_page show_reviews="false"]</code>'
                        );
                        ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    // ── Rendu : Statut sync ───────────────────────────────────────────────────

    public static function render_sync_status( WP_Post $post ): void {
        $status    = get_post_meta( $post->ID, '_wsl_sync_status', true );
        $message   = get_post_meta( $post->ID, '_wsl_sync_message', true );
        $last_sync = get_post_meta( $post->ID, '_wsl_last_sync', true );
        $rating    = get_post_meta( $post->ID, '_wsl_rating', true );
        $reviews   = get_post_meta( $post->ID, '_wsl_review_count', true );

        $status_labels = [
            'success' => '<span style="color:green">✅ ' . esc_html__( 'Succès', 'gbp-store-locator' ) . '</span>',
            'error'   => '<span style="color:red">❌ ' . esc_html__( 'Erreur', 'gbp-store-locator' ) . '</span>',
            'pending' => '<span style="color:orange">⏳ ' . esc_html__( 'En attente', 'gbp-store-locator' ) . '</span>',
        ];
        ?>
        <table class="form-table" style="margin:0">
            <tr>
                <th><?php esc_html_e( 'Statut', 'gbp-store-locator' ); ?></th>
                <td>
                    <?php echo $status ? wp_kses_post( $status_labels[ $status ] ?? esc_html( $status ) ) : '—'; ?>
                    <?php if ( $message ) echo '<br><small>' . esc_html( $message ) . '</small>'; ?>
                </td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Dernière sync', 'gbp-store-locator' ); ?></th>
                <td><?php echo $last_sync ? esc_html( wp_date( 'd/m/Y à H:i', strtotime( $last_sync ) ) ) : '—'; ?></td>
            </tr>
            <?php if ( $rating ) : ?>
            <tr>
                <th><?php esc_html_e( 'Note Google', 'gbp-store-locator' ); ?></th>
                <td>⭐ <?php
                    printf(
                        /* translators: 1: note /5, 2: nombre d'avis */
                        esc_html__( '%1$s / 5 (%2$d avis)', 'gbp-store-locator' ),
                        esc_html( number_format( (float) $rating, 1 ) ),
                        (int) $reviews
                    );
                ?></td>
            </tr>
            <?php endif; ?>
        </table>
        <?php
    }

    // ── Sauvegarde ────────────────────────────────────────────────────────────

    /**
     * Enregistre une coordonnée GPS uniquement si elle est numérique et dans la
     * plage valide. Valeur vide → on efface la coordonnée. Valeur invalide → on
     * l'ignore (on conserve l'ancienne plutôt que de casser la carte).
     */
    private static function save_coordinate( int $post_id, string $meta_key, string $post_key, float $min, float $max ): void {
        // Le nonce est vérifié dans save() avant tout appel à cette méthode.
        // La valeur est validée comme numérique puis castée en float ci-dessous.
        if ( ! isset( $_POST[ $post_key ] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        $raw = trim( (string) wp_unslash( $_POST[ $post_key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if ( $raw === '' ) {
            delete_post_meta( $post_id, $meta_key );
            return;
        }

        // Accepte la virgule décimale (saisie FR) avant validation numérique.
        $normalized = str_replace( ',', '.', $raw );
        if ( ! is_numeric( $normalized ) ) return;

        $value = (float) $normalized;
        if ( $value < $min || $value > $max ) return;

        update_post_meta( $post_id, $meta_key, $value );
    }

    public static function save( int $post_id, WP_Post $post ): void {
        // Vérifications de sécurité
        if ( ! isset( $_POST['wsl_meta_nonce'] ) ) return;
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wsl_meta_nonce'] ) ), 'wsl_meta_save_' . $post_id ) ) return;
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        $fields = [
            '_wsl_reference'       => 'wsl_reference',
            '_wsl_place_id'        => 'wsl_place_id',
            '_wsl_address_street'  => 'wsl_address_street',
            '_wsl_address_city'    => 'wsl_address_city',
            '_wsl_address_zip'     => 'wsl_address_zip',
            '_wsl_address_country' => 'wsl_address_country',
            '_wsl_phone'           => 'wsl_phone',
            '_wsl_website'         => 'wsl_website',
        ];

        foreach ( $fields as $meta_key => $post_key ) {
            if ( isset( $_POST[ $post_key ] ) ) {
                $raw   = wp_unslash( $_POST[ $post_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- valeur assainie juste après via esc_url_raw()/sanitize_text_field().
                $value = $meta_key === '_wsl_website'
                    ? esc_url_raw( $raw )
                    : sanitize_text_field( $raw );
                update_post_meta( $post_id, $meta_key, $value );
            }
        }

        // ── Coordonnées GPS : validation stricte (numérique + plage) ───────────
        self::save_coordinate( $post_id, '_wsl_lat', 'wsl_lat', -90,  90 );
        self::save_coordinate( $post_id, '_wsl_lng', 'wsl_lng', -180, 180 );

        // ── Affichage ─────────────────────────────────────────────────────────
        if ( isset( $_POST['wsl_layout'] ) ) {
            $allowed     = [ 'default', 'compact', 'fullwidth' ];
            $layout_raw  = sanitize_text_field( wp_unslash( $_POST['wsl_layout'] ) );
            $layout      = in_array( $layout_raw, $allowed, true ) ? $layout_raw : 'default';
            update_post_meta( $post_id, '_wsl_layout', $layout );
        }

        $show_keys = [ 'show_photo', 'show_contact', 'show_hours', 'show_map', 'show_services', 'show_reviews', 'show_content' ];
        foreach ( $show_keys as $key ) {
            // La hidden value="0" garantit que le champ est toujours présent dans POST.
            if ( isset( $_POST[ 'wsl_' . $key ] ) ) {
                update_post_meta( $post_id, '_wsl_' . $key, (int) $_POST[ 'wsl_' . $key ] ? '1' : '0' );
            }
        }
    }

    // ── AJAX : Validation Place ID ────────────────────────────────────────────

    public static function ajax_validate(): void {
        check_ajax_referer( 'wsl_admin', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( __( 'Accès refusé.', 'gbp-store-locator' ) );

        $place_id = sanitize_text_field( wp_unslash( $_POST['place_id'] ?? '' ) );
        if ( ! $place_id ) wp_send_json_error( __( 'Place ID vide.', 'gbp-store-locator' ) );

        $name = WSL_GMB_API::validate_place_id( $place_id );

        if ( $name ) {
            wp_send_json_success( [ 'name' => $name ] );
        } else {
            wp_send_json_error( __( 'Place ID invalide ou clé API incorrecte.', 'gbp-store-locator' ) );
        }
    }

    // ── AJAX : Sync manuelle ──────────────────────────────────────────────────

    public static function ajax_sync(): void {
        check_ajax_referer( 'wsl_admin', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( __( 'Accès refusé.', 'gbp-store-locator' ) );

        $post_id  = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        $place_id = get_post_meta( $post_id, '_wsl_place_id', true );

        if ( ! $post_id || ! $place_id ) {
            wp_send_json_error( __( 'ID de post ou Place ID manquant.', 'gbp-store-locator' ) );
        }

        $ok = WSL_GMB_Sync::sync_post( $post_id, $place_id );

        if ( $ok ) {
            wp_send_json_success( [ 'message' => __( 'Synchronisé avec succès !', 'gbp-store-locator' ) ] );
        } else {
            $msg = get_post_meta( $post_id, '_wsl_sync_message', true );
            wp_send_json_error( $msg ?: __( 'Erreur lors de la synchronisation.', 'gbp-store-locator' ) );
        }
    }
}
