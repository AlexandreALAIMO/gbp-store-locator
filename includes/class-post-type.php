<?php
/**
 * WSL_Post_Type
 *
 * Enregistre le Custom Post Type "store" et la taxonomie "store_service".
 *
 * CPT slug : store
 * Taxonomie : store_service (ex : "café", "wifi", "livraison", etc.)
 *
 * Meta fields stockés sur le CPT :
 *   _wsl_place_id        — Google Place ID
 *   _wsl_address_street  — rue
 *   _wsl_address_city    — ville
 *   _wsl_address_zip     — code postal
 *   _wsl_address_country — pays (ISO 2 lettres, ex "FR")
 *   _wsl_lat             — latitude (float)
 *   _wsl_lng             — longitude (float)
 *   _wsl_phone           — téléphone
 *   _wsl_website         — site web
 *   _wsl_business_hours  — JSON : [{"day":1,"open_h":9,"open_m":0,"close_h":19,"close_m":0}, ...]
 *                          day: 0=Di, 1=Lu, 2=Ma, 3=Me, 4=Je, 5=Ve, 6=Sa
 *   _wsl_rating          — note Google (float, ex 4.5)
 *   _wsl_review_count    — nombre d'avis (int)
 *   _wsl_reviews         — JSON : [{"author":"...","rating":5,"text":"...","time":1234567890}, ...]
 *   _wsl_photo_reference — photo reference Places API (string)
 *   _wsl_sync_status     — 'pending' | 'success' | 'error'
 *   _wsl_sync_message    — message de statut sync
 *   _wsl_last_sync       — datetime de la dernière sync (MySQL format)
 */

defined( 'ABSPATH' ) || exit;

class WSL_Post_Type {

    public static function register(): void {

        // ── CPT : store ───────────────────────────────────────────────────────

        register_post_type( 'store', [
            'labels' => [
                'name'               => __( 'Stores', 'gbp-store-locator' ),
                'singular_name'      => __( 'Store', 'gbp-store-locator' ),
                'add_new'            => __( 'Ajouter un store', 'gbp-store-locator' ),
                'add_new_item'       => __( 'Ajouter un store', 'gbp-store-locator' ),
                'edit_item'          => __( 'Modifier le store', 'gbp-store-locator' ),
                'new_item'           => __( 'Nouveau store', 'gbp-store-locator' ),
                'view_item'          => __( 'Voir le store', 'gbp-store-locator' ),
                'search_items'       => __( 'Rechercher un store', 'gbp-store-locator' ),
                'not_found'          => __( 'Aucun store trouvé', 'gbp-store-locator' ),
                'not_found_in_trash' => __( 'Aucun store dans la corbeille', 'gbp-store-locator' ),
                'all_items'          => __( 'Stores', 'gbp-store-locator' ),
                'menu_name'          => __( 'Stores', 'gbp-store-locator' ),
            ],
            'public'             => true,
            'has_archive'        => true,
            'rewrite'            => [ 'slug' => 'magasins', 'with_front' => false ],
            'show_in_rest'       => true,
            // Le menu est entièrement géré par WSL_Admin::add_menu() pour respecter
            // l'arborescence « GBP Store Locator ». On masque donc le menu auto du CPT.
            'show_in_menu'       => false,
            'menu_icon'          => 'dashicons-location-alt',
            'menu_position'      => 25,
            'supports'           => [ 'title', 'editor', 'thumbnail', 'excerpt', 'author' ],
            'capability_type'    => 'post',
            'map_meta_cap'       => true,
        ] );

        // ── Taxonomie : store_service ─────────────────────────────────────────

        register_taxonomy( 'store_service', 'store', [
            'labels' => [
                'name'              => __( 'Services', 'gbp-store-locator' ),
                'singular_name'     => __( 'Service', 'gbp-store-locator' ),
                'add_new_item'      => __( 'Ajouter un service', 'gbp-store-locator' ),
                'new_item_name'     => __( 'Nouveau service', 'gbp-store-locator' ),
                'menu_name'         => __( 'Services', 'gbp-store-locator' ),
            ],
            'public'            => true,
            'hierarchical'      => false,
            'show_in_rest'      => true,
            // Menu géré manuellement (sous « GBP Store Locator »). L'UI reste active
            // (show_ui par défaut) pour conserver la meta box sur l'écran d'édition.
            'show_in_menu'      => false,
            'rewrite'           => [ 'slug' => 'service-magasin' ],
        ] );

        // ── Enregistrement des meta pour REST API / Gutenberg ─────────────────

        $meta_fields = [
            '_wsl_reference'       => 'string',
            '_wsl_place_id'        => 'string',
            '_wsl_address_street'  => 'string',
            '_wsl_address_city'    => 'string',
            '_wsl_address_zip'     => 'string',
            '_wsl_address_country' => 'string',
            '_wsl_lat'             => 'number',
            '_wsl_lng'             => 'number',
            '_wsl_phone'           => 'string',
            '_wsl_website'         => 'string',
            '_wsl_business_hours'  => 'string',
            '_wsl_rating'          => 'number',
            '_wsl_review_count'    => 'integer',
            '_wsl_reviews'         => 'string',
            '_wsl_photo_reference' => 'string',
            '_wsl_sync_status'     => 'string',
            '_wsl_sync_message'    => 'string',
            '_wsl_last_sync'       => 'string',
        ];

        // Champs internes : ne PAS exposer en lecture via l'API REST standard
        // (/wp/v2/store/<id>). L'auth_callback ne protège que l'écriture ;
        // sans ça, Place ID et messages d'erreur de sync seraient publics.
        $internal = [
            '_wsl_place_id',
            '_wsl_sync_status',
            '_wsl_sync_message',
            '_wsl_last_sync',
        ];

        foreach ( $meta_fields as $key => $type ) {
            register_post_meta( 'store', $key, [
                'single'       => true,
                'type'         => $type,
                'show_in_rest' => ! in_array( $key, $internal, true ),
                'auth_callback' => function () {
                    return current_user_can( 'edit_posts' );
                },
            ] );
        }
    }
}
