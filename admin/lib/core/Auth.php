<?php
/**
 * Auth - acceso al panel con roles.
 *
 *   admin  -> control total (crear/editar/borrar, ajustes, credenciales)
 *   lector -> solo ve; únicamente puede anotar observaciones
 *
 * Los usuarios son los propios colaboradores (data/miembros.json):
 * entran con su correo o su usuario de Git + contraseña (hash bcrypt).
 */
require_once __DIR__ . '/Models.php';
// El registro publico depende de Google (es quien verifica el correo)
require_once __DIR__ . '/../integrations/GoogleLogin.php';

class Auth
{
    public const ROLES = [
        'admin'      => 'Administrador',
        'scrum'      => 'Scrum Master',
        'supervisor' => 'Supervisor',
        'lector'     => 'Solo lectura',
    ];

    /**
     * De mas a menos mando. Una persona puede llevar varios perfiles a la vez
     * —lo normal es "administrador y Scrum Master de un par de proyectos"— y
     * este orden decide cual es el suyo "de cabecera" cuando hay que enseñar
     * uno solo.
     *
     * ADMIN MANDA sobre todo lo demas. Importa porque 'supervisor' y 'lector'
     * no son poderes sino RECORTES: hay codigo que hace "si es supervisor, que
     * no pueda". Sin esta regla, un administrador que ademas fuera supervisor
     * se quedaria sin poder hacer cosas que si puede.
     */
    public const ROLES_ORDEN = ['admin', 'scrum', 'supervisor', 'lector'];

    /** Colaborador con la sesión iniciada, o null. */
    public static function usuario(): ?array
    {
        static $cache = false;
        if ($cache !== false) return $cache;
        $id = (int)($_SESSION['uid'] ?? 0);
        $m = $id > 0 ? (new MiembroRepo())->buscar($id) : null;
        // Dado de baja: ya no entra, aunque hubiera dejado la sesión abierta
        return $cache = ($m && !MiembroRepo::deBaja($m) ? $m : null);
    }

    /** Perfiles de quien tiene la sesión iniciada. */
    public static function roles(): array
    {
        $u = self::usuario();
        return $u ? MiembroRepo::accesosDe($u) : [];
    }

    /** ¿Lleva este perfil? (sin mirar si ademas es administrador) */
    public static function tiene(string $rol): bool
    {
        return in_array($rol, self::roles(), true);
    }

    /** Su perfil de cabecera: el de mas mando de los que lleva. */
    public static function rol(): string
    {
        $u = self::usuario();
        return $u ? MiembroRepo::accesoDominante(MiembroRepo::accesosDe($u)) : '';
    }

    public static function esAdmin(): bool
    {
        return self::tiene('admin');
    }

    /** Scrum Master: gestiona (planifica, reuniones, métricas) SUS proyectos. */
    public static function esScrum(): bool
    {
        return self::tiene('scrum');
    }
    /**
     * Supervisor: rol de solo-observación de ALTO nivel. Ve únicamente los
     * proyectos que el admin le asigna, y dentro de ellos solo el Kanban y el
     * detalle de las tareas. No edita nada.
     *
     * Quien ademas gestiona (administrador o Scrum Master) NO cuenta como
     * supervisor, aunque lleve tambien ese perfil. Esto no da permisos: los
     * QUITA —hay codigo que hace "si es supervisor, que no pueda"—, asi que
     * sumarselo a alguien que gestiona le dejaria sin poder hacer cosas que si
     * puede. Manda el perfil que gestiona.
     */
    public static function esSupervisor(): bool
    {
        return self::tiene('supervisor') && !self::tiene('admin') && !self::tiene('scrum');
    }

    /** ¿Puede gestionar (admin o scrum)? El alcance por proyecto se ve aparte. */
    public static function esGestor(): bool
    {
        return self::esAdmin() || self::esScrum();
    }

    /** Normaliza el nivel de acceso que llega de un formulario. */
    public static function accesoValido(?string $v): string
    {
        return isset(self::ROLES[(string)$v]) ? (string)$v : 'lector';
    }

    /**
     * Normaliza la LISTA de perfiles que llega de un formulario. Nunca vuelve
     * vacia: sin nada marcado, queda en solo lectura.
     */
    public static function accesosValidos($v): array
    {
        $out = [];
        foreach ((array)$v as $r) {
            $r = (string)$r;
            if (isset(self::ROLES[$r]) && !in_array($r, $out, true)) $out[] = $r;
        }
        return $out ?: ['lector'];
    }

    /** ¿Ya existe al menos un administrador con contraseña? */
    public static function hayAdmin(): bool
    {
        foreach ((new MiembroRepo())->todos() as $m) {
            if (!empty($m['pass_hash']) && MiembroRepo::tieneAcceso($m, 'admin')) return true;
        }
        return false;
    }

    /** Verifica credenciales (correo o usuario de Git) e inicia sesión. */
    public static function login(string $usuario, string $clave): bool
    {
        $usuario = trim($usuario);
        foreach ((new MiembroRepo())->todos() as $m) {
            if (empty($m['pass_hash'])) continue;
            $coincide = strcasecmp($m['email'] ?? '', $usuario) === 0
                     || strcasecmp($m['git_user'] ?? '', ltrim($usuario, '@')) === 0;
            if ($coincide && password_verify($clave, $m['pass_hash'])) {
                session_regenerate_id(true);
                $_SESSION['uid'] = (int)$m['id'];
                return true;
            }
        }
        return false;
    }

    /**
     * El colaborador que escribió ese correo o usuario de Git (como en el
     * login), tenga o no contraseña: quien entraba solo con Google también
     * puede ponerse una con el código de recuperación.
     */
    public static function buscarPorUsuario(string $usuario): ?array
    {
        $usuario = trim($usuario);
        if ($usuario === '') return null;
        foreach ((new MiembroRepo())->todos() as $m) {
            if (strcasecmp((string)($m['email'] ?? ''), $usuario) === 0
                || ((string)($m['git_user'] ?? '') !== '' && strcasecmp((string)$m['git_user'], ltrim($usuario, '@')) === 0)) {
                return $m;
            }
        }
        return null;
    }

    /** A dónde ir después de entrar: la página que se pidió sin sesión, o el inicio. Se usa una vez. */
    public static function trasLogin(): string
    {
        $d = (string)($_SESSION['tras_login'] ?? '');
        unset($_SESSION['tras_login']);
        if (!preg_match('#^([a-z_]+\.php)(\?[^\s<>"\'\\\\]*)?$#', $d, $m)) return 'index.php';
        // Nunca aterrizar en un endpoint que solo devuelve JSON/datos (aunque una
        // sesión vieja lo tenga guardado): se vería el JSON crudo tras entrar.
        $soloDatos = ['aportes.php', 'notificaciones.php', 'api.php', 'actions.php',
                      'pizarra_api.php', 'notas_api.php', 'logo.php', 'firma_logo.php',
                      'video.php', 'nota_ver.php'];
        return in_array($m[1], $soloDatos, true) ? 'index.php' : $d;
    }

    /** Inicia sesión directamente para un colaborador (usado por Google login). */
    public static function iniciarSesion(int $miembroId): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = $miembroId;
    }

    public static function salir(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    /** Genera el hash de una contraseña (mínimo 6 caracteres). */
    public static function hash(string $clave): string
    {
        return password_hash($clave, PASSWORD_DEFAULT);
    }

    /* ---------- Registro público ---------- */

    /** Config del registro, ya normalizada. */
    public static function registro(): array
    {
        $r = (array)(Config::get('registro') ?? []);
        return [
            'abierto'  => !empty($r['abierto']),
            'dominios' => trim((string)($r['dominios'] ?? '')),
            'avisar'   => !empty($r['avisar']),
        ];
    }

    /** ¿Hay alguien que pueda aprobar una solicitud? */
    public static function hayQuienApruebe(): bool
    {
        foreach ((new MiembroRepo())->todos() as $m) {
            if (MiembroRepo::tieneAcceso($m, 'admin')) return true;
        }
        return false;
    }

    /**
     * ¿Se puede crear una cuenta desde el login?
     *
     * Hace falta que esté abierto en Ajustes, que el acceso con Google esté
     * configurado (es la única forma de registrarse: Google verifica el correo)
     * y que exista algún administrador que apruebe la solicitud.
     */
    public static function registroAbierto(): bool
    {
        return self::registro()['abierto'] && GoogleLogin::listo() && self::hayQuienApruebe();
    }

    /** Lista de dominios permitidos (vacía = cualquier correo). */
    public static function dominiosPermitidos(): array
    {
        $txt = self::registro()['dominios'];
        $out = [];
        foreach (preg_split('/[\s,;]+/', $txt) as $d) {
            $d = ltrim(strtolower(trim($d)), '@');
            if ($d !== '') $out[] = $d;
        }
        return $out;
    }

    /** ¿El correo pertenece a un dominio permitido? */
    public static function dominioPermitido(string $email): bool
    {
        $dominios = self::dominiosPermitidos();
        if (!$dominios) return true;
        $host = strtolower(substr(strrchr($email, '@') ?: '', 1));
        foreach ($dominios as $d) {
            // Acepta el dominio y sus subdominios (mail.itb.edu.ec)
            if ($host === $d || str_ends_with($host, '.' . $d)) return true;
        }
        return false;
    }

    /** Correos de los administradores, para avisarles de una solicitud. */
    public static function correosAdmin(): array
    {
        $out = [];
        foreach ((new MiembroRepo())->todos() as $m) {
            if (MiembroRepo::tieneAcceso($m, 'admin') && !empty($m['email'])) {
                $out[strtolower($m['email'])] = $m['email'];
            }
        }
        // El correo de contacto de Ajustes, si está configurado y no repetido
        $extra = trim((string)(Config::get('correo')['admin_email'] ?? ''));
        if ($extra !== '' && !isset($out[strtolower($extra)])) {
            $out[strtolower($extra)] = $extra;
        }
        return array_values($out);
    }

    /** Exige sesión iniciada; si no, manda al login. */
    public static function requiereLogin(): void
    {
        if (PHP_SAPI === 'cli') return;
        if (!self::usuario()) {
            // Para volver a esa misma página después de entrar (p. ej. la app del correo en el celular).
            // SOLO si es una navegación de verdad del navegador (el navegador pide text/html y
            // Sec-Fetch-Mode: navigate). Un fetch/XHR de un endpoint JSON (aportes.php, *_api.php,
            // notificaciones.php…) que cae aquí al perderse la sesión NO debe quedar como destino:
            // si no, al entrar el login te mandaba a ese endpoint y veías el JSON crudo.
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && self::esNavegacionHtml()) {
                $pag = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
                $q   = (string)($_SERVER['QUERY_STRING'] ?? '');
                if (preg_match('/^[a-z_]+\.php$/', $pag) && $pag !== 'index.php') {
                    $_SESSION['tras_login'] = $pag . ($q !== '' ? '?' . $q : '');
                }
            }
            header('Location: ' . urlPanel('login.php'));
            exit;
        }
    }

    /**
     * ¿La petición es una navegación normal del navegador (barra de direcciones,
     * clic en un enlace), y no un fetch/XHR de datos? Así solo esas quedan como
     * «volver aquí tras entrar». Un fetch de JSON manda Accept application/json
     * (o comodín) y Sec-Fetch-Mode cors/no-cors; una navegación pide text/html
     * y Sec-Fetch-Mode navigate.
     */
    private static function esNavegacionHtml(): bool
    {
        $modo = strtolower((string)($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
        if ($modo !== '') return $modo === 'navigate';   // navegadores modernos: señal fiable
        // Sin Sec-Fetch (navegadores viejos/proxies): cae a Accept. Una navegación pide text/html.
        return str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html');
    }

    /** Exige rol administrador para acciones que modifican datos. */
    public static function requiereAdmin(): void
    {
        if (PHP_SAPI === 'cli') return;
        self::requiereLogin();
        if (!self::esAdmin()) {
            redirigir('index.php', 'Tu cuenta es de solo lectura: no puedes hacer esa acción.', 'error');
        }
    }

    /** Exige gestor (admin o scrum). El scope por proyecto lo revisa cada acción. */
    public static function requiereGestor(): void
    {
        if (PHP_SAPI === 'cli') return;
        self::requiereLogin();
        if (!self::esGestor()) {
            redirigir('index.php', 'No tienes permiso para esa acción.', 'error');
        }
    }
}
