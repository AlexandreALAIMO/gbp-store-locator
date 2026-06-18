<?php
/**
 * WSL_GMB_API
 *
 * Couche d'accès à la Google Places API (ancienne version, pas "New").
 * Endpoint : https://maps.googleapis.com/maps/api/place/details/json
 *
 * Champs récupérés :
 *   - name                   → titre du magasin
 *   - formatted_phone_number → téléphone
 *   - website                → site web
 *   - formatted_address      → adresse complète (pour affichage)
 *   - address_components     → composants (rue, ville, code postal, pays)
 *   - geometry               → latitude / longitude
 *   - opening_hours          → horaires d'ouverture
 *   - rating                 → note Google (ex: 4.5)
 *   - user_ratings_total     → nombre d'avis
 *   - reviews                → 5 derniers avis
 *   - photos                 → références photos
 *
 * Clé API : option WordPress 'wsl_maps_api_key'
 * La clé doit avoir accès à "Places API" (sans restriction "HTTP referrers" pour les
 * appels serveur). Utiliser une restriction IP ou "None" pour les appels côté serveur.
 */

defined( 'ABSPATH' ) || exit;

class WSL_GMB_API {

    const DETAILS_URL = 'https://maps.googleapis.com/maps/api/place/details/json';

    /**
     * Journalise un diagnostic uniquement quand WP_DEBUG est actif, afin de ne
     * pas polluer les logs en production.
     */
    private static function log( string $message ): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    // ── Clés API ──────────────────────────────────────────────────────────────

    /**
     * Clé "navigateur" : exposée côté client (script Maps JS, URLs de photos).
     * Doit être restreinte par referrer HTTP dans Google Cloud.
     * Repli sur la clé serveur si non configurée (rétrocompatibilité).
     */
    public static function browser_key(): string {
        return (string) ( get_option( 'wsl_maps_browser_key' ) ?: get_option( 'wsl_maps_api_key', '' ) );
    }

    // ── Requête générique ─────────────────────────────────────────────────────

    private static function request( string $place_id, string $fields ): ?array {
        $api_key = get_option( 'wsl_maps_api_key' );

        if ( ! $api_key ) {
            self::log( 'GBP Store Locator : clé Maps API manquante (option wsl_maps_api_key).' );
            return null;
        }

        $url = self::DETAILS_URL . '?' . http_build_query( [
            'place_id' => $place_id,
            'fields'   => $fields,
            'key'      => $api_key,
            'language' => get_option( 'wsl_api_language', 'fr' ),
        ] );

        $response = wp_remote_get( $url, [ 'timeout' => 15 ] );

        if ( is_wp_error( $response ) ) {
            self::log( 'WSL GMB API error: ' . $response->get_error_message() );
            return null;
        }

        $status = wp_remote_retrieve_response_code( $response );
        $body   = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $status !== 200 || ( $body['status'] ?? '' ) !== 'OK' ) {
            self::log( 'WSL GMB API HTTP ' . $status . ' / Places status: ' . ( $body['status'] ?? 'unknown' ) );
            return null;
        }

        return $body['result'] ?? null;
    }

    // ── Détails complets pour la synchronisation ──────────────────────────────

    public static function get_place_details( string $place_id ): ?array {
        return self::request( $place_id, implode( ',', [
            'name',
            'formatted_phone_number',
            'website',
            'formatted_address',
            'address_components',
            'geometry',
            'opening_hours',
            'rating',
            'user_ratings_total',
            'reviews',
            'photos',
        ] ) );
    }

    // ── Validation d'un Place ID ───────────────────────────────────────────────

    /**
     * Vérifie qu'un Place ID est valide.
     * Retourne le nom de la fiche ou null si invalide / clé incorrecte.
     */
    public static function validate_place_id( string $place_id ): ?string {
        $result = self::request( $place_id, 'name' );
        return $result['name'] ?? null;
    }

    // ── URL d'une photo ───────────────────────────────────────────────────────

    /**
     * Construit l'URL d'une photo Places API depuis sa photo_reference.
     *
     * @param string $photo_reference  La valeur de photo.photo_reference
     * @param int    $max_width        Largeur max en pixels (défaut 800)
     * @return string URL complète
     */
    public static function photo_url( string $photo_reference, int $max_width = 800 ): string {
        // URL rendue dans le HTML (<img>/background) → clé navigateur, pas la clé serveur.
        return 'https://maps.googleapis.com/maps/api/place/photo?' . http_build_query( [
            'maxwidth'        => $max_width,
            'photo_reference' => $photo_reference,
            'key'             => self::browser_key(),
        ] );
    }
}
