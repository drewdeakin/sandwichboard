// Menu editor (admin/places/menu.twig): sections and items with prices, dish types and dietary tags,
// plus "paste a menu" import. Nothing is sent until Save; the whole menu goes as JSON in #menu_data.
(function () {
  'use strict';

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

  function blankItem() {
    return { id: null, name: '', description: '', price: '', dish_id: '', vegetarian: false, vegan: false, gluten_free: false };
  }

  function blankSection(name) {
    return { id: null, name: name || '', description: '', items: [] };
  }

  // ---- paste import -------------------------------------------------------------------

  function titleCase(text) {
    return text.toLowerCase().replace(/(^|[\s\-\/&])([a-z])/g, function (m, pre, ch) { return pre + ch.toUpperCase(); });
  }

  // A line is a section heading if it starts with #, ends with a colon, or is in CAPITALS.
  // Headings typed in capitals are tidied to Title Case.
  function headingOf(line) {
    var text = null;
    var m = line.match(/^#+\s*(.+?)\s*#*$/);
    if (m) text = m[1];
    else if ((m = line.match(/^(.{2,80}?)\s*:$/))) text = m[1];
    else if (/[A-Z]{3}/.test(line) && !/[a-z]/.test(line) && !/\d/.test(line) && line.length <= 60) text = line;
    if (text === null) return null;
    return (/[A-Z]{3}/.test(text) && !/[a-z]/.test(text)) ? titleCase(text) : text;
  }

  var TAGS = '(?:vgn|vg|v|gfo|gf)';

  function parseItem(line) {
    var item = blankItem();
    var rest = line;

    // (V) (VG) (GF) [v] (V, GF)
    rest = rest.replace(new RegExp('[\\(\\[]\\s*(' + TAGS + '(?:\\s*[,\\/&]\\s*' + TAGS + ')*)\\s*[\\)\\]]', 'gi'), function (m, tags) {
      tags.toLowerCase().split(/[,\/&]/).forEach(function (tag) {
        tag = tag.trim();
        if (tag === 'v') item.vegetarian = true;
        else if (tag === 'vg' || tag === 'vgn') { item.vegan = true; item.vegetarian = true; }
        else if (tag === 'gf' || tag === 'gfo') item.gluten_free = true;
      });
      return ' ';
    }).replace(/\s+/g, ' ').trim();

    // A price on the end: $14, $14.50, 14.50, or a bare whole number set apart from the name
    var pm = rest.match(/(?:^|[\s\-|:,])((?:NZ)?\$)?\s*(\d{1,4}(?:\.\d{1,2})?)$/i);
    if (pm) {
      var before = rest.slice(0, pm.index).replace(/[\s\-|:,]+$/, '');
      var explicit = !!pm[1] || pm[2].indexOf('.') !== -1;
      if (before && (explicit || !/(?:\bno\.?|#|\bnumber|\boption)$/i.test(before))) {
        item.price = pm[2];
        rest = before;
      }
    }

    // Name, then description after " - ", " | ", a dash, or a tab
    var parts = rest.split(/\s+(?:-{1,2}|\u2013|\u2014|\|)\s+|\t+/);
    item.name = parts[0].trim();
    item.description = parts.slice(1).join(', ').trim();
    return item;
  }

  function parsePaste(text) {
    var sections = [];
    var current = null;

    String(text || '').replace(/\r/g, '').split('\n').forEach(function (raw) {
      var line = raw.trim();
      if (!line) return;

      var heading = headingOf(line);
      if (heading !== null) {
        current = blankSection(heading);
        sections.push(current);
        return;
      }

      if (!current) { current = blankSection('Menu'); sections.push(current); }
      current.items.push(parseItem(line));
    });

    return sections;
  }

  // ---- editor ---------------------------------------------------------------------------

  function init() {
    var root = document.getElementById('menu-editor');
    var hidden = document.getElementById('menu_data');
    if (!root || !hidden) return;

    var form = hidden.form;
    var dishTypes = parseJson(root.getAttribute('data-dish-types'), []);
    var maxSections = parseInt(root.getAttribute('data-max-sections'), 10) || 40;
    var maxItems = parseInt(root.getAttribute('data-max-items'), 10) || 400;
    var counter = document.getElementById('mnu-count');
    var sections = parseJson(hidden.value, []);
    var focusNext = null;   // { s, i } to focus after the next render
    var dirty = false;

    if (!Array.isArray(sections)) sections = [];
    sections = sections.map(function (s) {
      s = s || {};
      s.items = Array.isArray(s.items) ? s.items : [];
      s.items = s.items.map(function (it) { return Object.assign(blankItem(), it); });
      return Object.assign(blankSection(), s);
    });

    function totalItems() { return sections.reduce(function (n, s) { return n + s.items.length; }, 0); }

    function touch() { dirty = true; updateCount(); }

    function updateCount() {
      var items = totalItems();
      counter.textContent = sections.length + (sections.length === 1 ? ' section, ' : ' sections, ') + items + (items === 1 ? ' item' : ' items');
    }

    function bind(input, obj, key) {
      input.addEventListener('input', function () { obj[key] = input.value; touch(); });
      return input;
    }

    function moveSection(i, to) {
      if (to < 0 || to >= sections.length) return;
      sections.splice(to, 0, sections.splice(i, 1)[0]);
      touch(); render();
    }

    // Up from the top of a section goes to the end of the one above, and the reverse
    function moveItem(si, ii, dir) {
      var item = sections[si].items.splice(ii, 1)[0];
      var ts = si, ti = ii + dir;
      if (ti < 0) {
        if (si === 0) { sections[si].items.splice(0, 0, item); return; }
        ts = si - 1; ti = sections[ts].items.length;
      } else if (ti > sections[si].items.length) {
        if (si === sections.length - 1) { sections[si].items.splice(ii, 0, item); return; }
        ts = si + 1; ti = 0;
      }
      sections[ts].items.splice(ti, 0, item);
      focusNext = null;
      touch(); render();
    }

    function addItem(si) {
      if (totalItems() >= maxItems) { window.alert('A menu can have up to ' + maxItems + ' items.'); return; }
      sections[si].items.push(blankItem());
      focusNext = { s: si, i: sections[si].items.length - 1 };
      touch(); render();
    }

    function buildItem(si, ii) {
      var item = sections[si].items[ii];
      var last = sections.length - 1;

      var vegetarian = h('input', { type: 'checkbox', checked: item.vegetarian || item.vegan, disabled: item.vegan });
      var vegan = h('input', { type: 'checkbox', checked: item.vegan });
      var gluten = h('input', { type: 'checkbox', checked: item.gluten_free });

      vegetarian.addEventListener('change', function () { item.vegetarian = vegetarian.checked; touch(); });
      vegan.addEventListener('change', function () {
        item.vegan = vegan.checked;
        if (vegan.checked) { item.vegetarian = true; vegetarian.checked = true; }
        vegetarian.disabled = vegan.checked;
        touch();
      });
      gluten.addEventListener('change', function () { item.gluten_free = gluten.checked; touch(); });

      var dish = h('select', { 'aria-label': 'Dish type' }, [h('option', { value: '', text: 'No dish type' })].concat(dishTypes.map(function (d) {
        return h('option', { value: String(d.id), text: d.name, selected: String(item.dish_id) === String(d.id) });
      })));
      dish.addEventListener('change', function () { item.dish_id = dish.value; touch(); });

      var name = bind(h('input', { type: 'text', value: item.name, placeholder: 'Item name', maxlength: '255', 'aria-label': 'Item name', 'data-role': 'item-name' }), item, 'name');
      var price = bind(h('input', { type: 'text', value: item.price, placeholder: '0.00', inputmode: 'decimal', 'aria-label': 'Price', 'data-role': 'item-price' }), item, 'price');
      var desc = bind(h('input', { type: 'text', value: item.description, placeholder: 'Description (optional)', maxlength: '255', 'aria-label': 'Item description' }), item, 'description');

      var li = h('li', { class: 'mnu-item' }, [
        name,
        price,
        dish,
        h('div', { class: 'mnu-flags' }, [
          h('label', { title: 'Vegetarian' }, [vegetarian, ' V']),
          h('label', { title: 'Vegan' }, [vegan, ' VG']),
          h('label', { title: 'Gluten free' }, [gluten, ' GF'])
        ]),
        h('span'),
        h('div', { class: 'mnu-desc' }, [desc]),
        h('div', { class: 'mnu-controls' }, [
          h('button', { type: 'button', text: '\u2191', title: 'Move up', 'aria-label': 'Move item up', disabled: si === 0 && ii === 0, on: { click: function () { moveItem(si, ii, -1); } } }),
          h('button', { type: 'button', text: '\u2193', title: 'Move down', 'aria-label': 'Move item down', disabled: si === last && ii === sections[si].items.length - 1, on: { click: function () { moveItem(si, ii, 1); } } }),
          h('button', { type: 'button', text: 'Delete', 'aria-label': 'Delete item', 'data-role': 'item-delete', on: { click: function () { sections[si].items.splice(ii, 1); touch(); render(); } } })
        ])
      ]);
      return li;
    }

    function buildSection(si) {
      var section = sections[si];

      var name = bind(h('input', { type: 'text', value: section.name, placeholder: 'Section name (Starters, Burgers...)', maxlength: '255', 'aria-label': 'Section name', 'data-role': 'section-name' }), section, 'name');
      var desc = bind(h('input', { type: 'text', value: section.description, placeholder: 'Section description (optional)', maxlength: '255', 'aria-label': 'Section description' }), section, 'description');

      return h('div', { class: 'mnu-section', 'data-section': String(si) }, [
        h('div', { class: 'mnu-section-head' }, [
          name,
          desc,
          h('div', { class: 'mnu-controls' }, [
            h('button', { type: 'button', text: '\u2191', title: 'Move section up', 'aria-label': 'Move section up', disabled: si === 0, on: { click: function () { moveSection(si, si - 1); } } }),
            h('button', { type: 'button', text: '\u2193', title: 'Move section down', 'aria-label': 'Move section down', disabled: si === sections.length - 1, on: { click: function () { moveSection(si, si + 1); } } }),
            h('button', { type: 'button', text: 'Delete section', 'data-role': 'section-delete', on: { click: function () {
              if (section.items.length && !window.confirm('Delete this section and its ' + section.items.length + (section.items.length === 1 ? ' item?' : ' items?'))) return;
              sections.splice(si, 1); touch(); render();
            } } })
          ])
        ]),
        h('ul', { class: 'mnu-items' }, section.items.map(function (item, ii) { return buildItem(si, ii); })),
        h('p', {}, [h('button', { type: 'button', text: '+ Add item', 'data-role': 'add-item', on: { click: function () { addItem(si); } } })])
      ]);
    }

    function render() {
      root.innerHTML = '';
      sections.forEach(function (s, si) { root.appendChild(buildSection(si)); });
      updateCount();

      if (focusNext) {
        var target = root.querySelectorAll('.mnu-section')[focusNext.s];
        var field = target ? target.querySelectorAll('[data-role=item-name]')[focusNext.i] : null;
        if (field) field.focus();
        focusNext = null;
      }
    }

    document.getElementById('menu-add-section').addEventListener('click', function () {
      if (sections.length >= maxSections) { window.alert('A menu can have up to ' + maxSections + ' sections.'); return; }
      sections.push(blankSection());
      touch(); render();
      var names = root.querySelectorAll('[data-role=section-name]');
      names[names.length - 1].focus();
    });

    var pasteBox = document.getElementById('menu-paste');
    var pasteMsg = document.getElementById('menu-paste-msg');
    document.getElementById('menu-paste-add').addEventListener('click', function () {
      var added = parsePaste(pasteBox.value);
      var count = added.reduce(function (n, s) { return n + s.items.length; }, 0);

      if (!added.length) { pasteMsg.textContent = 'Nothing to add. Paste the menu text first.'; return; }
      if (sections.length + added.length > maxSections || totalItems() + count > maxItems) {
        pasteMsg.textContent = 'That would go over the limit of ' + maxSections + ' sections or ' + maxItems + ' items.';
        return;
      }

      added.forEach(function (s) { sections.push(s); });
      pasteBox.value = '';
      pasteMsg.textContent = 'Added ' + added.length + (added.length === 1 ? ' section and ' : ' sections and ') + count + (count === 1 ? ' item' : ' items') + '. Check them below, then press Save.';
      touch(); render();
    });

    // Send the menu as JSON; warn before leaving with unsaved changes
    form.addEventListener('submit', function () {
      dirty = false;
      hidden.value = JSON.stringify(sections.map(function (s) {
        return { id: s.id, name: s.name, description: s.description, items: s.items.map(function (it) {
          return { id: it.id, name: it.name, description: it.description, price: it.price, dish_id: it.dish_id, vegetarian: !!it.vegetarian, vegan: !!it.vegan, gluten_free: !!it.gluten_free };
        }) };
      }));
    });
    window.addEventListener('beforeunload', function (e) {
      if (!dirty) return;
      e.preventDefault();
      e.returnValue = '';
    });

    render();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();