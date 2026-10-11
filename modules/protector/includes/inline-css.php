<?php
defined('ABSPATH') || exit;

$cbio_pi_badge    = cbio_cbip_build_badge( cbio_cbip_get_label() );
$cbio_pi_settings = cbio_cbip_get_settings();
?>
html body img[src*="cbip-prot=1"],
html body img[data-cbip-replaced],
html body .cbip-protected-image,
html body .cbip-bg-protected,
html body [data-cbip-bg="1"] {
    -webkit-user-select: none !important;
    -webkit-touch-callout: none !important;
    user-select: none !important;
    pointer-events: none !important;
}

html body.image-protector-no-script img[src*="cbip-prot=1"],
html body.image-protector-no-script .cbip-protected-image {
    object-position: -99999px -99999px !important;
    background: url("<?php echo esc_attr( $cbio_pi_badge ); ?>") center / auto no-repeat, linear-gradient(135deg, #eef1f5, #d9dee6) !important;
}

html body.image-protector-no-script .cbip-bg-protected,
html body.image-protector-no-script [data-cbip-bg="1"] {
    background-image: url("<?php echo esc_attr( $cbio_pi_badge ); ?>"), linear-gradient(135deg, #eef1f5, #d9dee6) !important;
    background-position: center, center !important;
    background-repeat: no-repeat, no-repeat !important;
    background-size: auto, cover !important;
}

<?php if ( ! empty( $cbio_pi_settings['print'] ) ) : ?>
@media print {
    html body img[src*="cbip-prot=1"],
    html body img[data-cbip-replaced],
    html body .cbip-protected-image {
        object-position: -99999px -99999px !important;
        background: url("<?php echo esc_attr( $cbio_pi_badge ); ?>") center / auto no-repeat, linear-gradient(135deg, #eef1f5, #d9dee6) !important;
    }

    html body .cbip-bg-protected,
    html body [data-cbip-bg="1"] {
        background-image: url("<?php echo esc_attr( $cbio_pi_badge ); ?>"), linear-gradient(135deg, #eef1f5, #d9dee6) !important;
        background-position: center, center !important;
        background-repeat: no-repeat, no-repeat !important;
        background-size: auto, cover !important;
    }
}
<?php endif; ?>
