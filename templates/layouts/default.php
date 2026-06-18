<?php
/**
 * Layout : Défaut
 * 2 colonnes — sidebar (horaires, carte, services) + main (contact, contenu, avis)
 *
 * Variables disponibles : toutes les clés de build_context() + $ctx (tableau complet)
 * Override thème : copier dans wsl/layouts/default.php
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wsl-single">

    <div class="wsl-single__header">
        <?php if ( $show_photo ) WSL_Single::partial( 'partials/photo', $ctx ); ?>
        <div class="wsl-single__header-content">
            <h1 class="wsl-single__title"><?php echo esc_html( get_the_title( $id ) ); ?></h1>
            <?php WSL_Single::partial( 'partials/meta',    $ctx ); ?>
            <?php WSL_Single::partial( 'partials/address', $ctx ); ?>
        </div>
    </div>

    <div class="wsl-single__body">

        <aside class="wsl-single__sidebar">
            <?php if ( $show_hours    ) WSL_Single::partial( 'partials/hours',    $ctx ); ?>
            <?php if ( $show_map      ) WSL_Single::partial( 'partials/map',      $ctx ); ?>
            <?php if ( $show_services ) WSL_Single::partial( 'partials/services', $ctx ); ?>
        </aside>

        <main class="wsl-single__main">
            <?php if ( $show_contact ) WSL_Single::partial( 'partials/contact', $ctx ); ?>
            <?php if ( $show_content ) WSL_Single::partial( 'partials/content', $ctx ); ?>
            <?php if ( $show_reviews ) WSL_Single::partial( 'partials/reviews', $ctx ); ?>
        </main>

    </div>

    <?php WSL_Single::partial( 'partials/map-script', $ctx ); ?>
</div>
