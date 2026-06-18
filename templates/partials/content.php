<?php defined( 'ABSPATH' ) || exit; ?>
<?php
$raw = get_post_field( 'post_content', $id );
if ( ! trim( $raw ) ) return;

// Switch global post so blocks / shortcodes render in the correct context
global $post;
$_saved = $post;
$post   = get_post( $id );
setup_postdata( $post );
$rendered = apply_filters( 'the_content', $post->post_content );
$post = $_saved;
if ( $_saved ) {
    setup_postdata( $_saved );
} else {
    wp_reset_postdata();
}

if ( ! trim( wp_strip_all_tags( $rendered ) ) ) return;
?>
<div class="wsl-single__block wsl-single__content">
    <?php
    // $rendered est la sortie du filtre « the_content », déjà assainie par le
    // cœur de WordPress (mêmes filtres que l'affichage natif d'un article).
    echo $rendered; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    ?>
</div>
