<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wsl-single__block wsl-single__contact">
    <?php if ( $phone ) : ?>
    <a href="tel:<?php echo esc_attr( preg_replace( '/\s+/', '', $phone ) ); ?>" class="wsl-contact-btn">
        📞 <?php echo esc_html( $phone ); ?>
    </a>
    <?php endif; ?>

    <?php if ( $website ) : ?>
    <a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener" class="wsl-contact-btn">
        🌐 <?php esc_html_e( 'Visiter le site', 'gbp-store-locator' ); ?>
    </a>
    <?php endif; ?>

    <a href="<?php echo esc_url( $maps_link ); ?>" target="_blank" rel="noopener" class="wsl-contact-btn wsl-contact-btn--primary">
        🗺 <?php esc_html_e( 'Itinéraire', 'gbp-store-locator' ); ?>
    </a>
</div>
