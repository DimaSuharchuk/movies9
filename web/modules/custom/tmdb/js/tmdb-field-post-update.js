(Drupal => {
  const ratingSelector = '.js--node-imdb-rating-placeholder';
  const selector = ratingSelector + ', .js--node-original-title-placeholder';
  const waiting = new Map();
  const queue = new Set();
  const resolved = new Map();
  let active = 0;

  Drupal.behaviors.teaserMetadata = {
    attach(context) {
      if (context.matches?.(selector)) {
        enqueue(context);
      }

      context.querySelectorAll(selector).forEach(enqueue);

      // Drupal may attach several fragments in the same turn.
      if (queue.size) {
        queueMicrotask(flush);
      }
    },
  };

  function enqueue(element) {
    const key = element.dataset.bundle + ':' + element.dataset.id;

    if (resolved.has(key)) {
      replace(element, resolved.get(key));

      return;
    }

    if (!waiting.has(key)) {
      waiting.set(key, new Set());
      queue.add(key);
    }

    waiting.get(key).add(element);
  }

  function flush() {
    while (active < 2 && queue.size) {
      const keys = [];

      for (const key of queue) {
        queue.delete(key);
        keys.push(key);

        if (keys.length === 8) {
          break;
        }
      }

      active++;
      load(keys);
    }
  }

  async function load(keys) {
    try {
      const response = await fetch(Drupal.url('teasers/metadata'), {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(keys),
      });

      if (!response.ok) {
        throw new Error('Teaser metadata: HTTP ' + response.status);
      }

      const items = await response.json();

      for (const key of keys) {
        if (items[key]) {
          resolved.set(key, items[key]);
        }

        waiting.get(key).forEach(element => replace(element, items[key]));
      }
    }
    catch (error) {
      console.warn('Could not load teaser metadata', error);
    }
    finally {
      keys.forEach(key => waiting.delete(key));
      active--;
      flush();
    }
  }

  function replace(element, item) {
    if (element.matches(ratingSelector)) {
      element.replaceWith(buildImdbRatingFieldHtml(item?.rating || '–'));
    }
    else if (item?.title) {
      element.replaceWith(buildOriginalTitleFieldHtml(item.title));
    }
    else {
      element.remove();
    }
  }

  Drupal.behaviors.seasonOriginalTitleUpdate = {
    attach: context => {
      const prepareAndReplace = placeholder => {
        const tv_tmdb_id = placeholder.getAttribute("data-tmdb_id");
        const season = placeholder.getAttribute("data-season");

        const url = `/field/original-title/season/${tv_tmdb_id}/${season}`;
        // AJAX replace.
        ajaxReplaceOriginalTitlePlaceholder(placeholder, url);
      };

      const placeholderClass = "js--season-original-title-placeholder";
      // If context = element.
      if (context.classList && context.classList.contains(placeholderClass)) {
        prepareAndReplace(context);
      }
      // If context = array of elements (after AJAX call).
      else {
        context.querySelectorAll(`.${placeholderClass}`).forEach(
          placeholder => prepareAndReplace(placeholder)
        );
      }
    }
  };
  Drupal.behaviors.seasonImdbRatingUpdate = {
    attach: context => {
      const prepareAndReplace = placeholder => {
        const tv_tmdb_id = placeholder.getAttribute('data-tmdb_id');
        const season = placeholder.getAttribute('data-season');

        const url = `/field/imdb-rating/season/${tv_tmdb_id}/${season}`;
        // AJAX replace.
        ajaxReplaceImdbRatingPlaceholder(placeholder, url);
      };

      const placeholderClass = 'js--season-imdb-rating-placeholder';
      // If context = element.
      if (context.classList && context.classList.contains(placeholderClass)) {
        prepareAndReplace(context);
      }
      // If context = array of elements (after AJAX call).
      else {
        context.querySelectorAll(`.${placeholderClass}`).forEach(
          placeholder => prepareAndReplace(placeholder),
        );
      }
    },
  };

  Drupal.behaviors.episodeImdbRatingUpdate = {
    attach: context => {
      const prepareAndReplace = placeholder => {
        const tv_tmdb_id = placeholder.getAttribute("data-tmdb_id");
        const season = placeholder.getAttribute("data-season");
        const episode = placeholder.getAttribute("data-episode");

        const url = `/field/imdb-rating/episode/${tv_tmdb_id}/${season}/${episode}`;
        // AJAX replace.
        ajaxReplaceImdbRatingPlaceholder(placeholder, url);
      };

      const placeholderClass = "js--episode-imdb-rating-placeholder";
      // If context = element.
      if (context.classList && context.classList.contains(placeholderClass)) {
        prepareAndReplace(context);
      }
      // If context = array of elements (after AJAX call).
      else {
        context.querySelectorAll(`.${placeholderClass}`).forEach(
          placeholder => prepareAndReplace(placeholder)
        );
      }
    }
  };
  Drupal.behaviors.episodeOriginalTitleUpdate = {
    attach: context => {
      const prepareAndReplace = placeholder => {
        const tv_tmdb_id = placeholder.getAttribute("data-tmdb_id");
        const season = placeholder.getAttribute("data-season");
        const episode = placeholder.getAttribute("data-episode");

        const url = `/field/original-title/episode/${tv_tmdb_id}/${season}/${episode}`;
        // AJAX replace.
        ajaxReplaceOriginalTitlePlaceholder(placeholder, url);
      };

      const placeholderClass = "js--episode-original-title-placeholder";
      // If context = element.
      if (context.classList && context.classList.contains(placeholderClass)) {
        prepareAndReplace(context);
      }
      // If context = array of elements (after AJAX call).
      else {
        context.querySelectorAll(`.${placeholderClass}`).forEach(
          placeholder => prepareAndReplace(placeholder)
        );
      }
    }
  };

  /**
   * Get IMDb rating from prepared url, prepare html for field "imdb rating"
   * and replace placeholder with that html.
   *
   * @param placeholder
   *   DOM element of placeholder to replace.
   * @param url
   *   Url for AJAX request.
   */
  const ajaxReplaceImdbRatingPlaceholder = (placeholder, url) => {
    const request = new XMLHttpRequest();
    request.open("GET", url);
    request.onload = function () {
      if (this.status >= 200 && this.status < 400) {
        if (isNumeric(this.response) && this.response !== "0") {
          // Replace placeholder with IMDb rating.
          placeholder.replaceWith(buildImdbRatingFieldHtml(this.response));
        }
        else {
          placeholder.replaceWith(buildImdbRatingFieldHtml('–'));
        }
      }
    };
    request.send();
  }

  /**
   * Get original title from prepared url, prepare html for field "original
   * title" and replace placeholder with that html.
   *
   * @param placeholder
   *   DOM element of placeholder to replace.
   * @param url
   *   Url for AJAX request.
   */
  function ajaxReplaceOriginalTitlePlaceholder(placeholder, url) {
    const request = new XMLHttpRequest();
    request.open("GET", url);
    request.onload = function () {
      if (this.status >= 200 && this.status < 400) {
        const title = JSON.parse(this.response);

        if (typeof title === 'string') {
          placeholder.replaceWith(buildOriginalTitleFieldHtml(title));
        }
      }
    };
    request.send();
  }

  /**
   * Build html for field "IMDb rating".
   *
   * @param ratingNumber
   *   IMDb rating - decimal number.
   * @returns {HTMLDivElement}
   */
  const buildImdbRatingFieldHtml = ratingNumber => {
    // Create wrapper.
    const fieldWithLabel = document.createElement("div");
    fieldWithLabel.classList.add("field", "field-with-label");
    // Create label.
    const label = document.createElement("div");
    label.classList.add("label");
    label.textContent = "imdb:";
    // Create rating.
    const content = document.createElement("div");
    content.classList.add("content");
    content.textContent = ratingNumber;
    // Set children to wrapper.
    fieldWithLabel.appendChild(label);
    fieldWithLabel.appendChild(content);

    return fieldWithLabel;
  }
  /**
   * Build html for field "Original title".
   *
   * @param title
   *   Original title field value.
   * @returns {HTMLDivElement}
   */
  const buildOriginalTitleFieldHtml = title => {
    const tmdbField = document.createElement("div");

    tmdbField.classList.add("field", "field-original-title");
    tmdbField.textContent = title.trim();

    return tmdbField;
  }

  /**
   * Helper function: Check is the string can be a number.
   *
   * @param n
   *   String to check
   * @return boolean
   *   String is a number.
   */
  const isNumeric = n => !isNaN(parseFloat(n)) && isFinite(n);
})(Drupal);
