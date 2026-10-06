document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('cbio_generate_bulk_alt_text');
    var status = document.getElementById('cbio_generate_bulk_alt_text_status');
    var progressWrap = document.getElementById('cbio_generate_bulk_alt_text_progress');
    var progressBar = document.getElementById('cbio_generate_bulk_alt_text_progress_bar');
    var progressText = document.getElementById('cbio_generate_bulk_alt_text_progress_text');

    if (btn && !btn.dataset.altHandlerAttached) {
        btn.dataset.altHandlerAttached = "1";
        btn.addEventListener('click', function () {
            var nonce = window.cbioAltTextAjax && window.cbioAltTextAjax.nonce ? window.cbioAltTextAjax.nonce : '';
            var i18n = window.cbioAltTextAjax && window.cbioAltTextAjax.i18n ? window.cbioAltTextAjax.i18n : {};
            var useAi        = !!(window.cbioAltTextAjax && window.cbioAltTextAjax.useAi);
            var confirmMsg   = (useAi ? i18n.confirmAi : i18n.confirm) || 'Generate alt text for all images that do not have it?';
            var generatingMsg= i18n.generating|| 'Generating...';
            var generatedMsg = i18n.generated || 'Alt text generated for';
            var imagesMsg    = i18n.images    || 'images.';
            var errorMsg     = i18n.error     || 'Error generating alt text.';

            if (!confirm(confirmMsg)) return;

            btn.disabled = true;
            if (status) status.textContent = generatingMsg;
            if (progressBar) progressBar.style.width = "1%";
            if (progressText) progressText.textContent = generatingMsg;
            if (progressWrap) progressWrap.style.display = "block";

            function updateProgress(percent, message) {
                if (progressBar) progressBar.style.width = (Math.min(percent, 100)) + "%";
                if (progressText) progressText.textContent = message || "";
            }
            function hideProgress() {
                if (progressWrap) {
                    setTimeout(function () {
                        progressWrap.style.display = "none";
                        if (progressBar) progressBar.style.width = "0%";
                        if (progressText) progressText.textContent = "";
                    }, 1500);
                }
            }

            function batchRequest() {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', window.ajaxurl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.responseType = 'json';
                xhr.onload = function () {
                    if (xhr.response && xhr.response.success) {
                        var data = xhr.response.data;
                        var progress = data && data.progress !== undefined ? data.progress : 0;
                        var total = data && data.batch_total ? data.batch_total : '';
                        var updated = data && data.updated ? data.updated : 0;
                        updateProgress(progress,
                            generatingMsg + " " + progress + "%..." + (total ? (" (" + updated + "/" + total + ")") : "")
                        );
                        if (data && data.completed) {
                            var aiErrors = data && data.ai_errors ? data.ai_errors : 0;
                            if (status) status.textContent = generatedMsg + " " + updated + " " + imagesMsg + (aiErrors ? " " + (i18n.aiErrors || 'AI errors:') + " " + aiErrors : "");
                            updateProgress(100, "Completed!");
                            setTimeout(function () {
                                hideProgress();
                                location.reload();
                            }, aiErrors ? 4000 : 1700);
                            btn.disabled = false;
                        } else {
                            setTimeout(batchRequest, 120);
                        }
                    } else {
                        updateProgress(0, errorMsg);
                        if (status) status.textContent = errorMsg;
                        btn.disabled = false;
                        hideProgress();
                    }
                };
                xhr.onerror = function () {
                    updateProgress(0, errorMsg);
                    if (status) status.textContent = errorMsg;
                    btn.disabled = false;
                    hideProgress();
                };
                xhr.send("action=cbio_generate_bulk_alt_text&nonce=" + encodeURIComponent(nonce));
            }

            batchRequest();
        });
    }

    document.querySelectorAll('.cbio-generate-alt-btn').forEach(function (btn) {
        if (!btn.dataset.altSingleHandlerAttached) {
            btn.dataset.altSingleHandlerAttached = "1";
            btn.addEventListener('click', function () {
                var attachmentId = btn.getAttribute('data-attachment-id');
                var altDisplay = document.getElementById('cbio-alt-text-' + attachmentId);
                btn.disabled = true;
                var originalText = btn.textContent;
                btn.textContent = '...';
                var xhr = new XMLHttpRequest();
                xhr.open('POST', window.cbioAltColumn.ajax_url, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.responseType = 'json';
                xhr.onload = function () {
                    btn.disabled = false;
                    btn.textContent = originalText;
                    if (xhr.response && xhr.response.success && xhr.response.data && xhr.response.data.alt) {
                        if (altDisplay) altDisplay.textContent = xhr.response.data.alt;
                        if (xhr.response.data.warning) alert(xhr.response.data.warning);
                    } else {
                        alert(xhr.response && xhr.response.data && xhr.response.data.message ? xhr.response.data.message : 'Error');
                    }
                };
                xhr.onerror = function () {
                    btn.disabled = false;
                    btn.textContent = originalText;
                    alert('Error');
                };
                var nonce = window.cbioAltColumn ? window.cbioAltColumn.nonce : '';
                xhr.send("action=cbio_generate_alt_text_single&attachment_id=" + encodeURIComponent(attachmentId) + "&nonce=" + encodeURIComponent(nonce));
            });
        }
    });

    var aiSettings = document.getElementById('cbio-ai-settings');
    document.querySelectorAll('input[name="cbio_alt_method"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (aiSettings) aiSettings.hidden = radio.value !== 'ai' || !radio.checked;
        });
    });

    var providerSelect = document.getElementById('cbio_ai_provider');
    var modelInput = document.getElementById('cbio_ai_model');
    var keysLink = document.getElementById('cbio_ai_keys_link');
    if (providerSelect) {
        providerSelect.addEventListener('change', function () {
            var option = providerSelect.options[providerSelect.selectedIndex];
            if (modelInput) {
                modelInput.value = '';
                modelInput.placeholder = option.getAttribute('data-model') || '';
            }
            if (keysLink) {
                keysLink.href = option.getAttribute('data-keys-url') || '#';
                keysLink.textContent = option.getAttribute('data-keys-url') || '';
            }
            fillModels([]);
        });
    }

    var modelsList = document.getElementById('cbio_ai_models_list');
    var refreshModels = document.getElementById('cbio_ai_refresh_models');
    var modelsStatus = document.getElementById('cbio_ai_models_status');

    function fillModels(models) {
        if (!modelsList) return;
        while (modelsList.firstChild) modelsList.removeChild(modelsList.firstChild);
        models.forEach(function (id) {
            var opt = document.createElement('option');
            opt.value = id;
            modelsList.appendChild(opt);
        });
    }

    function loadModels(refresh) {
        var cfg = window.cbioAltTextAjax || {};
        var i18n = cfg.i18n || {};
        if (!providerSelect || !modelInput) return;
        var provider = providerSelect.value;
        if (provider !== modelInput.getAttribute('data-saved-provider')) {
            if (refresh && modelsStatus) modelsStatus.textContent = i18n.saveFirst || 'Save the settings first.';
            return;
        }
        if (refreshModels) refreshModels.disabled = true;
        if (modelsStatus && refresh) modelsStatus.textContent = i18n.loadingModels || 'Loading...';
        var xhr = new XMLHttpRequest();
        xhr.open('POST', window.ajaxurl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.responseType = 'json';
        xhr.onload = function () {
            if (refreshModels) refreshModels.disabled = false;
            var res = xhr.response;
            if (res && res.success && res.data && res.data.models) {
                fillModels(res.data.models);
                if (modelsStatus) modelsStatus.textContent = refresh ? res.data.models.length + ' ' + (i18n.modelsFound || 'models available.') : '';
            } else if (modelsStatus && refresh) {
                modelsStatus.textContent = res && res.data && res.data.message ? res.data.message : (i18n.error || 'Error');
            }
        };
        xhr.onerror = function () {
            if (refreshModels) refreshModels.disabled = false;
        };
        xhr.send('action=cbio_ai_list_models&provider=' + encodeURIComponent(provider) + '&refresh=' + (refresh ? '1' : '') + '&nonce=' + encodeURIComponent(cfg.testNonce || ''));
    }

    if (refreshModels) {
        refreshModels.addEventListener('click', function () { loadModels(true); });
        if (!refreshModels.disabled) loadModels(false);
    }

    var testBtn = document.getElementById('cbio_ai_test');
    var testResult = document.getElementById('cbio_ai_test_result');
    if (testBtn && !testBtn.dataset.aiTestAttached) {
        testBtn.dataset.aiTestAttached = "1";
        testBtn.addEventListener('click', function () {
            var cfg = window.cbioAltTextAjax || {};
            var i18n = cfg.i18n || {};
            testBtn.disabled = true;
            if (testResult) testResult.textContent = i18n.testing || 'Testing...';
            var xhr = new XMLHttpRequest();
            xhr.open('POST', window.ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.responseType = 'json';
            xhr.onload = function () {
                testBtn.disabled = false;
                var res = xhr.response;
                if (!testResult) return;
                if (res && res.success && res.data) {
                    testResult.textContent = (i18n.testOk || 'OK:') + ' "' + res.data.alt + '"';
                } else {
                    testResult.textContent = res && res.data && res.data.message ? res.data.message : (i18n.error || 'Error');
                }
            };
            xhr.onerror = function () {
                testBtn.disabled = false;
                if (testResult) testResult.textContent = i18n.error || 'Error';
            };
            xhr.send('action=cbio_ai_test_connection&nonce=' + encodeURIComponent(cfg.testNonce || ''));
        });
    }
});
