((Drupal, once) => {
  'use strict';

  Drupal.behaviors.copyMovieAdminInfo = {
    attach(context) {
      for (const button of once('copy-info', '.copy-movie-admin-info-icon', context)) {
        button.addEventListener('click', copyInfo);
      }
    },
  };

  async function copyInfo(event) {
    const button = event.currentTarget;
    const details = button.closest('.media-details');
    const read = selector => details.querySelector(selector)?.textContent.trim();
    const imdb = read('.field-imdb-id');
    const title = read('.field-original-title') || read('.field-title');

    if (!imdb || !title) {
      return;
    }

    const year = read('.field-movie-release-date')?.split(' ').pop()
      || read('.field-tv-release-years');
    const row = [imdb, title, year].filter(Boolean).join('\t');

    try {
      await navigator.clipboard.writeText(row);
      button.classList.add('clicked');
    } catch (error) {
      // Keep copying available on HTTP or when clipboard access is restricted.
      const input = document.createElement('textarea');
      input.value = row;
      document.body.append(input);
      input.select();

      try {
        if (document.execCommand('copy')) {
          button.classList.add('clicked');
        }
        else {
          console.error(error);
        }
      } finally {
        input.remove();
        button.focus();
      }
    }
  }
})(Drupal, once);
