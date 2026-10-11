<?php
defined('ABSPATH') || exit;

$cbio_pi_protected_ids = ( isset( $this ) && isset( $this->page_ids ) ) ? array_map( 'intval', array_keys( $this->page_ids ) ) : array();
?>
class CodingBunnyImageProtector {
    constructor(options = {}) {
        const {
            screenshotExtensionWarning = <?php echo wp_json_encode(__('Screenshot protection active', 'coding-bunny-image-optimizer-lite')); ?>,
            imageProtectedText = <?php echo wp_json_encode(cbio_cbip_get_label()); ?>,
            features = <?php $cbio_pi_settings = cbio_cbip_get_settings(); echo wp_json_encode(array('windowBlur' => !empty($cbio_pi_settings['window_blur']), 'devtools' => !empty($cbio_pi_settings['devtools']), 'shortcuts' => !empty($cbio_pi_settings['shortcuts']), 'print' => !empty($cbio_pi_settings['print']))); ?>,
            reloadOnFocus = <?php echo apply_filters('cbio_protector_refresh_on_focus', false) ? 'true' : 'false'; ?>,
            extensionAssetUrls = <?php echo wp_json_encode(array_values(array_filter((array) apply_filters('cbio_protector_screenshot_extension_urls', array()), 'is_string'))); ?>,
            protectedAttachmentIds = <?php echo wp_json_encode($cbio_pi_protected_ids); ?>
        } = options;

        this.screenshotExtensionWarning = screenshotExtensionWarning;
        this.imageProtectedText = imageProtectedText;
        this.features = features;
        this.reloadOnFocus = reloadOnFocus;
        this.extensionAssetUrls = extensionAssetUrls;
        this.protectedAttachmentIds = protectedAttachmentIds;
        this.cbipScreenshotExtension = false;
        this.activeKeys = new Set();
        this.lastEventTime = 0;
        this.COMBO_TIMEOUT = 1000;
        this.resizeTimer = null;
        this.scanRunning = false;
        this.restoreTimer = null;
        this.awaitingRestore = false;
        this.protectedAt = 0;
        this.serverPlaceholders = new URL(window.location.href).searchParams.has('cbipt');

        this.init();
    }

    init() {
        this.handleUrlParams();
        this.observeDom();
        this.addEventListeners();
        this.checkExtensions();
        this.initBackgroundProtection();
    }

    handleUrlParams() {
        const url = new URL(window.location.href);
        if (url.searchParams.has('cbipt')) {
            url.searchParams.delete('cbipt');
            window.history.replaceState({}, document.title, url.toString());
            if (!this.features.devtools || !this.isDevToolsOpen()) {
                window.location.replace(url.toString());
                return;
            }
            document.body.classList.add('devtools-open');
        }
        else if (this.features.devtools && this.isDevToolsOpen()) {
            const separator = url.href.includes("?") ? "&" : "?";
            window.location.href = url.href + separator + "cbipt=" + Date.now();
        }
        if (url.searchParams.has('no-script')) {
            url.searchParams.delete('no-script');
            window.location.href = url.toString();
        }
    }

    addEventListeners() {
        document.addEventListener('contextmenu', (e) => this.handleContextMenu(e));
        window.addEventListener('blur', () => setTimeout(() => this.handleBlurVisibilityChange(true), 0));
        document.addEventListener('visibilitychange', () => this.handleBlurVisibilityChange(false));
        ['pointermove', 'pointerdown', 'wheel'].forEach(type => {
            window.addEventListener(type, () => this.maybeRestoreAfterInteraction(), { passive: true });
        });
        window.addEventListener('focus', () => this.handleFocus());
        document.addEventListener('keydown', (e) => this.handleKeyDown(e));
        document.addEventListener('keyup', (e) => this.handleKeyUp(e));
        document.addEventListener('touchstart', (e) => this.handleTouchStart(e), { passive: true });
        window.addEventListener('resize', () => this.handleResize());
        if (this.features.print) {
            window.addEventListener('beforeprint', () => this.replaceProtectedImagesAndBackgrounds('print', true));
            window.addEventListener('afterprint', () => this.restoreProtectedImages());
        }
    }

    handleContextMenu(e) {
        if (
            (e.target.tagName === 'IMG' && e.target.src.includes('cbip-prot=1')) ||
            e.target.classList.contains('cbip-bg-protected') ||
            e.target.hasAttribute('data-cbip-bg')
        ) {
            e.preventDefault();
        }
    }

    handleBlurVisibilityChange(fromBlur) {
        if (!this.features.windowBlur) {
            return;
        }
        if (fromBlur) {
            const active = document.activeElement;
            if (active && active.tagName === 'IFRAME') {
                return;
            }
        } else if (document.visibilityState === 'visible') {
            return;
        }
        document.body.classList.add('cbip-out-of-window');
        this.replaceProtectedImagesAndBackgrounds(this.cbipScreenshotExtension ? 'screenshot_extension' : 'out_of_window', true);
    }

    handleFocus() {
        document.body.classList.remove('cbip-out-of-window');
        this.restoreProtectedImages();
        const now = Date.now();
        const lastReloadTime = parseInt(localStorage.getItem('cbip-reload-time') || '0');
        const reloadInterval = 1000;
        if(this.reloadOnFocus && now - lastReloadTime > reloadInterval) {
            localStorage.setItem('cbip-reload-time', now);
            window.location.href = window.location.href;
        }
    }

    isScreenshotShortcut(e) {
        const key = (e.key || '').toLowerCase();
        const code = e.code || '';
        if (key === 'printscreen' || code === 'PrintScreen' || key === 'snapshot') {
            return true;
        }
        const meta = e.metaKey || key === 'meta' || key === 'os';
        if (meta && e.shiftKey) {
            return true;
        }
        if ((e.ctrlKey || e.metaKey) && (code === 'KeyP' || key === 'p')) {
            return true;
        }
        return false;
    }

    handleKeyDown(e) {
        if (!this.features.shortcuts) {
            return;
        }
        if (this.isScreenshotShortcut(e)) {
            this.protectImages();
        } else if (!['shift', 'control', 'alt', 'meta', 'os'].includes((e.key || '').toLowerCase())) {
            this.maybeRestoreAfterInteraction();
        }
        if ((e.key || '').toLowerCase() === 'f12') {
            this.protectImages();
        }
        const now = Date.now();
        if (now - this.lastEventTime > this.COMBO_TIMEOUT) {
            this.activeKeys.clear();
        }
        this.lastEventTime = now;
        this.activeKeys.add(e.code);
        this.detectKeysCombo();
    }

    handleKeyUp(e) {
        this.activeKeys.delete(e.code);
        if (!this.features.shortcuts) {
            return;
        }
        const key = (e.key || '').toLowerCase();
        if (key === 'printscreen' || e.code === 'PrintScreen') {
            this.protectImages();
        }
    }

    maybeRestoreAfterInteraction() {
        if (!this.awaitingRestore || Date.now() - this.protectedAt < 1200 || !document.hasFocus()) {
            return;
        }
        this.awaitingRestore = false;
        this.restoreProtectedImages();
    }

    handleTouchStart(e) {
        if (e.touches.length === 3) {
            this.protectImages();
            const url = window.location.href;
            const separator = url.includes("?") ? "&" : "?";
            window.location.href = url + separator + "cbipt=" + Date.now();
        }
    }

    handleResize() {
        if (!this.features.devtools) {
            return;
        }
        if (this.resizeTimer) clearTimeout(this.resizeTimer);
        this.resizeTimer = setTimeout(() => {
            if (this.isDevToolsOpen()) {
                document.body.classList.add('devtools-open');
                document.body.classList.remove('devtools-closed');
                this.replaceProtectedImagesAndBackgrounds('dev_tools');
                setTimeout(() => this.scanProtectedBackgrounds(), 200);
                if (!this.serverPlaceholders && !window.location.search.includes('cbipt')) {
                    const url = window.location.href;
                    const separator = url.includes("?") ? "&" : "?";
                    window.location.href = url + separator + "cbipt=" + Date.now();
                }
            } else {
                const wasOpen = document.body.classList.contains('devtools-open') || this.serverPlaceholders;
                document.body.classList.add('devtools-closed');
                document.body.classList.remove('devtools-open');
                if (wasOpen) {
                    const clean = new URL(window.location.href);
                    clean.searchParams.delete('cbipt');
                    window.location.replace(clean.toString());
                }
            }
        }, 250);
    }

    async checkExtensions() {
        if (!Array.isArray(this.extensionAssetUrls) || this.extensionAssetUrls.length === 0) {
            return;
        }
        const results = await Promise.all(
            this.extensionAssetUrls.map(url => {
                return new Promise(resolve => {
                    const img = new Image();
                    const timeout = setTimeout(() => resolve({ url, found: false }), 100);
                    img.onload = () => {
                        clearTimeout(timeout);
                        resolve({ url, found: true });
                    };
                    img.onerror = () => {
                        clearTimeout(timeout);
                        resolve({ url, found: false });
                    };
                    img.src = url;
                });
            })
        );
        this.cbipScreenshotExtension = results.some(result => result.found);
    }

    observeDom() {
        const observer = new MutationObserver((mutations) => {
            if (this.scanRunning) return;
            let shouldScan = false;
            for (let i = 0; i < mutations.length; i++) {
                if (
                    mutations[i].addedNodes.length > 0 ||
                    (mutations[i].type === 'attributes' && mutations[i].attributeName === 'style')
                ) {
                    shouldScan = true;
                    break;
                }
            }
            if (shouldScan) {
                setTimeout(() => {
                    this.scanProtectedBackgrounds();
                    if (this.isDevToolsOpen()) {
                        this.replaceProtectedImagesAndBackgrounds('dev_tools');
                    }
                }, 50);
            }
        });
        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['style']
        });
    }

    scanProtectedBackgrounds() {
        if (this.scanRunning || !this.protectedAttachmentIds || this.protectedAttachmentIds.length === 0) return;
        this.scanRunning = true;
        const allElements = document.querySelectorAll('*:not([data-cbip-checked])');
        for (let i = 0; i < allElements.length; i++) {
            const element = allElements[i];
            element.setAttribute('data-cbip-checked', '1');
            if (element.hasAttribute('data-cbip-bg')) continue;
            const computedStyle = window.getComputedStyle(element);
            const bgImage = computedStyle.backgroundImage;
            if (bgImage && bgImage !== 'none') {
                const urlMatch = bgImage.match(/url\(['"]?([^'"]+)['"]?\)/);
                if (urlMatch && urlMatch[1]) {
                    const imageUrl = urlMatch[1];
                    if (imageUrl.includes('cbip-prot=1')) {
                        element.classList.add('cbip-bg-protected');
                        element.setAttribute('data-cbip-bg', '1');
                        continue;
                    }
                    if (imageUrl.includes('/uploads/')) {
                        const idStr = this.protectedAttachmentIds.join('|');
                        const regex = new RegExp(`-(${idStr})\\.|/(${idStr})/|\\?id=(${idStr})`);
                        if (regex.test(imageUrl)) {
                            element.classList.add('cbip-bg-protected');
                            element.setAttribute('data-cbip-bg', '1');
                        }
                    }
                }
            }
        }
        this.scanRunning = false;
    }

    initBackgroundProtection() {
        this.scanProtectedBackgrounds();
        [100, 500, 1000, 2000].forEach(t => setTimeout(() => this.scanProtectedBackgrounds(), t));
        window.addEventListener('load', () => this.scanProtectedBackgrounds());
    }

    replaceProtectedImagesAndBackgrounds(type, temporary = false) {
        if (!temporary) {
            document.querySelectorAll('[data-cbip-replaced="temp"]').forEach(img => img.setAttribute('data-cbip-replaced', '1'));
            document.querySelectorAll('[data-cbip-bg-replaced="temp"]').forEach(el => el.setAttribute('data-cbip-bg-replaced', '1'));
        }
        const protectedImages = document.querySelectorAll('img[src*="cbip-prot=1"]');
        protectedImages.forEach(img => this.transformImage(img, type, temporary));
        const protectedBg = document.querySelectorAll('.cbip-bg-protected, [data-cbip-bg="1"]');
        protectedBg.forEach(el => this.transformBackground(el, type, temporary));
    }

    protectImages() {
        if (this.restoreTimer) clearTimeout(this.restoreTimer);
        this.protectedAt = Date.now();
        this.awaitingRestore = true;
        this.replaceProtectedImagesAndBackgrounds('key_combination', true);
    }

    restoreProtectedImages() {
        if (document.body.classList.contains('devtools-open') || this.isDevToolsOpen()) return;
        document.querySelectorAll('img[data-cbip-replaced="temp"]').forEach(img => {
            const src = img.getAttribute('data-cbip-orig-src');
            const srcset = img.getAttribute('data-cbip-orig-srcset');
            const sizes = img.getAttribute('data-cbip-orig-sizes');
            if (srcset) img.setAttribute('srcset', srcset);
            if (sizes) img.setAttribute('sizes', sizes);
            if (src) img.src = src;
            ['data-cbip-orig-src', 'data-cbip-orig-srcset', 'data-cbip-orig-sizes', 'data-cbip-replaced'].forEach(a => img.removeAttribute(a));
        });
        document.querySelectorAll('[data-cbip-bg-replaced="temp"]').forEach(el => {
            el.style.backgroundImage = el.getAttribute('data-cbip-inline-bg') || '';
            el.style.backgroundSize = el.getAttribute('data-cbip-inline-bg-size') || '';
            el.style.backgroundPosition = el.getAttribute('data-cbip-inline-bg-position') || '';
            ['data-cbip-inline-bg', 'data-cbip-inline-bg-size', 'data-cbip-inline-bg-position', 'data-cbip-bg-replaced'].forEach(a => el.removeAttribute(a));
        });
    }

    isDevToolsOpen() {
        if (window.outerWidth < 768 && !navigator.platform.toLowerCase().includes("win") && !navigator.platform.toLowerCase().includes("mac")) return false;
        if (window.outerWidth - window.innerWidth > 300) return true;
        if (window.outerHeight - window.innerHeight > 300) return true;
        const start = +new Date();
        // Debug only: fill big array
        // console.log(Array(1000000).fill("devtools-detect"));
        const end = +new Date();
        if (end - start > 10) return true;
        if (window.outerWidth - window.innerWidth > 700 || window.outerHeight - window.innerHeight > 700) return true;
        return false;
    }

    getLabel(attackType) {
        return attackType === 'screenshot_extension' ? this.screenshotExtensionWarning : this.imageProtectedText;
    }

    buildPlaceholder(width, height, label) {
        const w = Math.max(1, Math.round(width) || 400);
        const h = Math.max(1, Math.round(height) || 300);
        const min = Math.min(w, h);
        const icon = Math.max(10, Math.min(28, min / 12));
        const pillH = icon * 1.8;
        const font = icon * 0.62;
        const show = min >= 140 && !!label;
        const textW = show ? label.length * font * 0.62 : 0;
        const padL = pillH * 0.32;
        const gap = show ? icon * 0.35 : 0;
        const padR = show ? pillH * 0.45 : pillH * 0.32;
        const pillW = padL + icon + gap + textW + padR;
        const pillX = (w - pillW) / 2;
        const pillY = (h - pillH) / 2;
        const iconX = pillX + padL;
        const iconY = pillY + (pillH - icon) / 2;
        const safe = String(label).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const n = v => Math.round(v * 100) / 100;
        let svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">`;
        svg += '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#eef1f5"/><stop offset="1" stop-color="#d9dee6"/></linearGradient></defs>';
        svg += '<rect width="100%" height="100%" fill="url(#g)"/>';
        svg += `<rect x="${n(pillX)}" y="${n(pillY)}" width="${n(pillW)}" height="${n(pillH)}" rx="${n(pillH / 2)}" fill="#ffffff" fill-opacity="0.9"/>`;
        svg += `<g transform="translate(${n(iconX)} ${n(iconY)}) scale(${n(icon / 24)})" fill="none" stroke="#1f2937" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10.5" width="14" height="10.5" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 15v2"/></g>`;
        if (show) {
            svg += `<text x="${n(iconX + icon + gap)}" y="${n(pillY + pillH / 2)}" dominant-baseline="central" font-family="system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif" font-size="${n(font)}" font-weight="600" fill="#1f2937">${safe}</text>`;
        }
        svg += '</svg>';
        return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
    }

    transformImage(imgElement, attackType, temporary = false) {
        if (imgElement.hasAttribute('data-cbip-replaced')) return;
        if (temporary) {
            imgElement.setAttribute('data-cbip-orig-src', imgElement.getAttribute('src') || '');
            if (imgElement.hasAttribute('srcset')) imgElement.setAttribute('data-cbip-orig-srcset', imgElement.getAttribute('srcset'));
            if (imgElement.hasAttribute('sizes')) imgElement.setAttribute('data-cbip-orig-sizes', imgElement.getAttribute('sizes'));
        }
        const rect = imgElement.getBoundingClientRect();
        const width = parseInt(imgElement.getAttribute('width'), 10) || Math.round(rect.width) || imgElement.naturalWidth || 400;
        const height = parseInt(imgElement.getAttribute('height'), 10) || Math.round(rect.height) || imgElement.naturalHeight || 300;
        const serverPlaceholder = imgElement.getAttribute('data-cbip-placeholder');
        imgElement.removeAttribute('srcset');
        imgElement.removeAttribute('sizes');
        imgElement.src = (attackType !== 'screenshot_extension' && serverPlaceholder) ? serverPlaceholder : this.buildPlaceholder(width, height, this.getLabel(attackType));
        imgElement.setAttribute('data-cbip-replaced', temporary ? 'temp' : '1');
    }

    transformBackground(element, attackType, temporary = false) {
        if (element.hasAttribute('data-cbip-bg-replaced')) return;
        if (temporary) {
            element.setAttribute('data-cbip-inline-bg', element.style.backgroundImage || '');
            element.setAttribute('data-cbip-inline-bg-size', element.style.backgroundSize || '');
            element.setAttribute('data-cbip-inline-bg-position', element.style.backgroundPosition || '');
        }
        element.setAttribute('data-cbip-bg-replaced', temporary ? 'temp' : '1');
        const placeholder = this.buildPlaceholder(element.offsetWidth || 400, element.offsetHeight || 300, this.getLabel(attackType));
        element.style.backgroundImage = 'url("' + placeholder + '")';
        element.style.backgroundSize = 'cover';
        element.style.backgroundPosition = 'center';
    }

    detectKeysCombo() {
        if (this.activeKeys.size >= 3) {
            const isCtrl = this.activeKeys.has("ControlLeft") || this.activeKeys.has("ControlRight");
            const isShift = this.activeKeys.has("ShiftLeft") || this.activeKeys.has("ShiftRight");
            const isMeta = this.activeKeys.has("MetaLeft") || this.activeKeys.has("MetaRight");
            const isAlt = this.activeKeys.has("AltLeft") || this.activeKeys.has("AltRight");
            if (
                (isCtrl && isShift && this.activeKeys.has("KeyI")) ||
                (isMeta && isShift && this.activeKeys.has("KeyC")) ||
                (isMeta && isShift && this.activeKeys.has("KeyI")) ||
                (isMeta && isAlt && this.activeKeys.has("KeyI")) ||
                (isMeta && isAlt && this.activeKeys.has("KeyC")) ||
                (isCtrl && isShift && this.activeKeys.has("KeyC"))
            ) {
                this.replaceProtectedImagesAndBackgrounds('key_combination');
            }
        }
    }
}

new CodingBunnyImageProtector();
<?php do_action('cbio_protector_custom_js'); ?>