(function (Drupal, once) {
  'use strict';

  async function loadDuration(element) {
    const url = element.dataset.seriesRuntime;
    const attempts = Number(element.dataset.seasons) + 3;

    for (let i = 0; i < attempts && element.isConnected; i++) {
      const response = await fetch(url, {method: 'POST'});

      if (response.status === 202) {
        await new Promise(resolve => setTimeout(resolve, 500));

        continue;
      }

      return response.status === 200 ? response.json() : null;
    }
  }

  Drupal.behaviors.seriesRuntime = {
    attach(context) {
      once('series-runtime', '[data-series-runtime]', context).forEach(element => {
        loadDuration(element)
          .catch(() => null)
          .then(duration => {
            element.querySelector('.content').textContent = duration || '–';
          });
      });
    },
  };
})(Drupal, once);
