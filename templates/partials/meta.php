<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wsl-single__meta">
    <span class="wsl-badge wsl-badge--<?php echo $is_open ? 'open' : 'closed'; ?>">
        ● <?php echo $is_open ? esc_html__( 'Ouvert', 'gbp-store-locator' ) : esc_html__( 'Fermé', 'gbp-store-locator' ); ?>
    </span>
    <?php if ( $today_hours ) : ?>
        <span class="wsl-single__today-hours">
            <?php
            /* translators: %s = plage horaire du jour (ex : 09:00 – 19:00) */
            printf( esc_html__( '%s aujourd\'hui', 'gbp-store-locator' ), esc_html( $today_hours ) );
            ?>
        </span>
    <?php endif; ?>
    <?php if ( $rating ) : ?>
    <span class="wsl-single__rating">
        <?php WSL_Single::render_stars( $rating ); ?>
        <strong><?php echo esc_html( number_format( $rating, 1 ) ); ?></strong>
        <small>(<?php
            /* translators: %d = nombre d'avis */
            printf( esc_html( _n( '%d avis', '%d avis', (int) $review_count, 'gbp-store-locator' ) ), (int) $review_count );
        ?>)</small>
    </span>
    <?php endif; ?>
</div>
