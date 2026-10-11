<?php defined( 'ABSPATH' ) || exit; ?>
image_protector_removeNoScriptParam();
function image_protector_removeNoScriptParam() {
    let currentUrl = window.location.href;
    const noScriptParamWithQuestion = '?no-script=43534534';
    if (currentUrl.includes(noScriptParamWithQuestion)) {
        currentUrl = currentUrl.replace(noScriptParamWithQuestion, '');
    }
    const noScriptParamWithAmpersand = '&no-script=43534534';
    if (currentUrl.includes(noScriptParamWithAmpersand)) {
        currentUrl = currentUrl.replace(noScriptParamWithAmpersand, '');
    }
    window.location.replace(currentUrl);
}