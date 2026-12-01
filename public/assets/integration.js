/* Intégration : paramètres d'un layer (renommer, couleurs), listes ordonnées des filtres et des tris
 * (glisser-déposer, ajout / retrait, recherche ; tri = champ puis ordre selon son type puis nom). Aucune donnée insérée en HTML brut. */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    // ------------------------------------------------------------ Paramètres d'un layer : mise en page (champs propres au type)
    // (fenêtre « Mise en page » : boutons radio data-layer-type ; résumé mis à jour : image, nom, description)
    var typeRadios = document.querySelectorAll('input[data-layer-type]');
    if (typeRadios.length) {
      var syncType = function () {
        var cur = document.querySelector('input[data-layer-type]:checked');
        if (!cur) { return; }
        document.querySelectorAll('[data-layer-only]').forEach(function (n) {
          var on = n.getAttribute('data-layer-only').split(' ').indexOf(cur.value) !== -1;
          n.hidden = !on;
          n.querySelectorAll('input[name=container]').forEach(function (i) { i.required = on; });
        });
        var pic = document.querySelector('[data-layer-type-pic]');
        if (pic) { pic.className = 'ly-pic ly-pic-' + cur.value; }
        var nm = document.querySelector('[data-layer-type-name]');
        if (nm) { nm.textContent = cur.getAttribute('data-name'); }
        var hp = document.querySelector('[data-layer-type-help]');
        if (hp) { hp.textContent = cur.getAttribute('data-help'); }
      };
      typeRadios.forEach(function (r) { r.addEventListener('change', syncType); });
      syncType();
    }

    // ------------------------------------------------------------ Largeur maximale : bornes selon l'unité (% ou pixels)
    var widthUnit = document.querySelector('[data-width-unit]');
    var widthInput = document.querySelector('[data-width-input]');
    if (widthUnit && widthInput) {
      widthUnit.addEventListener('change', function () {
        var px = widthUnit.value === 'px';
        widthInput.min = px ? '320' : '10';
        widthInput.max = px ? '3000' : '100';
        // valeur incohérente avec la nouvelle unité (ex. 900 en %) : effacée plutôt que mal interprétée
        var v = parseInt(widthInput.value, 10);
        if (v && (v < Number(widthInput.min) || v > Number(widthInput.max))) { widthInput.value = ''; }
        widthInput.focus();
      });
    }

    // ------------------------------------------------------------ Nombre de produits : aperçu de la grille (ordinateur / mobile)
    var products = document.querySelector('[data-products]');
    if (products) {
      var paint = function (dev) {
        var sel = products.querySelector('[data-cols="' + dev + '"]');
        var box = products.querySelector('[data-preview="' + dev + '"]');
        var cols = parseInt(sel.value, 10) || 4; // automatique : 4 sur l'aperçu
        box.textContent = '';
        box.style.gridTemplateColumns = 'repeat(' + cols + ', 1fr)';
        for (var i = 0; i < cols * 2; i++) { box.appendChild(document.createElement('i')); }
      };
      ['desktop', 'mobile'].forEach(function (dev) {
        products.querySelector('[data-cols="' + dev + '"]').addEventListener('change', function () { paint(dev); });
        paint(dev);
      });
    }

    // ------------------------------------------------------------ Favori « Tester DeepFind » (aperçu sur le vrai site)
    // Le favori enregistre le jeton d'aperçu dans la session de l'onglet du site, puis : widget déjà installé → la page
    // se recharge en aperçu ; sinon → le widget est ajouté à la page avec la clé et le jeton choisis.
    var test = document.querySelector('[data-test-bookmark]');
    if (test && test.querySelector('[data-test-link]')) {
      var link = test.querySelector('[data-test-link]');
      var layerSel = test.querySelector('[data-test-layer]');
      var keySel = test.querySelector('[data-test-key]');
      var build = function () {
        var q = JSON.stringify;
        var code = '(function(){var B=' + q(test.getAttribute('data-base')) + ',K=' + q(keySel.value) + ',T=' + q(layerSel.value)
          + ',L=' + q(test.getAttribute('data-lang')) + ',V=' + q(test.getAttribute('data-version')) + ';'
          + 'try{if(T){sessionStorage.setItem("df-preview",T)}else{sessionStorage.removeItem("df-preview")}}catch(e){}'
          + 'if(window.DeepFind){location.reload();return}'
          + 'var s=document.createElement("script");s.src=B+"/widget/deepfind.js?v="+V;s.setAttribute("data-key",K);s.setAttribute("data-lang",L);'
          + 'if(T){s.setAttribute("data-preview",T)}document.body.appendChild(s)})();';
        link.href = 'javascript:' + encodeURI(code);
        var opt = layerSel.options[layerSel.selectedIndex];
        link.title = 'Glissez ce bouton dans la barre de favoris (' + opt.textContent.trim() + ')';
      };
      layerSel.addEventListener('change', build);
      keySel.addEventListener('change', build);
      build();
      // un clic dans l'extranet ne ferait rien (sécurité de la page) : on rappelle qu'il faut glisser le bouton
      link.addEventListener('click', function (ev) {
        ev.preventDefault();
        window.DeepFindUI.alert('Glissez ce bouton dans la barre de favoris de Chrome (étape 2), puis cliquez sur le favori depuis une page du site.');
      });
      var copyBtn = test.querySelector('[data-test-copy]');
      copyBtn.addEventListener('click', function () {
        var done = function () { copyBtn.classList.add('is-copied'); setTimeout(function () { copyBtn.classList.remove('is-copied'); }, 1600); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(link.href).then(done, function () {}); }
      });
    }

    // ------------------------------------------------------------ Paramètres d'un layer : renommer, couleurs
    var nameInput = document.querySelector('[data-lp-name]');
    var renameBtn = document.querySelector('[data-lp-rename]');
    if (nameInput && renameBtn) {
      renameBtn.addEventListener('click', function () {
        nameInput.readOnly = false;
        nameInput.focus();
        nameInput.select();
      });
    }
    document.querySelectorAll('input[type=color][data-color-for]').forEach(function (picker) {
      var text = document.querySelector('input[name="' + picker.getAttribute('data-color-for') + '"]');
      if (!text) { return; }
      picker.addEventListener('input', function () { text.value = picker.value.toUpperCase(); });
      text.addEventListener('input', function () { if (/^#[0-9a-f]{6}$/i.test(text.value.trim())) { picker.value = text.value.trim().toLowerCase(); } });
    });

    // ------------------------------------------------------------ Éditeurs CSS / modèle : Ordinateur / Mobile, restaurer, copier
    document.querySelectorAll('[data-editor]').forEach(function (dlg) {
      var tabs = dlg.querySelectorAll('[data-editor-tab]');
      var areas = dlg.querySelectorAll('[data-editor-device]');
      var label = dlg.querySelector('[data-editor-device-label]');
      var current = function () { return dlg.querySelector('[data-editor-device]:not([hidden])'); };
      tabs.forEach(function (t) {
        t.addEventListener('click', function () {
          var dev = t.getAttribute('data-editor-tab');
          tabs.forEach(function (o) { var on = o === t; o.classList.toggle('is-on', on); o.setAttribute('aria-selected', String(on)); });
          areas.forEach(function (a) { a.hidden = a.getAttribute('data-editor-device') !== dev; });
          if (label) { label.textContent = t.textContent; }
          current().focus();
        });
      });
      var restore = dlg.querySelector('[data-editor-restore]');
      var def = dlg.querySelector('template[data-editor-default]');
      if (restore && def) {
        restore.addEventListener('click', function () {
          var area = current();
          if (area.value.trim() !== '' && !window.confirm('Remettre le modèle d\'origine dans cet onglet ? Vos modifications non enregistrées seront perdues.')) { return; }
          area.value = def.content.textContent; // modèle stocké comme texte (échappé côté serveur)
          area.focus();
        });
      }
      var copy = dlg.querySelector('[data-editor-copy]');
      if (copy) {
        copy.addEventListener('click', function () {
          var text = current().value;
          var done = function () { copy.classList.add('is-copied'); setTimeout(function () { copy.classList.remove('is-copied'); }, 1600); };
          if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, function () {}); }
          else { var a = current(); a.select(); try { if (document.execCommand('copy')) { done(); } } catch (e) { /* copie impossible */ } }
        });
      }
    });

    // ------------------------------------------------------------ Fenêtre « Ajouter un filtre » : nom et nombre de valeurs selon le champ
    var addForm = document.querySelector('[data-filter-add]');
    if (addForm && addForm.querySelector('[data-filter-code]')) { // pas de liste quand tout est déjà ajouté
      var code = addForm.querySelector('[data-filter-code]');
      var flabel = addForm.querySelector('[data-filter-label]');
      var limitRow = addForm.querySelector('[data-filter-limit-row]');
      var limitInput = addForm.querySelector('[data-filter-limit]');
      var appearanceHelp = addForm.querySelector('[data-filter-appearance]');
      var names = { terms: 'Liste de valeurs', range: 'Plage (min / max)', toggle: 'Case à cocher' };
      var lastAuto = '';
      code.addEventListener('change', function () {
        var o = code.options[code.selectedIndex];
        var ap = o.getAttribute('data-appearance');
        if (flabel.value === '' || flabel.value === lastAuto) { flabel.value = o.getAttribute('data-label'); lastAuto = flabel.value; }
        limitRow.hidden = ap !== 'terms';
        var openRow = addForm.querySelector('[data-filter-open-row]');
        if (openRow) { openRow.hidden = ap === 'toggle'; }
        limitInput.value = o.getAttribute('data-limit');
        var orderRow = addForm.querySelector('[data-filter-order-row]');
        if (orderRow) { orderRow.hidden = ap !== 'terms'; addForm.querySelector('[data-filter-order]').value = o.getAttribute('data-order') || 'count'; }
        appearanceHelp.textContent = 'Apparence : ' + (names[ap] || ap) + '.';
      });
    }

    // ------------------------------------------------------------ Listes ordonnées (filtres, tris)
    document.querySelectorAll('[data-order-form]').forEach(function (form) {
      var kind = form.getAttribute('data-order-form');
      var list = form.querySelector('[data-order-list]');
      var dragged = null;

      function rows() { return Array.prototype.slice.call(list.querySelectorAll('[data-row]')); }
      function bindRow(tr) {
        tr.addEventListener('dragstart', function (ev) {
          // pas de glisser depuis un champ de saisie (sélection de texte)
          if (ev.target.closest && ev.target.closest('input, select, button')) { ev.preventDefault(); return; }
          dragged = tr;
          tr.classList.add('ly-dragging');
          ev.dataTransfer.effectAllowed = 'move';
          try { ev.dataTransfer.setData('text/plain', ''); } catch (e) { /* Firefox exige une donnée */ }
        });
        tr.addEventListener('dragend', function () { tr.classList.remove('ly-dragging'); dragged = null; });
        tr.addEventListener('dragover', function (ev) {
          if (!dragged || dragged === tr) { return; }
          ev.preventDefault();
          var r = tr.getBoundingClientRect();
          list.insertBefore(dragged, ev.clientY > r.top + r.height / 2 ? tr.nextSibling : tr);
        });
        var rm = tr.querySelector('[data-remove]');
        if (rm) {
          rm.addEventListener('click', function () {
            // Filtres : retrait enregistré tout de suite (après confirmation) ; tris : retiré de la liste, à enregistrer
            if (!rm.hasAttribute('data-remove-save')) { tr.remove(); syncMissing(); return; }
            window.DeepFindUI.confirm(rm.getAttribute('data-remove-confirm'), { ok: 'Retirer', danger: true }).then(function (yes) {
              if (!yes) { return; }
              tr.remove();
              form.querySelector('input[name=removed]').value = '1';
              if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
            });
          });
        }
        // Tri : champ → ordres possibles selon son type (texte, nombre, date) → nom affiché par défaut
        var field = tr.querySelector('select[data-f="field"]');
        var dir = tr.querySelector('select[data-f="dir"]');
        var label = tr.querySelector('input[data-f="label"]');
        if (field && dir && meta) {
          var placeholder = function () {
            var fd = meta.fields[field.value];
            var dd = fd && meta.dirs[fd[1]] && meta.dirs[fd[1]][dir.value];
            label.placeholder = fd && dd ? fd[0] + ' ' + dd[1] : 'Saisir le nom d\'affichage';
          };
          field.addEventListener('change', function () {
            var fd = meta.fields[field.value];
            var keep = dir.value;
            dir.textContent = '';
            var ph = document.createElement('option');
            ph.value = ''; ph.disabled = true; ph.textContent = 'Sélectionner l\'ordre';
            dir.appendChild(ph);
            Object.keys(fd ? meta.dirs[fd[1]] : {}).forEach(function (d) {
              var o = document.createElement('option');
              o.value = d; o.textContent = meta.dirs[fd[1]][d][0];
              dir.appendChild(o);
            });
            dir.disabled = !fd;
            dir.value = keep && dir.querySelector('option[value="' + keep + '"]') ? keep : '';
            if (!dir.value) { ph.selected = true; }
            placeholder();
            if (!dir.disabled && !dir.value) { dir.focus(); }
          });
          dir.addEventListener('change', placeholder);
          label.addEventListener('input', syncMissing);
        }
      }
      var metaAttr = form.getAttribute('data-sort-meta');
      var meta = metaAttr ? JSON.parse(metaAttr) : null;
      var missing = form.querySelector('[data-missing-label]');
      function syncMissing() {
        if (missing) { missing.hidden = !rows().some(function (tr) { var l = tr.querySelector('input[data-f="label"]'); return l && l.value.trim() === ''; }); }
      }
      rows().forEach(bindRow);
      syncMissing();

      var add = form.querySelector('[data-add-row]');
      var tpl = form.querySelector('template[data-row-template]');
      if (add && tpl) {
        add.addEventListener('click', function () {
          var tr = tpl.content.firstElementChild.cloneNode(true);
          list.appendChild(tr);
          bindRow(tr);
          syncMissing();
          tr.querySelector('select, input').focus();
        });
      }

      form.addEventListener('submit', function () {
        var payload;
        if (kind === 'filters') {
          payload = rows().map(function (tr) {
            var limit = tr.querySelector('[data-f="limit"]');
            var open = tr.querySelector('[data-f="open"]');
            var order = tr.querySelector('[data-f="order"]');
            var hidden = tr.querySelector('[data-f="hidden"]');
            return { code: tr.getAttribute('data-code'), label: tr.querySelector('[data-f="label"]').value, visible: tr.querySelector('[data-f="visible"]').checked,
              limit: limit ? parseInt(limit.value, 10) || 0 : 0, open: open ? open.checked : true, order: order ? order.value : '', hidden: hidden ? hidden.value : '' };
          });
        } else {
          payload = {
            relevance: form.querySelector('[data-relevance]').value,
            items: rows().map(function (tr) {
              return { field: tr.querySelector('[data-f="field"]').value, dir: tr.querySelector('[data-f="dir"]').value, label: tr.querySelector('[data-f="label"]').value };
            })
          };
        }
        form.querySelector('input[name=payload]').value = JSON.stringify(payload);
      });
    });
  });
})();

// Valeurs masquées d'un filtre : tags dans le tableau, fenêtre « + » pour en ajouter (virgule ou Entrée) et voir en direct
// les valeurs du filtre concernées. Même règle que le serveur : majuscules et accents ignorés, « * » = n'importe quel texte.
(function () {
  'use strict';
  var dlg = document.querySelector('[data-hv-dialog]');
  if (!dlg) { return; }
  var url = dlg.getAttribute('data-values-url');
  var box = dlg.querySelector('[data-hv-tags]');
  var input = dlg.querySelector('[data-hv-input]');
  var search = dlg.querySelector('[data-hv-search]');
  var list = dlg.querySelector('[data-hv-values]');
  var stateEl = dlg.querySelector('[data-hv-state]');
  var countEl = dlg.querySelector('[data-hv-count]');
  var sub = dlg.querySelector('[data-hv-sub]');
  var cache = {};
  var tags = [];
  var values = null;
  var truncated = false;
  var current = null;

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
  function fold(s) { return String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim(); }
  function esc(s) { return s.replace(/[.+?^${}()|[\]\\]/g, '\\$&'); }
  function matcher(p) {
    p = fold(p);
    if (p === '' || p.replace(/\*/g, '') === '') { return function () { return false; }; }
    if (p.indexOf('*') < 0) { return function (v) { return v === p; }; }
    var re = new RegExp('^' + p.split('*').map(esc).join('.*') + '$');
    return function (v) { return re.test(v); };
  }
  function parse(str) {
    var out = [];
    String(str || '').split(/[,;\n]/).forEach(function (part) {
      var t = part.replace(/\s+/g, ' ').trim();
      if (t && !out.some(function (x) { return fold(x) === fold(t); })) { out.push(t); }
    });
    return out;
  }
  // index du premier tag qui masque la valeur, -1 sinon
  function hiddenBy(value) {
    var v = fold(value);
    for (var i = 0; i < tags.length; i++) { if (matcher(tags[i])(v)) { return i; } }
    return -1;
  }
  function matches(tag) {
    if (!values) { return null; }
    var m = matcher(tag);
    return values.filter(function (x) { return m(fold(x.value)); });
  }

  function chip(text, onRemove, cls) {
    var c = el('span', 'chip' + (cls ? ' ' + cls : ''), text);
    if (onRemove) {
      var x = el('button', 'chip-x', '✕');
      x.type = 'button';
      x.title = 'Retirer';
      x.setAttribute('aria-label', 'Retirer ' + text);
      x.addEventListener('click', function (ev) { ev.stopPropagation(); onRemove(); });
      c.appendChild(x);
    }
    return c;
  }

  // ---- Ligne du tableau
  function renderRow(cell) {
    var hidden = cell.querySelector('[data-f="hidden"]');
    var holder = cell.querySelector('[data-hv-chips]');
    var t = parse(hidden.value);
    holder.textContent = '';
    t.slice(0, 3).forEach(function (v, i) {
      holder.appendChild(chip(v, function () {
        t.splice(i, 1);
        hidden.value = t.join(', ');
        renderRow(cell);
        submit(cell); // retrait enregistré tout de suite
      }));
    });
    if (t.length > 3) {
      var more = el('button', 'chip chip-more', '+' + (t.length - 3));
      more.type = 'button';
      more.title = 'Voir toutes les valeurs masquées';
      more.addEventListener('click', function () { open(cell); });
      holder.appendChild(more);
    }
  }
  function submit(cell) {
    var form = cell.closest('form');
    if (!form) { return; }
    if (typeof form.requestSubmit === 'function') { form.requestSubmit(); } else { form.submit(); }
  }

  // ---- Fenêtre
  function renderTags() {
    box.querySelectorAll('.chip').forEach(function (c) { c.remove(); });
    tags.forEach(function (t, i) {
      var m = matches(t);
      var label = m === null ? t : t + ' · ' + m.length;
      var c = chip(label, function () { tags.splice(i, 1); refresh(); input.focus(); }, m !== null && m.length === 0 ? 'chip-none' : '');
      c.title = m === null ? '' : (m.length === 0 ? 'Aucune valeur actuelle du filtre ne correspond (elle sera masquée si elle apparaît)'
        : m.length + ' valeur(s) masquée(s) : ' + m.slice(0, 8).map(function (x) { return x.value; }).join(', ') + (m.length > 8 ? '…' : ''));
      box.insertBefore(c, input);
    });
    input.placeholder = tags.length ? 'Ajouter…' : 'ex. Destockage, *soldes*';
  }
  function renderValues() {
    list.textContent = '';
    if (!values) { return; }
    var q = fold(search.value);
    var hiddenCount = 0;
    values.forEach(function (x) { if (hiddenBy(x.value) >= 0) { hiddenCount++; } });
    countEl.textContent = values.length ? '(' + hiddenCount + ' masquée(s) sur ' + values.length + (truncated ? '+' : '') + ')' : '';
    var shown = values.filter(function (x) { return !q || fold(x.value).indexOf(q) >= 0; });
    // les valeurs masquées d'abord : c'est le résultat des règles saisies
    shown.sort(function (a, b) { return (hiddenBy(b.value) >= 0) - (hiddenBy(a.value) >= 0); });
    shown.slice(0, 200).forEach(function (x) {
      var by = hiddenBy(x.value);
      var li = el('li', by >= 0 ? 'is-hidden' : '');
      var b = el('button', 'hv-value');
      b.type = 'button';
      b.appendChild(el('span', 'hv-name', x.value));
      b.appendChild(el('span', 'hv-n', x.count + ' produit' + (x.count > 1 ? 's' : '')));
      var exact = by >= 0 && fold(tags[by]) === fold(x.value);
      b.appendChild(el('span', 'hv-tag', by < 0 ? 'Masquer' : (exact ? 'masquée · cliquer pour ré-afficher' : 'masquée par « ' + tags[by] + ' »')));
      b.title = by < 0 ? 'Masquer « ' + x.value + ' »' : (exact ? 'Ré-afficher « ' + x.value + ' »' : 'Masquée par « ' + tags[by] + ' » : retirez ce tag pour la ré-afficher');
      b.addEventListener('click', function () {
        if (by >= 0) {
          // un clic sur une valeur masquée par son nom exact la ré-affiche
          if (exact) { tags.splice(by, 1); refresh(); }
          return;
        }
        tags.push(x.value);
        refresh();
      });
      li.appendChild(b);
      list.appendChild(li);
    });
    stateEl.hidden = shown.length > 0;
    stateEl.textContent = values.length === 0 ? 'Aucune valeur disponible pour l\'aperçu (catalogue pas encore importé ?). Vous pouvez quand même saisir des valeurs.'
      : 'Aucune valeur ne correspond à cette recherche.';
  }
  function refresh() { renderTags(); renderValues(); }
  function addFrom(text) {
    parse(text).forEach(function (t) { if (!tags.some(function (x) { return fold(x) === fold(t); })) { tags.push(t); } });
    input.value = '';
    refresh();
  }

  function open(cell) {
    current = cell;
    var code = cell.closest('[data-code]').getAttribute('data-code');
    tags = parse(cell.querySelector('[data-f="hidden"]').value);
    sub.textContent = 'Filtre « ' + cell.getAttribute('data-label') + ' »';
    search.value = '';
    input.value = '';
    values = cache[code] ? cache[code].values : null;
    truncated = cache[code] ? cache[code].truncated : false;
    stateEl.hidden = false;
    stateEl.textContent = 'Chargement des valeurs…';
    refresh();
    if (!cache[code]) {
      fetch(url + '?code=' + encodeURIComponent(code), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : { values: [] }; })
        .catch(function () { return { values: [] }; })
        .then(function (d) {
          cache[code] = { values: d.values || [], truncated: !!d.truncated };
          if (current === cell) { values = cache[code].values; truncated = cache[code].truncated; refresh(); }
        });
    }
    if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
    input.focus();
  }

  input.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' || ev.key === ',') { ev.preventDefault(); addFrom(input.value); }
    if (ev.key === 'Backspace' && input.value === '' && tags.length) { tags.pop(); refresh(); }
  });
  input.addEventListener('paste', function () { setTimeout(function () { if (input.value.indexOf(',') >= 0) { addFrom(input.value); } }, 0); });
  box.addEventListener('click', function (ev) { if (ev.target === box) { input.focus(); } });
  search.addEventListener('input', renderValues);
  search.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); } });
  dlg.querySelector('[data-hv-save]').addEventListener('click', function () {
    if (!current) { return; }
    if (input.value.trim()) { addFrom(input.value); }
    current.querySelector('[data-f="hidden"]').value = tags.join(', ');
    renderRow(current);
    dlg.close();
    submit(current);
  });

  document.querySelectorAll('[data-hv]').forEach(function (cell) {
    renderRow(cell);
    cell.querySelector('[data-hv-open]').addEventListener('click', function () { open(cell); });
  });
})();
