((Drupal, once) => {
  'use strict';

  function init(catalog) {
    const filters = [...catalog.querySelectorAll('input[type=checkbox]')];
    const limit = Number(catalog.dataset.genreLimit);
    const grid = catalog.querySelector('[data-results]');
    const pager = grid.querySelector('.more-button-wrapper');
    const more = pager.querySelector('button');
    const retry = catalog.querySelector('.mvs-button');
    let seen = catalog.dataset.seen;
    let pending;

    function updateFilters() {
      const selected = filters.filter(input => input.checked);

      for (const input of filters) {
        input.disabled = !input.checked && selected.length >= limit;
      }

      return selected.map(input => input.value);
    }

    async function load(append, push = false) {
      pending?.abort();
      const request = new AbortController();
      pending = request;
      more.disabled = true;
      retry.hidden = true;
      grid.setAttribute('aria-busy', 'true');

      const url = new URL(location.href);

      for (const key of [...url.searchParams.keys()]) {
        if (key.startsWith('field_genres_target_id[')) {
          url.searchParams.delete(key);
        }
      }

      const genres = updateFilters();

      if (genres.length) {
        url.searchParams.set('genres', genres.join(','));
      }
      else {
        url.searchParams.delete('genres');
      }

      try {
        const response = await fetch(url, {
          method: 'POST',
          body: new URLSearchParams({seen: append ? seen : ''}),
          signal: request.signal,
        });

        if (!response.ok) {
          throw new Error(response.statusText);
        }

        const batch = await response.json();

        if (request.signal.aborted) {
          return;
        }

        if (!append) {
          grid.replaceChildren(pager);
          seen = '';
        }

        const template = document.createElement('template');
        template.innerHTML = batch.html;
        Drupal.attachBehaviors(template.content);
        pager.before(template.content);
        seen = [seen, ...batch.ids].filter(Boolean).join(',');
        pager.hidden = !batch.more;

        if (push) {
          history.pushState(null, '', url);
        }
      }
      catch {
        if (request.signal.aborted) {
          return;
        }

        pager.hidden = true;
        retry.hidden = false;
        retry.onclick = () => load(append, push);
      }
      finally {
        if (pending === request) {
          grid.removeAttribute('aria-busy');
          more.disabled = false;
        }
      }
    }

    updateFilters();
    more.addEventListener('click', () => load(true));

    catalog.addEventListener('change', event => {
      if (event.target.matches('input[type=checkbox]')) {
        load(false, true);
      }
    });

    window.addEventListener('popstate', () => {
      const params = new URL(location.href).searchParams;
      const selected = params.get('genres')?.split(',') ||
        [...params].filter(([key]) => key.startsWith('field_genres_target_id[')).map(([, id]) => id);
      const available = new Set(filters.map(input => input.value));
      const ids = [...new Set(selected)].filter(id => available.has(id)).slice(0, limit);

      for (const input of filters) {
        input.checked = ids.includes(input.value);
      }

      load(false);
    });
  }

  Drupal.behaviors.catalog = {
    attach(context) {
      once('catalog', '.catalog', context).forEach(init);
    },
  };
})(Drupal, once);
