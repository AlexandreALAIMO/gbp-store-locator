<?php
/**
 * WSL_GMB_Sync
 *
 * Synchronise les données Places API → meta du CPT "store".
 *
 * Mapping Places API (ancienne) → meta WordPress :
 * ┌──────────────────────────────────┬───────────────────────────────────┐
 * │ Places API                       │ Post meta                         │
 * ├──────────────────────────────────┼───────────────────────────────────┤
 * │ name                             │ post_title (wp_posts)             │
 * │ formatted_phone_number           │ _wsl_phone                        │
 * │ website                          │ _wsl_website                      │
 * │ address_components               │ _wsl_address_street/city/zip/...  │
 * │ geometry.location.lat            │ _wsl_lat                          │
 * │ geometry.location.lng            │ _wsl_lng                          │
 * │ opening_hours.periods            │ _wsl_business_hours (JSON)        │
 * │ rating                           │ _wsl_rating                       │
 * │ user_ratings_total               │ _wsl_review_count                 │
 * │ reviews[]                        │ _wsl_reviews (JSON)               │
 * │ photos[0].photo_reference        │ _wsl_photo_reference              │
 * └──────────────────────────────────┴───────────────────────────────────┘
 *
 * Format des horaires (_wsl_business_hours) :
 * [
 *   {"day":1,"open_h":9,"open_m":0,"close_h":19,"close_m":0},
 *   {"day":3,"open_h":9,"open_m":0,"close_h":12,"close_m":0},
 *   {"day":3,"open_h":14,"open_m":0,"close_h":19,"close_m":0}
 * ]
 * day: 0=Di/Su, 1=Lu/Mo, 2=Ma/Tu, 3=Me/We, 4=Je/Th, 5=Ve/Fr, 6=Sa/Sa
 */

defined( 'ABSPATH' ) || exit;

class WSL_GMB_Sync {

    /** Transient mémorisant le dernier ID synchronisé (reprise après timeout). */
    const SYNC_CURSOR = 'wsl_sync_cursor';

    /** Hook d'événement ponctuel pour reprendre une sync interrompue. */
    const CONTINUE_HOOK = 'wsl_continue_sync';

    // ── Points d'entrée ───────────────────────────────────────────────────────

    /**
     * Synchronise les magasins ayant un Place ID, par lots bornés dans le temps.
     *
     * Chaque appel traite autant de magasins que le budget de temps le permet
     * (marge sous max_execution_time), mémorise sa position via un curseur, puis
     * reprogramme la suite si nécessaire. Évite les timeouts PHP / 504 sur les
     * gros catalogues. Appelé par le cron quotidien et par l'événement de reprise.
     */
    public static function sync_all(): array {
        // On ne charge que les IDs (léger) ; le coût réel vient des appels HTTP.
        // Tri par ID croissant : ordre stable indispensable au curseur de reprise.
        $ids = get_posts( [
            'post_type'      => 'store',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
            'meta_query'     => [
                [
                    'key'     => '_wsl_place_id',
                    'value'   => '',
                    'compare' => '!=',
                ],
            ],
        ] );

        // Reprise après une exécution interrompue par le budget de temps.
        $cursor  = (int) get_transient( self::SYNC_CURSOR );
        $pending = $cursor > 0
            ? array_values( array_filter( $ids, fn( $id ) => $id > $cursor ) )
            : $ids;

        // Budget : marge sous max_execution_time pour ne pas déclencher de timeout.
        // 0 = illimité (CLI/cron) → budget fixe de 60 s.
        $max_exec = (int) ini_get( 'max_execution_time' );
        $budget   = $max_exec > 0 ? max( 10, $max_exec - 10 ) : 60;
        $start    = microtime( true );

        $results   = [ 'success' => 0, 'error' => 0, 'skipped' => 0 ];
        $remaining = false;

        foreach ( $pending as $i => $post_id ) {
            // Stoppe avant le timeout — mais garantit au moins un magasin traité
            // par exécution (i > 0) pour éviter un blocage sans progression.
            if ( $i > 0 && ( microtime( true ) - $start ) >= $budget ) {
                $remaining = true;
                break;
            }

            $place_id = get_post_meta( $post_id, '_wsl_place_id', true );
            if ( ! $place_id ) {
                $results['skipped']++;
            } else {
                self::sync_post( (int) $post_id, $place_id )
                    ? $results['success']++
                    : $results['error']++;
            }

            set_transient( self::SYNC_CURSOR, (int) $post_id, DAY_IN_SECONDS );
        }

        if ( $remaining ) {
            // Reprogramme la suite (le curseur mémorise la position atteinte).
            if ( ! wp_next_scheduled( self::CONTINUE_HOOK ) ) {
                wp_schedule_single_event( time() + 60, self::CONTINUE_HOOK );
            }
        } else {
            // Tout est traité → on réarme le curseur pour la prochaine sync complète.
            delete_transient( self::SYNC_CURSOR );
        }

        return $results;
    }

    /**
     * Synchronise un seul magasin.
     *
     * @param int    $post_id  ID du post CPT "store"
     * @param string $place_id Google Place ID
     */
    public static function sync_post( int $post_id, string $place_id ): bool {
        $data = WSL_GMB_API::get_place_details( $place_id );

        if ( ! $data ) {
            update_post_meta( $post_id, '_wsl_sync_status', 'error' );
            update_post_meta( $post_id, '_wsl_sync_message', __( 'Places API inaccessible ou Place ID invalide.', 'gbp-store-locator' ) );
            return false;
        }

        try {
            self::apply( $data, $post_id );
            update_post_meta( $post_id, '_wsl_sync_status', 'success' );
            update_post_meta( $post_id, '_wsl_sync_message', sprintf(
                /* translators: %s = date et heure de la synchronisation */
                __( 'Synchronisé le %s', 'gbp-store-locator' ),
                current_time( 'd/m/Y à H:i' )
            ) );
            update_post_meta( $post_id, '_wsl_last_sync', current_time( 'mysql' ) );
            return true;
        } catch ( Exception $e ) {
            update_post_meta( $post_id, '_wsl_sync_status', 'error' );
            update_post_meta( $post_id, '_wsl_sync_message', $e->getMessage() );
            self::log( 'WSL Sync error (post ' . $post_id . '): ' . $e->getMessage() );
            return false;
        }
    }

    /**
     * Journalise un diagnostic uniquement quand WP_DEBUG est actif, afin de ne
     * pas polluer les logs en production.
     */
    private static function log( string $message ): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    // ── Application des données ───────────────────────────────────────────────

    private static function apply( array $data, int $post_id ): void {

        // 1. Titre
        if ( ! empty( $data['name'] ) ) {
            wp_update_post( [
                'ID'         => $post_id,
                'post_title' => sanitize_text_field( $data['name'] ),
            ] );
        }

        // 2. Téléphone
        update_post_meta( $post_id, '_wsl_phone',
            sanitize_text_field( $data['formatted_phone_number'] ?? '' )
        );

        // 3. Site web
        update_post_meta( $post_id, '_wsl_website',
            esc_url_raw( $data['website'] ?? '' )
        );

        // 4. Adresse
        if ( ! empty( $data['address_components'] ) ) {
            self::apply_address( $data['address_components'], $post_id );
        }

        // 5. Coordonnées GPS
        if ( ! empty( $data['geometry']['location'] ) ) {
            update_post_meta( $post_id, '_wsl_lat', (float) $data['geometry']['location']['lat'] );
            update_post_meta( $post_id, '_wsl_lng', (float) $data['geometry']['location']['lng'] );
        }

        // 6. Horaires
        if ( ! empty( $data['opening_hours']['periods'] ) ) {
            update_post_meta( $post_id, '_wsl_business_hours',
                self::parse_hours( $data['opening_hours']['periods'] )
            );
        }

        // 7. Note et avis
        if ( isset( $data['rating'] ) ) {
            update_post_meta( $post_id, '_wsl_rating', (float) $data['rating'] );
        }
        if ( isset( $data['user_ratings_total'] ) ) {
            update_post_meta( $post_id, '_wsl_review_count', (int) $data['user_ratings_total'] );
        }

        // 8. Avis détaillés (5 derniers fournis par l'API)
        if ( ! empty( $data['reviews'] ) ) {
            $decode  = fn( $s ) => html_entity_decode( $s ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $reviews = array_map( function ( $r ) use ( $decode ) {
                return [
                    'author'       => $decode( $r['author_name'] ),
                    'author_photo' => $r['profile_photo_url'] ?? '',
                    'rating'       => (int) ( $r['rating'] ?? 0 ),
                    'text'         => $decode( $r['text'] ),
                    'time'         => (int) ( $r['time'] ?? 0 ),
                    'relative'     => $decode( $r['relative_time_description'] ),
                ];
            }, array_slice( $data['reviews'], 0, 5 ) );

            update_post_meta( $post_id, '_wsl_reviews', wp_json_encode( $reviews, JSON_UNESCAPED_UNICODE ) );
        }

        // 9. Photo (première référence)
        if ( ! empty( $data['photos'][0]['photo_reference'] ) ) {
            update_post_meta( $post_id, '_wsl_photo_reference', $data['photos'][0]['photo_reference'] );
        }
    }

    // ── Adresse ───────────────────────────────────────────────────────────────

    private static function apply_address( array $components, int $post_id ): void {
        $parsed = [];
        foreach ( $components as $c ) {
            foreach ( $c['types'] as $type ) {
                $parsed[ $type ] = $c['long_name'];
                if ( $type === 'country' ) {
                    $parsed['country_code'] = $c['short_name'];
                }
            }
        }

        $street = trim(
            ( $parsed['street_number'] ?? '' ) . ' ' . ( $parsed['route'] ?? '' )
        );

        update_post_meta( $post_id, '_wsl_address_street',  sanitize_text_field( $street ) );
        update_post_meta( $post_id, '_wsl_address_city',    sanitize_text_field( $parsed['locality'] ?? $parsed['administrative_area_level_2'] ?? '' ) );
        update_post_meta( $post_id, '_wsl_address_zip',     sanitize_text_field( $parsed['postal_code'] ?? '' ) );
        update_post_meta( $post_id, '_wsl_address_country', sanitize_text_field( $parsed['country_code'] ?? '' ) );
    }

    // ── Horaires ──────────────────────────────────────────────────────────────

    /**
     * Convertit les périodes Places API en JSON interne.
     *
     * Ancienne Places API : open.time = "HHMM" (string)
     * Nouvelle Places API : open.hour + open.minute (ints)
     * On supporte les deux formats.
     *
     * @return string JSON encodé
     */
    private static function parse_hours( array $periods ): string {
        $result = [];

        foreach ( $periods as $period ) {
            $open  = $period['open'] ?? null;
            $close = $period['close'] ?? null;

            if ( ! $open ) continue;

            $day = (int) $open['day'];

            // Format "HHMM" (ancienne API)
            if ( isset( $open['time'] ) ) {
                $oh = (int) substr( $open['time'], 0, 2 );
                $om = (int) substr( $open['time'], 2, 2 );
            } else {
                $oh = (int) ( $open['hour'] ?? 0 );
                $om = (int) ( $open['minute'] ?? 0 );
            }

            if ( $close && isset( $close['time'] ) ) {
                $ch = (int) substr( $close['time'], 0, 2 );
                $cm = (int) substr( $close['time'], 2, 2 );
            } elseif ( $close ) {
                $ch = (int) ( $close['hour'] ?? 0 );
                $cm = (int) ( $close['minute'] ?? 0 );
            } else {
                // Ouvert 24h (pas de close)
                $ch = 23;
                $cm = 59;
            }

            $result[] = [
                'day'     => $day,
                'open_h'  => $oh,
                'open_m'  => $om,
                'close_h' => $ch,
                'close_m' => $cm,
            ];
        }

        return wp_json_encode( $result );
    }
}
