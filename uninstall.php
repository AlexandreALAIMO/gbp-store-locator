<?php
/**
 * GBP Store Locator — Désinstallation propre
 *
 * Ce fichier est exécuté automatiquement par WordPress quand l'admin
 * clique "Supprimer" sur le plugin (pas juste "Désactiver").
 *
 * Ce qui est supprimé :
 *   - Tous les posts du CPT "store" et leurs meta
 *   - Tous les termes de la taxonomie "store_service"
 *   - Les options du plugin (clé API, réglages)
 *   - La tâche cron planifiée
 *
 * Ce qui N'est PAS supprimé :
 *   - Les images uploadées (médias WordPress) — elles appartiennent
 *     à la médiathèque, pas au plugin
 *
 * Pour activer la suppression des données : régler l'option
 * "wsl_delete_data_on_uninstall" à "1" dans les réglages du plugin.
 * Par défaut, les données sont conservées (comportement sûr).
 */

// WordPress appelle ce fichier directement — vérification de sécurité obligatoire
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Suppression des données uniquement si l'option est activée
// (case à cocher "Supprimer toutes les données à la désinstallation" dans Réglages)
if ( get_option( 'wsl_delete_data_on_uninstall' ) !== '1' ) {
    // Option non activée → on ne supprime rien, comportement WordPress standard
    return;
}

// Le plugin n'est PAS bootstrappé pendant la désinstallation : sans (ré)enregistrer
// le CPT et la taxonomie, get_terms()/wp_delete_term() échouent (taxonomie inconnue)
// et les termes resteraient orphelins en base.
register_post_type( 'store' );
register_taxonomy( 'store_service', 'store' );

// ── 1. Supprimer tous les posts "store" et leurs meta ─────────────────────────

$store_posts = get_posts( [
    'post_type'      => 'store',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
] );

foreach ( $store_posts as $post_id ) {
    wp_delete_post( $post_id, true ); // true = suppression définitive (bypass corbeille)
}

// ── 2. Supprimer tous les termes de taxonomie "store_service" ─────────────────

$terms = get_terms( [
    'taxonomy'   => 'store_service',
    'hide_empty' => false,
    'fields'     => 'ids',
] );

if ( ! is_wp_error( $terms ) ) {
    foreach ( $terms as $term_id ) {
        wp_delete_term( $term_id, 'store_service' );
    }
}

// ── 3. Supprimer les options du plugin ────────────────────────────────────────

$options = [
    'wsl_maps_api_key',
    'wsl_maps_browser_key',
    'wsl_api_language',
    'wsl_default_lat',
    'wsl_default_lng',
    'wsl_default_zoom',
    'wsl_default_radius',
    'wsl_map_id',
    'wsl_radius_values',
    'wsl_manager_page_id',
    'wsl_entity_singular',
    'wsl_entity_plural',
    'wsl_marker_color',
    'wsl_marker_active_color',
    'wsl_marker_url',
    'wsl_marker_active_url',
    'wsl_marker_width',
    'wsl_marker_height',
    'wsl_stores_cache_buster',
    'wsl_delete_data_on_uninstall',
];

foreach ( $options as $option ) {
    delete_option( $option );
}

// ── 4. Supprimer les tâches cron et le curseur de sync ────────────────────────

$timestamp = wp_next_scheduled( 'wsl_daily_sync' );
if ( $timestamp ) {
    wp_unschedule_event( $timestamp, 'wsl_daily_sync' );
}

wp_clear_scheduled_hook( 'wsl_continue_sync' ); // reprise de sync éventuellement en attente
delete_transient( 'wsl_sync_cursor' );
