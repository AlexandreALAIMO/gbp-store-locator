<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $services ) : ?>
<div class="wsl-single__block">
    <h3><?php esc_html_e( 'Services', 'gbp-store-locator' ); ?></h3>
    <div class="wsl-single__services">
        <?php foreach ( $services as $term ) : ?>
            <span class="wsl-tag"><?php echo esc_html( $term->name ); ?></span>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
