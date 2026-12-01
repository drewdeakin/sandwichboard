/**
 * Place admin form: hours editor, links editor, trading-status fields, "moved to" picker.
 *
 * Hours and links are edited with real controls but travel to the server as JSON in two
 * hidden inputs (#place_hours and #place_links), built when the form is submitted. The
 * server validates them again (spatie/opening-hours for the hours), so nothing here is trusted.
 *
 * Hours JSON per type: { monday: ["11:30-14:30", "17:30-22:00"], ..., exceptions: { "2026-12-25": [], "01-01": [] } }
 * Links JSON: [ { type, url, label? } ]
 */
(function () {
  'use strict';

  var DAYS = [
    ['monday', 'Monday'], ['tuesday', 'Tuesday'], ['wednesday', 'Wednesday'], ['thursday', 'Thursday'],
    ['friday', 'Friday'], ['saturday', 'Saturday'], ['sunday', 'Sunday']
  ];

  // --- Helpers -----------------------------------------------------------------

  function h(tag, props, kids) {
    var node = document.createElement(tag);
    Object.keys(props || {}).forEach(function (k) {
      var v = props[k];
      if (k === 'class') node.className = v;
      else if (k === 'text') node.textContent = v;
      else if (k === 'on') Object.keys(v).forEach(function (ev) { node.addEventListener(ev, v[ev]); });
      else if (v === true) node.setAttribute(k, '');
      else if (v !== false && v !== null && v !== undefined) node.setAttribute(k, v);
    });
    (kids || []).forEach(function (kid) {
      if (kid) node.appendChild(typeof kid === 'string' ? document.createTextNode(kid) : kid);
    });
    return node;
  }

  function parseJson(text, fallback) {
    try {
      var value = JSON.parse(text);
      return value === null || value === undefined ? fallback : value;
    } catch (e) {
      return fallback;
    }
  }

  // A time input can't hold 24:00, so a closing time of midnight is shown as 00:00.
  // "00:00 to 00:00" therefore means open all day, and is sent as 00:00-24:00.
  function fixRange(range) {
    return range === '00:00-00:00' ? '00:00-24:00' : range;
  }

  // --- One day's (or one exception's) hours: a "Closed" tick plus a list of ranges --

  function makeRange(from, to, slot) {
    var fromIn = h('input', { type: 'time', class: 'form-input hrs-time', value: from || '', 'aria-label': 'Opens' });
    var toIn = h('input', { type: 'time', class: 'form-input hrs-time', value: to || '', 'aria-label': 'Closes' });
    var row = h('div', { class: 'hrs-range' }, [
      fromIn,
      h('span', { text: 'to' }),
      toIn,
      h('button', {
        type: 'button', class: 'hrs-x', 'aria-label': 'Remove these hours', text: 'x',
        on: { click: function () { row.remove(); slot.sync(); } }
      })
    ]);
    row._from = fromIn;
    row._to = toIn;
    return row;
  }

  function makeSlot(ranges) {
    var closed = h('input', { type: 'checkbox' });
    var list = h('div', { class: 'hrs-ranges' });
    var add = h('button', { type: 'button', class: 'hrs-add', text: '+ Add hours' });
    var el = h('div', { class: 'hrs-slot' }, [
      h('label', { class: 'hrs-closed' }, [closed, ' Closed']),
      list,
      add
    ]);
    var slot = { el: el, closed: closed };

    slot.sync = function () {
      if (!list.children.length && !closed.checked) closed.checked = true;
      list.style.display = closed.checked ? 'none' : '';
      add.style.display = closed.checked ? 'none' : '';
    };

    slot.load = function (rs) {
      list.innerHTML = '';
      (rs || []).forEach(function (r) {
        var p = String(r).split('-');
        list.appendChild(makeRange(p[0], p[1] === '24:00' ? '00:00' : p[1], slot));
      });
      closed.checked = !(rs && rs.length);
      slot.sync();
    };

    // Fully empty ranges are dropped; half-filled ones are sent so the server can say so.
    slot.read = function () {
      if (closed.checked) return [];
      var out = [];
      Array.prototype.forEach.call(list.children, function (row) {
        var f = row._from.value;
        var t = row._to.value;
        if (!f && !t) return;
        out.push(fixRange(f + '-' + t));
      });
      return out;
    };

    closed.addEventListener('change', function () {
      if (!closed.checked && !list.children.length) list.appendChild(makeRange('', '', slot));
      slot.sync();
    });

    add.addEventListener('click', function () { list.appendChild(makeRange('', '', slot)); });

    slot.load(ranges);

    return slot;
  }

  // --- Hours editor ------------------------------------------------------------

  function buildHours(root, hidden) {
    var types = parseJson(root.getAttribute('data-types'), {});
    var data = parseJson(hidden.value, {});
    var sets = [];

    Object.keys(types).forEach(function (type) {
      var sd = data && typeof data[type] === 'object' && data[type] ? data[type] : null;
      var check = h('input', { type: 'checkbox' });
      check.checked = !!sd;

      var body = h('div', { class: 'hrs-body' });
      var set = { type: type, check: check, days: {}, exceptions: [] };

      function copyMonday(targets) {
        var rs = set.days.monday.read();
        targets.forEach(function (d) { set.days[d].load(rs); });
      }

      body.appendChild(h('div', { class: 'hrs-tools' }, [
        h('button', { type: 'button', text: 'Copy Monday to weekdays', on: { click: function () { copyMonday(['tuesday', 'wednesday', 'thursday', 'friday']); } } }),
        h('button', { type: 'button', text: 'Copy Monday to all days', on: { click: function () { copyMonday(['tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']); } } })
      ]));

      DAYS.forEach(function (d) {
        var slot = makeSlot(sd && sd[d[0]]);
        set.days[d[0]] = slot;
        body.appendChild(h('div', { class: 'hrs-day' }, [h('span', { class: 'hrs-dayname', text: d[1] }), slot.el]));
      });

      // Exceptions (public holidays, one-off closures) belong to the main opening hours
      if (type === 'open') {
        var exWrap = h('div', { class: 'hrs-exceptions' });

        var addException = function (key, ranges) {
          var yearly = /^\d{2}-\d{2}$/.test(key || '');
          var date = yearly ? new Date().getFullYear() + '-' + key : (key || '');
          var dateIn = h('input', { type: 'date', class: 'form-input', value: date, 'aria-label': 'Exception date' });
          var yearlyIn = h('input', { type: 'checkbox' });
          yearlyIn.checked = yearly;
          var slot = makeSlot(ranges || []);
          var row = h('div', { class: 'hrs-exception' }, [
            dateIn,
            h('label', {}, [yearlyIn, ' Every year']),
            slot.el,
            h('button', {
              type: 'button', class: 'hrs-x', 'aria-label': 'Remove this exception', text: 'x',
              on: {
                click: function () {
                  row.remove();
                  set.exceptions = set.exceptions.filter(function (e) { return e.row !== row; });
                }
              }
            })
          ]);
          exWrap.appendChild(row);
          set.exceptions.push({ row: row, date: dateIn, yearly: yearlyIn, slot: slot });
        };

        var existing = (sd && sd.exceptions) || {};
        Object.keys(existing).forEach(function (k) { addException(k, existing[k]); });

        body.appendChild(h('p', { class: 'hrs-sub', text: 'Exceptions: public holidays and one-off changes' }));
        body.appendChild(exWrap);
        body.appendChild(h('button', { type: 'button', text: '+ Add exception', on: { click: function () { addException('', []); } } }));
      }

      body.style.display = check.checked ? '' : 'none';
      check.addEventListener('change', function () { body.style.display = check.checked ? '' : 'none'; });

      root.appendChild(h('fieldset', { class: 'hrs-set' }, [
        h('legend', {}, [h('label', {}, [check, ' ' + types[type]])]),
        body
      ]));

      sets.push(set);
    });

    return function serialize() {
      var out = {};

      sets.forEach(function (set) {
        if (!set.check.checked) return;

        var o = {};
        DAYS.forEach(function (d) { o[d[0]] = set.days[d[0]].read(); });

        var ex = {};
        set.exceptions.forEach(function (e) {
          if (!e.date.value) return;
          var key = e.yearly.checked ? e.date.value.slice(5) : e.date.value;
          ex[key] = e.slot.read();
        });
        if (Object.keys(ex).length) o.exceptions = ex;

        out[set.type] = o;
      });

      hidden.value = Object.keys(out).length ? JSON.stringify(out) : '';
    };
  }

  // --- Links editor ------------------------------------------------------------

  function buildLinks(root, hidden) {
    var types = parseJson(root.getAttribute('data-types'), {});
    var data = parseJson(hidden.value, []);
    var list = h('div', { class: 'lnk-list' });
    var rows = [];

    function add(link) {
      link = link || {};
      var select = h('select', { class: 'form-select', 'aria-label': 'Link type' });
      Object.keys(types).forEach(function (k) { select.appendChild(h('option', { value: k, text: types[k] })); });
      select.value = link.type || 'website';

      var url = h('input', { type: 'text', class: 'form-input', inputmode: 'url', placeholder: 'example.co.nz', 'aria-label': 'Web address', value: link.url || '' });
      var label = h('input', { type: 'text', class: 'form-input', placeholder: 'Label (optional)', 'aria-label': 'Label', value: link.label || '' });

      var row = h('div', { class: 'lnk-row' }, [
        select, url, label,
        h('button', {
          type: 'button', class: 'hrs-x', 'aria-label': 'Remove this link', text: 'x',
          on: { click: function () { row.remove(); rows = rows.filter(function (r) { return r.row !== row; }); } }
        })
      ]);

      list.appendChild(row);
      rows.push({ row: row, type: select, url: url, label: label });
    }

    (Array.isArray(data) ? data : []).forEach(add);

    root.appendChild(list);
    root.appendChild(h('button', { type: 'button', text: '+ Add link', on: { click: function () { add(); } } }));

    return function serialize() {
      var out = [];

      rows.forEach(function (r) {
        var u = r.url.value.trim();
        var l = r.label.value.trim();
        if (!u && !l) return;
        var entry = { type: r.type.value, url: u };
        if (l) entry.label = l;
        out.push(entry);
      });

      hidden.value = out.length ? JSON.stringify(out) : '';
    };
  }

  // --- Trading status: show only the fields that status uses ---------------------

  function initConditionals() {
    function apply() {
      Array.prototype.forEach.call(document.querySelectorAll('[data-depends-field]'), function (el) {
        var field = document.querySelector('[name="' + el.getAttribute('data-depends-field') + '"]');
        if (!field) return;
        var allowed = el.getAttribute('data-depends-values').split(',');
        el.style.display = allowed.indexOf(field.value) !== -1 ? '' : 'none';
      });
    }

    apply();

    document.addEventListener('change', function (e) {
      if (e.target.matches && e.target.matches('select, input')) apply();
    });
  }

  function initTodayButtons() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-fill-today]'), function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById(btn.getAttribute('data-fill-today'));
        if (!input) return;
        var d = new Date();
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        input.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
      });
    });
  }

  // --- "Moved to" picker: type to search, choose from the list -------------------

  function initMovedTo() {
    var text = document.getElementById('moved_to_text');
    var hidden = document.getElementById('place_moved_to');
    var list = document.getElementById('moved_to_options');
    if (!text || !hidden || !list) return null;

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
        var params = new URLSearchParams({ q: q, exclude: text.getAttribute('data-exclude') || '' });
        fetch('/api/admin/places/search?' + params, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (res) { return res.json(); })
          .then(function (rows) {
            options = {};
            list.innerHTML = '';
            rows.forEach(function (r) {
              options[r.label] = String(r.id);
              list.appendChild(h('option', { value: r.label }));
            });
            hidden.value = options[text.value] || '';
          })
          .catch(function () { /* the list just stays empty */ });
      }, 250);
    });

    // Returns false (and shows a message) when text was typed but no place was chosen
    return function check() {
      var row = text.closest('[data-depends-field]');
      var visible = !row || row.style.display !== 'none';
      if (visible && text.value.trim() && !hidden.value) {
        text.setCustomValidity('Choose a place from the list.');
        text.reportValidity();
        return false;
      }
      return true;
    };
  }

  // --- Init --------------------------------------------------------------------

  // Photos: multi-upload, details, cover, reorder (drag or arrows) and delete.
  // Every change is saved to the server straight away, one small request each.
  function initGallery() {
    var root = document.getElementById('gallery');
    if (!root) return;

    var placeId = root.getAttribute('data-place');
    var maxImages = parseInt(root.getAttribute('data-max'), 10) || 30;
    var maxMb = parseInt(root.getAttribute('data-max-mb'), 10) || 12;
    var images = JSON.parse(root.getAttribute('data-images') || '[]') || [];
    var kinds = JSON.parse(root.getAttribute('data-kinds') || '{}') || {};
    var statuses = JSON.parse(root.getAttribute('data-statuses') || '{}') || {};
    var grid = document.getElementById('gal-grid');
    var emptyNote = document.getElementById('gal-empty');
    var fileInput = document.getElementById('gal-file');
    var drop = document.getElementById('gal-drop');
    var statusLine = document.getElementById('gal-status');
    var API = '/api/admin/places/images/';
    var allowed = ['image/jpeg', 'image/png', 'image/webp'];
    var queue = [];      // files waiting to upload
    var current = null;  // name of the file being uploaded
    var problems = [];   // upload errors, shown until dismissed
    var dragId = null;

    // The page's CSRF token, sent with every POST
    function csrfHeaders() {
      var meta = document.querySelector('meta[name="csrf-token"]');
      return { 'X-CSRF-Token': meta ? meta.content : '' };
    }

    function post(path, data) {
      var body = new FormData();
      Object.keys(data).forEach(function (k) {
        if (Array.isArray(data[k])) data[k].forEach(function (v) { body.append(k + '[]', v); });
        else body.append(k, data[k]);
      });
      return fetch(API + path, { method: 'POST', body: body, credentials: 'same-origin', headers: csrfHeaders() }).then(function (r) {
        return r.json().catch(function () { return { success: false, errors: { image: ['The server returned an unexpected response.'] } }; });
      }).catch(function () {
        return { success: false, errors: { image: ['Could not reach the server.'] } };
      });
    }

    function firstError(res) {
      var errors = res && res.errors ? res.errors : {};
      var keys = Object.keys(errors);
      return keys.length ? [].concat(errors[keys[0]])[0] : 'Something went wrong.';
    }

    function findIndex(id) {
      for (var i = 0; i < images.length; i++) if (images[i].id === id) return i;
      return -1;
    }

    // The flagged cover if it is published, otherwise the first published photo
    function coverId() {
      var published = images.filter(function (im) { return im.status === 'published'; });
      var flagged = published.filter(function (im) { return im.cover; });
      return flagged.length ? flagged[0].id : (published.length ? published[0].id : null);
    }

    function setStatus(text) { statusLine.textContent = text || ''; }

    function note(card, text, isError) {
      var el = card.querySelector('.gal-note');
      el.textContent = text;
      el.className = 'gal-note' + (isError ? ' is-error' : '');
      if (text && !isError) setTimeout(function () { if (el.textContent === text) el.textContent = ''; }, 1500);
    }

    function saveOrder() {
      return post('reorder', { place_id: placeId, ids: images.map(function (im) { return im.id; }) }).then(function (res) {
        if (!res.success) setStatus('Could not save the new order: ' + firstError(res));
        else setStatus('Order saved.');
      });
    }

    function move(id, to) {
      var from = findIndex(id);
      if (from < 0 || to < 0 || to >= images.length || to === from) return;
      images.splice(to, 0, images.splice(from, 1)[0]);
      render();
      saveOrder();
    }

    function field(card, image, name, label, control) {
      control.setAttribute('aria-label', label);
      control.addEventListener('change', function () {
        var data = { image_id: image.id };
        data[name] = control.value;
        post('update', data).then(function (res) {
          if (!res.success) { note(card, firstError(res), true); return; }
          Object.keys(res.image).forEach(function (k) { image[k] = res.image[k]; });
          if (name === 'status') render(); else note(card, 'Saved', false);
        });
      });
      return control;
    }

    function option(value, label, selected) { return h('option', { value: value, text: label, selected: selected }); }

    function buildCard(image, index, isCover) {
      var kindSelect = h('select', {}, Object.keys(kinds).map(function (k) { return option(k, kinds[k], image.kind === k); }));
      var statusSelect = h('select', {}, Object.keys(statuses).map(function (k) { return option(k, statuses[k], image.status === k); }));

      var img = h('img', { src: image.thumb, alt: image.alt || '', draggable: 'true', width: '230', height: '172' });
      var card = h('li', { class: 'gal-card' + (image.status !== 'published' ? ' is-offsite' : ''), 'data-id': String(image.id) });

      img.addEventListener('dragstart', function (e) {
        dragId = image.id;
        card.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', String(image.id));
        if (e.dataTransfer.setDragImage) e.dataTransfer.setDragImage(card, 20, 20);
      });
      img.addEventListener('dragend', function () { dragId = null; card.classList.remove('is-dragging'); });
      card.addEventListener('dragover', function (e) {
        if (dragId === null || dragId === image.id) return;
        e.preventDefault();
        card.classList.add('is-over');
      });
      card.addEventListener('dragleave', function () { card.classList.remove('is-over'); });
      card.addEventListener('drop', function (e) {
        if (dragId === null) return;
        e.preventDefault();
        card.classList.remove('is-over');
        var from = dragId;
        dragId = null;
        move(from, findIndex(image.id));
      });

      var actions = h('div', { class: 'gal-actions' }, [
        h('button', { type: 'button', text: '\u2190', title: 'Move earlier', 'aria-label': 'Move earlier', disabled: index === 0, on: { click: function () { move(image.id, index - 1); } } }),
        h('button', { type: 'button', text: '\u2192', title: 'Move later', 'aria-label': 'Move later', disabled: index === images.length - 1, on: { click: function () { move(image.id, index + 1); } } }),
        (!isCover && image.status === 'published') ? h('button', { type: 'button', text: 'Set as cover', on: { click: function () {
          post('cover', { image_id: image.id }).then(function (res) {
            if (!res.success) { note(card, firstError(res), true); return; }
            images.forEach(function (im) { im.cover = im.id === image.id; });
            render();
          });
        } } }) : null,
        h('button', { type: 'button', class: 'gal-delete', text: 'Delete', on: { click: function () {
          if (!window.confirm('Delete this photo? This can\'t be undone.')) return;
          post('delete', { image_id: image.id }).then(function (res) {
            if (!res.success) { note(card, firstError(res), true); return; }
            images.splice(findIndex(image.id), 1);
            render();
          });
        } } })
      ]);

      [
        isCover ? h('span', { class: 'gal-badge', text: 'Cover' }) : null,
        img,
        h('p', { class: 'gal-meta', text: image.name + (image.width ? ' (' + image.width + ' x ' + image.height + ')' : ''), title: image.name }),
        field(card, image, 'kind', 'Photo type', kindSelect),
        field(card, image, 'alt', 'Alt text', h('input', { type: 'text', value: image.alt, placeholder: 'Alt text: describe the photo', maxlength: '255' })),
        field(card, image, 'caption', 'Caption', h('input', { type: 'text', value: image.caption, placeholder: 'Caption (optional)', maxlength: '255' })),
        field(card, image, 'credit', 'Credit', h('input', { type: 'text', value: image.credit, placeholder: 'Credit (optional)', maxlength: '255' })),
        field(card, image, 'status', 'Status', statusSelect),
        actions,
        h('p', { class: 'gal-note', role: 'status' })
      ].forEach(function (node) { if (node) card.appendChild(node); });

      return card;
    }

    function render() {
      grid.innerHTML = '';
      var cover = coverId();
      images.forEach(function (image, i) { grid.appendChild(buildCard(image, i, image.id === cover)); });

      if (current) {
        grid.appendChild(h('li', { class: 'gal-card is-uploading' }, [h('p', { class: 'gal-meta', text: 'Uploading ' + current + '...' })]));
      }

      problems.forEach(function (problem, i) {
        grid.appendChild(h('li', { class: 'gal-card gal-problem' }, [
          h('p', { class: 'gal-error', text: problem.name + ': ' + problem.message }),
          h('button', { type: 'button', text: 'Dismiss', on: { click: function () { problems.splice(i, 1); render(); } } })
        ]));
      });

      emptyNote.style.display = (images.length || current || queue.length || problems.length) ? 'none' : 'block';
    }

    function next() {
      if (current || !queue.length) return;
      var file = queue.shift();
      current = file.name;
      setStatus('Uploading ' + file.name + (queue.length ? ' (' + queue.length + ' more waiting)' : '') + '...');
      render();

      var body = new FormData();
      body.append('item_id', placeId);
      body.append('image', file);
      fetch(API + 'upload', { method: 'POST', body: body, credentials: 'same-origin', headers: csrfHeaders() }).then(function (r) {
        return r.json().catch(function () { return { success: false, errors: { image: ['The server returned an unexpected response.'] } }; });
      }).catch(function () {
        return { success: false, errors: { image: ['Could not reach the server.'] } };
      }).then(function (res) {
        if (res.success) images.push(res.image);
        else problems.push({ name: file.name, message: firstError(res) });
        current = null;
        if (!queue.length) setStatus(res.success ? 'Upload complete.' : 'Some photos could not be uploaded.');
        render();
        next();
      });
    }

    function addFiles(list) {
      var files = Array.prototype.slice.call(list || []);
      var room = maxImages - images.length - queue.length - (current ? 1 : 0);

      files.forEach(function (file) {
        if (allowed.indexOf(file.type) === -1) problems.push({ name: file.name, message: 'Please choose a JPG, PNG or WebP image.' });
        else if (file.size > maxMb * 1024 * 1024) problems.push({ name: file.name, message: 'Photos must be ' + maxMb + 'MB or smaller.' });
        else if (room <= 0) problems.push({ name: file.name, message: 'A place can have up to ' + maxImages + ' photos.' });
        else { queue.push(file); room--; }
      });

      render();
      next();
    }

    fileInput.addEventListener('change', function () { addFiles(fileInput.files); fileInput.value = ''; });

    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        if (!e.dataTransfer || Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') === -1) return;
        e.preventDefault();
        drop.classList.add('is-over');
      });
    });
    drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
    drop.addEventListener('drop', function (e) {
      if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) return;
      e.preventDefault();
      drop.classList.remove('is-over');
      addFiles(e.dataTransfer.files);
    });

    render();
  }

  // Cuisine picker: filter box, a "main" radio that follows the ticked rows, and a cap on how many can be ticked
  function initCuisines() {
    var root = document.getElementById('cuisine-picker');
    if (!root) return;

    var max = parseInt(root.getAttribute('data-max'), 10) || 5;
    var rows = Array.prototype.slice.call(root.querySelectorAll('.cui-row'));
    var filter = document.getElementById('cuisine-filter');

    function boxOf(row) { return row.querySelector('input[type=checkbox]'); }
    function radioOf(row) { return row.querySelector('input[type=radio]'); }

    function refresh() {
      var checked = rows.filter(function (r) { return boxOf(r).checked; });
      var anyMain = checked.some(function (r) { return radioOf(r).checked; });

      if (!anyMain && checked.length) radioOf(checked[0]).checked = true;

      rows.forEach(function (r) {
        var on = boxOf(r).checked;
        var full = !on && checked.length >= max;
        r.classList.toggle('is-checked', on);
        r.classList.toggle('is-disabled', full);
        boxOf(r).disabled = full;
        radioOf(r).disabled = !on;
        if (!on) radioOf(r).checked = false;
      });
    }

    function applyFilter() {
      var q = filter ? filter.value.trim().toLowerCase() : '';
      rows.forEach(function (r) {
        var show = q === '' || r.getAttribute('data-name').indexOf(q) !== -1 || boxOf(r).checked;
        r.classList.toggle('is-hidden', !show);
      });
    }

    rows.forEach(function (r) { boxOf(r).addEventListener('change', function () { refresh(); applyFilter(); }); });
    if (filter) {
      filter.addEventListener('input', applyFilter);
      // Enter in the filter box shouldn't submit the whole form
      filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }

    refresh();
  }

  function init() {
    initConditionals();
    initTodayButtons();
    initCuisines();
    initGallery();

    var checkMoved = initMovedTo();
    var serializers = [];
    var hoursHidden = null;
    var linksHidden = null;

    var hoursRoot = document.getElementById('hours-editor');
    hoursHidden = document.getElementById('place_hours');
    if (hoursRoot && hoursHidden) serializers.push(buildHours(hoursRoot, hoursHidden));

    var linksRoot = document.getElementById('links-editor');
    linksHidden = document.getElementById('place_links');
    if (linksRoot && linksHidden) serializers.push(buildLinks(linksRoot, linksHidden));

    var form = (hoursHidden || linksHidden || document.getElementById('moved_to_text') || {}).form;
    if (!form) return;

    form.addEventListener('submit', function (e) {
      if (checkMoved && !checkMoved()) {
        e.preventDefault();
        return;
      }
      serializers.forEach(function (fn) { fn(); });
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
