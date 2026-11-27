/**
 * Review admin form: place picker (type to search), Review/Tip switch, character counter.
 */
function initReviewForm() {
  'use strict';

  var text = document.getElementById('review_place_text');
  var hidden = document.getElementById('review_place_id');
  var list = document.getElementById('review_place_options');
  var form = document.getElementById('review-form');
  var type = document.getElementById('review_type');
  var body = document.getElementById('review_body');
  var counter = document.getElementById('review_body_count');
  if (!form || !text || !hidden || !list) return;

  var options = {};
  var timer = null;

  if (text.value && hidden.value) options[text.value] = hidden.value;

  text.addEventListener('input', function () {
    text.setCustomValidity('');
    hidden.value = options[text.value] || '';
    clearTimeout(timer);

    var q = text.value.trim();
    if (q.length < 2 || hidden.value) return;

    timer = setTimeout(function () {
      fetch('/api/admin/places/search?' + new URLSearchParams({ q: q }), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (res) { return res.json(); })
        .then(function (rows) {
          options = {};
          list.innerHTML = '';
          rows.forEach(function (r) {
            options[r.label] = String(r.id);
            var o = document.createElement('option');
            o.value = r.label;
            list.appendChild(o);
          });
          hidden.value = options[text.value] || '';
        })
        .catch(function () { /* the list just stays empty */ });
    }, 250);
  });

  function sync() {
    var isTip = type.value === 'tip';
    [].forEach.call(form.querySelectorAll('[data-review-only]'), function (row) {
      row.style.display = isTip ? 'none' : '';
    });
    var max = parseInt(body.getAttribute(isTip ? 'data-max-tip' : 'data-max-review'), 10) || 0;
    counter.textContent = body.value.length + ' / ' + max + ' characters';
    counter.style.color = body.value.length > max ? '#b00020' : '';
  }

  type.addEventListener('change', sync);
  body.addEventListener('input', sync);
  sync();

  form.addEventListener('submit', function (e) {
    if (text.value.trim() && !hidden.value) {
      e.preventDefault();
      text.setCustomValidity('Choose a place from the list.');
      text.reportValidity();
    }
  });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initReviewForm);
else initReviewForm();