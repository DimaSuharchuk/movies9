((Drupal, once) => {
  Drupal.behaviors.moviesSearch = {
    attach(context) {
      once('movies-search', '#search-form', context).forEach(initSearch);
    },
  };

  function initSearch(form) {
    const input = form.elements.query;
    const reset = form.querySelector('#reset-search-input');
    const menu = form.querySelector('#search-type-menu');
    const summary = menu.querySelector('summary');
    const results = form.querySelector('#search-results');

    let token;
    let pending = false;
    let retrying = false;

    function showError() {
      const message = document.createElement('div');
      message.className = 'total-results';
      message.textContent = form.dataset.error;
      results.replaceChildren(message);

      if (form.contains(document.activeElement)) {
        showResults();
      }
    }

    async function startSearch() {
      if (pending) {
        return;
      }

      pending = true;

      try {
        const response = await fetch(form.dataset.tokenUrl, {
          headers: { 'HX-Request': 'true' },
        });

        if (response.ok && !response.redirected) {
          token = await response.text();
        }
      }
      catch {
        token = null;
      }
      finally {
        pending = false;
      }

      if (!phrase()) {
        return;
      }

      if (token) {
        form.requestSubmit();
      }
      else {
        showError();
      }
    }

    form.addEventListener('htmx:config:request', event => {
      event.detail.ctx.request.headers['X-CSRF-Token'] = token;
    });

    form.addEventListener('htmx:before:response', event => {
      const { raw, status } = event.detail.ctx.response;

      if (raw.ok && !raw.redirected) {
        retrying = false;

        return;
      }

      event.preventDefault();

      if (status === 403) {
        token = null;

        if (!retrying) {
          retrying = true;
          startSearch();

          return;
        }
      }

      retrying = false;
      showError();
    });

    function phrase() {
      return input.value.replace(/[./\\]/g, ' ').trim().toLowerCase();
    }

    function showResults() {
      results.style.display = 'block';
    }

    function hideResults() {
      results.style.display = 'none';
    }

    function selectType(option) {
      summary.textContent = option.labels[0].textContent.trim();
      menu.open = false;
    }

    function clearResults() {
      form.dispatchEvent(new Event('htmx:abort', { bubbles: true }));
      results.replaceChildren();
      hideResults();
    }

    input.addEventListener('input', event => {
      retrying = false;
      reset.classList.toggle('active', input.value !== '');

      if (!phrase()) {
        clearResults();
      }
      else if (!event.isComposing) {
        form.requestSubmit();
      }
    });

    input.addEventListener('focus', showResults);
    form.addEventListener('submit', event => {
      const query = phrase();
      const empty = results.querySelector('[data-empty-prefix]');

      const skip = !query || (empty && query.startsWith(empty.dataset.emptyPrefix));

      if (skip || !token) {
        event.preventDefault();
        event.stopImmediatePropagation();

        if (!skip) {
          startSearch();
        }

        return;
      }

      empty?.remove();
      showResults();
    }, true);

    menu.addEventListener('change', event => {
      results.replaceChildren();
      selectType(event.target);
      summary.focus();

      if (input.value.trim()) {
        form.requestSubmit();
      }
    });

    menu.addEventListener('click', event => {
      if (event.detail && event.target.matches('input:checked')) {
        menu.open = false;
      }
    });

    menu.addEventListener('focusout', event => {
      if (event.relatedTarget && !menu.contains(event.relatedTarget)) {
        menu.open = false;
      }
    });

    form.addEventListener('keydown', event => {
      if (event.key !== 'Escape') {
        return;
      }

      if (menu.open) {
        menu.open = false;
        summary.focus();
      }
      else {
        hideResults();
        input.blur();
      }
    });

    reset.addEventListener('click', () => {
      clearResults();
      input.value = '';
      input.blur();
      const option = menu.querySelector('input[value="multi"]');
      option.checked = true;
      selectType(option);
      reset.classList.remove('active');
    });

    document.addEventListener('click', event => {
      if (!menu.contains(event.target)) {
        menu.open = false;
      }

      if (!form.contains(event.target)) {
        hideResults();
      }
    });
  }
})(Drupal, once);
