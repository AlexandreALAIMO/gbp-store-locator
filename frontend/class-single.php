<?php
/**
 * WSL_Single
 *
 * Gestion des pages magasin individuelles.
 * Injecte le template du plugin si le thème n'en fournit pas un.
 *
 * Ce que la page affiche :
 *  - En-tête : nom, note, badge ouvert/fermé, adresse, photo
 *  - Colonne gauche : horaires de la semaine + carte mini
 *  - Colonne droite : téléphone, site web, bouton itinéraire, services, avis Google
 *  - Contenu WordPress de la page (editor)
 */

defined( 'ABSPATH' ) || exit;

class WSL_Single {

    public static function init(): void {
        // Override du template si le thème ne fournit pas de single-store.php
        add_filter( 'single_template', [ __CLASS__, 'maybe_override_template' ] );

        // Ajouter les données structurées Schema.org (LocalBusiness)
        add_action( 'wp_head', [ __CLASS__, 'structured_data' ] );
    }

    // ── Override de template ──────────────────────────────────────────────────

    public static function maybe_override_template( string $template ): string {
        if ( ! is_singular( 'store' ) ) return $template;

        // Seul un template explicitement dédié aux magasins est accepté depuis le thème.
        // On exclut single.php pour éviter que le thème injecte date/auteur/metas
        // non pertinents pour un CPT store.
        $theme_template = locate_template( [ 'single-store.php' ] );
        if ( $theme_template ) return $theme_template;

        // Sinon, on utilise notre template
        $plugin_template = WSL_PLUGIN_DIR . 'templates/single-store.php';
        if ( file_exists( $plugin_template ) ) {
            return $plugin_template;
        }

        return $template;
    }

    // ── Schema.org LocalBusiness ──────────────────────────────────────────────

    public static function structured_data(): void {
        if ( ! is_singular( 'store' ) ) return;

        global $post;
        $id = $post->ID;

        $lat     = get_post_meta( $id, '_wsl_lat', true );
        $lng     = get_post_meta( $id, '_wsl_lng', true );
        $phone   = get_post_meta( $id, '_wsl_phone', true );
        $website = get_post_meta( $id, '_wsl_website', true );
        $rating  = get_post_meta( $id, '_wsl_rating', true );
        $count   = get_post_meta( $id, '_wsl_review_count', true );

        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'LocalBusiness',
            'name'     => get_the_title( $id ),
            'url'      => get_permalink( $id ),
            'address'  => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => get_post_meta( $id, '_wsl_address_street', true ),
                'addressLocality' => get_post_meta( $id, '_wsl_address_city', true ),
                'postalCode'      => get_post_meta( $id, '_wsl_address_zip', true ),
                'addressCountry'  => get_post_meta( $id, '_wsl_address_country', true ),
            ],
        ];

        if ( $lat && $lng ) {
            $schema['geo'] = [
                '@type'     => 'GeoCoordinates',
                'latitude'  => (float) $lat,
                'longitude' => (float) $lng,
            ];
        }

        if ( $phone ) $schema['telephone'] = $phone;
        if ( $website ) $schema['url'] = $website;

        if ( $rating && $count ) {
            $schema['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => (float) $rating,
                'reviewCount' => (int) $count,
                'bestRating'  => 5,
                'worstRating' => 1,
            ];
        }

        // Horaires au format Schema.org openingHoursSpecification
        $hours_json = get_post_meta( $id, '_wsl_business_hours', true );
        $hours      = json_decode( $hours_json, true );
        if ( $hours ) {
            $day_names = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];
            $specs = [];
            foreach ( $hours as $h ) {
                $specs[] = [
                    '@type'     => 'OpeningHoursSpecification',
                    'dayOfWeek' => 'https://schema.org/' . ( $day_names[ $h['day'] ] ?? '' ),
                    'opens'     => sprintf( '%02d:%02d', $h['open_h'], $h['open_m'] ),
                    'closes'    => sprintf( '%02d:%02d', $h['close_h'], $h['close_m'] ),
                ];
            }
            $schema['openingHoursSpecification'] = $specs;
        }

        echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
    }

    // ── Moteur partials ───────────────────────────────────────────────────────

    /**
     * Inclut un partial avec son contexte.
     *
     * Le thème peut surcharger n'importe quel partial en créant
     * wsl/partials/<name>.php ou wsl/layouts/<name>.php dans son dossier.
     *
     * @param string $name  Chemin relatif depuis templates/ (ex : 'partials/photo')
     * @param array  $ctx   Tableau de contexte complet
     */
    public static function partial( string $name, array $ctx ): void {
        $theme = locate_template( [ "wsl/{$name}.php" ] );
        $file  = $theme ?: ( WSL_PLUGIN_DIR . "templates/{$name}.php" );

        if ( ! file_exists( $file ) ) return;

        // Closure pour isoler le scope : les variables du contexte ne fuient pas
        // hors du partial. On expose chaque clé de $ctx comme variable locale
        // (équivalent d'extract(), évité car signalé par Plugin Check / WPCS).
        ( function () use ( $file, $ctx ) {
            foreach ( $ctx as $__key => $__value ) {
                ${$__key} = $__value;
            }
            unset( $__key, $__value );
            include $file;
        } )();
    }

    /**
     * Construit le tableau de contexte complet pour un magasin.
     * Les opts passées en paramètre prennent la priorité sur les meta par post,
     * qui elles-mêmes prennent la priorité sur la valeur par défaut (true).
     *
     * @param int   $id   ID du post store
     * @param array $opts Surcharges (layout, show_photo, show_contact, …)
     */
    public static function build_context( int $id, array $opts = [] ): array {
        $lat          = (float) get_post_meta( $id, '_wsl_lat',             true );
        $lng          = (float) get_post_meta( $id, '_wsl_lng',             true );
        $phone        = get_post_meta( $id, '_wsl_phone',           true );
        $website      = get_post_meta( $id, '_wsl_website',         true );
        $street       = get_post_meta( $id, '_wsl_address_street',  true );
        $city         = get_post_meta( $id, '_wsl_address_city',    true );
        $zip          = get_post_meta( $id, '_wsl_address_zip',     true );
        $country      = get_post_meta( $id, '_wsl_address_country', true );
        $rating       = (float) get_post_meta( $id, '_wsl_rating',        true );
        $review_count = (int)   get_post_meta( $id, '_wsl_review_count',  true );
        $reviews      = json_decode( get_post_meta( $id, '_wsl_reviews', true ), true ) ?: [];
        $hours_json   = get_post_meta( $id, '_wsl_business_hours', true );
        $hours        = json_decode( $hours_json, true ) ?: [];
        $is_open      = WSL_REST_API::is_open_now( $hours_json ?: '' );
        $today_hours  = WSL_REST_API::today_hours_string( $hours );
        $photo_ref    = get_post_meta( $id, '_wsl_photo_reference', true );
        $services     = get_the_terms( $id, 'store_service' ) ?: [];

        $maps_link = ( $lat && $lng )
            ? 'https://www.google.com/maps/dir/?api=1&destination=' . $lat . ',' . $lng
            : 'https://www.google.com/maps/search/' . urlencode( "$street, $zip $city" );

        // '' = méta non définie = utiliser le défaut (true = afficher)
        $meta_bool = function ( string $key, bool $default = true ) use ( $id ): bool {
            $v = get_post_meta( $id, $key, true );
            return $v === '' ? $default : (bool) $v;
        };

        return [
            // Données du magasin
            'id'           => $id,
            'lat'          => $lat,
            'lng'          => $lng,
            'phone'        => $phone,
            'website'      => $website,
            'street'       => $street,
            'city'         => $city,
            'zip'          => $zip,
            'country'      => $country,
            'photo_ref'    => $photo_ref,
            'is_open'      => $is_open,
            'today_hours'  => $today_hours,
            'hours'        => $hours,
            'rating'       => $rating,
            'review_count' => $review_count,
            'reviews'      => $reviews,
            'services'     => $services,
            'maps_link'    => $maps_link,
            // Affichage : opts (shortcode) > méta par post > défaut global
            'layout'        => $opts['layout']        ?? ( get_post_meta( $id, '_wsl_layout', true ) ?: 'default' ),
            'show_photo'    => $opts['show_photo']    ?? $meta_bool( '_wsl_show_photo' ),
            'show_contact'  => $opts['show_contact']  ?? $meta_bool( '_wsl_show_contact' ),
            'show_hours'    => $opts['show_hours']    ?? $meta_bool( '_wsl_show_hours' ),
            'show_map'      => $opts['show_map']      ?? $meta_bool( '_wsl_show_map' ),
            'show_services' => $opts['show_services'] ?? $meta_bool( '_wsl_show_services' ),
            'show_reviews'  => $opts['show_reviews']  ?? $meta_bool( '_wsl_show_reviews' ),
            'show_content'  => $opts['show_content']  ?? $meta_bool( '_wsl_show_content' ),
        ];
    }

    /**
     * Rend un magasin complet via le système de partials.
     * Utilisé par single-store.php et le shortcode [store_page].
     *
     * @param int   $id   ID du post store
     * @param array $opts Surcharges de contexte (layout, show_*, …)
     * @return string HTML complet du magasin
     */
    public static function render_store( int $id, array $opts = [] ): string {
        $post = get_post( $id );
        if ( ! $post || $post->post_type !== 'store' ) return '';

        $ctx = self::build_context( $id, $opts );

        $allowed = [ 'default', 'compact', 'fullwidth' ];
        if ( ! in_array( $ctx['layout'], $allowed, true ) ) {
            $ctx['layout'] = 'default';
        }

        ob_start();
        self::partial( 'layouts/' . $ctx['layout'], $ctx );
        return ob_get_clean();
    }

    // ── Helpers publics (utilisés dans les partials) ──────────────────────────

    /**
     * Rendu du tableau des horaires de la semaine.
     */
    public static function render_hours_table( array $hours ): void {
        $day_labels = [
            __( 'Dimanche', 'gbp-store-locator' ),
            __( 'Lundi', 'gbp-store-locator' ),
            __( 'Mardi', 'gbp-store-locator' ),
            __( 'Mercredi', 'gbp-store-locator' ),
            __( 'Jeudi', 'gbp-store-locator' ),
            __( 'Vendredi', 'gbp-store-locator' ),
            __( 'Samedi', 'gbp-store-locator' ),
        ];

        $tz      = wp_timezone();
        $dt      = new DateTime( 'now', $tz );
        $today   = (int) $dt->format( 'w' );

        // Grouper par jour
        $by_day = [];
        foreach ( $hours as $h ) {
            $by_day[ $h['day'] ][] = sprintf(
                '%02d:%02d – %02d:%02d',
                $h['open_h'], $h['open_m'],
                $h['close_h'], $h['close_m']
            );
        }

        // Afficher du lundi (1) au dimanche (0)
        $order = [ 1, 2, 3, 4, 5, 6, 0 ];

        echo '<table class="wsl-hours-table">';
        foreach ( $order as $day_num ) {
            $is_today = ( $day_num === $today );
            $slots    = $by_day[ $day_num ] ?? null;
            $label    = $slots ? implode( '<br>', $slots ) : '<span class="wsl-closed">' . esc_html__( 'Fermé', 'gbp-store-locator' ) . '</span>';

            $today_tag = $is_today ? ' <small>' . esc_html__( '(aujourd\'hui)', 'gbp-store-locator' ) . '</small>' : '';

            echo '<tr' . ( $is_today ? ' class="wsl-hours-today"' : '' ) . '>';
            echo '<td class="wsl-hours-day">' . esc_html( $day_labels[ $day_num ] ) . wp_kses_post( $today_tag ) . '</td>';
            echo '<td class="wsl-hours-slot">' . wp_kses_post( $label ) . '</td>';
            echo '</tr>';
        }
        echo '</table>';
    }

    /**
     * Rendu des étoiles Google (rating).
     *
     * ⚠️ Doit rester synchronisé avec renderStarsHtml() (JS, assets/js/store-locator.js)
     * pour un rendu identique entre la fiche et l'infoWindow/liste de la carte.
     */
    public static function render_stars( float $rating ): void {
        $full  = floor( $rating );
        $half  = ( $rating - $full ) >= 0.5 ? 1 : 0;
        $empty = 5 - $full - $half;

        echo '<span class="wsl-stars">';
        echo wp_kses_post( str_repeat( '<span class="wsl-star wsl-star--full">★</span>', (int) $full ) );
        if ( $half ) echo '<span class="wsl-star wsl-star--half">★</span>';
        echo wp_kses_post( str_repeat( '<span class="wsl-star wsl-star--empty">☆</span>', (int) $empty ) );
        echo '</span>';
    }
}
