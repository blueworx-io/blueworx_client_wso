(function () {
  var selector = (window.blueworxSso && window.blueworxSso.selector)
    ? window.blueworxSso.selector
    : '.mo_oauth_login_button_text_widget';

  function updateText(el) {
    if (!el) return;

    var original = el.textContent;
    var updated = original.replace('SSO', '').trim();

    if (original !== updated) {
      el.textContent = updated;
    }
  }

  // Run immediately if already in DOM
  var el = document.querySelector(selector);
  if (el) {
    updateText(el);
    return;
  }

  // Watch for element being added (runs before visible paint)
  var observer = new MutationObserver(function () {
    var el = document.querySelector(selector);
    if (el) {
      updateText(el);
      observer.disconnect();
    }
  });

  // Safety timeout: disconnect after 10 seconds to avoid observing indefinitely
  setTimeout(function () {
    observer.disconnect();
  }, 10000);

  observer.observe(document.documentElement, {
    childList: true,
    subtree: true
  });
})();
