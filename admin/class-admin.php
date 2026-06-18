<?php
/**
 * WSL_Admin
 *
 * Interface d'administration du plugin.
 *
 * Menu WP-admin (« GBP Store Locator ») :
 *   GBP Store Locator
 *   ├── Stores              (liste du CPT → edit.php?post_type=store)
 *   ├── Ajouter un store    (post-new.php?post_type=store)
 *   ├── Synchronisation     (vue globale + sync manuelle)
 *   ├── Services            (taxonomie store_service)
 *   ├── Style               (sections « Entité » et « Marqueurs »)
 *   └── Paramètres          (clés API, options de carte, désinstallation)
 *
 * Le menu top-level utilise « edit.php?post_type=store » comme slug parent
 * (même schéma que le menu « Articles » du cœur WordPress) : la surbrillance
 * des sous-menus Stores / Ajouter / Services se gère ainsi automatiquement.
 */

defined( 'ABSPATH' ) || exit;

class WSL_Admin {

    /** Slug du menu parent (liste du CPT). */
    const PARENT_SLUG = 'edit.php?post_type=store';

    /** Slugs des pages propres au plugin. */
    const PAGE_SYNC     = 'gbp-store-sync';
    const PAGE_STYLE    = 'gbp-store-style';
    const PAGE_SETTINGS = 'gbp-store-settings';
    const PAGE_WELCOME  = 'gbp-store-welcome';

    /** Groupes d'options (deux groupes distincts = pages indépendantes). */
    const GROUP_SETTINGS = 'wsl_settings_options';
    const GROUP_STYLE    = 'wsl_style_options';

    /** Suffixes de hook des pages, mémorisés pour cibler l'enqueue des scripts. */
    private static string $hook_sync     = '';
    private static string $hook_style    = '';
    private static string $hook_settings = '';

    public static function init(): void {
        add_action( 'admin_menu',              [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_init',              [ __CLASS__, 'register_settings' ] );
        add_action( 'admin_init',              [ __CLASS__, 'maybe_redirect_welcome' ] );
        add_action( 'admin_post_wsl_sync_all', [ __CLASS__, 'handle_sync_all' ] );
        add_action( 'admin_post_wsl_sync_one', [ __CLASS__, 'handle_sync_one' ] );
        add_action( 'admin_enqueue_scripts',   [ __CLASS__, 'enqueue_scripts' ] );

        // Colonnes de la liste CPT store
        add_filter( 'manage_store_posts_columns',       [ __CLASS__, 'add_columns' ] );
        add_action( 'manage_store_posts_custom_column', [ __CLASS__, 'render_column' ], 10, 2 );

        // Surbrillance du menu sur l'écran de la taxonomie « Services »
        // (edit-tags.php n'est pas rattaché automatiquement à notre menu top-level).
        add_filter( 'parent_file',  [ __CLASS__, 'highlight_taxonomy_parent' ] );
        add_filter( 'submenu_file', [ __CLASS__, 'highlight_taxonomy_submenu' ] );
    }

    // ── Colonnes liste CPT store ──────────────────────────────────────────────

    public static function add_columns( array $columns ): array {
        $new = [];
        foreach ( $columns as $key => $label ) {
            $new[ $key ] = $label;
            if ( $key === 'title' ) {
                $new['wsl_reference'] = __( 'Référence', 'gbp-store-locator' );
                $new['wsl_services']  = __( 'Services', 'gbp-store-locator' );
            }
        }
        return $new;
    }

    public static function render_column( string $column, int $post_id ): void {
        if ( $column === 'wsl_reference' ) {
            $ref = get_post_meta( $post_id, '_wsl_reference', true );
            echo $ref
                ? '<code>' . esc_html( $ref ) . '</code>'
                : '<span style="color:#999">—</span>';
        }

        if ( $column === 'wsl_services' ) {
            $terms = get_the_terms( $post_id, 'store_service' );
            if ( $terms && ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) {
                    printf(
                        '<span style="display:inline-block;background:#f0f0f1;border-radius:3px;padding:2px 7px;margin:2px 2px 2px 0;font-size:12px">%s</span>',
                        esc_html( $term->name )
                    );
                }
            } else {
                echo '<span style="color:#999">—</span>';
            }
        }
    }

    // ── Menu ──────────────────────────────────────────────────────────────────

    public static function add_menu(): void {
        // Top-level : pointe sur la liste du CPT (slug = edit.php?post_type=store).
        // Titre de page complet (« GBP Store Locator »), mais libellé de menu court
        // (« GBP Store ») pour ne pas surcharger la barre de navigation.
        add_menu_page(
            __( 'GBP Store Locator', 'gbp-store-locator' ),
            __( 'GBP Store', 'gbp-store-locator' ),
            'edit_posts',
            self::PARENT_SLUG,
            '',
            'dashicons-location-alt',
            25
        );

        // 1. Stores (réutilise le slug parent → renomme le 1er sous-menu, comme « Articles »).
        add_submenu_page(
            self::PARENT_SLUG,
            __( 'Stores', 'gbp-store-locator' ),
            __( 'Stores', 'gbp-store-locator' ),
            'edit_posts',
            self::PARENT_SLUG
        );

        // 2. Ajouter un store
        add_submenu_page(
            self::PARENT_SLUG,
            __( 'Ajouter un store', 'gbp-store-locator' ),
            __( 'Ajouter un store', 'gbp-store-locator' ),
            'edit_posts',
            'post-new.php?post_type=store'
        );

        // 3. Synchronisation
        self::$hook_sync = add_submenu_page(
            self::PARENT_SLUG,
            __( 'Synchronisation', 'gbp-store-locator' ),
            __( 'Synchronisation', 'gbp-store-locator' ),
            'manage_options',
            self::PAGE_SYNC,
            [ __CLASS__, 'render_sync_page' ]
        );

        // 4. Services (taxonomie store_service)
        add_submenu_page(
            self::PARENT_SLUG,
            __( 'Services', 'gbp-store-locator' ),
            __( 'Services', 'gbp-store-locator' ),
            'manage_categories',
            'edit-tags.php?taxonomy=store_service&post_type=store'
        );

        // 5. Style (Entité + Marqueurs)
        self::$hook_style = add_submenu_page(
            self::PARENT_SLUG,
            __( 'Style', 'gbp-store-locator' ),
            __( 'Style', 'gbp-store-locator' ),
            'manage_options',
            self::PAGE_STYLE,
            [ __CLASS__, 'render_style_page' ]
        );

        // 6. Paramètres
        self::$hook_settings = add_submenu_page(
            self::PARENT_SLUG,
            __( 'Paramètres', 'gbp-store-locator' ),
            __( 'Paramètres', 'gbp-store-locator' ),
            'manage_options',
            self::PAGE_SETTINGS,
            [ __CLASS__, 'render_settings_page' ]
        );

        // Page d'accueil / onboarding : rattachée à un parent vide ('') — un menu
        // fantôme jamais rendu. La page reste donc invisible dans la navigation
        // tout en étant accessible via admin.php?page=… (redirection post-activation).
        // NB : on n'utilise pas remove_submenu_page(), qui casserait la résolution
        // du parent et donc la vérification de capacité (erreur « accès refusé »).
        add_submenu_page(
            '',
            __( 'Bienvenue dans GBP Store Locator', 'gbp-store-locator' ),
            __( 'Bienvenue', 'gbp-store-locator' ),
            'edit_posts',
            self::PAGE_WELCOME,
            [ __CLASS__, 'render_welcome_page' ]
        );
    }

    // ── Surbrillance du menu (taxonomie Services) ─────────────────────────────

    /**
     * Force le menu top-level « GBP Store » à rester en surbrillance sur l'écran
     * de la taxonomie store_service (edit-tags.php), qui n'y est pas rattaché
     * automatiquement par le cœur WordPress.
     */
    public static function highlight_taxonomy_parent( string $parent_file ): string {
        $screen = get_current_screen();
        if ( $screen && $screen->taxonomy === 'store_service' ) {
            return self::PARENT_SLUG;
        }
        return $parent_file;
    }

    /**
     * Aligne le sous-menu surligné sur le slug exact enregistré pour « Services »
     * (le cœur omet « &post_type=store », d'où l'absence de surbrillance).
     */
    public static function highlight_taxonomy_submenu( $submenu_file ) {
        $screen = get_current_screen();
        if ( $screen && $screen->taxonomy === 'store_service' ) {
            return 'edit-tags.php?taxonomy=store_service&post_type=store';
        }
        return $submenu_file;
    }

    // ── Onboarding (redirection post-activation) ──────────────────────────────

    /**
     * Redirige une seule fois vers la page de bienvenue après l'activation du
     * plugin. Le transient est posé par le hook d'activation (fichier principal).
     */
    public static function maybe_redirect_welcome(): void {
        // admin_init s'exécute aussi sur admin-ajax.php : ne jamais rediriger là.
        if ( wp_doing_ajax() ) {
            return;
        }
        if ( ! get_transient( 'wsl_activation_redirect' ) ) {
            return;
        }
        delete_transient( 'wsl_activation_redirect' );

        // Pas de redirection lors d'une activation groupée de plusieurs plugins.
        // Simple détection de présence d'un paramètre GET, sans traitement de
        // données : aucune vérification de nonce nécessaire.
        if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_WELCOME ) );
        exit;
    }

    // ── Scripts admin ─────────────────────────────────────────────────────────

    public static function enqueue_scripts( string $hook ): void {
        // Uniquement sur les pages propres au plugin.
        $plugin_hooks = array_filter( [ self::$hook_sync, self::$hook_style, self::$hook_settings ] );
        if ( ! in_array( $hook, $plugin_hooks, true ) ) return;

        wp_enqueue_script(
            'wsl-admin',
            WSL_PLUGIN_URL . 'assets/js/admin.js',
            [ 'jquery' ],
            WSL_VERSION,
            true
        );

        // i18n pour le media picker des marqueurs (page Style).
        wp_localize_script( 'wsl-admin', 'wslAdmin', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'wsl_admin' ),
            'i18n'    => self::admin_js_i18n(),
        ] );

        // Media uploader WordPress — uniquement sur la page Style (marqueurs).
        if ( $hook === self::$hook_style ) {
            wp_enqueue_media();
        }
    }

    /**
     * Chaînes traduites consommées par assets/js/admin.js.
     * Partagé entre la page Style (media picker) et les meta boxes (validation/sync).
     *
     * @return array<string,string>
     */
    public static function admin_js_i18n(): array {
        return [
            'enterPlaceId'     => __( 'Entrez un Place ID.', 'gbp-store-locator' ),
            'checking'         => __( 'Vérification…', 'gbp-store-locator' ),
            'valid'            => __( 'Valide :', 'gbp-store-locator' ),
            'invalid'          => __( 'Invalide', 'gbp-store-locator' ),
            'error'            => __( 'Erreur', 'gbp-store-locator' ),
            'networkError'     => __( 'Erreur réseau.', 'gbp-store-locator' ),
            'syncing'          => __( 'Synchronisation…', 'gbp-store-locator' ),
            'syncButton'       => __( 'Synchroniser depuis Google Business Profile', 'gbp-store-locator' ),
            'mediaUnavailable' => __( 'La médiathèque WordPress n’est pas disponible sur cette page.', 'gbp-store-locator' ),
            'chooseMarker'     => __( 'Choisir un marqueur', 'gbp-store-locator' ),
            'useThisImage'     => __( 'Utiliser cette image', 'gbp-store-locator' ),
        ];
    }

    // ── Réglages ──────────────────────────────────────────────────────────────

    public static function register_settings(): void {
        // ── Groupe « Paramètres » ─────────────────────────────────────────────
        $settings = [
            'wsl_maps_api_key',              // Clé serveur (Places Details/Geocoding), restreinte par IP
            'wsl_maps_browser_key',          // Clé navigateur (Maps JS + photos), restreinte par referrer
            'wsl_api_language',              // Langue pour l'API (ex "fr")
            'wsl_default_lat',               // Latitude par défaut de la carte
            'wsl_default_lng',               // Longitude par défaut de la carte
            'wsl_default_zoom',              // Zoom par défaut
            'wsl_default_radius',            // Rayon par défaut (km)
            'wsl_map_id',                    // Google Maps Map ID (pour AdvancedMarkerElement)
            'wsl_manager_page_id',           // Page avec shortcode [store_manager_dashboard]
            'wsl_delete_data_on_uninstall',  // Supprimer les données à la désinstallation
        ];

        foreach ( $settings as $opt ) {
            register_setting( self::GROUP_SETTINGS, $opt, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Filtres — valeurs de rayon (page Paramètres)
        register_setting( self::GROUP_SETTINGS, 'wsl_radius_values', [
            'sanitize_callback' => function ( $val ) {
                $parts = array_map( 'intval', explode( ',', $val ) );
                $parts = array_filter( $parts, fn( $v ) => $v > 0 && $v <= 500 );
                $parts = array_unique( $parts );
                sort( $parts );
                return implode( ',', $parts ) ?: '5,10,25,50,100';
            },
        ] );

        // ── Groupe « Style » : Entité ─────────────────────────────────────────
        register_setting( self::GROUP_STYLE, 'wsl_entity_singular', [ 'sanitize_callback' => 'sanitize_text_field' ] );
        register_setting( self::GROUP_STYLE, 'wsl_entity_plural',   [ 'sanitize_callback' => 'sanitize_text_field' ] );

        // ── Groupe « Style » : Marqueurs ──────────────────────────────────────
        register_setting( self::GROUP_STYLE, 'wsl_marker_color',        [ 'sanitize_callback' => 'sanitize_hex_color' ] );
        register_setting( self::GROUP_STYLE, 'wsl_marker_active_color', [ 'sanitize_callback' => 'sanitize_hex_color' ] );
        register_setting( self::GROUP_STYLE, 'wsl_marker_url',          [ 'sanitize_callback' => 'esc_url_raw' ] );
        register_setting( self::GROUP_STYLE, 'wsl_marker_active_url',   [ 'sanitize_callback' => 'esc_url_raw' ] );
        register_setting( self::GROUP_STYLE, 'wsl_marker_width',        [ 'sanitize_callback' => 'absint' ] );
        register_setting( self::GROUP_STYLE, 'wsl_marker_height',       [ 'sanitize_callback' => 'absint' ] );
    }

    // ── Page Style (Entité + Marqueurs) ───────────────────────────────────────

    public static function render_style_page(): void {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'GBP Store Locator — Style', 'gbp-store-locator' ); ?></h1>
            <form method="post" action="options.php">
                <?php settings_fields( self::GROUP_STYLE ); ?>
                <table class="form-table">

                    <!-- ── Entité ─────────────────────────────────────────── -->
                    <tr>
                        <td colspan="2" style="padding-top:8px;padding-bottom:4px">
                            <h2 style="margin:0;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#646970">
                                <?php esc_html_e( 'Entité', 'gbp-store-locator' ); ?>
                            </h2>
                        </td>
                    </tr>

                    <tr>
                        <th><?php esc_html_e( 'Nom de l’entité', 'gbp-store-locator' ); ?></th>
                        <td>
                            <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px">
                                    <?php esc_html_e( 'Singulier', 'gbp-store-locator' ); ?>
                                    <input type="text" name="wsl_entity_singular"
                                        value="<?php echo esc_attr( get_option( 'wsl_entity_singular', 'magasin' ) ); ?>"
                                        class="regular-text" style="width:200px" placeholder="magasin">
                                </label>
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px">
                                    <?php esc_html_e( 'Pluriel', 'gbp-store-locator' ); ?>
                                    <input type="text" name="wsl_entity_plural"
                                        value="<?php echo esc_attr( get_option( 'wsl_entity_plural', 'magasins' ) ); ?>"
                                        class="regular-text" style="width:200px" placeholder="magasins">
                                </label>
                            </div>
                            <p class="description">
                                <?php esc_html_e( 'Exemples : agence / agences, restaurant / restaurants, hôtel / hôtels.', 'gbp-store-locator' ); ?><br>
                                <?php esc_html_e( 'Utilisé dans les messages du store locator (« 3 agences trouvées », « Aucun restaurant trouvé… »).', 'gbp-store-locator' ); ?>
                            </p>
                        </td>
                    </tr>

                    <!-- ── Marqueurs ──────────────────────────────────────── -->
                    <tr>
                        <td colspan="2" style="padding-top:20px;padding-bottom:4px">
                            <h2 style="margin:0;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#646970">
                                <?php esc_html_e( 'Marqueurs', 'gbp-store-locator' ); ?>
                            </h2>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_marker_color"><?php esc_html_e( 'Couleur du marqueur', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="color" id="wsl_marker_color" name="wsl_marker_color"
                                value="<?php echo esc_attr( get_option( 'wsl_marker_color', '#2563eb' ) ); ?>">
                            <p class="description"><?php esc_html_e( 'Couleur du marqueur par défaut (ignorée si une image personnalisée est définie).', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_marker_active_color"><?php esc_html_e( 'Couleur du marqueur actif', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="color" id="wsl_marker_active_color" name="wsl_marker_active_color"
                                value="<?php echo esc_attr( get_option( 'wsl_marker_active_color', '#f59e0b' ) ); ?>">
                            <p class="description"><?php esc_html_e( 'Couleur du marqueur quand un store est sélectionné sur la carte ou la liste.', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><?php esc_html_e( 'Image personnalisée', 'gbp-store-locator' ); ?><br><small style="font-weight:normal"><?php esc_html_e( '(marqueur par défaut)', 'gbp-store-locator' ); ?></small></th>
                        <td>
                            <?php $marker_url = get_option( 'wsl_marker_url', '' ); ?>
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px">
                                <input type="text" id="wsl_marker_url" name="wsl_marker_url"
                                    value="<?php echo esc_url( $marker_url ); ?>"
                                    class="regular-text" placeholder="<?php esc_attr_e( 'https://… ou choisir via la médiathèque', 'gbp-store-locator' ); ?>">
                                <button type="button" id="wsl-pick-marker" class="button">📌 <?php esc_html_e( 'Médiathèque', 'gbp-store-locator' ); ?></button>
                                <button type="button" id="wsl-pick-marker-remove" class="button"
                                    <?php echo $marker_url ? '' : 'style="display:none"'; ?>>✕ <?php esc_html_e( 'Supprimer', 'gbp-store-locator' ); ?></button>
                            </div>
                            <img id="wsl-marker-preview"
                                src="<?php echo esc_url( $marker_url ); ?>"
                                style="max-width:80px;max-height:80px;border:1px solid #ddd;border-radius:4px;padding:4px;background:#f9f9f9;<?php echo $marker_url ? '' : 'display:none'; ?>">
                            <p class="description"><?php esc_html_e( 'SVG ou PNG (fond transparent recommandé). Collez une URL ou utilisez la médiathèque. Laissez vide pour le marqueur SVG coloré.', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><?php esc_html_e( 'Image personnalisée', 'gbp-store-locator' ); ?><br><small style="font-weight:normal"><?php esc_html_e( '(marqueur actif)', 'gbp-store-locator' ); ?></small></th>
                        <td>
                            <?php $marker_active_url = get_option( 'wsl_marker_active_url', '' ); ?>
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px">
                                <input type="text" id="wsl_marker_active_url" name="wsl_marker_active_url"
                                    value="<?php echo esc_url( $marker_active_url ); ?>"
                                    class="regular-text" placeholder="<?php esc_attr_e( 'https://… ou choisir via la médiathèque', 'gbp-store-locator' ); ?>">
                                <button type="button" id="wsl-pick-marker-active" class="button">📌 <?php esc_html_e( 'Médiathèque', 'gbp-store-locator' ); ?></button>
                                <button type="button" id="wsl-pick-marker-active-remove" class="button"
                                    <?php echo $marker_active_url ? '' : 'style="display:none"'; ?>>✕ <?php esc_html_e( 'Supprimer', 'gbp-store-locator' ); ?></button>
                            </div>
                            <img id="wsl-marker-active-preview"
                                src="<?php echo esc_url( $marker_active_url ); ?>"
                                style="max-width:80px;max-height:80px;border:1px solid #ddd;border-radius:4px;padding:4px;background:#f9f9f9;<?php echo $marker_active_url ? '' : 'display:none'; ?>">
                            <p class="description"><?php esc_html_e( 'Affiché lorsqu’un store est sélectionné. Collez une URL ou utilisez la médiathèque. Laissez vide pour la couleur « actif ».', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><?php esc_html_e( 'Taille du marqueur', 'gbp-store-locator' ); ?></th>
                        <td>
                            <label>
                                <?php esc_html_e( 'Largeur :', 'gbp-store-locator' ); ?>
                                <input type="number" name="wsl_marker_width"
                                    value="<?php echo (int) get_option( 'wsl_marker_width', 36 ); ?>"
                                    class="small-text" min="16" max="128"> px
                            </label>
                            &nbsp;&nbsp;
                            <label>
                                <?php esc_html_e( 'Hauteur :', 'gbp-store-locator' ); ?>
                                <input type="number" name="wsl_marker_height"
                                    value="<?php echo (int) get_option( 'wsl_marker_height', 46 ); ?>"
                                    class="small-text" min="16" max="128"> px
                            </label>
                            <p class="description"><?php esc_html_e( 'Dimensions d’affichage du marqueur sur la carte (défaut : 36 × 46 px).', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                </table>

                <?php submit_button( __( 'Enregistrer', 'gbp-store-locator' ) ); ?>
            </form>
        </div>
        <?php
    }

    // ── Page Paramètres ───────────────────────────────────────────────────────

    public static function render_settings_page(): void {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'GBP Store Locator — Paramètres', 'gbp-store-locator' ); ?></h1>
            <form method="post" action="options.php">
                <?php settings_fields( self::GROUP_SETTINGS ); ?>
                <table class="form-table">

                    <tr>
                        <th><label for="wsl_map_id"><?php esc_html_e( 'Map ID', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="text" id="wsl_map_id" name="wsl_map_id"
                                value="<?php echo esc_attr( get_option( 'wsl_map_id', 'DEMO_MAP_ID' ) ); ?>"
                                class="regular-text">
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %s = AdvancedMarkerElement */
                                    esc_html__( 'Requis pour les marqueurs %s.', 'gbp-store-locator' ),
                                    '<strong>AdvancedMarkerElement</strong>'
                                );
                                ?><br>
                                <?php esc_html_e( 'Créer un Map ID : Google Cloud Console → Google Maps Platform → Map management → Create Map ID (type : JavaScript, Raster).', 'gbp-store-locator' ); ?><br>
                                <?php
                                printf(
                                    /* translators: %s = DEMO_MAP_ID */
                                    esc_html__( 'En développement, %s fonctionne mais affiche un filigrane.', 'gbp-store-locator' ),
                                    '<code>DEMO_MAP_ID</code>'
                                );
                                ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_maps_api_key"><?php
                            printf(
                                /* translators: %s = serveur (en gras) */
                                esc_html__( 'Clé Google Maps API — %s', 'gbp-store-locator' ),
                                '<strong>' . esc_html__( 'serveur', 'gbp-store-locator' ) . '</strong>'
                            );
                        ?></label></th>
                        <td>
                            <input type="text" id="wsl_maps_api_key" name="wsl_maps_api_key"
                                value="<?php echo esc_attr( get_option( 'wsl_maps_api_key' ) ); ?>"
                                class="regular-text" autocomplete="off">
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: 1: Places API, 2: Geocoding API */
                                    esc_html__( 'Utilisée pour les appels serveur (%1$s, %2$s).', 'gbp-store-locator' ),
                                    '<strong>Places API</strong>',
                                    '<strong>Geocoding API</strong>'
                                );
                                ?><br>
                                <?php esc_html_e( '⚠️ Les appels serveur PHP ne peuvent pas envoyer de Referer : restreindre cette clé par adresse IP du serveur. Cette clé n’est jamais exposée côté navigateur.', 'gbp-store-locator' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_maps_browser_key"><?php
                            printf(
                                /* translators: %s = navigateur (en gras) */
                                esc_html__( 'Clé Google Maps API — %s', 'gbp-store-locator' ),
                                '<strong>' . esc_html__( 'navigateur', 'gbp-store-locator' ) . '</strong>'
                            );
                        ?></label></th>
                        <td>
                            <input type="text" id="wsl_maps_browser_key" name="wsl_maps_browser_key"
                                value="<?php echo esc_attr( get_option( 'wsl_maps_browser_key' ) ); ?>"
                                class="regular-text" autocomplete="off">
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: 1: Maps JavaScript API, 2: Places API */
                                    esc_html__( 'Exposée dans le HTML (script %1$s et URLs de photos). Activer aussi %2$s pour l’autocomplétion.', 'gbp-store-locator' ),
                                    '<strong>Maps JavaScript API</strong>',
                                    '<strong>Places API</strong>'
                                );
                                ?><br>
                                <?php esc_html_e( '🔒 Restreindre cette clé par referrer HTTP (votre domaine) pour éviter tout détournement.', 'gbp-store-locator' ); ?>
                                <br><?php esc_html_e( 'Laissez vide pour réutiliser la clé serveur ci-dessus (déconseillé en production).', 'gbp-store-locator' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_api_language"><?php esc_html_e( 'Langue de l’API', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="text" id="wsl_api_language" name="wsl_api_language"
                                value="<?php echo esc_attr( get_option( 'wsl_api_language', 'fr' ) ); ?>"
                                class="small-text">
                            <p class="description"><?php esc_html_e( 'Code de langue pour les réponses Places API. Ex : fr, en, de.', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><?php esc_html_e( 'Centre de carte par défaut', 'gbp-store-locator' ); ?></th>
                        <td>
                            <input type="text" name="wsl_default_lat"
                                value="<?php echo esc_attr( get_option( 'wsl_default_lat', '46.603354' ) ); ?>"
                                class="regular-text" style="width:170px" placeholder="<?php esc_attr_e( 'Latitude', 'gbp-store-locator' ); ?>">
                            &nbsp;
                            <input type="text" name="wsl_default_lng"
                                value="<?php echo esc_attr( get_option( 'wsl_default_lng', '1.888334' ) ); ?>"
                                class="regular-text" style="width:170px" placeholder="<?php esc_attr_e( 'Longitude', 'gbp-store-locator' ); ?>">
                            <p class="description"><?php esc_html_e( 'Coordonnées GPS du centre par défaut de la carte (défaut : centre de la France).', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_default_zoom"><?php esc_html_e( 'Zoom par défaut', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="number" id="wsl_default_zoom" name="wsl_default_zoom"
                                value="<?php echo esc_attr( get_option( 'wsl_default_zoom', '6' ) ); ?>"
                                class="small-text" min="1" max="20">
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_default_radius"><?php esc_html_e( 'Rayon de recherche par défaut (km)', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="number" id="wsl_default_radius" name="wsl_default_radius"
                                value="<?php echo esc_attr( get_option( 'wsl_default_radius', '25' ) ); ?>"
                                class="small-text" min="1" max="500">
                            <p class="description"><?php esc_html_e( 'Doit correspondre à l’une des valeurs ci-dessous.', 'gbp-store-locator' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_radius_values"><?php esc_html_e( 'Valeurs de rayon disponibles', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <input type="text" id="wsl_radius_values" name="wsl_radius_values"
                                value="<?php echo esc_attr( get_option( 'wsl_radius_values', '5,10,25,50,100' ) ); ?>"
                                class="regular-text" placeholder="5,10,25,50,100">
                            <p class="description">
                                <?php esc_html_e( 'Valeurs entières en km, séparées par des virgules.', 'gbp-store-locator' ); ?><br>
                                <?php
                                printf(
                                    /* translators: %s = exemple de valeurs */
                                    esc_html__( 'Exemple : %s — triées et dédoublonnées automatiquement.', 'gbp-store-locator' ),
                                    '<code>10,25,50,100</code>'
                                );
                                ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="wsl_manager_page_id"><?php esc_html_e( 'Page tableau de bord manager', 'gbp-store-locator' ); ?></label></th>
                        <td>
                            <?php
                            wp_dropdown_pages( [
                                'name'              => 'wsl_manager_page_id',
                                'id'                => 'wsl_manager_page_id',
                                'selected'          => (int) get_option( 'wsl_manager_page_id' ),
                                'show_option_none'  => esc_html__( '— Sélectionner —', 'gbp-store-locator' ),
                                'option_none_value' => '0',
                            ] );
                            ?>
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %s = shortcode */
                                    esc_html__( 'Page contenant le shortcode %s.', 'gbp-store-locator' ),
                                    '<code>[store_manager_dashboard]</code>'
                                );
                                ?>
                            </p>
                        </td>
                    </tr>

                    <!-- ── Désinstallation ─────────────────────────────────── -->
                    <tr>
                        <th><?php esc_html_e( 'Désinstallation', 'gbp-store-locator' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="wsl_delete_data_on_uninstall" value="1"
                                    <?php checked( get_option( 'wsl_delete_data_on_uninstall' ), '1' ); ?>>
                                <strong><?php esc_html_e( 'Supprimer toutes les données lors de la désinstallation du plugin', 'gbp-store-locator' ); ?></strong>
                            </label>
                            <p class="description" style="color:#b91c1c">
                                <?php esc_html_e( '⚠️ Si cette case est cochée, la suppression du plugin effacera définitivement tous les stores, leurs meta et les réglages. Action irréversible.', 'gbp-store-locator' ); ?><br>
                                <?php esc_html_e( 'Par défaut (décoché), les données sont conservées — comportement WordPress standard.', 'gbp-store-locator' ); ?>
                            </p>
                        </td>
                    </tr>

                </table>

                <?php submit_button( __( 'Enregistrer', 'gbp-store-locator' ) ); ?>
            </form>
        </div>
        <?php
    }

    // ── Page Bienvenue / Onboarding ───────────────────────────────────────────

    public static function render_welcome_page(): void {
        // État courant pour cocher les étapes déjà réalisées.
        $counts      = wp_count_posts( 'store' );
        $store_count = (int) ( $counts->publish ?? 0 ) + (int) ( $counts->draft ?? 0 ) + (int) ( $counts->pending ?? 0 );
        $has_keys    = (bool) ( get_option( 'wsl_maps_browser_key' ) || get_option( 'wsl_maps_api_key' ) );

        $url_settings = admin_url( 'admin.php?page=' . self::PAGE_SETTINGS );
        $url_style    = admin_url( 'admin.php?page=' . self::PAGE_STYLE );
        $url_new      = admin_url( 'post-new.php?post_type=store' );

        // num, titre, description, libellé du bouton, URL, état (null = pas de coche).
        $steps = [
            [
                '1',
                __( 'Configurer les clés Google Maps', 'gbp-store-locator' ),
                __( 'Renseignez vos clés API (serveur et navigateur) et le Map ID pour activer la carte et la synchronisation.', 'gbp-store-locator' ),
                __( 'Ouvrir les paramètres', 'gbp-store-locator' ),
                $url_settings,
                $has_keys,
            ],
            [
                '2',
                __( 'Créer votre premier store', 'gbp-store-locator' ),
                __( 'Ajoutez un store, collez son Place ID Google puis synchronisez : adresse, horaires et avis sont récupérés automatiquement.', 'gbp-store-locator' ),
                __( 'Ajouter un store', 'gbp-store-locator' ),
                $url_new,
                $store_count > 0,
            ],
            [
                '3',
                __( 'Personnaliser l’apparence', 'gbp-store-locator' ),
                __( 'Définissez le nom de l’entité (magasin, agence, restaurant…) et l’aspect des marqueurs de la carte.', 'gbp-store-locator' ),
                __( 'Ouvrir le Style', 'gbp-store-locator' ),
                $url_style,
                null,
            ],
            [
                '4',
                __( 'Afficher le store locator', 'gbp-store-locator' ),
                sprintf(
                    /* translators: %s = shortcode [store_locator] */
                    __( 'Collez le shortcode %s dans n’importe quelle page pour afficher la carte et la recherche.', 'gbp-store-locator' ),
                    '<code>[store_locator]</code>'
                ),
                '',
                '',
                null,
            ],
        ];
        ?>
        <div class="wrap">
            <h1 style="display:flex;align-items:center;gap:10px">
                <span class="dashicons dashicons-location-alt" style="font-size:30px;width:30px;height:30px;color:#2563eb"></span>
                <?php esc_html_e( 'Bienvenue dans GBP Store Locator', 'gbp-store-locator' ); ?>
            </h1>
            <p style="font-size:14px;max-width:760px;color:#3c434a">
                <?php esc_html_e( 'Merci d’avoir installé le plugin ! Suivez ces quelques étapes pour mettre en ligne votre annuaire de points de vente synchronisé avec Google Business Profile.', 'gbp-store-locator' ); ?>
            </p>

            <div style="display:flex;flex-direction:column;gap:14px;max-width:760px;margin-top:20px">
                <?php foreach ( $steps as [ $num, $title, $desc, $btn_label, $btn_url, $done ] ) : ?>
                <div style="display:flex;gap:16px;align-items:flex-start;background:#fff;border:1px solid #dcdcde;border-left:4px solid <?php echo $done ? '#46b450' : '#2563eb'; ?>;border-radius:6px;padding:18px 20px;box-shadow:0 1px 1px rgba(0,0,0,.04)">
                    <div style="flex:0 0 auto;width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:15px;<?php echo $done ? 'background:#46b450;color:#fff' : 'background:#eef2ff;color:#2563eb'; ?>">
                        <?php echo $done ? '✓' : esc_html( $num ); ?>
                    </div>
                    <div style="flex:1 1 auto">
                        <h2 style="margin:0 0 4px;font-size:15px;display:flex;align-items:center;gap:8px">
                            <?php echo esc_html( $title ); ?>
                            <?php if ( $done ) : ?>
                                <span style="font-size:11px;font-weight:600;color:#46b450;text-transform:uppercase;letter-spacing:.04em"><?php esc_html_e( 'Fait', 'gbp-store-locator' ); ?></span>
                            <?php endif; ?>
                        </h2>
                        <p style="margin:0 0 10px;color:#50575e">
                            <?php echo wp_kses( $desc, [ 'code' => [] ] ); ?>
                        </p>
                        <?php if ( $btn_url ) : ?>
                            <a href="<?php echo esc_url( $btn_url ); ?>" class="button button-primary">
                                <?php echo esc_html( $btn_label ); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <p style="margin-top:24px;max-width:760px;color:#646970">
                <?php
                printf(
                    /* translators: %s = lien vers la liste des stores */
                    esc_html__( 'Vous pouvez revenir à tout moment à la %s pour gérer vos points de vente.', 'gbp-store-locator' ),
                    '<a href="' . esc_url( admin_url( 'edit.php?post_type=store' ) ) . '">' . esc_html__( 'liste des stores', 'gbp-store-locator' ) . '</a>'
                );
                ?>
            </p>
        </div>
        <?php
    }

    // ── Page Synchronisation ──────────────────────────────────────────────────

    public static function render_sync_page(): void {
        $posts = get_posts( [
            'post_type'      => 'store',
            'post_status'    => [ 'publish', 'draft' ],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );

        if ( isset( $_GET['synced'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple affichage d'un message, sans traitement de données.
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Synchronisation terminée.', 'gbp-store-locator' ) . '</p></div>';
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'GBP Store Locator — Synchronisation', 'gbp-store-locator' ); ?></h1>
            <p><?php esc_html_e( 'Synchronisez les informations de vos stores depuis Google Business Profile (Places API).', 'gbp-store-locator' ); ?></p>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="wsl_sync_all">
                <?php wp_nonce_field( 'wsl_sync_all' ); ?>
                <?php submit_button( __( '▶ Synchroniser tous les stores maintenant', 'gbp-store-locator' ), 'primary', 'submit', false ); ?>
            </form>

            <p>
                <?php
                printf(
                    /* translators: %s = date de la prochaine synchronisation */
                    esc_html__( 'Prochaine synchronisation automatique : %s', 'gbp-store-locator' ),
                    '<strong>' . esc_html( WSL_Cron::next_run() ) . '</strong>'
                );
                ?>
            </p>

            <br>

            <?php if ( empty( $posts ) ) : ?>
                <p>
                    <?php
                    printf(
                        /* translators: %s = lien « Créer un store » */
                        esc_html__( 'Aucun store créé. %s.', 'gbp-store-locator' ),
                        '<a href="' . esc_url( admin_url( 'post-new.php?post_type=store' ) ) . '">' . esc_html__( 'Créer un store', 'gbp-store-locator' ) . '</a>'
                    );
                    ?>
                </p>
            <?php else : ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Store', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Référence', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Place ID', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Dernière sync', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Statut', 'gbp-store-locator' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'gbp-store-locator' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $posts as $post ) :
                    $place_id   = get_post_meta( $post->ID, '_wsl_place_id', true );
                    $reference  = get_post_meta( $post->ID, '_wsl_reference', true );
                    $status     = get_post_meta( $post->ID, '_wsl_sync_status', true );
                    $message    = get_post_meta( $post->ID, '_wsl_sync_message', true );
                    $last_sync  = get_post_meta( $post->ID, '_wsl_last_sync', true );
                    ?>
                    <tr>
                        <td>
                            <a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>">
                                <?php echo esc_html( $post->post_title ); ?>
                            </a>
                        </td>
                        <td>
                            <?php if ( $reference ) : ?>
                                <code><?php echo esc_html( $reference ); ?></code>
                            <?php else : ?>
                                <em style="color:#999">—</em>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ( $place_id ) : ?>
                                <code><?php echo esc_html( $place_id ); ?></code>
                            <?php else : ?>
                                <em style="color:#999"><?php esc_html_e( 'Non configuré', 'gbp-store-locator' ); ?></em>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $last_sync ? esc_html( wp_date( 'd/m/Y H:i', strtotime( $last_sync ) ) ) : '—'; ?></td>
                        <td>
                            <?php
                            $status_map = [
                                'success' => '<span style="color:green">✅ ' . esc_html__( 'OK', 'gbp-store-locator' ) . '</span>',
                                'error'   => '<span style="color:red">❌ ' . esc_html__( 'Erreur', 'gbp-store-locator' ) . '</span>',
                                'pending' => '<span style="color:orange">⏳ ' . esc_html__( 'En attente', 'gbp-store-locator' ) . '</span>',
                            ];
                            echo wp_kses_post( $status_map[ $status ] ?? '<span style="color:#999">—</span>' );
                            if ( $status === 'error' && $message ) {
                                echo '<br><small>' . esc_html( $message ) . '</small>';
                            }
                            ?>
                        </td>
                        <td>
                            <?php if ( $place_id ) : ?>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                                <input type="hidden" name="action" value="wsl_sync_one">
                                <input type="hidden" name="post_id" value="<?php echo (int) $post->ID; ?>">
                                <?php wp_nonce_field( 'wsl_sync_one_' . $post->ID ); ?>
                                <button type="submit" class="button button-small">↻ <?php esc_html_e( 'Sync', 'gbp-store-locator' ); ?></button>
                            </form>
                            <?php endif; ?>
                            <a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>" class="button button-small">✏️ <?php esc_html_e( 'Modifier', 'gbp-store-locator' ); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
    }

    // ── Handlers POST ─────────────────────────────────────────────────────────

    public static function handle_sync_all(): void {
        check_admin_referer( 'wsl_sync_all' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accès refusé.', 'gbp-store-locator' ) );

        WSL_GMB_Sync::sync_all();

        wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE_SYNC, 'synced' => '1' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function handle_sync_one(): void {
        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        check_admin_referer( 'wsl_sync_one_' . $post_id );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accès refusé.', 'gbp-store-locator' ) );

        $place_id = get_post_meta( $post_id, '_wsl_place_id', true );
        if ( $place_id ) {
            WSL_GMB_Sync::sync_post( $post_id, $place_id );
        }

        wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE_SYNC, 'synced' => '1' ], admin_url( 'admin.php' ) ) );
        exit;
    }
}
