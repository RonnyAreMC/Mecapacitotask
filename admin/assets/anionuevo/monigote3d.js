/* =========================================================
   El año viejo en 3D (three.js r187, el mismo de la Navidad: ../navidad/three.min.js).
   Un monigote a la ecuatoriana: careta pintada con bigote, sombrero de paja,
   camisa a cuadros rellena de aserrín, jean, zapatos y su cartel con el año.
     · Tocarlo = golpearlo: se bambolea como relleno que es, suelta aserrín y
       dice algo. Con los golpes se le vuela el sombrero y al final queda K.O.
     · «Prenderle fuego»: el fuego sube de los pies a la cabeza, se va
       quemando, se desarma en ceniza con brasas y llega el «¡Feliz año!» con
       fuegos artificiales (los pone anionuevo.js) y su testamento.
   Lo abre anionuevo.js (import dinámico) y solo dibuja mientras está abierto.
   Con «reducir movimiento» no hay partículas: los cambios son directos.
   ========================================================= */
import * as THREE from '../navidad/three.min.js';

const { RoundedBoxGeometry } = THREE;
const quieto = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
const ALTO_MONIGOTE = 3.3;

const FRASES = [
  '¡Ya, ya! Me voy el 31, tranquilo.',
  '¿Eso fue por el deploy del viernes?',
  'Ese golpe no estaba en el backlog.',
  'Ni el sprint pasado me dio tan duro.',
  '¡Primero abre un requerimiento!',
  'Así no se hace un code review.',
  'Ok, me lo merezco.',
  '¿Y si mejor lo hablamos en la daily?',
  '¡Auch! Eso fue un bug.',
  'Tranquilo, que el aserrín no se repone.',
  'Pégale así a la deuda técnica.',
  '¿Ya mismo es medianoche?'
];

/* ---------- Texturas pintadas a mano (canvas) ---------- */
function lienzo(w, h, dibujar, repetir) {
  const c = document.createElement('canvas');
  c.width = w; c.height = h;
  dibujar(c.getContext('2d'), w, h);
  const t = new THREE.CanvasTexture(c);
  t.colorSpace = THREE.SRGBColorSpace;
  t.anisotropy = 4;
  if (repetir) { t.wrapS = t.wrapT = 1000; t.repeat.set(repetir[0], repetir[1]); }   // 1000 = RepeatWrapping
  return t;
}
const texCuadros = () => lienzo(256, 256, (g, w, h) => {
  g.fillStyle = '#B91C1C'; g.fillRect(0, 0, w, h);
  const p = 64;
  g.fillStyle = 'rgba(255,235,235,.5)';
  for (let x = 0; x < w; x += p) g.fillRect(x, 0, p * 0.42, h);
  for (let y = 0; y < h; y += p) g.fillRect(0, y, w, p * 0.42);
  g.fillStyle = 'rgba(60,8,8,.45)';
  for (let x = p * 0.7; x < w; x += p) g.fillRect(x, 0, 5, h);
  for (let y = p * 0.7; y < h; y += p) g.fillRect(0, y, w, 5);
  // Tela gastada: puntitos
  for (let i = 0; i < 900; i++) { g.fillStyle = `rgba(0,0,0,${Math.random() * 0.08})`; g.fillRect(Math.random() * w, Math.random() * h, 2, 2); }
}, [2, 2]);
const texJean = () => lienzo(128, 128, (g, w, h) => {
  g.fillStyle = '#2E4A86'; g.fillRect(0, 0, w, h);
  g.strokeStyle = 'rgba(180,200,240,.18)'; g.lineWidth = 1;
  for (let i = -h; i < w; i += 4) { g.beginPath(); g.moveTo(i, 0); g.lineTo(i + h, h); g.stroke(); }
  for (let i = 0; i < 500; i++) { g.fillStyle = `rgba(255,255,255,${Math.random() * 0.06})`; g.fillRect(Math.random() * w, Math.random() * h, 1.5, 1.5); }
}, [2, 3]);
const texPaja = () => lienzo(128, 128, (g, w, h) => {
  g.fillStyle = '#D4A93A'; g.fillRect(0, 0, w, h);
  for (let y = 0; y < h; y += 6) { g.fillStyle = y % 12 ? 'rgba(120,80,10,.22)' : 'rgba(255,240,180,.25)'; g.fillRect(0, y, w, 3); }
}, [4, 2]);
// La careta: la esfera da la vuelta entera; la cara va en el centro del lienzo
const texCara = () => lienzo(1024, 512, (g, w, h) => {
  const piel = g.createLinearGradient(0, 0, 0, h);
  piel.addColorStop(0, '#E9B98E'); piel.addColorStop(0.5, '#F2C9A0'); piel.addColorStop(1, '#E2AE84');
  g.fillStyle = piel; g.fillRect(0, 0, w, h);
  const cx = w / 2, cy = h * 0.5;
  // Pelo pintado arriba y atrás
  g.fillStyle = '#2B1B12'; g.fillRect(0, 0, w, h * 0.2);
  g.beginPath(); g.ellipse(cx, h * 0.2, 170, 40, 0, 0, Math.PI); g.fill();
  // Mejillas
  for (const s of [-1, 1]) {
    const m = g.createRadialGradient(cx + s * 78, cy + 52, 4, cx + s * 78, cy + 52, 40);
    m.addColorStop(0, 'rgba(235,90,90,.55)'); m.addColorStop(1, 'rgba(235,90,90,0)');
    g.fillStyle = m; g.beginPath(); g.arc(cx + s * 78, cy + 52, 40, 0, Math.PI * 2); g.fill();
  }
  // Cejas gruesas
  g.strokeStyle = '#1F140D'; g.lineCap = 'round'; g.lineWidth = 11;
  for (const s of [-1, 1]) { g.beginPath(); g.moveTo(cx + s * 22, cy - 46); g.quadraticCurveTo(cx + s * 52, cy - 62, cx + s * 82, cy - 44); g.stroke(); }
  // Ojos grandes, de careta
  for (const s of [-1, 1]) {
    g.fillStyle = '#FFFFFF'; g.beginPath(); g.ellipse(cx + s * 50, cy - 14, 24, 19, 0, 0, Math.PI * 2); g.fill();
    g.strokeStyle = '#1F140D'; g.lineWidth = 3.5; g.stroke();
    g.fillStyle = '#3B2416'; g.beginPath(); g.arc(cx + s * 46, cy - 12, 11, 0, Math.PI * 2); g.fill();
    g.fillStyle = '#0D0806'; g.beginPath(); g.arc(cx + s * 46, cy - 12, 6, 0, Math.PI * 2); g.fill();
    g.fillStyle = '#FFFFFF'; g.beginPath(); g.arc(cx + s * 43, cy - 16, 3, 0, Math.PI * 2); g.fill();
  }
  // Nariz
  g.strokeStyle = 'rgba(150,80,50,.7)'; g.lineWidth = 4;
  g.beginPath(); g.moveTo(cx - 4, cy - 4); g.quadraticCurveTo(cx - 14, cy + 26, cx + 4, cy + 30); g.stroke();
  // Bigotazo
  g.fillStyle = '#17100B';
  g.beginPath();
  g.moveTo(cx, cy + 38);
  g.bezierCurveTo(cx - 30, cy + 24, cx - 70, cy + 34, cx - 92, cy + 58);
  g.bezierCurveTo(cx - 62, cy + 52, cx - 34, cy + 56, cx, cy + 50);
  g.bezierCurveTo(cx + 34, cy + 56, cx + 62, cy + 52, cx + 92, cy + 58);
  g.bezierCurveTo(cx + 70, cy + 34, cx + 30, cy + 24, cx, cy + 38);
  g.fill();
  // Sonrisa
  g.strokeStyle = '#7F1D1D'; g.lineWidth = 6;
  g.beginPath(); g.moveTo(cx - 34, cy + 72); g.quadraticCurveTo(cx, cy + 96, cx + 34, cy + 72); g.stroke();
});
const texCartel = (anio) => lienzo(512, 256, (g, w, h) => {
  g.fillStyle = '#E8D3A8'; g.fillRect(0, 0, w, h);
  for (let i = 0; i < 1400; i++) { g.fillStyle = `rgba(120,80,30,${Math.random() * 0.12})`; g.fillRect(Math.random() * w, Math.random() * h, 2, 2); }
  g.strokeStyle = '#8B5A2B'; g.lineWidth = 10; g.strokeRect(5, 5, w - 10, h - 10);
  g.fillStyle = '#5B1A0E'; g.textAlign = 'center'; g.textBaseline = 'middle';
  g.font = '900 64px "Segoe UI", system-ui, sans-serif'; g.fillText('CHAO', w / 2, h * 0.3);
  g.font = '900 104px "Segoe UI", system-ui, sans-serif'; g.fillText(String(anio), w / 2, h * 0.68);
});
const texSuelo = () => lienzo(256, 256, (g, w, h) => {
  const r = g.createRadialGradient(w / 2, h / 2, 10, w / 2, h / 2, w / 2);
  r.addColorStop(0, 'rgba(0,0,0,.55)'); r.addColorStop(1, 'rgba(0,0,0,0)');
  g.fillStyle = r; g.fillRect(0, 0, w, h);
});
const texChispa = () => lienzo(64, 64, (g, w, h) => {
  const r = g.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, w / 2);
  r.addColorStop(0, 'rgba(255,255,255,1)'); r.addColorStop(0.35, 'rgba(255,255,255,.65)'); r.addColorStop(1, 'rgba(255,255,255,0)');
  g.fillStyle = r; g.fillRect(0, 0, w, h);
});
const texHumo = () => lienzo(128, 128, (g, w, h) => {
  for (let i = 0; i < 7; i++) {
    const x = w / 2 + (Math.random() - 0.5) * 40, y = h / 2 + (Math.random() - 0.5) * 40, r = 30 + Math.random() * 26;
    const gr = g.createRadialGradient(x, y, 0, x, y, r);
    gr.addColorStop(0, 'rgba(255,255,255,.35)'); gr.addColorStop(1, 'rgba(255,255,255,0)');
    g.fillStyle = gr; g.beginPath(); g.arc(x, y, r, 0, Math.PI * 2); g.fill();
  }
});

/* ---------- El monigote ---------- */
function armar(anioViejo) {
  const tela = (map, o = {}) => new THREE.MeshStandardMaterial({ map, roughness: 0.95, metalness: 0, ...o });
  const liso = (hex, o = {}) => new THREE.MeshStandardMaterial({ color: hex, roughness: 0.8, metalness: 0, ...o });
  const m = {
    camisa: tela(texCuadros()), jean: tela(texJean()), paja: tela(texPaja()), cara: tela(texCara(), { roughness: 0.7 }),
    zapato: liso(0x1E1B18, { roughness: 0.55 }), guante: liso(0xE7C766), cinturon: liso(0x4A2E1A, { roughness: 0.6 }),
    hebilla: liso(0xD4A93A, { metalness: 0.7, roughness: 0.3 }), cinta: liso(0x2A1A10), cartel: tela(texCartel(anioViejo), { roughness: 0.9 }),
    piel: liso(0xEBBE93, { roughness: 0.75 }), relleno: liso(0xE3C04F, { roughness: 1 }), cuerda: liso(0x8B6B3A)
  };
  const malla = (g, mat, x = 0, y = 0, z = 0) => { const o = new THREE.Mesh(g, mat); o.position.set(x, y, z); return o; };
  const cuerpo = new THREE.Group();          // todo lo que se bambolea (el pivote está en los pies)

  // Piernas y zapatos
  for (const s of [-1, 1]) {
    const pierna = malla(new THREE.CapsuleGeometry(0.21, 0.72, 8, 16), m.jean, s * 0.25, 0.62, 0);
    pierna.rotation.z = s * 0.04;
    cuerpo.add(pierna);
    cuerpo.add(malla(new RoundedBoxGeometry(0.34, 0.2, 0.56, 3, 0.08), m.zapato, s * 0.26, 0.1, 0.09));
  }
  // El torso relleno, un poco deforme como debe ser
  const torso = malla(new THREE.CapsuleGeometry(0.5, 0.5, 10, 24), m.camisa, 0, 1.52, 0);
  torso.scale.set(1.04, 1, 0.78);
  cuerpo.add(torso);
  cuerpo.add(malla(new THREE.CylinderGeometry(0.49, 0.47, 0.11, 32), m.cinturon, 0, 1.05, 0));
  cuerpo.add(malla(new RoundedBoxGeometry(0.16, 0.12, 0.05, 2, 0.02), m.hebilla, 0, 1.05, 0.39));
  // Cuello y brazos con paja asomando
  const cuello = malla(new THREE.TorusGeometry(0.22, 0.07, 10, 24), m.camisa, 0, 2.05, 0);
  cuello.rotation.x = Math.PI / 2;
  cuerpo.add(cuello);
  const brazos = [];
  for (const s of [-1, 1]) {
    const hombro = new THREE.Group();
    hombro.position.set(s * 0.56, 1.92, 0);
    hombro.rotation.z = s * 0.38;
    const brazo = malla(new THREE.CapsuleGeometry(0.15, 0.7, 8, 16), m.camisa, 0, -0.45, 0);
    hombro.add(brazo);
    hombro.add(malla(new THREE.SphereGeometry(0.15, 16, 12), m.guante, 0, -0.92, 0.02));
    for (let i = 0; i < 6; i++) {
      const paja = malla(new THREE.CylinderGeometry(0.012, 0.012, 0.22, 4), m.relleno, (Math.random() - 0.5) * 0.18, -0.86, (Math.random() - 0.5) * 0.18);
      paja.rotation.set((Math.random() - 0.5) * 0.9, 0, (Math.random() - 0.5) * 0.9);
      hombro.add(paja);
    }
    cuerpo.add(hombro);
    brazos.push(hombro);
  }
  // El cartel colgado del cuello
  const cartel = malla(new THREE.PlaneGeometry(0.92, 0.46), m.cartel, 0, 1.5, 0.42);
  cartel.rotation.set(-0.08, 0, 0.06);
  cuerpo.add(cartel);
  for (const s of [-1, 1]) {
    const cuerda = malla(new THREE.CylinderGeometry(0.008, 0.008, 0.62, 4), m.cuerda, s * 0.3, 1.92, 0.32);
    cuerda.rotation.set(-0.5, 0, -s * 0.55);
    cuerpo.add(cuerda);
  }
  // La cabeza (careta) con orejas; va en su propio grupo para cabecear
  const cabeza = new THREE.Group();
  cabeza.position.set(0, 2.5, 0);
  const careta = malla(new THREE.SphereGeometry(0.44, 48, 32), m.cara);
  careta.rotation.y = -Math.PI / 2;      // el centro del lienzo (la cara) mira al frente
  careta.scale.set(1, 1.08, 0.96);
  cabeza.add(careta);
  for (const s of [-1, 1]) {
    const oreja = malla(new THREE.SphereGeometry(0.09, 12, 10), m.piel, s * 0.44, -0.02, 0);
    oreja.scale.set(0.6, 1, 0.9);
    cabeza.add(oreja);
  }
  // El sombrero de paja
  const sombrero = new THREE.Group();
  sombrero.position.set(0, 0.36, 0);
  sombrero.rotation.z = -0.08;
  sombrero.add(malla(new THREE.CylinderGeometry(0.66, 0.68, 0.05, 40), m.paja));
  sombrero.add(malla(new THREE.CylinderGeometry(0.31, 0.37, 0.4, 32), m.paja, 0, 0.21, 0));
  sombrero.add(malla(new THREE.CylinderGeometry(0.375, 0.375, 0.09, 32), m.cinta, 0, 0.07, 0));
  cabeza.add(sombrero);
  cuerpo.add(cabeza);

  // Lo que se va a quemar: todos los materiales, con su color de antes
  const materiales = Object.values(m);
  materiales.forEach((x) => { x.userData.color0 = x.color.clone(); x.emissive = new THREE.Color(0x000000); });
  return { cuerpo, cabeza, sombrero, brazos, materiales, torso };
}

/* ---------- La escena ---------- */
// Es uno solo para todo el equipo: con los golpes de todos se va desarmando
const ETAPAS = [40, 120, 300];   // se le vuela el sombrero · se le cae la careta · K.O.
const etapaDe = (total) => ETAPAS.filter((n) => total >= n).length;
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const miles = (n) => Number(n).toLocaleString('es-EC');

export function abrir(op = {}) {
  const ANIO = op.anio || new Date().getFullYear() + 1;
  const VIEJO = ANIO - 1;
  const URL_ACC = op.url || 'actions.php';
  const capa = document.createElement('div');
  capa.className = 'an3d';
  capa.setAttribute('role', 'dialog');
  capa.setAttribute('aria-modal', 'true');
  capa.setAttribute('aria-label', 'El año viejo ' + VIEJO);
  const icoPuno = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M7 7.5a1.5 1.5 0 0 1 3 0V9h.5V6.5a1.5 1.5 0 0 1 3 0V9h.5V7a1.5 1.5 0 0 1 3 0v2.2a1.5 1.5 0 0 1 3 .3V14a7 7 0 0 1-7 7h-1a6 6 0 0 1-6-6v-2.5A1.5 1.5 0 0 1 7 11z"/></svg>';
  const icoLlama = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2c.6 3.2-1.2 5-2.6 6.6C8 10.2 7 11.8 7 14a5 5 0 0 0 10 0c0-2.2-1.1-3.4-1.9-4.6-.3 1.4-1 2.3-2 2.8.4-3.6-.5-7.4-1.1-10.2z"/></svg>';
  capa.innerHTML = '<div class="an3d__cielo" aria-hidden="true"></div>'
    + '<canvas class="an3d__lienzo" aria-label="El monigote del año viejo: tócalo para pegarle"></canvas>'
    + '<div class="an3d__burbujas" aria-live="polite"></div>'
    + '<header class="an3d__cab"><div><h2>El año viejo ' + VIEJO + '</h2>'
    + '<p>Es uno solo para todo el equipo: tócalo para pegarle y arrástralo para darle la vuelta. El fuego es solo en tu pantalla.</p></div>'
    + '<button type="button" class="mc-btn mc-btn--ghost mc-btn--md an3d__cerrar"><span class="mc-btn__label">Cerrar</span></button></header>'
    + '<aside class="an3d__lado">'
    + '<section class="an3d__testamento" hidden><h3>Testamento del año viejo ' + VIEJO + '</h3><ol>'
    + (op.testamento || []).map((t) => '<li>' + esc(t) + '</li>').join('') + '</ol></section>'
    + '<section class="an3d__tabla"><h3>Quién le ha pegado más</h3><p class="an3d__resumen" data-resumen>Cargando la tabla…</p>'
    + '<table><thead><tr><th scope="col">#</th><th scope="col">Persona</th><th scope="col">Golpes</th></tr></thead><tbody data-filas></tbody></table></section>'
    + '</aside>'
    + '<p class="an3d__feliz" aria-live="polite">¡Feliz ' + ANIO + '!</p>'
    + '<div class="an3d__barra"><span class="an3d__golpes">' + icoPuno + '<span data-golpes>Aún no le pegas</span></span>'
    + '<button type="button" class="mc-btn mc-btn--md an3d__fuego" data-fuego>' + icoLlama + '<span class="mc-btn__label">Prenderle fuego</span></button>'
    + '<button type="button" class="mc-btn mc-btn--ghost mc-btn--md an3d__otro" data-otro hidden><span class="mc-btn__label">Armar otro</span></button></div>';
  document.body.appendChild(capa);
  const lienzoEl = capa.querySelector('canvas');
  const burbujas = capa.querySelector('.an3d__burbujas');
  const golpesEl = capa.querySelector('[data-golpes]');
  const btnFuego = capa.querySelector('[data-fuego]');
  const btnOtro = capa.querySelector('[data-otro]');
  const lado = capa.querySelector('.an3d__lado');
  const testamento = capa.querySelector('.an3d__testamento');
  const tablaSec = capa.querySelector('.an3d__tabla');
  const resumen = capa.querySelector('[data-resumen]');
  const filas = capa.querySelector('[data-filas]');
  const feliz = capa.querySelector('.an3d__feliz');

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas: lienzoEl, antialias: true, alpha: true, powerPreference: 'low-power' });
  } catch (e) {
    capa.remove();
    throw e;
  }
  renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.NeutralToneMapping;
  const escena = new THREE.Scene();
  const camara = new THREE.PerspectiveCamera(34, 1, 0.1, 100);
  escena.add(new THREE.HemisphereLight(0xfff1dc, 0x2a1630, 1.1));
  const clave = new THREE.DirectionalLight(0xffe2b8, 2.1);
  clave.position.set(-3, 5, 6);
  escena.add(clave);
  const contra = new THREE.DirectionalLight(0x9fb4ff, 1.2);
  contra.position.set(4, 3, -5);
  escena.add(contra);
  const fuegoLuz = new THREE.PointLight(0xff7a1a, 0, 12, 1.6);
  fuegoLuz.position.set(0, 0.8, 0.9);
  escena.add(fuegoLuz);
  // El piso: una sombra suave y la tarima de madera
  const suelo = new THREE.Mesh(new THREE.PlaneGeometry(6, 6), new THREE.MeshBasicMaterial({ map: texSuelo(), transparent: true, depthWrite: false }));
  suelo.rotation.x = -Math.PI / 2;
  suelo.position.y = -0.24;
  escena.add(suelo);
  const tarima = new THREE.Mesh(new RoundedBoxGeometry(1.9, 0.24, 1.2, 3, 0.05), new THREE.MeshStandardMaterial({ color: 0x7A4B24, roughness: 0.85 }));
  tarima.position.y = -0.12;
  escena.add(tarima);
  const pisoEn = (x, z) => (Math.abs(x) < 0.95 && Math.abs(z) < 0.6 ? 0.03 : -0.21);

  let mono = armar(VIEJO);
  escena.add(mono.cuerpo);
  // La ceniza (aparece al final)
  const montonG = new THREE.ConeGeometry(0.82, 0.4, 11, 4);
  {
    // Mismo vértice, mismo empujón (así no se abren grietas en las costuras)
    const pa = montonG.attributes.position, h = (x, z) => Math.sin(x * 12.9898 + z * 78.233) * 43758.5453 % 1;
    for (let i = 0; i < pa.count; i++) {
      const x = pa.getX(i), y = pa.getY(i), z = pa.getZ(i);
      if (y > -0.19) pa.setY(i, y + h(x, z) * 0.08);
      const r = 1 + h(z, x) * 0.14;
      pa.setX(i, x * r); pa.setZ(i, z * r);
    }
    montonG.computeVertexNormals();
  }
  const ceniza = new THREE.Mesh(montonG, new THREE.MeshStandardMaterial({ color: 0x2F2A27, roughness: 1, flatShading: true, emissive: new THREE.Color(0x5A1800), emissiveIntensity: 0 }));
  ceniza.position.y = 0.2;
  ceniza.scale.setScalar(0.001);
  escena.add(ceniza);

  /* ---- Partículas: fuego, brasas, aserrín (Points) y humo (sprites) ---- */
  const chispaTex = texChispa();
  function sistema(n, tam, aditivo) {
    const g = new THREE.BufferGeometry();
    const pos = new Float32Array(n * 3), col = new Float32Array(n * 3);
    g.setAttribute('position', new THREE.BufferAttribute(pos, 3).setUsage(THREE.DynamicDrawUsage));
    g.setAttribute('color', new THREE.BufferAttribute(col, 3).setUsage(THREE.DynamicDrawUsage));
    const pts = new THREE.Points(g, new THREE.PointsMaterial({ size: tam, map: chispaTex, vertexColors: true, transparent: true, depthWrite: false,
      blending: aditivo ? THREE.AdditiveBlending : 1, sizeAttenuation: true }));
    pts.frustumCulled = false;
    escena.add(pts);
    const vel = new Float32Array(n * 3), vida = new Float32Array(n), dura = new Float32Array(n), base = new Float32Array(n * 3);
    for (let i = 0; i < n; i++) { pos[i * 3 + 1] = -99; vida[i] = 0; }
    return { pts, pos, col, vel, vida, dura, base, n, i: 0 };
  }
  const fuego = sistema(quieto ? 1 : 1400, 0.62, true);
  const brasas = sistema(quieto ? 1 : 160, 0.07, true);
  const aserrin = sistema(quieto ? 1 : 260, 0.06, false);
  function emitir(s, x, y, z, vx, vy, vz, vida, r, g, b) {
    const i = s.i; s.i = (s.i + 1) % s.n;
    s.pos[i * 3] = x; s.pos[i * 3 + 1] = y; s.pos[i * 3 + 2] = z;
    s.vel[i * 3] = vx; s.vel[i * 3 + 1] = vy; s.vel[i * 3 + 2] = vz;
    s.vida[i] = vida; s.dura[i] = vida;
    s.base[i * 3] = r; s.base[i * 3 + 1] = g; s.base[i * 3 + 2] = b;
  }
  function moverSistema(s, dt, gravedad, arrastre, colorDe) {
    for (let i = 0; i < s.n; i++) {
      if (s.vida[i] <= 0) { s.pos[i * 3 + 1] = -99; continue; }
      s.vida[i] -= dt;
      const k = Math.max(0, s.vida[i] / s.dura[i]);
      s.vel[i * 3 + 1] += gravedad * dt;
      s.vel[i * 3] *= arrastre; s.vel[i * 3 + 2] *= arrastre;
      s.pos[i * 3] += s.vel[i * 3] * dt; s.pos[i * 3 + 1] += s.vel[i * 3 + 1] * dt; s.pos[i * 3 + 2] += s.vel[i * 3 + 2] * dt;
      if (gravedad < 0) {
        const piso = pisoEn(s.pos[i * 3], s.pos[i * 3 + 2]) - 0.01;
        if (s.pos[i * 3 + 1] < piso) { s.pos[i * 3 + 1] = piso; s.vel[i * 3 + 1] *= -0.25; s.vel[i * 3] *= 0.6; s.vel[i * 3 + 2] *= 0.6; }
      }
      colorDe(s, i, k);
    }
    s.pts.geometry.attributes.position.needsUpdate = true;
    s.pts.geometry.attributes.color.needsUpdate = true;
  }
  const humoTex = texHumo();
  const humos = [];
  for (let i = 0; i < (quieto ? 0 : 26); i++) {
    const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: humoTex, color: 0x6b6460, transparent: true, opacity: 0, depthWrite: false }));
    sp.visible = false;
    escena.add(sp);
    humos.push({ sp, vida: 0, dura: 1, vx: 0, vy: 0 });
  }
  let humoI = 0;
  function echarHumo(x, y, z) {
    const h = humos[humoI]; if (!h) return;
    humoI = (humoI + 1) % humos.length;
    h.sp.position.set(x, y, z); h.sp.visible = true;
    h.vida = h.dura = 2.6 + Math.random() * 1.4; h.vx = (Math.random() - 0.5) * 0.25; h.vy = 0.55 + Math.random() * 0.35;
    h.sp.scale.setScalar(0.6);
  }

  /* ---- El bamboleo: resortes en el pivote (los pies) y en la cabeza ---- */
  const fis = { ax: 0, az: 0, vx: 0, vz: 0, restoX: 0, restoZ: 0, cx: 0, cz: 0, cvx: 0, cvz: 0, cabezaResto: 0, sq: 0, vsq: 0 };
  let sombreroSuelto = null, ko = false;
  let estado = 'listo';   // listo · ardiendo · ceniza
  let tFuego = 0;
  const giro = { y: 0.35, v: 0 };

  function decir(txt, x, y, otro) {
    // Lo que dice él: un globo a la vez (el nuevo reemplaza al anterior)
    if (!otro) burbujas.querySelectorAll('.an3d__burbuja:not(.an3d__burbuja--otro)').forEach((v) => v.remove());
    const b = document.createElement('div');
    b.className = 'an3d__burbuja' + (otro ? ' an3d__burbuja--otro' : '');
    b.textContent = txt;
    b.style.left = Math.max(10, Math.min(x, capa.clientWidth - 270)) + 'px';
    b.style.top = Math.max(96, y) + 'px';
    burbujas.appendChild(b);
    setTimeout(() => b.remove(), otro ? 2600 : 1900);
  }
  // Dónde está la cabeza en la pantalla (para los globos de lo que pasa sin que tú toques)
  const vTmp = new THREE.Vector3();
  function enCabeza() {
    mono.cabeza.getWorldPosition(vTmp);
    vTmp.project(camara);
    return { x: (vTmp.x + 1) / 2 * capa.clientWidth + 30, y: (1 - vTmp.y) / 2 * capa.clientHeight - 20 };
  }
  let ultimaFrase = -1;
  function frase() {
    let i;
    do { i = Math.floor(Math.random() * FRASES.length); } while (i === ultimaFrase && FRASES.length > 1);
    ultimaFrase = i;
    return FRASES[i];
  }

  /* ---- Lo que le pasa con los golpes de todos ---- */
  let etapaVista = 0;
  function soltarSombrero(animar) {
    if (sombreroSuelto) return;
    const p = new THREE.Vector3(); mono.sombrero.getWorldPosition(p);
    const q = new THREE.Quaternion(); mono.sombrero.getWorldQuaternion(q);
    mono.cabeza.remove(mono.sombrero);
    escena.add(mono.sombrero);
    if (animar) {
      mono.sombrero.position.copy(p); mono.sombrero.quaternion.copy(q);
      sombreroSuelto = { vx: (Math.random() > 0.5 ? 1 : -1) * (1.2 + Math.random()), vy: 3.2, vz: 0.6, giro: 6 + Math.random() * 4, quieto: false };
    } else {
      // Ya estaba en el piso desde antes
      mono.sombrero.position.set(1.55, pisoEn(1.55, -0.3), -0.3);
      mono.sombrero.rotation.set(0, 0.5, 0);
      sombreroSuelto = { quieto: true };
    }
  }
  function etapa(n, animar, donde) {
    const d = donde || enCabeza();
    if (n === 1) {
      soltarSombrero(animar);
      if (animar) decir('¡Mi sombrero! Ese era del 2019.', d.x, d.y - 30);
    } else if (n === 2) {
      fis.cabezaResto = 0.38;
      if (!animar) fis.cz = 0.38;
      else decir('Ya no siento la careta.', d.x, d.y - 30);
    } else if (n === 3) {
      ko = true; fis.restoX = -0.18; fis.restoZ = 0.32;
      if (!animar) { fis.ax = fis.restoX; fis.az = fis.restoZ; }
      else decir('K.O. Ahora sí: fósforo.', d.x, d.y - 30);
    }
  }
  function revisarEtapa(animar, donde) {
    const e = etapaDe(totalAhora());
    let paso = false;
    while (etapaVista < e) { etapaVista++; etapa(etapaVista, animar, donde); paso = true; }
    return paso;
  }

  /* ---- Los golpes de todos: se guardan en el panel y llega la tabla ---- */
  let vivo = true;
  const red = { total: 0, mios: 0, pendiente: 0, enCamino: 0, enVuelo: false, compartido: true, cargado: false, vistos: new Set(), sesion: 0 };
  const totalAhora = () => red.total + red.pendiente + red.enCamino;
  function pintarGolpes() {
    const n = (red.compartido ? red.mios : 0) + red.pendiente + red.enCamino + (red.compartido ? 0 : red.sesion);
    golpesEl.textContent = n === 0 ? 'Aún no le pegas' : n === 1 ? 'Llevas 1 golpe' : 'Llevas ' + miles(n) + ' golpes';
  }
  function pintarTabla(j) {
    resumen.textContent = !j.total ? 'Nadie le ha pegado todavía. Estrénalo.'
      : j.personas === 1 ? miles(j.total) + (j.total === 1 ? ' golpe' : ' golpes') + ', todos de la misma persona'
        : miles(j.total) + ' golpes entre ' + j.personas + ' personas';
    let h = '', antes = 0;
    (j.tabla || []).forEach((t) => {
      if (t.p > antes + 1) h += '<tr class="an3d__sep" aria-hidden="true"><td colspan="3">…</td></tr>';
      antes = t.p;
      h += '<tr' + (t.yo ? ' class="is-yo"' : '') + '><td><span class="an3d__pos' + (t.p <= 3 ? ' an3d__pos--' + t.p : '') + '">' + t.p + '</span></td>'
        + '<td class="an3d__nom">' + esc(t.n) + (t.yo ? ' <small>(tú)</small>' : '') + '</td><td>' + miles(t.g) + '</td></tr>';
    });
    filas.innerHTML = h;
  }
  function recibir(j) {
    red.total = j.total || 0;
    red.mios = (j.yo && j.yo.golpes) || 0;
    pintarTabla(j);
    pintarGolpes();
    // Los que le están pegando ahora: se mueve también en tu pantalla
    (j.recientes || []).forEach((r) => {
      if (red.vistos.has(r.k)) return;
      red.vistos.add(r.k);
      if (estado !== 'listo') return;
      const d = enCabeza();
      decir(r.g >= 8 ? r.n + ' le está dando con todo' : r.n + ' le metió ' + (r.g === 1 ? 'un golpe' : r.g + ' golpes'), d.x + (Math.random() - 0.5) * 60, d.y - 60 - Math.random() * 40, true);
      fis.vx -= 1.2 + Math.min(10, r.g) * 0.18;
      fis.vz += (Math.random() - 0.5) * 2;
      fis.cvz += (Math.random() - 0.5) * 6;
    });
    // La primera vez llega como está (sin función); después, en vivo
    revisarEtapa(red.cargado && estado === 'listo');
    if (!red.cargado) { red.cargado = true; medir(); }
    if (quieto) dibujar();
  }
  function apagarTabla() {
    red.compartido = false;
    tablaSec.hidden = true;
    lado.hidden = testamento.hidden;
    pintarGolpes();
    medir();
  }
  let tEnvio = 0;
  function enviar() {
    clearTimeout(tEnvio);
    if (!red.compartido || red.enVuelo || !vivo) return;
    const n = Math.min(40, red.pendiente);
    red.pendiente -= n; red.enCamino = n; red.enVuelo = true;
    const fd = new FormData();
    fd.append('accion', 'anioviejo_golpes');
    fd.append('golpes', String(n));
    fetch(URL_ACC, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => {
        red.enVuelo = false; red.enCamino = 0;
        if (!j || !j.ok) {
          if (j && j.ok === false) apagarTabla(); else red.pendiente += n;
          return;
        }
        if (vivo) recibir(j);
        if (red.pendiente > 0) tEnvio = setTimeout(enviar, 400);
      })
      .catch(() => { red.enVuelo = false; red.enCamino = 0; red.pendiente += n; pintarGolpes(); });
  }
  const reloj = setInterval(() => { if (!document.hidden) enviar(); }, 4000);
  enviar();

  const ray = new THREE.Raycaster();
  const puntero = new THREE.Vector2();
  function tocado(ev) {
    const r = lienzoEl.getBoundingClientRect();
    puntero.set(((ev.clientX - r.left) / r.width) * 2 - 1, -((ev.clientY - r.top) / r.height) * 2 + 1);
    ray.setFromCamera(puntero, camara);
    const objs = [];
    mono.cuerpo.traverse((o) => { if (o.isMesh) objs.push(o); });
    return ray.intersectObjects(objs, false)[0] || null;
  }
  function golpear(hit, ev) {
    if (estado !== 'listo') return;
    if (red.compartido) red.pendiente++; else red.sesion++;
    pintarGolpes();
    const local = mono.cuerpo.worldToLocal(hit.point.clone());
    const fuerza = 2.4 + Math.random() * 0.8;
    fis.vx -= fuerza * (0.6 + Math.max(0, local.y) / ALTO_MONIGOTE);          // se va para atrás
    fis.vz += -Math.sign(local.x || (Math.random() - 0.5)) * fuerza * Math.min(1, Math.abs(local.x) * 1.6 + 0.25);
    fis.cvz += (Math.random() - 0.5) * 9; fis.cvx -= 4;
    fis.vsq = -3.2;
    // Aserrín desde donde le pegaron
    for (let i = 0; i < 36; i++) {
      emitir(aserrin, hit.point.x, hit.point.y, hit.point.z + 0.05,
        (Math.random() - 0.5) * 2.4, 0.6 + Math.random() * 1.8, 0.6 + Math.random() * 1.4, 1.4 + Math.random() * 0.8,
        0.83 + Math.random() * 0.1, 0.65 + Math.random() * 0.1, 0.32);
    }
    const r = capa.getBoundingClientRect();
    const donde = { x: ev.clientX - r.left, y: ev.clientY - r.top };
    const sinEtapa = red.compartido ? !revisarEtapa(true, donde) : true;
    if (sinEtapa && (totalAhora() <= 1 || Math.random() < 0.55)) decir(frase(), donde.x, donde.y - 30);
    clearTimeout(tEnvio);
    tEnvio = setTimeout(enviar, red.pendiente >= 20 ? 0 : 700);
    if (quieto) dibujar();
  }

  // Tocar = pegarle; arrastrar = darle la vuelta
  let arrastre = null;
  lienzoEl.addEventListener('pointerdown', (ev) => {
    arrastre = { x: ev.clientX, giro: giro.y, movio: false };
    lienzoEl.setPointerCapture(ev.pointerId);
  });
  lienzoEl.addEventListener('pointermove', (ev) => {
    if (!arrastre) {
      lienzoEl.classList.toggle('is-golpe', estado === 'listo' && !!tocado(ev));
      return;
    }
    const dx = ev.clientX - arrastre.x;
    if (Math.abs(dx) > 6) arrastre.movio = true;
    if (arrastre.movio) { giro.y = arrastre.giro + dx * 0.008; giro.v = 0; if (quieto) dibujar(); }
  });
  lienzoEl.addEventListener('pointerup', (ev) => {
    const a = arrastre; arrastre = null;
    if (a && !a.movio) { const hit = tocado(ev); if (hit) golpear(hit, ev); }
  });
  lienzoEl.addEventListener('pointercancel', () => { arrastre = null; });

  /* ---- Prenderle fuego (en tu pantalla; el de todos sigue en pie) ---- */
  function encender() {
    if (estado !== 'listo') return;
    estado = 'ardiendo'; tFuego = 0;
    capa.classList.add('is-ardiendo');
    btnFuego.disabled = true;
    btnFuego.querySelector('.mc-btn__label').textContent = 'Ardiendo…';
    testamento.hidden = false;
    lado.hidden = false;
    medir();
    const items = testamento.querySelectorAll('li');
    items.forEach((li, i) => setTimeout(() => li.classList.add('is-v'), quieto ? 0 : 700 + i * 900));
    if (op.alQuemar) op.alQuemar();
    if (quieto) quemarYa();
  }
  function quemarYa() {
    estado = 'ceniza';
    mono.cuerpo.visible = false;
    if (sombreroSuelto) mono.sombrero.visible = false;
    ceniza.scale.setScalar(1);
    ceniza.material.emissiveIntensity = 0.6;
    final();
    dibujar();
  }
  function final() {
    feliz.classList.add('is-v');
    btnFuego.hidden = true;
    btnOtro.hidden = false;
    if (op.fuegos) setTimeout(() => op.fuegos(8000), quieto ? 0 : 300);
  }
  btnFuego.addEventListener('click', encender);
  btnOtro.addEventListener('click', () => {
    escena.remove(mono.cuerpo);
    if (sombreroSuelto) escena.remove(mono.sombrero);
    liberar(mono.cuerpo); if (sombreroSuelto) liberar(mono.sombrero);
    mono = armar(VIEJO);
    escena.add(mono.cuerpo);
    Object.assign(fis, { ax: 0, az: 0, vx: 0, vz: 0, restoX: 0, restoZ: 0, cx: 0, cz: 0, cvx: 0, cvz: 0, cabezaResto: 0, sq: 0, vsq: 0 });
    sombreroSuelto = null; ko = false; estado = 'listo'; tFuego = 0;
    // Vuelve como lo dejaron los golpes de todos
    etapaVista = 0;
    revisarEtapa(false);
    capa.classList.remove('is-ardiendo');
    ceniza.scale.setScalar(0.001); ceniza.material.emissiveIntensity = 0;
    fuegoLuz.intensity = 0;
    feliz.classList.remove('is-v');
    testamento.hidden = true;
    lado.hidden = !red.compartido;
    testamento.querySelectorAll('li').forEach((li) => li.classList.remove('is-v'));
    btnFuego.hidden = false; btnFuego.disabled = false;
    btnFuego.querySelector('.mc-btn__label').textContent = 'Prenderle fuego';
    btnOtro.hidden = true;
    medir();
  });

  /* ---- Cada cuadro ---- */
  const negro = new THREE.Color(0x15100c);
  const tmp = new THREE.Vector3();
  function radioEn(y) {   // qué tan ancho es el monigote a esa altura (para que el fuego lo rodee)
    if (y < 0.25) return 0.36;
    if (y < 1.05) return 0.42;
    if (y < 2.1) return 0.56;
    if (y < 2.95) return 0.44;
    return 0.3;
  }
  function paso(dt) {
    // Resortes: el monigote vuelve a pararse (o se queda K.O.)
    const k = ko ? 22 : 30, c = 4.2;
    fis.vx += (-k * (fis.ax - fis.restoX) - c * fis.vx) * dt; fis.ax += fis.vx * dt;
    fis.vz += (-k * (fis.az - fis.restoZ) - c * fis.vz) * dt; fis.az += fis.vz * dt;
    fis.cvx += (-60 * fis.cx - 5 * fis.cvx) * dt; fis.cx += fis.cvx * dt;
    fis.cvz += (-60 * (fis.cz - fis.cabezaResto) - 5 * fis.cvz) * dt; fis.cz += fis.cvz * dt;
    fis.vsq += (-120 * fis.sq - 9 * fis.vsq) * dt; fis.sq += fis.vsq * dt;
    giro.y += giro.v * dt;
    mono.cuerpo.rotation.set(fis.ax, giro.y, fis.az);
    mono.cabeza.rotation.set(fis.cx * 0.5, 0, fis.cz);
    mono.torso.scale.set(1.04 * (1 - fis.sq * 0.5), 1 + fis.sq, 0.78);
    mono.brazos.forEach((b, i) => { b.rotation.z = (i ? 1 : -1) * 0.38 + fis.vz * 0.04 * (i ? 1 : -1) + fis.az * 0.6; });
    // El sombrero que salió volando
    if (sombreroSuelto && !sombreroSuelto.quieto) {
      const s = sombreroSuelto, o = mono.sombrero;
      s.vy -= 9.8 * dt;
      o.position.x += s.vx * dt; o.position.y += s.vy * dt; o.position.z += s.vz * dt;
      o.rotation.z += s.giro * dt; o.rotation.x += s.giro * 0.4 * dt;
      const piso = pisoEn(o.position.x, o.position.z);
      if (o.position.y < piso && s.vy < 0) {
        o.position.y = piso; s.vy *= -0.3; s.vx *= 0.5; s.vz *= 0.5; s.giro *= 0.4;
        if (Math.abs(s.vy) < 0.4) { s.quieto = true; o.rotation.set(0, o.rotation.y, 0); }
      }
    }
    // El fuego
    if (estado === 'ardiendo') {
      tFuego += dt;
      const alto = Math.min(ALTO_MONIGOTE, tFuego * 0.85);              // sube de los pies a la cabeza
      const fuerza = Math.min(1, tFuego / 2.2) * (tFuego > 7.2 ? Math.max(0, 1 - (tFuego - 7.2) / 2.4) : 1);
      const n = Math.floor((260 + 420 * fuerza) * dt * 6);
      for (let i = 0; i < n; i++) {
        const y = Math.random() * Math.max(0.2, alto), a = Math.random() * Math.PI * 2, r = radioEn(y) * (0.6 + Math.random() * 0.55);
        tmp.set(Math.cos(a) * r, y, Math.sin(a) * r * 0.8);
        if (tFuego > 6.2) tmp.y *= Math.max(0.15, 1 - (tFuego - 6.2) / 1.6);   // al desarmarse, las llamas bajan
        emitir(fuego, tmp.x, tmp.y + 0.05, tmp.z, -tmp.x * 0.9 + (Math.random() - 0.5) * 0.2, 1 + Math.random() * 1.3, -tmp.z * 0.9 + (Math.random() - 0.5) * 0.2,
          0.35 + Math.random() * 0.45, 0.95, 0.42 + Math.random() * 0.28, 0.08);
      }
      if (Math.random() < 0.5 * fuerza) emitir(brasas, (Math.random() - 0.5) * 0.8, Math.random() * alto, (Math.random() - 0.5) * 0.6,
        (Math.random() - 0.5) * 0.8, 1.6 + Math.random() * 2, (Math.random() - 0.5) * 0.6, 1.4 + Math.random(), 1, 0.55, 0.15);
      if (Math.random() < 0.18 * fuerza) echarHumo((Math.random() - 0.5) * 0.5, alto + 0.4, (Math.random() - 0.5) * 0.4);
      fuegoLuz.intensity = (18 + Math.random() * 10) * fuerza;
      fuegoLuz.position.y = Math.max(0.5, alto * 0.55);
      // Se va quemando: los colores se apagan y brilla en naranja
      const carbon = Math.min(1, tFuego / 6);
      mono.materiales.forEach((mt) => {
        mt.color.copy(mt.userData.color0).lerp(negro, carbon * 0.92);
        mt.emissive.setRGB(0.6 * fuerza, 0.22 * fuerza, 0.02 * fuerza);
        mt.emissiveIntensity = 0.25 + Math.random() * 0.15;
      });
      if (sombreroSuelto) mono.sombrero.visible = tFuego < 5.5;
      // Se desarma en ceniza
      if (tFuego > 6.2) {
        const d = Math.min(1, (tFuego - 6.2) / 1.6);
        mono.cuerpo.scale.set(1 + d * 0.15, Math.max(0.02, 1 - d), 1 + d * 0.15);
        mono.cuerpo.position.y = -d * 0.05;
        ceniza.scale.setScalar(Math.max(0.001, d));
        ceniza.material.emissiveIntensity = 0.9 * d;
      }
      if (tFuego > 7.8 && mono.cuerpo.visible) mono.cuerpo.visible = false;
      if (tFuego > 9.6) { estado = 'ceniza'; fuegoLuz.intensity = 0; final(); }
    } else if (estado === 'ceniza') {
      ceniza.material.emissiveIntensity = 0.35 + Math.sin(performance.now() / 380) * 0.15;   // las brasas respiran
      if (Math.random() < 0.08) emitir(brasas, (Math.random() - 0.5) * 0.9, 0.3, (Math.random() - 0.5) * 0.6, (Math.random() - 0.5) * 0.3, 0.8 + Math.random(), 0, 1.2, 1, 0.5, 0.12);
    }
    moverSistema(fuego, dt, 0.9, 0.97, (s, i, kk) => {
      // amarillo → naranja → rojo → nada (aditivo: apagarse es ir a negro)
      const f = kk * 0.5;
      s.col[i * 3] = s.base[i * 3] * f; s.col[i * 3 + 1] = s.base[i * 3 + 1] * f * kk; s.col[i * 3 + 2] = s.base[i * 3 + 2] * f * kk;
    });
    moverSistema(brasas, dt, -0.4, 0.99, (s, i, kk) => { s.col[i * 3] = kk; s.col[i * 3 + 1] = 0.5 * kk; s.col[i * 3 + 2] = 0.12 * kk; });
    moverSistema(aserrin, dt, -6.5, 0.985, (s, i) => { s.col[i * 3] = s.base[i * 3]; s.col[i * 3 + 1] = s.base[i * 3 + 1]; s.col[i * 3 + 2] = s.base[i * 3 + 2]; });
    humos.forEach((h) => {
      if (h.vida <= 0) { h.sp.visible = false; return; }
      h.vida -= dt;
      const kk = Math.max(0, h.vida / h.dura);
      h.sp.position.x += h.vx * dt; h.sp.position.y += h.vy * dt;
      h.sp.scale.setScalar(0.6 + (1 - kk) * 2.2);
      h.sp.material.opacity = 0.45 * Math.sin(kk * Math.PI);
    });
  }

  // La cámara encuadra al monigote en el espacio libre: a la izquierda de la tabla
  // en pantallas anchas, encima de ella en el celular
  const TAN = Math.tan(THREE.MathUtils.degToRad(17));
  function medir() {
    const W = capa.clientWidth, H = capa.clientHeight;
    renderer.setSize(W, H, false);
    camara.aspect = W / H;
    const cab = capa.querySelector('.an3d__cab').getBoundingClientRect();
    const barra = capa.querySelector('.an3d__barra').getBoundingClientRect();
    const base = capa.getBoundingClientRect();
    const ancho = W > 760;
    let izq = 0, der = W, arriba = cab.bottom - base.top + 6, abajo = barra.top - base.top - 10;
    if (!lado.hidden) {
      const l = lado.getBoundingClientRect();
      if (ancho) der = l.left - base.left - 12; else abajo = l.top - base.top - 8;
    }
    const libreW = Math.max(120, der - izq), libreH = Math.max(160, abajo - arriba);
    // Cuánto mundo se ve de alto para que quepa con aire (alto 3.7, ancho 2)
    const visH = Math.max(4.6, 3.7 * H / (0.8 * libreH), 2.2 * H / (0.8 * libreW));
    const dist = visH / (2 * TAN);
    const cx = (izq + der) / 2, cy = (arriba + abajo) / 2;
    const ox = -(cx - W / 2) * visH / H, oy = 1.58 - (H / 2 - cy) * visH / H;
    camara.position.set(ox, oy + 0.55, dist);
    camara.lookAt(ox, oy, 0);
    camara.updateProjectionMatrix();
    if (quieto) dibujar();
  }
  function dibujar() { renderer.render(escena, camara); }
  medir();
  window.addEventListener('resize', medir);
  const obs = window.ResizeObserver ? new ResizeObserver(() => medir()) : null;
  if (obs) obs.observe(lado);

  let cuadro = 0, antes = performance.now();
  function bucle(t) {
    if (!vivo) return;
    const dt = Math.min(0.05, (t - antes) / 1000); antes = t;
    paso(dt);
    dibujar();
    cuadro = requestAnimationFrame(bucle);
  }
  if (quieto) dibujar(); else cuadro = requestAnimationFrame(bucle);

  /* ---- Cerrar y liberar todo ---- */
  function liberar(raiz) {
    raiz.traverse((o) => {
      if (o.geometry) o.geometry.dispose();
      if (o.material) [].concat(o.material).forEach((mt) => { if (mt.map) mt.map.dispose(); mt.dispose(); });
    });
  }
  function cerrar() {
    if (!vivo) return;
    vivo = false;
    cancelAnimationFrame(cuadro);
    clearInterval(reloj);
    clearTimeout(tEnvio);
    // Los golpes que faltaban por guardar se van aunque se cierre
    if (red.compartido && red.pendiente > 0 && navigator.sendBeacon) {
      const fd = new FormData();
      fd.append('accion', 'anioviejo_golpes');
      fd.append('golpes', String(Math.min(40, red.pendiente)));
      navigator.sendBeacon(URL_ACC, fd);
    }
    window.removeEventListener('resize', medir);
    if (obs) obs.disconnect();
    document.removeEventListener('keydown', tecla);
    liberar(escena);
    renderer.dispose();
    capa.remove();
    if (op.alCerrar) op.alCerrar();
  }
  function tecla(e) { if (e.key === 'Escape') cerrar(); }
  document.addEventListener('keydown', tecla);
  capa.querySelector('.an3d__cerrar').addEventListener('click', cerrar);
  capa.querySelector('.an3d__cerrar').focus();
  return { cerrar, encender };
}

/* La foto del monigote (PNG con fondo transparente) para la esquina y la ventana de cábalas */
export function foto(ancho = 360, alto = 560, anioViejo = new Date().getFullYear()) {
  const c = document.createElement('canvas');
  const r = new THREE.WebGLRenderer({ canvas: c, antialias: true, alpha: true, preserveDrawingBuffer: true });
  r.setPixelRatio(1);
  r.setSize(ancho, alto, false);
  r.outputColorSpace = THREE.SRGBColorSpace;
  r.toneMapping = THREE.NeutralToneMapping;
  const e = new THREE.Scene();
  e.add(new THREE.HemisphereLight(0xfff1dc, 0x2a1630, 1.2));
  const l = new THREE.DirectionalLight(0xffe2b8, 2.2); l.position.set(-3, 5, 6); e.add(l);
  const l2 = new THREE.DirectionalLight(0x9fb4ff, 1.1); l2.position.set(4, 3, -5); e.add(l2);
  const mono = armar(anioViejo);
  mono.cuerpo.rotation.y = 0.32;
  e.add(mono.cuerpo);
  const cam = new THREE.PerspectiveCamera(30, ancho / alto, 0.1, 50);
  cam.position.set(0, 1.75, 7.4);
  cam.lookAt(0, 1.62, 0);
  r.render(e, cam);
  const url = c.toDataURL('image/png');
  r.dispose();
  return url;
}
