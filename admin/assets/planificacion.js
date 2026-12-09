/* =========================================================
   Planificación estratégica (planificacion.php): los modales de «Agregar o
   editar pendiente» y de «Armar con la IA» (la fuente, las notas y la espera).
   Se carga con defer: ya están MC (admin.js) y DS (ds.js).
   ========================================================= */
(() => {
  if (!document.querySelector('[data-pe-pagina]')) return;
  const refrescar = (sel) => { if (window.DS && DS.refrescar) DS.refrescar(sel); };

  /* ---------- Agregar o editar un pendiente ---------- */
  const dlgItem = document.getElementById('dlg-pe-item');
  if (dlgItem) {
    const f = dlgItem.querySelector('form');
    const campo = (n) => f.querySelector('[name="' + n + '"]');
    const abrir = (it) => {
      f.reset();
      campo('item').value = it ? it.item : '';
      dlgItem.querySelector('[data-pe-item-t]').textContent = it ? 'Editar pendiente' : 'Agregar pendiente';
      campo('texto').value = it ? it.texto : '';
      campo('enlace').value = it ? it.enlace : '';
      campo('nota').value = it ? it.nota : '';
      [['responsable', it ? String(it.responsable || '') : ''], ['dia', it ? it.dia : ''], ['proyecto_id', it ? String(it.proyecto_id || '') : '']].forEach(([n, v]) => {
        const s = campo(n);
        s.value = v === '0' ? '' : v;
        refrescar(s);
      });
      dlgItem.showModal();
      campo('texto').focus();
    };
    document.addEventListener('click', (e) => {
      if (e.target.closest('[data-pe-nuevo]')) { e.preventDefault(); abrir(null); return; }
      const b = e.target.closest('[data-pe-editar]');
      if (b) { e.preventDefault(); abrir(JSON.parse(b.dataset.peEditar)); }
    });
  }

  /* ---------- Armar con la IA ---------- */
  const dlgIa = document.getElementById('dlg-pe-ia');
  if (dlgIa) {
    const f = dlgIa.querySelector('form');
    const notas = f.querySelector('[data-pe-notas]');
    const txtNotas = f.querySelector('[name="notas"]');
    const ok = f.querySelector('[data-pe-ia-ok]');
    const okTxt = ok.querySelector('.mc-btn__label');
    const sinc = () => {
      const fuente = (f.querySelector('[name="fuente"]:checked') || {}).value || 'notas';
      notas.hidden = fuente !== 'notas';
      txtNotas.required = fuente === 'notas';
      f.querySelectorAll('.pe-fuente').forEach((l) => l.classList.toggle('is-on', l.querySelector('input').checked));
    };
    f.addEventListener('change', (e) => { if (e.target.name === 'fuente') sinc(); });
    document.addEventListener('click', (e) => {
      const b = e.target.closest('[data-pe-ia]');
      if (!b || b.disabled) return;
      e.preventDefault();
      const quiere = b.dataset.peIa;
      const radio = f.querySelector('[name="fuente"][value="' + quiere + '"]:not(:disabled)') || f.querySelector('[name="fuente"][value="notas"]');
      radio.checked = true;
      sinc();
      ok.disabled = false;
      okTxt.textContent = 'Armar con la IA';
      dlgIa.showModal();
      if (radio.value === 'notas') txtNotas.focus();
    });
    // La IA tarda: el botón lo dice y no se envía dos veces
    f.addEventListener('submit', (e) => {
      if (ok.disabled) { e.preventDefault(); return; }
      ok.disabled = true;
      okTxt.textContent = 'Armando la semana… (hasta un minuto)';
    });
    sinc();
  }
})();
