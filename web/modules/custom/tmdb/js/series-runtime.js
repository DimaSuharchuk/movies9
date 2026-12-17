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

      if (response.status === 200) {
        element.querySelector('.content').textContent = await response.json();
        element.hidden = false;
      }

      return;
    }
  }

  Drupal.behaviors.seriesRuntime = {
    attach(context) {
      once('series-runtime', '[data-series-runtime]', context).forEach(element => {
        loadDuration(element).catch(() => {
          // Leave the optional field hidden if the request fails.
        });
      });
    },
  };
})(Drupal, once);
