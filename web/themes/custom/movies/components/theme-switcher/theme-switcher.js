((Drupal, once) => {
  'use strict';

  Drupal.behaviors.themeSwitcher = {
    attach(context) {
      for (const button of once('theme-switcher', '.theme-switcher', context)) {
        button.ariaChecked = String(document.body.dataset.theme === 'dark');

        button.addEventListener('click', () => {
          const dark = document.body.dataset.theme !== 'dark';
          document.body.dataset.theme = dark ? 'dark' : '';
          button.ariaChecked = String(dark);
          localStorage.setItem('dark-theme', dark ? '1' : '0');
        });
      }
    },
  };
})(Drupal, once);
