((Drupal, once) => {
  'use strict';

  Drupal.behaviors.photoGallery = {
    attach(context) {
      for (const gallery of once('photo-gallery', '.photo-gallery', context)) {
        const dialog = gallery.querySelector('dialog');
        const viewer = dialog.querySelector('button');

        gallery.addEventListener('click', event => {
          const thumbnail = event.target.closest('button[data-full]');

          if (!thumbnail) {
            return;
          }

          // A reused image can keep painting its previous source until load.
          viewer.querySelector('img')?.remove();
          const image = new Image();
          image.alt = '';
          image.onload = () => image.classList.add('loaded');
          image.onerror = () => image.classList.add('failed');
          image.src = thumbnail.dataset.full;
          viewer.append(image);
          dialog.showModal();
        });

        dialog.addEventListener('click', () => dialog.close());
      }
    },
  };
})(Drupal, once);
