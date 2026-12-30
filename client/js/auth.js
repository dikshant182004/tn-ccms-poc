$(function () {
  let captchaId = '';

  const USER_ID_RE = /^[A-Za-z0-9_-]{4,64}$/;
  const CAPTCHA_RE = /^[0-9]{1,3}$/;

  function showErr($el, msg) {
    $el.removeClass('d-none').text(msg);
  }

  function loadCaptcha() {
    $('#captchaQuestion').text('Loading...');
    CCMS_API.get('/api/auth/captcha')
      .then(function (res) {
        captchaId = res.captcha_id;
        $('#captchaQuestion').text(res.question);
        $('#captchaAnswer').val('').removeClass('is-invalid is-valid');
      })
      .catch(function () {
        $('#captchaQuestion').text('Unavailable');
      });
  }

  function validateField($input, valid) {
    $input.toggleClass('is-invalid', !valid).toggleClass('is-valid', valid);
    return valid;
  }

  $('#togglePassword').on('click', function () {
    const $pwd = $('#password');
    const isHidden = $pwd.attr('type') === 'password';
    $pwd.attr('type', isHidden ? 'text' : 'password');
    $(this).text(isHidden ? 'Hide' : 'Show').attr('aria-label', isHidden ? 'Hide password' : 'Show password');
  });

  $('#refreshCaptcha').on('click', loadCaptcha);

  // Live client-side validation
  $('#userId').on('input', function () {
    validateField($(this), USER_ID_RE.test($(this).val().trim()));
  });
  $('#password').on('input', function () {
    validateField($(this), $(this).val().length >= 8);
  });
  $('#captchaAnswer').on('input', function () {
    const clean = $(this).val().replace(/[^0-9]/g, '').slice(0, 3);
    $(this).val(clean);
    validateField($(this), CAPTCHA_RE.test(clean));
  });

  $('#loginForm').on('submit', async function (e) {
    e.preventDefault();
    $('#authAlert').addClass('d-none');

    const userId = $('#userId').val().trim();
    const password = $('#password').val();
    const captchaAnswer = $('#captchaAnswer').val().trim();

    const okUser = validateField($('#userId'), USER_ID_RE.test(userId));
    const okPass = validateField($('#password'), password.length >= 8);
    const okCap = validateField($('#captchaAnswer'), CAPTCHA_RE.test(captchaAnswer));

    if (!okUser || !okPass || !okCap) {
      showErr($('#authAlert'), 'Please fix the highlighted fields before signing in.');
      return;
    }

    const $btn = $('#loginBtn').prop('disabled', true).text('Signing in...');
    try {
      const res = await CCMS_API.post('/api/auth/login', {
        user_id: userId,
        password: password,
        captcha_id: captchaId,
        captcha_answer: captchaAnswer,
      });
      CCMS_API.setSession(res.access_token, res.csrf_token);
      $('#password').val('');
      window.location.href = '/dashboard.html';
    } catch (xhr) {
      loadCaptcha();
      const msg = xhr.responseJSON?.message || 'Sign-in failed.';
      showErr($('#authAlert'), msg);
    } finally {
      $btn.prop('disabled', false).text('Sign in');
    }
  });

  loadCaptcha();
});
