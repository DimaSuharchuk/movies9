((Drupal, once) => {
  Drupal.behaviors.openAvatarFullSize = {
    attach(context) {
      once('person-avatar', '.field-gallery img[data-full_image]', context).forEach(img => {
        img.addEventListener('click', () => {
          new CustomColorbox(img.dataset.full_image).add();
        });
      });
    },
  };
})(Drupal, once);
