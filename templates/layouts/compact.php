<?php
/**
 * Layout : Compact
 * 1 colonne centrée, max 640px — idéal pour les sidebars ou intégrations légères.
 *
 * Override thème : copier dans wsl/layouts/compact.php
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wsl-single wsl-single--compact">

    <?php if ( $show_photo ) WSL_Single::partial( 'partials/photo', $ctx ); ?>

    <div class="wsl-single__compact-body">
        <h1 class="wsl-single__title"><?php echo esc_html( get_the_title( $id ) ); ?></h1>
        <?php WSL_Single::partial( 'partials/meta',    $ctx ); ?>
        <?php WSL_Single::partial( 'partials/address', $ctx ); ?>

        <?php if ( $show_contact  ) WSL_Single::partial( 'partials/contact',  $ctx ); ?>
        <?php if ( $show_hours    ) WSL_Single::partial( 'partials/hours',    $ctx ); ?>
        <?php if ( $show_map      ) WSL_Single::partial( 'partials/map',      $ctx ); ?>
        <?php if ( $show_services ) WSL_Single::partial( 'partials/services', $ctx ); ?>
        <?php if ( $show_content  ) WSL_Single::partial( 'partials/content',  $ctx ); ?>
        <?php if ( $show_reviews  ) WSL_Single::partial( 'partials/reviews',  $ctx ); ?>
    </div>

    <?php WSL_Single::partial( 'partials/map-script', $ctx ); ?>
</div>
