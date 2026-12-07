(function () {
  'use strict';
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  /* Icon from the TechZeeLand Icons service (stylesheet is linked in the admin header). */
  function ico(name) { var i = document.createElement('i'); i.className = 'zi zi-' + name; i.setAttribute('aria-hidden', 'true'); return i; }
  function el(tag, attrs, children) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'class') n.className = attrs[k];
      else if (k === 'text') n.textContent = attrs[k];
      else if (k === 'value') n.value = attrs[k];
      else n.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) n.appendChild(c); });
    return n;
  }

  /* ------------------------------------------------ character counters --- */
  $$('[data-counter-for]').forEach(function (c) {
    var input = document.getElementById(c.getAttribute('data-counter-for')), max = c.getAttribute('data-max');
    if (!input) return;
    var upd = function () { c.textContent = input.value.length + ' / ' + max; };
    input.addEventListener('input', upd); upd();
  });

  /* ---------------------------------------------------------- tag chips --- */
  $$('input[data-chips]').forEach(function (input) {
    var tags = [];
    var box = el('div', { 'class': 'chip-input' });
    var typer = el('input', { type: 'text', placeholder: input.getAttribute('placeholder') || '' });
    input.type = 'hidden';
    input.parentNode.insertBefore(box, input);
    box.appendChild(typer);

    function sync() { input.value = tags.join(', '); }
    function render() {
      $$('.tag', box).forEach(function (t) { t.remove(); });
      tags.forEach(function (t, i) {
        var rm = el('button', { type: 'button', 'aria-label': 'Remove ' + t }, [ico('x')]);
        rm.addEventListener('click', function () { tags.splice(i, 1); render(); sync(); });
        box.insertBefore(el('span', { 'class': 'tag' }, [document.createTextNode(t), rm]), typer);
      });
    }
    function add(raw) {
      raw.split(/[,\n;]+/).forEach(function (part) {
        var t = part.replace(/\s+/g, ' ').trim().slice(0, 40);
        if (!t || tags.length >= 20) return;
        if (!tags.some(function (x) { return x.toLowerCase() === t.toLowerCase(); })) tags.push(t);
      });
      render(); sync();
    }
    add(input.value);
    typer.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(typer.value); typer.value = ''; }
      else if (e.key === 'Backspace' && !typer.value && tags.length) { tags.pop(); render(); sync(); }
    });
    typer.addEventListener('blur', function () { if (typer.value.trim()) { add(typer.value); typer.value = ''; } });
    typer.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text');
      if (/[,\n;]/.test(text)) { e.preventDefault(); add(text); }
    });
    box.addEventListener('click', function () { typer.focus(); });
  });

  /* --------------------------------------------------- image previews ----- */
  $$('input[type=file][data-preview]').forEach(function (input) {
    var target = document.querySelector(input.getAttribute('data-preview'));
    if (!target) return;
    input.addEventListener('change', function () {
      $$('.is-new', target).forEach(function (n) { n.remove(); });
      if (input.hasAttribute('data-replace')) $$('.thumb-tile', target).forEach(function (n) { n.style.opacity = '.35'; });
      Array.prototype.forEach.call(input.files, function (file) {
        if (!/^image\//.test(file.type)) return;
        var img = el('img', { alt: '' });
        img.src = URL.createObjectURL(file);
        target.appendChild(el('div', { 'class': 'thumb-tile is-new' }, [img]));
      });
    });
  });

  /* --------------------------------------------------------- page slug ---- */
  var nameEl = document.getElementById('name'), slugEl = document.getElementById('slug'), slugPrev = document.getElementById('slugPreview');
  if (nameEl && slugEl && slugPrev) {
    var slugify = function (s) { return s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); };
    var show = function () { slugPrev.textContent = slugify(slugEl.value) || slugify(nameEl.value) || '…'; };
    nameEl.addEventListener('input', show); slugEl.addEventListener('input', show); show();
  }

  /* ------------------------------------------------ unsaved-changes note --- */
  var pform = document.getElementById('productForm'), note = document.getElementById('dirtyNote');
  if (pform && note) {
    var dirty = false, submitting = false;
    pform.addEventListener('input', function () { dirty = true; note.textContent = 'Unsaved changes'; });
    pform.addEventListener('change', function () { dirty = true; note.textContent = 'Unsaved changes'; });
    pform.addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) { if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; } });
  }

  /* ------------------------------------------- product form: pre-order + section nav --- */
  var preBox = document.getElementById('is_preorder'), preFields = document.getElementById('preorderFields');
  if (preBox && preFields) preBox.addEventListener('change', function () { preFields.hidden = !preBox.checked; });

  var stepLinks = $$('#formSteps a');
  if (stepLinks.length && 'IntersectionObserver' in window) {
    var targets = stepLinks.map(function (a) { return document.querySelector(a.getAttribute('href')); });
    var setActive = function (t) { stepLinks.forEach(function (a, i) { a.classList.toggle('is-active', targets[i] === t); }); };
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) setActive(en.target); });
    }, { rootMargin: '-130px 0px -60% 0px', threshold: 0 });
    targets.forEach(function (t) { if (t) io.observe(t); });
  }

  /* ========================================================================
     Variant editor: Colors + Sizes + per-combination stock
     ======================================================================== */
  var mount = document.getElementById('variantEditor');
  if (!mount || !window.STORE_VARIANT_EDITOR) return;
  var init = window.STORE_VARIANT_EDITOR;
  var stockInput = document.getElementById('stock'), stockHint = document.getElementById('stockHint');
  var uid = 0, nextRid = function () { return 'r' + (++uid); };

  var colors = [], sizes = [];     // {rid, name, swatch, image, weight, h, w, d}
  var comboState = {};             // "cRid|sRid" -> {id, sku, delta, stock, active}

  var colorList = el('div', { 'class': 'opt-list' });
  var sizeList = el('div', { 'class': 'opt-list' });
  var comboWrap = el('div');

  function addBtn(label, fn) { var b = el('button', { type: 'button', 'class': 'btn btn-outline btn-sm', text: label }); b.addEventListener('click', fn); return b; }

  mount.appendChild(el('div', { 'class': 'opt-block' }, [
    el('h3', { text: 'Colors' }), el('div', { 'class': 'help', text: 'Give each color a swatch and/or a main photo plus more photos — the product gallery switches to that color\'s photos when it is chosen. "Extra price" is added to the base price (leave empty for none).' }),
    colorList, addBtn('+ Add color', function () { addColor({}); refreshCombos(); focusLast(colorList); })
  ]));
  mount.appendChild(el('div', { 'class': 'opt-block' }, [
    el('h3', { text: 'Sizes' }), el('div', { 'class': 'help', text: 'A size can have its own extra price, photo, weight and dimensions. Anything left empty uses the product\'s own value.' }),
    sizeList, addBtn('+ Add size', function () { addSize({}); refreshCombos(); focusLast(sizeList); })
  ]));
  mount.appendChild(el('div', { 'class': 'opt-block' }, [
    el('h3', { text: 'Stock per combination' }), el('div', { 'class': 'help', text: 'Set the stock for every color/size pair. "Combination extra" is only for a specific pair that costs more or less on top of the color and size extras above.' }), comboWrap
  ]));

  function priceField(nm, o, min) {
    var attrs = { type: 'number', step: '0.01', name: nm, value: o.delta ? o.delta : '', placeholder: '0', 'aria-label': 'Extra price' };
    if (min !== undefined) attrs.min = min;
    var input = el('input', attrs);
    input.addEventListener('input', function () { o.delta = input.value; });
    return el('div', {}, [el('span', { 'class': 'mini-label', text: 'Extra price' }), el('div', { 'class': 'mini-affix' }, [el('span', { text: window.STORE_CURRENCY || '' }), input])]);
  }

  function focusLast(list) { var last = list.lastElementChild; if (last) { var i = last.querySelector('input[type=text]'); if (i) i.focus(); } }

  function imgPicker(fieldBase, obj) {
    var thumb = obj.image ? el('img', { src: obj.image, alt: '' }) : el('span', { 'class': 'ph' }, [ico('plus')]);
    var file = el('input', { type: 'file', name: fieldBase + '_image[]', accept: 'image/jpeg,image/png,image/webp,image/gif' });
    var existing = el('input', { type: 'hidden', name: fieldBase + '_image_existing[]', value: obj.image || '' });
    var label = el('label', { text: obj.image ? 'Change' : 'Add photo' }, [file]);
    var clear = el('button', { type: 'button', 'class': 'clear-photo', title: 'Remove this photo', text: 'clear', style: obj.image ? '' : 'display:none' });
    var holder = el('div', { 'class': 'img-pick' }, [thumb, label, clear, existing]);
    file.addEventListener('change', function () {
      if (!file.files[0]) return;
      var img = el('img', { alt: '' }); img.src = URL.createObjectURL(file.files[0]);
      holder.replaceChild(img, holder.firstChild); thumb = img;
      label.firstChild.textContent = 'Change'; clear.style.display = '';
    });
    clear.addEventListener('click', function () {
      existing.value = ''; file.value = '';
      var ph = el('span', { 'class': 'ph' }, [ico('plus')]); holder.replaceChild(ph, holder.firstChild);
      label.firstChild.textContent = 'Add photo'; clear.style.display = 'none';
    });
    return holder;
  }

  /* Extra photos of one color / size / customization: the ones already saved (removable) + new files.
     Row identity travels as <kind>_rid[] so the server can match files to rows even after rows were removed. */
  function extraPhotos(kind, o) {
    var wrap = el('details', { 'class': 'opt-more opt-extra' });
    var existing = (o.extra || []).slice();
    var sum = el('summary', { text: '' });
    var grid = el('div', { 'class': 'extra-grid' });
    var file = el('input', { type: 'file', name: kind + '_extra[' + o.rid + '][]', accept: 'image/jpeg,image/png,image/webp,image/gif', multiple: 'multiple' });
    var addLbl = el('label', { 'class': 'extra-add' }, [ico('plus'), document.createTextNode(' Add photos'), file]);
    var rid = el('input', { type: 'hidden', name: kind + '_rid[]', value: o.rid });
    function count() { return grid.querySelectorAll('.extra-tile').length; }
    function refresh() { sum.textContent = 'More photos for this ' + (kind === 'custom' ? 'customization' : kind) + ' (' + count() + ') — shown in the gallery when it is selected'; }
    function addExisting(path) {
      var hid = el('input', { type: 'hidden', name: kind + '_extra_existing[' + o.rid + '][]', value: path });
      var rm = el('button', { type: 'button', 'class': 'extra-rm', title: 'Remove this photo' }, [ico('x')]);
      var tile = el('div', { 'class': 'extra-tile' }, [el('img', { src: path, alt: '' }), hid, rm]);
      rm.addEventListener('click', function () { tile.remove(); refresh(); });
      grid.appendChild(tile);
    }
    existing.forEach(addExisting);
    var fresh = el('div', { 'class': 'extra-fresh' });
    file.addEventListener('change', function () {
      fresh.innerHTML = '';
      Array.prototype.forEach.call(file.files, function (f) {
        var im = el('img', { alt: '' }); im.src = URL.createObjectURL(f);
        fresh.appendChild(el('div', { 'class': 'extra-tile is-new-tile' }, [im]));
      });
      refresh();
      document.dispatchEvent(new CustomEvent('files:changed'));
    });
    wrap.appendChild(sum); wrap.appendChild(rid);
    wrap.appendChild(el('div', { 'class': 'extra-body' }, [grid, fresh, addLbl]));
    if (existing.length) wrap.open = true;
    refresh();
    return wrap;
  }

  function addColor(c) {
    var o = { rid: nextRid(), name: c.name || '', swatch: c.swatch || '', image: c.image || '', delta: c.delta || '', extra: c.extra || [] };
    var picker = el('input', { type: 'color', title: 'Swatch color (optional)', value: o.swatch || '#cccccc', style: o.swatch ? '' : 'opacity:.45' });
    var hidden = el('input', { type: 'hidden', name: 'color_swatch[]', value: o.swatch });
    picker.addEventListener('input', function () { hidden.value = picker.value; picker.style.opacity = ''; });
    var name = el('input', { type: 'text', name: 'color_name[]', value: o.name, placeholder: 'e.g. Chestnut brown', maxlength: 60, 'aria-label': 'Color name' });
    name.addEventListener('input', function () { o.name = name.value.trim(); refreshCombos(); });
    var rm = el('button', { type: 'button', 'class': 'rm', title: 'Remove color' }, [ico('x')]);
    rm.addEventListener('click', function () { colors = colors.filter(function (x) { return x !== o; }); row.remove(); refreshCombos(); });
    var row = el('div', { 'class': 'opt-row color' }, [el('div', {}, [picker, hidden]), name, priceField('color_delta[]', o), imgPicker('color', o), rm, extraPhotos('color', o)]);
    colors.push(o); colorList.appendChild(row);
    return o;
  }

  function numField(label, nm, val, ph, o, key) {
    var input = el('input', { type: 'number', min: 0, name: nm, value: val === null || val === undefined ? '' : val, placeholder: ph || '' });
    input.addEventListener('input', function () { o[key] = input.value; });
    return el('div', {}, [el('span', { 'class': 'mini-label', text: label }), input]);
  }
  function baseVal(id) { var e = document.getElementById(id); return e && e.value ? e.value : ''; }

  function addSize(s) {
    var o = { rid: nextRid(), name: s.name || '', image: s.image || '', extra: s.extra || [], delta: s.delta || '', weight: s.weight, h: s.h, w: s.w, d: s.d };
    var name = el('input', { type: 'text', name: 'size_name[]', value: o.name, placeholder: 'e.g. Large', maxlength: 60, 'aria-label': 'Size name' });
    name.addEventListener('input', function () { o.name = name.value.trim(); refreshCombos(); });
    var rm = el('button', { type: 'button', 'class': 'rm', title: 'Remove size' }, [ico('x')]);
    rm.addEventListener('click', function () { sizes = sizes.filter(function (x) { return x !== o; }); row.remove(); refreshCombos(); });
    var hasDims = [o.weight, o.h, o.w, o.d].some(function (x) { return x !== null && x !== undefined && x !== ''; });
    var more = el('details', { 'class': 'opt-more' }, [
      el('summary', { text: 'Weight & dimensions for this size (optional)' }),
      el('div', { 'class': 'opt-dims' }, [
        numField('Weight g', 'size_weight[]', o.weight, baseVal('weight_grams'), o, 'weight'),
        numField('Height mm', 'size_h[]', o.h, baseVal('height_mm'), o, 'h'),
        numField('Width mm', 'size_w[]', o.w, baseVal('width_mm'), o, 'w'),
        numField('Depth mm', 'size_d[]', o.d, baseVal('depth_mm'), o, 'd')
      ])
    ]);
    if (hasDims) more.open = true;
    var row = el('div', { 'class': 'opt-row size' }, [
      el('div', {}, [el('span', { 'class': 'mini-label', text: 'Size name' }), name]),
      priceField('size_delta[]', o), imgPicker('size', o), rm, more, extraPhotos('size', o)
    ]);
    sizes.push(o); sizeList.appendChild(row);
    return o;
  }

  /* ---- customization choices ---- */
  var customMount = document.getElementById('customEditor');
  var customs = [], customList = el('div', { 'class': 'opt-list' });
  var customEmpty = el('div', { 'class': 'combo-empty', text: 'No customization yet — shoppers buy the product as it is.' });
  function syncCustomEmpty() { customEmpty.style.display = customs.length ? 'none' : ''; }
  function addCustom(c) {
    var o = { rid: nextRid(), name: c.name || '', note: c.note || '', delta: c.delta || '', image: c.image || '', extra: c.extra || [] };
    var name = el('input', { type: 'text', name: 'custom_name[]', value: o.name, placeholder: 'e.g. Name engraving', maxlength: 80, 'aria-label': 'Customization name' });
    var note = el('input', { type: 'text', name: 'custom_note[]', value: o.note, placeholder: 'e.g. Up to 12 letters — add details in the order note', maxlength: 255, 'aria-label': 'Short note' });
    var rm = el('button', { type: 'button', 'class': 'rm', title: 'Remove this customization' }, [ico('x')]);
    rm.addEventListener('click', function () { customs = customs.filter(function (x) { return x !== o; }); row.remove(); syncCustomEmpty(); });
    var row = el('div', { 'class': 'opt-row custom' }, [
      el('div', {}, [el('span', { 'class': 'mini-label', text: 'Choice name' }), name]),
      el('div', {}, [el('span', { 'class': 'mini-label', text: 'Note for shoppers (optional)' }), note]),
      priceField('custom_delta[]', o, 0), imgPicker('custom', o), rm, extraPhotos('custom', o)
    ]);
    customs.push(o); customList.appendChild(row); syncCustomEmpty();
    return o;
  }
  if (customMount) {
    customMount.appendChild(customEmpty);
    customMount.appendChild(customList);
    customMount.appendChild(addBtn('+ Add customization', function () { addCustom({}); focusLast(customList); }));
    (init.customs || []).forEach(function (c) { addCustom(c); });
  }

  /* ---- combinations table ---- */
  function key(c, s) { return (c ? c.rid : '') + '|' + (s ? s.rid : ''); }

  function refreshCombos() {
    var cs = colors.filter(function (c) { return c.name; }), ss = sizes.filter(function (s) { return s.name; });
    comboWrap.innerHTML = '';
    var total = 0, count = 0;
    if (!cs.length && !ss.length) {
      comboWrap.appendChild(el('div', { 'class': 'combo-empty', text: 'No colors or sizes yet — this product uses the single Stock number above.' }));
      setStockMode(false, 0); return;
    }
    var table = el('table', { 'class': 'combo-table' });
    table.appendChild(el('thead', {}, [el('tr', {}, ['Combination', 'SKU', 'Combination extra (' + (window.STORE_CURRENCY || '') + ')', 'Stock', 'On sale'].map(function (h) { return el('th', { text: h }); }))]));
    var tbody = el('tbody'); var n = 0;
    (cs.length ? cs : [null]).forEach(function (c) {
      (ss.length ? ss : [null]).forEach(function (s) {
        var k = key(c, s);
        var st = comboState[k] || (comboState[k] = { id: '', sku: '', delta: 0, stock: 0, active: 1 });
        var i = n++; count++;
        var pre = 'combos[' + i + ']';
        var label = [c && c.name, s && s.name].filter(Boolean).join(' / ');
        var tr = el('tr', { 'class': st.active ? '' : 'is-off' });
        var inp = function (field, type, attrs) {
          var a = { type: type, name: pre + '[' + field + ']', value: st[field] === null || st[field] === undefined ? '' : st[field] };
          Object.keys(attrs || {}).forEach(function (x) { a[x] = attrs[x]; });
          var input = el('input', a);
          input.addEventListener('input', function () { st[field] = input.value; if (field === 'stock') updateTotal(); });
          return input;
        };
        var active = el('input', { type: 'checkbox', name: pre + '[active]', value: '1' }); active.checked = !!Number(st.active);
        active.addEventListener('change', function () { st.active = active.checked ? 1 : 0; tr.classList.toggle('is-off', !active.checked); updateTotal(); });
        tr.appendChild(el('td', { 'class': 'combo-name' }, [
          document.createTextNode(label),
          el('input', { type: 'hidden', name: pre + '[color]', value: c ? c.name : '' }),
          el('input', { type: 'hidden', name: pre + '[size]', value: s ? s.name : '' }),
          el('input', { type: 'hidden', name: pre + '[id]', value: st.id || '' })
        ]));
        tr.appendChild(el('td', {}, [inp('sku', 'text', { maxlength: 60, placeholder: 'optional' })]));
        tr.appendChild(el('td', {}, [inp('delta', 'number', { step: '0.01' })]));
        tr.appendChild(el('td', {}, [inp('stock', 'number', { min: 0 })]));
        tr.appendChild(el('td', {}, [active]));
        tbody.appendChild(tr);
      });
    });
    table.appendChild(tbody); comboWrap.appendChild(table);
    var totalEl = el('div', { 'class': 'help', style: 'margin:10px 0 0;' });
    comboWrap.appendChild(totalEl);
    function updateTotal() {
      var t = 0;
      Object.keys(comboState).forEach(function (k) { /* only visible ones count */ });
      $$('tbody tr', table).forEach(function (tr) {
        var stock = parseInt(tr.querySelector('input[name$="[stock]"]').value, 10) || 0;
        if (tr.querySelector('input[type=checkbox]').checked) t += stock;
      });
      totalEl.textContent = count + ' combination' + (count === 1 ? '' : 's') + ' · ' + t + ' in stock in total';
      setStockMode(true, t);
    }
    updateTotal();
  }

  function setStockMode(managed, total) {
    if (!stockInput) return;
    stockInput.readOnly = managed;
    stockInput.style.background = managed ? '#f1f0ea' : '';
    if (managed) stockInput.value = total;
    if (stockHint) stockHint.textContent = managed ? 'Calculated from the combinations below.' : 'Units on hand. Tracked per combination once you add colors or sizes.';
  }

  // ---- load initial data
  var colorByName = {}, sizeByName = {};
  (init.colors || []).forEach(function (c) { colorByName[c.name.toLowerCase()] = addColor(c); });
  (init.sizes || []).forEach(function (s) { sizeByName[s.name.toLowerCase()] = addSize(s); });
  (init.combos || []).forEach(function (v) {
    var c = v.color ? colorByName[String(v.color).toLowerCase()] : null;
    var s = v.size ? sizeByName[String(v.size).toLowerCase()] : null;
    if ((v.color && !c) || (v.size && !s)) return;
    comboState[key(c, s)] = { id: v.id || '', sku: v.sku || '', delta: v.delta || 0, stock: v.stock || 0, active: v.active === 0 ? 0 : 1 };
  });
  refreshCombos();
})();

/* ===== Product form extras: bulk-discount rows + upload limit guard ===== */
(function () {
  var form = document.getElementById('productForm');
  if (!form) return;

  // Bulk discount levels
  var wrap = document.getElementById('qtyTiers'), tpl = document.getElementById('tierTpl'), add = document.getElementById('addTier');
  if (wrap && tpl && add) {
    add.addEventListener('click', function () { wrap.appendChild(tpl.content.cloneNode(true)); var i = wrap.querySelector('.tier-row:last-child .tier-qty'); if (i) i.focus(); });
    wrap.addEventListener('click', function (e) { var b = e.target.closest('[data-tier-rm]'); if (b) b.closest('.tier-row').remove(); });
  }

  // Warn before sending more files / bytes than the server accepts (it would silently drop the extras).
  var maxFiles = parseInt(form.getAttribute('data-max-files'), 10) || 0, maxBytes = parseInt(form.getAttribute('data-max-bytes'), 10) || 0;
  var perFile = 5 * 1024 * 1024;
  function tally() {
    var n = 0, bytes = 0, big = null;
    Array.prototype.forEach.call(form.querySelectorAll('input[type=file]'), function (inp) {
      Array.prototype.forEach.call(inp.files || [], function (f) { n++; bytes += f.size; if (f.size > perFile && !big) big = f.name; });
    });
    return { n: n, bytes: bytes, big: big };
  }
  form.addEventListener('submit', function (e) {
    var t = tally(), field = document.getElementById('filesExpected');
    if (field) field.value = String(t.n);
    var msg = '';
    if (t.big) msg = '"' + t.big + '" is larger than 5 MB. Please choose a smaller photo.';
    else if (maxFiles && t.n > maxFiles) msg = 'You chose ' + t.n + ' photos but the server accepts ' + maxFiles + ' per save. Save now with fewer photos, then add the rest.';
    else if (maxBytes && t.bytes > maxBytes * 0.95) msg = 'The photos add up to ' + Math.round(t.bytes / 1048576) + ' MB, more than the ' + Math.round(maxBytes / 1048576) + ' MB the server accepts per save. Add them in two saves.';
    if (msg) { e.preventDefault(); window.alert(msg); }
  }, true);
})();
