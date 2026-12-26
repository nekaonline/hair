(function ($) {
  'use strict';
  $(function () {
    $('#sidebarToggle').on('click', function () { $('#adminSidebar').toggleClass('show'); });
    $('#addHourRow').on('click', function () {
      var $row = $('.hour-row').last().clone();
      $row.find('input[type=checkbox]').prop('checked', true);
      $row.find('input[name="start_time[]"]').val('09:00');
      $row.find('input[name="end_time[]"]').val('13:00');
      $('.hour-row').last().after($row);
      reindexHours();
    });
    function reindexHours() {
      $('.hour-row').each(function (index) {
        var $check = $(this).find('input[type=checkbox]');
        $check.attr('name', 'hour_active[' + index + ']');
      });
    }
    $('form').on('submit', function () {
      var $form = $(this);
      $form.find('[data-rich-target]').each(function () {
        var target = $(this).data('rich-target');
        $('#source-' + target).val($(this).html());
      });
    });
  });
})(jQuery);
