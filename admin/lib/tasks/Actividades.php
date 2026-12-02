<?php
/**
 * Actividades complementarias: lo que alguien hace fuera de las tareas que le
 * asignaron, para que cuente en su informe semanal sin desordenar el backlog.
 *
 * 1. Tarea propia: quien participa en un proyecto se anota una tarea para sí
 *    mismo (origen 'propia'). Queda en el tablero como cualquier otra y la
 *    valida el Product Owner o el Scrum Master del proyecto (o un administrador
 *    si el proyecto no tiene). Si quien la crea gestiona el proyecto, entra
 *    validada.
 * 2. Requerimiento propio: un requerimiento suelto que alguien le pidió
 *    directo y atendió. Queda como requerimiento a su nombre (origen
 *    'propia') y lo valida un administrador.
 * 3. Participación: alguien ayudó en una tarea de otro proyecto o en un
 *    requerimiento suelto. El responsable sigue siendo el mismo; queda el
 *    registro (colección 'participaciones') en la traza de esa tarea o en el
 *    historial del requerimiento, y lo confirma quien la tiene (o el PO/SM).
 *
 * Las dos pasan un filtro de relevancia (revisar): nada personal («me tomé un
 * café»), nada vago («hice cosas») y con una línea que diga qué resultado dejó.
 * Lo que la persona que valida marca «No cuenta» no sale en el informe.
 */
class Actividades
{
    /** clave => [etiqueta, ícono del DS] */
    public const TIPOS = [
        'desarrollo'    => ['Desarrollo', 'codigo'],
        'correccion'    => ['Corrección de errores', 'bug'],
        'pruebas'       => ['Pruebas', 'laboratorio'],
        'analisis'      => ['Análisis', 'logica'],
        'diseno'        => ['Diseño', 'disenadores'],
        'documentacion' => ['Documentación', 'documento'],
        'despliegue'    => ['Despliegue', 'publicar'],
        'soporte'       => ['Soporte', 'soporte'],
        'investigacion' => ['Investigación', 'buscar'],
        'reunion'       => ['Reunión de trabajo', 'reuniones'],
    ];

    /** Estados de la validación: clave => [texto, tono de mc-status] */
    public const VALIDACION = [
        'pendiente' => ['Por validar', 'warning'],
        'validada'  => ['Validada', 'success'],
        'rechazada' => ['No cuenta', 'danger'],
    ];
    public const PARTICIPACION = [
        'pendiente'  => ['Por confirmar', 'warning'],
        'confirmada' => ['Confirmada', 'success'],
        'rechazada'  => ['No cuenta', 'danger'],
    ];

    /** Hasta cuántos días atrás se puede anotar algo ya hecho. */
    public const DIAS_ATRAS = 14;

    /** Lo que no es trabajo: comer, descansar, trámites personales, ocio. */
    private const PERSONAL = [
        'cafe', 'cafecito', 'tinto', 'capuchino', 'almuerzo', 'almorzar', 'almorce', 'desayuno', 'desayunar', 'desayune',
        'merienda', 'merendar', 'cena', 'cenar', 'cene', 'comer', 'comi', 'comida', 'snack', 'refrigerio', 'lunch', 'bocadillo',
        'bano', 'ducha', 'descanso', 'descansar', 'descanse', 'siesta', 'dormir', 'dormi', 'fumar', 'fume', 'cigarro', 'cigarrillo',
        'cumpleanos', 'futbol', 'gimnasio', 'gym', 'supermercado', 'peluqueria', 'netflix', 'tiktok', 'instagram', 'facebook',
        'videojuego', 'videojuegos', 'jugar', 'jugue', 'chisme', 'chismear', 'vacaciones', 'feriado', 'farmacia', 'banco personal',
        'pausa activa', 'redes sociales', 'me fui', 'sali a', 'medico', 'cita medica', 'enfermo', 'enferma', 'pasear', 'paseo',
    ];

    /** Palabras de trabajo: si aparecen, lo «personal» era parte del tema (p. ej. el sistema de la cafetería). */
    private const TRABAJO = [
        'sistema', 'modulo', 'pantalla', 'api', 'endpoint', 'servicio', 'microservicio', 'base de datos', 'tabla', 'consulta',
        'query', 'reporte', 'formulario', 'codigo', 'bug', 'error', 'deploy', 'despliegue', 'servidor', 'aplicacion', 'app',
        'web', 'pagina', 'migracion', 'prueba', 'pruebas', 'test', 'documento', 'manual', 'requerimiento', 'ticket', 'commit',
        'rama', 'merge', 'componente', 'interfaz', 'figma', 'login', 'script', 'funcion', 'vista', 'backend', 'frontend',
        'docker', 'git', 'repositorio', 'mockup', 'prototipo', 'diagrama', 'historia de usuario', 'sprint', 'release',
        'acta', 'capacitacion', 'menu', 'inventario', 'pedido', 'pedidos', 'factura', 'reserva', 'reservas',
    ];

    /** Lo que no dice nada por sí solo: con solo esto, la actividad es vaga. */
    private const GENERICAS = [
        'hice', 'hacer', 'haciendo', 'trabaje', 'trabajar', 'trabajo', 'trabajando', 'avance', 'avanzar', 'avances', 'varias',
        'varios', 'cosas', 'cosa', 'tareas', 'tarea', 'actividades', 'actividad', 'apoyo', 'apoye', 'apoyar', 'ayude', 'ayudar',
        'ayuda', 'revise', 'revisar', 'revision', 'estuve', 'estar', 'todo', 'toda', 'todos', 'todas', 'hoy', 'ayer', 'semana',
        'general', 'pendientes', 'pendiente', 'otras', 'otros', 'otro', 'otra', 'algunas', 'algunos', 'temas', 'tema', 'mismo',
        'misma', 'para', 'sobre', 'desde', 'hasta', 'durante', 'entre', 'este', 'esta', 'esto', 'estos', 'estas', 'mucho', 'mucha',
        'muchas', 'muchos', 'poco', 'bien', 'mejor', 'mejoras', 'cambios', 'ajustes', 'normal', 'siempre', 'nuevo', 'nueva',
        'equipo', 'proyecto', 'oficina', 'casa', 'manana', 'tarde', 'noche', 'parte', 'cada', 'tambien', 'luego', 'despues',
        'solo', 'sola', 'como', 'cuando', 'donde', 'porque', 'pero', 'ademas', 'unas', 'unos', 'nada', 'algo', 'dia', 'dias',
        'ok', 'listo', 'lista', 'hecho', 'hecha', 'termine', 'terminar', 'segui', 'seguir', 'continue', 'continuar',
        'ayudando', 'apoyando', 'revisando', 'viendo', 'hacia', 'falta', 'faltaba', 'fueron', 'fuimos', 'estaba', 'estabamos',
        'tenia', 'habia', 'necesario', 'necesitaba', 'quedo', 'quedaron', 'usual', 'rutina', 'diario', 'diaria', 'pudo', 'puede',
        'lugar', 'gente', 'companeros', 'companero', 'demas', 'resto', 'asunto', 'asuntos', 'labores', 'funciones', 'oficio',
    ];

    private static ?JsonStore $store = null;

    private static function store(): JsonStore
    {
        return self::$store ??= new JsonStore('participaciones');
    }

    /* ================= Filtro de relevancia ================= */

    /** Minúsculas, sin tildes y con un solo espacio entre palabras. */
    public static function normal(string $t): string
    {
        $t = mb_strtolower(trim($t), 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $t = preg_replace('/[^a-z0-9#]+/u', ' ', $t) ?? '';
        return trim(preg_replace('/\s+/', ' ', $t) ?? '');
    }

    private static function contiene(string $norm, array $lista): string
    {
        foreach ($lista as $p) {
            if (preg_match('/(^| )' . preg_quote($p, '/') . '( |$)/', $norm)) return $p;
        }
        return '';
    }

    /**
     * ¿Cuenta como actividad de trabajo? null si sí; si no, el porqué en una
     * frase para mostrarle a la persona. $titulo puede venir vacío (en una
     * participación la tarea ya dice el tema y se revisa solo el detalle).
     */
    public static function revisar(string $titulo, string $detalle = '', int $minDetalle = 25): ?string
    {
        $titulo = trim($titulo);
        $detalle = trim($detalle);
        $norm = self::normal($titulo . ' ' . $detalle);
        // Primero lo personal: es lo que más importa explicar
        $personal = self::contiene($norm, self::PERSONAL);
        if ($personal !== '' && self::contiene($norm, self::TRABAJO) === '') {
            return 'Eso no cuenta como actividad de trabajo («' . $personal . '»). Anota solo lo que aporta al proyecto: lo que construiste, corregiste, probaste, documentaste o atendiste.';
        }
        if ($titulo !== '' || $minDetalle === 0) {
            $nT = self::normal($titulo);
            if (mb_strlen($titulo) < 10 || count(explode(' ', $nT)) < 2) {
                return 'Escribe la actividad con un poco más de detalle: qué hiciste y sobre qué (por ejemplo, «Corregir el filtro de fechas del reporte de notas»).';
            }
        }
        if ($minDetalle > 0 && mb_strlen($detalle) < $minDetalle) {
            return 'Cuenta en una o dos líneas qué hiciste y qué resultado dejó (al menos ' . $minDetalle . ' letras).';
        }
        $utiles = array_filter(explode(' ', $norm), fn($w) => mb_strlen($w) >= 4 && !in_array($w, self::GENERICAS, true));
        if (count(array_unique($utiles)) < 2) {
            return 'Es muy general. Di sobre qué fue: el módulo, la pantalla, el documento o el error que atendiste.';
        }
        return null;
    }

    /** Una línea libre del informe («Otras actividades»): mismas reglas, sin detalle aparte. */
    public static function revisarLinea(string $linea): ?string
    {
        return self::revisar($linea, '', 0);
    }

    /* ================= Quién valida ================= */

    /** Los ids de los administradores que siguen en el equipo. */
    private static function admins(): array
    {
        $ids = [];
        foreach ((new MiembroRepo())->todos() as $m) if (MiembroRepo::tieneAcceso($m, 'admin')) $ids[] = (int)$m['id'];
        return $ids;
    }

    /** PO y SM del proyecto (con sus relevos); si no tiene, los administradores. */
    public static function validadoresProyecto(int $pid): array
    {
        $p = (new ProyectoRepo())->buscar($pid);
        $ids = [];
        if ($p) {
            $ids = array_filter([ProyectoRepo::poDe($p), (int)($p['po_relevo'] ?? 0), ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p)], fn($x) => (int)$x > 0);
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        return $ids ?: self::admins();
    }

    /** Quién confirma una participación: quien tiene la tarea (o el requerimiento) y quien lleva el proyecto. */
    public static function confirmadores(array $part): array
    {
        if (($part['tipo'] ?? '') === 'req') {
            $r = (new RequerimientoRepo())->buscar((int)$part['ref_id']);
            $ids = $r ? RequerimientoRepo::asignadosDe($r) : [];
            return $ids ?: self::admins();
        }
        $t = (new TareaRepo())->buscar((int)$part['ref_id']);
        $ids = $t ? TareaRepo::asignadosDe($t) : [];
        $ids = array_merge($ids, $t ? self::validadoresProyecto((int)$t['proyecto_id']) : self::admins());
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** ¿Puede $uid validar esa tarea propia (o ese requerimiento propio) o confirmar esa participación? Nadie valida lo suyo. */
    public static function puedeValidar(string $clase, array $item, int $uid): bool
    {
        if ($uid <= 0 || Auth::esSupervisor()) return false;
        if ($clase === 'tarea') {
            if ((int)($item['creado_por'] ?? 0) === $uid) return false;
            return Auth::esAdmin() || in_array($uid, self::validadoresProyecto((int)$item['proyecto_id']), true);
        }
        if ($clase === 'req') {
            // Los requerimientos sueltos no tienen proyecto: los reparte el administrador, y él los valida
            return (int)($item['creado_por'] ?? 0) !== $uid && (Auth::esAdmin() || in_array($uid, self::admins(), true));
        }
        if ((int)($item['miembro_id'] ?? 0) === $uid) return false;
        return Auth::esAdmin() || in_array($uid, self::confirmadores($item), true);
    }

    /* ================= Tareas propias ================= */

    /** ¿Se la anotó la propia persona? Sirve para tareas y requerimientos (los dos guardan origen 'propia'). */
    public static function esPropia(array $t): bool
    {
        return ($t['origen'] ?? '') === 'propia';
    }

    /** La validación de una tarea propia: [estado, validada_por, validada_en, motivo, tipo, detalle]. */
    public static function validacionDe(array $t): array
    {
        $a = (array)($t['actividad'] ?? []);
        return [
            'estado' => isset(self::VALIDACION[$a['validacion'] ?? '']) ? (string)$a['validacion'] : 'pendiente',
            'por' => (int)($a['validada_por'] ?? 0), 'en' => (string)($a['validada_en'] ?? ''), 'motivo' => (string)($a['motivo'] ?? ''),
            'tipo' => (string)($a['tipo'] ?? ''), 'detalle' => (string)($a['detalle'] ?? ''),
        ];
    }

    /** ¿Esta tarea propia quedó fuera («No cuenta»)? */
    public static function rechazada(array $t): bool
    {
        return self::esPropia($t) && self::validacionDe($t)['estado'] === 'rechazada';
    }

    /** Proyectos donde $uid puede anotarse una tarea propia: los suyos que siguen abiertos. */
    public static function proyectosPara(int $uid): array
    {
        if ($uid <= 0 || Auth::esSupervisor()) return [];
        $mios = misProyectosIds();
        $out = [];
        foreach ((new ProyectoRepo())->todos() as $p) {
            if (!isset($mios[(int)$p['id']]) || ($p['estado'] ?? 'activo') === 'completado') continue;
            $out[(int)$p['id']] = (string)$p['nombre'];
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /**
     * Crea la tarea propia de quien tiene la sesión. $d: proyecto_id, titulo,
     * tipo, detalle, cuando ('hecha'|'por_hacer') y fecha (Y-m-d).
     * Devuelve la tarea o el error para mostrar.
     */
    public static function crearPropia(array $yo, array $d): array|string
    {
        $uid = (int)($yo['id'] ?? 0);
        $pid = (int)($d['proyecto_id'] ?? 0);
        $proyectos = self::proyectosPara($uid);
        if (!isset($proyectos[$pid])) return 'Solo puedes anotarte tareas en los proyectos donde participas.';
        $titulo = mb_substr(trim((string)($d['titulo'] ?? '')), 0, 160);
        $detalle = mb_substr(trim((string)($d['detalle'] ?? '')), 0, 1500);
        $tipo = (string)($d['tipo'] ?? '');
        if (!isset(self::TIPOS[$tipo])) return 'Elige qué tipo de actividad es.';
        if ($err = self::revisar($titulo, $detalle)) return $err;
        $hecha = ($d['cuando'] ?? 'hecha') === 'hecha';
        $fecha = self::fecha((string)($d['fecha'] ?? ''));
        $hoy = date('Y-m-d');
        if ($err = self::errorFecha($hecha, $fecha)) return $err;
        // La misma actividad dos veces (mismo título en el mismo proyecto, en el último mes)
        $nTit = self::normal($titulo);
        $hace30 = date('Y-m-d', strtotime('-30 days'));
        foreach ((new TareaRepo())->delProyecto($pid) as $t) {
            if (self::esPropia($t) && (int)($t['creado_por'] ?? 0) === $uid && substr((string)($t['creado'] ?? ''), 0, 10) >= $hace30
                && self::normal((string)$t['titulo']) === $nTit) return 'Ya anotaste esa tarea en este proyecto.';
        }
        $finales = Catalogo::estadosFinales();
        $estados = array_keys(Catalogo::estadosTarea());
        $gestiona = puedeGestionarTareas($pid);
        $repo = new TareaRepo();
        $t = $repo->crear([
            'proyecto_id' => $pid, 'titulo' => $titulo,
            'descripcion' => HtmlRico::limpiar('<p>' . nl2br(e($detalle)) . '</p>'),
            'estado' => $hecha ? ($finales[0] ?? 'hecho') : ($estados[0] ?? 'pendiente'),
            'prioridad' => Catalogo::prioridadValida(''),
            'fecha_inicio' => $hecha ? $fecha : $hoy, 'fecha_limite' => $fecha,
            'origen' => 'propia', 'asignados' => [$uid],
        ]);
        $act = ['tipo' => $tipo, 'detalle' => $detalle, 'validacion' => $gestiona ? 'validada' : 'pendiente',
                'validada_por' => $gestiona ? $uid : 0, 'validada_en' => $gestiona ? date('Y-m-d H:i') : '', 'motivo' => ''];
        (new JsonStore('tareas'))->update((int)$t['id'], ['actividad' => $act] + ($hecha ? ['completada_en' => $fecha] : []));
        if (!$gestiona) {
            self::avisar(self::validadoresProyecto($pid), 'Tarea propia por validar',
                (string)$yo['nombre'] . ' anotó «' . $titulo . '» en ' . $proyectos[$pid] . '. Revisa si cuenta para su informe.', $uid, 'actividades.php#por-validar');
        }
        return $repo->buscar((int)$t['id']) ?? $t;
    }

    /** La fecha de algo ya hecho (no futura, de las últimas dos semanas) o por hacer (no pasada). */
    private static function errorFecha(bool $hecha, string $fecha): ?string
    {
        $hoy = date('Y-m-d');
        if ($fecha === '') return 'Elige la fecha.';
        if ($hecha && $fecha > $hoy) return 'Si ya lo hiciste, la fecha no puede ser futura.';
        if ($hecha && $fecha < date('Y-m-d', strtotime('-' . self::DIAS_ATRAS . ' days'))) return 'Solo se anota lo de las últimas dos semanas.';
        if (!$hecha && $fecha < $hoy) return 'La fecha de entrega no puede estar en el pasado.';
        return null;
    }

    /* ================= Requerimientos propios ================= */

    /**
     * Un requerimiento suelto que la persona atendió (o va a atender) sin que
     * se lo asignaran: alguien se lo pidió directo. Queda como requerimiento
     * más, a su nombre, en Requerimientos y en su bandeja, y lo valida un
     * administrador. $d: titulo, solicitante, tipo, detalle, cuando, fecha.
     */
    public static function crearReqPropio(array $yo, array $d): array|string
    {
        $uid = (int)($yo['id'] ?? 0);
        if ($uid <= 0 || Auth::esSupervisor()) return 'Tu perfil no registra actividades.';
        $titulo = mb_substr(trim((string)($d['titulo'] ?? '')), 0, 160);
        $solicitante = mb_substr(trim((string)($d['solicitante'] ?? '')), 0, 120);
        $detalle = mb_substr(trim((string)($d['detalle'] ?? '')), 0, 1500);
        $tipo = (string)($d['tipo'] ?? '');
        if (mb_strlen($solicitante) < 3) return 'Escribe quién lo pidió (la persona, el área o la institución).';
        if (!isset(self::TIPOS[$tipo])) return 'Elige qué tipo de actividad es.';
        if ($err = self::revisar($titulo, $detalle)) return $err;
        $hecha = ($d['cuando'] ?? 'hecha') === 'hecha';
        $fecha = self::fecha((string)($d['fecha'] ?? ''));
        if ($err = self::errorFecha($hecha, $fecha)) return $err;
        $repo = new RequerimientoRepo();
        $nTit = self::normal($titulo);
        $hace30 = date('Y-m-d', strtotime('-30 days'));
        foreach ($repo->todos() as $r) {
            if (self::esPropia($r) && (int)($r['creado_por'] ?? 0) === $uid && substr((string)($r['creado'] ?? ''), 0, 10) >= $hace30
                && self::normal((string)$r['titulo']) === $nTit) return 'Ya anotaste ese requerimiento.';
        }
        $admin = Auth::esAdmin();
        $ahora = date('Y-m-d H:i');
        $r = $repo->crear([
            'titulo' => $titulo, 'detalle' => HtmlRico::limpiar('<p>' . nl2br(e($detalle)) . '</p>'), 'solicitante' => $solicitante,
            'fecha_inicio' => $hecha ? $fecha : date('Y-m-d'), 'fecha_fin' => $fecha, 'creado_por' => $uid,
        ]);
        $repo->actualizar((int)$r['id'], [
            'estado' => $hecha ? 'hecho' : 'asignado', 'asignados' => [$uid], 'asignado_en' => $ahora, 'origen' => 'propia',
            'actividad' => ['tipo' => $tipo, 'detalle' => $detalle, 'validacion' => $admin ? 'validada' : 'pendiente',
                            'validada_por' => $admin ? $uid : 0, 'validada_en' => $admin ? $ahora : '', 'motivo' => ''],
        ] + ($hecha ? ['cerrado_en' => $fecha . ' ' . date('H:i'), 'cerrado_por' => $uid, 'nota_cierre' => mb_substr($detalle, 0, 600)] : []));
        $repo->anotar((int)$r['id'], $uid, 'Lo registró como requerimiento propio (' . mb_strtolower(self::TIPOS[$tipo][0]) . ', ' . ($hecha ? 'ya atendido' : 'por atender') . '). Lo pidió ' . $solicitante . '.');
        if (!$admin) {
            self::avisar(self::admins(), 'Requerimiento propio por validar',
                (string)$yo['nombre'] . ' anotó «' . $titulo . '» (lo pidió ' . $solicitante . '). Revisa si cuenta para su informe.', $uid, 'actividades.php#por-validar');
        }
        return $repo->buscar((int)$r['id']) ?? $r;
    }

    /* ================= Participaciones ================= */

    public static function participaciones(): array
    {
        return self::store()->all();
    }

    public static function participacion(int $id): ?array
    {
        return self::store()->find($id);
    }

    /** Las participaciones registradas en esa tarea o ese requerimiento. */
    public static function participacionesEn(string $tipo, int $refId): array
    {
        return array_values(array_filter(self::store()->where('ref_id', $refId), fn($p) => ($p['tipo'] ?? '') === $tipo));
    }

    /** Lo que se busca para registrar una participación: título, proyecto y quién la tiene. */
    private static function referencia(string $tipo, int $id): ?array
    {
        $miembros = (new MiembroRepo())->mapa();
        $nombres = fn(array $ids) => implode(', ', array_filter(array_map(fn($x) => (string)($miembros[$x]['nombre'] ?? ''), $ids)));
        if ($tipo === 'req') {
            $r = (new RequerimientoRepo())->buscar($id);
            if (!$r) return null;
            return ['tipo' => 'req', 'id' => $id, 'titulo' => (string)$r['titulo'], 'proyecto_id' => 0,
                    'contexto' => 'Requerimiento suelto' . (($r['solicitante'] ?? '') !== '' ? ' · ' . $r['solicitante'] : ''),
                    'responsables' => RequerimientoRepo::asignadosDe($r), 'quien' => $nombres(RequerimientoRepo::asignadosDe($r)),
                    'abierto' => !self::rechazada($r) && !in_array((string)($r['estado'] ?? ''), ['cancelado', 'descartado'], true)];
        }
        $t = (new TareaRepo())->buscar($id);
        if (!$t) return null;
        $p = (new ProyectoRepo())->buscar((int)$t['proyecto_id']);
        return ['tipo' => 'tarea', 'id' => $id, 'titulo' => (string)$t['titulo'], 'proyecto_id' => (int)$t['proyecto_id'],
                'contexto' => (string)($p['nombre'] ?? 'Proyecto'), 'responsables' => TareaRepo::asignadosDe($t),
                'quien' => $nombres(TareaRepo::asignadosDe($t)), 'abierto' => !self::rechazada($t)];
    }

    /**
     * Registra que quien tiene la sesión participó en una tarea o un
     * requerimiento que no es suyo. $d: tipo ('tarea'|'req'), ref_id, tipo_act,
     * detalle, fecha (Y-m-d) y horas (opcional). Devuelve el registro o el error.
     */
    public static function registrarParticipacion(array $yo, array $d): array|string
    {
        $uid = (int)($yo['id'] ?? 0);
        if ($uid <= 0 || Auth::esSupervisor()) return 'Tu perfil no registra actividades.';
        $tipo = ($d['tipo'] ?? '') === 'req' ? 'req' : 'tarea';
        $ref = self::referencia($tipo, (int)($d['ref_id'] ?? 0));
        if (!$ref) return 'Elige la tarea o el requerimiento en el que participaste.';
        if (!$ref['abierto']) return 'Ese ' . ($tipo === 'req' ? 'requerimiento se canceló' : 'registro ya no cuenta') . ': no se puede sumar una participación.';
        if (in_array($uid, $ref['responsables'], true)) return 'Ya eres responsable de esa ' . ($tipo === 'req' ? 'solicitud' : 'tarea') . ': sale sola en tu informe.';
        $tipoAct = (string)($d['tipo_act'] ?? '');
        if (!isset(self::TIPOS[$tipoAct])) return 'Elige qué tipo de actividad hiciste.';
        $detalle = mb_substr(trim((string)($d['detalle'] ?? '')), 0, 1000);
        if ($err = self::revisar('', $detalle)) return $err;
        $fecha = self::fecha((string)($d['fecha'] ?? ''));
        if ($fecha === '' || $fecha > date('Y-m-d')) return 'La fecha no puede ser futura.';
        if ($fecha < date('Y-m-d', strtotime('-' . self::DIAS_ATRAS . ' days'))) return 'Solo se anota lo de las últimas dos semanas.';
        $horas = round((float)str_replace(',', '.', (string)($d['horas'] ?? '0')) * 2) / 2;
        if ($horas < 0 || $horas > 12) return 'Las horas van de 0,5 a 12.';
        foreach (self::participacionesEn($tipo, $ref['id']) as $p) {
            if ((int)$p['miembro_id'] === $uid && ($p['fecha'] ?? '') === $fecha && ($p['estado'] ?? '') !== 'rechazada') {
                return 'Ya registraste tu participación en esa actividad ese día.';
            }
        }
        $reg = self::store()->insert([
            'tipo' => $tipo, 'ref_id' => $ref['id'], 'proyecto_id' => $ref['proyecto_id'], 'titulo' => mb_substr($ref['titulo'], 0, 200),
            'miembro_id' => $uid, 'tipo_act' => $tipoAct, 'detalle' => $detalle, 'fecha' => $fecha, 'horas' => $horas,
            'estado' => 'pendiente', 'revisor_id' => 0, 'revisado_en' => '', 'motivo' => '',
        ]);
        // Queda a la vista donde está la actividad: el historial del requerimiento (la traza de la tarea lo lee de aquí)
        if ($tipo === 'req') {
            (new RequerimientoRepo())->anotar($ref['id'], $uid, 'Registró su participación (' . mb_strtolower(self::TIPOS[$tipoAct][0]) . '): ' . $detalle);
        }
        self::avisar(array_diff(self::confirmadores($reg), [$uid]), 'Participación por confirmar',
            (string)$yo['nombre'] . ' dice que participó en «' . $ref['titulo'] . '». ¿Lo confirmas?', $uid, 'actividades.php#por-validar');
        return $reg;
    }

    /**
     * Busca tareas (de cualquier proyecto) y requerimientos sueltos para
     * registrar una participación. Sin las que ya son de $uid. Máx. 20.
     */
    public static function buscar(string $q, int $uid): array
    {
        $q = trim($q);
        $porId = preg_match('/^#?(\d+)$/', $q, $mm) ? (int)$mm[1] : 0;
        $palabras = array_filter(explode(' ', self::normal($q)), fn($w) => mb_strlen($w) >= 2);
        if (!$porId && (mb_strlen($q) < 3 || !$palabras)) return [];
        $coincide = function (string $titulo) use ($palabras): bool {
            $n = self::normal($titulo);
            foreach ($palabras as $w) if (!str_contains($n, $w)) return false;
            return true;
        };
        $miembros = (new MiembroRepo())->mapa();
        $nombre = fn(array $ids) => implode(', ', array_filter(array_map(fn($x) => (string)($miembros[$x]['nombre'] ?? ''), $ids))) ?: 'Sin responsable';
        $proyectos = [];
        foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
        $estados = Catalogo::estadosTarea();
        $out = [];
        foreach ((new TareaRepo())->todas() as $t) {
            $tid = (int)$t['id'];
            if ($porId ? $tid !== $porId : !$coincide((string)$t['titulo'])) continue;
            if (TareaRepo::tieneAsignado($t, $uid) || self::rechazada($t)) continue;
            $p = $proyectos[(int)$t['proyecto_id']] ?? null;
            if (!$p) continue;
            $out[] = ['tipo' => 'tarea', 'id' => $tid, 'titulo' => (string)$t['titulo'], 'contexto' => (string)$p['nombre'],
                      'quien' => $nombre(TareaRepo::asignadosDe($t)), 'estado' => (string)($estados[$t['estado'] ?? ''][0] ?? ''),
                      'orden' => (string)($t['creado'] ?? '')];
        }
        foreach ((new RequerimientoRepo())->todos() as $r) {
            $rid = (int)$r['id'];
            if ($porId ? $rid !== $porId : !$coincide((string)$r['titulo'])) continue;
            if (RequerimientoRepo::tieneAsignado($r, $uid) || self::rechazada($r) || in_array((string)($r['estado'] ?? ''), ['cancelado', 'descartado'], true)) continue;
            $out[] = ['tipo' => 'req', 'id' => $rid, 'titulo' => (string)$r['titulo'], 'contexto' => 'Requerimiento suelto',
                      'quien' => $nombre(RequerimientoRepo::asignadosDe($r)), 'estado' => (string)(RequerimientoRepo::ESTADOS[$r['estado'] ?? ''][0] ?? ''),
                      'orden' => (string)($r['creado'] ?? '')];
        }
        usort($out, fn($a, $b) => strcmp($b['orden'], $a['orden']));
        return array_map(fn($x) => array_diff_key($x, ['orden' => 1]), array_slice($out, 0, 20));
    }

    /* ================= Validar ================= */

    /**
     * Valida (cuenta) o descarta (no cuenta) una tarea propia ('tarea') o una
     * participación ('part'). Devuelve true o el error.
     */
    public static function validar(string $clase, int $id, bool $cuenta, string $motivo, array $yo): true|string
    {
        $uid = (int)($yo['id'] ?? 0);
        $motivo = mb_substr(trim($motivo), 0, 400);
        if (!$cuenta && mb_strlen($motivo) < 8) return 'Escribe por qué no cuenta: la persona lo va a leer.';
        $ahora = date('Y-m-d H:i');
        if ($clase === 'tarea') {
            $t = (new TareaRepo())->buscar($id);
            if (!$t || !self::esPropia($t)) return 'Esa tarea no es una tarea propia.';
            if (!self::puedeValidar('tarea', $t, $uid)) return 'La valida el Product Owner o el Scrum Master del proyecto.';
            $a = (array)($t['actividad'] ?? []);
            $a = array_replace($a, ['validacion' => $cuenta ? 'validada' : 'rechazada', 'validada_por' => $uid, 'validada_en' => $ahora, 'motivo' => $cuenta ? '' : $motivo]);
            (new JsonStore('tareas'))->update($id, ['actividad' => $a]);
            self::avisar([(int)($t['creado_por'] ?? 0)], $cuenta ? 'Tu tarea propia cuenta' : 'Tu tarea propia no cuenta',
                '«' . $t['titulo'] . '»' . ($cuenta ? ' se validó y va en tu informe semanal.' : ': ' . $motivo), $uid);
            return true;
        }
        if ($clase === 'req') {
            $repo = new RequerimientoRepo();
            $r = $repo->buscar($id);
            if (!$r || !self::esPropia($r)) return 'Ese requerimiento no es un requerimiento propio.';
            if (!self::puedeValidar('req', $r, $uid)) return 'Los requerimientos propios los valida un administrador.';
            $a = array_replace((array)($r['actividad'] ?? []), ['validacion' => $cuenta ? 'validada' : 'rechazada', 'validada_por' => $uid, 'validada_en' => $ahora, 'motivo' => $cuenta ? '' : $motivo]);
            $repo->actualizar($id, ['actividad' => $a]);
            $repo->anotar($id, $uid, $cuenta ? 'Lo validó: cuenta en el informe semanal.' : 'No cuenta para el informe: ' . $motivo);
            self::avisar([(int)($r['creado_por'] ?? 0)], $cuenta ? 'Tu requerimiento propio cuenta' : 'Tu requerimiento propio no cuenta',
                '«' . $r['titulo'] . '»' . ($cuenta ? ' se validó y va en tu informe semanal.' : ': ' . $motivo), $uid);
            return true;
        }
        $p = self::participacion($id);
        if (!$p) return 'Ese registro ya no existe.';
        if (!self::puedeValidar('part', $p, $uid)) return 'La confirma quien tiene esa actividad o quien lleva el proyecto.';
        self::store()->update($id, ['estado' => $cuenta ? 'confirmada' : 'rechazada', 'revisor_id' => $uid, 'revisado_en' => $ahora, 'motivo' => $cuenta ? '' : $motivo]);
        if (($p['tipo'] ?? '') === 'req') {
            $quien = (string)((new MiembroRepo())->buscar((int)$p['miembro_id'])['nombre'] ?? 'alguien');
            (new RequerimientoRepo())->anotar((int)$p['ref_id'], $uid, ($cuenta ? 'Confirmó la participación de ' : 'No contó la participación de ') . $quien . ($cuenta ? '' : ': ' . $motivo));
        }
        self::avisar([(int)$p['miembro_id']], $cuenta ? 'Confirmaron tu participación' : 'Tu participación no cuenta',
            '«' . $p['titulo'] . '»' . ($cuenta ? ': va en tu informe semanal.' : ': ' . $motivo), $uid);
        return true;
    }

    /* ================= Listas para la página ================= */

    /** Lo que $uid tiene por validar o confirmar (lo más viejo primero). */
    public static function pendientesPara(int $uid): array
    {
        if ($uid <= 0 || Auth::esSupervisor()) return [];
        $out = [];
        $proyectos = [];
        foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
        foreach ((new TareaRepo())->todas() as $t) {
            if (!self::esPropia($t) || self::validacionDe($t)['estado'] !== 'pendiente') continue;
            if (!self::puedeValidar('tarea', $t, $uid)) continue;
            $out[] = self::filaTarea($t, $proyectos);
        }
        foreach ((new RequerimientoRepo())->todos() as $r) {
            if (!self::esPropia($r) || self::validacionDe($r)['estado'] !== 'pendiente' || !self::puedeValidar('req', $r, $uid)) continue;
            $out[] = self::filaReq($r);
        }
        foreach (self::participaciones() as $p) {
            if (($p['estado'] ?? '') !== 'pendiente' || !self::puedeValidar('part', $p, $uid)) continue;
            $out[] = self::filaPart($p, $proyectos);
        }
        usort($out, fn($a, $b) => strcmp($a['creado'], $b['creado']));
        return $out;
    }

    /** Cuántas esperan a $uid (para el menú). */
    public static function cuantasPara(int $uid): int
    {
        return count(self::pendientesPara($uid));
    }

    /** Lo que registró $uid: sus tareas propias y sus participaciones, lo más nuevo primero. */
    public static function misRegistros(int $uid, int $dias = 60): array
    {
        $desde = date('Y-m-d', strtotime('-' . $dias . ' days'));
        $proyectos = [];
        foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
        $out = [];
        foreach ((new TareaRepo())->todas() as $t) {
            if (!self::esPropia($t) || (int)($t['creado_por'] ?? 0) !== $uid) continue;
            $f = self::fechaDe($t);
            if ($f < $desde) continue;
            $out[] = self::filaTarea($t, $proyectos);
        }
        foreach ((new RequerimientoRepo())->todos() as $r) {
            if (!self::esPropia($r) || (int)($r['creado_por'] ?? 0) !== $uid) continue;
            $fila = self::filaReq($r);
            if ($fila['fecha'] < $desde) continue;
            $out[] = $fila;
        }
        foreach (self::store()->where('miembro_id', $uid) as $p) {
            if ((string)($p['fecha'] ?? '') < $desde) continue;
            $out[] = self::filaPart($p, $proyectos);
        }
        usort($out, fn($a, $b) => strcmp($b['fecha'] . $b['creado'], $a['fecha'] . $a['creado']));
        return $out;
    }

    /** La fecha que cuenta de una tarea propia: cuándo se terminó o, si sigue abierta, su entrega. */
    private static function fechaDe(array $t): string
    {
        $fin = substr((string)($t['completada_en'] ?? ''), 0, 10);
        return $fin !== '' ? $fin : (string)(($t['fecha_limite'] ?? '') ?: substr((string)($t['creado'] ?? ''), 0, 10));
    }

    private static function filaTarea(array $t, array $proyectos): array
    {
        $v = self::validacionDe($t);
        $hecha = in_array($t['estado'] ?? '', Catalogo::estadosFinales(), true);
        return [
            'clase' => 'tarea', 'id' => (int)$t['id'], 'miembro_id' => (int)($t['creado_por'] ?? 0),
            'titulo' => (string)$t['titulo'], 'detalle' => $v['detalle'], 'tipo_act' => $v['tipo'],
            'contexto' => (string)($proyectos[(int)$t['proyecto_id']]['nombre'] ?? 'Proyecto'), 'proyecto_id' => (int)$t['proyecto_id'],
            'fecha' => self::fechaDe($t), 'hecha' => $hecha, 'horas' => 0.0,
            'estado' => $v['estado'], 'estado_txt' => self::VALIDACION[$v['estado']][0], 'tono' => self::VALIDACION[$v['estado']][1],
            'revisor' => $v['por'], 'motivo' => $v['motivo'], 'creado' => (string)($t['creado'] ?? ''),
        ];
    }

    private static function filaReq(array $r): array
    {
        $v = self::validacionDe($r);
        $hecho = ($r['estado'] ?? '') === 'hecho';
        $fin = substr((string)($r['cerrado_en'] ?? ''), 0, 10);
        return [
            'clase' => 'req', 'id' => (int)$r['id'], 'miembro_id' => (int)($r['creado_por'] ?? 0),
            'titulo' => (string)$r['titulo'], 'detalle' => $v['detalle'], 'tipo_act' => $v['tipo'],
            'contexto' => 'Lo pidió ' . ((string)($r['solicitante'] ?? '') ?: 'alguien'), 'proyecto_id' => 0,
            'fecha' => $hecho && $fin !== '' ? $fin : (string)(($r['fecha_fin'] ?? '') ?: substr((string)($r['creado'] ?? ''), 0, 10)),
            'hecha' => $hecho, 'horas' => 0.0,
            'estado' => $v['estado'], 'estado_txt' => self::VALIDACION[$v['estado']][0], 'tono' => self::VALIDACION[$v['estado']][1],
            'revisor' => $v['por'], 'motivo' => $v['motivo'], 'creado' => (string)($r['creado'] ?? ''),
        ];
    }

    private static function filaPart(array $p, array $proyectos): array
    {
        $est = isset(self::PARTICIPACION[$p['estado'] ?? '']) ? (string)$p['estado'] : 'pendiente';
        return [
            'clase' => 'part', 'id' => (int)$p['id'], 'miembro_id' => (int)$p['miembro_id'],
            'titulo' => (string)$p['titulo'], 'detalle' => (string)($p['detalle'] ?? ''), 'tipo_act' => (string)($p['tipo_act'] ?? ''),
            'contexto' => ($p['tipo'] ?? '') === 'req' ? 'Requerimiento suelto' : (string)($proyectos[(int)($p['proyecto_id'] ?? 0)]['nombre'] ?? 'Proyecto'),
            'proyecto_id' => (int)($p['proyecto_id'] ?? 0), 'ref_tipo' => (string)($p['tipo'] ?? 'tarea'), 'ref_id' => (int)$p['ref_id'],
            'fecha' => (string)($p['fecha'] ?? ''), 'hecha' => true, 'horas' => (float)($p['horas'] ?? 0),
            'estado' => $est, 'estado_txt' => self::PARTICIPACION[$est][0], 'tono' => self::PARTICIPACION[$est][1],
            'revisor' => (int)($p['revisor_id'] ?? 0), 'motivo' => (string)($p['motivo'] ?? ''), 'creado' => (string)($p['creado'] ?? ''),
        ];
    }

    /* ================= Informe semanal ================= */

    /**
     * Las actividades complementarias de $uid en la semana: sus tareas propias
     * terminadas y sus participaciones, sin lo que se marcó «No cuenta».
     * [{actividad, contexto, fecha (d/m/Y), estado, orden}]
     */
    public static function paraInforme(int $uid, string $desde, string $hasta): array
    {
        $proyectos = [];
        foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
        $finales = Catalogo::estadosFinales();
        $out = [];
        foreach ((new TareaRepo())->todas() as $t) {
            if (!self::esPropia($t) || !TareaRepo::tieneAsignado($t, $uid) || self::rechazada($t)) continue;
            if (!in_array($t['estado'] ?? '', $finales, true)) continue;
            $fin = substr((string)($t['completada_en'] ?? ''), 0, 10);
            if ($fin === '' || $fin < $desde || $fin > $hasta) continue;
            $v = self::validacionDe($t);
            $out[] = ['actividad' => (string)$t['titulo'],
                      'contexto' => 'Tarea propia · ' . ($proyectos[(int)$t['proyecto_id']]['nombre'] ?? 'Proyecto') . (isset(self::TIPOS[$v['tipo']]) ? ' · ' . self::TIPOS[$v['tipo']][0] : ''),
                      'fecha' => date('d/m/Y', strtotime($fin)), 'estado' => self::VALIDACION[$v['estado']][0], 'orden' => $fin];
        }
        foreach ((new RequerimientoRepo())->todos() as $r) {
            if (!self::esPropia($r) || !RequerimientoRepo::tieneAsignado($r, $uid) || self::rechazada($r) || ($r['estado'] ?? '') !== 'hecho') continue;
            $fin = substr((string)($r['cerrado_en'] ?? ''), 0, 10);
            if ($fin === '' || $fin < $desde || $fin > $hasta) continue;
            $v = self::validacionDe($r);
            $out[] = ['actividad' => (string)$r['titulo'],
                      'contexto' => 'Requerimiento propio · lo pidió ' . ((string)($r['solicitante'] ?? '') ?: 'alguien') . (isset(self::TIPOS[$v['tipo']]) ? ' · ' . self::TIPOS[$v['tipo']][0] : ''),
                      'fecha' => date('d/m/Y', strtotime($fin)), 'estado' => self::VALIDACION[$v['estado']][0], 'orden' => $fin];
        }
        foreach (self::store()->where('miembro_id', $uid) as $p) {
            $f = (string)($p['fecha'] ?? '');
            if (($p['estado'] ?? '') === 'rechazada' || $f < $desde || $f > $hasta) continue;
            $est = isset(self::PARTICIPACION[$p['estado'] ?? '']) ? (string)$p['estado'] : 'pendiente';
            $donde = ($p['tipo'] ?? '') === 'req' ? 'requerimiento suelto' : ($proyectos[(int)($p['proyecto_id'] ?? 0)]['nombre'] ?? 'otro proyecto');
            $out[] = ['actividad' => mb_strimwidth((string)$p['detalle'], 0, 220, '…'),
                      'contexto' => 'Participación en «' . mb_strimwidth((string)$p['titulo'], 0, 80, '…') . '» (' . $donde . ')' . ((float)($p['horas'] ?? 0) > 0 ? ' · ' . self::horas((float)$p['horas']) : ''),
                      'fecha' => date('d/m/Y', strtotime($f)), 'estado' => self::PARTICIPACION[$est][0], 'orden' => $f];
        }
        usort($out, fn($a, $b) => strcmp($a['orden'], $b['orden']));
        return array_map(fn($x) => array_diff_key($x, ['orden' => 1]), $out);
    }

    /* ================= Utilidades ================= */

    public static function horas(float $h): string
    {
        return $h <= 0 ? '' : rtrim(rtrim(number_format($h, 1, ',', ''), '0'), ',') . ' h';
    }

    private static function fecha(string $f): string
    {
        $f = trim($f);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && strtotime($f) ? $f : '';
    }

    /** Campana (y push) a quienes validan o a quien registró. Nunca a sí mismo. */
    private static function avisar(array $para, string $titulo, string $texto, int $de, string $url = 'actividades.php'): void
    {
        $para = array_values(array_diff(array_unique(array_map('intval', $para)), [0, $de]));
        if (!class_exists('Notif') && is_file(__DIR__ . '/../notifications/Notificaciones.php')) require_once __DIR__ . '/../notifications/Notificaciones.php';
        if (!$para || !class_exists('Notif')) return;
        Notif::crear($para, 'actividad', $titulo, $texto, $url, $de);
    }
}
