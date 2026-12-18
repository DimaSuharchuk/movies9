((Drupal, once) => {
  'use strict';

  Drupal.behaviors.siteHeader = {
    attach(context) {
      once('site-header', '.site-header', context).forEach(init);
    },
  };

  function init(header) {
    const toggle = header.querySelector('.menu-toggle');
    const navigation = header.querySelector('#site-navigation');
    const languages = navigation.querySelector('details');
    const desktop = matchMedia('(min-width: 992px)');

    function closeMenus() {
      toggle.ariaExpanded = 'false';
      languages?.removeAttribute('open');
    }

    toggle.addEventListener('click', () => {
      toggle.ariaExpanded = String(toggle.ariaExpanded !== 'true');
    });

    function closeOutside(event) {
      if (!navigation.contains(event.target) && !toggle.contains(event.target)) {
        closeMenus();
      }
      else if (languages && !languages.contains(event.target)) {
        languages.open = false;
      }
    }

    document.addEventListener('click', closeOutside);
    document.addEventListener('focusin', closeOutside);
    desktop.addEventListener('change', closeMenus);

    header.addEventListener('keydown', event => {
      if (event.key !== 'Escape') {
        return;
      }

      if (languages?.open) {
        languages.querySelector('summary').focus();
      }
      else if (toggle.ariaExpanded === 'true') {
        toggle.focus();
      }

      closeMenus();
    });
  }
})(Drupal, once);
