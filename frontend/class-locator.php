<?php
/**
 * WSL_Locator
 *
 * Shortcode [store_locator] — affiche le store locator complet.
 *
 * Attributs du shortcode :
 *   height   (int)    hauteur de la carte en px (défaut : 500)
 *   radius   (int)    rayon par défaut en km (défaut : option wsl_default_radius ou 25)
 *   service  (string) pré-filtrer sur un service (slug de taxonomie)
 *   show_list (bool)  afficher la liste à côté de la carte (défaut : true)
 *
 * Shortcode [store_card id="42"] — carte d'un seul magasin embeddable.
 */

defined( 'ABSPATH' ) || exit;

class WSL_Locator {

    public static function init(): void {
        add_shortcode( 'store_locator', [ __CLASS__, 'render_locator' ] );
        add_shortcode( 'store_card',   [ __CLASS__, 'render_card' ] );
        add_shortcode( 'store_page',   [ __CLASS__, 'render_page' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
    }

    // ── Enqueue des assets ────────────────────────────────────────────────────

    public static function enqueue(): void {
        global $post;

        // Charge uniquement si le shortcode est présent sur la page
        if ( ! is_a( $post, 'WP_Post' ) ) return;

        $has_locator = has_shortcode( $post->post_content, 'store_locator' )
                    || has_shortcode( $post->post_content, 'store_card' )
                    || has_shortcode( $post->post_content, 'store_page' )
                    || is_singular( 'store' );

        if ( ! $has_locator ) return;

        // Clé NAVIGATEUR : restreinte par referrer HTTP côté Google Cloud.
        // Distincte de la clé serveur (wsl_maps_api_key, restreinte par IP) afin de
        // ne pas exposer cette dernière dans le HTML. Repli sur la clé serveur si
        // aucune clé navigateur n'est configurée (rétrocompatibilité).
        $browser_key = WSL_GMB_API::browser_key();

        // MarkerClusterer — chargé en synchrone avant notre script.
        // Embarqué localement (@googlemaps/markerclusterer 2.5.3) : le dépôt
        // WordPress.org interdit le chargement de scripts depuis un CDN tiers.
        wp_enqueue_script(
            'marker-clusterer',
            WSL_PLUGIN_URL . 'assets/js/markerclusterer.min.js',
            [],
            '2.5.3',
            true
        );

        // Notre JS principal — chargé en synchrone (pas de defer/async)
        // Doit s'exécuter AVANT que Google Maps appelle le callback wslInitMap
        wp_enqueue_script(
            'wsl-store-locator',
            WSL_PLUGIN_URL . 'assets/js/store-locator.js',
            [ 'marker-clusterer' ],
            WSL_VERSION,
            true
        );

        // Google Maps JS API — chargé en async APRÈS nos scripts
        // loading=async : recommandé par Google (évite le warning de performance)
        // callback=wslInitMap : appelé une fois Maps prêt ; wslInitMap est déjà défini
        wp_enqueue_script(
            'google-maps',
            'https://maps.googleapis.com/maps/api/js?key=' . urlencode( $browser_key ) . '&libraries=places,marker&callback=wslInitMap&loading=async',
            [ 'wsl-store-locator' ], // garantit que notre script s'exécute en premier
            null,
            true
        );

        // Ajoute l'attribut async sur la balise Google Maps
        add_filter( 'script_loader_tag', function ( string $tag, string $handle ) : string {
            if ( $handle === 'google-maps' ) {
                $tag = str_replace( ' src=', ' async src=', $tag );
            }
            return $tag;
        }, 10, 2 );

        // Configuration passée au JS
        wp_localize_script( 'wsl-store-locator', 'wslConfig', [
            'restUrl'       => rest_url( 'wsl/v1/stores' ),
            'nonce'         => wp_create_nonce( 'wp_rest' ),
            'defaultLat'    => (float) get_option( 'wsl_default_lat', 46.603354 ),
            'defaultLng'    => (float) get_option( 'wsl_default_lng', 1.888334 ),
            'defaultZoom'   => (int) get_option( 'wsl_default_zoom', 6 ),
            'defaultRadius' => (int) get_option( 'wsl_default_radius', 25 ),
            'mapId'         => get_option( 'wsl_map_id', 'DEMO_MAP_ID' ),
            'markerIcon'        => get_option( 'wsl_marker_url', '' ),
            'markerActive'      => get_option( 'wsl_marker_active_url', '' ),
            'markerColor'       => sanitize_hex_color( get_option( 'wsl_marker_color', '#2563eb' ) ) ?: '#2563eb',
            'markerActiveColor' => sanitize_hex_color( get_option( 'wsl_marker_active_color', '#f59e0b' ) ) ?: '#f59e0b',
            'markerWidth'       => (int) get_option( 'wsl_marker_width', 36 ) ?: 36,
            'markerHeight'      => (int) get_option( 'wsl_marker_height', 46 ) ?: 46,
            'i18n'          => [
                'open'              => __( 'Ouvert', 'gbp-store-locator' ),
                'closed'            => __( 'Fermé', 'gbp-store-locator' ),
                'km'                => __( 'km', 'gbp-store-locator' ),
                'noResults'         => sprintf(
                    /* translators: %s = nom de l'entité au singulier (ex : magasin) */
                    __( 'Aucun %s trouvé dans ce rayon.', 'gbp-store-locator' ),
                    get_option( 'wsl_entity_singular', 'magasin' )
                ),
                'entitySingular'    => get_option( 'wsl_entity_singular', 'magasin' ),
                'entityPlural'      => get_option( 'wsl_entity_plural',   'magasins' ),
                /* translators: {count} = nombre de résultats, {entity} = entité au singulier. Conservez les deux marqueurs {count} et {entity}. */
                'resultsSingular'   => __( '{count} {entity} trouvé', 'gbp-store-locator' ),
                /* translators: {count} = nombre de résultats, {entity} = entité au pluriel. Conservez les deux marqueurs {count} et {entity}. */
                'resultsPlural'     => __( '{count} {entity} trouvés', 'gbp-store-locator' ),
                'loading'           => __( 'Chargement…', 'gbp-store-locator' ),
                'directions'        => __( 'Itinéraire', 'gbp-store-locator' ),
                'website'           => __( 'Site web', 'gbp-store-locator' ),
                'phone'             => __( 'Téléphone', 'gbp-store-locator' ),
                'openNow'           => __( 'Ouvert maintenant', 'gbp-store-locator' ),
                'radius'            => __( 'Rayon', 'gbp-store-locator' ),
                'searchPlaceholder' => __( 'Adresse, ville…', 'gbp-store-locator' ),
                'geolocate'         => __( 'Me localiser', 'gbp-store-locator' ),
                'viewStore'         => __( 'Voir la fiche', 'gbp-store-locator' ),
                'reviewsLabel'      => __( 'avis', 'gbp-store-locator' ),
                'geolocationUnsupported' => __( 'Géolocalisation non supportée par votre navigateur.', 'gbp-store-locator' ),
            ],
        ] );

        // CSS
        wp_enqueue_style(
            'wsl-store-locator',
            WSL_PLUGIN_URL . 'assets/css/store-locator.css',
            [],
            WSL_VERSION
        );
    }

    // ── Shortcode [store_locator] ─────────────────────────────────────────────

    public static function render_locator( array $atts ): string {
        $atts = shortcode_atts( [
            'height'        => 500,
            'radius'        => get_option( 'wsl_default_radius', 25 ),
            'service'       => '',
            'show_list'     => 'true',
            'list_position' => 'left',
            'show_radius'   => 'true',
            'show_services' => 'true',
            'show_open_now' => 'true',
        ], $atts, 'store_locator' );

        $height        = (int) $atts['height'];
        $radius        = (int) $atts['radius'];
        $service       = sanitize_text_field( $atts['service'] );
        $show_list     = $atts['show_list']     !== 'false';
        $list_position = in_array( $atts['list_position'], [ 'left', 'right' ], true )
                         ? $atts['list_position'] : 'left';
        $show_radius   = $atts['show_radius']   !== 'false';
        $show_services = $atts['show_services'] !== 'false';
        $show_open_now = $atts['show_open_now'] !== 'false';

        // Valeurs de rayon configurables (option admin, séparées par des virgules)
        $radius_values = self::get_radius_values();

        // S'assurer que le rayon par défaut figure dans la liste
        if ( ! in_array( $radius, $radius_values, true ) ) {
            $radius_values[] = $radius;
            sort( $radius_values );
        }

        // Récupère les services pour les filtres
        $services = get_terms( [
            'taxonomy'   => 'store_service',
            'hide_empty' => true,
        ] );

        ob_start();
        include WSL_PLUGIN_DIR . 'templates/locator.php';
        return ob_get_clean();
    }

    /**
     * Retourne les valeurs de rayon configurées en admin sous forme de tableau d'entiers.
     * Défaut : [5, 10, 25, 50, 100].
     *
     * @return int[]
     */
    public static function get_radius_values(): array {
        $raw    = get_option( 'wsl_radius_values', '5,10,25,50,100' );
        $values = array_map( 'intval', explode( ',', $raw ) );
        $values = array_filter( $values, fn( $v ) => $v > 0 );
        $values = array_unique( $values );
        sort( $values );
        return array_values( $values ) ?: [ 5, 10, 25, 50, 100 ];
    }

    // ── Shortcode [store_card id="42"] ────────────────────────────────────────

    /**
     * Carte compacte d'un magasin, intégrable n'importe où.
     *
     * Attributs :
     *   id            (int)   ID du magasin (obligatoire)
     *   show_photo    (bool)  Afficher la photo       — défaut : true
     *   show_contact  (bool)  Afficher tél + site web — défaut : true
     *   show_hours    (bool)  Afficher les horaires du jour — défaut : true
     *   show_services (bool)  Afficher les tags de service — défaut : false
     */
    public static function render_card( array $atts ): string {
        $atts = shortcode_atts( [
            'id'           => 0,
            'show_photo'   => 'true',
            'show_contact' => 'true',
            'show_hours'   => 'true',
            'show_services'=> 'false',
        ], $atts, 'store_card' );

        $post = get_post( (int) $atts['id'] );
        if ( ! $post || $post->post_type !== 'store' ) {
            return '<p>' . esc_html__( 'Store introuvable.', 'gbp-store-locator' ) . '</p>';
        }

        $show_photo    = $atts['show_photo']    !== 'false';
        $show_contact  = $atts['show_contact']  !== 'false';
        $show_hours    = $atts['show_hours']    !== 'false';
        $show_services = $atts['show_services'] !== 'false';

        $id         = $post->ID;
        $hours_json = get_post_meta( $id, '_wsl_business_hours', true );
        $is_open    = WSL_REST_API::is_open_now( $hours_json );
        $hours      = json_decode( $hours_json, true ) ?: [];
        $today      = WSL_REST_API::today_hours_string( $hours );
        $photo_ref  = get_post_meta( $id, '_wsl_photo_reference', true );
        $phone      = get_post_meta( $id, '_wsl_phone', true );
        $website    = get_post_meta( $id, '_wsl_website', true );
        $lat        = get_post_meta( $id, '_wsl_lat', true );
        $lng        = get_post_meta( $id, '_wsl_lng', true );
        $services   = get_the_terms( $id, 'store_service' ) ?: [];

        ob_start();
        ?>
        <div class="wsl-card wsl-card--embed">

            <?php if ( $show_photo ) : ?>
                <?php if ( $photo_ref ) : ?>
                    <div class="wsl-card__photo" style="background-image:url('<?php echo esc_url( WSL_GMB_API::photo_url( $photo_ref, 600 ) ); ?>')"></div>
                <?php elseif ( has_post_thumbnail( $id ) ) : ?>
                    <div class="wsl-card__photo" style="background-image:url('<?php echo esc_url( get_the_post_thumbnail_url( $id, 'medium' ) ); ?>')"></div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="wsl-card__body">
                <h3 class="wsl-card__title">
                    <a href="<?php echo esc_url( get_permalink( $id ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a>
                </h3>

                <span class="wsl-badge wsl-badge--<?php echo $is_open ? 'open' : 'closed'; ?>">
                    <?php echo $is_open ? esc_html__( 'Ouvert', 'gbp-store-locator' ) : esc_html__( 'Fermé', 'gbp-store-locator' ); ?>
                </span>
                <?php if ( $show_hours && $today ) : ?>
                    <span class="wsl-card__today-hours"><?php echo esc_html( $today ); ?></span>
                <?php endif; ?>

                <p class="wsl-card__address">
                    <?php echo esc_html( get_post_meta( $id, '_wsl_address_street', true ) ); ?>,
                    <?php echo esc_html( trim( get_post_meta( $id, '_wsl_address_zip', true ) . ' ' . get_post_meta( $id, '_wsl_address_city', true ) ) ); ?>
                </p>

                <?php if ( $show_contact && $phone ) : ?>
                    <p class="wsl-card__phone">
                        <a href="tel:<?php echo esc_attr( preg_replace( '/\s+/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a>
                    </p>
                <?php endif; ?>

                <?php if ( $show_services && $services ) : ?>
                <div class="wsl-card__services">
                    <?php foreach ( $services as $term ) : ?>
                        <span class="wsl-tag"><?php echo esc_html( $term->name ); ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="wsl-card__actions">
                    <a href="<?php echo esc_url( get_permalink( $id ) ); ?>" class="wsl-btn"><?php esc_html_e( 'Voir la fiche', 'gbp-store-locator' ); ?></a>
                    <?php if ( $show_contact && $website ) : ?>
                        <a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener" class="wsl-btn wsl-btn--secondary">
                            🌐 <?php esc_html_e( 'Site web', 'gbp-store-locator' ); ?>
                        </a>
                    <?php endif; ?>
                    <?php if ( $lat && $lng ) : ?>
                        <a href="https://www.google.com/maps/dir/?api=1&destination=<?php echo esc_attr( $lat ); ?>,<?php echo esc_attr( $lng ); ?>"
                           target="_blank" rel="noopener" class="wsl-btn wsl-btn--secondary">
                            🗺 <?php esc_html_e( 'Itinéraire', 'gbp-store-locator' ); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // ── Shortcode [store_page id="42"] ────────────────────────────────────────

    /**
     * Rendu complet d'une fiche magasin, intégrable sur n'importe quelle page.
     *
     * Attributs :
     *   id            (int)    ID du magasin (0 = post courant si c'est un store)
     *   layout        (string) default | compact | fullwidth
     *                          Par défaut : valeur de la meta box du magasin ou "default"
     *   show_photo    (bool)   Afficher la photo hero
     *   show_contact  (bool)   Afficher les boutons contact / itinéraire
     *   show_hours    (bool)   Afficher le tableau des horaires
     *   show_map      (bool)   Afficher la mini-carte
     *   show_services (bool)   Afficher les tags de service
     *   show_reviews  (bool)   Afficher les avis Google
     *   show_content  (bool)   Afficher le contenu éditeur (blocs Gutenberg, …)
     *
     * Exemple :
     *   [store_page id="42" layout="compact" show_reviews="false"]
     */
    public static function render_page( array $atts ): string {
        $atts = shortcode_atts( [
            'id'           => 0,
            'layout'       => '',
            'show_photo'   => '',
            'show_contact' => '',
            'show_hours'   => '',
            'show_map'     => '',
            'show_services'=> '',
            'show_reviews' => '',
            'show_content' => '',
        ], $atts, 'store_page' );

        $id = (int) $atts['id'];
        if ( ! $id ) {
            global $post;
            if ( $post && $post->post_type === 'store' ) {
                $id = $post->ID;
            }
        }
        if ( ! $id ) return '';

        // Construit les opts : seuls les attributs explicitement passés surchargent
        $opts = [];
        if ( $atts['layout'] !== '' ) {
            $opts['layout'] = sanitize_key( $atts['layout'] );
        }
        foreach ( [ 'show_photo', 'show_contact', 'show_hours', 'show_map', 'show_services', 'show_reviews', 'show_content' ] as $key ) {
            if ( $atts[ $key ] !== '' ) {
                $opts[ $key ] = $atts[ $key ] !== 'false';
            }
        }

        return WSL_Single::render_store( $id, $opts );
    }
}
