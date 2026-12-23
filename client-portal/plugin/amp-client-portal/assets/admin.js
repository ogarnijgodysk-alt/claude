/* Panel obsługi: kopiowanie linków i wybór pliku wideo z biblioteki mediów. */
jQuery(function ($) {
  function copy(text, btn) {
    var done = function () {
      var old = btn.textContent;
      btn.textContent = 'Skopiowano';
      setTimeout(function () { btn.textContent = old; }, 1500);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done);
      return;
    }
    var ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); done(); } catch (e) { /* użytkownik skopiuje ręcznie */ }
    ta.remove();
  }
  $(document).on('click', '.ampcp-copy-btn', function () {
    var text = this.getAttribute('data-copy');
    var from = this.getAttribute('data-copy-from');
    if (from) text = $(from).val();
    if (!text) text = $(this).closest('.ampcp-copy').find('input').val();
    copy(text, this);
  });

  $(document).on('click', '.ampcp-pick', function () {
    var form = $(this).closest('form');
    var frame = wp.media({ title: 'Wybierz film', library: { type: 'video' }, multiple: false, button: { text: 'Użyj tego filmu' } });
    frame.on('select', function () {
      var a = frame.state().get('selection').first().toJSON();
      form.find('.ampcp-att-id').val(a.id);
      form.find('.ampcp-att-name').text(a.filename || a.title);
      form.find('.ampcp-att-clear').prop('hidden', false);
      form.find('input[name="source_url"]').val('');
      var title = form.find('input[name="title"]');
      if (!title.val()) title.val(a.title);
    });
    frame.open();
  });
  $(document).on('click', '.ampcp-att-clear', function () {
    var form = $(this).closest('form');
    form.find('.ampcp-att-id').val('0');
    form.find('.ampcp-att-name').text('');
    this.hidden = true;
  });
});
