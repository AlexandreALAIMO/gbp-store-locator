<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $hours ) : ?>
<div class="wsl-single__block">
    <h3><?php esc_html_e( 'Horaires d’ouverture', 'gbp-store-locator' ); ?></h3>
    <?php WSL_Single::render_hours_table( $hours ); ?>
</div>
<?php endif; ?>
