<?php
/**
 * Template de page magasin individuelle.
 *
 * Utilisé si le thème ne fournit pas de single-store.php.
 * Le rendu est délégué à WSL_Single::render_store() qui charge
 * templates/layouts/<layout>.php et les partials correspondants.
 *
 * Pour surcharger le layout par défaut :
 *   - via la meta box "Affichage" sur chaque fiche magasin
 *   - via le shortcode [store_page layout="compact"]
 *   - en créant wsl/layouts/<layout>.php dans le thème
 */
defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
    the_post();
    // render_store() assemble le markup du magasin ; chaque donnée dynamique est
    // échappée dans les templates/partials chargés par la méthode.
    echo WSL_Single::render_store( get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
endwhile;

get_footer();
