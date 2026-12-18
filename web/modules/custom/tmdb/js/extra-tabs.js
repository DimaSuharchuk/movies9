((Drupal, once) => {
  Drupal.behaviors.extraTabs = {
    attach(context) {
      once('extra-tabs', '.field-tabs', context).forEach(initTabs);
    },
  };

  function initTabs(tabs) {
    const article = tabs.closest('article');
    const links = tabs.querySelectorAll('a');

    function activate(current) {
      for (const link of links) {
        link.classList.toggle('active', link === current);
        link.ariaCurrent = link === current ? 'true' : null;
      }
    }

    activate(links[0]);

    // Keep the current panel and its controls when a request fails.
    article.addEventListener('htmx:before:response', event => {
      const { response, sourceElement } = event.detail.ctx;

      if (!sourceElement.dataset.hxSync?.startsWith('.field-tabs:')) {
        return;
      }

      if (!response.raw.ok || response.raw.redirected) {
        event.preventDefault();
        allowRetry(event);
      }
    });

    // The initial season loads only once. Allow a manual retry on failure.
    function allowRetry(event) {
      const { sourceElement, request } = event.detail.ctx;

      if (sourceElement.id === 'js-replaceable-block' && !request.signal.aborted) {
        activate(null);
      }
    }

    article.addEventListener('htmx:error', allowRetry);

    tabs.addEventListener('htmx:after:swap', event => {
      const link = event.detail.ctx.sourceElement;
      activate(link);

      const panel = article.querySelector(link.dataset.hxTarget);
      const header = document.querySelector('#page header');
      panel.style.scrollMarginTop = (header?.offsetHeight ?? 0) + 'px';
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }
})(Drupal, once);
