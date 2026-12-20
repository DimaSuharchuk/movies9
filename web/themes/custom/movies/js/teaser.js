(() => {
  'use strict';

  const selector = 'a:is([data-redirect], [href]):not([download])';
  const destinations = new Map();
  const nodePath = /^\/(?:uk\/|en\/)?node\/[1-9]\d*$/;
  const randomPath = /^\/(?:uk\/|en\/)?random$/;
  let randomPending;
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

  function warmImage(src, size = 'w400') {
    const format = /(\/images|^https:\/\/image\.tmdb\.org\/t\/p)\/w(?:92|185|400)\//;

    if (!src || !format.test(src)) {
      return;
    }

    const url = src.replace(format, '$1/' + size + '/');

    if (
      size === 'w400'
      && new URL(url, location.href).origin === location.origin
    ) {
      warmPoster(url);

      return;
    }

    const image = new Image();
    image.fetchPriority = 'low';
    image.src = url;
  }

  async function warmPoster(url) {
    try {
      // Follow the first redirect to warm the CDN fallback for a quick click.
      const response = await fetch(url, {
        mode: 'no-cors',
        priority: 'low',
        headers: { Accept: 'image/avif,image/webp,image/*,*/*;q=0.8' },
      });

      if (response.type !== 'opaque') {
        await response.arrayBuffer();

        return;
      }

      // Only a cross-origin fallback needs a second chance to cache the AVIF.
      await new Promise(resolve => setTimeout(resolve, 1200));

      if (!document.hidden) {
        const local = await fetch(url, { priority: 'low', redirect: 'manual' });
        await local.arrayBuffer();
      }
    }
    catch {
      // The destination page still loads the image normally.
    }
  }

  function warmPosters(html, catalog) {
    // Keep all other images and scripts inert while locating the poster.
    const template = document.createElement('template');
    template.innerHTML = html;

    if (catalog) {
      const cards = template.content.querySelectorAll('.node-teaser img');

      for (const card of Array.from(cards).slice(0, 12)) {
        warmImage(card.src, 'w185');
      }

      return;
    }

    warmImage(template.content.querySelector('.media-poster img')?.src);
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
    const catalog = /^\/(?:uk|en|home|movie|tv|animation)?$/.test(path);

    if (!collection && !direct && !media && !catalog) {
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
      promise: prefetch(url, redirect, !media, catalog),
    };

    if (media || direct) {
      warmImage(link.querySelector('img')?.src);
    }

    await pending.promise;
    pending = null;

    if (candidate !== link && !hoverTimer && candidate?.matches(':hover')) {
      warm(candidate);
    }
  }

  async function prefetch(url, redirect, direct, catalog = false) {
    try {
      const response = await fetch(url, {
        mode: 'same-origin',
        priority: 'low',
        // A stalled response must not block all subsequent warmups.
        signal: AbortSignal.timeout(10000),
      });
      const destination = new URL(response.url);
      const isNode = nodePath.test(destination.pathname);

      if (
        response.status === 200
        && (direct ? destination.href === url.href : isNode)
      ) {
        if (catalog || randomPath.test(redirect)) {
          warmPosters(await response.text(), catalog);

          return destination.pathname;
        }

        await response.arrayBuffer();
        destinations.set(redirect, destination.href);
      }
    }
    catch {
      // Navigation still uses the original redirect if prefetching fails.
    }
  }

  function savedRandom(redirect) {
    const path = localStorage.getItem('movies:' + redirect);
    const prefix = redirect.replace(/random$/, 'node/');

    if (nodePath.test(path) && path.startsWith(prefix)) {
      return path;
    }
  }

  function prepareRandom() {
    const link = document.getElementById('random-movie-button');
    const redirect = link?.getAttribute('href');

    if (!randomPath.test(redirect)) {
      return;
    }

    const key = 'movies:' + redirect;

    // Another tab may have filled the reserve while we waited for the lock.
    async function fillRandom() {
      if (savedRandom(redirect)) {
        return;
      }

      const path = await prefetch(new URL(link.href), redirect, false);

      if (path) {
        localStorage.setItem(key, path);
      }
    }

    const promise = navigator.locks
      ? navigator.locks.request(key, fillRandom)
      : fillRandom();

    randomPending = {
      redirect,
      promise: promise.catch(() => {
        // Storage or locking may be unavailable.
      }),
    };
  }

  function follow(redirect) {
    let destination = destinations.get(redirect);

    if (randomPath.test(redirect)) {
      try {
        destination = savedRandom(redirect);
        localStorage.removeItem('movies:' + redirect);
      }
      catch {
        // Fall back to the original random route.
      }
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

    const redirect = source(link);
    const destination = destinations.get(redirect);

    if (destination && link.href !== destination) {
      event.preventDefault();
      follow(redirect);

      return;
    }

    const warmup = randomPath.test(redirect) ? randomPending : pending;

    if (warmup?.redirect !== redirect) {
      return;
    }

    event.preventDefault();
    navigation = event;
    await waitForWarmup(warmup.promise);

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

  function scheduleHover(link) {
    cancelHover();

    if (!link || scrollTimer || document.hidden) {
      return;
    }

    candidate = link;
    hoverTimer = setTimeout(() => {
      hoverTimer = null;

      if (!pending && link.matches(':hover')) {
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
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', prepareRandom);
    }
    else {
      prepareRandom();
    }

    window.addEventListener('pageshow', (event) => {
      if (event.persisted) {
        prepareRandom();
      }
    });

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
