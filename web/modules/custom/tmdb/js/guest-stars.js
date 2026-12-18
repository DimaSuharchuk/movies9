((Drupal, once) => {
  Drupal.behaviors.guestStarsAccordion = {
    attach(context) {
      once('guest-stars', '.guest-stars-label', context).forEach(init);
    },
  };

  function init(label) {
    const content = label.nextElementSibling;
    let animation;

    label.addEventListener('click', () => {
      const start = content.offsetHeight;
      animation?.cancel();

      const open = label.classList.toggle('open');
      label.classList.toggle('processing', !open);
      content.style.display = 'block';
      content.style.overflow = 'hidden';

      animation = content.animate(
        {height: [start + 'px', (open ? content.scrollHeight : 0) + 'px']},
        {duration: 500, easing: 'ease-in-out'},
      );

      animation.onfinish = () => {
        if (!open) {
          content.style.display = 'none';
        }

        content.style.removeProperty('overflow');
        label.classList.remove('processing');
      };
    });
  }
})(Drupal, once);
