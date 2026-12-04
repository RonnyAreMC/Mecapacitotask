<?php
/**
 * Repositorios de dominio: Proyectos, Miembros y Tareas.
 * Encapsulan la logica de cada coleccion sobre JsonStore.
 */
require_once __DIR__ . '/Storage.php';

/* =========================================================
   Catalogos compartidos (estados, prioridades, colores)
   ========================================================= */
final class Catalogo
{
    /** Estados de tarea: clave => [etiqueta, icono] */
    /**
     * Estados de tarea con el icono del design system (admin/iconos).
     * Siguen la familia de estados del DS: información, aviso y confirmación.
     * "En progreso" no tiene icono de estado propio en el set, así que usa el
     * de recarga, que es lo que se entiende por "en marcha".
     */
    public const ESTADOS_TAREA = [
        'pendiente' => ['Por hacer',   'OctagonCheck'],
        'progreso'  => ['En progreso', 'RefreshCircle'],
        'revision'  => ['En revision', 'OctagonHelp'],
        'hecho'     => ['Completada',  'WavyCheck'],
    ];

    public const PRIORIDADES = [
        'baja'  => ['Baja',  'fa-angle-down'],
        'media' => ['Media', 'fa-equals'],
        'alta'  => ['Alta',  'fa-angles-up'],
    ];

    public const ESTADOS_PROYECTO = [
        'activo'     => ['Activo',     'fa-bolt'],
        'pausado'    => ['Pausado',    'fa-pause'],
        'completado' => ['Completado', 'fa-flag-checkered'],
    ];

    /** Iconos disponibles para proyectos */
    // Iconos del design system (/Interface) que se ofrecen para los proyectos.
    // Se guarda el NOMBRE del SVG; UI::icono() lo pinta (y cae a Font Awesome
    // para los proyectos viejos que aún tengan un fa-*).
    public const ICONOS_PROYECTO = [
        'Graduation', 'Book', 'ChalkboardTeacher', 'Bank',
        'Wallet', 'CreditCard', 'Calculator', 'House',
        'Global', 'Map', 'SuitCase', 'Monitor',
        'Laptop', 'Task', 'Contracts', 'DocumentCloud',
        'Settings', 'ShieldTick', 'Bell', 'FolderOpen', 'ds-procesos', 'ds-design-system',
    ];

    /**
     * Paleta amplia de colores planos para avatares y proyectos.
     * Los 6 primeros son los originales: NO cambiar su orden
     * (los registros guardados referencian su indice).
     */
    public const COLORES = [
        '#1A4B99', '#2B76F7', '#2BB673', '#F7931E', '#C66B2D', '#2D3E50',
        '#40CFFF', '#7AC943', '#FFD700', '#E63946', '#FF6B6B', '#E91E8C',
        '#B5179E', '#8E44AD', '#6C5CE7', '#4834D4', '#1ABC9C', '#0E9594',
        '#3498DB', '#FF9F1C', '#8D6E63', '#607D8B',
    ];

    /**
     * Motivos por los que alguien pide intercambiar una tarea:
     * clave => [etiqueta, icono].
     */
    public const MOTIVOS_INTERCAMBIO = [
        'salud'       => ['Indisposición de salud',    'fa-notes-medical'],
        'carga'       => ['Carga de trabajo',          'fa-weight-hanging'],
        'bloqueo'     => ['Mi tarea bloquea la suya',  'fa-link-slash'],
        'experiencia' => ['Encaja mejor con su perfil','fa-user-gear'],
        'permiso'     => ['Permiso o vacaciones',      'fa-plane-departure'],
        'otro'        => ['Otro motivo',               'fa-circle-question'],
    ];

    /** Etiqueta legible de un motivo (o la clave si no está en el catálogo). */
    public static function motivoIntercambio(string $clave): string
    {
        return self::MOTIVOS_INTERCAMBIO[$clave][0] ?? $clave;
    }

    /** Resuelve el color guardado (indice de la paleta o hex custom) a hex. */
    public static function colorDe(int|string $valor): string
    {
        if (is_string($valor) && preg_match('/^#[0-9a-fA-F]{6}$/', $valor)) {
            return $valor;
        }
        return self::COLORES[((int)$valor) % count(self::COLORES)];
    }

    /** Normaliza el color que llega de un formulario: indice o "custom" + hex. */
    public static function colorEntrada(array $datos): int|string
    {
        $c = $datos['color'] ?? 0;
        if ($c === 'custom') {
            $hex = $datos['color_hex'] ?? '';
            return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtoupper($hex) : 0;
        }
        return (int)$c;
    }

    /* ----- Catalogos parametrizables y AMPLIABLES (leen Config) ----- */

    /** Estados de tarea (dinamicos): clave => [etiqueta, icono]. */
    public static function estadosTarea(): array
    {
        $out = [];
        foreach ((array)Config::get('estados_tarea') as $k => $v) {
            $out[$k] = [$v['label'] ?? ucfirst($k), $v['icono'] ?? 'fa-circle-dot'];
        }
        return $out ?: self::ESTADOS_TAREA;
    }

    /** Claves de estados que cuentan como "completada" (para el % de avance). */
    public static function estadosFinales(): array
    {
        $finales = [];
        foreach ((array)Config::get('estados_tarea') as $k => $v) {
            if (!empty($v['final'])) $finales[] = $k;
        }
        return $finales ?: ['hecho'];
    }

    /** Prioridades (dinamicas): clave => [etiqueta, icono]. */
    public static function prioridades(): array
    {
        $out = [];
        foreach ((array)Config::get('prioridades') as $k => $v) {
            $out[$k] = [$v['label'] ?? ucfirst($k), $v['icono'] ?? 'fa-equals'];
        }
        return $out ?: self::PRIORIDADES;
    }

    /** Prioridad del catalogo; si no existe, la del medio (o la primera). */
    public static function prioridadValida(?string $v): string
    {
        $claves = array_keys(self::prioridades());
        if (in_array($v, $claves, true)) return (string)$v;
        return $claves[(int)floor((count($claves) - 1) / 2)] ?? 'media';
    }

    /** Estados de proyecto (dinamicos): clave => [etiqueta, icono]. */
    public static function estadosProyecto(): array
    {
        $out = [];
        foreach ((array)Config::get('estados_proyecto') as $k => $v) {
            if (is_string($v)) {
                $out[$k] = [$v, self::ESTADOS_PROYECTO[$k][1] ?? 'fa-bolt'];
            } else {
                $out[$k] = [$v['label'] ?? ucfirst($k), $v['icono'] ?? 'fa-bolt'];
            }
        }
        return $out ?: self::ESTADOS_PROYECTO;
    }

    /** Iconos de proyecto configurables (clases Font Awesome). */
    public static function iconosProyecto(): array
    {
        $iconos = Config::get('iconos');
        return is_array($iconos) && $iconos !== [] ? $iconos : self::ICONOS_PROYECTO;
    }

    /** Roles sugeridos para colaboradores. */
    public static function roles(): array
    {
        $roles = Config::get('roles');
        return is_array($roles) && $roles !== [] ? $roles : [];
    }

    /** Equipos de trabajo (dinamicos): clave => [etiqueta, icono]. */
    public static function equipos(): array
    {
        $out = [];
        foreach ((array)Config::get('equipos') as $k => $v) {
            $out[$k] = [$v['label'] ?? ucfirst($k), $v['icono'] ?? 'fa-users'];
        }
        return $out ?: ['programacion' => ['Programadores', 'ds-programadores']];
    }
}

/* =========================================================
   Config - parametros del panel (data/config.json)
   Todo lo visual/textual del panel se puede parametrizar aqui.
   ========================================================= */
final class Config
{
    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'titulo'           => 'InnoTech Hub',
            'subtitulo'        => 'Panel Dev',
            'logo'             => '',          // imagen subida; vacío = logo por defecto
            'github_token'     => '',
            'gitlab_token'     => '',   // token personal de GitLab (scope read_api)
            'gitlab_host'      => '',   // host de una instancia autogestionada
            'color_secundario' => '#2B76F7',   // acento principal (botones, links)
            'color_acento'     => '#FFD700',   // acento secundario
            // Iconos y colores del design system. El color es el del tema claro:
            // mientras sea el de aquí, estilosConfig() no emite nada y manda
            // admin.css, que además tiene su paso para el tema oscuro. En cuanto
            // alguien lo cambia en Ajustes, ese color pasa a mandar en los dos.
            'estados_tarea' => [
                'pendiente' => ['label' => 'Por hacer',   'color' => '#B4232F', 'icono' => 'OctagonCheck',  'final' => false],
                'progreso'  => ['label' => 'En progreso', 'color' => '#1F63D6', 'icono' => 'RefreshCircle', 'final' => false],
                'revision'  => ['label' => 'En revision', 'color' => '#9C5511', 'icono' => 'OctagonHelp',   'final' => false],
                'hecho'     => ['label' => 'Completada',  'color' => '#0D7340', 'icono' => 'WavyCheck',     'final' => true],
            ],
            'prioridades' => [
                'baja'  => ['label' => 'Baja',  'color' => '#4E8A24', 'icono' => 'fa-angle-down'],
                'media' => ['label' => 'Media', 'color' => '#A8860A', 'icono' => 'fa-equals'],
                'alta'  => ['label' => 'Alta',  'color' => '#C66B2D', 'icono' => 'fa-angles-up'],
            ],
            'estados_proyecto' => [
                'activo'     => ['label' => 'Activo',     'icono' => 'fa-bolt'],
                'pausado'    => ['label' => 'Pausado',    'icono' => 'fa-pause'],
                'completado' => ['label' => 'Completado', 'icono' => 'fa-flag-checkered'],
            ],
            'equipos' => [
                'programacion' => ['label' => 'Programadores', 'icono' => 'ds-programadores'],
                'analistas'    => ['label' => 'Analistas',     'icono' => 'ds-analistas'],
                'disenadores'  => ['label' => 'Diseñadores',   'icono' => 'ds-disenadores'],
            ],
            'iconos' => Catalogo::ICONOS_PROYECTO,
            'roles'  => ['Tech Lead', 'Frontend Dev', 'Backend Dev', 'Full Stack Developer', 'QA', 'DevOps', 'UI/UX Designer', 'Analista Funcional', 'Analista de Datos'],
            'zoom' => [
                'activo'        => false,
                'account_id'    => '',
                'client_id'     => '',
                'client_secret' => '',
                'zona'          => 'America/Guayaquil',
            ],
            'reuniones' => [
                'plataforma'      => 'zoom',   // la que se usa por defecto: zoom | meet
                'permitir_elegir' => true,     // ¿el equipo puede cambiarla al crear?
                'duracion'        => 60,       // minutos sugeridos en el formulario
                'zona'            => '',       // vacío = la misma que Zoom
                'agendar'         => true,     // agendar en el calendario de los invitados
            ],
            // WhatsApp (pasarela Baileys de servicios/whatsapp). Encendido, las
            // reuniones y el código para recuperar la contraseña van por WhatsApp
            // en vez de por correo; a quien no tenga teléfono válido, por correo.
            'whatsapp' => [
                'activo'       => false,
                'url'          => '',    // p. ej. https://wa.innotech-solutions.com.ec
                'token'        => '',
                'recordar_min' => 15,    // recordatorio antes de cada reunión (0 = ninguno)
            ],
            'correo' => [
                'activo'    => false,
                'modo'      => 'smtp',
                'host'      => 'smtp.gmail.com',
                'puerto'    => 587,
                'usuario'   => '',
                'clave'     => '',
                'remitente' => 'InnoTech Hub',
                'url_panel' => '',
                'client_id'     => '',
                'client_secret' => '',
                'refresh_token' => '',
                'avisar_asignacion'   => true,
                'avisar_proyecto'     => true,
                'avisar_intercambio'  => true,
                'avisar_recordatorio' => false,
                'dias_recordatorio'   => 3,
                'avisar_completado'   => false,
                'admin_email'         => '',
                'correos_aviso'       => '',
            ],
            'google_login' => [
                'activo'              => true,
                'client_id'           => '',
                'client_secret'       => '',
                'vincular_por_nombre' => true,
                'calendario'          => false,   // enviar tareas al Google Calendar del responsable
            ],
            // Deploys: quien sube los cambios al servidor de pruebas pulsa un
            // boton y queda la hora. El administrador decide quien puede
            // pulsarlo (encargados) y quien ve el modulo (visores).
            'deploys' => [
                'activo'     => true,
                'entorno'    => 'Servidor de pruebas',
                'url'        => 'https://shell-frontend-build-mhlej2pikq-uk.a.run.app/auth/sign-in',   // el enlace para abrirlo
                'encargados' => [],      // ids que registran deploys
                'visores'    => [],      // ids extra que ven el modulo
                'ver_po'     => true,    // los PO y Scrum Masters lo ven siempre
                'proyectos'  => [],      // que proyectos se siguen ([] = todos)
                'equipos'    => [],      // equipos cuyos miembros lo ven en el dashboard
                // Alias tecnico por proyecto ("ms-academico"): es el nombre con
                // el que quien sube los cambios reconoce lo que esta subiendo.
                'alias'      => [],      // [proyecto_id => "ms-academico"]
                // Horario (lib/deploys/Cronograma.php): la hora límite para dejar subidos los cambios
                // (horas: la propia de algún proyecto, [proyecto_id => 'HH:MM']). Los deploys
                // que terminan bien en GitLab se registran solos, con su hora real.
                'cronograma' => ['activo' => true, 'hora' => '10:00', 'dias' => [1, 2, 3, 4, 5], 'horas' => [], 'gitlab' => true, 'aviso' => 30],
            ],
            // Registro publico: quien se registra NO entra al panel, deja una
            // solicitud que un administrador aprueba o rechaza desde Equipo.
            'registro' => [
                'abierto'  => true,
                'dominios' => '',     // "itb.edu.ec, innotech.ec"; vacio = cualquier correo
                'avisar'   => true,   // avisar por correo a los administradores
            ],
        ];
    }

    private static function archivo(): string
    {
        return __DIR__ . '/../../data/config.json';
    }

    /**
     * Lo guardado sobre los defaults, también por dentro. Una lista guardada manda
     * entera: array_replace_recursive las mezclaba posición por posición (los días
     * [1, 4] sobre los de fábrica [1, 2, 3, 4, 5] daban lunes, miércoles, jueves y viernes).
     * Un bloque con nombres se sigue mezclando, y un {} guardado no borra los de fábrica.
     */
    private static function mezclar(array $def, array $guardado): array
    {
        foreach ($guardado as $k => $v) {
            $d = $def[$k] ?? null;
            $esLista = is_array($v) && array_is_list($v) && ($v !== [] || (is_array($d) && array_is_list($d)));
            $def[$k] = is_array($v) && is_array($d) && !$esLista ? self::mezclar($d, $v) : $v;
        }
        return $def;
    }

    /** Config completa: lo guardado se mezcla sobre los defaults. */
    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;
        $def = self::defaults();
        $guardado = [];
        if (file_exists(self::archivo())) {
            $guardado = json_decode((string)file_get_contents(self::archivo()), true) ?: [];
        }
        $mezcla = self::mezclar($def, $guardado);
        // Las listas y catalogos se reemplazan completos: replace_recursive los
        // mezclaria con los defaults y "reviviria" entradas eliminadas.
        foreach (['iconos', 'roles'] as $k) {
            if (isset($guardado[$k]) && is_array($guardado[$k]) && $guardado[$k] !== []) {
                $mezcla[$k] = array_values($guardado[$k]);
            }
        }
        foreach (['estados_tarea', 'prioridades', 'estados_proyecto', 'equipos'] as $k) {
            if (isset($guardado[$k]) && is_array($guardado[$k]) && $guardado[$k] !== []) {
                $mezcla[$k] = $guardado[$k];
            }
        }
        self::$cache = $mezcla;
        return self::$cache;
    }

    public static function get(string $clave): mixed
    {
        return self::all()[$clave] ?? null;
    }

    /**
     * Guarda los bloques que se pasan y deja intactos los demás: guardar
     * ['correo_buzon' => …] ya no borra Zoom, GitHub ni Google.
     * Antes de escribir deja una copia (ver respaldar()).
     */
    public static function guardar(array $datos): void
    {
        $archivo = self::archivo();
        $actual  = [];
        if (is_file($archivo)) {
            $txt    = (string)file_get_contents($archivo);
            $actual = trim($txt) === '' ? [] : json_decode($txt, true);
            if (!is_array($actual)) {
                // Archivo dañado: se aparta con su fecha en vez de pisarlo
                @copy($archivo, $archivo . '.danado-' . date('Ymd-His'));
                $actual = [];
            } else {
                self::respaldar();
            }
        }
        $json = json_encode(array_replace($actual, $datos), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        // Escribe en un temporal y lo cambia de nombre: nunca queda un config.json a medias
        $tmp = $archivo . '.tmp-' . getmypid();
        if ($json !== false && file_put_contents($tmp, $json) !== false) {
            @rename($tmp, $archivo) || @unlink($tmp);
        }
        self::$cache = null;
    }

    /**
     * Copia config.json antes de cambiarlo:
     *  - config.json.anterior   la versión justo antes del último guardado
     *  - config.json.AAAA-MM-DD cómo estaba al empezar ese día (se guardan 14)
     * Todas caen en data/ (cerrada a la web) y fuera de git (admin/data/config.json.*).
     */
    private static function respaldar(): void
    {
        $archivo = self::archivo();
        if (!is_file($archivo)) return;
        @copy($archivo, $archivo . '.anterior');
        $hoy = $archivo . '.' . date('Y-m-d');
        if (!is_file($hoy)) @copy($archivo, $hoy);
        $dias = self::respaldos();
        foreach (array_slice($dias, 14) as $viejo) @unlink($viejo);
    }

    /** Respaldos diarios de config.json, del más nuevo al más viejo. */
    public static function respaldos(): array
    {
        $dias = glob(self::archivo() . '.[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]') ?: [];
        rsort($dias);
        return $dias;
    }

    /** Catalogos y listas: al importar se reemplazan enteros, no se mezclan. */
    private const LISTAS = ['iconos', 'roles', 'estados_tarea', 'prioridades', 'estados_proyecto', 'equipos'];

    /**
     * Importa una configuracion externa (por ejemplo, un config.json exportado
     * desde otra instalacion). Solo se aceptan claves conocidas y, dentro de
     * cada bloque, solo las subclaves que existen en los defaults: asi un
     * archivo manipulado no puede inyectar datos raros.
     * Devuelve la lista de claves aplicadas.
     */
    public static function importar(array $datos): array
    {
        $actual   = self::all();
        $aplicadas = [];
        foreach (self::defaults() as $clave => $porDefecto) {
            if (!array_key_exists($clave, $datos)) continue;
            $nuevo = $datos[$clave];

            if (in_array($clave, self::LISTAS, true)) {
                if (!is_array($nuevo) || $nuevo === []) continue;
                $actual[$clave] = $nuevo;
            } elseif (is_array($porDefecto)) {
                if (!is_array($nuevo)) continue;
                $actual[$clave] = array_replace($porDefecto, array_intersect_key($nuevo, $porDefecto));
            } else {
                if (is_array($nuevo)) continue;
                $actual[$clave] = $nuevo;
            }
            $aplicadas[] = $clave;
        }
        if ($aplicadas) self::guardar($actual);
        return $aplicadas;
    }

    /** Vuelve a los valores por defecto. */
    public static function restaurar(): void
    {
        if (file_exists(self::archivo())) {
            self::respaldar();
            @unlink(self::archivo());
        }
        self::$cache = null;
    }

    /** '#RRGGBB' => 'r, g, b' (para variables CSS con rgba). */
    public static function hexARgb(string $hex): string
    {
        $hex = ltrim($hex, '#');
        return hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2));
    }
}

/* =========================================================
   Proyectos
   ========================================================= */
class ProyectoRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('proyectos');
    }

    public function todos(): array
    {
        $items = $this->store->all();
        usort($items, fn($a, $b) => strcmp($b['creado'] ?? '', $a['creado'] ?? ''));
        return $items;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $datos): array
    {
        return $this->store->insert([
            'nombre'        => trim($datos['nombre'] ?? ''),
            'descripcion'   => trim($datos['descripcion'] ?? ''),
            'repos'         => self::reposEntrada($datos['repos'] ?? []),
            'estado'        => $datos['estado'] ?? 'activo',
            'icono'         => $datos['icono'] ?? 'fa-rocket',
            'color'         => Catalogo::colorEntrada($datos),
            'fecha_inicio'  => self::fecha($datos['fecha_inicio'] ?? ''),
            'miembros'      => self::miembrosEntrada($datos['miembros'] ?? []),
            // Product Owner del proyecto (id de un analista; 0 = sin PO). La acción
            // valida que sea analista; aquí solo se guarda el id ya saneado.
            'po'            => max(0, (int)($datos['po'] ?? 0)),
            // Scrum Master DE ESTE proyecto (id de un miembro con rol scrum;
            // 0 = sin asignar). El rol es global, pero mandar en un proyecto
            // no: esto es lo que dice en cual.
            'scrum'         => max(0, (int)($datos['scrum'] ?? 0)),
            // Plataforma de reuniones propia del proyecto ('' = la del panel)
            'plataforma'    => self::plataformaEntrada($datos['plataforma'] ?? ''),
        ]);
    }

    /** Product Owner del proyecto (id de miembro, 0 si no tiene). */
    public static function poDe(array $p): int
    {
        return max(0, (int)($p['po'] ?? 0));
    }

    /** Scrum Master del proyecto (id de miembro, 0 si no tiene). */
    public static function scrumDe(array $p): int
    {
        return max(0, (int)($p['scrum'] ?? 0));
    }

    /** Scrum Master de relevo: cubre al principal cuando no está y tiene sus mismos permisos (0 si no hay). */
    public static function smRelevoDe(array $p): int
    {
        return max(0, (int)($p['sm_relevo'] ?? 0));
    }

    /** Hora 'HH:MM' valida; '' si no lo es. La usa el horario de reuniones. */
    public static function hora(?string $v): string
    {
        $v = trim((string)$v);
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '';
    }

    /** Plataforma de reuniones valida para un proyecto: 'zoom', 'meet' o '' (heredar). */
    public static function plataformaEntrada(mixed $valor): string
    {
        return in_array($valor, ['zoom', 'meet'], true) ? $valor : '';
    }

    /** Valida una fecha 'Y-m-d'; devuelve '' si no lo es. */
    public static function fecha(?string $v): string
    {
        $v = trim((string)$v);
        if ($v === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return '';
        }
        [$a, $m, $d] = array_map('intval', explode('-', $v));
        return checkdate($m, $d, $a) ? $v : '';
    }

    /** Normaliza la lista de miembros del proyecto: ids unicos y positivos. */
    public static function miembrosEntrada(mixed $valor): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array)$valor),
            fn($n) => $n > 0
        )));
        sort($ids);
        return $ids;
    }

    /**
     * Ids del equipo asignado al proyecto. Un proyecto sin lista definida
     * (los de antes de esta funcion) se considera abierto a todo el equipo:
     * devuelve null para que quien llame no filtre nada.
     */
    public static function miembrosDe(array $p): ?array
    {
        if (!isset($p['miembros']) || !is_array($p['miembros']) || $p['miembros'] === []) {
            return null;
        }
        return array_map('intval', $p['miembros']);
    }

    public function actualizar(int $id, array $datos): bool
    {
        return $this->store->update($id, $datos);
    }

    /** Elimina el proyecto y sus tareas asociadas. */
    public function eliminar(int $id): bool
    {
        (new JsonStore('tareas'))->deleteWhere('proyecto_id', $id);
        return $this->store->delete($id);
    }

    /** Color plano del proyecto (diseno neumorfista, sin degradados). */
    public static function colorBase(array $p): string
    {
        return Catalogo::colorDe($p['color'] ?? 0);
    }

    /** Tipos de repositorio: clave => [etiqueta por defecto, icono]. */
    public const TIPOS_REPO = [
        'backend'  => ['Backend',  'fa-server'],
        'frontend' => ['Frontend', 'fa-desktop'],
        'movil'    => ['Móvil',    'fa-mobile-screen'],
        'otro'     => ['Repositorio', 'fa-code-branch'],
    ];

    /**
     * Repositorios del proyecto, solo los que tienen URL.
     *
     * Formato nuevo: $p['repos'] = [ ['tipo'=>, 'nombre'=>, 'url'=>], ... ],
     * asi un proyecto puede tener varios (dos instituciones, backend +
     * frontend, etc.). Los proyectos viejos guardaban 'repo' y
     * 'repo_frontend' sueltos: se siguen leyendo como respaldo.
     *
     * 'rama' es opcional: si esta vacia se usa la rama por defecto del
     * repositorio. Sirve para equipos que no trabajan sobre main.
     *
     * @return array<int,array{label:string,icono:string,url:string,tipo:string,rama:string}>
     */
    public static function repos(array $p): array
    {
        $out = [];
        if (!empty($p['repos']) && is_array($p['repos'])) {
            foreach ($p['repos'] as $r) {
                $url = trim($r['url'] ?? '');
                if ($url === '') continue;
                $tipo = isset(self::TIPOS_REPO[$r['tipo'] ?? '']) ? $r['tipo'] : 'otro';
                [$etiquetaDef, $icono] = self::TIPOS_REPO[$tipo];
                $label = trim($r['nombre'] ?? '') !== '' ? trim($r['nombre']) : $etiquetaDef;
                $out[] = ['label' => $label, 'icono' => $icono, 'url' => $url, 'tipo' => $tipo,
                          'rama' => trim($r['rama'] ?? '')];
            }
            return $out;
        }
        // Respaldo: proyectos anteriores a la lista de repos
        if (!empty($p['repo'])) {
            $out[] = ['label' => 'Backend', 'icono' => 'fa-server', 'url' => $p['repo'], 'tipo' => 'backend', 'rama' => ''];
        }
        if (!empty($p['repo_frontend'])) {
            $out[] = ['label' => 'Frontend', 'icono' => 'fa-desktop', 'url' => $p['repo_frontend'], 'tipo' => 'frontend', 'rama' => ''];
        }
        return $out;
    }

    /**
     * Lee la lista de repos de un formulario: repos[i][tipo|nombre|url|rama].
     * Descarta filas sin URL y normaliza el tipo.
     */
    public static function reposEntrada(mixed $valor): array
    {
        $out = [];
        foreach ((array)$valor as $fila) {
            if (!is_array($fila)) continue;
            $url = trim($fila['url'] ?? '');
            if ($url === '') continue;
            $tipo = isset(self::TIPOS_REPO[$fila['tipo'] ?? '']) ? $fila['tipo'] : 'otro';
            $out[] = [
                'tipo'   => $tipo,
                'nombre' => mb_substr(trim($fila['nombre'] ?? ''), 0, 60),
                'url'    => $url,
                // Se acepta pegada de la interfaz web ('.../-/tree/develop')
                'rama'   => mb_substr(trim(preg_replace('#^.*/-/tree/#', '', trim($fila['rama'] ?? ''))), 0, 100),
            ];
        }
        return $out;
    }
}

/* =========================================================
   Miembros del equipo
   ========================================================= */
class MiembroRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('miembros');
    }

    /**
     * Los que están en el equipo hoy (sin los dados de baja): es lo que sale en
     * los equipos, los selectores, los directorios y los avisos. Quien se fue
     * sigue en mapa() y en buscar(): su nombre se queda en sus tareas.
     */
    public function todos(): array
    {
        $items = array_values(array_filter($this->store->all(), fn($m) => !self::deBaja($m)));
        usort($items, fn($a, $b) => strcasecmp($a['nombre'] ?? '', $b['nombre'] ?? ''));
        return $items;
    }

    /** Todos, también los que ya no están (para la lista «Ya no están» y los históricos). */
    public function todosConBaja(): array
    {
        $items = $this->store->all();
        usort($items, fn($a, $b) => strcasecmp($a['nombre'] ?? '', $b['nombre'] ?? ''));
        return $items;
    }

    /** ¿Ya no está en el equipo? (se dio de baja: no entra al panel ni sale en las listas) */
    public static function deBaja(array $m): bool
    {
        return !empty($m['baja']);
    }

    /* ---- Pasantes: hasta cuándo ---- */

    public static function esPasante(array $m): bool
    {
        return !empty($m['pasante']);
    }

    /** La fecha en que termina su pasantía ('' si no es pasante o no se puso). */
    public static function pasanteHasta(array $m): string
    {
        return self::esPasante($m) ? (string)($m['pasante_hasta'] ?? '') : '';
    }

    /** Días que le quedan de pasantía (negativo: ya terminó; null: sin fecha). */
    public static function diasPasantia(array $m): ?int
    {
        $h = self::pasanteHasta($m);
        if ($h === '' || !strtotime($h)) return null;
        return (int)round((strtotime($h) - strtotime(date('Y-m-d'))) / 86400);
    }

    /** «Pasante · hasta 15 dic» / «Pasantía terminó el 15 dic»; '' si no es pasante. */
    public static function textoPasante(array $m): string
    {
        if (!self::esPasante($m)) return '';
        $h = self::pasanteHasta($m);
        if ($h === '') return 'Pasante';
        $f = (int)date('j', strtotime($h)) . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', strtotime($h)) - 1]
            . (date('Y', strtotime($h)) !== date('Y') ? ' ' . date('Y', strtotime($h)) : '');
        $d = self::diasPasantia($m);
        return $d !== null && $d < 0 ? 'Pasantía terminó el ' . $f : 'Pasante · hasta el ' . $f;
    }

    /** Lo que llega del formulario: ['pasante' => bool, 'pasante_hasta' => Y-m-d|'']. */
    public static function pasanteEntrada(array $post): array
    {
        $es = !empty($post['pasante']);
        return ['pasante' => $es, 'pasante_hasta' => $es ? ProyectoRepo::fecha((string)($post['pasante_hasta'] ?? '')) : ''];
    }

    /**
     * Dar de baja a quien ya no está: deja de entrar al panel y de salir en
     * equipos, selectores y avisos, pero NO se borra: sus tareas, observaciones
     * y KPIs se quedan con su nombre. Sale de los equipos de los proyectos (si
     * no los deja vacíos) y, si se pide, de sus tareas SIN terminar (las
     * terminadas no se tocan). Devuelve lo que pasó, para contarlo.
     */
    public function darDeBaja(int $id, int $por, string $motivo, bool $soltarTareas): array
    {
        $m = $this->buscar($id);
        if (!$m) return ['ok' => false, 'error' => 'Esa persona ya no existe.'];
        $proyectos = new JsonStore('proyectos');
        $salioDe = $seQueda = $esPoSm = [];
        foreach ($proyectos->all() as $p) {
            $eq = array_map('intval', (array)($p['miembros'] ?? []));
            if (in_array($id, $eq, true)) {
                $quedan = array_values(array_filter($eq, fn($x) => $x !== $id));
                // Un equipo vacío quiere decir «abierto a todos»: ahí se queda hasta que pongan a otro
                if ($quedan) { $proyectos->update((int)$p['id'], ['miembros' => $quedan]); $salioDe[] = (int)$p['id']; }
                else $seQueda[] = (string)$p['nombre'];
            }
            if (ProyectoRepo::poDe($p) === $id || (int)($p['po_relevo'] ?? 0) === $id || esSMde($p, $id)) $esPoSm[] = (string)$p['nombre'];
        }
        $soltadas = $compartidas = [];
        if ($soltarTareas) {
            $finales = Catalogo::estadosFinales();
            $tareas = new JsonStore('tareas');
            foreach ($tareas->all() as $t) {
                if (in_array($t['estado'] ?? '', $finales, true)) continue;
                $ids = TareaRepo::asignadosDe($t);
                if (!in_array($id, $ids, true)) continue;
                $tareas->update((int)$t['id'], TareaRepo::camposAsignado(['asignados' => array_values(array_filter($ids, fn($x) => $x !== $id))]));
                $soltadas[] = (int)$t['id'];
                if (count($ids) > 1) $compartidas[] = (int)$t['id'];   // la llevaba con alguien más
            }
        }
        $this->store->update($id, ['baja' => date('Y-m-d H:i'), 'baja_por' => $por, 'baja_motivo' => mb_substr(trim($motivo), 0, 200),
                                   'baja_proyectos' => $salioDe, 'baja_tareas' => $soltadas, 'baja_compartidas' => $compartidas]);
        return ['ok' => true, 'proyectos' => count($salioDe), 'se_queda' => $seQueda, 'po_sm' => array_values(array_unique($esPoSm)),
                'tareas' => count($soltadas), 'sin_nadie' => count($soltadas) - count($compartidas)];
    }

    /** Vuelve al equipo: entra otra vez y regresa a los proyectos de los que salió al darse de baja. */
    public function reincorporar(int $id): array
    {
        $m = $this->buscar($id);
        if (!$m || !self::deBaja($m)) return ['ok' => false, 'error' => 'Esa persona no está dada de baja.'];
        $proyectos = new JsonStore('proyectos');
        $volvio = 0;
        foreach (array_map('intval', (array)($m['baja_proyectos'] ?? [])) as $pid) {
            $p = $proyectos->find($pid);
            if (!$p) continue;
            $eq = array_map('intval', (array)($p['miembros'] ?? []));
            if ($eq && !in_array($id, $eq, true)) { $eq[] = $id; $proyectos->update($pid, ['miembros' => $eq]); $volvio++; }
        }
        // Las tareas que se le soltaron al irse y siguen abiertas vuelven a él: las que llevaba
        // con alguien más, sumándolo otra vez; las que eran solo suyas, si nadie las tomó
        $devueltas = 0;
        $finales = Catalogo::estadosFinales();
        $tareas = new JsonStore('tareas');
        $compartidas = array_map('intval', (array)($m['baja_compartidas'] ?? []));
        foreach (array_map('intval', (array)($m['baja_tareas'] ?? [])) as $tid) {
            $t = $tareas->find($tid);
            if (!$t || in_array($t['estado'] ?? '', $finales, true)) continue;
            $ids = TareaRepo::asignadosDe($t);
            if (in_array($id, $ids, true) || ($ids && !in_array($tid, $compartidas, true))) continue;
            $tareas->update($tid, TareaRepo::camposAsignado(['asignados' => array_values(array_merge($ids, [$id]))]));
            $devueltas++;
        }
        $this->store->update($id, ['baja' => '', 'baja_por' => 0, 'baja_motivo' => '', 'baja_proyectos' => [], 'baja_tareas' => [], 'baja_compartidas' => [], 'reincorporado' => date('Y-m-d H:i')]);
        return ['ok' => true, 'proyectos' => $volvio, 'tareas' => $devueltas];
    }

    /** Mapa id => miembro, util para pintar tablas sin buscar uno por uno. */
    public function mapa(): array
    {
        $map = [];
        foreach ($this->store->all() as $m) {
            $map[$m['id']] = $m;
        }
        return $map;
    }

    /**
     * Correos de todas las personas con acceso de administrador.
     *
     * Los avisos de "algo se terminó" van a este grupo y no a una dirección
     * suelta: si entra o sale un administrador, la lista se ajusta sola sin
     * que nadie tenga que acordarse de Ajustes → Correo.
     */
    public function correosAdmin(): array
    {
        $correos = [];
        foreach ($this->store->all() as $m) {
            if (self::deBaja($m)) continue;   // ya no está: no le llegan los avisos
            $email = trim((string)($m['email'] ?? ''));
            if (MiembroRepo::tieneAcceso($m, 'admin') && $email !== '') {
                $correos[strtolower($email)] = $email;
            }
        }
        return array_values($correos);
    }

    /** A dónde puede mandar sus avisos cada persona (Mi perfil → Cuenta). */
    public const AVISOS_A = ['cuenta' => 'Mi correo de la cuenta', 'otro' => 'Solo al otro correo', 'ambos' => 'A los dos'];

    /**
     * Correos donde le llegan los avisos a alguien. Se entra siempre con el de
     * la cuenta; los avisos pueden ir a otro (el institucional, por ejemplo) o
     * a los dos. Si el otro falta o no es válido, vuelve al de la cuenta.
     */
    public static function correosAvisos(array $m): array
    {
        $cuenta = trim((string)($m['email'] ?? ''));
        $otro = trim((string)($m['email_avisos'] ?? ''));
        $modo = (string)($m['avisos_a'] ?? 'cuenta');
        if ($otro === '' || !filter_var($otro, FILTER_VALIDATE_EMAIL)) $modo = 'cuenta';
        $lista = match ($modo) { 'otro' => [$otro], 'ambos' => [$cuenta, $otro], default => [$cuenta] };
        $out = [];
        foreach ($lista as $c) {
            if ($c !== '') $out[strtolower($c)] ??= $c;
        }
        return array_values($out);
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $datos): array
    {
        return $this->store->insert([
            'nombre'     => trim($datos['nombre'] ?? ''),
            'rol'        => trim($datos['rol'] ?? 'Developer'),
            'git_user'   => ltrim(trim($datos['git_user'] ?? ''), '@'),
            'git_emails' => self::gitEmailsEntrada($datos['git_emails'] ?? ''),
            'email'      => filter_var(trim($datos['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '',
            'foto'       => $datos['foto'] ?? '',
            'color'      => Catalogo::colorEntrada($datos),
            // Puede estar en varios equipos; 'equipo' es el primero (el principal)
            'equipos'    => $eqs = self::equiposEntrada($datos['equipos'] ?? ($datos['equipo'] ?? '')),
            'equipo'     => $eqs[0],
        ]);
    }

    /**
     * Normaliza los CORREOS de Git para cruzar commits (una persona puede tener
     * varias cuentas GitHub/GitLab; el correo es la identidad estable aunque el
     * usuario cambie entre máquinas). Coma/;/espacio, válidos, minúscula, sin
     * repetir, hasta 3. Devuelve una cadena separada por comas.
     */
    public static function gitEmailsEntrada($valor): string
    {
        // Acepta un arreglo (campos "git_emails[]") o una cadena separada por
        // coma/;/espacio. Válidos, minúscula, sin repetir, hasta 5.
        $tokens = is_array($valor) ? $valor : preg_split('/[\s,;]+/', (string)$valor);
        $out = [];
        foreach ($tokens as $e) {
            $e = strtolower(trim((string)$e));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $out, true)) {
                $out[] = $e;
            }
        }
        return implode(', ', array_slice($out, 0, 5));
    }

    /** Correos de Git de un miembro: los del campo + su correo de acceso. */
    public static function gitEmailsDe(array $m): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', (string)($m['git_emails'] ?? '')) as $e) {
            $e = strtolower(trim($e));
            if ($e !== '') $out[] = $e;
        }
        $login = strtolower(trim((string)($m['email'] ?? '')));
        if ($login !== '') $out[] = $login;
        // El correo de la empresa que conectó en el Correo del panel (muchos firman sus commits con ese)
        foreach (self::correosEmpresa()[(int)($m['id'] ?? 0)] ?? [] as $e) $out[] = $e;
        return array_values(array_unique($out));
    }

    private static ?array $correosEmpresa = null;

    /** [miembro_id => [correos]] de las cuentas conectadas en el Correo del panel (correo_cuentas). */
    private static function correosEmpresa(): array
    {
        if (self::$correosEmpresa !== null) return self::$correosEmpresa;
        $map = [];
        try {
            foreach ((new JsonStore('correo_cuentas'))->all() as $cc) {
                $e = strtolower(trim((string)($cc['email'] ?? '')));
                $mid = (int)($cc['miembro_id'] ?? 0);
                if ($e !== '' && $mid > 0) $map[$mid][] = $e;
            }
        } catch (\Throwable $e) { /* sin Correo: nada que sumar */ }
        return self::$correosEmpresa = $map;
    }

    /** Clave de equipo valida (si no existe, el primero del catalogo). */
    public static function equipoValido(?string $equipo): string
    {
        $claves = array_keys(Catalogo::equipos());
        return in_array($equipo, $claves, true) ? $equipo : $claves[0];
    }

    /** Equipo principal del miembro (el primero de los suyos; miembros antiguos sin campo caen al primero del catálogo). */
    public static function equipoDe(array $m): string
    {
        return self::equiposDe($m)[0];
    }

    /**
     * Todos los equipos de una persona: puede ser PO, diseñadora y programadora a
     * la vez. Los de antes (un solo 'equipo') siguen valiendo.
     */
    public static function equiposDe(array $m): array
    {
        $claves = array_keys(Catalogo::equipos());
        $lista = array_values(array_unique(array_filter(array_map('strval', (array)($m['equipos'] ?? [])), fn($k) => in_array($k, $claves, true))));
        return $lista ?: [self::equipoValido($m['equipo'] ?? '')];
    }

    /** ¿Está en ese equipo (aunque no sea el principal)? */
    public static function enEquipo(array $m, string $equipo): bool
    {
        return in_array($equipo, self::equiposDe($m), true);
    }

    /** Lo que llega del formulario (las casillas equipos[] o un solo equipo): claves válidas, sin repetir, al menos una. */
    public static function equiposEntrada($v): array
    {
        $claves = array_keys(Catalogo::equipos());
        $lista = array_values(array_unique(array_filter(array_map('strval', is_array($v) ? $v : [$v]), fn($k) => in_array($k, $claves, true))));
        return $lista ?: [$claves[0]];
    }

    /** Los nombres de sus equipos, juntos: «Programadores · Diseñadores». */
    public static function etiquetaEquipos(array $m): string
    {
        $cat = Catalogo::equipos();
        return implode(' · ', array_map(fn($k) => (string)($cat[$k][0] ?? $k), self::equiposDe($m)));
    }


    /** Patrón del campo de teléfono en el navegador (la revisión exacta es telefonoValido). */
    public const TELEFONO_PATRON = '0(9[0-9]{8}|[2-7][0-9]{7})|[1-9][0-9]{10,14}';
    public const TELEFONO_AYUDA  = 'Celular de Ecuador: 10 dígitos que empiezan con 09 (ej.: 0991234567). Fijo: 9 dígitos con el código de provincia (ej.: 022345678). De otro país: con su código, sin el + (ej.: 573001234567).';

    /**
     * ¿El teléfono tiene forma de número real? Solo dígitos y:
     *  - Ecuador: celular 09 + 8 dígitos, o fijo 0[2-7] + 7 dígitos;
     *    también con el 593 delante (593 9…, 593 2…).
     *  - Otro país: con su código, de 11 a 15 dígitos.
     * Los que tienen todos los dígitos iguales (0000000000) no valen.
     */
    public static function telefonoValido(string $t): bool
    {
        $t = trim($t);
        if (!preg_match('/^\d+$/', $t) || preg_match('/^(\d)\1+$/', $t)) return false;
        if ($t[0] === '0') return (bool)preg_match('/^0(9\d{8}|[2-7]\d{7})$/', $t);
        if (str_starts_with($t, '593')) return (bool)preg_match('/^593(9\d{8}|[2-7]\d{7})$/', $t);
        return (bool)preg_match('/^[1-9]\d{10,14}$/', $t);
    }

    /**
     * Perfiles de un miembro. Una persona puede llevar varios —lo normal es
     * "administrador y Scrum Master"—, y por eso lo que manda es 'accesos'.
     *
     * 'acceso' (uno solo) sigue guardandose con el perfil de mas mando: es lo
     * que leen las pantallas que solo enseñan una etiqueta, y es lo que traen
     * los miembros de antes de que esto existiera.
     */
    public static function accesosDe(array $m): array
    {
        $lista = [];
        foreach ((array)($m['accesos'] ?? []) as $r) {
            $r = (string)$r;
            if (isset(Auth::ROLES[$r]) && !in_array($r, $lista, true)) $lista[] = $r;
        }
        // Sin lista (miembro de antes), vale el perfil unico de siempre.
        if (!$lista) {
            $uno = (string)($m['acceso'] ?? 'lector');
            $lista = [isset(Auth::ROLES[$uno]) ? $uno : 'lector'];
        }
        return $lista;
    }

    /** ¿Lleva este perfil? */
    public static function tieneAcceso(array $m, string $rol): bool
    {
        return in_array($rol, self::accesosDe($m), true);
    }

    /** El de mas mando de una lista de perfiles (admin > scrum > supervisor > lector). */
    public static function accesoDominante(array $roles): string
    {
        foreach (Auth::ROLES_ORDEN as $r) {
            if (in_array($r, $roles, true)) return $r;
        }
        return 'lector';
    }

    /** Los perfiles de alguien, escritos y de más a menos mando. */
    public static function accesosEnTexto(array $m): string
    {
        $suyos = self::accesosDe($m);
        // Por orden de mando y no por como se guardaron: "Administrador y
        // Supervisor" se lee bien; "Supervisor y Administrador", no.
        $nombres = [];
        foreach (Auth::ROLES_ORDEN as $r) {
            if (in_array($r, $suyos, true)) $nombres[] = Auth::ROLES[$r];
        }
        if (count($nombres) <= 1) return $nombres[0] ?? '';
        $ultimo = array_pop($nombres);
        return implode(', ', $nombres) . ' y ' . $ultimo;
    }

    public function actualizar(int $id, array $datos): bool
    {
        return $this->store->update($id, $datos);
    }

    /** Elimina al miembro y lo saca de las tareas que tenía asignadas. */
    public function eliminar(int $id): bool
    {
        $tareas = new JsonStore('tareas');
        foreach ($tareas->all() as $t) {
            $ids = TareaRepo::asignadosDe($t);
            if (!in_array($id, $ids, true)) continue;
            $quedan = array_values(array_filter($ids, fn($x) => $x !== $id));
            $tareas->update((int)$t['id'], TareaRepo::camposAsignado(['asignados' => $quedan]));
        }
        $m = $this->buscar($id);
        if ($m && !empty($m['foto']) && file_exists(__DIR__ . '/../../' . $m['foto'])) {
            @unlink(__DIR__ . '/../../' . $m['foto']);
        }
        return $this->store->delete($id);
    }

    public static function iniciales(array $m): string
    {
        $partes = preg_split('/\s+/', trim($m['nombre'] ?? '?'));
        $ini = mb_strtoupper(mb_substr($partes[0], 0, 1));
        if (count($partes) > 1) {
            $ini .= mb_strtoupper(mb_substr(end($partes), 0, 1));
        }
        return $ini;
    }
}

/* =========================================================
   Solicitudes de acceso (registro publico)

   Quien se registra en registro.php NO se convierte en colaborador: queda
   aqui, en una coleccion aparte. Asi no aparece en los selectores de tareas
   ni en el equipo mientras un administrador no lo apruebe, y rechazarlo es
   borrar una fila y no deshacer una ficha a medio crear.
   ========================================================= */
class SolicitudRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('solicitudes');
    }

    /** Solicitudes pendientes, de la mas reciente a la mas antigua. */
    public function todas(): array
    {
        $items = $this->store->all();
        usort($items, fn($a, $b) => strcmp($b['creado'] ?? '', $a['creado'] ?? ''));
        return $items;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function cuantas(): int
    {
        return count($this->store->all());
    }

    /** Solicitud que corresponde a lo que se escribió en el login, o null. */
    public function porLogin(string $usuario): ?array
    {
        $usuario = trim($usuario);
        return $usuario === '' ? null : $this->porEmail($usuario);
    }

    /** ¿Ese correo ya dejó una solicitud? (para no duplicarlas) */
    public function porEmail(string $email): ?array
    {
        foreach ($this->store->all() as $s) {
            if (strcasecmp($s['email'] ?? '', trim($email)) === 0) return $s;
        }
        return null;
    }

    /**
     * Guarda la solicitud: solo quién es y cómo entrará. El equipo y el rol los
     * decide el administrador al aprobarla; el usuario de Git y la foto los
     * completa cada quien desde Mi perfil una vez dentro.
     *
     * La contraseña llega ya hasheada: nunca se guarda en claro, ni siquiera
     * mientras espera aprobación.
     */
    public function crear(array $datos): array
    {
        return $this->store->insert([
            'nombre'    => trim($datos['nombre'] ?? ''),
            'email'     => trim($datos['email'] ?? ''),
            'pass_hash' => (string)($datos['pass_hash'] ?? ''),
            'ip'        => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    }

    public function eliminar(int $id): bool
    {
        return $this->store->delete($id);
    }
}

/* =========================================================
   Requerimientos sueltos

   Peticiones que llegan y no caen en ningun proyecto. Las gestiona SOLO el
   administrador: las registra y las reparte entre una o varias personas
   poniendole a cada encargo su fecha de inicio y de entrega. Para decidir a
   quien, mira la carga que ya tiene cada quien (ver la carga en el picker de
   requerimientos.php). El resto del equipo las ve en su bandeja (bandeja.php).
   ========================================================= */
class RequerimientoRepo
{
    /** clave => [etiqueta, icono, ¿cerrado?] */
    public const ESTADOS = [
        'pendiente'  => ['Sin asignar', 'fa-inbox',        false],
        'asignado'   => ['Asignado',    'fa-user-check',   false],
        'hecho'      => ['Resuelto',    'fa-circle-check', true],
        // Se dejó de hacer: no se borra, queda con el porqué (motivo_cancelacion),
        // quién (cancelado_por) y cuándo (cancelado_en). Ver req_cancelar.
        'cancelado'  => ['Cancelado',   'fa-ban',          true],
        'descartado' => ['Descartado',  'fa-ban',          true],
    ];

    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('requerimientos');
    }

    /** Los abiertos primero y, dentro, el mas reciente arriba. */
    public function todos(): array
    {
        $items = $this->store->all();
        usort($items, function ($a, $b) {
            $ca = self::cerrado($a) ? 1 : 0;
            $cb = self::cerrado($b) ? 1 : 0;
            if ($ca !== $cb) return $ca <=> $cb;
            return strcmp($b['creado'] ?? '', $a['creado'] ?? '');
        });
        return $items;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public static function estadoValido(?string $v): string
    {
        return isset(self::ESTADOS[$v]) ? $v : 'pendiente';
    }

    /** ¿Está cerrado (resuelto, cancelado o descartado)? */
    public static function cerrado(array $r): bool
    {
        return self::ESTADOS[self::estadoValido($r['estado'] ?? '')][2];
    }

    /**
     * Responsables de un requerimiento. Puede ir a varias personas a la vez;
     * 'asignado_a' es el formato viejo (una sola) y se sigue leyendo.
     */
    public static function asignadosDe(array $r): array
    {
        $ids = isset($r['asignados']) ? (array)$r['asignados'] : [(int)($r['asignado_a'] ?? 0)];
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn($n) => $n > 0)));
    }

    public static function tieneAsignado(array $r, int $miembroId): bool
    {
        return in_array($miembroId, self::asignadosDe($r), true);
    }

    /** Fecha de entrega ('fecha_limite' es como se llamaba antes). */
    public static function fechaFin(array $r): string
    {
        return trim((string)($r['fecha_fin'] ?? $r['fecha_limite'] ?? ''));
    }

    public static function fechaInicio(array $r): string
    {
        return trim((string)($r['fecha_inicio'] ?? ''));
    }

    /**
     * ¿Se le paso la fecha de entrega y sigue abierto? Es lo unico que el
     * administrador necesita ver de un vistazo en la lista: lo demas son
     * fechas, esto es un aviso.
     */
    public static function vencido(array $r): bool
    {
        $fin = self::fechaFin($r);
        return $fin !== '' && !self::cerrado($r) && $fin < date('Y-m-d');
    }

    /** Requerimientos sin asignar todavia: es el numero que urge al admin. */
    public function sinAsignar(): int
    {
        $n = 0;
        foreach ($this->store->all() as $r) {
            if (!self::cerrado($r) && !self::asignadosDe($r)) $n++;
        }
        return $n;
    }

    /** Abiertos que tiene encima una persona (lo que suma a su carga). */
    public function abiertosDe(int $miembroId): int
    {
        $n = 0;
        foreach ($this->store->all() as $r) {
            if (!self::cerrado($r) && self::tieneAsignado($r, $miembroId)) $n++;
        }
        return $n;
    }

    public function crear(array $datos): array
    {
        return $this->store->insert([
            'titulo'      => trim($datos['titulo'] ?? ''),
            'detalle'     => trim($datos['detalle'] ?? ''),
            'solicitante' => trim($datos['solicitante'] ?? ''),
            'prioridad'   => Catalogo::prioridadValida($datos['prioridad'] ?? ''),
            'fecha_inicio'=> ProyectoRepo::fecha($datos['fecha_inicio'] ?? ''),
            'fecha_fin'   => ProyectoRepo::fecha($datos['fecha_fin'] ?? ''),
            'estado'      => 'pendiente',
            'asignados'   => [],
            'asignado_en' => '',
            // Una o varias instituciones del catálogo (a veces un requerimiento
            // atiende a dos a la vez). Sirve para métricas por institución.
            'instituciones' => InstitucionRepo::idsEntrada($datos['instituciones'] ?? []),
            'creado_por'  => (int)($datos['creado_por'] ?? 0),
            'adjuntos'    => array_values((array)($datos['adjuntos'] ?? [])),
        ]);
    }

    /** Ids de institución de un requerimiento. */
    public static function institucionesDe(array $r): array
    {
        return InstitucionRepo::idsEntrada($r['instituciones'] ?? []);
    }

    public function actualizar(int $id, array $datos): bool
    {
        return $this->store->update($id, $datos);
    }

    /**
     * Observaciones de un requerimiento, en plano y de la mas vieja a la mas
     * nueva. Cada una lleva 'padre': 0 si abre hilo, o el id de aquella a la
     * que responde.
     *
     * Viven DENTRO del requerimiento y no en ObservacionRepo: aquel cuelga de
     * un proyecto ('proyecto_id') y estos son justamente los que no pertenecen
     * a ninguno, asi que alli quedarian huerfanos y sin pantalla donde salir.
     *
     * El 'id' se rellena por posicion si falta: las primeras que se guardaron
     * no lo llevaban, y sin el no habria a que colgar una respuesta.
     */
    public static function observacionesDe(array $r): array
    {
        $obs = [];
        $n = 0;
        foreach ((array)($r['observaciones'] ?? []) as $o) {
            if (!is_array($o) || trim((string)($o['texto'] ?? '')) === '') continue;
            $n++;
            $obs[] = [
                'id'     => (int)($o['id'] ?? 0) ?: $n,
                'padre'  => (int)($o['padre'] ?? 0),
                'texto'  => (string)$o['texto'],
                // Con formato (viñetas, tablas): HTML ya saneado. Las de antes son texto plano
                'html'   => !empty($o['html']),
                'autor'  => (int)($o['autor'] ?? 0),
                'creado' => (string)($o['creado'] ?? ''),
                'avisados' => array_values(array_filter(array_map('intval', (array)($o['avisados'] ?? [])))),
                // Corrección con plazo: días hábiles para cumplirla, hasta cuándo y si ya se corrigió
                'dias'   => max(0, (int)($o['dias'] ?? 0)),
                'vence'  => (string)($o['vence'] ?? ''),
                'corregida'     => !empty($o['corregida']),
                'corregida_en'  => (string)($o['corregida_en'] ?? ''),
                'corregida_por' => (int)($o['corregida_por'] ?? 0),
            ];
        }
        usort($obs, fn($a, $b) => strcmp($a['creado'], $b['creado']) ?: ($a['id'] <=> $b['id']));
        return $obs;
    }

    /**
     * Lo mismo, pero en hilos: cada observacion que abre uno, con sus
     * respuestas colgando en 'respuestas'. Un solo nivel de sangria — quien
     * responde a una respuesta cuelga del mismo hilo y no mas adentro, que a
     * la tercera sangria no queda ancho para leer.
     *
     * Una respuesta cuyo padre ya no existe pasa a abrir hilo, para que no
     * desaparezca de la pantalla.
     */
    public static function hilosDe(array $r): array
    {
        $obs = self::observacionesDe($r);
        $raiz = [];                       // id de cualquier observacion => id del hilo
        foreach ($obs as $o) {
            $p = $o['padre'];
            $raiz[$o['id']] = ($p && isset($raiz[$p])) ? $raiz[$p] : $o['id'];
        }
        $respuestas = [];
        foreach ($obs as $o) {
            if ($raiz[$o['id']] !== $o['id']) $respuestas[$raiz[$o['id']]][] = $o;
        }
        $hilos = [];
        foreach ($obs as $o) {
            if ($raiz[$o['id']] !== $o['id']) continue;
            $o['respuestas'] = $respuestas[$o['id']] ?? [];
            $hilos[] = $o;
        }
        return $hilos;
    }

    /** Una observacion suelta del requerimiento, por su id. */
    public static function observacionDe(array $r, int $obsId): ?array
    {
        foreach (self::observacionesDe($r) as $o) {
            if ($o['id'] === $obsId) return $o;
        }
        return null;
    }

    /**
     * Anota una observacion (o una respuesta, si $padre apunta a otra) y
     * devuelve el requerimiento ya actualizado.
     *
     * Se relee dentro y se vuelve a escribir la lista entera porque el store
     * guarda el campo tal cual: sumar al array en memoria de quien llamo
     * pisaria lo que otro hubiera anotado mientras tanto.
     */
    public function observar(int $id, string $texto, int $autorId, array $avisados = [], int $padre = 0, bool $html = false, int $dias = 0): ?array
    {
        $r = $this->buscar($id);
        if (!$r) return null;
        $lista = self::observacionesDe($r);
        $siguiente = 1;
        foreach ($lista as $o) {
            if ($o['id'] >= $siguiente) $siguiente = $o['id'] + 1;
        }
        // Un padre que no existe se ignora: la observacion abre hilo en vez de
        // perderse colgada de una nada.
        if ($padre > 0 && self::observacionDe($r, $padre) === null) $padre = 0;
        // El plazo es de la corrección (la que abre hilo), no de una respuesta
        $dias = $padre > 0 ? 0 : max(0, min(self::TOPE_DIAS_CORRECCION, $dias));
        $lista[] = [
            'id'       => $siguiente,
            'padre'    => $padre,
            // Con formato puede traer una tabla: cabe más (ya viene saneado)
            'texto'    => $html ? mb_substr(trim($texto), 0, 20000) : mb_substr(trim($texto), 0, 1000),
            'html'     => $html,
            'autor'    => $autorId,
            'creado'   => date('Y-m-d H:i'),
            'avisados' => array_values(array_unique(array_map('intval', $avisados))),
        ] + ($dias > 0 ? ['dias' => $dias, 'vence' => self::sumarHabiles(date('Y-m-d'), $dias), 'corregida' => false] : []);
        $this->store->update($id, ['observaciones' => $lista]);
        return $this->buscar($id);
    }

    /** Hasta cuántos días hábiles se puede dar para una corrección. */
    public const TOPE_DIAS_CORRECCION = 60;

    /** $desde + $n días hábiles (sin sábados, domingos ni feriados del panel). */
    public static function sumarHabiles(string $desde, int $n): string
    {
        $t = strtotime($desde) ?: time();
        for ($i = 0; $n > 0 && $i < 1000; $i++) {
            $t = strtotime('+1 day', $t);
            $d = date('Y-m-d', $t);
            $habil = class_exists('Feriados') ? Feriados::esHabil($d) : (int)date('N', $t) <= 5;
            if ($habil) $n--;
        }
        return date('Y-m-d', $t);
    }

    /**
     * Marca una corrección (observación con plazo) como corregida, o la deja
     * pendiente otra vez. Devuelve la observación ya cambiada, o null.
     */
    public function marcarCorreccion(int $id, int $obsId, bool $corregida, int $quien): ?array
    {
        $r = $this->buscar($id);
        if (!$r) return null;
        $crudas = array_values((array)($r['observaciones'] ?? []));
        $n = 0;
        $hecha = null;
        foreach ($crudas as $i => $o) {
            if (!is_array($o) || trim((string)($o['texto'] ?? '')) === '') continue;
            $n++;
            if (((int)($o['id'] ?? 0) ?: $n) !== $obsId || (int)($o['padre'] ?? 0) > 0 || (int)($o['dias'] ?? 0) <= 0) continue;
            $crudas[$i]['id'] = $obsId;
            $crudas[$i]['corregida'] = $corregida;
            $crudas[$i]['corregida_en'] = $corregida ? date('Y-m-d H:i') : '';
            $crudas[$i]['corregida_por'] = $corregida ? $quien : 0;
            $hecha = $crudas[$i];
        }
        if ($hecha === null) return null;
        $this->store->update($id, ['observaciones' => $crudas]);
        return self::observacionDe($this->buscar($id) ?? [], $obsId);
    }

    /**
     * Cómo van las correcciones de un requerimiento: cuántas tienen plazo,
     * cuántas siguen pendientes, cuántas se pasaron y la que vence antes.
     */
    public static function correccionesDe(array $r): array
    {
        $out = ['total' => 0, 'pendientes' => 0, 'vencidas' => 0, 'proxima' => ''];
        $hoy = date('Y-m-d');
        foreach (self::observacionesDe($r) as $o) {
            if ($o['padre'] > 0 || $o['dias'] <= 0) continue;
            $out['total']++;
            if ($o['corregida']) continue;
            $out['pendientes']++;
            if ($o['vence'] !== '' && $o['vence'] < $hoy) $out['vencidas']++;
            if ($o['vence'] !== '' && ($out['proxima'] === '' || $o['vence'] < $out['proxima'])) $out['proxima'] = $o['vence'];
        }
        return $out;
    }

    /**
     * Asigna a una o varias personas CON las fechas del encargo: asignar y
     * poner plazo son la misma decision, asi que se guardan juntas y no en
     * dos pasos (antes las fechas solo se podian escribir al registrarlo).
     *
     * $fechas puede traer 'fecha_inicio' y 'fecha_fin'; la clave que no venga
     * se deja como estaba. Con la lista de personas vacia vuelve a pendiente.
     *
     * Escribe tambien 'asignado_a' en 0 para que no quede el dato viejo (una
     * sola persona) contradiciendo a la lista nueva.
     */
    public function asignar(int $id, array $miembroIds, array $fechas = []): bool
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $miembroIds), fn($n) => $n > 0)));
        $cambios = [
            'asignados'   => $ids,
            'asignado_a'  => 0,
            'asignado_en' => $ids ? date('Y-m-d H:i') : '',
            'estado'      => $ids ? 'asignado' : 'pendiente',
        ];
        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            if (array_key_exists($campo, $fechas)) {
                $cambios[$campo] = ProyectoRepo::fecha($fechas[$campo]);
            }
        }
        return $this->store->update($id, $cambios);
    }

    public function eliminar(int $id): bool
    {
        $r = $this->buscar($id);
        if ($r && !empty($r['adjuntos'])) borrarAdjuntos((array)$r['adjuntos']);
        // Y lo que adjuntó quien lo terminó (capturas, archivos de la entrega)
        if ($r && !empty($r['cierre_adjuntos'])) borrarAdjuntos((array)$r['cierre_adjuntos']);
        return $this->store->delete($id);
    }

    /**
     * Trazabilidad: lo que le pasó al requerimiento, con fecha y quién (0 = el
     * panel solo: la IA, el cron). Se guarda dentro del propio requerimiento.
     */
    public function anotar(int $id, int $quien, string $texto): void
    {
        $r = $this->buscar($id);
        if (!$r || trim($texto) === '') return;
        $h = (array)($r['historial'] ?? []);
        $h[] = ['fecha' => date('Y-m-d H:i'), 'quien' => $quien, 'texto' => mb_substr(trim($texto), 0, 400)];
        $this->store->update($id, ['historial' => array_slice($h, -120)]);
    }

    /** El historial, del más viejo al más nuevo. */
    public static function historialDe(array $r): array
    {
        return array_values(array_filter((array)($r['historial'] ?? []), fn($h) => is_array($h) && trim((string)($h['texto'] ?? '')) !== ''));
    }

    /** Los que sumó como colaboradores alguien que ya lo tenía: id => [por, en]. */
    public static function colaboradoresDe(array $r): array
    {
        $out = [];
        foreach ((array)($r['colaboradores'] ?? []) as $mid => $c) $out[(int)$mid] = ['por' => (int)($c['por'] ?? 0), 'en' => (string)($c['en'] ?? '')];
        return $out;
    }

    /**
     * Quien tiene el requerimiento suma a otra persona para que le ayude. Solo
     * eso: no cambia fechas, ni prioridad, ni quita a nadie. Queda como
     * responsable más (lo ve en su bandeja) y marcado como colaborador.
     */
    public function agregarColaborador(int $id, int $mid, int $quien): bool
    {
        $r = $this->buscar($id);
        if (!$r || $mid <= 0 || self::tieneAsignado($r, $mid)) return false;
        $col = (array)($r['colaboradores'] ?? []);
        $col[(string)$mid] = ['por' => $quien, 'en' => date('Y-m-d H:i')];
        return $this->store->update($id, ['asignados' => array_values(array_unique(array_merge(self::asignadosDe($r), [$mid]))),
                                           'asignado_a' => 0, 'colaboradores' => $col]);
    }
}

/* =========================================================
   Catálogo de instituciones (para los requerimientos sueltos)

   El administrador mantiene el catálogo: cada institución tiene un nombre y,
   opcionalmente, una imagen (logo). Un requerimiento puede ser para una o
   varias instituciones, y así salen métricas de cuánto se asiste a cada una.
   ========================================================= */
class InstitucionRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('instituciones');
    }

    /** Todas, ordenadas por nombre. */
    public function todas(): array
    {
        $items = $this->store->all();
        usort($items, fn($a, $b) => strcasecmp($a['nombre'] ?? '', $b['nombre'] ?? ''));
        return $items;
    }

    /** [id => institución], para pintar rápido en las listas. */
    public function mapa(): array
    {
        $out = [];
        foreach ($this->store->all() as $i) {
            $out[(int)$i['id']] = $i;
        }
        return $out;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $d): array
    {
        return $this->store->insert([
            'nombre' => trim($d['nombre'] ?? ''),
            'imagen' => trim($d['imagen'] ?? ''),
            // Color propio de la institución (índice de la paleta o hex custom).
            // Se usa para identificarla en los gráficos del panel.
            'color'  => Catalogo::colorEntrada($d),
        ]);
    }

    public function actualizar(int $id, array $d): bool
    {
        return $this->store->update($id, $d);
    }

    /** Color de la institución resuelto a hex, para pintarla en los gráficos. */
    public static function colorBase(array $i): string
    {
        return Catalogo::colorDe($i['color'] ?? 0);
    }

    public function eliminar(int $id): bool
    {
        $i = $this->buscar($id);
        if ($i && !empty($i['imagen']) && is_file(__DIR__ . '/../../' . $i['imagen'])) {
            @unlink(__DIR__ . '/../../' . $i['imagen']);
        }
        return $this->store->delete($id);
    }

    /** Normaliza una lista de ids (del multiselect): positivos y únicos. */
    public static function idsEntrada(mixed $v): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$v), fn($n) => $n > 0)));
        sort($ids);
        return $ids;
    }
}

/* =========================================================
   Tareas
   ========================================================= */
class TareaRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('tareas');
    }

    public function delProyecto(int $proyectoId): array
    {
        $items = $this->store->where('proyecto_id', $proyectoId);
        $ordenEstado = array_flip(array_keys(Catalogo::estadosTarea()));
        $ordenPrio   = array_flip(array_reverse(array_keys(Catalogo::prioridades())));
        usort($items, function ($a, $b) use ($ordenEstado, $ordenPrio) {
            $e = ($ordenEstado[$a['estado']] ?? 99) <=> ($ordenEstado[$b['estado']] ?? 99);
            if ($e !== 0) return $e;
            return ($ordenPrio[$a['prioridad']] ?? 99) <=> ($ordenPrio[$b['prioridad']] ?? 99);
        });
        return $items;
    }

    public function todas(): array
    {
        return $this->store->all();
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    /**
     * Ids de los responsables de una tarea. Formato nuevo: 'asignados' (lista).
     * Las tareas viejas guardaban un solo 'asignado_id': se sigue leyendo.
     */
    public static function asignadosDe(array $t): array
    {
        if (isset($t['asignados']) && is_array($t['asignados'])) {
            return array_values(array_filter(array_map('intval', $t['asignados']), fn($n) => $n > 0));
        }
        $uno = (int)($t['asignado_id'] ?? 0);
        return $uno > 0 ? [$uno] : [];
    }

    /** ¿La tarea tiene a este miembro como responsable? */
    public static function tieneAsignado(array $t, int $miembroId): bool
    {
        return in_array($miembroId, self::asignadosDe($t), true);
    }

    /** Normaliza una lista de responsables del POST: ids únicos y positivos. */
    public static function asignadosEntrada(mixed $valor): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$valor), fn($n) => $n > 0)));
        return $ids;
    }

    /** Campos de responsable: guarda la lista y deja asignado_id = el primero. */
    public static function camposAsignado(array $datos): array
    {
        // Acepta 'asignados' (lista nueva) o 'asignado_id' (una sola, compat).
        $ids = isset($datos['asignados'])
            ? self::asignadosEntrada($datos['asignados'])
            : self::asignadosEntrada([$datos['asignado_id'] ?? 0]);
        return ['asignados' => $ids, 'asignado_id' => $ids[0] ?? 0];
    }

    /** Cambia un responsable por otro en una tarea (lo usa el intercambio). */
    public function reemplazarAsignado(int $tareaId, int $sale, int $entra): void
    {
        $t = $this->buscar($tareaId);
        if (!$t) return;
        $ids = self::asignadosDe($t);
        $ids = array_values(array_filter($ids, fn($x) => $x !== $sale));
        if ($entra > 0 && !in_array($entra, $ids, true)) $ids[] = $entra;
        $this->actualizar($tareaId, self::camposAsignado(['asignados' => $ids]));
    }

    public function crear(array $datos): array
    {
        return $this->store->insert([
            'proyecto_id' => (int)($datos['proyecto_id'] ?? 0),
            'titulo'      => trim($datos['titulo'] ?? ''),
            'descripcion' => trim($datos['descripcion'] ?? ''),
            'estado'      => $datos['estado'] ?? 'pendiente',
            'prioridad'   => $datos['prioridad'] ?? 'media',
            'fecha_inicio'=> ProyectoRepo::fecha($datos['fecha_inicio'] ?? ''),
            'fecha_limite'=> ProyectoRepo::fecha($datos['fecha_limite'] ?? ''),
            'dependencias'=> ($deps = self::dependenciasEntrada($datos)),
            'depende_de'  => $deps[0] ?? 0,   // compat con lecturas antiguas
            // Documentos de respaldo para quien la ejecute (los sube actions.php)
            'adjuntos'    => is_array($datos['adjuntos'] ?? null) ? array_values($datos['adjuntos']) : [],
            // De dónde salió: '' a mano, 'plan' importada, 'ia' del acta o el desglose, 'correo'
            'origen'      => isset(self::ORIGENES[$o = (string)($datos['origen'] ?? '')]) ? $o : '',
            // Quién la anotó: siempre quien tiene la sesión, nunca lo que llega por POST
            'creado_por'  => class_exists('Auth') ? (int)(Auth::usuario()['id'] ?? 0) : 0,
        ] + self::camposAsignado($datos));
    }

    /** Cómo llegó una tarea al tablero, cuando no la escribieron a mano. */
    public const ORIGENES = ['' => '', 'plan' => 'importada', 'ia' => 'con la IA', 'correo' => 'desde un correo', 'api' => 'desde Claude Code', 'propia' => 'tarea propia'];

    /**
     * Quién agregó la tarea y cuándo, listo para pintar. 'miembro' es null en
     * las tareas de antes de guardar el autor: de esas solo se sabe la fecha.
     */
    public static function agregadaPor(array $t, array $miembros): array
    {
        $m = $miembros[(int)($t['creado_por'] ?? 0)] ?? null;
        $ts = strtotime((string)($t['creado'] ?? '')) ?: 0;
        $conHora = strlen(trim((string)($t['creado'] ?? ''))) > 10;
        return [
            'miembro' => $m,
            'origen'  => (self::ORIGENES[(string)($t['origen'] ?? '')] ?? '')
                . (($t['origen'] ?? '') === 'propia' && ($t['actividad']['via'] ?? '') === 'api' ? ', desde Claude Code' : ''),
            'largo'   => $ts ? self::cuandoLargo($ts, $conHora) : '',
            'corto'   => $ts ? self::cuandoCorto($ts, $conHora) : '',
        ];
    }

    /** "miércoles 21 de octubre a las 4:34 pm" (con el año si no es este). */
    private static function cuandoLargo(int $ts, bool $conHora): string
    {
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $txt = $dias[(int)date('w', $ts)] . ' ' . (int)date('j', $ts) . ' de ' . $meses[(int)date('n', $ts) - 1];
        if (date('Y', $ts) !== date('Y')) $txt .= ' de ' . date('Y', $ts);
        return $conHora ? $txt . ' a las ' . date('g:i a', $ts) : $txt;
    }

    /** "hoy, 4:34 pm" · "ayer, 9:10 am" · "21 oct, 4:34 pm". */
    private static function cuandoCorto(int $ts, bool $conHora): string
    {
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $dia = match (date('Y-m-d', $ts)) {
            date('Y-m-d')                     => 'hoy',
            date('Y-m-d', strtotime('-1 day')) => 'ayer',
            default => (int)date('j', $ts) . ' ' . $meses[(int)date('n', $ts) - 1] . (date('Y', $ts) !== date('Y') ? ' ' . date('Y', $ts) : ''),
        };
        return $conHora ? $dia . ', ' . date('g:i a', $ts) : $dia;
    }

    /** Adjuntos de una tarea; las tareas anteriores a esto no traen el campo. */
    public static function adjuntosDe(array $t): array
    {
        return is_array($t['adjuntos'] ?? null) ? array_values($t['adjuntos']) : [];
    }

    /**
     * Estado temporal de una tarea segun su fecha de inicio:
     * 'programada' si empieza en el futuro, 'curso' si ya arranco, '' si no
     * tiene fecha de inicio. Sirve para marcarla en el tablero.
     */
    public static function arranque(array $t): string
    {
        $ini = $t['fecha_inicio'] ?? '';
        if ($ini === '') return '';
        return $ini > date('Y-m-d') ? 'programada' : 'curso';
    }

    /** Dias que faltan para que arranque (0 si ya arranco o no tiene fecha). */
    public static function diasParaArrancar(array $t): int
    {
        if (self::arranque($t) !== 'programada') return 0;
        $hoy = new DateTime('today');
        $ini = DateTime::createFromFormat('Y-m-d', $t['fecha_inicio']);
        return $ini ? max(0, (int)$hoy->diff($ini)->format('%r%a')) : 0;
    }

    /**
     * Dónde está una tarea ya completada: clave => [etiqueta, icono, corta].
     * Una observación nueva la devuelve a «Por hacer» y, al completarla otra
     * vez, arranca de nuevo en «Por subir».
     */
    public const ENTREGAS = [
        'por_subir'  => ['Por subir',              'Clock',          'Por subir'],
        'pruebas'    => ['En servidor de pruebas', 'ds-laboratorio', 'En pruebas'],
        'desplegado' => ['Desplegado',             'ds-publicar',    'Desplegado'],
    ];

    /**
     * La entrega de una tarea completada ('' si todavía no lo está): la que se
     * marcó a mano; si nadie la marcó, la de los despliegues (subida = pruebas).
     */
    public static function entregaDe(array $t): string
    {
        if (!in_array($t['estado'] ?? '', Catalogo::estadosFinales(), true)) return '';
        $e = (string)($t['entrega'] ?? '');
        if (isset(self::ENTREGAS[$e])) return $e;
        return (int)($t['deploy_id'] ?? 0) > 0 ? 'pruebas' : 'por_subir';
    }

    /**
     * De dónde viene el cambio cuando no lo hace una persona a mano: 'commit
     * a1b2c3d' (AutoEstado), 'intercambio'… Lo pone quien llama y lo deja vacío al terminar.
     */
    public static string $motivo = '';

    /**
     * Cada cambio de estado, responsables, fechas, prioridad o título queda en
     * 'historial' (quién y cuándo): es la trazabilidad de la ficha de la tarea.
     */
    public function actualizar(int $id, array $datos): bool
    {
        $antes = $this->store->find($id);
        if ($antes && ($cambios = self::cambiosHistoria($antes, $datos))) {
            $quien = class_exists('Auth') ? (int)(Auth::usuario()['id'] ?? 0) : 0;
            $h = is_array($antes['historial'] ?? null) ? $antes['historial'] : [];
            foreach ($cambios as $c) $h[] = $c + ['t' => date('Y-m-d H:i'), 'por' => $quien, 'motivo' => self::$motivo];
            $datos['historial'] = array_slice($h, -150);
        }
        return $this->store->update($id, $datos);
    }

    /** Quienes se sumaron para ayudar: id => ['por' => quién lo sumó, 'en' => cuándo, 'nota' => para qué] */
    public static function colaboradoresDe(array $t): array
    {
        $out = [];
        foreach ((array)($t['colaboradores'] ?? []) as $mid => $c) {
            $out[(int)$mid] = ['por' => (int)($c['por'] ?? 0), 'en' => (string)($c['en'] ?? ''), 'nota' => (string)($c['nota'] ?? '')];
        }
        return $out;
    }

    /**
     * Quien tiene la tarea suma a alguien que le ayuda (o que ya le ayudó): queda
     * como responsable más y marcado como colaborador, con para qué. Nada más.
     */
    public function agregarColaborador(int $id, int $mid, int $quien, string $nota = '', int $deEquipo = 0): bool
    {
        $t = $this->buscar($id);
        if (!$t || $mid <= 0 || self::tieneAsignado($t, $mid)) return false;
        $col = (array)($t['colaboradores'] ?? []);
        $col[(string)$mid] = ['por' => $quien, 'en' => date('Y-m-d H:i'), 'nota' => mb_substr(trim($nota), 0, 500)] + ($deEquipo > 0 ? ['equipo' => $deEquipo] : []);
        // Ayuda de otro equipo: la tarea sale también en el tablero de ese proyecto
        $extra = [];
        if ($deEquipo > 0 && $deEquipo !== (int)$t['proyecto_id']) {
            $extra['compartida_con'] = array_values(array_unique(array_merge(self::compartidaCon($t), [$deEquipo])));
        }
        self::$motivo = 'colaborador';   // en la historia: «X sumó a Y como colaborador»
        $ok = $this->actualizar($id, self::camposAsignado(['asignados' => array_merge(self::asignadosDe($t), [$mid])]) + ['colaboradores' => $col] + $extra);
        self::$motivo = '';
        return $ok;
    }

    /**
     * Los otros proyectos en cuyo tablero sale también la tarea: los equipos de
     * quienes se sumaron a ayudar desde otro proyecto. La tarea sigue siendo de
     * su proyecto (avance, métricas e informes la cuentan solo ahí).
     */
    public static function compartidaCon(array $t): array
    {
        $propio = (int)($t['proyecto_id'] ?? 0);
        return array_values(array_unique(array_filter(array_map('intval', (array)($t['compartida_con'] ?? [])), fn($p) => $p > 0 && $p !== $propio)));
    }

    /** Las tareas de otros proyectos que salen también en el tablero de $proyectoId. */
    public function compartidasCon(int $proyectoId): array
    {
        return array_values(array_filter($this->todas(), fn($t) => in_array($proyectoId, self::compartidaCon($t), true)));
    }

    /** Lo que cambió de verdad entre la tarea y lo que se va a guardar */
    private static function cambiosHistoria(array $antes, array $datos): array
    {
        $out = [];
        foreach (['estado', 'prioridad', 'titulo'] as $k) {
            if (array_key_exists($k, $datos) && (string)$datos[$k] !== (string)($antes[$k] ?? '')) {
                $out[] = ['tipo' => $k, 'de' => (string)($antes[$k] ?? ''), 'a' => (string)$datos[$k]];
            }
        }
        // La entrega solo cuando alguien la marca (al reabrir se limpia sola y eso ya lo dice el estado)
        if (isset(self::ENTREGAS[(string)($datos['entrega'] ?? '')]) && (string)$datos['entrega'] !== self::entregaDe($antes)) {
            $out[] = ['tipo' => 'entrega', 'de' => self::entregaDe($antes), 'a' => (string)$datos['entrega']];
        }
        if (array_key_exists('asignados', $datos)) {
            $de = self::asignadosDe($antes);
            $a = array_values(array_filter(array_map('intval', (array)$datos['asignados'])));
            $x = $de; sort($x);
            $y = $a; sort($y);
            if ($x !== $y) $out[] = ['tipo' => 'asignados', 'de' => $de, 'a' => $a];
        }
        $fechasAntes = [(string)($antes['fecha_inicio'] ?? ''), (string)($antes['fecha_limite'] ?? '')];
        $fechas = [array_key_exists('fecha_inicio', $datos) ? (string)$datos['fecha_inicio'] : $fechasAntes[0],
                   array_key_exists('fecha_limite', $datos) ? (string)$datos['fecha_limite'] : $fechasAntes[1]];
        if ($fechas !== $fechasAntes) $out[] = ['tipo' => 'fechas', 'de' => $fechasAntes, 'a' => $fechas];
        return $out;
    }

    public function eliminar(int $id): bool
    {
        return $this->store->delete($id);
    }

    /** Conteo por estado para un proyecto: ['pendiente'=>2, ...] */
    public function resumen(int $proyectoId): array
    {
        $r = array_fill_keys(array_keys(Catalogo::estadosTarea()), 0);
        foreach ($this->store->where('proyecto_id', $proyectoId) as $t) {
            $estado = $t['estado'] ?? array_key_first($r);
            $r[$estado] = ($r[$estado] ?? 0) + 1;
        }
        return $r;
    }

    /** Tareas con observaciones pendientes (memo, gate de calidad). */
    private ?array $tareasObservadas = null;
    private function tareasObservadas(): array
    {
        if ($this->tareasObservadas === null) {
            $this->tareasObservadas = (new ObservacionRepo())->tareasConPendientes();
        }
        return $this->tareasObservadas;
    }

    /**
     * Tareas realmente completadas: en estado final Y sin observaciones
     * pendientes. Una tarea marcada "hecha" con una observación abierta
     * de un analista/programador NO cuenta como terminada (control de calidad).
     */
    public function completadas(int $proyectoId): int
    {
        $finales = Catalogo::estadosFinales();
        $observadas = $this->tareasObservadas();
        $n = 0;
        foreach ($this->store->where('proyecto_id', $proyectoId) as $t) {
            if (in_array($t['estado'] ?? '', $finales, true) && empty($observadas[(int)$t['id']])) {
                $n++;
            }
        }
        return $n;
    }

    /** Porcentaje de avance (tareas en estados finales / total). */
    public function avance(int $proyectoId): int
    {
        $total = array_sum($this->resumen($proyectoId));
        return $total === 0 ? 0 : (int)round($this->completadas($proyectoId) * 100 / $total);
    }

    /**
     * Ids de las tareas de las que depende (pueden ser VARIAS). Compatible con
     * el campo antiguo 'depende_de' (una sola): si no hay 'dependencias', se usa.
     */
    public static function dependenciasDe(array $t): array
    {
        $deps = $t['dependencias'] ?? null;
        if (is_array($deps)) {
            return array_values(array_unique(array_filter(array_map('intval', $deps), fn($x) => $x > 0)));
        }
        $uno = (int)($t['depende_de'] ?? 0);
        return $uno > 0 ? [$uno] : [];
    }

    /** Normaliza la lista de dependencias que llega de un formulario/JSON. */
    public static function dependenciasEntrada(array $datos): array
    {
        $raw = $datos['dependencias'] ?? $datos['depende_de'] ?? [];
        if (!is_array($raw)) $raw = ($raw === '' || $raw === null) ? [] : [$raw];
        return array_values(array_unique(array_filter(array_map('intval', $raw), fn($x) => $x > 0)));
    }

    /** Compatibilidad: una sola dependencia (usado por el importador). */
    public function dependenciaValida(int $tareaId, int $dependeDe, int $proyectoId): int
    {
        return $this->dependenciasValidas($tareaId, [$dependeDe], $proyectoId)[0] ?? 0;
    }

    /**
     * Valida una lista de dependencias: cada una debe existir, no ser la propia
     * tarea y no formar un ciclo. Devuelve las válidas, únicas.
     *
     * La dependencia PUEDE ser de otro equipo (proyecto): así una tarea espera a
     * la de otro equipo. El $proyectoId ya no filtra —se conserva por compat de
     * firma—; el anti-ciclo sigue funcionando porque sube por la cadena de
     * dependencias buscando cada tarea por id, cruce o no de equipos.
     */
    public function dependenciasValidas(int $tareaId, array $deps, int $proyectoId = 0): array
    {
        $ok = [];
        foreach (array_values(array_unique(array_map('intval', $deps))) as $d) {
            if ($d <= 0 || $d === $tareaId) continue;
            $dep = $this->buscar($d);
            if (!$dep) continue;   // la tarea de la que depende ya no existe
            // Anti-ciclo: ¿$tareaId es alcanzable subiendo por las dependencias
            // de $d? Si sí, agregarla cerraría un ciclo.
            $pila = self::dependenciasDe($dep);
            $visto = [];
            $ciclo = false;
            $saltos = 0;
            while ($pila && $saltos++ < 1000) {
                $cur = (int)array_pop($pila);
                if ($cur === $tareaId) { $ciclo = true; break; }
                if (isset($visto[$cur])) continue;
                $visto[$cur] = true;
                $ct = $this->buscar($cur);
                if ($ct) foreach (self::dependenciasDe($ct) as $p) $pila[] = $p;
            }
            if (!$ciclo) $ok[] = $d;
        }
        return array_values(array_unique($ok));
    }

    /**
     * Nivel de cada tarea segun su cadena de dependencias (0 = sin
     * dependencias). Con varias, manda la más profunda. Para la vista de flujo.
     */
    public function niveles(array $tareas): array
    {
        $porId = [];
        foreach ($tareas as $t) {
            $porId[(int)$t['id']] = $t;
        }
        $memo = [];
        $nivel = function (int $id) use (&$nivel, &$memo, $porId): int {
            if (isset($memo[$id])) return $memo[$id];
            $memo[$id] = 0;   // corta ciclos accidentales
            $max = -1;
            foreach (self::dependenciasDe($porId[$id] ?? []) as $dep) {
                if (isset($porId[$dep])) $max = max($max, $nivel($dep));
            }
            return $memo[$id] = $max < 0 ? 0 : $max + 1;
        };
        $out = [];
        foreach ($porId as $id => $t) {
            $out[$id] = $nivel($id);
        }
        return $out;
    }
}

/* =========================================================
   Observaciones - capa de revision (analistas / programadores).
   Cada observacion pertenece a un proyecto y opcionalmente a una
   tarea (0 = general de la entrega). Tiene estado pendiente/resuelta
   y puede llevar adjuntos (imagenes, PDF, Word).
   ========================================================= */
class ObservacionRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('observaciones');
    }

    /** Observaciones de un proyecto: pendientes primero, luego por fecha desc. */
    public function delProyecto(int $proyectoId): array
    {
        $items = $this->store->where('proyecto_id', $proyectoId);
        usort($items, function ($a, $b) {
            $pa = ($a['estado'] ?? 'pendiente') === 'pendiente' ? 0 : 1;
            $pb = ($b['estado'] ?? 'pendiente') === 'pendiente' ? 0 : 1;
            if ($pa !== $pb) return $pa <=> $pb;
            return strcmp($b['creado'] ?? '', $a['creado'] ?? '');
        });
        return $items;
    }

    /**
     * El proyecto en hilos: cada observación que abre uno, con sus respuestas
     * colgando en 'respuestas' y en orden de llegada (la conversación se lee
     * de arriba abajo, al revés que la lista, que enseña lo último primero).
     *
     * Una respuesta cuyo padre ya no existe se trata como si abriera hilo, para
     * que no desaparezca al borrar la de arriba.
     */
    public function hilosDelProyecto(int $proyectoId): array
    {
        $items = $this->delProyecto($proyectoId);
        $existe = [];
        foreach ($items as $o) $existe[(int)$o['id']] = true;

        $respuestas = [];
        foreach ($items as $o) {
            $padre = (int)($o['padre_id'] ?? 0);
            if ($padre && isset($existe[$padre])) $respuestas[$padre][] = $o;
        }
        foreach ($respuestas as &$lista) {
            usort($lista, fn($a, $b) => strcmp($a['creado'] ?? '', $b['creado'] ?? ''));
        }
        unset($lista);

        $hilos = [];
        foreach ($items as $o) {
            $padre = (int)($o['padre_id'] ?? 0);
            if ($padre && isset($existe[$padre])) continue;      // ya cuelga de otra
            $o['respuestas'] = $respuestas[(int)$o['id']] ?? [];
            $hilos[] = $o;
        }
        return $hilos;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $datos): array
    {
        // 'nota' (revisión/QA normal), 'recordatorio' (aviso de dependencia) o 'impedimento'
        // (lo que frena una tarea, anotado desde su ficha; 'depende_de': el otro equipo, si es de otro).
        $tipo = $datos['tipo'] ?? 'nota';
        if (!in_array($tipo, ['nota', 'recordatorio', 'impedimento'], true)) $tipo = 'nota';
        return $this->store->insert([
            'proyecto_id' => (int)($datos['proyecto_id'] ?? 0),
            'tarea_id'    => (int)($datos['tarea_id'] ?? 0),
            'reunion_id'  => (int)($datos['reunion_id'] ?? 0),
            // 'autor_id' es A QUIÉN va dirigida la observación (así se venía
            // usando el selector). Quien la escribe se guarda aparte y solo:
            // sale del usuario en sesión, no se elige.
            'autor_id'    => (int)($datos['autor_id'] ?? 0),
            // 'para': todas las personas a las que va dirigida. 'autor_id' es
            // la primera y solo se usa para el avatar y el color de la tarjeta.
            'para'        => self::destinatariosEntrada($datos['para'] ?? []),
            'creado_por'  => (int)($datos['creado_por'] ?? 0),
            // Respuesta a otra observación: 0 = es la que abre el hilo.
            'padre_id'    => (int)($datos['padre_id'] ?? 0),
            'equipo'      => (string)($datos['equipo'] ?? ''),
            'texto'       => trim($datos['texto'] ?? ''),
            'estado'      => 'pendiente',
            // A quién va dirigida: ids de miembros. Vacío = a todo el equipo.
            'destinatarios' => self::destinatariosEntrada($datos['destinatarios'] ?? []),
            'tipo'        => $tipo,
            'depende_de'  => mb_substr(trim((string)($datos['depende_de'] ?? '')), 0, 80),
            'adjuntos'    => array_values($datos['adjuntos'] ?? []),
        ]);
    }

    /** Ids de los destinatarios de una observación (lista limpia, puede ir vacía). */
    public static function destinatariosDe(array $o): array
    {
        return self::destinatariosEntrada($o['destinatarios'] ?? []);
    }

    /** Normaliza una lista de destinatarios: ids únicos y positivos. */
    public static function destinatariosEntrada(mixed $valor): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array)$valor), fn($n) => $n > 0)));
    }

    public function actualizar(int $id, array $cambios): bool
    {
        return $this->store->update($id, $cambios);
    }

    /** Elimina la observacion y sus archivos adjuntos. */
    public function eliminar(int $id): bool
    {
        $o = $this->buscar($id);
        if ($o) {
            foreach ($o['adjuntos'] ?? [] as $a) {
                $ruta = __DIR__ . '/../../' . ($a['ruta'] ?? '');
                if (!empty($a['ruta']) && file_exists($ruta)) @unlink($ruta);
            }
        }
        return $this->store->delete($id);
    }

    /** Set [tarea_id => true] de tareas (cualquier proyecto) con >=1 observacion pendiente. */
    public function tareasConPendientes(): array
    {
        $set = [];
        foreach ($this->store->all() as $o) {
            if (($o['estado'] ?? '') === 'pendiente' && (int)($o['tarea_id'] ?? 0) > 0) {
                $set[(int)$o['tarea_id']] = true;
            }
        }
        return $set;
    }

    /** Conteo de observaciones pendientes por tarea dentro de un proyecto. */
    public function pendientesPorTarea(int $proyectoId): array
    {
        $out = [];
        foreach ($this->store->where('proyecto_id', $proyectoId) as $o) {
            if (($o['estado'] ?? '') === 'pendiente' && (int)($o['tarea_id'] ?? 0) > 0) {
                $tid = (int)$o['tarea_id'];
                $out[$tid] = ($out[$tid] ?? 0) + 1;
            }
        }
        return $out;
    }

    /**
     * Resumen para metricas: totales y desglose pendientes/resueltas,
     * generales, y por equipo del autor.
     */
    public function resumen(int $proyectoId): array
    {
        $r = ['total' => 0, 'pendientes' => 0, 'resueltas' => 0, 'generales' => 0, 'porEquipo' => []];
        foreach ($this->store->where('proyecto_id', $proyectoId) as $o) {
            $r['total']++;
            $pend = ($o['estado'] ?? '') === 'pendiente';
            $r[$pend ? 'pendientes' : 'resueltas']++;
            if ((int)($o['tarea_id'] ?? 0) === 0) $r['generales']++;
            $eq = $o['equipo'] ?? '';
            if (!isset($r['porEquipo'][$eq])) $r['porEquipo'][$eq] = ['pendientes' => 0, 'resueltas' => 0];
            $r['porEquipo'][$eq][$pend ? 'pendientes' : 'resueltas']++;
        }
        return $r;
    }
}

/* =========================================================
   Intercambios de tareas.
   Alguien propone cambiar su tarea por la de otra persona (por salud,
   carga de trabajo, dependencias...). Hasta que la otra parte acepta no
   se toca nada: al aceptar se cruzan los asignados de ambas tareas.
   ========================================================= */
class IntercambioRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('intercambios');
    }

    /** Intercambios de un proyecto: pendientes primero, luego por fecha desc. */
    public function delProyecto(int $proyectoId): array
    {
        $items = $this->store->where('proyecto_id', $proyectoId);
        usort($items, function ($a, $b) {
            $pa = ($a['estado'] ?? '') === 'pendiente' ? 0 : 1;
            $pb = ($b['estado'] ?? '') === 'pendiente' ? 0 : 1;
            if ($pa !== $pb) return $pa <=> $pb;
            return strcmp($b['creado'] ?? '', $a['creado'] ?? '');
        });
        return $items;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $datos): array
    {
        return $this->store->insert([
            'proyecto_id' => (int)($datos['proyecto_id'] ?? 0),
            'de_id'       => (int)($datos['de_id'] ?? 0),
            'para_id'     => (int)($datos['para_id'] ?? 0),
            'tarea_de'    => (int)($datos['tarea_de'] ?? 0),
            'tarea_para'  => (int)($datos['tarea_para'] ?? 0),
            'motivo'      => (string)($datos['motivo'] ?? 'otro'),
            'nota'        => trim($datos['nota'] ?? ''),
            'estado'      => 'pendiente',
            'respuesta'   => '',
            'resuelto_en' => '',
        ]);
    }

    public function actualizar(int $id, array $cambios): bool
    {
        return $this->store->update($id, $cambios);
    }

    /** ¿Alguna de estas dos tareas ya está en una propuesta pendiente? */
    public function tareaComprometida(int $tareaA, int $tareaB): bool
    {
        foreach ($this->store->all() as $x) {
            if (($x['estado'] ?? '') !== 'pendiente') continue;
            $ids = [(int)$x['tarea_de'], (int)$x['tarea_para']];
            if (in_array($tareaA, $ids, true) || in_array($tareaB, $ids, true)) {
                return true;
            }
        }
        return false;
    }

    /** Propuestas pendientes dirigidas a una persona. */
    public function pendientesPara(int $miembroId): array
    {
        return array_values(array_filter(
            $this->store->all(),
            fn($x) => ($x['estado'] ?? '') === 'pendiente' && (int)$x['para_id'] === $miembroId
        ));
    }

    /** Conteo por estado de un proyecto. */
    public function resumen(int $proyectoId): array
    {
        $r = ['pendiente' => 0, 'aceptado' => 0, 'rechazado' => 0, 'cancelado' => 0];
        foreach ($this->store->where('proyecto_id', $proyectoId) as $x) {
            $e = $x['estado'] ?? 'pendiente';
            $r[$e] = ($r[$e] ?? 0) + 1;
        }
        return $r;
    }
}

/* =========================================================
   Reuniones - videollamadas de Zoom vinculadas a un proyecto.
   ========================================================= */
/* =========================================================
   Reuniones fijas (las "dailies")

   El horario que cada equipo ya tiene: "todos los dias a las 9". No son
   reuniones de verdad (no crean nada en Zoom ni en el calendario, no se
   invita a nadie): son el cuadro de horarios, para saber a que hora le toca
   a cada quien. Las escribe su Scrum Master desde el propio horario.

   Se guardan aparte del proyecto a proposito: un equipo tiene VARIAS fijas
   (la daily, el refinamiento, la retro), asi que no cabian en un campo del
   proyecto.
   ========================================================= */
class ReunionFijaRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('reuniones_fijas');
    }

    /** Todas, de la mas temprana a la mas tardia: es un horario. */
    public function todas(): array
    {
        $items = $this->store->all();
        usort($items, fn($a, $b) => strcmp($a['hora'] ?? '', $b['hora'] ?? '')
            ?: strcmp($a['titulo'] ?? '', $b['titulo'] ?? ''));
        return $items;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $datos): array
    {
        return $this->store->insert(self::campos($datos) + ['creador_id' => (int)($datos['creador_id'] ?? 0)]);
    }

    public function actualizar(int $id, array $datos): bool
    {
        return $this->store->update($id, self::campos($datos));
    }

    public function eliminar(int $id): bool
    {
        return $this->store->delete($id);
    }

    /** Campos saneados. El titulo por defecto es el caso normal: la daily. */
    private static function campos(array $d): array
    {
        return [
            'proyecto_id' => max(0, (int)($d['proyecto_id'] ?? 0)),
            'titulo'      => trim($d['titulo'] ?? '') !== '' ? mb_substr(trim($d['titulo']), 0, 60) : 'Daily',
            'hora'        => ProyectoRepo::hora($d['hora'] ?? ''),
            'dias'        => Reuniones::diasValidos($d['dias'] ?? []) ?: [1, 2, 3, 4, 5],
        ];
    }

    /** Dias de una fija (nunca vacio: sin dias, un horario no dice nada). */
    public static function diasDe(array $r): array
    {
        return Reuniones::diasValidos($r['dias'] ?? []) ?: [1, 2, 3, 4, 5];
    }
}

class ReunionRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('reuniones');
    }

    /** Todas, de todos los proyectos (para ver si Zoom ya está ocupado a una hora) */
    public function todas(): array
    {
        return $this->store->all();
    }

    /** Reuniones de un proyecto, de la más reciente a la más antigua. */
    public function delProyecto(int $proyectoId): array
    {
        $items = $this->store->where('proyecto_id', $proyectoId);
        usort($items, fn($a, $b) => strcmp($b['inicio'] ?? '', $a['inicio'] ?? ''));
        return $items;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    public function crear(array $datos): array
    {
        return $this->store->insert([
            'proyecto_id' => (int)($datos['proyecto_id'] ?? 0),
            'plataforma'  => in_array($datos['plataforma'] ?? '', ['zoom', 'meet', 'enlace'], true) ? $datos['plataforma'] : 'zoom',
            'zoom_id'     => (string)($datos['zoom_id'] ?? ''),
            // La cuenta (licencia) de Zoom en la que se creó (Zoom::cuentas); '' = la principal
            'zoom_cuenta' => preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($datos['zoom_cuenta'] ?? ''))),
            'gcal_event'  => (string)($datos['gcal_event'] ?? ''),
            'creador_id'  => (int)($datos['creador_id'] ?? 0),
            'topic'       => trim($datos['topic'] ?? ''),
            'inicio'      => (string)($datos['inicio'] ?? ''),
            'duracion'    => (int)($datos['duracion'] ?? 60),
            'join_url'    => (string)($datos['join_url'] ?? ''),
            'start_url'   => (string)($datos['start_url'] ?? ''),
            'password'    => (string)($datos['password'] ?? ''),
            'invitados'   => array_values(array_map('intval', $datos['invitados'] ?? [])),
            // Repeticion semanal: dias en ISO (1=lunes) y fecha final inclusive.
            'recurrente'  => !empty($datos['recurrente']),
            'dias'        => Reuniones::diasValidos($datos['dias'] ?? []),
            'hasta'       => (string)($datos['hasta'] ?? ''),
            // Copias del evento en el calendario de cada invitado: idMiembro => idEvento
            'gcal_copias' => (array)($datos['gcal_copias'] ?? []),
            'grabaciones' => [],
        ]);
    }

    public function actualizar(int $id, array $cambios): bool
    {
        return $this->store->update($id, $cambios);
    }

    public function eliminar(int $id): bool
    {
        return $this->store->delete($id);
    }

    /** Opciones para selects: id => "topic (fecha)". */
    public function opciones(int $proyectoId): array
    {
        $out = [];
        foreach ($this->delProyecto($proyectoId) as $r) {
            $out[(int)$r['id']] = mb_strimwidth($r['topic'], 0, 40, '…') . ' · ' . ($r['inicio'] ?? '');
        }
        return $out;
    }
}

/* =========================================================
   Deploys: "los cambios ya están en el servidor de pruebas".

   El equipo terminaba tareas y el Product Owner no tenía forma de saber
   cuándo podía ir a probarlas: preguntaba por chat. Aquí quien sube los
   cambios pulsa UN botón y queda registrada la fecha y la hora.

   Al registrarse, el deploy se lleva consigo todas las tareas del proyecto
   que ya estaban completadas y que ningún deploy anterior había subido. Por
   eso no hace falta una columna nueva en el tablero: una tarea completada
   anoche entra sola en el deploy de mañana por la mañana.
   ========================================================= */
class DeployRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('deploys');
    }

    /** Todos, del más reciente al más antiguo. */
    public function todos(): array
    {
        $items = $this->store->all();
        usort($items, fn($a, $b) => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));
        return $items;
    }

    /** Los que tocaron un proyecto, del más reciente al más antiguo. */
    public function delProyecto(int $proyectoId): array
    {
        return array_values(array_filter(
            $this->todos(),
            fn($d) => in_array($proyectoId, self::proyectosDe($d), true)
        ));
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    /** El último deploy de un proyecto (null si nunca se ha subido nada). */
    public function ultimo(int $proyectoId): ?array
    {
        return $this->delProyecto($proyectoId)[0] ?? null;
    }

    /** El último deploy de cada proyecto: [proyecto_id => deploy]. */
    public function ultimoPorProyecto(): array
    {
        $out = [];
        foreach ($this->todos() as $d) {   // ya vienen del más nuevo al más viejo
            foreach (self::proyectosDe($d) as $pid) {
                if (!isset($out[$pid])) $out[$pid] = $d;
            }
        }
        return $out;
    }

    /**
     * Registra un deploy. 'fecha' es la de AHORA: el encargado solo pulsa el
     * botón, no escribe la hora (era el punto de todo esto).
     */
    public function crear(array $datos): array
    {
        return $this->store->insert([
            // Una subida puede tocar varios proyectos a la vez: es un solo
            // despliegue del servidor, no uno por tablero.
            'proyectos'   => array_values(array_unique(array_filter(array_map('intval', (array)($datos['proyectos'] ?? []))))),
            'autor_id'    => (int)($datos['autor_id'] ?? 0),
            // La de ahora; la de un deploy de GitLab (lib/deploys/Cronograma.php), la hora en que terminó
            'fecha'       => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', (string)($datos['fecha'] ?? '')) ? (string)$datos['fecha'] : date('Y-m-d H:i'),
            'entorno'     => trim($datos['entorno'] ?? ''),
            'nota'        => trim($datos['nota'] ?? ''),
            'tareas'      => array_values(array_map('intval', (array)($datos['tareas'] ?? []))),
            // 'manual' (alguien pulsó «Registrar deploy»), 'gitlab' (un deploy de GitLab, lib/deploys/Cronograma.php)
            // o 'cronograma' (las subidas de la hora fija de antes)
            'origen'      => in_array($datos['origen'] ?? '', ['gitlab', 'cronograma'], true) ? (string)$datos['origen'] : 'manual',
            // Los pipelines de GitLab que se llevó (ids de la colección deploy_builds)
            'builds'      => array_values(array_map('intval', (array)($datos['builds'] ?? []))),
        ]);
    }

    /** Cambia campos de un registro (p. ej. los builds que se llevó una subida a mano). */
    public function actualizar(int $id, array $datos): bool
    {
        return $this->store->update($id, $datos);
    }

    public function eliminar(int $id): bool
    {
        return $this->store->delete($id);
    }

    /** Tareas que ese deploy subió (ids). */
    public static function tareasDe(array $d): array
    {
        return array_values(array_map('intval', (array)($d['tareas'] ?? [])));
    }

    /**
     * Proyectos que tocó (ids). Los primeros registros guardaban un solo
     * 'proyecto_id'; se siguen leyendo para no perderlos.
     */
    public static function proyectosDe(array $d): array
    {
        $ids = array_values(array_filter(array_map('intval', (array)($d['proyectos'] ?? []))));
        if (!$ids && (int)($d['proyecto_id'] ?? 0) > 0) {
            $ids = [(int)$d['proyecto_id']];
        }
        return $ids;
    }

    /**
     * "hace 5 min", "hace 3 h", "ayer 19:40"... El PO mira esto de un vistazo
     * para saber si lo que va a probar es de hoy o de la semana pasada.
     */
    public static function haceCuanto(string $fecha): string
    {
        $ts = strtotime($fecha);
        if (!$ts) return '';
        $seg = time() - $ts;
        return match (true) {
            $seg < 60      => 'hace un momento',
            $seg < 3600    => 'hace ' . (int)($seg / 60) . ' min',
            $seg < 86400   => 'hace ' . (int)($seg / 3600) . ' h',
            $seg < 172800  => 'ayer ' . date('H:i', $ts),
            $seg < 604800  => 'hace ' . (int)($seg / 86400) . ' días',
            default        => date('d/m/Y', $ts),
        };
    }
}

/* =========================================================
   Videos › grabaciones por aparte.

   Lo que no salió de una reunión del panel (una capacitación, una reunión
   con el cliente por otro lado…) también va a Videos: el administrador pega
   su LINK, con el tema y el proyecto o los proyectos si aplica (Equipo Alpha,
   SIAU-AGRARIA…; ninguno = «No aplica»). No se suben videos ni MP4:
   solo el enlace. YouTube y Drive se ven dentro del panel; Zoom, OneDrive o
   cualquier otro se abren en otra pestaña.
   ========================================================= */
class VideoExternoRepo
{
    private JsonStore $store;

    public function __construct()
    {
        $this->store = new JsonStore('videos_externos');
    }

    /** De la más nueva a la más vieja (por la fecha de la grabación). */
    public function todos(): array
    {
        $l = $this->store->all();
        usort($l, fn($a, $b) => strcmp((string)($b['fecha'] ?? '') . (string)($b['creado'] ?? ''), (string)($a['fecha'] ?? '') . (string)($a['creado'] ?? '')));
        return $l;
    }

    public function buscar(int $id): ?array
    {
        return $this->store->find($id);
    }

    /** Valida y guarda ($id = 0: nueva). Devuelve la grabación o el motivo del error. */
    public function guardar(int $id, array $d, int $autor): array|string
    {
        $tema = trim((string)preg_replace('/\s+/u', ' ', (string)($d['tema'] ?? '')));
        if ($tema === '') return 'Ponle el tema a la grabación.';
        $enlace = trim((string)($d['enlace'] ?? ''));
        if ($enlace !== '' && !preg_match('~^https?://~i', $enlace)) $enlace = 'https://' . $enlace;
        if ($enlace === '' || !filter_var($enlace, FILTER_VALIDATE_URL) || !preg_match('~^https?://[^\s<>"]+$~i', $enlace)) {
            return 'Pega el link de la grabación (empieza con https://).';
        }
        // Uno o varios proyectos (los que existen); ninguno = «No aplica»
        $existen = array_flip(array_map(fn($p) => (int)$p['id'], (new ProyectoRepo())->todos()));
        $proys = array_slice(array_values(array_filter(self::proyectosDe(['proyectos' => $d['proyectos'] ?? []]), fn($n) => isset($existen[$n]))), 0, 30);
        $datos = [
            'tema'      => mb_substr($tema, 0, 160),
            'enlace'    => mb_substr($enlace, 0, 800),
            'proyectos' => $proys,
            'fecha'     => ProyectoRepo::fecha($d['fecha'] ?? '') ?: date('Y-m-d'),
        ];
        if ($id) {
            if (!$this->store->find($id)) return 'Esa grabación ya no existe.';
            $this->store->update($id, $datos + ['editado_por' => $autor, 'editado' => date('Y-m-d H:i')]);
            return $this->store->find($id) ?? $datos;
        }
        return $this->store->insert($datos + ['creado_por' => $autor, 'creado' => date('Y-m-d H:i')]);
    }

    public function quitar(int $id): ?array
    {
        $x = $this->store->find($id);
        if ($x) $this->store->delete($id);
        return $x;
    }

    /** Los ids de proyecto de una ([] = no es de ninguno: «No aplica»). */
    public static function proyectosDe(array $x): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array)($x['proyectos'] ?? [])), fn($n) => $n > 0)));
    }

    /**
     * A quién avisar de una («Avisar» en Videos): los integrantes de sus
     * proyectos, con su PO (y el de relevo) y su Scrum Master. Si no es de
     * ningún proyecto (o uno no tiene lista de equipo), todo el equipo. Sin los
     * supervisores, que no entran a Videos.
     */
    public static function destinatarios(array $x): array
    {
        $gente = [];
        foreach ((new MiembroRepo())->todos() as $m) {
            $sup = MiembroRepo::tieneAcceso($m, 'supervisor') && !MiembroRepo::tieneAcceso($m, 'admin') && !MiembroRepo::tieneAcceso($m, 'scrum');
            if (!$sup) $gente[(int)$m['id']] = true;
        }
        $ids = self::proyectosDe($x);
        $out = [];
        $alguno = false;
        foreach ($ids ? (new ProyectoRepo())->todos() : [] as $p) {
            if (!in_array((int)$p['id'], $ids, true)) continue;
            $alguno = true;
            $eq = ProyectoRepo::miembrosDe($p);
            if ($eq === null) return array_keys($gente);   // proyecto abierto a todo el equipo
            foreach (array_merge($eq, [ProyectoRepo::poDe($p), (int)($p['po_relevo'] ?? 0), ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p)]) as $mid) {
                if (isset($gente[(int)$mid])) $out[(int)$mid] = true;
            }
        }
        return $alguno ? array_keys($out) : array_keys($gente);
    }

    /** Deja anotado el último aviso: cuándo, quién y a cuántos. */
    public function marcarAvisado(int $id, int $autor, int $n): void
    {
        $this->store->update($id, ['avisado' => date('Y-m-d H:i'), 'avisado_por' => $autor, 'avisados' => $n]);
    }

    /**
     * Una que se cargue sin link (sembrada a mano) queda solo para el
     * administrador, con «Falta el link», hasta que se lo pongan.
     */
    public static function tieneEnlace(array $x): bool
    {
        return preg_match('~^https?://~i', trim((string)($x['enlace'] ?? ''))) === 1;
    }

    /**
     * Cómo se ve el link: ['fuente' => 'youtube'|'drive'|'zoom'|'onedrive'|'otro',
     * 'nombre' => 'YouTube'…, 'insertar' => url del reproductor ('' si no se
     * deja meter en el panel), 'miniatura' => url ('' si no hay)].
     */
    public static function fuente(string $enlace): array
    {
        $enlace = trim($enlace);
        $host = strtolower((string)preg_replace('/^(www|m)\./i', '', (string)parse_url($enlace, PHP_URL_HOST)));
        $ruta = (string)parse_url($enlace, PHP_URL_PATH);
        parse_str((string)parse_url($enlace, PHP_URL_QUERY), $q);
        $yt = '';
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            $yt = is_string($q['v'] ?? null) ? (string)$q['v'] : '';
            if ($yt === '' && preg_match('~^/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{11})~', $ruta, $m)) $yt = $m[1];
        } elseif ($host === 'youtu.be') {
            $yt = explode('/', ltrim($ruta, '/'))[0] ?? '';
        }
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $yt)) {
            return ['fuente' => 'youtube', 'nombre' => 'YouTube',
                'insertar' => 'https://www.youtube-nocookie.com/embed/' . $yt . '?rel=0&modestbranding=1&playsinline=1',
                'miniatura' => 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg'];
        }
        if (in_array($host, ['drive.google.com', 'docs.google.com'], true)) {
            $dr = preg_match('~/file/d/([A-Za-z0-9_-]{20,})~', $ruta, $m) ? $m[1]
                : (is_string($q['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{20,}$/', (string)$q['id']) ? (string)$q['id'] : '');
            if ($dr !== '') {
                return ['fuente' => 'drive', 'nombre' => 'Drive',
                    'insertar' => 'https://drive.google.com/file/d/' . $dr . '/preview',
                    'miniatura' => 'https://drive.google.com/thumbnail?id=' . $dr . '&sz=w640'];
            }
            return ['fuente' => 'otro', 'nombre' => 'Drive', 'insertar' => '', 'miniatura' => ''];
        }
        if ($host === 'zoom.us' || str_ends_with($host, '.zoom.us')) return ['fuente' => 'zoom', 'nombre' => 'Zoom', 'insertar' => '', 'miniatura' => ''];
        if (in_array($host, ['1drv.ms', 'onedrive.live.com'], true) || str_ends_with($host, '.sharepoint.com')) {
            return ['fuente' => 'onedrive', 'nombre' => 'OneDrive', 'insertar' => '', 'miniatura' => ''];
        }
        return ['fuente' => 'otro', 'nombre' => 'Enlace', 'insertar' => '', 'miniatura' => ''];
    }
}
