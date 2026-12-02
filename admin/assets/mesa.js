/* Mesa de ayuda (mesa_ayuda.php): el «en vivo» al minuto, la clave a la vista,
   «Mis turnos» y los modales de la coordinación. La hora es la del servidor. */
(() => {
  const pagina = document.querySelector('.ma-pagina');
  if (!pagina) return;
  const desfase = Number(pagina.dataset.maAhora || 0) - Date.now() / 1000;
  const ahora = () => Date.now() / 1000 + desfase;
  const hm = (s) => {
    s = Math.max(0, Math.round(s));
    if (s >= 86400) return Math.round(s / 86400) + ' días';
    if (s >= 3600) { const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60); return h + ' h' + (m ? ' ' + m + ' min' : ''); }
    return Math.max(1, Math.ceil(s / 60)) + ' min';
  };
  const check = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

  const tick = () => {
    const t = ahora();
    let cambio = false;
    pagina.querySelectorAll('.ma-slot[data-ini], .ma-cal__t[data-ini]').forEach((el) => {
      const ini = +el.dataset.ini, fin = +el.dataset.fin;
      const est = t >= fin ? 'pasado' : (t >= ini ? 'vivo' : 'futuro');
      if (est === el.dataset.estado) return;
      cambio = true;
      el.classList.remove('is-pasado', 'is-vivo', 'is-futuro');
      el.classList.add('is-' + est);
      el.dataset.estado = est;
      const marca = el.querySelector('.ma-slot__marca');
      if (marca) marca.innerHTML = est === 'pasado' ? check : (est === 'vivo' ? '<i class="ma-pulso"></i>' : '');
    });
    pagina.querySelectorAll('[data-ma-progreso]').forEach((el) => {
      const ini = +el.dataset.ini, fin = +el.dataset.fin;
      const lleno = el.querySelector('.ma-barra__lleno');
      if (lleno) lleno.style.width = Math.min(100, Math.max(0, 100 * (t - ini) / Math.max(1, fin - ini))) + '%';
      const txt = el.querySelector('[data-ma-quedan]');
      if (txt) txt.textContent = t < fin ? hm(fin - t) : '—';
    });
    pagina.querySelectorAll('[data-ma-falta]').forEach((el) => {
      const ini = +(el.closest('[data-ini]')?.dataset.ini || 0);
      if (ini) el.textContent = ini > t ? 'en ' + hm(ini - t) : 'ahora';
    });
    // Empezó o terminó un turno: lo de arriba (quién atiende, qué sigue) se pide de nuevo
    if (cambio && !document.querySelector('dialog[open]')) location.reload();
  };
  setInterval(tick, 20000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });

  // En el celular, solo la semana en curso abierta (las demás se abren tocándolas)
  if (window.matchMedia('(max-width: 760px)').matches) {
    const semanas = [...pagina.querySelectorAll('.ma-semana')];
    const actual = semanas.find((d) => d.querySelector('.ma-dia.is-hoy')) || semanas.find((d) => !d.classList.contains('is-pasada'));
    semanas.forEach((d) => { if (d !== actual) d.open = false; });
  }

  // Calendario o semanas (se recuerda en el navegador)
  const vista = (v) => {
    pagina.querySelectorAll('[data-ma-panel]').forEach((p) => { p.hidden = p.dataset.maPanel !== v; });
    pagina.querySelectorAll('[data-ma-vista]').forEach((b) => {
      const on = b.dataset.maVista === v;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    try { localStorage.setItem('ma-vista', v); } catch (e) { /* sin almacenamiento */ }
  };
  pagina.querySelectorAll('[data-ma-vista]').forEach((b) => b.addEventListener('click', () => vista(b.dataset.maVista)));
  try { const v = localStorage.getItem('ma-vista'); if (v === 'sem') vista('sem'); } catch (e) { /* sin almacenamiento */ }

  // El calendario de otra persona
  pagina.querySelectorAll('[data-ma-persona]').forEach((b) => b.addEventListener('click', () => {
    pagina.querySelectorAll('[data-ma-persona]').forEach((o) => {
      const on = o === b;
      o.classList.toggle('is-on', on);
      o.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    pagina.querySelectorAll('[data-ma-cal]').forEach((c) => { c.hidden = c.dataset.maCal !== b.dataset.maPersona; });
  }));

  // «Todos» / «Los míos» en las semanas: atenúa los de los demás
  const cron = pagina.querySelector('[data-ma-cron]');
  pagina.querySelectorAll('[data-ma-filtro]').forEach((b) => b.addEventListener('click', () => {
    const mios = b.dataset.maFiltro === 'mios';
    cron?.classList.toggle('solo-mios', mios);
    pagina.querySelectorAll('[data-ma-filtro]').forEach((o) => {
      const on = o === b;
      o.classList.toggle('is-active', on);
      o.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    try { localStorage.setItem('ma-filtro', mios ? 'mios' : 'todos'); } catch (e) { /* sin almacenamiento */ }
  }));
  try { if (localStorage.getItem('ma-filtro') === 'mios') pagina.querySelector('[data-ma-filtro="mios"]')?.click(); } catch (e) { /* sin almacenamiento */ }

  // Ver u ocultar la clave
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-ma-ver-clave]');
    if (!b) return;
    const span = b.parentElement.querySelector('[data-ma-clave]');
    if (!span) return;
    const ver = span.textContent.startsWith('•');
    span.textContent = ver ? span.dataset.maClave : '••••••••';
    const txt = ver ? 'Ocultar la clave' : 'Ver la clave';
    b.setAttribute('aria-label', txt);
    b.dataset.dsTip = txt;
  });

  // Modales de la coordinación
  document.addEventListener('click', (e) => {
    const abrir = e.target.closest('[data-abrir-dlg]');
    if (abrir) { document.getElementById(abrir.dataset.abrirDlg)?.showModal(); return; }
    const turno = e.target.closest('[data-abrir-turno]');
    if (!turno) return;
    const dlg = document.getElementById('dlg-turno');
    if (!dlg) return;
    dlg.querySelector('[data-ma-turno-id]').value = turno.dataset.abrirTurno;
    dlg.querySelector('[data-ma-turno-desc]').textContent = turno.dataset.desc || '';
    dlg.querySelectorAll('input[name="n"]').forEach((r) => { r.checked = r.value === turno.dataset.n; });
    dlg.showModal();
  });
})();
