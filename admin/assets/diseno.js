/* =========================================================
   Recursos de diseño (diseno.php): filtrar y buscar en la biblioteca, y el
   asistente de Diseñadores para subir o editar un material (archivos con
   arrastrar y soltar, portada, enlaces) con barra de progreso al enviar.
   Se carga con defer: ya están MC y MecaWizard (admin.js) y DS (ds.js).
   ========================================================= */
(() => {
  const raiz = document.querySelector('[data-dz-pagina]');
  if (!raiz) return;
  const plano = (s) => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const MAX = (window.DZ_MAX_MB || 250) * 1048576;
  const MAX_ENVIO = 480 * 1048576;   // el servidor acepta 512 MB por envío
  const svg = (d) => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const ICO_X = svg('<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>');
  const ICO_DESHACER = svg('<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>');
  const peso = (b) => b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB'
    : (b / 1048576).toLocaleString('es', { maximumFractionDigits: b < 10485760 ? 1 : 0 }) + ' MB';

  /* ---------- Biblioteca: categoría y buscador ---------- */
  const buscar = raiz.querySelector('[data-dz-buscar]');
  const sin = raiz.querySelector('[data-dz-sin]');
  let filtro = '';
  const aplicar = () => {
    const t = plano(buscar ? buscar.value.trim() : '');
    let n = 0;
    raiz.querySelectorAll('[data-dz-card]').forEach((c) => {
      c.hidden = !((!filtro || c.dataset.cat === filtro) && (!t || plano(c.dataset.buscar).includes(t)));
      if (!c.hidden) n++;
    });
    if (sin) sin.hidden = n > 0;
  };
  if (buscar) buscar.addEventListener('input', aplicar);
  raiz.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-dz-filtro]');
    if (!chip) return;
    filtro = chip.dataset.dzFiltro;
    raiz.querySelectorAll('[data-dz-filtro]').forEach((x) => x.classList.toggle('is-on', x === chip));
    aplicar();
  });

  /* ---------- Subir o editar (Diseñadores y administrador) ---------- */
  const dlg = document.getElementById('dlg-dz');
  if (!dlg) return;
  const f = dlg.querySelector('form');
  const campo = (n) => f.querySelector('[name="' + n + '"]');
  const inpArch = f.querySelector('[data-dz-archivos]');
  const lista = f.querySelector('[data-dz-lista]');
  const soltar = f.querySelector('[data-dz-soltar]');
  const enlaces = f.querySelector('[data-dz-enlaces]');
  const tplEnlace = document.getElementById('tpl-dz-enlace');
  const inpPortada = f.querySelector('[data-dz-portada]');
  const imgPortada = f.querySelector('[data-dz-portada-img]');
  const txtPortada = f.querySelector('[data-dz-portada-txt]');
  const quitarPortada = f.querySelector('[data-dz-portada-quitar]');
  const vacioPortada = f.querySelector('[data-dz-portada-vacio]');
  const nomPortada = f.querySelector('[data-dz-portada-nombre]');
  const ICONOS = window.DZ_ICONOS || {};
  const subida = f.querySelector('[data-dz-subida]');
  const barra = f.querySelector('[data-dz-barra]');
  const subidaTxt = f.querySelector('[data-dz-subida-txt]');
  const btnCancelar = f.querySelector('[data-dz-cancelar]');
  const btnReintentar = f.querySelector('[data-dz-reintentar]');
  let existentes = [];      // los archivos que ya tiene (al editar)
  let nuevos = [];          // los que se van a subir
  let xhr = null;

  const marcarCheck = (inp, v) => { inp.checked = v; inp.dispatchEvent(new Event('change', { bubbles: true })); };

  // La lista de archivos: los que ya están (con «Quitar») y los nuevos (con su peso)
  const pintarLista = () => {
    lista.innerHTML = existentes.map((a) =>
      '<li class="dz-subir-it' + (a.quitar ? ' is-quitado' : '') + '"><span class="dz-ext dz-ext--sm" aria-hidden="true">' + esc(String(a.ext).toUpperCase().slice(0, 4)) + '</span>'
      + '<span class="dz-subir-it__txt"><b title="' + esc(a.nombre) + '">' + esc(a.nombre) + '</b><small>' + (a.quitar ? 'Se quita al guardar' : esc(a.tipo + ' · ' + a.peso)) + '</small></span>'
      + (a.quitar ? '<input type="hidden" name="quitar_archivo[]" value="' + esc(a.k) + '">' : '')
      + '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-dz-quitar-ex="' + esc(a.k) + '" aria-label="' + (a.quitar ? 'Dejarlo' : 'Quitarlo') + '" data-ds-tip="' + (a.quitar ? 'Dejarlo' : 'Quitar') + '">'
      + (a.quitar ? ICO_DESHACER : ICO_X) + '</button></li>'
    ).join('') + nuevos.map((fl, i) => {
      const grande = fl.size > MAX;
      return '<li class="dz-subir-it is-nuevo' + (grande ? ' is-mal' : '') + '"><span class="dz-ext dz-ext--sm" aria-hidden="true">' + esc((fl.name.split('.').pop() || '').toUpperCase().slice(0, 4)) + '</span>'
        + '<span class="dz-subir-it__txt"><b title="' + esc(fl.name) + '">' + esc(fl.name) + '</b><small>' + (grande ? 'Pesa ' + peso(fl.size) + ': el máximo es ' + (MAX / 1048576) + ' MB. Súbelo a Drive y pon el enlace.' : 'Nuevo · ' + peso(fl.size)) + '</small></span>'
        + '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-dz-quitar-nuevo="' + i + '" aria-label="Quitar ' + esc(fl.name) + '" data-ds-tip="Quitar">' + ICO_X + '</button></li>';
    }).join('');
    lista.hidden = !existentes.length && !nuevos.length;
  };
  // El input real lleva los nuevos (con DataTransfer se puede quitar uno de la lista)
  const sincInput = () => {
    try { const dt = new DataTransfer(); nuevos.forEach((fl) => dt.items.add(fl)); inpArch.files = dt.files; } catch (e) { /* navegador viejo: va lo que eligió */ }
  };
  const agregar = (files) => {
    [...files].forEach((fl) => { if (!nuevos.some((x) => x.name === fl.name && x.size === fl.size)) nuevos.push(fl); });
    sincInput();
    pintarLista();
  };
  inpArch.addEventListener('change', () => { const fs = [...inpArch.files]; nuevos = []; agregar(fs); });
  ['dragenter', 'dragover'].forEach((t) => soltar.addEventListener(t, (e) => { e.preventDefault(); soltar.classList.add('is-sobre'); }));
  ['dragleave', 'drop'].forEach((t) => soltar.addEventListener(t, (e) => { e.preventDefault(); soltar.classList.remove('is-sobre'); }));
  soltar.addEventListener('drop', (e) => { if (e.dataTransfer && e.dataTransfer.files.length) agregar(e.dataTransfer.files); });
  lista.addEventListener('click', (e) => {
    const ex = e.target.closest('[data-dz-quitar-ex]');
    if (ex) { const a = existentes.find((x) => x.k === ex.dataset.dzQuitarEx); if (a) a.quitar = !a.quitar; pintarLista(); return; }
    const nu = e.target.closest('[data-dz-quitar-nuevo]');
    if (nu) { nuevos.splice(+nu.dataset.dzQuitarNuevo, 1); sincInput(); pintarLista(); }
  });

  // Portada: la vista previa de la elegida o de la que ya tiene; «Quitar» la deja sin portada
  const pintarPortada = (url, nombre) => {
    imgPortada.hidden = !url;
    if (url) imgPortada.src = url; else imgPortada.removeAttribute('src');
    vacioPortada.hidden = !!url;
    nomPortada.textContent = nombre || 'Sin portada';
    txtPortada.textContent = url ? 'Cambiar imagen' : 'Elegir imagen';
    quitarPortada.hidden = !url;
  };
  inpPortada.addEventListener('change', () => {
    const fl = inpPortada.files[0];
    if (!fl) return;
    campo('quitar_portada').value = '0';
    pintarPortada(URL.createObjectURL(fl), fl.name);
  });
  quitarPortada.addEventListener('click', () => {
    inpPortada.value = '';
    if (f.dataset.dzPortada) campo('quitar_portada').value = '1';   // la que ya tenía se borra al guardar
    pintarPortada('', '');
  });

  // Enlaces: una tarjeta por enlace. Se reconoce el servicio por la dirección (su ícono a la
  // izquierda y qué pasará con él) y, si no tiene nombre, se le sugiere uno.
  const SERVICIOS = [
    [/(^|\.)(youtube\.com|youtu\.be)$/, 'video', 'YouTube · se verá dentro del panel', 'Video en YouTube'],
    [/(^|\.)figma\.com$/, 'figma', 'Figma', 'Archivo en Figma'],
    [/(^|\.)canva\.com$/, 'canva', 'Canva', 'Diseño en Canva'],
    [/^(drive|docs)\.google\.com$/, 'drive', 'Google Drive', 'Archivo en Drive'],
  ];
  const analizarEnlace = (fila) => {
    const url = fila.querySelector('[name="enlace_url[]"]');
    const nom = fila.querySelector('[name="enlace_texto[]"]');
    const ico = fila.querySelector('[data-dz-enl-ico]');
    const tipo = fila.querySelector('[data-dz-enl-tipo]');
    const v = url.value.trim();
    let clase = 'enlace', texto = '', sugerido = '', mal = false;
    if (v) {
      let u = null;
      try { u = new URL(/^https?:\/\//i.test(v) ? v : 'https://' + v); } catch (e) { u = null; }
      if (!u || !/\./.test(u.hostname) || /\s/.test(v) || /^(javascript|data):/i.test(v)) { mal = true; texto = 'Revisa el enlace: cópialo completo desde el navegador (https://…).'; }
      else {
        const host = u.hostname.replace(/^www\./, '').toLowerCase();
        const s = SERVICIOS.find(([re]) => re.test(host));
        if (s) {
          clase = s[1]; texto = s[2]; sugerido = s[3];
          // Un archivo de Drive en un material de videos también se ve aquí
          if (clase === 'drive' && campo('categoria').value === 'videos') { clase = 'video'; texto = 'Google Drive · se verá dentro del panel'; sugerido = 'Video en Drive'; }
        } else { texto = host; sugerido = 'Enlace a ' + host; }
      }
    }
    ico.innerHTML = ICONOS[mal ? 'error' : clase] || ICONOS.enlace || '';
    fila.dataset.servicio = mal ? 'error' : clase;
    url.closest('.mc-input').classList.toggle('is-error', mal);
    tipo.hidden = !texto;
    tipo.textContent = texto;
    // El nombre sugerido solo si está vacío o si lo puso el panel (no se pisa lo que escribió la persona)
    if (sugerido && (!nom.value.trim() || nom.dataset.auto === '1')) { nom.value = sugerido; nom.dataset.auto = '1'; }
  };
  const filaEnlace = (l) => {
    const n = tplEnlace.content.firstElementChild.cloneNode(true);
    n.querySelector('[name="enlace_texto[]"]').value = l ? l.texto : '';
    n.querySelector('[name="enlace_url[]"]').value = l ? l.url : '';
    enlaces.appendChild(n);
    if (l) analizarEnlace(n);
    return n;
  };
  f.querySelector('[data-dz-enlace-mas]').addEventListener('click', () => filaEnlace(null).querySelector('[name="enlace_url[]"]').focus());
  enlaces.addEventListener('click', (e) => {
    const b = e.target.closest('[data-dz-enlace-quitar]');
    if (!b) return;
    b.closest('.dz-enlace').remove();
    if (!enlaces.children.length) filaEnlace(null);   // siempre queda una para escribir
  });
  enlaces.addEventListener('input', (e) => {
    if (e.target.name === 'enlace_url[]') analizarEnlace(e.target.closest('.dz-enlace'));
    if (e.target.name === 'enlace_texto[]') e.target.dataset.auto = '';
  });

  const estadoSubida = (modo, texto) => {
    subida.hidden = modo === '';
    subida.classList.toggle('is-error', modo === 'error');
    btnCancelar.hidden = modo !== 'subiendo';
    btnReintentar.hidden = modo !== 'error';
    if (texto) subidaTxt.textContent = texto;
    f.querySelectorAll('.wz-acciones button').forEach((b) => { b.disabled = modo === 'subiendo'; });
  };

  const abrir = (m) => {
    if (xhr) return;
    f.reset();
    campo('id').value = m ? m.id : '';
    dlg.querySelector('.wz-marca h3').textContent = m ? 'Editar material' : 'Nuevo material';
    f.querySelector('[data-dz-guardar-txt]').textContent = m ? 'Guardar cambios' : 'Publicar';
    ['titulo', 'descripcion', 'instrucciones'].forEach((k) => { campo(k).value = m ? (m[k] || '') : ''; });
    const cat = campo('categoria');
    cat.value = m ? m.categoria : '';
    if (window.DS && DS.refrescar) DS.refrescar(cat);
    if (typeof window.setSelect === 'function') window.setSelect(f.querySelector('select[data-dz-proys]'), m ? m.proyectos.map(String) : []);
    marcarCheck(campo('destacado'), !!(m && m.destacado));
    campo('quitar_portada').value = '0';
    marcarCheck(campo('avisar'), false);
    f.querySelector('[data-dz-avisar]').hidden = !!m;   // avisar es para lo nuevo
    existentes = m ? m.archivos.map((a) => Object.assign({ quitar: false }, a)) : [];
    nuevos = [];
    sincInput();
    pintarLista();
    f.dataset.dzPortada = m && m.portada ? '1' : '';
    pintarPortada(m && m.portada ? m.portada.url : '', m && m.portada ? 'Portada actual' : '');
    enlaces.innerHTML = '';
    (m && m.enlaces.length ? m.enlaces : [null]).forEach(filaEnlace);
    estadoSubida('');
    dlg.showModal();
  };
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-dz-nuevo]')) { e.preventDefault(); abrir(null); return; }
    const b = e.target.closest('[data-dz-editar]');
    if (b) { e.preventDefault(); abrir(JSON.parse(b.dataset.dzEditar)); }
  });
  // Mientras sube no se cierra (se perdería el envío): primero «Cancelar»
  dlg.addEventListener('cancel', (e) => { if (xhr) e.preventDefault(); });
  dlg.addEventListener('close', () => { if (xhr) { xhr.abort(); xhr = null; } });

  /* ---------- Enviar con barra de progreso ---------- */
  const enviar = () => {
    const grandes = nuevos.filter((fl) => fl.size > MAX);
    if (grandes.length) { estadoSubida('error', (grandes.length === 1 ? '«' + grandes[0].name + '» pesa' : grandes.length + ' archivos pesan') + ' más de ' + (MAX / 1048576) + ' MB: quítalos y pon su enlace de Drive.'); btnReintentar.hidden = true; return; }
    const total = nuevos.reduce((s, fl) => s + fl.size, 0) + (inpPortada.files[0] ? inpPortada.files[0].size : 0);
    if (total > MAX_ENVIO) { estadoSubida('error', 'Entre todos pesan ' + peso(total) + ': sube hasta 480 MB por vez. Guarda con una parte y agrega el resto al editar.'); btnReintentar.hidden = true; return; }
    const fd = new FormData(f);
    fd.set('ajax', '1');
    xhr = new XMLHttpRequest();
    xhr.open('POST', f.action);
    xhr.responseType = 'json';
    const conArchivos = total > 0;
    estadoSubida('subiendo', conArchivos ? 'Subiendo 0 % de ' + peso(total) + '…' : 'Guardando…');
    barra.style.width = '0%';
    xhr.upload.addEventListener('progress', (e) => {
      if (!e.lengthComputable || !conArchivos) return;
      const p = Math.min(100, Math.round(e.loaded * 100 / e.total));
      barra.style.width = p + '%';
      subidaTxt.textContent = p < 100 ? 'Subiendo ' + p + ' % · ' + peso(e.loaded) + ' de ' + peso(e.total) : 'Guardando…';
    });
    xhr.addEventListener('load', () => {
      const j = xhr.response;
      xhr = null;
      if (j && j.ok && j.url) { barra.style.width = '100%'; subidaTxt.textContent = 'Listo.'; window.location.href = j.url; return; }
      estadoSubida('error', (j && j.mensaje) || 'El servidor no pudo guardarlo. Vuelve a intentarlo.');
      btnReintentar.hidden = !!(j && j.mensaje);   // si el servidor dijo qué falta, se corrige y se publica otra vez
    });
    xhr.addEventListener('error', () => { xhr = null; estadoSubida('error', 'Se cortó la conexión mientras subía. Revisa tu internet y reintenta.'); });
    xhr.addEventListener('abort', () => { xhr = null; estadoSubida('', ''); });
    xhr.send(fd);
  };
  f.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;   // el asistente encontró algo sin completar
    e.preventDefault();
    enviar();
  });
  btnCancelar.addEventListener('click', () => { if (xhr) xhr.abort(); });
  btnReintentar.addEventListener('click', enviar);
})();
