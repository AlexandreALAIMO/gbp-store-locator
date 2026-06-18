<?php
/**
 * WSL_REST_API
 *
 * Endpoint REST WordPress pour les requêtes AJAX de la carte.
 *
 * GET /wp-json/wsl/v1/stores
 * Paramètres :
 *   lat      (float)  latitude du centre de recherche
 *   lng      (float)  longitude du centre de recherche
 *   radius   (int)    rayon en km (défaut : 25, max : 200)
 *   open_now (bool)   1 pour filtrer sur les magasins ouverts maintenant
 *   service  (string) slug de taxonomie store_service
 *   limit    (int)    nombre max de résultats (défaut : 50, max : 200)
 *
 * Réponse JSON :
 * [
 *   {
 *     "id": 42,
 *     "title": "Ma Boulangerie",
 *     "permalink": "https://...",
 *     "excerpt": "...",
 *     "thumbnail": "https://...",
 *     "address": { "street": "...", "city": "...", "zip": "...", "country": "..." },
 *     "lat": 48.8698,
 *     "lng": 2.3309,
 *     "phone": "01 23 45 67 89",
 *     "website": "https://...",
 *     "business_hours": [...],
 *     "is_open": true,
 *     "today_hours": "09:00 – 19:00",
 *     "rating": 4.5,
 *     "review_count": 127,
 *     "distance": 1.2,
 *     "services": [{"slug":"wifi","name":"WiFi"}, ...]
 *   }
 * ]
 *
 * GET /wp-json/wsl/v1/stores/<id>
 * Retourne un seul magasin avec ses avis complets.
 */

defined( 'ABSPATH' ) || exit;

class WSL_REST_API {

    const NAMESPACE = 'wsl/v1';

    public static function init(): void {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );

        // Invalide le cache de la liste "sans centre" dès qu'un magasin change.
        add_action( 'save_post_store',    [ __CLASS__, 'bump_cache_buster' ] );
        add_action( 'before_delete_post', [ __CLASS__, 'bump_cache_buster' ] );
    }

    // ── Cache ─────────────────────────────────────────────────────────────────

    /** Jeton de version du cache, incrémenté à chaque modification de magasin. */
    public static function cache_buster(): int {
        return (int) get_option( 'wsl_stores_cache_buster', 1 );
    }

    public static function bump_cache_buster( int $post_id = 0 ): void {
        // before_delete_post est global : on ignore les autres types de contenu.
        if ( $post_id && get_post_type( $post_id ) !== 'store' ) {
            return;
        }
        update_option( 'wsl_stores_cache_buster', self::cache_buster() + 1, false );
    }

    public static function register_routes(): void {
        register_rest_route( self::NAMESPACE, '/stores', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_stores' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'lat'      => [ 'type' => 'number', 'required' => false ],
                'lng'      => [ 'type' => 'number', 'required' => false ],
                'radius'   => [ 'type' => 'integer', 'default' => 25, 'minimum' => 1, 'maximum' => 200 ],
                'open_now' => [ 'type' => 'boolean', 'default' => false ],
                'service'  => [ 'type' => 'string', 'default' => '' ],
                'limit'    => [ 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200 ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/stores/(?P<id>[\d]+)', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_store' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [ 'type' => 'integer', 'required' => true ],
            ],
        ] );
    }

    // ── Liste des magasins ────────────────────────────────────────────────────

    public static function get_stores( WP_REST_Request $request ): WP_REST_Response {
        $lat      = $request->get_param( 'lat' );
        $lng      = $request->get_param( 'lng' );
        $radius   = (int) $request->get_param( 'radius' );
        $open_now = (bool) $request->get_param( 'open_now' );
        $service  = sanitize_text_field( $request->get_param( 'service' ) );
        $limit    = (int) $request->get_param( 'limit' );

        $has_center = ( $lat !== null && $lng !== null );

        // Cache uniquement la requête "sans centre" (chargement initial, identique
        // pour tous les visiteurs et la plus lourde). Les requêtes géolocalisées
        // varient par utilisateur → non cachées.
        $cache_key = null;
        if ( ! $has_center ) {
            $cache_key = 'wsl_stores_' . self::cache_buster() . '_' . md5( wp_json_encode( [ $open_now, $service, $limit ] ) );
            $cached    = get_transient( $cache_key );
            if ( is_array( $cached ) ) {
                return new WP_REST_Response( $cached, 200 );
            }
        }

        // Plafond dur du nombre de magasins chargés en mémoire (anti-DoS).
        $max_stores = (int) apply_filters( 'wsl_max_stores', 1000 );

        $meta_query = [ 'relation' => 'AND' ];

        if ( $has_center ) {
            // Pré-filtrage SQL par bounding box : évite de charger TOUS les magasins
            // puis de calculer Haversine sur l'ensemble. Le filtre Haversine plus bas
            // affine ensuite (les coins de la box dépassent le rayon réel).
            $lat_delta = $radius / 111.045; // ~ km par degré de latitude
            $cos       = cos( deg2rad( (float) $lat ) );
            $lng_delta = $radius / ( 111.045 * ( abs( $cos ) > 1e-6 ? abs( $cos ) : 1e-6 ) );

            $meta_query[] = [
                'key'     => '_wsl_lat',
                'value'   => [ (float) $lat - $lat_delta, (float) $lat + $lat_delta ],
                'type'    => 'DECIMAL(10,6)',
                'compare' => 'BETWEEN',
            ];
            $meta_query[] = [
                'key'     => '_wsl_lng',
                'value'   => [ (float) $lng - $lng_delta, (float) $lng + $lng_delta ],
                'type'    => 'DECIMAL(10,6)',
                'compare' => 'BETWEEN',
            ];
        } else {
            $meta_query[] = [ 'key' => '_wsl_lat', 'compare' => 'EXISTS' ];
            $meta_query[] = [ 'key' => '_wsl_lng', 'compare' => 'EXISTS' ];
        }

        $query_args = [
            'post_type'      => 'store',
            'post_status'    => 'publish',
            'posts_per_page' => $max_stores,
            'no_found_rows'  => true,
            'meta_query'     => $meta_query,
        ];

        // Filtre par service (taxonomie)
        if ( $service ) {
            $query_args['tax_query'] = [
                [
                    'taxonomy' => 'store_service',
                    'field'    => 'slug',
                    'terms'    => $service,
                ],
            ];
        }

        $posts = get_posts( $query_args );

        $stores = [];

        foreach ( $posts as $post ) {
            $store_lat = (float) get_post_meta( $post->ID, '_wsl_lat', true );
            $store_lng = (float) get_post_meta( $post->ID, '_wsl_lng', true );

            if ( ! $store_lat || ! $store_lng ) continue;

            // Calcul de la distance si un centre est fourni
            $distance = null;
            if ( $lat !== null && $lng !== null ) {
                $distance = self::haversine( (float) $lat, (float) $lng, $store_lat, $store_lng );
                if ( $distance > $radius ) continue; // hors rayon
            }

            $hours_json = get_post_meta( $post->ID, '_wsl_business_hours', true );
            $is_open    = self::is_open_now( $hours_json );

            // Filtre "ouvert maintenant"
            if ( $open_now && ! $is_open ) continue;

            $stores[] = [
                'store'    => $post,
                'distance' => $distance,
                'is_open'  => $is_open,
                'hours_json' => $hours_json,
            ];
        }

        // Tri par distance si disponible, sinon par titre
        usort( $stores, function ( $a, $b ) {
            if ( $a['distance'] !== null && $b['distance'] !== null ) {
                return $a['distance'] <=> $b['distance'];
            }
            return strcmp( $a['store']->post_title, $b['store']->post_title );
        } );

        // Limitation du nombre de résultats
        $stores = array_slice( $stores, 0, $limit );

        // Formatage de la réponse
        $data = array_map( function ( $item ) {
            return self::format_store( $item['store'], $item['distance'], $item['is_open'], $item['hours_json'] );
        }, $stores );

        // Cache court de la requête initiale (statut ouvert/fermé toléré ~5 min de retard).
        if ( $cache_key ) {
            set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
        }

        return new WP_REST_Response( $data, 200 );
    }

    // ── Magasin individuel ────────────────────────────────────────────────────

    public static function get_store( WP_REST_Request $request ): WP_REST_Response|WP_Error {
        $post = get_post( (int) $request->get_param( 'id' ) );

        if ( ! $post || $post->post_type !== 'store' || $post->post_status !== 'publish' ) {
            return new WP_Error( 'not_found', __( 'Store introuvable.', 'gbp-store-locator' ), [ 'status' => 404 ] );
        }

        $hours_json = get_post_meta( $post->ID, '_wsl_business_hours', true );
        $data       = self::format_store( $post, null, self::is_open_now( $hours_json ), $hours_json, true );

        return new WP_REST_Response( $data, 200 );
    }

    // ── Formatage d'un magasin ────────────────────────────────────────────────

    private static function format_store(
        WP_Post $post,
        ?float  $distance,
        bool    $is_open,
        string  $hours_json,
        bool    $include_reviews = false
    ): array {

        $id = $post->ID;

        // Services (taxonomie)
        $terms    = get_the_terms( $id, 'store_service' ) ?: [];
        $services = array_map( fn( $t ) => [ 'slug' => $t->slug, 'name' => $t->name ], $terms );

        // Thumbnail
        $thumbnail = '';
        if ( has_post_thumbnail( $id ) ) {
            $thumbnail = get_the_post_thumbnail_url( $id, 'medium' );
        }

        // Horaires du jour
        $hours = json_decode( $hours_json, true ) ?: [];
        $today_hours = self::today_hours_string( $hours );

        $data = [
            'id'           => $id,
            'title'        => $post->post_title,
            'reference'    => get_post_meta( $id, '_wsl_reference', true ),
            'permalink'    => get_permalink( $id ),
            'excerpt'      => wp_strip_all_tags( get_the_excerpt( $post ) ),
            'thumbnail'    => $thumbnail,
            'address'      => [
                'street'  => get_post_meta( $id, '_wsl_address_street', true ),
                'city'    => get_post_meta( $id, '_wsl_address_city', true ),
                'zip'     => get_post_meta( $id, '_wsl_address_zip', true ),
                'country' => get_post_meta( $id, '_wsl_address_country', true ),
            ],
            'lat'          => (float) get_post_meta( $id, '_wsl_lat', true ),
            'lng'          => (float) get_post_meta( $id, '_wsl_lng', true ),
            'phone'        => get_post_meta( $id, '_wsl_phone', true ),
            'website'      => get_post_meta( $id, '_wsl_website', true ),
            'business_hours' => $hours,
            'is_open'      => $is_open,
            'today_hours'  => $today_hours,
            'rating'       => (float) get_post_meta( $id, '_wsl_rating', true ),
            'review_count' => (int) get_post_meta( $id, '_wsl_review_count', true ),
            'distance'     => $distance !== null ? round( $distance, 1 ) : null,
            'services'     => $services,
        ];

        if ( $include_reviews ) {
            $reviews_json     = get_post_meta( $id, '_wsl_reviews', true );
            $data['reviews']  = json_decode( $reviews_json, true ) ?: [];
        }

        return $data;
    }

    // ── Calcul de distance (Haversine) ────────────────────────────────────────

    /**
     * Retourne la distance en kilomètres entre deux points GPS.
     */
    private static function haversine( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
        $R    = 6371; // rayon de la Terre en km
        $dLat = deg2rad( $lat2 - $lat1 );
        $dLng = deg2rad( $lng2 - $lng1 );
        $a    = sin( $dLat / 2 ) * sin( $dLat / 2 )
              + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) )
              * sin( $dLng / 2 ) * sin( $dLng / 2 );
        $c    = 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );
        return $R * $c;
    }

    // ── Statut ouvert / fermé ─────────────────────────────────────────────────

    /**
     * Détermine si le magasin est actuellement ouvert.
     *
     * Format des horaires stockées (JSON) :
     * [
     *   {"day":1,"open_h":9,"open_m":0,"close_h":19,"close_m":0},
     *   ...
     * ]
     * day: 0=Di, 1=Lu, 2=Ma, 3=Me, 4=Je, 5=Ve, 6=Sa
     */
    public static function is_open_now( string $hours_json ): bool {
        if ( ! $hours_json ) return false;

        $periods = json_decode( $hours_json, true );
        if ( ! is_array( $periods ) || empty( $periods ) ) return false;

        $tz      = wp_timezone();
        $dt      = new DateTime( 'now', $tz );
        $today   = (int) $dt->format( 'w' );                           // 0=Di … 6=Sa
        $current = (int) $dt->format( 'H' ) * 60 + (int) $dt->format( 'i' ); // minutes depuis minuit
        $yesterday = ( $today + 6 ) % 7;                               // jour précédent

        foreach ( $periods as $period ) {
            $pday  = (int) $period['day'];
            $open  = (int) $period['open_h']  * 60 + (int) $period['open_m'];
            $close = (int) $period['close_h'] * 60 + (int) $period['close_m'];

            // Un créneau passe minuit quand close < open (ex: 22:00→02:00).
            // close = 0 (minuit exact) avec open > 0 : fermé à minuit, pas de passage.
            $crosses_midnight = ( $close > 0 && $close < $open );

            if ( $pday === $today ) {
                if ( $crosses_midnight ) {
                    // Partie "avant minuit" du créneau passant minuit
                    if ( $current >= $open ) return true;
                } else {
                    // Créneau normal (toutes les tranches horaires du jour)
                    if ( $current >= $open && ( $close === 0 ? true : $current < $close ) ) return true;
                }
            } elseif ( $pday === $yesterday && $crosses_midnight ) {
                // Créneau de la veille dont la partie "après minuit" s'étend jusqu'à aujourd'hui
                if ( $current < $close ) return true;
            }
        }

        return false;
    }

    /**
     * Retourne les horaires du jour sous forme lisible (ex: "09:00 – 19:00").
     * Retourne "Fermé" si aucun créneau pour aujourd'hui.
     */
    public static function today_hours_string( array $hours ): string {
        $tz  = wp_timezone();
        $dt  = new DateTime( 'now', $tz );
        $day = (int) $dt->format( 'w' );

        $slots = [];
        foreach ( $hours as $period ) {
            if ( (int) $period['day'] !== $day ) continue;
            $slots[] = sprintf(
                '%02d:%02d – %02d:%02d',
                $period['open_h'], $period['open_m'],
                $period['close_h'], $period['close_m']
            );
        }

        return $slots ? implode( ', ', $slots ) : __( 'Fermé', 'gbp-store-locator' );
    }
}
