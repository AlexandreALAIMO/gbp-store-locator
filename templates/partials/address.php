<?php defined( 'ABSPATH' ) || exit; ?>
<p class="wsl-single__address">
    📍 <?php echo esc_html( implode( ', ', array_filter( [ $street, trim( "$zip $city" ) ] ) ) ); ?>
</p>
