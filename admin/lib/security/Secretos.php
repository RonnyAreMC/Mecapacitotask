<?php
/**
 * Secretos en el código: revisa los commits nuevos de GitLab y avisa si alguien
 * subió una clave, un token, una contraseña o un archivo de variables (.env). Solo
 * detecta; no toca el repo. Guarda el hallazgo ENMASCARADO (tipo, archivo, commit
 * y una muestra tapada), nunca el secreto completo: el panel no debe guardar claves.
 *
 * Es incremental: recuerda hasta qué commit revisó cada proyecto y en cada vuelta
 * del cron solo mira lo nuevo. Usa el token admin de GitLab (ver lib/security/Codigo.php).
 *
 *   secretos        · hallazgos (proyecto, archivo, tipo, commit, autor, muestra tapada).
 *   secretos_estado · por proyecto: hasta qué commit se revisó.
 *   secretos_avisos · hallazgos ya avisados.
 *
 * Refresca: scripts/cron_codigo.php · pantalla: codigo.php.
 */
require_once __DIR__ . '/Codigo.php';

final class Secretos
{
    private const MAX_SEGUNDOS = 22;
    private const COMMITS_POR_PROYECTO = 40;   // por vuelta
    private const DIFF_MAX = 120000;           // chars por archivo
    private const DIAS_PRIMERA = 21;           // en la primera revisión de un proyecto

    /** Patrones de secreto en el CONTENIDO (clave, etiqueta, nivel, regex) */
    private const PATRONES = [
        ['llave_privada', 'Llave privada', 'alto', '/-----BEGIN (?:RSA |EC |OPENSSH |DSA |PGP )?PRIVATE KEY-----/'],
        ['aws', 'Clave de AWS', 'alto', '/\bAKIA[0-9A-Z]{16}\b/'],
        ['openai', 'Clave de OpenAI', 'alto', '/\bsk-(?:proj-|svcacct-)?[A-Za-z0-9_-]{20,}\b/'],
        ['anthropic', 'Clave de Anthropic', 'alto', '/\bsk-ant-[A-Za-z0-9_-]{20,}\b/'],
        ['google', 'Clave de Google', 'alto', '/\bAIza[0-9A-Za-z_-]{35}\b/'],
        ['github', 'Token de GitHub', 'alto', '/\bgh[pousr]_[A-Za-z0-9]{36,}\b/'],
        ['gitlab', 'Token de GitLab', 'alto', '/\bglpat-[A-Za-z0-9_-]{20,}\b/'],
        ['slack', 'Token de Slack', 'alto', '/\bxox[baprs]-[A-Za-z0-9-]{10,}\b/'],
        ['jwt', 'Token JWT', 'medio', '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{6,}\b/'],
        ['generico', 'Clave o contraseña en el código', 'medio', '/(?i)\b(?:password|passwd|contrase|secret|api[_-]?key|apikey|access[_-]?token|client[_-]?secret|clave)\b\s*[:=]\s*[\'"][^\'"\s]{8,}[\'"]/'],
    ];
    /** Nombres de archivo que no deberían subirse */
    private const ARCHIVOS = [
        ['env', 'Archivo de variables (.env)', 'medio', '#(^|/)\.env(\.[a-z]+)?$#i'],
        ['llave_archivo', 'Archivo de llave privada', 'alto', '#(^|/)(id_rsa|id_dsa|id_ecdsa|id_ed25519|.*\.(pem|p12|pfx|key))$#i'],
    ];
    /** Valores de relleno que no son secretos de verdad */
    private const RELLENO = '/(?i)(ejemplo|example|your[_-]|xxx+|changeme|placeholder|dummy|test|<.*>|\{\{.*\}\}|\.\.\.|aqui_va|tu_clave)/';

    private static function store(): JsonStore { return new JsonStore('secretos'); }
    private static function estadoStore(): JsonStore { return new JsonStore('secretos_estado'); }
    private static function avisosStore(): JsonStore { return new JsonStore('secretos_avisos'); }

    private static function api(string $ruta): array
    {
        $token = trim((string)(Config::get('gitlab_token') ?? ''));
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 12, 'ignore_errors' => true, 'header' => "Accept: application/json\r\nPRIVATE-TOKEN: " . $token]]);
        $base = rtrim((string)(getenv('GITLAB_PRUEBA') ?: ''), '/') ?: 'https://' . Codigo::host();
        $cuerpo = @file_get_contents($base . '/api/v4' . $ruta, false, $ctx);
        $cod = 0;
        foreach ($http_response_header ?? [] as $h) if (preg_match('#HTTP/\S+\s+(\d{3})#', $h, $m)) $cod = (int)$m[1];
        $j = json_decode((string)$cuerpo, true);
        return [$cod, is_array($j) ? $j : []];
    }

    public static function revisar(): array
    {
        if (!Codigo::activo()) return ['ok' => false, 'msg' => 'GitLab no está configurado.'];
        $t0 = microtime(true);
        [$c, $proyectos] = self::api('/projects?per_page=100&order_by=last_activity_at&simple=true');
        if ($c !== 200) { for ($p = 2; $p <= 3; $p++) { [$c2, $r] = self::api('/projects?per_page=100&page=' . $p . '&order_by=last_activity_at&simple=true'); if ($c2 === 200 && $r) $proyectos = array_merge($proyectos, $r); } }

        $estado = [];
        foreach (self::estadoStore()->all() as $e) $estado[(int)$e['pid']] = $e;
        // Primero los que hace más que no se revisan (o nunca)
        usort($proyectos, fn($a, $b) => (int)($estado[(int)$a['id']]['en'] ?? 0) <=> (int)($estado[(int)$b['id']]['en'] ?? 0));

        $nuevos = 0;
        $revisados = 0;
        foreach ($proyectos as $p) {
            if (microtime(true) - $t0 > self::MAX_SEGUNDOS) break;
            $pid = (int)($p['id'] ?? 0);
            if ($pid <= 0) continue;
            $web = (string)($p['web_url'] ?? '');
            $ruta = (string)($p['path_with_namespace'] ?? $p['name'] ?? ('#' . $pid));
            $ult = (string)($estado[$pid]['sha'] ?? '');
            $qs = $ult !== '' ? '/repository/commits?per_page=' . self::COMMITS_POR_PROYECTO
                : '/repository/commits?per_page=' . self::COMMITS_POR_PROYECTO . '&since=' . date('c', time() - self::DIAS_PRIMERA * 86400);
            [$cc, $commits] = self::api('/projects/' . $pid . $qs);
            $revisados++;
            if ($cc !== 200 || !$commits) { self::marcar($pid, $ult, $commits[0]['id'] ?? $ult); continue; }

            $tope = (string)($commits[0]['id'] ?? $ult);   // el más nuevo: será el nuevo punto de corte
            foreach ($commits as $co) {
                if (microtime(true) - $t0 > self::MAX_SEGUNDOS) break;
                $sha = (string)($co['id'] ?? '');
                if ($sha === '' || $sha === $ult) break;   // llegamos a lo ya revisado
                $hallados = self::escanearCommit($pid, $sha);
                foreach ($hallados as $h) {
                    $nuevos += self::guardar([
                        'pid' => $pid, 'proyecto' => $ruta, 'sha' => substr($sha, 0, 10),
                        'archivo' => $h['archivo'], 'tipo' => $h['tipo'], 'etiqueta' => $h['etiqueta'], 'nivel' => $h['nivel'],
                        'muestra' => $h['muestra'], 'autor' => (string)($co['author_name'] ?? ''),
                        'fecha' => (string)($co['committed_date'] ?? $co['created_at'] ?? ''),
                        'url' => $web !== '' ? $web . '/-/commit/' . $sha : '',
                    ]) ? 1 : 0;
                }
            }
            self::marcar($pid, $ult, $tope);
        }
        self::avisar();
        self::podar();
        return ['ok' => true, 'msg' => $revisados . ' proyectos revisados, ' . $nuevos . ' hallazgos nuevos.', 'nuevos' => $nuevos];
    }

    private static function marcar(int $pid, string $shaViejo, string $shaNuevo): void
    {
        $st = self::estadoStore();
        $f = $st->where('pid', $pid)[0] ?? null;
        $datos = ['pid' => $pid, 'sha' => $shaNuevo !== '' ? $shaNuevo : $shaViejo, 'en' => time()];
        $f ? $st->update((int)$f['id'], $datos) : $st->insert($datos);
    }

    /** Lee el diff del commit y busca secretos en las líneas AGREGADAS */
    private static function escanearCommit(int $pid, string $sha): array
    {
        [$c, $diffs] = self::api('/projects/' . $pid . '/repository/commits/' . rawurlencode($sha) . '/diff?per_page=50');
        if ($c !== 200 || !$diffs) return [];
        $out = [];
        $vistos = [];
        foreach ($diffs as $d) {
            $path = (string)($d['new_path'] ?? $d['old_path'] ?? '');
            if ($path === '') continue;
            // Archivo que no debería subirse (aunque no se vea el contenido)
            foreach (self::ARCHIVOS as [$clave, $etq, $niv, $re]) {
                if (preg_match($re, $path) && !preg_match('/\.(example|sample|dist|template)$/i', $path)) {
                    $k = $path . ':' . $clave;
                    if (!isset($vistos[$k])) { $vistos[$k] = 1; $out[] = ['archivo' => $path, 'tipo' => $clave, 'etiqueta' => $etq, 'nivel' => $niv, 'muestra' => '']; }
                }
            }
            $diff = (string)($d['diff'] ?? '');
            if ($diff === '' || !empty($d['binary'])) continue;
            if (strlen($diff) > self::DIFF_MAX) $diff = substr($diff, 0, self::DIFF_MAX);
            foreach (preg_split('/\R/', $diff) ?: [] as $linea) {
                if ($linea === '' || $linea[0] !== '+' || str_starts_with($linea, '+++')) continue;
                $txt = substr($linea, 1);
                foreach (self::PATRONES as [$clave, $etq, $niv, $re]) {
                    if (preg_match($re, $txt, $m)) {
                        $val = $m[0];
                        if ($clave === 'generico' && preg_match(self::RELLENO, $val)) continue;
                        $k = $path . ':' . $clave;
                        if (isset($vistos[$k])) continue;
                        $vistos[$k] = 1;
                        $out[] = ['archivo' => $path, 'tipo' => $clave, 'etiqueta' => $etq, 'nivel' => $niv, 'muestra' => self::tapar($val)];
                    }
                }
            }
        }
        return $out;
    }

    /** Deja ver solo el principio y el final: «sk-…AB12» */
    private static function tapar(string $v): string
    {
        $v = trim($v);
        if (mb_strlen($v) <= 12) return str_repeat('•', max(4, mb_strlen($v)));
        return mb_substr($v, 0, 6) . '…' . mb_substr($v, -4);
    }

    private static function guardar(array $h): bool
    {
        $st = self::store();
        $clave = $h['pid'] . ':' . $h['sha'] . ':' . $h['archivo'] . ':' . $h['tipo'];
        foreach ($st->where('clave', $clave) as $x) return false;   // ya estaba
        $st->insert($h + ['clave' => $clave, 'en' => time()]);
        return true;
    }

    private static function podar(): void
    {
        $st = self::store();
        $todo = $st->all();
        if (count($todo) <= 600) return;
        usort($todo, fn($a, $b) => (int)($a['en'] ?? 0) <=> (int)($b['en'] ?? 0));
        foreach (array_slice($todo, 0, count($todo) - 600) as $x) $st->delete((int)$x['id']);
    }

    private static function avisar(): void
    {
        if (!class_exists('Notif') && is_file(__DIR__ . '/../notifications/Notificaciones.php')) require_once __DIR__ . '/../notifications/Notificaciones.php';
        if (!class_exists('Notif')) return;
        $ya = array_column(self::avisosStore()->all(), 'id', 'clave');
        $nuevos = array_filter(self::store()->all(), fn($x) => !isset($ya[$x['clave']]));
        if (!$nuevos) return;
        if (!class_exists('Perfiles') && is_file(__DIR__ . '/../team/Perfiles.php')) require_once __DIR__ . '/../team/Perfiles.php';
        $para = [];
        foreach ((new MiembroRepo())->todos() as $m) {
            if (MiembroRepo::deBaja($m)) continue;
            $cargo = class_exists('Perfiles') ? Perfiles::cargo($m) : '';
            if (in_array('admin', MiembroRepo::accesosDe($m), true) || $cargo === 'gerencia' || $cargo === 'subgerencia') $para[] = (int)$m['id'];
        }
        $av = self::avisosStore();
        foreach ($nuevos as $x) {
            if ($para) Notif::crear($para, 'codigo', 'Posible secreto en el código: ' . $x['etiqueta'],
                $x['proyecto'] . ' · ' . $x['archivo'] . ($x['autor'] ? ' · ' . $x['autor'] : ''), 'codigo.php', 0);
            $av->insert(['clave' => $x['clave'], 'en' => time()]);
        }
    }

    /** Para la pantalla: hallazgos, de más a menos fuerte y más reciente */
    public static function hallazgos(int $max = 60): array
    {
        $h = self::store()->all();
        usort($h, fn($a, $b) => [($b['nivel'] ?? '') === 'alto' ? 1 : 0, (int)($b['en'] ?? 0)] <=> [($a['nivel'] ?? '') === 'alto' ? 1 : 0, (int)($a['en'] ?? 0)]);
        return array_slice($h, 0, $max);
    }

    public static function cuantos(): int { return count(self::store()->all()); }
}
