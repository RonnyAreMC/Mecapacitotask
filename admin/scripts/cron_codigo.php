<?php
/**
 * Cuidado del código: refresca la foto de GitLab (llaves SSH, tokens, forks y señales)
 * cada hora. No bloquea nada: solo detecta. Ver lib/security/Codigo.php.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Solo por consola.\n"); }
require_once __DIR__ . '/../lib/core/bootstrap.php';
cronCallado('codigo');
require_once __DIR__ . '/../lib/security/Codigo.php';
require_once __DIR__ . '/../lib/security/Secretos.php';

$candado = fopen(__DIR__ . '/../data/cron_codigo.lock', 'c');
if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) exit("Ya hay una revisión en curso.\n");

$ini = microtime(true);
try {
    $r = Codigo::refrescar();
    echo date('Y-m-d H:i:s') . ' · ' . ($r['msg'] ?? '') . "\n";
    $rs = Secretos::revisar();
    echo date('Y-m-d H:i:s') . ' · secretos: ' . ($rs['msg'] ?? '') . "\n";
} catch (Throwable $e) {
    echo date('Y-m-d H:i:s') . ' · error: ' . $e->getMessage() . "\n";
    $r = ['ok' => false];
}
@file_put_contents(__DIR__ . '/../data/cron_codigo.json', json_encode([
    'en' => date('Y-m-d H:i:s'), 'ok' => $r['ok'] ?? false, 'ms' => (int)round((microtime(true) - $ini) * 1000),
], JSON_UNESCAPED_UNICODE));
flock($candado, LOCK_UN);
