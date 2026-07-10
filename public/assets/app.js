/**
 * The dashboard is server-rendered; this only covers small interactions
 * that would otherwise need a round trip.
 */
(function () {
  'use strict';

  // Chips are checkboxes styled as pills. `:has()` handles the visual state in
  // CSS, but we mirror it onto the class for browsers that lack support.
  document.querySelectorAll('.chip input[type="checkbox"]').forEach(function (box) {
    box.addEventListener('change', function () {
      box.closest('.chip').classList.toggle('selected', box.checked);
    });
  });

  // Any destructive action carries data-confirm with the message to show.
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (event) {
      if (!window.confirm(el.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  // Switching the patient in a phase page's picker reloads that phase for them.
  document.querySelectorAll('[data-patient-switcher]').forEach(function (select) {
    select.addEventListener('change', function () {
      select.form.submit();
    });
  });
})();
