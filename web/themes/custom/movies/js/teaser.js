(() => {
  'use strict';

  const selector = 'a:is([data-redirect], [href]):not([download])';
  const randomClick = 'movies.randomClick';
  const destinations = new Map();
  let candidate;
  let hoverTimer;
  let scrollTimer;
  let touchTimer;
  let pending;
  let navigation;
  let mouseActive = false;

  function cancelHover() {
    clearTimeout(hoverTimer);
    hoverTimer = null;
    candidate = null;
  }

  function source(link) {
    return link.dataset.redirect ?? link.getAttribute('href');
  }

  async function warm(link) {
    const redirect = source(link);

    if (destinations.has(redirect)) {
      return;
    }

    const path = redirect.replace(/^\/(uk|en)\//, '/');
    const direct = /^\/(person|node)\/[1-9]\d*$/.test(path);
    const collection = /^\/node\/[1-9]\d*\/collection$/.test(path);
    const media = /^\/redirect-handler\/(movie|tv)\/[1-9]\d*$/.test(path);

    if (!collection && !direct && !media && path !== '/random') {
      return;
    }

    const url = new URL(redirect, location.href);

    // Match Drupal's HTMX cache key. HTMX still owns the click and swap.
    if (collection) {
      const state = window.drupalSettings?.ajaxPageState;

      if (!state || link.dataset.hxGet !== redirect) {
        return;
      }

      for (const key of ['theme', 'theme_token', 'libraries']) {
        url.searchParams.set('ajax_page_state[' + key + ']', state[key]);
      }
    }

    pending = {
      redirect,
      collectionUrl: collection ? url.href : null,
      promise: prefetch(url, redirect, direct || collection),
    };
    await pending.promise;
    pending = null;

    if (candidate !== link && !hoverTimer && candidate?.matches(':hover')) {
      warm(candidate);
    }
  }

  async function prefetch(url, redirect, direct) {
    try {
      const response = await fetch(url, {
        mode: 'same-origin',
        priority: 'low',
        // A stalled response must not block all subsequent warmups.
        signal: AbortSignal.timeout(10000),
      });
      const destination = new URL(response.url);
      const isNode = /^\/(?:uk\/|en\/)?node\/[1-9]\d*$/.test(destination.pathname);

      if (
        response.status === 200
        && (direct ? destination.href === url.href : isNode)
      ) {
        await response.arrayBuffer();
        destinations.set(redirect, destination.href);
      }
    }
    catch {
      // Navigation still uses the original redirect if prefetching fails.
    }
  }

  function follow(redirect) {
    const destination = destinations.get(redirect);

    // Consume the draw so Back followed by another click gets a new movie.
    if (redirect.endsWith('/random')) {
      destinations.delete(redirect);
    }

    location.assign(destination ?? redirect);
  }

  async function waitForWarmup(promise) {
    let timer;
    const timeout = new Promise((resolve) => {
      timer = setTimeout(resolve, 1500);
    });

    await Promise.race([promise, timeout]);
    clearTimeout(timer);
  }

  // Let HTMX handle the swap, cancellation and errors as usual.
  document.addEventListener('htmx:before:request', event => {
    if (!pending?.collectionUrl) {
      return;
    }

    const { ctx } = event.detail;
    const url = new URL(ctx.request.action, document.baseURI);

    if (url.href !== pending.collectionUrl) {
      return;
    }

    const { promise } = pending;
    const send = ctx.fetch.bind(ctx);
    ctx.fetch = async (...args) => {
      await waitForWarmup(promise);

      return send(...args);
    };
  });

  // A new document may get neither pointerover nor :hover until the mouse moves.
  function restoreRandomHover() {
    try {
      const saved = sessionStorage.getItem(randomClick);

      if (!saved) {
        return;
      }

      sessionStorage.removeItem(randomClick);
      const { x, y, time } = JSON.parse(saved);

      if (Date.now() - time > 10000) {
        return;
      }

      const link = document.getElementById('random-movie-button');

      if (link?.contains(document.elementFromPoint(x, y))) {
        mouseActive = true;
        scheduleHover(link, true);
      }
    }
    catch {
      // Storage can be disabled. Normal pointer events still work.
    }
  }

  function cancelNavigation() {
    navigation = null;
  }

  async function followPending(event) {
    cancelNavigation();

    if (
      !event.isTrusted
      || event.defaultPrevented
      || event.button !== 0
      || event.ctrlKey
      || event.metaKey
      || event.shiftKey
      || event.altKey
      || !(event.target instanceof Element)
    ) {
      return;
    }

    const link = event.target.closest(selector);

    if (!link || link.target || link.dataset.hxGet) {
      return;
    }

    if (link.id === 'random-movie-button' && event.pointerType === 'mouse') {
      try {
        sessionStorage.setItem(randomClick, JSON.stringify({
          x: event.clientX,
          y: event.clientY,
          time: Date.now(),
        }));
      }
      catch {
        // Never block navigation when storage is unavailable.
      }
    }

    const redirect = source(link);
    const destination = destinations.get(redirect);

    if (destination && link.href !== destination) {
      event.preventDefault();
      follow(redirect);

      return;
    }

    if (redirect !== pending?.redirect) {
      return;
    }

    event.preventDefault();
    const { promise } = pending;
    navigation = event;
    await waitForWarmup(promise);

    if (navigation === event && link.isConnected && source(link) === redirect) {
      cancelNavigation();
      follow(redirect);
    }
  }

  document.addEventListener('click', followPending);
  window.addEventListener('pagehide', cancelNavigation);
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      cancelNavigation();
    }
  });

  function scheduleHover(link, restored = false) {
    cancelHover();

    if (!link || scrollTimer || document.hidden) {
      return;
    }

    candidate = link;
    hoverTimer = setTimeout(() => {
      hoverTimer = null;

      if (!pending && (restored || link.matches(':hover'))) {
        warm(link);
      }
    }, 125);
  }

  function trackPointer(event) {
    if (!event.isTrusted || event.pointerType !== 'mouse' || event.buttons) {
      return;
    }

    mouseActive = true;
    const link = event.target.closest(selector);

    if (link !== candidate) {
      scheduleHover(link);
    }
  }

  function resetPointer() {
    mouseActive = false;
    cancelTouch();
    cancelHover();
  }

  function cancelTouch() {
    clearTimeout(touchTimer);
  }

  function startTouch(event) {
    resetPointer();

    if (!event.isTrusted || event.pointerType !== 'touch' || !event.isPrimary) {
      return;
    }

    const link = event.target.closest(selector);

    if (!link || pending) {
      return;
    }

    // Give a swipe time to start before committing to a request.
    touchTimer = setTimeout(() => {
      if (link.isConnected && !pending && !document.hidden) {
        warm(link);
      }
    }, 50);
  }

  const connection = navigator.connection;

  if (
    !connection?.saveData
    && !['slow-2g', '2g'].includes(connection?.effectiveType)
  ) {
    restoreRandomHover();
    document.addEventListener('pointerover', trackPointer, true);
    document.addEventListener('pointerout', (event) => {
      if (!event.relatedTarget) {
        resetPointer();
      }
    }, true);

    document.addEventListener('pointerdown', startTouch, true);
    document.addEventListener('touchmove', cancelTouch, {
      capture: true,
      passive: true,
    });
    document.addEventListener('pointerup', cancelTouch, true);
    document.addEventListener('pointercancel', cancelTouch, true);
    document.addEventListener('visibilitychange', resetPointer);
    window.addEventListener('blur', resetPointer);
    document.addEventListener('scroll', () => {
      cancelTouch();

      if (!mouseActive) {
        return;
      }

      cancelHover();
      clearTimeout(scrollTimer);
      scrollTimer = setTimeout(() => {
        scrollTimer = null;

        if (mouseActive) {
          scheduleHover(document.querySelector(selector + ':hover'));
        }
      }, 150);
    }, { capture: true, passive: true });
  }

  // Keep teaser URLs out of the initial link list. Let the browser handle
  // navigation, modifiers and the context menu, including on appended cards.
  function activateTeaser(event) {
    if (!event.isTrusted || !(event.target instanceof Element)) {
      return;
    }

    if (
      event.type === 'keydown'
      && event.key !== 'Enter'
      && event.key !== 'ContextMenu'
      && !(event.shiftKey && event.key === 'F10')
    ) {
      return;
    }

    const link = event.target.closest('a[data-redirect]');

    if (link) {
      link.href = destinations.get(link.dataset.redirect) ?? link.dataset.redirect;
    }
  }

  for (const type of ['pointerdown', 'keydown', 'contextmenu', 'click', 'auxclick']) {
    document.addEventListener(type, activateTeaser, true);
  }

})();
