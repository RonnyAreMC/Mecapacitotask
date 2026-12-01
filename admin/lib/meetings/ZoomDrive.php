<?php
/**
 * ZoomDrive: pasa las grabaciones de la cuenta de Zoom a Google Drive y, cuando
 * todos los archivos de una reunión llegaron completos, la manda a la papelera
 * de Zoom (30 días para recuperarla) para ir liberando el almacenamiento.
 *
 * En Drive, dentro de la carpeta elegida (zoom_drive.php):
 *   <Proyecto o equipo>/Videos|Audios|Textos/<AAAA-MM>/<AAAA-MM-DD HH.mm Tema>.<ext>
 * Se toman TODAS las grabaciones de la cuenta. Las de reuniones creadas desde el
 * panel van a su proyecto y con el nombre que tienen en el panel; las demás, a «Otras».
 *
 * - Zoom: la app Server-to-Server de Ajustes. Lista los usuarios de la cuenta y
 *   sus grabaciones mes a mes; descarga por partes (Range) y borra a la papelera.
 * - Drive: la cuenta de Google que conecta el administrador (permiso «drive»).
 *   Subida reanudable de 16 MB por vez: en el servidor nunca hay más de un pedazo
 *   y, si algo se corta, sigue donde iba.
 * - Cada archivo de Zoom es una fila de la tabla zoom_drive:
 *     nuevo → en_cola → subiendo → en_drive (mismo tamaño en Drive) → borrado (en la papelera de Zoom)
 * Lo mueve cron_zoom_drive.php (cada 5 minutos) o la página mientras está abierta.
 * Solo, sin que nadie pulse nada (automatico(), cada hora): busca las grabaciones
 * de los últimos días y las pone en cola; las de reuniones del panel que ya
 * estaban en la lista, también. La página de Reuniones las abre desde Drive
 * (deReuniones, transcripcion): mientras no llegan, dice «espera».
 *
 * No va en bootstrap: lo cargan zoom_drive.php, cron_zoom_drive.php y oauth_google.php.
 */
require_once __DIR__ . '/../core/Models.php';
require_once __DIR__ . '/Zoom.php';   // las cuentas (licencias) de Zoom

final class ZoomDrive
{
    /** Pedazo de subida: múltiplo de 256 KiB, como pide Drive */
    public const PEDAZO = 16 * 1024 * 1024;
    /** Hasta este tamaño, el archivo va de una sola vez (los textos) */
    private const DE_UNA = 5 * 1024 * 1024;
    /** La carpeta que pasó el usuario (InnoTech) */
    public const CARPETA_DEFECTO = '1wJOhdBO_xwf_fNFt64qGGjwnx5_r9fGU';
    /** Las grabaciones que no se crearon desde el panel */
    public const OTRAS = 'Otras';
    public const ESTADOS = [
        'nuevo'    => 'En Zoom',
        'en_cola'  => 'En cola',
        'subiendo' => 'Subiendo',
        'en_drive' => 'En Drive',
        'borrado'  => 'En Drive · liberado de Zoom',
        'error'    => 'Con error',
    ];
    private const TIPOS_CARPETA = ['video' => 'Videos', 'audio' => 'Audios', 'texto' => 'Textos'];
    /** Cada cuánto busca sola las grabaciones nuevas (segundos) y cuántos días hacia atrás mira */
    private const CADA = 3600;
    private const DIAS_AUTO = 3;
    /** Ya está en Drive (y quizá liberada de Zoom) */
    private const LISTOS = ['en_drive', 'borrado'];

    /** Lo último que salió mal (para mostrarlo) */
    public static string $ultimoError = '';

    /* ======================= Configuración ======================= */

    public static function conf(): array
    {
        return array_replace([
            'refresh' => '',            // refresh token de Google, sellado
            'email'   => '',
            'carpeta' => self::CARPETA_DEFECTO,
            'borrar'  => 'papelera',    // papelera | no
            'desde'   => date('Y-m-d', strtotime('-2 years')),
            'grupos'  => [],            // id de reunión de Zoom => carpeta (lo que eligió el administrador)
            'escaneo' => [],
            'auto'    => true,          // cada hora busca y pone en cola las grabaciones nuevas
            'auto_estado'   => [],      // ['t' => última búsqueda automática, 'nuevas' => n]
            'usuarios_zoom' => [],      // ['t' => cuándo, 'lista' => usuarios activos] (se renueva cada día)
            'dueno'    => ['refresh' => '', 'email' => ''],   // la cuenta que subió videos a mano (para pasarlos)
            'traspaso' => [],           // ['carpeta', 'por_listar' => [ids], 'listado' => bool, 'compartida' => bool]
        ], (array)Config::get('zoom_drive'));
    }

    public static function guardar(array $cambios): void
    {
        Config::guardar(['zoom_drive' => array_replace(self::conf(), $cambios)]);
    }

    /**
     * Con qué app de Zoom se habla ahora: 'principal' (la de Ajustes) o el id de
     * una cuenta de Zoom APARTE (otra licencia con su propia app). Las licencias de
     * la misma cuenta no hacen falta: la app de siempre ya ve a todos sus usuarios.
     */
    private static string $zc = Zoom::PRINCIPAL;

    private static function zoomConf(): array
    {
        $base = array_replace(['activo' => false, 'account_id' => '', 'client_id' => '', 'client_secret' => ''], (array)Config::get('zoom'));
        $c = self::$zc !== Zoom::PRINCIPAL ? (Zoom::cuentas()[self::$zc] ?? null) : null;
        if ($c && $c['propias']) {
            return ['activo' => $base['activo'], 'account_id' => $c['account_id'], 'client_id' => $c['client_id'], 'client_secret' => $c['client_secret']];
        }
        return $base;
    }

    /** Las apps de Zoom de las que hay que sacar grabaciones: la de siempre y las de cuentas aparte. */
    private static function credenciales(): array
    {
        $out = [Zoom::PRINCIPAL];
        foreach (Zoom::activas() as $id => $c) if ($c['propias']) $out[] = $id;
        return $out;
    }

    public static function zoomListo(): bool
    {
        $c = self::zoomConf();
        return !empty($c['activo']) && $c['account_id'] !== '' && $c['client_id'] !== '' && $c['client_secret'] !== '';
    }

    public static function driveListo(): bool
    {
        return self::refresh() !== '' && trim(self::conf()['carpeta']) !== '';
    }

    public static function listo(): bool
    {
        return self::zoomListo() && self::driveListo() && function_exists('curl_init');
    }

    /** ID de carpeta a partir de un enlace de Drive o del ID tal cual */
    public static function idCarpeta(string $texto): string
    {
        $t = trim($texto);
        if (preg_match('#/folders/([A-Za-z0-9_-]{10,})#', $t, $m)) return $m[1];
        if (preg_match('#[?&]id=([A-Za-z0-9_-]{10,})#', $t, $m)) return $m[1];
        return preg_match('/^[A-Za-z0-9_-]{10,}$/', $t) ? $t : '';
    }

    /* ======================= Llaves ======================= */

    private static function sellar(string $plano): string
    {
        if (class_exists('Correo') && method_exists('Correo', 'sellar') && function_exists('openssl_encrypt')) {
            return 's:' . base64_encode(Correo::sellar($plano));
        }
        return 'p:' . $plano;
    }

    /** El permiso guardado: el de la cuenta de grabaciones o, con 'dueno', el de quien subió videos a mano */
    private static function refresh(string $quien = ''): string
    {
        $r = (string)($quien === 'dueno' ? (self::conf()['dueno']['refresh'] ?? '') : self::conf()['refresh']);
        if (str_starts_with($r, 's:')) {
            if (!class_exists('Correo') && is_file(__DIR__ . '/../mail/Correo.php')) require_once __DIR__ . '/../mail/Correo.php';
            return class_exists('Correo') ? Correo::desellar((string)base64_decode(substr($r, 2))) : '';
        }
        return str_starts_with($r, 'p:') ? substr($r, 2) : '';
    }

    /* ======================= Direcciones (las pruebas usan un servidor falso) ======================= */

    private static function url(string $que): string
    {
        $prueba = rtrim((string)getenv('ZOOM_DRIVE_PRUEBA'), '/');
        $real = [
            'zoom_token' => 'https://zoom.us/oauth/token',
            'zoom'       => 'https://api.zoom.us/v2',
            'g_token'    => 'https://oauth2.googleapis.com/token',
            'drive'      => 'https://www.googleapis.com/drive/v3',
            'subir'      => 'https://www.googleapis.com/upload/drive/v3',
        ];
        $falso = ['zoom_token' => '/zoom/oauth/token', 'zoom' => '/zoom/v2', 'g_token' => '/google/token', 'drive' => '/drive/v3', 'subir' => '/upload/drive/v3'];
        return $prueba !== '' ? $prueba . $falso[$que] : $real[$que];
    }

    /* ======================= Google: conectar Drive ======================= */

    /** Pide a Google el permiso de Drive (lo devuelve a oauth_google.php). 'drive_dueno': el de quien subió videos a mano. */
    public static function urlConectar(string $flujo = 'drive'): string
    {
        $c = GoogleLogin::conf();
        $_SESSION['oauth_state'] = bin2hex(random_bytes(16));
        GoogleLogin::flujo($flujo === 'drive_dueno' ? 'drive_dueno' : 'drive');
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id'     => $c['client_id'],
            'redirect_uri'  => GoogleLogin::redirectUri(),
            'response_type' => 'code',
            'scope'         => 'openid email profile https://www.googleapis.com/auth/drive',
            'state'         => $_SESSION['oauth_state'],
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'include_granted_scopes' => 'true',
        ]);
    }

    public static function guardarConexion(string $refresh, string $email): void
    {
        self::guardar(['refresh' => self::sellar($refresh), 'email' => $email]);
        @unlink(self::cache('drive'));
    }

    public static function desconectar(): void
    {
        self::guardar(['refresh' => '', 'email' => '']);
        @unlink(self::cache('drive'));
    }

    /* ======================= HTTP ======================= */

    /**
     * Una llamada con cURL. Devuelve [código, cuerpo, cabeceras en minúscula].
     * $op: cuerpo (string), cabeceras (lista), seguir (redirecciones), max (corta
     * la respuesta al pasar esos bytes), timeout.
     */
    private static function http(string $metodo, string $url, array $op = []): array
    {
        $ch = curl_init($url);
        $cab = [];
        $cuerpo = '';
        $max = (int)($op['max'] ?? 0);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_HTTPHEADER     => $op['cabeceras'] ?? [],
            CURLOPT_FOLLOWLOCATION => !empty($op['seguir']),
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT        => (int)($op['timeout'] ?? 120),
            CURLOPT_HEADERFUNCTION => function ($c, $linea) use (&$cab) {
                if (preg_match('#^HTTP/\S+\s+\d{3}#', $linea)) $cab = [];   // al seguir una redirección, valen las del final
                $p = strpos($linea, ':');
                if ($p !== false) $cab[strtolower(trim(substr($linea, 0, $p)))] = trim(substr($linea, $p + 1));
                return strlen($linea);
            },
            CURLOPT_WRITEFUNCTION  => function ($c, $datos) use (&$cuerpo, $max) {
                $cuerpo .= $datos;
                return ($max > 0 && strlen($cuerpo) > $max) ? 0 : strlen($datos);   // 0 = cortar
            },
        ]);
        if (array_key_exists('cuerpo', $op)) curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$op['cuerpo']);
        curl_exec($ch);
        $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_errno($ch);
        unset($ch);
        if ($codigo === 0 && $err) self::$ultimoError = 'Sin conexión (cURL ' . $err . ')';
        return [$codigo, $cuerpo, $cab];
    }

    private static function cache(string $que): string
    {
        return __DIR__ . '/../../data/cache_zoom_drive_' . $que . (getenv('ZOOM_DRIVE_PRUEBA') ? '_prueba' : '') . '.json';
    }

    /* ======================= Tokens ======================= */

    private static function tokenZoom(bool $forzar = false): string
    {
        $f = self::cache('zoom' . (self::$zc !== Zoom::PRINCIPAL ? '_' . self::$zc : ''));
        $c = json_decode((string)@file_get_contents($f), true) ?: [];
        if (!$forzar && !empty($c['t']) && ($c['exp'] ?? 0) > time() + 60) return $c['t'];
        $z = self::zoomConf();
        [$codigo, $cuerpo] = self::http('POST', self::url('zoom_token') . '?grant_type=account_credentials&account_id=' . rawurlencode($z['account_id']), [
            'cabeceras' => ['Authorization: Basic ' . base64_encode($z['client_id'] . ':' . $z['client_secret']), 'Content-Type: application/x-www-form-urlencoded'],
            'cuerpo' => '', 'timeout' => 30,
        ]);
        $j = json_decode($cuerpo, true) ?: [];
        if ($codigo !== 200 || empty($j['access_token'])) {
            self::$ultimoError = $codigo === 0 && self::$ultimoError !== '' ? self::$ultimoError
                : 'Zoom no dejó entrar con las credenciales de Ajustes → Reuniones (' . ($j['reason'] ?? $j['error'] ?? ('HTTP ' . $codigo))
                  . '): revisa Account ID, Client ID y Client Secret, y que la app esté activada en marketplace.zoom.us.';
            return '';
        }
        @file_put_contents($f, json_encode(['t' => $j['access_token'], 'exp' => time() + (int)($j['expires_in'] ?? 3600)]));
        return $j['access_token'];
    }

    private static function tokenDrive(bool $forzar = false, string $quien = ''): string
    {
        $f = self::cache($quien === 'dueno' ? 'drive_dueno' : 'drive');
        $c = json_decode((string)@file_get_contents($f), true) ?: [];
        if (!$forzar && !empty($c['t']) && ($c['exp'] ?? 0) > time() + 60) return $c['t'];
        $g = GoogleLogin::conf();
        [$codigo, $cuerpo] = self::http('POST', self::url('g_token'), [
            'cabeceras' => ['Content-Type: application/x-www-form-urlencoded'],
            'cuerpo' => http_build_query(['client_id' => $g['client_id'], 'client_secret' => $g['client_secret'],
                'refresh_token' => self::refresh($quien), 'grant_type' => 'refresh_token']),
            'timeout' => 30,
        ]);
        $j = json_decode($cuerpo, true) ?: [];
        if ($codigo !== 200 || empty($j['access_token'])) {
            $e = (string)($j['error'] ?? '');
            self::$ultimoError = match (true) {
                $codigo === 0 && self::$ultimoError !== '' => self::$ultimoError,
                // Revocado, o la app de Google está en modo «Prueba» (ahí el permiso dura 7 días)
                $e === 'invalid_grant' => 'Google canceló el permiso de Drive. Vuelve a conectar Google Drive; si pasa cada semana, en Google Cloud la app está en modo «Prueba»: pásala a «En producción».',
                in_array($e, ['invalid_client', 'unauthorized_client'], true) => 'Google no reconoce el Client ID / Client Secret de Ajustes → Acceso y respaldo.',
                default => 'Google no renovó el permiso de Drive (' . ($j['error_description'] ?? ($e ?: 'HTTP ' . $codigo)) . '). Vuelve a conectar Google Drive.',
            };
            return '';
        }
        @file_put_contents($f, json_encode(['t' => $j['access_token'], 'exp' => time() + (int)($j['expires_in'] ?? 3600)]));
        return $j['access_token'];
    }

    /** Llamada a la API de Zoom → [código, json] (reintenta una vez con token nuevo) */
    private static function zoom(string $metodo, string $ruta): array
    {
        foreach ([false, true] as $forzar) {
            $t = self::tokenZoom($forzar);
            if ($t === '') return [0, []];
            [$codigo, $cuerpo] = self::http($metodo, self::url('zoom') . $ruta, ['cabeceras' => ['Authorization: Bearer ' . $t], 'timeout' => 60]);
            // 401, o un token guardado de antes de agregar permisos en la app de Zoom: se pide otro
            if ($codigo !== 401 && !($codigo === 400 && self::faltanPermisos(json_decode($cuerpo, true) ?: []))) break;
        }
        $j = json_decode($cuerpo, true) ?: [];
        if ($codigo >= 300) self::$ultimoError = self::errorZoom($codigo, $j);
        return [$codigo, $j];
    }

    /** Llamada a la API de Drive (JSON) → [código, json, cabeceras]. $quien 'dueno': con la cuenta que subió videos a mano. */
    private static function drive(string $metodo, string $url, ?array $json = null, array $mas = [], string $quien = '', int $timeout = 60): array
    {
        foreach ([false, true] as $forzar) {
            $t = self::tokenDrive($forzar, $quien);
            if ($t === '') return [0, [], []];
            $cab = array_merge(['Authorization: Bearer ' . $t], $mas);
            $op = ['cabeceras' => $cab, 'timeout' => $timeout];
            if ($json !== null) { $op['cuerpo'] = json_encode($json, JSON_UNESCAPED_UNICODE); $op['cabeceras'][] = 'Content-Type: application/json; charset=UTF-8'; }
            elseif ($metodo === 'POST') $op['cuerpo'] = '';
            [$codigo, $cuerpo, $cabR] = self::http($metodo, $url, $op);
            if ($codigo !== 401) break;
        }
        $j = json_decode($cuerpo, true) ?: [];
        if ($codigo >= 300 && $codigo !== 308) self::$ultimoError = self::errorDrive($codigo, $j);
        return [$codigo, $j, $cabR];
    }

    /** Los permisos de Zoom y cómo se llaman en el Marketplace (inglés · español) */
    private const PERMISOS_ZOOM = [
        'user:read:list_users:admin'                     => 'List users · Ver la lista de usuarios',
        'cloud_recording:read:list_user_recordings:admin' => 'List all recordings · Ver todas las grabaciones de un usuario',
        'cloud_recording:read:list_recording_files:admin' => 'Get meeting recordings · Ver las grabaciones de una reunión',
        'cloud_recording:delete:meeting_recording:admin'  => 'Delete meeting recordings · Eliminar grabaciones de una reunión',
    ];

    /** ¿Zoom dice que al token le faltan permisos? (código 4711, «does not contain scopes») */
    private static function faltanPermisos(array $j): bool
    {
        return (int)($j['code'] ?? 0) === 4711 || stripos((string)($j['message'] ?? ''), 'scope') !== false;
    }

    /** El error de Zoom dicho en español y con qué hacer */
    private static function errorZoom(int $codigo, array $j): string
    {
        $msg = (string)($j['message'] ?? '');
        if (self::faltanPermisos($j)) {
            preg_match('/scopes?:\s*\[([^\]]*)\]/i', $msg, $m);
            $faltan = array_filter(array_map('trim', explode(',', $m[1] ?? '')));
            $nombres = array_map(fn($s) => isset(self::PERMISOS_ZOOM[$s]) ? '«' . self::PERMISOS_ZOOM[$s] . '» (' . $s . ')' : $s, $faltan);
            return 'A la app de Zoom le falta ' . ($nombres ? 'el permiso ' . implode(', ', $nombres) : 'un permiso') . '. Agrégalo en marketplace.zoom.us → Manage → tu app → Scopes y vuelve a activarla.';
        }
        if ($codigo === 404) return 'Zoom no encontró la reunión o el usuario (' . ($msg ?: 'HTTP 404') . ').';
        return 'Zoom respondió: ' . ($msg ?: 'HTTP ' . $codigo) . '.';
    }

    /** El error de Drive dicho en español y con qué hacer */
    private static function errorDrive(int $codigo, array $j): string
    {
        $err = (array)($j['error'] ?? []);
        $razon = (string)($err['errors'][0]['reason'] ?? '');
        foreach ((array)($err['details'] ?? []) as $d) $razon .= ' ' . (string)($d['reason'] ?? '');
        $msg = (string)($err['message'] ?? '');
        $correo = self::conf()['email'];
        return match (true) {
            str_contains($razon, 'accessNotConfigured') || str_contains($razon, 'SERVICE_DISABLED') || stripos($msg, 'has not been used') !== false
                => 'Falta habilitar la «Google Drive API» en Google Cloud (APIs y servicios → Biblioteca → Google Drive API → Habilitar), en el mismo proyecto del acceso con Google.',
            str_contains($razon, 'insufficientPermissions') || str_contains($razon, 'ACCESS_TOKEN_SCOPE_INSUFFICIENT') || stripos($msg, 'insufficient') !== false
                => 'Al conectar no se dio el permiso de Drive. Pulsa «Cambiar cuenta» y, en la pantalla de Google, marca la casilla de Google Drive.',
            $codigo === 404
                => 'No encuentro la carpeta de Drive' . ($correo !== '' ? ' con la cuenta ' . $correo : '') . ': revisa el enlace o compártela con esa cuenta como editor.',
            $codigo === 403
                => 'Drive no dejó entrar' . ($correo !== '' ? ' a ' . $correo : '') . ': ' . ($msg ?: 'sin permiso') . '.',
            default => 'Drive respondió: ' . ($msg ?: 'HTTP ' . $codigo) . '.',
        };
    }

    /* ======================= Pruebas de conexión ======================= */

    /** ['ok'=>bool, 'msg'=>...] — Zoom: token y permiso para listar los usuarios */
    public static function probarZoom(): array
    {
        self::$ultimoError = '';
        if (!self::zoomListo()) return ['ok' => false, 'msg' => 'Falta conectar Zoom en Ajustes → Reuniones → Conexión con Zoom.'];
        $partes = [];
        $ok = true;
        foreach (self::credenciales() as $zc) {
            self::$zc = $zc;
            @unlink(self::cache('zoom' . ($zc !== Zoom::PRINCIPAL ? '_' . $zc : '')));   // token nuevo: así toma los permisos que se acaban de agregar
            [$codigo, $j] = self::zoom('GET', '/users?page_size=1&status=active');
            $nombre = count(self::credenciales()) > 1 ? Zoom::nombre($zc) . ': ' : '';
            if ($codigo === 200) $partes[] = $nombre . 'Zoom conectado, ' . (int)($j['total_records'] ?? 0) . ' usuario(s) en la cuenta.';
            else { $ok = false; $partes[] = $nombre . (self::$ultimoError ?: 'Zoom no respondió.'); }
        }
        self::$zc = Zoom::PRINCIPAL;
        return ['ok' => $ok, 'msg' => implode(' ', $partes)];
    }

    /** Revisa que la carpeta de Drive exista y se pueda escribir en ella */
    public static function probarCarpeta(): array
    {
        self::$ultimoError = '';
        $id = self::conf()['carpeta'];
        [$codigo, $j] = self::drive('GET', self::url('drive') . '/files/' . rawurlencode($id) . '?fields=id,name,mimeType,capabilities(canAddChildren)&supportsAllDrives=true');
        if ($codigo !== 200) return ['ok' => false, 'msg' => self::$ultimoError ?: 'No se pudo abrir la carpeta de Drive.'];
        if (($j['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') return ['ok' => false, 'msg' => 'Ese enlace no es una carpeta de Drive.'];
        if (isset($j['capabilities']['canAddChildren']) && !$j['capabilities']['canAddChildren']) {
            return ['ok' => false, 'msg' => 'La cuenta ' . self::conf()['email'] . ' puede ver «' . $j['name'] . '» pero no agregar archivos: compártela con permiso de editor.'];
        }
        return ['ok' => true, 'msg' => 'Carpeta «' . ($j['name'] ?? '') . '» lista para recibir las grabaciones.', 'nombre' => (string)($j['name'] ?? '')];
    }

    /* ======================= Escaneo de Zoom ======================= */

    private static function tabla(): JsonStore { return new JsonStore('zoom_drive'); }

    /**
     * Busca grabaciones nuevas, por partes (cabe en una petición web).
     * Recorre los usuarios de la cuenta y, para cada uno, los meses desde la fecha
     * elegida. Devuelve ['terminado'=>bool, 'texto'=>'Usuario 2 de 4 · mar 2025', 'nuevas'=>n].
     */
    public static function buscar(int $segundos, bool $reiniciar = false): array
    {
        self::$ultimoError = '';
        $inicio = time();
        $conf = self::conf();
        $e = $reiniciar ? [] : (array)$conf['escaneo'];
        if (empty($e['usuarios'])) $e = [];
        if (!$e) {
            $usuarios = [];
            foreach (self::credenciales() as $zc) {
                self::$zc = $zc;
                foreach (['active', 'inactive'] as $estado) {
                    $token = '';
                    do {
                        [$codigo, $j] = self::zoom('GET', '/users?page_size=300&status=' . $estado . ($token !== '' ? '&next_page_token=' . rawurlencode($token) : ''));
                        if ($codigo !== 200) {
                            // La app de siempre tiene que responder; una cuenta aparte que falla no frena a las demás
                            if ($estado === 'active' && $zc === Zoom::PRINCIPAL) { self::$zc = Zoom::PRINCIPAL; return ['terminado' => true, 'error' => self::$ultimoError, 'texto' => '', 'nuevas' => 0]; }
                            break;
                        }
                        foreach ((array)($j['users'] ?? []) as $u) $usuarios[] = ['id' => (string)$u['id'], 'email' => (string)($u['email'] ?? ''), 'zc' => $zc];
                        $token = (string)($j['next_page_token'] ?? '');
                    } while ($token !== '');
                }
            }
            self::$zc = Zoom::PRINCIPAL;
            $e = ['usuarios' => $usuarios, 'u' => 0, 'mes' => date('Y-m-01', strtotime($conf['desde'])), 'nuevas' => 0, 'terminado' => false, 'empezo' => date('Y-m-d H:i')];
        }
        $proyectos = self::proyectos();
        $reuniones = self::reunionesPanel();
        $existentes = [];
        foreach (self::tabla()->all() as $f) $existentes[(string)$f['zoom_file']] = $f;
        while (!$e['terminado'] && time() - $inicio < $segundos) {
            $u = $e['usuarios'][$e['u']] ?? null;
            if (!$u) { $e['terminado'] = true; break; }
            $desde = $e['mes'];
            $hasta = min(date('Y-m-t', strtotime($desde)), date('Y-m-d'));
            $token = '';
            self::$zc = (string)($u['zc'] ?? Zoom::PRINCIPAL);
            do {
                [$codigo, $j] = self::zoom('GET', '/users/' . rawurlencode($u['id']) . '/recordings?page_size=300&from=' . $desde . '&to=' . $hasta
                    . ($token !== '' ? '&next_page_token=' . rawurlencode($token) : ''));
                if ($codigo !== 200) {
                    self::guardar(['escaneo' => $e]);
                    return ['terminado' => false, 'error' => self::$ultimoError, 'texto' => self::textoEscaneo($e), 'nuevas' => $e['nuevas']];
                }
                foreach ((array)($j['meetings'] ?? []) as $m) {
                    $e['nuevas'] += self::anotarReunion($m, $u['email'], $existentes, $proyectos, $reuniones);
                }
                $token = (string)($j['next_page_token'] ?? '');
            } while ($token !== '');
            // Siguiente mes; al llegar a hoy, siguiente usuario
            $sig = date('Y-m-01', strtotime($desde . ' +1 month'));
            if ($sig > date('Y-m-d')) { $e['u']++; $e['mes'] = date('Y-m-01', strtotime($conf['desde'])); }
            else $e['mes'] = $sig;
            if ($e['u'] >= count($e['usuarios'])) $e['terminado'] = true;
        }
        if ($e['terminado']) $e['termino'] = date('Y-m-d H:i');
        self::guardar(['escaneo' => $e]);
        return ['terminado' => (bool)$e['terminado'], 'texto' => self::textoEscaneo($e), 'nuevas' => (int)$e['nuevas']];
    }

    private static function textoEscaneo(array $e): string
    {
        $n = count((array)($e['usuarios'] ?? []));
        if (!empty($e['terminado'])) return 'Búsqueda terminada';
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $t = strtotime($e['mes'] ?? 'now');
        return 'Usuario ' . min($n, (int)($e['u'] ?? 0) + 1) . ' de ' . $n . ' · ' . $meses[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
    }

    /** Cuánto dura un archivo de la grabación, en segundos (0 si Zoom no lo dice). */
    private static function segundos(array $f, array $m): int
    {
        $a = strtotime((string)($f['recording_start'] ?? ''));
        $b = strtotime((string)($f['recording_end'] ?? ''));
        if ($a && $b && $b > $a) return $b - $a;
        return max(0, (int)($m['duration'] ?? 0)) * 60;
    }

    /** Guarda los archivos de una reunión grabada (sin repetir). Devuelve cuántos son nuevos. */
    private static function anotarReunion(array $m, string $host, array &$existentes, array $proyectos, array $reuniones, string $estadoNuevo = 'nuevo'): int
    {
        $archivos = array_values(array_filter((array)($m['recording_files'] ?? []),
            fn($f) => ($f['status'] ?? 'completed') === 'completed' && !empty($f['id']) && !empty($f['download_url'])));
        if (!$archivos) return 0;
        $inicio = self::horaLocal((string)($m['start_time'] ?? ''));
        $idReunion = (string)($m['id'] ?? '');
        $delPanel = $reuniones[$idReunion] ?? null;
        // Si la reunión salió del panel, se llama como en el panel
        $tema = trim((string)($delPanel['tema'] ?? '')) ?: (trim((string)($m['topic'] ?? '')) ?: 'Reunión');
        $grupo = self::grupoSugerido($idReunion, $proyectos, $reuniones);
        $manual = !empty(((array)self::conf()['grupos'])[$idReunion]);
        $videos = count(array_filter($archivos, fn($f) => self::tipo($f) === 'video'));
        $nuevas = 0;
        foreach ($archivos as $f) {
            $id = (string)$f['id'];
            $fila = [
                'zoom_file'  => $id,
                'uuid'       => (string)($m['uuid'] ?? ''),
                'reunion'    => $idReunion,
                'tema'       => $tema,
                'inicio'     => $inicio,
                'host'       => $host,
                'file_type'  => strtoupper((string)($f['file_type'] ?? '')),
                'rec_type'   => (string)($f['recording_type'] ?? ''),
                'ext'        => self::extension($f),
                'tamano'     => (int)($f['file_size'] ?? 0),
                'segundos'   => self::segundos($f, $m),
                'tipo'       => self::tipo($f),
                'nombre'     => self::nombre($inicio, $tema, $f, $videos),
                'url'        => (string)$f['download_url'],
                'del_panel'  => $delPanel !== null,
                'zc'         => self::$zc,
            ];
            if (isset($existentes[$id])) {
                $ya = $existentes[$id];
                // Cuánto dura (las anotadas antes no lo guardaban): sirve para elegir la parte buena del día
                if ((int)($ya['segundos'] ?? 0) <= 0 && $fila['segundos'] > 0) self::tabla()->update((int)$ya['id'], ['segundos' => $fila['segundos']]);
                // Lo que puede cambiar: el enlace de Zoom y, si todavía no se sube, el nombre
                // y la carpeta (por ejemplo, la reunión ahora sí está en el panel). Lo que
                // eligió el administrador a mano se respeta.
                if (in_array($ya['estado'] ?? '', ['nuevo', 'error'], true)) {
                    $cambio = ['url' => $fila['url'], 'tamano' => $fila['tamano'], 'tema' => $fila['tema'], 'nombre' => $fila['nombre'], 'del_panel' => $fila['del_panel']];
                    if (!$manual) $cambio['grupo'] = $grupo;
                    self::tabla()->update((int)$ya['id'], $cambio);
                } elseif (($ya['estado'] ?? '') === 'en_cola') {
                    self::tabla()->update((int)$ya['id'], ['url' => $fila['url']]);
                }
                continue;
            }
            $fila += ['grupo' => $grupo, 'estado' => $estadoNuevo, 'sesion' => '', 'subido' => 0, 'drive_id' => '', 'error' => '', 'intentos' => 0,
                      'encontrado' => date('Y-m-d H:i'), 'actualizado' => date('Y-m-d H:i')];
            $existentes[$id] = self::tabla()->insert($fila);
            $nuevas++;
        }
        return $nuevas;
    }

    private static function horaLocal(string $utc): string
    {
        try {
            $d = new DateTime($utc !== '' ? $utc : 'now');
            $d->setTimezone(new DateTimeZone((string)(Config::get('zoom')['zona'] ?? '') ?: 'America/Guayaquil'));
            return $d->format('Y-m-d H:i');
        } catch (Exception $e) {
            return date('Y-m-d H:i');
        }
    }

    public static function tipo(array $f): string
    {
        $t = strtoupper((string)($f['file_type'] ?? $f['file_type'] ?? ''));
        if ($t === 'MP4') return 'video';
        if ($t === 'M4A') return 'audio';
        return 'texto';
    }

    private static function extension(array $f): string
    {
        $ext = strtolower((string)($f['file_extension'] ?? ''));
        if ($ext !== '') return $ext;
        return match (strtoupper((string)($f['file_type'] ?? ''))) {
            'MP4' => 'mp4', 'M4A' => 'm4a', 'TRANSCRIPT', 'CC' => 'vtt', 'CHAT' => 'txt', 'CSV' => 'csv', 'TIMELINE', 'SUMMARY' => 'json', default => 'bin',
        };
    }

    /** «2026-10-14 09.00 Daily SIAU-UBE (pantalla y orador).mp4» */
    private static function nombre(string $inicio, string $tema, array $f, int $videos): string
    {
        $tema = trim(preg_replace('/[\\\\\/:*?"<>|\r\n\t]+/u', ' ', $tema));
        $tema = mb_substr(preg_replace('/\s+/u', ' ', $tema), 0, 110);
        $base = str_replace(':', '.', $inicio) . ' ' . $tema;
        $vistas = [
            'shared_screen_with_speaker_view' => 'pantalla y orador', 'shared_screen_with_speaker_view(CC)' => 'pantalla y orador',
            'shared_screen_with_gallery_view' => 'pantalla y galería', 'speaker_view' => 'orador', 'gallery_view' => 'galería',
            'shared_screen' => 'pantalla', 'active_speaker' => 'orador', 'audio_only' => 'audio',
        ];
        $sufijo = match (strtoupper((string)($f['file_type'] ?? ''))) {
            'MP4'        => $videos > 1 ? ' (' . ($vistas[$f['recording_type'] ?? ''] ?? 'video') . ')' : '',
            'M4A'        => '',
            'TRANSCRIPT' => ' - transcripción',
            'CC'         => ' - subtítulos',
            'CHAT'       => ' - chat',
            'CSV'        => ' - encuestas',
            'TIMELINE'   => ' - línea de tiempo',
            'SUMMARY'    => ' - resumen',
            default      => ' - ' . strtolower((string)($f['file_type'] ?? 'archivo')),
        };
        return $base . $sufijo . '.' . self::extension($f);
    }

    /* ======================= Clasificación por proyecto ======================= */

    /** Nombres de los proyectos del panel (las carpetas de primer nivel) */
    public static function proyectos(): array
    {
        $n = [];
        foreach ((new ProyectoRepo())->todos() as $p) {
            $nombre = trim((string)($p['nombre'] ?? ''));
            if ($nombre !== '') $n[(int)$p['id']] = $nombre;
        }
        return $n;
    }

    /** id de reunión de Zoom => ['proyecto' => id, 'tema' => nombre], de las reuniones creadas desde el panel */
    private static function reunionesPanel(): array
    {
        $r = [];
        foreach ((new JsonStore('reuniones'))->all() as $x) {
            if (!empty($x['zoom_id'])) $r[(string)$x['zoom_id']] = ['proyecto' => (int)($x['proyecto_id'] ?? 0), 'tema' => (string)($x['topic'] ?? '')];
        }
        return $r;
    }

    /**
     * Carpeta para una reunión: la que eligió el administrador para esa reunión;
     * si no, el proyecto de la reunión del panel (se sabe de dónde salió);
     * si no se creó desde el panel, «Otras».
     */
    public static function grupoSugerido(string $idReunion, array $proyectos, array $reuniones): string
    {
        $elegidos = (array)self::conf()['grupos'];
        if ($idReunion !== '' && !empty($elegidos[$idReunion])) return (string)$elegidos[$idReunion];
        $pid = (int)($reuniones[$idReunion]['proyecto'] ?? 0);
        if ($idReunion !== '' && $pid > 0 && isset($proyectos[$pid])) return $proyectos[$pid];
        return self::OTRAS;
    }

    /** El administrador cambia la carpeta de una reunión: vale para todas sus grabaciones que aún no se subieron */
    public static function cambiarGrupo(string $idReunion, string $grupo): int
    {
        $grupo = trim(preg_replace('/[\\\\\/:*?"<>|\r\n\t]+/u', ' ', $grupo));
        if ($idReunion === '' || $grupo === '') return 0;
        $elegidos = (array)self::conf()['grupos'];
        $elegidos[$idReunion] = $grupo;
        self::guardar(['grupos' => $elegidos]);
        $n = 0;
        foreach (self::tabla()->where('reunion', $idReunion) as $f) {
            if (in_array($f['estado'], ['nuevo', 'en_cola', 'error'], true)) { self::tabla()->update((int)$f['id'], ['grupo' => $grupo]); $n++; }
        }
        return $n;
    }

    /* ======================= Cola ======================= */

    /** Pone en cola las grabaciones (por uuid de reunión) */
    public static function encolar(array $uuids): int
    {
        $set = array_flip(array_map('strval', $uuids));
        $n = 0;
        foreach (self::tabla()->all() as $f) {
            if (isset($set[(string)$f['uuid']]) && in_array($f['estado'], ['nuevo', 'error'], true)) {
                self::tabla()->update((int)$f['id'], ['estado' => 'en_cola', 'error' => '', 'intentos' => 0, 'actualizado' => date('Y-m-d H:i')]);
                $n++;
            }
        }
        return $n;
    }

    public static function sacarDeCola(array $uuids): int
    {
        $set = array_flip(array_map('strval', $uuids));
        $n = 0;
        foreach (self::tabla()->all() as $f) {
            if (isset($set[(string)$f['uuid']]) && $f['estado'] === 'en_cola') {
                self::tabla()->update((int)$f['id'], ['estado' => 'nuevo']);
                $n++;
            }
        }
        return $n;
    }

    /* ======================= Drive: carpetas y archivos ======================= */

    private static function comillas(string $t): string
    {
        return str_replace(["\\", "'"], ["\\\\", "\\'"], $t);
    }

    /** Busca o crea una subcarpeta (se recuerda en la tabla zoom_drive_carpetas) */
    private static function carpeta(string $padre, string $nombre): string
    {
        $cache = new JsonStore('zoom_drive_carpetas');
        $clave = $padre . '/' . $nombre;
        foreach ($cache->where('clave', $clave) as $c) return (string)$c['drive_id'];
        $q = "name = '" . self::comillas($nombre) . "' and '" . self::comillas($padre) . "' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false";
        [$codigo, $j] = self::drive('GET', self::url('drive') . '/files?q=' . rawurlencode($q) . '&fields=files(id,name)&supportsAllDrives=true&includeItemsFromAllDrives=true');
        if ($codigo !== 200) return '';
        $id = (string)($j['files'][0]['id'] ?? '');
        if ($id === '') {
            [$codigo, $j] = self::drive('POST', self::url('drive') . '/files?fields=id&supportsAllDrives=true',
                ['name' => $nombre, 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => [$padre]]);
            if ($codigo !== 200 || empty($j['id'])) return '';
            $id = (string)$j['id'];
        }
        $cache->insert(['clave' => $clave, 'drive_id' => $id]);
        return $id;
    }

    /** Carpeta final de un archivo: Grupo / Videos|Audios|Textos / AAAA-MM */
    private static function carpetaDe(array $f): string
    {
        $raiz = self::conf()['carpeta'];
        $g = self::carpeta($raiz, (string)$f['grupo']);
        if ($g === '') return '';
        $t = self::carpeta($g, self::TIPOS_CARPETA[$f['tipo']] ?? 'Textos');
        if ($t === '') return '';
        return self::carpeta($t, substr((string)$f['inicio'], 0, 7));
    }

    private static function yaEnDrive(string $carpeta, string $nombre): ?array
    {
        $q = "name = '" . self::comillas($nombre) . "' and '" . self::comillas($carpeta) . "' in parents and trashed = false";
        [$codigo, $j] = self::drive('GET', self::url('drive') . '/files?q=' . rawurlencode($q) . '&fields=files(id,name,size)&supportsAllDrives=true&includeItemsFromAllDrives=true');
        return $codigo === 200 && !empty($j['files'][0]) ? $j['files'][0] : null;
    }

    private static function mime(string $ext): string
    {
        return ['mp4' => 'video/mp4', 'm4a' => 'audio/mp4', 'vtt' => 'text/vtt', 'txt' => 'text/plain', 'csv' => 'text/csv', 'json' => 'application/json'][$ext] ?? 'application/octet-stream';
    }

    /** Sube un archivo chico de una vez. Devuelve el id en Drive o '' */
    private static function subirDeUna(string $carpeta, string $nombre, string $mime, string $datos): array
    {
        $limite = 'zd' . bin2hex(random_bytes(8));
        $meta = json_encode(['name' => $nombre, 'parents' => [$carpeta]], JSON_UNESCAPED_UNICODE);
        $cuerpo = "--$limite\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$limite\r\nContent-Type: $mime\r\n\r\n$datos\r\n--$limite--";
        $t = self::tokenDrive();
        if ($t === '') return ['', 0];
        [$codigo, $r] = self::http('POST', self::url('subir') . '/files?uploadType=multipart&fields=id,size&supportsAllDrives=true', [
            'cabeceras' => ['Authorization: Bearer ' . $t, 'Content-Type: multipart/related; boundary=' . $limite], 'cuerpo' => $cuerpo, 'timeout' => 120,
        ]);
        $j = json_decode($r, true) ?: [];
        if ($codigo !== 200 || empty($j['id'])) { self::$ultimoError = 'Drive: ' . ($j['error']['message'] ?? ('HTTP ' . $codigo)); return ['', 0]; }
        return [(string)$j['id'], (int)($j['size'] ?? strlen($datos))];
    }

    /* ======================= Zoom: descargar y borrar ======================= */

    /**
     * Descarga [desde, desde+largo) de un archivo de Zoom; con $largo 0, el
     * archivo entero (solo para los chicos). Devuelve [bytes|null, ¿por partes?]
     */
    private static function bajar(string $url, int $desde, int $largo): array
    {
        $t = self::tokenZoom();
        if ($t === '') return [null, false];
        $u = $url . (str_contains($url, '?') ? '&' : '?') . 'access_token=' . rawurlencode($t);
        [$codigo, $datos] = self::http('GET', $u, [
            'cabeceras' => $largo > 0 ? ['Range: bytes=' . $desde . '-' . ($desde + $largo - 1)] : [],
            'seguir' => true, 'max' => ($largo > 0 ? $largo : self::DE_UNA * 2) + 1024, 'timeout' => 300,
        ]);
        if ($codigo === 206) return [substr($datos, 0, $largo), true];
        if ($codigo === 200 && $desde === 0) return [$largo > 0 ? substr($datos, 0, $largo) : $datos, false];
        self::$ultimoError = $codigo === 200
            ? 'Zoom no deja bajar este archivo por partes.'
            : 'Zoom no entregó el archivo (HTTP ' . $codigo . ($codigo === 401 || $codigo === 403 ? ': revisa el permiso recording:read:admin' : '') . ').';
        return [null, false];
    }

    /** Manda a la papelera de Zoom TODOS los archivos de esa reunión (30 días para recuperarla) */
    private static function aPapelera(string $uuid): bool
    {
        $enc = (str_starts_with($uuid, '/') || str_contains($uuid, '//')) ? rawurlencode(rawurlencode($uuid)) : rawurlencode($uuid);
        [$codigo] = self::zoom('DELETE', '/meetings/' . $enc . '/recordings?action=trash');
        return $codigo === 204 || $codigo === 200 || $codigo === 404;   // 404: ya no estaba
    }

    /* ======================= El trabajo ======================= */

    /**
     * Avanza la cola durante $segundos: sube por pedazos y, cuando una reunión
     * está entera en Drive, la manda a la papelera de Zoom. Un solo proceso a la
     * vez (candado). Devuelve el resumen.
     */
    public static function paso(int $segundos): array
    {
        $candado = @fopen(__DIR__ . '/../../data/zoom_drive.lock', 'c');
        if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) {
            return ['ocupado' => true] + self::resumen();
        }
        try {
            if (!self::listo()) return ['error' => 'Falta conectar Zoom o Google Drive.'] + self::resumen();
            @set_time_limit($segundos + 120);
            // Sin que nadie lo pida: las grabaciones nuevas entran solas a la cola
            self::automatico(max(5, intdiv($segundos, 4)));
            $fin = microtime(true) + $segundos;
            while (microtime(true) < $fin) {
                $f = self::siguiente();
                if (!$f) break;
                self::avanzar($f, $fin);
            }
            self::liberarZoom();
        } finally {
            flock($candado, LOCK_UN);
            fclose($candado);
        }
        return self::resumen();
    }

    private static function siguiente(): ?array
    {
        $cola = array_filter(self::tabla()->all(), fn($f) => in_array($f['estado'], ['subiendo', 'en_cola'], true));
        if (!$cola) return null;
        usort($cola, fn($a, $b) => [$a['estado'] === 'subiendo' ? 0 : 1, $a['inicio'], $a['id']] <=> [$b['estado'] === 'subiendo' ? 0 : 1, $b['inicio'], $b['id']]);
        return reset($cola);
    }

    private static function fallo(array $f, string $msg): void
    {
        $n = (int)($f['intentos'] ?? 0) + 1;
        self::tabla()->update((int)$f['id'], [
            'intentos' => $n, 'error' => $msg, 'actualizado' => date('Y-m-d H:i'),
            // Tras 5 intentos queda en «error» (se reintenta desde la página); antes, sigue en su lugar
            'estado' => $n >= 5 ? 'error' : $f['estado'],
        ]);
    }

    /** Un archivo: lo sube entero (chico) o un pedazo más (grande) */
    private static function avanzar(array $f, float $fin): void
    {
        self::$ultimoError = '';
        self::$zc = (string)($f['zc'] ?? '') ?: Zoom::PRINCIPAL;   // se baja con la app de la que vino
        $id = (int)$f['id'];
        $carpeta = self::carpetaDe($f);
        if ($carpeta === '') { self::fallo($f, self::$ultimoError ?: 'No se pudo crear la carpeta en Drive.'); return; }

        // ¿Ya está (una corrida anterior lo subió)? Mismo nombre y tamaño
        if ($f['estado'] === 'en_cola') {
            $ya = self::yaEnDrive($carpeta, (string)$f['nombre']);
            if ($ya && (int)($ya['size'] ?? -1) === (int)$f['tamano']) {
                self::tabla()->update($id, ['estado' => 'en_drive', 'drive_id' => (string)$ya['id'], 'subido' => (int)$f['tamano'], 'error' => '', 'actualizado' => date('Y-m-d H:i')]);
                return;
            }
        }

        $total = (int)$f['tamano'];
        // Chicos (los textos, y cualquier archivo de hasta 5 MB): de una sola vez
        if ($total <= self::DE_UNA) {
            [$datos] = self::bajar((string)$f['url'], 0, 0);
            if ($datos === null) { self::fallo($f, self::$ultimoError); return; }
            if ($total > 0 && strlen($datos) !== $total) {
                // Un texto puede venir con otro tamaño que el anunciado: vale lo que llegó.
                // Un video o un audio, no: se reintenta.
                if ($f['tipo'] !== 'texto' || $datos === '') { self::fallo($f, 'Zoom entregó ' . strlen($datos) . ' de ' . $total . ' bytes.'); return; }
                $total = strlen($datos);
                self::tabla()->update($id, ['tamano' => $total]);
            }
            [$did, $tam] = self::subirDeUna($carpeta, (string)$f['nombre'], self::mime((string)$f['ext']), $datos);
            if ($did === '') { self::fallo($f, self::$ultimoError); return; }
            // La transcripción, además, en texto corrido para leerla sin programas
            if ($f['file_type'] === 'TRANSCRIPT') {
                self::subirDeUna($carpeta, preg_replace('/\.vtt$/', '', (string)$f['nombre']) . '.txt', 'text/plain', self::vttATexto($datos));
            }
            self::tabla()->update($id, ['estado' => 'en_drive', 'drive_id' => $did, 'subido' => $total, 'error' => '', 'actualizado' => date('Y-m-d H:i')]);
            return;
        }

        // Grandes: subida reanudable, pedazo a pedazo
        $sesion = (string)$f['sesion'];
        $subido = (int)$f['subido'];
        if ($sesion === '') {
            [$codigo, , $cab] = self::drive('POST', self::url('subir') . '/files?uploadType=resumable&fields=id,size&supportsAllDrives=true',
                ['name' => $f['nombre'], 'parents' => [$carpeta]],
                ['X-Upload-Content-Type: ' . self::mime((string)$f['ext']), 'X-Upload-Content-Length: ' . $total]);
            $sesion = (string)($cab['location'] ?? '');
            if ($codigo !== 200 || $sesion === '') { self::fallo($f, self::$ultimoError ?: 'Drive no abrió la subida.'); return; }
            $subido = 0;
            self::tabla()->update($id, ['estado' => 'subiendo', 'sesion' => $sesion, 'subido' => 0, 'actualizado' => date('Y-m-d H:i')]);
        }
        while ($subido < $total && microtime(true) < $fin) {
            $largo = min(self::PEDAZO, $total - $subido);
            [$datos, $partes] = self::bajar((string)$f['url'], $subido, $largo);
            if ($datos === null || strlen($datos) !== $largo || ($subido > 0 && !$partes)) {
                self::fallo(array_replace($f, ['estado' => 'subiendo']), self::$ultimoError ?: 'Zoom no entregó el pedazo completo.');
                return;
            }
            $t = self::tokenDrive();
            if ($t === '') { self::fallo($f, self::$ultimoError); return; }
            [$codigo, $r, $cab] = self::http('PUT', $sesion, [
                'cabeceras' => ['Authorization: Bearer ' . $t, 'Content-Type: ' . self::mime((string)$f['ext']), 'Content-Length: ' . $largo,
                                'Content-Range: bytes ' . $subido . '-' . ($subido + $largo - 1) . '/' . $total, 'Expect:'],
                'cuerpo' => $datos, 'timeout' => 300,
            ]);
            unset($datos);
            if ($codigo === 308) {
                // Drive dice hasta dónde llegó (puede ser menos de lo enviado)
                $subido = preg_match('/bytes=0-(\d+)/', (string)($cab['range'] ?? ''), $m) ? (int)$m[1] + 1 : $subido;
                self::tabla()->update($id, ['subido' => $subido, 'actualizado' => date('Y-m-d H:i'), 'error' => '']);
                continue;
            }
            if ($codigo === 200 || $codigo === 201) {
                $j = json_decode($r, true) ?: [];
                $did = (string)($j['id'] ?? '');
                $tam = (int)($j['size'] ?? 0);
                if ($did !== '' && $tam === 0) {
                    [, $m2] = self::drive('GET', self::url('drive') . '/files/' . rawurlencode($did) . '?fields=size&supportsAllDrives=true');
                    $tam = (int)($m2['size'] ?? 0);
                }
                if ($did === '' || $tam !== $total) {
                    self::tabla()->update($id, ['sesion' => '', 'subido' => 0]);
                    self::fallo(array_replace($f, ['estado' => 'en_cola']), 'En Drive quedó con ' . $tam . ' de ' . $total . ' bytes: se vuelve a subir.');
                    return;
                }
                self::tabla()->update($id, ['estado' => 'en_drive', 'drive_id' => $did, 'subido' => $total, 'sesion' => '', 'error' => '', 'actualizado' => date('Y-m-d H:i')]);
                return;
            }
            if ($codigo === 404 || $codigo === 410) {
                // La sesión de Drive venció (dura una semana): se empieza de nuevo
                self::tabla()->update($id, ['sesion' => '', 'subido' => 0, 'estado' => 'en_cola']);
                return;
            }
            self::fallo(array_replace($f, ['estado' => 'subiendo']), 'Drive no recibió el pedazo (HTTP ' . $codigo . ').');
            return;
        }
    }

    /** Las reuniones que ya están enteras en Drive se mandan a la papelera de Zoom */
    private static function liberarZoom(): void
    {
        if (self::conf()['borrar'] !== 'papelera') return;
        $porReunion = [];
        foreach (self::tabla()->all() as $f) $porReunion[(string)$f['uuid']][] = $f;
        foreach ($porReunion as $uuid => $archivos) {
            $estados = array_unique(array_column($archivos, 'estado'));
            if ($uuid === '' || $estados !== ['en_drive']) continue;
            self::$zc = (string)($archivos[0]['zc'] ?? '') ?: Zoom::PRINCIPAL;
            if (self::aPapelera($uuid)) {
                foreach ($archivos as $f) self::tabla()->update((int)$f['id'], ['estado' => 'borrado', 'borrado' => date('Y-m-d H:i'), 'error' => '']);
            } else {
                foreach ($archivos as $f) self::tabla()->update((int)$f['id'], ['error' => 'Está en Drive, pero Zoom no la dejó mandar a la papelera: ' . self::$ultimoError]);
            }
        }
    }

    private static function vttATexto(string $vtt): string
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $vtt) as $l) {
            $l = trim($l);
            if ($l === '' || $l === 'WEBVTT' || str_contains($l, '-->') || ctype_digit($l) || str_starts_with($l, 'NOTE ')) continue;
            $out[] = $l;
        }
        return implode("\n", $out) . "\n";
    }

    /* ======================= Solo, cada hora ======================= */

    /**
     * Cada hora (lo llama paso(), con el candado puesto): busca las grabaciones de
     * los últimos días de todos los usuarios de Zoom y las deja en cola, sin que
     * nadie entre a la página. Las de reuniones del panel que ya estaban en la
     * lista sin subir, también. Si la búsqueda completa (desde la fecha de la
     * página) nunca terminó, la sigue de a poco en cada vuelta.
     */
    private static function automatico(int $segundos): void
    {
        $conf = self::conf();
        if (empty($conf['auto'])) return;
        $inicio = time();
        if (time() - (int)($conf['auto_estado']['t'] ?? 0) >= self::CADA) {
            $usuarios = self::usuariosZoom();
            if ($usuarios === null) return;   // Zoom no respondió: se reintenta en la próxima vuelta
            $proyectos = self::proyectos();
            $reuniones = self::reunionesPanel();
            $existentes = [];
            foreach (self::tabla()->all() as $f) $existentes[(string)$f['zoom_file']] = $f;
            $desde = date('Y-m-d', strtotime('-' . self::DIAS_AUTO . ' days'));
            $nuevas = 0;
            foreach ($usuarios as $u) {
                $token = '';
                self::$zc = (string)($u['zc'] ?? '') ?: Zoom::PRINCIPAL;
                do {
                    [$codigo, $j] = self::zoom('GET', '/users/' . rawurlencode($u['id']) . '/recordings?page_size=300&from=' . $desde . '&to=' . date('Y-m-d')
                        . ($token !== '' ? '&next_page_token=' . rawurlencode($token) : ''));
                    if ($codigo !== 200) return;
                    foreach ((array)($j['meetings'] ?? []) as $m) {
                        $nuevas += self::anotarReunion($m, $u['email'], $existentes, $proyectos, $reuniones, 'en_cola');
                    }
                    $token = (string)($j['next_page_token'] ?? '');
                } while ($token !== '');
            }
            // Las de reuniones del panel que la búsqueda completa dejó en la lista
            foreach (self::tabla()->all() as $f) {
                if (($f['estado'] ?? '') !== 'nuevo' || empty($f['del_panel'])) continue;
                self::tabla()->update((int)$f['id'], ['estado' => 'en_cola', 'error' => '', 'intentos' => 0, 'actualizado' => date('Y-m-d H:i')]);
                $nuevas++;
            }
            self::guardar(['auto_estado' => ['t' => time(), 'nuevas' => $nuevas]]);
            self::completarDuraciones(20);
        }
        if (empty(self::conf()['escaneo']['terminado'])) {
            $resto = $segundos - (time() - $inicio);
            if ($resto > 3) self::buscar($resto);
        }
    }

    /**
     * Los usuarios activos de las cuentas de Zoom (se piden una vez al día, o al
     * sumar o quitar una cuenta aparte), cada uno con su app ('zc'). null si la
     * app de siempre no respondió.
     */
    private static function usuariosZoom(): ?array
    {
        $c = (array)self::conf()['usuarios_zoom'];
        $apps = implode(',', self::credenciales());
        if (!empty($c['lista']) && time() - (int)($c['t'] ?? 0) < 86400 && (string)($c['apps'] ?? Zoom::PRINCIPAL) === $apps) return (array)$c['lista'];
        $lista = [];
        foreach (self::credenciales() as $zc) {
            self::$zc = $zc;
            $token = '';
            do {
                [$codigo, $j] = self::zoom('GET', '/users?page_size=300&status=active' . ($token !== '' ? '&next_page_token=' . rawurlencode($token) : ''));
                if ($codigo !== 200) {
                    if ($zc === Zoom::PRINCIPAL) { self::$zc = Zoom::PRINCIPAL; return !empty($c['lista']) ? (array)$c['lista'] : null; }
                    break;   // una cuenta aparte que no responde no frena a las demás
                }
                foreach ((array)($j['users'] ?? []) as $u) $lista[] = ['id' => (string)$u['id'], 'email' => (string)($u['email'] ?? ''), 'zc' => $zc];
                $token = (string)($j['next_page_token'] ?? '');
            } while ($token !== '');
        }
        self::$zc = Zoom::PRINCIPAL;
        self::guardar(['usuarios_zoom' => ['t' => time(), 'lista' => $lista, 'apps' => $apps]]);
        return $lista;
    }

    /** ¿La búsqueda completa (desde la fecha de la página) sigue en curso? Mientras, lo viejo también «espera». */
    public static function buscandoTodo(): bool
    {
        return !empty(self::conf()['auto']) && empty(self::conf()['escaneo']['terminado']);
    }

    /* ======================= Videos que ocupan el espacio de otra cuenta ======================= */

    /*
     * Videos que alguien subió a mano con su cuenta ocupan SU espacio. Con su permiso
     * (entra una vez con su Google), pasan a la cuenta de grabaciones, de a uno:
     *  1. cambiando el dueño (si las dos cuentas son de la misma organización);
     *  2. si Google pide que el nuevo dueño acepte (cuentas personales), se le ofrece y
     *     la cuenta de grabaciones acepta;
     *  3. si tampoco (organizaciones distintas), la cuenta de grabaciones hace su copia
     *     en la misma carpeta y, cuando tiene el mismo tamaño (y huella), se borra la otra.
     * Un archivo por fila en zoom_drive_traspaso: pendiente → pasado | copiado | error.
     */

    private static function tablaTraspaso(): JsonStore { return new JsonStore('zoom_drive_traspaso'); }

    public static function guardarDueno(string $refresh, string $email): void
    {
        self::guardar(['dueno' => ['refresh' => self::sellar($refresh), 'email' => $email]]);
        @unlink(self::cache('drive_dueno'));
    }

    /** Se borra el permiso de quien subió los videos (lo hecho no se toca) */
    public static function olvidarDueno(): void
    {
        self::guardar(['dueno' => ['refresh' => '', 'email' => '']]);
        @unlink(self::cache('drive_dueno'));
    }

    public static function duenoListo(): bool
    {
        return self::refresh('dueno') !== '';
    }

    /** Elige la carpeta: se recorre entera (con sus subcarpetas) en la próxima vuelta */
    public static function traspasoEmpezar(string $carpeta): void
    {
        foreach (self::tablaTraspaso()->all() as $f) {
            if (in_array($f['estado'], ['pendiente', 'error'], true)) self::tablaTraspaso()->delete((int)$f['id']);
        }
        self::guardar(['traspaso' => ['carpeta' => $carpeta, 'por_listar' => [$carpeta], 'listado' => false, 'compartida' => false, 'empezo' => date('Y-m-d H:i')]]);
    }

    /** Los que fallaron vuelven a intentarse */
    public static function traspasoReintentar(): int
    {
        $n = 0;
        foreach (self::tablaTraspaso()->where('estado', 'error') as $f) {
            if ((string)($f['copia_id'] ?? '') !== '') continue;   // ya copiado: solo falta borrar el original a mano
            self::tablaTraspaso()->update((int)$f['id'], ['estado' => 'pendiente', 'error' => '']);
            $n++;
        }
        return $n;
    }

    /** Avanza durante $segundos: primero recorre la carpeta, luego pasa los archivos de a uno */
    public static function traspasoPaso(int $segundos): array
    {
        $candado = @fopen(__DIR__ . '/../../data/zoom_drive_traspaso.lock', 'c');
        if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) return ['ocupado' => true] + self::resumenTraspaso();
        try {
            self::$ultimoError = '';
            @set_time_limit($segundos + 120);
            $fin = time() + $segundos;
            $conf = self::conf();
            $t = (array)$conf['traspaso'];
            $destino = (string)$conf['email'];
            if (empty($t['carpeta'])) return ['error' => 'Elige la carpeta.'] + self::resumenTraspaso();
            if (!self::driveListo()) return ['error' => 'Falta conectar la cuenta de grabaciones (arriba, «Conectar Google Drive»).'] + self::resumenTraspaso();
            if (!self::duenoListo()) return ['error' => 'Falta que entres con tu Google para autorizar el cambio.'] + self::resumenTraspaso();
            if (strcasecmp($destino, (string)$conf['dueno']['email']) === 0) {
                return ['error' => 'Entraste con la misma cuenta de grabaciones (' . $destino . '): entra con la cuenta que subió los videos.'] + self::resumenTraspaso();
            }
            // La cuenta de grabaciones necesita ver la carpeta para poder copiar
            if (empty($t['compartida'])) {
                self::drive('POST', self::url('drive') . '/files/' . rawurlencode((string)$t['carpeta']) . '/permissions?sendNotificationEmail=false&supportsAllDrives=true',
                    ['role' => 'writer', 'type' => 'user', 'emailAddress' => $destino], [], 'dueno');
                $t['compartida'] = true;
                self::guardar(['traspaso' => $t]);
            }
            // 1. Recorrer: los archivos de quien subió, con tamaño (los de Google Docs no se tocan)
            $ya = array_flip(array_column(self::tablaTraspaso()->all(), 'drive_id'));
            while (empty($t['listado']) && time() < $fin) {
                $id = array_shift($t['por_listar']);
                if ($id === null) { $t['listado'] = true; break; }
                $pagina = '';
                do {
                    $q = "'" . self::comillas((string)$id) . "' in parents and trashed = false";
                    [$codigo, $j] = self::drive('GET', self::url('drive') . '/files?q=' . rawurlencode($q) . '&pageSize=1000&supportsAllDrives=true&includeItemsFromAllDrives=true&fields='
                        . rawurlencode('nextPageToken,files(id,name,mimeType,size,md5Checksum,ownedByMe)') . ($pagina !== '' ? '&pageToken=' . rawurlencode($pagina) : ''), null, [], 'dueno');
                    if ($codigo !== 200) {
                        array_unshift($t['por_listar'], $id);
                        self::guardar(['traspaso' => $t]);
                        return ['error' => self::$ultimoError ?: 'Drive no dejó leer la carpeta.'] + self::resumenTraspaso();
                    }
                    foreach ((array)($j['files'] ?? []) as $f) {
                        $mime = (string)($f['mimeType'] ?? '');
                        if ($mime === 'application/vnd.google-apps.folder') { $t['por_listar'][] = (string)$f['id']; continue; }
                        if (empty($f['ownedByMe']) || (int)($f['size'] ?? 0) <= 0 || str_starts_with($mime, 'application/vnd.google-apps') || isset($ya[$f['id']])) continue;
                        self::tablaTraspaso()->insert(['drive_id' => (string)$f['id'], 'nombre' => (string)$f['name'], 'tamano' => (int)$f['size'], 'md5' => (string)($f['md5Checksum'] ?? ''),
                            'padre' => (string)$id, 'estado' => 'pendiente', 'via' => '', 'copia_id' => '', 'error' => '', 'actualizado' => date('Y-m-d H:i')]);
                        $ya[$f['id']] = true;
                    }
                    $pagina = (string)($j['nextPageToken'] ?? '');
                } while ($pagina !== '');
                if (!$t['por_listar']) $t['listado'] = true;
                self::guardar(['traspaso' => $t]);
            }
            self::guardar(['traspaso' => $t]);
            // 2. Pasar, de a uno
            while (!empty($t['listado']) && time() < $fin) {
                $f = self::tablaTraspaso()->where('estado', 'pendiente')[0] ?? null;
                if (!$f) break;
                self::pasarUno($f, $destino);
            }
        } finally {
            flock($candado, LOCK_UN);
            fclose($candado);
        }
        return self::resumenTraspaso();
    }

    /** Un archivo: dueño nuevo si Google deja; si no, copia entera y se borra el original */
    private static function pasarUno(array $f, string $destino): void
    {
        $base = self::url('drive') . '/files/' . rawurlencode((string)$f['drive_id']);
        $marcar = fn(array $c) => self::tablaTraspaso()->update((int)$f['id'], $c + ['actualizado' => date('Y-m-d H:i')]);
        // 1. Misma organización: el dueño cambia de una vez
        [$codigo] = self::drive('POST', $base . '/permissions?transferOwnership=true&supportsAllDrives=true',
            ['role' => 'owner', 'type' => 'user', 'emailAddress' => $destino], [], 'dueno');
        if ($codigo === 200) { $marcar(['estado' => 'pasado', 'via' => 'dueño', 'error' => '']); return; }
        // 2. Cuentas personales: se le ofrece y la cuenta de grabaciones acepta
        [$codigo, $p] = self::drive('POST', $base . '/permissions?supportsAllDrives=true',
            ['role' => 'writer', 'type' => 'user', 'emailAddress' => $destino, 'pendingOwner' => true], [], 'dueno');
        if ($codigo === 200 && !empty($p['id'])) {
            [$codigo] = self::drive('PATCH', $base . '/permissions/' . rawurlencode((string)$p['id']) . '?transferOwnership=true&supportsAllDrives=true', ['role' => 'owner']);
            if ($codigo === 200) { $marcar(['estado' => 'pasado', 'via' => 'dueño', 'error' => '']); return; }
        }
        // 3. Organizaciones distintas: la copia es de la cuenta de grabaciones; entera, se borra la otra.
        //    Si una vuelta anterior ya la dejó (se cortó esperando a Drive), se usa esa: nada de copias repetidas.
        self::$ultimoError = '';
        $q = "name = '" . self::comillas((string)$f['nombre']) . "' and '" . self::comillas((string)$f['padre']) . "' in parents and 'me' in owners and trashed = false";
        [$codigo, $j] = self::drive('GET', self::url('drive') . '/files?q=' . rawurlencode($q) . '&fields=files(id,size,md5Checksum)&supportsAllDrives=true&includeItemsFromAllDrives=true');
        $c = $codigo === 200 ? (array)(array_values(array_filter((array)($j['files'] ?? []), fn($x) => (int)($x['size'] ?? -1) === (int)$f['tamano']))[0] ?? []) : [];
        if (!$c) {
            // Drive copia del lado de Google; un video grande puede tardar
            [$codigo, $c] = self::drive('POST', $base . '/copy?fields=id,size,md5Checksum&supportsAllDrives=true', ['name' => (string)$f['nombre'], 'parents' => [(string)$f['padre']]], [], '', 600);
        }
        if (empty($c['id'])) {
            $marcar(['estado' => 'error', 'error' => 'No se pudo copiar: ' . (self::$ultimoError ?: 'HTTP ' . $codigo)]);
            return;
        }
        $mismaHuella = (string)$f['md5'] === '' || (string)($c['md5Checksum'] ?? '') === '' || $c['md5Checksum'] === $f['md5'];
        if ((int)($c['size'] ?? -1) !== (int)$f['tamano'] || !$mismaHuella) {
            self::drive('DELETE', self::url('drive') . '/files/' . rawurlencode((string)$c['id']) . '?supportsAllDrives=true');
            $marcar(['estado' => 'error', 'error' => 'La copia no quedó igual al original: se dejó el tuyo como estaba.']);
            return;
        }
        [$codigo] = self::drive('DELETE', $base . '?supportsAllDrives=true', null, [], 'dueno');
        if ($codigo !== 204 && $codigo !== 200) {
            $marcar(['estado' => 'error', 'via' => 'copia', 'copia_id' => (string)$c['id'], 'error' => 'Ya está la copia, pero no se pudo borrar el tuyo: bórralo a mano en Drive.']);
            return;
        }
        $marcar(['estado' => 'copiado', 'via' => 'copia', 'copia_id' => (string)$c['id'], 'error' => '']);
    }

    public static function resumenTraspaso(): array
    {
        $t = (array)self::conf()['traspaso'];
        $r = ['carpeta' => (string)($t['carpeta'] ?? ''), 'listado' => !empty($t['listado']), 'pendiente' => 0, 'pasado' => 0, 'copiado' => 0, 'error' => 0,
              'liberado_bytes' => 0, 'pendiente_bytes' => 0, 'errores' => []];
        foreach (self::tablaTraspaso()->all() as $f) {
            $e = (string)$f['estado'];
            $r[$e] = ($r[$e] ?? 0) + 1;
            if (in_array($e, ['pasado', 'copiado'], true)) $r['liberado_bytes'] += (int)$f['tamano'];
            if ($e === 'pendiente') $r['pendiente_bytes'] += (int)$f['tamano'];
            if ($e === 'error' && count($r['errores']) < 15) $r['errores'][] = ['nombre' => (string)$f['nombre'], 'error' => (string)$f['error']];
        }
        $r['terminado'] = $r['carpeta'] !== '' && $r['listado'] && $r['pendiente'] === 0;
        return $r;
    }

    /* ======================= Para la página de Reuniones ======================= */

    /** Qué vista de video se abre primero (la de pantalla y orador) */
    private const VISTAS_VIDEO = ['shared_screen_with_speaker_view', 'shared_screen_with_speaker_view(CC)', 'speaker_view', 'active_speaker',
                                  'shared_screen_with_gallery_view', 'gallery_view', 'shared_screen'];

    /**
     * Lo que hay en Drive de cada reunión: id de Zoom => fecha (AAAA-MM-DD) =>
     * ['ver' => enlace de Drive de la parte principal, 'pendiente' => ¿falta algo por llegar?,
     *  'partes' => [['ver', 'inicio' => 'AAAA-MM-DD HH:MM', 'segundos', 'tamano'], …]].
     *
     * Zoom abre una instancia nueva (otro UUID) cada vez que la reunión se cierra
     * y se vuelve a abrir: alguien entra un minuto antes, nadie llega y se va; o
     * se cae y vuelven a entrar. Cada instancia trae su grabación. Antes el día se
     * quedaba con la primera que encontraba (a veces la de 1 minuto); ahora se
     * guardan todas como partes, en orden, y la principal es la más larga.
     */
    public static function deReuniones(array $zoomIds): array
    {
        $ids = array_flip(array_filter(array_map('strval', $zoomIds)));
        $out = [];
        $mejor = [];   // [zid][día][uuid] => [posición de la vista, fila]
        foreach (self::tabla()->all() as $f) {
            $zid = (string)($f['reunion'] ?? '');
            if (!isset($ids[$zid])) continue;
            $dia = substr((string)$f['inicio'], 0, 10);
            $out[$zid][$dia] ??= ['ver' => '', 'pendiente' => false, 'partes' => []];
            if (!in_array($f['estado'] ?? '', self::LISTOS, true) || (string)($f['drive_id'] ?? '') === '') {
                if (in_array($f['tipo'], ['video', 'audio'], true)) $out[$zid][$dia]['pendiente'] = true;
                continue;
            }
            // De cada instancia, el video con la vista más completa; si no hay video, el audio
            if ($f['tipo'] === 'video') {
                $pos = array_search((string)$f['rec_type'], self::VISTAS_VIDEO, true);
                if ($pos === false) $pos = 50;
            } elseif ($f['tipo'] === 'audio') {
                $pos = 100;
            } else {
                continue;
            }
            $u = (string)($f['uuid'] ?? '') ?: (string)$f['inicio'];
            if (isset($mejor[$zid][$dia][$u]) && $mejor[$zid][$dia][$u][0] <= $pos) continue;
            $mejor[$zid][$dia][$u] = [$pos, $f];
        }
        foreach ($mejor as $zid => $dias) {
            foreach ($dias as $dia => $porUuid) {
                $partes = [];
                foreach ($porUuid as [, $f]) {
                    $partes[] = ['ver' => 'https://drive.google.com/file/d/' . rawurlencode((string)$f['drive_id']) . '/view',
                                 'inicio' => (string)$f['inicio'], 'segundos' => (int)($f['segundos'] ?? 0), 'tamano' => (int)($f['tamano'] ?? 0)];
                }
                usort($partes, fn($a, $b) => strcmp($a['inicio'], $b['inicio']));
                // La principal: la que más dura (si no se sabe, la más pesada)
                $prin = $partes[0];
                foreach ($partes as $pt) {
                    $durA = $pt['segundos'] > 0 && $prin['segundos'] > 0;
                    if ($durA ? $pt['segundos'] > $prin['segundos'] : $pt['tamano'] > $prin['tamano']) $prin = $pt;
                }
                $out[$zid][$dia]['ver'] = $prin['ver'];
                $out[$zid][$dia]['partes'] = $partes;
            }
        }
        return $out;
    }

    /**
     * Completa cuánto dura cada parte guardada antes de que se anotara (lo lee de
     * Drive), solo en los días con dos o más instancias, que es donde se elige.
     * Devuelve cuántas completó. Las que Drive no sabe quedan con -1 para no repetirlas.
     */
    public static function completarDuraciones(int $max = 40): int
    {
        if (!self::driveListo()) return 0;
        $porDia = [];
        foreach (self::tabla()->all() as $f) {
            if (!in_array($f['tipo'] ?? '', ['video', 'audio'], true) || !in_array($f['estado'] ?? '', self::LISTOS, true) || (string)($f['drive_id'] ?? '') === '') continue;
            $porDia[(string)$f['reunion'] . '|' . substr((string)$f['inicio'], 0, 10)][(string)$f['uuid']][] = $f;
        }
        $hechas = 0;
        foreach ($porDia as $porUuid) {
            if (count($porUuid) < 2) continue;
            foreach ($porUuid as $filas) {
                foreach ($filas as $f) {
                    if ((int)($f['segundos'] ?? 0) !== 0) continue;
                    if ($hechas >= $max) return $hechas;
                    [$codigo, $j] = self::drive('GET', self::url('drive') . '/files/' . rawurlencode((string)$f['drive_id']) . '?fields=videoMediaMetadata(durationMillis)&supportsAllDrives=true');
                    $ms = (int)($j['videoMediaMetadata']['durationMillis'] ?? 0);
                    if ($codigo === 200) self::tabla()->update((int)$f['id'], ['segundos' => $ms > 0 ? (int)round($ms / 1000) : -1]);
                    $hechas++;
                }
            }
        }
        return $hechas;
    }

    /**
     * La transcripción de una reunión, leída de Drive: la de ese día, o la del
     * último día que tenga. ['estado' => 'ok'|'espera'|'vacio'|'error', 'texto', 'msg'].
     * «espera»: todavía no llega a Drive. $termino: cuándo acabó la reunión (si no
     * hay rastro de ella y fue hace poco, también es «espera»).
     */
    public static function transcripcion(string $zoomId, string $fecha = '', int $termino = 0): array
    {
        $filas = array_values(array_filter(self::tabla()->where('reunion', $zoomId),
            fn($f) => ($f['file_type'] ?? '') === 'TRANSCRIPT' && ($fecha === '' || substr((string)$f['inicio'], 0, 10) === $fecha)));
        if (!$filas) {
            $reciente = $termino > 0 && time() - $termino < 2 * 86400;
            return ['estado' => $reciente || self::buscandoTodo() ? 'espera' : 'vacio', 'texto' => '', 'msg' => ''];
        }
        if ($fecha === '') {
            $ultimo = max(array_map(fn($f) => substr((string)$f['inicio'], 0, 10), $filas));
            $filas = array_values(array_filter($filas, fn($f) => substr((string)$f['inicio'], 0, 10) === $ultimo));
        }
        usort($filas, fn($a, $b) => strcmp((string)$a['inicio'], (string)$b['inicio']));
        $texto = '';
        foreach ($filas as $f) {
            if (!in_array($f['estado'] ?? '', self::LISTOS, true) || (string)($f['drive_id'] ?? '') === '') return ['estado' => 'espera', 'texto' => '', 'msg' => ''];
            $t = self::tokenDrive();
            if ($t === '') return ['estado' => 'error', 'texto' => '', 'msg' => self::$ultimoError];
            [$codigo, $vtt] = self::http('GET', self::url('drive') . '/files/' . rawurlencode((string)$f['drive_id']) . '?alt=media&supportsAllDrives=true',
                ['cabeceras' => ['Authorization: Bearer ' . $t], 'timeout' => 60, 'seguir' => true, 'max' => 20 * 1024 * 1024]);
            if ($codigo !== 200) return ['estado' => 'error', 'texto' => '', 'msg' => 'Drive no entregó la transcripción (HTTP ' . $codigo . ').'];
            $texto .= self::vttATexto($vtt) . "\n";
        }
        return ['estado' => trim($texto) !== '' ? 'ok' : 'vacio', 'texto' => trim($texto), 'msg' => ''];
    }

    /* ======================= Para la página ======================= */

    /** Las grabaciones agrupadas: carpeta => [uuid => reunión con sus archivos] */
    public static function porGrupo(): array
    {
        $g = [];
        foreach (self::tabla()->all() as $f) {
            $r = &$g[(string)$f['grupo']][(string)$f['uuid']];
            $r['uuid'] = (string)$f['uuid'];
            $r['reunion'] = (string)$f['reunion'];
            $r['tema'] = (string)$f['tema'];
            $r['inicio'] = (string)$f['inicio'];
            $r['host'] = (string)$f['host'];
            $r['del_panel'] = !empty($f['del_panel']);
            $r['archivos'][] = $f;
            unset($r);
        }
        foreach ($g as &$reuniones) {
            uasort($reuniones, fn($a, $b) => strcmp($b['inicio'], $a['inicio']));
        }
        unset($reuniones);
        uksort($g, fn($a, $b) => [$a === self::OTRAS, $a] <=> [$b === self::OTRAS, $b]);   // «Otras» al final
        return $g;
    }

    /** Estado de una reunión según sus archivos */
    public static function estadoReunion(array $archivos): string
    {
        $e = array_unique(array_column($archivos, 'estado'));
        if (in_array('error', $e, true)) return 'error';
        if (in_array('subiendo', $e, true)) return 'subiendo';
        if (in_array('en_cola', $e, true)) return in_array('en_drive', $e, true) ? 'subiendo' : 'en_cola';
        if ($e === ['borrado']) return 'borrado';
        if (!array_diff($e, ['en_drive', 'borrado'])) return 'en_drive';
        return 'nuevo';
    }

    public static function resumen(): array
    {
        $r = ['zoom' => 0, 'zoom_bytes' => 0, 'cola' => 0, 'cola_bytes' => 0, 'subidos_bytes' => 0, 'drive' => 0, 'drive_bytes' => 0, 'liberado_bytes' => 0, 'errores' => 0, 'actual' => null];
        foreach (self::tabla()->all() as $f) {
            $b = (int)$f['tamano'];
            switch ($f['estado']) {
                case 'nuevo':    $r['zoom']++; $r['zoom_bytes'] += $b; break;
                case 'en_cola':  $r['cola']++; $r['cola_bytes'] += $b; break;
                case 'subiendo': $r['cola']++; $r['cola_bytes'] += $b; $r['subidos_bytes'] += (int)$f['subido'];
                                 $r['actual'] = ['nombre' => $f['nombre'], 'subido' => (int)$f['subido'], 'tamano' => $b]; break;
                case 'en_drive': $r['drive']++; $r['drive_bytes'] += $b; break;
                case 'borrado':  $r['drive']++; $r['drive_bytes'] += $b; $r['liberado_bytes'] += $b; break;
                case 'error':    $r['errores']++; break;
            }
        }
        return $r;
    }

    public static function bytes(int $b): string
    {
        if ($b >= 1073741824) return number_format($b / 1073741824, 1, ',', '.') . ' GB';
        if ($b >= 1048576) return number_format($b / 1048576, 0, ',', '.') . ' MB';
        if ($b >= 1024) return number_format($b / 1024, 0, ',', '.') . ' KB';
        return $b . ' B';
    }
}
