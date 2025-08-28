document.addEventListener('DOMContentLoaded', function () {

    // --- Quality sliders code ---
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

    // --- STATS PAGE CODE ---
    var copySystemInfoBtn = document.getElementById('copy-system-info');
    if (copySystemInfoBtn) {
        copySystemInfoBtn.addEventListener('click', function() {
            var copyText = document.getElementById("system-info-text");
            if (copyText) {
                copyText.select();
                copyText.setSelectionRange(0, copyText.value.length);
                document.execCommand("copy");
                var originalText = copySystemInfoBtn.textContent;
                copySystemInfoBtn.textContent = 'Copied!';
                setTimeout(function() {
                    copySystemInfoBtn.textContent = originalText;
                }, 2000);
            }
        });
    }

    var refreshStatsBtn = document.getElementById('cbio-refresh-stats');
    var statsSpinner = document.getElementById('cbio-stats-spinner');
    var statsMessage = document.getElementById('cbio-stats-message');
    if (refreshStatsBtn && statsSpinner && statsMessage) {
        refreshStatsBtn.addEventListener('click', function(e) {
            e.preventDefault();
            statsSpinner.style.display = 'inline-block';
            statsMessage.textContent = '';
            var xhr = new XMLHttpRequest();
            var params = new URLSearchParams();
            params.append('action', 'cbio_update_image_stats');
            params.append('nonce', window.cbioStatsNonce || '');
            xhr.open('POST', window.ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                statsSpinner.style.display = 'none';
                var resp = {};
                try { resp = JSON.parse(xhr.responseText); } catch(e){}
                if (resp.success) {
                    location.reload();
                } else {
                    statsMessage.textContent = (resp.data && resp.data.message) ? resp.data.message : 'Error updating image statistics.';
                }
            };
            xhr.send(params.toString());
        });
    }

    // --- BULK OPTIMIZE ALL IMAGES ---
    var optimizeAllBtn = document.getElementById('cbio_optimize_all_images');
    var optimizeAllStatus = document.getElementById('cbio_optimize_all_images_status');
    var optimizeProgress = document.getElementById('cbio_optimize_progress');
    var optimizeProgressBar = document.getElementById('cbio_optimize_progress_bar');
    var optimizeProgressText = document.getElementById('cbio_optimize_progress_text');
    var bulkData = window.cb_bulk_options_data || {};

    if (typeof bulkData.show_bulk_options !== 'undefined' && !bulkData.show_bulk_options) {
    if (optimizeAllBtn) {
        optimizeAllBtn.disabled = true;
        optimizeAllBtn.classList.add('cbio-disabled-btn');
    }
    if (optimizeAllStatus) optimizeAllStatus.style.display = '';
    if (optimizeProgress) optimizeProgress.style.display = 'none';
}

    if (optimizeAllBtn && !optimizeAllBtn.dataset.optimizeHandlerAttached && bulkData.show_bulk_options) {
        optimizeAllBtn.dataset.optimizeHandlerAttached = "1";

        optimizeAllBtn.addEventListener('click', function () {
            var confirmMsg = 'Are you sure you want to optimize all images? This process may take some time.';

            if (confirm(confirmMsg)) {
                optimizeAllBtn.disabled = true;
                optimizeAllStatus.textContent = 'Starting optimization...';
                optimizeProgress.style.display = 'block';
                optimizeProgressBar.style.width = '0%';
                optimizeProgressText.textContent = 'Initializing...';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', bulkData.ajax_url || window.ajaxurl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.responseType = 'json';

                xhr.onload = function () {
                    if (xhr.response && xhr.response.success && xhr.response.data) {
                        var allImageIds = xhr.response.data;
                        var batchSize = parseInt(bulkData.batch_size) || 5;
                        var totalImages = allImageIds.length;
                        var processedImages = 0;

                        if (totalImages === 0) {
                            optimizeAllBtn.disabled = false;
                            optimizeAllStatus.textContent = 'No images found to optimize.';
                            optimizeProgress.style.display = 'none';
                            return;
                        }

                        optimizeAllStatus.textContent = 'Found ' + totalImages + ' images to optimize...';

                        function processBatch(offset) {
                            var batch = allImageIds.slice(offset, offset + batchSize);
                            if (batch.length === 0) {
                                optimizeAllBtn.disabled = false;
                                optimizeAllStatus.textContent = 'Optimization completed!';
                                optimizeProgressBar.style.width = '100%';
                                optimizeProgressText.textContent = 'Completed: ' + processedImages + '/' + totalImages + ' images';
                                setTimeout(function () {
                                    optimizeAllStatus.textContent = '';
                                    optimizeProgress.style.display = 'none';
                                }, 3000);
                                return;
                            }

                            var batchXhr = new XMLHttpRequest();
                            batchXhr.open('POST', bulkData.ajax_url || window.ajaxurl, true);
                            batchXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                            batchXhr.responseType = 'json';

                            batchXhr.onload = function () {
                                if (batchXhr.response && batchXhr.response.success) {
                                    processedImages += batch.length;
                                    var progress = Math.round((processedImages / totalImages) * 100);

                                    optimizeProgressBar.style.width = progress + '%';
                                    optimizeProgressText.textContent = 'Processing: ' + processedImages + '/' + totalImages + ' images (' + progress + '%)';
                                    optimizeAllStatus.textContent = 'Optimizing images... (' + progress + '%)';

                                    setTimeout(function () {
                                        processBatch(offset + batchSize);
                                    }, 500);
                                } else {
                                    optimizeAllBtn.disabled = false;
                                    optimizeAllStatus.textContent = 'Error processing batch: ' + (batchXhr.response.data && batchXhr.response.data.message ? batchXhr.response.data.message : 'Unknown error');
                                    optimizeProgress.style.display = 'none';
                                }
                            };

                            batchXhr.onerror = function () {
                                optimizeAllBtn.disabled = false;
                                optimizeAllStatus.textContent = 'Network error during optimization';
                                optimizeProgress.style.display = 'none';
                            };

                            var batchParams = new URLSearchParams();
                            batchParams.append('action', 'convert_to_webp_multiple');
                            batchParams.append('nonce', bulkData.nonce || '');
                            batch.forEach(function (id) {
                                batchParams.append('ids[]', id);
                            });

                            batchXhr.send(batchParams.toString());
                        }

                        processBatch(0);
                    } else {
                        optimizeAllBtn.disabled = false;
                        optimizeAllStatus.textContent = 'Error getting image list: ' + (xhr.response && xhr.response.data && xhr.response.data.message ? xhr.response.data.message : 'No images found');
                        optimizeProgress.style.display = 'none';
                    }
                };

                xhr.onerror = function () {
                    optimizeAllBtn.disabled = false;
                    optimizeAllStatus.textContent = 'Network error';
                    optimizeProgress.style.display = 'none';
                };

                var params = new URLSearchParams();
                params.append('action', 'get_all_image_ids');
                params.append('nonce', bulkData.nonce || '');

                xhr.send(params.toString());
            }
        });
    }

    // --- BULK ACTION SEPARATOR (Image Optimization) ---
    var separatorText = '--OPTIMIZER--';
    var actionValue = 'cbio_optimize_images';
    var showBulkOptions = typeof bulkData.show_bulk_options !== "undefined" ? !!bulkData.show_bulk_options : true;

    var selects = document.querySelectorAll('select[name="action"], select[name="action2"]');
    selects.forEach(function(select) {
        for (var i = select.options.length - 1; i >= 0; i--) {
            if (select.options[i].value === actionValue || select.options[i].value === 'cbio_separator') {
                select.remove(i);
            }
        }

        if (showBulkOptions) {
            var separator = document.createElement("option");
            separator.disabled = true;
            separator.value = "cbio_separator";
            separator.textContent = separatorText;
            separator.style.fontWeight = "bold";
            separator.style.color = "#555";
            separator.style.backgroundColor = "#f1f1f1";
            select.add(separator);

            var option = document.createElement("option");
            option.value = actionValue;
            option.textContent = (bulkData.optimize_label || "Optimize Selected Images");
            select.add(option);
        }
    });
});