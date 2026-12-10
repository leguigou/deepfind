/* Extranet DeepFind : thème clair/sombre, menu repliable, confirmations. */
(function () {
  'use strict';
  var root = document.documentElement;
  function read(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function write(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* stockage indisponible */ } }

  // Appliqué avant l'affichage pour éviter un flash de thème.
  var theme = read('df-theme');
  if (theme !== 'light' && theme !== 'dark') {
    theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
  }
  root.setAttribute('data-theme', theme);
  if (read('df-menu') === 'collapsed') { root.classList.add('menu-collapsed'); }

  /*
   * Fenêtres de confirmation et d'information aux couleurs de l'extranet (remplacent confirm() / alert() du navigateur).
   * DeepFindUI.confirm(message, {ok, danger}) et DeepFindUI.alert(message) renvoient une promesse.
   */
  function uiDialog(message, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var dlg = document.createElement('dialog');
      dlg.className = 'modal modal-confirm';
      dlg.setAttribute('aria-labelledby', 'df-ui-title');
      var head = document.createElement('div');
      head.className = 'modal-head';
      var h = document.createElement('h2');
      h.id = 'df-ui-title';
      h.textContent = opts.title || (opts.alert ? 'Information' : 'Confirmation');
      head.appendChild(h);
      var body = document.createElement('div');
      body.className = 'modal-body';
      var p = document.createElement('p');
      p.textContent = message;
      body.appendChild(p);
      var foot = document.createElement('div');
      foot.className = 'modal-foot';
      var cancel = null;
      if (!opts.alert) {
        cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-light';
        cancel.textContent = 'Annuler';
        cancel.addEventListener('click', function () { dlg.close('cancel'); });
        foot.appendChild(cancel);
      }
      var ok = document.createElement('button');
      ok.type = 'button';
      ok.className = 'btn' + (opts.danger ? ' btn-danger-solid' : '');
      ok.setAttribute('data-ok', '');
      ok.textContent = opts.ok || 'OK';
      ok.addEventListener('click', function () { dlg.close('ok'); });
      foot.appendChild(ok);
      dlg.appendChild(head);
      dlg.appendChild(body);
      dlg.appendChild(foot);
      // Clic hors du cadre = annuler ; Échap = annuler (comportement natif de <dialog>)
      dlg.addEventListener('click', function (ev) { if (ev.target === dlg) { dlg.close('cancel'); } });
      dlg.addEventListener('close', function () {
        resolve(dlg.returnValue === 'ok' || (opts.alert && true));
        dlg.remove();
      });
      document.body.appendChild(dlg);
      dlg.showModal();
      (opts.danger && cancel ? cancel : ok).focus();
    });
  }
  window.DeepFindUI = {
    confirm: function (message, opts) { return uiDialog(message, opts); },
    alert: function (message, opts) { return uiDialog(message, Object.assign({ alert: true }, opts || {})); }
  };

  document.addEventListener('DOMContentLoaded', function () {
    // Listes classées par rang (Pertinence › importance des champs) : glisser-déposer des lignes, rangs renumérotés ;
    // un rang saisi à la main replace aussi la ligne
    document.querySelectorAll('[data-rank-list]').forEach(function (list) {
      var dragged = null;
      var rows = function () { return Array.prototype.slice.call(list.querySelectorAll('[data-rank-row]')); };
      var renumber = function () { rows().forEach(function (tr, i) { var n = tr.querySelector('input.rank'); if (n) { n.value = i + 1; } }); };
      rows().forEach(function (tr) {
        tr.addEventListener('dragstart', function (ev) {
          if (ev.target.closest && ev.target.closest('input, select, button, label')) { ev.preventDefault(); return; }
          dragged = tr;
          tr.classList.add('ly-dragging');
          ev.dataTransfer.effectAllowed = 'move';
          try { ev.dataTransfer.setData('text/plain', ''); } catch (e) { /* Firefox exige une donnée */ }
        });
        tr.addEventListener('dragend', function () { tr.classList.remove('ly-dragging'); dragged = null; renumber(); });
        tr.addEventListener('dragover', function (ev) {
          if (!dragged || dragged === tr) { return; }
          ev.preventDefault();
          var r = tr.getBoundingClientRect();
          list.insertBefore(dragged, ev.clientY > r.top + r.height / 2 ? tr.nextSibling : tr);
        });
        var n = tr.querySelector('input.rank');
        if (n) {
          n.addEventListener('change', function () {
            var all = rows();
            var to = Math.max(1, Math.min(all.length, parseInt(n.value, 10) || 1)) - 1;
            all.splice(all.indexOf(tr), 1);
            list.insertBefore(tr, all[to] || null);
            renumber();
          });
        }
      });
    });

    // Menus « ⋮ » (details.kebab) : un seul ouvert ; pendant l'ouverture, la liste est placée dans <body> (position fixe, sous le bouton,
    // ou au-dessus en bas d'écran) pour ne pas être coupée par un tableau qui défile ni décalée par un effet de flou ; fermeture par clic ailleurs ou Échap
    var kebabs = document.querySelectorAll('details.kebab');
    var placeKebab = function (d) {
      var menu = d.__kbMenu;
      var r = d.querySelector('summary').getBoundingClientRect();
      menu.style.left = Math.max(8, Math.min(r.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8)) + 'px';
      var below = r.bottom + 6;
      menu.style.top = (below + menu.offsetHeight > window.innerHeight - 8 ? Math.max(8, r.top - menu.offsetHeight - 6) : below) + 'px';
    };
    var closeKebab = function (d) { if (d.open) { d.open = false; } };
    kebabs.forEach(function (d) {
      d.__kbMenu = d.querySelector('.kb-menu');
      d.addEventListener('toggle', function () {
        var menu = d.__kbMenu;
        if (!d.open) {
          if (menu.parentNode !== d) { menu.classList.remove('kb-floating'); d.appendChild(menu); }
          return;
        }
        kebabs.forEach(function (o) { if (o !== d) { closeKebab(o); } });
        menu.classList.add('kb-floating');
        document.body.appendChild(menu);
        placeKebab(d);
        var first = menu.querySelector('input, .kb-item');
        if (first) { first.focus({ preventScroll: true }); }
      });
    });
    if (kebabs.length) {
      document.addEventListener('click', function (ev) {
        kebabs.forEach(function (d) { if (d.open && !d.contains(ev.target) && !d.__kbMenu.contains(ev.target)) { closeKebab(d); } });
      });
      document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') { return; }
        kebabs.forEach(function (d) { if (d.open) { closeKebab(d); d.querySelector('summary').focus(); } });
      });
      var closeAll = function () { kebabs.forEach(closeKebab); };
      window.addEventListener('resize', closeAll);
      document.querySelectorAll('.table-wrap, .table-scroll').forEach(function (w) { w.addEventListener('scroll', closeAll, { passive: true }); });
      window.addEventListener('scroll', function () { kebabs.forEach(function (d) { if (d.open) { placeKebab(d); } }); }, { passive: true });
    }

    // Liens longs à charger (ex. « Retélécharger le flux ») : texte d'attente pendant le chargement de la page suivante
    document.querySelectorAll('a[data-loading-text]').forEach(function (l) {
      l.addEventListener('click', function () { l.textContent = l.getAttribute('data-loading-text'); l.setAttribute('aria-busy', 'true'); l.classList.add('is-loading'); });
    });
    function label() {
      document.querySelectorAll('[data-theme-label]').forEach(function (el) {
        el.textContent = root.getAttribute('data-theme') === 'light' ? 'clair' : 'sombre';
      });
    }
    label();
    document.querySelectorAll('[data-toggle-theme]').forEach(function (b) {
      b.addEventListener('click', function () {
        var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        root.setAttribute('data-theme', next);
        write('df-theme', next);
        label();
      });
    });
    var navigation = document.querySelector('[data-nav-groups]');
    if (navigation) {
      var groups = Array.from(navigation.querySelectorAll('[data-nav-group]'));
      var activeGroup = navigation.querySelector('.contains-active');
      var lastGroup = read('df-nav-group');
      var currentGroup = activeGroup || groups.find(function (group) { return group.dataset.navGroup === lastGroup; });
      if (currentGroup) {
        groups.forEach(function (group) { group.open = group === currentGroup; });
      }
      if (activeGroup) { write('df-nav-group', activeGroup.dataset.navGroup); }
      groups.forEach(function (group) {
        group.querySelector('summary').addEventListener('click', function () {
          if (!group.open) { write('df-nav-group', group.dataset.navGroup); }
        });
      });
    }
    document.querySelectorAll('[data-toggle-menu]').forEach(function (b) {
      b.addEventListener('click', function () {
        var collapsed = root.classList.toggle('menu-collapsed');
        write('df-menu', collapsed ? 'collapsed' : 'open');
      });
    });
    // data-confirm : demande de confirmation avant l'envoi (le bouton cliqué donne son libellé au bouton de validation)
    document.addEventListener('submit', function (ev) {
      var form = ev.target;
      if (form.__dfConfirmed) { form.__dfConfirmed = false; return; }
      var btn = ev.submitter;
      var msg = (btn && btn.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
      if (!msg) { return; }
      ev.preventDefault();
      ev.stopImmediatePropagation();
      var label = btn ? btn.textContent.replace(/\s+/g, ' ').trim() : '';
      var danger = !!(btn && /btn-danger/.test(btn.className)) || /supprim|désactiv|vider|purge|restaur|écras|bloqu/i.test(label + ' ' + msg);
      window.DeepFindUI.confirm(msg, { ok: label && label.length <= 30 ? label : 'Confirmer', danger: danger }).then(function (yes) {
        if (!yes) { return; }
        form.__dfConfirmed = true;
        if (form.requestSubmit) { form.requestSubmit(btn && btn.form === form ? btn : undefined); } else { form.submit(); }
      });
    }, true);
    // data-confirm-change : interrupteur qui demande confirmation, puis envoie son formulaire (sinon revient à l'état initial)
    document.querySelectorAll('input[data-confirm-change]').forEach(function (cb) {
      cb.addEventListener('change', function () {
        var turnedOn = cb.checked;
        window.DeepFindUI.confirm(cb.getAttribute('data-confirm-change'), { ok: cb.getAttribute('data-confirm-ok') || 'Confirmer', danger: !turnedOn }).then(function (yes) {
          if (yes) { cb.form.submit(); } else { cb.checked = !turnedOn; }
        });
      });
    });
    // Clés : afficher / masquer la clé publique (data-key-reveal) et la copier (data-key-copy)
    document.querySelectorAll('[data-key-reveal]').forEach(function (b) {
      b.addEventListener('click', function () {
        var box = b.parentNode.querySelector('[data-key-full]');
        var shown = b.getAttribute('aria-pressed') !== 'true';
        box.querySelector('code').textContent = box.getAttribute(shown ? 'data-key-full' : 'data-key-masked');
        b.setAttribute('aria-pressed', String(shown));
        b.title = shown ? 'Masquer la clé' : 'Afficher la clé';
      });
    });
    document.querySelectorAll('[data-key-copy]').forEach(function (b) {
      b.addEventListener('click', function () {
        var key = b.parentNode.querySelector('[data-key-full]').getAttribute('data-key-full');
        var done = function () {
          b.classList.add('is-copied');
          b.title = 'Clé copiée';
          setTimeout(function () { b.classList.remove('is-copied'); b.title = 'Copier la clé'; }, 1600);
        };
        var fallback = function () {
          var ta = document.createElement('textarea');
          ta.value = key; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
          document.body.appendChild(ta); ta.select();
          try { if (document.execCommand('copy')) { done(); } } catch (e) { /* copie impossible */ }
          ta.remove();
        };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(key).then(done, fallback); } else { fallback(); }
      });
    });
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () { el.form.submit(); });
    });
    // Suivi des imports en cours (interrogation toutes les 2 s, arrêt quand tout est terminé)
    var progEls = document.querySelectorAll('[data-run-progress]');
    if (progEls.length && window.fetch) {
      var base = (document.querySelector('link[href*="/assets/admin.css"]') || {}).href || '';
      var statusUrl = base.replace(/\/assets\/admin\.css.*$/, '/admin/imports/status');
      var ids = Array.prototype.map.call(progEls, function (n) { return n.getAttribute('data-run-progress'); });
      var timer = setInterval(poll, 2000);
      poll();
      function poll() {
        fetch(statusUrl + '?ids=' + ids.join(','), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (data) {
            if (!data) { return; }
            var stillActive = false;
            data.runs.forEach(function (run) {
              document.querySelectorAll('[data-run-progress="' + run.id + '"]').forEach(function (box) {
                var bar = box.querySelector('.prog-bar span');
                if (bar) { bar.style.width = run.percent + '%'; }
                ['percent', 'label', 'detail', 'elapsed', 'eta'].forEach(function (f) {
                  var el = box.querySelector('[data-f="' + f + '"]');
                  if (el && run[f] !== null && run[f] !== undefined) { el.textContent = run[f]; }
                });
                var w = box.querySelector('[data-f-wrap="eta"]');
                if (w) { w.hidden = !run.eta; }
                var steps = box.querySelectorAll('[data-step]');
                var idx = -1;
                steps.forEach(function (st, i) { if (st.getAttribute('data-step') === run.phase) { idx = i; } });
                steps.forEach(function (st, i) {
                  st.className = run.status === 'success' || (idx >= 0 && i < idx) ? 'done' : (i === idx && run.active ? 'on' : '');
                });
              });
              if (run.active) { stillActive = true; }
            });
            if (!stillActive) {
              clearInterval(timer);
              setTimeout(function () { window.location.reload(); }, 800);
            }
          })
          .catch(function () { /* nouvel essai au prochain tour */ });
      }
    }

    // Menu ⋯ des lignes de liste (details.row-menu) : un seul ouvert, liste placée sous le bouton (hors du tableau qui défile),
    // fermé par un clic ailleurs, Échap ou le choix d'une action
    var menus = document.querySelectorAll('details.row-menu');
    function closeMenus(except) { menus.forEach(function (d) { if (d !== except && d.open) { d.open = false; } }); }
    function placeMenu(d) {
      var list = d.rmList;
      var r = d.querySelector('summary').getBoundingClientRect();
      var w = list.offsetWidth, h = list.offsetHeight;
      list.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
      list.style.top = (r.bottom + 4 + h > window.innerHeight - 8 ? Math.max(8, r.top - 4 - h) : r.bottom + 4) + 'px';
    }
    menus.forEach(function (d) {
      // la liste est rattachée à la page pendant l'ouverture : ni coupée par le tableau qui défile, ni décalée par ses effets visuels
      d.rmList = d.querySelector('.row-menu-list');
      d.addEventListener('toggle', function () {
        if (!d.open) { d.appendChild(d.rmList); return; }
        closeMenus(d);
        document.body.appendChild(d.rmList);
        placeMenu(d);
        var first = d.rmList.querySelector('a, button:not([disabled])');
        if (first) { first.focus(); }
      });
      d.rmList.querySelectorAll('[data-dialog-open]').forEach(function (b) { b.addEventListener('click', function () { d.open = false; }); });
      d.rmList.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { d.open = false; d.querySelector('summary').focus(); } });
    });
    if (menus.length) {
      document.addEventListener('click', function (ev) { if (!ev.target.closest('details.row-menu, .row-menu-list')) { closeMenus(null); } });
      document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') { return; }
        var open = document.querySelector('details.row-menu[open]');
        if (open) { open.open = false; open.querySelector('summary').focus(); }
      });
      // défilement ou redimensionnement : le menu ouvert suit son bouton
      var follow = function () { var open = document.querySelector('details.row-menu[open]'); if (open) { placeMenu(open); } };
      window.addEventListener('scroll', follow, true);
      window.addEventListener('resize', follow);
    }

    // Fenêtres modales (<dialog>) : ouverture par data-dialog-open="id", fermeture par bouton, Échap ou clic hors du cadre
    document.querySelectorAll('[data-dialog-open]').forEach(function (b) {
      b.addEventListener('click', function () {
        var dlg = document.getElementById(b.getAttribute('data-dialog-open'));
        if (!dlg) { return; }
        // pré-remplissage : data-fill-<nom>="valeur" → champ name="<nom>" de la fenêtre (fenêtre « Modifier »)
        Array.prototype.forEach.call(b.attributes, function (a) {
          if (a.name.indexOf('data-fill-') !== 0) { return; }
          var f = dlg.querySelector('[name="' + a.name.slice(10) + '"]') || dlg.querySelector('[data-fill-as="' + a.name.slice(10) + '"]');
          if (f && f.type === 'radio') {
            // groupe de boutons radio : coche celui dont la valeur correspond
            dlg.querySelectorAll('[name="' + f.name + '"]').forEach(function (r) { r.checked = r.value === a.value; });
          } else if (f && f.type === 'checkbox') { f.checked = a.value === '1'; } else if (f) { f.value = a.value; }
        });
        // titre de la fenêtre selon le bouton (ex. « Nouvel emplacement » / « Modifier l'emplacement »)
        var head = b.getAttribute('data-dialog-heading'), h2 = dlg.querySelector('.modal-title h2');
        if (head && h2) { h2.textContent = head; }
        if (typeof dlg.showModal === 'function') { dlg.showModal(); }
        var first = dlg.querySelector('.modal-body input:not([type=hidden]):not([role=switch]):not([type=radio]), .modal-body select');
        if (first && b.hasAttribute('data-fill-id')) { first.focus(); }
      });
    });
    document.querySelectorAll('dialog.modal').forEach(function (dlg) {
      dlg.addEventListener('click', function (ev) {
        if (ev.target === dlg || ev.target.closest('[data-dialog-close]')) { dlg.close(); }
      });
    });

    // Recherche dans un tableau : data-table-search="id du tableau" filtre les lignes [data-search]
    // (sans tenir compte des majuscules ni des accents : « plongee » trouve « Plongée »)
    function fold(s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
    document.querySelectorAll('[data-table-search]').forEach(function (input) {
      var table = document.getElementById(input.getAttribute('data-table-search'));
      if (!table) { return; }
      var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr[data-search]'));
      var keys = rows.map(function (r) { return fold(r.getAttribute('data-search')); });
      var empty = table.querySelector('[data-table-search-empty]');
      var count = input.parentNode.querySelector('[data-table-search-count]');
      function apply() {
        var words = fold(input.value).trim().split(/\s+/).filter(Boolean);
        var n = 0;
        rows.forEach(function (r, i) {
          var ok = words.every(function (w) { return keys[i].indexOf(w) !== -1; });
          r.hidden = !ok;
          if (ok) { n++; }
        });
        if (empty) { empty.hidden = n > 0; }
        var label = ' ' + ((count && count.getAttribute('data-label')) || 'ligne(s)');
        if (count) { count.textContent = (words.length ? n + ' / ' : '') + rows.length + label; }
      }
      input.addEventListener('input', apply);
      input.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && input.value) { ev.preventDefault(); input.value = ''; apply(); } });
      if (input.value) { apply(); }
    });

    // Champs d'envoi de fichier (file_field) : glisser-déposer, nom et taille du fichier, retrait
    function fmtSize(b) { return b < 1024 ? b + ' o' : b < 1048576 ? Math.round(b / 1024) + ' Ko' : (b / 1048576).toFixed(1).replace('.', ',') + ' Mo'; }
    document.querySelectorAll('[data-file-drop]').forEach(function (box) {
      var input = box.querySelector('input[type=file]');
      var zone = box.querySelector('[data-file-zone]');
      var chosen = box.querySelector('[data-file-chosen]');
      var err = box.querySelector('[data-file-error]');
      var accept = (input.getAttribute('accept') || '').split(',').map(function (a) { return a.trim().toLowerCase(); }).filter(Boolean);
      function okType(file) {
        if (!accept.length) { return true; }
        var name = file.name.toLowerCase();
        return accept.some(function (a) { return a.charAt(0) === '.' ? name.slice(-a.length) === a : (a.slice(-2) === '/*' ? file.type.indexOf(a.slice(0, -1)) === 0 : file.type === a); });
      }
      function show() {
        var file = input.files && input.files[0];
        err.hidden = true;
        zone.hidden = !!file;
        chosen.hidden = !file;
        if (file) {
          chosen.querySelector('[data-file-name]').textContent = file.name;
          chosen.querySelector('[data-file-size]').textContent = fmtSize(file.size);
        }
      }
      input.addEventListener('change', show);
      box.querySelector('[data-file-clear]').addEventListener('click', function () { input.value = ''; show(); zone.focus(); });
      ['dragenter', 'dragover'].forEach(function (t) { box.addEventListener(t, function (ev) { ev.preventDefault(); box.classList.add('is-over'); }); });
      ['dragleave', 'drop'].forEach(function (t) { box.addEventListener(t, function (ev) { ev.preventDefault(); if (t === 'drop' || !box.contains(ev.relatedTarget)) { box.classList.remove('is-over'); } }); });
      box.addEventListener('drop', function (ev) {
        var file = ev.dataTransfer && ev.dataTransfer.files[0];
        if (!file) { return; }
        if (!okType(file)) { err.textContent = 'Format non accepté : ' + file.name; err.hidden = false; return; }
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        show();
      });
      // la zone est un <label> : Entrée / Espace l'ouvrent aussi au clavier
      zone.tabIndex = 0;
      zone.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); input.click(); } });
    });

    document.querySelectorAll('[data-dim-row] input').forEach(function (cb) {
      cb.addEventListener('change', function () { var tr = cb.closest('tr'); if (tr) { tr.classList.toggle('dim', !cb.checked); } });
    });

    // Planification : un choix prédéfini remplit l'expression cron
    document.querySelectorAll('select[data-cron-preset]').forEach(function (sel) {
      var input = document.getElementById(sel.getAttribute('data-cron-preset'));
      sel.addEventListener('change', function () {
        if (sel.value !== '__custom') { input.value = sel.value; } else { input.focus(); }
      });
      input.addEventListener('input', function () {
        var match = Array.prototype.some.call(sel.options, function (o) { return o.value === input.value.trim(); });
        sel.value = match ? input.value.trim() : '__custom';
      });
    });
    // Mapping visuel : exemple de valeur du champ choisi
    function showSample(sel) {
      var opt = sel.options[sel.selectedIndex];
      var out = sel.parentNode.querySelector('[data-sample-out]');
      if (out) {
        var txt = opt && opt.getAttribute('data-sample') ? 'ex. ' + opt.getAttribute('data-sample') : '';
        var interp = opt && opt.getAttribute('data-interpret');
        out.textContent = txt + (interp ? '  →  ' + interp : '');
      }
      var row = sel.closest('tr');
      if (row && row.classList.contains('map-missing') && sel.value) { row.classList.remove('map-missing'); }
    }
    document.querySelectorAll('select[data-sample-select]').forEach(function (sel) {
      showSample(sel);
      sel.addEventListener('change', function () {
        showSample(sel);
        // balise disparue du fichier : la ligne reste rouge tant que la personne n'a pas choisi elle-même
        var changed = sel.closest('tr.map-changed');
        if (changed) { changed.classList.remove('map-changed'); }
        var badge = sel.parentNode.querySelector('.badge-auto');
        if (badge) { badge.remove(); }
      });
    });
    // Attributs simples : un champ du flux déjà choisi plus haut (champs DeepFind) ou sur une autre ligne n'est plus proposé
    function markUsed() {
      ['f', 'v'].forEach(function (scope) {
        var all = document.querySelectorAll('select[data-map-scope="' + scope + '"]');
        var extras = document.querySelectorAll('select[data-map-scope="' + scope + '"][data-map-extra]');
        extras.forEach(function (sel) {
          var used = {}; // valeur → où elle est déjà choisie
          var self = null;
          var before = true;
          all.forEach(function (o) {
            if (o === sel) { before = false; return; }
            if (!o.value) { return; }
            var where = o.hasAttribute('data-map-extra') ? 'un autre attribut simple' : '« ' + o.getAttribute('data-map-use') + ' »';
            if (!used[o.value]) { used[o.value] = where; }
            if (o.value === sel.value && self === null && (before || !o.hasAttribute('data-map-extra'))) { self = where; }
          });
          Array.prototype.forEach.call(sel.options, function (opt) {
            if (!opt.value) { return; }
            if (!opt.hasAttribute('data-text')) { opt.setAttribute('data-text', opt.textContent); }
            var by = opt.value !== sel.value ? used[opt.value] : undefined;
            opt.disabled = !!by;
            opt.textContent = opt.getAttribute('data-text') + (by ? ' — déjà sélectionné (' + by + ')' : '');
          });
          var dup = sel.parentNode.querySelector('[data-map-dup]');
          if (dup) {
            dup.hidden = self === null;
            dup.textContent = self === null ? '' : 'Déjà sélectionné pour ' + self + ' : choisissez un autre champ ou videz cette ligne.';
          }
        });
      });
    }
    if (document.querySelector('select[data-map-extra]')) {
      markUsed();
      document.querySelectorAll('select[data-map-scope]').forEach(function (sel) { sel.addEventListener('change', markUsed); });
    }
    document.querySelectorAll('code.select').forEach(function (el) {
      el.addEventListener('click', function () {
        var r = document.createRange(); r.selectNodeContents(el);
        var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
      });
    });
  });
})();

// Imports › Trouver un produit dans les flux : chaque extrait XML défile jusqu'à la première ligne où la référence apparaît
(function () {
  function scrollToHit() {
    document.querySelectorAll('.ff-xml').forEach(function (pre) {
      var hit = pre.querySelector('.ff-hit');
      if (hit) { pre.scrollTop = Math.max(0, hit.offsetTop - pre.clientHeight / 3); }
    });
  }
  // après le chargement complet (polices) : la position des lignes est alors définitive
  if (document.readyState === 'complete') { scrollToHit(); } else { window.addEventListener('load', scrollToHit); }
})();

// Imports › Historique des modifications d'un produit : filtre des champs (saisie ou raccourci), dans les deux tableaux
document.addEventListener('DOMContentLoaded', function () {
  var input = document.querySelector('[data-ffh-filter]');
  if (!input) { return; }
  var none = document.querySelector('.ffh-none');
  function apply() {
    var words = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    var shown = 0;
    document.querySelectorAll('.ffh-row').forEach(function (tr) {
      var path = tr.getAttribute('data-ffh-path') || '';
      var ok = words.every(function (w) { return path.indexOf(w) >= 0; });
      tr.hidden = !ok;
      if (ok && tr.closest('.ffh-ev')) { shown++; }
    });
    // événement sans champ visible (filtre actif) : masqué ; absences / retours toujours visibles sans filtre
    document.querySelectorAll('.ffh-ev').forEach(function (tb) {
      var rows = tb.querySelectorAll('.ffh-row');
      tb.hidden = words.length > 0 && (rows.length === 0 || !Array.prototype.some.call(rows, function (r) { return !r.hidden; }));
    });
    document.querySelectorAll('[data-ffh-chip]').forEach(function (b) {
      b.setAttribute('aria-pressed', words.length === 1 && b.getAttribute('data-ffh-chip').toLowerCase() === words[0] ? 'true' : 'false');
    });
    if (none) { none.hidden = !(words.length > 0 && shown === 0); }
  }
  input.addEventListener('input', apply);
  document.querySelectorAll('[data-ffh-chip]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-ffh-chip');
      input.value = b.getAttribute('aria-pressed') === 'true' ? '' : v;
      apply();
    });
  });
});
