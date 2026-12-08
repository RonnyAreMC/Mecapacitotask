<?php
/**
 * Entrega los archivos de Recursos de diseño (lib/design/Diseno.php).
 *
 *   ?r=<material>&a=<archivo>        se ve en el navegador (imagen, PDF, video, audio)
 *   ?r=<material>&a=<archivo>&dl=1   se descarga (y suma una descarga)
 *
 * Solo con la sesión iniciada (bootstrap) y para quien puede ver el módulo. Los
 * videos y audios aceptan rangos (Range): así se pueden adelantar. Lo que no se
 * puede mostrar se descarga siempre; el SVG va en una caja de arena (sin scripts).
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/design/Diseno.php';

$fin = function (int $codigo, string $msg): never {
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    exit($msg);
};
if (!Diseno::puedeVer()) $fin(403, 'No tienes acceso a Recursos de diseño.');

$r = Diseno::buscar((int)($_GET['r'] ?? 0));
if (!$r) $fin(404, 'Ese material ya no existe.');
$k = (string)($_GET['a'] ?? '');
$a = null;
foreach (array_merge(Diseno::archivosDe($r), !empty($r['portada']['k']) ? [$r['portada'] + ['grupo' => 'imagen', 'en_linea' => true]] : []) as $x) {
    if (hash_equals((string)$x['k'], $k)) { $a = $x; break; }
}
if (!$a) $fin(404, 'Ese archivo ya no está en el material.');
$ruta = Diseno::rutaDisco($a);
if ($ruta === '' || !is_file($ruta)) $fin(404, 'El archivo no está en el servidor.');

// La sesión ya no hace falta: sin cerrarla, una descarga larga frenaría el resto del panel
session_write_close();

$ext = strtolower((string)$a['ext']);
$mime = Diseno::TIPOS[$ext][2] ?? 'application/octet-stream';
$descargar = !empty($_GET['dl']) || empty($a['en_linea']);
$tam = filesize($ruta);
$ini = 0;
$finB = $tam - 1;
$rango = false;

// Range (una sola parte): para adelantar un video o un audio
if (!$descargar && preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
    if ($m[1] === '') { $ini = max(0, $tam - (int)$m[2]); }
    else { $ini = (int)$m[1]; if ($m[2] !== '') $finB = min($finB, (int)$m[2]); }
    if ($ini > $finB || $ini >= $tam) {
        header('Content-Range: bytes */' . $tam);
        $fin(416, 'Rango no válido.');
    }
    $rango = true;
}
if ($descargar && empty($_SERVER['HTTP_RANGE'])) Diseno::contarDescarga((int)$r['id']);

while (ob_get_level()) ob_end_clean();
$nombre = (string)$a['nombre'];
$ascii = preg_replace('/[^\x20-\x7E]/', '_', str_replace(['"', '\\'], '', $nombre));
header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($descargar ? 'attachment' : 'inline') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
if ($ext === 'svg') header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");
if ($rango) {
    http_response_code(206);
    header('Content-Range: bytes ' . $ini . '-' . $finB . '/' . $tam);
}
header('Content-Length: ' . ($finB - $ini + 1));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;

@set_time_limit(0);
$h = fopen($ruta, 'rb');
fseek($h, $ini);
$falta = $finB - $ini + 1;
while ($falta > 0 && !feof($h) && !connection_aborted()) {
    $trozo = fread($h, (int)min(1048576, $falta));
    if ($trozo === false || $trozo === '') break;
    echo $trozo;
    flush();
    $falta -= strlen($trozo);
}
fclose($h);
exit;
