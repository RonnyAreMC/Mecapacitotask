<?php
/**
 * Licencias de Claude: recibe el reporte de uso que manda la barra de estado de
 * Claude Code y entrega lo que se instala en cada máquina (lib/ai/ClaudeUso.php).
 *
 *   GET  ?instalar=1   el instalador (curl … | bash). Sin secretos.
 *   GET  ?script=1     el script de la barra de estado. Sin secretos.
 *   POST               Authorization: Bearer mch_… (el token personal de Mi perfil →
 *                      Claude Code: dice QUIÉN reporta)
 *                      {"cuenta":{"email","plan"},"rate_limits":{"seven_day":{…},"five_hour":{…}}}
 *
 * Solo se guardan las cuentas de la empresa; de una cuenta personal no queda nada.
 */
define('MCH_API', true);
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/core/ApiToken.php';
require_once __DIR__ . '/lib/ai/ClaudeUso.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$responder = function (array $d, int $codigo = 200): never {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $api = ($https ? 'https' : 'http') . '://' . preg_replace('/[^a-z0-9.:-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) . urlPanel('claude_uso_api.php');
    if (!empty($_GET['script']) || !empty($_GET['instalar'])) {
        header('Content-Type: text/plain; charset=utf-8');
        if (!empty($_GET['instalar'])) exit(ClaudeUso::instalador($api));
        $s = ClaudeUso::script($api);
        // Cuidado del código: el fragmento que cuenta las copias locales de los repos de la empresa
        if (is_file(__DIR__ . '/lib/security/Codigo.php')) {
            require_once __DIR__ . '/lib/security/Codigo.php';
            if (Codigo::activo() && ($frag = Codigo::scriptLocal()) !== '') $s = str_replace('# MCHUB_LOCAL', $frag, $s);
        }
        exit($s);
    }
    $responder(['ok' => true, 'msg' => 'Licencias de Claude: el reporte llega por POST con el token del panel.']);
}

// Quién reporta: su token del panel (nunca la cookie del navegador)
$cabecera = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($cabecera === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) if (strcasecmp((string)$k, 'Authorization') === 0) $cabecera = (string)$v;
}
$token = preg_match('/^Bearer\s+(\S+)$/i', trim($cabecera), $m) ? $m[1] : trim((string)($_SERVER['HTTP_X_MCHUB_TOKEN'] ?? ''));
$yo = $token !== '' ? ApiToken::miembro($token) : null;
if (!$yo || MiembroRepo::deBaja($yo)) $responder(['ok' => false, 'error' => 'Falta el token o ya no sirve. Créalo en el panel: Mi perfil → Claude Code.'], 401);

$entrada = json_decode((string)file_get_contents('php://input', false, null, 0, 32768), true);
if (!is_array($entrada)) $responder(['ok' => false, 'error' => 'El cuerpo no es un JSON válido.'], 400);
$persona = explode(' ', trim((string)$yo['nombre']))[0];
try {
    // Cuidado del código: copias locales de los repos de la empresa
    if (($_GET['r'] ?? '') === 'codigo' || isset($entrada['repos'])) {
        if (!is_file(__DIR__ . '/lib/security/Codigo.php')) $responder(['ok' => false, 'error' => 'No disponible.'], 404);
        require_once __DIR__ . '/lib/security/Codigo.php';
        $r = Codigo::registrarLocal((int)$yo['id'], $persona, (array)($entrada['repos'] ?? []));
        $responder(['ok' => true, 'msg' => $r['msg']]);
    }
    $r = ClaudeUso::registrar((int)$yo['id'], $persona, $entrada);
} catch (\Throwable $e) {
    error_log('claude_uso_api: ' . $e->getMessage());
    $responder(['ok' => false, 'error' => 'No se pudo anotar.'], 500);
}
$responder($r['ok'] ? ['ok' => true, 'msg' => $r['msg']] : ['ok' => false, 'error' => $r['msg']], $r['ok'] ? 200 : 422);
