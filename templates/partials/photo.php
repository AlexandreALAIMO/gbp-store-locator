<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $photo_ref || has_post_thumbnail( $id ) ) : ?>
<div class="wsl-single__hero">
    <?php if ( $photo_ref ) : ?>
        <img src="<?php echo esc_url( WSL_GMB_API::photo_url( $photo_ref, 1200 ) ); ?>"
             alt="<?php echo esc_attr( get_the_title( $id ) ); ?>"
             class="wsl-single__hero-img" loading="lazy">
    <?php else : ?>
        <?php echo get_the_post_thumbnail( $id, 'full', [ 'class' => 'wsl-single__hero-img', 'loading' => 'lazy' ] ); ?>
    <?php endif; ?>
</div>
<?php endif; ?>
