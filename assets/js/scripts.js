document.addEventListener('DOMContentLoaded', function () {

    function updateSlider(radioButtons, slider, output) {
        if (!slider || !output) return;
        radioButtons.forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked) {
                    slider.value = radio.value;
                    output.value = radio.value;
                }
            });
        });
    }

    const webpRadios = document.querySelectorAll('input[name="quality_webp_preset"]');
    const webpSlider = document.getElementById('quality_webp');
    const webpOutput = webpSlider ? webpSlider.nextElementSibling : null;

    const avifRadios = document.querySelectorAll('input[name="quality_avif_preset"]');
    const avifSlider = document.getElementById('quality_avif');
    const avifOutput = avifSlider ? avifSlider.nextElementSibling : null;

    updateSlider(webpRadios, webpSlider, webpOutput);
    updateSlider(avifRadios, avifSlider, avifOutput);

});