/* =========================================================
   Año nuevo · año viejo, a la ecuatoriana. Lo carga UI::inicio solo entre
   las fechas de la temporada (Ajustes → Identidad).
     · Serpentinas bajo la cabecera y la cuenta regresiva a la medianoche.
     · «Recibe el año»: la cábala del color (cada quien el suyo, en este
       navegador) que tiñe el panel, el año viejo y las otras cábalas.
     · El monigote del año viejo: se quema con su testamento y fuegos.
     · Fuegos artificiales unos segundos al quemarlo y a la medianoche.
   Si algo falla aquí, la página sigue igual. Con «reducir movimiento» no hay
   llamas ni fuegos (anionuevo.css).
   ========================================================= */
(function () {
  'use strict';
  var html = document.documentElement;
  if (!html.classList.contains('is-anionuevo')) return;
  var ANIO = parseInt(html.getAttribute('data-an-anio'), 10) || (new Date().getFullYear() + 1);
  var VIEJO = ANIO - 1;
  var quieto = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var conFuegos = html.hasAttribute('data-an-fuegos');
  var conMonigote = html.hasAttribute('data-an-monigote');
  var conCabala = html.hasAttribute('data-an-cabala-on');
  var NS = 'http://www.w3.org/2000/svg';
  var uid = 0;
  function leer(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function guardar(k, v) { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* sin memoria: solo esta vez */ } }
  function aviso(m, tipo, desc) { if (window.MC && MC.toast) MC.toast(m, tipo || 'success', 6000, desc ? { desc: desc } : undefined); }

  /* ---------- Las cábalas ---------- */
  var COLORES = [
    { k: 'amarillo', nombre: 'Amarillo', m: '#F5C518', que: 'Dinero, abundancia y buena suerte' },
    { k: 'rojo', nombre: 'Rojo', m: '#E23B3B', que: 'Amor y pasión' },
    { k: 'verde', nombre: 'Verde', m: '#22A45D', que: 'Salud, esperanza y estabilidad' },
    { k: 'blanco', nombre: 'Blanco', m: '#F4F4F5', que: 'Paz, armonía y empezar de cero' },
    { k: 'rosado', nombre: 'Rosado', m: '#EC6FA8', que: 'Amor tierno y amistad' },
    { k: 'azul', nombre: 'Azul', m: '#2B76F7', que: 'Tranquilidad y calma' },
    { k: 'naranja', nombre: 'Naranja', m: '#F97316', que: 'Éxito y proyectos nuevos' },
    { k: 'dorado', nombre: 'Dorado', m: '#C9A227', que: 'Prosperidad y riqueza' }
  ];
  var CONSEJOS = [
    ['Las 12 uvas', 'Una por cada campanada de la medianoche, con un deseo cada una.'],
    ['Las maletas', 'Da la vuelta a la manzana con una maleta para viajar mucho este año.'],
    ['Las lentejas', 'Un puñado en el bolsillo o en la cena para que no falte nada.'],
    ['Plata en el zapato', 'Un billete o una moneda en el zapato derecho para recibir el año con plata.'],
    ['Saltar el año viejo', 'Saltar sobre las brasas del monigote deja atrás lo malo (con cuidado y lejos de los niños).'],
    ['El testamento', 'Antes de quemarlo se lee su testamento: lo que el año viejo le deja a cada quien.'],
    ['La viuda', 'Una moneda para la viuda del año viejo que pide caridad en la calle trae suerte.'],
    ['Con el pie derecho', 'Entra al año con el pie derecho y un abrazo a los tuyos.']
  ];
  var TESTAMENTO = [
    'A los programadores les dejo los merge conflicts del viernes en la tarde.',
    'A los analistas, las historias de usuario «igual que la otra, pero diferente».',
    'A los diseñadores, el «¿y si lo movemos un poquito a la izquierda?».',
    'A los PO, los requerimientos que eran «para ayer».',
    'A todos, las reuniones que pudieron ser un correo.',
    'Y me llevo los bugs de producción: los que alcancé a cargar.'
  ];
  var LLAVE_COLOR = 'an-cabala-' + ANIO;
  var LLAVE_QUEMADO = 'an-quemado-' + VIEJO;
  var LLAVE_FIESTA = 'an-fiesta-' + ANIO;
  function color(k) { for (var i = 0; i < COLORES.length; i++) if (COLORES[i].k === k) return COLORES[i]; return null; }
  function ponerColor(k) {
    if (k && color(k)) html.setAttribute('data-an-cabala', k); else html.removeAttribute('data-an-cabala');
  }
  if (conCabala) ponerColor(leer(LLAVE_COLOR));

  /* ---------- Dibujos ---------- */
  function icoFuego() {
    return '<svg xmlns="' + NS + '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g stroke-width="1.8" stroke-linecap="round">'
      + '<path d="M12 12V3" stroke="#FDE68A"/><path d="M12 12l6.4-6.4" stroke="#F87171"/><path d="M12 12h9" stroke="#4ADE80"/><path d="M12 12l6.4 6.4" stroke="#93C5FD"/>'
      + '<path d="M12 12v9" stroke="#FACC15"/><path d="M12 12l-6.4 6.4" stroke="#F9A8D4"/><path d="M12 12H3" stroke="#FDBA74"/><path d="M12 12L5.6 5.6" stroke="#C4B5FD"/></g>'
      + '<circle cx="12" cy="12" r="2.2" fill="#FEF3C7"/></svg>';
  }
  function icoLlama() {
    return '<svg xmlns="' + NS + '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2c.6 3.2-1.2 5-2.6 6.6C8 10.2 7 11.8 7 14a5 5 0 0 0 10 0c0-2.2-1.1-3.4-1.9-4.6-.3 1.4-1 2.3-2 2.8.4-3.6-.5-7.4-1.1-10.2z"/></svg>';
  }
  // El año viejo: sombrero, careta con bigote, camisa a cuadros rellena de aserrín, jean y su cartel
  function monigote(clase) {
    var id = 'anC' + (++uid);
    return '<svg xmlns="' + NS + '" class="' + (clase || 'an-mono') + '" viewBox="0 0 120 200" aria-hidden="true" focusable="false">'
      + '<defs><pattern id="' + id + '" width="10" height="10" patternUnits="userSpaceOnUse"><rect width="10" height="10" fill="#DC2626"/>'
      + '<path d="M0 5h10M5 0v10" stroke="#FCA5A5" stroke-width="2.2"/></pattern></defs>'
      + '<path d="M45 126 41 182h16l3-48z" fill="#1E40AF"/><path d="M75 126l4 56H63l-3-48z" fill="#1D4ED8"/>'
      + '<ellipse cx="47" cy="186" rx="11.5" ry="6" fill="#1F2937"/><ellipse cx="73" cy="186" rx="11.5" ry="6" fill="#1F2937"/>'
      + '<path d="M34 82l-16 37 8 5 14-27z" fill="url(#' + id + ')"/><path d="M86 82l16 37-8 5-14-27z" fill="url(#' + id + ')"/>'
      + '<path d="M16 126l-4 5M20 128l-2 6M24 127l2 6M96 127l-2 6M100 128l2 6M104 126l4 5" stroke="#EAB308" stroke-width="1.6" stroke-linecap="round"/>'
      + '<circle cx="21" cy="123" r="6" fill="#FDE68A"/><circle cx="99" cy="123" r="6" fill="#FDE68A"/>'
      + '<path d="M34 80q26-10 52 0l4 52q-30 9-60 0z" fill="url(#' + id + ')"/>'
      + '<g transform="rotate(-6 60 106)"><rect x="39" y="96" width="42" height="21" rx="2" fill="#FFF7ED" stroke="#92400E" stroke-width="1"/>'
      + '<text x="60" y="111" text-anchor="middle" font-size="12" font-weight="800" fill="#7C2D12" font-family="system-ui,Segoe UI,sans-serif">' + VIEJO + '</text></g>'
      + '<circle cx="60" cy="56" r="20" fill="#F5D0A9" stroke="#C08457" stroke-width="1"/>'
      + '<ellipse cx="53" cy="52" rx="2.6" ry="3.4" fill="#111827"/><ellipse cx="67" cy="52" rx="2.6" ry="3.4" fill="#111827"/>'
      + '<circle cx="48" cy="61" r="3.6" fill="#F87171" opacity=".55"/><circle cx="72" cy="61" r="3.6" fill="#F87171" opacity=".55"/>'
      + '<path d="M47 63q7-6 13-1 6-5 13 1-7 4-13 2-6 2-13-2z" fill="#111827"/>'
      + '<path d="M54 68q6 4 12 0" stroke="#7F1D1D" stroke-width="1.6" fill="none" stroke-linecap="round"/>'
      + '<ellipse cx="60" cy="38" rx="32" ry="7" fill="#A16207"/><path d="M44 38q1-18 16-20 15 2 16 20z" fill="#CA8A04"/>'
      + '<path d="M44.6 33h30.8" stroke="#1F2937" stroke-width="3"/></svg>';
  }
  function llamas() {
    return '<svg xmlns="' + NS + '" class="an-llamas" viewBox="0 0 120 200" preserveAspectRatio="none" aria-hidden="true" focusable="false">'
      + '<path class="an-llama" d="M14 200C4 160 30 138 26 106c20 20 16 42 26 52 3-30 15-52 9-82 28 32 34 78 22 124z" fill="#F97316"/>'
      + '<path class="an-llama" d="M40 200c-8-30 10-52 7-74 15 16 11 36 19 42 4-22 13-34 11-56 20 32 22 64 15 88z" fill="#FACC15" opacity=".92"/>'
      + '<path class="an-llama" d="M58 200c-10-20 2-34 0-52 13 16 10 32 17 34 4-10 8-18 8-28 13 22 10 36 5 46z" fill="#EF4444" opacity=".85"/></svg>';
  }

  /* ---------- Serpentinas y papel picado bajo la cabecera ---------- */
  var PICADO = ['#F5C518', '#E23B3B', '#22A45D', '#2B76F7', '#EC6FA8', '#F97316', '#C9A227', '#8B5CF6'];
  function serpentinas() {
    var cab = document.getElementById('ds-topbar');
    if (!cab) return;
    var caja = cab.querySelector('.an-serpentinas');
    if (!caja) {
      caja = document.createElement('div');
      caja.className = 'an-serpentinas';
      caja.setAttribute('aria-hidden', 'true');
      cab.appendChild(caja);
    }
    var ancho = Math.max(200, Math.round(cab.getBoundingClientRect().width));
    var trozos = '';
    for (var x = 8, i = 0; x < ancho; x += 22 + ((i * 7) % 13), i++) {
      var c = PICADO[i % PICADO.length], y = 3 + ((i * 5) % 11), r = ((i * 37) % 70) - 35;
      if (i % 5 === 2) {   // una serpentina en rulo
        trozos += '<path d="M' + x + ' ' + y + 'q4-5 8 0t8 0" fill="none" stroke="' + c + '" stroke-width="1.8" stroke-linecap="round"/>';
      } else if (i % 3 === 0) {
        trozos += '<circle cx="' + x + '" cy="' + (y + 2) + '" r="2" fill="' + c + '"/>';
      } else {
        trozos += '<rect x="' + x + '" y="' + y + '" width="6" height="3" rx=".6" fill="' + c + '" transform="rotate(' + r + ' ' + (x + 3) + ' ' + (y + 1.5) + ')"/>';
      }
    }
    caja.innerHTML = '<svg xmlns="' + NS + '" width="' + ancho + '" height="20" viewBox="0 0 ' + ancho + ' 20" focusable="false">' + trozos + '</svg>';
  }

  /* ---------- La cuenta regresiva ---------- */
  var MEDIANOCHE = new Date(ANIO, 0, 1, 0, 0, 0).getTime();
  function dos(n) { return (n < 10 ? '0' : '') + n; }
  function cuenta() {
    var falta = MEDIANOCHE - Date.now();
    if (falta <= 0) return { txt: '¡Feliz ' + ANIO + '!', n: '', vivo: false };
    var hoy = new Date(); hoy.setHours(0, 0, 0, 0);
    var dias = Math.round((new Date(ANIO, 0, 1).getTime() - hoy.getTime()) / 86400000);
    if (dias >= 2) return { txt: 'Faltan ', n: dias + ' días', resto: ' para el ' + ANIO, vivo: false };
    var s = Math.floor(falta / 1000);
    return { txt: 'El ' + ANIO + ' en ', n: dos(Math.floor(s / 3600)) + ':' + dos(Math.floor(s / 60) % 60) + ':' + dos(s % 60), vivo: true };
  }
  var chip = null;
  function pintarCuenta() {
    if (!chip) return;
    var c = cuenta();
    chip.querySelector('.an-cuenta__t').innerHTML = c.txt + (c.n ? '<b class="an-cuenta__n">' + c.n + '</b>' : '') + (c.resto || '');
    chip.setAttribute('aria-label', (c.txt + (c.n || '') + (c.resto || '')).trim() + '. Abre las cábalas para recibir el año');
    clearTimeout(pintarCuenta.t);
    pintarCuenta.t = setTimeout(pintarCuenta, c.vivo ? 1000 : 60000);
  }
  function ponerCuenta() {
    var fila = document.querySelector('#ds-topbar .ds-enc__fila');
    if (!fila) return;
    chip = document.createElement('button');
    chip.type = 'button';
    chip.className = 'an-cuenta';
    chip.setAttribute('data-ds-tip', 'Las cábalas para recibir el ' + ANIO);
    chip.innerHTML = icoFuego() + '<span class="an-cuenta__t"></span>' + (conCabala ? '<span class="an-cuenta__punto" aria-hidden="true"></span>' : '');
    chip.addEventListener('click', abrirCabalas);
    fila.insertBefore(chip, fila.firstChild);
    pintarCuenta();
  }

  /* ---------- «Recibe el año»: la cábala del color, el año viejo y las otras cábalas ---------- */
  var dlg = null;
  function abrirCabalas() {
    if (!dlg) {
      dlg = document.createElement('dialog');
      dlg.className = 'ds-modal an-dlg';
      dlg.id = 'an-dlg';
      dlg.setAttribute('aria-labelledby', 'an-dlg-t');
      var cuerpo = '';
      if (conCabala) {
        cuerpo += '<h3 class="an-sec-t">¿Con qué color recibes el ' + ANIO + '?</h3>'
          + '<p class="an-sec-d">Como la ropa interior de la medianoche: el panel se tiñe de ese color, solo para ti y en este navegador.</p><div class="an-colores">';
        COLORES.forEach(function (c) {
          cuerpo += '<button type="button" class="an-color" data-an-color="' + c.k + '" style="--m:' + c.m + '" aria-pressed="false">'
            + '<span class="an-color__m" aria-hidden="true"></span><span><b>' + c.nombre + '</b><small>' + c.que + '</small></span></button>';
        });
        cuerpo += '</div>';
      }
      if (conMonigote) {
        cuerpo += '<h3 class="an-sec-t">El año viejo</h3><div class="an-quemar">' + monigote('') + '<div>'
          + '<p data-an-quemado-txt>Hecho de ropa vieja y aserrín, con su careta y su cartel. Se quema a la medianoche para dejar atrás lo malo del ' + VIEJO + '.</p>'
          + '<button type="button" class="mc-btn mc-btn--primary mc-btn--sm" data-an-quemar>' + icoLlama() + '<span class="mc-btn__label">Quemar el año viejo</span></button></div></div>';
      }
      cuerpo += '<h3 class="an-sec-t">Otras cábalas</h3><ul class="an-consejos">';
      CONSEJOS.forEach(function (c) { cuerpo += '<li><b>' + c[0] + '</b>' + c[1] + '</li>'; });
      cuerpo += '</ul>';
      dlg.innerHTML = '<div class="ds"><header class="ds-modal__head"><span class="mc-tile mc-tile--sm mc-tile--amarillo" aria-hidden="true">' + icoFuego() + '</span>'
        + '<div><h2 class="ds-modal__title" id="an-dlg-t">Recibe el ' + ANIO + '</h2><p class="ds-modal__sub">Las cábalas de siempre, a la ecuatoriana.</p></div>'
        + '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-an-cerrar aria-label="Cerrar"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></header>'
        + '<div class="ds-modal__body">' + cuerpo + '</div>'
        + '<footer class="ds-modal__foot"><button type="button" class="mc-btn mc-btn--primary mc-btn--md" data-an-cerrar><span class="mc-btn__label">Listo</span></button></footer></div>';
      document.body.appendChild(dlg);
      dlg.addEventListener('click', function (e) {
        if (e.target === dlg || e.target.closest('[data-an-cerrar]')) { dlg.close(); return; }
        var b = e.target.closest('[data-an-color]');
        if (b) {
          var k = b.getAttribute('data-an-color');
          var ya = leer(LLAVE_COLOR) === k;
          guardar(LLAVE_COLOR, ya ? null : k);
          ponerColor(ya ? '' : k);
          marcarColores();
          var c = color(k);
          if (!ya && c) aviso('Recibes el ' + ANIO + ' en ' + c.nombre.toLowerCase(), 'success', c.que + '. El panel ya lleva tu color.');
          return;
        }
        if (e.target.closest('[data-an-quemar]')) quemar();
      });
    }
    marcarColores();
    var q = dlg.querySelector('[data-an-quemado-txt]');
    if (q && leer(LLAVE_QUEMADO)) {
      q.textContent = 'Ya quemaste el año viejo ' + VIEJO + '. Si quieres, quémalo otra vez.';
      dlg.querySelector('[data-an-quemar] .mc-btn__label').textContent = 'Quemarlo otra vez';
    }
    dlg.showModal();
  }
  function marcarColores() {
    if (!dlg) return;
    var actual = leer(LLAVE_COLOR);
    dlg.querySelectorAll('[data-an-color]').forEach(function (b) {
      var on = b.getAttribute('data-an-color') === actual;
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  /* ---------- El monigote en su esquina y su quema ---------- */
  var esquina = null;
  function ponerMonigote() {
    if (!conMonigote || leer(LLAVE_QUEMADO)) return;
    esquina = document.createElement('button');
    esquina.type = 'button';
    esquina.className = 'an-monigote';
    esquina.setAttribute('aria-label', 'Quemar el año viejo ' + VIEJO);
    esquina.setAttribute('data-ds-tip', '¡Quema el año viejo ' + VIEJO + '!');
    esquina.innerHTML = monigote('');
    esquina.addEventListener('click', quemar);
    document.body.appendChild(esquina);
  }
  function quemar() {
    if (dlg && dlg.open) dlg.close();
    if (document.querySelector('.an-quema')) return;
    var capa = document.createElement('div');
    capa.className = 'an-quema';
    capa.setAttribute('role', 'dialog');
    capa.setAttribute('aria-modal', 'true');
    capa.setAttribute('aria-label', 'La quema del año viejo ' + VIEJO);
    var lineas = TESTAMENTO.map(function (t) { return '<li>' + t + '</li>'; }).join('');
    capa.innerHTML = '<div class="an-quema__escena"><div class="an-quema__mono">' + monigote('an-mono') + llamas() + '</div>'
      + '<div class="an-quema__txt"><h2>Testamento del año viejo ' + VIEJO + '</h2><ol class="an-testamento">' + lineas + '</ol>'
      + '<p class="an-feliz">¡Feliz ' + ANIO + '!</p></div></div>'
      + '<button type="button" class="mc-btn mc-btn--ghost mc-btn--md an-quema__cerrar" style="color:#fff"><span class="mc-btn__label">Cerrar</span></button>';
    document.body.appendChild(capa);
    var cerrarBtn = capa.querySelector('.an-quema__cerrar');
    var relojes = [];
    function cerrar() { relojes.forEach(clearTimeout); capa.remove(); document.removeEventListener('keydown', tecla); }
    function tecla(e) { if (e.key === 'Escape') cerrar(); }
    cerrarBtn.addEventListener('click', cerrar);
    document.addEventListener('keydown', tecla);
    cerrarBtn.focus();
    guardar(LLAVE_QUEMADO, '1');
    if (esquina) { esquina.remove(); esquina = null; }
    var items = capa.querySelectorAll('.an-testamento li');
    if (quieto) {
      capa.classList.add('is-ardiendo', 'is-ceniza', 'is-feliz');
      items.forEach(function (li) { li.classList.add('is-v'); });
      return;
    }
    relojes.push(setTimeout(function () { capa.classList.add('is-ardiendo'); }, 350));
    items.forEach(function (li, i) { relojes.push(setTimeout(function () { li.classList.add('is-v'); }, 600 + i * 650)); });
    relojes.push(setTimeout(function () { capa.classList.add('is-ceniza'); }, 600 + items.length * 650 + 300));
    relojes.push(setTimeout(function () { capa.classList.add('is-feliz'); fuegos(6500); }, 600 + items.length * 650 + 800));
  }

  /* ---------- Fuegos artificiales (unos segundos; nunca en bucle) ---------- */
  var FUEGO = ['#FDE68A', '#F5C518', '#F87171', '#4ADE80', '#60A5FA', '#F9A8D4', '#FDBA74', '#FFFFFF', '#C4B5FD'];
  function fuegos(ms) {
    if (quieto || !conFuegos || !window.requestAnimationFrame) return;
    var cv = document.createElement('canvas');
    cv.className = 'an-fuegos';
    cv.setAttribute('aria-hidden', 'true');
    document.body.appendChild(cv);
    var ctx = cv.getContext('2d');
    if (!ctx) { cv.remove(); return; }
    var dpr = Math.min(2, window.devicePixelRatio || 1);
    function tam() { cv.width = innerWidth * dpr; cv.height = innerHeight * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0); }
    tam();
    window.addEventListener('resize', tam);
    var cohetes = [], chispas = [], fin = performance.now() + ms, prox = 0;
    function lanzar() {
      cohetes.push({ x: innerWidth * (0.12 + Math.random() * 0.76), y: innerHeight + 4, vx: (Math.random() - 0.5) * 1.4,
        vy: -(Math.sqrt(innerHeight) * (0.34 + Math.random() * 0.12)), alto: innerHeight * (0.12 + Math.random() * 0.36), c: FUEGO[(Math.random() * FUEGO.length) | 0] });
    }
    function estallar(c) {
      var n = 56 + ((Math.random() * 44) | 0), fuerza = 2 + Math.random() * 2.4;
      for (var i = 0; i < n; i++) {
        var a = Math.PI * 2 * i / n + Math.random() * 0.1, v = fuerza * (0.55 + Math.random() * 0.45);
        chispas.push({ x: c.x, y: c.y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, vida: 1, c: Math.random() < 0.22 ? '#FFFFFF' : c.c });
      }
    }
    function paso(t) {
      ctx.clearRect(0, 0, innerWidth, innerHeight);
      if (t < fin && t > prox) { lanzar(); prox = t + 240 + Math.random() * 360; }
      ctx.lineCap = 'round';
      cohetes = cohetes.filter(function (c) {
        var px = c.x, py = c.y;
        c.x += c.vx; c.y += c.vy; c.vy += 0.06;
        ctx.globalAlpha = 0.9; ctx.strokeStyle = c.c; ctx.lineWidth = 2.2;
        ctx.beginPath(); ctx.moveTo(px - c.vx * 3, py - c.vy * 3); ctx.lineTo(c.x, c.y); ctx.stroke();
        if (c.y <= c.alto || c.vy >= -0.4) { estallar(c); return false; }
        return true;
      });
      chispas = chispas.filter(function (p) {
        var px = p.x, py = p.y;
        p.x += p.vx; p.y += p.vy; p.vy += 0.045; p.vx *= 0.985; p.vy *= 0.985; p.vida -= 0.0125;
        if (p.vida <= 0) return false;
        ctx.globalAlpha = Math.max(0, p.vida); ctx.strokeStyle = p.c; ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(px - p.vx * 2, py - p.vy * 2); ctx.lineTo(p.x, p.y); ctx.stroke();
        return true;
      });
      ctx.globalAlpha = 1;
      if (t < fin || cohetes.length || chispas.length) requestAnimationFrame(paso);
      else { window.removeEventListener('resize', tam); cv.remove(); }
    }
    requestAnimationFrame(paso);
  }

  /* ---------- La medianoche: fuegos y «¡Feliz año!» (si el panel está abierto), y la primera vez del año ---------- */
  function medianoche() {
    var falta = MEDIANOCHE - Date.now();
    if (falta > 0 && falta < 86400000) {
      setTimeout(function () {
        guardar(LLAVE_FIESTA, '1');
        pintarCuenta();
        aviso('¡Feliz ' + ANIO + '!', 'success', 'Que este año venga con todo lo que pediste en tus cábalas.');
        fuegos(9000);
      }, falta + 200);
    } else if (falta <= 0 && !leer(LLAVE_FIESTA)) {
      guardar(LLAVE_FIESTA, '1');
      setTimeout(function () { aviso('¡Feliz ' + ANIO + '!', 'success', 'Que este año venga con todo lo que pediste en tus cábalas.'); fuegos(4500); }, 900);
    }
  }

  function arrancar() {
    try { serpentinas(); } catch (e) { /* sin serpentinas */ }
    try { ponerCuenta(); } catch (e) { /* sin cuenta */ }
    try { ponerMonigote(); } catch (e) { /* sin monigote */ }
    try { medianoche(); } catch (e) { /* sin fiesta */ }
    var t;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { try { serpentinas(); } catch (e) { /* nada */ } }, 200); });
    // Para probar o para la presentación: el panel expone la quema y los fuegos
    window.AnioNuevo = { quemar: quemar, fuegos: function (ms) { fuegos(ms || 5000); }, cabalas: abrirCabalas };
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arrancar); else arrancar();
})();
