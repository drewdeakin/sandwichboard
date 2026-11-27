/**
 * Public place page: the review/tip form. Hides the rating and visit rows for tips
 * and shows a character count. Without JavaScript everything stays visible and the
 * server still checks every field.
 */
function initPlaceFeedback() {
  'use strict';

  var form = document.getElementById('feedback-form');
  if (!form) return;

  var body = document.getElementById('feedback_body');
  var counter = document.getElementById('feedback_count');
  var label = form.querySelector('label[for="feedback_body"]');
  var radios = form.querySelectorAll('input[name="review_type"]');

  function current() {
    var type = 'review';
    [].forEach.call(radios, function (r) { if (r.checked) type = r.value; });
    return type;
  }

  function sync() {
    var tip = current() === 'tip';
    [].forEach.call(form.querySelectorAll('[data-feedback-review-only]'), function (el) {
      el.hidden = tip;
    });
    if (label) label.textContent = tip ? 'Your tip' : 'Your review';
    var max = parseInt(body.getAttribute(tip ? 'data-max-tip' : 'data-max-review'), 10) || 0;
    counter.textContent = body.value.length + ' / ' + max;
    counter.style.color = body.value.length > max ? '#b00020' : '';
  }

  [].forEach.call(radios, function (r) { r.addEventListener('change', sync); });
  body.addEventListener('input', sync);
  sync();
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initPlaceFeedback);
else initPlaceFeedback();