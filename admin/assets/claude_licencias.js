/* Licencias de Claude (claude_licencias.php): abre los modales y dibuja el gráfico
   de la semana con ApexCharts (se carga solo si hay datos). */
(() => {
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-cl-abrir]');
    if (!b) return;
    const d = document.getElementById(b.getAttribute('data-cl-abrir'));
    if (d && !d.open) d.showModal();
  });

  const caja = document.querySelector('[data-cl-graf]');
  if (!caja) return;
  let series;
  try { series = JSON.parse(caja.getAttribute('data-cl-graf')) || []; } catch (err) { series = []; }
  if (!series.length) return;

  const token = (el, n, f) => (getComputedStyle(el).getPropertyValue(n) || '').trim() || f;
  const oscuro = () => document.documentElement.classList.contains('dark');
  const cargar = (src) => window.ApexCharts ? Promise.resolve() : new Promise((ok, mal) => {
    const s = document.createElement('script');
    s.src = src; s.onload = ok; s.onerror = mal;
    document.head.appendChild(s);
  });
  const DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
  const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  const fecha = (t) => { const d = new Date(t); return DIAS[d.getDay()] + ' ' + d.getDate() + ' ' + MESES[d.getMonth()] + ' · ' + d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };

  let grafico = null;
  const pintar = () => {
    const ink = token(caja, '--ink', '#1F2A37'), muted = token(caja, '--ink-muted', '#64748B'), line = token(caja, '--line', '#E2E8F0');
    const rojo = token(caja, '--col-crit-solid', '#D92D20');
    const ahora = Date.now();
    if (grafico) { try { grafico.destroy(); } catch (err) { /* ya no estaba */ } }
    caja.innerHTML = '';
    grafico = new ApexCharts(caja, {
      chart: { type: 'line', height: 300, fontFamily: token(document.body, '--font-sans', 'Inter, system-ui, sans-serif'), foreColor: muted,
        toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent', parentHeightOffset: 0,
        locales: [{ name: 'es', options: { months: ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
          shortMonths: MESES, days: ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'], shortDays: DIAS } }], defaultLocale: 'es',
        animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches, speed: 500 } },
      theme: { mode: oscuro() ? 'dark' : 'light' },
      series: series.map((s) => ({ name: s.name, data: s.data })),
      colors: series.map((s) => s.color),
      stroke: { width: 3, curve: 'smooth' },
      markers: { size: 0, hover: { size: 5 } },
      grid: { borderColor: line, strokeDashArray: 4, padding: { left: 6, right: 12 } },
      xaxis: { type: 'datetime', min: ahora - 7 * 86400000, max: ahora, tickAmount: 7,
        labels: { datetimeUTC: false, hideOverlappingLabels: true, formatter: (v, t) => { const d = new Date(t || +v); return DIAS[d.getDay()] + ' ' + d.getDate(); }, style: { colors: muted } },
        axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false } },
      yaxis: { min: 0, max: (m) => Math.max(100, Math.ceil(m / 10) * 10), tickAmount: 5, labels: { formatter: (v) => Math.round(v) + ' %', style: { colors: muted } } },
      annotations: { yaxis: [{ y: 100, borderColor: rojo, strokeDashArray: 5, label: { text: 'Límite', borderWidth: 0, style: { background: rojo, color: '#fff', fontWeight: 700 } } }] },
      legend: { position: 'top', horizontalAlign: 'left', fontWeight: 600, labels: { colors: ink }, markers: { size: 6 } },
      tooltip: { shared: true, x: { formatter: fecha }, y: { formatter: (v) => v == null ? '—' : Math.round(v) + ' % de la semana' } },
      noData: { text: 'Sin datos todavía' }
    });
    grafico.render();
  };

  cargar(caja.getAttribute('data-apex')).then(pintar).catch(() => {
    caja.innerHTML = '<p class="cl-sec__vacio">No se pudo cargar el gráfico. Recarga la página.</p>';
  });
  // Con el cambio de tema, se vuelve a dibujar con sus colores
  let eraOscuro = oscuro();
  new MutationObserver(() => { if (oscuro() !== eraOscuro && window.ApexCharts && grafico) { eraOscuro = oscuro(); pintar(); } })
    .observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
})();
