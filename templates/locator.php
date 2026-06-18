<?php
/**
 * Template du store locator — rendu par WSL_Locator::render_locator()
 *
 * Variables disponibles (injectées par render_locator via include) :
 *  $height        (int)    hauteur carte en px
 *  $radius        (int)    rayon par défaut km
 *  $radius_values (int[])  valeurs disponibles pour le sélecteur de rayon
 *  $service       (string) filtre de service pré-sélectionné
 *  $show_list     (bool)   afficher la liste
 *  $list_position (string) 'left' | 'right' — position de la liste par rapport à la carte
 *  $show_radius   (bool)   afficher le filtre rayon
 *  $show_services (bool)   afficher le filtre services
 *  $show_open_now (bool)   afficher le filtre "ouvert maintenant"
 *  $services      (array)  termes de taxonomie store_service (WP_Term[])
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="wsl-locator" data-radius="<?php echo (int) $radius; ?>" data-service="<?php echo esc_attr( $service ); ?>">

    <!-- ── Barre de recherche et filtres ───────────────────────────────────── -->
    <div class="wsl-locator__toolbar">

        <div class="wsl-locator__search-wrap">
            <!-- PlaceAutocompleteElement sera inséré ici par JS -->
            <div id="wsl-autocomplete-container" class="wsl-locator__autocomplete-wrap"></div>
            <button type="button" id="wsl-geolocate-btn" class="wsl-locator__geolocate"
                    title="<?php esc_attr_e( 'Me localiser', 'gbp-store-locator' ); ?>"
                    aria-label="<?php esc_attr_e( 'Me localiser', 'gbp-store-locator' ); ?>">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
                    <path d="M12 8c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm8.94 3A8.994 8.994 0 0 0 13 3.06V1h-2v2.06A8.994 8.994 0 0 0 3.06 11H1v2h2.06A8.994 8.994 0 0 0 11 20.94V23h2v-2.06A8.994 8.994 0 0 0 20.94 13H23v-2h-2.06zM12 19c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z"/>
                </svg>
            </button>
        </div>

        <?php if ( $show_radius || $show_services || $show_open_now ) : ?>
        <div class="wsl-locator__filters">

            <!-- Rayon -->
            <?php if ( $show_radius ) : ?>
            <label class="wsl-locator__filter-label">
                <?php esc_html_e( 'Rayon', 'gbp-store-locator' ); ?>
                <select id="wsl-radius-select" class="wsl-locator__select">
                    <?php foreach ( $radius_values as $r ) : ?>
                        <option value="<?php echo (int) $r; ?>" <?php selected( $radius, $r ); ?>>
                            <?php echo (int) $r; ?> km
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>

            <!-- Service -->
            <?php if ( $show_services && ! empty( $services ) && ! is_wp_error( $services ) ) : ?>
            <label class="wsl-locator__filter-label">
                <?php esc_html_e( 'Service', 'gbp-store-locator' ); ?>
                <select id="wsl-service-select" class="wsl-locator__select">
                    <option value=""><?php esc_html_e( 'Tous', 'gbp-store-locator' ); ?></option>
                    <?php foreach ( $services as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->slug ); ?>"
                            <?php selected( $service, $term->slug ); ?>>
                            <?php echo esc_html( $term->name ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>

            <!-- Ouvert maintenant -->
            <?php if ( $show_open_now ) : ?>
            <label class="wsl-locator__filter-label wsl-locator__filter-label--checkbox">
                <input type="checkbox" id="wsl-open-now-check">
                <?php esc_html_e( 'Ouvert maintenant', 'gbp-store-locator' ); ?>
            </label>
            <?php endif; ?>

        </div>
        <?php endif; ?>
    </div>

    <!-- ── Corps : carte + liste ────────────────────────────────────────────── -->
    <?php
    $body_classes = 'wsl-locator__body';
    if ( $show_list ) {
        $body_classes .= ' wsl-locator__body--with-list';
        $body_classes .= ' wsl-locator__body--list-' . $list_position;
    }
    ?>
    <div class="<?php echo esc_attr( $body_classes ); ?>" style="height:<?php echo (int) $height; ?>px">

        <!-- Carte -->
        <div class="wsl-locator__map-wrap">
            <div id="wsl-map" class="wsl-locator__map"></div>

            <!-- Spinner de chargement -->
            <div id="wsl-map-loading" class="wsl-locator__loading">
                <div class="wsl-spinner"></div>
            </div>
        </div>

        <?php if ( $show_list ) : ?>
        <!-- Liste des résultats -->
        <div class="wsl-locator__list-wrap">
            <div id="wsl-results-count" class="wsl-locator__count"></div>
            <div id="wsl-store-list" class="wsl-locator__list">
                <p class="wsl-locator__hint"><?php esc_html_e( 'Lancez une recherche ou utilisez votre position pour trouver un magasin près de vous.', 'gbp-store-locator' ); ?></p>
            </div>
        </div>
        <?php endif; ?>

    </div><!-- /.wsl-locator__body -->

</div><!-- /.wsl-locator -->
