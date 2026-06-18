<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $reviews ) : ?>
<div class="wsl-single__block wsl-single__reviews">
    <h3><?php esc_html_e( 'Avis Google', 'gbp-store-locator' ); ?>
        <?php if ( $rating ) : ?>
            <span style="font-weight:normal;font-size:0.9em;">
                — <?php echo esc_html( number_format( $rating, 1 ) ); ?>/5
                (<?php
                    /* translators: %d = nombre d'avis */
                    printf( esc_html( _n( '%d avis', '%d avis', (int) $review_count, 'gbp-store-locator' ) ), (int) $review_count );
                ?>)
            </span>
        <?php endif; ?>
    </h3>
    <div class="wsl-reviews-grid">
    <?php foreach ( $reviews as $review ) : ?>
        <article class="wsl-review">
            <header class="wsl-review__header">
                <?php if ( ! empty( $review['author_photo'] ) ) : ?>
                    <img src="<?php echo esc_url( $review['author_photo'] ); ?>"
                         alt="" class="wsl-review__avatar" loading="lazy">
                <?php else : ?>
                    <div class="wsl-review__avatar wsl-review__avatar--initials">
                        <?php echo esc_html( mb_substr( $review['author'] ?? 'A', 0, 1 ) ); ?>
                    </div>
                <?php endif; ?>
                <div>
                    <strong class="wsl-review__author"><?php echo esc_html( $review['author'] ?? '' ); ?></strong>
                    <div class="wsl-review__rating">
                        <?php WSL_Single::render_stars( (float) ( $review['rating'] ?? 0 ) ); ?>
                    </div>
                    <small class="wsl-review__date"><?php echo esc_html( $review['relative'] ?? '' ); ?></small>
                </div>
            </header>
            <?php if ( ! empty( $review['text'] ) ) : ?>
            <p class="wsl-review__text"><?php echo nl2br( esc_html( $review['text'] ) ); ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>

    <?php if ( $review_count > 5 ) : ?>
    <p style="margin-top:12px">
        <a href="https://search.google.com/local/reviews?placeid=<?php echo esc_attr( get_post_meta( $id, '_wsl_place_id', true ) ); ?>"
           target="_blank" rel="noopener" class="wsl-btn wsl-btn--secondary">
            <?php
            /* translators: %d = nombre total d'avis */
            printf( esc_html__( 'Voir tous les %d avis →', 'gbp-store-locator' ), (int) $review_count );
            ?>
        </a>
    </p>
    <?php endif; ?>
</div>
<?php endif; ?>
