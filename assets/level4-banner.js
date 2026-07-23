(function () {
  var cfg = window.blueworxLevel4;
  if (!cfg) {
    return;
  }

  // A debug object is present only for admins (manage_options). Regular
  // referees get no console output at all — insertion stays silent for them.
  var debug = cfg.debug || null;

  function log(kind, detail) {
    if (!debug) {
      return;
    }
    if (kind === 'inserted') {
      console.log('[WSO Level 4] Banner inserted (' + detail + ').', debug);
    } else if (kind === 'hidden') {
      console.log('[WSO Level 4] Banner NOT shown for this user. Level 4 state:', debug);
    } else if (kind === 'no-target') {
      console.warn('[WSO Level 4] Banner should render but no portal target was found — nothing inserted. Level 4 state:', debug);
    }
  }

  // Nothing to insert (banner is gated off for this user) — report state, stop.
  if (!cfg.render || !cfg.html) {
    log('hidden');
    return;
  }

  // Insert the banner once. Returns a short description of where it landed, or
  // null when no portal target could be found.
  function place() {
    if (document.getElementById('bw-l4-banner')) {
      return 'already present';
    }

    // Portal main content column = the non-sidebar column of the portal container.
    var column = document.querySelector('.portal-container .portal-no-space-wrapper')
      || document.querySelector('.portal-container .wp-block-column:not(.portal-sidebar)');

    if (column) {
      var header = column.querySelector('.portal_header');
      if (header && header.parentNode === column) {
        header.insertAdjacentHTML('afterend', cfg.html);
        return 'after .portal_header';
      }
      column.insertAdjacentHTML('afterbegin', cfg.html);
      return 'top of portal main column';
    }

    // Fallback: top of the whole portal block.
    var portal = document.querySelector('.portal-body-container');
    if (portal) {
      portal.insertAdjacentHTML('afterbegin', cfg.html);
      return 'top of .portal-body-container (fallback)';
    }

    return null;
  }

  // Try immediately (script loads in the footer, so the portal is usually present).
  var where = place();
  if (where) {
    log('inserted', where);
    return;
  }

  // Watch for late SureDash rendering.
  var placed = false;
  var observer = new MutationObserver(function () {
    var w = place();
    if (w) {
      placed = true;
      log('inserted', w);
      observer.disconnect();
    }
  });

  // Safety timeout: stop observing after 10 seconds to avoid observing indefinitely.
  setTimeout(function () {
    observer.disconnect();
    if (!placed && !document.getElementById('bw-l4-banner')) {
      log('no-target');
    }
  }, 10000);

  observer.observe(document.documentElement, {
    childList: true,
    subtree: true
  });
})();
