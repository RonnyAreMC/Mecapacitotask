/* Panel de gestión (gestion.php): gráficos de barras (tareas cumplidas y
   requerimientos) con ApexCharts, cargado solo si hay datos. */
(() => {
  const cajas = [...document.querySelectorAll('[data-gx-chart]')];
  if (!cajas.length) return;
  const token = (el, n, f) => (getComputedStyle(el).getPropertyValue(n) || '').trim() || f;
  const oscuro = () => document.documentElement.classList.contains('dark');
  const cargar = (src) => window.ApexCharts ? Promise.resolve() : new Promise((ok, mal) => {
    const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = mal; document.head.appendChild(s);
  });
  const vivos = [];
  const pintar = (caja) => {
    let d; try { d = JSON.parse(caja.getAttribute('data-gx-chart')); } catch (e) { return; }
    const datos = (d.datos || []).map(([x, y]) => ({ x, y }));
    if (!datos.length) return;
    const ink = token(caja, '--ink', '#1F2A37'), muted = token(caja, '--ink-muted', '#64748B'), line = token(caja, '--line', '#E2E8F0');
    const alto = Math.max(160, datos.length * 34 + 70);
    const ch = new ApexCharts(caja, {
      chart: { type: 'bar', height: alto, fontFamily: token(document.body, '--font-sans', 'Inter, system-ui, sans-serif'), foreColor: muted,
        toolbar: { show: false }, background: 'transparent', parentHeightOffset: 0,
        animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches, speed: 450 } },
      theme: { mode: oscuro() ? 'dark' : 'light' },
      series: [{ name: d.titulo || '', data: datos }],
      colors: [d.color || '#2970EB'],
      plotOptions: { bar: { horizontal: true, borderRadius: 6, borderRadiusApplication: 'end', barHeight: '62%', distributed: false } },
      dataLabels: { enabled: true, style: { colors: [ink], fontWeight: 700 }, offsetX: 14 },
      grid: { borderColor: line, strokeDashArray: 4, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
      xaxis: { tickAmount: Math.max(1, Math.min(6, Math.max(...datos.map((p) => p.y)))), labels: { formatter: (v) => String(Math.round(v)), style: { colors: muted } }, axisBorder: { show: false }, axisTicks: { show: false } },
      yaxis: { labels: { style: { colors: ink, fontWeight: 600 }, maxWidth: 180 } },
      title: { text: d.titulo || '', style: { fontSize: '13px', fontWeight: 700, color: ink } },
      tooltip: { y: { formatter: (v) => Math.round(v) } },
      legend: { show: false }
    });
    ch.render(); vivos.push([caja, ch]);
  };
  cargar(cajas[0].getAttribute('data-apex')).then(() => cajas.forEach(pintar)).catch(() => {});
  let eraOscuro = oscuro();
  new MutationObserver(() => {
    if (!window.ApexCharts || oscuro() === eraOscuro) return;
    eraOscuro = oscuro();
    vivos.forEach(([caja, ch]) => { try { ch.destroy(); } catch (e) {} });
    vivos.length = 0; cajas.forEach(pintar);
  }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
})();

/* Filas clickeables del panel de gestión y del ranking */
(() => {
  document.addEventListener('click', (e) => {
    if (e.target.closest('a, button, input, label')) return;
    const fila = e.target.closest('[data-href]');
    if (fila && document.querySelector('.gx')) location.href = fila.getAttribute('data-href');
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    const fila = e.target.closest?.('.gx-tr--click[data-href], .gx-rank__fila[data-href]');
    if (fila) location.href = fila.getAttribute('data-href');
  });
})();

/* Paginador de tablas/listas largas ([data-gx-paginar]) */
(() => {
  const svg = (p) => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="' + p + '"/></svg>';
  document.querySelectorAll('[data-gx-paginar]').forEach((cont) => {
    const por = Math.max(1, parseInt(cont.dataset.gxPaginar, 10) || 10);
    const filas = [...cont.children];
    if (filas.length <= por) return;
    const total = Math.ceil(filas.length / por);
    const nav = document.createElement('nav');
    nav.className = 'gx-pag';
    (cont.closest('.mc-table') || cont).after(nav);
    const ir = (p) => {
      p = Math.max(0, Math.min(total - 1, p));
      filas.forEach((f, i) => { f.hidden = i < p * por || i >= (p + 1) * por; });
      nav.innerHTML = '<span class="gx-pag__info">' + (p * por + 1) + '–' + Math.min(filas.length, (p + 1) * por) + ' de ' + filas.length + '</span>'
        + '<span class="gx-pag__btns">'
        + '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-p="' + (p - 1) + '"' + (p === 0 ? ' disabled' : '') + ' aria-label="Anterior">' + svg('M15 6l-6 6 6 6') + '</button>'
        + '<span class="gx-pag__pag">' + (p + 1) + ' / ' + total + '</span>'
        + '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-p="' + (p + 1) + '"' + (p === total - 1 ? ' disabled' : '') + ' aria-label="Siguiente">' + svg('M9 6l6 6-6 6') + '</button></span>';
    };
    nav.addEventListener('click', (e) => { const b = e.target.closest('[data-p]'); if (b && !b.disabled) ir(parseInt(b.dataset.p, 10)); });
    ir(0);
  });
})();
