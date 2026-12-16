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

  // Delegate navigation so appended teasers work without a new behavior pass.
  document.addEventListener('mousedown', event => {
    const teaser = event.target.closest('[data-redirect]');
    if (!teaser || event.button > 1) return;

    event.preventDefault();
    if (event.button === 1 || event.ctrlKey || event.metaKey) {
      window.open(teaser.dataset.redirect, '_blank', 'noopener');
    }
    else {
      location.href = teaser.dataset.redirect;
    }
  });

})(Drupal, once);
