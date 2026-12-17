/*
 * sold_products_private_accounts_public.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
async function forceLandscapeIfPossible() {
    if (!screen.orientation || !screen.orientation.lock) {
        return;
    }

    if (window.matchMedia('(orientation: portrait)').matches) {
        try {
            if (document.documentElement.requestFullscreen) {
                await document.documentElement.requestFullscreen();
            }
            await screen.orientation.lock('landscape');
        } catch (error) {
            // Some browsers require a user gesture; fallback to overlay only.
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    forceLandscapeIfPossible();
});

})();
