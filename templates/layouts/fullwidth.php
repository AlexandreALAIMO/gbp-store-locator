<?php
/**
 * Layout : Pleine largeur
 * Hero large + header info + grille de blocs en colonnes multiples.
 *
 * Override thème : copier dans wsl/layouts/fullwidth.php
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wsl-single wsl-single--fullwidth">

    <?php if ( $show_photo ) WSL_Single::partial( 'partials/photo', $ctx ); ?>

    <div class="wsl-single__fw-header">
        <h1 class="wsl-single__title"><?php echo esc_html( get_the_title( $id ) ); ?></h1>
        <div class="wsl-single__fw-header-meta">
            <?php WSL_Single::partial( 'partials/meta',    $ctx ); ?>
            <?php WSL_Single::partial( 'partials/address', $ctx ); ?>
        </div>
        <?php if ( $show_contact ) WSL_Single::partial( 'partials/contact', $ctx ); ?>
    </div>

    <div class="wsl-single__fw-body">
        <?php if ( $show_hours    ) WSL_Single::partial( 'partials/hours',    $ctx ); ?>
        <?php if ( $show_map      ) WSL_Single::partial( 'partials/map',      $ctx ); ?>
        <?php if ( $show_services ) WSL_Single::partial( 'partials/services', $ctx ); ?>
        <?php if ( $show_content  ) WSL_Single::partial( 'partials/content',  $ctx ); ?>
        <?php if ( $show_reviews  ) WSL_Single::partial( 'partials/reviews',  $ctx ); ?>
    </div>

    <?php WSL_Single::partial( 'partials/map-script', $ctx ); ?>
</div>
