(function ($) {
  'use strict';
  function faDigits(value) {
    return String(value).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; });
  }
  function loadSlots($form) {
    var $time = $form.find('#time');
    var barber = $form.find('#barber_id').val();
    var service = $form.find('#service_id').val();
    var date = $form.find('#date_jalali').val();
    $time.prop('disabled', true).html('<option>در حال دریافت ساعت‌های خالی...</option>');
    if (!barber || !service || !date) {
      $time.html('<option value="">ابتدا سرویس، آرایشگر و تاریخ را انتخاب کنید</option>').prop('disabled', false);
      return;
    }
    $.getJSON($form.data('slots-url'), {barber_id: barber, service_id: service, date_jalali: date})
      .done(function (response) {
        if (!response.ok) throw new Error(response.message || 'خطا در دریافت ساعت‌ها');
        $time.empty().append($('<option>').val('').text(response.slots.length ? 'ساعت مورد نظر را انتخاب کنید' : 'این روز ساعت خالی ندارد'));
        response.slots.forEach(function (slot) {
          $time.append($('<option>').val(slot).text(faDigits(slot)));
        });
        $time.prop('disabled', false).val($time.find('option').length > 1 ? $time.find('option').eq(1).val() : '');
      })
      .fail(function (xhr) {
        var message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'ساعت‌ها دریافت نشدند.';
        $time.html('<option value="">' + message + '</option>').prop('disabled', false);
      });
  }
  $(function () {
    var $form = $('#bookingForm');
    if (!$form.length) return;
    $form.on('change', '#barber_id, #service_id', function () { loadSlots($form); });
    $form.on('change', '#date_jalali', function () { loadSlots($form); });
    $form.on('click', '.quick-date', function () {
      $form.find('#date_jalali').val($(this).data('date')).trigger('change');
      $('.quick-date').removeClass('active'); $(this).addClass('active');
    });
    loadSlots($form);
  });
})(jQuery);
