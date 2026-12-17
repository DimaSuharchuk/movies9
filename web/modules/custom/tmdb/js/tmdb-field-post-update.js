((Drupal, once) => {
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
      for (const key of keys) {
        waiting.get(key).forEach(element => replace(element, null));
      }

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

  Drupal.behaviors.seasonMetadata = {
    attach(context) {
      once('season-metadata', '[data-season-metadata]', context).forEach(marker => {
        loadSeason(marker).catch(error => {
          if (marker.isConnected) {
            const block = marker.closest('#js-replaceable-block');

            block.querySelectorAll('[data-episode-title]').forEach(element => element.remove());
            block.querySelectorAll('[data-episode-rating]').forEach(element => {
              element.replaceWith(buildImdbRatingFieldHtml('–'));
            });
          }

          console.warn('Could not load season metadata', error);
        });
      });
    },
  };

  async function loadSeason(marker) {
    const block = marker.closest('#js-replaceable-block');
    const path = 'season-metadata/' + marker.dataset.seasonMetadata;
    let offset = 0;

    while (marker.isConnected) {
      const response = await fetch(Drupal.url(path + '/' + offset), {method: 'POST'});

      if (!marker.isConnected) {
        return;
      }

      if (!response.ok) {
        throw new Error('Season metadata HTTP ' + response.status);
      }

      const {titles, ratings, next} = await response.json();

      if (!marker.isConnected) {
        return;
      }

      block.querySelectorAll('[data-episode-title]').forEach(element => {
        const title = titles[element.dataset.episodeTitle];

        if (title) {
          element.replaceWith(buildOriginalTitleFieldHtml(title));
        }
        else {
          element.remove();
        }
      });

      block.querySelectorAll('[data-episode-rating]').forEach(element => {
        const rating = ratings[element.dataset.episodeRating];

        if (rating !== undefined) {
          element.replaceWith(buildImdbRatingFieldHtml(rating || '–'));
        }
      });

      if (next === null || next <= offset) {
        return;
      }

      offset = next;
    }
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

})(Drupal, once);
