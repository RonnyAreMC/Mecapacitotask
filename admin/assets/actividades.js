/* Actividades complementarias (actividades.php y el tablero del proyecto):
   abrir los modales, «Ya la hice / Por hacer», el buscador de tareas y
   requerimientos para «Participé en…», «No cuenta» y el filtro de la lista.
   Los modales envían por fetch: si el filtro de relevancia rechaza algo, el
   error se muestra arriba del modal sin perder lo escrito. */
(() => {
  const $ = (sel, raiz = document) => raiz.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const error = (form, txt) => {
    const caja = $('[data-act-error]', form);
    if (!caja) return;
    $('[data-act-error-txt]', caja).textContent = txt || '';
    caja.hidden = !txt;
    if (txt) caja.scrollIntoView({ block: 'nearest' });
  };

  // Abrir un modal
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act-abrir]');
    if (!b) return;
    const dlg = document.getElementById(b.dataset.actAbrir);
    if (!dlg) return;
    b.closest('dialog[open]')?.close();   // desde «Registrar actividad»: se cambia de modal
    const form = $('form', dlg);
    if (form) error(form, '');
    dlg.showModal();
    $('input:not([type=hidden]):not([type=radio]), textarea', dlg)?.focus();
  });

  // «Ya la hice» / «Por hacer»: cambia la fecha (pasada o futura) y su rótulo
  document.addEventListener('change', (e) => {
    const r = e.target.closest('[data-act-cuando]');
    if (!r) return;
    const form = r.form;
    form.querySelectorAll('[data-act-cuando]').forEach((o) => o.closest('.mc-tab')?.classList.toggle('is-active', o.checked));
    const f = $('[data-act-fecha]', form);
    const hecha = r.value === 'hecha';
    $('[data-act-fecha-label]', form).textContent = hecha ? 'Cuándo' : 'Para cuándo';
    f.min = hecha ? f.dataset.min : f.dataset.hoy;
    if (hecha) f.max = f.dataset.hoy; else f.removeAttribute('max');
    if (hecha && f.value > f.dataset.hoy) f.value = f.dataset.hoy;
    if (!hecha && f.value < f.dataset.hoy) f.value = f.dataset.hoy;
    f.dispatchEvent(new Event('md-sync'));   // el selector de fecha del panel (MecaDate) repinta su texto
  });

  // Enviar sin recargar: si está bien, se va a la página (con su aviso); si no, el error en el modal
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('[data-act-form]');
    if (!form) return;
    e.preventDefault();
    const ref = $('[data-act-ref-id]', form);
    if (ref && !ref.value) { error(form, 'Elige la tarea o el requerimiento en el que participaste.'); $('[data-act-buscar]', form)?.focus(); return; }
    const btn = $('[data-act-enviar]', form);
    btn.disabled = true;
    btn.classList.add('is-loading');
    error(form, '');
    try {
      const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
      const d = await res.json();
      if (d.ok) { location.href = d.url || location.href; return; }
      error(form, d.error || 'No se pudo guardar.');
    } catch (err) {
      error(form, 'No se pudo guardar: revisa tu conexión e inténtalo de nuevo.');
    }
    btn.disabled = false;
    btn.classList.remove('is-loading');
  });

  // «No cuenta»: el modal con lo que se descarta
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act-no]');
    if (!b) return;
    const dlg = document.getElementById('dlg-act-no');
    if (!dlg) return;
    $('[data-act-no-clase]', dlg).value = b.dataset.clase;
    $('[data-act-no-id]', dlg).value = b.dataset.id;
    $('[data-act-no-que]', dlg).textContent = '«' + b.dataset.que + '»';
    $('[data-act-no-que]', dlg).title = b.dataset.que;
    error($('form', dlg), '');
    dlg.showModal();
    $('textarea', dlg).focus();
  });

  // Buscador de «Participé en…»
  const dlgPart = document.getElementById('dlg-act-part');
  if (dlgPart) {
    const input = $('[data-act-buscar]', dlgPart);
    const res = $('[data-act-res]', dlgPart);
    const buscador = $('[data-act-buscador]', dlgPart);
    const elegida = $('[data-act-elegida]', dlgPart);
    const ico = (tipo) => $('template[data-act-ico="' + tipo + '"]', dlgPart)?.innerHTML || '';
    const nota = (html) => { res.innerHTML = '<p class="ac-res__nota">' + html + '</p>'; };
    let timer = 0;
    let ultima = '';
    let items = [];

    const buscar = async () => {
      const q = input.value.trim();
      if (q === ultima) return;
      ultima = q;
      if (q.length < 3 && !/^#?\d+$/.test(q)) { nota('Escribe al menos 3 letras. Salen las tareas de todos los proyectos y los requerimientos sueltos.'); return; }
      res.innerHTML = '<div class="ac-res__skel" aria-label="Buscando"><i></i><i></i><i></i></div>';
      try {
        const r = await fetch('actividades.php?buscar=' + encodeURIComponent(q), { credentials: 'same-origin' });
        const d = await r.json();
        if (input.value.trim() !== q) return;   // ya escribió otra cosa
        items = d.items || [];
        if (!items.length) { nota('No encontramos nada con «' + esc(q) + '». Prueba con otra palabra o con el #id.'); return; }
        res.innerHTML = '<ul class="ac-res__lista" role="listbox" aria-label="Resultados">' + items.map((it, i) =>
          '<li><button type="button" class="ac-res__item" role="option" data-act-elegir="' + i + '">'
          + '<span class="mc-tile mc-tile--sm mc-tile--' + (it.tipo === 'req' ? 'naranja' : 'petroleo') + '">' + ico(it.tipo) + '</span>'
          + '<span class="ac-res__txt"><b class="truncate">' + esc(it.titulo) + '</b>'
          + '<small class="truncate">' + esc([it.contexto, it.quien, it.estado].filter(Boolean).join(' · ')) + '</small></span>'
          + '<span class="ac-res__id mc-num">#' + it.id + '</span></button></li>').join('') + '</ul>';
      } catch (err) {
        ultima = '';
        res.innerHTML = '<p class="ac-res__nota">No se pudo buscar. <button type="button" class="mc-btn mc-btn--ghost mc-btn--sm" data-act-reintentar><span class="mc-btn__label">Reintentar</span></button></p>';
      }
    };
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(buscar, 280); });
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); buscar(); } });

    dlgPart.addEventListener('click', (e) => {
      if (e.target.closest('[data-act-reintentar]')) { buscar(); return; }
      const b = e.target.closest('[data-act-elegir]');
      if (b) {
        const it = items[+b.dataset.actElegir];
        if (!it) return;
        $('[data-act-ref-tipo]', dlgPart).value = it.tipo;
        $('[data-act-ref-id]', dlgPart).value = it.id;
        const tile = $('[data-act-elegida-ico]', dlgPart);
        tile.innerHTML = ico(it.tipo);
        tile.className = 'mc-tile mc-tile--sm mc-tile--' + (it.tipo === 'req' ? 'naranja' : 'petroleo');
        $('[data-act-elegida-tit]', dlgPart).textContent = it.titulo;
        $('[data-act-elegida-tit]', dlgPart).title = it.titulo;
        $('[data-act-elegida-sub]', dlgPart).textContent = ['#' + it.id, it.contexto, it.quien ? 'responsable: ' + it.quien : ''].filter(Boolean).join(' · ');
        buscador.hidden = true;
        elegida.hidden = false;
        error($('form', dlgPart), '');
        $('textarea', dlgPart).focus();
        return;
      }
      if (e.target.closest('[data-act-cambiar]')) {
        $('[data-act-ref-id]', dlgPart).value = '';
        $('[data-act-ref-tipo]', dlgPart).value = '';
        elegida.hidden = true;
        buscador.hidden = false;
        input.focus();
        input.select();
      }
    });
  }

  // Filtro de «Mis registros»
  const filtros = document.querySelectorAll('[data-act-filtro]');
  filtros.forEach((b) => b.addEventListener('click', () => {
    const f = b.dataset.actFiltro;
    filtros.forEach((o) => { const on = o === b; o.classList.toggle('is-active', on); o.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    document.querySelectorAll('[data-act-semana]').forEach((s) => {
      let vis = 0;
      s.querySelectorAll('[data-act-clase]').forEach((li) => { const ver = f === 'todo' || li.dataset.actClase === f; li.hidden = !ver; if (ver) vis++; });
      s.hidden = !vis;
    });
  }));

  // Desde el aviso de la campana: llega con #por-validar
  if (location.hash === '#por-validar') document.getElementById('por-validar')?.scrollIntoView({ block: 'start' });
})();
