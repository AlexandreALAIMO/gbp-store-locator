<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $lat && $lng && $show_map ) : ?>
<script>
window.wslSingleMapInit = function () {
    var el = document.getElementById( 'wsl-single-map' );
    if ( ! el ) return;
    var lat   = parseFloat( el.dataset.lat );
    var lng   = parseFloat( el.dataset.lng );
    var title = el.dataset.title;
    var mapId = ( window.wslConfig && wslConfig.mapId ) ? wslConfig.mapId : 'DEMO_MAP_ID';
    var map   = new google.maps.Map( el, {
        center: { lat: lat, lng: lng },
        zoom: 15,
        disableDefaultUI: true,
        mapId: mapId,
    } );
    new google.maps.marker.AdvancedMarkerElement( {
        map: map,
        position: { lat: lat, lng: lng },
        title: title,
    } );
};
</script>
<?php endif; ?>
