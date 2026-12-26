(function ($) {
  'use strict';
  $(function () {
    $('.navbar-toggler').on('click', function () {
      $(this).attr('aria-expanded', $('.navbar-collapse').hasClass('show') ? 'false' : 'true');
    });
    $('.nav-link').each(function () {
      if (this.href === window.location.href) $(this).addClass('active');
    });
    $('[data-confirm]').on('click', function (event) {
      if (!window.confirm($(this).data('confirm'))) event.preventDefault();
    });
  });
})(jQuery);
