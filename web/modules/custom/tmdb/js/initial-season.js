((Drupal, once) => {
  function observe(marker) {
    const tabs = marker.closest('article.node').querySelector('.field-tabs');
    const listener = new AbortController();
    let observer;

    function cancel() {
      observer?.disconnect();
      listener.abort();
      marker.removeAttribute('data-initial-season');
    }

    tabs.addEventListener('click', event => {
      if (event.target.closest('a')) {
        cancel();
      }
    }, {capture: true, signal: listener.signal});

    function load() {
      observer?.disconnect();

      if (marker.isConnected && marker.dataset.initialSeason) {
        Drupal.ajax({
          url: marker.dataset.initialSeason,
          progress: false,
        }).execute().always(() => listener.abort());
      }
    }

    if (!window.IntersectionObserver) {
      load();

      return;
    }

    observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        load();
      }
    }, {rootMargin: '160px 0px'});

    observer.observe(marker);
  }

  Drupal.behaviors.initialSeason = {
    attach(context) {
      once('initial-season', '[data-initial-season]', context).forEach(observe);
    },
  };
})(Drupal, once);
