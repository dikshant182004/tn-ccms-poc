$(function () {
  const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  function check($el, ok) {
    $el.toggleClass('is-invalid', !ok).toggleClass('is-valid', ok);
    return ok;
  }

  $('#fbName').on('input', function () {
    const v = $(this).val().trim();
    check($(this), v.length >= 2 && v.length <= 120);
  });
  $('#fbEmail').on('input', function () {
    check($(this), EMAIL_RE.test($(this).val().trim()));
  });
  $('#fbRating').on('change', function () {
    const r = Number($(this).val());
    check($(this), r >= 1 && r <= 5);
  });
  $('#fbMessage').on('input', function () {
    const v = $(this).val().trim();
    check($(this), v.length >= 10 && v.length <= 1000);
  });

  $('#feedbackForm').on('submit', async function (e) {
    e.preventDefault();
    const $alert = $('#fbAlert').addClass('d-none').removeClass('alert-danger alert-success');

    const name = $('#fbName').val().trim();
    const email = $('#fbEmail').val().trim();
    const category = $('#fbCategory').val();
    const rating = Number($('#fbRating').val());
    const message = $('#fbMessage').val().trim();

    const ok1 = check($('#fbName'), name.length >= 2 && name.length <= 120);
    const ok2 = check($('#fbEmail'), EMAIL_RE.test(email));
    const ok3 = check($('#fbRating'), rating >= 1 && rating <= 5);
    const ok4 = check($('#fbMessage'), message.length >= 10 && message.length <= 1000);

    if (!ok1 || !ok2 || !ok3 || !ok4) {
      $alert.removeClass('d-none').addClass('alert-danger').text('Please fix the highlighted feedback fields.');
      return;
    }

    const $btn = $('#fbSubmit').prop('disabled', true).text('Submitting...');
    try {
      const res = await CCMS_API.post('/api/feedback', {
        full_name: name,
        email: email,
        category: category,
        rating: rating,
        message: message,
      });
      $alert.removeClass('d-none').addClass('alert-success').text(res.message || 'Feedback submitted.');
      this.reset();
      $('#feedbackForm .is-valid').removeClass('is-valid');
    } catch (xhr) {
      $alert.removeClass('d-none').addClass('alert-danger').text(xhr.responseJSON?.message || 'Unable to submit feedback.');
    } finally {
      $btn.prop('disabled', false).text('Submit Feedback');
    }
  });
});
