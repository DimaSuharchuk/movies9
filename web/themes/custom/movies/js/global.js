((D, once) => {
  "use strict";

  D.behaviors.languageSwitcher = {
    attach: context => {
      const [languageSwitcher] = once('desktop-button--language-switcher', '#block-language-switcher .active-language', context)

      if (languageSwitcher) {
        languageSwitcher.addEventListener("click", function () {
          this.nextElementSibling.classList.toggle("open");
        });
      }
    },
  };

  D.behaviors.hamburger = {
    attach: context => {
      const [hamburger] = once('mobile-button--hamburger-menu', '.hamburger', context)

      if (hamburger) {
        hamburger.addEventListener("click", function () {
          this.classList.toggle("open");
          this.nextElementSibling.classList.toggle("open");
        });
      }
    },
  };

  // Keep teaser URLs out of the initial link list. Let the browser handle
  // navigation, modifiers and the context menu, including on appended cards.
  function activateTeaser(event) {
    if (!event.isTrusted || !(event.target instanceof Element)) {
      return;
    }

    if (
      event.type === 'keydown'
      && event.key !== 'Enter'
      && event.key !== 'ContextMenu'
      && !(event.shiftKey && event.key === 'F10')
    ) {
      return;
    }

    const link = event.target.closest('a[data-redirect]:not([href])');

    if (link) {
      link.href = link.dataset.redirect;
    }
  }

  for (const type of ['pointerdown', 'keydown', 'contextmenu', 'click', 'auxclick']) {
    document.addEventListener(type, activateTeaser, true);
  }

})(Drupal, once);
