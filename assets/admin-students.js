/* LMS admin, Students screen: picking a course shows its students at once. Without script the Show button does it. */
(function () {
  'use strict';

  document.querySelectorAll('select[data-lms-submit]').forEach(function (select) {
    var button = select.form.querySelector('[data-lms-submit-btn]');
    if (button) {
      button.hidden = true;
    }
    select.addEventListener('change', function () {
      select.form.submit();
    });
  });
})();
