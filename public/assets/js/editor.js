(function ($) {
  'use strict';
  $(function () {
    $('.rich-toolbar button').on('click', function () {
      var $button = $(this);
      var target = $button.closest('.rich-toolbar').data('target');
      var editor = document.getElementById('editor-' + target);
      if (!editor) return;
      editor.focus();
      var command = $button.data('command');
      var value = $button.data('value') || null;
      document.execCommand(command, false, value);
      $('#source-' + target).val(editor.innerHTML);
    });
    $('[data-rich-target]').on('input', function () {
      $('#source-' + $(this).data('rich-target')).val(this.innerHTML);
    });
  });
})(jQuery);
