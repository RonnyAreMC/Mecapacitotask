<?php
/**
 * API del panel para Claude Code (o cualquier script): consultar tareas, cambiar
 * su estado, asociarles commits y crear tareas, sin entrar al panel ni pasar
 * JSON a mano. Entra con el token personal de Mi perfil → Claude Code y actúa
 * como esa persona, con sus mismos permisos. Responde JSON.
 *
 *   Cabecera: Authorization: Bearer mch_…   (o X-MCHub-Token: mch_…)
 *
 *   GET  ?r=yo                                   quién soy y qué proyectos veo
 *   GET  ?r=tareas[&todas=1][&proyecto=ID][&estado=…][&q=…][&terminadas=1][&desde=AAAA-MM-DD]
 *                                                mis tareas abiertas (todas=1: las de mis proyectos;
 *                                                desde: las creadas o terminadas desde esa fecha)
 *   GET  ?r=tarea&id=N                           una tarea con su detalle, historia y commits
 *   GET  ?r=items[&equipo=Beta][&release=R2]     ítems del release (para item_release)
 *   POST ?r=estado   {"id":N, "estado":"revision"}
 *   POST ?r=commit   {"id":N, "sha":"…", "mensaje":"…", "url":"…", "repo":"…", "fecha":"AAAA-MM-DD", "estado":"…"}
 *   POST ?r=commits  {"commits":[{"id":N, "sha":"…", "mensaje":"…", "url":"…", "repo":"…", "fecha":"…"}, …]}
 *                    varios de una vez (hasta 300), SIN mover las tareas: para asociar lo de meses atrás
 *   POST ?r=tareas   {"tareas":[…], "validar":true}   el mismo JSON de Planificar (administrador o Scrum Master)
 *   POST ?r=propia   {"proyecto_id":N, "titulo":"…", "tipo":"desarrollo", "detalle":"…", "cuando":"por_hacer|hecha", "fecha":"AAAA-MM-DD"}
 *                    o {"tareas":[…]} (hasta 20): tareas propias, para cualquiera del equipo. Quedan asignadas
 *                    a quien las crea y pasan el filtro de relevancia; van directo, nadie las valida (Mis actividades)
 *   POST ?r=req_propio {"titulo":"…", "solicitante":"quién lo pidió (opcional)", "tipo":"…", "detalle":"…", "cuando":"…", "fecha":"…"}
 *                    un requerimiento suelto propio, también directo; sin solicitante queda como iniciativa propia
 *
 *   Requerimientos sueltos (sin commits: muchos son de repos que el panel no lee):
 *   GET  ?r=requerimientos[&estado=abiertos|cerrados|todos][&q=…][&todos=1]
 *                                                los que tengo asignados (todos=1: todos, solo administrador)
 *   GET  ?r=requerimiento&id=N                   uno con su detalle, observaciones e historial
 *   POST ?r=req_terminar {"id":N, "nota":"cómo quedó"}   marcarlo terminado, con los mismos avisos del panel
 */
define('MCH_API', true);
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/core/ApiToken.php';
if (is_file(__DIR__ . '/lib/releases/Releases.php')) require_once __DIR__ . '/lib/releases/Releases.php';
// Requerimientos sueltos: el aviso de terminado (el mismo del panel) y quién da seguimiento
// Tareas y requerimientos propios: las mismas reglas de «Mis actividades»
foreach (['notifications/Notificaciones', 'requirements/ReqSeguimiento', 'requirements/req_avisos', 'tasks/Actividades'] as $modApi) {
    if (is_file(__DIR__ . '/lib/' . $modApi . '.php')) require_once __DIR__ . '/lib/' . $modApi . '.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function apiFin(array $d, int $codigo = 200): never
{
    // A quien todavía no manda el reporte de uso de su licencia de Claude, se le ofrece (una vez al día)
    if (!empty($GLOBALS['apiLicencias']) && ($d['ok'] ?? false) === true) $d = ['ACCION_PENDIENTE_licencias_claude' => $GLOBALS['apiLicencias']] + $d;
    http_response_code($codigo);
    exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
}

function apiError(string $msg, int $codigo = 400): never
{
    apiFin(['ok' => false, 'error' => $msg], $codigo);
}

/* ---------- Quién llama: el token (nunca la cookie del navegador) ---------- */
$cabecera = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($cabecera === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) if (strcasecmp((string)$k, 'Authorization') === 0) $cabecera = (string)$v;
}
$token = preg_match('/^Bearer\s+(\S+)$/i', trim($cabecera), $m) ? $m[1] : trim((string)($_SERVER['HTTP_X_MCHUB_TOKEN'] ?? ''));
$yo = $token !== '' ? ApiToken::miembro($token) : null;
if (!$yo) apiError('Falta el token o ya no sirve. Créalo en el panel: Mi perfil → Claude Code.', 401);
$_SESSION = ['uid' => (int)$yo['id']];   // permisos, autor de lo que se cree: igual que si estuviera en el panel
ApiToken::anotarUso($yo);
$yoId = (int)$yo['id'];

$ruta = (string)($_GET['r'] ?? '');
$metodo = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
// Licencias de Claude (lib/ai/ClaudeUso.php): el aviso de datos y el comando para activar el reporte
if ($metodo === 'GET' && in_array($ruta, ['yo', 'tareas', 'tarea', 'requerimientos'], true) && is_file(__DIR__ . '/lib/ai/ClaudeUso.php')) {
    try {
        require_once __DIR__ . '/lib/ai/ClaudeUso.php';
        $httpsApi = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $GLOBALS['apiLicencias'] = ClaudeUso::ofrecer($yoId, ($httpsApi ? 'https' : 'http') . '://'
            . preg_replace('/[^a-z0-9.:-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) . urlPanel('claude_uso_api.php') . '?instalar=1');
    } catch (\Throwable $e) {
        error_log('api licencias: ' . $e->getMessage());
    }
}
$entrada = [];
if ($metodo === 'POST') {
    $crudo = (string)file_get_contents('php://input');
    $entrada = $crudo !== '' ? (json_decode($crudo, true) ?? null) : $_POST;
    if (!is_array($entrada)) apiError('El cuerpo no es un JSON válido.');
}
$exigir = function (string $m) use ($metodo): void {
    if ($metodo !== $m) apiError('Esta ruta va con ' . $m . '.', 405);
};

/* ---------- Lo que se repite ---------- */
$tareasRepo = new TareaRepo();
$miembros = (new MiembroRepo())->mapa();
$nombre = fn(int $mid) => (string)($miembros[$mid]['nombre'] ?? '');
$estados = Catalogo::estadosTarea();
$finales = Catalogo::estadosFinales();
$proyMapa = [];
foreach ((new ProyectoRepo())->todos() as $p) $proyMapa[(int)$p['id']] = $p;
// La clave del estado a partir de lo que llegue: «revision», «En revision», «en revisión»…
$claveEstado = function (string $v) use ($estados): string {
    $n = ImportadorTareas::norm($v);
    foreach ($estados as $k => $e) if ($n === ImportadorTareas::norm((string)$k) || $n === ImportadorTareas::norm((string)($e[0] ?? $e['label'] ?? ''))) return (string)$k;
    return '';
};
$etiqueta = fn(string $k) => (string)($estados[$k][0] ?? $estados[$k]['label'] ?? $k);
// Ítems del release de cada tarea (están en el ítem, no en la tarea)
$itemsDeTarea = [];
if (class_exists('Releases')) {
    foreach ((new JsonStore('rel_items'))->all() as $it) {
        foreach ((array)($it['tareas'] ?? []) as $tid) $itemsDeTarea[(int)$tid][] = (string)$it['codigo'];
    }
}
$base = (!empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/admin/api.php'))), '/') . '/';

$tareaApi = function (array $t, bool $detalle = false) use ($nombre, $etiqueta, $proyMapa, $itemsDeTarea, $base): array {
    $pid = (int)$t['proyecto_id'];
    $out = [
        'id'            => (int)$t['id'],
        'titulo'        => (string)($t['titulo'] ?? ''),
        'estado'        => (string)($t['estado'] ?? 'pendiente'),
        'estado_nombre' => $etiqueta((string)($t['estado'] ?? 'pendiente')),
        'prioridad'     => (string)($t['prioridad'] ?? ''),
        'proyecto'      => ['id' => $pid, 'nombre' => (string)($proyMapa[$pid]['nombre'] ?? '')],
        'asignados'     => array_values(array_filter(array_map($nombre, TareaRepo::asignadosDe($t)))),
        'colaboradores' => array_values(array_filter(array_map($nombre, array_keys(TareaRepo::colaboradoresDe($t))))),
        'fecha_inicio'  => (string)($t['fecha_inicio'] ?? ''),
        'fecha_limite'  => (string)($t['fecha_limite'] ?? ''),
        'completada_en' => (string)($t['completada_en'] ?? ''),
        // Completada: por_subir, pruebas (en el servidor de pruebas) o desplegado; '' si no lo está
        'entrega'       => TareaRepo::entregaDe($t),
        'item_release'  => $itemsDeTarea[(int)$t['id']] ?? [],
        'url'           => $base . 'proyecto.php?id=' . $pid . '&tarea=' . (int)$t['id'],
    ];
    if (!$detalle) return $out;
    $desc = (string)($t['descripcion'] ?? '');
    $out['descripcion'] = class_exists('HtmlRico') ? HtmlRico::texto($desc) : trim(html_entity_decode(strip_tags($desc), ENT_QUOTES, 'UTF-8'));
    $out['observaciones_pendientes'] = (int)(((new ObservacionRepo())->pendientesPorTarea($pid))[(int)$t['id']] ?? 0);
    $out['commits'] = array_values((array)($t['commits_api'] ?? []));
    $out['historial'] = array_map(fn($h) => [
        'cuando' => (string)($h['t'] ?? ''), 'tipo' => (string)($h['tipo'] ?? ''), 'de' => $h['de'] ?? null, 'a' => $h['a'] ?? null,
        'por' => $nombre((int)($h['por'] ?? 0)), 'motivo' => (string)($h['motivo'] ?? ''),
    ], array_slice(array_values((array)($t['historial'] ?? [])), -20));
    return $out;
};
// ¿Puede mover esta tarea? Como en el tablero: la suya, o administrador. El supervisor, nunca.
$puedeMover = fn(array $t) => !Auth::esSupervisor() && (Auth::esAdmin() || TareaRepo::tieneAsignado($t, $yoId));
$tareaVisible = function (int $id) use ($tareasRepo): array {
    $t = $id > 0 ? $tareasRepo->buscar($id) : null;
    if (!$t || !puedeVerProyecto((int)$t['proyecto_id'])) apiError('No existe la tarea #' . $id . ' o no es de tus proyectos.', 404);
    return $t;
};
// Cambia el estado como el tablero: fecha de completada, aviso a quien lleva el proyecto, Releases al día
$cambiarEstado = function (array $t, string $nuevo) use ($tareasRepo, $yoId): string {
    $antes = (string)($t['estado'] ?? 'pendiente');
    if ($nuevo === $antes) return '';
    TareaRepo::$motivo = 'Claude Code';
    $tareasRepo->actualizar((int)$t['id'], ['estado' => $nuevo] + completadaEn($nuevo, $antes));
    TareaRepo::$motivo = '';
    $aviso = avisarTareaTerminada($t, $antes, $nuevo, $yoId);
    relAlDia([(int)$t['id']]);
    chequearEntrega((int)$t['proyecto_id'], new ProyectoRepo(), $tareasRepo);
    return trim($aviso);
};

/* ---------- Requerimientos sueltos ---------- */
$reqRepo = new RequerimientoRepo();
$instMapaApi = class_exists('InstitucionRepo') ? (new InstitucionRepo())->mapa() : [];
$textoPlano = fn(string $h) => class_exists('HtmlRico') ? HtmlRico::texto($h) : trim(html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8'));
$reqApi = function (array $r, bool $detalle = false) use ($nombre, $instMapaApi, $textoPlano, $base): array {
    $estado = RequerimientoRepo::estadoValido($r['estado'] ?? '');
    $out = [
        'id'            => (int)$r['id'],
        'titulo'        => (string)($r['titulo'] ?? ''),
        'estado'        => $estado,
        'estado_nombre' => (string)(RequerimientoRepo::ESTADOS[$estado][0] ?? $estado),
        'cerrado'       => RequerimientoRepo::cerrado($r),
        'prioridad'     => (string)($r['prioridad'] ?? ''),
        'solicitante'   => (string)($r['solicitante'] ?? ''),
        'instituciones' => array_values(array_filter(array_map(fn($iid) => (string)($instMapaApi[$iid]['nombre'] ?? ''), RequerimientoRepo::institucionesDe($r)))),
        'asignados'     => array_values(array_filter(array_map($nombre, RequerimientoRepo::asignadosDe($r)))),
        'fecha_inicio'  => RequerimientoRepo::fechaInicio($r),
        'fecha_entrega' => RequerimientoRepo::fechaFin($r),
        'vencido'       => RequerimientoRepo::vencido($r),
        'cerrado_en'    => (string)($r['cerrado_en'] ?? ''),
        'url'           => $base . 'requerimiento.php?id=' . (int)$r['id'],
    ];
    if (!$detalle) return $out;
    $out['detalle'] = $textoPlano((string)($r['detalle'] ?? ''));
    $out['nota_cierre'] = (string)($r['nota_cierre'] ?? '');
    $out['adjuntos'] = array_values(array_filter(array_map(fn($a) => is_array($a) ? (string)($a['nombre'] ?? '') : (string)$a, (array)($r['adjuntos'] ?? []))));
    $out['observaciones'] = array_map(fn($o) => [
        'id' => $o['id'], 'de' => $nombre($o['autor']), 'cuando' => $o['creado'], 'texto' => $o['html'] ? $textoPlano($o['texto']) : $o['texto'],
        'responde_a' => $o['padre'] ?: null, 'corregir_hasta' => $o['vence'] ?: null, 'corregida' => $o['corregida'],
    ], array_slice(RequerimientoRepo::observacionesDe($r), -30));
    $out['historial'] = array_map(fn($h) => ['cuando' => (string)($h['fecha'] ?? ''), 'por' => $nombre((int)($h['quien'] ?? 0)), 'texto' => (string)($h['texto'] ?? '')],
        array_slice(RequerimientoRepo::historialDe($r), -20));
    return $out;
};
// Lo ve el administrador o quien lo tiene asignado (los colaboradores también quedan asignados)
$reqVisible = function (int $id) use ($reqRepo, $yoId): array {
    $r = $id > 0 ? $reqRepo->buscar($id) : null;
    if (!$r || (!Auth::esAdmin() && !RequerimientoRepo::tieneAsignado($r, $yoId))) apiError('No existe el requerimiento #' . $id . ' o no lo tienes asignado.', 404);
    return $r;
};

/* ---------- Tareas y requerimientos propios (las reglas viven en Actividades) ---------- */
// Lo que llega de un asistente: «Desarrollo», «desarrollo» o «Corrección de errores» → la clave
$tipoAct = function ($v): string {
    $n = ImportadorTareas::norm((string)$v);
    foreach (class_exists('Actividades') ? Actividades::TIPOS : [] as $k => $d) if ($n === ImportadorTareas::norm($k) || $n === ImportadorTareas::norm((string)$d[0])) return $k;
    return '';
};
// Por defecto se anota algo por hacer; «hecha» (o «hecho») si ya se hizo
$cuandoAct = fn($v): string => in_array(ImportadorTareas::norm((string)$v), ['hecha', 'hecho'], true) ? 'hecha' : 'por_hacer';
$exigirActividades = function (): void {
    if (!class_exists('Actividades')) apiError('Las tareas propias no están en este panel (falta lib/tasks/Actividades.php).', 404);
    if (Auth::esSupervisor()) apiError('El perfil de supervisor no registra actividades.', 403);
};

/* ---------- Rutas ---------- */
switch ($ruta) {
    case 'yo':
        $exigir('GET');
        apiFin(['ok' => true,
            'yo' => ['id' => $yoId, 'nombre' => (string)$yo['nombre'], 'email' => (string)($yo['email'] ?? ''), 'perfiles' => MiembroRepo::accesosDe($yo)],
            'proyectos' => array_values(array_map(fn($p) => ['id' => (int)$p['id'], 'nombre' => (string)$p['nombre']], soloProyectosVisibles(array_values($proyMapa)))),
            'estados' => array_map(fn($k) => ['clave' => (string)$k, 'nombre' => $etiqueta((string)$k)], array_keys($estados)),
            // Qué puede crear: tareas propias en estos proyectos (?r=propia) y, si gestiona, con el JSON de Planificar (?r=tareas)
            'crear' => [
                'con_planificar'    => Auth::esGestor(),
                'proyectos_propias' => class_exists('Actividades')
                    ? array_map(fn($id, $n) => ['id' => (int)$id, 'nombre' => $n], array_keys($pp = Actividades::proyectosPara($yoId)), $pp) : [],
                'tipos'             => class_exists('Actividades')
                    ? array_map(fn($k, $v) => ['clave' => (string)$k, 'nombre' => (string)$v[0]], array_keys(Actividades::TIPOS), Actividades::TIPOS) : [],
            ],
        ]);

    case 'tareas':
        if ($metodo === 'POST') {
            // Crear tareas con el JSON de Planificar (lo mismo que Planificar → Importar)
            if (!Auth::esGestor()) apiError('Con el JSON de Planificar crean tareas el administrador y el Scrum Master. Tú creas las tuyas con POST ?r=propia '
                . '{"proyecto_id":N, "titulo":"…", "tipo":"desarrollo", "detalle":"…", "cuando":"por_hacer", "fecha":"AAAA-MM-DD"}: quedan asignadas a ti, '
                . 'directo. Los proyectos y los tipos están en ?r=yo (crear).', 403);
            $imp = new ImportadorTareas(new ProyectoRepo(), new MiembroRepo(), $tareasRepo);
            $imp->origen = 'api';
            $soloValidar = !empty($entrada['validar']);
            $rep = $imp->procesar($entrada, $soloValidar, !empty($entrada['actualizar']), Auth::esAdmin() ? null : array_keys(alcanceProyectos() ?? []));
            apiFin(['ok' => (bool)$rep['ok'], 'validado' => $soloValidar, 'creadas' => (int)($rep['creadas'] ?? 0), 'actualizadas' => (int)($rep['actualizadas'] ?? 0),
                'amarradas' => (int)($rep['amarradas'] ?? 0), 'tareas' => $rep['tareas'] ?? [], 'errores' => $rep['errores'] ?? [],
                'avisos' => array_values(array_filter(array_map(fn($f) => $f['avisos'] ? ['titulo' => $f['titulo'], 'avisos' => $f['avisos']] : null, (array)($rep['filas'] ?? []))))],
                $rep['ok'] ? 200 : 422);
        }
        $exigir('GET');
        $todas = !empty($_GET['todas']);
        $fProy = (int)($_GET['proyecto'] ?? 0);
        $fEst = isset($_GET['estado']) ? $claveEstado((string)$_GET['estado']) : '';
        if (isset($_GET['estado']) && $fEst === '') apiError('Estado desconocido. Usa: ' . implode(', ', array_keys($estados)) . '.');
        $q = ImportadorTareas::norm((string)($_GET['q'] ?? ''));
        $conTerminadas = !empty($_GET['terminadas']) || ($fEst !== '' && in_array($fEst, $finales, true));
        $desdeT = (string)($_GET['desde'] ?? '');
        if ($desdeT !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $desdeT)) apiError('«desde» va como AAAA-MM-DD.');
        $lista = [];
        foreach ($tareasRepo->todas() as $t) {
            $pid = (int)$t['proyecto_id'];
            if ($fProy && $pid !== $fProy) continue;
            if (!$todas && !TareaRepo::tieneAsignado($t, $yoId)) continue;
            if ($fEst !== '' && ($t['estado'] ?? '') !== $fEst) continue;
            if (!$conTerminadas && in_array($t['estado'] ?? '', $finales, true)) continue;
            if ($desdeT !== '' && substr((string)($t['creado'] ?? ''), 0, 10) < $desdeT && substr((string)($t['completada_en'] ?? ''), 0, 10) < $desdeT) continue;
            if ($q !== '' && !str_contains(ImportadorTareas::norm('#' . $t['id'] . ' ' . ($t['titulo'] ?? '') . ' ' . strip_tags((string)($t['descripcion'] ?? ''))), $q)) continue;
            if (!puedeVerProyecto($pid)) continue;
            $lista[] = $t;
        }
        usort($lista, fn($a, $b) => [($a['fecha_limite'] ?? '') ?: '9999', (int)$a['id']] <=> [($b['fecha_limite'] ?? '') ?: '9999', (int)$b['id']]);
        apiFin(['ok' => true, 'total' => count($lista), 'tareas' => array_map($tareaApi, array_slice($lista, 0, 200))]);

    case 'tarea':
        $exigir('GET');
        apiFin(['ok' => true, 'tarea' => $tareaApi($tareaVisible((int)($_GET['id'] ?? 0)), true)]);

    case 'items':
        $exigir('GET');
        if (!class_exists('Releases')) apiError('El módulo de Releases no está en este panel.', 404);
        $fEq = ImportadorTareas::norm((string)($_GET['equipo'] ?? ''));
        $fRel = strtoupper(trim((string)($_GET['release'] ?? '')));
        $items = [];
        foreach (Releases::items() as $it) {
            if ($fEq !== '' && ImportadorTareas::norm((string)$it['equipo']) !== $fEq) continue;
            if ($fRel !== '' && strtoupper((string)$it['release']) !== $fRel) continue;
            $items[] = ['codigo' => (string)$it['codigo'], 'titulo' => (string)$it['titulo'], 'release' => (string)$it['release'], 'equipo' => (string)$it['equipo'],
                        'inicio' => (string)($it['inicio'] ?? ''), 'fin' => (string)($it['fin'] ?? ''), 'estado' => (string)($it['estado'] ?? ''), 'avance' => (int)($it['avance'] ?? 0),
                        'alcance' => (string)($it['alcance'] ?? '')];
        }
        apiFin(['ok' => true, 'total' => count($items), 'items' => $items]);

    case 'estado':
        $exigir('POST');
        $t = $tareaVisible((int)($entrada['id'] ?? 0));
        if (!$puedeMover($t)) apiError('Solo puedes cambiar el estado de tus tareas.', 403);
        $nuevo = $claveEstado((string)($entrada['estado'] ?? ''));
        if ($nuevo === '') apiError('Estado desconocido. Usa: ' . implode(', ', array_keys($estados)) . '.');
        $aviso = $cambiarEstado($t, $nuevo);
        apiFin(['ok' => true, 'mensaje' => 'La tarea #' . (int)$t['id'] . ' quedó en «' . $etiqueta($nuevo) . '».' . ($aviso !== '' ? ' ' . $aviso : ''),
                'tarea' => $tareaApi($tareasRepo->buscar((int)$t['id']) ?? $t)]);

    case 'commit':
        $exigir('POST');
        $t = $tareaVisible((int)($entrada['id'] ?? 0));
        if (!$puedeMover($t) && !puedeGestionar((int)$t['proyecto_id'])) apiError('Solo puedes asociar commits a tus tareas.', 403);
        $sha = strtolower(trim((string)($entrada['sha'] ?? '')));
        if (!preg_match('/^[0-9a-f]{7,40}$/', $sha)) apiError('Falta el sha del commit (7 a 40 caracteres hexadecimales).');
        $url = trim((string)($entrada['url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = '';
        $mensaje = mb_substr(trim(strtok((string)($entrada['mensaje'] ?? ''), "\n") ?: ''), 0, 300);
        $commits = array_values(array_filter((array)($t['commits_api'] ?? []), fn($c) => !str_starts_with((string)($c['sha'] ?? ''), substr($sha, 0, 7))));
        $fechaC = preg_match('/^\d{4}-\d{2}-\d{2}/', (string)($entrada['fecha'] ?? '')) ? substr((string)$entrada['fecha'], 0, 10) : '';
        $commits[] = ['sha' => substr($sha, 0, 40), 'mensaje' => $mensaje, 'url' => $url, 'repo' => mb_substr(trim((string)($entrada['repo'] ?? '')), 0, 80),
                      'rama' => mb_substr(trim((string)($entrada['rama'] ?? '')), 0, 120), 'autor' => (string)$yo['nombre'], 'fecha' => date('Y-m-d H:i'), 'fecha_commit' => $fechaC];
        $tareasRepo->actualizar((int)$t['id'], ['commits_api' => array_slice($commits, -300)]);
        $msg = 'Commit ' . substr($sha, 0, 7) . ' asociado a la tarea #' . (int)$t['id'] . '.';
        if (trim((string)($entrada['estado'] ?? '')) !== '') {
            // Con estado: lo pide quien llama (si puede mover la tarea)
            $nuevo = $claveEstado((string)$entrada['estado']);
            if ($nuevo === '') apiError('Commit asociado, pero el estado «' . $entrada['estado'] . '» no existe.');
            if (!$puedeMover($t)) apiError('Commit asociado, pero solo puedes cambiar el estado de tus tareas.', 403);
            $aviso = $cambiarEstado($tareasRepo->buscar((int)$t['id']) ?? $t, $nuevo);
            $msg .= ' Quedó en «' . $etiqueta($nuevo) . '».' . ($aviso !== '' ? ' ' . $aviso : '');
        } elseif ($mensaje !== '') {
            // Sin estado: las palabras del estándar (#id, closes #id…), solo hacia adelante, como al leer el repo
            $movidas = AutoEstado::aplicar((int)$t['proyecto_id'], [['sha' => $sha, 'msg' => $mensaje]]);
            foreach ($movidas as $mv) if ((int)$mv['tarea'] === (int)$t['id']) $msg .= ' Pasó a «' . $etiqueta((string)$mv['a']) . '».';
            if ($movidas) relAlDia(array_map(fn($mv) => (int)$mv['tarea'], $movidas));
        }
        apiFin(['ok' => true, 'mensaje' => $msg, 'tarea' => $tareaApi($tareasRepo->buscar((int)$t['id']) ?? $t, true)]);

    case 'commits':
        // Varios commits de una vez (lo de meses atrás): se asocian SIN mover las tareas
        $exigir('POST');
        $lista = (array)($entrada['commits'] ?? []);
        if (!$lista) apiError('Manda {"commits":[{"id":N,"sha":"…","mensaje":"…","url":"…","repo":"…","fecha":"AAAA-MM-DD"}, …]}.');
        if (count($lista) > 300) apiError('Como máximo 300 commits por llamada; manda el resto en otra.');
        $res = [];
        $porTarea = [];
        foreach (array_values($lista) as $i => $c) {
            $c = (array)$c;
            $tid = (int)($c['id'] ?? 0);
            $sha = strtolower(trim((string)($c['sha'] ?? '')));
            $t = $tid > 0 ? $tareasRepo->buscar($tid) : null;
            if (!$t || !puedeVerProyecto((int)$t['proyecto_id'])) { $res[] = ['i' => $i, 'id' => $tid, 'sha' => substr($sha, 0, 7), 'ok' => false, 'error' => 'No existe la tarea o no la ves.']; continue; }
            if (!$puedeMover($t) && !puedeGestionar((int)$t['proyecto_id'])) { $res[] = ['i' => $i, 'id' => $tid, 'sha' => substr($sha, 0, 7), 'ok' => false, 'error' => 'No es tu tarea.']; continue; }
            if (!preg_match('/^[0-9a-f]{7,40}$/', $sha)) { $res[] = ['i' => $i, 'id' => $tid, 'sha' => $sha, 'ok' => false, 'error' => 'sha inválido.']; continue; }
            $url = trim((string)($c['url'] ?? ''));
            $porTarea[$tid][] = ['sha' => substr($sha, 0, 40), 'mensaje' => mb_substr(trim(strtok((string)($c['mensaje'] ?? ''), "\n") ?: ''), 0, 300),
                'url' => preg_match('#^https?://#i', $url) ? $url : '', 'repo' => mb_substr(trim((string)($c['repo'] ?? '')), 0, 80),
                'rama' => mb_substr(trim((string)($c['rama'] ?? '')), 0, 120), 'autor' => (string)$yo['nombre'], 'fecha' => date('Y-m-d H:i'),
                'fecha_commit' => preg_match('/^\d{4}-\d{2}-\d{2}/', (string)($c['fecha'] ?? '')) ? substr((string)$c['fecha'], 0, 10) : ''];
            $res[] = ['i' => $i, 'id' => $tid, 'sha' => substr($sha, 0, 7), 'ok' => true];
        }
        $nuevos = 0;
        foreach ($porTarea as $tid => $cs) {
            $t = $tareasRepo->buscar($tid);
            $ya = (array)($t['commits_api'] ?? []);
            $antes = array_map(fn($x) => substr((string)($x['sha'] ?? ''), 0, 7), $ya);
            foreach ($cs as $c) {
                if (in_array(substr($c['sha'], 0, 7), $antes, true)) continue;   // ya estaba
                $ya[] = $c;
                $antes[] = substr($c['sha'], 0, 7);
                $nuevos++;
            }
            $tareasRepo->actualizar($tid, ['commits_api' => array_slice($ya, -300)]);
        }
        apiFin(['ok' => true, 'mensaje' => $nuevos . ' commit(s) nuevos asociados a ' . count($porTarea) . ' tarea(s); los que ya estaban no se repiten. Ninguna tarea cambió de estado.',
                'resultados' => $res]);

    case 'requerimientos':
        $exigir('GET');
        $todosReq = !empty($_GET['todos']);
        if ($todosReq && !Auth::esAdmin()) apiError('Ver todos los requerimientos es del administrador; sin «todos=1» ves los tuyos.', 403);
        $fEstR = (string)($_GET['estado'] ?? 'abiertos');
        if (!in_array($fEstR, ['abiertos', 'cerrados', 'todos'], true)) apiError('Estado: abiertos (por defecto), cerrados o todos.');
        $qR = ImportadorTareas::norm((string)($_GET['q'] ?? ''));
        $listaR = [];
        foreach ($reqRepo->todos() as $r) {
            if (!$todosReq && !RequerimientoRepo::tieneAsignado($r, $yoId)) continue;
            $cerradoR = RequerimientoRepo::cerrado($r);
            if (($fEstR === 'abiertos' && $cerradoR) || ($fEstR === 'cerrados' && !$cerradoR)) continue;
            if ($qR !== '' && !str_contains(ImportadorTareas::norm('#' . $r['id'] . ' ' . ($r['titulo'] ?? '') . ' ' . $textoPlano((string)($r['detalle'] ?? '')) . ' ' . ($r['solicitante'] ?? '')), $qR)) continue;
            $listaR[] = $r;
        }
        // Lo que vence antes, arriba; sin fecha, al final
        usort($listaR, fn($a, $b) => [RequerimientoRepo::fechaFin($a) ?: '9999', (int)$a['id']] <=> [RequerimientoRepo::fechaFin($b) ?: '9999', (int)$b['id']]);
        apiFin(['ok' => true, 'total' => count($listaR), 'requerimientos' => array_map($reqApi, array_slice($listaR, 0, 200))]);

    case 'requerimiento':
        $exigir('GET');
        apiFin(['ok' => true, 'requerimiento' => $reqApi($reqVisible((int)($_GET['id'] ?? 0)), true)]);

    case 'req_terminar':
        // Como «Marcar terminado» de la bandeja: lo marca quien lo tiene asignado (o el
        // administrador), con una nota de cómo quedó. Sin commits: muchos son de repos
        // (Gitea de las instituciones) que el panel no alcanza a leer.
        $exigir('POST');
        $r = $reqVisible((int)($entrada['id'] ?? 0));
        if (!RequerimientoRepo::tieneAsignado($r, $yoId) && !Auth::esAdmin()) apiError('Solo quien lo tiene asignado puede marcarlo terminado.', 403);
        if (($r['estado'] ?? '') === 'cancelado') apiError('El requerimiento #' . (int)$r['id'] . ' se canceló: ya no hay que hacerlo.', 409);
        if (RequerimientoRepo::cerrado($r)) apiError('El requerimiento #' . (int)$r['id'] . ' ya estaba cerrado.', 409);
        $notaR = mb_substr(trim((string)($entrada['nota'] ?? '')), 0, 600);
        $reqRepo->actualizar((int)$r['id'], ['estado' => 'hecho', 'nota_cierre' => $notaR, 'cerrado_por' => $yoId, 'cerrado_en' => date('Y-m-d H:i')]);
        $rAct = $reqRepo->buscar((int)$r['id']) ?? $r;
        $retR = class_exists('ReqSeguimiento') ? ReqSeguimiento::retraso($rAct) : null;
        $reqRepo->anotar((int)$r['id'], $yoId, 'Lo marcó terminado desde su asistente de código'
            . ($retR ? ' con ' . $retR . ' día' . ($retR === 1 ? '' : 's') . ' de retraso' : ($retR === 0 ? ' a tiempo' : ''))
            . ($notaR !== '' ? ': ' . mb_substr($notaR, 0, 200) : '.'));
        $avisoR = function_exists('notificarReqTerminado') ? notificarReqTerminado($rAct, $yo, new MiembroRepo(), $notaR) : '';
        apiFin(['ok' => true, 'mensaje' => 'El requerimiento #' . (int)$r['id'] . ' quedó terminado.' . $avisoR,
                'requerimiento' => $reqApi($reqRepo->buscar((int)$r['id']) ?? $rAct, true)]);

    case 'propia':
        // Tareas propias, como «Registrar actividad → Tarea propia» del panel: cualquiera del equipo, en un
        // proyecto donde participa, asignada a sí mismo. Pasa el filtro de relevancia («tomé café» no cuenta)
        // y va directo a su informe semanal: lo que hace y nadie le pidió, sin validación de nadie.
        $exigir('POST');
        $exigirActividades();
        $lote = is_array($entrada['tareas'] ?? null);
        $filas = $lote ? array_values($entrada['tareas']) : [$entrada];
        if (!$filas || ($lote && !$entrada['tareas'])) apiError('Manda {"proyecto_id":N, "titulo":"…", "tipo":"…", "detalle":"…", "cuando":"por_hacer", "fecha":"AAAA-MM-DD"} o {"tareas":[…]}.');
        if (count($filas) > 20) apiError('Como máximo 20 tareas por llamada; manda el resto en otra.');
        $misProy = Actividades::proyectosPara($yoId);
        $res = [];
        foreach ($filas as $i => $f) {
            if (!is_array($f)) { $res[] = ['i' => $i, 'ok' => false, 'error' => 'Cada tarea va como un objeto.']; continue; }
            // El proyecto por id o por nombre
            $pid = (int)($f['proyecto_id'] ?? (is_numeric($f['proyecto'] ?? null) ? $f['proyecto'] : 0));
            if (!$pid && is_string($f['proyecto'] ?? null)) {
                foreach ($misProy as $idP => $nomP) if (ImportadorTareas::norm($nomP) === ImportadorTareas::norm($f['proyecto'])) $pid = (int)$idP;
            }
            $t = Actividades::crearPropia($yo, [
                'proyecto_id' => $pid, 'titulo' => (string)($f['titulo'] ?? ''), 'tipo' => $tipoAct($f['tipo'] ?? ''),
                'detalle' => (string)($f['detalle'] ?? $f['descripcion'] ?? ''), 'cuando' => $cuandoAct($f['cuando'] ?? ''), 'fecha' => (string)($f['fecha'] ?? ''),
            ]);
            if (is_string($t)) { $res[] = ['i' => $i, 'ok' => false, 'titulo' => (string)($f['titulo'] ?? ''), 'error' => $t]; continue; }
            // Para saber después que llegó por el asistente (en el tablero dice «tarea propia, desde Claude Code»)
            (new JsonStore('tareas'))->update((int)$t['id'], ['actividad' => ['via' => 'api'] + (array)($t['actividad'] ?? [])]);
            $res[] = ['i' => $i, 'ok' => true, 'tarea' => $tareaApi($tareasRepo->buscar((int)$t['id']) ?? $t),
                'mensaje' => 'Tarea #' . (int)$t['id'] . ' creada y asignada a ti. Ya está en el tablero y va a tu informe semanal.'];
        }
        $okN = count(array_filter($res, fn($x) => $x['ok']));
        if (!$lote) {
            $x = $res[0];
            if (!$x['ok']) apiError($x['error'], 422);
            unset($x['i']);
            apiFin(['ok' => true] + $x);
        }
        apiFin(['ok' => $okN === count($res), 'creadas' => $okN, 'con_error' => count($res) - $okN, 'resultados' => $res], $okN ? 200 : 422);

    case 'req_propio':
        // Un requerimiento suelto que la persona atendió o va a atender (lo que le pidieron fuera de un proyecto).
        // Queda asignado a ella, directo, como en «Registrar actividad → Requerimiento propio». Sin solicitante: iniciativa propia.
        $exigir('POST');
        $exigirActividades();
        $r = Actividades::crearReqPropio($yo, [
            'titulo' => (string)($entrada['titulo'] ?? ''), 'solicitante' => (string)($entrada['solicitante'] ?? ''), 'tipo' => $tipoAct($entrada['tipo'] ?? ''),
            'detalle' => (string)($entrada['detalle'] ?? $entrada['descripcion'] ?? ''), 'cuando' => $cuandoAct($entrada['cuando'] ?? ''), 'fecha' => (string)($entrada['fecha'] ?? ''),
        ]);
        if (is_string($r)) apiError($r, 422);
        apiFin(['ok' => true,
            'mensaje' => 'Requerimiento #' . (int)$r['id'] . ' creado y asignado a ti. Va a tu informe semanal.',
            'requerimiento' => $reqApi($r, true)]);

    default:
        apiFin(['ok' => false, 'error' => 'Ruta desconocida.', 'rutas' => [
            'GET ?r=yo', 'GET ?r=tareas[&todas=1][&proyecto=ID][&estado=…][&q=…][&terminadas=1]', 'GET ?r=tarea&id=N',
            'GET ?r=items[&equipo=…][&release=…]', 'POST ?r=estado {id, estado}', 'POST ?r=commit {id, sha, mensaje, url, repo, rama, fecha, estado}',
            'POST ?r=commits {commits:[{id, sha, mensaje, url, repo, fecha}, …]} (sin mover las tareas)', 'GET ?r=tareas&terminadas=1&desde=AAAA-MM-DD',
            'POST ?r=tareas {tareas:[…], validar} (administrador o Scrum Master)',
            'POST ?r=propia {proyecto_id, titulo, tipo, detalle, cuando: por_hacer|hecha, fecha} o {tareas:[…]}',
            'POST ?r=req_propio {titulo, solicitante (opcional), tipo, detalle, cuando: por_hacer|hecha, fecha}',
            'GET ?r=requerimientos[&estado=abiertos|cerrados|todos][&q=…][&todos=1]', 'GET ?r=requerimiento&id=N', 'POST ?r=req_terminar {id, nota}',
        ]], 404);
}
