<?php
/**
 * Logo institucional (innotech SOLUTIONS) servido por HTTP para la firma de los
 * correos. Igual que logo.php: los clientes de correo piden la imagen de forma
 * anónima, así que esta página NO exige sesión (bootstrap la deja fuera de la
 * guarda). No expone nada sensible: es el mismo logo de marca de los informes.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';

$ruta = Mailer::firmaLogoArchivo();
if ($ruta === '' || !is_file($ruta)) {
    http_response_code(404);
    exit;
}

$tipos = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
          'gif' => 'image/gif', 'webp' => 'image/webp'];
$ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));

header('Content-Type: ' . ($tipos[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: public, max-age=604800');
readfile($ruta);
