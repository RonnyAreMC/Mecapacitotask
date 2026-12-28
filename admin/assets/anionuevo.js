/* =========================================================
   Año nuevo · año viejo, a la ecuatoriana. Lo carga UI::inicio solo entre
   las fechas de la temporada (Ajustes → Identidad).
     · Serpentinas bajo la cabecera y la cuenta regresiva a la medianoche.
     · «Recibe el año»: la cábala del color (cada quien el suyo, en este
       navegador) que tiñe el panel, el año viejo y las otras cábalas.
     · El año viejo en 3D (anionuevo/monigote3d.js, se carga al abrirlo): uno
       solo para todos, con la tabla de quién le ha pegado más; se le prende
       fuego, lee su testamento y queda en ceniza. Sin WebGL, la quema en 2D.
     · Globos «2027» junto al título, diadema «2027» en el logo del menú,
       gorrito de fiesta en tu foto y una mini
       pirotecnia detrás de los íconos del menú.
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
  var conPiro = html.hasAttribute('data-an-pirotecnia');
  // Los archivos de la temporada van junto a este (assets/anionuevo/…)
  var YO = document.currentScript;
  var BASE = YO && YO.src ? YO.src.replace(/[?#].*$/, '').replace(/[^/]*$/, '') : 'assets/';
  // Con su fecha en la URL: el servidor deja el JS en caché un año, y sin esto
  // el navegador seguía abriendo el monigote viejo después de cada subida
  var versionDe = function (clave) {
    var v = YO && YO.getAttribute('data-' + clave);
    if (v) return '?v=' + encodeURIComponent(v);
    var m = YO && YO.src ? YO.src.match(/[?&]v=([^&#]+)/) : null;
    return m ? '?v=' + m[1] : '';
  };
  var FOTO = BASE + 'anionuevo/monigote.png' + versionDe('vfoto');
  var MONIGOTE_3D = BASE + 'anionuevo/monigote3d.js' + versionDe('v3d');
  var NS = 'http://www.w3.org/2000/svg';
  var uid = 0;
  function leer(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function guardar(k, v) { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* sin memoria: solo esta vez */ } }
  function aviso(m, tipo, desc) { if (window.MC && MC.toast) MC.toast(m, tipo || 'success', 6000, desc ? { desc: desc } : undefined); }

  /* ---------- Las cábalas ---------- */
  // En clave de panel: lo que trae cada color para quien hace procesos y desarrollo
  var COLORES = [
    { k: 'amarillo', nombre: 'Amarillo', m: '#F5C518', que: 'Requerimientos a montón. Eso sí, con criterios de aceptación (eso dicen).' },
    { k: 'rojo', nombre: 'Rojo', m: '#E23B3B', que: 'Que sea el único rojo que veas: cero pipelines fallando el viernes a las 5.' },
    { k: 'verde', nombre: 'Verde', m: '#22A45D', que: 'Todo pasa a la primera. Sí, hasta el pipeline.' },
    { k: 'blanco', nombre: 'Blanco', m: '#F4F4F5', que: 'Borrón y cuenta nueva. La deuda técnica se queda en el ' + VIEJO + ' (ojalá).' },
    { k: 'rosado', nombre: 'Rosado', m: '#EC6FA8', que: 'Code reviews con cariño: un «se ve bien» y aprobado de una.' },
    { k: 'azul', nombre: 'Azul', m: '#2B76F7', que: 'Despliegues de las 10:00 sin sudar frío, y reuniones que terminan a la hora.' },
    { k: 'naranja', nombre: 'Naranja', m: '#F97316', que: 'Proyectos nuevos con historias claras desde el primer día. Soñar no cuesta nada.' },
    { k: 'morado', nombre: 'Morado', m: '#8B5CF6', que: 'Diseños aprobados a la primera. Sin «muévelo un poquito a la izquierda».' },
    { k: 'dorado', nombre: 'Dorado', m: '#C9A227', que: 'Commits que da gusto leer. Nada de «arreglos varios».' }
  ];
  var CONSEJOS = [
    ['Las 12 uvas', 'Un deseo por campanada. No gastes uno en «que no se caiga producción»… o mejor sí.'],
    ['Bandeja en cero', 'Cierra lo pendiente antes de las 12: lo que pase al ' + ANIO + ' te persigue hasta febrero.'],
    ['Push antes de las 12', 'Arrancar el año con cambios sin subir es de mala suerte. Y de mala práctica.'],
    ['La maleta', 'Da la vuelta a la manzana con la maleta para viajar. Si llevas la laptop, el viaje es a producción.'],
    ['Saltar el año viejo', 'Sáltalo y deja atrás los bugs, los merge conflicts y ese requerimiento que nunca se cerró.'],
    ['El testamento', 'Antes de quemarlo se lee lo que el año viejo le deja a cada equipo. Spoiler: hay merge conflicts.'],
    ['Las lentejas', 'Un puñado en el bolsillo para que no falte nada. Trabajo seguro que no.'],
    ['Con el pie derecho', 'El primer commit del año, con un mensaje decente. Nada de «cambios varios».']
  ];
  var TESTAMENTO = [
    'A los programadores: los merge conflicts del viernes a las 5.',
    'A los analistas: la historia de usuario «igual que la otra, pero diferente».',
    'A los diseñadores: el «¿y si lo movemos un poquito a la izquierda?».',
    'A los PO: los requerimientos que eran para ayer.',
    'A todos: la reunión que pudo ser un correo.',
    'Y me llevo los bugs de producción… los que alcancé a cargar.'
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
  function icoPuno() {
    return '<svg xmlns="' + NS + '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M7 7.5a1.5 1.5 0 0 1 3 0V9h.5V6.5a1.5 1.5 0 0 1 3 0V9h.5V7a1.5 1.5 0 0 1 3 0v2.2a1.5 1.5 0 0 1 3 .3V14a7 7 0 0 1-7 7h-1a6 6 0 0 1-6-6v-2.5A1.5 1.5 0 0 1 7 11z"/></svg>';
  }
  // La foto del año viejo en 3D (si no carga, el dibujo de siempre)
  function foto(ancho, alto) {
    return '<img class="an-foto" src="' + FOTO + '" alt="" width="' + ancho + '" height="' + alto + '" decoding="async">';
  }
  function siFallaLaFoto(caja) {
    var img = caja.querySelector('img.an-foto');
    if (img) img.addEventListener('error', function () { img.outerHTML = monigote(''); });
  }
  // El año viejo (dibujo, para cuando no hay 3D): sombrero, careta con bigote, camisa a cuadros rellena de aserrín, jean y su cartel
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
    var mio = color(html.getAttribute('data-an-cabala') || '');
    for (var x = 8, i = 0; x < ancho; x += 22 + ((i * 7) % 13), i++) {
      // Con color elegido, uno de cada dos trozos es de ese color
      var c = mio && i % 2 === 0 ? (mio.k === 'blanco' ? '#CBD5E1' : mio.m) : PICADO[i % PICADO.length], y = 3 + ((i * 5) % 11), r = ((i * 37) % 70) - 35;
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
          + '<p class="an-sec-d">Como la ropa interior de la medianoche, pero para el panel: se viste de ese color, solo para ti y en este navegador.</p><div class="an-colores">';
        COLORES.forEach(function (c) {
          cuerpo += '<button type="button" class="an-color" data-an-color="' + c.k + '" style="--m:' + c.m + '" aria-pressed="false">'
            + '<span class="an-color__m" aria-hidden="true"></span><span><b>' + c.nombre + '</b><small>' + c.que + '</small></span></button>';
        });
        cuerpo += '</div>';
      }
      if (conMonigote) {
        cuerpo += '<h3 class="an-sec-t">El año viejo</h3><div class="an-quemar">' + foto(64, 100) + '<div>'
          + '<p>Es uno solo para todo el equipo: cada quien le mete sus golpes y hay una tabla de quién le ha pegado más. Cuando quieras, préndele fuego y lee su testamento.</p>'
          + '<button type="button" class="mc-btn mc-btn--primary mc-btn--sm" data-an-quemar>' + icoPuno() + '<span class="mc-btn__label">Ir al año viejo</span></button></div></div>';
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
      siFallaLaFoto(dlg);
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
          try { serpentinas(); } catch (er) { /* sin serpentinas */ }
          return;
        }
        if (e.target.closest('[data-an-quemar]')) abrirViejo();
      });
    }
    marcarColores();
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

  /* ---------- El monigote en su esquina: abre el año viejo en 3D ---------- */
  var esquina = null;
  function ponerMonigote() {
    if (!conMonigote) return;
    esquina = document.createElement('button');
    esquina.type = 'button';
    esquina.className = 'an-monigote';
    esquina.setAttribute('aria-label', 'El año viejo ' + VIEJO + ': pégale o préndele fuego');
    esquina.setAttribute('data-ds-tip', 'El año viejo ' + VIEJO + ': métele tus golpes');
    esquina.innerHTML = foto(72, 112);
    siFallaLaFoto(esquina);
    esquina.addEventListener('click', abrirViejo);
    document.body.appendChild(esquina);
  }
  var abierto = false;
  function abrirViejo() {
    if (dlg && dlg.open) dlg.close();
    if (abierto) return;
    abierto = true;
    import(MONIGOTE_3D).then(function (m) {
      m.abrir({
        anio: ANIO, testamento: TESTAMENTO,
        // El rótulo de la ciudad: el logo y el nombre del panel
        logo: (document.querySelector('.sidebar .sidebar-logo') || {}).src || '',
        marca: ((document.querySelector('.sidebar .sidebar-brand strong') || {}).textContent || 'InnoTech').trim(),
        fuegos: function (ms) { fuegos(ms); },
        alQuemar: function () { guardar(LLAVE_QUEMADO, '1'); },
        alCerrar: function () { abierto = false; if (esquina) esquina.focus(); }
      });
    }).catch(function () { abierto = false; quemar(); });   // sin WebGL: la quema de siempre
  }
  // La quema en 2D (sin WebGL o si el 3D no carga)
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

  /* ---------- Globos metálicos «2027» junto al título ---------- */
  function globos() {
    var h1 = document.querySelector('.page-title') || document.querySelector('.proyecto-hero h1, main h1, .bl-hu__h, .ru-cab h1');
    if (!h1 || h1.querySelector('.an-globos') || h1.closest('dialog, .sidebar, #ds-topbar')) return;
    var id = 'anB' + (++uid);
    var digitos = String(ANIO).split('');
    var g = '', giro = [-7, 4, -3, 8, -5, 6];
    digitos.forEach(function (d, i) {
      var x = 13 + i * 25, y = 34 + (i % 2 ? -3 : 2);
      g += '<path d="M' + x + ' ' + (y + 4) + 'q' + (i % 2 ? 4 : -4) + ' 9 0 16t' + (i % 2 ? 2 : -2) + ' 12" fill="none" stroke="#A8A29E" stroke-width=".9"/>'
        + '<text x="' + x + '" y="' + y + '" transform="rotate(' + giro[i % giro.length] + ' ' + x + ' ' + (y - 13) + ')" text-anchor="middle" fill="url(#' + id + ')"'
        + ' stroke="var(--an-t, #8A6D12)" stroke-width="1.2" paint-order="stroke" font-size="38" font-weight="900" font-family="Arial Rounded MT Bold, Nunito, Segoe UI, system-ui, sans-serif">' + d + '</text>';
    });
    var caja = document.createElement('span');
    caja.className = 'an-globos';
    caja.setAttribute('aria-hidden', 'true');
    caja.innerHTML = '<svg xmlns="' + NS + '" viewBox="0 0 ' + (digitos.length * 25 + 2) + ' 62" focusable="false"><defs>'
      + '<linearGradient id="' + id + '" x1="0" y1="0" x2=".7" y2="1">'
      + '<stop offset="0" style="stop-color:#FFFBEB"/><stop offset=".3" style="stop-color:var(--an-c)"/>'
      + '<stop offset=".52" style="stop-color:color-mix(in srgb, var(--an-c) 45%, #fff)"/><stop offset=".75" style="stop-color:var(--an-c)"/>'
      + '<stop offset="1" style="stop-color:color-mix(in srgb, var(--an-c) 62%, #000)"/></linearGradient></defs>' + g + '</svg>';
    h1.appendChild(caja);
  }

  /* ---------- El gorrito de fiesta en tu foto ---------- */
  function gorro() {
    var b = document.querySelector('.ds-cuenta__btn');
    if (!b || b.querySelector('.an-gorro')) return;
    var id = 'anG' + (++uid);
    var s = document.createElement('span');
    s.className = 'an-gorro';
    s.setAttribute('aria-hidden', 'true');
    s.innerHTML = '<svg xmlns="' + NS + '" viewBox="0 0 22 28" focusable="false"><defs><clipPath id="' + id + '"><path d="M11 4 20 25H2z"/></clipPath></defs>'
      + '<path d="M11 4 20 25H2z" style="fill:var(--an-c)"/>'
      + '<g clip-path="url(#' + id + ')" stroke="#fff" stroke-width="2.6" opacity=".9"><path d="M-2 13 24 5M-2 20 24 12M-2 27 24 19"/></g>'
      + '<path d="M2.5 25.2h17" stroke="var(--an-t, #8A6D12)" stroke-width="2.6" stroke-linecap="round"/>'
      + '<circle cx="11" cy="3.6" r="3.2" fill="#fff" stroke="var(--an-t, #8A6D12)" stroke-width=".8"/></svg>';
    b.appendChild(s);
  }

  /* ---------- Mini pirotecnia detrás de los íconos del menú ----------
     Un cohetito cada pocos segundos; entre uno y otro no se dibuja nada. */
  function pirotecnia() {
    if (quieto || !conPiro || !window.requestAnimationFrame) return;
    if (window.matchMedia && matchMedia('(max-width: 900px)').matches) return;   // en el celular el menú es otra cosa
    var menu = document.querySelector('.sidebar');
    if (!menu || menu.querySelector('.an-piro')) return;
    var cv = document.createElement('canvas');
    cv.className = 'an-piro';
    cv.setAttribute('aria-hidden', 'true');
    menu.insertBefore(cv, menu.firstChild);
    var ctx = cv.getContext('2d');
    if (!ctx) { cv.remove(); return; }
    var dpr = Math.min(2, window.devicePixelRatio || 1), W = 0, H = 0;
    function tam() {
      W = menu.clientWidth; H = menu.clientHeight;
      cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    tam();
    window.addEventListener('resize', tam);
    var cohetes = [], chispas = [], destellos = [], andando = false;
    function colores() {
      var mio = color(html.getAttribute('data-an-cabala') || '');
      var base = ['#F5C518', '#E23B3B', '#22A45D', '#2B76F7', '#EC6FA8', '#F97316', '#8B5CF6', '#C9A227'];
      return mio && mio.k !== 'blanco' ? [mio.m, mio.m, '#C9A227'].concat(base.slice(0, 3)) : base;
    }
    // Donde se ven: el espacio libre bajo el último ícono (si hay); si no, en cualquier parte
    function libre() {
      var links = menu.querySelectorAll('.sidebar-nav .sidebar-link');
      var ult = links.length ? links[links.length - 1].getBoundingClientRect() : null;
      var arriba = ult ? ult.bottom - menu.getBoundingClientRect().top + 50 : H;
      return H - arriba > 110 ? { de: arriba, a: H - 40 } : null;
    }
    function lanzar() {
      if (W !== menu.clientWidth || H !== menu.clientHeight) tam();
      var c = colores(), z = Math.random() < 0.75 ? libre() : null;
      var x = 12 + Math.random() * Math.max(10, W - 24);
      cohetes.push({ x: x, y: H + 2, vx: (Math.random() - 0.5) * 0.5, vy: -(3.4 + Math.random() * 1.8),
        alto: z ? z.de + Math.random() * (z.a - z.de) : H * (0.18 + Math.random() * 0.62), c: c[(Math.random() * c.length) | 0], c2: c[(Math.random() * c.length) | 0] });
      if (!andando) { andando = true; requestAnimationFrame(paso); }
    }
    function estallar(k) {
      var n = 26 + ((Math.random() * 12) | 0), f = 1.6 + Math.random() * 1;
      for (var i = 0; i < n; i++) {
        var a = Math.PI * 2 * i / n + Math.random() * 0.2, v = f * (0.6 + Math.random() * 0.4);
        chispas.push({ x: k.x, y: k.y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, vida: 1, c: i % 3 ? k.c : k.c2 });
      }
      destellos.push({ x: k.x, y: k.y, vida: 1, c: k.c });
    }
    function paso() {
      ctx.clearRect(0, 0, W, H);
      ctx.lineCap = 'round';
      cohetes = cohetes.filter(function (k) {
        var px = k.x, py = k.y;
        k.x += k.vx; k.y += k.vy; k.vy += 0.035;
        ctx.globalAlpha = 0.9; ctx.strokeStyle = k.c; ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(px - k.vx * 4, py - k.vy * 4); ctx.lineTo(k.x, k.y); ctx.stroke();
        if (k.y <= k.alto || k.vy >= -0.5) { estallar(k); return false; }
        return true;
      });
      chispas = chispas.filter(function (s) {
        var px = s.x, py = s.y;
        s.x += s.vx; s.y += s.vy; s.vy += 0.03; s.vx *= 0.972; s.vy *= 0.972; s.vida -= 0.014;
        if (s.vida <= 0) return false;
        if (s.vida < 0.35 && Math.random() < 0.4) return true;   // al final titilan
        ctx.globalAlpha = Math.min(1, s.vida * 1.4); ctx.strokeStyle = s.c; ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(px - s.vx * 2.2, py - s.vy * 2.2); ctx.lineTo(s.x, s.y); ctx.stroke();
        return true;
      });
      destellos = destellos.filter(function (d) {
        d.vida -= 0.09;
        if (d.vida <= 0) return false;
        var g = ctx.createRadialGradient(d.x, d.y, 0, d.x, d.y, 16);
        g.addColorStop(0, 'rgba(255,255,255,' + d.vida + ')'); g.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.globalAlpha = 1; ctx.fillStyle = g; ctx.beginPath(); ctx.arc(d.x, d.y, 16, 0, Math.PI * 2); ctx.fill();
        return true;
      });
      ctx.globalAlpha = 1;
      if (cohetes.length || chispas.length || destellos.length) requestAnimationFrame(paso);
      else { andando = false; ctx.clearRect(0, 0, W, H); }
    }
    (function otro() {
      setTimeout(function () {
        if (!document.hidden && document.body.contains(cv)) {
          lanzar();
          if (Math.random() < 0.35) setTimeout(lanzar, 260 + Math.random() * 300);   // a veces de a dos
        }
        otro();
      }, 1600 + Math.random() * 2000);
    })();
  }

  /* ---------- La diadema «2027» sobre el logo del menú ---------- */
  function diadema() {
    var img = document.querySelector('.sidebar .sidebar-brand img.sidebar-logo');
    if (!img || (img.parentElement && img.parentElement.classList.contains('an-logo'))) return;
    var envoltura = document.createElement('span');
    envoltura.className = 'an-logo';
    img.parentNode.insertBefore(envoltura, img);
    envoltura.appendChild(img);
    var id = 'anD' + (++uid);
    // Los números van parados sobre la vincha, cada uno en su resortito y abiertos como abanico
    var puestos = [[15.8, 26.6, -22], [26.6, 23.4, -8], [37.4, 23.4, 8], [48.2, 26.6, 22]];
    var numeros = '';
    String(ANIO).split('').slice(0, 4).forEach(function (d, i) {
      var p = puestos[i];
      numeros += '<g transform="translate(' + p[0] + ' ' + p[1] + ') rotate(' + p[2] + ')">'
        + '<path d="M0 0l-1.3-1 2.6-1-2.6-1 1.3-1" fill="none" stroke="var(--an-t, #8A6D12)" stroke-width=".7" stroke-linejoin="round"/>'
        + '<text x="0" y="-4.6" text-anchor="middle" fill="url(#' + id + 'n)" stroke="var(--an-t, #8A6D12)" stroke-width=".8" paint-order="stroke"'
        + ' font-size="16" font-weight="900" font-family="Arial Rounded MT Bold, Nunito, Segoe UI, system-ui, sans-serif">' + d + '</text></g>';
    });
    var brillo = function (x, y, r) {
      return '<path d="M' + x + ' ' + (y - r) + 'q.5 ' + (r - .5) + ' ' + r + ' ' + r + 'q-' + (r - .5) + ' .5-' + r + ' ' + r + 'q-.5-' + (r - .5) + '-' + r + '-' + r + 'q' + (r - .5) + '-.5 ' + r + '-' + r + 'z" fill="#FFF7D6" stroke="var(--an-t, #8A6D12)" stroke-width=".4"/>';
    };
    var s = document.createElement('span');
    s.className = 'an-diadema';
    s.setAttribute('aria-hidden', 'true');
    s.innerHTML = '<svg xmlns="' + NS + '" viewBox="0 0 64 36" focusable="false"><defs>'
      + '<linearGradient id="' + id + 'n" x1="0" y1="0" x2=".6" y2="1"><stop offset="0" style="stop-color:#FFFBEB"/><stop offset=".35" style="stop-color:var(--an-c)"/>'
      + '<stop offset=".55" style="stop-color:color-mix(in srgb, var(--an-c) 45%, #fff)"/><stop offset="1" style="stop-color:color-mix(in srgb, var(--an-c) 70%, #000)"/></linearGradient>'
      + '<linearGradient id="' + id + 'v" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#8A6D12"/><stop offset=".5" stop-color="#F1D27A"/><stop offset="1" stop-color="#8A6D12"/></linearGradient></defs>'
      + '<path d="M5 33Q32 13 59 33" fill="none" stroke="url(#' + id + 'v)" stroke-width="3.2" stroke-linecap="round"/>'
      + '<path d="M6 32.4Q32 13 58 32.4" fill="none" stroke="#fff" stroke-width=".9" stroke-linecap="round" stroke-dasharray=".4 2.6" opacity=".85"/>'
      + numeros + brillo(6.5, 15, 2.6) + brillo(58.5, 13, 2.2) + brillo(32, 4.2, 2) + '</svg>';
    envoltura.appendChild(s);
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
    try { globos(); } catch (e) { /* sin globos */ }
    try { gorro(); } catch (e) { /* sin gorrito */ }
    try { diadema(); } catch (e) { /* sin diadema */ }
    try { pirotecnia(); } catch (e) { /* sin pirotecnia */ }
    try { medianoche(); } catch (e) { /* sin fiesta */ }
    var t;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { try { serpentinas(); } catch (e) { /* nada */ } }, 200); });
    // Para probar o para la presentación: el panel expone la quema y los fuegos
    window.AnioNuevo = { viejo: abrirViejo, quemar: quemar, fuegos: function (ms) { fuegos(ms || 5000); }, cabalas: abrirCabalas };
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arrancar); else arrancar();
})();
