(function () {
    'use strict';

    const config = window.blueworxLevel4Guard;
    if (!config || !Array.isArray(config.priceIds)) {
        return;
    }

    const blockedLevel4Prices = new Set(config.priceIds);
    const observedRoots = new WeakSet();
    let scanTimer = 0;
    let retryTimer = 0;
    let retries = 0;

    function isCurrentChoice(choice) {
        return choice.hasAttribute('checked') || Boolean(choice.querySelector('input[checked], input:checked'));
    }

    function getChoiceText(choice) {
        return (choice.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function isBlockedChoice(choice) {
        const priceId = choice.getAttribute('value') || '';

        if (blockedLevel4Prices.has(priceId)) {
            return true;
        }

        return getChoiceText(choice).indexOf('Level 4/5') !== -1;
    }

    // Collect the document plus any open shadow roots, descending only through
    // custom elements (tag names contain a hyphen) — they are the only hosts
    // that can hold a shadow root. This avoids walking every node in the whole
    // document on each scan, which is what made the previous version expensive.
    function collectRoots(root, roots) {
        if (!root || !root.querySelectorAll) {
            return;
        }

        roots.push(root);
        observeRoot(root);

        const nodes = root.querySelectorAll('*');
        for (let i = 0; i < nodes.length; i++) {
            const node = nodes[i];
            if (node.shadowRoot && node.tagName.indexOf('-') !== -1) {
                collectRoots(node.shadowRoot, roots);
            }
        }
    }

    function observeRoot(root) {
        if (observedRoots.has(root)) {
            return;
        }

        observedRoots.add(root);
        new MutationObserver(scheduleScan).observe(root, {
            childList: true,
            subtree: true
        });
    }

    function scan() {
        const roots = [];

        collectRoots(document, roots);

        roots.forEach(function (root) {
            root.querySelectorAll('sc-choice').forEach(function (choice) {
                if (!isBlockedChoice(choice) || isCurrentChoice(choice)) {
                    return;
                }

                choice.remove();
            });
        });
    }

    function scheduleScan() {
        if (scanTimer) {
            return;
        }

        scanTimer = window.setTimeout(function () {
            scanTimer = 0;
            scan();
        }, 150);
    }

    // The blind retry loop only covers the initial render window (SureCart can
    // render its choices a little after load). Re-renders after that are caught
    // by the mutation observers, so the poll is bounded instead of perpetual.
    function startRetryScan() {
        retryTimer = window.setInterval(function () {
            retries++;
            scan();

            if (retries >= 20) {
                window.clearInterval(retryTimer);
                retryTimer = 0;
            }
        }, 500);
    }

    function start() {
        scan();
        startRetryScan();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
