/*
 * BlueWorx Banners.
 *
 * Two jobs:
 *   1. Insert portal-placement banners into SureDash's client-rendered portal.
 *   2. Handle dismissal for every banner on the page, wherever it came from.
 *
 * Admin-only console diagnostics are attached when window.blueworxBanners.debug
 * is present. Regular referees get no console output at all.
 */
(function () {
  var cfg = window.blueworxBanners || {};
  var debug = cfg.debug || null;

  function log() {
    if (!debug) {
      return;
    }
    var args = Array.prototype.slice.call(arguments);
    args.unshift('[WSO Banners]');
    args.push(debug);
    console.log.apply(console, args);
  }

  /* --- Portal placement ------------------------------------------------ */

  var portal = cfg.portal || [];

  // Finds the portal's main content column and returns a short description of
  // where the markup landed, or null when no target exists yet.
  function place() {
    if (document.querySelector('[data-bw-banner][data-bw-placed]')) {
      return 'already present';
    }

    var markup = portal.join('');
    if (!markup) {
      return null;
    }

    var column = document.querySelector('.portal-container .portal-no-space-wrapper')
      || document.querySelector('.portal-container .wp-block-column:not(.portal-sidebar)');

    if (column) {
      var header = column.querySelector('.portal_header');
      if (header && header.parentNode === column) {
        header.insertAdjacentHTML('afterend', markup);
        return 'after .portal_header';
      }
      column.insertAdjacentHTML('afterbegin', markup);
      return 'top of portal main column';
    }

    var body = document.querySelector('.portal-body-container');
    if (body) {
      body.insertAdjacentHTML('afterbegin', markup);
      return 'top of .portal-body-container (fallback)';
    }

    return null;
  }

  function markPlaced() {
    var nodes = document.querySelectorAll('[data-bw-banner]');
    for (var i = 0; i < nodes.length; i++) {
      nodes[i].setAttribute('data-bw-placed', '1');
    }
  }

  if (portal.length) {
    var where = place();
    if (where) {
      markPlaced();
      log('Inserted ' + portal.length + ' banner(s) ' + where + '.');
    } else {
      // Watch for late SureDash rendering, with a 10-second cutoff so we never
      // observe indefinitely.
      var placed = false;
      var observer = new MutationObserver(function () {
        var w = place();
        if (w) {
          placed = true;
          markPlaced();
          log('Inserted ' + portal.length + ' banner(s) ' + w + '.');
          observer.disconnect();
        }
      });

      setTimeout(function () {
        observer.disconnect();
        if (!placed) {
          log('Banners should render but no portal target was found.');
        }
      }, 10000);

      observer.observe(document.documentElement, { childList: true, subtree: true });
    }
  } else {
    log('No portal banners for this viewer.');
  }

  /* --- Dismissal ------------------------------------------------------- */

  // Delegated, so it covers banners inserted after this script ran.
  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('.bw-bn__dismiss') : null;
    if (!button) {
      return;
    }

    var banner = button.closest('[data-bw-banner]');
    if (!banner) {
      return;
    }

    var id = parseInt(banner.getAttribute('data-bw-banner'), 10);
    banner.parentNode.removeChild(banner);

    if (!id || !cfg.restUrl) {
      return;
    }

    // Logged-out viewers get no nonce: a guest nonce is the same for everyone
    // and goes stale in a cached page, which WordPress answers with a 403.
    // Sending no header at all makes the call plainly unauthenticated, which is
    // what the guest cookie path expects.
    var headers = { 'Content-Type': 'application/json' };
    if (cfg.nonce) {
      headers['X-WP-Nonce'] = cfg.nonce;
    }

    // Fire and forget — a failed record just means the banner reappears next
    // load, which is better than blocking the UI on a network round trip.
    fetch(cfg.restUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: JSON.stringify({ id: id })
    }).catch(function () {});
  });
})();
