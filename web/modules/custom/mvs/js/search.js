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

    input.addEventListener('input', () => {
      reset.classList.toggle('active', input.value !== '');
    });

    input.addEventListener('focus', showResults);
    form.addEventListener('submit', showResults);

    menu.addEventListener('change', event => {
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
      form.dispatchEvent(new Event('htmx:abort'));
      input.value = '';
      input.blur();
      const option = menu.querySelector('input[value="multi"]');
      option.checked = true;
      selectType(option);
      results.replaceChildren();
      reset.classList.remove('active');
      hideResults();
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
