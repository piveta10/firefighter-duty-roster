/* Escala de Plantão · comportamento das telas (sem bibliotecas) */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var celular = function () { return window.matchMedia('(max-width: 860px)').matches; };

  // Barras (linha do tempo e histórico): posição vem em data-l / data-w e é aplicada aqui,
  // assim funcionam mesmo em servidores que bloqueiam estilos escritos no HTML
  function barras(raiz) {
    $$('[data-w]', raiz).forEach(function (i) {
      i.style.left = (parseFloat(i.dataset.l) || 0) + '%';
      i.style.width = (parseFloat(i.dataset.w) || 0) + '%';
    });
  }
  barras(document);

  // Mostrar/ocultar senha
  $$('[data-toggle-senha]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = document.getElementById(b.dataset.toggleSenha);
      i.type = i.type === 'password' ? 'text' : 'password';
      b.setAttribute('aria-label', i.type === 'password' ? 'Mostrar senha' : 'Ocultar senha');
    });
  });

  // Confirmações antes de ações destrutivas
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (f.dataset && f.dataset.confirmar && !window.confirm(f.dataset.confirmar)) ev.preventDefault();
  });

  // Janelas (dialog)
  function abrir(id) { var d = document.getElementById(id); if (d && d.showModal) d.showModal(); return d; }
  document.addEventListener('click', function (ev) {
    var x = ev.target.closest('[data-fechar-dlg]');
    if (x) x.closest('dialog').close();
  });
  $$('dialog').forEach(function (d) {
    d.addEventListener('click', function (ev) { if (ev.target === d) d.close(); });
  });

  // ---------- Calendário + painel do dia ----------
  var painel = $('#painel'), dim = $('.sheet-dim');
  function abrirPainel() { if (painel && celular()) { painel.classList.add('aberto'); dim.classList.add('aberto'); } }
  function fecharPainel() { if (painel) { painel.classList.remove('aberto'); dim && dim.classList.remove('aberto'); } }
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-fechar-painel]')) { fecharPainel(); return; }
    var dia = ev.target.closest('.dy[data-dia]');
    if (!dia || !painel) return;
    ev.preventDefault();
    $$('.dy.s').forEach(function (d) { d.classList.remove('s'); });
    dia.classList.add('s');
    history.replaceState(null, '', dia.getAttribute('href'));
    painel.style.opacity = '.5';
    fetch('index.php?p=dia&d=' + dia.dataset.dia, { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw r; return r.text(); })
      .then(function (html) { painel.innerHTML = html; barras(painel); painel.style.opacity = ''; painel.scrollTop = 0; abrirPainel(); })
      .catch(function () { window.location = dia.getAttribute('href'); });
  });
  // Arrastar a gaveta para baixo fecha
  if (painel) {
    var y0 = null;
    painel.addEventListener('touchstart', function (e) { y0 = painel.scrollTop <= 0 ? e.touches[0].clientY : null; }, { passive: true });
    painel.addEventListener('touchmove', function (e) {
      if (y0 === null) return;
      var dy = e.touches[0].clientY - y0;
      if (dy > 0) painel.style.transform = 'translateY(' + dy + 'px)';
    }, { passive: true });
    painel.addEventListener('touchend', function (e) {
      if (y0 === null) return;
      var dy = e.changedTouches[0].clientY - y0;
      painel.style.transform = '';
      if (dy > 110) fecharPainel();
      y0 = null;
    });
    // Ao abrir com ?d= no celular (ex.: depois de marcar), mostra a gaveta
    if (/[?&]d=/.test(location.search) && celular()) abrirPainel();
  }

  // ---------- Marcar plantão ----------
  var fFun = $('#mk-funcao'), fFibra = $('#mk-fibra'), fEnt = $('#mk-ent'), fSai = $('#mk-sai'), fTot = $('#mk-total');
  function total() {
    if (!fEnt || !fTot) return;
    var a = fEnt.value.split(':'), b = fSai.value.split(':');
    if (a.length < 2 || b.length < 2) return;
    var m = (+b[0] * 60 + +b[1]) - (+a[0] * 60 + +a[1]);
    if (m <= 0) m += 1440;
    var h = Math.floor(m / 60), r = m % 60;
    fTot.textContent = 'Total: ' + h + 'h' + (r ? (r < 10 ? '0' : '') + r : '') + (fSai.value <= fEnt.value ? ' · termina no dia seguinte' : '');
  }
  function filtrarFuncoes() {
    if (!fFibra || !fFun) return;
    var ok = (fFibra.selectedOptions[0].dataset.funcoes || '').split(',');
    $$('option', fFun).forEach(function (o) { o.disabled = ok.indexOf(o.value) < 0; o.hidden = o.disabled; });
    if (fFun.selectedOptions[0] && fFun.selectedOptions[0].disabled) {
      var prim = $$('option', fFun).filter(function (o) { return !o.disabled; })[0];
      if (prim) fFun.value = prim.value;
    }
  }
  if (fEnt) { fEnt.addEventListener('input', total); fSai.addEventListener('input', total); }
  if (fFibra) fFibra.addEventListener('change', filtrarFuncoes);
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-marcar]');
    if (!b) return;
    var d = $('#dlg-marcar');
    if (!d) return;
    $('#mk-data').value = b.dataset.dia;
    if (b.dataset.entrada) fEnt.value = b.dataset.entrada;
    if (b.dataset.saida) fSai.value = b.dataset.saida;
    filtrarFuncoes();
    if (b.dataset.funcao) {
      var o = $('option[value="' + b.dataset.funcao + '"]', fFun);
      if (o && !o.disabled) fFun.value = b.dataset.funcao;
    }
    total();
    abrir('dlg-marcar');
  });

  // ---------- Cancelar plantão ----------
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-cancelar]');
    if (!b) return;
    $('#cx-id').value = b.dataset.cancelar;
    $('#cx-desc').textContent = b.dataset.desc;
    abrir('dlg-cancelar');
  });

  // ---------- Admin: Fibras ----------
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-abrir]');
    if (!b) return;
    if (b.dataset.abrir === 'dlg-fibra') {
      var dados = b.dataset.editar ? JSON.parse(b.dataset.editar) : null;
      $('#fb-titulo').textContent = dados ? 'Editar Fibra' : 'Nova Fibra';
      $('#fb-original').value = dados ? dados.fibra : '';
      $('#fb-fibra').value = dados ? dados.fibra : '';
      $('#fb-nome').value = dados ? dados.nome : '';
      ['motorista', 'bombeiro', 'socorrista', 'estagiario', 'mestre'].forEach(function (k) {
        var el = $('#fb-' + k);
        if (el) el.checked = dados ? !!dados[k] : k === 'bombeiro';
      });
      // Unidades: na inclusão já vem marcada a unidade atual
      $$('#fb-unidades .un-it').forEach(function (it) {
        var n = it.dataset.un, un = $('.fb-un', it), adm = $('.fb-unadm', it);
        var tem = dados ? Object.prototype.hasOwnProperty.call(dados.un, n) : $('#fb-unidades').dataset.atual === n;
        un.checked = tem;
        adm.checked = dados ? !!(dados.un[n]) : false;
        it.classList.toggle('on', tem);
      });
      // Pessoa que também é de unidade que este admin não controla: só as unidades dele podem mudar
      var total = !dados || dados.total !== false;
      ['#fb-fibra', '#fb-nome'].forEach(function (s) { $(s).readOnly = !total; });
      ['motorista', 'bombeiro', 'socorrista', 'estagiario'].forEach(function (k) { $('#fb-' + k).disabled = !total; });
      if (!total) $('#fb-help').textContent = 'Esta pessoa também é de outra unidade: você só pode mudar as unidades que administra.';
      if (total) $('#fb-help').textContent = dados ? 'Para trocar a senha use o botão de chave na lista.' : 'A senha inicial será o próprio número da Fibra. Se a Fibra já existir em outra unidade, ela só é incluída na sua.';
    }
    abrir(b.dataset.abrir);
  });
  // Marcar "admin" de uma unidade marca a unidade também; desmarcar a unidade tira o admin
  document.addEventListener('change', function (ev) {
    var it = ev.target.closest && ev.target.closest('.un-it');
    if (!it) return;
    var un = $('.fb-un', it), adm = $('.fb-unadm', it);
    if (ev.target === adm && adm.checked) un.checked = true;
    if (ev.target === un && !un.checked) adm.checked = false;
    it.classList.toggle('on', un.checked);
  });
  // Seletor de unidade troca sozinho
  $$('[data-auto-submit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  $$('[data-filtro]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var t = inp.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
      $$(inp.dataset.filtro).forEach(function (tr) {
        var txt = tr.textContent.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        tr.style.display = txt.indexOf(t) >= 0 ? '' : 'none';
      });
    });
  });

  // ---------- Painel geral: atualização automática ----------
  // A cada minuto busca a página de novo em segundo plano e troca só o conteúdo.
  // Pausa quando a aba está escondida e atualiza na hora em que você volta para ela.
  var vivo = $('#painel-vivo');
  if (vivo) {
    var seg = parseInt(vivo.dataset.auto, 10) || 60, timer = null, ocupado = false;
    var atualizar = function () {
      if (ocupado || document.hidden) return;
      ocupado = true;
      fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) {
          if (!r.ok || /\/login|p=login/.test(r.url)) throw new Error('sessao');
          return r.text();
        })
        .then(function (html) {
          var novo = new DOMParser().parseFromString(html, 'text/html').querySelector('#painel-vivo');
          if (!novo) throw new Error('sessao');
          // Destaca as unidades que mudaram desde a última atualização
          var antes = {};
          $$('.gcard', vivo).forEach(function (c, i) { antes[i] = c.textContent; });
          vivo.innerHTML = novo.innerHTML;
          barras(vivo);
          $$('.gcard', vivo).forEach(function (c, i) {
            if (antes[i] !== undefined && antes[i] !== c.textContent) {
              c.classList.add('mudou');
              setTimeout(function () { c.classList.remove('mudou'); }, 6000);
            }
          });
        })
        .catch(function (e) {
          var a = $('.gauto', vivo);
          if (a) { a.classList.add('erro'); a.querySelector('span').textContent = e.message === 'sessao'
            ? 'Sua sessão expirou. Recarregue a página e entre de novo.'
            : 'Sem conexão no momento. Tentando de novo em 1 minuto…'; }
        })
        .then(function () { ocupado = false; });
    };
    timer = setInterval(atualizar, seg * 1000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) atualizar(); });
  }

  // App instalável (PWA)
  if ('serviceWorker' in navigator && location.protocol !== 'file:') {
    navigator.serviceWorker.register('sw.js').catch(function () {});
  }
})();
