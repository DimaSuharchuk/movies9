((Drupal, once) => {
  'use strict';

  function init(catalog) {
    const filters = [...catalog.querySelectorAll('input[type=checkbox]')];
    const grid = catalog.querySelector('[data-results]');
    const pager = grid.querySelector('.more-button-wrapper');
    const more = pager.querySelector('button');
    const retry = catalog.querySelector('.mvs-button');
    let seen = catalog.dataset.seen;
    let pending;

    async function load(append, push = false) {
      pending?.abort();
      const request = new AbortController();
      pending = request;
      more.disabled = true;
      retry.hidden = true;
      grid.setAttribute('aria-busy', 'true');

      const url = new URL(location.href);
      for (const key of [...url.searchParams.keys()]) {
        if (key.startsWith('field_genres_target_id[')) url.searchParams.delete(key);
      }
      const genres = filters.filter(input => input.checked).map(input => input.value);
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
        if (!response.ok) throw new Error(response.statusText);
        const batch = await response.json();
        if (request.signal.aborted) return;

        if (!append) {
          grid.replaceChildren(pager);
          seen = '';
        }
        pager.insertAdjacentHTML('beforebegin', batch.html);
        seen = [seen, ...batch.ids].filter(Boolean).join(',');
        pager.hidden = !batch.more;
        if (push) history.pushState(null, '', url);
      }
      catch (error) {
        if (request.signal.aborted) return;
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

    more.addEventListener('click', () => load(true));
    catalog.addEventListener('change', event => {
      if (event.target.matches('input[type=checkbox]')) load(false, true);
    });
    window.addEventListener('popstate', () => {
      const params = new URL(location.href).searchParams;
      const selected = params.get('genres')?.split(',') ||
        [...params].filter(([key]) => key.startsWith('field_genres_target_id[')).map(([, id]) => id);
      filters.forEach(input => input.checked = selected.includes(input.value));
      load(false);
    });
  }

  Drupal.behaviors.catalog = {
    attach(context) {
      once('catalog', '.catalog', context).forEach(init);
    },
  };
})(Drupal, once);
