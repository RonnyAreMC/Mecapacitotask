/* =========================================================
   El año viejo en 3D (three.js r187, el mismo de la Navidad: ../navidad/three.min.js).
   Un monigote a la ecuatoriana: careta pintada con bigote, sombrero de paja,
   camisa a cuadros rellena de aserrín, jean, zapatos y su cartel con el año.
     · Tocarlo = golpearlo: se bambolea como relleno que es, suelta aserrín y
       dice algo. Con el puño o con lo que tengas desbloqueado (palo, fierro,
       laptop, camareta: van por las tareas que terminaste en 7 días). Con el
       daño de todos pierde el sombrero, los lentes, un brazo… y al final se cae.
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
// Según con qué le pegaste (a veces; si no, una de las de arriba)
const FRASES_H = {
  palo: ['¿Con palo? Ni que fuera piñata.', 'Ese palo era de la escoba de la oficina.'],
  fierro: ['¡Fierro! Eso no estaba en la estimación.', 'Ese fierro sobró de la obra de al lado.'],
  laptop: ['¡Esa laptop tenía el único backup!', 'Ahí se fue el deploy de mañana.', 'Ctrl+Z, Ctrl+Z…'],
  camareta: ['Eso se escuchó hasta en producción.', '¿Qué? No escucho nada.']
};
// Lo que dice la mascota de Claude Code cuando le pegan
const FRASES_CLAUDE = [
  '¡Tienes toda la razón!',
  'Déjame revisar eso…',
  '¿Quieres que lo arregle?',
  'Ese golpe no pasó los tests.',
  'Compactando la conversación…',
  'Pensando… pensando…',
  'Listo. Bueno, casi.',
  '¿Permitir este golpe? Sí / Sí, y no preguntes más / No',
  'Interrumpido por el usuario.',
  'Ese golpe ya consumió el 40 % de tu límite semanal.'
];
// Según cómo le estén pegando: muy seguido, cuando ya le queda poco y cuando ya no tiene vida
const FRASES_CLAUDE_RAPIDO = [
  'Error 429: demasiados golpes. Espera un ratito.',
  'Vas muy rápido. Intenta de nuevo en unos segundos.',
  'Estoy sobrecargado. Reintentando en 3… 2…'
];
const FRASES_CLAUDE_POCA = [
  'Te queda el 10 % de tu límite semanal.',
  'Uso alto: tu límite se reinicia a las 5 p. m.',
  'Ya casi no me quedan tokens.'
];
const FRASES_CLAUDE_SIN = [
  'Límite alcanzado. Regresa la otra semana.',
  'Límite de uso alcanzado. Se reinicia el 1 de enero.',
  'Sin tokens. Vuelve el próximo año.',
  'Error 529: sobrecargado. Intenta más tarde.'
];
const DICE_C = {
  gorro: '¡Mi sombrerito! Ni lo había commiteado.',
  ojo: 'No veo bien… ¿eso era un bug o un feature?',
  brazo: 'Tranquilo, sigo con un solo bracito.',
  pata: 'Me quedan tres patas y todo el contexto.',
  ko: 'Necesito compactar la conversación…',
  muerto: 'Límite alcanzado. Regresa el próximo año.'
};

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
  // Patillas medio canosas delante de las orejas (el pelo de arriba va aparte, en 3D)
  for (const s of [-1, 1]) {
    const x0 = cx + s * 222;
    g.fillStyle = '#2E2925'; g.beginPath(); g.ellipse(x0, h * 0.41, 17, 42, 0, 0, Math.PI * 2); g.fill();
    for (let i = 0; i < 46; i++) {
      const x = x0 + (Math.random() - 0.5) * 24, y = h * 0.33 + Math.random() * 74;
      g.strokeStyle = Math.random() < 0.45 ? 'rgba(206,202,196,.8)' : 'rgba(20,16,14,.7)'; g.lineWidth = 1.6;
      g.beginPath(); g.moveTo(x, y); g.lineTo(x + (Math.random() - 0.5) * 3, y + 7 + Math.random() * 8); g.stroke();
    }
  }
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
  // con sus canas
  for (let i = 0; i < 80; i++) {
    const s = Math.random() < 0.5 ? -1 : 1, t = Math.random(), x = cx + s * (6 + t * 76), y = cy + 36 + t * 14 + (Math.random() - 0.5) * 7;
    g.strokeStyle = Math.random() < 0.4 ? 'rgba(196,192,186,.8)' : 'rgba(58,48,42,.6)'; g.lineWidth = 1.4;
    g.beginPath(); g.moveTo(x, y); g.lineTo(x + s * 6, y + 3); g.stroke();
  }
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
// Pelo medio canoso: negro con canas (más en las sienes), hebras peinadas de lado
const texPelo = () => lienzo(512, 256, (g, w, h) => {
  g.fillStyle = '#2B2927'; g.fillRect(0, 0, w, h);
  for (let i = 0; i < 3400; i++) {
    const x = Math.random() * w, y = Math.random() * h;
    const sien = Math.max(0, 1 - Math.min(Math.abs(x / w - 0.25), Math.abs(x / w - 0.75)) * 6);
    const c = Math.random();
    g.strokeStyle = c < 0.2 + sien * 0.22 ? 'rgba(214,211,206,.88)' : c < 0.44 + sien * 0.16 ? 'rgba(140,136,131,.85)' : 'rgba(16,14,13,.8)';
    g.lineWidth = 1 + Math.random() * 0.8;
    const l = 10 + Math.random() * 18;
    g.beginPath(); g.moveTo(x, y); g.quadraticCurveTo(x + l * 0.5, y + (Math.random() - 0.5) * 4, x + l, y + l * 0.25); g.stroke();
  }
  // La raya, a la izquierda
  g.strokeStyle = 'rgba(214,170,130,.5)'; g.lineWidth = 2.2;
  g.beginPath(); g.moveTo(w * 0.41, 2); g.lineTo(w * 0.415, h * 0.24); g.stroke();
});
function grietas(g, x0, y0, n, largo) {
  for (let i = 0; i < n; i++) {
    let a = (i / n) * Math.PI * 2 + Math.random() * 0.5, x = x0, y = y0;
    g.beginPath(); g.moveTo(x, y);
    for (let k = 0; k < 4; k++) { a += (Math.random() - 0.5) * 0.7; x += Math.cos(a) * largo / 4; y += Math.sin(a) * largo / 4; g.lineTo(x, y); }
    g.stroke();
  }
}
const texGrieta = () => lienzo(128, 128, (g) => {
  g.strokeStyle = 'rgba(255,255,255,.9)'; g.lineWidth = 2; grietas(g, 74, 50, 7, 74);
  g.lineWidth = 1.2; g.beginPath(); g.arc(74, 50, 15, 0, Math.PI * 2); g.stroke();
});
const texCurita = () => lienzo(128, 40, (g, w, h) => {
  g.fillStyle = '#E3B487'; g.beginPath();
  if (g.roundRect) g.roundRect(0, 0, w, h, 18); else g.rect(0, 0, w, h);
  g.fill();
  g.fillStyle = '#F6DDBF'; g.fillRect(w * 0.36, 6, w * 0.28, h - 12);
  g.fillStyle = 'rgba(150,100,60,.35)';
  for (let x = 10; x < w - 8; x += 8) for (let y = 9; y < h - 6; y += 10) if (x < w * 0.33 || x > w * 0.67) g.fillRect(x, y, 2, 2);
});
const texMadera = () => lienzo(64, 256, (g, w, h) => {
  g.fillStyle = '#9A6A3A'; g.fillRect(0, 0, w, h);
  for (let i = 0; i < 26; i++) {
    g.strokeStyle = 'rgba(' + (Math.random() < 0.5 ? '70,40,15' : '190,140,80') + ',' + (0.15 + Math.random() * 0.25).toFixed(2) + ')';
    g.lineWidth = 1 + Math.random() * 2;
    const x = Math.random() * w;
    g.beginPath(); g.moveTo(x, 0); g.bezierCurveTo(x + 6, h * 0.3, x - 6, h * 0.7, x + 3, h); g.stroke();
  }
});
const texTeclado = () => lienzo(256, 128, (g, w, h) => {
  g.fillStyle = '#2B2F38'; g.fillRect(0, 0, w, h);
  g.fillStyle = '#14161B';
  for (let f = 0; f < 5; f++) for (let c = 0; c < 13; c++) g.fillRect(8 + c * 18.6, 8 + f * 18, 15, 14);
  g.fillRect(60, 100, 136, 14);
});
// La pantalla de la laptop: código, y al golpe el pantallazo azul con su grieta
function pintarPantalla(c, rota) {
  const g = c.getContext('2d'), w = c.width, h = c.height;
  if (!rota) {
    g.fillStyle = '#1E1E2E'; g.fillRect(0, 0, w, h);
    g.fillStyle = '#2A2A3C'; g.fillRect(0, 0, w, 18);
    const col = ['#C792EA', '#82AAFF', '#C3E88D', '#F78C6C', '#89DDFF', '#FFCB6B'];
    for (let i = 0, y = 32; i < 9; i++, y += 18) {
      let x = 14 + (i % 4) * 16;
      for (let k = 0; k < 2 + (i * 7) % 3; k++) { const l = 22 + ((i * 13 + k * 29) % 56); g.fillStyle = col[(i + k) % col.length]; g.fillRect(x, y, l, 8); x += l + 8; }
    }
  } else {
    g.fillStyle = '#0B6FCF'; g.fillRect(0, 0, w, h);
    g.fillStyle = '#fff';
    g.font = '700 50px "Segoe UI", system-ui, sans-serif'; g.fillText(':(', 18, 64);
    g.font = '600 15px "Segoe UI", system-ui, sans-serif'; g.fillText('Tu año tuvo un problema y', 18, 104); g.fillText('necesita reiniciarse.', 18, 124);
    g.font = '500 12px "Segoe UI", system-ui, sans-serif'; g.fillText('Se reinicia el 1 de enero', 18, 156);
    g.strokeStyle = 'rgba(255,255,255,.9)'; g.lineWidth = 1.6; grietas(g, w * 0.66, h * 0.42, 9, 150);
  }
}
// Un ojo morado (se pinta sobre la careta)
function ojoMorado(tex) {
  const c = tex.image, g = c.getContext('2d'), x = c.width / 2 + 50, y = c.height * 0.5 - 14;
  const r = g.createRadialGradient(x, y, 16, x, y, 52);
  r.addColorStop(0, 'rgba(86,38,118,.8)'); r.addColorStop(0.55, 'rgba(110,50,130,.45)'); r.addColorStop(1, 'rgba(110,50,130,0)');
  g.save(); g.fillStyle = r; g.beginPath();
  g.ellipse(x, y, 52, 44, 0, 0, Math.PI * 2); g.ellipse(x, y, 25, 20, 0, 0, Math.PI * 2);
  g.fill('evenodd'); g.restore();
  tex.needsUpdate = true;
}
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
    piel: liso(0xEBBE93, { roughness: 0.75 }), relleno: liso(0xE3C04F, { roughness: 1 }), cuerda: liso(0x8B6B3A),
    pelo: tela(texPelo(), { roughness: 0.85 }), marco: liso(0x15110E, { roughness: 0.35 }),
    vidrio: new THREE.MeshStandardMaterial({ color: 0xBFE3FF, transparent: true, opacity: 0.22, roughness: 0.05, metalness: 0.2, depthWrite: false }),
    grieta: new THREE.MeshStandardMaterial({ map: texGrieta(), transparent: true, depthWrite: false, roughness: 0.3 }),   // (estándar: al quemarse todos llevan «emissive»)
    curita: tela(texCurita(), { transparent: true, alphaTest: 0.4, roughness: 0.8 })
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
  // El cartel colgado del cuello (gira desde su esquina derecha: si se rompe la otra cuerda, queda colgando)
  const cartelG = new THREE.Group();
  cartelG.position.set(0.45, 1.74, 0.44);
  cartelG.rotation.set(-0.08, 0, 0.06);
  cartelG.add(malla(new THREE.PlaneGeometry(0.92, 0.46), m.cartel, -0.46, -0.23, 0));
  cuerpo.add(cartelG);
  const cuerdas = [];
  for (const s of [-1, 1]) {
    const cuerda = malla(new THREE.CylinderGeometry(0.008, 0.008, 0.62, 4), m.cuerda, s * 0.3, 1.92, 0.32);
    cuerda.rotation.set(-0.5, 0, -s * 0.55);
    cuerpo.add(cuerda);
    cuerdas.push(cuerda);
  }
  // El muñón: relleno asomando del hombro (se ve cuando se le cae el brazo)
  const munon = new THREE.Group();
  munon.position.set(-0.62, 1.86, 0);
  const bola = malla(new THREE.SphereGeometry(0.14, 14, 10), m.relleno);
  bola.scale.set(0.55, 1, 1);
  munon.add(bola);
  for (let i = 0; i < 9; i++) {
    const paja = malla(new THREE.CylinderGeometry(0.012, 0.012, 0.26, 4), m.relleno, -0.08, (Math.random() - 0.5) * 0.14, (Math.random() - 0.5) * 0.14);
    paja.rotation.set((Math.random() - 0.5) * 0.8, 0, Math.PI / 2 + (Math.random() - 0.5) * 0.9);
    munon.add(paja);
  }
  munon.visible = false;
  cuerpo.add(munon);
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
  // El pelo: cubre arriba, los costados y la nuca (nada de calvo); frente alta
  const peloG = new THREE.SphereGeometry(1, 48, 34, 0, Math.PI * 2, 0, Math.PI * 0.86);
  {
    const pa = peloG.attributes.position;
    for (let i = 0; i < pa.count; i++) {
      const x = pa.getX(i), y = pa.getY(i), z = pa.getZ(i);
      const fi = Math.atan2(z, -x);                       // ángulo de la esfera
      const lado = Math.abs(Math.atan2(-z, x)) / Math.PI; // ya girada: 0 la frente, .5 las orejas, 1 la nuca
      // hasta dónde baja: frente alta (0.7), justo encima de las orejas (1.42) y hasta la nuca (2.6)
      const tope = lado < 0.5 ? 0.7 + 1.44 * lado : 1.42 + 1.18 * Math.pow((lado - 0.5) / 0.5, 0.75);
      const th = Math.min(Math.acos(Math.max(-1, Math.min(1, y))), tope);
      const r = 0.446 + 0.032 * Math.max(0, Math.cos(th));
      pa.setXYZ(i, -r * Math.cos(fi) * Math.sin(th), r * Math.cos(th), r * Math.sin(fi) * Math.sin(th));
    }
    peloG.computeVertexNormals();
  }
  const pelo = malla(peloG, m.pelo);
  pelo.rotation.y = -Math.PI / 2;
  pelo.scale.set(1, 1.08, 0.96);
  cabeza.add(pelo);
  // El copete peinado hacia la derecha (debajo del sombrero no cabe: sale cuando se le vuela)
  const copete = new THREE.Group();
  const onda = malla(new THREE.SphereGeometry(1, 24, 16), m.pelo, 0.05, 0.42, 0.19);
  onda.scale.set(0.27, 0.085, 0.18); onda.rotation.set(-0.6, 0, -0.3);
  copete.add(onda);
  const punta = malla(new THREE.SphereGeometry(1, 18, 12), m.pelo, 0.28, 0.33, 0.21);
  punta.scale.set(0.14, 0.07, 0.13); punta.rotation.set(-0.45, 0, -0.75);
  copete.add(punta);
  copete.visible = false;
  cabeza.add(copete);
  // Lentes de programador: armazón negro grueso
  const lentes = new THREE.Group();
  lentes.position.set(0, 0.045, 0.425);
  for (const s of [-1, 1]) {
    const aro = malla(new THREE.TorusGeometry(0.09, 0.016, 8, 32), m.marco, s * 0.136, 0, 0);
    aro.scale.set(1.12, 0.86, 1); aro.rotation.y = s * 0.28;
    lentes.add(aro);
    const luna = malla(new THREE.CircleGeometry(0.09, 28), m.vidrio, s * 0.136, 0, 0.002);
    luna.scale.set(1.12, 0.86, 1); luna.rotation.y = s * 0.28;
    lentes.add(luna);
    const patilla = new THREE.CatmullRomCurve3([new THREE.Vector3(s * 0.24, 0.015, -0.035), new THREE.Vector3(s * 0.37, 0.02, -0.12),
      new THREE.Vector3(s * 0.45, 0.01, -0.31), new THREE.Vector3(s * 0.456, -0.01, -0.45)]);
    lentes.add(malla(new THREE.TubeGeometry(patilla, 16, 0.012, 6), m.marco));
  }
  const puente = malla(new THREE.CylinderGeometry(0.012, 0.012, 0.08, 6), m.marco, 0, 0.022, 0.014);
  puente.rotation.z = Math.PI / 2;
  lentes.add(puente);
  const grieta = malla(new THREE.CircleGeometry(0.09, 28), m.grieta, 0.136, 0, 0.006);
  grieta.scale.set(1.12, 0.86, 1); grieta.rotation.y = 0.28;
  grieta.visible = false;
  lentes.add(grieta);
  cabeza.add(lentes);
  // La curita en cruz (sale con el golpe en la careta)
  const curita = new THREE.Group();
  curita.position.set(-0.17, 0.2, 0.366);
  curita.quaternion.setFromUnitVectors(new THREE.Vector3(0, 0, 1), new THREE.Vector3(-0.953, 0.886, 1.849).normalize());
  for (const a of [0.6, -0.6]) {
    const tira = malla(new THREE.PlaneGeometry(0.2, 0.0625), m.curita, 0, 0, a > 0 ? 0 : 0.002);
    tira.rotation.z = a;
    curita.add(tira);
  }
  curita.visible = false;
  cabeza.add(curita);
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
  return { cuerpo, cabeza, sombrero, brazos, materiales, torso, cartelG, cuerdas, munon, copete, lentes, grieta, curita, texCara: m.cara.map };
}

/* ---------- La mascota de Claude Code, también de año viejo: un bloque naranja con sus
   dos ojitos, los bracitos a los lados y cuatro patitas (más sombrerito y cartel) ---------- */
function armarClaude(anioViejo) {
  const liso = (hex, o = {}) => new THREE.MeshStandardMaterial({ color: hex, roughness: 0.62, metalness: 0, ...o });
  const m = {
    piel: liso(0xD97757), ojo: liso(0x1B1B1B, { roughness: 0.4 }), cinta: liso(0x2A1A10),
    paja: new THREE.MeshStandardMaterial({ map: texPaja(), roughness: 0.95 }),
    cartel: new THREE.MeshStandardMaterial({ map: texCartel(anioViejo), roughness: 0.9 })
  };
  const caja = (w, h, d, mat, x, y, z, r = 0.04) => { const o = new THREE.Mesh(new RoundedBoxGeometry(w, h, d, 2, r), mat); o.position.set(x, y, z); return o; };
  const cuerpo = new THREE.Group();     // el pivote, en las patas
  const patas = [-0.58, -0.3, 0.3, 0.58].map((x) => { const o = caja(0.16, 0.34, 0.2, m.piel, x, 0.17, 0, 0.03); cuerpo.add(o); return o; });
  cuerpo.add(caja(1.5, 1.0, 0.9, m.piel, 0, 0.84, 0, 0.07));
  const brazos = [-1, 1].map((s) => { const o = caja(0.28, 0.26, 0.42, m.piel, s * 0.88, 0.72, 0, 0.04); cuerpo.add(o); return o; });
  const ojos = [-1, 1].map((s) => { const o = caja(0.11, 0.26, 0.05, m.ojo, s * 0.32, 1.06, 0.45, 0.015); cuerpo.add(o); return o; });
  // Los ojos en X, para cuando se quede sin vida
  const equis = [-1, 1].map((s) => {
    const g = new THREE.Group();
    g.position.set(s * 0.32, 1.06, 0.47);
    for (const a of [0.75, -0.75]) { const t = caja(0.05, 0.3, 0.03, m.ojo, 0, 0, 0, 0.01); t.rotation.z = a; g.add(t); }
    g.visible = false;
    cuerpo.add(g);
    return g;
  });
  const cartel = new THREE.Mesh(new THREE.PlaneGeometry(0.72, 0.36), m.cartel);
  cartel.position.set(0, 0.6, 0.462); cartel.rotation.set(-0.04, 0, -0.05);
  cuerpo.add(cartel);
  const sombrero = new THREE.Group();
  sombrero.position.set(0.18, 1.35, 0); sombrero.rotation.z = -0.12;
  sombrero.add(new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.44, 0.035, 32), m.paja));
  const copa = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.24, 0.26, 24), m.paja); copa.position.y = 0.14; sombrero.add(copa);
  const cinta = new THREE.Mesh(new THREE.CylinderGeometry(0.245, 0.245, 0.06, 24), m.cinta); cinta.position.y = 0.05; sombrero.add(cinta);
  cuerpo.add(sombrero);
  cuerpo.traverse((o) => { if (o.isMesh) o.userData.claude = true; });
  const materiales = Object.values(m);
  materiales.forEach((x) => { x.userData.color0 = x.color.clone(); });
  return { cuerpo, patas, brazos, ojos, equis, sombrero, materiales };
}

/* ---------- La escena ---------- */
// Es uno solo para todo el equipo: con los golpes de todos se va desarmando
// Tiene su vida (Ajustes → Año nuevo; llega con la tabla). Con el daño de todos se le vuela el
// sombrero, se le cae la careta, se le tuercen los lentes, ojo morado, se le cae un brazo, se le
// descuelga el cartel, queda K.O. a los tres cuartos y, sin vida, se va al piso
let VIDA = 40000;
const ETAPAS = [
  ['sombrero', (v) => Math.min(40, Math.round(v * 0.1))],
  ['careta', (v) => Math.min(120, Math.round(v * 0.3))],
  ['lentes', (v) => Math.round(v * 0.12)],
  ['ojo', (v) => Math.round(v * 0.22)],
  ['brazo', (v) => Math.round(v * 0.35)],
  ['cartel', (v) => Math.round(v * 0.5)],
  ['ko', (v) => Math.round(v * 0.75)],
  ['muerto', (v) => v]
];
const etapasDe = (v) => ETAPAS.map(([id, f], i) => ({ id, en: f(v), i })).sort((a, b) => a.en - b.en || a.i - b.i);
// La mascota de Claude Code tiene menos vida: pierde el sombrerito, se le hincha un ojo, se le cae
// un bracito y una pata (queda chueca), K.O. y, sin vida, se va de lado con los ojos en X
let VIDA_C = 10000;
const ETAPAS_C = [
  ['gorro', (v) => Math.min(30, Math.round(v * 0.05))],
  ['ojo', (v) => Math.round(v * 0.25)],
  ['brazo', (v) => Math.round(v * 0.4)],
  ['pata', (v) => Math.round(v * 0.6)],
  ['ko', (v) => Math.round(v * 0.8)],
  ['muerto', (v) => v]
];
const etapasDeC = (v) => ETAPAS_C.map(([id, f], i) => ({ id, en: f(v), i })).sort((a, b) => a.en - b.en || a.i - b.i);
// Con qué se le pega: lo que mandan (daño, tareas, si está libre) llega del panel; aquí va cómo se ve
const HERR = {
  puno: { nombre: 'Puño', dano: 1, tareas: 0, libre: true, espera: 0, fuerza: 1 },
  palo: { nombre: 'Palo', dano: 3, tareas: 1, libre: false, espera: 260, fuerza: 1.35 },
  fierro: { nombre: 'Fierro', dano: 6, tareas: 5, libre: false, espera: 360, fuerza: 1.6 },
  laptop: { nombre: 'Laptop', dano: 12, tareas: 10, libre: false, espera: 620, fuerza: 1.9 },
  camareta: { nombre: 'Camareta', dano: 30, tareas: 20, libre: false, espera: 1500, fuerza: 2.6 }
};
const CON = { palo: 'el palo', fierro: 'el fierro', laptop: 'la laptop', camareta: 'la camareta' };
// Azar con semilla: la ciudad y las estrellas salen iguales cada vez
const semilla = (s) => () => { s = (s * 16807) % 2147483647; return (s - 1) / 2147483646; };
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
  const trazo = (d) => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const ICONO = {
    puno: icoPuno.replace('width="16" height="16"', 'width="20" height="20"'),
    palo: trazo('<path d="M5 19 19 5"/><path d="M10.5 13.5 8 12.2"/>'),
    fierro: trazo('<path d="M5 19 19 5"/><path d="m8 14 2 2M11 11l2 2M14 8l2 2"/>'),
    laptop: trazo('<rect x="5" y="5" width="14" height="10" rx="1.5"/><path d="M3 19h18"/>'),
    camareta: trazo('<rect x="8" y="10" width="7" height="11" rx="1.5"/><path d="M11.5 10c0-3 1.5-4.5 4-5"/><path d="M18 3l.6 1.4M20.5 5.5l-1.4.4M17.6 6.6l1 .9"/>')
  };
  const icoCandado = '<svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
  const icoLlama = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2c.6 3.2-1.2 5-2.6 6.6C8 10.2 7 11.8 7 14a5 5 0 0 0 10 0c0-2.2-1.1-3.4-1.9-4.6-.3 1.4-1 2.3-2 2.8.4-3.6-.5-7.4-1.1-10.2z"/></svg>';
  capa.innerHTML = '<div class="an3d__fondo" aria-hidden="true"><div class="an3d__estrellas"></div><div class="an3d__luna"></div>'
    + '<canvas class="an3d__cohetes"></canvas><div class="an3d__ciudad"></div></div>'
    + '<canvas class="an3d__lienzo" aria-label="El monigote del año viejo: tócalo para pegarle"></canvas>'
    + '<div class="an3d__burbujas" aria-live="polite"></div>'
    + '<header class="an3d__cab"><div><h2>El año viejo ' + VIEJO + '</h2>'
    + '<p>Uno solo para todo el equipo: tócalo para pegarle o arrástralo para girarlo. Abajo eliges con qué darle.</p></div>'
    + '<button type="button" class="mc-btn mc-btn--ghost mc-btn--md an3d__cerrar"><span class="mc-btn__label">Cerrar</span></button></header>'
    + '<div class="an3d__vida" data-vida hidden role="meter" aria-label="Vida del año viejo" aria-valuemin="0">'
    + '<div class="an3d__vida-cab"><b>Vida del año viejo</b><span data-vida-n></span></div>'
    + '<div class="an3d__vida-barra"><i class="an3d__vida-sombra"></i><i class="an3d__vida-llena"></i></div>'
    + '<div class="an3d__vida-c" data-vida-c hidden role="meter" aria-label="Vida de la mascota de Claude Code" aria-valuemin="0">'
    + '<div class="an3d__vida-cab"><b>Claude Code</b><span data-vida-cn></span></div>'
    + '<div class="an3d__vida-barra"><i class="an3d__vida-sombra"></i><i class="an3d__vida-llena"></i></div></div></div>'
    + '<aside class="an3d__lado">'
    + '<section class="an3d__testamento" hidden><h3>Testamento del año viejo ' + VIEJO + '</h3><ol>'
    + (op.testamento || []).map((t) => '<li>' + esc(t) + '</li>').join('') + '</ol></section>'
    + '<section class="an3d__tabla"><h3>Quién le ha pegado más</h3><p class="an3d__resumen" data-resumen>Cargando la tabla…</p>'
    + '<table><thead><tr><th scope="col">#</th><th scope="col">Persona</th><th scope="col">Daño</th></tr></thead><tbody data-filas></tbody></table></section>'
    + '</aside>'
    + '<p class="an3d__feliz" aria-live="polite">¡Feliz ' + ANIO + '!</p>'
    + '<div class="an3d__herr" data-herr hidden role="group" aria-label="Con qué le pegas"><span class="an3d__herr-cab" data-herr-cab></span><div class="an3d__herr-lista" data-herr-lista></div></div>'
    + '<div class="an3d__barra"><span class="an3d__golpes"><span data-golpes-ico>' + icoPuno + '</span><span data-golpes>Aún no le pegas</span></span>'
    + '<button type="button" class="mc-btn mc-btn--md an3d__fuego" data-fuego>' + icoLlama + '<span class="mc-btn__label">Prenderle fuego</span></button>'
    + '<button type="button" class="mc-btn mc-btn--ghost mc-btn--md an3d__otro" data-otro hidden><span class="mc-btn__label">Armar otro</span></button></div>';
  document.body.appendChild(capa);
  const lienzoEl = capa.querySelector('canvas.an3d__lienzo');
  const vidaEl = capa.querySelector('[data-vida]');
  const vidaN = capa.querySelector('[data-vida-n]');
  const vidaLlena = capa.querySelector('.an3d__vida-llena');
  const vidaSombra = capa.querySelector('.an3d__vida-sombra');
  const vidaC = capa.querySelector('[data-vida-c]');
  const vidaCN = capa.querySelector('[data-vida-cn]');
  const vidaCLlena = vidaC.querySelector('.an3d__vida-llena');
  const vidaCSombra = vidaC.querySelector('.an3d__vida-sombra');
  const estrellas = capa.querySelector('.an3d__estrellas');
  const luna = capa.querySelector('.an3d__luna');
  const ciudad = capa.querySelector('.an3d__ciudad');
  const cohetesEl = capa.querySelector('.an3d__cohetes');
  const cohetesCtx = cohetesEl.getContext('2d');
  const burbujas = capa.querySelector('.an3d__burbujas');
  const golpesEl = capa.querySelector('[data-golpes]');
  const golpesIco = capa.querySelector('[data-golpes-ico]');
  const herrEl = capa.querySelector('[data-herr]');
  const herrCab = capa.querySelector('[data-herr-cab]');
  const herrLista = capa.querySelector('[data-herr-lista]');
  const barraEl = capa.querySelector('.an3d__barra');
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
  const camara = new THREE.PerspectiveCamera(34, 1, 0.1, 600);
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
  // La noche: la calle se pierde en la neblina del horizonte, del mismo color que el cielo de atrás
  const HORIZONTE = 0x2B1B3D;
  escena.fog = new THREE.Fog(HORIZONTE, 20, 70);
  const calle = new THREE.Mesh(new THREE.PlaneGeometry(400, 400), new THREE.MeshStandardMaterial({ color: 0x0E0A17, roughness: 1 }));
  calle.material.toneMapped = false;   // que el borde lejano sea justo el color del cielo
  calle.rotation.x = -Math.PI / 2;
  calle.position.y = -0.245;
  escena.add(calle);
  // La luz del poste: un charco tibio alrededor de la tarima
  const charco = new THREE.Mesh(new THREE.PlaneGeometry(10, 10), new THREE.MeshBasicMaterial({ map: lienzo(256, 256, (g, w, h) => {
    const r = g.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, w / 2);
    r.addColorStop(0, 'rgba(255,196,120,.30)'); r.addColorStop(0.5, 'rgba(255,170,90,.10)'); r.addColorStop(1, 'rgba(255,170,90,0)');
    g.fillStyle = r; g.fillRect(0, 0, w, h);
  }), transparent: true, depthWrite: false, blending: THREE.AdditiveBlending }));
  charco.rotation.x = -Math.PI / 2;
  charco.position.y = -0.242;
  escena.add(charco);
  // El piso: una sombra suave y la tarima de madera
  const suelo = new THREE.Mesh(new THREE.PlaneGeometry(6, 6), new THREE.MeshBasicMaterial({ map: texSuelo(), transparent: true, depthWrite: false }));
  suelo.rotation.x = -Math.PI / 2;
  suelo.position.y = -0.238;
  escena.add(suelo);
  const sombraTirado = new THREE.Mesh(new THREE.PlaneGeometry(4.4, 1.7), new THREE.MeshBasicMaterial({ map: texSuelo(), transparent: true, depthWrite: false, opacity: 0 }));
  sombraTirado.visible = false;
  escena.add(sombraTirado);
  const tarima = new THREE.Mesh(new RoundedBoxGeometry(1.9, 0.24, 1.2, 3, 0.05), new THREE.MeshStandardMaterial({ color: 0x7A4B24, roughness: 0.85 }));
  tarima.position.y = -0.12;
  escena.add(tarima);
  let hayClaude = false;   // la mascota de Claude Code al lado (lo dice el panel con la tabla)
  const CL_X = 2.9, CL_Z = 0.1;
  const pisoEn = (x, z) => ((Math.abs(x) < 0.95 && Math.abs(z) < 0.6) || (hayClaude && Math.abs(x - CL_X) < 0.85 && Math.abs(z - CL_Z) < 0.55) ? 0.03 : -0.21);

  let mono = armar(VIEJO);
  escena.add(mono.cuerpo);
  const clRaiz = new THREE.Group();
  clRaiz.position.set(CL_X, 0, CL_Z);
  clRaiz.rotation.y = -0.28;
  clRaiz.visible = false;
  escena.add(clRaiz);
  const clTarima = new THREE.Mesh(new RoundedBoxGeometry(1.7, 0.24, 1.1, 3, 0.05), tarima.material);
  clTarima.position.y = -0.12;
  clRaiz.add(clTarima);
  const clSombra = new THREE.Mesh(new THREE.PlaneGeometry(3.4, 2.6), new THREE.MeshBasicMaterial({ map: texSuelo(), transparent: true, depthWrite: false }));
  clSombra.rotation.x = -Math.PI / 2; clSombra.position.y = -0.238;
  clRaiz.add(clSombra);
  let clau = armarClaude(VIEJO);
  clRaiz.add(clau.cuerpo);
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
  const cenizaC = new THREE.Mesh(montonG, ceniza.material);   // la de la mascota (comparten el brillo de las brasas)
  cenizaC.scale.setScalar(0.001);
  escena.add(cenizaC);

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
  const fuego = sistema(quieto ? 1 : 2000, 0.62, true);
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
  const ACOSTADO = Math.PI / 2, ALZA_TIRADO = 0.36;   // de lado, con el costado sobre la calle
  const fis = { ax: 0, az: 0, vx: 0, vz: 0, restoX: 0, restoZ: 0, cx: 0, cz: 0, cvx: 0, cvz: 0, cabezaResto: 0, sq: 0, vsq: 0, alza: 0 };
  let sombreroSuelto = null, brazoSuelto = null, ko = false, muerto = false, hundir = 0;
  const cartelFis = { a: 0.06, v: 0, meta: 0.06 };   // la esquina que queda: 0.06 colgado de las dos cuerdas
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
  function frase(id) {
    const propias = FRASES_H[id];
    if (propias && Math.random() < 0.5) return propias[Math.floor(Math.random() * propias.length)];
    let i;
    do { i = Math.floor(Math.random() * FRASES.length); } while (i === ultimaFrase && FRASES.length > 1);
    ultimaFrase = i;
    return FRASES[i];
  }

  /* ---- Lo que le pasa con los golpes de todos ---- */
  const vistas = new Set();
  function soltarSombrero(animar) {
    if (sombreroSuelto) return;
    const p = new THREE.Vector3(); mono.sombrero.getWorldPosition(p);
    const q = new THREE.Quaternion(); mono.sombrero.getWorldQuaternion(q);
    mono.cabeza.remove(mono.sombrero);
    escena.add(mono.sombrero);
    mono.copete.visible = true;
    if (animar) {
      mono.sombrero.position.copy(p); mono.sombrero.quaternion.copy(q);
      sombreroSuelto = { vx: (Math.random() > 0.5 ? 1 : -1) * (1.2 + Math.random()), vy: 3.2, vz: 0.6, giro: 6 + Math.random() * 4, quieto: false };
    } else {
      // Ya estaba en el piso desde antes
      if (hayClaude) mono.sombrero.position.set(1.45, pisoEn(1.45, 1.05), 1.05);
      else mono.sombrero.position.set(1.55, pisoEn(1.55, -0.3), -0.3);
      mono.sombrero.rotation.set(0, 0.5, 0);
      sombreroSuelto = { quieto: true };
    }
  }
  // Se le cae el brazo derecho (el de tu izquierda) y queda en la calle
  const BRAZO_P = new THREE.Vector3(-0.98, -0.095, 0.82);
  const BRAZO_Q = new THREE.Quaternion().setFromEuler(new THREE.Euler(0, 0.35, -Math.PI / 2));
  function soltarBrazo(animar) {
    if (brazoSuelto) return;
    const o = mono.brazos[0];
    mono.cuerpo.updateMatrixWorld();
    const p = new THREE.Vector3(), q = new THREE.Quaternion();
    o.getWorldPosition(p); o.getWorldQuaternion(q);
    mono.cuerpo.remove(o);
    escena.add(o);
    mono.munon.visible = true;
    if (animar) { o.position.copy(p); o.quaternion.copy(q); brazoSuelto = { o, p0: p, q0: q, t: 0 }; }
    else { o.position.copy(BRAZO_P); o.quaternion.copy(BRAZO_Q); brazoSuelto = { o, t: 1 }; }
  }
  function etapa(id, animar, donde) {
    if (quieto) animar = false;
    const d = donde || enCabeza();
    if (id === 'sombrero') {
      soltarSombrero(animar);
      if (animar) decir('¡Mi sombrero! Ese era del 2019.', d.x, d.y - 30);
    } else if (id === 'careta') {
      fis.cabezaResto = 0.38;
      mono.curita.visible = true;
      if (!animar) fis.cz = 0.38;
      else decir('Ya no siento la careta.', d.x, d.y - 30);
    } else if (id === 'lentes') {
      mono.lentes.position.set(0.01, 0.012, 0.43);
      mono.lentes.rotation.set(0.08, 0, 0.17);
      mono.grieta.visible = true;
      if (animar) decir('¡Mis lentes! Ahora sí no veo ni los bugs.', d.x, d.y - 30);
    } else if (id === 'ojo') {
      ojoMorado(mono.texCara);
      if (animar) decir('Ese ojo morado va para la retro.', d.x, d.y - 30);
    } else if (id === 'brazo') {
      soltarBrazo(animar);
      if (animar) decir('Tranquilos, igual tecleo con una mano.', d.x, d.y - 30);
    } else if (id === 'cartel') {
      mono.cuerdas[0].visible = false;
      cartelFis.meta = 1.11;
      if (!animar) { cartelFis.a = 1.11; cartelFis.v = 0; } else cartelFis.v = 2.5;
      if (animar) decir('Se me descolgó el cartel. Igual sigo siendo el ' + VIEJO + '.', d.x, d.y - 30);
    } else if (id === 'ko') {
      ko = true; fis.restoX = -0.18; fis.restoZ = 0.32;
      if (!animar) { fis.ax = fis.restoX; fis.az = fis.restoZ; }
      else decir('K.O. Ahora sí: fósforo.', d.x, d.y - 30);
    } else if (id === 'muerto') {
      // Sin vida: se va al piso, de lado
      muerto = true; ko = true; fis.restoX = 0; fis.restoZ = ACOSTADO;
      if (!animar) { fis.ax = 0; fis.az = ACOSTADO; fis.alza = ALZA_TIRADO; }
      else decir('Ya, ya. Me rindo. Nos vemos a la medianoche.', d.x, d.y - 30);
      medir();
    }
  }
  function revisarEtapa(animar, donde) {
    const total = totalAhora();
    let paso = false;
    for (const e of etapasDe(VIDA)) {
      if (total < e.en || vistas.has(e.id)) continue;
      vistas.add(e.id); etapa(e.id, animar, donde); paso = true;
    }
    return paso;
  }
  /* ---- La mascota de Claude Code: su bamboleo, lo que se le cae y sus etapas ---- */
  const fisC = { ax: 0, az: 0, vx: 0, vz: 0, restoX: 0, restoZ: 0, alza: 0, sq: 0, vsq: 0 };
  let clKo = false, clMuerto = false, hundirC = 0;
  const vistasC = new Set();
  const sueltasC = [];   // gorro, bracito, pata: saltan y quedan en la calle
  const PIEZAS_C = {
    gorro: { p: new THREE.Vector3(CL_X + 0.62, -0.225, CL_Z + 1.0), q: new THREE.Quaternion().setFromEuler(new THREE.Euler(0, 0.6, 0)) },
    brazo: { p: new THREE.Vector3(CL_X + 1.08, -0.115, CL_Z + 0.78), q: new THREE.Quaternion().setFromEuler(new THREE.Euler(0, 0.7, 0)) },
    pata: { p: new THREE.Vector3(CL_X - 0.55, -0.165, CL_Z + 0.98), q: new THREE.Quaternion().setFromEuler(new THREE.Euler(0, 0.4, Math.PI / 2)) }
  };
  function soltarC(o, cual, animar) {
    if (!o.parent || sueltasC.some((x) => x.o === o)) return;
    clau.cuerpo.updateMatrixWorld();
    const p = new THREE.Vector3(), q = new THREE.Quaternion();
    o.getWorldPosition(p); o.getWorldQuaternion(q);
    o.parent.remove(o);
    escena.add(o);
    const dest = PIEZAS_C[cual];
    if (animar) { o.position.copy(p); o.quaternion.copy(q); sueltasC.push({ o, p0: p, q0: q, p1: dest.p, q1: dest.q, t: 0 }); }
    else { o.position.copy(dest.p); o.quaternion.copy(dest.q); sueltasC.push({ o, t: 1 }); }
  }
  const vC = new THREE.Vector3();
  function enClaude() {
    vC.set(0, 1.45, 0); clau.cuerpo.localToWorld(vC); vC.project(camara);
    return { x: (vC.x + 1) / 2 * capa.clientWidth + 20, y: (1 - vC.y) / 2 * capa.clientHeight - 10 };
  }
  function etapaC(id, animar) {
    if (quieto) animar = false;
    if (id === 'gorro') soltarC(clau.sombrero, 'gorro', animar);
    else if (id === 'ojo') clau.ojos[1].scale.y = 0.35;
    else if (id === 'brazo') soltarC(clau.brazos[1], 'brazo', animar);
    else if (id === 'pata') { soltarC(clau.patas[0], 'pata', animar); fisC.restoZ = 0.1; if (!animar) fisC.az = 0.1; }
    else if (id === 'ko') { clKo = true; fisC.restoX = -0.14; fisC.restoZ = -0.34; if (!animar) { fisC.ax = -0.14; fisC.az = -0.34; } }
    else if (id === 'muerto') {
      clKo = true; clMuerto = true; fisC.restoX = 0; fisC.restoZ = -1.5;
      clau.ojos.forEach((o) => { o.visible = false; });
      clau.equis.forEach((o) => { o.visible = true; });
      if (!animar) { fisC.ax = 0; fisC.az = -1.5; fisC.alza = 0.73; }
      medir();
    }
    if (animar) { const d = enClaude(); decir(DICE_C[id], d.x, d.y - 20); }
  }
  function revisarEtapaC(animar) {
    if (!hayClaude) return false;
    const total = totalClaude();
    let paso = false;
    for (const e of etapasDeC(VIDA_C)) {
      if (total < e.en || vistasC.has(e.id)) continue;
      vistasC.add(e.id); etapaC(e.id, animar); paso = true;
    }
    return paso;
  }
  // Qué dice la mascota al golpe: según lo seguido que le pegan y la vida que le queda
  let golpesC = [];
  const una = (l) => l[Math.floor(Math.random() * l.length)];
  function fraseClaude(id) {
    const usado = VIDA_C ? totalClaude() / VIDA_C : 0;
    if (usado >= 1) return una(FRASES_CLAUDE_SIN);
    if (golpesC.length >= 6 && Math.random() < 0.6) return una(FRASES_CLAUDE_RAPIDO);
    if (usado >= 0.75 && Math.random() < 0.5) return una(FRASES_CLAUDE_POCA);
    return Math.random() < 0.8 ? una(FRASES_CLAUDE) : frase(id);
  }
  function ponerClaude(si) {
    if (si === hayClaude) return;
    hayClaude = si;
    clRaiz.visible = si;
    vidaC.hidden = !si;
    medir();
  }

  /* ---- Los golpes de todos: se guardan en el panel y llega la tabla ---- */
  let vivo = true;
  // total = vida que le han quitado entre todos; pend = lo tuyo por mandar, por herramienta
  const red = { total: 0, totalC: 0, mios: 0, miDano: 0, pend: {}, pendC: {}, pendG: 0, pendD: 0, pendDC: 0, camG: 0, camD: 0, camDC: 0, enVuelo: false, compartido: true, cargado: false,
    vistos: new Set(), sesion: 0, sesionD: 0, tareas: 0, libres: false };
  const totalAhora = () => red.total + red.pendD + red.camD;
  const totalClaude = () => red.totalC + red.pendDC + red.camDC;
  function pintarGolpes() {
    const g = (red.compartido ? red.mios : red.sesion) + red.pendG + red.camG;
    const d = (red.compartido ? red.miDano : red.sesionD) + red.pendD + red.camD + red.pendDC + red.camDC;
    golpesEl.innerHTML = g === 0 ? 'Aún no le pegas'
      : '<b>' + (g === 1 ? 'Llevas 1 golpe' : 'Llevas ' + miles(g) + ' golpes') + '</b>' + (d > g ? '<small>' + miles(d) + ' de daño</small>' : '');
    pintarVida();
  }
  /* ---- Con qué le pegas ---- */
  let herrSel = 'puno', herrFirma = '';
  try { herrSel = localStorage.getItem('anioviejo.herramienta') || 'puno'; } catch (e) { /* sin almacenamiento */ }
  if (!HERR[herrSel]) herrSel = 'puno';
  const usable = () => (red.compartido && HERR[herrSel].libre ? herrSel : 'puno');
  const faltan = (id) => Math.max(0, HERR[id].tareas - red.tareas);
  function pintarHerr() {
    herrEl.hidden = !red.compartido || !red.cargado;
    capa.classList.toggle('con-herr', !herrEl.hidden);
    const id = usable();
    golpesIco.innerHTML = id === 'puno' ? icoPuno : ICONO[id].replace('width="20" height="20"', 'width="16" height="16"');
    const firma = red.libres + '|' + red.tareas + '|' + id + '|' + Object.keys(HERR).map((k) => HERR[k].libre ? 1 : 0).join('');
    if (firma === herrFirma) return;
    herrFirma = firma;
    herrCab.textContent = red.libres ? 'Todo desbloqueado' : red.tareas === 1 ? '1 tarea terminada en 7 días' : miles(red.tareas) + ' tareas terminadas en 7 días';
    herrLista.innerHTML = Object.keys(HERR).map((k, i) => {
      const h = HERR[k], sel = k === id, f = faltan(k);
      const titulo = h.libre ? h.nombre + ': le quita ' + h.dano + ' de vida por golpe (tecla ' + (i + 1) + ')'
        : 'Se desbloquea con ' + h.tareas + (h.tareas === 1 ? ' tarea terminada' : ' tareas terminadas') + ' en 7 días: te ' + (f === 1 ? 'falta 1' : 'faltan ' + f);
      return '<button type="button" class="an3d__h' + (sel ? ' is-sel' : '') + (h.libre ? '' : ' is-bloq') + '" data-h="' + k + '" aria-pressed="' + sel + '"'
        + (h.libre ? '' : ' aria-disabled="true"') + ' title="' + esc(titulo) + '">' + ICONO[k] + '<span class="an3d__h-n">' + esc(h.nombre) + '</span>'
        + '<span class="an3d__h-d">' + (h.libre ? '−' + h.dano : icoCandado + h.tareas) + '</span></button>';
    }).join('');
  }
  function elegir(k, boton) {
    const h = HERR[k];
    if (!h) return;
    if (!h.libre) {
      const r = (boton || herrEl).getBoundingClientRect(), c = capa.getBoundingClientRect(), f = faltan(k);
      decir('Te ' + (f === 1 ? 'falta 1 tarea terminada' : 'faltan ' + f + ' tareas terminadas') + ' para ' + CON[k] + '.', r.left - c.left - 10, r.top - c.top - 6, true);
      return;
    }
    herrSel = k;
    try { localStorage.setItem('anioviejo.herramienta', k); } catch (e) { /* sin almacenamiento */ }
    pintarHerr();
  }
  herrLista.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-h]');
    if (b) elegir(b.dataset.h, b);
  });
  const tSombra = {};
  function medidor(caja, llena, sombra, n, total, vida, k) {
    const queda = Math.max(0, vida - total), pc = vida ? queda / vida : 0;
    llena.style.width = (pc * 100).toFixed(2) + '%';
    const h = Math.round(pc * 120);   // verde → amarillo → rojo
    llena.style.background = 'linear-gradient(90deg, hsl(' + h + ' 85% 38%), hsl(' + h + ' 90% 54%))';
    clearTimeout(tSombra[k]);
    tSombra[k] = setTimeout(() => { sombra.style.width = (pc * 100).toFixed(2) + '%'; }, 450);   // lo que se acaba de perder
    n.textContent = queda > 0 ? miles(queda) + ' / ' + miles(vida) : 'Sin vida' + (total > vida ? ' · ' + miles(total - vida) + ' de remate' : '');
    caja.setAttribute('aria-valuemax', String(vida));
    caja.setAttribute('aria-valuenow', String(queda));
    caja.classList.toggle('is-baja', pc < 0.2);
  }
  function pintarVida() {
    if (!red.compartido || !red.cargado) return;
    vidaEl.hidden = false;
    medidor(vidaEl, vidaLlena, vidaSombra, vidaN, totalAhora(), VIDA, 'v');
    if (hayClaude) medidor(vidaC, vidaCLlena, vidaCSombra, vidaCN, totalClaude(), VIDA_C, 'c');
  }
  function pintarTabla(j) {
    const g = j.golpes != null ? j.golpes : j.total;
    resumen.textContent = !g ? 'Nadie le ha pegado todavía. Estrénalo.'
      : j.personas === 1 ? miles(g) + (g === 1 ? ' golpe' : ' golpes') + ', todos de la misma persona'
        : miles(g) + ' golpes entre ' + j.personas + ' personas';
    let h = '', antes = 0;
    (j.tabla || []).forEach((t) => {
      if (t.p > antes + 1) h += '<tr class="an3d__sep" aria-hidden="true"><td colspan="3">…</td></tr>';
      antes = t.p;
      h += '<tr' + (t.yo ? ' class="is-yo"' : '') + '><td><span class="an3d__pos' + (t.p <= 3 ? ' an3d__pos--' + t.p : '') + '">' + t.p + '</span></td>'
        + '<td class="an3d__nom">' + esc(t.n) + (t.yo ? ' <small>(tú)</small>' : '') + '</td><td>' + miles(t.d != null ? t.d : t.g) + '</td></tr>';
    });
    filas.innerHTML = h;
  }
  function recibir(j) {
    const primera = !red.cargado;
    red.total = j.total || 0;
    red.mios = (j.yo && j.yo.golpes) || 0;
    red.miDano = (j.yo && (j.yo.dano != null ? j.yo.dano : j.yo.golpes)) || 0;
    red.tareas = (j.yo && j.yo.tareas) || 0;
    red.libres = !!j.libres;
    red.totalC = j.totalClaude || 0;
    if (j.vida > 0) VIDA = j.vida;
    if (j.vidaClaude > 0) VIDA_C = j.vidaClaude;
    if (!primera || j.claude) ponerClaude(!!j.claude);
    // Las herramientas: si se acaba de desbloquear una, que se note
    (j.herramientas || []).forEach((h) => {
      const k = HERR[h.id];
      if (!k) return;
      const nueva = !primera && h.libre && !k.libre;
      Object.assign(k, { nombre: h.nombre, dano: h.dano, tareas: h.tareas, libre: !!h.libre });
      if (nueva) { const r = herrEl.getBoundingClientRect(), c = capa.getBoundingClientRect(); decir('¡Desbloqueaste ' + CON[h.id] + '!', r.left - c.left + 20, r.top - c.top - 6, true); }
    });
    red.cargado = true;
    pintarHerr();
    pintarTabla(j);
    pintarGolpes();
    // Los que le están pegando ahora: se mueve también en tu pantalla
    (j.recientes || []).forEach((r) => {
      if (red.vistos.has(r.k)) return;
      red.vistos.add(r.k);
      if (estado !== 'listo') return;
      if (hayClaude && r.c > 0 && r.c * 2 >= (r.d || 0)) {
        // Le pegó sobre todo a la mascota de Claude Code
        const d = enClaude();
        decir(r.n + ' le está pegando a Claude Code', d.x + (Math.random() - 0.5) * 40, d.y - 50 - Math.random() * 30, true);
        fisC.vx -= 1 + Math.min(30, r.c) * 0.08;
        fisC.vz += (Math.random() - 0.5) * 2;
        return;
      }
      const d = enCabeza();
      const con = { palo: ' le está dando con el palo', fierro: ' sacó el fierro', laptop: ' le tiró la laptop', camareta: ' le reventó una camareta' }[r.h];
      decir(con ? r.n + con : r.g >= 8 ? r.n + ' le está dando con todo' : r.n + ' le metió ' + (r.g === 1 ? 'un golpe' : r.g + ' golpes'),
        d.x + (Math.random() - 0.5) * 60, d.y - 60 - Math.random() * 40, true);
      fis.vx -= 1.2 + Math.min(30, r.d || r.g) * 0.09;
      fis.vz += (Math.random() - 0.5) * 2;
      fis.cvz += (Math.random() - 0.5) * 6;
    });
    // La primera vez llega como está (sin función); después, en vivo
    revisarEtapa(!primera && estado === 'listo');
    revisarEtapaC(!primera && estado === 'listo');
    if (primera) medir();
    if (quieto) dibujar();
  }
  function apagarTabla() {
    red.compartido = false;
    tablaSec.hidden = true;
    vidaEl.hidden = true;
    herrEl.hidden = true;
    capa.classList.remove('con-herr');
    ponerClaude(false);
    lado.hidden = testamento.hidden;
    pintarGolpes();
    medir();
  }
  let tEnvio = 0;
  // Saca hasta 40 golpes de lo pendiente (entre los dos): {"palo":3,"puno":2}
  function lote() {
    const l = {}, lc = {};
    let n = 0, d = 0, dc = 0;
    for (const [pend, out, esC] of [[red.pend, l, false], [red.pendC, lc, true]]) {
      for (const k of Object.keys(pend)) {
        const q = Math.min(pend[k], 40 - n);
        if (q <= 0) continue;
        out[k] = q; n += q;
        if (esC) dc += q * HERR[k].dano; else d += q * HERR[k].dano;
        pend[k] -= q;
        if (!pend[k]) delete pend[k];
      }
    }
    red.pendG -= n; red.pendD -= d; red.pendDC -= dc;
    return { l, lc, n, d, dc };
  }
  function devolver(x) {
    Object.keys(x.l).forEach((k) => { red.pend[k] = (red.pend[k] || 0) + x.l[k]; });
    Object.keys(x.lc).forEach((k) => { red.pendC[k] = (red.pendC[k] || 0) + x.lc[k]; });
    red.pendG += x.n; red.pendD += x.d; red.pendDC += x.dc;
  }
  function enviar() {
    clearTimeout(tEnvio);
    if (!red.compartido || red.enVuelo || !vivo) return;
    const x = lote();
    red.camG = x.n; red.camD = x.d; red.camDC = x.dc; red.enVuelo = true;
    const fd = new FormData();
    fd.append('accion', 'anioviejo_golpes');
    fd.append('h', JSON.stringify(x.l));
    fd.append('hc', JSON.stringify(x.lc));
    fetch(URL_ACC, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => {
        red.enVuelo = false; red.camG = 0; red.camD = 0; red.camDC = 0;
        if (!j || !j.ok) {
          if (j && j.ok === false) apagarTabla(); else devolver(x);
          return;
        }
        if (vivo) recibir(j);
        if (red.pendG > 0) tEnvio = setTimeout(enviar, 400);
      })
      .catch(() => { red.enVuelo = false; red.camG = 0; red.camD = 0; red.camDC = 0; devolver(x); pintarGolpes(); });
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
    if (hayClaude && clau.cuerpo.visible) clau.cuerpo.traverse((o) => { if (o.isMesh) objs.push(o); });
    return ray.intersectObjects(objs, false)[0] || null;
  }
  const listaEn = {};   // cuándo se puede volver a usar cada herramienta
  function golpear(hit, ev) {
    if (estado !== 'listo') return;
    const id = usable(), ahora = performance.now();
    if (ahora < (listaEn[id] || 0)) return;
    listaEn[id] = ahora + HERR[id].espera;
    const r = capa.getBoundingClientRect();
    const donde = { x: ev.clientX - r.left, y: ev.clientY - r.top };
    const blanco = hit.object.userData.claude ? 'claude' : 'viejo';
    if (id === 'puno' || quieto) impacto(hit.point.clone(), id, donde, blanco);
    else lanzar(id, hit.point.clone(), donde, blanco);
  }
  function chispazo(sis, p, n, v, vida, r, g, b) {
    for (let i = 0; i < n; i++) {
      const a = Math.random() * Math.PI * 2, e = Math.random() * Math.PI - Math.PI / 2, f = v * (0.4 + Math.random() * 0.6);
      emitir(sis, p.x, p.y, p.z, Math.cos(a) * Math.cos(e) * f, Math.sin(e) * f + v * 0.3, Math.sin(a) * Math.cos(e) * f, vida * (0.6 + Math.random() * 0.6), r, g, b);
    }
  }
  function impacto(punto, id, donde, blanco) {
    if (estado !== 'listo') return;
    const h = HERR[id], aC = blanco === 'claude' && hayClaude;
    if (!red.compartido) { red.sesion++; red.sesionD += h.dano; }
    else if (aC) { red.pendC[id] = (red.pendC[id] || 0) + 1; red.pendG++; red.pendDC += h.dano; }
    else { red.pend[id] = (red.pend[id] || 0) + 1; red.pendG++; red.pendD += h.dano; }
    pintarGolpes();
    if (aC) {
      // La mascota: más liviana, se va para atrás y de lado, y se aplasta un poquito
      const local = clau.cuerpo.worldToLocal(punto.clone());
      const fuerza = (1.6 + Math.random() * 0.6) * h.fuerza;
      fisC.vx -= fuerza * (0.5 + Math.max(0, local.y) / 1.4);
      fisC.vz += -Math.sign(local.x || (Math.random() - 0.5)) * fuerza * Math.min(1, Math.abs(local.x) + 0.3);
      fisC.vsq = -3;
    } else {
      const local = mono.cuerpo.worldToLocal(punto.clone());
      const fuerza = (2.4 + Math.random() * 0.8) * h.fuerza;
      fis.vx -= fuerza * (0.6 + Math.max(0, local.y) / ALTO_MONIGOTE);          // se va para atrás
      fis.vz += -Math.sign(local.x || (Math.random() - 0.5)) * fuerza * Math.min(1, Math.abs(local.x) * 1.6 + 0.25);
      fis.cvz += (Math.random() - 0.5) * 9 * h.fuerza; fis.cvx -= 4 * h.fuerza;
      fis.vsq = -3.2;
      cartelFis.v += (Math.random() - 0.5) * 5 * h.fuerza;
    }
    // Aserrín desde donde le pegaron (y algo del muñón, si ya no tiene el brazo)
    const n = { puno: 36, palo: 44, fierro: 40, laptop: 50, camareta: 90 }[id];
    for (let i = 0; i < n; i++) {
      const v = id === 'camareta' ? 2.2 : 1;
      emitir(aserrin, punto.x, punto.y, punto.z + 0.05,
        (Math.random() - 0.5) * 2.4 * v, (0.6 + Math.random() * 1.8) * v, (0.6 + Math.random() * 1.4) * v, 1.4 + Math.random() * 0.8,
        0.83 + Math.random() * 0.1, 0.65 + Math.random() * 0.1, 0.32);
    }
    if (!aC && brazoSuelto && Math.random() < 0.6) {
      tmp.set(-0.66, 1.86, 0); mono.cuerpo.localToWorld(tmp);
      for (let i = 0; i < 10; i++) emitir(aserrin, tmp.x, tmp.y, tmp.z, -0.6 - Math.random(), 0.4 + Math.random(), (Math.random() - 0.5) * 0.8, 1.2, 0.86, 0.7, 0.3);
    }
    if (id === 'fierro') chispazo(brasas, punto, 26, 3.2, 0.35, 1, 0.8, 0.4);
    if (id === 'laptop') chispazo(aserrin, punto, 22, 2.2, 1.2, 0.16, 0.17, 0.2);   // teclas
    if (id === 'camareta') {
      chispazo(fuego, punto, quieto ? 0 : 70, 2.6, 0.35, 1, 0.75, 0.3);
      chispazo(brasas, punto, 50, 4.5, 0.6, 1, 0.6, 0.2);
      for (let i = 0; i < 5; i++) echarHumo(punto.x + (Math.random() - 0.5) * 0.6, punto.y + Math.random() * 0.4, punto.z + 0.2);
      destello.position.set(punto.x, punto.y, punto.z + 0.6);
      destello.intensity = 70;
      if (!quieto) {
        capa.classList.remove('is-pum'); void capa.offsetWidth; capa.classList.add('is-pum');
        const pum = document.createElement('span');
        pum.className = 'an3d__pum'; pum.textContent = '¡PUM!';
        pum.style.left = donde.x + 'px'; pum.style.top = (donde.y - 40) + 'px';
        burbujas.appendChild(pum);
        setTimeout(() => pum.remove(), 800);
      }
    }
    if (aC) { const t = performance.now(); golpesC = golpesC.filter((x) => t - x < 2500); golpesC.push(t); }
    const sinEtapa = !red.compartido || !(aC ? revisarEtapaC(true) : revisarEtapa(true, donde));
    if (sinEtapa && (Math.random() < (aC ? 0.7 : 0.55) || (aC ? totalClaude() : totalAhora()) <= h.dano)) {
      decir(aC ? fraseClaude(id) : frase(id), donde.x, donde.y - 30);
    }
    if (red.compartido && (aC ? totalClaude() <= VIDA_C : totalAhora() <= VIDA)) {
      const menos = document.createElement('span');
      menos.className = 'an3d__menos an3d__menos--' + id;
      menos.textContent = '−' + h.dano;
      menos.style.left = (donde.x + (Math.random() - 0.5) * 40) + 'px';
      menos.style.top = (donde.y - 8) + 'px';
      burbujas.appendChild(menos);
      setTimeout(() => menos.remove(), 900);
    }
    clearTimeout(tEnvio);
    tEnvio = setTimeout(enviar, red.pendG >= 20 ? 0 : 700);
    if (quieto) dibujar();
  }

  /* ---- Las herramientas en 3D: llegan, pegan y se van (cada una tiene hasta 3 copias) ---- */
  const destello = new THREE.PointLight(0xFFD08A, 0, 9, 1.4);
  escena.add(destello);
  const piezas = {}, enAire = [];
  const qTmp = new THREE.Quaternion(), EJE_Y = new THREE.Vector3(0, 1, 0);
  function crearPieza(id) {
    const g = new THREE.Group();
    const mat = (o) => new THREE.MeshStandardMaterial(Object.assign({ transparent: true }, o));
    if (id === 'palo') {
      // El mango en el origen y la punta hacia +y
      const c = new THREE.Mesh(new THREE.CylinderGeometry(0.055, 0.066, 1.5, 12), mat({ map: texMadera(), roughness: 0.8 }));
      c.position.y = 0.75; g.add(c);
    } else if (id === 'fierro') {
      const m = mat({ color: 0xA9AEB6, metalness: 0.35, roughness: 0.42 });
      const c = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.045, 1.35, 10), m);
      c.position.y = 0.675; g.add(c);
      for (let i = 0; i < 9; i++) {   // corrugado, como el de construcción
        const r = new THREE.Mesh(new THREE.TorusGeometry(0.047, 0.012, 5, 14), m);
        r.rotation.set(Math.PI / 2 + 0.3, 0, 0); r.position.y = 0.14 + i * 0.14; g.add(r);
      }
    } else if (id === 'laptop') {
      const caja = mat({ color: 0xC3C7CE, metalness: 0.25, roughness: 0.45 });
      g.add(new THREE.Mesh(new RoundedBoxGeometry(0.9, 0.045, 0.62, 2, 0.02), caja));
      const teclas = new THREE.Mesh(new THREE.PlaneGeometry(0.8, 0.4), new THREE.MeshBasicMaterial({ map: texTeclado(), transparent: true }));
      teclas.rotation.x = -Math.PI / 2; teclas.position.set(0, 0.024, -0.04); g.add(teclas);
      const tapa = new THREE.Group();
      tapa.position.set(0, 0.02, -0.3); tapa.rotation.x = -0.28;
      const lid = new THREE.Mesh(new RoundedBoxGeometry(0.9, 0.6, 0.03, 2, 0.015), caja);
      lid.position.y = 0.3; tapa.add(lid);
      const lc = document.createElement('canvas'); lc.width = 320; lc.height = 200;
      pintarPantalla(lc, false);
      const pt = new THREE.CanvasTexture(lc); pt.colorSpace = THREE.SRGBColorSpace;
      const pantalla = new THREE.Mesh(new THREE.PlaneGeometry(0.82, 0.52), new THREE.MeshBasicMaterial({ map: pt, transparent: true }));
      pantalla.position.set(0, 0.3, 0.017); tapa.add(pantalla);
      g.add(tapa);
      g.userData.pantalla = { c: lc, t: pt };
    } else {
      // La camareta: rojita con su banda dorada y la mecha
      const c = new THREE.Mesh(new THREE.CylinderGeometry(0.065, 0.065, 0.3, 14), mat({ color: 0xC81E1E, roughness: 0.6 }));
      c.position.y = 0.15; g.add(c);
      const banda = new THREE.Mesh(new THREE.CylinderGeometry(0.067, 0.067, 0.06, 14), mat({ color: 0xE8B931, metalness: 0.6, roughness: 0.35 }));
      banda.position.y = 0.15; g.add(banda);
      const mecha = new THREE.Mesh(new THREE.CylinderGeometry(0.008, 0.008, 0.13, 5), mat({ color: 0x3B2A1A }));
      mecha.position.set(0.02, 0.36, 0); mecha.rotation.z = -0.35; g.add(mecha);
    }
    g.visible = false;
    escena.add(g);
    return g;
  }
  function pieza(id) {
    const pool = piezas[id] || (piezas[id] = []);
    let o = pool.find((x) => !x.userData.usando);
    if (!o && pool.length < 3) { o = crearPieza(id); pool.push(o); }
    if (!o) {
      // Todas ocupadas: la más vieja termina ya
      o = pool[0];
      const i = enAire.findIndex((a) => a.o === o);
      if (i >= 0) { const a = enAire[i]; if (!a.pego) { a.pego = true; impacto(a.punto, a.id, a.donde, a.blanco); } enAire.splice(i, 1); }
      pool.push(pool.shift());
    }
    o.userData.usando = true;
    o.visible = true;
    o.traverse((x) => { if (x.material) x.material.opacity = 1; });
    return o;
  }
  function soltarPieza(a) {
    a.o.visible = false; a.o.userData.usando = false;
  }
  const curva = (a, b, c, t, out) => out.set(0, 0, 0).addScaledVector(a, (1 - t) * (1 - t)).addScaledVector(b, 2 * t * (1 - t)).addScaledVector(c, t * t);
  function lanzar(id, punto, donde, blanco) {
    const o = pieza(id);
    const haciaCam = new THREE.Vector3().copy(camara.position).sub(punto); haciaCam.y = 0; haciaCam.normalize();
    const derecha = new THREE.Vector3(haciaCam.z, 0, -haciaCam.x);
    const a = { id, o, t: 0, punto, donde, blanco, pego: false };
    if (id === 'palo' || id === 'fierro') {
      // Desde arriba y a tu derecha, de un solo trancazo
      const L = id === 'palo' ? 1.5 : 1.35;
      const fin = new THREE.Vector3().addScaledVector(derecha, -0.82).addScaledVector(haciaCam, -0.5).add(new THREE.Vector3(0, -0.16, 0)).normalize();
      const ini = new THREE.Vector3(0, 1, 0).addScaledVector(derecha, 0.3).addScaledVector(haciaCam, -0.15).normalize();
      a.mano = punto.clone().addScaledVector(fin, -L * 0.96);
      a.mano0 = a.mano.clone().addScaledVector(derecha, 0.25).add(new THREE.Vector3(0, 0.15, 0));
      a.qIni = new THREE.Quaternion().setFromUnitVectors(EJE_Y, ini);
      a.qFin = new THREE.Quaternion().setFromUnitVectors(EJE_Y, fin);
      a.golpeEn = 0.16; a.dura = 0.42;
    } else if (id === 'laptop') {
      a.E = punto.clone().addScaledVector(haciaCam, 0.28);
      a.S = punto.clone().addScaledVector(derecha, 1.4).addScaledVector(haciaCam, 1.1).add(new THREE.Vector3(0, 1.2, 0));
      a.C = a.S.clone().add(a.E).multiplyScalar(0.5).add(new THREE.Vector3(0, 0.7, 0));
      a.q0 = new THREE.Quaternion().setFromEuler(new THREE.Euler(0.15, -0.35, 0.1));
      a.q1 = new THREE.Quaternion().setFromEuler(new THREE.Euler(-1.0, 0.25, 0.25));
      a.vRebote = haciaCam.clone().multiplyScalar(1.2).addScaledVector(derecha, 0.5).add(new THREE.Vector3(0, 1.8, 0));
      a.golpeEn = 0.3; a.dura = 1.9;
      const p = o.userData.pantalla; pintarPantalla(p.c, false); p.t.needsUpdate = true;
    } else {
      a.E = punto.clone().addScaledVector(haciaCam, 0.08);
      a.S = punto.clone().addScaledVector(derecha, 1.6).addScaledVector(haciaCam, 2.0).add(new THREE.Vector3(0, -0.3, 0));
      a.C = a.S.clone().add(a.E).multiplyScalar(0.5).add(new THREE.Vector3(0, 1.5, 0));
      a.vuelo = 0.42; a.golpeEn = 1.02; a.dura = 1.04;
    }
    enAire.push(a);
  }
  function opacidad(o, v) { o.traverse((x) => { if (x.material) x.material.opacity = v; }); }
  function moverHerramientas(dt) {
    if (destello.intensity > 0) destello.intensity = Math.max(0, destello.intensity - dt * 300);
    for (let i = enAire.length - 1; i >= 0; i--) {
      const a = enAire[i];
      a.t += dt;
      if (a.id === 'palo' || a.id === 'fierro') {
        const k = Math.min(1, a.t / a.golpeEn), rec = a.t > a.golpeEn ? Math.min(1, (a.t - a.golpeEn) / (a.dura - a.golpeEn)) : 0;
        a.o.quaternion.slerpQuaternions(a.qIni, a.qFin, k * k - rec * 0.2);
        a.o.position.lerpVectors(a.mano0, a.mano, Math.min(1, k * 1.2));
        opacidad(a.o, 1 - rec * rec);
      } else if (a.id === 'laptop') {
        if (a.t < a.golpeEn) {
          const k = a.t / a.golpeEn;
          curva(a.S, a.C, a.E, k, a.o.position);
          a.o.quaternion.slerpQuaternions(a.q0, a.q1, k);
        } else if (!a.quieta) {
          // Rebota y cae a la calle
          a.vRebote.y -= 9.8 * dt;
          a.o.position.addScaledVector(a.vRebote, dt);
          a.o.rotateX(-7 * dt);
          const piso = pisoEn(a.o.position.x, a.o.position.z);
          if (a.o.position.y < piso && a.vRebote.y < 0) {
            a.o.position.y = piso;
            a.vRebote.set(0, 0, 0);
            a.o.rotation.set(0, a.o.rotation.y, 0);
            a.quieta = true;
          }
        }
        if (a.t > a.dura - 0.4) opacidad(a.o, Math.max(0, (a.dura - a.t) / 0.4));
      } else {
        if (a.t < a.vuelo) {
          const k = a.t / a.vuelo;
          curva(a.S, a.C, a.E, k, a.o.position);
          a.o.rotation.set(k * 7, 0, k * 3);
        } else {
          a.o.position.copy(a.E);
          a.o.rotation.set(0.5, 0, 0.3);
          // La mecha chispea
          tmp.set(0.04, 0.43, 0); a.o.localToWorld(tmp);
          if (!quieto) for (let k = 0; k < 3; k++) emitir(brasas, tmp.x, tmp.y, tmp.z, (Math.random() - 0.5) * 1.4, 0.4 + Math.random() * 1.2, (Math.random() - 0.5) * 1.4, 0.2 + Math.random() * 0.2, 1, 0.7, 0.3);
        }
      }
      if (!a.pego && a.t >= a.golpeEn) {
        a.pego = true;
        if (a.id === 'camareta') a.o.visible = false;
        if (a.id === 'laptop') { const p = a.o.userData.pantalla; pintarPantalla(p.c, true); p.t.needsUpdate = true; }
        impacto(a.punto, a.id, a.donde, a.blanco);
      }
      if (a.t >= a.dura) { soltarPieza(a); enAire.splice(i, 1); }
    }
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
    // La ceniza queda donde está el cuerpo (parado o tirado)
    mono.cuerpo.updateMatrixWorld();
    tmp.set(0, 1.3, 0); mono.cuerpo.localToWorld(tmp);
    ceniza.position.set(tmp.x, pisoEn(tmp.x, tmp.z) + 0.17, tmp.z);
    if (hayClaude) {
      clau.cuerpo.updateMatrixWorld();
      tmp.set(0, 0.8, 0); clau.cuerpo.localToWorld(tmp);
      cenizaC.position.set(tmp.x, pisoEn(tmp.x, tmp.z) + 0.1, tmp.z);
    }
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
    if (brazoSuelto) brazoSuelto.o.visible = false;
    if (hayClaude) { clau.cuerpo.visible = false; sueltasC.forEach((x) => { x.o.visible = false; }); cenizaC.scale.setScalar(0.65); }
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
    if (brazoSuelto) { escena.remove(brazoSuelto.o); liberar(brazoSuelto.o); brazoSuelto = null; }
    liberar(mono.cuerpo); if (sombreroSuelto) liberar(mono.sombrero);
    mono = armar(VIEJO);
    escena.add(mono.cuerpo);
    // La mascota también, como la dejaron
    clRaiz.remove(clau.cuerpo); liberar(clau.cuerpo);
    sueltasC.forEach((x) => { escena.remove(x.o); liberar(x.o); });
    sueltasC.length = 0;
    clau = armarClaude(VIEJO);
    clRaiz.add(clau.cuerpo);
    Object.assign(fisC, { ax: 0, az: 0, vx: 0, vz: 0, restoX: 0, restoZ: 0, alza: 0, sq: 0, vsq: 0 });
    clKo = false; clMuerto = false; hundirC = 0;
    vistasC.clear();
    cenizaC.scale.setScalar(0.001);
    Object.assign(fis, { ax: 0, az: 0, vx: 0, vz: 0, restoX: 0, restoZ: 0, cx: 0, cz: 0, cvx: 0, cvz: 0, cabezaResto: 0, sq: 0, vsq: 0, alza: 0 });
    sombreroSuelto = null; ko = false; muerto = false; hundir = 0; estado = 'listo'; tFuego = 0;
    Object.assign(cartelFis, { a: 0.06, v: 0, meta: 0.06 });
    ceniza.position.set(0, 0.2, 0);
    // Vuelve como lo dejaron los golpes de todos
    vistas.clear();
    revisarEtapa(false);
    revisarEtapaC(false);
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
  const tmp = new THREE.Vector3(), eje = new THREE.Vector3();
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
    if (fis.az > ACOSTADO + 0.04) { fis.az = ACOSTADO + 0.04; fis.vz *= -0.3; }   // tirado: el piso no lo deja pasar
    fis.alza += ((muerto ? ALZA_TIRADO : 0) - fis.alza) * Math.min(1, dt * 6);
    mono.cuerpo.position.y = fis.alza - hundir;
    // Su sombra en la calle cuando está tirado (la de la tarima es la de parado)
    const hayTirado = muerto && mono.cuerpo.visible ? Math.min(1, fis.az / ACOSTADO) * Math.max(0, mono.cuerpo.scale.y) : 0;
    sombraTirado.visible = hayTirado > 0.02;
    if (sombraTirado.visible) {
      tmp.set(0, 1.55, 0); mono.cuerpo.localToWorld(tmp);
      sombraTirado.position.set(tmp.x, -0.236, tmp.z);
      sombraTirado.rotation.set(-Math.PI / 2, 0, giro.y);
      sombraTirado.material.opacity = hayTirado;
    }
    fis.cvx += (-60 * fis.cx - 5 * fis.cvx) * dt; fis.cx += fis.cvx * dt;
    fis.cvz += (-60 * (fis.cz - fis.cabezaResto) - 5 * fis.cvz) * dt; fis.cz += fis.cvz * dt;
    fis.vsq += (-120 * fis.sq - 9 * fis.vsq) * dt; fis.sq += fis.vsq * dt;
    giro.y += giro.v * dt;
    mono.cuerpo.rotation.set(fis.ax, giro.y, fis.az);
    mono.cabeza.rotation.set(fis.cx * 0.5, 0, fis.cz);
    mono.torso.scale.set(1.04 * (1 - fis.sq * 0.5), 1 + fis.sq, 0.78);
    mono.brazos.forEach((b, i) => { if (!brazoSuelto || b !== brazoSuelto.o) b.rotation.z = (i ? 1 : -1) * 0.38 + fis.vz * 0.04 * (i ? 1 : -1) + fis.az * 0.6; });
    // El cartel: péndulo desde su esquina (colgado de las dos cuerdas casi no se mueve)
    cartelFis.v += (-(cartelFis.meta > 0.5 ? 26 : 90) * (cartelFis.a - cartelFis.meta) - 2.6 * cartelFis.v - fis.vz * 0.8) * dt;
    cartelFis.a += cartelFis.v * dt;
    mono.cartelG.rotation.z = cartelFis.a;
    // El brazo que se cae: un salto y a la calle
    if (brazoSuelto && brazoSuelto.t < 1) {
      const b = brazoSuelto;
      b.t = Math.min(1, b.t + dt / 0.8);
      b.o.position.lerpVectors(b.p0, BRAZO_P, b.t);
      b.o.position.y += Math.sin(Math.min(1, b.t / 0.82) * Math.PI) * 0.7 + (b.t > 0.82 ? Math.sin((b.t - 0.82) / 0.18 * Math.PI) * 0.1 : 0);
      b.o.quaternion.slerpQuaternions(b.q0, BRAZO_Q, Math.min(1, b.t * 1.2));
      if (b.t >= 1) {
        b.o.position.copy(BRAZO_P); b.o.quaternion.copy(BRAZO_Q);
        for (let i = 0; i < 24; i++) emitir(aserrin, BRAZO_P.x - 0.1, 0, BRAZO_P.z, (Math.random() - 0.5) * 1.6, 0.5 + Math.random(), (Math.random() - 0.5) * 1.2, 1.2, 0.86, 0.7, 0.3);
      }
    }
    moverHerramientas(dt);
    // La mascota de Claude Code
    if (hayClaude) {
      const kc = clKo ? 24 : 34;
      fisC.vx += (-kc * (fisC.ax - fisC.restoX) - 4.6 * fisC.vx) * dt; fisC.ax += fisC.vx * dt;
      fisC.vz += (-kc * (fisC.az - fisC.restoZ) - 4.6 * fisC.vz) * dt; fisC.az += fisC.vz * dt;
      if (fisC.az < -1.54) { fisC.az = -1.54; fisC.vz *= -0.3; }   // de lado: la tarima no lo deja pasar
      fisC.alza += ((clMuerto ? 0.73 : 0) - fisC.alza) * Math.min(1, dt * 6);
      fisC.vsq += (-140 * fisC.sq - 10 * fisC.vsq) * dt; fisC.sq += fisC.vsq * dt;
      clau.cuerpo.rotation.set(fisC.ax, 0, fisC.az);
      clau.cuerpo.position.y = fisC.alza - hundirC;
      clau.cuerpo.scale.set(1 - fisC.sq * 0.4, 1 + fisC.sq, 1 - fisC.sq * 0.4);
      sueltasC.forEach((x) => {
        if (x.t >= 1) return;
        x.t = Math.min(1, x.t + dt / 0.75);
        x.o.position.lerpVectors(x.p0, x.p1, x.t);
        x.o.position.y += Math.sin(Math.min(1, x.t / 0.82) * Math.PI) * 0.6 + (x.t > 0.82 ? Math.sin((x.t - 0.82) / 0.18 * Math.PI) * 0.08 : 0);
        x.o.quaternion.slerpQuaternions(x.q0, x.q1, Math.min(1, x.t * 1.2));
        if (x.t >= 1) { x.o.position.copy(x.p1); x.o.quaternion.copy(x.q1); }
      });
    }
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
      // Cada llama sale del cuerpo como esté (parado, K.O. o tirado) y siempre sube
      mono.cuerpo.updateMatrixWorld();
      for (let i = 0; i < n; i++) {
        const y = Math.random() * Math.max(0.2, alto), a = Math.random() * Math.PI * 2, r = radioEn(y) * (0.6 + Math.random() * 0.55);
        tmp.set(Math.cos(a) * r, y, Math.sin(a) * r * 0.8); mono.cuerpo.localToWorld(tmp);
        eje.set(0, y, 0); mono.cuerpo.localToWorld(eje);
        emitir(fuego, tmp.x, tmp.y + 0.05, tmp.z, (eje.x - tmp.x) * 0.9 + (Math.random() - 0.5) * 0.2, 1 + Math.random() * 1.3, (eje.z - tmp.z) * 0.9 + (Math.random() - 0.5) * 0.2,
          0.35 + Math.random() * 0.45, 0.95, 0.42 + Math.random() * 0.28, 0.08);
      }
      if (Math.random() < 0.5 * fuerza) {
        tmp.set((Math.random() - 0.5) * 0.8, Math.random() * alto, (Math.random() - 0.5) * 0.6); mono.cuerpo.localToWorld(tmp);
        emitir(brasas, tmp.x, tmp.y, tmp.z, (Math.random() - 0.5) * 0.8, 1.6 + Math.random() * 2, (Math.random() - 0.5) * 0.6, 1.4 + Math.random(), 1, 0.55, 0.15);
      }
      if (Math.random() < 0.18 * fuerza) {
        tmp.set(0, alto + 0.4, 0); mono.cuerpo.localToWorld(tmp);
        echarHumo(tmp.x + (Math.random() - 0.5) * 0.5, Math.max(0.7, tmp.y + 0.3), tmp.z + (Math.random() - 0.5) * 0.4);
      }
      fuegoLuz.intensity = (18 + Math.random() * 10) * fuerza;
      eje.set(0, alto * 0.55, 0); mono.cuerpo.localToWorld(eje);
      fuegoLuz.position.set(eje.x, Math.max(0.5, eje.y), eje.z + 0.9);
      // Se va quemando: los colores se apagan y brilla en naranja
      const carbon = Math.min(1, tFuego / 6);
      mono.materiales.forEach((mt) => {
        mt.color.copy(mt.userData.color0).lerp(negro, carbon * 0.92);
        mt.emissive.setRGB(0.6 * fuerza, 0.22 * fuerza, 0.02 * fuerza);
        mt.emissiveIntensity = 0.25 + Math.random() * 0.15;
      });
      if (sombreroSuelto) mono.sombrero.visible = tFuego < 5.5;
      if (brazoSuelto) brazoSuelto.o.visible = tFuego < 6;
      // Se desarma en ceniza
      if (tFuego > 6.2) {
        const d = Math.min(1, (tFuego - 6.2) / 1.6);
        mono.cuerpo.scale.set(1 + d * 0.15, Math.max(0.02, 1 - d), 1 + d * 0.15);
        hundir = d * 0.05;
        ceniza.scale.setScalar(Math.max(0.001, d));
        ceniza.material.emissiveIntensity = 0.9 * d;
      }
      if (tFuego > 7.8 && mono.cuerpo.visible) mono.cuerpo.visible = false;
      // La mascota arde al mismo tiempo
      if (hayClaude && clau.cuerpo.visible) {
        clau.cuerpo.updateMatrixWorld();
        const altoC = Math.min(1.45, tFuego * 0.6);
        for (let i = 0, nc = Math.floor(n * 0.45); i < nc; i++) {
          const y = 0.1 + Math.random() * Math.max(0.2, altoC), a = Math.random() * Math.PI * 2, r = 0.6 + Math.random() * 0.5;
          tmp.set(Math.cos(a) * 0.8 * r, y, Math.sin(a) * 0.5 * r); clau.cuerpo.localToWorld(tmp);
          eje.set(0, y, 0); clau.cuerpo.localToWorld(eje);
          emitir(fuego, tmp.x, tmp.y + 0.05, tmp.z, (eje.x - tmp.x) * 0.9 + (Math.random() - 0.5) * 0.2, 0.9 + Math.random() * 1.1, (eje.z - tmp.z) * 0.9 + (Math.random() - 0.5) * 0.2,
            0.3 + Math.random() * 0.4, 0.95, 0.42 + Math.random() * 0.28, 0.08);
        }
        clau.materiales.forEach((mt) => {
          mt.color.copy(mt.userData.color0).lerp(negro, carbon * 0.92);
          mt.emissive.setRGB(0.6 * fuerza, 0.22 * fuerza, 0.02 * fuerza);
          mt.emissiveIntensity = 0.25 + Math.random() * 0.15;
        });
        sueltasC.forEach((x) => { x.o.visible = tFuego < 6; });
        if (tFuego > 6.2) {
          const d = Math.min(1, (tFuego - 6.2) / 1.6);
          clau.cuerpo.scale.set(1 + d * 0.15, Math.max(0.02, 1 - d), 1 + d * 0.15);
          hundirC = d * 0.05;
          cenizaC.scale.setScalar(Math.max(0.001, d * 0.65));
        }
        if (tFuego > 7.8) clau.cuerpo.visible = false;
      }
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

  // La cámara encuadra al monigote en el espacio libre: a la izquierda de la tabla en
  // pantallas anchas, encima de ella en el celular. Parado o tirado en el piso.
  const TAN = Math.tan(THREE.MathUtils.degToRad(17));
  const cam = { x: 0, y: 2.1, z: 9, lx: 0, ly: 1.58 }, camMeta = { x: 0, y: 2.1, z: 9, lx: 0, ly: 1.58 };
  let camLista = false, horizonteY = -1;
  const libre = { izq: 0, der: 0, arriba: 0 };
  const hz = new THREE.Vector3();
  function ponerCamara() {
    camara.position.set(cam.x, cam.y, cam.z);
    camara.lookAt(cam.lx, cam.ly, 0);
    camara.updateProjectionMatrix();
    camara.updateMatrixWorld();
    // El horizonte (donde la calle se pierde): ahí se para la ciudad
    hz.set(cam.x, -0.245, -200).project(camara);
    const y = Math.round((1 - hz.y) / 2 * capa.clientHeight);
    if (y !== horizonteY) { horizonteY = y; capa.style.setProperty('--an3d-h', y + 'px'); }
  }
  function medir() {
    const W = capa.clientWidth, H = capa.clientHeight;
    renderer.setSize(W, H, false);
    camara.aspect = W / H;
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    if (cohetesEl.width !== Math.round(W * dpr) || cohetesEl.height !== Math.round(H * dpr)) {
      cohetesEl.width = Math.round(W * dpr); cohetesEl.height = Math.round(H * dpr);
      cohetesCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    const cab = capa.querySelector('.an3d__cab').getBoundingClientRect();
    const barra = (herrEl.hidden ? barraEl : herrEl).getBoundingClientRect();
    const base = capa.getBoundingClientRect();
    const ancho = W > 760;
    let izq = 0, der = W, arriba = cab.bottom - base.top + 6, abajo = barra.top - base.top - 10;
    if (!lado.hidden) {
      const l = lado.getBoundingClientRect();
      if (ancho) der = l.left - base.left - 12; else abajo = l.top - base.top - 8;
    }
    // La vida va arriba, centrada sobre el espacio libre
    if (!vidaEl.hidden) {
      vidaEl.style.left = ((izq + der) / 2) + 'px';
      vidaEl.style.top = arriba + 'px';
      vidaEl.style.width = Math.min(460, der - izq - 32) + 'px';
      arriba += vidaEl.offsetHeight + 8;
    }
    const libreW = Math.max(120, der - izq), libreH = Math.max(160, abajo - arriba);
    libre.izq = izq; libre.der = der; libre.arriba = arriba;
    // Lo que hay que encuadrar, con aire: parado (alto 3.7) o tirado (largo, con el sombrero al lado)
    // (con la mascota al lado, la caja se estira hasta ella)
    const b = muerto ? { x0: -3.65, x1: 2.25, y0: -0.53, y1: 1.37 } : { x0: -1.1, x1: 1.1, y0: -0.27, y1: 3.43 };
    if (hayClaude) { b.x1 = Math.max(b.x1, clMuerto ? 4.5 : 4.0); b.y1 = Math.max(b.y1, 1.95); }
    const caja = { cx: (b.x0 + b.x1) / 2, cy: (b.y0 + b.y1) / 2, w: b.x1 - b.x0, h: b.y1 - b.y0 };
    const visH = Math.max(4.6, caja.h * H / (0.8 * libreH), caja.w * H / (0.8 * libreW));
    const dist = visH / (2 * TAN);
    const cx = (izq + der) / 2, cy = (arriba + abajo) / 2;
    const ox = caja.cx - (cx - W / 2) * visH / H, oy = caja.cy - (H / 2 - cy) * visH / H;
    // Dónde cae la calle en el horizonte con la cámara así (ángulos chicos)
    const hzEn = (y) => H / 2 - ((y - oy) / dist) / TAN * H / 2;
    let camY = oy + 0.55;
    // Tirado y lejos (celular), la cámara quedaba a ras de la calle y el monigote justo en
    // el horizonte: se sube lo justo para que el horizonte quede un poco más arriba que él
    const hzMax = cy - libreH * 0.12;
    if (muerto && hzEn(camY) > hzMax) camY = oy + dist * TAN * (H / 2 - hzMax) / (H / 2);
    Object.assign(camMeta, { x: ox, y: camY, z: dist, lx: ox, ly: oy });
    escena.fog.near = dist + 10;
    escena.fog.far = dist + 70;
    if (!camLista || quieto) { Object.assign(cam, camMeta); camLista = true; }
    ponerCamara();
    pintarFondo(W, H, izq, der, arriba, hzEn(camY));
    if (quieto) dibujar();
  }
  // Si cambió el encuadre (se fue al piso), la cámara se acomoda despacio
  function pasearCamara(dt) {
    const k = Math.min(1, dt * 3);
    let mueve = false;
    for (const c of ['x', 'y', 'z', 'lx', 'ly']) {
      const d = camMeta[c] - cam[c];
      if (Math.abs(d) > 1e-4) { cam[c] += d * k; mueve = true; }
    }
    if (mueve) ponerCamara();
  }

  /* ---- La noche de atrás: estrellas, luna, la ciudad con su rótulo y fuegos a lo lejos ---- */
  let fondoClave = '';
  function pintarFondo(W, H, izq, der, arriba, hzY) {
    const clave = [W, H, Math.round(izq), Math.round(der), Math.round(arriba), Math.round(hzY)].join(':');
    if (clave === fondoClave) return;
    fondoClave = clave;
    let azar = semilla(7), s = '';
    const n = Math.round(W * H / 6500);
    for (let i = 0; i < n; i++) {
      const x = azar() * W, y = azar() * H * 0.8, r = 0.4 + azar() * azar() * 1.5, o = 0.3 + azar() * 0.7, c = azar();
      s += '<circle cx="' + x.toFixed(1) + '" cy="' + y.toFixed(1) + '" r="' + r.toFixed(2) + '" fill="' + (c < 0.12 ? '#FDE68A' : c < 0.22 ? '#C4B5FD' : '#FFFFFF') + '" opacity="' + o.toFixed(2) + '"/>';
    }
    estrellas.innerHTML = '<svg width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" focusable="false">' + s + '</svg>';
    // A la derecha, lejos del rótulo (que va al 20 %)
    luna.style.left = Math.round(Math.max(izq + (der - izq) * 0.62, der - (der - izq) * 0.1 - 72)) + 'px';
    luna.style.top = Math.round(arriba + 10) + 'px';
    // La ciudad: edificios lejanos, los de adelante con ventanas prendidas y la torre del rótulo
    const Hc = Math.round(Math.max(110, Math.min(240, H * 0.24)));
    capa.style.setProperty('--an3d-ciudad', Hc + 'px');
    azar = semilla(31);
    let lejos = '', cerca = '', luces = '';
    const ventanas = (x, w, top, prob) => {
      for (let vy = top + 8; vy < Hc - 8; vy += 11) {
        for (let vx = x + 6; vx < x + w - 7; vx += 9) {
          const a = azar();
          if (a < prob) luces += '<rect x="' + vx.toFixed(1) + '" y="' + vy + '" width="3.4" height="4.6" fill="' + (a < prob * 0.18 ? '#A5C8FF' : '#FFD68A') + '" opacity="' + (0.5 + azar() * 0.45).toFixed(2) + '"/>';
        }
      }
    };
    for (let x = -10; x < W + 10;) {
      const w = 34 + azar() * 70, h = Hc * (0.25 + azar() * 0.35);
      lejos += '<rect x="' + x.toFixed(1) + '" y="' + (Hc - h).toFixed(1) + '" width="' + (w + 1).toFixed(1) + '" height="' + h.toFixed(1) + '"/>';
      x += w;
    }
    for (let x = -6; x < W + 6;) {
      const w = 40 + azar() * 80, h = Hc * (0.28 + azar() * 0.42), top = Hc - h;
      cerca += '<rect x="' + x.toFixed(1) + '" y="' + top.toFixed(1) + '" width="' + (w + 1).toFixed(1) + '" height="' + h.toFixed(1) + '"/>';
      if (h > Hc * 0.55 && azar() < 0.5) {
        const ax = x + w * (0.3 + azar() * 0.4);
        cerca += '<rect x="' + ax.toFixed(1) + '" y="' + (top - 16).toFixed(1) + '" width="1.6" height="16"/>';
        luces += '<circle cx="' + (ax + 0.8).toFixed(1) + '" cy="' + (top - 17).toFixed(1) + '" r="2" fill="#FF5A5A"/>';
      }
      ventanas(x, w, top, 0.3);
      x += w;
    }
    // La torre de InnoTech: al costado del monigote, en el espacio libre
    // (tan alta como quepa: el rótulo no se mete debajo de la vida)
    const tw = 104, th = Math.round(Math.max(48, Math.min(Hc * 0.9, hzY - arriba - 64))), tx = Math.round(izq + (der - izq) * 0.2 - tw / 2);
    let torre = '<rect x="' + tx + '" y="' + (Hc - th) + '" width="' + tw + '" height="' + th + '"/>';
    const lucesAntes = luces; luces = '';
    ventanas(tx, tw, Hc - th, 0.42);
    const lucesTorre = luces; luces = lucesAntes;
    const logo = op.logo ? '<img src="' + esc(op.logo) + '" alt="">' : '';
    ciudad.innerHTML = '<svg width="' + W + '" height="' + Hc + '" viewBox="0 0 ' + W + ' ' + Hc + '" focusable="false"><defs>'
      + '<linearGradient id="an3dNeb" x1="0" y1="0" x2="0" y2="1"><stop offset=".4" stop-color="#2B1B3D" stop-opacity="0"/><stop offset="1" stop-color="#2B1B3D" stop-opacity=".92"/></linearGradient></defs>'
      + '<g fill="#2A2150">' + lejos + '</g><g fill="#130F26">' + cerca + '</g>' + luces
      + '<g fill="#100C22">' + torre + '</g>' + lucesTorre
      + '<rect width="' + W + '" height="' + Hc + '" fill="url(#an3dNeb)"/></svg>'
      + '<div class="an3d__rotulo" style="left:' + (tx + tw / 2) + 'px;bottom:' + (th + 12) + 'px">' + logo + '<span>' + esc(op.marca || 'InnoTech') + '</span></div>';
  }
  // Fuegos artificiales a lo lejos, sobre la ciudad (detrás del monigote)
  const lejanos = { cohetes: [], chispas: [], prox: 0, sucio: false };
  const COLOR_LEJOS = ['#FDE68A', '#F87171', '#4ADE80', '#60A5FA', '#F9A8D4', '#FDBA74', '#C4B5FD', '#FFFFFF'];
  function fuegosLejos(t) {
    const W = capa.clientWidth, H = capa.clientHeight, g = cohetesCtx;
    if (t > lejanos.prox && horizonteY - libre.arriba > 110) {
      lejanos.prox = t + 900 + Math.random() * 2300;
      const techo = Math.max(libre.arriba + 40, H * 0.1);   // que no revienten encima del título ni de la vida
      lejanos.cohetes.push({ x: libre.izq + (libre.der - libre.izq) * (0.04 + Math.random() * 0.92), y: horizonteY - 20, vy: -(4.2 + Math.random() * 2.4),
        alto: techo + Math.random() * Math.max(30, (horizonteY - techo) * 0.55), c: COLOR_LEJOS[(Math.random() * COLOR_LEJOS.length) | 0] });
    }
    if (!lejanos.cohetes.length && !lejanos.chispas.length) {
      if (lejanos.sucio) { g.clearRect(0, 0, W, H); lejanos.sucio = false; }
      return;
    }
    lejanos.sucio = true;
    g.clearRect(0, 0, W, H);
    g.globalCompositeOperation = 'lighter';
    g.lineCap = 'round';
    lejanos.cohetes = lejanos.cohetes.filter((k) => {
      const py = k.y;
      k.y += k.vy; k.vy += 0.05;
      g.globalAlpha = 0.55; g.strokeStyle = k.c; g.lineWidth = 1.5;
      g.beginPath(); g.moveTo(k.x, py + 7); g.lineTo(k.x, k.y); g.stroke();
      if (k.y > k.alto && k.vy < -0.4) return true;
      const n = 40 + ((Math.random() * 30) | 0), f = 1.3 + Math.random() * 1.5;
      for (let i = 0; i < n; i++) {
        const a = Math.PI * 2 * i / n + Math.random() * 0.1, v = f * (0.5 + Math.random() * 0.5);
        lejanos.chispas.push({ x: k.x, y: k.y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, vida: 1, c: Math.random() < 0.2 ? '#FFFFFF' : k.c });
      }
      return false;
    });
    lejanos.chispas = lejanos.chispas.filter((s) => {
      const px = s.x, py = s.y;
      s.x += s.vx; s.y += s.vy; s.vy += 0.022; s.vx *= 0.985; s.vy *= 0.985; s.vida -= 0.011;
      if (s.vida <= 0) return false;
      g.globalAlpha = Math.max(0, s.vida) * 0.85; g.strokeStyle = s.c; g.lineWidth = 1.6;
      g.beginPath(); g.moveTo(px - s.vx * 2, py - s.vy * 2); g.lineTo(s.x, s.y); g.stroke();
      return true;
    });
    g.globalAlpha = 1;
    g.globalCompositeOperation = 'source-over';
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
    pasearCamara(dt);
    paso(dt);
    if (!quieto) fuegosLejos(t);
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
    if (red.compartido && red.pendG > 0 && navigator.sendBeacon) {
      const fd = new FormData();
      fd.append('accion', 'anioviejo_golpes');
      const x = lote();
      fd.append('h', JSON.stringify(x.l));
      fd.append('hc', JSON.stringify(x.lc));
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
  function tecla(e) {
    if (e.key === 'Escape') { cerrar(); return; }
    // 1–5: con qué le pegas
    const n = '12345'.indexOf(e.key);
    if (n >= 0 && !e.ctrlKey && !e.metaKey && !e.altKey && red.compartido && red.cargado) elegir(Object.keys(HERR)[n], herrLista.children[n]);
  }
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
