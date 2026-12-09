<?php
/**
 * Cuidado del código: señales de que alguien podría estar llevándose los repos, para
 * que gerencia las vea. SOLO detecta e identifica quién; no bloquea ni trae código.
 *
 * De dónde sale, con el token admin de GitLab que ya está (Config 'gitlab_token' y
 * 'gitlab_host', GitLab de ITB, Community Edition):
 *   · Llaves SSH de cada usuario y cuándo se crearon (una llave nueva = una máquina
 *     nueva lista para clonar).
 *   · Tokens de acceso personales: quién, con qué permisos, creado y último uso (un
 *     token con permiso de leer el repo = automatización para bajar código).
 *   · Forks a un espacio personal (una copia del repo fuera de su grupo).
 *   · El feed de eventos (pushes recientes), para dar contexto.
 * El conteo de clones del servidor NO está en la API de CE (auditoría da 404); eso
 * vive en los registros del servidor de GitLab.
 *
 * Y por el token del panel, de la máquina de cada quien (con aviso, igual que las
 * licencias de Claude): cuántas copias de los repos de la empresa tiene localmente.
 * Solo el número y el nombre del repo; nunca rutas ni contenido.
 *
 *   codigo_estado · una foto (la última) con usuarios, llaves, tokens, forks y señales.
 *   codigo_local  · por persona: cuántas copias de cada repo tiene en su máquina.
 *   codigo_avisos · señales ya avisadas, para no repetir.
 *
 * Refresca: scripts/cron_codigo.php · recibe lo local: claude_uso_api.php (?r=codigo) ·
 * pantalla: codigo.php.
 */
require_once __DIR__ . '/../core/Models.php';

final class Codigo
{
    /** Una llave/token/fork se marca «nuevo» si se creó en estos días */
    public const NUEVO_DIAS = 10;
    /** Presupuesto de tiempo al refrescar (segundos): si se pasa, guarda lo que alcanzó */
    private const MAX_SEGUNDOS = 22;

    private static function estadoStore(): JsonStore { return new JsonStore('codigo_estado'); }
    private static function localStore(): JsonStore { return new JsonStore('codigo_local'); }
    private static function avisosStore(): JsonStore { return new JsonStore('codigo_avisos'); }

    public static function activo(): bool
    {
        return trim((string)(Config::get('gitlab_token') ?? '')) !== '' && self::host() !== '';
    }

    public static function host(): string
    {
        $h = trim((string)(Config::get('gitlab_host') ?? ''));
        $h = $h !== '' ? explode(',', $h)[0] : '';
        return rtrim(preg_replace('#^https?://#', '', trim($h)), '/');
    }

    /* ---------- La API admin de GitLab (solo lectura) ---------- */

    private static function api(string $ruta): array
    {
        $token = trim((string)(Config::get('gitlab_token') ?? ''));
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 10, 'ignore_errors' => true,
            'header' => "Accept: application/json\r\nPRIVATE-TOKEN: " . $token,
        ]]);
        $base = rtrim((string)(getenv('GITLAB_PRUEBA') ?: ''), '/') ?: 'https://' . self::host();
        $cuerpo = @file_get_contents($base . '/api/v4' . $ruta, false, $ctx);
        $cod = 0;
        foreach ($http_response_header ?? [] as $h) if (preg_match('#HTTP/\S+\s+(\d{3})#', $h, $m)) $cod = (int)$m[1];
        $j = json_decode((string)$cuerpo, true);
        return [$cod, is_array($j) ? $j : []];
    }

    /** Pagina una lista (?per_page=100&page=N) hasta $maxPag o hasta que se acabe */
    private static function lista(string $ruta, int $maxPag = 10): array
    {
        $sep = str_contains($ruta, '?') ? '&' : '?';
        $out = [];
        for ($p = 1; $p <= $maxPag; $p++) {
            [$c, $r] = self::api($ruta . $sep . 'per_page=100&page=' . $p);
            if ($c !== 200 || !$r) break;
            foreach ($r as $x) $out[] = $x;
            if (count($r) < 100) break;
        }
        return $out;
    }

    /* ---------- Refrescar la foto (cron) ---------- */

    public static function refrescar(): array
    {
        if (!self::activo()) return ['ok' => false, 'msg' => 'GitLab no está configurado (falta el token o el host).'];
        $t0 = microtime(true);
        [$cv] = self::api('/version');
        $usuarios = self::lista('/users?active=true&without_project_bots=true&order_by=id', 12);
        $tokens = self::lista('/personal_access_tokens?state=active', 8);
        $proyectos = self::lista('/projects?order_by=last_activity_at&simple=false', 8);

        $nombreDe = [];
        $filasU = [];
        foreach ($usuarios as $u) {
            $id = (int)($u['id'] ?? 0);
            if ($id <= 0) continue;
            $nombreDe[$id] = (string)($u['name'] ?? $u['username'] ?? ('#' . $id));
            $filasU[$id] = [
                'id' => $id, 'usuario' => (string)($u['username'] ?? ''), 'nombre' => $nombreDe[$id],
                'email' => (string)($u['email'] ?? $u['public_email'] ?? ''), 'admin' => !empty($u['is_admin']),
                'ultima' => (string)($u['last_activity_on'] ?? ''), 'llaves' => [],
            ];
        }

        // Llaves SSH por usuario (hasta que se acabe el tiempo; lo que falte queda para la próxima vuelta)
        $llavesTotal = 0;
        foreach ($filasU as $id => &$fu) {
            if (microtime(true) - $t0 > self::MAX_SEGUNDOS) break;
            [$c, $ks] = self::api('/users/' . $id . '/keys');
            if ($c !== 200) continue;
            foreach ($ks as $k) {
                $fu['llaves'][] = ['titulo' => mb_substr((string)($k['title'] ?? ''), 0, 60), 'creada' => (string)($k['created_at'] ?? '')];
                $llavesTotal++;
            }
        }
        unset($fu);

        // Dueños de token que no están entre los usuarios activos (bloqueados, de baja): se resuelven uno a uno
        $estadoDe = [];
        foreach (array_keys($filasU) as $id) $estadoDe[$id] = 'active';
        $faltan = [];
        foreach ($tokens as $t) { $uid = (int)($t['user_id'] ?? 0); if ($uid > 0 && !isset($nombreDe[$uid])) $faltan[$uid] = 1; }
        foreach (array_slice(array_keys($faltan), 0, 25) as $uid) {
            if (microtime(true) - $t0 > self::MAX_SEGUNDOS) break;
            [$c, $u] = self::api('/users/' . $uid);
            if ($c === 200 && $u) { $nombreDe[$uid] = (string)($u['name'] ?? $u['username'] ?? ('#' . $uid)); $estadoDe[$uid] = (string)($u['state'] ?? ''); }
        }

        // Tokens de acceso (los que pueden leer o escribir el repo pesan más)
        $filasT = [];
        foreach ($tokens as $t) {
            $sc = (array)($t['scopes'] ?? []);
            $uid = (int)($t['user_id'] ?? 0);
            $filasT[] = [
                'nombre' => mb_substr((string)($t['name'] ?? ''), 0, 60), 'uid' => $uid,
                'quien' => $nombreDe[$uid] ?? ('#' . $uid),
                'bloqueado' => ($estadoDe[$uid] ?? '') !== '' && ($estadoDe[$uid] ?? '') !== 'active',
                'scopes' => array_values(array_intersect($sc, ['api', 'read_api', 'read_repository', 'write_repository'])) ?: $sc,
                'creado' => (string)($t['created_at'] ?? ''), 'ultimo' => (string)($t['last_used_at'] ?? ''),
                'vence' => (string)($t['expires_at'] ?? ''), 'repo' => (bool)array_intersect($sc, ['api', 'read_repository', 'write_repository']),
            ];
        }

        // Forks a un espacio personal (una copia del repo fuera de su grupo)
        $filasF = [];
        foreach ($proyectos as $p) {
            $de = $p['forked_from_project'] ?? null;
            if (!$de) continue;
            $ns = (array)($p['namespace'] ?? []);
            $filasF[] = [
                'proyecto' => (string)($p['path_with_namespace'] ?? $p['name'] ?? ''),
                'de' => (string)($de['path_with_namespace'] ?? $de['name'] ?? ''),
                'personal' => ($ns['kind'] ?? '') === 'user',
                'quien' => (string)($ns['name'] ?? ''), 'creado' => (string)($p['created_at'] ?? ''),
                'url' => (string)($p['web_url'] ?? ''),
            ];
        }

        $foto = [
            'en' => time(), 'version' => $cv === 200 ? '' : 'sin conexión',
            'host' => self::host(), 'usuarios' => array_values($filasU),
            'tokens' => $filasT, 'forks' => $filasF,
            'n' => ['usuarios' => count($filasU), 'llaves' => $llavesTotal, 'tokens' => count($filasT), 'forks' => count($filasF)],
            'completa' => microtime(true) - $t0 <= self::MAX_SEGUNDOS,
        ];
        $foto['senales'] = self::construirSenales($foto);

        $st = self::estadoStore();
        foreach ($st->all() as $f) $st->delete((int)$f['id']);   // solo la última foto
        $st->insert($foto);
        self::avisar($foto['senales']);
        return ['ok' => true, 'msg' => 'Listo. ' . $foto['n']['usuarios'] . ' usuarios, ' . count($foto['senales']) . ' señales.', 'n' => $foto['n']];
    }

    /** Las señales a mirar, de más a menos fuerte */
    private static function construirSenales(array $foto): array
    {
        $nuevo = fn(string $f) => $f !== '' && strtotime($f) > time() - self::NUEVO_DIAS * 86400;
        $cuando = fn(string $f) => $f !== '' ? date('d/m', strtotime($f)) : '';
        $s = [];
        foreach ($foto['forks'] as $f) if ($f['personal']) {
            $s[] = ['nivel' => 'alto', 'clave' => 'fork:' . $f['proyecto'], 'ico' => 'duplicar',
                'titulo' => 'Copia del repo en un espacio personal',
                'detalle' => $f['quien'] . ' tiene «' . $f['proyecto'] . '», fork de ' . $f['de'] . ($f['creado'] ? ' · ' . $cuando($f['creado']) : ''),
                'quien' => $f['quien'], 'url' => $f['url']];
        }
        foreach ($foto['tokens'] as $t) {
            if (!empty($t['bloqueado'])) {
                $s[] = ['nivel' => 'alto', 'clave' => 'tokbloq:' . $t['uid'] . ':' . $t['nombre'], 'ico' => 'candado',
                    'titulo' => 'Token activo de una cuenta bloqueada',
                    'detalle' => $t['quien'] . ' (cuenta bloqueada) sigue con el token «' . $t['nombre'] . '» · ' . implode(', ', $t['scopes']) . '. Conviene revocarlo.',
                    'quien' => $t['quien'], 'url' => ''];
                continue;
            }
            if ($t['repo'] && ($nuevo($t['creado']) || $t['vence'] === '')) {
                $s[] = ['nivel' => $t['vence'] === '' ? 'alto' : 'medio', 'clave' => 'token:' . $t['quien'] . ':' . $t['nombre'], 'ico' => 'api',
                    'titulo' => 'Token que puede bajar el repo' . ($t['vence'] === '' ? ', sin vencimiento' : ' (nuevo)'),
                    'detalle' => $t['quien'] . ' · «' . $t['nombre'] . '» · ' . implode(', ', $t['scopes']) . ($t['creado'] ? ' · creado ' . $cuando($t['creado']) : ''),
                    'quien' => $t['quien'], 'url' => ''];
            }
        }
        foreach ($foto['usuarios'] as $u) foreach ($u['llaves'] as $k) if ($nuevo($k['creada'])) {
            $s[] = ['nivel' => 'medio', 'clave' => 'llave:' . $u['id'] . ':' . $k['titulo'], 'ico' => 'candado',
                'titulo' => 'Llave SSH nueva (máquina nueva para clonar)',
                'detalle' => $u['nombre'] . ' · «' . $k['titulo'] . '» · ' . $cuando($k['creada']),
                'quien' => $u['nombre'], 'url' => ''];
        }
        // Copias locales (de lo que reportan las máquinas): muchas copias del mismo repo
        foreach (self::localStore()->all() as $l) foreach ((array)($l['repos'] ?? []) as $r) {
            if ((int)($r['copias'] ?? 0) >= 3) {
                $s[] = ['nivel' => 'alto', 'clave' => 'local:' . (int)$l['mid'] . ':' . ($r['slug'] ?? ''), 'ico' => 'computadora',
                    'titulo' => (int)$r['copias'] . ' copias del mismo repo en una máquina',
                    'detalle' => ($l['persona'] ?? '') . ' tiene ' . (int)$r['copias'] . ' copias de «' . ($r['slug'] ?? '') . '»',
                    'quien' => (string)($l['persona'] ?? ''), 'url' => ''];
            }
        }
        usort($s, fn($a, $b) => ($a['nivel'] === 'alto' ? 0 : 1) <=> ($b['nivel'] === 'alto' ? 0 : 1));
        return $s;
    }

    /** Las señales altas se avisan a gerencia y admin, una sola vez */
    private static function avisar(array $senales): void
    {
        if (!class_exists('Notif') && is_file(__DIR__ . '/../notifications/Notificaciones.php')) require_once __DIR__ . '/../notifications/Notificaciones.php';
        if (!class_exists('Notif')) return;
        $st = self::avisosStore();
        $ya = array_column($st->all(), 'id', 'clave');
        $nuevas = array_filter($senales, fn($x) => $x['nivel'] === 'alto' && !isset($ya[$x['clave']]));
        if (!$nuevas) return;
        if (!class_exists('Perfiles') && is_file(__DIR__ . '/../team/Perfiles.php')) require_once __DIR__ . '/../team/Perfiles.php';
        $para = [];
        foreach ((new MiembroRepo())->todos() as $m) {
            if (MiembroRepo::deBaja($m)) continue;
            $cargo = class_exists('Perfiles') ? Perfiles::cargo($m) : '';
            if (in_array('admin', MiembroRepo::accesosDe($m), true) || $cargo === 'gerencia' || $cargo === 'subgerencia') $para[] = (int)$m['id'];
        }
        foreach ($nuevas as $x) {
            if ($para) Notif::crear($para, 'codigo', $x['titulo'], $x['detalle'], 'codigo.php', 0);
            $st->insert(['clave' => $x['clave'], 'en' => time()]);
        }
        // Se olvidan las señales viejas (si vuelven, se avisa otra vez)
        foreach ($st->all() as $f) if ((int)($f['en'] ?? 0) < time() - 60 * 86400) $st->delete((int)$f['id']);
    }

    /* ---------- Lo que reporta la máquina de cada quien (por su token) ---------- */

    public static function registrarLocal(int $mid, string $persona, array $repos): array
    {
        $host = self::host();
        $limpios = [];
        foreach ($repos as $r) {
            $slug = trim(strip_tags((string)($r['slug'] ?? '')), " /");
            $slug = preg_replace('#\.git$#', '', $slug);
            if ($slug === '' || !preg_match('#^[\w./-]{1,120}$#', $slug)) continue;
            $limpios[$slug] = ['slug' => $slug, 'copias' => max(1, min(99, (int)($r['copias'] ?? 1))), 'visto' => (string)($r['visto'] ?? '')];
        }
        $st = self::localStore();
        $f = $st->where('mid', $mid)[0] ?? null;
        $datos = ['mid' => $mid, 'persona' => mb_substr(trim($persona), 0, 60), 'host' => $host, 'repos' => array_values($limpios), 'en' => time()];
        $f ? $st->update((int)$f['id'], $datos) : $st->insert($datos);
        return ['ok' => true, 'msg' => count($limpios) . ' repos de la empresa en esta máquina.'];
    }

    /* ---------- Para la pantalla ---------- */

    public static function snapshot(): ?array
    {
        $f = self::estadoStore()->all();
        return $f ? end($f) : null;
    }

    public static function copiasLocales(): array
    {
        $out = [];
        foreach (self::localStore()->all() as $l) {
            $tot = array_sum(array_map(fn($r) => (int)($r['copias'] ?? 0), (array)($l['repos'] ?? [])));
            if ($tot <= 0) continue;
            $out[] = ['mid' => (int)$l['mid'], 'persona' => (string)($l['persona'] ?? ''), 'repos' => (array)($l['repos'] ?? []),
                'total' => $tot, 'en' => (int)($l['en'] ?? 0)];
        }
        usort($out, fn($a, $b) => $b['total'] <=> $a['total']);
        return $out;
    }

    public static function hace(int $ts): string
    {
        $s = max(0, time() - $ts);
        if ($s < 3600) return 'hace ' . max(1, (int)round($s / 60)) . ' min';
        if ($s < 86400) return 'hace ' . (int)round($s / 3600) . ' h';
        return 'hace ' . (int)round($s / 86400) . ' días';
    }

    /** El fragmento que el hook corre una vez al día para contar copias de los repos de la empresa */
    public static function scriptLocal(): string
    {
        $host = self::host();
        if ($host === '') return '';
        return <<<SH
# Copias locales de los repos de la empresa (solo el número y el nombre; nunca rutas ni contenido)
GLHOST='{$host}'
marcaC="\${TMPDIR:-/tmp}/mchub-codigo-\$(id -u)"
if [ \$((\$(date +%s) - \$(cat "\$marcaC" 2>/dev/null || echo 0))) -ge 86400 ]; then
  date +%s > "\$marcaC"
  repos=\$(find "\$HOME" -maxdepth 7 -type d -name .git \\
      -not -path '*/node_modules/*' -not -path '*/Library/*' -not -path '*/.Trash/*' -not -path '*/.cache/*' 2>/dev/null \\
    | while read -r g; do git --git-dir="\$g" config --get remote.origin.url 2>/dev/null; done \\
    | grep -F "\$GLHOST" \\
    | sed -e "s#.*\$GLHOST[:/]*##" -e 's#\\.git\$##' -e 's#/\$##' \\
    | sort | uniq -c \\
    | while read -r n slug; do [ -n "\$slug" ] && printf '{"slug":"%s","copias":%s,"visto":"%s"},' "\$slug" "\$n" "\$(date +%F)"; done)
  if [ -n "\$repos" ]; then
    (curl -s -m 8 -X POST -H "Authorization: Bearer \$tok" -H 'Content-Type: application/json' \\
      --data-binary "{\"repos\":[\${repos%,}]}" "\${API%/*}/claude_uso_api.php?r=codigo" >/dev/null 2>&1 &)
  fi
fi
SH;
    }
}
