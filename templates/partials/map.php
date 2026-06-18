<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $lat && $lng ) : ?>
<div class="wsl-single__block">
    <h3><?php esc_html_e( 'Localisation', 'gbp-store-locator' ); ?></h3>
    <div id="wsl-single-map" class="wsl-single__mini-map"
         data-lat="<?php echo esc_attr( $lat ); ?>"
         data-lng="<?php echo esc_attr( $lng ); ?>"
         data-title="<?php echo esc_attr( get_the_title( $id ) ); ?>">
    </div>
</div>
<?php endif; ?>
