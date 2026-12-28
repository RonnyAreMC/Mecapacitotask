<?php
/**
 * Punto unico de entrada para todas las acciones POST del panel.
 * Cada accion valida, ejecuta sobre el repositorio y redirige con flash.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
// Notificaciones (campana) y pedidos entre equipos. Fuera de bootstrap a
// propósito: si al subir por FTP falta alguno, solo se pierde eso.
foreach (['notifications/Notificaciones', 'tasks/Pedidos', 'mail/Correo', 'notifications/Push', 'help/Tutoriales', 'notifications/Whatsapp', 'requirements/ReqCorreo', 'mail/CorreoCopias', 'mail/TareasCorreo', 'requirements/ReqSeguimiento', 'requirements/req_avisos', 'apis/Apis', 'firmas/Firmas', 'firmas/InformeSemanal'] as $moduloNuevo) {
    if (is_file(__DIR__ . '/lib/' . $moduloNuevo . '.php')) require_once __DIR__ . '/lib/' . $moduloNuevo . '.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('index.php');
}

// Si el envio supero post_max_size, PHP descarta TODO el formulario en silencio
// (por eso "no guarda ni el nombre"). Avisamos claramente en vez de ignorarlo.
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    redirigir(
        paginaOrigen(),
        'El envío supera el límite del servidor (' . ini_get('post_max_size') . '), probablemente por una foto muy pesada. No se guardó nada.',
        'error'
    );
}

$accion = $_POST['accion'] ?? '';

/* ---------- Control de acceso por acción ----------
   públicas      : sin sesión (login y primer acceso)
   cualquiera    : con sesión iniciada (salir, anotar observaciones)
   resto         : solo administrador                                     */
// Recuperar la contraseña: sin sesión, con un código de 6 dígitos (WhatsApp o correo)
$accionesPublicas   = ['auth_login', 'auth_identificar', 'solicitud_registrar', 'auth_recuperar_pedir', 'auth_recuperar_cambiar'];
// Los intercambios los pide y responde la propia gente, no un administrador:
// cada accion comprueba por dentro que la tarea sea suya.
$accionesDeCualquiera = [
    'auth_logout', 'obs_crear', 'perfil_guardar', 'mis_tareas_json', 'proyecto_tareas_json', 'contexto_tareas_json',
    // El token de la API para Claude Code: cada quien el suyo (Mi perfil)
    'api_token_crear', 'api_token_quitar',
    // APIs de la empresa (apis.php): copiar la clave de una que puede ver (dentro: Apis::puedeVer)
    'apis_copiar',
    // El año viejo compartido (Año nuevo): cada quien suma sus golpes y ve la tabla
    'anioviejo_golpes',
    // Colorimetría: anota el SM o el PO del proyecto (Colorimetria::puedeMedir lo revisa)
    'col_medir',
    'reunion_transcripcion', 'tarea_estado', 'tarea_crear', 'tarea_editar',
    // Dónde está la tarea completada (dentro: UI::puedeMarcarEntrega)
    'tarea_entrega',
    // Quien depende de una tarea de otro equipo puede recordarle por correo
    // (dentro se comprueba que participe en su proyecto y que la dep sea real).
    'dep_recordar',
    // Los impedimentos de una tarea (su ficha): los anota cualquiera del proyecto
    'imp_crear', 'imp_resolver',
    // El responsable de un requerimiento suelto puede marcarlo terminado desde
    // su bandeja, y anotar observaciones en el que tenga asignado (dentro se
    // comprueba que sea suyo).
    'req_terminar', 'req_observar',
    // Agregar documentos a un requerimiento (también después de terminado): quien
    // lo gestiona o lo tiene asignado (dentro se comprueba; el supervisor queda fuera).
    'req_adjuntar',
    // Marcar una corrección (observación con plazo) como corregida: quien lo tiene o el administrador
    'req_obs_estado',
    // Quien tiene un requerimiento suma a un colaborador (solo eso: no cambia
    // fechas ni quita a nadie). Dentro se comprueba que lo tenga asignado.
    'req_colaborador',
    // Lo mismo en una tarea: quien la tiene suma a quien le ayuda (dentro se comprueba)
    'tarea_colaborador',
    // Quien sube los cambios al servidor de pruebas suele ser un colaborador
    // sin permisos de gestion: el encargado se comprueba con puedeDesplegar().
    'deploy_registrar',
    // El Scrum Master gestiona reuniones de SUS proyectos (cada acción verifica
    // puedeGestionar por dentro; un lector queda fuera igual).
    'reunion_crear', 'reunion_editar', 'reunion_eliminar', 'reunion_choque', 'reunion_agenda',
    'intercambio_crear', 'intercambio_responder', 'intercambio_cancelar',
    // Traspasar las tareas de alguien a otra persona: dentro, puedeGestionarTareas por tarea (reqs, solo admin)
    'tareas_traspasar',
    // El horario de reuniones fijas lo escribe quien lleva cada proyecto (su
    // Scrum Master o su PO); dentro se comprueba con puedeHorarioDelProyecto().
    'rfija_crear', 'rfija_editar', 'rfija_eliminar',
    // IA: administrador y Scrum Master. Cada acción comprueba por dentro el
    // perfil (IA::puedeUsar) y que el proyecto sea suyo (puedeGestionar).
    'ia_plan_documento', 'ia_plan_descripcion', 'ia_acta', 'ia_acta_hay', 'ia_req_texto', 'ia_obs_redaccion', 'ia_obs_adjunto', 'ia_obs_resumen',
    'ia_tarea_descripcion', 'ia_tarea_desglose', 'ia_tarea_dependencias', 'ia_crear_tareas',
    'ia_deploy_notas', 'ia_daily',
    // Campana: cada quien marca las suyas. Pedidos entre equipos: los hace y
    // responde la propia gente (dentro se comprueba quién puede qué).
    'notif_leer_todas', 'pedido_crear', 'pedido_responder', 'pedido_estado',
    // Cada quien guarda su teléfono cuando el panel se lo pide al entrar
    'perfil_telefono',
    // La ventana del tutorial («Avisar a todos»): cada quien marca que ya lo vio o la cerró
    'tutorial_visto',
    // Correo InnoTech: cada persona maneja SOLO su buzón (dentro se usa la
    // sesión de quien entró). correo_conf queda para el administrador.
    'correo_conectar', 'correo_desconectar', 'correo_enviar', 'correo_marcar', 'correo_marcar_varios', 'correo_leidos', 'correo_eliminar',
    // Notificaciones nativas: cada persona anota y quita SUS dispositivos
    'push_suscribir', 'push_quitar', 'push_prefs', 'push_prueba',
    // Releases: los ven los editores y los Scrum Master; cada acción comprueba
    // por dentro quién puede qué (Releases::puedeVer, puedeEditar o SM del equipo).
    'rel_importar', 'rel_item_guardar', 'rel_item_tareas', 'rel_item_borrar', 'rel_tarea_crear', 'rel_equipo_guardar',
    'rel_release_guardar', 'rel_hito_guardar', 'rel_hito_borrar', 'rel_revision_guardar', 'rel_revision_borrar', 'rel_revision_externo',
    'rel_ia_aplicar', 'rel_conf_guardar', 'rel_ia_revision', 'rel_ia_equipo', 'rel_ia_general', 'rel_ia_reorganizar', 'rel_reorganizar_aplicar', 'rel_sembrar', 'rel_reuniones_equipo',
    'rel_daily_registrar', 'rel_daily_zoom', 'rel_daily_reunion',
    // Backlog (pestaña Sprints del proyecto): su PO, su SM o el administrador; cada acción lo revisa
    'bl_historia_guardar', 'bl_historia_mover', 'bl_historia_borrar', 'bl_sprints_conf', 'bl_planificacion', 'bl_planificacion_borrar', 'bl_planificacion_calcular', 'bl_importar', 'bl_ia_tareas', 'bl_tareas_repartir',
    // El sprint del proyecto (sprint.php): objetivo, capacidad, retrospectiva y DoR; también su PO, su SM o el admin
    'bl_sprint_plan', 'bl_sprint_retro', 'bl_sprint_accion', 'bl_dor_conf',
    // Firma de documentos: cada quien su firma; en los documentos, cada acción
    // comprueba por dentro su turno o que el documento sea suyo (Firmas::*)
    'firma_mia_guardar', 'firma_mia_quitar', 'firma_cert_guardar', 'firma_cert_olvidar', 'informe_generar_mio', 'informe_editar', 'firma_doc_crear', 'firma_doc_editar', 'firma_doc_enviar', 'firma_doc_firmar', 'firma_masiva', 'firma_doc_rechazar', 'firma_doc_eliminar',
    // Mesa de ayuda: la coordinación no siempre es administradora (dentro: MesaAyuda::puedeEditar)
    'mesa_sala', 'mesa_cuenta', 'mesa_clave', 'mesa_turno',
    // Actividades complementarias: cada quien las suyas; validar, quien lleva el proyecto (dentro: Actividades::*)
    'act_propia', 'act_req', 'act_participar', 'act_validar',
    // Recursos de diseño: los administran Diseñadores y el admin (dentro: Diseno::puedeAdministrar)
    'diseno_guardar', 'diseno_quitar',
    // Planificación estratégica: gerencia, subgerencia, coordinaciones y admin (dentro: Perfiles::puedePlanificar)
    'plan_ia', 'plan_item_guardar', 'plan_item_estado', 'plan_item_quitar', 'plan_item_requerimiento',
];

if (!in_array($accion, $accionesPublicas, true)) {
    if (in_array($accion, $accionesDeCualquiera, true)) {
        Auth::requiereLogin();
    } else {
        Auth::requiereAdmin();
    }
}

$proyectos = new ProyectoRepo();
$miembros  = new MiembroRepo();
$tareas    = new TareaRepo();

/**
 * Aviso en la campana de la barra de arriba, aparte del correo: sale aunque el
 * correo no esté configurado. Nadie se avisa a sí mismo. Si lib/notifications/Notificaciones.php
 * no está en el servidor, no hace nada.
 */
function avisoPanel(array $para, string $tipo, string $titulo, string $texto = '', string $url = '', int $de = -1): void
{
    if (class_exists('Notif')) Notif::crear($para, $tipo, $titulo, $texto, $url, $de);
}

/**
 * Releases: crea la reunión virtual de una revisión en el proyecto del equipo,
 * igual que «Nueva reunión» (Zoom, Meet o enlace según Ajustes → Reuniones):
 * la agenda en el calendario de cada invitado y avisa por WhatsApp o correo.
 * Devuelve la reunión creada o el texto del error.
 */
function relCrearReunion(array $rev, int $pid, array $invitados, string $pedida, string $enlace, ProyectoRepo $proyectos, MiembroRepo $miembros): array|string
{
    $p = $proyectos->buscar($pid);
    if (!$p) return 'El equipo no tiene un proyecto del panel donde crear la reunión (Releases → Ajustes → Equipos).';
    if (!puedeReunionesDelProyecto($pid)) return 'Solo crean reuniones en «' . $p['nombre'] . '» su Scrum Master, su PO o el administrador.';
    $plataforma = Reuniones::resolverPlataforma($pedida, $p);
    if ($plataforma === '') return 'No hay ninguna plataforma de reuniones configurada (Ajustes → Reuniones).';
    [$hIni, $dur] = Releases::horario((string)($rev['hora'] ?? ''), (int)($rev['duracion'] ?? Reuniones::duracionDefecto()));
    if ((int)($rev['duracion'] ?? 0) > 0) $dur = (int)$rev['duracion'];
    $inicio = $rev['fecha'] . ' ' . $hIni;
    $topic = 'Revisión ' . $rev['equipo'] . ' · ' . date('d/m', strtotime($rev['fecha'])) . (($rev['titulo'] ?? '') !== '' ? ' · ' . mb_substr($rev['titulo'], 0, 120) : '');
    $reuniones = new ReunionRepo();
    $base = ['proyecto_id' => $pid, 'creador_id' => (int)(Auth::usuario()['id'] ?? 0), 'topic' => $topic, 'inicio' => $inicio,
             'duracion' => $dur, 'invitados' => $invitados, 'recurrente' => false, 'dias' => [], 'hasta' => ''];
    if ($plataforma === 'enlace') {
        if (!filter_var($enlace, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $enlace)) return 'Pega el enlace de la reunión (tiene que empezar por https://).';
        $reu = $reuniones->crear($base + ['plataforma' => 'enlace', 'join_url' => $enlace]);
    } elseif ($plataforma === 'meet') {
        $refresh = (string)(Auth::usuario()['gcal_refresh'] ?? '');
        if ($refresh === '') return 'Para crear reuniones de Meet, primero conecta tu Google en Mi perfil → «Conectar mi calendario».';
        $emails = [];
        foreach ($invitados as $mid) { $m = $miembros->buscar($mid); if ($m && !empty($m['email'])) $emails[] = $m['email']; }
        $creada = GoogleCalendar::crearMeet($refresh, ['topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur, 'invitados' => $emails, 'dias' => [], 'hasta' => '']);
        if (isset($creada['error'])) return $creada['error'] === 'sin_conexion' ? 'Conecta tu Google en Mi perfil para crear reuniones de Meet.' : (string)$creada['error'];
        $reu = $reuniones->crear($base + ['plataforma' => 'meet', 'gcal_event' => (string)($creada['event'] ?? ''), 'join_url' => (string)($creada['meet'] ?? '')]);
    } else {
        if (!Zoom::listo()) return 'Zoom no está configurado (Ajustes → Zoom).';
        // La primera cuenta (licencia) de Zoom libre a esa hora
        $libreR = Reuniones::cuentaLibre($inicio, $dur);
        if ($libreR['cuenta'] === null) return Reuniones::textoSinCuenta($libreR, $dur);
        Zoom::usar($libreR['cuenta']);
        $creada = Zoom::crearReunion(['topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur, 'dias' => [], 'hasta' => '']);
        if (isset($creada['error'])) return (string)$creada['error'];
        $reu = $reuniones->crear($base + ['plataforma' => 'zoom', 'zoom_id' => (string)($creada['id'] ?? ''), 'join_url' => $creada['join_url'] ?? '',
                                          'start_url' => $creada['start_url'] ?? '', 'password' => $creada['password'] ?? '', 'zoom_cuenta' => $libreR['cuenta']]);
    }
    // Lo mismo que una reunión hecha a mano: calendarios, campana, WhatsApp o correo
    try {
        agendarReunionEnCalendarios($reuniones->buscar((int)$reu['id']), $p, $miembros, $reuniones);
        $volverR = 'releases.php?v=revision&id=' . (int)$rev['id'];
        avisoPanel($invitados, 'reunion', 'Te invitaron a una revisión', $topic . ' · ' . $inicio, $volverR);
        $paraCorreo = $invitados;
        if (class_exists('Whatsapp') && Whatsapp::activo()) {
            [, $sinTel] = Whatsapp::avisarReunion($reu, $invitados, $p, 'nueva', (int)(Auth::usuario()['id'] ?? 0));
            $paraCorreo = array_map(fn($m) => (int)$m['id'], $sinTel);
        }
        if (Mailer::listo()) foreach ($paraCorreo as $mid) { $m = $miembros->buscar($mid); if ($m) Mailer::notificarReunion($reu, $m, $p); }
    } catch (Throwable $e) { /* la reunión ya quedó creada */ }
    return $reu + ['proyecto_id' => $pid];
}

/**
 * La revisión cambió de día u hora: si tiene una reunión suelta del panel (la
 * que se creó para ella), se mueve en Zoom o Meet, en los calendarios y se avisa
 * a los invitados. Una reunión que se repite no se toca. Devuelve la coletilla.
 */
function relMoverReunion(array $antes, array $rev, ProyectoRepo $proyectos, MiembroRepo $miembros): string
{
    if (($antes['fecha'] ?? '') === ($rev['fecha'] ?? '') && ($antes['hora'] ?? '') === ($rev['hora'] ?? '')
        && (int)($antes['duracion'] ?? 0) === (int)($rev['duracion'] ?? 0)) return '';
    $repo = new ReunionRepo();
    $reu = (int)($rev['reunion_id'] ?? 0) > 0 ? $repo->buscar((int)$rev['reunion_id']) : null;
    if (!$reu) return '';
    if (!empty($reu['recurrente'])) return ' La reunión enlazada se repite cada semana: esa no se movió.';
    [$hIni, $dur] = Releases::horario((string)($rev['hora'] ?? ''), (int)($reu['duracion'] ?? 60));
    if ((int)($rev['duracion'] ?? 0) > 0) $dur = (int)$rev['duracion'];
    $inicio = $rev['fecha'] . ' ' . $hIni;
    if ($inicio === (string)($reu['inicio'] ?? '') && $dur === (int)($reu['duracion'] ?? 0)) return '';
    $topic = (string)($reu['topic'] ?? '');
    // El «· dd/mm» del tema de la revisión sigue a la fecha nueva
    if (($antes['fecha'] ?? '') !== '') $topic = str_replace('· ' . date('d/m', strtotime($antes['fecha'])), '· ' . date('d/m', strtotime($rev['fecha'])), $topic);
    if (($reu['plataforma'] ?? 'zoom') === 'meet' && !empty($reu['gcal_event'])) {
        $creador = $miembros->buscar((int)($reu['creador_id'] ?? 0));
        $emails = [];
        foreach ((array)($reu['invitados'] ?? []) as $mid) { $m = $miembros->buscar((int)$mid); if ($m && !empty($m['email'])) $emails[] = $m['email']; }
        $ok = GoogleCalendar::actualizarMeet((string)($creador['gcal_refresh'] ?? (Auth::usuario()['gcal_refresh'] ?? '')), (string)$reu['gcal_event'],
            ['topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur, 'dias' => [], 'hasta' => '', 'invitados' => $emails]);
        if ($ok !== true) return ' La revisión se movió, pero la reunión de Meet no: ' . $ok;
    } elseif (!empty($reu['zoom_id']) && Zoom::listo()) {
        // En su cuenta (licencia) de Zoom: a esa hora, ¿la tiene libre?
        if ($choque = Reuniones::choqueZoom($inicio, $dur, [], '', (int)$reu['id'], Reuniones::cuentaDe($reu))) return ' La revisión se movió, pero la reunión de Zoom no: ' . Reuniones::textoChoque($choque, $dur);
        Zoom::usarDe($reu);
        $ok = Zoom::actualizarReunion((string)$reu['zoom_id'], ['topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur, 'dias' => [], 'hasta' => '']);
        if ($ok !== true) return ' La revisión se movió, pero la reunión de Zoom no: ' . $ok;
    }
    $repo->actualizar((int)$reu['id'], ['topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur]);
    try {
        $p = $proyectos->buscar((int)$reu['proyecto_id']);
        agendarReunionEnCalendarios($repo->buscar((int)$reu['id']), (array)$p, $miembros, $repo);
        avisoPanel(array_map('intval', (array)($reu['invitados'] ?? [])), 'reunion', 'Cambió la revisión ' . $rev['equipo'],
            $topic . ' · ' . $inicio, 'releases.php?v=revision&id=' . (int)$rev['id']);
    } catch (Throwable $e) { /* la reunión ya quedó movida */ }
    return ' La reunión también se movió al ' . date('d/m H:i', strtotime($inicio)) . '.';
}

/**
 * Releases: el PO o el SM amarra la tarea a un ítem del release desde el
 * formulario de la tarea (campo rel_item; vacío = sin ítem). Solo se tocan los
 * ítems de los equipos que trabajan en ese proyecto. Devuelve la coletilla.
 */
function relAmarrar(int $tareaId, int $pid, array $post): string
{
    if (!array_key_exists('rel_item', $post) || !is_file(__DIR__ . '/lib/releases/Releases.php')) return '';
    try {
        require_once __DIR__ . '/lib/releases/Releases.php';
        $items = [];
        foreach (Releases::itemsDeProyecto($pid) as $it) $items[(int)$it['id']] = $it;
        $nuevo = (int)$post['rel_item'];
        if ($nuevo > 0 && !isset($items[$nuevo])) return ' Ese ítem del release no es de los equipos de este proyecto.';
        $txt = '';
        foreach ($items as $iid => $it) {
            $tiene = in_array($tareaId, array_map('intval', (array)($it['tareas'] ?? [])), true);
            if ($tiene && $iid !== $nuevo) {
                // Quitada a mano: la IA ya no la vuelve a poner en ese ítem
                Releases::vincularTareas($iid, array_values(array_diff(array_map('intval', (array)$it['tareas']), [$tareaId])));
                if (!$nuevo) $txt = ' Ya no está amarrada a ' . $it['codigo'] . '.';
            } elseif (!$tiene && $iid === $nuevo) {
                Releases::vincularTareas($iid, [$tareaId], -1, true);
                $txt = ' Amarrada a ' . $it['codigo'] . ' del release.';
            }
        }
        return $txt;
    } catch (Throwable $e) {
        return ' No se pudo amarrar al release: ' . $e->getMessage();
    }
}


/**
 * Teléfono: solo números y con forma de número real (MiembroRepo::telefonoValido:
 * celular o fijo de Ecuador, o de otro país con su código). '' si viene vacío
 * o no es válido.
 */
function telefonoEntrada(?string $v): string
{
    $v = trim((string)$v);
    return MiembroRepo::telefonoValido($v) ? $v : '';
}

/** Si escribieron un teléfono que no es válido, vuelve con el aviso (vacío sí se permite). */
function exigirTelefonoValido(?string $v, string $volver): void
{
    if (trim((string)$v) !== '' && telefonoEntrada($v) === '') {
        redirigir($volver, 'Ese teléfono no es válido. ' . MiembroRepo::TELEFONO_AYUDA, 'error');
    }
}

/** Ids de los administradores (para los avisos que también van a ellos). */
function idsAdmins(MiembroRepo $miembros): array
{
    return array_values(array_map(fn($m) => (int)$m['id'],
        array_filter($miembros->todos(), fn($m) => MiembroRepo::tieneAcceso($m, 'admin'))));
}

/**
 * Revisa si el proyecto acaba de completarse (100% y con tareas) y, si es
 * la primera vez, avisa al administrador. Si baja de 100%, reinicia el flag.
 */
/**
 * Asigna un requerimiento a una o varias personas, con las fechas del
 * encargo, y avisa por correo a cada una. Devuelve la coletilla para el flash
 * ('' si la lista quedó vacía, o sea que vuelve a «sin asignar»).
 */
/**
 * Fechas del encargo, ya normalizadas. Una entrega ANTES del inicio es un
 * error de dedo que no se ve hasta que alguien se queja del plazo, asi que se
 * corta aqui en vez de guardarlo.
 */
function fechasRequerimiento(array $post): array
{
    $ini = ProyectoRepo::fecha($post['fecha_inicio'] ?? '');
    $fin = ProyectoRepo::fecha($post['fecha_fin'] ?? '');
    if ($ini !== '' && $fin !== '' && $fin < $ini) {
        redirigir('requerimientos.php', 'La fecha de entrega no puede ser anterior a la de inicio.', 'error');
    }
    return ['fecha_inicio' => $ini, 'fecha_fin' => $fin];
}

/**
 * Responsables de otros equipos en una tarea (el selector del PO o el SM manda «persona:proyecto»):
 * la tarea queda compartida con esos proyectos y sale también en su tablero, con sus responsables
 * (TareaRepo::compartidaCon). Cuenta solo en el avance de su proyecto. Se recalcula al guardar: si
 * se quita a la gente de un equipo, deja de salir allá. Los que se sumaron con «Pedir ayuda» desde
 * otro equipo también cuentan. A quien lleva cada equipo que entra (PO, SM y relevos) le llega el aviso.
 */
function compartirTareaPorResponsables(int $tid, mixed $entrada, TareaRepo $tareas, ProyectoRepo $proyectos, MiembroRepo $miembros, bool $avisar = true): string
{
    $t = $tareas->buscar($tid);
    if (!$t) return '';
    $propio = (int)$t['proyecto_id'];
    $asig = TareaRepo::asignadosDe($t);
    $antes = TareaRepo::compartidaCon($t);
    // Su gente: el equipo, su SM y su PO (con sus relevos), lo mismo que ofrece el selector
    $genteDe = fn(array $p) => ($l = ProyectoRepo::miembrosDe($p)) === null ? null : array_merge($l, [ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p), ProyectoRepo::poDe($p), (int)($p['po_relevo'] ?? 0)]);
    $equiposDe = [];
    foreach ((array)$entrada as $v) {
        if (!preg_match('/^(\d+):(\d+)$/', (string)$v, $mm)) continue;
        [$mid, $pid] = [(int)$mm[1], (int)$mm[2]];
        if ($pid === $propio || !in_array($mid, $asig, true)) continue;
        $p = $proyectos->buscar($pid);
        if (!$p || ($p['estado'] ?? 'activo') === 'completado' || !in_array($mid, $genteDe($p) ?? [], true)) continue;
        $equiposDe[$mid] = $pid;
    }
    // Quien ya estaba de otro equipo y sigue, aunque llegue sin «:proyecto»: se mantiene
    foreach ((array)($t['equipos_de'] ?? []) as $midA => $pidA) {
        if (in_array((int)$midA, $asig, true) && (int)$pidA !== $propio) $equiposDe[(int)$midA] ??= (int)$pidA;
    }
    // Los que entraron con «Pedir ayuda» desde otro equipo y siguen en la tarea
    foreach ((array)($t['colaboradores'] ?? []) as $midC => $c) {
        if (!empty($c['equipo']) && in_array((int)$midC, $asig, true) && (int)$c['equipo'] !== $propio) $equiposDe[(int)$midC] ??= (int)$c['equipo'];
    }
    $ahora = array_values(array_unique(array_values($equiposDe)));
    sort($ahora);
    $tareas->actualizar($tid, ['equipos_de' => $equiposDe, 'compartida_con' => $ahora]);
    $entran = array_values(array_diff($ahora, $antes));
    $salen = array_values(array_diff($antes, $ahora));
    $nombreP = fn(int $pid) => (string)($proyectos->buscar($pid)['nombre'] ?? 'otro proyecto');
    $yo = (int)(Auth::usuario()['id'] ?? 0);
    $yoNom = (string)(Auth::usuario()['nombre'] ?? 'Alguien');
    $deProy = $nombreP($propio);
    // $avisar = false: quien llama manda un solo aviso por varias tareas (el traspaso)
    foreach ($avisar ? $entran : [] as $pid) {
        $p = $proyectos->buscar($pid) ?? [];
        $suyos = array_keys(array_filter($equiposDe, fn($x) => $x === $pid));
        $nombres = array_values(array_filter(array_map(fn($m) => (string)($miembros->buscar($m)['nombre'] ?? ''), $suyos)));
        $llevan = array_values(array_diff(array_unique(array_filter([ProyectoRepo::poDe($p), ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p), (int)($p['po_relevo'] ?? 0)])), array_merge($suyos, [$yo])));
        if ($llevan) avisoPanel($llevan, 'tarea', 'Tu equipo participa en una tarea de ' . $deProy,
            $yoNom . ' puso a ' . implode(' y ', $nombres) . ' en #' . $tid . ' «' . $t['titulo'] . '». Sale también en el tablero de ' . $nombreP($pid) . '.',
            'proyecto.php?id=' . $pid . '&tarea=' . $tid);
    }
    return ($entran ? ' Sale también en el tablero de ' . implode(' y ', array_map($nombreP, $entran)) . '.' : '')
        . ($salen ? ' Ya no sale en el tablero de ' . implode(' y ', array_map($nombreP, $salen)) . '.' : '');
}

function derivarRequerimiento(RequerimientoRepo $repo, int $reqId, array $ids, MiembroRepo $miembros, array $fechas = [], string $nota = ''): string
{
    $validos = [];
    foreach ($ids as $id) {
        if ($m = $miembros->buscar((int)$id)) $validos[(int)$m['id']] = $m;
    }
    $repo->asignar($reqId, array_keys($validos), $fechas);
    $req = $repo->buscar($reqId) ?? [];
    $repo->anotar($reqId, (int)(Auth::usuario()['id'] ?? 0), $validos
        ? 'Lo asignó a ' . implode(', ', array_map(fn($m) => $m['nombre'], $validos)) . (RequerimientoRepo::fechaFin($req) !== '' ? ' · entrega ' . date('d/m/Y', strtotime(RequerimientoRepo::fechaFin($req))) : '')
        : 'Lo dejó sin asignar.');
    if (!$validos) {
        return '';
    }
    avisoPanel(array_keys($validos), 'requerimiento', 'Te asignaron un requerimiento',
        '«' . ($req['titulo'] ?? '') . '»' . (!empty($req['fecha_fin']) ? ' · entrega ' . $req['fecha_fin'] : ''), 'bandeja.php');
    $avisados = 0;
    $fallo = '';
    foreach ($validos as $mid => $m) {
        // A cada quien se le dice con quien lo comparte: si no, dos personas
        // se ponen a hacer lo mismo sin saberlo.
        $otros = array_map(fn($o) => $o['nombre'], array_diff_key($validos, [$mid => true]));
        $r = Mailer::notificarRequerimiento($req, $m, array_values($otros), $nota);
        if ($r === true) $avisados++;
        elseif (is_string($r)) $fallo = $r;
    }
    $nombres = implode(', ', array_map(fn($m) => explode(' ', trim($m['nombre']))[0], $validos));
    $cuantos = count($validos);
    // Con varios destinatarios el aviso puede salir a medias: se dice cuántos
    $correo = match (true) {
        $avisados === $cuantos && $cuantos === 1 => ' Le avisamos por correo.',
        $avisados === $cuantos                   => ' Les avisamos por correo.',
        $avisados === 0 && $fallo === ''         => ' Avísales tú: el correo del panel no está configurado o no tienen correo registrado.',
        default => ' Avisados por correo: ' . $avisados . ' de ' . $cuantos
                 . ($fallo !== '' ? ' (' . $fallo . ')' : '') . '.',
    };
    return $nombres . '.' . $correo;
}

/**
 * La observación del paso «Observaciones» de los asistentes (Nuevo, Asignar,
 * Editar), ya saneada; '' si no se escribió nada.
 */
function reqObsAsistente(): string
{
    $html = HtmlRico::limpiar((string)($_POST['observacion'] ?? ''));
    return HtmlRico::vacio($html) ? '' : $html;
}

/**
 * La deja anotada en el requerimiento. $yaAvisados: los que ya la recibieron
 * dentro del correo de asignación; al resto de responsables (en Editar, los que
 * ya estaban) les llega como observación. Devuelve la coletilla.
 */
/**
 * Lo que dice el correo de una corrección: el texto y, debajo, hasta cuándo
 * hay que cumplirla (días hábiles).
 */
function reqObsConPlazo(string $html, int $dias): string
{
    if ($dias <= 0) return $html;
    if (!function_exists('fechaLargaReq') && is_file(__DIR__ . '/lib/requirements/req_ui.php')) require_once __DIR__ . '/lib/requirements/req_ui.php';
    $vence = RequerimientoRepo::sumarHabiles(date('Y-m-d'), $dias);
    return $html . '<p><b>Plazo para corregirlo: ' . $dias . ' día' . ($dias === 1 ? '' : 's') . ' hábil' . ($dias === 1 ? '' : 'es')
        . ', hasta el ' . e(function_exists('fechaLargaReq') ? fechaLargaReq($vence) : date('d/m/Y', strtotime($vence))) . '.</b></p>';
}

/**
 * Una corrección con plazo sobre un requerimiento ya resuelto lo devuelve a
 * «Asignado»: hay trabajo pendiente otra vez. Devuelve la coletilla.
 */
function reqReabrirPorCorreccion(RequerimientoRepo $repo, array $req, int $quien): string
{
    if (($req['estado'] ?? '') !== 'hecho') return '';
    $repo->actualizar((int)$req['id'], ['estado' => RequerimientoRepo::asignadosDe($req) ? 'asignado' : 'pendiente', 'cerrado_en' => '', 'cerrado_por' => 0]);
    $repo->anotar((int)$req['id'], $quien, 'Volvió a abrirse por una corrección con plazo.');
    return ' Estaba resuelto: volvió a abrirse hasta que se corrija.';
}

function reqObsGuardar(RequerimientoRepo $repo, int $reqId, string $html, MiembroRepo $miembros, array $yaAvisados): string
{
    if ($html === '') return '';
    // Días hábiles para cumplirla (paso «Observaciones» del asistente); 0 = comentario
    $dias = max(0, min(RequerimientoRepo::TOPE_DIAS_CORRECCION, (int)($_POST['obs_dias'] ?? 0)));
    $req = $repo->buscar($reqId);
    if (!$req) return '';
    $yo = (int)(Auth::usuario()['id'] ?? 0);
    $autor = $miembros->buscar($yo) ?? [];
    // Los que de verdad la recibieron en el correo de asignación (con correo y el envío configurado)
    $avisados = Mailer::listo() ? array_values(array_filter(array_map('intval', $yaAvisados), fn($id) => !empty($miembros->buscar($id)['email']))) : [];
    $yaAvisados = array_map('intval', $yaAvisados);
    foreach (RequerimientoRepo::asignadosDe($req) as $mid) {
        if ($mid === $yo || in_array($mid, $yaAvisados, true)) continue;
        $m = $miembros->buscar($mid);
        if (!$m) continue;
        avisoPanel([$mid], 'requerimiento', $dias ? 'Corrección con plazo en un requerimiento' : 'Observación en un requerimiento',
            '«' . ($req['titulo'] ?? '') . '» · ' . HtmlRico::texto($html, 100), 'requerimiento.php?id=' . $reqId);
        if (Mailer::observacionRequerimiento($req, $autor, $m, reqObsConPlazo($html, $dias)) === true) $avisados[] = $mid;
    }
    $repo->observar($reqId, $html, $yo, $avisados, 0, true, $dias);
    $extra = $dias ? reqReabrirPorCorreccion($repo, $repo->buscar($reqId) ?? [], $yo) : '';
    return ($dias ? ' La corrección quedó anotada con ' . $dias . ' día' . ($dias === 1 ? '' : 's') . ' hábil' . ($dias === 1 ? '' : 'es') . ' de plazo.' : ' Las observaciones quedaron anotadas.') . $extra;
}

/**
 * La transcripción de una reunión de Zoom, leída de Drive (las grabaciones ya no
 * se piden a Zoom: lib/meetings/ZoomDrive.php las pasa solas). Con $fecha, la de ese día
 * de una reunión que se repite. ['estado' => 'ok'|'espera'|'vacio'|'error', 'texto', 'msg']:
 * mientras no llega a Drive, «Esperando, aún no se ha guardado un respaldo» y nada más.
 */
function transcripcionReunion(array $reu, string $fecha = ''): array
{
    if (($reu['plataforma'] ?? 'zoom') !== 'zoom' || empty($reu['zoom_id'])) {
        return ['estado' => 'vacio', 'texto' => '', 'msg' => 'Esta reunión no trae transcripción automática.'];
    }
    if (!class_exists('ZoomDrive') && is_file(__DIR__ . '/lib/meetings/ZoomDrive.php')) require_once __DIR__ . '/lib/meetings/ZoomDrive.php';
    if (!class_exists('ZoomDrive')) return ['estado' => 'error', 'texto' => '', 'msg' => 'Falta lib/meetings/ZoomDrive.php.'];
    $hora = substr((string)($reu['inicio'] ?? ''), 11, 5);
    $empieza = $fecha !== '' ? strtotime($fecha . ' ' . $hora) : (Reuniones::esRecurrente($reu) ? time() : strtotime((string)($reu['inicio'] ?? '')));
    $t = ZoomDrive::transcripcion((string)$reu['zoom_id'], $fecha, (int)$empieza + (int)($reu['duracion'] ?? 60) * 60);
    $t['msg'] = match ($t['estado']) {
        'espera' => 'Esperando, aún no se ha guardado un respaldo de la transcripción.',
        'vacio'  => 'Esta reunión no tiene transcripción.',
        default  => (string)($t['msg'] ?? ''),
    };
    return $t;
}

// notificarReqTerminado(): en lib/requirements/req_avisos.php (la usa también la API, api.php)

/**
 * Avisa al OTRO equipo cuando una tarea pasa a depender de una suya. Solo por
 * las dependencias NUEVAS (comparando antes/después) y solo las de otro equipo:
 * las del mismo tablero no generan correo. A cada dependencia externa se avisa a
 * sus responsables y al Scrum Master de su proyecto. Devuelve la coletilla flash.
 */
function notificarDepsExternas(array $tareaMia, array $depsAntes, array $depsDespues, ProyectoRepo $proyectos, MiembroRepo $miembros, TareaRepo $tareas): string
{
    $nuevas = array_diff(array_map('intval', $depsDespues), array_map('intval', $depsAntes));
    if (!$nuevas) {
        return '';
    }
    $conCorreo = Mailer::listo();
    $miProy = (int)($tareaMia['proyecto_id'] ?? 0);
    $pMio   = $proyectos->buscar($miProy);
    if (!$pMio) {
        return '';
    }
    $avisados = 0;
    foreach ($nuevas as $depId) {
        $dep = $tareas->buscar((int)$depId);
        if (!$dep || (int)$dep['proyecto_id'] === $miProy) continue;   // solo dependencias de otro equipo
        $pDep = $proyectos->buscar((int)$dep['proyecto_id']);
        if (!$pDep) continue;
        // Responsables de la dependencia + Scrum Master de su equipo.
        $ids = TareaRepo::asignadosDe($dep);
        $sm  = ProyectoRepo::scrumDe($pDep);
        if ($sm > 0) $ids[] = $sm;
        if (($smR = ProyectoRepo::smRelevoDe($pDep)) > 0) $ids[] = $smR;
        avisoPanel($ids, 'dependencia', 'Otro equipo depende de tu tarea',
            '«' . ($tareaMia['titulo'] ?? '') . '» (' . ($pMio['nombre'] ?? '') . ') espera «' . ($dep['titulo'] ?? '') . '»',
            'proyecto.php?id=' . (int)$dep['proyecto_id'] . '#vista-kanban');
        if (!$conCorreo) continue;
        foreach (array_values(array_unique($ids)) as $mid) {
            $m = $miembros->buscar((int)$mid);
            if ($m && Mailer::notificarDependencia($tareaMia, $pMio, $dep, $pDep, $m) === true) $avisados++;
        }
    }
    return $avisados ? ' Avisamos por correo al otro equipo (' . $avisados . ').' : '';
}

/**
 * Ids de todo el que participa en un proyecto: responsables de sus tareas, su
 * equipo definido y quien lo lleva (PO y Scrum Master). Para "avisar a todos".
 */
function participantesProyecto(int $pid, ProyectoRepo $proyectos, TareaRepo $tareas, MiembroRepo $miembros): array
{
    $ids = [];
    foreach ($tareas->delProyecto($pid) as $t) {
        foreach (TareaRepo::asignadosDe($t) as $mid) $ids[(int)$mid] = true;
    }
    if ($p = $proyectos->buscar($pid)) {
        foreach (ProyectoRepo::miembrosDe($p) ?? [] as $mid) $ids[(int)$mid] = true;
        foreach ([ProyectoRepo::poDe($p), (int)($p['po_relevo'] ?? 0), ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p)] as $mid) if ($mid > 0) $ids[(int)$mid] = true;
    }
    return array_keys($ids);
}


/**
 * Avisa por correo a quienes acaban de entrar al equipo del proyecto.
 * Solo a los nuevos: comparar antes/despues evita reenviar a los que ya
 * estaban cada vez que se guarda el proyecto.
 * Devuelve el sufijo para el mensaje flash.
 */
function avisarNuevosDelProyecto(array $antes, array $despues, array $proyecto, MiembroRepo $miembros): string
{
    $nuevos = array_diff($despues, $antes);
    if ($nuevos) {
        avisoPanel($nuevos, 'proyecto', 'Te sumaron a un proyecto', (string)($proyecto['nombre'] ?? ''),
            'proyecto.php?id=' . (int)($proyecto['id'] ?? 0));
    }
    if (!$nuevos || !Mailer::listo()) {
        return '';
    }
    $avisados = 0;
    foreach ($nuevos as $mid) {
        $m = $miembros->buscar((int)$mid);
        if ($m && Mailer::notificarEquipoProyecto($m, $proyecto) === true) {
            $avisados++;
        }
    }
    return $avisados ? ' ' . $avisados . ' persona(s) avisada(s) por correo.' : '';
}

/**
 * Sincroniza los eventos de Google Calendar de una tarea: crea/actualiza el
 * evento de cada responsable que tenga conectado su Google, y borra el de
 * quien ya no es responsable. Guarda el mapa idMiembro=>idEvento en la tarea.
 */
function sincronizarCalendario(array $tarea, ProyectoRepo $proyectos, MiembroRepo $miembros, TareaRepo $tareas): void
{
    if (!GoogleCalendar::listo()) return;
    $p = $proyectos->buscar((int)($tarea['proyecto_id'] ?? 0));
    if (!$p) return;

    $eventos   = is_array($tarea['gcal_eventos'] ?? null) ? $tarea['gcal_eventos'] : [];
    $asignados = TareaRepo::asignadosDe($tarea);
    $nuevos = [];

    foreach ($asignados as $mid) {
        $m = $miembros->buscar((int)$mid);
        if (!$m || empty($m['gcal_refresh'])) continue;
        $id = GoogleCalendar::upsert($m, $tarea, $p, (string)($eventos[$mid] ?? ''));
        if ($id) $nuevos[$mid] = $id;
    }
    // Eventos de quienes dejaron de ser responsables
    foreach ($eventos as $mid => $eid) {
        if (in_array((int)$mid, $asignados, true)) continue;
        $m = $miembros->buscar((int)$mid);
        if ($m) GoogleCalendar::borrar($m, (string)$eid);
    }
    $tareas->actualizar((int)$tarea['id'], ['gcal_eventos' => $nuevos]);
}

/**
 * Deja la reunion en el calendario propio de cada invitado y devuelve a cuantos
 * les llego. Es imprescindible en Zoom (Google no sabe que esa reunion existe);
 * en Meet solo se usa para quien no tiene correo, porque el resto ya recibe la
 * invitacion del evento y tenerla dos veces seria ruido.
 *
 * Guarda el mapa idMiembro => idEvento en la reunion para poder actualizar o
 * borrar despues, y limpia las copias de quien dejo de estar invitado.
 */
function agendarReunionEnCalendarios(array $reu, array $proyecto, MiembroRepo $miembros, ReunionRepo $reuniones): int
{
    $copias    = (array)($reu['gcal_copias'] ?? []);
    $invitados = array_map('intval', (array)($reu['invitados'] ?? []));
    $esMeet    = ($reu['plataforma'] ?? 'zoom') === 'meet';
    $vigentes  = [];
    $agendados = 0;

    if (Reuniones::agendaEnCalendarios()) {
        foreach ($invitados as $mid) {
            $m = $miembros->buscar($mid);
            if (!$m || empty($m['gcal_refresh'])) continue;         // sin su Google conectado
            if ($esMeet && !empty($m['email'])) continue;           // ya va como invitado del evento
            $ev = GoogleCalendar::agendarReunion($m, $reu, $proyecto, (string)($copias[$mid] ?? ''));
            if ($ev !== null) { $vigentes[$mid] = $ev; $agendados++; }
        }
    }
    // Copias que sobran: se desinvito a alguien, cambio la plataforma o se apago
    // la opcion en Ajustes.
    foreach ($copias as $mid => $ev) {
        if (isset($vigentes[(int)$mid])) continue;
        $m = $miembros->buscar((int)$mid);
        if ($m) GoogleCalendar::borrar($m, (string)$ev);
    }
    $reuniones->actualizar((int)$reu['id'], ['gcal_copias' => $vigentes]);
    return $agendados;
}

/** Quita del calendario de cada invitado las copias de una reunion borrada. */
function borrarCopiasReunion(array $reu, MiembroRepo $miembros): void
{
    foreach ((array)($reu['gcal_copias'] ?? []) as $mid => $ev) {
        $m = $miembros->buscar((int)$mid);
        if ($m) GoogleCalendar::borrar($m, (string)$ev);
    }
}

/**
 * Lee del formulario la repeticion semanal de una reunion y la valida.
 * Devuelve [recurrente, dias, hasta, inicio] con el inicio ya movido al primer
 * dia que cumple la regla. Redirige con un mensaje claro si algo no cuadra.
 */
function repeticionReunion(array $post, string $inicio, string $plataforma, string $volver): array
{
    if (empty($post['recurrente'])) return [false, [], '', $inicio];

    $dias  = Reuniones::diasValidos($post['dias'] ?? []);
    $hasta = trim((string)($post['hasta'] ?? ''));
    if (!$dias) {
        redirigir($volver, 'Marca al menos un día de la semana para repetir la reunión.', 'error');
    }
    if ($hasta === '') {
        redirigir($volver, 'Indica hasta qué fecha se repite la reunión.', 'error');
    }
    if ($hasta < substr($inicio, 0, 10)) {
        redirigir($volver, 'La fecha final de la repetición («' . $hasta . '») es anterior al primer día de la reunión.', 'error');
    }
    // Si el primer dia elegido no es de los marcados, la serie arrancaria fuera
    // de la regla: se adelanta al siguiente que si lo sea.
    $inicio = Reuniones::primerInicio($inicio, $dias);

    $veces = Reuniones::ocurrencias($inicio, $dias, $hasta);
    if ($plataforma === 'zoom' && $veces > 60) {
        redirigir($volver, 'Zoom admite como máximo 60 repeticiones por reunión y esta serie tendría ' . $veces
            . '. Acorta el rango de fechas o crea la reunión con Google Meet.', 'error');
    }
    return [true, $dias, $hasta, $inicio];
}

/**
 * Los invitados que llegan del formulario (las casillas invitados[] del
 * selector de invitados, ReunionesUI::selectorInvitados): solo personas que
 * existen, sin repetir (quien está en dos equipos sale dos veces en la lista).
 */
function invitadosReunion(mixed $ids, MiembroRepo $miembros): array
{
    $mapa = $miembros->mapa();
    $out = [];
    foreach ((array)$ids as $id) {
        $id = (int)$id;
        if ($id > 0 && isset($mapa[$id])) $out[$id] = $id;
    }
    return array_values($out);
}

/**
 * Una reunión no se crea (ni se mueve) a una hora que ya pasó: así no se puede
 * registrar hoy la daily de ayer. Diez minutos de gracia por si se crea al empezar.
 */
function reunionNoPasada(string $inicio, string $volver): void
{
    $ts = strtotime($inicio);
    if ($ts !== false && $ts < time() - 600) {
        redirigir($volver, 'La reunión no puede empezar en una fecha u hora que ya pasó (' . date('d/m/Y H:i', $ts) . '). Elige desde ahora en adelante.', 'error');
    }
}

/**
 * Comprueba el par inicio/limite de una tarea. Devuelve [inicio, limite]
 * ya normalizados, o redirige con un error si el inicio queda despues.
 */
function fechasTarea(array $post, string $volver): array
{
    $inicio = ProyectoRepo::fecha($post['fecha_inicio'] ?? '');
    $limite = ProyectoRepo::fecha($post['fecha_limite'] ?? '');
    if ($inicio !== '' && $limite !== '' && $inicio > $limite) {
        redirigir($volver, 'La fecha de inicio (' . $inicio . ') no puede ser posterior a la fecha límite (' . $limite . ').', 'error');
    }
    return [$inicio, $limite];
}


/**
 * Product Owner válido: el id solo cuenta si es un miembro del equipo de
 * ANALISTAS (el PO se elige entre los analistas). Si no, 0 (sin PO).
 */
/** PO de relevo: un analista como el principal, y nunca la misma persona. */
function poRelevoValido(int $id, int $principal, MiembroRepo $miembros): int
{
    $id = poAnalistaValido($id, $miembros);
    return $id === $principal ? 0 : $id;
}

function poAnalistaValido(int $id, MiembroRepo $miembros): int
{
    // El PO puede ser cualquiera del equipo (antes, solo los de Analistas): una
    // persona puede ser PO, diseñadora y programadora a la vez
    if ($id <= 0) return 0;
    return $miembros->buscar($id) ? $id : 0;
}

/**
 * Scrum Master válido para un proyecto: hace falta llevar el perfil de Scrum
 * Master, o el de administrador — que manda sobre todo y por tanto también
 * puede llevar un tablero. Si no, 0 (el proyecto se queda sin SM y solo el
 * administrador toca su horario).
 *
 * Antes se exigía que el perfil ÚNICO fuera 'scrum', así que un administrador
 * no podía figurar como Scrum Master de su propio proyecto: para aparecer en
 * la lista tenía que dejar de ser administrador.
 */
function scrumValido(int $id, MiembroRepo $miembros): int
{
    if ($id <= 0) return 0;
    $m = $miembros->buscar($id);
    if (!$m) return 0;
    return (MiembroRepo::tieneAcceso($m, 'scrum') || MiembroRepo::tieneAcceso($m, 'admin')) ? $id : 0;
}

/** SM de relevo: con perfil de Scrum Master (o administrador) como el principal, y nunca la misma persona. */
function smRelevoValido(int $id, int $principal, MiembroRepo $miembros): int
{
    $id = scrumValido($id, $miembros);
    return $id === $principal ? 0 : $id;
}

/**
 * Avisa por correo a cada responsable NUEVO de la tarea (los que no estaban
 * antes). Devuelve [sufijo para el mensaje flash, tipo de toast].
 */
function notificarSiAsignada(array $tarea, array $asignadosNuevos, array $asignadosAntes, ProyectoRepo $proyectos, MiembroRepo $miembros): array
{
    $nuevos = array_diff($asignadosNuevos, $asignadosAntes);
    $p = $proyectos->buscar((int)($tarea['proyecto_id'] ?? 0));
    if (!$nuevos || !$p) {
        return ['', 'success'];
    }
    avisoPanel($nuevos, 'tarea', 'Te asignaron una tarea',
        '«' . ($tarea['titulo'] ?? '') . '» · ' . ($p['nombre'] ?? '') . (!empty($tarea['fecha_limite']) ? ' · para el ' . $tarea['fecha_limite'] : ''),
        'proyecto.php?id=' . (int)$p['id'] . '#vista-kanban');
    $avisados = [];
    foreach ($nuevos as $mid) {
        $m = $miembros->buscar((int)$mid);
        if ($m && Mailer::notificarAsignacion($tarea, $m, $p) === true) {
            $avisados[] = explode(' ', $m['nombre'])[0];
        }
    }
    return $avisados
        ? [' ' . implode(', ', $avisados) . ' ' . (count($avisados) === 1 ? 'fue notificado' : 'fueron notificados') . ' por correo.', 'success']
        : ['', 'success'];
}

switch ($accion) {

    /* ---------- Acceso ---------- */

    case 'auth_login':
        if (Auth::login($_POST['usuario'] ?? '', $_POST['clave'] ?? '')) {
            $yoLogin = $miembros->buscar((int)($_SESSION['uid'] ?? 0)) ?? [];
            $nombre1 = explode(' ', (string)($yoLogin['nombre'] ?? ''))[0];
            // Primer ingreso de alguien recién aprobado: a Mi perfil a completar
            // sus datos (usuario de Git, correos, foto). Se limpia la marca.
            if (!empty($yoLogin['perfil_pendiente'])) {
                $miembros->actualizar((int)$yoLogin['id'], ['perfil_pendiente' => false]);
                redirigir('perfil.php', '¡Bienvenido, ' . $nombre1 . '! Completa tus datos (usuario de Git, correos y foto) para que se cuenten tus commits.');
            }
            redirigir(Auth::trasLogin(), '¡Bienvenido, ' . $nombre1 . '!');
        }
        // Si se registró y todavía no lo aprueban, decírselo: si no, parece
        // que su contraseña está mal y la vuelve a pedir una y otra vez.
        if ((new SolicitudRepo())->porLogin($_POST['usuario'] ?? '')) {
            redirigir('login.php', 'Tu solicitud de acceso sigue pendiente. Te avisaremos por correo en cuanto un administrador la apruebe.', 'info');
        }
        // Dado de baja: con su contraseña correcta se le dice por qué no entra (sin ella, el mensaje de siempre)
        $uLogin = trim((string)($_POST['usuario'] ?? ''));
        foreach ($miembros->todosConBaja() as $mBaja) {
            if (!MiembroRepo::deBaja($mBaja) || empty($mBaja['pass_hash'])) continue;
            $esEl = strcasecmp((string)($mBaja['email'] ?? ''), $uLogin) === 0 || ((string)($mBaja['git_user'] ?? '') !== '' && strcasecmp((string)$mBaja['git_user'], ltrim($uLogin, '@')) === 0);
            if ($esEl && password_verify((string)($_POST['clave'] ?? ''), (string)$mBaja['pass_hash'])) {
                redirigir('login.php', 'Tu cuenta ya no tiene acceso al panel: se dio de baja. Si es un error, habla con el administrador.', 'error');
            }
        }
        redirigir('login.php', 'Usuario o contraseña incorrectos.', 'error');

    /* ---------- Recuperar la contraseña con un código de 6 dígitos ----------
       El código llega por WhatsApp si está encendido y la persona tiene un
       teléfono válido; si no, por correo. Vence en 10 minutos, admite 5 intentos
       y se pueden pedir 5 por hora (uno por minuto). La respuesta es la misma
       exista o no la cuenta: así nadie averigua quién está registrado. */
    case 'auth_recuperar_pedir':
        $usuarioR = trim((string)($_POST['usuario'] ?? ''));
        if ($usuarioR === '') redirigir('login.php?recuperar=1', 'Escribe tu correo o tu usuario de Git.', 'error');
        $_SESSION['recup_pedidos'] = array_values(array_filter((array)($_SESSION['recup_pedidos'] ?? []), fn($t) => (int)$t > time() - 3600));
        if (count($_SESSION['recup_pedidos']) >= 8) {
            redirigir('login.php?recuperar=1', 'Pediste demasiados códigos. Espera un rato y vuelve a intentarlo.', 'error');
        }
        $_SESSION['recup_pedidos'][] = time();
        $mR = Auth::buscarPorUsuario($usuarioR);
        if ($mR) {
            $enviosR = array_values(array_filter((array)($mR['recup_envios'] ?? []), fn($t) => (int)$t > time() - 3600));
            // Menos de un minuto desde el último: sigue valiendo ese código
            if (count($enviosR) < 5 && time() - ($enviosR ? max($enviosR) : 0) >= 60) {
                $codigoR = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $enviosR[] = time();
                $miembros->actualizar((int)$mR['id'], [
                    'recup_hash'     => password_hash($codigoR, PASSWORD_DEFAULT),
                    'recup_vence'    => time() + 600,
                    'recup_intentos' => 0,
                    'recup_envios'   => $enviosR,
                ]);
                $porWaR = class_exists('Whatsapp') && Whatsapp::enviarCodigo($mR, $codigoR, 10);
                if (!$porWaR) Mailer::codigoRecuperacion($mR, $codigoR, 10);
            }
        } else {
            usleep(random_int(400000, 1200000));   // que no se note por el tiempo si la cuenta existe
        }
        $_SESSION['recup'] = ['mid' => $mR ? (int)$mR['id'] : 0, 't' => time()];
        $_SESSION['recup_fallos'] = 0;
        redirigir('login.php?recuperar=codigo', 'Si la cuenta existe, te llegó un código de 6 dígitos por WhatsApp o a tu correo. Vence en 10 minutos.', 'info');

    case 'auth_recuperar_cambiar':
        $recR = (array)($_SESSION['recup'] ?? []);
        if (!$recR || time() - (int)($recR['t'] ?? 0) > 1800) {
            unset($_SESSION['recup']);
            redirigir('login.php?recuperar=1', 'Pide un código para cambiar tu contraseña.', 'error');
        }
        $volverR = 'login.php?recuperar=codigo';
        $codigoIn = preg_replace('/\D/', '', (string)($_POST['codigo'] ?? ''));
        $claveN  = (string)($_POST['clave'] ?? '');
        $claveN2 = (string)($_POST['clave2'] ?? '');
        if (strlen($claveN) < 6) redirigir($volverR, 'La contraseña nueva debe tener al menos 6 caracteres.', 'error');
        if ($claveN !== $claveN2) redirigir($volverR, 'Las dos contraseñas no coinciden.', 'error');
        $mR = (int)($recR['mid'] ?? 0) > 0 ? $miembros->buscar((int)$recR['mid']) : null;
        $vigente = $mR && !empty($mR['recup_hash']) && (int)($mR['recup_vence'] ?? 0) >= time() && (int)($mR['recup_intentos'] ?? 0) < 5;
        if ($vigente && strlen($codigoIn) === 6 && password_verify($codigoIn, (string)$mR['recup_hash'])) {
            $miembros->actualizar((int)$mR['id'], ['pass_hash' => Auth::hash($claveN), 'recup_hash' => '', 'recup_vence' => 0, 'recup_intentos' => 0]);
            unset($_SESSION['recup'], $_SESSION['recup_pedidos'], $_SESSION['recup_fallos']);
            Auth::iniciarSesion((int)$mR['id']);
            redirigir(Auth::trasLogin(), 'Listo, cambiaste tu contraseña.');
        }
        if ($mR && !empty($mR['recup_hash'])) {
            $intR = (int)($mR['recup_intentos'] ?? 0) + 1;
            // Al quinto intento el código ya no sirve
            $miembros->actualizar((int)$mR['id'], $intR >= 5 ? ['recup_intentos' => $intR, 'recup_hash' => ''] : ['recup_intentos' => $intR]);
        }
        $_SESSION['recup_fallos'] = (int)($_SESSION['recup_fallos'] ?? 0) + 1;
        if ($_SESSION['recup_fallos'] >= 5) {
            unset($_SESSION['recup']);
            $_SESSION['recup_fallos'] = 0;
            redirigir('login.php?recuperar=1', 'Demasiados intentos con un código equivocado. Pide uno nuevo.', 'error');
        }
        redirigir($volverR, 'El código no es correcto o ya venció.', 'error');

    case 'solicitud_registrar':
        // Registro por CORREO: la persona deja su correo + datos + clave. No
        // entra: queda una solicitud que el administrador aprueba o rechaza.
        // El correo ES su usuario; luego podrá entrar con esa clave o con Google.
        $volver = 'registro.php';
        if (!(Auth::registro()['abierto'] && Auth::hayQuienApruebe())) {
            redirigir($volver, 'El registro de cuentas nuevas está cerrado ahora mismo.', 'error');
        }
        $nombreReg = trim($_POST['nombre'] ?? '');
        $emailReg  = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '';
        $claveReg  = (string)($_POST['clave'] ?? '');
        $clave2Reg = (string)($_POST['clave2'] ?? '');
        if ($nombreReg === '') {
            redirigir($volver, 'Escribe tu nombre y apellido.', 'error');
        }
        if ($emailReg === '') {
            redirigir($volver, 'Escribe un correo válido: ese será tu usuario para entrar.', 'error');
        }
        if (!Auth::dominioPermitido($emailReg)) {
            redirigir($volver, 'Solo se aceptan correos de: @' . implode(', @', Auth::dominiosPermitidos()) . '.', 'error');
        }
        if (strlen($claveReg) < 6) {
            redirigir($volver, 'La contraseña debe tener al menos 6 caracteres.', 'error');
        }
        if ($claveReg !== $clave2Reg) {
            redirigir($volver, 'Las dos contraseñas no coinciden.', 'error');
        }
        // El correo EXACTO no puede repetirse: ni de un colaborador ni de otra
        // solicitud. (Antes bastaba con algo "parecido"; ahora es el correo tal cual.)
        foreach ($miembros->todos() as $m) {
            if (strcasecmp((string)($m['email'] ?? ''), $emailReg) === 0) {
                redirigir($volver, 'Ese correo ya tiene una cuenta en el panel. Entra desde el login (o pídele al administrador que te ayude).', 'error');
            }
        }
        $solicitudesReg = new SolicitudRepo();
        if ($solicitudesReg->porEmail($emailReg)) {
            redirigir($volver, 'Ya hay una solicitud con ese correo esperando aprobación. Te avisaremos cuando la revisen.', 'info');
        }
        $solReg = $solicitudesReg->crear([
            'nombre'    => $nombreReg,
            'email'     => $emailReg,
            'pass_hash' => Auth::hash($claveReg),   // se guarda hasheada, nunca en claro
        ]);
        $avisadosReg = 0;
        if (Auth::registro()['avisar']) {
            foreach (Auth::correosAdmin() as $correoAdmin) {
                if (Mailer::solicitudNueva($solReg, $correoAdmin) === true) $avisadosReg++;
            }
        }
        redirigir('login.php',
            '¡Listo, ' . explode(' ', $nombreReg)[0] . '! Tu solicitud quedó registrada con ' . $emailReg
            . ($avisadosReg > 0 ? ' y ya avisamos al administrador.' : '. Un administrador la revisará.')
            . ' Cuando la aprueben, entra con tu correo y contraseña'
            . (GoogleLogin::listo() ? ' o con Google.' : '.'));

    case 'solicitud_aprobar':
        // Convierte la solicitud en colaborador de verdad. Entrará con la misma
        // cuenta de Google con la que se registró: no lleva contraseña.
        $solicitudes = new SolicitudRepo();
        $s = $solicitudes->buscar((int)($_POST['id'] ?? 0));
        $volver = volverAqui('equipo.php');
        if (!$s) {
            redirigir($volver, 'Esa solicitud ya no existe.', 'error');
        }
        // Entre la solicitud y la aprobación pudieron dar de alta a esa persona
        foreach ($miembros->todos() as $m) {
            if (strcasecmp($m['email'] ?? '', $s['email'] ?? '') === 0) {
                $solicitudes->eliminar((int)$s['id']);
                redirigir($volver, 'Ese correo ya es de ' . $m['nombre'] . '. Descarté la solicitud.', 'info');
            }
        }
        // El equipo y el rol los pone el administrador aquí, no quien se registró
        $equipoNuevoMiembro = MiembroRepo::equipoValido($_POST['equipo'] ?? '');
        $rolesValidos = (array)Config::get('roles');
        $rolNuevo = trim((string)($_POST['rol'] ?? ''));
        if (!in_array($rolNuevo, $rolesValidos, true)) {
            $rolNuevo = (string)($rolesValidos[0] ?? 'Developer');
        }
        // Sin usuario de Git: cada quien lo pone luego en Mi perfil
        $nuevo = $miembros->crear([
            'nombre'   => $s['nombre'],
            'rol'      => $rolNuevo,
            'email'    => $s['email'],
            'equipo'   => $equipoNuevoMiembro,
            // Color de la paleta, rotando para que no salgan todos iguales
            'color'    => count($miembros->todos()) % count(Catalogo::COLORES),
        ]);
        $cambiosAprob = [
            'acceso' => Auth::accesoValido($_POST['acceso'] ?? ''),
            // Su primer ingreso lo lleva a Mi perfil para completar sus datos
            // (usuario de Git, correos, foto). Se limpia al entrar esa vez.
            'perfil_pendiente' => true,
        ];
        // Si se registró con correo y clave, se conserva su clave para que pueda
        // entrar con correo+contraseña (además de Google). Si se registró con
        // Google, no hay clave: entra con Google.
        if (!empty($s['pass_hash'])) {
            $cambiosAprob['pass_hash'] = $s['pass_hash'];
        }
        $miembros->actualizar((int)$nuevo['id'], $cambiosAprob);
        $solicitudes->eliminar((int)$s['id']);
        // Si el correo del panel no está configurado, la persona no se entera
        // de que ya puede entrar: hay que decírselo al admin, no callarlo.
        $envio = Mailer::solicitudAprobada($miembros->buscar((int)$nuevo['id']));
        $avisoAprob = $envio === true
            ? ' Le avisamos por correo.'
            : ' Avísale tú: no salió el correo (' . (is_string($envio) ? $envio : 'el correo del panel no está configurado') . ').';
        redirigir('equipo.php?e=' . $equipoNuevoMiembro,
            $nuevo['nombre'] . ' ya forma parte del equipo y puede entrar con su cuenta de Google.' . $avisoAprob,
            $envio === true ? 'success' : 'info');

    case 'solicitud_rechazar':
        $solicitudes = new SolicitudRepo();
        $s = $solicitudes->buscar((int)($_POST['id'] ?? 0));
        $volver = volverAqui('equipo.php');
        if (!$s) {
            redirigir($volver, 'Esa solicitud ya no existe.', 'error');
        }
        $motivoRech = trim((string)($_POST['motivo'] ?? ''));
        $avisoRech = Mailer::solicitudRechazada($s, $motivoRech) === true ? ' Le avisamos por correo.' : '';
        $solicitudes->eliminar((int)$s['id']);
        redirigir($volver, 'Rechazaste la solicitud de ' . ($s['nombre'] ?? '') . '.' . $avisoRech, 'info');

    case 'auth_identificar':
        // Flujo RETIRADO: "reclamar" una ficha sin correo permitía asociar
        // cualquier correo de Google a una ficha ajena (entrar como otra persona).
        // El acceso es por el correo exacto; si no calza, se pide acceso o el
        // admin pone el correo en la ficha.
        unset($_SESSION['identificar']);
        redirigir('login.php', 'Entra con el correo que ya está registrado en tu ficha, o pide acceso desde «Crear una cuenta».', 'error');

    /* ---------- Campana ---------- */
    case 'notif_leer_todas':
        $nLeidas = class_exists('Notif') ? Notif::leerTodas((int)(Auth::usuario()['id'] ?? 0)) : 0;
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'leidas' => $nLeidas]);
            exit;
        }
        redirigir('notificaciones.php', $nLeidas ? 'Listo: todo marcado como leído.' : 'No tenías notificaciones sin leer.', 'info');

    /* ---------- Pedidos entre equipos ---------- */
    case 'pedido_crear':
        if (!class_exists('PedidoRepo')) redirigir(paginaOrigen(), 'Falta subir lib/tasks/Pedidos.php al servidor.', 'error');
        if (Auth::esSupervisor()) redirigir(paginaOrigen(), 'Un supervisor solo observa: no hace pedidos.', 'error');
        $yoPed = Auth::usuario();
        $equiposPed = Catalogo::equipos();
        $paraEquipo = (string)($_POST['para_equipo'] ?? '');
        if (!isset($equiposPed[$paraEquipo])) redirigir(paginaOrigen(), 'Elige a qué equipo va el pedido.', 'error');
        $tituloPed = mb_substr(trim((string)($_POST['titulo'] ?? '')), 0, 140);
        if ($tituloPed === '') redirigir(paginaOrigen(), 'Escribe qué necesitas (el título del pedido).', 'error');
        // La persona es opcional, pero si viene debe ser de ese equipo
        $paraIdPed = (int)($_POST['para_id'] ?? 0);
        if ($paraIdPed > 0) {
            $mPed = $miembros->buscar($paraIdPed);
            if (!$mPed || !MiembroRepo::enEquipo($mPed, $paraEquipo)) $paraIdPed = 0;
        }
        $pidPed = (int)($_POST['proyecto_id'] ?? 0);
        if ($pidPed > 0 && (!$proyectos->buscar($pidPed) || !puedeVerProyecto($pidPed))) $pidPed = 0;
        $pedRepo = new PedidoRepo();
        $ped = $pedRepo->crear([
            'de_id'        => (int)$yoPed['id'],
            'de_equipo'    => MiembroRepo::equipoDe($yoPed),
            'para_equipo'  => $paraEquipo,
            'para_id'      => $paraIdPed,
            'proyecto_id'  => $pidPed,
            'titulo'       => $tituloPed,
            'detalle'      => mb_substr(str_replace("\r", '', trim((string)($_POST['detalle'] ?? ''))), 0, 4000),
            'prioridad'    => Catalogo::prioridadValida($_POST['prioridad'] ?? ''),
            'fecha_limite' => ProyectoRepo::fecha($_POST['fecha_limite'] ?? ''),
        ]);
        $paraPed = PedidoRepo::destinatarios($ped, $miembros);
        avisoPanel($paraPed, 'pedido', $paraIdPed ? $yoPed['nombre'] . ' te pidió algo' : $yoPed['nombre'] . ' le pidió algo a ' . $equiposPed[$paraEquipo][0],
            '«' . $tituloPed . '»' . ($ped['fecha_limite'] ? ' · para el ' . $ped['fecha_limite'] : ''), 'pedidos.php#p-' . (int)$ped['id']);
        $nCorreoPed = 0;
        if (method_exists('Mailer', 'notificarPedido') && Mailer::listo()) {
            foreach ($paraPed as $midPed) {
                $mPed = $miembros->buscar($midPed);
                if ($mPed && Mailer::notificarPedido($ped, $yoPed, $mPed, 'nuevo') === true) $nCorreoPed++;
            }
        }
        redirigir('pedidos.php#p-' . (int)$ped['id'], 'Pedido enviado a ' . ($paraIdPed ? ($miembros->buscar($paraIdPed)['nombre'] ?? '') : $equiposPed[$paraEquipo][0]) . '.'
            . ($nCorreoPed ? ' También le avisamos por correo (' . $nCorreoPed . ').' : ''));

    case 'pedido_responder':
    case 'pedido_estado':
        if (!class_exists('PedidoRepo')) redirigir(paginaOrigen(), 'Falta subir lib/tasks/Pedidos.php al servidor.', 'error');
        if (Auth::esSupervisor()) redirigir('pedidos.php', 'Un supervisor solo observa los pedidos.', 'error');
        $pedRepo = new PedidoRepo();
        $yoPed = Auth::usuario();
        $miPed = (int)$yoPed['id'];
        $ped = $pedRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$ped || !PedidoRepo::puedeVer($ped, $yoPed)) redirigir('pedidos.php', 'Ese pedido no existe o no es tuyo.', 'error');
        $volverPed = 'pedidos.php#p-' . (int)$ped['id'];
        $esQuienPide = (int)$ped['de_id'] === $miPed;
        $atiende = PedidoRepo::esParaMi($ped, $yoPed) || Auth::esAdmin();
        $notaPed = mb_substr(str_replace("\r", '', trim((string)($_POST['texto'] ?? ''))), 0, 2000);
        // El otro lado: si escribe quien pidió, el equipo (o quien lo tomó); si no, quien pidió
        $otroLado = $esQuienPide
            ? ((int)($ped['tomado_por'] ?? 0) > 0 ? [(int)$ped['tomado_por']] : PedidoRepo::destinatarios($ped, $miembros))
            : [(int)$ped['de_id']];

        if ($accion === 'pedido_responder') {
            if ($notaPed === '') redirigir($volverPed, 'Escribe la respuesta.', 'error');
            $pedRepo->responder((int)$ped['id'], $miPed, $notaPed);
            avisoPanel($otroLado, 'pedido', $yoPed['nombre'] . ' respondió en un pedido', '«' . $ped['titulo'] . '» · ' . $notaPed, $volverPed);
            if (method_exists('Mailer', 'notificarPedido') && Mailer::listo()) {
                foreach ($otroLado as $midPed) {
                    if ($mPed = $miembros->buscar($midPed)) Mailer::notificarPedido($pedRepo->buscar((int)$ped['id']) ?? $ped, $yoPed, $mPed, 'respuesta', $notaPed);
                }
            }
            redirigir($volverPed, 'Respuesta enviada.');
        }

        $op = (string)($_POST['op'] ?? '');
        $abiertoPed = PedidoRepo::abierto($ped);
        $cambio = match (true) {
            $op === 'tomar'    && $atiende && ($ped['estado'] ?? '') === 'abierto' => ['estado' => 'en_curso', 'tomado_por' => $miPed],
            $op === 'hecho'    && $atiende && $abiertoPed => ['estado' => 'hecho', 'tomado_por' => (int)($ped['tomado_por'] ?? 0) ?: $miPed, 'resuelto_en' => date('Y-m-d H:i')],
            $op === 'rechazar' && $atiende && $abiertoPed => ['estado' => 'rechazado', 'resuelto_en' => date('Y-m-d H:i')],
            $op === 'cancelar' && $esQuienPide && $abiertoPed => ['estado' => 'cancelado', 'resuelto_en' => date('Y-m-d H:i')],
            $op === 'reabrir'  && $esQuienPide && !$abiertoPed => ['estado' => 'abierto', 'tomado_por' => 0, 'resuelto_en' => ''],
            default => null,
        };
        if (!$cambio) redirigir($volverPed, 'Eso no se puede hacer con este pedido ahora.', 'error');
        $pedRepo->actualizar((int)$ped['id'], $cambio);
        if ($notaPed !== '') $pedRepo->responder((int)$ped['id'], $miPed, $notaPed);
        $rotulosPed = ['tomar' => 'tomó tu pedido', 'hecho' => 'terminó tu pedido', 'rechazar' => 'rechazó tu pedido',
                       'cancelar' => 'canceló su pedido', 'reabrir' => 'reabrió su pedido'];
        avisoPanel($otroLado, 'pedido', $yoPed['nombre'] . ' ' . $rotulosPed[$op],
            '«' . $ped['titulo'] . '»' . ($notaPed !== '' ? ' · ' . $notaPed : ''), $volverPed);
        if (method_exists('Mailer', 'notificarPedido') && Mailer::listo() && in_array($op, ['hecho', 'rechazar'], true)) {
            if ($mPed = $miembros->buscar((int)$ped['de_id'])) Mailer::notificarPedido($pedRepo->buscar((int)$ped['id']) ?? $ped, $yoPed, $mPed, $op, $notaPed);
        }
        $flashPed = ['tomar' => 'Lo tomaste: quien lo pidió ya sabe que estás en eso.', 'hecho' => 'Pedido marcado como hecho.',
                     'rechazar' => 'Pedido rechazado.', 'cancelar' => 'Pedido cancelado.', 'reabrir' => 'Pedido reabierto.'];
        redirigir($volverPed, $flashPed[$op]);

    case 'perfil_telefono':
        $yoTel = Auth::usuario();
        $tel = telefonoEntrada($_POST['telefono'] ?? '');
        if ($tel === '') redirigir(paginaOrigen(), 'Ese teléfono no es válido. ' . MiembroRepo::TELEFONO_AYUDA, 'error');
        $miembros->actualizar((int)$yoTel['id'], ['telefono' => $tel]);
        redirigir(paginaOrigen(), 'Listo, guardamos tu teléfono.');

    /* ---------- Tutoriales en video (lib/help/Tutoriales.php): solo administrador ---------- */
    case 'tutorial_visto':
        header('Content-Type: application/json; charset=utf-8');
        if (class_exists('Tutoriales')) {
            Tutoriales::marcarVisto((int)($_POST['id'] ?? 0), (int)(Auth::usuario()['id'] ?? 0), (string)($_POST['como'] ?? 'cerrado'));
        }
        exit('{"ok":true}');

    /* ---------- Colorimetría de proyectos (lib/releases/Colorimetria.php · colorimetria.php) ---------- */
    case 'col_medir':
    case 'col_conf':
    case 'col_conf_reset':
        require_once __DIR__ . '/lib/releases/Colorimetria.php';
        if (is_file(__DIR__ . '/lib/releases/Releases.php')) require_once __DIR__ . '/lib/releases/Releases.php';
        if ($accion === 'col_medir') {
            $tCol = ($_POST['t'] ?? '') === 'equipo' ? 'equipo' : 'proyecto';
            $rCol = (string)($_POST['r'] ?? '');
            // De vuelta a la página donde se abrió (el proyecto o el equipo), si es del panel
            $volCol = (string)($_POST['volver'] ?? '');
            if (!preg_match('#^(proyecto\.php\?id=\d+|analitica\.php\?id=\d+(\#an-salud)?|releases\.php\?[^\s<>"]*)$#', $volCol)) $volCol = $tCol === 'equipo' ? 'releases.php' : 'proyecto.php?id=' . (int)$rCol;
            if (!Colorimetria::puedeMedir($tCol, $rCol)) redirigir($volCol, 'Los valores del mes los anota el administrador o quien gestiona ese proyecto.', 'error');
            try {
                $perCol = (string)($_POST['periodo'] ?? '');
                Colorimetria::guardarFicha($tCol, $rCol, $_POST);
                Colorimetria::guardarMedicion($tCol, $rCol, $perCol, (array)($_POST['vals'] ?? []), (string)($_POST['nota'] ?? ''), (int)(Auth::usuario()['id'] ?? 0));
                redirigir($volCol, 'Listo: quedaron los valores de ' . $perCol . ' y la salud se recalculó.');
            } catch (Throwable $e) {
                redirigir($volCol, $e->getMessage(), 'error');
            }
        }
        // La configuración la cambia solo el administrador (no está en la lista de «cualquiera»)
        if ($accion === 'col_conf_reset') {
            Colorimetria::restablecer();
            redirigir('colorimetria.php?v=config', 'Listo: volvieron los valores recomendados de la guía.');
        }
        try {
            Colorimetria::guardarConf($_POST);
            redirigir('colorimetria.php?v=config', 'Configuración guardada: la salud de todos los proyectos ya se calcula con estos valores.');
        } catch (Throwable $e) {
            redirigir('colorimetria.php?v=config', $e->getMessage(), 'error');
        }

    /* ---------- Mesa de ayuda (lib/support/MesaAyuda.php · mesa_ayuda.php): administrador o coordinación ---------- */
    case 'mesa_sala':
    case 'mesa_cuenta':
    case 'mesa_clave':
    case 'mesa_turno':
        require_once __DIR__ . '/lib/support/MesaAyuda.php';
        if (!MesaAyuda::puedeEditar()) redirigir('mesa_ayuda.php', 'Solo la coordinación de la mesa cambia esto.', 'error');
        $confM = MesaAyuda::conf();
        if ($accion === 'mesa_sala') {
            $salaM = (string)($_POST['sala'] ?? '');
            if (!isset($confM['salas'][$salaM])) redirigir('mesa_ayuda.php', 'Esa sala no existe.', 'error');
            $urlM = trim((string)($_POST['url'] ?? ''));
            if ($urlM !== '' && !preg_match('#^https://[^\s]+$#i', $urlM)) redirigir('mesa_ayuda.php', 'El enlace de la sala debe empezar con https://', 'error');
            $confM['salas'][$salaM] = array_replace($confM['salas'][$salaM], [
                'url' => $urlM,
                'id' => mb_substr(trim((string)($_POST['id_reunion'] ?? '')), 0, 40),
                'codigo' => mb_substr(trim((string)($_POST['codigo'] ?? '')), 0, 40),
            ]);
            MesaAyuda::guardarConf(['salas' => $confM['salas']]);
            redirigir('mesa_ayuda.php', 'Listo: se guardó la sala de ' . MesaAyuda::nombreSala($salaM) . '.');
        }
        if ($accion === 'mesa_cuenta') {
            $nM = (int)($_POST['n'] ?? 0);
            if (!isset($confM['responsables'][$nM])) redirigir('mesa_ayuda.php', 'Ese responsable no existe.', 'error');
            $correoM = trim((string)($_POST['correo'] ?? ''));
            if ($correoM !== '' && !filter_var($correoM, FILTER_VALIDATE_EMAIL)) redirigir('mesa_ayuda.php', 'Ese correo no es válido.', 'error');
            $midM = (int)($_POST['miembro'] ?? 0);
            if ($midM && !(new MiembroRepo())->buscar($midM)) redirigir('mesa_ayuda.php', 'Esa persona no está en el equipo.', 'error');
            $otroM = MesaAyuda::numeroDe($midM);
            if ($midM && $otroM && $otroM !== $nM) redirigir('mesa_ayuda.php', 'Esa persona ya es el responsable ' . $otroM . '.', 'error');
            $confM['responsables'][$nM] = ['miembro' => $midM, 'correo' => $correoM];
            MesaAyuda::guardarConf(['responsables' => $confM['responsables']]);
            redirigir('mesa_ayuda.php', 'Listo: se guardó el responsable ' . $nM . '.');
        }
        if ($accion === 'mesa_clave') {
            MesaAyuda::guardarConf(['clave' => mb_substr(trim((string)($_POST['clave'] ?? '')), 0, 60)]);
            redirigir('mesa_ayuda.php', 'Listo: se guardó la clave de las cuentas.');
        }
        $okM = MesaAyuda::cambiarResponsable((int)($_POST['turno'] ?? 0), (int)($_POST['n'] ?? 0));
        redirigir('mesa_ayuda.php', $okM ? 'Listo: el turno cambió de responsable. Los avisos le llegan a quien entra.' : 'No se pudo cambiar ese turno.', $okM ? 'success' : 'error');

    /* ---------- Actividades complementarias (lib/tasks/Actividades.php · actividades.php) ----------
       Tarea propia, participación en una tarea ajena o un requerimiento suelto, y
       la validación de quien lleva el proyecto. Los modales envían por fetch: si
       algo no pasa el filtro, el error se muestra en el modal sin perder lo escrito. */
    case 'act_propia':
    case 'act_req':
    case 'act_participar':
    case 'act_validar':
        require_once __DIR__ . '/lib/tasks/Actividades.php';
        $yoA = Auth::usuario();
        $ajaxA = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        $volverA = preg_match('#^(actividades|proyecto)\.php(\?[\w=&%-]*)?$#', (string)($_POST['volver'] ?? '')) ? (string)$_POST['volver'] : 'actividades.php';
        $finA = function (bool $ok, string $msg) use ($ajaxA, $volverA): never {
            if ($ajaxA) {
                if ($ok) $_SESSION['flash'][] = ['success', $msg];
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => $ok, 'error' => $ok ? '' : $msg, 'url' => $volverA], JSON_UNESCAPED_UNICODE);
                exit;
            }
            redirigir($volverA, $msg, $ok ? 'success' : 'error');
        };
        if (verComo() || Auth::esSupervisor()) $finA(false, 'Desde esta vista no se registran actividades.');
        if ($accion === 'act_propia') {
            $rA = Actividades::crearPropia($yoA, $_POST);
            if (is_string($rA)) $finA(false, $rA);
            $valA = Actividades::validacionDe($rA)['estado'] === 'validada';
            $finA(true, 'Listo: «' . $rA['titulo'] . '» quedó en el tablero' . ($valA ? ' y en tu informe semanal.' : '. Cuando la valide quien lleva el proyecto, cuenta en tu informe.'));
        }
        if ($accion === 'act_req') {
            $rA = Actividades::crearReqPropio($yoA, $_POST);
            if (is_string($rA)) $finA(false, $rA);
            $valA = Actividades::validacionDe($rA)['estado'] === 'validada';
            $finA(true, 'Listo: «' . $rA['titulo'] . '» quedó en Requerimientos a tu nombre' . ($valA ? ' y en tu informe semanal.' : '. Cuando lo valide un administrador, cuenta en tu informe.'));
        }
        if ($accion === 'act_participar') {
            $rA = Actividades::registrarParticipacion($yoA, $_POST);
            if (is_string($rA)) $finA(false, $rA);
            $finA(true, 'Listo: tu participación en «' . $rA['titulo'] . '» quedó registrada. Va en tu informe y la confirma quien tiene esa actividad.');
        }
        $claseA = in_array($_POST['clase'] ?? '', ['part', 'req'], true) ? (string)$_POST['clase'] : 'tarea';
        $rA = Actividades::validar($claseA, (int)($_POST['id'] ?? 0), ($_POST['cuenta'] ?? '') === '1', (string)($_POST['motivo'] ?? ''), $yoA);
        if (is_string($rA)) $finA(false, $rA);
        $finA(true, ($_POST['cuenta'] ?? '') === '1' ? 'Listo: cuenta para su informe semanal.' : 'Listo: no cuenta. Le avisamos con tu motivo.');

    /* ---------- Calendario general: los feriados nacionales (lib/releases/Feriados.php · calendario.php) ---------- */
    case 'feriado_agregar':
    case 'feriado_quitar':
    case 'feriado_traer':
        $anioF = max(2020, min(2100, (int)($_POST['anio'] ?? date('Y'))));
        try {
            if ($accion === 'feriado_agregar') {
                $fF = Feriados::agregar((string)($_POST['fecha'] ?? ''), (string)($_POST['nombre'] ?? ''));
                redirigir('calendario.php?a=' . substr((string)$fF['fecha'], 0, 4), 'Listo: el ' . date('d/m/Y', strtotime($fF['fecha'])) . ' («' . $fF['nombre'] . '») no se cuenta como día hábil.');
            }
            if ($accion === 'feriado_quitar') {
                Feriados::quitar((int)($_POST['id'] ?? 0));
                redirigir('calendario.php?a=' . $anioF, 'Listo: ese día vuelve a contarse como hábil.');
            }
            $rF = Feriados::sincronizar($anioF);
            $deF = ['oficial' => 'el calendario oficial', 'base' => 'la base pública Nager.Date', 'respaldo' => 'la lista guardada (la base pública no respondió)'][$rF['fuente']] ?? '';
            redirigir('calendario.php?a=' . $anioF, $rF['fuente'] === 'ninguna'
                ? 'No se pudieron traer los feriados de ' . $anioF . ': la base pública no respondió. Prueba más tarde o agrégalos a mano.'
                : ($rF['nuevos'] ? 'Se agregaron ' . count($rF['nuevos']) . ' feriado(s) de ' . $anioF . ' desde ' . $deF . '.' : 'Ya estaban los ' . $rF['total'] . ' feriados de ' . $anioF . ' (' . $deF . ').'),
                $rF['fuente'] === 'ninguna' ? 'error' : 'success');
        } catch (Throwable $e) {
            redirigir('calendario.php?a=' . $anioF, $e->getMessage(), 'error');
        }

    // 'tutorial_crear' va aquí, con las demás de tutoriales (se había quedado arriba,
    // pegado a Colorimetría, y crear un tutorial caía en su código)
    case 'tutorial_crear':
    case 'tutorial_quitar':
    case 'tutorial_avisar':
        if (!class_exists('Tutoriales')) redirigir('index.php', 'Los tutoriales no están disponibles en este servidor.', 'error');
        if ($accion === 'tutorial_avisar') {
            $ta = Tutoriales::avisar((int)($_POST['id'] ?? 0), !empty($_POST['avisar']));
            redirigir('tutoriales.php', !$ta ? 'Ese tutorial ya no estaba.'
                : (!empty($ta['avisar']) ? 'Listo: a cada persona le sale «' . $ta['titulo'] . '» al entrar al panel.' : 'Ya no se avisa de «' . $ta['titulo'] . '».'));
        }
        if ($accion === 'tutorial_quitar') {
            $tq = Tutoriales::quitar((int)($_POST['id'] ?? 0));
            redirigir('tutoriales.php', $tq ? 'Quitamos «' . $tq['titulo'] . '» del panel.' : 'Ese tutorial ya no estaba.');
        }
        $tc = Tutoriales::crear($_POST, (int)(Auth::usuario()['id'] ?? 0));
        if (is_string($tc)) redirigir('tutoriales.php', $tc, 'error');
        redirigir('tutoriales.php', 'Publicamos «' . $tc['titulo'] . '».' . (!empty($tc['avisar']) ? ' A cada persona le sale en una ventana al entrar al panel.' : ''));

    /* ---------- Notificaciones nativas (lib/notifications/Push.php) ---------- */
    case 'push_suscribir':
    case 'push_quitar':
    case 'push_prefs':
    case 'push_prueba':
        $yoP   = Auth::usuario();          // siempre quien entró, nunca el «ver como»
        $midP  = (int)$yoP['id'];
        $uaP   = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $volverP = 'notificaciones.php?tab=dispositivos';
        $listoP = class_exists('Push') && Push::activo();
        if ($accion === 'push_suscribir') {
            // Lo llama assets/ds.js (o el service worker): responde JSON
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            if (!$listoP) exit(json_encode(['ok' => false, 'error' => 'Los avisos nativos no están disponibles en este servidor.'], JSON_UNESCAPED_UNICODE));
            if (!empty($_POST['anterior'])) Push::quitarEndpoint($midP, (string)$_POST['anterior']);
            $errP = Push::suscribir($midP, (string)($_POST['sub'] ?? ''), $uaP);
            exit(json_encode($errP === '' ? ['ok' => true, 'equipo' => Push::equipo($uaP)] : ['ok' => false, 'error' => $errP], JSON_UNESCAPED_UNICODE));
        }
        if (!$listoP) redirigir($volverP, 'Los avisos nativos no están disponibles en este servidor.', 'error');
        if ($accion === 'push_quitar') {
            Push::quitar($midP, (int)($_POST['id'] ?? 0));
            redirigir($volverP, 'Ese dispositivo ya no recibirá avisos.');
        }
        if ($accion === 'push_prefs') {
            Push::guardarPrefs($midP, ['correo' => !empty($_POST['correo']), 'avisos' => !empty($_POST['avisos'])]);
            redirigir($volverP, 'Guardamos qué avisos te llegan.');
        }
        $nP = Push::enviar([$midP], [
            'titulo' => 'Así te llegan los avisos',
            'texto'  => 'Aviso de prueba de InnoTech Hub: si lo ves, este dispositivo está listo.',
            'url'    => $volverP,
            'tag'    => 'prueba',
        ], 'prueba');
        redirigir($volverP, $nP ? 'Enviamos un aviso de prueba a ' . $nP . ($nP === 1 ? ' dispositivo.' : ' dispositivos.')
                                : 'No llegó a ningún dispositivo: primero actívalo en el equipo donde quieras recibirlo.', $nP ? 'success' : 'error');

    /* ---------- Correo InnoTech (lib/mail/Correo.php) ---------- */
    case 'correo_respuesta_ia':
        // La respuesta que armó la IA (assets/ia.js) va al formulario de responder, con la cita debajo
        if (!Auth::esAdmin()) redirigir('notificaciones.php', 'Responder con IA es solo para administradores.', 'error');
        $cRi = (string)($_POST['c'] ?? '');
        $uidRi = (int)($_POST['uid'] ?? 0);
        $_SESSION['correo_respuesta_ia'] = ['c' => $cRi, 'uid' => $uidRi, 'texto' => mb_substr(str_replace("\r\n", "\n", (string)($_POST['texto'] ?? '')), 0, 20000)];
        $qRi = http_build_query(['redactar' => 1, 'c' => $cRi, 'responder' => $uidRi]);
        redirigir(str_ends_with((string)parse_url(paginaOrigen(), PHP_URL_PATH), '/correo.php') ? 'correo.php?' . $qRi : 'notificaciones.php?tab=correo&' . $qRi);

    case 'correo_conectar':
    case 'correo_desconectar':
    case 'correo_enviar':
    case 'correo_marcar':
    case 'correo_marcar_varios':
    case 'correo_leidos':
    case 'correo_eliminar':
    case 'correo_conf':
        if (!class_exists('Correo')) redirigir('notificaciones.php', 'El correo dentro del panel no está instalado.', 'error');
        @set_time_limit(120);   // enviar con adjuntos puede tardar
        $yoC   = Auth::usuario();          // siempre quien entró, nunca el «ver como»
        $midC  = (int)$yoC['id'];
        $cC    = (string)($_POST['c'] ?? '');
        // Desde la app del correo (correo.php, instalada en el celular) se vuelve a ella, no al panel
        $enAppC = str_ends_with((string)parse_url(paginaOrigen(), PHP_URL_PATH), '/correo.php');
        $urlC  = fn(array $q = []) => $enAppC
            ? 'correo.php' . (($qC = array_filter($q, fn($v) => $v !== '' && $v !== 0)) ? '?' . http_build_query($qC) : '')
            : 'notificaciones.php?' . http_build_query(['tab' => 'correo'] + array_filter($q, fn($v) => $v !== '' && $v !== 0));
        if ($accion === 'correo_conf') {
            $hostOk = fn($h) => preg_match('/^[a-z0-9.-]{3,120}$/i', trim((string)$h)) ? strtolower(trim((string)$h)) : '';
            $imapH = $hostOk($_POST['imap_host'] ?? '');
            $smtpH = $hostOk($_POST['smtp_host'] ?? '');
            if ($imapH === '' || $smtpH === '') redirigir($urlC(), 'Revisa los servidores: solo letras, números, puntos y guiones.', 'error');
            $doms = implode(', ', array_filter(array_map(fn($d) => preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d) ? $d : '',
                preg_split('/[\s,;]+/', strtolower(str_replace('@', '', (string)($_POST['dominio'] ?? '')))))));
            Config::guardar(['correo_buzon' => [
                'activo'        => !empty($_POST['activo']),
                'imap_host'     => $imapH,
                'imap_puerto'   => max(1, min(65535, (int)($_POST['imap_puerto'] ?? 993))),
                'smtp_host'     => $smtpH,
                'smtp_puerto'   => max(1, min(65535, (int)($_POST['smtp_puerto'] ?? 465))),
                'dominio'       => $doms,
                'verificar_ssl' => !empty($_POST['verificar_ssl']),
            ]]);
            unset($_SESSION['correo_carpetas']);
            redirigir($urlC(), 'Guardamos el servidor de correo.');
        }
        if ($accion === 'correo_conectar') {
            $errC = Correo::sincronizar($midC, (string)($_POST['email'] ?? ''), (string)($_POST['clave'] ?? ''));
            if ($errC !== '') redirigir($urlC(), $errC, 'error');
            redirigir($urlC(), '¡Listo! Tu correo quedó sincronizado.');
        }
        if ($accion === 'correo_desconectar') {
            Correo::desconectar($midC);
            $nCp = class_exists('CorreoCopias') ? CorreoCopias::borrarTodo($midC) : 0;
            redirigir($urlC(), 'Desconectamos tu correo y borramos la contraseña guardada' . ($nCp ? ' y los ' . $nCp . ' correos que el panel guardó' : '') . '. Tu buzón sigue igual.');
        }
        if (!Correo::conectado($midC)) redirigir($urlC(), 'Primero sincroniza tu correo.', 'error');
        try {
            // «Marcar todos como leídos»: lo no leído de la carpeta, en el servidor y en lo guardado del panel
            if ($accion === 'correo_leidos') {
                $imapC  = Correo::abrir($midC);
                $carpC  = Correo::carpetaValida(Correo::carpetas($imapC, $midC), $cC);
                $imapC->abrir($carpC['nombre'], true);
                $sinLeerC = $imapC->buscar('', true);
                $imapC->marcarVarios($sinLeerC, '\\Seen');
                $nC = count($sinLeerC) + (class_exists('CorreoCopias') ? CorreoCopias::marcarCarpeta($midC, $carpC['nombre']) : 0);
                if ($carpC['tipo'] === 'inbox') Correo::anotarNoLeidos($midC, 0);
                $imapC->cerrar();
                redirigir($urlC(['c' => $carpC['nombre']]), $nC ? 'Listo: todo ' . $carpC['etiqueta'] . ' está leído.' : 'No había correos sin leer.', $nC ? 'success' : 'info');
            }
            // Los elegidos con su casilla: leídos o no leídos, todos de una
            if ($accion === 'correo_marcar_varios') {
                $volverVC = ['p' => max(0, (int)($_POST['p'] ?? 0)), 'q' => mb_substr(trim((string)($_POST['q'] ?? '')), 0, 100)];
                // Una casilla puede traer una conversación entera («12,15,18»)
                $uidsC = array_slice(array_values(array_unique(array_filter(array_map('intval', preg_split('/\s*,\s*/', implode(',', array_map('strval', (array)($_POST['uids'] ?? []))))), fn($u) => $u > 0))), 0, 500);
                if (!$uidsC) redirigir($urlC(['c' => $cC] + $volverVC), 'Elige primero los correos con su casilla.', 'info');
                $leidoC = !empty($_POST['leido']);
                $imapC  = Correo::abrir($midC);
                $carpC  = Correo::carpetaValida(Correo::carpetas($imapC, $midC), $cC);
                $imapC->abrir($carpC['nombre'], true);
                $imapC->marcarVarios($uidsC, '\\Seen', $leidoC);
                if (class_exists('CorreoCopias')) foreach ($uidsC as $uC) CorreoCopias::marcar($midC, $carpC['nombre'], $uC, $leidoC);
                if ($carpC['tipo'] === 'inbox') {   // el número de la campana y del menú, al día
                    Correo::anotarNoLeidos($midC, class_exists('CorreoCopias') ? CorreoCopias::noLeidos($imapC, $midC, 'INBOX') : (int)$imapC->estado('INBOX')['no_leidos']);
                }
                $imapC->cerrar();
                $nVC = count($uidsC);
                redirigir($urlC(['c' => $carpC['nombre']] + $volverVC),
                    'Listo: ' . $nVC . ($nVC === 1 ? ' correo marcado como ' : ' correos marcados como ') . ($leidoC ? 'leído' : 'no leído') . ($nVC === 1 ? '.' : 's.'));
            }
            if ($accion === 'correo_marcar' || $accion === 'correo_eliminar') {
                $uidC   = (int)($_POST['uid'] ?? 0);
                $imapC  = Correo::abrir($midC);
                $carpsC = Correo::carpetas($imapC, $midC);
                $carpC  = Correo::carpetaValida($carpsC, $cC);
                $imapC->abrir($carpC['nombre'], true);
                $copiasC = class_exists('CorreoCopias');
                if ($accion === 'correo_marcar') {
                    $leidoC = !empty($_POST['leido']);
                    $imapC->marcar($uidC, '\\Seen', $leidoC);
                    if ($copiasC) CorreoCopias::marcar($midC, $carpC['nombre'], $uidC, $leidoC);
                    $imapC->cerrar();
                    redirigir($urlC(['c' => $carpC['nombre'], 'p' => max(0, (int)($_POST['p'] ?? 0)), 'q' => mb_substr(trim((string)($_POST['q'] ?? '')), 0, 100)]),
                        $leidoC ? 'Marcado como leído.' : 'Lo marcamos como no leído.');
                }
                // Lo que se borra en el panel se va también de lo guardado (si no, volvería a salir en Recibidos)
                $quitadoC = $copiasC && CorreoCopias::quitar($midC, $carpC['nombre'], $uidC);
                $papeleraC = Correo::carpetaDeTipo($carpsC, 'trash');
                if (!$imapC->traer([$uidC], 'UID')) {
                    // Ya no estaba en el servidor (solo en lo guardado del panel)
                    $imapC->cerrar();
                    redirigir($urlC(['c' => $carpC['nombre']]), $quitadoC ? 'Lo quitamos de Recibidos.' : 'Ese correo ya no estaba.');
                }
                if ($carpC['tipo'] === 'trash' || $papeleraC === null) {
                    $imapC->borrar($uidC);
                    $msgC = 'Correo borrado.';
                } else {
                    $imapC->mover($uidC, $papeleraC);
                    $msgC = 'Lo movimos a la papelera.';
                }
                $imapC->cerrar();
                redirigir($urlC(['c' => $carpC['nombre']]), $msgC);
            }

            // correo_enviar. Si algo falla, lo escrito vuelve al formulario.
            // Hasta 250 MB de adjuntos se codifican en base64 en memoria y pueden tardar: damos margen.
            @ini_set('memory_limit', '1024M');
            @set_time_limit(600);
            $topeMbC = (int)(Correo::TOPE_ADJUNTOS / 1048576);
            $_SESSION['correo_borrador'] = [
                'para' => (string)($_POST['para'] ?? ''), 'cc' => (string)($_POST['cc'] ?? ''), 'cco' => (string)($_POST['cco'] ?? ''),
                'asunto' => (string)($_POST['asunto'] ?? ''), 'texto' => (string)($_POST['texto'] ?? ''),
                'html' => HtmlRico::limpiar((string)($_POST['html'] ?? '')),
                'en_respuesta_a' => (string)($_POST['en_respuesta_a'] ?? ''), 'referencias' => (string)($_POST['referencias'] ?? ''),
                'reenviar_uid' => (int)($_POST['reenviar_uid'] ?? 0),
                'prioridad' => (int)($_POST['prioridad'] ?? 3), 'acuse' => !empty($_POST['acuse']), 'dsn' => !empty($_POST['dsn']),
                'guardar_en' => (string)($_POST['guardar_en'] ?? ''),
            ];
            $adjC = [];
            $totalC = 0;
            // La carpeta que la persona asignó a cada adjunto, en el mismo orden que los archivos.
            $carpetasAdjC = (array)($_POST['adjuntos_carpeta'] ?? []);
            $carpetaAdj = function ($k) use ($carpetasAdjC): string {
                $v = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string)($carpetasAdjC[$k] ?? '')));
                return $v !== '' ? mb_substr($v, 0, 80) : '';
            };
            if (!empty($_FILES['adjuntos']['name']) && is_array($_FILES['adjuntos']['name'])) {
                foreach ($_FILES['adjuntos']['name'] as $k => $nomC) {
                    $errU = (int)($_FILES['adjuntos']['error'][$k] ?? UPLOAD_ERR_NO_FILE);
                    if ($errU === UPLOAD_ERR_NO_FILE) continue;
                    if ($errU !== UPLOAD_ERR_OK) {
                        throw new CorreoError('El adjunto «' . $nomC . '» no se pudo subir: quizá pesa más de lo que deja el servidor (' . ini_get('upload_max_filesize') . ').', 'uso');
                    }
                    $tmpC = (string)$_FILES['adjuntos']['tmp_name'][$k];
                    if (!is_uploaded_file($tmpC)) continue;
                    $totalC += (int)filesize($tmpC);
                    if ($totalC > Correo::TOPE_ADJUNTOS) throw new CorreoError('Los adjuntos pasan de ' . $topeMbC . ' MB en total.', 'uso');
                    $tipoC = 'application/octet-stream';
                    if (class_exists('finfo')) $tipoC = (string)((new finfo(FILEINFO_MIME_TYPE))->file($tmpC) ?: $tipoC);
                    $adjC[] = ['nombre' => (string)$nomC, 'tipo' => $tipoC, 'carpeta' => $carpetaAdj($k), 'datos' => (string)file_get_contents($tmpC)];
                }
            }
            // Reenviar: van también los adjuntos del correo original
            $reUid = (int)($_POST['reenviar_uid'] ?? 0);
            if ($reUid > 0) {
                $imapC = Correo::abrir($midC);
                $carpC = Correo::carpetaValida(Correo::carpetas($imapC, $midC), $cC);
                $imapC->abrir($carpC['nombre']);
                $origC = $imapC->crudo($reUid);
                $imapC->cerrar();
                // Si ya no está en el servidor, los adjuntos salen de lo que guardó el panel
                $adjsOrigC = $origC !== '' ? CorreoMime::analizar($origC)['adjuntos']
                    : (class_exists('CorreoCopias') ? CorreoCopias::adjuntos($midC, $carpC['nombre'], $reUid) : []);
                if ($adjsOrigC) {
                    foreach ($adjsOrigC as $a) {
                        if ($a['inline'] && $a['cid'] !== '') continue;
                        $totalC += (int)$a['tam'];
                        if ($totalC > Correo::TOPE_ADJUNTOS) throw new CorreoError('Con los adjuntos del original se pasa de ' . $topeMbC . ' MB.', 'uso');
                        $adjC[] = ['nombre' => $a['nombre'], 'tipo' => $a['tipo'], 'datos' => $a['datos']];
                    }
                }
            }
            $envC = Correo::enviar($midC, trim((string)$yoC['nombre']), [
                'para' => $_POST['para'] ?? '', 'cc' => $_POST['cc'] ?? '', 'cco' => $_POST['cco'] ?? '',
                'asunto' => $_POST['asunto'] ?? '', 'texto' => $_POST['texto'] ?? '', 'html' => (string)($_POST['html'] ?? ''),
                'firma' => !empty($_POST['firma_incluir']),
                'en_respuesta_a' => $_POST['en_respuesta_a'] ?? '', 'referencias' => $_POST['referencias'] ?? '',
                'adjuntos' => $adjC,
                // Opciones de envío (como en Roundcube): prioridad, confirmación de lectura, aviso de entrega y dónde guardar la copia
                'prioridad' => (int)($_POST['prioridad'] ?? 3), 'acuse' => !empty($_POST['acuse']), 'dsn' => !empty($_POST['dsn']),
                'guardar_en' => (string)($_POST['guardar_en'] ?? ''),
            ]);
            unset($_SESSION['correo_borrador']);
            $okC = 'Correo enviado.';
            if (is_array($envC) && ($envC['dsn'] ?? null) === true) $okC .= ' Te llegará un aviso cuando se entregue.';
            if (is_array($envC) && ($envC['dsn'] ?? null) === false) $okC .= ' Tu servidor de correo no admite avisos de entrega: salió sin ese aviso.';
            redirigir($urlC(['c' => $cC]), $okC);
        } catch (CorreoError $e) {
            if ($e->tipo === 'auth') {
                unset($_SESSION['correo_borrador']);
                redirigir($urlC(), $e->getMessage(), 'error');
            }
            // Si falló al enviar, de vuelta al formulario con lo escrito
            redirigir($accion === 'correo_enviar' ? $urlC(['redactar' => 1, 'c' => $cC]) : paginaOrigen(), $e->getMessage(), 'error');
        }

    case 'auth_logout':
        Auth::salir();
        redirigir('login.php', 'Sesión cerrada.');

    /* ---------- Proyectos ---------- */

    case 'proyecto_crear':
        if (trim($_POST['nombre'] ?? '') === '') {
            redirigir('index.php', 'El nombre del proyecto es obligatorio.', 'error');
        }
        $_POST['po']    = poAnalistaValido((int)($_POST['po'] ?? 0), $miembros);
        $_POST['scrum'] = scrumValido((int)($_POST['scrum'] ?? 0), $miembros);
        $p = $proyectos->crear($_POST);
        // Portada ilustrada ('' = automática según el nombre) y los de relevo (PO y SM)
        $extraCrear = ['po_relevo' => poRelevoValido((int)($_POST['po_relevo'] ?? 0), (int)$_POST['po'], $miembros),
                       'sm_relevo' => smRelevoValido((int)($_POST['sm_relevo'] ?? 0), (int)$_POST['scrum'], $miembros)];
        if (isset($_POST['portada'])) $extraCrear['portada'] = UI::portadaEntrada($_POST['portada']);
        $proyectos->actualizar((int)$p['id'], $extraCrear);
        $avisoEquipo = avisarNuevosDelProyecto([], (array)($p['miembros'] ?? []), $p, $miembros);
        redirigir('proyecto.php?id=' . $p['id'], 'Proyecto «' . $p['nombre'] . '» creado.' . $avisoEquipo);

    case 'proyecto_equipo':
        // Guarda solo la lista de participantes (desde el tablero)
        $id = (int)($_POST['id'] ?? 0);
        $p = $proyectos->buscar($id);
        if (!$p) {
            redirigir('index.php', 'Proyecto no encontrado.', 'error');
        }
        $equipoAntes = (array)($p['miembros'] ?? []);
        $equipoNuevo = ProyectoRepo::miembrosEntrada($_POST['miembros'] ?? []);
        $proyectos->actualizar($id, ['miembros' => $equipoNuevo]);
        $avisoEquipo = avisarNuevosDelProyecto($equipoAntes, $equipoNuevo, $proyectos->buscar($id), $miembros);
        redirigir('proyecto.php?id=' . $id, ($equipoNuevo
            ? 'Equipo del proyecto actualizado: ' . count($equipoNuevo) . ' persona(s).'
            : 'El proyecto queda abierto a todo el equipo.') . $avisoEquipo);

    /* ---------- Horario de reuniones fijas (las "dailies") ---------- */
    // Lo escribe el Scrum Master de cada proyecto (y el admin en todos). No
    // crea nada en Zoom ni en el calendario: es solo el cuadro de horarios.

    case 'rfija_crear':
        $pidFija = (int)($_POST['proyecto_id'] ?? 0);
        if (!puedeHorarioDelProyecto($pidFija)) {
            redirigir('index.php', 'Solo quien lleva ese proyecto (su Scrum Master o su Product Owner) pone su horario.', 'error');
        }
        if (ProyectoRepo::hora($_POST['hora'] ?? '') === '') {
            redirigir('index.php', 'Pon la hora de la reunión.', 'error');
        }
        (new ReunionFijaRepo())->crear($_POST + ['creador_id' => (int)(Auth::usuario()['id'] ?? 0)]);
        redirigir('index.php', 'Reunión añadida al horario.');

    case 'rfija_editar':
        $fijas = new ReunionFijaRepo();
        $rf = $fijas->buscar((int)($_POST['id'] ?? 0));
        if (!$rf) {
            redirigir('index.php', 'Esa reunión ya no existe.', 'error');
        }
        // Puede quien manda en el proyecto de ANTES y en el de después: si no,
        // se podría mover una reunión ajena a un proyecto propio, o al revés.
        if (!puedeHorarioDelProyecto((int)$rf['proyecto_id']) || !puedeHorarioDelProyecto((int)($_POST['proyecto_id'] ?? 0))) {
            redirigir('index.php', 'Esa reunión no es de un proyecto tuyo.', 'error');
        }
        if (ProyectoRepo::hora($_POST['hora'] ?? '') === '') {
            redirigir('index.php', 'Pon la hora de la reunión.', 'error');
        }
        $fijas->actualizar((int)$rf['id'], $_POST);
        redirigir('index.php', 'Horario actualizado.');

    case 'rfija_eliminar':
        $fijas = new ReunionFijaRepo();
        $rf = $fijas->buscar((int)($_POST['id'] ?? 0));
        if (!$rf) {
            redirigir('index.php', 'Esa reunión ya no existe.', 'error');
        }
        if (!puedeHorarioDelProyecto((int)$rf['proyecto_id'])) {
            redirigir('index.php', 'Esa reunión no es de un proyecto tuyo.', 'error');
        }
        $fijas->eliminar((int)$rf['id']);
        redirigir('index.php', 'Reunión quitada del horario.');

    case 'proyecto_editar':
        $id = (int)($_POST['id'] ?? 0);
        $p = $proyectos->buscar($id);
        if (!$p) {
            redirigir('index.php', 'Proyecto no encontrado.', 'error');
        }
        $equipoAntes = (array)($p['miembros'] ?? []);
        $proyectos->actualizar($id, [
            'nombre'        => trim($_POST['nombre'] ?? ''),
            'descripcion'   => trim($_POST['descripcion'] ?? ''),
            'repos'         => ProyectoRepo::reposEntrada($_POST['repos'] ?? []),
            // La lista nueva manda: se limpian los campos sueltos de antes
            // para no dejar dos fuentes de verdad.
            'repo'          => '',
            'repo_frontend' => '',
            'estado'        => $_POST['estado'] ?? 'activo',
            'icono'         => $_POST['icono'] ?? 'FolderOpen',
            'portada'       => UI::portadaEntrada($_POST['portada'] ?? ''),
            'color'         => Catalogo::colorEntrada($_POST),
            'fecha_inicio'  => ProyectoRepo::fecha($_POST['fecha_inicio'] ?? ''),
            'miembros'      => ProyectoRepo::miembrosEntrada($_POST['miembros'] ?? []),
            'po'            => ($poEd = poAnalistaValido((int)($_POST['po'] ?? 0), $miembros)),
            'po_relevo'     => poRelevoValido((int)($_POST['po_relevo'] ?? 0), $poEd, $miembros),
            'scrum'         => ($smEd = scrumValido((int)($_POST['scrum'] ?? 0), $miembros)),
            'sm_relevo'     => smRelevoValido((int)($_POST['sm_relevo'] ?? 0), $smEd, $miembros),
            'plataforma'    => ProyectoRepo::plataformaEntrada($_POST['plataforma'] ?? ''),
        ]);
        $pAhora = $proyectos->buscar($id);
        $avisoEquipo = avisarNuevosDelProyecto($equipoAntes, (array)($pAhora['miembros'] ?? []), $pAhora, $miembros);
        redirigir('proyecto.php?id=' . $id, 'Proyecto actualizado.' . $avisoEquipo);

    case 'proyecto_estado':
        $id = (int)($_POST['id'] ?? 0);
        $proyectos->actualizar($id, ['estado' => $_POST['estado'] ?? 'activo']);
        redirigir(volverAqui('index.php'), 'Estado del proyecto actualizado.');

    case 'proyecto_eliminar':
        $id = (int)($_POST['id'] ?? 0);
        $p = $proyectos->buscar($id);
        $proyectos->eliminar($id);
        redirigir('index.php', 'Proyecto «' . ($p['nombre'] ?? '') . '» eliminado junto con sus tareas.');

    /* ---------- Tareas ---------- */

    case 'tarea_crear':
        $pid = (int)($_POST['proyecto_id'] ?? 0);
        // El backlog lo arman el Product Owner y el Scrum Master del proyecto (y
        // el admin). Los demás participantes ejecutan, no crean tareas.
        if (!puedeGestionarTareas($pid)) {
            redirigir('proyecto.php?id=' . $pid, 'Solo el Product Owner o el Scrum Master pueden crear tareas.', 'error');
        }
        if (trim($_POST['titulo'] ?? '') === '') {
            redirigir('proyecto.php?id=' . $pid, 'El título de la tarea es obligatorio.', 'error');
        }
        fechasTarea($_POST, 'proyecto.php?id=' . $pid);   // corta si el inicio va después del límite
        // Documentos de respaldo: van con la tarea desde que se asigna
        $rechazados = [];
        $datosTarea = $_POST;
        $datosTarea['origen'] = '';   // a mano; el autor lo pone el modelo con la sesión
        // La descripción es texto enriquecido (se puede pegar tablas): se sanea
        // a lista blanca antes de guardar para que no entre HTML peligroso.
        $datosTarea['descripcion'] = HtmlRico::limpiar($_POST['descripcion'] ?? '');
        $datosTarea['adjuntos'] = guardarAdjuntos('adjuntos', 'tarea_', $rechazados);
        $t = $tareas->crear($datosTarea);
        $deps = $tareas->dependenciasValidas((int)$t['id'], TareaRepo::dependenciasEntrada($_POST), $pid);
        $tareas->actualizar((int)$t['id'], ['dependencias' => $deps, 'depende_de' => $deps[0] ?? 0]);
        $tCreada = $tareas->buscar((int)$t['id']);
        $msgRel = relAmarrar((int)$t['id'], $pid, $_POST);
        [$msg, $tipo] = notificarSiAsignada($t, TareaRepo::asignadosDe($t), [], $proyectos, $miembros);
        $msg .= compartirTareaPorResponsables((int)$t['id'], $_POST['asignados'] ?? [], $tareas, $proyectos, $miembros);
        $msg .= notificarDepsExternas($tCreada, [], $deps, $proyectos, $miembros, $tareas);
        sincronizarCalendario($tCreada, $proyectos, $miembros, $tareas);
        chequearEntrega($pid, $proyectos, $tareas);
        [$msg, $tipo] = avisoAdjuntos($rechazados, $msg, $tipo);
        redirigir('proyecto.php?id=' . $pid, 'Tarea creada.' . $msgRel . $msg, $tipo);

    case 'tarea_estado':
        // Si viene por AJAX (kanban/tabla), respondemos JSON y NO redirigimos:
        // así la página no se recarga y no hay "brinco".
        $ajaxEstado = !empty($_POST['ajax']) || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        $respEstado = function (bool $ok, string $msg = '', array $extra = []) use ($ajaxEstado) {
            if ($ajaxEstado) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => $ok, 'error' => $ok ? '' : $msg] + $extra);
                exit;
            }
            redirigir($ok ? paginaOrigen() : 'index.php', $msg, $ok ? 'success' : 'error');
        };
        $t = $tareas->buscar((int)($_POST['id'] ?? 0));
        if (!$t) {
            $respEstado(false, 'Tarea no encontrada.');
        }
        // El supervisor es solo vista: nunca cambia estados.
        if (Auth::esSupervisor()) {
            $respEstado(false, 'El supervisor solo observa el tablero.');
        }
        // Cada quien puede mover SUS tareas por el tablero; los demás, solo admin.
        if (!Auth::esAdmin() && !TareaRepo::tieneAsignado($t, (int)(Auth::usuario()['id'] ?? 0))) {
            $respEstado(false, 'Solo puedes cambiar el estado de tus tareas.');
        }
        $estadoNuevo = $_POST['estado'] ?? 'pendiente';
        $tareas->actualizar((int)$t['id'],
            ['estado' => $estadoNuevo] + completadaEn($estadoNuevo, $t['estado'] ?? 'pendiente'));
        // Al darla por terminada, quien lleva el proyecto se entera al momento
        $avisoFin = avisarTareaTerminada($t, $t['estado'] ?? 'pendiente', $estadoNuevo, (int)(Auth::usuario()['id'] ?? 0));
        relAlDia([(int)$t['id']]);
        chequearEntrega((int)$t['proyecto_id'], $proyectos, $tareas);
        // Contadores por estado del proyecto, para que el kanban, los tiles de
        // resumen y la barra de avance se actualicen sin recargar. El avance se
        // calcula aqui porque descuenta las tareas con observaciones pendientes:
        // el navegador no puede deducirlo del conteo.
        $pidEstado = (int)$t['proyecto_id'];
        $conteo    = $tareas->resumen($pidEstado);
        $respEstado(true, 'Estado actualizado.' . $avisoFin, [
            'conteo'      => $conteo,
            'avance'      => $tareas->avance($pidEstado),
            'completadas' => $tareas->completadas($pidEstado),
            'total'       => array_sum($conteo),
            // Dónde está ('' si no está completada): la tabla muestra u oculta su lista
            'entrega'     => TareaRepo::entregaDe($tareas->buscar((int)$t['id']) ?? []),
        ]);

    case 'tarea_entrega':
        // Completada: ¿por subir, en el servidor de pruebas o desplegada? (AJAX desde la tabla)
        $finEnt = function (bool $ok, string $msg, array $extra = []): never {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => $ok, 'error' => $ok ? '' : $msg, 'mensaje' => $msg] + $extra, JSON_UNESCAPED_UNICODE));
        };
        $tEnt = $tareas->buscar((int)($_POST['id'] ?? 0));
        if (!$tEnt || !puedeVerProyecto((int)$tEnt['proyecto_id'])) $finEnt(false, 'Tarea no encontrada.');
        if (!UI::puedeMarcarEntrega($tEnt)) $finEnt(false, 'Lo marca quien tiene la tarea, quien lleva el proyecto o quien sube los cambios.');
        if (TareaRepo::entregaDe($tEnt) === '') $finEnt(false, 'Primero márcala como completada.');
        $kEnt = (string)($_POST['entrega'] ?? '');
        if (!isset(TareaRepo::ENTREGAS[$kEnt])) $finEnt(false, 'Elige dónde está: por subir, en el servidor de pruebas o desplegada.');
        $tareas->actualizar((int)$tEnt['id'], ['entrega' => $kEnt, 'entrega_en' => date('Y-m-d H:i'), 'entrega_por' => (int)(Auth::usuario()['id'] ?? 0)]);
        $finEnt(true, TareaRepo::ENTREGAS[$kEnt][0], ['entrega' => $kEnt]);

    case 'tarea_editar':
        $t = $tareas->buscar((int)($_POST['id'] ?? 0));
        if (!$t) {
            redirigir('index.php', 'Tarea no encontrada.', 'error');
        }
        // Editar la tarea (título, asignados, fechas…) es del PO y el Scrum
        // Master del proyecto (y el admin). El resto solo mueve su estado.
        if (!puedeGestionarTareas((int)$t['proyecto_id'])) {
            redirigir('proyecto.php?id=' . (int)$t['proyecto_id'], 'Solo el Product Owner o el Scrum Master pueden editar tareas.', 'error');
        }
        $asignadosAntes = TareaRepo::asignadosDe($t);
        $depsAntes      = TareaRepo::dependenciasDe($t);
        [$fIni, $fLim] = fechasTarea($_POST, 'proyecto.php?id=' . $t['proyecto_id']);

        // Adjuntos: se quitan los marcados (y se borran del disco), se suman
        // los nuevos y el resto se queda como estaba.
        $previos = TareaRepo::adjuntosDe($t);
        $quitar  = array_map('strval', (array)($_POST['quitar_adjunto'] ?? []));
        $fuera   = array_values(array_filter($previos, fn($a) => in_array((string)($a['ruta'] ?? ''), $quitar, true)));
        $quedan  = array_values(array_filter($previos, fn($a) => !in_array((string)($a['ruta'] ?? ''), $quitar, true)));
        $rechazados = [];
        $nuevos  = guardarAdjuntos('adjuntos', 'tarea_', $rechazados);
        borrarAdjuntos($fuera);

        $tareas->actualizar((int)$t['id'], [
            'adjuntos'     => array_merge($quedan, $nuevos),
            'titulo'       => trim($_POST['titulo'] ?? ''),
            'descripcion'  => HtmlRico::limpiar($_POST['descripcion'] ?? ''),
            'prioridad'    => $_POST['prioridad'] ?? 'media',
            'estado'       => $_POST['estado'] ?? 'pendiente',
            'fecha_inicio' => $fIni,
            'fecha_limite' => $fLim,
            'dependencias' => ($depsEd = $tareas->dependenciasValidas((int)$t['id'], TareaRepo::dependenciasEntrada($_POST), (int)$t['proyecto_id'])),
            'depende_de'   => $depsEd[0] ?? 0,
        ] + completadaEn($_POST['estado'] ?? 'pendiente', $t['estado'] ?? 'pendiente')
          + TareaRepo::camposAsignado($_POST));
        $tActual = $tareas->buscar((int)$t['id']);
        [$msg, $tipo] = notificarSiAsignada($tActual, TareaRepo::asignadosDe($tActual), $asignadosAntes, $proyectos, $miembros);
        $msg .= compartirTareaPorResponsables((int)$t['id'], $_POST['asignados'] ?? [], $tareas, $proyectos, $miembros);
        $msg .= avisarTareaTerminada($tActual, $t['estado'] ?? 'pendiente', $_POST['estado'] ?? 'pendiente', (int)(Auth::usuario()['id'] ?? 0));
        $msg .= notificarDepsExternas($tActual, $depsAntes, $depsEd, $proyectos, $miembros, $tareas);
        sincronizarCalendario($tActual, $proyectos, $miembros, $tareas);
        chequearEntrega((int)$t['proyecto_id'], $proyectos, $tareas);
        [$msg, $tipo] = avisoAdjuntos($rechazados, $msg, $tipo);
        $msgRel = relAmarrar((int)$t['id'], (int)$t['proyecto_id'], $_POST);
        relAlDia([(int)$t['id']]);
        redirigir(volverAqui('proyecto.php?id=' . $t['proyecto_id']), 'Tarea actualizada.' . $msgRel . $msg, $tipo);

    case 'tareas_avisar':
        // Un correo POR PERSONA con todas sus tareas del proyecto, no uno por
        // tarea: tras cargar una planificación en lote, avisar tarea a tarea
        // sería una lluvia de correos por la misma noticia.
        $pid = (int)($_POST['proyecto_id'] ?? 0);
        $p = $proyectos->buscar($pid);
        $volver = 'proyecto.php?id=' . $pid;
        if (!$p) {
            redirigir('index.php', 'Proyecto no encontrado.', 'error');
        }
        if (!Mailer::listo()) {
            redirigir($volver, 'El correo no está configurado. Revisa Ajustes → Correo.', 'error');
        }

        // Lo que eligió el administrador en el modal: [miembro => [tarea, …]].
        // Se vuelve a validar aquí: cada tarea debe ser de este proyecto y
        // estar realmente a nombre de esa persona.
        $seleccion = (array)($_POST['avisar'] ?? []);
        $porPersona = [];
        foreach ($seleccion as $mid => $ids) {
            $mid = (int)$mid;
            foreach ((array)$ids as $tid) {
                $t = $tareas->buscar((int)$tid);
                if (!$t || (int)$t['proyecto_id'] !== $pid) continue;
                if (!TareaRepo::tieneAsignado($t, $mid)) continue;
                $porPersona[$mid][] = $t;
            }
        }
        if (!$porPersona) {
            redirigir($volver, 'No marcaste ninguna tarea, así que no se envió nada.', 'error');
        }
        $nota = mb_substr(trim((string)($_POST['nota'] ?? '')), 0, 400);

        $enviados = [];
        $sinCorreo = [];
        $fallos = [];
        foreach ($porPersona as $mid => $suyas) {
            $m = $miembros->buscar((int)$mid);
            if (!$m) continue;
            if (empty($m['email'])) {
                $sinCorreo[] = explode(' ', $m['nombre'])[0];
                continue;
            }
            // Las más urgentes primero; las que no tienen fecha, al final
            usort($suyas, fn($a, $b) => (($a['fecha_limite'] ?? '') ?: '9999') <=> (($b['fecha_limite'] ?? '') ?: '9999'));
            $r = Mailer::resumenTareas($m, $p, $suyas, $nota);
            if ($r === true) {
                $enviados[] = explode(' ', $m['nombre'])[0] . ' (' . count($suyas) . ')';
            } else {
                $fallos[] = explode(' ', $m['nombre'])[0];
            }
        }

        $msg = $enviados
            ? 'Resumen enviado a ' . count($enviados) . ' persona(s): ' . implode(', ', $enviados) . '.'
            : 'No se envió ningún correo.';
        if ($sinCorreo) $msg .= ' Sin correo registrado: ' . implode(', ', $sinCorreo) . '.';
        if ($fallos)    $msg .= ' Falló el envío a: ' . implode(', ', $fallos) . '.';
        redirigir($volver, $msg, $enviados && !$fallos ? 'success' : 'error');

    case 'tarea_eliminar':
        $t = $tareas->buscar((int)($_POST['id'] ?? 0));
        if ($t) {
            // Borra los eventos de Google Calendar de la tarea, si los tenía
            if (GoogleCalendar::listo() && is_array($t['gcal_eventos'] ?? null)) {
                foreach ($t['gcal_eventos'] as $mid => $eid) {
                    $m = $miembros->buscar((int)$mid);
                    if ($m) GoogleCalendar::borrar($m, (string)$eid);
                }
            }
            borrarAdjuntos(TareaRepo::adjuntosDe($t));   // no dejar archivos huérfanos
            $tareas->eliminar((int)$t['id']);
            chequearEntrega((int)$t['proyecto_id'], $proyectos, $tareas);
            // Vuelve a la vista tal como estaba (con sus filtros), para poder
            // seguir borrando sin tener que volver a filtrar cada vez.
            redirigir(volverAqui('proyecto.php?id=' . $t['proyecto_id']), 'Tarea eliminada.');
        }
        redirigir('index.php', 'Tarea no encontrada.', 'error');

    case 'sincronizar_calendario':
        // Empuja al Google Calendar de cada responsable TODAS las tareas del
        // proyecto (útil para las que ya existían antes de conectar Google).
        $id = (int)($_POST['id'] ?? 0);
        $p = $proyectos->buscar($id);
        if (!$p) {
            redirigir('index.php', 'Proyecto no encontrado.', 'error');
        }
        if (!GoogleCalendar::listo()) {
            redirigir('proyecto.php?id=' . $id, 'Google Calendar no está configurado en Ajustes.', 'error');
        }
        $lista = $tareas->delProyecto($id);
        $conFecha = 0;              // tareas con fecha (candidatas a evento)
        $creados = 0;               // eventos realmente creados/actualizados en Google
        $sinConectar = [];          // responsables sin Google conectado
        $errores = [];              // otros motivos de fallo (dedup por texto)
        $sinResponsable = 0;        // tareas con fecha pero sin nadie asignado
        foreach ($lista as $t) {
            if (empty($t['fecha_inicio']) && empty($t['fecha_limite'])) continue;
            $conFecha++;
            $tarea = $tareas->buscar((int)$t['id']);
            $eventos = is_array($tarea['gcal_eventos'] ?? null) ? $tarea['gcal_eventos'] : [];
            $asignados = TareaRepo::asignadosDe($tarea);
            if (!$asignados) { $sinResponsable++; continue; }
            $nuevos = [];
            foreach ($asignados as $mid) {
                $m = $miembros->buscar((int)$mid);
                if (!$m) continue;
                $eid = GoogleCalendar::upsert($m, $tarea, $p, (string)($eventos[$mid] ?? ''));
                if ($eid) {
                    $nuevos[$mid] = $eid;
                    $creados++;
                } elseif (GoogleCalendar::$ultimoError === 'sin_conexion') {
                    $sinConectar[explode(' ', $m['nombre'])[0]] = true;
                } elseif (GoogleCalendar::$ultimoError) {
                    $errores[GoogleCalendar::$ultimoError] = true;
                }
            }
            // Conservar el id de eventos que no se pudieron re-crear; borrar los de quien ya no está
            foreach ($eventos as $mid => $eid) {
                if (isset($nuevos[$mid])) continue;
                if (in_array((int)$mid, $asignados, true)) { $nuevos[$mid] = $eid; continue; }
                $m = $miembros->buscar((int)$mid);
                if ($m) GoogleCalendar::borrar($m, (string)$eid);
            }
            $tareas->actualizar((int)$tarea['id'], ['gcal_eventos' => $nuevos]);
        }

        // Mensaje honesto: se cuenta lo que de verdad llegó a Google
        if ($creados > 0) {
            $aviso = 'Se enviaron ' . $creados . ' evento(s) al Google Calendar de los responsables.';
            $tipo = 'success';
        } elseif ($conFecha === 0) {
            $aviso = 'No hay tareas con fecha para sincronizar.';
            $tipo = 'info';
        } else {
            $aviso = 'No se creó ningún evento.';
            $tipo = 'error';
        }
        if ($sinConectar) {
            $aviso .= ' Falta que conecten su calendario en Mi perfil → "Conectar mi calendario": '
                . implode(', ', array_keys($sinConectar)) . '.';
        }
        if ($sinResponsable) {
            $aviso .= ' ' . $sinResponsable . ' tarea(s) con fecha no tienen responsable.';
        }
        if ($errores) {
            $aviso .= ' Detalle: ' . implode(' · ', array_keys($errores));
        }
        redirigir('proyecto.php?id=' . $id, $aviso, $tipo);

    /* ---------- Observaciones (revisión / QA) ---------- */

    case 'obs_crear':
        $obsRepo = new ObservacionRepo();
        $pid = (int)($_POST['proyecto_id'] ?? 0);
        $esAjax = !empty($_POST['ajax']) || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        $volver = 'proyecto.php?id=' . $pid . '#vista-observaciones';
        $fallar = function (string $msg) use ($esAjax, $volver) {
            if ($esAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => $msg]); exit; }
            redirigir($volver, $msg, 'error');
        };

        if (!$proyectos->buscar($pid)) $fallar('Proyecto no encontrado.');
        // Solo se anota en proyectos propios (un lector no puede escribir
        // en un tablero ajeno mandando el id a mano).
        if (!puedeVerProyecto($pid)) $fallar('No participas en ese proyecto.');
        if (Auth::esSupervisor()) $fallar('Un supervisor solo observa el tablero, no anota observaciones.');
        $adjuntos = guardarAdjuntos('adjuntos');
        if (HtmlRico::vacio($_POST['texto'] ?? '') && empty($adjuntos)) {
            $fallar('Escribe la observación o adjunta un archivo.');
        }
        // A quién va dirigida: una o varias personas del proyecto. Si no se
        // elige a nadie, queda como observación general del proyecto.
        // 'all' = a todo el equipo del proyecto; si no, los ids elegidos.
        $paraRaw = array_map('strval', (array)($_POST['autor_id'] ?? []));
        if (in_array('all', $paraRaw, true)) {
            $paraIds = participantesProyecto($pid, $proyectos, $tareas, $miembros);
        } else {
            $paraIds = array_values(array_unique(array_filter(
                array_map('intval', $paraRaw),
                fn($mid) => $mid > 0 && $miembros->buscar($mid) !== null
            )));
        }
        if (!$paraIds) $paraIds = [0];
        // Quien la escribe NO se elige: sale de la sesión.
        $creadorId = (int)(Auth::usuario()['id'] ?? 0);

        // Destinatarios de la observación: ids elegidos; 'all' = todo el
        // proyecto; vacío = nadie en concreto (solo queda registrada).
        $destRaw = array_map('strval', (array)($_POST['destinatarios'] ?? []));
        // El asistente de «Nueva observación» avisa a las mismas personas para las
        // que es: no se eligen dos veces (y si no es para nadie, no se avisa a nadie)
        if (!empty($_POST['avisar_a_para'])) $destRaw = $paraRaw;
        $aTodos  = in_array('all', $destRaw, true);
        $destIds = ObservacionRepo::destinatariosEntrada($destRaw);
        if ($aTodos) $destIds = participantesProyecto($pid, $proyectos, $tareas, $miembros);

        // Tareas destino (n a la vez): solo las del proyecto; ninguna = general
        $destinos = array_values(array_filter(
            array_map('intval', (array)($_POST['tarea_id'] ?? [])),
            function ($tid) use ($tareas, $pid) {
                $t = $tareas->buscar($tid);
                return $t && (int)$t['proyecto_id'] === $pid;
            }
        ));
        if (empty($destinos)) $destinos = [0];   // general

        // UNA observación aunque vaya dirigida a varias personas: la lista
        // entera va en 'para'. Antes se creaba una copia por persona y el mismo
        // texto salía repetido tantas veces como destinatarios tuviera.
        // 'autor_id' se queda con el primero, que es de quien salen el avatar y
        // el color de la tarjeta; los demás se leen de 'para'.
        // ¿Es una respuesta? Entonces hereda del hilo: misma tarea y mismo
        // destinatario. Solo se pide el texto.
        $padreId = (int)($_POST['padre_id'] ?? 0);
        $padre   = $padreId ? $obsRepo->buscar($padreId) : null;
        if ($padre && (int)$padre['proyecto_id'] !== $pid) $padre = null;   // no de otro proyecto
        if ($padre) {
            $destinos = [(int)($padre['tarea_id'] ?? 0)];
            $paraIds  = is_array($padre['para'] ?? null) && $padre['para']
                ? $padre['para']
                : array_filter([(int)($padre['autor_id'] ?? 0)]);
            if (!$paraIds) $paraIds = [0];
        }

        $primero = $paraIds[0];
        $paraUno = $primero ? $miembros->buscar($primero) : null;
        $equipo  = $paraUno ? MiembroRepo::equipoDe($paraUno) : '';

        $creadas = [];
        foreach ($destinos as $tid) {
            $creadas[] = $obsRepo->crear([
                'proyecto_id'   => $pid,
                'tarea_id'      => $tid,
                'reunion_id'    => (int)($_POST['reunion_id'] ?? 0),
                'autor_id'      => $primero,
                'para'          => $paraIds,
                'padre_id'      => $padre ? (int)$padre['id'] : 0,
                'creado_por'    => $creadorId,
                'equipo'        => $equipo,
                'texto'         => HtmlRico::limpiar($_POST['texto'] ?? ''),
                'destinatarios' => $destIds,
                'adjuntos'      => $adjuntos,
            ]);
        }

        // Campana: a quien va dirigida y a los avisados; si es respuesta, también
        // a quien abrió el hilo (menos al propio autor, eso lo hace avisoPanel).
        if (!empty($creadas)) {
            $campana = array_merge($destIds, array_filter($paraIds));
            if ($padre) $campana[] = (int)($padre['creado_por'] ?? 0);
            $pCampana = $proyectos->buscar($pid);
            avisoPanel($campana, 'observacion', $padre ? 'Respondieron una observación' : 'Nueva observación',
                HtmlRico::texto((string)($creadas[0]['texto'] ?? ''), 120) . ' · ' . ($pCampana['nombre'] ?? ''),
                'proyecto.php?id=' . $pid . '#vista-observaciones');
        }

        // Una observación nueva sobre una tarea ya completada la devuelve: sale otra
        // vez en «Por hacer» para corregirla, y al completarla vuelve a «Por subir».
        // Las respuestas de un hilo no, ni la nota que deja quien tiene la tarea.
        $reabiertas = [];
        if (!$padre && !empty($creadas)) {
            $finalesObs = Catalogo::estadosFinales();
            $volverA = array_values(array_diff(array_keys(Catalogo::estadosTarea()), $finalesObs))[0] ?? 'pendiente';
            TareaRepo::$motivo = 'por una observación';
            foreach ($creadas as $oc) {
                $tObs = (int)($oc['tarea_id'] ?? 0) > 0 ? $tareas->buscar((int)$oc['tarea_id']) : null;
                if (!$tObs || !in_array($tObs['estado'] ?? '', $finalesObs, true) || TareaRepo::tieneAsignado($tObs, $creadorId)) continue;
                $tareas->actualizar((int)$tObs['id'], ['estado' => $volverA, 'devuelta' => [
                    'obs_id' => (int)$oc['id'], 'fecha' => date('Y-m-d H:i'), 'por' => $creadorId, 'estaba' => TareaRepo::entregaDe($tObs),
                ]] + completadaEn($volverA, (string)$tObs['estado']));
                $reabiertas[] = $tObs;
            }
            TareaRepo::$motivo = '';
            if ($reabiertas) {
                relAlDia(array_map(fn($x) => (int)$x['id'], $reabiertas));
                chequearEntrega($pid, $proyectos, $tareas);
                // Quien la tiene se entera en la campana aunque la observación no fuera para él
                $yaAvisados = array_map('intval', $campana ?? []);
                foreach ($reabiertas as $tr) {
                    $avisarA = array_values(array_diff(TareaRepo::asignadosDe($tr), $yaAvisados, [$creadorId]));
                    if ($avisarA) avisoPanel($avisarA, 'observacion', 'Tu tarea volvió por una observación',
                        '#' . (int)$tr['id'] . ' «' . mb_substr((string)($tr['titulo'] ?? ''), 0, 80) . '» pasó a «'
                        . (Catalogo::estadosTarea()[$volverA][0] ?? $volverA) . '» para corregirla.', 'proyecto.php?id=' . $pid . '&tarea=' . (int)$tr['id']);
                }
            }
        }

        // Aviso por correo a los destinatarios (menos al propio autor).
        if ($destIds && Mailer::listo() && !empty($creadas)) {
            $pObs     = $proyectos->buscar($pid);
            $tareaRef = (count($destinos) === 1 && $destinos[0] > 0) ? $tareas->buscar($destinos[0]) : null;
            foreach (array_unique($destIds) as $mid) {
                if ((int)$mid === $creadorId) continue;   // no se avisa a sí mismo
                $m = $miembros->buscar((int)$mid);
                if ($m && !empty($m['email'])) {
                    Mailer::notificarObservacion($creadas[0], $miembros->buscar($creadorId) ?? [], $pObs ?? [], $tareaRef, $m['email']);
                }
            }
        }

        if ($esAjax) {
            require_once __DIR__ . '/lib/tasks/obs_item.php';
            $res = $obsRepo->resumen($pid);
            header('Content-Type: application/json');
            echo json_encode([
                'ok'         => true,
                // Una respuesta se pinta como tal: sin acciones de hilo y con
                // su sangría. Si no, entraría con el aspecto de una raíz.
                'items'      => array_map(fn($o) => obsItemHtml($o, (bool)$padre), $creadas),
                'esRespuesta'=> (bool)$padre,
                'total'      => $res['total'],
                'pendientes' => $res['pendientes'],
                // Las tareas que la observación devolvió: la tabla y el kanban las mueven sin recargar
                'reabiertas' => array_map(fn($x) => ['id' => (int)$x['id'], 'estado' => $volverA ?? 'pendiente',
                                                     'etiqueta' => Catalogo::estadosTarea()[$volverA ?? 'pendiente'][0] ?? ''], $reabiertas),
            ]);
            exit;
        }
        redirigir($volver, (count($creadas) > 1 ? count($creadas) . ' observaciones registradas.' : 'Observación registrada.')
            . ($reabiertas ? ' ' . (count($reabiertas) === 1 ? 'La tarea volvió' : count($reabiertas) . ' tareas volvieron') . ' a «'
                . (Catalogo::estadosTarea()[$volverA][0] ?? $volverA) . '» para corregirla.' : ''));

    case 'dep_recordar':
        $pid    = (int)($_POST['proyecto_id'] ?? 0);
        $volver = 'proyecto.php?id=' . $pid;
        if (!$proyectos->buscar($pid) || !puedeVerProyecto($pid)) {
            redirigir($volver, 'No participas en ese proyecto.', 'error');
        }
        $tareaMia = $tareas->buscar((int)($_POST['tarea_id'] ?? 0));
        $depTarea = $tareas->buscar((int)($_POST['dep_tarea_id'] ?? 0));
        if (!$tareaMia || (int)$tareaMia['proyecto_id'] !== $pid) {
            redirigir($volver, 'Tarea no encontrada.', 'error');
        }
        if (!$depTarea || !in_array((int)$depTarea['id'], TareaRepo::dependenciasDe($tareaMia), true)) {
            redirigir($volver, 'Esa tarea no es una dependencia de la tuya.', 'error');
        }
        if ((int)$depTarea['proyecto_id'] === $pid) {
            redirigir($volver, 'El recordatorio es solo para dependencias de otro equipo.', 'error');
        }
        if (!Mailer::listo()) {
            redirigir($volver, 'El correo no está configurado. Revisa Ajustes → Correo.', 'error');
        }
        $pDep = $proyectos->buscar((int)$depTarea['proyecto_id']);
        $pMio = $proyectos->buscar($pid);
        // Destinatarios: responsables de la dependencia + Scrum Master de su equipo.
        $idsDep = TareaRepo::asignadosDe($depTarea);
        $smDep  = $pDep ? ProyectoRepo::scrumDe($pDep) : 0;
        if ($smDep > 0) $idsDep[] = $smDep;
        if ($pDep && ($smRDep = ProyectoRepo::smRelevoDe($pDep)) > 0) $idsDep[] = $smRDep;
        $idsDep = array_values(array_unique(array_filter($idsDep)));
        $quien  = Auth::usuario() ?? [];
        $notaDr = trim((string)($_POST['nota'] ?? ''));
        $avisados = 0;
        foreach ($idsDep as $mid) {
            $m = $miembros->buscar((int)$mid);
            if ($m && !empty($m['email'])
                && Mailer::recordatorioDependencia($tareaMia, $pMio ?? [], $depTarea, $pDep ?? [], $quien, $m['email'], $notaDr) === true) {
                $avisados++;
            }
        }
        // Queda registrado como observación en MI tablero, sobre mi tarea.
        (new ObservacionRepo())->crear([
            'proyecto_id'   => $pid,
            'tarea_id'      => (int)$tareaMia['id'],
            'autor_id'      => (int)($quien['id'] ?? 0),
            'equipo'        => $quien ? MiembroRepo::equipoDe($quien) : '',
            'texto'         => 'Recordatorio a ' . ($pDep['nombre'] ?? 'otro equipo') . ' por la dependencia «'
                             . ($depTarea['titulo'] ?? '') . '».' . ($notaDr !== '' ? ' ' . $notaDr : ''),
            'destinatarios' => $idsDep,
            'tipo'          => 'recordatorio',
        ]);
        redirigir($volver . '#vista-observaciones',
            $avisados ? 'Recordatorio enviado (' . $avisados . ') y guardado en observaciones.'
                      : 'Nadie del otro equipo tiene correo registrado. Igual quedó guardado en observaciones.',
            $avisados ? 'success' : 'info');

    /* ---------- Impedimentos de una tarea (paso «Impedimentos» de su ficha) ----------
       Cualquiera del proyecto anota lo que frena una tarea y, si depende de otro equipo,
       de cuál y por qué. Queda como observación de tipo «impedimento»: sale en la pestaña
       Observaciones y cuenta en la colorimetría (Impedimentos abiertos). */
    case 'imp_crear':
    case 'imp_resolver':
        $finImp = function (bool $ok, string $msg): never {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => $ok, 'mensaje' => $msg], JSON_UNESCAPED_UNICODE));
        };
        $yoImp = (int)(Auth::usuario()['id'] ?? 0);
        if (Auth::esSupervisor()) $finImp(false, 'Un supervisor solo observa el tablero.');
        $obsRepo = new ObservacionRepo();
        if ($accion === 'imp_resolver') {
            $oImp = $obsRepo->buscar((int)($_POST['id'] ?? 0));
            $tImp = $oImp ? $tareas->buscar((int)($oImp['tarea_id'] ?? 0)) : null;
            if (!$oImp || !$tImp || !puedeVerProyecto((int)$oImp['proyecto_id'])) $finImp(false, 'Eso ya no está.');
            // Lo resuelve quien lo anotó, quien tiene la tarea o quien gestiona el proyecto
            if ((int)($oImp['creado_por'] ?? 0) !== $yoImp && !TareaRepo::tieneAsignado($tImp, $yoImp) && !puedeGestionar((int)$oImp['proyecto_id'])) {
                $finImp(false, 'Lo marca resuelto quien lo anotó, quien tiene la tarea o quien gestiona el proyecto.');
            }
            $nuevoImp = ($oImp['estado'] ?? 'pendiente') === 'pendiente' ? 'resuelta' : 'pendiente';
            $obsRepo->actualizar((int)$oImp['id'], ['estado' => $nuevoImp, 'resuelto_en' => $nuevoImp === 'resuelta' ? date('Y-m-d H:i') : '',
                                                    'resuelto_por' => $nuevoImp === 'resuelta' ? $yoImp : 0]);
            chequearEntrega((int)$oImp['proyecto_id'], $proyectos, $tareas);
            $finImp(true, $nuevoImp === 'resuelta' ? 'Listo: quedó resuelto.' : 'Quedó abierto otra vez.');
        }
        $tImp = $tareas->buscar((int)($_POST['tarea_id'] ?? 0));
        if (!$tImp || !puedeVerProyecto((int)$tImp['proyecto_id'])) $finImp(false, 'Esa tarea ya no está disponible.');
        $txtImp = mb_substr(trim((string)($_POST['texto'] ?? '')), 0, 1000);
        if (mb_strlen($txtImp) < 5) $finImp(false, 'Cuenta qué la frena y por qué.');
        $depImp = mb_substr(trim((string)($_POST['depende_de'] ?? '')), 0, 80);
        if ($depImp === 'otro') {
            $depImp = mb_substr(trim((string)($_POST['depende_otro'] ?? '')), 0, 80);
            if ($depImp === '') $finImp(false, 'Escribe de qué equipo o de quién depende.');
        }
        $pidImp = (int)$tImp['proyecto_id'];
        $paraImp = TareaRepo::asignadosDe($tImp) ?: [0];
        $yoMImp = Auth::usuario() ?? [];
        $obsRepo->crear([
            'proyecto_id' => $pidImp, 'tarea_id' => (int)$tImp['id'], 'autor_id' => (int)$paraImp[0], 'para' => $paraImp,
            'creado_por'  => $yoImp, 'equipo' => $yoMImp ? MiembroRepo::equipoDe($yoMImp) : '',
            'texto'       => HtmlRico::limpiar('<p>' . nl2br(e($txtImp)) . '</p>'),
            'tipo'        => 'impedimento', 'depende_de' => $depImp,
        ]);
        // En la campana: quien tiene la tarea y el Scrum Master del proyecto (a quien lo anotó, no)
        $pImp = $proyectos->buscar($pidImp) ?? [];
        avisoPanel(array_values(array_unique(array_filter([...TareaRepo::asignadosDe($tImp), ProyectoRepo::scrumDe($pImp), ProyectoRepo::smRelevoDe($pImp)]))), 'observacion',
            'Nuevo impedimento', '#' . (int)$tImp['id'] . ' «' . mb_substr((string)$tImp['titulo'], 0, 80) . '»' . ($depImp !== '' ? ' · depende de ' . $depImp : '')
            . ': ' . mb_substr($txtImp, 0, 140), 'proyecto.php?id=' . $pidImp . '&tarea=' . (int)$tImp['id']);
        $finImp(true, 'Impedimento anotado' . ($depImp !== '' ? ': depende de ' . $depImp : '') . '.');

    case 'obs_estado':
        $obsRepo = new ObservacionRepo();
        $o = $obsRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$o) {
            redirigir('index.php', 'Observación no encontrada.', 'error');
        }
        $nuevo = ($o['estado'] ?? 'pendiente') === 'pendiente' ? 'resuelta' : 'pendiente';
        $obsRepo->actualizar((int)$o['id'], [
            'estado'      => $nuevo,
            'resuelto_en' => $nuevo === 'resuelta' ? date('Y-m-d H:i') : '',
        ]);
        chequearEntrega((int)$o['proyecto_id'], $proyectos, $tareas);
        redirigir('proyecto.php?id=' . $o['proyecto_id'] . '#vista-observaciones',
                  $nuevo === 'resuelta' ? 'Observación marcada como resuelta.' : 'Observación reabierta.');

    case 'obs_eliminar':
        $obsRepo = new ObservacionRepo();
        $o = $obsRepo->buscar((int)($_POST['id'] ?? 0));
        if ($o) {
            $obsRepo->eliminar((int)$o['id']);
            redirigir('proyecto.php?id=' . $o['proyecto_id'] . '#vista-observaciones', 'Observación eliminada.');
        }
        redirigir('index.php', 'Observación no encontrada.', 'error');

    /* ---------- Intercambio de tareas ---------- */

    case 'intercambio_crear':
        $inter = new IntercambioRepo();
        $yo    = Auth::usuario();
        $miId  = (int)($yo['id'] ?? 0);
        $pid   = (int)($_POST['proyecto_id'] ?? 0);
        $volver = 'proyecto.php?id=' . $pid . '#vista-intercambios';

        if (!$proyectos->buscar($pid) || !puedeVerProyecto($pid)) {
            redirigir('index.php', 'Ese proyecto no es tuyo.', 'error');
        }
        $tMia  = $tareas->buscar((int)($_POST['tarea_de'] ?? 0));
        $tSuya = $tareas->buscar((int)($_POST['tarea_para'] ?? 0));
        if (!$tMia || !$tSuya) {
            redirigir($volver, 'Elige las dos tareas del intercambio.', 'error');
        }
        if ((int)$tMia['proyecto_id'] !== $pid || (int)$tSuya['proyecto_id'] !== $pid) {
            redirigir($volver, 'Las dos tareas tienen que ser de este proyecto.', 'error');
        }
        // Solo se ofrece lo propio: un admin puede mover tareas sin pedir permiso
        $mios = TareaRepo::asignadosDe($tMia);
        if (!esAdmin() && !in_array($miId, $mios, true)) {
            redirigir($volver, 'Solo puedes ofrecer una tarea que sea tuya.', 'error');
        }
        // Quién sale de tu tarea (tú; o el primer responsable si un admin la mueve)
        $deId = in_array($miId, $mios, true) ? $miId : ($mios[0] ?? 0);
        if ($deId === 0) {
            redirigir($volver, 'Esa tarea no tiene un responsable que ofrecer.', 'error');
        }
        // Quién recibe: el (primer) responsable de la otra tarea
        $paraId = TareaRepo::asignadosDe($tSuya)[0] ?? 0;
        if ($paraId === 0) {
            redirigir($volver, 'Esa tarea no tiene responsable: no hay con quién intercambiar.', 'error');
        }
        if ($paraId === $deId) {
            redirigir($volver, 'Las dos tareas ya son de la misma persona.', 'error');
        }
        if ($inter->tareaComprometida((int)$tMia['id'], (int)$tSuya['id'])) {
            redirigir($volver, 'Una de esas tareas ya está en una propuesta pendiente. Resuélvela primero.', 'error');
        }
        if (!isset(Catalogo::MOTIVOS_INTERCAMBIO[$_POST['motivo'] ?? ''])) {
            redirigir($volver, 'Elige el motivo del intercambio.', 'error');
        }

        $nuevo = $inter->crear([
            'proyecto_id' => $pid,
            'de_id'       => $deId,
            'para_id'     => $paraId,
            'tarea_de'    => (int)$tMia['id'],
            'tarea_para'  => (int)$tSuya['id'],
            'motivo'      => $_POST['motivo'],
            'nota'        => $_POST['nota'] ?? '',
        ]);

        $mDe   = $miembros->buscar((int)$nuevo['de_id']);
        $mPara = $miembros->buscar($paraId);
        avisoPanel([$paraId], 'intercambio', 'Te proponen intercambiar tareas',
            ($mDe['nombre'] ?? '') . ': «' . ($tMia['titulo'] ?? '') . '» por tu «' . ($tSuya['titulo'] ?? '') . '»',
            'proyecto.php?id=' . $pid . '#vista-intercambios');
        $aviso = '';
        if ($mDe && $mPara) {
            $r = Mailer::notificarIntercambio($nuevo, $mDe, $mPara, $tMia, $tSuya, $proyectos->buscar($pid));
            if ($r === true)          $aviso = ' ' . $mPara['nombre'] . ' fue avisado por correo.';
            elseif (is_string($r))    $aviso = ' Pero el correo falló: ' . $r;
        }
        redirigir($volver, 'Propuesta enviada a ' . ($mPara['nombre'] ?? '') . '.' . $aviso);

    case 'intercambio_responder':
        $inter = new IntercambioRepo();
        $yo    = Auth::usuario();
        $miId  = (int)($yo['id'] ?? 0);
        $x     = $inter->buscar((int)($_POST['id'] ?? 0));
        if (!$x) {
            redirigir('index.php', 'Esa propuesta no existe.', 'error');
        }
        $volver = 'proyecto.php?id=' . $x['proyecto_id'] . '#vista-intercambios';
        if (($x['estado'] ?? '') !== 'pendiente') {
            redirigir($volver, 'Esa propuesta ya estaba resuelta.', 'error');
        }
        // Responde a quien va dirigida (o un administrador)
        if (!esAdmin() && (int)$x['para_id'] !== $miId) {
            redirigir($volver, 'Esa propuesta no va dirigida a ti.', 'error');
        }
        $acepta = ($_POST['respuesta'] ?? '') === 'aceptar';

        if ($acepta) {
            // Cruzar responsables. Se releen por si algo cambio entretanto.
            $tA = $tareas->buscar((int)$x['tarea_de']);
            $tB = $tareas->buscar((int)$x['tarea_para']);
            if (!$tA || !$tB) {
                $inter->actualizar((int)$x['id'], ['estado' => 'cancelado', 'resuelto_en' => date('Y-m-d H:i'),
                                                   'respuesta' => 'Una de las tareas ya no existe.']);
                redirigir($volver, 'Una de las tareas ya no existe: la propuesta se canceló.', 'error');
            }
            // Cruzar responsables sin pisar a los demás co-responsables
            TareaRepo::$motivo = 'intercambio';   // en la historia de las dos tareas
            $tareas->reemplazarAsignado((int)$tA['id'], (int)$x['de_id'], (int)$x['para_id']);
            $tareas->reemplazarAsignado((int)$tB['id'], (int)$x['para_id'], (int)$x['de_id']);
            TareaRepo::$motivo = '';
        }

        $inter->actualizar((int)$x['id'], [
            'estado'      => $acepta ? 'aceptado' : 'rechazado',
            'respuesta'   => trim($_POST['nota'] ?? ''),
            'resuelto_en' => date('Y-m-d H:i'),
        ]);

        $quien = $miembros->buscar($miId);
        $dest  = $miembros->buscar((int)$x['de_id']);
        avisoPanel([(int)$x['de_id']], 'intercambio', $acepta ? 'Aceptaron tu intercambio de tareas' : 'Rechazaron tu intercambio de tareas',
            ($quien['nombre'] ?? '') . (trim($_POST['nota'] ?? '') !== '' ? ': ' . trim($_POST['nota']) : ''),
            'proyecto.php?id=' . (int)$x['proyecto_id'] . '#vista-intercambios');
        if ($quien && $dest) {
            Mailer::notificarRespuestaIntercambio(
                $inter->buscar((int)$x['id']), $quien, $dest, $proyectos->buscar((int)$x['proyecto_id']), $acepta);
        }
        redirigir($volver, $acepta
            ? 'Intercambio aceptado: las tareas ya cambiaron de responsable.'
            : 'Propuesta rechazada. No se cambió nada.');

    case 'intercambio_cancelar':
        $inter = new IntercambioRepo();
        $miId  = (int)(Auth::usuario()['id'] ?? 0);
        $x     = $inter->buscar((int)($_POST['id'] ?? 0));
        if (!$x) {
            redirigir('index.php', 'Esa propuesta no existe.', 'error');
        }
        $volver = 'proyecto.php?id=' . $x['proyecto_id'] . '#vista-intercambios';
        if (!esAdmin() && (int)$x['de_id'] !== $miId) {
            redirigir($volver, 'Solo quien propuso el intercambio puede retirarlo.', 'error');
        }
        if (($x['estado'] ?? '') !== 'pendiente') {
            redirigir($volver, 'Esa propuesta ya estaba resuelta.', 'error');
        }
        $inter->actualizar((int)$x['id'], ['estado' => 'cancelado', 'resuelto_en' => date('Y-m-d H:i')]);
        redirigir($volver, 'Propuesta retirada.');

    case 'tareas_traspasar':
        // Traspaso (lib/tasks/Traspaso.php): las tareas abiertas de una persona (se fue, cambió de
        // área o no da abasto) pasan a otra, que toma su lugar; quien las tenía SALE de la tarea
        // (no es «Pedir ayuda»). Cada tarea la traspasa quien lleva su proyecto (PO, SM o admin);
        // los requerimientos sueltos, solo el admin. Queda en la historia de cada una.
        require_once __DIR__ . '/lib/tasks/Traspaso.php';
        $volverTr = volverAqui('index.php');
        $yoTr     = (int)(Auth::usuario()['id'] ?? 0);
        $deTr     = (int)($_POST['de'] ?? 0);              // 0 = las que no tienen responsable
        $mDeTr    = $deTr > 0 ? $miembros->buscar($deTr) : null;
        if ($deTr > 0 && !$mDeTr) redirigir($volverTr, 'Esa persona ya no existe.', 'error');
        $motivoTr = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['motivo'] ?? ''))), 0, 200);
        $destTr   = (array)($_POST['a_proy'] ?? []);       // proyecto => «persona» o «persona:otro proyecto»
        // Las que soltó al darse de baja y nadie tomó también son «suyas» para pasarlas
        $soltadasTr = $mDeTr && MiembroRepo::deBaja($mDeTr) ? array_map('intval', (array)($mDeTr['baja_tareas'] ?? [])) : [];
        $finalesTr = Catalogo::estadosFinales();
        $pasadasTr = $avisosTr = $entranTr = [];
        $saltadasTr = $sinPermisoTr = 0;
        foreach (array_unique(array_map('intval', (array)($_POST['tareas'] ?? []))) as $tidTr) {
            $tTr = $tareas->buscar($tidTr);
            if ($tTr && !puedeGestionarTareas((int)$tTr['proyecto_id'])) { $sinPermisoTr++; continue; }
            if (!$tTr || in_array($tTr['estado'] ?? '', $finalesTr, true)) { $saltadasTr++; continue; }
            $pidTr  = (int)$tTr['proyecto_id'];
            $asigTr = TareaRepo::asignadosDe($tTr);
            $esSuya = $deTr > 0 ? (in_array($deTr, $asigTr, true) || (!$asigTr && in_array($tidTr, $soltadasTr, true))) : !$asigTr;
            $valTr  = trim((string)($destTr[$pidTr] ?? ''));
            if (!$esSuya || !preg_match('/^(\d+)(?::(\d+))?$/', $valTr, $mmTr)) { $saltadasTr++; continue; }
            $aTr = (int)$mmTr[1];
            if ($aTr === $deTr || !Traspaso::activo($miembros->buscar($aTr))) { $saltadasTr++; continue; }
            // Toma su lugar en la lista (si era el principal, el nuevo pasa a serlo)
            $nuevosTr = [];
            foreach ($asigTr as $x) {
                $y = $x === $deTr ? $aTr : $x;
                if (!in_array($y, $nuevosTr, true)) $nuevosTr[] = $y;
            }
            if (!in_array($aTr, $nuevosTr, true)) $nuevosTr[] = $aTr;
            $colTr = (array)($tTr['colaboradores'] ?? []);
            unset($colTr[$deTr]);
            TareaRepo::$motivo = 'traspaso' . ($motivoTr !== '' ? '|' . $motivoTr : '');   // tarea_traza.php lo cuenta como traspaso
            $tareas->actualizar($tidTr, TareaRepo::camposAsignado(['asignados' => $nuevosTr]) + ['colaboradores' => $colTr]);
            TareaRepo::$motivo = '';
            // Alguien de otro equipo: la tarea sale también en su tablero (y deja el de quien salió).
            // A quienes llevan ese equipo se les avisa una sola vez al final, no por cada tarea.
            $compAntes = TareaRepo::compartidaCon($tTr);
            $avTr = trim(compartirTareaPorResponsables($tidTr, isset($mmTr[2]) ? [$valTr] : [], $tareas, $proyectos, $miembros, false));
            if ($avTr !== '') $avisosTr[$avTr] = true;
            foreach (array_diff(TareaRepo::compartidaCon($tareas->buscar($tidTr) ?? []), $compAntes) as $pidE) $entranTr[(int)$pidE][] = $tTr;
            $pasadasTr[$aTr][] = $tTr;
        }

        // Requerimientos sueltos (solo el admin, desde la ficha de la persona)
        $reqsTr = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['reqs'] ?? [])))));
        $reqPasadosTr = [];
        $aReqTr = (int)($_POST['a_req'] ?? 0);
        $mAReqTr = $aReqTr > 0 ? $miembros->buscar($aReqTr) : null;
        if ($reqsTr && !esAdmin()) {
            $sinPermisoTr += count($reqsTr);
            $reqsTr = [];
        }
        if ($reqsTr && ($deTr <= 0 || !Traspaso::activo($mAReqTr) || $aReqTr === $deTr)) {
            $saltadasTr += count($reqsTr);
            $reqsTr = [];
        }
        $reqRepoTr = new RequerimientoRepo();
        foreach ($reqsTr as $ridTr) {
            $rTr = $reqRepoTr->buscar($ridTr);
            if (!$rTr || RequerimientoRepo::cerrado($rTr) || !RequerimientoRepo::tieneAsignado($rTr, $deTr)) { $saltadasTr++; continue; }
            $nuevosR = [];
            foreach (RequerimientoRepo::asignadosDe($rTr) as $x) {
                $y = $x === $deTr ? $aReqTr : $x;
                if (!in_array($y, $nuevosR, true)) $nuevosR[] = $y;
            }
            $colR = (array)($rTr['colaboradores'] ?? []);
            unset($colR[$deTr]);
            $reqRepoTr->actualizar($ridTr, ['asignados' => $nuevosR, 'asignado_a' => 0, 'colaboradores' => $colR]);
            $reqRepoTr->anotar($ridTr, $yoTr, 'Se lo traspasaron de ' . $mDeTr['nombre'] . ' a ' . $mAReqTr['nombre'] . ($motivoTr !== '' ? ': «' . $motivoTr . '»' : '') . '.');
            $reqPasadosTr[] = $rTr;
        }

        $nTr = array_sum(array_map('count', $pasadasTr));
        $nRTr = count($reqPasadosTr);
        if (!$nTr && !$nRTr) {
            redirigir($volverTr, $sinPermisoTr && !$saltadasTr ? 'No se traspasó nada: las tareas las traspasa quien lleva su proyecto (su PO, su Scrum Master o el administrador), y los requerimientos sueltos, el administrador.'
                : ($saltadasTr ? 'No se traspasó nada: esas tareas ya cambiaron (se cerraron o ya no son suyas). Recarga y vuelve a intentarlo.'
                               : 'No se traspasó nada: elige las tareas y a quién se las pasas.'), 'error');
        }

        // Avisos: a quien recibe (con qué y por qué) y a quien las tenía, si sigue en el equipo
        $yoNomTr  = (string)(Auth::usuario()['nombre'] ?? 'Alguien');
        $deNomTr  = $mDeTr ? (string)$mDeTr['nombre'] : '';
        $primer   = fn(string $n) => explode(' ', trim($n))[0];
        $porQueTr = $motivoTr !== '' ? ' Motivo: ' . $motivoTr . '.' : '';
        $muestra  = fn(array $l, string $pre) => implode(', ', array_map(fn($x) => $pre . $x['id'] . ' «' . $x['titulo'] . '»', array_slice($l, 0, 3)))
                    . (count($l) > 3 ? ' y ' . (count($l) - 3) . ' más' : '');
        foreach ($pasadasTr as $aTr => $listaTr) {
            $n = count($listaTr);
            $pidsTr = array_values(array_unique(array_map(fn($x) => (int)$x['proyecto_id'], $listaTr)));
            avisoPanel([$aTr], 'tarea', ($n === 1 ? 'Te pasaron una tarea' : 'Te pasaron ' . $n . ' tareas') . ($deNomTr !== '' ? ' de ' . $primer($deNomTr) : ''),
                $yoNomTr . ' te ' . ($n === 1 ? 'la' : 'las') . ' traspasó: ' . $muestra($listaTr, '#') . '.' . $porQueTr,
                count($pidsTr) === 1 ? 'proyecto.php?id=' . $pidsTr[0] . ($n === 1 ? '&tarea=' . (int)$listaTr[0]['id'] : '') : 'index.php');
        }
        // Quienes llevan el equipo de quien las recibe (si es de otro): ahora salen también en su tablero
        foreach ($entranTr as $pidE => $listaE) {
            $pE = $proyectos->buscar($pidE) ?? [];
            $llevanE = array_values(array_diff(array_unique(array_filter([ProyectoRepo::poDe($pE), ProyectoRepo::scrumDe($pE), ProyectoRepo::smRelevoDe($pE), (int)($pE['po_relevo'] ?? 0)])),
                                               array_merge(array_keys($pasadasTr), [$yoTr])));
            $nE = count($listaE);
            $deProyE = (string)($proyectos->buscar((int)$listaE[0]['proyecto_id'])['nombre'] ?? 'otro equipo');
            if ($llevanE) avisoPanel($llevanE, 'tarea', 'Tu equipo recibe ' . ($nE === 1 ? 'una tarea' : $nE . ' tareas') . ' de ' . $deProyE,
                $yoNomTr . ' se ' . ($nE === 1 ? 'la' : 'las') . ' traspasó a alguien de tu equipo: ' . $muestra($listaE, '#') . '. ' . ($nE === 1 ? 'Sale' : 'Salen') . ' también en el tablero de ' . ($pE['nombre'] ?? 'tu equipo') . '.' . $porQueTr,
                'proyecto.php?id=' . $pidE . ($nE === 1 ? '&tarea=' . (int)$listaE[0]['id'] : ''));
        }
        if ($reqPasadosTr) {
            avisoPanel([$aReqTr], 'requerimiento', ($nRTr === 1 ? 'Te pasaron un requerimiento' : 'Te pasaron ' . $nRTr . ' requerimientos') . ' de ' . $primer($deNomTr),
                $yoNomTr . ' te ' . ($nRTr === 1 ? 'lo' : 'los') . ' traspasó: ' . $muestra($reqPasadosTr, 'R') . '.' . $porQueTr, 'bandeja.php');
        }
        if ($mDeTr && Traspaso::activo($mDeTr)) {
            $quienes = array_map(fn($mid) => $primer((string)($miembros->buscar((int)$mid)['nombre'] ?? '')), array_keys($pasadasTr + ($reqPasadosTr ? [$aReqTr => 1] : [])));
            avisoPanel([$deTr], 'tarea', 'Tus pendientes pasaron a ' . implode(' y ', array_filter($quienes)),
                $yoNomTr . ' traspasó ' . implode(' y ', array_filter([$nTr ? $nTr . ($nTr === 1 ? ' tarea' : ' tareas') : '', $nRTr ? $nRTr . ($nRTr === 1 ? ' requerimiento' : ' requerimientos') : ''])) . '.' . $porQueTr, 'index.php');
        }

        $partesTr = [];
        foreach ($pasadasTr as $aTr => $listaTr) {
            $partesTr[] = count($listaTr) . (count($listaTr) === 1 ? ' tarea a ' : ' tareas a ') . $primer((string)($miembros->buscar((int)$aTr)['nombre'] ?? ''));
        }
        if ($nRTr) $partesTr[] = $nRTr . ($nRTr === 1 ? ' requerimiento a ' : ' requerimientos a ') . $primer((string)$mAReqTr['nombre']);
        $ultimo = array_pop($partesTr);
        $verboTr = $nTr + $nRTr === 1 ? 'pasó ' : 'pasaron ';
        redirigir($volverTr, 'Listo: ' . ($deNomTr !== '' ? 'de ' . $primer($deNomTr) . ' ' . $verboTr : $verboTr)
            . ($partesTr ? implode(', ', $partesTr) . ' y ' : '') . $ultimo . '. Ya les llegó el aviso.'
            . ($avisosTr ? ' ' . implode(' ', array_keys($avisosTr)) : '')
            . ($saltadasTr ? ' ' . $saltadasTr . ($saltadasTr === 1 ? ' no se pudo pasar: ya estaba cerrada o ya no era suya.' : ' no se pudieron pasar: ya estaban cerradas o ya no eran suyas.') : '')
            . ($sinPermisoTr ? ' ' . $sinPermisoTr . ($sinPermisoTr === 1 ? ' no es' : ' no son') . ' de un proyecto que lleves.' : ''),
            $saltadasTr || $sinPermisoTr ? 'warning' : 'success');

    /* ---------- Mi perfil (cada quien edita lo suyo) ---------- */

    case 'api_token_crear':
    case 'api_token_quitar':
        // El token de la API (api.php) para Claude Code: siempre el de quien entró, nunca el del «ver como»
        require_once __DIR__ . '/lib/core/ApiToken.php';
        $yoTk = (int)(Auth::usuario()['id'] ?? 0);
        if ($yoTk <= 0) redirigir('login.php', 'Tu sesión expiró. Entra de nuevo.', 'error');
        if ($accion === 'api_token_quitar') {
            ApiToken::quitar($yoTk);
            redirigir('perfil.php#claude-api', 'Listo: ese token ya no sirve. Claude Code dejará de entrar hasta que crees otro.');
        }
        // Se ve una sola vez: va por la sesión, no por la URL
        $_SESSION['api_token_nuevo'] = ApiToken::crear($yoTk);
        redirigir('perfil.php#claude-api', 'Token creado. Cópialo ahora: es la única vez que se ve.');

    case 'contexto_tareas_json':
        // El formato de tareas con los releases, los equipos y los ítems de todos
        // (lib/tasks/ContextoTareas.php), para dárselo al asistente de código. Mi perfil.
        if (!Auth::usuario()) {
            redirigir('login.php', 'Tu sesión expiró. Entra de nuevo.', 'error');
        }
        require_once __DIR__ . '/lib/tasks/ContextoTareas.php';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="innotech-hub-tareas-y-releases.json"');
        header('Cache-Control: no-store');
        echo json_encode(ContextoTareas::generar(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;

    case 'mis_tareas_json':
        // Exporta MIS tareas como JSON, para pasárselo a Claude junto con el
        // estándar (cada commit referencia la tarea con su #id).
        $yo = Auth::usuario();
        if (!$yo) {
            redirigir('login.php', 'Tu sesión expiró. Entra de nuevo.', 'error');
        }
        $miId2   = (int)$yo['id'];
        $estCat  = Catalogo::estadosTarea();
        $priCat  = Catalogo::prioridades();
        $proyMap = [];
        foreach ($proyectos->todos() as $p) { $proyMap[(int)$p['id']] = $p['nombre']; }
        $todasT  = $tareas->todas();
        $porId   = [];
        foreach ($todasT as $t) { $porId[(int)$t['id']] = $t; }

        $mias = [];
        foreach ($todasT as $t) {
            if (!TareaRepo::tieneAsignado($t, $miId2)) continue;
            $depId = (int)($t['depende_de'] ?? 0);
            $mias[] = [
                'id'           => (int)$t['id'],
                'ref'          => '#' . (int)$t['id'],
                'proyecto'     => $proyMap[(int)$t['proyecto_id']] ?? '',
                'titulo'       => $t['titulo'] ?? '',
                'descripcion'  => $t['descripcion'] ?? '',
                'estado'       => $estCat[$t['estado'] ?? ''][0] ?? ($t['estado'] ?? ''),
                'prioridad'    => $priCat[$t['prioridad'] ?? ''][0] ?? ($t['prioridad'] ?? ''),
                'fecha_inicio' => $t['fecha_inicio'] ?? '',
                'fecha_limite' => $t['fecha_limite'] ?? '',
                'depende_de'   => $depId && isset($porId[$depId]) ? ('#' . $depId . ' · ' . $porId[$depId]['titulo']) : '',
            ];
        }
        // Ordenar: primero las abiertas, por fecha límite
        $finalesX = Catalogo::estadosFinales();
        usort($mias, function ($a, $b) use ($finalesX, $estCat) {
            return [$a['fecha_limite'] ?: '9999', $a['id']] <=> [$b['fecha_limite'] ?: '9999', $b['id']];
        });

        $salida = json_encode([
            'persona'   => $yo['nombre'],
            'total'     => count($mias),
            'nota'      => 'Mis tareas en InnoTech Hub. Cada commit referencia su tarea con el #id; con una palabra clave pegada (closes/fixes/cierra #id) el panel la avanza de estado solo (ver estándar del equipo).',
            'tareas'    => $mias,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(MiembroRepo::iniciales($yo) . '-' . $yo['nombre']));
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="mis-tareas-' . trim($slug, '-') . '.json"');
        header('Cache-Control: no-store');
        echo $salida;
        exit;

    case 'proyecto_tareas_json':
        // Exporta MIS tareas de un proyecto como JSON (con su #id y las tareas de
        // las que dependen), para pasárselo a mi Claude con contexto. Solo las
        // mías, no las de todo el equipo.
        $yoJson = Auth::usuario();
        if (!$yoJson) {
            redirigir('login.php', 'Tu sesión expiró. Entra de nuevo.', 'error');
        }
        $pid = (int)($_POST['id'] ?? 0);
        $p = $proyectos->buscar($pid);
        if (!$p) {
            redirigir('index.php', 'Proyecto no encontrado.', 'error');
        }
        if (!puedeVerProyecto($pid)) {
            redirigir('index.php', 'No participas en ese proyecto.', 'error');
        }
        $miIdJson = (int)$yoJson['id'];
        // Alcance: por defecto solo las mías. "equipo" saca las de todo el
        // proyecto y lo puede pedir quien lo gestiona — admin o Scrum de este
        // proyecto; a cualquier otro se le devuelven las suyas.
        $todoElEquipo = ($_POST['alcance'] ?? '') === 'equipo' && puedeGestionar($pid);
        $estCat  = Catalogo::estadosTarea();
        $priCat  = Catalogo::prioridades();
        $memNom  = [];
        foreach ($miembros->todos() as $m) { $memNom[(int)$m['id']] = $m['nombre']; }
        $lista   = $tareas->delProyecto($pid);
        $porId   = [];
        foreach ($lista as $t) { $porId[(int)$t['id']] = $t; }

        $fmtTarea = function ($t) use ($estCat, $priCat, $porId, $memNom, $p) {
            $resp = [];
            foreach (TareaRepo::asignadosDe($t) as $mid) {
                if (isset($memNom[$mid])) $resp[] = $memNom[$mid];
            }
            $depId = (int)($t['depende_de'] ?? 0);
            return [
                'id'           => (int)$t['id'],
                'ref'          => '#' . (int)$t['id'],
                'proyecto'     => $p['nombre'],
                'titulo'       => $t['titulo'] ?? '',
                'descripcion'  => $t['descripcion'] ?? '',
                'estado'       => $estCat[$t['estado'] ?? ''][0] ?? ($t['estado'] ?? ''),
                'prioridad'    => $priCat[$t['prioridad'] ?? ''][0] ?? ($t['prioridad'] ?? ''),
                'fecha_inicio' => $t['fecha_inicio'] ?? '',
                'fecha_limite' => $t['fecha_limite'] ?? '',
                'responsables' => $resp,
                'depende_de'   => $depId && isset($porId[$depId]) ? ('#' . $depId . ' · ' . ($porId[$depId]['titulo'] ?? '')) : '',
            ];
        };

        // Las mías, o las del proyecto entero si se pidió el alcance de equipo.
        $out = [];
        $dentro = [];
        $depIds = [];
        foreach ($lista as $t) {
            if (!$todoElEquipo && !TareaRepo::tieneAsignado($t, $miIdJson)) continue;
            $dentro[(int)$t['id']] = true;
            $out[] = $fmtTarea($t);
            $d = (int)($t['depende_de'] ?? 0);
            if ($d && isset($porId[$d])) $depIds[$d] = true;
        }
        // Contexto: las tareas de las que dependen las incluidas. Con el alcance
        // de equipo ya están todas dentro, así que esta lista sale vacía sola.
        $deps = [];
        foreach (array_keys($depIds) as $d) {
            if (empty($dentro[$d])) $deps[] = $fmtTarea($porId[$d]);
        }

        $salida = json_encode([
            'proyecto'     => $p['nombre'],
            'persona'      => $todoElEquipo ? 'Todo el equipo' : $yoJson['nombre'],
            'total'        => count($out),
            'nota'         => ($todoElEquipo
                ? 'Todas las tareas del proyecto «' . $p['nombre'] . '» en InnoTech Hub, de todo el equipo.'
                : 'Mis tareas del proyecto «' . $p['nombre'] . '» en InnoTech Hub.')
                . ' Cada commit referencia su tarea con el #id: <tipo>(<área>): <descripción en presente> #<id>. Con una palabra clave pegada (closes/fixes/cierra #id) el panel avanza la tarea de estado solo (ver estándar del equipo). En "dependencias" van las tareas de las que dependen estas, como contexto.',
            'tareas'       => $out,
            'dependencias' => $deps,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(
            $p['nombre'] . ($todoElEquipo ? '' : '-' . MiembroRepo::iniciales($yoJson))
        ));
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="'
            . ($todoElEquipo ? 'tareas-equipo-' : 'mis-tareas-') . trim($slug, '-') . '.json"');
        header('Cache-Control: no-store');
        echo $salida;
        exit;

    case 'perfil_guardar':
        // El id NUNCA sale del POST: siempre es el de la sesion. Asi nadie
        // edita la ficha de otro mandando otro id, ni se sube el rol solo.
        $yo = Auth::usuario();
        if (!$yo) {
            redirigir('login.php', 'Tu sesión expiró. Entra de nuevo.', 'error');
        }
        $miId = (int)$yo['id'];
        $volver = 'perfil.php';

        if (trim($_POST['nombre'] ?? '') === '') {
            redirigir($volver, 'El nombre no puede quedar vacío.', 'error');
        }

        // Correo y usuario de Git sirven para entrar: no pueden repetirse
        $correoNuevo = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '';
        $gitNuevo    = ltrim(trim($_POST['git_user'] ?? ''), '@');

        // Sin ninguno de los dos no habria con que iniciar sesion nunca mas:
        // el usuario se dejaria fuera del panel el mismo.
        if ($correoNuevo === '' && $gitNuevo === '') {
            redirigir($volver, 'Deja al menos el correo o el usuario de Git: son las dos formas de entrar al panel.', 'error');
        }

        foreach ($miembros->todos() as $otro) {
            if ((int)$otro['id'] === $miId) continue;
            if ($correoNuevo !== '' && strcasecmp($otro['email'] ?? '', $correoNuevo) === 0) {
                redirigir($volver, 'Ese correo ya lo usa otra persona del equipo.', 'error');
            }
            if ($gitNuevo !== '' && strcasecmp($otro['git_user'] ?? '', $gitNuevo) === 0) {
                redirigir($volver, 'Ese usuario de Git ya lo usa otra persona del equipo.', 'error');
            }
        }

        $cambios = [
            'nombre'     => trim($_POST['nombre']),
            'rol'        => trim($_POST['rol'] ?? ''),
            'git_user'   => $gitNuevo,
            'git_emails' => MiembroRepo::gitEmailsEntrada($_POST['git_emails'] ?? ''),
            'email'      => $correoNuevo,
            'color'      => Catalogo::colorEntrada($_POST),
        ];
        if (array_key_exists('telefono', $_POST)) {
            $telNuevo = telefonoEntrada($_POST['telefono']);
            exigirTelefonoValido($_POST['telefono'], $volver);
            $cambios['telefono'] = $telNuevo;
        }

        // Firma de correo: se prende/apaga y se elige qué muestra en Mi perfil.
        if (class_exists('FirmaCorreo') && isset($_POST['firma_guardar'])) {
            $cambios['firma_correo'] = FirmaCorreo::entrada($_POST);
        }

        // A dónde le llegan los avisos: se sigue entrando con el correo de la
        // cuenta, pero los avisos pueden ir a otro (o a los dos)
        if (array_key_exists('avisos_a', $_POST)) {
            $avisosA = (string)$_POST['avisos_a'];
            if (!isset(MiembroRepo::AVISOS_A[$avisosA])) $avisosA = 'cuenta';
            $correoAvisos = trim((string)($_POST['email_avisos'] ?? ''));
            if ($correoAvisos !== '' && !filter_var($correoAvisos, FILTER_VALIDATE_EMAIL)) {
                redirigir($volver, 'El otro correo para avisos no es válido.', 'error');
            }
            if ($avisosA !== 'cuenta' && $correoAvisos === '') {
                redirigir($volver, 'Escribe el otro correo para tus avisos, o elige «Mi correo».', 'error');
            }
            $cambios['email_avisos'] = $correoAvisos;
            $cambios['avisos_a'] = $avisosA;
        }

        // Contrasena: solo si la piden, y comprobando siempre la actual
        $claveNueva = (string)($_POST['clave_nueva'] ?? '');
        if ($claveNueva !== '') {
            if (strlen($claveNueva) < 6) {
                redirigir($volver, 'La contraseña nueva debe tener al menos 6 caracteres.', 'error');
            }
            if ($claveNueva !== (string)($_POST['clave_repetir'] ?? '')) {
                redirigir($volver, 'Las contraseñas nuevas no coinciden.', 'error');
            }
            $actual = (string)($_POST['clave_actual'] ?? '');
            if (!empty($yo['pass_hash'])) {
                if (!password_verify($actual, $yo['pass_hash'])) {
                    redirigir($volver, 'La contraseña actual no es correcta.', 'error');
                }
            }
            $cambios['pass_hash'] = Auth::hash($claveNueva);
        }

        $foto = guardarFoto('foto');
        if ($foto !== '') {
            if (!empty($yo['foto']) && file_exists(__DIR__ . '/' . $yo['foto'])) {
                @unlink(__DIR__ . '/' . $yo['foto']);
            }
            $cambios['foto'] = $foto;
        }

        $miembros->actualizar($miId, $cambios);
        redirigir($volver, isset($cambios['pass_hash'])
            ? 'Perfil actualizado y contraseña cambiada.'
            : 'Perfil actualizado.');

    /* ---------- Miembros ---------- */

    /* ---------- Requerimientos sueltos (solo administrador) ---------- */
    // (asigna con fechas y avisa; devuelve la coletilla para el flash — '' si
    //  no se marcó a nadie)

    case 'req_crear':
        if (trim($_POST['titulo'] ?? '') === '') {
            redirigir('requerimientos.php', 'Escribe qué es lo que piden.', 'error');
        }
        $fechasReq = fechasRequerimiento($_POST);
        // El detalle es texto enriquecido (se puede pegar un correo con su
        // tabla): se sanea a lista blanca antes de guardar.
        $_POST['detalle'] = HtmlRico::limpiar($_POST['detalle'] ?? '');
        $reqRepo = new RequerimientoRepo();
        // ¿Viene de un correo analizado con IA? Solo la propuesta de quien la registra
        $propReq = null;
        if (!empty($_POST['propuesta']) && class_exists('ReqCorreo')) {
            $propReq = ReqCorreo::fila((int)$_POST['propuesta']);
            if (!$propReq || (int)$propReq['miembro_id'] !== (int)(Auth::usuario()['id'] ?? 0) || ($propReq['estado'] ?? '') !== 'propuesta') $propReq = null;
        }
        $adjCorreo = $rechCorreo = [];
        if ($propReq) {
            try {
                [$adjCorreo, $rechCorreo] = ReqCorreo::traerAdjuntos($propReq, (array)($_POST['correo_adjuntos'] ?? []));
            } catch (CorreoError $e) {
                $rechCorreo[] = 'los adjuntos del correo (' . $e->getMessage() . ')';
            }
        }
        $yoCrea = (int)(Auth::usuario()['id'] ?? 0);
        $req = $reqRepo->crear($_POST + [
            'creado_por' => $yoCrea,
            // Se guarda quién subió/vinculó cada documento y cuándo, para mostrarlo
            // en la sección Documentos (los subidos luego ya lo traen; con esto
            // también los de la creación).
            'adjuntos'   => array_map(
                fn($a) => $a + ['subido' => date('Y-m-d H:i'), 'por' => $yoCrea],
                array_merge(guardarAdjuntos('adjuntos'), $adjCorreo)),
        ]);
        if ($propReq) {
            $reqRepo->actualizar((int)$req['id'], ['origen_correo' => ReqCorreo::origen($propReq)]);
            ReqCorreo::marcarRegistrado($propReq, $req);
        }
        $reqRepo->anotar((int)$req['id'], (int)(Auth::usuario()['id'] ?? 0), $propReq ? 'Lo registró desde un correo analizado con IA.' : 'Lo registró.');
        $notaCorreo = ($adjCorreo ? ' Se guardaron ' . count($adjCorreo) . ' adjunto' . (count($adjCorreo) === 1 ? '' : 's') . ' del correo.' : '')
            . ($rechCorreo ? ' No se pudo guardar: ' . implode(', ', $rechCorreo) . '.' : '');
        // Se puede asignar de una vez, sin pasar dos veces por el formulario (con sus observaciones en el correo)
        $obsReq = reqObsAsistente();
        $avisoReq = derivarRequerimiento($reqRepo, (int)$req['id'], (array)($_POST['asignados'] ?? []), $miembros, $fechasReq, $obsReq);
        $notaObs = reqObsGuardar($reqRepo, (int)$req['id'], $obsReq, $miembros, RequerimientoRepo::asignadosDe($reqRepo->buscar((int)$req['id']) ?? []));
        redirigir('requerimientos.php', ($avisoReq === ''
            ? 'Requerimiento registrado. Queda sin asignar hasta que le pongas responsables.'
            : 'Requerimiento registrado y asignado a ' . $avisoReq) . $notaObs . $notaCorreo);

    /* ---------- Requerimientos desde el correo (lib/requirements/ReqCorreo.php) ---------- */
    case 'req_correo_conf':
        if (!class_exists('ReqCorreo') || !class_exists('Correo')) redirigir('requerimientos.php', 'Falta el módulo del correo en el servidor.', 'error');
        $yoRc = (int)(Auth::usuario()['id'] ?? 0);
        ReqCorreo::guardarPlazos((array)($_POST['plazo'] ?? []));
        if (!Correo::conectado($yoRc)) redirigir('requerimientos.php', 'Guardamos los plazos. Para analizar tus correos, primero sincroniza tu correo InnoTech.', 'info');
        $rRc = ReqCorreo::guardarReglas($yoRc, $_POST, !empty($_POST['repasar']) ? 7 : 0);
        if ($rRc['activo'] && !$rRc['remitentes'] && !$rRc['destinos']) {
            redirigir('requerimientos.php', 'Guardado, pero falta decir de quién o hacia qué dirección vienen los correos a analizar.', 'info');
        }
        redirigir('requerimientos.php', $rRc['activo']
            ? 'Listo: cada minuto se revisan tus correos nuevos que cumplan las reglas.' . (!empty($_POST['repasar']) ? ' También los de la última semana.' : '')
            : 'Guardado. El análisis automático está apagado.');

    case 'req_correo_descartar':
        if (class_exists('ReqCorreo')) ReqCorreo::descartar((int)($_POST['id'] ?? 0), (int)(Auth::usuario()['id'] ?? 0));
        redirigir('requerimientos.php', 'Propuesta descartada.');

    case 'req_editar':
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$req) {
            redirigir('requerimientos.php', 'Ese requerimiento ya no existe.', 'error');
        }
        if (trim($_POST['titulo'] ?? '') === '') {
            redirigir('requerimientos.php', 'Escribe qué es lo que piden.', 'error');
        }
        $fechasReqEd = fechasRequerimiento($_POST);
        $antesResp   = RequerimientoRepo::asignadosDe($req);
        $antesFinEd  = RequerimientoRepo::fechaFin($req);

        // Contenido (el detalle es texto enriquecido: se sanea).
        $reqRepo->actualizar((int)$req['id'], [
            'titulo'        => trim($_POST['titulo'] ?? ''),
            'detalle'       => HtmlRico::limpiar($_POST['detalle'] ?? ''),
            'solicitante'   => trim($_POST['solicitante'] ?? ''),
            'prioridad'     => Catalogo::prioridadValida($_POST['prioridad'] ?? ''),
            'instituciones' => InstitucionRepo::idsEntrada($_POST['instituciones'] ?? []),
        ]);

        // Responsables + plazo. Se guardan igual que al asignar, pero el aviso
        // por correo va SOLO a quien se acaba de sumar: a los que ya estaban no
        // se les reenvía cada vez que se corrige una coma.
        $validosEd = [];
        foreach ((array)($_POST['asignados'] ?? []) as $aid) {
            if ($mEd = $miembros->buscar((int)$aid)) $validosEd[(int)$mEd['id']] = $mEd;
        }
        $reqRepo->asignar((int)$req['id'], array_keys($validosEd), $fechasReqEd);
        $reqActEd = $reqRepo->buscar((int)$req['id']) ?? [];
        $nuevosEd = array_diff(array_keys($validosEd), $antesResp);
        // Trazabilidad: quién entró, quién salió y si se movió la entrega
        $fuerasEd = array_diff($antesResp, array_keys($validosEd));
        $nomEd = fn(array $ids) => implode(', ', array_map(fn($i) => (string)($miembros->buscar((int)$i)['nombre'] ?? '#' . $i), $ids));
        $cambiosEd = [];
        if ($nuevosEd) $cambiosEd[] = 'sumó a ' . $nomEd($nuevosEd);
        if ($fuerasEd) $cambiosEd[] = 'quitó a ' . $nomEd($fuerasEd);
        if (RequerimientoRepo::fechaFin($reqActEd) !== $antesFinEd) $cambiosEd[] = 'movió la entrega ' . ($antesFinEd !== '' ? 'del ' . date('d/m', strtotime($antesFinEd)) . ' ' : '')
            . (RequerimientoRepo::fechaFin($reqActEd) !== '' ? 'al ' . date('d/m/Y', strtotime(RequerimientoRepo::fechaFin($reqActEd))) : 'a sin fecha');
        $reqRepo->anotar((int)$req['id'], (int)(Auth::usuario()['id'] ?? 0), $cambiosEd ? 'Editó: ' . implode('; ', $cambiosEd) . '.' : 'Editó los datos.');
        avisoPanel($nuevosEd, 'requerimiento', 'Te asignaron un requerimiento', '«' . trim($_POST['titulo'] ?? '') . '»', 'bandeja.php');
        $obsEd = reqObsAsistente();
        $avisadosEd = 0;
        foreach ($nuevosEd as $mid) {
            $otros = array_map(fn($o) => $o['nombre'], array_diff_key($validosEd, [$mid => true]));
            if (Mailer::notificarRequerimiento($reqActEd, $validosEd[$mid], array_values($otros), $obsEd) === true) {
                $avisadosEd++;
            }
        }
        // Los nuevos la recibieron en su correo de asignación; a los que ya estaban les llega como observación
        $notaEd = reqObsGuardar($reqRepo, (int)$req['id'], $obsEd, $miembros, array_values($nuevosEd));
        $sufijoEd = $avisadosEd
            ? ' Avisamos por correo a ' . $avisadosEd . ' responsable' . ($avisadosEd === 1 ? '' : 's') . ' nuevo' . ($avisadosEd === 1 ? '' : 's') . '.'
            : '';
        redirigir(volverAqui('requerimientos.php'), '«' . trim($_POST['titulo']) . '» actualizado.' . $sufijoEd . $notaEd);

    case 'req_asignar':
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$req) {
            redirigir('requerimientos.php', 'Ese requerimiento ya no existe.', 'error');
        }
        $obsAs = reqObsAsistente();
        $aviso = derivarRequerimiento($reqRepo, (int)$req['id'], (array)($_POST['asignados'] ?? []),
                                      $miembros, fechasRequerimiento($_POST), $obsAs);
        // Todos los responsables la recibieron en el correo de asignación
        $notaAs = reqObsGuardar($reqRepo, (int)$req['id'], $obsAs, $miembros, RequerimientoRepo::asignadosDe($reqRepo->buscar((int)$req['id']) ?? []));
        if ($aviso === '') {
            redirigir(volverAqui('requerimientos.php'), '«' . $req['titulo'] . '» vuelve a «sin asignar».' . $notaAs, 'info');
        }
        redirigir(volverAqui('requerimientos.php'), '«' . $req['titulo'] . '» es de ' . $aviso . $notaAs);

    case 'req_estado':
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$req) {
            redirigir('requerimientos.php', 'Ese requerimiento ya no existe.', 'error');
        }
        $estadoReq = RequerimientoRepo::estadoValido($_POST['estado'] ?? '');
        $reqRepo->actualizar((int)$req['id'], ['estado' => $estadoReq]
            + ($estadoReq === 'hecho' && empty($req['cerrado_en']) ? ['cerrado_en' => date('Y-m-d H:i'), 'cerrado_por' => (int)(Auth::usuario()['id'] ?? 0)] : []));
        $reqRepo->anotar((int)$req['id'], (int)(Auth::usuario()['id'] ?? 0), 'Lo pasó a «' . RequerimientoRepo::ESTADOS[$estadoReq][0] . '».');
        redirigir(volverAqui('requerimientos.php'), '«' . $req['titulo'] . '» → ' . RequerimientoRepo::ESTADOS[$estadoReq][0] . '.');

    case 'req_cancelar':
        // Se deja de hacer, pero no se borra: queda en «Cerrados» como cancelado,
        // con el porqué, quién y cuándo, para que se vea que existió. El motivo es
        // obligatorio. A quienes lo tenían les llega a la campana y al correo.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$req) {
            redirigir('requerimientos.php', 'Ese requerimiento ya no existe.', 'error');
        }
        if (Auth::esSupervisor()) {
            redirigir('requerimientos.php', 'Solo quien gestiona los requerimientos puede cancelarlos.', 'error');
        }
        if (RequerimientoRepo::cerrado($req)) {
            redirigir('requerimientos.php', '«' . ($req['titulo'] ?? '') . '» ya estaba cerrado.', 'info');
        }
        $motivoCan = mb_substr(trim((string)($_POST['motivo'] ?? '')), 0, 600);
        if ($motivoCan === '') {
            redirigir('requerimiento.php?id=' . (int)$req['id'], 'Escribe por qué se cancela.', 'error');
        }
        $yoCan = (int)(Auth::usuario()['id'] ?? 0);
        $reqRepo->actualizar((int)$req['id'], [
            'estado'             => 'cancelado',
            'motivo_cancelacion' => $motivoCan,
            'cancelado_por'      => $yoCan,
            'cancelado_en'       => date('Y-m-d H:i'),
        ]);
        $reqRepo->anotar((int)$req['id'], $yoCan, 'Lo canceló: ' . mb_substr($motivoCan, 0, 200));
        $reqCan    = $reqRepo->buscar((int)$req['id']) ?? $req;
        $autorCan  = $miembros->buscar($yoCan) ?? [];
        $adminsCan = idsAdmins($miembros);
        $avisadosCan = [];
        foreach (RequerimientoRepo::asignadosDe($reqCan) as $midCan) {
            if ($midCan === $yoCan || !($mCan = $miembros->buscar($midCan))) continue;
            avisoPanel([$midCan], 'requerimiento', 'Se canceló un requerimiento',
                '«' . ($req['titulo'] ?? '') . '» · ' . mb_substr($motivoCan, 0, 100),
                'requerimiento.php?id=' . (int)$req['id']);
            if (Mailer::requerimientoCancelado($reqCan, $autorCan, $mCan, $motivoCan) === true) {
                $avisadosCan[] = explode(' ', trim((string)($mCan['nombre'] ?? '')))[0];
            }
        }
        redirigir(volverAqui('requerimientos.php'), '«' . ($req['titulo'] ?? '') . '» quedó cancelado. Sigue en «Cerrados» con el motivo.'
            . ($avisadosCan ? ' Avisamos por correo a ' . implode(', ', $avisadosCan) . '.' : ''));

    case 'req_reabrir':
        // Deshacer una cancelación hecha por error: vuelve a «Asignado» (o a
        // «Sin asignar» si no tenía a nadie). El motivo queda en la trazabilidad.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$req) {
            redirigir('requerimientos.php', 'Ese requerimiento ya no existe.', 'error');
        }
        if (Auth::esSupervisor()) {
            redirigir('requerimientos.php', 'Solo quien gestiona los requerimientos puede reabrirlos.', 'error');
        }
        if (($req['estado'] ?? '') !== 'cancelado') {
            redirigir('requerimientos.php', 'Solo se reabre un requerimiento cancelado.', 'info');
        }
        $yoReab = (int)(Auth::usuario()['id'] ?? 0);
        $reqRepo->actualizar((int)$req['id'], [
            'estado'             => RequerimientoRepo::asignadosDe($req) ? 'asignado' : 'pendiente',
            'motivo_cancelacion' => '',
            'cancelado_por'      => 0,
            'cancelado_en'       => '',
        ]);
        $reqRepo->anotar((int)$req['id'], $yoReab, 'Lo reabrió (estaba cancelado).');
        $adminsReab = idsAdmins($miembros);
        foreach (RequerimientoRepo::asignadosDe($req) as $midReab) {
            avisoPanel([$midReab], 'requerimiento', 'Se reabrió un requerimiento', '«' . ($req['titulo'] ?? '') . '» vuelve a estar en curso',
                'requerimiento.php?id=' . (int)$req['id']);
        }
        redirigir(volverAqui('requerimientos.php'), '«' . ($req['titulo'] ?? '') . '» se reabrió.');

    case 'req_terminar':
        // Lo marca el RESPONSABLE desde su bandeja, con una observación de cómo
        // lo dejó (rama, commits…). Avisa por correo a quien lo asignó.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$req) {
            redirigir('bandeja.php', 'Ese requerimiento ya no existe.', 'error');
        }
        $yoTerm = (int)(Auth::usuario()['id'] ?? 0);
        if (!RequerimientoRepo::tieneAsignado($req, $yoTerm)) {
            redirigir('bandeja.php', 'Solo quien lo tiene asignado puede marcarlo terminado.', 'error');
        }
        if (($req['estado'] ?? '') === 'cancelado') {
            redirigir('bandeja.php', 'Ese requerimiento se canceló: ya no hay que hacerlo.', 'info');
        }
        if (RequerimientoRepo::cerrado($req)) {
            redirigir('bandeja.php', 'Ese requerimiento ya estaba cerrado.', 'info');
        }
        $notaTerm = trim($_POST['nota'] ?? '');
        // Lo que adjunta al terminar (capturas, PDF, Word…): se suma a lo de entregas
        // anteriores (si volvió a abrirse por una corrección, lo de antes también cuenta)
        $rechTerm = [];
        $adjTerm = array_map(fn($a) => $a + ['subido' => date('Y-m-d H:i'), 'por' => $yoTerm], guardarAdjuntos('adjuntos', 'req_fin_', $rechTerm));
        $reqRepo->actualizar((int)$req['id'], [
            'estado'      => 'hecho',
            'nota_cierre' => mb_substr($notaTerm, 0, 600),
            'cerrado_por' => $yoTerm,
            'cerrado_en'  => date('Y-m-d H:i'),
        ] + ($adjTerm ? ['cierre_adjuntos' => array_merge(array_values((array)($req['cierre_adjuntos'] ?? [])), $adjTerm)] : []));
        $reqTermAct = $reqRepo->buscar((int)$req['id']) ?? $req;
        $retTerm = class_exists('ReqSeguimiento') ? ReqSeguimiento::retraso($reqTermAct) : null;
        $nAdjTerm = count($adjTerm) ? ' · ' . count($adjTerm) . ' adjunto' . (count($adjTerm) === 1 ? '' : 's') : '';
        $reqRepo->anotar((int)$req['id'], $yoTerm, 'Lo marcó terminado' . ($retTerm ? ' con ' . $retTerm . ' día' . ($retTerm === 1 ? '' : 's') . ' de retraso' : ($retTerm === 0 ? ' a tiempo' : ''))
            . ($notaTerm !== '' ? ': ' . mb_substr($notaTerm, 0, 200) : '') . $nAdjTerm);
        // '_adj_entrega': solo para el correo (no se guarda): lo adjuntado en ESTA entrega
        $avisoTerm  = notificarReqTerminado($reqTermAct + ['_adj_entrega' => $adjTerm], $miembros->buscar($yoTerm) ?? [], $miembros, $notaTerm);
        [$msgTerm, $tipoTerm] = avisoAdjuntos($rechTerm, 'Marcaste «' . ($req['titulo'] ?? '') . '» como terminado'
            . ($adjTerm ? ' con ' . count($adjTerm) . ' adjunto' . (count($adjTerm) === 1 ? '' : 's') : '') . '.' . $avisoTerm, 'success');
        redirigir(volverAqui('bandeja.php'), $msgTerm, $tipoTerm);

    case 'req_adjuntar':
        // Sumar documentos a un requerimiento en CUALQUIER momento, también
        // después de terminado (Kevin, 14-12: «me faltaron archivos y no podía
        // adjuntar tras marcarlo terminado»). Lo hace quien lo gestiona o lo tiene
        // asignado; el supervisor solo mira. No cambia el estado. Sí avisa: a la
        // otra parte le llega una notificación (campana) de que hay documentos
        // nuevos, para no tener que entrar a revisar.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        $volverAdj = volverAqui('requerimientos.php');
        if (!$req) {
            redirigir($volverAdj, 'Ese requerimiento ya no existe.', 'error');
        }
        $yoAdj = (int)(Auth::usuario()['id'] ?? 0);
        $esCreadorAdj = (int)($req['creado_por'] ?? 0) === $yoAdj;
        if (Auth::esSupervisor() || (!esAdmin() && !RequerimientoRepo::tieneAsignado($req, $yoAdj) && !$esCreadorAdj)) {
            redirigir($volverAdj, 'Solo quien gestiona el requerimiento, lo tiene asignado o lo registró puede agregar documentos.', 'error');
        }
        $rechAdj = [];
        $nuevosAdj = array_map(fn($a) => $a + ['subido' => date('Y-m-d H:i'), 'por' => $yoAdj], guardarAdjuntos('adjuntos', 'req_doc_', $rechAdj));
        if (!$nuevosAdj) {
            [$msgNA] = avisoAdjuntos($rechAdj, 'No se agregó ningún documento: elige al menos un archivo.', 'error');
            redirigir($volverAdj, $msgNA, 'error');
        }
        $reqRepo->actualizar((int)$req['id'], [
            'adjuntos' => array_merge(array_values((array)($req['adjuntos'] ?? [])), $nuevosAdj),
        ]);
        $reqRepo->anotar((int)$req['id'], $yoAdj, 'Agregó ' . count($nuevosAdj) . ' documento' . (count($nuevosAdj) === 1 ? '' : 's') . '.');
        // Aviso a la otra parte: si lo subió un responsable, al que lo asignó
        // (creado_por); si lo subió quien lo asignó, a los responsables.
        $paraAdj = $esCreadorAdj ? RequerimientoRepo::asignadosDe($req) : [(int)($req['creado_por'] ?? 0)];
        $paraAdj = array_values(array_unique(array_filter($paraAdj, fn($m) => (int)$m > 0 && (int)$m !== $yoAdj)));
        if ($paraAdj) {
            $quienAdj = explode(' ', trim((string)(Auth::usuario()['nombre'] ?? 'Alguien')))[0];
            avisoPanel($paraAdj, 'requerimiento',
                $quienAdj . ' agregó ' . (count($nuevosAdj) === 1 ? 'un documento' : count($nuevosAdj) . ' documentos'),
                '«' . ($req['titulo'] ?? '') . '»',
                'requerimiento.php?id=' . (int)$req['id'] . '#documentos');
        }
        [$msgAdj, $tipoAdj] = avisoAdjuntos($rechAdj, 'Se ' . (count($nuevosAdj) === 1 ? 'agregó 1 documento' : 'agregaron ' . count($nuevosAdj) . ' documentos') . ' a «' . ($req['titulo'] ?? '') . '».', 'success');
        redirigir($volverAdj, $msgAdj, $tipoAdj);

    case 'req_observar':
        // Dejar dicho algo sobre un requerimiento —"estimado, ¿qué pasó con
        // esto?"— y que le llegue por correo a la otra parte. Nace de los
        // vencidos: se veía que llevaba dos días pasado de fecha, pero para
        // preguntar había que salirse del panel a WhatsApp, y lo preguntado
        // no quedaba en ninguna parte.
        //
        // La observación se guarda SIEMPRE, aunque el correo no salga (sin
        // SMTP configurado, o sin dirección): perder lo escrito porque falló
        // el envío es peor que quedarse sin aviso.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        $volverObs = volverAqui('requerimientos.php');
        if (!$req) {
            redirigir($volverObs, 'Ese requerimiento ya no existe.', 'error');
        }
        $yoObs = (int)(Auth::usuario()['id'] ?? 0);
        // La escribe quien lo gestiona o quien lo tiene asignado: es una
        // conversación entre esas dos partes. El supervisor solo observa.
        if (Auth::esSupervisor() || (!esAdmin() && !RequerimientoRepo::tieneAsignado($req, $yoObs))) {
            redirigir($volverObs, 'Solo quien gestiona el requerimiento o lo tiene asignado puede anotar observaciones.', 'error');
        }
        // Viene del editor con formato (viñetas, tablas): se sanea a lista blanca
        $textoObs = HtmlRico::limpiar((string)($_POST['texto'] ?? ''));
        if (HtmlRico::vacio($textoObs)) {
            redirigir($volverObs, 'Escribe la observación antes de enviarla.', 'error');
        }

        // ¿Abre hilo o responde a una? Un padre que ya no exista se ignora
        // dentro de observar() y la observación abre hilo.
        $padreObs = (int)($_POST['padre_id'] ?? 0);
        $laQueRespondeObs = $padreObs > 0
            ? RequerimientoRepo::observacionDe($req, $padreObs)
            : null;

        // A quién le llega:
        //
        //  - Si ABRE hilo, a los responsables y a nadie más. La observación es
        //    el tirón de orejas a quien no está cumpliendo; quien la registró
        //    no necesita copia de cada una.
        //  - Si RESPONDE, a quien escribió aquello que se responde. Así el hilo
        //    cierra el círculo: Felipe le escribe a Jaione, Jaione contesta y
        //    Felipe se entera — sin que Ronny, que solo la registró, reciba
        //    nada en todo el intercambio.
        //
        // Quien escribe queda siempre fuera, que si no se mandaría el correo a
        // sí mismo.
        $paraObs = [];
        $destinosObs = $laQueRespondeObs
            ? [$laQueRespondeObs['autor']]
            : RequerimientoRepo::asignadosDe($req);
        // Quien ASIGNÓ/registró el requerimiento se entera SIEMPRE de cada
        // comentario (lo pidió Soporte: cuando el responsable comenta o adjunta,
        // el solicitante no recibía nada y tenía que entrar a cada rato a mirar).
        // Si es quien escribe, el filtro de abajo lo saca solo.
        $destinosObs[] = (int)($req['creado_por'] ?? 0);
        foreach ($destinosObs as $midObs) {
            if ($midObs <= 0 || $midObs === $yoObs || isset($paraObs[$midObs])) continue;
            if ($mObs = $miembros->buscar($midObs)) $paraObs[$midObs] = $mObs;
        }
        $autorObs = $miembros->buscar($yoObs) ?? [];
        // Plazo de la corrección en días hábiles: lo pone quien lo gestiona, y solo al abrir hilo
        $diasObs = (esAdmin() && !$laQueRespondeObs) ? max(0, min(RequerimientoRepo::TOPE_DIAS_CORRECCION, (int)($_POST['dias'] ?? 0))) : 0;
        // Campana: lleva a la pantalla del requerimiento, a su observación
        foreach (array_keys($paraObs) as $midObs) {
            avisoPanel([$midObs], 'requerimiento', $laQueRespondeObs ? 'Respondieron tu observación' : ($diasObs ? 'Corrección con plazo en un requerimiento' : 'Observación en un requerimiento'),
                '«' . ($req['titulo'] ?? '') . '» · ' . HtmlRico::texto((string)$textoObs, 100),
                'requerimiento.php?id=' . (int)$req['id'] . '#observaciones');
        }
        $avisadosObs = [];
        foreach ($paraObs as $midObs => $mObs) {
            if (Mailer::observacionRequerimiento($req, $autorObs, $mObs, reqObsConPlazo($textoObs, $diasObs), $laQueRespondeObs) === true) {
                $avisadosObs[] = $midObs;
            }
        }
        $reqRepo->observar((int)$req['id'], $textoObs, $yoObs, $avisadosObs, $padreObs, true, $diasObs);
        if ($diasObs) {
            $reqRepo->anotar((int)$req['id'], $yoObs, 'Pidió una corrección con ' . $diasObs . ' día' . ($diasObs === 1 ? '' : 's') . ' hábil' . ($diasObs === 1 ? '' : 'es') . ' de plazo.');
        }
        $reabiertoObs = $diasObs ? reqReabrirPorCorreccion($reqRepo, $reqRepo->buscar((int)$req['id']) ?? [], $yoObs) : '';

        $nAvObs = count($avisadosObs);
        $rotuloObs = $laQueRespondeObs ? 'Respuesta anotada en «' : ($diasObs ? 'Corrección anotada (' . $diasObs . ' día' . ($diasObs === 1 ? '' : 's') . ' hábil' . ($diasObs === 1 ? '' : 'es') . ') en «' : 'Observación anotada en «');
        redirigir($volverObs, $rotuloObs . ($req['titulo'] ?? '') . '».' . $reabiertoObs
            . ($nAvObs
                ? ' Avisamos por correo a ' . implode(', ', array_map(
                    fn($mid) => explode(' ', trim((string)($paraObs[$mid]['nombre'] ?? '')))[0], $avisadosObs)) . '.'
                : (!$paraObs
                    ? ($laQueRespondeObs
                        ? ' No salió correo: la escribiste tú o quien la escribió ya no está en el equipo.'
                        : ' Nadie la tiene asignada todavía, así que no salió ningún correo.')
                    : ' No salió el correo (revisa Ajustes → Correo), pero queda anotada.')));

    case 'req_obs_estado':
        // Una corrección (observación con plazo) se cumplió: la marca quien lo
        // tiene o el administrador. «Sigue pendiente» la deja como estaba.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        $volverCo = volverAqui('requerimientos.php');
        if (!$req) redirigir($volverCo, 'Ese requerimiento ya no existe.', 'error');
        $yoCo = (int)(Auth::usuario()['id'] ?? 0);
        if (Auth::esSupervisor() || (!esAdmin() && !RequerimientoRepo::tieneAsignado($req, $yoCo))) {
            redirigir($volverCo, 'La marca quien tiene el requerimiento o quien lo gestiona.', 'error');
        }
        $corregidaCo = !empty($_POST['corregida']);
        $oCo = $reqRepo->marcarCorreccion((int)$req['id'], (int)($_POST['obs_id'] ?? 0), $corregidaCo, $yoCo);
        if (!$oCo) redirigir($volverCo, 'Esa corrección ya no está.', 'error');
        $resumenCo = HtmlRico::texto((string)$oCo['texto'], 80);
        $reqRepo->anotar((int)$req['id'], $yoCo, ($corregidaCo ? 'Marcó corregida: «' : 'Dejó pendiente otra vez: «') . $resumenCo . '»');
        // Se entera la otra parte: al corregirla, quien la pidió; al dejarla pendiente, los responsables
        $paraCo = $corregidaCo ? [(int)$oCo['autor']] : RequerimientoRepo::asignadosDe($req);
        $paraCo = array_values(array_diff(array_filter($paraCo), [$yoCo]));
        if ($paraCo) {
            avisoPanel($paraCo, 'requerimiento', $corregidaCo ? 'Corrigieron una observación' : 'Una corrección sigue pendiente',
                '«' . ($req['titulo'] ?? '') . '» · ' . $resumenCo, 'requerimiento.php?id=' . (int)$req['id'] . '#obs-' . (int)$oCo['id']);
        }
        $corrCo = RequerimientoRepo::correccionesDe($reqRepo->buscar((int)$req['id']) ?? $req);
        redirigir($volverCo, $corregidaCo
            ? 'Corrección marcada como hecha.' . ($corrCo['pendientes'] ? ' Quedan ' . $corrCo['pendientes'] . '.' : ' No queda ninguna pendiente.')
            : 'La corrección sigue pendiente.');

    case 'req_colaborador':
        // Quien lo tiene asignado suma a alguien para que le ayude. Nada más:
        // las fechas, la prioridad y quitar gente siguen siendo del administrador.
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        $volverCol = volverAqui('bandeja.php');
        if (!$req) redirigir($volverCol, 'Ese requerimiento ya no existe.', 'error');
        $yoCol = (int)(Auth::usuario()['id'] ?? 0);
        if (Auth::esSupervisor() || (!esAdmin() && !RequerimientoRepo::tieneAsignado($req, $yoCol))) {
            redirigir($volverCol, 'Solo quien tiene el requerimiento puede sumar a un colaborador.', 'error');
        }
        if (RequerimientoRepo::cerrado($req)) redirigir($volverCol, 'Ese requerimiento ya está cerrado.', 'info');
        $colab = $miembros->buscar((int)($_POST['colaborador'] ?? 0));
        if (!$colab) redirigir($volverCol, 'Elige a la persona que te va a ayudar.', 'error');
        if (RequerimientoRepo::tieneAsignado($req, (int)$colab['id'])) redirigir($volverCol, $colab['nombre'] . ' ya está en este requerimiento.', 'info');
        $reqRepo->agregarColaborador((int)$req['id'], (int)$colab['id'], $yoCol);
        $yoNomCol = (string)(Auth::usuario()['nombre'] ?? 'Alguien');
        $reqRepo->anotar((int)$req['id'], $yoCol, 'Sumó a ' . $colab['nombre'] . ' como colaborador.');
        $reqCol = $reqRepo->buscar((int)$req['id']) ?? $req;
        // Al colaborador le llega como a cualquier responsable, con quién lo comparte
        avisoPanel([(int)$colab['id']], 'requerimiento', 'Te sumaron a un requerimiento', '«' . $req['titulo'] . '» · te sumó ' . $yoNomCol, 'bandeja.php');
        $otrosCol = array_values(array_filter(array_map(fn($i) => (string)($miembros->buscar($i)['nombre'] ?? ''), array_diff(RequerimientoRepo::asignadosDe($reqCol), [(int)$colab['id']]))));
        $correoCol = Mailer::notificarRequerimiento($reqCol, $colab, $otrosCol) === true;
        // Quien lo asignó, los administradores y quien da seguimiento se enteran en la campana
        $segCol = class_exists('ReqSeguimiento') ? ReqSeguimiento::conf()['personas'] : [];
        avisoPanel(array_values(array_diff(array_unique(array_merge([(int)($req['creado_por'] ?? 0)], idsAdmins($miembros), $segCol)), [$yoCol])), 'requerimiento',
            'Sumaron un colaborador', '«' . $req['titulo'] . '» · ' . $yoNomCol . ' sumó a ' . $colab['nombre'], 'requerimientos.php?ver=' . (int)$req['id']);
        redirigir($volverCol, $colab['nombre'] . ' ya está contigo en «' . $req['titulo'] . '».' . ($correoCol ? ' Le avisamos por correo.' : ''));

    case 'tarea_colaborador':
        // Quien tiene la tarea suma a alguien que le ayuda (o que ya le ayudó). Nada
        // más: fechas, prioridad y quitar gente siguen siendo de quien gestiona el proyecto.
        $tCol = $tareas->buscar((int)($_POST['id'] ?? 0));
        $volverTc = $tCol ? 'proyecto.php?id=' . (int)$tCol['proyecto_id'] . '&tarea=' . (int)$tCol['id'] : 'index.php';
        $finTc = function (bool $ok, string $msg, array $extra = []) use ($volverTc): never {
            if (!empty($_POST['ajax'])) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['ok' => $ok, 'mensaje' => $msg] + $extra, JSON_UNESCAPED_UNICODE));
            }
            redirigir($volverTc, $msg, $ok ? 'success' : 'error');
        };
        if (!$tCol || !puedeVerProyecto((int)$tCol['proyecto_id'])) $finTc(false, 'Esa tarea ya no está disponible.');
        $yoTc = (int)(Auth::usuario()['id'] ?? 0);
        if (Auth::esSupervisor() || (!TareaRepo::tieneAsignado($tCol, $yoTc) && !puedeGestionar((int)$tCol['proyecto_id']))) {
            $finTc(false, 'Solo quien tiene la tarea (o quien gestiona el proyecto) puede sumar a alguien.');
        }
        $colTc = $miembros->buscar((int)($_POST['colaborador'] ?? 0));
        if (!$colTc) $finTc(false, 'Elige a la persona.');
        $pTc = $proyectos->buscar((int)$tCol['proyecto_id']) ?? [];
        // La gente de un proyecto: su lista (si no tiene, cualquiera del equipo) más su Scrum Master
        $genteDe = fn(array $p) => ($l = ProyectoRepo::miembrosDe($p)) === null ? null : array_merge($l, [(int)($p['scrum'] ?? 0), ProyectoRepo::smRelevoDe($p)]);
        // Ayuda de otro equipo (p. ej. Coddy en Delta pide ayuda a Vanessa, de Beta): la persona tiene que estar
        // en ese proyecto, y la tarea sale también en su tablero (sigue siendo de este proyecto)
        $eqTc = (int)($_POST['equipo'] ?? 0);
        $pEqTc = $eqTc > 0 && $eqTc !== (int)$tCol['proyecto_id'] ? $proyectos->buscar($eqTc) : null;
        if ($eqTc > 0 && $eqTc !== (int)$tCol['proyecto_id']) {
            if (!$pEqTc || ($pEqTc['estado'] ?? 'activo') === 'completado') $finTc(false, 'Ese equipo ya no está activo.');
            $genteEq = $genteDe($pEqTc);
            if ($genteEq === null || !in_array((int)$colTc['id'], $genteEq, true)) $finTc(false, $colTc['nombre'] . ' no está en ' . $pEqTc['nombre'] . '.');
        } else {
            // Solo gente del proyecto (si el proyecto no tiene lista, cualquiera del equipo)
            $genteTc = $genteDe($pTc);
            if ($genteTc !== null && !in_array((int)$colTc['id'], $genteTc, true)) {
                $finTc(false, $colTc['nombre'] . ' no está en este proyecto. Para pedir ayuda a otro equipo, elige primero su equipo.');
            }
        }
        if (TareaRepo::tieneAsignado($tCol, (int)$colTc['id'])) $finTc(false, $colTc['nombre'] . ' ya está en esta tarea.');
        $notaTc = mb_substr(trim((string)($_POST['nota'] ?? '')), 0, 500);
        $tareas->agregarColaborador((int)$tCol['id'], (int)$colTc['id'], $yoTc, $notaTc, $pEqTc ? (int)$pEqTc['id'] : 0);
        $tNuevaTc = $tareas->buscar((int)$tCol['id']) ?? $tCol;
        $yoNomTc = (string)(Auth::usuario()['nombre'] ?? 'Alguien');
        // A quien se suma le llega como cualquier tarea asignada, y en la campana con quién y para qué
        avisoPanel([(int)$colTc['id']], 'tarea', 'Te sumaron a una tarea', '#' . (int)$tCol['id'] . ' «' . $tCol['titulo'] . '» · te sumó ' . $yoNomTc
            . ($pEqTc ? ' (' . ($pTc['nombre'] ?? 'otro proyecto') . ')' : '') . ($notaTc !== '' ? ': ' . mb_substr($notaTc, 0, 140) : ''), $volverTc);
        // A quien lleva el otro equipo (PO, SM y sus relevos), para que sepa que su gente ayuda afuera
        if ($pEqTc) {
            $llevanEq = array_values(array_diff(array_unique(array_filter([ProyectoRepo::poDe($pEqTc), ProyectoRepo::scrumDe($pEqTc),
                ProyectoRepo::smRelevoDe($pEqTc), (int)($pEqTc['po_relevo'] ?? 0)])), [(int)$colTc['id'], $yoTc]));
            if ($llevanEq) avisoPanel($llevanEq, 'tarea', 'Tu equipo ayuda a ' . ($pTc['nombre'] ?? 'otro proyecto'),
                $yoNomTc . ' sumó a ' . $colTc['nombre'] . ' en #' . (int)$tCol['id'] . ' «' . $tCol['titulo'] . '». La tarea sale también en el tablero de ' . $pEqTc['nombre'] . '.',
                'proyecto.php?id=' . (int)$pEqTc['id'] . '&tarea=' . (int)$tCol['id']);
        }
        $correoTc = $pTc && Mailer::notificarAsignacion($tNuevaTc, $colTc, $pTc) === true;
        $nombresTc = fn(array $ids) => array_values(array_filter(array_map(fn($i) => (string)($miembros->buscar((int)$i)['nombre'] ?? ''), $ids)));
        $finTc(true, $colTc['nombre'] . ' ya está contigo en la tarea #' . (int)$tCol['id'] . '.' . ($pEqTc ? ' La tarea sale también en el tablero de ' . $pEqTc['nombre'] . '.' : '')
            . ($correoTc ? ' Le avisamos por correo.' : ''), [
            'asignados'     => $nombresTc(TareaRepo::asignadosDe($tNuevaTc)),
            'asignados_ids' => TareaRepo::asignadosDe($tNuevaTc),
            'colaboradores' => array_keys(TareaRepo::colaboradoresDe($tNuevaTc)),
        ]);

    case 'req_seguimiento_conf':
        if (!class_exists('ReqSeguimiento')) redirigir('requerimientos.php', 'Falta lib/requirements/ReqSeguimiento.php en el servidor.', 'error');
        ReqSeguimiento::guardar($_POST);
        redirigir('requerimientos.php', 'Listo: el seguimiento de requerimientos quedó guardado.');

    case 'req_eliminar':
        $reqRepo = new RequerimientoRepo();
        $req = $reqRepo->buscar((int)($_POST['id'] ?? 0));
        $reqRepo->eliminar((int)($_POST['id'] ?? 0));
        redirigir('requerimientos.php', 'Requerimiento «' . ($req['titulo'] ?? '') . '» eliminado.');

    /* ---------- Cuidado del código (codigo.php · lib/security/Codigo.php): solo el admin ---------- */
    case 'codigo_refrescar':
        if (!is_file(__DIR__ . '/lib/security/Codigo.php')) redirigir('index.php', 'Falta lib/security/Codigo.php en el servidor.', 'error');
        require_once __DIR__ . '/lib/security/Codigo.php';
        $rc = Codigo::refrescar();
        redirigir('codigo.php', $rc['msg'] ?? 'Listo.', ($rc['ok'] ?? false) ? 'success' : 'error');

    /* ---------- Planificación estratégica (planificacion.php · lib/planning/PlanEstrategico.php) ---------- */
    case 'plan_ia':
    case 'plan_item_guardar':
    case 'plan_item_estado':
    case 'plan_item_quitar':
    case 'plan_item_requerimiento':
        require_once __DIR__ . '/lib/team/Perfiles.php';
        require_once __DIR__ . '/lib/planning/PlanEstrategico.php';
        $lunesPl = PlanEstrategico::lunes((string)($_POST['semana'] ?? ''));
        $volverPl = 'planificacion.php?semana=' . $lunesPl;
        if (!Perfiles::puedePlanificar(Auth::usuario())) redirigir('index.php', 'La planificación estratégica es de gerencia, subgerencia y las coordinaciones.', 'error');
        $yoPl = (int)(Auth::usuario()['id'] ?? 0);
        $iidPl = (string)($_POST['item'] ?? '');
        if ($accion === 'plan_item_guardar') {
            $rPl = PlanEstrategico::guardarItem($lunesPl, $_POST, $yoPl);
            redirigir($volverPl, is_string($rPl) ? $rPl : ($iidPl !== '' ? 'Listo: se guardó el pendiente.' : 'Listo: se agregó el pendiente.'), is_string($rPl) ? 'error' : 'success');
        }
        if ($accion === 'plan_item_estado') {
            $okPl = PlanEstrategico::estadoItem($lunesPl, $iidPl, (string)($_POST['estado'] ?? ''), $yoPl);
            redirigir($volverPl, $okPl ? '' : 'Ese pendiente ya no existe.', $okPl ? 'success' : 'error');
        }
        if ($accion === 'plan_item_quitar') {
            $itPl = PlanEstrategico::quitarItem($lunesPl, $iidPl, $yoPl);
            redirigir($volverPl, $itPl ? 'Quitamos «' . mb_substr((string)$itPl['texto'], 0, 60) . '» de la semana.' : 'Ese pendiente ya no estaba.');
        }
        if ($accion === 'plan_item_requerimiento') {
            $rPl = PlanEstrategico::aRequerimiento($lunesPl, $iidPl, $yoPl);
            redirigir($volverPl, is_string($rPl) ? $rPl : 'Listo: ya está en el panel como el requerimiento R' . (int)$rPl['id'] . '.', is_string($rPl) ? 'error' : 'success');
        }
        // plan_ia: con la transcripción de la reunión de la semana o con notas pegadas
        if (!class_exists('IA') && is_file(__DIR__ . '/lib/ai/IA.php')) require_once __DIR__ . '/lib/ai/IA.php';
        $fuentePl = ($_POST['fuente'] ?? '') === 'transcripcion' ? 'transcripcion' : 'notas';
        $textoPl = '';
        if ($fuentePl === 'transcripcion') {
            $reuPl = PlanEstrategico::reunion($lunesPl);
            if (!$reuPl) redirigir($volverPl, 'Esta semana todavía no tiene su reunión de planificación.', 'error');
            $trPl = transcripcionReunion($reuPl, Reuniones::esRecurrente($reuPl) ? date('Y-m-d', (int)$reuPl['_ts']) : '');
            if (($trPl['estado'] ?? '') !== 'ok') redirigir($volverPl, ($trPl['msg'] ?? '') !== '' ? $trPl['msg'] . ' Mientras tanto, puedes pegar las notas.' : 'La transcripción todavía no está lista. Mientras tanto, puedes pegar las notas.', 'error');
            $textoPl = (string)$trPl['texto'];
        } else {
            $textoPl = (string)($_POST['notas'] ?? '');
        }
        $extraPl = trim((string)($_POST['extra'] ?? ''));
        if ($extraPl !== '') $textoPl .= "\n\nNOTAS QUE AGREGÓ QUIEN ARMA EL CRONOGRAMA:\n" . $extraPl;
        $rPl = PlanEstrategico::armarConIA($lunesPl, $textoPl, $fuentePl, !empty($_POST['reemplazar']), $yoPl);
        if (is_string($rPl)) redirigir($volverPl, $rPl, 'error');
        redirigir($volverPl, $rPl['nuevos']
            ? 'Listo: la IA armó ' . $rPl['nuevos'] . ($rPl['nuevos'] === 1 ? ' pendiente' : ' pendientes') . ' de la semana; ' . $rPl['enPanel'] . ' ya ' . ($rPl['enPanel'] === 1 ? 'estaba' : 'estaban') . ' en el panel. Revísalos y ajusta lo que haga falta.'
            : 'La IA no encontró pendientes nuevos (los que mencionó ya estaban en la semana).');

    /* ---------- Recursos de diseño (diseno.php · lib/design/Diseno.php) ---------- */
    case 'diseno_guardar':
        // Llega por fetch con barra de progreso (ajax=1: responde JSON y deja el aviso para la
        // página a la que se vuelve) o como formulario normal.
        require_once __DIR__ . '/lib/design/Diseno.php';
        $ajaxDz = !empty($_POST['ajax']);
        $finDz = function (bool $ok, string $url, string $msg, string $tipo = 'success') use ($ajaxDz): never {
            if (!$ajaxDz) redirigir($url, $msg, $ok ? $tipo : 'error');
            if ($msg !== '') $_SESSION['flash'][] = [$ok ? $tipo : 'error', $msg];
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => $ok, 'url' => urlPanel($url), 'mensaje' => $msg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        };
        if (!Diseno::puedeAdministrar()) $finDz(false, 'diseno.php', 'Los materiales los suben y editan los de Diseño (y el administrador).');
        $idDz = (int)($_POST['id'] ?? 0);
        $resDz = Diseno::guardar($idDz, $_POST, (int)(Auth::usuario()['id'] ?? 0));
        if (is_string($resDz)) {
            // Con ajax el error se muestra en el modal, sin perder lo escrito
            if ($ajaxDz) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'mensaje' => $resDz], JSON_UNESCAPED_UNICODE)); }
            redirigir($idDz ? 'diseno.php?id=' . $idDz : 'diseno.php', $resDz, 'error');
        }
        [$dz, $avisosDz] = $resDz;
        // Avisar al equipo (solo al crear y si se marcó): la campana y el aviso en sus dispositivos
        $avisadosDz = 0;
        if (!$idDz && !empty($_POST['avisar']) && class_exists('Notif')) {
            $yoDz = (int)(Auth::usuario()['id'] ?? 0);
            $paraDz = [];
            foreach ((new MiembroRepo())->todos() as $mDz) {
                $esSupDz = MiembroRepo::tieneAcceso($mDz, 'supervisor') && !MiembroRepo::tieneAcceso($mDz, 'admin') && !MiembroRepo::tieneAcceso($mDz, 'scrum');
                if (MiembroRepo::deBaja($mDz) || (int)$mDz['id'] === $yoDz || $esSupDz) continue;
                $paraDz[] = (int)$mDz['id'];
            }
            [, $catDz] = Diseno::categoria($dz);
            if ($paraDz) Notif::crear($paraDz, 'diseno', 'Nuevo en Recursos de diseño: ' . $dz['titulo'],
                $catDz . (trim((string)$dz['descripcion']) !== '' ? ' · ' . $dz['descripcion'] : ''), 'diseno.php?id=' . (int)$dz['id']);
            $avisadosDz = count($paraDz);
        }
        $finDz(true, 'diseno.php?id=' . (int)$dz['id'],
            ($idDz ? 'Listo: se guardaron los cambios de «' . $dz['titulo'] . '».' : 'Listo: «' . $dz['titulo'] . '» ya está en Recursos de diseño.')
            . ($avisadosDz ? ' Le avisamos a ' . $avisadosDz . ($avisadosDz === 1 ? ' persona.' : ' personas.') : '')
            . ($avisosDz ? ' ' . implode(' ', $avisosDz) : ''),
            $avisosDz ? 'warning' : 'success');

    case 'diseno_quitar':
        require_once __DIR__ . '/lib/design/Diseno.php';
        if (!Diseno::puedeAdministrar()) redirigir('diseno.php', 'Los materiales los quitan los de Diseño (y el administrador).', 'error');
        $dz = Diseno::quitar((int)($_POST['id'] ?? 0));
        redirigir('diseno.php', $dz ? 'Quitamos «' . $dz['titulo'] . '» de Recursos de diseño, con sus archivos.' : 'Ese material ya no estaba.');

    /* ---------- APIs de la empresa (apis.php · lib/apis/Apis.php) ---------- */
    case 'apis_copiar':
        // La clave (o la URL) de una API, para el portapapeles: solo si la puede ver; queda anotado
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $finAp = fn(bool $ok, array $x = []) => exit(json_encode(['ok' => $ok] + $x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (!class_exists('Apis')) $finAp(false, ['error' => 'Las APIs no están disponibles en este servidor.']);
        $ap = Apis::buscar((int)($_POST['id'] ?? 0));
        if (!$ap || !Apis::puedeVer($ap)) $finAp(false, ['error' => 'Esa API no está disponible para ti.']);
        $queAp = ($_POST['que'] ?? '') === 'url' ? 'url' : 'clave';
        $valorAp = $queAp === 'url' ? (string)($ap['url'] ?? '') : Apis::clave($ap);
        if ($valorAp === '') $finAp(false, ['error' => $queAp === 'url' ? 'Esta API no tiene URL.' : 'Esta API no tiene clave guardada.']);
        Apis::anotarCopia((int)$ap['id'], (int)(Auth::usuario()['id'] ?? 0), $queAp);
        $finAp(true, ['valor' => $valorAp]);

    case 'apis_guardar':
        if (!class_exists('Apis')) redirigir('apis.php', 'Las APIs no están disponibles en este servidor.', 'error');
        $idAp = (int)($_POST['id'] ?? 0);
        $ap = Apis::guardar($idAp, $_POST, (int)(Auth::usuario()['id'] ?? 0));
        if (is_string($ap)) redirigir('apis.php', $ap, 'error');
        redirigir('apis.php#api-' . (int)$ap['id'], $idAp ? 'Listo: se guardaron los cambios de «' . $ap['nombre'] . '».' : 'Listo: «' . $ap['nombre'] . '» ya está en APIs.');

    case 'apis_quitar':
        $ap = class_exists('Apis') ? Apis::quitar((int)($_POST['id'] ?? 0)) : null;
        redirigir('apis.php', $ap ? 'Quitamos «' . $ap['nombre'] . '» de APIs.' : 'Esa API ya no estaba.');

    /* ---------- Videos › grabaciones por aparte (videoteca.php): solo el administrador ---------- */
    // Solo el LINK de la grabación, con su tema y el equipo si aplica: no se suben videos.
    case 'video_externo_guardar':
        $vxId = (int)($_POST['id'] ?? 0);
        $vx = (new VideoExternoRepo())->guardar($vxId, $_POST, (int)(Auth::usuario()['id'] ?? 0));
        if (is_string($vx)) redirigir($vxId ? 'videoteca.php?x=' . $vxId : 'videoteca.php', $vx, 'error');
        // Al agregarla se abre la grabación: ahí está «Avisar» (la campana) para contarle al equipo
        redirigir('videoteca.php?x=' . (int)$vx['id'], $vxId
            ? 'Listo: se guardaron los cambios de «' . $vx['tema'] . '».'
            : 'Listo: «' . $vx['tema'] . '» ya está en Videos. Si quieres, avísale al equipo con la campana.');

    case 'video_externo_avisar':
        // A los integrantes de sus proyectos (o a todo el equipo si no es de ninguno): en la
        // campana del panel, como aviso nativo en sus dispositivos y, si se marca, por correo
        $vxRepo = new VideoExternoRepo();
        $vx = $vxRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$vx) redirigir('videoteca.php', 'Esa grabación ya no estaba.', 'error');
        $volVx = 'videoteca.php?x=' . (int)$vx['id'];
        if (!VideoExternoRepo::tieneEnlace($vx)) redirigir($volVx, 'Primero ponle el link: sin él no hay nada que ver.', 'error');
        $yoVx = (int)(Auth::usuario()['id'] ?? 0);
        $paraVx = array_values(array_filter(VideoExternoRepo::destinatarios($vx), fn($mid) => $mid !== $yoVx));
        if (!$paraVx) redirigir($volVx, 'No hay a quién avisar: esos proyectos no tienen integrantes.', 'info');
        $idsPVx = VideoExternoRepo::proyectosDe($vx);
        $proysVx = implode(', ', array_map(fn($p) => (string)$p['nombre'], array_filter((new ProyectoRepo())->todos(), fn($p) => in_array((int)$p['id'], $idsPVx, true))));
        $msgVx = trim(mb_substr((string)($_POST['mensaje'] ?? ''), 0, 500));
        if (class_exists('Notif')) {
            Notif::crear($paraVx, 'video', 'Nuevo video: ' . $vx['tema'],
                ($proysVx !== '' ? $proysVx . ' · ' : '') . ($msgVx !== '' ? $msgVx : 'Se agregó la grabación en Videos.'), $volVx);
        }
        $nCorreoVx = 0;
        if (!empty($_POST['correo']) && Mailer::listo()) {
            $mapaVx = (new MiembroRepo())->mapa();
            $listaVx = array_values(array_filter(array_map(fn($mid) => $mapaVx[$mid] ?? null, $paraVx), fn($m) => $m && trim((string)($m['email'] ?? '')) !== ''));
            $nCorreoVx = count($listaVx);
            $fechaVx = date('d/m/Y', strtotime((string)($vx['fecha'] ?? '')) ?: time());
            // Los correos salen después de responder: quien avisa no espera a que se manden todos
            register_shutdown_function(function () use ($listaVx, $vx, $proysVx, $fechaVx, $msgVx, $volVx) {
                if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
                @ignore_user_abort(true);
                if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
                elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
                foreach ($listaVx as $m) {
                    try { Mailer::avisoVideo($m, (string)$vx['tema'], $proysVx, $fechaVx, $msgVx, $volVx); }
                    catch (\Throwable $e) { error_log('avisoVideo: ' . $e->getMessage()); }
                }
            });
        }
        $vxRepo->marcarAvisado((int)$vx['id'], $yoVx, count($paraVx));
        redirigir($volVx, 'Listo: le avisamos a ' . count($paraVx) . (count($paraVx) === 1 ? ' persona' : ' personas')
            . ($nCorreoVx ? ' en la campana y por correo (' . $nCorreoVx . ').' : ' en la campana del panel.'));

    case 'video_externo_quitar':
        $vx = (new VideoExternoRepo())->quitar((int)($_POST['id'] ?? 0));
        redirigir('videoteca.php', $vx ? 'Quitamos «' . $vx['tema'] . '» de Videos.' : 'Esa grabación ya no estaba.');

    /* ---------- Catálogo de instituciones (solo admin) ---------- */

    case 'institucion_crear':
        $nombreI = trim($_POST['nombre'] ?? '');
        if ($nombreI === '') {
            redirigir('instituciones.php', 'Ponle un nombre a la institución.', 'error');
        }
        (new InstitucionRepo())->crear([
            'nombre'    => $nombreI,
            'imagen'    => guardarFoto('imagen', 'inst_', 'imagen'),
            // El color del formulario (índice de paleta o "custom" + hex) lo
            // normaliza el propio repo con Catalogo::colorEntrada.
            'color'     => $_POST['color'] ?? 0,
            'color_hex' => $_POST['color_hex'] ?? '',
        ]);
        redirigir('instituciones.php', 'Institución «' . $nombreI . '» agregada al catálogo.');

    case 'institucion_editar':
        $instRepo = new InstitucionRepo();
        $inst = $instRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$inst) {
            redirigir('instituciones.php', 'Esa institución ya no existe.', 'error');
        }
        $cambiosInst = [
            'nombre' => trim($_POST['nombre'] ?? ''),
            'color'  => Catalogo::colorEntrada($_POST),
        ];
        $imgInst = guardarFoto('imagen', 'inst_', 'imagen');
        if ($imgInst !== '') {   // reemplaza la imagen y borra la anterior
            if (!empty($inst['imagen']) && is_file(__DIR__ . '/' . $inst['imagen'])) {
                @unlink(__DIR__ . '/' . $inst['imagen']);
            }
            $cambiosInst['imagen'] = $imgInst;
        }
        $instRepo->actualizar((int)$inst['id'], $cambiosInst);
        redirigir('instituciones.php', 'Institución actualizada.');

    case 'institucion_eliminar':
        (new InstitucionRepo())->eliminar((int)($_POST['id'] ?? 0));
        redirigir('instituciones.php', 'Institución quitada del catálogo.');

    case 'equipo_importar':
        // Sube el Excel (o CSV), lo lee y deja la PREVISUALIZACIÓN en sesión.
        // No escribe nada todavía: cargar 20 fichas a ciegas no se deshace.
        $volver = volverAqui('equipo.php');
        $err = $_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            redirigir($volver, 'Elige el archivo con la lista del equipo.', 'error');
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            redirigir($volver, 'El archivo supera el límite del servidor (' . ini_get('upload_max_filesize') . ').', 'error');
        }
        if ($err !== UPLOAD_ERR_OK || empty($_FILES['archivo']['tmp_name'])) {
            redirigir($volver, 'No se pudo subir el archivo (código ' . $err . ').', 'error');
        }
        $nombreArchivo = (string)($_FILES['archivo']['name'] ?? '');
        $extArchivo = strtolower(pathinfo($nombreArchivo, PATHINFO_EXTENSION));
        if (!in_array($extArchivo, ImportadorEquipo::EXTENSIONES, true)) {
            redirigir($volver, 'Formato no admitido (.' . $extArchivo . '). Sube el Excel en .xlsx o guárdalo como CSV.', 'error');
        }
        try {
            $filasEquipo = ImportadorEquipo::leer($_FILES['archivo']['tmp_name'], $nombreArchivo);
        } catch (Throwable $e) {
            redirigir($volver, $e->getMessage(), 'error');
        }
        $_SESSION['import_equipo'] = ['archivo' => $nombreArchivo, 'filas' => $filasEquipo];
        redirigir($volver, 'Leí ' . count($filasEquipo) . ' filas de ' . $nombreArchivo . '. Revisa el resumen y confirma.', 'info');

    case 'equipo_importar_confirmar':
        $volver = volverAqui('equipo.php');
        $pend = $_SESSION['import_equipo'] ?? null;
        if (!$pend || empty($pend['filas'])) {
            redirigir($volver, 'Ya no hay ninguna carga pendiente. Vuelve a subir el archivo.', 'error');
        }
        $res = ImportadorEquipo::aplicar($pend['filas'], false);
        unset($_SESSION['import_equipo']);
        redirigir($volver, 'Equipo cargado: ' . $res['nuevos'] . ' nuevos, ' . $res['actualizados']
            . ' actualizados, ' . $res['iguales'] . ' sin cambios. Nadie tiene acceso al panel todavía.');

    case 'equipo_importar_cancelar':
        unset($_SESSION['import_equipo']);
        redirigir(volverAqui('equipo.php'), 'Carga descartada. No se tocó nada.', 'info');

    case 'miembro_crear':
        if (trim($_POST['nombre'] ?? '') === '') {
            redirigir('equipo.php', 'El nombre del colaborador es obligatorio.', 'error');
        }
        exigirTelefonoValido($_POST['telefono'] ?? '', 'equipo.php');
        $datos = $_POST;
        $datos['foto'] = guardarFoto('foto');
        $m = $miembros->crear($datos);
        // Acceso al panel (rol + contraseña opcional)
        $accesoNuevo = Auth::accesoValido($_POST['acceso'] ?? '');
        require_once __DIR__ . '/lib/team/Perfiles.php';
        $cambiosAcceso = ['acceso' => $accesoNuevo, 'telefono' => telefonoEntrada($_POST['telefono'] ?? ''), 'cargo' => Perfiles::cargoEntrada($_POST['cargo'] ?? '')] + MiembroRepo::pasanteEntrada($_POST);
        if (strlen((string)($_POST['clave'] ?? '')) >= 6) {
            $cambiosAcceso['pass_hash'] = Auth::hash($_POST['clave']);
        }
        $miembros->actualizar((int)$m['id'], $cambiosAcceso);
        redirigir('equipo.php?e=' . $m['equipo'], '¡' . $m['nombre'] . ' se unió al equipo!');

    case 'miembro_editar':
        $id = (int)($_POST['id'] ?? 0);
        $m = $miembros->buscar($id);
        if (!$m) {
            redirigir('equipo.php', 'Colaborador no encontrado.', 'error');
        }
        exigirTelefonoValido($_POST['telefono'] ?? '', paginaOrigen());
        require_once __DIR__ . '/lib/team/Perfiles.php';
        $cambios = [
            'nombre'     => trim($_POST['nombre'] ?? ''),
            'rol'        => trim($_POST['rol'] ?? ''),
            'git_user'   => ltrim(trim($_POST['git_user'] ?? ''), '@'),
            'git_emails' => MiembroRepo::gitEmailsEntrada($_POST['git_emails'] ?? ''),
            'email'    => filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '',
            'telefono' => telefonoEntrada($_POST['telefono'] ?? ''),
            'color'    => Catalogo::colorEntrada($_POST),
            // Sus equipos (puede estar en varios); 'equipo' es el primero
            'equipos'  => $eqsEd = MiembroRepo::equiposEntrada($_POST['equipos'] ?? ($_POST['equipo'] ?? '')),
            'equipo'   => $eqsEd[0],
            // Pasante y hasta cuándo (sin la casilla, la fecha no se guarda)
            'pasante'       => ($pasEd = MiembroRepo::pasanteEntrada($_POST))['pasante'],
            'pasante_hasta' => $pasEd['pasante_hasta'],
            // Cargo de gestión (lib/team/Perfiles.php): cambia el panel con el que entra
            'cargo' => Perfiles::cargoEntrada($_POST['cargo'] ?? ''),
            // OJO: editar los datos NO toca el 'acceso'. Se conserva el que ya
            // tenía; el acceso se cambia solo desde la columna «Acceso» de la
            // tabla (miembro_acceso_set). Antes, al no venir bien en el form, un
            // admin editado se degradaba a "solo lectura" sin querer.
        ];
        // Contraseña: solo se cambia si escribieron una nueva
        if (strlen((string)($_POST['clave'] ?? '')) >= 6) {
            $cambios['pass_hash'] = Auth::hash($_POST['clave']);
        }
        $foto = guardarFoto('foto');
        if ($foto !== '') {
            if (!empty($m['foto']) && file_exists(__DIR__ . '/' . $m['foto'])) {
                @unlink(__DIR__ . '/' . $m['foto']);
            }
            $cambios['foto'] = $foto;
        }
        $miembros->actualizar($id, $cambios);
        // Se vuelve al equipo desde donde se editó, si sigue en él
        $volverEqEd = (string)($_POST['desde_equipo'] ?? '');
        redirigir('equipo.php?e=' . (in_array($volverEqEd, $cambios['equipos'], true) ? $volverEqEd : $cambios['equipo']), 'Colaborador actualizado.');

    case 'tareas_correo_crear':
        // Las tareas que el administrador revisó en el modal del correo (assets/ia.js).
        // Solo el administrador (no está en $accionesDeCualquiera). Se crean como
        // cualquier tarea: avisan al responsable y van a su calendario.
        header('Content-Type: application/json; charset=utf-8');
        $finTc = function (bool $ok, string $msg, array $extra = []): never {
            exit(json_encode(['ok' => $ok, 'error' => $ok ? '' : $msg, 'mensaje' => $msg] + $extra, JSON_UNESCAPED_UNICODE));
        };
        if (!class_exists('TareasCorreo')) $finTc(false, 'Falta lib/mail/TareasCorreo.php en el servidor.');
        $pidTc = (int)($_POST['proyecto_id'] ?? 0);
        $pTc = $pidTc > 0 ? $proyectos->buscar($pidTc) : null;
        if (!$pTc) $finTc(false, 'Ese proyecto ya no existe.');
        $listaTc = json_decode((string)($_POST['tareas'] ?? '[]'), true);
        if (!is_array($listaTc) || !$listaTc) $finTc(false, 'Marca al menos una tarea.');
        $validosTc = array_column(TareasCorreo::gente($pTc), 'id');
        $origenTc = mb_substr(trim(strip_tags((string)($_POST['origen'] ?? ''))), 0, 300);
        if (is_file(__DIR__ . '/lib/ai/IA.php')) require_once __DIR__ . '/lib/ai/IA.php';
        $erroresTc = [];
        $listasTc = [];
        foreach (array_slice($listaTc, 0, 30) as $iTc => $tTc) {
            if (!is_array($tTc)) continue;
            $tituloTc = mb_substr(trim(strip_tags((string)($tTc['titulo'] ?? ''))), 0, 150);
            $nTc = $tituloTc !== '' ? '«' . $tituloTc . '»' : 'La tarea ' . ($iTc + 1);
            if ($tituloTc === '') { $erroresTc[] = $nTc . ' no tiene título.'; continue; }
            $respTc = array_values(array_intersect(TareaRepo::asignadosEntrada($tTc['responsables'] ?? []), $validosTc));
            if (!$respTc) { $erroresTc[] = $nTc . ': elige el responsable.'; continue; }
            $fiTc = ProyectoRepo::fecha((string)($tTc['fecha_inicio'] ?? ''));
            $flTc = ProyectoRepo::fecha((string)($tTc['fecha_limite'] ?? ''));
            if ($fiTc !== '' && $flTc !== '' && $flTc < $fiTc) { $erroresTc[] = $nTc . ': la fecha límite va antes del inicio.'; continue; }
            // La descripción llega como texto (con viñetas «- »): se pasa a HTML y se sanea
            $descTc = mb_substr(strip_tags(trim((string)($tTc['descripcion'] ?? ''))), 0, 6000);
            $descTc = class_exists('IA') ? IA::aHtml($descTc) : nl2br(e($descTc));
            if ($origenTc !== '') $descTc .= '<p><em>' . e($origenTc) . '</em></p>';
            $listasTc[] = [
                'ref' => trim((string)($tTc['ref'] ?? '')), 'dep' => trim((string)($tTc['depende_de'] ?? '')),
                'datos' => [
                    'proyecto_id' => $pidTc, 'titulo' => $tituloTc, 'descripcion' => HtmlRico::limpiar($descTc),
                    'prioridad' => Catalogo::prioridadValida((string)($tTc['prioridad'] ?? '')),
                    'fecha_inicio' => $fiTc, 'fecha_limite' => $flTc, 'asignados' => $respTc, 'origen' => 'correo',
                ],
            ];
        }
        if ($erroresTc) $finTc(false, implode(' ', array_slice($erroresTc, 0, 4)));
        if (!$listasTc) $finTc(false, 'Marca al menos una tarea.');
        $idsTc = [];
        $porRefTc = [];
        foreach ($listasTc as $lTc) {
            $tNueva = $tareas->crear($lTc['datos']);
            $idsTc[] = (int)$tNueva['id'];
            if ($lTc['ref'] !== '') $porRefTc[$lTc['ref']] = (int)$tNueva['id'];
        }
        // «Después de» dentro del mismo lote, o de una tarea que ya existía («#id»: la que no se creó por repetida)
        foreach ($listasTc as $kTc => $lTc) {
            $depTc = $porRefTc[$lTc['dep']] ?? (preg_match('/^#(\d+)$/', $lTc['dep'], $mDepTc) ? (int)$mDepTc[1] : 0);
            if ($depTc > 0 && $depTc !== $idsTc[$kTc]) {
                $depsTc = $tareas->dependenciasValidas($idsTc[$kTc], [$depTc], $pidTc);
                if ($depsTc) $tareas->actualizar($idsTc[$kTc], ['dependencias' => $depsTc, 'depende_de' => $depsTc[0]]);
            }
        }
        foreach ($idsTc as $idTc) {
            $tCreadaTc = $tareas->buscar($idTc);
            if (!$tCreadaTc) continue;
            notificarSiAsignada($tCreadaTc, TareaRepo::asignadosDe($tCreadaTc), [], $proyectos, $miembros);
            sincronizarCalendario($tCreadaTc, $proyectos, $miembros, $tareas);
        }
        chequearEntrega($pidTc, $proyectos, $tareas);
        TareasCorreo::anotar((int)(Auth::usuario()['id'] ?? 0), (string)($_POST['mensaje_id'] ?? ''), $pidTc, $idsTc);
        $nTcF = count($idsTc);
        $finTc(true, $nTcF . ' tarea' . ($nTcF === 1 ? '' : 's') . ' creada' . ($nTcF === 1 ? '' : 's') . ' en «' . $pTc['nombre'] . '».',
            ['creadas' => $nTcF, 'url' => 'proyecto.php?id=' . $pidTc]);

    case 'equipo_mover':
        // Organizar equipos (equipos.php): pasa a una o varias personas a otro
        // equipo. Llega por fetch al soltar una tarjeta (ajax=1, responde JSON)
        // o desde un formulario normal. Solo el administrador (no está en
        // $accionesDeCualquiera).
        $ajaxEq    = !empty($_POST['ajax']);
        $volverEq  = volverAqui('equipos.php');
        $equiposEq = Catalogo::equipos();
        $destEq    = (string)($_POST['equipo'] ?? '');
        $finEq = function (bool $ok, string $msg, array $extra = []) use ($ajaxEq, $volverEq): never {
            if ($ajaxEq) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode(['ok' => $ok, 'mensaje' => $msg] + $extra, JSON_UNESCAPED_UNICODE));
            }
            redirigir($volverEq, $msg, $ok ? 'success' : 'error');
        };
        if (!isset($equiposEq[$destEq])) $finEq(false, 'Ese equipo ya no existe: recarga la página.');
        $idsEq = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        if (!$idsEq) $finEq(false, 'Elige a quién mover.');
        // Una persona puede estar en varios equipos:
        //  - 'mover' (lo de siempre): el equipo de donde se arrastró ('desde') pasa a ser el de destino;
        //    sin 'desde', queda solo en el de destino.
        //  - 'sumar': además del que tenía, también en el de destino.
        //  - 'quitar': sale del equipo 'desde' (si le queda otro).
        $modoEq = in_array($_POST['modo'] ?? '', ['sumar', 'quitar'], true) ? (string)$_POST['modo'] : 'mover';
        $desdeEq = (string)($_POST['desde'] ?? '');
        $movidosEq = [];
        foreach ($idsEq as $idEq) {
            $mEq = $miembros->buscar($idEq);
            if (!$mEq) continue;
            $antesEq = MiembroRepo::equiposDe($mEq);
            if ($modoEq === 'sumar') {
                $nuevosEq = in_array($destEq, $antesEq, true) ? $antesEq : array_merge($antesEq, [$destEq]);
            } elseif ($modoEq === 'quitar') {
                $nuevosEq = array_values(array_diff($antesEq, [$desdeEq]));
                if (!$nuevosEq) $finEq(false, $mEq['nombre'] . ' no puede quedarse sin equipo: muévelo a otro en vez de quitarlo.');
            } elseif ($desdeEq !== '' && in_array($desdeEq, $antesEq, true)) {
                $nuevosEq = array_values(array_unique(array_map(fn($k) => $k === $desdeEq ? $destEq : $k, $antesEq)));
            } else {
                $nuevosEq = [$destEq];
            }
            if ($nuevosEq === $antesEq) continue;
            $miembros->actualizar($idEq, ['equipos' => $nuevosEq, 'equipo' => $nuevosEq[0]]);
            $movidosEq[] = ['id' => $idEq, 'nombre' => (string)$mEq['nombre'], 'antes' => $antesEq, 'equipos' => $nuevosEq];
        }
        $nombreDest = $equiposEq[$destEq][0];
        if (!$movidosEq) $finEq(true, $modoEq === 'quitar' ? 'No estaba en ese equipo.' : 'Ya estaba en ' . $nombreDest . '.', ['movidos' => []]);
        $uno = count($movidosEq) === 1 ? $movidosEq[0]['nombre'] : count($movidosEq) . ' personas';
        $msgEq = match ($modoEq) {
            'sumar'  => $uno . (count($movidosEq) === 1 ? ' también está' : ' también están') . ' en ' . $nombreDest . '.',
            'quitar' => $uno . ' ya no ' . (count($movidosEq) === 1 ? 'está' : 'están') . ' en ' . ($equiposEq[$desdeEq][0] ?? 'ese equipo') . '.',
            default  => $uno . (count($movidosEq) === 1 ? ' pasó' : ' pasaron') . ' a ' . $nombreDest . '.',
        };
        $finEq(true, $msgEq, ['movidos' => $movidosEq, 'equipo' => $destEq, 'etiqueta' => $nombreDest, 'modo' => $modoEq]);

    case 'supervisor_proyectos':
        // El admin define qué proyectos ve un supervisor (solo esos, nada más).
        $id = (int)($_POST['id'] ?? 0);
        $m  = $miembros->buscar($id);
        if (!$m) {
            redirigir('equipo.php', 'Colaborador no encontrado.', 'error');
        }
        $existentes = array_map(fn($p) => (int)$p['id'], $proyectos->todos());
        $ids = array_values(array_intersect(
            ProyectoRepo::miembrosEntrada($_POST['proyectos'] ?? []),   // ids únicos y positivos
            $existentes
        ));
        $miembros->actualizar($id, ['proyectos_sup' => $ids]);
        redirigir('equipo.php?e=' . MiembroRepo::equipoDe($m),
            $ids ? ($m['nombre'] . ' verá ' . count($ids) . ' proyecto(s).')
                 : ($m['nombre'] . ' no verá ningún proyecto hasta que elijas alguno.'));

    case 'miembro_acceso_set':
        // Perfiles de una persona. Son VARIOS: lo normal es "administrador y
        // Scrum Master", y antes había que elegir uno — quien administraba el
        // panel no podía figurar como Scrum Master de su propio tablero.
        $m = $miembros->buscar((int)($_POST['id'] ?? 0));
        $volver = volverAqui('equipo.php');
        if (!$m) {
            redirigir($volver, 'Colaborador no encontrado.', 'error');
        }
        // 'accesos[]' es lo que manda; 'acceso' a secas viene de la pantalla
        // vieja y de cualquier enlace guardado.
        $nuevos = isset($_POST['accesos'])
            ? Auth::accesosValidos($_POST['accesos'])
            : [Auth::accesoValido($_POST['acceso'] ?? '')];
        $actuales = MiembroRepo::accesosDe($m);
        sort($nuevos); sort($actuales);
        if ($nuevos === $actuales) {
            redirigir($volver);   // sin cambios
        }
        $eraAdmin = in_array('admin', $actuales, true);
        $sigueAdmin = in_array('admin', $nuevos, true);
        // Al dejar de ser admin: nunca dejar el panel sin administrador, ni
        // quitarse uno mismo el acceso.
        if ($eraAdmin && !$sigueAdmin) {
            $otros = array_filter($miembros->todos(), fn($x) =>
                (int)$x['id'] !== (int)$m['id'] && MiembroRepo::tieneAcceso($x, 'admin'));
            if (!$otros) {
                redirigir($volver, 'No puedes quitar al único administrador del panel.', 'error');
            }
            if ((int)$m['id'] === (int)(Auth::usuario()['id'] ?? 0)) {
                redirigir($volver, 'No puedes quitarte a ti mismo el acceso de administrador.', 'error');
            }
        }
        // Se guardan los dos: 'accesos' con todos y 'acceso' con el de más
        // mando, que es lo que leen las pantallas que enseñan una sola etiqueta.
        $miembros->actualizar((int)$m['id'], [
            'accesos' => $nuevos,
            'acceso'  => MiembroRepo::accesoDominante($nuevos),
        ]);
        $mAct = $miembros->buscar((int)$m['id']) ?? $m;
        if ($nuevos === ['lector']) {
            redirigir($volver, $m['nombre'] . ' vuelve a solo lectura.');
        }
        $falta = empty($m['pass_hash'])
            ? ' Todavía no tiene contraseña: pónsela al editar su ficha o que entre con Google.'
            : '';
        redirigir($volver, $m['nombre'] . ' ahora es ' . MiembroRepo::accesosEnTexto($mAct) . '.' . $falta,
            $falta ? 'info' : 'success');

    case 'miembro_baja':
        // Ya no está: no se borra (su histórico de tareas, observaciones y KPIs se queda con
        // su nombre); deja de entrar al panel y de salir en equipos, selectores y avisos
        $idBj = (int)($_POST['id'] ?? 0);
        $mBj = $miembros->buscar($idBj);
        if (!$mBj) redirigir('equipo.php', 'Esa persona ya no existe.', 'error');
        if ($idBj === (int)(Auth::usuario()['id'] ?? 0)) redirigir('colaborador.php?id=' . $idBj, 'No puedes darte de baja a ti mismo.', 'error');
        if (MiembroRepo::deBaja($mBj)) redirigir('colaborador.php?id=' . $idBj, $mBj['nombre'] . ' ya estaba dado de baja.', 'info');
        $rBj = $miembros->darDeBaja($idBj, (int)(Auth::usuario()['id'] ?? 0), (string)($_POST['motivo'] ?? ''), !empty($_POST['soltar_tareas']));
        $avisosBj = array_filter([
            $rBj['tareas'] ? 'Salió de ' . $rBj['tareas'] . ($rBj['tareas'] === 1 ? ' tarea sin terminar' : ' tareas sin terminar')
                . ($rBj['sin_nadie'] ? '; ' . $rBj['sin_nadie'] . ($rBj['sin_nadie'] === 1 ? ' quedó sin responsable: dásela a otro.' : ' quedaron sin responsable: dáselas a otro.') : ' (las demás personas las siguen llevando).') : '',
            $rBj['po_sm'] ? 'Era PO o Scrum Master de ' . implode(', ', $rBj['po_sm']) . ': cámbialo en el proyecto.' : '',
            $rBj['se_queda'] ? 'Sigue en el equipo de ' . implode(', ', $rBj['se_queda']) . ' porque era el único: agrega a alguien.' : '',
        ]);
        redirigir('equipo.php?e=' . MiembroRepo::equipoDe($mBj), $mBj['nombre'] . ' quedó dado de baja: ya no entra al panel ni sale en las listas, y su histórico se queda con su nombre.'
            . ($avisosBj ? ' ' . implode(' ', $avisosBj) : ''), ($rBj['po_sm'] || $rBj['se_queda']) ? 'warning' : 'success');

    case 'miembro_reincorporar':
        $idBj = (int)($_POST['id'] ?? 0);
        $mBj = $miembros->buscar($idBj);
        $rBj = $miembros->reincorporar($idBj);
        if (!$rBj['ok']) redirigir('colaborador.php?id=' . $idBj, $rBj['error'], 'error');
        redirigir('colaborador.php?id=' . $idBj, ($mBj['nombre'] ?? 'La persona') . ' volvió al equipo: ya puede entrar al panel'
            . ($rBj['proyectos'] ? ', regresó a ' . $rBj['proyectos'] . ($rBj['proyectos'] === 1 ? ' proyecto' : ' proyectos') : '')
            . ($rBj['tareas'] ? ' y recuperó ' . $rBj['tareas'] . ($rBj['tareas'] === 1 ? ' tarea abierta' : ' tareas abiertas') : '') . '.');

    case 'miembro_eliminar':
        $id = (int)($_POST['id'] ?? 0);
        $m = $miembros->buscar($id);
        $miembros->eliminar($id);
        redirigir('equipo.php', ($m['nombre'] ?? 'Colaborador') . ' fue retirado del equipo.');

    /* ---------- Ajustes (parametrizacion) ---------- */

    case 'navidad_conf':
        // Temporada navideña (Ajustes → Identidad): se enciende con sus fechas y solo se ve entre ellas
        $nvFecha = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? '')) && strtotime((string)$_POST[$k]) ? (string)$_POST[$k] : '';
        $nvIni = $nvFecha('inicio');
        $nvFin = $nvFecha('fin');
        if ($nvIni === '' || $nvFin === '') redirigir('ajustes.php', 'Pon las dos fechas de la temporada navideña.', 'error');
        if ($nvFin < $nvIni) redirigir('ajustes.php', 'La temporada navideña termina antes de empezar: revisa las fechas.', 'error');
        $nvActiva = !empty($_POST['activa']);
        // Es del catálogo de temporadas: encender la Navidad apaga el Año nuevo
        $nvOtra = $nvActiva ? ['anio_nuevo' => ['activa' => false] + (array)(Config::get('anio_nuevo') ?? [])] : [];
        Config::guardar(['navidad' => ['activa' => $nvActiva, 'inicio' => $nvIni, 'fin' => $nvFin, 'copos' => !empty($_POST['copos']), 'santa' => !empty($_POST['santa'])]] + $nvOtra);
        $nvFmt = fn(string $f) => (int)date('j', strtotime($f)) . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', strtotime($f)) - 1];
        $nvHoy = date('Y-m-d');
        redirigir('ajustes.php', !$nvActiva
            ? 'Temporada navideña apagada: el panel luce como siempre.'
            : ($nvIni <= $nvHoy && $nvHoy <= $nvFin
                ? 'Temporada navideña encendida: ya se ve en todo el panel, hasta el ' . $nvFmt($nvFin) . '.'
                : 'Temporada navideña encendida: se verá del ' . $nvFmt($nvIni) . ' al ' . $nvFmt($nvFin) . '.'));

    case 'anionuevo_conf':
        // Año nuevo / año viejo (Ajustes → Identidad): como la Navidad, con sus fechas; encenderlo apaga la Navidad
        $anFecha = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? '')) && strtotime((string)$_POST[$k]) ? (string)$_POST[$k] : '';
        $anIni = $anFecha('inicio');
        $anFin = $anFecha('fin');
        if ($anIni === '' || $anFin === '') redirigir('ajustes.php', 'Pon las dos fechas del Año nuevo.', 'error');
        if ($anFin < $anIni) redirigir('ajustes.php', 'El Año nuevo termina antes de empezar: revisa las fechas.', 'error');
        $anActiva = !empty($_POST['activa']);
        $anOtra = $anActiva ? ['navidad' => ['activa' => false] + (array)(Config::get('navidad') ?? [])] : [];
        Config::guardar(['anio_nuevo' => ['activa' => $anActiva, 'inicio' => $anIni, 'fin' => $anFin, 'fuegos' => !empty($_POST['fuegos']),
            'monigote' => !empty($_POST['monigote']), 'cabala' => !empty($_POST['cabala']), 'pirotecnia' => !empty($_POST['pirotecnia']),
            'herr_libres' => !empty($_POST['herr_libres']), 'claude' => !empty($_POST['claude']),
            'vida_claude' => max(100, min(1000000, (int)($_POST['vida_claude'] ?? 10000))), 'vida' => max(100, min(1000000, (int)($_POST['vida'] ?? 40000)))]] + $anOtra);
        $anFmt = fn(string $f) => (int)date('j', strtotime($f)) . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', strtotime($f)) - 1];
        $anHoy = date('Y-m-d');
        redirigir('ajustes.php', !$anActiva
            ? 'Año nuevo apagado: el panel luce como siempre.'
            : ($anIni <= $anHoy && $anHoy <= $anFin
                ? 'Año nuevo encendido: ya se ve en todo el panel, hasta el ' . $anFmt($anFin) . '.'
                : 'Año nuevo encendido: se verá del ' . $anFmt($anIni) . ' al ' . $anFmt($anFin) . '.')
            . ($anOtra ? ' La Navidad quedó apagada.' : ''));

    case 'anioviejo_golpes':
        // El año viejo es uno solo para todos (assets/anionuevo/monigote3d.js): cada quien
        // suma sus golpes y recibe la tabla de quién le ha pegado más, y quién le está pegando ahora.
        header('Content-Type: application/json; charset=utf-8');
        $avT = UI::anioNuevo();
        if (!$avT['vigente'] || !$avT['monigote']) exit('{"ok":false}');
        $avYo = (int)(Auth::usuario()['id'] ?? 0);
        $avAnio = (int)$avT['anio'] - 1;
        $avStore = new JsonStore('anio_viejo_golpes');
        $avAhora = microtime(true);
        $avMio = null;
        foreach ($avStore->where('anio', $avAnio) as $avR) {
            if ((int)($avR['uid'] ?? 0) === $avYo) { $avMio = $avR; break; }
        }
        // Con qué se le pega: el puño siempre; lo demás, para todos (Ajustes → Año nuevo) o
        // con las tareas que terminaste en los últimos 7 días (se cuentan una vez por minuto)
        $avLibres = !empty($avT['herr_libres']);
        $avHerr = [
            'puno'     => ['nombre' => 'Puño',     'dano' => 1,  'tareas' => 0],
            'palo'     => ['nombre' => 'Palo',     'dano' => 3,  'tareas' => 1],
            'fierro'   => ['nombre' => 'Fierro',   'dano' => 6,  'tareas' => 5],
            'laptop'   => ['nombre' => 'Laptop',   'dano' => 12, 'tareas' => 10],
            'camareta' => ['nombre' => 'Camareta', 'dano' => 30, 'tareas' => 20],
        ];
        $avCache = $avLibres ? ['n' => 0] : ($_SESSION['av_tareas'] ?? null);
        if (!$avLibres && (!is_array($avCache) || (int)($avCache['uid'] ?? 0) !== $avYo || time() - (int)($avCache['t'] ?? 0) > 60)) {
            $avFinales = class_exists('Catalogo') ? Catalogo::estadosFinales() : ['hecho'];
            $avHace7 = date('Y-m-d', time() - 7 * 86400);
            $avHechas = 0;
            foreach ($tareas->todas() as $avTa) {
                if (!in_array($avTa['estado'] ?? '', $avFinales, true)) continue;
                if (substr((string)($avTa['completada_en'] ?? ''), 0, 10) < $avHace7) continue;
                if (TareaRepo::tieneAsignado($avTa, $avYo)) $avHechas++;
            }
            $avCache = ['uid' => $avYo, 't' => time(), 'n' => $avHechas];
            $_SESSION['av_tareas'] = $avCache;
        }
        $avTareas = (int)$avCache['n'];
        // Lo que llega: {"palo":3,"puno":2} al año viejo (h) y a la mascota de Claude Code (hc);
        // «golpes» (solo puño, al año viejo) es de la versión anterior
        $avConClaude = !empty($avT['claude']);
        $avPide = [];
        foreach (['viejo' => 'h', 'claude' => 'hc'] as $avB => $avCampo) {
            if ($avB === 'claude' && !$avConClaude) continue;
            $avJ = json_decode((string)($_POST[$avCampo] ?? ''), true);
            if (is_array($avJ)) foreach ($avJ as $avK => $avV) if (isset($avHerr[$avK])) $avPide[] = [$avB, $avK, max(0, (int)$avV)];
        }
        if (!isset($_POST['h']) && !isset($_POST['hc']) && isset($_POST['golpes'])) $avPide[] = ['viejo', 'puno', max(0, (int)$_POST['golpes'])];
        // Lo bloqueado cuenta como puño; hasta 40 golpes por envío (entre los dos)
        $avUsa = ['viejo' => [], 'claude' => []];
        $avN = 0;
        foreach ($avPide as [$avB, $avK, $avV]) {
            $avK = $avLibres || $avTareas >= $avHerr[$avK]['tareas'] ? $avK : 'puno';
            $avV = min($avV, 40 - $avN);
            if ($avV <= 0) continue;
            $avUsa[$avB][$avK] = ($avUsa[$avB][$avK] ?? 0) + $avV;
            $avN += $avV;
        }
        // Nadie pega más de unos 12 golpes ni quita más de unos 25 de vida por segundo: un autoclic no gana la tabla
        $avSeg = $avMio ? $avAhora - (float)($avMio['ts'] ?? 0) : 99;
        if ($avN > 0 && $avMio) {
            $avTope = max(1, (int)ceil($avSeg * 12));
            if ($avN > $avTope) {
                foreach ($avUsa as $avB => $avL) foreach ($avL as $avK => $avV) { $avQ = min($avV, $avTope); $avUsa[$avB][$avK] = $avQ; $avTope -= $avQ; }
                foreach ($avUsa as $avB => $avL) $avUsa[$avB] = array_filter($avL);
                $avN = array_sum($avUsa['viejo']) + array_sum($avUsa['claude']);
            }
        }
        $avDB = ['viejo' => 0, 'claude' => 0];
        foreach ($avUsa as $avB => $avL) foreach ($avL as $avK => $avV) $avDB[$avB] += $avV * $avHerr[$avK]['dano'];
        $avD = $avDB['viejo'] + $avDB['claude'];
        if ($avMio && $avD > 0) {
            $avTopeD = max(30, (int)ceil($avSeg * 25));
            if ($avD > $avTopeD) { $avDB['viejo'] = (int)floor($avDB['viejo'] * $avTopeD / $avD); $avDB['claude'] = $avTopeD - $avDB['viejo']; $avD = $avTopeD; }
        }
        if ($avN > 0) {
            // El que más quitó en este envío: con eso lo ven los demás («le dio con el fierro»)
            $avFuerte = 'puno';
            $avUsos = (array)($avMio['usos'] ?? []);
            foreach ($avUsa as $avL) foreach ($avL as $avK => $avV) {
                if ($avHerr[$avK]['dano'] > $avHerr[$avFuerte]['dano']) $avFuerte = $avK;
                $avUsos[$avK] = (int)($avUsos[$avK] ?? 0) + $avV;
            }
            $avDatos = ['golpes' => (int)($avMio['golpes'] ?? 0) + array_sum($avUsa['viejo']),
                        'dano' => (int)($avMio['dano'] ?? $avMio['golpes'] ?? 0) + $avDB['viejo'],
                        'claude_golpes' => (int)($avMio['claude_golpes'] ?? 0) + array_sum($avUsa['claude']),
                        'claude_dano' => (int)($avMio['claude_dano'] ?? 0) + $avDB['claude'],
                        'usos' => $avUsos, 'ts' => $avAhora, 'ultimo_n' => $avN, 'ultimo_d' => $avD, 'ultimo_c' => $avDB['claude'], 'ultimo_h' => $avFuerte, 'ultimo' => date('Y-m-d H:i:s')];
            if ($avMio) $avStore->update((int)$avMio['id'], $avDatos);
            else $avStore->insert(['anio' => $avAnio, 'uid' => $avYo] + $avDatos);
        }
        // Nombre y primer apellido (o los dos primeros nombres si no hay más)
        $avGente = $miembros->mapa();
        $avNombre = function (int $id) use ($avGente): string {
            $p = preg_split('/\s+/u', trim((string)($avGente[$id]['nombre'] ?? ''))) ?: [];
            $p = array_values(array_filter($p, fn($x) => $x !== ''));
            if (!$p) return 'Alguien';
            return count($p) >= 4 ? $p[0] . ' ' . $p[2] : implode(' ', array_slice($p, 0, 2));
        };
        // La tabla va por vida quitada entre los dos (los golpes de antes de las herramientas valen 1 cada uno)
        $avDanoDe = fn(array $r): int => (int)($r['dano'] ?? $r['golpes'] ?? 0);
        $avDanoC = fn(array $r): int => (int)($r['claude_dano'] ?? 0);
        $avGolpesDe = fn(array $r): int => (int)($r['golpes'] ?? 0) + (int)($r['claude_golpes'] ?? 0);
        $avTodos = array_values(array_filter($avStore->where('anio', $avAnio), fn($r) => $avGolpesDe($r) > 0));
        usort($avTodos, fn($a, $b) => (($avDanoDe($b) + $avDanoC($b)) <=> ($avDanoDe($a) + $avDanoC($a))) ?: ((float)$a['ts'] <=> (float)$b['ts']));
        $avTabla = [];
        $avPuesto = 0;
        $avMios = 0;
        $avMiDano = 0;
        $avTotal = 0;
        $avTotalC = 0;
        $avGolpes = 0;
        foreach ($avTodos as $i => $avR) {
            $avTotal += $avDanoDe($avR);
            $avTotalC += $avDanoC($avR);
            $avGolpes += $avGolpesDe($avR);
            $esYo = (int)$avR['uid'] === $avYo;
            if ($esYo) { $avPuesto = $i + 1; $avMios = $avGolpesDe($avR); $avMiDano = $avDanoDe($avR) + $avDanoC($avR); }
            if ($i < 10 || $esYo) $avTabla[] = ['p' => $i + 1, 'n' => $avNombre((int)$avR['uid']), 'g' => $avGolpesDe($avR), 'd' => $avDanoDe($avR) + $avDanoC($avR), 'yo' => $esYo];
        }
        // Los que le están pegando ahora mismo (para que se mueva en la pantalla de los demás)
        $avAhoraMismo = [];
        foreach ($avTodos as $avR) {
            if ((int)$avR['uid'] === $avYo || $avAhora - (float)($avR['ts'] ?? 0) > 7) continue;
            $avAhoraMismo[] = ['k' => (int)$avR['uid'] . '-' . round((float)$avR['ts'], 3), 'n' => $avNombre((int)$avR['uid']),
                'g' => (int)($avR['ultimo_n'] ?? 1), 'd' => (int)($avR['ultimo_d'] ?? $avR['ultimo_n'] ?? 1), 'c' => (int)($avR['ultimo_c'] ?? 0), 'h' => (string)($avR['ultimo_h'] ?? 'puno')];
        }
        $avLista = [];
        foreach ($avHerr as $avK => $avH) $avLista[] = ['id' => $avK, 'nombre' => $avH['nombre'], 'dano' => $avH['dano'], 'tareas' => $avH['tareas'], 'libre' => $avLibres || $avTareas >= $avH['tareas']];
        echo json_encode(['ok' => true, 'vida' => (int)$avT['vida'], 'libres' => $avLibres, 'total' => $avTotal,
            'claude' => $avConClaude, 'vidaClaude' => (int)$avT['vida_claude'], 'totalClaude' => $avTotalC, 'golpes' => $avGolpes, 'personas' => count($avTodos),
            'yo' => ['golpes' => $avMios, 'dano' => $avMiDano, 'puesto' => $avPuesto, 'tareas' => $avTareas],
            'herramientas' => $avLista, 'tabla' => $avTabla, 'recientes' => array_slice($avAhoraMismo, 0, 6)], JSON_UNESCAPED_UNICODE);
        exit;

    case 'config_guardar':
        $def = Config::defaults();
        $prev = Config::all();
        // Los secretos no se imprimen en el HTML: si el campo llega vacio,
        // se conserva el que ya estaba guardado.
        $secreto = function (?string $nuevo, $anterior): string {
            $nuevo = trim((string)$nuevo);
            return $nuevo !== '' ? $nuevo : (string)($anterior ?? '');
        };
        $hex = fn(string $v, string $fallback) =>
            preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : $fallback;
        // Ícono válido: una clase fa-* o uno del design system (iconos/*/<nombre>.svg).
        // Antes solo valía fa-*, y al guardar los del sistema se volvían el genérico.
        $fa = fn(string $v, string $fallback) =>
            preg_match('/^fa-[a-z0-9-]+$/', trim($v)) || (preg_match('/^[A-Za-z0-9_-]{1,60}$/', trim($v)) && UI::hayIcono(trim($v)))
                ? trim($v) : $fallback;

        // Clave interna a partir de la etiqueta (para entradas nuevas)
        $slug = function (string $label): string {
            $s = strtolower(trim($label));
            $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u']);
            $s = preg_replace('/[^a-z0-9]+/', '-', $s);
            return trim($s, '-') ?: uniqid('item');
        };

        /** Lee un catalogo de filas del POST: [['key','icono','label','color'?,'final'?], ...] */
        $leerCatalogo = function (string $campo, string $iconoDef, bool $conColor, bool $conFinal) use ($hex, $fa, $slug): array {
            $out = [];
            foreach ((array)($_POST[$campo] ?? []) as $fila) {
                if (!is_array($fila)) continue;
                $label = trim($fila['label'] ?? '');
                if ($label === '') continue;
                $key = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($fila['key'] ?? '')));
                if ($key === '') $key = $slug($label);
                while (isset($out[$key])) $key .= '-2';
                $item = ['label' => $label, 'icono' => $fa($fila['icono'] ?? '', $iconoDef)];
                if ($conColor) $item['color'] = $hex($fila['color'] ?? '', '#2B76F7');
                if ($conFinal) $item['final'] = !empty($fila['final']);
                $out[$key] = $item;
            }
            return $out;
        };

        $estados = $leerCatalogo('et', 'fa-circle-dot', true, true) ?: $def['estados_tarea'];
        // Siempre debe existir al menos un estado "final" para calcular el avance
        if (!array_filter($estados, fn($v) => !empty($v['final']))) {
            $estados[array_key_last($estados)]['final'] = true;
        }
        $prioridades     = $leerCatalogo('pr', 'fa-equals', true, false) ?: $def['prioridades'];
        $estadosProyecto = $leerCatalogo('ep', 'fa-flag', false, false) ?: $def['estados_proyecto'];
        $equiposCat      = $leerCatalogo('eqs', 'fa-users', false, false) ?: $def['equipos'];

        $lineas = fn(string $texto) => array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $texto))));
        $iconos = array_values(array_filter($lineas($_POST['iconos'] ?? ''), fn($i) => preg_match('/^fa-[a-z0-9-]+$/', $i)));

        $zoomPost = (array)($_POST['zoom'] ?? []);
        $zoom = [
            'activo'        => !empty($zoomPost['activo']),
            'account_id'    => trim($zoomPost['account_id'] ?? ''),
            'client_id'     => trim($zoomPost['client_id'] ?? ''),
            'client_secret' => $secreto($zoomPost['client_secret'] ?? '', $prev['zoom']['client_secret'] ?? ''),
            'zona'          => trim($zoomPost['zona'] ?? '') ?: 'America/Guayaquil',
            // La principal también tiene nombre y, si no es el dueño de la app, el correo de su anfitrión
            'nombre'        => mb_substr(trim((string)($zoomPost['nombre'] ?? '')), 0, 40),
            'usuario'       => mb_substr(trim((string)($zoomPost['usuario'] ?? '')), 0, 120),
            'cuentas'       => [],
        ];
        // Las otras licencias de Zoom. Su id no cambia (las reuniones lo guardan);
        // un secreto vacío deja el que ya estaba
        $zoomPrevCuentas = [];
        foreach ((array)($prev['zoom']['cuentas'] ?? []) as $zx) if (is_array($zx) && !empty($zx['id'])) $zoomPrevCuentas[(string)$zx['id']] = $zx;
        foreach ((array)($zoomPost['cuentas'] ?? []) as $zx) {
            if (!is_array($zx) || !empty($zx['quitar'])) continue;
            $zNombre = mb_substr(trim((string)($zx['nombre'] ?? '')), 0, 40);
            $zUsuario = mb_substr(trim((string)($zx['usuario'] ?? '')), 0, 120);
            if ($zNombre === '' && $zUsuario === '') continue;
            $zId = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($zx['id'] ?? '')));
            if ($zId === '' || $zId === Zoom::PRINCIPAL) $zId = 'z' . substr(bin2hex(random_bytes(4)), 0, 6);
            $zoom['cuentas'][] = [
                'id'            => $zId,
                'nombre'        => $zNombre,
                'usuario'       => $zUsuario,
                'activa'        => !empty($zx['activa']),
                'propias'       => !empty($zx['propias']),
                'account_id'    => trim((string)($zx['account_id'] ?? '')),
                'client_id'     => trim((string)($zx['client_id'] ?? '')),
                'client_secret' => $secreto((string)($zx['client_secret'] ?? ''), $zoomPrevCuentas[$zId]['client_secret'] ?? ''),
            ];
        }

        $reuPost = (array)($_POST['reuniones'] ?? []);
        $reunionesCfg = [
            'plataforma'      => ($reuPost['plataforma'] ?? '') === 'meet' ? 'meet' : 'zoom',
            'permitir_elegir' => !empty($reuPost['permitir_elegir']),
            'duracion'        => isset(Reuniones::duraciones()[(int)($reuPost['duracion'] ?? 0)])
                                    ? (int)$reuPost['duracion'] : $def['reuniones']['duracion'],
            'zona'            => trim($reuPost['zona'] ?? ''),
            'agendar'         => !empty($reuPost['agendar']),
        ];

        // Deploys: a quien deja el administrador pulsar "cambios subidos" y
        // quien ve el modulo. Los ids se validan contra el equipo real.
        $depPost = (array)($_POST['deploys'] ?? []);
        $idsEquipo = array_map(fn($m) => (int)$m['id'], $miembros->todos());
        $idsValidos = fn($v) => array_values(array_intersect(
            array_values(array_unique(array_map('intval', (array)$v))), $idsEquipo
        ));
        $idsProy = array_map(fn($p) => (int)$p['id'], $proyectos->todos());
        $clavesEq = array_keys(Catalogo::equipos());
        $deploysCfg = [
            'activo'     => !empty($depPost['activo']),
            'entorno'    => trim($depPost['entorno'] ?? '') ?: $def['deploys']['entorno'],
            'url'        => preg_match('#^https?://\S+$#i', $uDep = trim((string)($depPost['url'] ?? ''))) ? $uDep : '',
            'encargados' => $idsValidos($depPost['encargados'] ?? []),
            'visores'    => $idsValidos($depPost['visores'] ?? []),
            'ver_po'     => !empty($depPost['ver_po']),
            'proyectos'  => array_values(array_intersect(
                array_values(array_unique(array_map('intval', (array)($depPost['proyectos'] ?? [])))), $idsProy
            )),
            'equipos'    => array_values(array_intersect(
                array_values(array_unique(array_map('strval', (array)($depPost['equipos'] ?? [])))), $clavesEq
            )),
            // Alias por proyecto. Se guarda solo el de los proyectos que
            // existen: si se borra un proyecto, su alias no se queda de okupa
            // en la config para siempre.
            'alias'      => array_intersect_key(
                aliasDeploys($depPost['alias'] ?? []), array_flip($idsProy)
            ),
            // Horario de subidas (lib/deploys/Cronograma.php): hora límite general, días, hora propia por
            // proyecto (vacía = la general), deploys de GitLab y aviso previo
            'cronograma' => (function () use ($depPost, $idsProy) {
                $cr = (array)($depPost['cronograma'] ?? []);
                $hora = trim((string)($cr['hora'] ?? ''));
                $horas = [];
                foreach ((array)($cr['horas'] ?? []) as $pidH => $h) {
                    $h = trim((string)$h);
                    if ($h !== '' && $h !== $hora && in_array((int)$pidH, $idsProy, true)) $horas[(int)$pidH] = $h;
                }
                $correosCr = array_intersect_key((array)($cr['correos'] ?? []), array_flip($idsProy));
                return cronogramaDeploys([
                    'activo' => !empty($cr['activo']), 'hora' => $hora, 'dias' => (array)($cr['dias'] ?? []),
                    'horas' => $horas, 'gitlab' => !empty($cr['gitlab']), 'aviso' => (int)($cr['aviso'] ?? 30), 'correos' => $correosCr,
                ]);
            })(),
        ];

        $correoPost = (array)($_POST['correo'] ?? []);
        $correo = [
            'activo'    => !empty($correoPost['activo']),
            'modo'      => in_array($correoPost['modo'] ?? '', ['smtp', 'gmail_api'], true) ? $correoPost['modo'] : 'smtp',
            'host'      => trim($correoPost['host'] ?? '') ?: $def['correo']['host'],
            'puerto'    => (int)($correoPost['puerto'] ?? 0) ?: $def['correo']['puerto'],
            'usuario'   => trim($correoPost['usuario'] ?? ''),
            'clave'     => $secreto($correoPost['clave'] ?? '', $prev['correo']['clave'] ?? ''),
            'remitente' => trim($correoPost['remitente'] ?? '') ?: $def['correo']['remitente'],
            'url_panel' => trim($correoPost['url_panel'] ?? ''),
            'client_id'     => trim($correoPost['client_id'] ?? ''),
            'client_secret' => $secreto($correoPost['client_secret'] ?? '', $prev['correo']['client_secret'] ?? ''),
            'refresh_token' => $secreto($correoPost['refresh_token'] ?? '', $prev['correo']['refresh_token'] ?? ''),
            'avisar_asignacion'   => !empty($correoPost['avisar_asignacion']),
            'avisar_proyecto'     => !empty($correoPost['avisar_proyecto']),
            'avisar_intercambio'  => !empty($correoPost['avisar_intercambio']),
            'avisar_recordatorio' => !empty($correoPost['avisar_recordatorio']),
            'dias_recordatorio'   => max(0, min(30, (int)($correoPost['dias_recordatorio'] ?? 3))),
            'avisar_completado'   => !empty($correoPost['avisar_completado']),
            'admin_email'         => filter_var(trim($correoPost['admin_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '',
            // Otros correos que también reciben los avisos de completado/terminado.
            // Se aceptan separados por coma, punto y coma o salto de línea; se
            // guardan solo los válidos, sin repetir, unidos por ", ".
            'correos_aviso'       => implode(', ', array_values(array_unique(array_filter(
                array_map(
                    fn($e) => filter_var(trim($e), FILTER_VALIDATE_EMAIL) ?: '',
                    preg_split('/[\s,;]+/', (string)($correoPost['correos_aviso'] ?? ''))
                ),
                fn($e) => $e !== ''
            )))),
        ];

        // Roles: filas del catalogo (rl[]) o, por compatibilidad, textarea 'roles'
        $roles = array_values(array_filter(array_map('trim', (array)($_POST['rl'] ?? []))));
        if (!$roles) {
            $roles = $lineas($_POST['roles'] ?? '');
        }

        // Logo del panel: sube uno nuevo, quítalo (vuelve al de siempre) o
        // conserva el que había si no tocaron el campo.
        $logoPrev = (string)($prev['logo'] ?? '');
        if (!empty($_POST['logo_quitar'])) {
            $logo = '';
        } else {
            $subido = guardarFoto('logo', 'marca_', 'imagen del logo');
            $logo = $subido !== '' ? $subido : $logoPrev;
        }

        // WhatsApp: el token, como los demás secretos, se conserva si el campo llega vacío
        $waPost = (array)($_POST['whatsapp'] ?? []);
        $waUrl  = rtrim(trim((string)($waPost['url'] ?? '')), '/');
        if ($waUrl !== '' && !preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$#i', $waUrl)) {
            $waUrl = (string)($prev['whatsapp']['url'] ?? '');
        }
        $waCfg = [
            'activo'       => !empty($waPost['activo']),
            'url'          => $waUrl,
            'token'        => $secreto($waPost['token'] ?? '', $prev['whatsapp']['token'] ?? ''),
            'recordar_min' => in_array((int)($waPost['recordar_min'] ?? 15), [0, 10, 15, 30, 60], true) ? (int)($waPost['recordar_min'] ?? 15) : 15,
        ];

        Config::guardar([
            'titulo'           => trim($_POST['titulo'] ?? '') ?: $def['titulo'],
            'subtitulo'        => trim($_POST['subtitulo'] ?? '') ?: $def['subtitulo'],
            'logo'             => $logo,
            'github_token'     => $secreto($_POST['github_token'] ?? '', $prev['github_token'] ?? ''),
            'gitlab_token'     => $secreto($_POST['gitlab_token'] ?? '', $prev['gitlab_token'] ?? ''),
            'gitlab_host'      => trim($_POST['gitlab_host'] ?? ''),
            'google_login'     => [
                'activo'              => !empty($_POST['google_login']['activo']),
                'vincular_por_nombre' => !empty($_POST['google_login']['vincular_por_nombre']),
                'calendario'          => !empty($_POST['google_login']['calendario']),
                'client_id'     => trim($_POST['google_login']['client_id'] ?? ''),
                'client_secret' => $secreto($_POST['google_login']['client_secret'] ?? '', $prev['google_login']['client_secret'] ?? ''),
            ],
            'registro'         => [
                'abierto'  => !empty($_POST['registro']['abierto']),
                // Solo dominios con forma de dominio; lo demás se descarta
                'dominios' => implode(', ', array_filter(
                    array_map(fn($d) => strtolower(ltrim(trim($d), '@')), preg_split('/[\s,;]+/', (string)($_POST['registro']['dominios'] ?? ''))),
                    fn($d) => $d !== '' && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d)
                )),
                'avisar'   => !empty($_POST['registro']['avisar']),
            ],
            'color_secundario' => $hex($_POST['color_secundario'] ?? '', $def['color_secundario']),
            'color_acento'     => $hex($_POST['color_acento'] ?? '', $def['color_acento']),
            'estados_tarea'    => $estados,
            'prioridades'      => $prioridades,
            'estados_proyecto' => $estadosProyecto,
            'equipos'          => $equiposCat,
            'iconos'           => $iconos ?: $def['iconos'],
            'roles'            => $roles ?: $def['roles'],
            'correo'           => $correo,
            'zoom'             => $zoom,
            'reuniones'        => $reunionesCfg,
            'deploys'          => $deploysCfg,
            'whatsapp'         => $waCfg,
        ]);

        // Remapear datos existentes: si se elimino un estado/prioridad en uso,
        // las tareas y proyectos afectados pasan a la primera opcion del catalogo.
        $ek = array_keys($estados);
        $pk = array_keys($prioridades);
        $epk = array_keys($estadosProyecto);
        $storeTareas = new JsonStore('tareas');
        foreach ($storeTareas->all() as $t) {
            $cambios = [];
            if (!in_array($t['estado'] ?? '', $ek, true))    $cambios['estado'] = $ek[0];
            if (!in_array($t['prioridad'] ?? '', $pk, true)) $cambios['prioridad'] = $pk[0];
            if ($cambios) $storeTareas->update((int)$t['id'], $cambios);
        }
        $storeProyectos = new JsonStore('proyectos');
        foreach ($storeProyectos->all() as $p) {
            if (!in_array($p['estado'] ?? '', $epk, true)) {
                $storeProyectos->update((int)$p['id'], ['estado' => $epk[0]]);
            }
        }
        $eqk = array_keys($equiposCat);
        $storeMiembros = new JsonStore('miembros');
        foreach ($storeMiembros->all() as $m) {
            $eqsM = array_values(array_filter((array)($m['equipos'] ?? [$m['equipo'] ?? '']), fn($k) => in_array($k, $eqk, true))) ?: [$eqk[0]];
            if (!in_array($m['equipo'] ?? '', $eqk, true) || $eqsM !== (array)($m['equipos'] ?? [])) {
                $storeMiembros->update((int)$m['id'], ['equipo' => in_array($m['equipo'] ?? '', $eqsM, true) ? $m['equipo'] : $eqsM[0], 'equipos' => $eqsM]);
            }
        }
        redirigir('ajustes.php', 'Ajustes guardados. ¡El panel ya usa tu configuración!');

    case 'config_reset':
        Config::restaurar();
        redirigir('ajustes.php', 'Ajustes restaurados a los valores por defecto.');

    case 'correo_prueba':
        $para = filter_var(trim($_POST['para'] ?? ''), FILTER_VALIDATE_EMAIL);
        if (!$para) {
            redirigir('ajustes.php', 'Escribe un correo de destino válido para la prueba.', 'error');
        }
        if (!Mailer::listo()) {
            // Decir QUÉ falta: "revisa la configuración" no ayuda a nadie.
            $cCorreo = Mailer::config();
            $falta = match (true) {
                empty($cCorreo['activo']) => 'marca «Activar envío de correos»',
                ($cCorreo['modo'] ?? '') === 'gmail_api' && trim($cCorreo['refresh_token'] ?? '') === ''
                    => 'falta conectar la cuenta de envío con Google (el botón está aquí abajo, en «API de Gmail»)',
                ($cCorreo['modo'] ?? '') === 'gmail_api'
                    => 'faltan el Client ID y el Client Secret de Google Cloud',
                trim($cCorreo['usuario'] ?? '') === '' => 'falta el correo remitente',
                default => 'falta la contraseña de aplicación del SMTP',
            };
            redirigir('ajustes.php', 'Todavía no se puede enviar: ' . $falta . '.', 'error');
        }
        $marcaCorreo = Config::get('titulo');
        $r = Mailer::enviarDirecto($para, 'Prueba de correo — ' . $marcaCorreo,
            '<p style="font-family:Arial;font-size:15px;">¡Funciona! El panel ' . e($marcaCorreo) . ' ya puede enviar notificaciones por correo.</p>');
        if ($r === true) {
            redirigir('ajustes.php', 'Correo de prueba enviado a ' . $para . '. ¡Revisa la bandeja!');
        }
        redirigir('ajustes.php', 'El envío falló: ' . $r, 'error');

    /* ---------- Panorama: todo el panel en un JSON ---------- */

    case 'panorama_json':
        // Todo el trabajo del panel en un archivo, ordenado POR PROYECTO: cada
        // uno con sus tareas, sus observaciones y sus subidas al servidor de
        // pruebas, más los requerimientos sueltos. Nace de tener que armar ese
        // contexto a mano —proyecto por proyecto— cada vez que hay que contar
        // en qué anda el equipo o pasárselo entero a Claude.
        //
        // NO lleva personas: ni responsables, ni quién escribió cada
        // observación, ni el equipo. Es un corte de QUÉ hay y en qué estado,
        // no de quién hace qué; así además el archivo no reparte los correos
        // del equipo por ahí.
        //
        // Solo para el administrador: no está en las listas de acciones
        // abiertas, así que actions.php ya exigió admin más arriba.
        $obsRepoPan  = new ObservacionRepo();
        $depRepoPan  = new DeployRepo();
        $reqRepoPan  = new RequerimientoRepo();
        $instRepoPan = new InstitucionRepo();

        $estCatPan  = Catalogo::estadosTarea();
        $priCatPan  = Catalogo::prioridades();
        $finalesPan = Catalogo::estadosFinales();
        $etiqueta   = fn(array $cat, string $k) => $cat[$k][0] ?? $k;
        $nomInst    = array_map(fn($i) => (string)$i['nombre'], $instRepoPan->mapa());

        // Todas las tareas indexadas: hace falta para nombrar una dependencia
        // que apunta a otro proyecto, que es el caso que de verdad importa.
        $tareaPorId = [];
        foreach ($tareas->todas() as $t) { $tareaPorId[(int)$t['id']] = $t; }
        $proyNombre = [];
        foreach ($proyectos->todos() as $p) { $proyNombre[(int)$p['id']] = (string)$p['nombre']; }

        $refTarea = function (int $id) use ($tareaPorId, $proyNombre) {
            $t = $tareaPorId[$id] ?? null;
            if (!$t) return '';
            return '#' . $id . ' · ' . ($t['titulo'] ?? '')
                 . ' (' . ($proyNombre[(int)$t['proyecto_id']] ?? '') . ')';
        };

        $fmtTareaPan = function (array $t) use ($estCatPan, $priCatPan, $etiqueta, $refTarea, $tareaPorId) {
            $propio   = (int)($t['proyecto_id'] ?? 0);
            $deps     = [];
            $externas = 0;
            foreach (TareaRepo::dependenciasDe($t) as $d) {
                $ref = $refTarea((int)$d);
                if ($ref === '') continue;
                $deps[] = $ref;
                $otra = $tareaPorId[(int)$d] ?? null;
                if ($otra && (int)$otra['proyecto_id'] !== $propio) $externas++;
            }
            return [
                'id'            => (int)$t['id'],
                'ref'           => '#' . (int)$t['id'],
                'titulo'        => (string)($t['titulo'] ?? ''),
                'descripcion'   => (string)($t['descripcion'] ?? ''),
                'estado'        => $etiqueta($estCatPan, (string)($t['estado'] ?? '')),
                'prioridad'     => $etiqueta($priCatPan, (string)($t['prioridad'] ?? '')),
                'fecha_inicio'  => (string)($t['fecha_inicio'] ?? ''),
                'fecha_limite'  => (string)($t['fecha_limite'] ?? ''),
                'completada_en' => (string)($t['completada_en'] ?? ''),
                'subida_en'     => (string)($t['desplegada_en'] ?? ''),
                'entrega'       => ($kEntP = TareaRepo::entregaDe($t)) !== '' ? TareaRepo::ENTREGAS[$kEntP][0] : '',
                'dependencias'  => $deps,
                'dependencias_de_otro_proyecto' => $externas,
                'adjuntos'      => count((array)($t['adjuntos'] ?? [])),
            ];
        };

        $fmtObsPan = function (array $o) use ($refTarea) {
            $tid = (int)($o['tarea_id'] ?? 0);
            return [
                'sobre'  => $tid ? $refTarea($tid) : 'General de la entrega',
                'texto'  => (string)($o['texto'] ?? ''),
                'estado' => (string)($o['estado'] ?? 'pendiente'),
                'creado' => (string)($o['creado'] ?? ''),
            ];
        };

        $aplicativos     = [];
        $totTareas       = 0;
        $porEstadoGlobal = [];
        $totObs          = 0;
        $totDeploys      = 0;
        $totSinSubir     = 0;

        foreach ($proyectos->todos() as $p) {
            $pid     = (int)$p['id'];
            $lista   = $tareas->delProyecto($pid);
            $resumen = $tareas->resumen($pid);

            $porEstado = [];
            foreach ($resumen as $k => $n) {
                $et = $etiqueta($estCatPan, (string)$k);
                $porEstado[$et] = (int)$n;
                $porEstadoGlobal[$et] = ($porEstadoGlobal[$et] ?? 0) + (int)$n;
            }
            // Terminadas que ningún despliegue se ha llevado todavía.
            $sinSubir = 0;
            foreach ($lista as $t) {
                if (in_array($t['estado'] ?? '', $finalesPan, true) && (int)($t['deploy_id'] ?? 0) === 0) $sinSubir++;
            }
            $totSinSubir += $sinSubir;

            $obsPlanas = [];
            foreach ($obsRepoPan->hilosDelProyecto($pid) as $h) {
                $fila = $fmtObsPan($h);
                $fila['respuestas'] = array_map($fmtObsPan, $h['respuestas'] ?? []);
                $obsPlanas[] = $fila;
                $totObs += 1 + count($h['respuestas'] ?? []);
            }

            $subidas = [];
            foreach ($depRepoPan->todos() as $d) {
                if (!in_array($pid, DeployRepo::proyectosDe($d), true)) continue;
                $subidas[] = [
                    'fecha'   => (string)($d['fecha'] ?? ''),
                    'entorno' => (string)($d['entorno'] ?? ''),
                    'nota'    => (string)($d['nota'] ?? ''),
                    'tareas'  => array_map(fn($x) => '#' . (int)$x, DeployRepo::tareasDe($d)),
                ];
            }
            $totDeploys += count($subidas);
            $totTareas  += count($lista);

            $aplicativos[] = [
                'proyecto'         => (string)$p['nombre'],
                'alias_despliegue' => aliasDeploy($pid),
                'estado'           => (string)($p['estado'] ?? ''),
                'descripcion'      => (string)($p['descripcion'] ?? ''),
                'repositorios'     => array_map(fn($r) => $r['url'], ProyectoRepo::repos($p)),
                'avance'           => $tareas->avance($pid),
                'resumen'          => [
                    'tareas'        => count($lista),
                    'por_estado'    => $porEstado,
                    // El avance NO es «completadas / total»: una tarea en estado
                    // final con una observación abierta no cuenta como terminada
                    // (es el control de calidad del panel). Por eso va también
                    // este número; si no, el avance y el recuento por estado
                    // parecen contradecirse al leer el archivo.
                    'completadas_netas' => $tareas->completadas($pid),
                    'sin_subir'     => $sinSubir,
                    'observaciones' => count($obsPlanas),
                    'despliegues'   => count($subidas),
                ],
                'tareas'           => array_map($fmtTareaPan, $lista),
                'observaciones'    => $obsPlanas,
                'despliegues'      => $subidas,
            ];
        }

        /* ---- Requerimientos sueltos: no pertenecen a ningún proyecto, así que
                van aparte y no dentro de los aplicativos. ---- */
        $reqsPan      = [];
        $reqPorEstado = [];
        $reqVencidos  = 0;
        foreach ($reqRepoPan->todos() as $r) {
            $et = RequerimientoRepo::ESTADOS[RequerimientoRepo::estadoValido($r['estado'] ?? '')][0];
            $reqPorEstado[$et] = ($reqPorEstado[$et] ?? 0) + 1;
            if (RequerimientoRepo::vencido($r)) $reqVencidos++;
            $hilosReq = [];
            foreach (RequerimientoRepo::hilosDe($r) as $h) {
                $hilosReq[] = [
                    'texto'      => !empty($h['html']) ? HtmlRico::texto($h['texto']) : $h['texto'],
                    'creado'     => $h['creado'],
                    'respuestas' => array_map(
                        fn($x) => ['texto' => !empty($x['html']) ? HtmlRico::texto($x['texto']) : $x['texto'], 'creado' => $x['creado']],
                        $h['respuestas']
                    ),
                ];
            }
            $reqsPan[] = [
                'id'            => (int)$r['id'],
                'ref'           => '#' . (int)$r['id'],
                'titulo'        => (string)($r['titulo'] ?? ''),
                'detalle'       => (string)($r['detalle'] ?? ''),
                'solicitante'   => (string)($r['solicitante'] ?? ''),
                'instituciones' => array_values(array_filter(array_map(
                    fn($i) => $nomInst[(int)$i] ?? '', RequerimientoRepo::institucionesDe($r)
                ))),
                'estado'        => $et,
                'prioridad'     => $etiqueta($priCatPan, (string)($r['prioridad'] ?? '')),
                'fecha_inicio'  => RequerimientoRepo::fechaInicio($r),
                'fecha_entrega' => RequerimientoRepo::fechaFin($r),
                'vencido'       => RequerimientoRepo::vencido($r),
                'nota_cierre'   => (string)($r['nota_cierre'] ?? ''),
                'cerrado_en'    => (string)($r['cerrado_en'] ?? ''),
                'observaciones' => $hilosReq,
            ];
        }

        $marcaPan  = Config::all();
        $salidaPan = json_encode([
            'panel'    => (string)($marcaPan['titulo'] ?? 'Panel'),
            'generado' => date('Y-m-d H:i'),
            'nota'     => 'Todo el trabajo del panel, por proyecto: cada aplicativo con TODAS sus '
                        . 'tareas —terminadas o no—, sus observaciones y sus subidas al servidor de '
                        . 'pruebas, más los requerimientos sueltos, que no pertenecen a ninguno. Cada '
                        . 'tarea se referencia con su #id. No lleva personas: es un corte de qué hay '
                        . 'y en qué estado. Ojo con «avance»: no es completadas/total, porque una '
                        . 'tarea terminada con una observación abierta no cuenta; para eso está '
                        . '«completadas_netas» en el resumen de cada aplicativo.',
            'resumen'  => [
                'aplicativos'       => count($aplicativos),
                'tareas'            => $totTareas,
                'tareas_por_estado' => $porEstadoGlobal,
                'sin_subir'         => $totSinSubir,
                'observaciones'     => $totObs,
                'despliegues'       => $totDeploys,
                'requerimientos'    => [
                    'total'      => count($reqsPan),
                    'por_estado' => $reqPorEstado,
                    'vencidos'   => $reqVencidos,
                ],
            ],
            'aplicativos'            => $aplicativos,
            'requerimientos_sueltos' => $reqsPan,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $nombrePan = 'panorama-'
                   . preg_replace('/[^a-z0-9]+/', '-', strtolower((string)($marcaPan['titulo'] ?? 'panel')))
                   . '-' . date('Y-m-d') . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . trim($nombrePan, '-') . '"');
        header('Content-Length: ' . strlen($salidaPan));
        header('Cache-Control: no-store');
        echo $salidaPan;
        exit;

    case 'reporte_pptx':
    case 'reporte_docx':
        // Reportería: el resumen ejecutivo con los datos de este momento. Solo
        // administrador (no está en las listas de acciones abiertas).
        require_once __DIR__ . '/lib/reports/Reporte.php';
        require_once __DIR__ . '/lib/reports/ReportePptx.php';
        require_once __DIR__ . '/lib/reports/ReporteDocx.php';
        // La misma selección que se ve en la página (Configurar): ?p[]=…&req=0
        [$selDesc, $reqDesc] = Reporte::seleccion($_POST);
        $repDesc = Reporte::desdePanel($selDesc, $reqDesc);
        $esPpt   = $accion === 'reporte_pptx';
        $binRep  = $esPpt ? ReportePptx::generar($repDesc) : ReporteDocx::generar($repDesc);
        header('Content-Type: ' . ($esPpt
            ? 'application/vnd.openxmlformats-officedocument.presentationml.presentation'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
        header('Content-Disposition: attachment; filename="' . Reporte::nombreArchivo($repDesc, $esPpt ? 'pptx' : 'docx') . '"');
        header('Content-Length: ' . strlen($binRep));
        header('Cache-Control: no-store');
        echo $binRep;
        exit;

    /* ---------- IA: consola (solo administrador) ---------- */

    case 'ia_clave_quitar':
        // Quitar una clave al instante (botón «Quitar» de la consola, con confirmación)
        require_once __DIR__ . '/lib/ai/IA.php';
        $provQ = (string)($_POST['proveedor'] ?? '');
        $idQ   = (string)($_POST['id'] ?? '');
        if (!isset(IA::PROVEEDORES[$provQ])) redirigir('ia.php#claves', 'Proveedor desconocido.', 'error');
        $cfgQ = IA::config();
        $quitadaQ = null;
        $cfgQ['claves'][$provQ] = array_values(array_filter((array)$cfgQ['claves'][$provQ], function ($k) use ($idQ, &$quitadaQ) {
            if ((string)$k['id'] !== $idQ) return true;
            $quitadaQ = $k;
            return false;
        }));
        if ($quitadaQ === null) redirigir('ia.php#claves', 'Esa clave ya no estaba.', 'error');
        IA::guardar($cfgQ);
        redirigir('ia.php#claves', 'Quitamos la clave «' . $quitadaQ['etiqueta'] . '» de ' . IA::PROVEEDORES[$provQ]['nombre'] . '.');

    case 'ia_guardar':
        require_once __DIR__ . '/lib/ai/IA.php';
        $cfgIa  = IA::config();
        $postIa = (array)($_POST['ia'] ?? []);
        $num    = fn($v) => max(0, round((float)str_replace(',', '.', (string)$v), 4));

        // Claves: las guardadas se pueden renombrar, apagar o quitar; la nueva
        // se cifra. Nunca vuelven al HTML, así que un campo vacío no borra nada.
        $clavesIa = [];
        foreach (IA::PROVEEDORES as $provIa => $_) {
            $listaIa = [];
            foreach ($cfgIa['claves'][$provIa] as $k) {
                $kp = (array)($postIa['claves'][$provIa][$k['id']] ?? []);
                if (!empty($kp['quitar'])) continue;
                if ($kp) {
                    $k['etiqueta'] = mb_substr(trim((string)($kp['etiqueta'] ?? '')), 0, 40) ?: $k['etiqueta'];
                    $k['activa']   = !empty($kp['activa']);
                }
                $listaIa[] = $k;
            }
            $nuevaIa = trim((string)($postIa['nueva'][$provIa]['valor'] ?? ''));
            if ($nuevaIa !== '') {
                // Que sea una clave de verdad (no otro texto pegado por error) antes de guardarla
                $errClaveIa = method_exists('IA', 'validarClave') ? IA::validarClave($provIa, $nuevaIa) : '';
                if ($errClaveIa !== '') redirigir('ia.php#claves', $errClaveIa . ' No se guardó ningún cambio.', 'error');
                $listaIa[] = [
                    'id'       => bin2hex(random_bytes(4)),
                    'etiqueta' => mb_substr(trim((string)($postIa['nueva'][$provIa]['etiqueta'] ?? '')), 0, 40) ?: 'Clave ' . (count($listaIa) + 1),
                    'valor'    => IA::cifrar($nuevaIa),
                    'final'    => mb_substr($nuevaIa, -4),
                    'activa'   => true,
                ];
            }
            $clavesIa[$provIa] = $listaIa;
        }

        $modelosIa = [];
        foreach ((array)($postIa['modelos'] ?? []) as $m) {
            if (!is_array($m) || !empty($m['quitar'])) continue;
            $provIa = (string)($m['proveedor'] ?? '');
            $codIa  = (string)preg_replace('/[^a-zA-Z0-9._-]/', '', (string)($m['codigo'] ?? ''));
            if (!isset(IA::PROVEEDORES[$provIa]) || $codIa === '') continue;
            $modelosIa[$provIa . ':' . $codIa] = [
                'proveedor' => $provIa, 'codigo' => $codIa,
                'nombre'    => mb_substr(trim((string)($m['nombre'] ?? '')), 0, 60) ?: $codIa,
                'entrada'   => $num($m['entrada'] ?? 0), 'salida' => $num($m['salida'] ?? 0),
                'activo'    => !empty($m['activo']),
            ];
        }
        if (!$modelosIa) redirigir('ia.php#modelos', 'Deja al menos un modelo en el catálogo.', 'error');

        $asigIa = [];
        foreach (IA::TAREAS as $tIa => $_) {
            $a   = (array)($postIa['asig'][$tIa] ?? []);
            $pri = (string)($a['principal'] ?? '');
            $res = (string)($a['respaldo'] ?? '');
            $asigIa[$tIa] = [
                'principal' => isset($modelosIa[$pri]) ? $pri : $cfgIa['asignaciones'][$tIa]['principal'],
                'respaldo'  => isset($modelosIa[$res]) && $res !== $pri ? $res : '',
                'activa'    => !empty($a['activa']),
            ];
        }

        IA::guardar([
            'activa'       => !empty($postIa['activa']),
            'tope_mensual' => $num($postIa['tope_mensual'] ?? 0),
            'claves'       => $clavesIa,
            'modelos'      => array_values($modelosIa),
            'asignaciones' => $asigIa,
            'base'         => $cfgIa['base'],
        ]);
        // Vuelve a la pestaña en la que se estaba.
        $tabIa = in_array($_POST['tab'] ?? '', ['resumen', 'claves', 'modelos', 'funciones'], true) ? $_POST['tab'] : 'resumen';
        redirigir('ia.php#' . $tabIa, 'Consola de IA guardada.');

    case 'ia_probar':
        require_once __DIR__ . '/lib/ai/IA.php';
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo json_encode(['ok' => true, 'resultados' => IA::probar((string)($_POST['modelo'] ?? ''))], JSON_UNESCAPED_UNICODE);
        } catch (IAError $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;

    /* ---------- IA: funciones (administrador y Scrum Master) ----------
       Todas responden JSON con un BORRADOR: nada de esto guarda en el panel,
       salvo ia_crear_tareas, que crea las tareas que la persona marcó. */

    case 'ia_plan_documento':
    case 'ia_plan_descripcion':
    case 'ia_acta':
    case 'ia_acta_hay':
    case 'ia_req_texto':
    case 'rel_ia_revision':
    case 'rel_ia_reorganizar':
    case 'rel_ia_equipo':
    case 'rel_ia_general':
    case 'ia_req_correo':
    case 'ia_responder_correo':
    case 'ia_tareas_correo':
    case 'ia_obs_redaccion':
    case 'ia_obs_adjunto':
    case 'ia_obs_resumen':
    case 'ia_tarea_descripcion':
    case 'ia_tarea_desglose':
    case 'ia_tarea_dependencias':
    case 'ia_crear_tareas':
    case 'ia_deploy_notas':
    case 'ia_daily':
        require_once __DIR__ . '/lib/ai/IA.php';
        require_once __DIR__ . '/lib/ai/IAFunciones.php';
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $iaFin = function (array $d, int $st = 200): never {
            http_response_code($st);
            echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        };
        if (!IA::puedeUsar()) {
            $iaFin(['ok' => false, 'error' => Auth::esGestor()
                ? 'La IA todavía no está configurada. El administrador la activa en la Consola de IA.'
                : 'La IA es solo para administradores y Scrum Masters.'], 403);
        }
        $pidIa  = (int)($_POST['proyecto_id'] ?? 0);
        $proyIa = $pidIa > 0 ? $proyectos->buscar($pidIa) : null;
        $exigirProyIa = function () use ($proyIa, $pidIa, $iaFin) {
            if (!$proyIa || !puedeGestionar($pidIa)) $iaFin(['ok' => false, 'error' => 'No gestionas ese proyecto.'], 403);
        };
        // Archivos subidos de un campo (uno o varios) → listos para la IA.
        $archivosIa = function (string $campo, int $max = 6): array {
            $f = $_FILES[$campo] ?? null;
            if (!$f) return [];
            $nombres = (array)$f['name'];
            $out = ['archivos' => [], 'textos' => []];
            foreach ($nombres as $i => $nom) {
                if (count($out['archivos']) + count($out['textos']) >= $max) break;
                $err = is_array($f['error']) ? $f['error'][$i] : $f['error'];
                $tmp = is_array($f['tmp_name']) ? $f['tmp_name'][$i] : $f['tmp_name'];
                if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) continue;
                $l = IA::leerArchivo((string)$nom, $tmp);
                if (isset($l['archivo'])) $out['archivos'][] = $l['archivo'];
                else $out['textos'][] = '[' . $nom . ']' . "\n" . mb_substr($l['texto'], 0, 20000);
            }
            return $out;
        };

        // ¿Ya está en Drive la transcripción de esta reunión? (el acta solo ofrece
        // «Generar desde la transcripción» si la hay)
        if ($accion === 'ia_acta_hay') {
            $reuH = (new ReunionRepo())->buscar((int)($_POST['reunion_id'] ?? 0));
            if (!$reuH || !puedeGestionar((int)$reuH['proyecto_id'])) $iaFin(['ok' => false, 'error' => 'No gestionas ese proyecto.'], 403);
            $ocH = Reuniones::esRecurrente($reuH) ? trim((string)($_POST['ocurrencia'] ?? '')) : '';
            $trH = transcripcionReunion($reuH, $ocH);
            $iaFin(['ok' => true, 'hay' => $trH['estado'] === 'ok' && trim((string)$trH['texto']) !== '']);
        }

        try {
            switch ($accion) {
                case 'ia_plan_descripcion':
                    // Planificar desde lo que describe quien planifica (con un documento de apoyo opcional)
                    $exigirProyIa();
                    $descPd = trim((string)($_POST['descripcion'] ?? ''));
                    if ($descPd === '') throw new IAError('Describe de qué va el trabajo.');
                    $fPd = $_FILES['archivo'] ?? null;
                    $conDocPd = $fPd && ($fPd['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file((string)$fPd['tmp_name']);
                    // Lo que eligió en el modal (cuántas, quién, prioridad, ítem y fechas); vacío = lo decide la IA
                    $opcPd = ['cantidad' => (int)($_POST['cantidad'] ?? 0), 'responsable' => (int)($_POST['responsable'] ?? 0),
                              'prioridad' => (string)($_POST['prioridad'] ?? ''), 'item_release' => (string)($_POST['item_release'] ?? ''),
                              'fecha_inicio' => (string)($_POST['fecha_inicio'] ?? ''), 'fecha_limite' => (string)($_POST['fecha_limite'] ?? '')];
                    $resIa = IAFunciones::planDescripcion($proyIa, $descPd,
                        $conDocPd ? IA::leerArchivo((string)$fPd['name'], (string)$fPd['tmp_name']) : null, $conDocPd ? (string)$fPd['name'] : '', $opcPd);
                    break;

                case 'ia_plan_documento':
                    $exigirProyIa();
                    $f = $_FILES['archivo'] ?? null;
                    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) throw new IAError('Sube el documento del plan (Excel, PDF, Word o CSV).');
                    $resIa = IAFunciones::planDocumento($proyIa, IA::leerArchivo((string)$f['name'], (string)$f['tmp_name']),
                        (string)$f['name'], (string)($_POST['instrucciones'] ?? ''));
                    break;

                case 'ia_acta':
                    $reuIa = (new ReunionRepo())->buscar((int)($_POST['reunion_id'] ?? 0));
                    if (!$reuIa) throw new IAError('Reunión no encontrada.');
                    $proyIa = $proyectos->buscar((int)$reuIa['proyecto_id']);
                    if (!$proyIa || !puedeGestionar((int)$reuIa['proyecto_id'])) $iaFin(['ok' => false, 'error' => 'No gestionas ese proyecto.'], 403);
                    $ocIa    = trim((string)($_POST['ocurrencia'] ?? ''));
                    $textoIa = trim((string)($_POST['texto'] ?? ''));
                    if ($textoIa === '') {
                        // La misma que «Transcripción»: la que ya está en Drive
                        $trIa = transcripcionReunion($reuIa, Reuniones::esRecurrente($reuIa) ? $ocIa : '');
                        if ($trIa['estado'] !== 'ok') throw new IAError($trIa['msg'] . ' También puedes pegar el texto de la reunión.');
                        $textoIa = (string)$trIa['texto'];
                    }
                    $partIa = [];
                    foreach ((array)($reuIa['invitados'] ?? []) as $midIa) {
                        $mIa = $miembros->buscar((int)$midIa);
                        if ($mIa) $partIa[] = (string)$mIa['nombre'];
                    }
                    $resIa = IAFunciones::actaReunion($proyIa, $reuIa, $ocIa !== '' ? $ocIa : substr((string)($reuIa['inicio'] ?? ''), 0, 10),
                        $partIa, $textoIa) + ['proyecto_id' => (int)$proyIa['id']];
                    break;

                case 'ia_req_texto':
                    // Los requerimientos sueltos son del administrador.
                    if (!Auth::esAdmin()) $iaFin(['ok' => false, 'error' => 'Los requerimientos sueltos los gestiona el administrador.'], 403);
                    $textoIa = trim((string)($_POST['texto'] ?? ''));
                    if (mb_strlen($textoIa) < 10) throw new IAError('Pega el mensaje con el pedido.');
                    $abiertosIa = [];
                    foreach ((new RequerimientoRepo())->todos() as $rIa) {
                        if (!RequerimientoRepo::cerrado($rIa)) $abiertosIa[] = ['id' => (int)$rIa['id'], 'titulo' => (string)($rIa['titulo'] ?? '')];
                    }
                    // El equipo con su carga y los responsables que ya marcó: la IA estima el plazo pensando en ellos
                    $genteIa = class_exists('ReqCorreo') ? ReqCorreo::gente() : [];
                    $resIa = IAFunciones::requerimiento($textoIa, array_slice($abiertosIa, 0, 200), $genteIa, (array)($_POST['responsables'] ?? []));
                    if (class_exists('ReqCorreo')) {
                        $plzIa = ReqCorreo::plazoDe($resIa + ['magnitud' => 'mediana']);
                        $resIa['fecha_inicio'] = $plzIa['fecha_inicio'];
                        $resIa['fecha_fin'] = $plzIa['fecha_fin_calc'];
                        $resIa['dias'] = $plzIa['dias'];
                        $resIa['fecha_del_mensaje'] = $plzIa['fecha_del_correo'];
                    }
                    break;

                case 'ia_req_correo':
                    // Solo el administrador, y solo desde su propio buzón
                    if (!Auth::esAdmin()) $iaFin(['ok' => false, 'error' => 'Los requerimientos sueltos los gestiona el administrador.'], 403);
                    if (!class_exists('ReqCorreo') || !class_exists('Correo')) throw new IAError('Falta el módulo del correo en el servidor.');
                    $yoRc = (int)(Auth::usuario()['id'] ?? 0);
                    try {
                        $imapRc = Correo::abrir($yoRc);
                        try {
                            $carpRc = Correo::carpetaValida(Correo::carpetas($imapRc, $yoRc), (string)($_POST['c'] ?? ''));
                            $filaRc = ReqCorreo::analizar($yoRc, (string)$carpRc['nombre'], (int)($_POST['uid'] ?? 0), 'manual', '', $imapRc,
                                mb_substr(trim((string)($_POST['instrucciones'] ?? '')), 0, 1500));
                        } finally {
                            $imapRc->cerrar();
                        }
                    } catch (CorreoError $e) {
                        throw new IAError($e->getMessage());
                    }
                    $resIa = ['url' => ($filaRc['estado'] ?? '') === 'registrado'
                        ? 'requerimientos.php?ver=' . (int)$filaRc['req_id']
                        : 'requerimientos.php?propuesta=' . (int)$filaRc['id']];
                    break;

                case 'ia_responder_correo':
                    // Leer, resumir y proponer la respuesta de un correo: solo el administrador, y solo cuando lo pide
                    if (!Auth::esAdmin()) $iaFin(['ok' => false, 'error' => 'Responder con IA es solo para administradores.'], 403);
                    if (!class_exists('TareasCorreo') || !class_exists('ReqCorreo') || !class_exists('Correo')) throw new IAError('Falta el módulo del correo en el servidor.');
                    try {
                        $msgRc = TareasCorreo::leer((int)(Auth::usuario()['id'] ?? 0), (string)($_POST['c'] ?? ''), (int)($_POST['uid'] ?? 0));
                    } catch (CorreoError $e) {
                        throw new IAError($e->getMessage());
                    }
                    $yoRc = Auth::usuario();
                    $resIa = IAFunciones::respuestaCorreo($msgRc, ['nombre' => trim((string)($yoRc['nombre'] ?? '')), 'cargo' => trim((string)($yoRc['rol'] ?? ''))],
                        mb_substr(trim((string)($_POST['instrucciones'] ?? '')), 0, 1500), (string)($_POST['tono'] ?? 'formal'));
                    break;

                case 'ia_tareas_correo':
                    // Tareas de un proyecto desde un correo: solo el administrador, desde su buzón
                    if (!Auth::esAdmin()) $iaFin(['ok' => false, 'error' => 'Crear tareas desde el correo es solo para administradores.'], 403);
                    if (!class_exists('TareasCorreo') || !class_exists('ReqCorreo') || !class_exists('Correo')) throw new IAError('Falta el módulo del correo en el servidor.');
                    if (!$proyIa) throw new IAError('Elige el proyecto.');
                    try {
                        $msgTc = TareasCorreo::leer((int)(Auth::usuario()['id'] ?? 0), (string)($_POST['c'] ?? ''), (int)($_POST['uid'] ?? 0));
                    } catch (CorreoError $e) {
                        throw new IAError($e->getMessage());
                    }
                    $genteTc = TareasCorreo::gente($proyIa);
                    $existTc = TareasCorreo::existentes((int)$proyIa['id']);
                    $resIa = IAFunciones::tareasCorreo($proyIa, $msgTc, $genteTc, trim((string)($_POST['instrucciones'] ?? '')), $existTc);
                    // ¿Ya existe en el proyecto? Lo que diga la IA o, si no, un título casi igual (sin gastar IA)
                    $porIdTc = array_column($existTc, null, 'id');
                    foreach ($resIa['tareas'] as &$tPropTc) {
                        $eTc = $porIdTc[$tPropTc['ya_existe']] ?? TareasCorreo::parecida($tPropTc['titulo'], $existTc);
                        $tPropTc['ya_existe'] = $eTc ? ['id' => $eTc['id'], 'titulo' => $eTc['titulo'], 'estado' => $eTc['estado_txt'], 'final' => $eTc['final']] : null;
                    }
                    unset($tPropTc);
                    $resIa += ['gente' => array_map(fn($g) => ['id' => $g['id'], 'nombre' => $g['nombre'], 'rol' => $g['rol']], $genteTc),
                           'proyecto' => $proyIa['nombre'], 'origen' => TareasCorreo::origen($msgTc), 'mensaje_id' => $msgTc['message_id'],
                           'prioridades' => array_map(fn($v) => $v[0], Catalogo::prioridades())];
                    break;

                case 'ia_obs_redaccion':
                case 'ia_obs_adjunto':
                    $exigirProyIa();
                    $ctxIa = [];
                    foreach (array_slice((array)($_POST['tareas'] ?? []), 0, 5) as $tidIa) {
                        $tIa = $tareas->buscar((int)$tidIa);
                        if ($tIa && (int)$tIa['proyecto_id'] === $pidIa) $ctxIa[] = '#' . $tIa['id'] . ' ' . $tIa['titulo'];
                    }
                    $ctxIa = 'Proyecto ' . $proyIa['nombre'] . ($ctxIa ? '; tareas: ' . implode('; ', $ctxIa) : '');
                    if ($accion === 'ia_obs_redaccion') {
                        $resIa = IAFunciones::obsRedaccion((string)($_POST['texto'] ?? ''), $ctxIa, $pidIa);
                    } else {
                        $adjIa = $archivosIa('adjuntos');
                        $borradorIa = HtmlRico::texto((string)($_POST['texto'] ?? ''));
                        if (!empty($adjIa['textos'])) $borradorIa .= "\n" . implode("\n", $adjIa['textos']);
                        $resIa = IAFunciones::obsAdjunto($adjIa['archivos'] ?? [], trim($borradorIa), $ctxIa, $pidIa);
                    }
                    break;

                case 'ia_obs_resumen':
                    $obsRepoIa = new ObservacionRepo();
                    $oIa = $obsRepoIa->buscar((int)($_POST['obs_id'] ?? 0));
                    if (!$oIa) throw new IAError('Observación no encontrada.');
                    $pidIa = (int)$oIa['proyecto_id'];
                    if (!puedeGestionar($pidIa)) $iaFin(['ok' => false, 'error' => 'No gestionas ese proyecto.'], 403);
                    $raizIa = (int)($oIa['padre_id'] ?? 0) ?: (int)$oIa['id'];
                    $hiloIa = null;
                    foreach ($obsRepoIa->hilosDelProyecto($pidIa) as $hIa) {
                        if ((int)$hIa['id'] === $raizIa) { $hiloIa = $hIa; break; }
                    }
                    if (!$hiloIa) throw new IAError('No se encontró el hilo de esa observación.');
                    $nombresIa = array_map(fn($m) => (string)$m['nombre'], $miembros->mapa());
                    $tIa = (int)($hiloIa['tarea_id'] ?? 0) ? $tareas->buscar((int)$hiloIa['tarea_id']) : null;
                    $resIa = IAFunciones::obsResumen($hiloIa, $nombresIa, $tIa ? '#' . $tIa['id'] . ' ' . $tIa['titulo'] : '', $pidIa);
                    break;

                case 'ia_tarea_descripcion':
                case 'ia_tarea_desglose':
                case 'ia_tarea_dependencias':
                    $exigirProyIa();
                    $tituloIa = (string)($_POST['titulo'] ?? '');
                    $descIa   = (string)($_POST['descripcion'] ?? '');
                    $resIa = match ($accion) {
                        'ia_tarea_descripcion'  => IAFunciones::tareaDescripcion($proyIa, $tituloIa, $descIa),
                        'ia_tarea_desglose'     => IAFunciones::tareaDesglose($proyIa, $tituloIa, $descIa),
                        default                 => IAFunciones::tareaDependencias($proyIa, $tituloIa, $descIa, (int)($_POST['tarea_id'] ?? 0)),
                    };
                    break;

                case 'ia_crear_tareas':
                    // Las que la persona dejó marcadas del acta o del desglose. Pasan
                    // por el importador de siempre (valida, limpia y resuelve depende_de).
                    $exigirProyIa();
                    $listaIa = json_decode((string)($_POST['tareas'] ?? '[]'), true);
                    if (!is_array($listaIa) || !$listaIa) throw new IAError('Marca al menos una tarea.');
                    $permitidosIa = ['titulo', 'descripcion', 'prioridad', 'fecha_inicio', 'fecha_limite', 'ref', 'depende_de'];
                    $loteIa = [];
                    foreach (array_slice($listaIa, 0, 60) as $tIa) {
                        if (!is_array($tIa)) continue;
                        $loteIa[] = ['proyecto' => $proyIa['nombre']] + array_intersect_key($tIa, array_flip($permitidosIa));
                    }
                    $impIa = new ImportadorTareas(new ProyectoRepo(), new MiembroRepo(), new TareaRepo());
                    $impIa->origen = 'ia';
                    $repIa = $impIa->procesar(['tareas' => $loteIa], false, false, Auth::esAdmin() ? null : array_keys(alcanceProyectos() ?? []));
                    if (empty($repIa['ok'])) throw new IAError('No se crearon: ' . implode(' ', array_slice((array)($repIa['errores'] ?? []), 0, 3)));
                    $iaFin(['ok' => true, 'creadas' => (int)($repIa['creadas'] ?? 0)]);

                case 'ia_deploy_notas':
                    $finalesIa = Catalogo::estadosFinales();
                    $porProyIa = [];
                    foreach (array_unique(array_map('intval', (array)($_POST['proyectos'] ?? []))) as $pidD) {
                        $pD = $proyectos->buscar($pidD);
                        if (!$pD || !puedeGestionar($pidD)) continue;
                        $nomD = aliasDeploy($pidD) ?: (string)$pD['nombre'];
                        foreach ($tareas->delProyecto($pidD) as $tIa) {
                            if (in_array($tIa['estado'] ?? '', $finalesIa, true) && (int)($tIa['deploy_id'] ?? 0) === 0) {
                                $porProyIa[$nomD][] = (string)$tIa['titulo'];
                            }
                        }
                    }
                    $resIa = IAFunciones::notasDespliegue($porProyIa);
                    break;

                case 'ia_daily':
                    $exigirProyIa();
                    $desdeIa = (string)($_POST['desde'] ?? '');
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desdeIa)) $desdeIa = IAFunciones::desdeDaily();
                    $resIa = IAFunciones::daily($proyIa, $desdeIa);
                    break;

                case 'rel_ia_revision':
                case 'rel_ia_reorganizar':
                    // Las tareas de un ítem frente a su alcance, sus fechas y los ítems de todos los releases y equipos
                    require_once __DIR__ . '/lib/releases/Releases.php';
                    $itRo = Releases::item((int)($_POST['id'] ?? 0));
                    if (!$itRo) throw new IAError('Ese ítem ya no existe.');
                    $yoRo = (int)(Auth::usuario()['id'] ?? 0);
                    if (!Releases::puedeEditar() && !($yoRo > 0 && (int)(Releases::equipo((string)$itRo['equipo'])['sm_id'] ?? 0) === $yoRo)) {
                        $iaFin(['ok' => false, 'error' => 'Solo los editores o el Scrum Master del equipo.'], 403);
                    }
                    $tsRo = Releases::tareasDe($itRo);
                    $otrosRo = array_values(array_filter(Releases::items([]), fn($o) => (int)$o['id'] !== (int)$itRo['id']));
                    $rRo = IAFunciones::reorganizarItem($itRo, $tsRo, $otrosRo);
                    // Lo que necesita el modal: la tarea, a dónde iría y si es de otro equipo
                    $porTRo = array_column($tsRo, null, 'id');
                    $porCRo = array_column($otrosRo, null, 'codigo');
                    $mapaRo = $miembros->mapa();
                    $resIa = ['resumen' => $rRo['resumen'], 'costo' => $rRo['costo'] ?? 0, 'equipo' => (string)$itRo['equipo'], 'tareas' => array_map(function ($x) use ($porTRo, $porCRo, $itRo, $mapaRo) {
                        $t = $porTRo[$x['id']] ?? [];
                        $dst = $x['destino'] !== '' ? ($porCRo[$x['destino']] ?? null) : null;
                        return $x + ['titulo' => (string)($t['titulo'] ?? ''), 'estado' => (string)($t['estado'] ?? ''),
                            'quien' => implode(', ', array_map(fn($id) => explode(' ', (string)($mapaRo[(int)$id]['nombre'] ?? ''))[0], TareaRepo::asignadosDe($t))),
                            'destino_titulo' => $dst ? (string)$dst['titulo'] : '', 'destino_equipo' => $dst ? (string)$dst['equipo'] : '',
                            'otro_equipo' => $dst && (string)$dst['equipo'] !== (string)$itRo['equipo']];
                    }, $rRo['tareas'])];
                    break;

                case 'rel_ia_equipo':
                case 'rel_ia_general':
                    // Releases (lib/releases/Releases.php): el resumen de una revisión, el cruce de
                    // las tareas de un equipo con sus ítems y el estado general.
                    require_once __DIR__ . '/lib/releases/Releases.php';
                    if (!Releases::puedeVer()) $iaFin(['ok' => false, 'error' => 'No tienes acceso a Releases.'], 403);
                    $yoRl = (int)(Auth::usuario()['id'] ?? 0);
                    $smRl = fn(string $eq) => Releases::puedeEditar() || ($yoRl > 0 && (int)(Releases::equipo($eq)['sm_id'] ?? 0) === $yoRl);
                    if ($accion === 'rel_ia_revision') {
                        $revRl = Releases::revision((int)($_POST['id'] ?? 0));
                        if (!$revRl) throw new IAError('Esa revisión ya no existe.');
                        if (!$smRl((string)$revRl['equipo'])) $iaFin(['ok' => false, 'error' => 'Solo los editores o el Scrum Master del equipo.'], 403);
                        $mapaRl = $miembros->mapa();
                        $nomRl = array_values(array_filter(array_map(fn($id) => (string)($mapaRl[(int)$id]['nombre'] ?? ''), (array)($revRl['asistentes'] ?? []))));
                        $trRl = '';
                        $reuRl = (int)($revRl['reunion_id'] ?? 0) > 0 ? (new ReunionRepo())->buscar((int)$revRl['reunion_id']) : null;
                        if ($reuRl) {
                            try { $t = transcripcionReunion($reuRl); if ($t['estado'] === 'ok') $trRl = (string)$t['texto']; } catch (Throwable $e) { /* sin transcripción */ }
                        }
                        $datRl = IAFunciones::releaseRevision($revRl, $nomRl, $trRl);
                        $datRl['con_transcripcion'] = $trRl !== '';
                        Releases::guardarResumenRevision((int)$revRl['id'], $datRl);
                        $resIa = ['resumen' => $datRl];
                    } elseif ($accion === 'rel_ia_equipo') {
                        $eqRl = Releases::equipo((string)($_POST['equipo'] ?? ''));
                        if (!$eqRl) throw new IAError('Ese equipo no existe.');
                        if (!$smRl((string)$eqRl['nombre'])) $iaFin(['ok' => false, 'error' => 'Solo los editores o el Scrum Master del equipo.'], 403);
                        // La IA revisa las tareas del equipo y las asocia sola a sus ítems
                        $asRl = Releases::asociarIA((string)$eqRl['nombre']);
                        $anRl = $asRl['analisis'];
                        $resIa = ['analisis' => ['id' => (int)$anRl['id'], 'fecha' => $anRl['fecha'], 'resultado' => $anRl['resultado']],
                                  'vinculadas' => $asRl['vinculadas'], 'items' => $asRl['items'],
                                  'mensaje' => $asRl['vinculadas'] ? 'La IA asoció ' . $asRl['vinculadas'] . ' tarea(s) a ' . $asRl['items'] . ' ítem(s).' : 'La IA revisó las tareas: no había nada nuevo que asociar.'];
                    } else {
                        $relRl = (string)($_POST['release'] ?? '');
                        $eqGRl = (string)($_POST['equipo'] ?? '');
                        $resIa = ['resumen' => IAFunciones::releaseGeneral(Releases::tablero(), Releases::items(array_filter(['release' => $relRl, 'equipo' => $eqGRl])),
                            Releases::revisiones(['estado' => 'realizada']), $relRl, $eqGRl)];
                    }
                    break;
            }
            $iaFin(['ok' => true] + $resIa);
        } catch (IAError $e) {
            $iaFin(['ok' => false, 'error' => $e->getMessage()], 503);
        }



    /* ---------- Releases (lib/releases/Releases.php · releases.php) ---------- */

    case 'rel_importar':
    case 'rel_sembrar':
    case 'rel_reuniones_equipo':
    case 'rel_item_guardar':
    case 'rel_item_tareas':
    case 'rel_item_borrar':
    case 'rel_tarea_crear':
    case 'rel_equipo_guardar':
    case 'rel_release_guardar':
    case 'rel_hito_guardar':
    case 'rel_hito_borrar':
    case 'rel_revision_guardar':
    case 'rel_revision_borrar':
    case 'rel_revision_externo':
    case 'rel_reorganizar_aplicar':
    case 'rel_ia_aplicar':
    case 'rel_conf_guardar':
    case 'rel_daily_registrar':
    case 'rel_daily_zoom':
    case 'rel_daily_reunion':
        require_once __DIR__ . '/lib/releases/Releases.php';
        $relAjax = !empty($_POST['ajax']) || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        // Con fetch, JSON; con un formulario normal, de vuelta a la vista con el aviso
        $relFin = function (bool $ok, string $msg = '', array $extra = []) use ($relAjax): never {
            if ($relAjax) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
                if (!$ok) http_response_code(400);
                echo json_encode(['ok' => $ok, 'error' => $ok ? '' : $msg, 'mensaje' => $ok ? $msg : ''] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $volver = (string)($_POST['volver'] ?? '');
            // A Releases o a la reunión (la daily se justifica también desde reunion.php)
            if (!preg_match('#^(releases|reunion)\.php(\?[^\s<>"]*)?$#', $volver)) $volver = 'releases.php';
            redirigir($volver, $msg !== '' ? $msg : ($ok ? 'Listo.' : 'No se pudo.'), $ok ? 'success' : 'error');
        };
        if (!Releases::puedeVer()) $relFin(false, 'No tienes acceso a Releases.');
        $relYo = (int)(Auth::usuario()['id'] ?? 0);
        $relEditor = Releases::puedeEditar();
        $relSmDe = fn(string $eq) => $relEditor || ($relYo > 0 && (int)(Releases::equipo($eq)['sm_id'] ?? 0) === $relYo);
        $relSoloEditor = function () use ($relEditor, $relFin) {
            if (!$relEditor) $relFin(false, 'Esto lo cambian solo los editores de Releases (Ajustes del módulo).');
        };
        // Una tarea del panel, corta, para pintarla junto al ítem
        $relTarea = function (array $t) use ($proyectos, $miembros): array {
            static $mapaM = null, $mapaP = null, $est = null;
            $mapaM ??= $miembros->mapa();
            if ($mapaP === null) { $mapaP = []; foreach ($proyectos->todos() as $p) $mapaP[(int)$p['id']] = $p; }
            $est ??= Catalogo::estadosTarea();
            return ['id' => (int)$t['id'], 'titulo' => (string)$t['titulo'], 'estado' => (string)($t['estado'] ?? ''),
                    'estado_txt' => (string)($est[$t['estado'] ?? ''][0] ?? ($t['estado'] ?? '')), 'final' => in_array($t['estado'] ?? '', Catalogo::estadosFinales(), true),
                    'proyecto_id' => (int)$t['proyecto_id'], 'proyecto' => (string)($mapaP[(int)$t['proyecto_id']]['nombre'] ?? ''),
                    'fecha_inicio' => (string)($t['fecha_inicio'] ?? ''), 'fecha_limite' => (string)($t['fecha_limite'] ?? ''),
                    'asignados' => array_values(array_filter(array_map(fn($id) => (string)($mapaM[(int)$id]['nombre'] ?? ''), TareaRepo::asignadosDe($t))))];
        };
        try {
            switch ($accion) {
                case 'rel_importar':
                    $relSoloEditor();
                    $rutasRl = [];
                    foreach (['cronograma', 'revisiones'] as $campoRl) {
                        $fRl = $_FILES[$campoRl] ?? null;
                        if (!$fRl || ($fRl['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { $rutasRl[$campoRl] = null; continue; }
                        if (($fRl['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$fRl['tmp_name'])) throw new RuntimeException('No llegó bien el archivo de ' . $campoRl . '. Prueba de nuevo.');
                        if (strtolower(pathinfo((string)$fRl['name'], PATHINFO_EXTENSION)) !== 'xlsx') throw new RuntimeException('Sube el Excel en formato .xlsx (' . $campoRl . ').');
                        $rutasRl[$campoRl] = (string)$fRl['tmp_name'];
                    }
                    if (!$rutasRl['cronograma'] && !$rutasRl['revisiones']) throw new RuntimeException('Elige al menos uno de los dos Excel.');
                    $modoRl = ($_POST['modo'] ?? '') === 'actualizar' ? 'actualizar' : 'agregar';
                    $secoRl = !empty($_POST['seco']);
                    $resRl = Releases::importar($rutasRl['cronograma'], $rutasRl['revisiones'], $modoRl, $secoRl);
                    $relFin(true, $secoRl
                        ? 'Así quedaría: ' . $resRl['items_nuevos'] . ' ítems nuevos, ' . $resRl['items_actualizados'] . ' que ya estaban y ' . $resRl['revisiones'] . ' revisiones.'
                        : 'Importado: ' . $resRl['items_nuevos'] . ' ítems nuevos, ' . $resRl['items_actualizados'] . ' actualizados, ' . $resRl['revisiones'] . ' revisiones y ' . $resRl['hitos'] . ' hitos.',
                        ['resultado' => $resRl]);

                case 'rel_sembrar':
                    // El plan que viene en el repo (admin/semillas/releases-*.json), sin subir los Excel
                    $relSoloEditor();
                    $modoRl = ($_POST['modo'] ?? '') === 'actualizar' ? 'actualizar' : 'agregar';
                    $secoRl = !empty($_POST['seco']);
                    $resRl = Releases::sembrar(null, $modoRl, $secoRl);
                    $relFin(true, ($secoRl ? 'Así quedaría: ' : 'Plan cargado: ') . $resRl['items_nuevos'] . ' ítems nuevos, '
                        . $resRl['items_actualizados'] . ($secoRl ? ' que ya estaban' : ' actualizados') . ', ' . $resRl['revisiones'] . ' revisiones y ' . $resRl['hitos'] . ' hitos.',
                        ['resultado' => $resRl, 'semilla' => basename((string)Releases::semilla())]);

                case 'rel_item_guardar':
                    $idRl = (int)($_POST['id'] ?? 0);
                    $datosRl = array_intersect_key($_POST, array_flip(['codigo', 'titulo', 'release', 'equipo', 'inicio', 'fin', 'estado', 'avance',
                        'microservicio', 'sprints', 'alcance', 'demostrar', 'nota', 'motivo', 'proceso', 'actividades', 'criterio', 'entregable', 'responsable', 'avance_fuente']));
                    if (!$relEditor) {
                        // El Scrum Master del equipo marca cómo va lo suyo (estado, %, nota); fechas y equipo, los editores
                        $antesRl = $idRl ? Releases::item($idRl) : null;
                        if (!$antesRl || !$relSmDe((string)$antesRl['equipo'])) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                        // El avance y el estado salen de las tareas que marca el equipo (la IA las asocia):
                        // el Scrum Master solo bloquea o desbloquea y deja notas
                        $datosRl = array_intersect_key($datosRl, array_flip(['estado', 'nota', 'motivo']));
                        if (isset($datosRl['estado'])) {
                            if ($datosRl['estado'] === 'bloqueado') { /* bloquear, sí */ }
                            elseif ($antesRl['estado'] === 'bloqueado') $datosRl['estado'] = 'empezado';   // al desbloquear, las tareas mandan
                            else unset($datosRl['estado']);
                        }
                    }
                    $itRl = Releases::guardarItem($idRl, $datosRl);
                    $relFin(true, $idRl ? 'Ítem actualizado.' : 'Ítem creado.', ['item' => $itRl]);

                case 'rel_item_tareas':
                    $itRl = Releases::item((int)($_POST['id'] ?? 0));
                    if (!$itRl) throw new RuntimeException('Ese ítem ya no existe.');
                    if (!$relSmDe((string)$itRl['equipo'])) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    $itRl = Releases::vincularTareas((int)$itRl['id'], (array)($_POST['tareas'] ?? []), $relYo, !empty($_POST['sumar']));
                    $relFin(true, 'Tareas del ítem actualizadas.', ['item' => $itRl, 'tareas' => array_map($relTarea, Releases::tareasDe($itRl))]);

                case 'rel_item_borrar':
                    $relSoloEditor();
                    Releases::borrarItem((int)($_POST['id'] ?? 0));
                    $relFin(true, 'Ítem borrado.');

                case 'rel_tarea_crear':
                    // Una tarea nueva para cumplir un ítem. Las fechas del release NO la
                    // limitan (el plan tuvo reajustes): se crea con las que pongan.
                    $itRl = Releases::item((int)($_POST['item_id'] ?? 0));
                    if (!$itRl) throw new RuntimeException('Ese ítem ya no existe.');
                    if (!$relSmDe((string)$itRl['equipo'])) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    $pidRl = (int)($_POST['proyecto_id'] ?? 0);
                    if (!$proyectos->buscar($pidRl)) throw new RuntimeException('Elige el proyecto donde va la tarea.');
                    if (!puedeGestionarTareas($pidRl)) $relFin(false, 'En ese proyecto solo crean tareas su PO, su Scrum Master o el administrador.');
                    $titRl = trim((string)($_POST['titulo'] ?? ''));
                    if ($titRl === '') throw new RuntimeException('Escribe el título de la tarea.');
                    $fiRl = Releases::fecha($_POST['fecha_inicio'] ?? '');
                    $flRl = Releases::fecha($_POST['fecha_limite'] ?? '');
                    if ($fiRl !== '' && $flRl !== '' && $flRl < $fiRl) $flRl = $fiRl;
                    $prioRl = (string)($_POST['prioridad'] ?? 'media');
                    if (!isset(Catalogo::prioridades()[$prioRl])) $prioRl = 'media';
                    $tRl = $tareas->crear(['proyecto_id' => $pidRl, 'titulo' => mb_substr($titRl, 0, 250),
                        'descripcion' => HtmlRico::limpiar(nl2br(e(trim((string)($_POST['descripcion'] ?? ''))))),
                        'prioridad' => $prioRl, 'fecha_inicio' => $fiRl, 'fecha_limite' => $flRl,
                        'asignados' => (array)($_POST['asignados'] ?? []), 'origen' => '']);
                    $msgRl = '';
                    try {
                        [$msgRl] = notificarSiAsignada($tRl, TareaRepo::asignadosDe($tRl), [], $proyectos, $miembros);
                        sincronizarCalendario($tareas->buscar((int)$tRl['id']), $proyectos, $miembros, $tareas);
                        chequearEntrega($pidRl, $proyectos, $tareas);
                    } catch (Throwable $e) { /* la tarea ya quedó creada */ }
                    $itRl = Releases::vincularTareas((int)$itRl['id'], [(int)$tRl['id']], $relYo, true);
                    $relFin(true, 'Tarea #' . (int)$tRl['id'] . ' creada y vinculada a ' . $itRl['codigo'] . '.' . $msgRl,
                        ['tarea' => $relTarea($tareas->buscar((int)$tRl['id'])), 'item' => $itRl]);

                case 'rel_equipo_guardar':
                    $relSoloEditor();
                    $eqRl = Releases::guardarEquipo((int)($_POST['id'] ?? 0), array_intersect_key($_POST, array_flip(['nombre', 'color', 'sm_id', 'po_id',
                        'sm_nombre', 'po_nombre', 'dominio', 'dia_revision', 'hora_revision', 'proyectos', 'miembros', 'orden'])));
                    $relFin(true, 'Equipo guardado.', ['equipo' => $eqRl]);

                case 'rel_release_guardar':
                    $relSoloEditor();
                    $rlRl = Releases::guardarRelease((int)($_POST['id'] ?? 0), array_intersect_key($_POST, array_flip(['codigo', 'nombre', 'inicio', 'fin', 'estado', 'color', 'descripcion', 'sprints', 'modulos'])));
                    $relFin(true, 'Release guardado.', ['release' => $rlRl]);

                case 'rel_hito_guardar':
                    $relSoloEditor();
                    $hiRl = Releases::guardarHito((int)($_POST['id'] ?? 0), array_intersect_key($_POST, array_flip(['titulo', 'fecha', 'release', 'descripcion', 'sprint', 'hecho'])));
                    $relFin(true, 'Hito guardado.', ['hito' => $hiRl]);

                case 'rel_hito_borrar':
                    $relSoloEditor();
                    (new JsonStore('rel_hitos'))->delete((int)($_POST['id'] ?? 0));
                    $relFin(true, 'Hito borrado.');

                case 'rel_revision_guardar':
                    $idRl = (int)($_POST['id'] ?? 0);
                    $revRl = $idRl ? Releases::revision($idRl) : null;
                    if ($idRl && !$revRl) throw new RuntimeException('Esa revisión ya no existe.');
                    $eqRevRl = (string)($revRl['equipo'] ?? ($_POST['equipo'] ?? ''));
                    if (!$relSmDe($eqRevRl)) $relFin(false, 'Las revisiones las registran los editores o el Scrum Master del equipo.');
                    if ($revRl && isset($_POST['equipo']) && $_POST['equipo'] !== $eqRevRl && !$relSmDe((string)$_POST['equipo'])) $relFin(false, 'No puedes pasar la revisión a un equipo que no llevas.');
                    $antesRl = $revRl;
                    $revRl = Releases::guardarRevision($idRl, array_intersect_key($_POST, array_flip(['fecha', 'hora', 'equipo', 'titulo', 'responsable',
                        'acuerdos', 'asistentes', 'externos_asistio', 'filas', 'agregar', 'quitar', 'realizada', 'estado', 'sprint', 'lugar', 'modalidad', 'duracion'])));
                    // Se movió de día u hora (arrastrando en la agenda o al editarla): su reunión se mueve con ella
                    $msgReuRl = $antesRl ? relMoverReunion($antesRl, $revRl, $proyectos, $miembros) : '';
                    // Virtual: se enlaza a una reunión que ya existe o se crea la de Zoom en el proyecto del equipo
                    if (($revRl['modalidad'] ?? '') === 'virtual') {
                        $existeRl = (int)($_POST['reunion_existente'] ?? 0);
                        if ($existeRl > 0) {
                            $reuRl = (new ReunionRepo())->buscar($existeRl);
                            if (!$reuRl || !in_array((int)$reuRl['proyecto_id'], Releases::proyectosEquipo((string)$revRl['equipo']), true)) throw new RuntimeException('Esa reunión no es de los proyectos del equipo.');
                            $revRl = Releases::enlazarReunion((int)$revRl['id'], $reuRl);
                            $msgReuRl = ' Enlazada a la reunión «' . $reuRl['topic'] . '».';
                        } elseif (!empty($_POST['crear_reunion']) && empty($revRl['reunion_id'])) {
                            $pidReuRl = (int)($_POST['proyecto_id'] ?? 0) ?: (int)(Releases::proyectosEquipo((string)$revRl['equipo'])[0] ?? 0);
                            $invRl = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['invitados'] ?? Releases::invitadosSugeridos((string)$revRl['equipo']))))));
                            $reuRl = relCrearReunion($revRl, $pidReuRl, $invRl, (string)($_POST['plataforma'] ?? ''), trim((string)($_POST['join_url'] ?? '')), $proyectos, $miembros);
                            if (is_string($reuRl)) {
                                $relFin(false, 'La revisión quedó guardada, pero no se pudo crear la reunión: ' . $reuRl, ['revision' => $revRl]);
                            }
                            $revRl = Releases::enlazarReunion((int)$revRl['id'], $reuRl);
                            $msgReuRl = ' Reunión ' . ['zoom' => 'de Zoom', 'meet' => 'de Meet', 'enlace' => 'con tu enlace'][$reuRl['plataforma']] . ' creada y enviada a ' . count($invRl) . ' invitado(s).';
                        }
                    }
                    $relFin(true, (!empty($_POST['realizada']) ? 'Revisión registrada: los ítems quedaron al día y se avisó al equipo.' : 'Revisión guardada.') . $msgReuRl, ['revision' => $revRl]);

                case 'rel_reuniones_equipo':
                    // Para el formulario: las reuniones del equipo ese día, la plataforma y a quién invitar
                    $eqRl = (string)($_POST['equipo'] ?? '');
                    if (!Releases::equipo($eqRl)) throw new RuntimeException('Ese equipo no existe.');
                    if (!$relSmDe($eqRl)) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    $mapaRl = $miembros->mapa();
                    $pidsRl = Releases::proyectosEquipo($eqRl);
                    $relFin(true, '', [
                        'reuniones' => Releases::reunionesEquipo($eqRl, Releases::fecha($_POST['fecha'] ?? '')),
                        'proyectos' => array_values(array_filter(array_map(fn($pid) => ($pr = $proyectos->buscar($pid)) ? ['id' => $pid, 'nombre' => $pr['nombre'], 'puede' => puedeReunionesDelProyecto($pid)] : null, $pidsRl))),
                        'plataforma' => $pidsRl ? Reuniones::resolverPlataforma('', $proyectos->buscar($pidsRl[0])) : '',
                        'zoom_listo' => Zoom::listo(),
                        'invitados' => array_values(array_filter(array_map(fn($id) => isset($mapaRl[$id]) ? ['id' => $id, 'nombre' => (string)$mapaRl[$id]['nombre']] : null, Releases::invitadosSugeridos($eqRl)))),
                    ]);

                case 'rel_daily_registrar':
                    $eqDl = (string)($_POST['equipo'] ?? '');
                    if (!$relSmDe($eqDl)) $relFin(false, 'Las dailies las registran los editores o el Scrum Master del equipo.');
                    Releases::registrarDaily($eqDl, (string)($_POST['fecha'] ?? ''), $_POST, $relYo, $relEditor);
                    $relFin(true, match ((string)($_POST['estado'] ?? '')) {
                        'auto'        => 'Listo: ese día vuelve a medirse con Zoom.',
                        'justificada' => 'Daily justificada: ese día no cuenta en contra del cumplimiento.',
                        default       => 'Daily registrada.',
                    });

                case 'rel_daily_zoom':
                    $eqDl = (string)($_POST['equipo'] ?? '');
                    if (!Releases::equipo($eqDl)) throw new RuntimeException('Ese equipo no existe.');
                    if (!$relSmDe($eqDl)) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    // Con Zoom y con quienes entraron desde el panel (sin Zoom, solo lo segundo)
                    $rDl = Releases::sincronizarDailies($eqDl, 31);
                    if ($rDl['error'] !== '' && !$rDl['dias']) $relFin(false, $rDl['error']);
                    $relFin(true, ($rDl['dias'] ? 'Medido de nuevo: ' . $rDl['dias'] . ' día(s) al día.' : 'No había días nuevos que medir.')
                        . ($rDl['error'] !== '' ? ' Ojo: ' . $rDl['error'] : ''));

                case 'rel_daily_reunion':
                    $eqDl = (string)($_POST['equipo'] ?? '');
                    $EDl = Releases::equipo($eqDl);
                    if (!$EDl) throw new RuntimeException('Ese equipo no existe.');
                    if (!$relSmDe($eqDl)) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    $ridDl = (int)($_POST['reunion_id'] ?? 0);
                    if ($ridDl > 0 && !in_array($ridDl, array_column(Releases::dailyCandidatas($eqDl), 'id'), true)) throw new RuntimeException('Esa reunión no es de los proyectos del equipo.');
                    Releases::guardarEquipo((int)$EDl['id'], ['daily_reunion' => $ridDl]);
                    $relFin(true, $ridDl ? 'Listo: esa es la daily del equipo.' : 'Listo: se toma la reunión que se llame «Daily…».');

                case 'rel_revision_externo':
                    // Invitar (o reenviar) a alguien de fuera del equipo, o quitarlo de la lista
                    $revRl = Releases::revision((int)($_POST['id'] ?? 0));
                    if (!$revRl) throw new RuntimeException('Esa revisión ya no existe.');
                    if (!$relSmDe((string)$revRl['equipo'])) $relFin(false, 'A las revisiones invitan los editores o el Scrum Master del equipo.');
                    if (($_POST['op'] ?? '') === 'quitar') {
                        Releases::quitarExterno((int)$revRl['id'], (string)($_POST['email'] ?? ''));
                        $relFin(true, 'Ya no está en la lista de invitados.');
                    }
                    if (($_POST['op'] ?? '') === 'reenviar') {
                        $extRl = array_values(array_filter((array)($revRl['externos'] ?? []), fn($x) => ($x['email'] ?? '') === strtolower(trim((string)($_POST['email'] ?? '')))))[0] ?? null;
                        if (!$extRl) throw new RuntimeException('Esa persona ya no está invitada.');
                        $_POST = $extRl + $_POST;
                    }
                    [$revRl, $envRl] = Releases::invitarExterno((int)$revRl['id'], array_intersect_key($_POST, array_flip(['nombre', 'email', 'org', 'nota'])), $relYo);
                    $relFin(true, $envRl === true ? 'Invitación enviada a ' . trim((string)$_POST['email']) . '.'
                        : 'Quedó en la lista, pero el correo no salió: ' . $envRl, ['revision' => $revRl]);

                case 'rel_revision_borrar':
                    $relSoloEditor();
                    Releases::borrarRevision((int)($_POST['id'] ?? 0));
                    $relFin(true, 'Revisión borrada.');

                case 'rel_reorganizar_aplicar':
                    // Lo que se aprobó de la reorganización: quitar tareas del ítem y moverlas a otro ítem.
                    // Si el otro ítem es de otro equipo, quienes la hicieron quedan como colaboradores de ese trabajo.
                    $itRl = Releases::item((int)($_POST['id'] ?? 0));
                    if (!$itRl) throw new RuntimeException('Ese ítem ya no existe.');
                    if (!$relSmDe((string)$itRl['equipo'])) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    $cambiosRl = json_decode((string)($_POST['cambios'] ?? '[]'), true);
                    if (!is_array($cambiosRl) || !$cambiosRl) $relFin(false, 'Marca al menos un cambio.');
                    $actuales = array_map('intval', (array)$itRl['tareas']);
                    $salen = [];
                    $movidas = 0; $colabs = 0;
                    foreach (array_slice($cambiosRl, 0, 200) as $cRl) {
                        $tidRl = (int)($cRl['id'] ?? 0);
                        if (!in_array($tidRl, $actuales, true)) continue;
                        $accRl = (string)($cRl['accion'] ?? '');
                        if ($accRl === 'quitar') { $salen[] = $tidRl; continue; }
                        if ($accRl !== 'mover') continue;
                        $dstRl = Releases::itemPorCodigo((string)($cRl['destino'] ?? ''));
                        if (!$dstRl || (int)$dstRl['id'] === (int)$itRl['id']) continue;
                        $salen[] = $tidRl;
                        Releases::vincularTareas((int)$dstRl['id'], [$tidRl], $relYo, true);
                        $movidas++;
                        if ((string)$dstRl['equipo'] !== (string)$itRl['equipo'] && ($tRl = $tareas->buscar($tidRl))) {
                            $colRl = (array)($tRl['colaboradores'] ?? []);
                            foreach (TareaRepo::asignadosDe($tRl) as $midRl) {
                                if (isset($colRl[(string)$midRl])) continue;
                                $colRl[(string)$midRl] = ['por' => $relYo, 'en' => date('Y-m-d H:i'), 'nota' => mb_substr('Colabora con el equipo ' . $dstRl['equipo'] . ' en ' . $dstRl['codigo'] . ' · ' . $dstRl['titulo'], 0, 500)];
                                $colabs++;
                            }
                            $tareas->actualizar($tidRl, ['colaboradores' => $colRl]);
                        }
                    }
                    if ($salen) $itRl = Releases::vincularTareas((int)$itRl['id'], array_values(array_diff($actuales, $salen)), $relYo);
                    $relFin(true, 'Listo: ' . (count($salen) - $movidas) . ' quitada(s) y ' . $movidas . ' movida(s) a su ítem'
                        . ($colabs ? '; ' . $colabs . ' persona(s) quedaron como colaboradoras del otro equipo' : '') . '.', ['item' => $itRl]);

                case 'rel_ia_aplicar':
                    $codRl = (string)($_POST['codigo'] ?? '');
                    $itRl = Releases::itemPorCodigo($codRl);
                    if (!$itRl) throw new RuntimeException('Ese ítem ya no existe.');
                    if (!$relSmDe((string)$itRl['equipo'])) $relFin(false, 'Solo los editores o el Scrum Master del equipo.');
                    $itRl = Releases::vincularTareas((int)$itRl['id'], (array)($_POST['tareas'] ?? []), $relYo, true);
                    if ((int)($_POST['analisis_id'] ?? 0) > 0) Releases::marcarAplicada((int)$_POST['analisis_id'], 'items:' . $codRl);
                    $relFin(true, 'Tareas vinculadas a ' . $itRl['codigo'] . '.', ['item' => $itRl, 'tareas' => array_map($relTarea, Releases::tareasDe($itRl))]);

                case 'rel_conf_guardar':
                    $relSoloEditor();
                    $avRl = (array)($_POST['avisos'] ?? []);
                    $avisosRl = [];
                    foreach (['panel', 'correo', 'cambio_fechas', 'cambio_estado', 'cambio_equipo', 'revision', 'revision_hoy', 'vence_pronto',
                              'atrasados', 'resumen_semanal', 'al_sm', 'al_equipo'] as $kRl) $avisosRl[$kRl] = !empty($avRl[$kRl]);
                    $avisosRl['vence_dias'] = (int)($avRl['vence_dias'] ?? 3);
                    $cambiosRl = ['avisos' => $avisosRl, 'ven_sm' => !empty($_POST['ven_sm']), 'ven_todos' => !empty($_POST['ven_todos'])];
                    // La IA asocia sola cada día las tareas nuevas de cada equipo (casilla con un hidden ia_auto=0 antes)
                    if (isset($_POST['ia_auto'])) $cambiosRl['ia_auto'] = (string)$_POST['ia_auto'] === '1';
                    if (isset($_POST['programa'])) $cambiosRl['programa'] = mb_substr(trim((string)$_POST['programa']), 0, 60);
                    if (isset($_POST['go_live'])) $cambiosRl['go_live'] = Releases::fecha($_POST['go_live']);
                    if (isset($_POST['dailies_desde']) || isset($_POST['dailies_umbral'])) {
                        $cambiosRl['dailies'] = ['desde' => Releases::fecha($_POST['dailies_desde'] ?? '') ?: Releases::conf()['dailies']['desde'],
                                                 'umbral' => min(100, max(10, (int)($_POST['dailies_umbral'] ?? 60)))];
                    }
                    // Solo el administrador decide quién edita (un editor no se nombra a sí mismo)
                    if (Auth::esAdmin() && (isset($_POST['editores']) || isset($_POST['editores_enviado']))) {
                        $cambiosRl['editores'] = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['editores'] ?? [])))));
                    }
                    if (isset($_POST['destinatarios']) || isset($_POST['destinatarios_enviado'])) {
                        $cambiosRl['destinatarios'] = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['destinatarios'] ?? [])))));
                    }
                    Releases::guardarConf($cambiosRl);
                    $relFin(true, 'Ajustes de Releases guardados.');
            }
        } catch (RuntimeException $e) {
            $relFin(false, $e->getMessage());
        }

    /* ---------- Backlog estilo Jira (lib/backlog/Backlog.php): historias de usuario y sprints ---------- */
    case 'bl_historia_guardar':
    case 'bl_historia_mover':
    case 'bl_historia_borrar':
    case 'bl_sprints_conf':
    case 'bl_planificacion':
    case 'bl_planificacion_borrar':
    case 'bl_planificacion_calcular':
    case 'bl_importar':
    case 'bl_ia_tareas':
    case 'bl_tareas_repartir':
    case 'bl_sprint_plan':
    case 'bl_sprint_retro':
    case 'bl_sprint_accion':
    case 'bl_dor_conf':
        require_once __DIR__ . '/lib/releases/Releases.php';
        require_once __DIR__ . '/lib/backlog/Backlog.php';
        $blAjax = !empty($_POST['ajax']) || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        $blFin = function (bool $ok, string $msg = '', array $extra = []) use ($blAjax): never {
            if ($blAjax) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
                if (!$ok) http_response_code(400);
                echo json_encode(['ok' => $ok, 'error' => $ok ? '' : $msg, 'mensaje' => $ok ? $msg : ''] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $volver = (string)($_POST['volver'] ?? '');
            if (!preg_match('#^(proyecto\.php\?id=\d+|releases\.php|historia\.php)(\?[^\s<>"]*|[&\#][^\s<>"]*)?$#', $volver)) $volver = 'index.php';
            redirigir($volver, $msg !== '' ? $msg : ($ok ? 'Listo.' : 'No se pudo.'), $ok ? 'success' : 'error');
        };
        if (!Releases::puedeVer()) $blFin(false, 'No tienes acceso a Releases.');
        $blYo = (int)(Auth::usuario()['id'] ?? 0);
        $blSinPermiso = 'El backlog lo arman el PO del proyecto, su Scrum Master o el administrador.';
        // El calendario de sprints del proyecto: el general o el de su planificación aparte
        $blPidCtx = (int)($_POST['proyecto_id'] ?? 0);
        if (!$blPidCtx && (int)($_POST['id'] ?? 0) > 0 && in_array($accion, ['bl_historia_guardar', 'bl_historia_mover', 'bl_historia_borrar', 'bl_ia_tareas', 'bl_tareas_repartir'], true)) {
            $blPidCtx = (int)(Backlog::historia((int)$_POST['id'])['proyecto_id'] ?? 0);
        }
        Backlog::usarProyecto($blPidCtx);
        try {
            switch ($accion) {
                case 'bl_sprints_conf':
                    if (!Releases::puedeEditar()) $blFin(false, 'Los sprints los configuran los editores de Releases.');
                    Backlog::guardarConf($_POST);
                    $blFin(true, 'Sprints guardados: el calendario se rehízo solo.');

                case 'bl_planificacion':
                    // Una planificación aparte: su propio calendario de sprints para uno o varios proyectos
                    if (!Releases::puedeEditar()) $blFin(false, 'Las planificaciones las configuran los editores de Releases.');
                    $plBl = Backlog::guardarPlanificacion($_POST, $blYo);
                    $blFin(true, 'Planificación «' . $plBl['nombre'] . '» guardada: ' . count($plBl['proyectos']) . ' proyecto(s) con su propio calendario.');

                case 'bl_planificacion_calcular':
                    // La vista previa de la ventana: los sprints con sus fechas, por días hábiles
                    if (!Releases::puedeEditar()) $blFin(false, 'Las planificaciones las configuran los editores de Releases.');
                    try { $relCal = Backlog::releasesDeTexto((string)($_POST['releases_txt'] ?? '')); } catch (RuntimeException $e) { $relCal = []; }
                    $spCal = Backlog::calcularPlan((string)($_POST['inicio'] ?? ''), (int)($_POST['semanas'] ?? 2), max(0, min(Backlog::MAX_SPRINTS_PLAN, (int)($_POST['cantidad'] ?? 0))),
                        ($_POST['modo'] ?? '') === 'semanas' ? 'semanas' : 'habiles', $relCal);
                    $blFin(true, '', ['sprints' => array_values(array_map(fn($s) => ['cod' => $s['codigo'], 'inicio' => $s['inicio'], 'ultimo' => $s['ultimo'], 'habiles' => $s['habiles'], 'releases' => $s['releases'],
                        'feriados' => array_map(fn($f, $nom) => ['fecha' => $f, 'nombre' => $nom], array_keys($s['feriados']), $s['feriados'])], $spCal))]);

                case 'bl_planificacion_borrar':
                    if (!Releases::puedeEditar()) $blFin(false, 'Las planificaciones las configuran los editores de Releases.');
                    Backlog::borrarPlanificacion((string)($_POST['id'] ?? ''), $blYo);
                    $blFin(true, 'Planificación quitada: sus proyectos vuelven al calendario general.');

                case 'bl_ia_tareas':
                    // La IA propone las tareas de una historia; se revisan en el modal y se crean al guardarla
                    $hIa = Backlog::historia((int)($_POST['id'] ?? 0));
                    if (!$hIa) throw new RuntimeException('Esa historia ya no existe.');
                    if (!Backlog::puede((int)$hIa['proyecto_id'])) $blFin(false, $blSinPermiso);
                    if (!is_file(__DIR__ . '/lib/ai/IA.php')) $blFin(false, 'La IA no está instalada en este servidor.');
                    require_once __DIR__ . '/lib/ai/IA.php';
                    require_once __DIR__ . '/lib/ai/IAFunciones.php';
                    if (!IA::lista()) $blFin(false, 'La IA todavía no está configurada (Consola de IA).');
                    // Lo que se está escribiendo en la pantalla manda sobre lo guardado
                    foreach (['titulo', 'como', 'quiero', 'para', 'notas'] as $kIa) if (isset($_POST[$kIa]) && trim((string)$_POST[$kIa]) !== '') $hIa[$kIa] = (string)$_POST[$kIa];
                    $escIa = json_decode((string)($_POST['escenarios_json'] ?? ''), true);
                    if (is_array($escIa) && $escIa) $hIa['escenarios'] = $escIa;
                    $yaIa = array_values(array_filter(array_map(fn($tid) => (string)($tareas->buscar((int)$tid)['titulo'] ?? ''), (array)$hIa['tareas'])));
                    try {
                        $rIa = IAFunciones::tareasHistoria($proyectos->buscar((int)$hIa['proyecto_id']), $hIa, $yaIa);
                    } catch (IAError $e) {
                        $blFin(false, $e->getMessage());
                    }
                    $smIa = ProyectoRepo::scrumDe($proyectos->buscar((int)$hIa['proyecto_id']) ?? []);
                    $blFin(true, count($rIa['tareas']) . ' tarea(s) propuestas.', ['tareas' => array_map(fn($t) => ['titulo' => $t['titulo'], 'descripcion' => (string)($t['descripcion'] ?? ''), 'prioridad' => $t['prioridad']], $rIa['tareas']),
                        'sm' => $smIa ? (string)($miembros->buscar($smIa)['nombre'] ?? '') : '', 'costo' => (float)($rIa['costo'] ?? 0), 'modelo' => (string)($rIa['modelo'] ?? '')]);

                case 'bl_tareas_repartir':
                    // El SM (o el PO o el admin) reparte las tareas de la historia a su equipo
                    $hRep = Backlog::historia((int)($_POST['id'] ?? 0));
                    if (!$hRep) throw new RuntimeException('Esa historia ya no existe.');
                    $pidRep = (int)$hRep['proyecto_id'];
                    if (!Backlog::puede($pidRep)) $blFin(false, $blSinPermiso);
                    $_POST['volver'] = 'historia.php?p=' . $pidRep . '&id=' . (int)$hRep['id'];
                    $pRep = $proyectos->buscar($pidRep);
                    $genteRep = ProyectoRepo::miembrosDe($pRep);
                    $genteRep = array_flip(array_map('intval', $genteRep === null ? array_keys($miembros->mapa()) : array_merge($genteRep, [ProyectoRepo::poDe($pRep), ProyectoRepo::scrumDe($pRep), ProyectoRepo::smRelevoDe($pRep)])));
                    $nRep = 0;
                    foreach ((array)($_POST['rep'] ?? []) as $tidRep => $midRep) {
                        $tidRep = (int)$tidRep; $midRep = (int)$midRep;
                        if (!in_array($tidRep, array_map('intval', (array)$hRep['tareas']), true) || !isset($genteRep[$midRep])) continue;
                        $tRep = $tareas->buscar($tidRep);
                        if (!$tRep || (int)$tRep['proyecto_id'] !== $pidRep) continue;
                        $antesRep = TareaRepo::asignadosDe($tRep);
                        if ($antesRep === [$midRep]) continue;
                        $tareas->actualizar($tidRep, ['asignados' => [$midRep]]);
                        try { notificarSiAsignada($tareas->buscar($tidRep), [$midRep], $antesRep, $proyectos, $miembros); } catch (Throwable $e) { /* ya quedó asignada */ }
                        $nRep++;
                    }
                    $blFin(true, $nRep ? 'Repartidas ' . $nRep . ' tarea(s): a cada quien le llegó el aviso.' : 'No cambió a quién va ninguna tarea.');

                case 'bl_importar':
                    // Las historias que se leyeron del documento (historias_importar.php las
                    // dejó en la sesión) y que se marcaron: al backlog, a su sprint o repartidas
                    require_once __DIR__ . '/lib/backlog/BacklogImport.php';
                    $pidImp = (int)($_POST['proyecto_id'] ?? 0);
                    if (!$proyectos->buscar($pidImp)) throw new RuntimeException('Ese proyecto ya no existe.');
                    if (!Backlog::puede($pidImp)) $blFin(false, $blSinPermiso);
                    $_POST['volver'] = 'historias_importar.php?p=' . $pidImp;
                    $leidoImp = $_SESSION['bl_imp'][$pidImp] ?? null;
                    if (!is_array($leidoImp) || empty($leidoImp['datos']['historias'])) $blFin(false, 'Se perdió el documento leído: súbelo otra vez.');
                    $selImp = array_flip(array_map('intval', (array)($_POST['hu'] ?? [])));
                    // Con sus índices del documento: lo que ya está se reconoce sobre el documento entero
                    // (igual que en la pantalla), así una marcada como «ya está» se pone al día y no se duplica
                    $husImp = array_filter($leidoImp['datos']['historias'], fn($i) => isset($selImp[$i]), ARRAY_FILTER_USE_KEY);
                    if (!$husImp) $blFin(false, 'Marca al menos una historia para importar.');
                    Backlog::usarProyecto($pidImp);
                    // Lo que reconoció el panel y, encima, las parejas que se corrigieron a mano en la revisión
                    $parImp = array_map('intval', array_filter((array)($_POST['par'] ?? []), fn($v) => is_scalar($v)));
                    $prevImp = array_intersect_key(BacklogImport::conParejas($pidImp, $leidoImp['datos']['historias'],
                        BacklogImport::previas($pidImp, $leidoImp['datos']['historias']), $parImp), $husImp);
                    $modoImp = in_array($_POST['modo'] ?? '', ['documento', 'repartir', 'backlog'], true) ? (string)$_POST['modo'] : 'documento';
                    $rImp = BacklogImport::aplicar($pidImp, $husImp, $modoImp, max(1, min(300, (int)($_POST['capacidad'] ?? 0))), $blYo, $prevImp);
                    unset($_SESSION['bl_imp'][$pidImp]);
                    // Se vuelve al release de esas historias
                    $relImp = '';
                    $primeraImp = reset($husImp) ?: [];
                    foreach (Backlog::epicas($pidImp) as $itImp) if ((string)$itImp['codigo'] === (string)($primeraImp['epica'] ?? '')) { $relImp = (string)$itImp['release']; break; }
                    $_POST['volver'] = 'proyecto.php?id=' . $pidImp . ($relImp !== '' ? '&sp_r=' . rawurlencode($relImp) : '') . '#vista-sprints';
                    $msgImp = 'Importadas: ' . $rImp['creadas'] . ' nueva(s)' . ($rImp['actualizadas'] ? ' y ' . $rImp['actualizadas'] . ' puesta(s) al día' : '')
                        . ' · ' . $rImp['en_sprint'] . ' en sprints y ' . $rImp['en_backlog'] . ' en el backlog.';
                    if ($rImp['sin_epica']) $msgImp .= ' Sin ítem del release en este proyecto: ' . implode(', ', array_slice($rImp['sin_epica'], 0, 8)) . ' (quedaron sin épica).';
                    $blFin(true, $msgImp);

                case 'bl_sprint_plan':
                case 'bl_sprint_retro':
                case 'bl_sprint_accion':
                case 'bl_dor_conf':
                    // El sprint del proyecto (sprint.php, lib/backlog/sprint_ui.php): el objetivo y la capacidad, la
                    // retrospectiva y sus acciones, y la Definición de «Lista» (DoR) del proyecto
                    $pidSp = (int)($_POST['proyecto_id'] ?? 0);
                    $codSp = (string)($_POST['sprint'] ?? '');
                    $volverSp = (string)($_POST['volver'] ?? '');
                    // Se vuelve a la pantalla del sprint (la lista de $blFin no la conoce)
                    $finSp = function (bool $ok, string $msg, array $extra = []) use ($blAjax, $blFin, $volverSp): never {
                        if ($blAjax || !preg_match('#^sprint\.php\?[^\s<>"\']*$#', $volverSp)) $blFin($ok, $msg, $extra);
                        redirigir($volverSp, $msg, $ok ? 'success' : 'error');
                    };
                    try {
                        if (!$proyectos->buscar($pidSp)) throw new RuntimeException('Ese proyecto ya no existe.');
                        if (!Backlog::puede($pidSp)) $finSp(false, $blSinPermiso);
                        if ($accion === 'bl_dor_conf') {
                            $dorSp = Backlog::guardarDor($pidSp, !empty($_POST['restaurar']) ? Backlog::DOR_DEFECTO : (array)($_POST['dor'] ?? []), $blYo);
                            $finSp(true, (!empty($_POST['restaurar']) ? 'Volvió la lista de siempre' : 'Definición de «Lista» guardada') . ': ' . count($dorSp) . ' condición(es).');
                        }
                        if (!isset(Backlog::sprints()[$codSp])) throw new RuntimeException('Ese sprint no existe.');
                        // Una acción de la retro como tarea del proyecto: para su responsable y con las
                        // fechas del sprint que sigue a esa retro (o del que va, si ese ya pasó)
                        $tareaSp = function (array $a, string $spOrigen) use ($pidSp, $tareas, $proyectos, $miembros): int {
                            $spsT = Backlog::sprints();
                            $codsT = array_keys($spsT);
                            $iT = array_search($spOrigen, $codsT, true);
                            $sigT = $iT !== false && isset($codsT[$iT + 1]) ? $spsT[$codsT[$iT + 1]] : null;
                            if (!$sigT || $sigT['fin'] < date('Y-m-d')) $sigT = $spsT[Backlog::actual()] ?? null;
                            $flT = $sigT ? Backlog::ultimoHabil($sigT) : '';
                            $fiT = $sigT ? min($flT, max(date('Y-m-d'), $sigT['inicio'])) : '';
                            $tT = $tareas->crear(['proyecto_id' => $pidSp, 'titulo' => mb_substr((string)$a['texto'], 0, 250),
                                'descripcion' => HtmlRico::limpiar('<p>Acción de la retrospectiva del ' . e($spOrigen) . '.</p>'),
                                'prioridad' => 'media', 'fecha_inicio' => $fiT, 'fecha_limite' => $flT,
                                'asignados' => (int)$a['responsable'] > 0 ? [(int)$a['responsable']] : [], 'origen' => '']);
                            try {
                                notificarSiAsignada($tT, TareaRepo::asignadosDe($tT), [], $proyectos, $miembros);
                                sincronizarCalendario($tareas->buscar((int)$tT['id']), $proyectos, $miembros, $tareas);
                            } catch (Throwable $e) { /* la tarea ya quedó creada */ }
                            return (int)$tT['id'];
                        };
                        if ($accion === 'bl_sprint_plan') {
                            Backlog::guardarPlan($pidSp, $codSp, array_intersect_key($_POST, array_flip(['objetivo', 'pts_dia', 'gente'])), $blYo);
                            $finSp(true, 'Planificación del ' . $codSp . ' guardada.');
                        }
                        if ($accion === 'bl_sprint_retro') {
                            $fSp = Backlog::guardarRetro($pidSp, $codSp, $_POST, $blYo, $tareaSp);
                            $finSp(true, 'Retrospectiva del ' . $codSp . ' guardada' . ($fSp['tareas_nuevas'] ? ', con ' . $fSp['tareas_nuevas'] . ' tarea(s) nueva(s)' : '') . '.');
                        }
                        // bl_sprint_accion (planificación del sprint siguiente): cerrar o reabrir una acción, o volverla tarea
                        $aidSp = (string)($_POST['accion_id'] ?? '');
                        $aSp = Backlog::accion($pidSp, $codSp, $aidSp);
                        if (!$aSp) throw new RuntimeException('Esa acción ya no existe.');
                        $queSp = (string)($_POST['que'] ?? '');
                        if ($queSp === 'tarea') {
                            if ((int)($aSp['tarea_id'] ?? 0) > 0) throw new RuntimeException('Esa acción ya tiene su tarea (#' . (int)$aSp['tarea_id'] . ').');
                            $aSp = Backlog::cambiarAccion($pidSp, $codSp, $aidSp, ['tarea_id' => $tareaSp($aSp, $codSp)], $blYo);
                            $finSp(true, 'Tarea #' . (int)$aSp['tarea_id'] . ' creada con la acción.', ['accion_sp' => $aSp]);
                        }
                        if (!in_array($queSp, ['hecha', 'abierta'], true)) throw new RuntimeException('No se entendió qué hacer con la acción.');
                        $aSp = Backlog::cambiarAccion($pidSp, $codSp, $aidSp, ['estado' => $queSp], $blYo);
                        $finSp(true, $queSp === 'hecha' ? 'Acción cerrada.' : 'Acción abierta otra vez.', ['accion_sp' => $aSp]);
                    } catch (RuntimeException $e) {
                        $finSp(false, $e->getMessage());
                    }

                case 'bl_historia_borrar':
                    $hBl = Backlog::historia((int)($_POST['id'] ?? 0));
                    if (!$hBl) throw new RuntimeException('Esa historia ya no existe.');
                    if (!Backlog::puede((int)$hBl['proyecto_id'])) $blFin(false, $blSinPermiso);
                    Backlog::borrar((int)$hBl['id']);
                    $blFin(true, 'Historia ' . $hBl['codigo'] . ' borrada.');

                case 'bl_historia_mover':
                    // Arrastrar en el backlog (otro sprint o posición) o en el tablero (otro estado)
                    $hBl = Backlog::historia((int)($_POST['id'] ?? 0));
                    if (!$hBl) throw new RuntimeException('Esa historia ya no existe.');
                    if (!Backlog::puede((int)$hBl['proyecto_id'])) $blFin(false, $blSinPermiso);
                    $dBl = array_intersect_key($_POST, array_flip(['sprint', 'estado', 'antes_de', 'despues_de']));
                    if (isset($dBl['estado']) && !isset(Backlog::ESTADOS[$dBl['estado']])) throw new RuntimeException('Ese estado no existe.');
                    if (($dBl['sprint'] ?? '') !== '' && !isset(Backlog::sprints()[$dBl['sprint']])) throw new RuntimeException('Ese sprint no existe.');
                    $hBl = Backlog::mover((int)$hBl['id'], $dBl, $blYo);
                    $blFin(true, isset($dBl['estado']) ? $hBl['codigo'] . ': ' . Backlog::ESTADOS[$hBl['estado']][0] . '.'
                        : $hBl['codigo'] . ($hBl['sprint'] !== '' ? ' va en el ' . $hBl['sprint'] . '.' : ' quedó en el backlog.'), ['historia' => $hBl]);

                case 'bl_historia_guardar':
                    $idBl = (int)($_POST['id'] ?? 0);
                    $antesBl = $idBl > 0 ? Backlog::historia($idBl) : null;
                    if ($idBl > 0 && !$antesBl) throw new RuntimeException('Esa historia ya no existe.');
                    $pidHu = $antesBl ? (int)$antesBl['proyecto_id'] : (int)($_POST['proyecto_id'] ?? 0);
                    if (!$proyectos->buscar($pidHu)) throw new RuntimeException('Ese proyecto ya no existe.');
                    if (!Backlog::puede($pidHu)) $blFin(false, $blSinPermiso);
                    // Los diagramas de proceso y documentos que se suben
                    $rechBl = [];
                    $adjBl = guardarAdjuntos('adjuntos', 'hu_', $rechBl);
                    // Tareas nuevas (una por línea) en el proyecto: para quien lleva la historia y con las fechas del sprint
                    $creadasBl = [];
                    $lineasBl = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($_POST['tareas_nuevas'] ?? '')) ?: [])));
                    if ($lineasBl) {
                        $pidBl = $pidHu;
                        $spBl = Backlog::sprints()[(string)($_POST['sprint'] ?? '')] ?? null;
                        $flBl = $spBl ? Backlog::ultimoHabil($spBl) : '';
                        $fiBl = $spBl ? min($flBl, max(date('Y-m-d'), $spBl['inicio'])) : '';
                        $prioBl = (string)($_POST['prioridad'] ?? 'media');
                        if (!isset(Catalogo::prioridades()[$prioBl])) $prioBl = 'media';
                        $respBl = (int)($_POST['responsable'] ?? 0);
                        $tituloHu = trim((string)($_POST['titulo'] ?? ($antesBl['titulo'] ?? '')));
                        foreach (array_slice($lineasBl, 0, 20) as $titBl) {
                            $tBl = $tareas->crear(['proyecto_id' => $pidBl, 'titulo' => mb_substr($titBl, 0, 250),
                                'descripcion' => HtmlRico::limpiar('<p>Para la historia ' . e(($antesBl['codigo'] ?? '') !== '' ? $antesBl['codigo'] . ' · ' : '') . e(mb_substr($tituloHu, 0, 200)) . '</p>'),
                                'prioridad' => $prioBl, 'fecha_inicio' => $fiBl, 'fecha_limite' => $flBl,
                                'asignados' => $respBl > 0 ? [$respBl] : [], 'origen' => '']);
                            try {
                                notificarSiAsignada($tBl, TareaRepo::asignadosDe($tBl), [], $proyectos, $miembros);
                                sincronizarCalendario($tareas->buscar((int)$tBl['id']), $proyectos, $miembros, $tareas);
                            } catch (Throwable $e) { /* la tarea ya quedó creada */ }
                            $creadasBl[] = (int)$tBl['id'];
                        }
                    }
                    // Las que propuso la IA (y se dejaron marcadas en el modal): para el Scrum Master, que las reparte
                    $iaBl = json_decode((string)($_POST['ia_tareas'] ?? ''), true);
                    $smAvisoBl = 0;
                    if (is_array($iaBl) && $iaBl) {
                        $pBl = $proyectos->buscar($pidHu);
                        $smBl = ProyectoRepo::scrumDe($pBl ?? []);
                        $paraBl = $smBl ?: (int)($_POST['responsable'] ?? 0);
                        $spIa = Backlog::sprints()[(string)($_POST['sprint'] ?? '')] ?? null;
                        $flIa = $spIa ? Backlog::ultimoHabil($spIa) : '';
                        $fiIa = $spIa ? min($flIa, max(date('Y-m-d'), $spIa['inicio'])) : '';
                        $codHu = (string)($antesBl['codigo'] ?? '');
                        $titHu = trim((string)($_POST['titulo'] ?? ($antesBl['titulo'] ?? '')));
                        foreach (array_slice($iaBl, 0, 20) as $tIa) {
                            $titIa = mb_substr(trim((string)($tIa['titulo'] ?? '')), 0, 250);
                            if ($titIa === '') continue;
                            $prIa = (string)($tIa['prioridad'] ?? 'media');
                            $tBl = $tareas->crear(['proyecto_id' => $pidHu, 'titulo' => $titIa,
                                'descripcion' => HtmlRico::limpiar(mb_substr((string)($tIa['descripcion'] ?? ''), 0, 3000) . '<p><em>Para la historia ' . e($codHu !== '' ? $codHu . ' · ' : '') . e(mb_substr($titHu, 0, 200)) . '</em></p>'),
                                'prioridad' => isset(Catalogo::prioridades()[$prIa]) ? $prIa : 'media', 'fecha_inicio' => $fiIa, 'fecha_limite' => $flIa,
                                'asignados' => $paraBl > 0 ? [$paraBl] : [], 'origen' => 'ia']);
                            try { sincronizarCalendario($tareas->buscar((int)$tBl['id']), $proyectos, $miembros, $tareas); } catch (Throwable $e) { /* la tarea ya quedó creada */ }
                            $creadasBl[] = (int)$tBl['id'];
                            $smAvisoBl++;
                        }
                        // Un solo aviso al SM (no uno por tarea): que las reparta a su equipo
                        if ($smAvisoBl && $paraBl > 0 && $paraBl !== $blYo) {
                            avisoPanel([$paraBl], 'tarea', 'Hay ' . $smAvisoBl . ' tarea(s) para repartir', ($codHu !== '' ? $codHu . ' · ' : '') . mb_substr($titHu, 0, 120) . ' · ' . (string)($pBl['nombre'] ?? '')
                                . ' · Las armó la IA desde la historia: repártelas a tu equipo.', 'historia.php?p=' . $pidHu . '&id=' . (int)$idBl, $blYo);
                        }
                    }
                    $dBl = $_POST;
                    unset($dBl['tareas_nuevas'], $dBl['ia_tareas'], $dBl['escenarios_json'], $dBl['id'], $dBl['accion'], $dBl['ajax'], $dBl['volver']);
                    $dBl['proyecto_id'] = $pidHu;
                    // Solo las tareas de este proyecto
                    if (isset($dBl['tareas'])) $dBl['tareas'] = array_values(array_filter(array_map('intval', (array)$dBl['tareas']), fn($tid) => ($tt = $tareas->buscar($tid)) && (int)$tt['proyecto_id'] === $pidHu));
                    $dBl['adjuntos_nuevos'] = $adjBl;
                    $dBl['tareas_creadas'] = $creadasBl;
                    $hBl = Backlog::guardar($dBl, $idBl, $blYo);
                    // Sus tareas también suman a la épica (el ítem del release): su avance sale de ahí
                    if ($hBl['item_id'] && $hBl['tareas']) {
                        try { Releases::vincularTareas((int)$hBl['item_id'], $hBl['tareas'], $blYo, true); } catch (Throwable $e) { /* la historia ya quedó */ }
                    }
                    // La pantalla de una historia nueva vuelve a la suya, ya con su número
                    $_POST['volver'] = str_replace('__ID__', (string)(int)$hBl['id'], (string)($_POST['volver'] ?? ''));
                    $blFin(true, 'Historia ' . $hBl['codigo'] . ($idBl ? ' guardada' : ' creada') . ($creadasBl ? ', con ' . count($creadasBl) . ' tarea(s) nueva(s)' : '') . '.'
                        . ($smAvisoBl ? ' Las ' . $smAvisoBl . ' de la IA quedaron para ' . (($smNomBl = (string)($miembros->buscar($paraBl)['nombre'] ?? '')) !== '' ? explode(' ', $smNomBl)[0] : 'el Scrum Master') . ', que las reparte.' : '')
                        . ($rechBl ? ' No se subieron (tipo no permitido): ' . implode(', ', $rechBl) . '.' : ''), ['historia' => $hBl]);
            }
        } catch (RuntimeException $e) {
            $blFin(false, $e->getMessage());
        }

    /* ---------- Respaldo de la configuracion ---------- */

    case 'config_exportar':
        $json = json_encode(Config::all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $nombre = 'innotech-config-' . date('Y-m-d') . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Content-Length: ' . strlen($json));
        header('Cache-Control: no-store');
        echo $json;
        exit;

    case 'config_importar':
        $err = $_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            redirigir('ajustes.php', 'Elige el archivo .json que quieres importar.', 'error');
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            redirigir('ajustes.php', 'El archivo supera el límite del servidor (' . ini_get('upload_max_filesize') . ').', 'error');
        }
        if ($err !== UPLOAD_ERR_OK || empty($_FILES['archivo']['tmp_name'])) {
            redirigir('ajustes.php', 'No se pudo subir el archivo (código ' . $err . ').', 'error');
        }
        $contenido = (string)file_get_contents($_FILES['archivo']['tmp_name']);
        $datos = json_decode($contenido, true);
        if (!is_array($datos) || json_last_error() !== JSON_ERROR_NONE) {
            redirigir('ajustes.php', 'Ese archivo no es un JSON válido de configuración.', 'error');
        }
        $aplicadas = Config::importar($datos);
        if (!$aplicadas) {
            redirigir('ajustes.php', 'El archivo no traía ninguna clave de configuración reconocida.', 'error');
        }
        redirigir('ajustes.php', 'Configuración importada: ' . count($aplicadas) . ' bloque(s) actualizado(s) (' . implode(', ', $aplicadas) . ').');

    /* ---------- WhatsApp (lib/notifications/Whatsapp.php): solo administrador ---------- */
    case 'whatsapp_estado':
        // Lo pide el modal «Ver estado y vincular» de Ajustes cada pocos segundos
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!class_exists('Whatsapp')) { echo json_encode(['ok' => false, 'error' => 'Falta subir lib/notifications/Whatsapp.php.']); exit; }
        $c = Whatsapp::conf();
        if ($c['url'] === '' || $c['token'] === '') {
            echo json_encode(['ok' => false, 'error' => 'Primero guarda la dirección de la pasarela y su token.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $est = Whatsapp::estado();
        echo json_encode(is_string($est) ? ['ok' => false, 'error' => $est] : ['ok' => true] + $est + ['cola' => Whatsapp::resumenCola()], JSON_UNESCAPED_UNICODE);
        exit;

    case 'whatsapp_prueba':
        $volverW = 'ajustes.php#tab-reuniones';
        if (!class_exists('Whatsapp')) redirigir($volverW, 'Falta subir lib/notifications/Whatsapp.php al servidor.', 'error');
        $c = Whatsapp::conf();
        if ($c['url'] === '' || $c['token'] === '') redirigir($volverW, 'Primero guarda la dirección de la pasarela y su token.', 'error');
        $numW = Whatsapp::numeroDe(Auth::usuario() ?? []);
        if ($numW === '') redirigir($volverW, 'Tu ficha no tiene un teléfono válido: ponlo en Mi perfil para recibir la prueba.', 'error');
        $rW = Whatsapp::enviarAhora($numW, "✅ *Prueba de WhatsApp*\nSi te llegó este mensaje, el panel ya puede avisar las reuniones y mandar los códigos para recuperar la contraseña.");
        redirigir($volverW, $rW === true ? 'Listo: te mandamos un WhatsApp de prueba a tu número.' : $rW[1], $rW === true ? 'success' : 'error');

    case 'zoom_prueba':
        if (!Zoom::listo()) {
            redirigir('ajustes.php', 'Primero activa Zoom y guarda Account ID, Client ID y Client Secret.', 'error');
        }
        $r = Zoom::probar();
        if ($r !== true || count(Zoom::cuentas()) === 1) {
            redirigir('ajustes.php#zoom-credenciales', $r === true ? '¡Conexión con Zoom exitosa! Ya puedes crear reuniones.' : 'Zoom: ' . $r, $r === true ? 'success' : 'error');
        }
        // Varias licencias: cada una, con su anfitrión
        $zPruebas = [];
        $zTodas = true;
        foreach (array_keys(Zoom::cuentas()) as $zId) {
            [$zOk, $zMsg] = Zoom::probarCuenta($zId);
            $zTodas = $zTodas && $zOk;
            $zPruebas[] = ($zOk ? '✓ ' : '✗ ') . $zMsg;
        }
        redirigir('ajustes.php#zoom-credenciales', implode(' ', $zPruebas), $zTodas ? 'success' : 'error');

    /* ---------- Reuniones (Zoom) ---------- */

    case 'reunion_crear':
        $reuniones = new ReunionRepo();
        $pid = (int)($_POST['proyecto_id'] ?? 0);
        // proyecto_id = 0: reunión general (agenda.php), de todos o de varios equipos, sin proyecto
        $general = $pid <= 0;
        if ($general) {
            if (!puedeReunionesGenerales()) {
                redirigir('agenda.php', 'Las reuniones generales las crean el administrador y los Scrum Master.', 'error');
            }
            $p = Reuniones::proyectoGeneral();
            $volver = volverAqui('agenda.php');
        } else {
            $p = $proyectos->buscar($pid);
            if (!$p) {
                redirigir('index.php', 'Proyecto no encontrado.', 'error');
            }
            if (!puedeReunionesDelProyecto($pid)) {
                redirigir('proyecto.php?id=' . $pid, 'Solo puedes crear reuniones en tus proyectos.', 'error');
            }
            // Desde la agenda (agenda.php) se vuelve a la agenda; desde el proyecto, a su pestaña
            $volver = volverAqui('proyecto.php?id=' . $pid . '#vista-reuniones');
        }
        // La plataforma la decide el proyecto (si tiene una propia) o Ajustes;
        // lo que pida el formulario solo cuenta si el admin dejo elegir.
        $plataforma = Reuniones::resolverPlataforma($_POST['plataforma'] ?? '', $general ? null : $p);
        if ($plataforma === '') {
            redirigir($volver, 'No hay ninguna plataforma de reuniones configurada. Ve a Ajustes → Reuniones.', 'error');
        }
        $topic  = trim($_POST['topic'] ?? '');
        $inicio = str_replace('T', ' ', trim($_POST['inicio'] ?? ''));   // datetime-local
        $dur    = (int)($_POST['duracion'] ?? Reuniones::duracionDefecto());
        if ($topic === '' || $inicio === '') {
            redirigir($volver, 'Indica el tema y la fecha/hora de la reunión.', 'error');
        }
        // Lo que el asistente ya validó, otra vez aquí: nadie se salta el formulario
        if (mb_strlen($topic) > 120) {
            redirigir($volver, 'El tema es muy largo: déjalo en 120 caracteres o menos.', 'error');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $inicio) || strtotime($inicio) === false) {
            redirigir($volver, 'La fecha y la hora de la reunión no son válidas. Elígelas otra vez.', 'error');
        }
        if (!isset(Reuniones::duraciones()[$dur])) {
            redirigir($volver, 'Elige una de las duraciones de la lista.', 'error');
        }
        [$recurrente, $dias, $hasta, $inicio] = repeticionReunion($_POST, $inicio, $plataforma, $volver);
        reunionNoPasada($inicio, $volver);
        $invitados = invitadosReunion($_POST['invitados'] ?? [], $miembros);
        if ($general && !$invitados) {
            redirigir($volver, 'Invita al menos a una persona: una reunión general no es de ningún proyecto, así que nadie más la vería.', 'error');
        }

        if ($plataforma === 'enlace') {
            // Enlace propio: no se llama a ninguna API, el enlace lo pone quien
            // crea la reunión. Se guarda el detalle, se agenda y se avisa igual;
            // lo único que no habrá es grabación.
            $suUrl = trim($_POST['join_url'] ?? '');
            if (!filter_var($suUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $suUrl)) {
                redirigir($volver, 'Pega el enlace de la reunión (tiene que empezar por https://).', 'error');
            }
            $reu = $reuniones->crear([
                'proyecto_id' => $pid,
                'plataforma'  => 'enlace',
                'creador_id'  => (int)(Auth::usuario()['id'] ?? 0),
                'topic'       => $topic,
                'inicio'      => $inicio,
                'duracion'    => $dur,
                'join_url'    => $suUrl,
                'invitados'   => $invitados,
                'recurrente'  => $recurrente,
                'dias'        => $dias,
                'hasta'       => $hasta,
            ]);
            $donde = 'Reunión creada con tu enlace. No quedará grabada.';
        } elseif ($plataforma === 'meet') {
            // Meet: se crea en el calendario del creador (necesita su Google)
            $yo = Auth::usuario();
            $refresh = (string)($yo['gcal_refresh'] ?? '');
            if ($refresh === '') {
                redirigir($volver, 'Para crear reuniones de Meet, primero conecta tu Google en Mi perfil → "Conectar mi calendario".', 'error');
            }
            $emails = [];
            foreach ($invitados as $mid) {
                $m = $miembros->buscar($mid);
                if ($m && !empty($m['email'])) $emails[] = $m['email'];
            }
            $creada = GoogleCalendar::crearMeet($refresh, [
                'topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur, 'invitados' => $emails,
                'dias'  => $dias,  'hasta'  => $hasta,
            ]);
            if (isset($creada['error'])) {
                $msg = $creada['error'] === 'sin_conexion'
                    ? 'Conecta tu Google en Mi perfil para crear reuniones de Meet.'
                    : $creada['error'];
                redirigir($volver, $msg, 'error');
            }
            $reu = $reuniones->crear([
                'proyecto_id' => $pid,
                'plataforma'  => 'meet',
                'gcal_event'  => (string)($creada['event'] ?? ''),
                'creador_id'  => (int)($yo['id'] ?? 0),
                'topic'       => $topic,
                'inicio'      => $inicio,
                'duracion'    => $dur,
                'join_url'    => (string)($creada['meet'] ?? ''),
                'invitados'   => $invitados,
                'recurrente'  => $recurrente,
                'dias'        => $dias,
                'hasta'       => $hasta,
            ]);
            $donde = 'Reunión de Google Meet creada.';
        } else {
            // Zoom (Server-to-Server)
            if (!Zoom::listo()) {
                redirigir($volver, 'Zoom no está configurado. Ve a Ajustes → Zoom (o crea la reunión con Meet).', 'error');
            }
            // Cada licencia de Zoom, una reunión a la vez: la cuenta elegida o, si no se
            // eligió, la primera libre a esa hora (y en todas sus repeticiones)
            $pedidaZ = (string)($_POST['zoom_cuenta'] ?? '');
            $libreZ = Reuniones::cuentaLibre($inicio, $dur, $recurrente ? $dias : [], $recurrente ? $hasta : '', 0, $pedidaZ);
            if ($libreZ['cuenta'] === null) {
                redirigir($volver, Reuniones::textoSinCuenta($libreZ, $dur, (bool)$recurrente, $pedidaZ, $inicio, $recurrente ? $dias : [], $recurrente ? $hasta : ''), 'error');
            }
            Zoom::usar($libreZ['cuenta']);
            $creada = Zoom::crearReunion([
                'topic' => $topic, 'inicio' => $inicio, 'duracion' => $dur,
                'dias'  => $dias,  'hasta'  => $hasta,
            ]);
            if (isset($creada['error'])) {
                redirigir($volver, $creada['error'], 'error');
            }
            $reu = $reuniones->crear([
                'proyecto_id' => $pid,
                'plataforma'  => 'zoom',
                'zoom_id'     => (string)($creada['id'] ?? ''),
                'creador_id'  => (int)(Auth::usuario()['id'] ?? 0),
                'topic'       => $topic,
                'inicio'      => $inicio,
                'duracion'    => $dur,
                'join_url'    => $creada['join_url'] ?? '',
                'start_url'   => $creada['start_url'] ?? '',
                'password'    => $creada['password'] ?? '',
                'zoom_cuenta' => $libreZ['cuenta'],
                'invitados'   => $invitados,
                'recurrente'  => $recurrente,
                'dias'        => $dias,
                'hasta'       => $hasta,
            ]);
            $donde = 'Reunión creada en Zoom' . (Zoom::varias() ? ' (' . Zoom::nombre($libreZ['cuenta']) . ')' : '') . '.';
        }
        if ($recurrente) {
            $donde .= ' Se repite ' . mb_strtolower(Reuniones::etiqueta($dias)) . ' hasta el ' . $hasta . '.';
        }

        // La deja en el calendario de cada invitado (imprescindible en Zoom)
        $agendados = agendarReunionEnCalendarios($reuniones->buscar((int)$reu['id']), (array)$p, $miembros, $reuniones);

        avisoPanel($invitados, 'reunion', 'Te invitaron a una reunión',
            ($reu['topic'] ?? 'Reunión') . ' · ' . ($reu['inicio'] ?? '') . ' · ' . ($p['nombre'] ?? ''),
            $general ? 'reunion.php?id=' . (int)$reu['id'] : $volver);

        // Avisa a los invitados: con WhatsApp encendido, por WhatsApp (a la cola;
        // por correo a quien no tenga teléfono válido). Si no, por correo.
        $avisados = 0;
        $porWa = 0;
        $paraCorreo = $invitados;
        if (class_exists('Whatsapp') && Whatsapp::activo()) {
            [$porWa, $sinTelWa] = Whatsapp::avisarReunion($reu, $invitados, (array)$p, 'nueva', (int)(Auth::usuario()['id'] ?? 0));
            $paraCorreo = array_map(fn($m) => (int)$m['id'], $sinTelWa);
        }
        if (Mailer::listo()) {
            foreach ($paraCorreo as $mid) {
                $m = $miembros->buscar($mid);
                if ($m && Mailer::notificarReunion($reu, $m, $p) === true) $avisados++;
            }
        }
        redirigir($volver, $donde
            . ($porWa     ? ' ' . $porWa . ' aviso(s) por WhatsApp en camino.' : '')
            . ($avisados  ? ' ' . $avisados . ' invitado(s) notificado(s) por correo.' : '')
            . ($agendados ? ' Agendada en ' . $agendados . ' calendario(s).' : '')
            . (isset($libreZ) ? Reuniones::textoPegada($libreZ) : ''));

    case 'reunion_agenda':
        // El selector de hora: lo que Zoom ya tiene ese día, para pintar en gris los cuartos ocupados
        header('Content-Type: application/json; charset=utf-8');
        $reuA = (int)($_POST['id'] ?? 0) > 0 ? (new ReunionRepo())->buscar((int)$_POST['id']) : null;
        $pidA = $reuA ? (int)$reuA['proyecto_id'] : (int)($_POST['proyecto_id'] ?? 0);
        $platA = $reuA ? (string)($reuA['plataforma'] ?? 'zoom') : Reuniones::resolverPlataforma($_POST['plataforma'] ?? '', $pidA > 0 ? $proyectos->buscar($pidA) : null);
        $fechaA = (string)($_POST['fecha'] ?? '');
        // proyecto_id = 0: la reunión general de la agenda (permiso propio)
        $puedeA = $reuA ? puedeEditarReunion($reuA) : ($pidA > 0 ? puedeReunionesDelProyecto($pidA) : puedeReunionesGenerales());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaA) || $platA !== 'zoom' || !$puedeA) {
            exit('{"ocupado":[]}');
        }
        exit(json_encode(['ocupado' => Reuniones::ocupadoZoom($fechaA, (int)($reuA['id'] ?? 0)),
            // Con varias licencias: cada franja dice cuáles quedan libres
            'cuentas' => array_values(array_map(fn($c) => ['id' => $c['id'], 'nombre' => $c['nombre'], 'color' => $c['color']], Zoom::activas()))],
            JSON_UNESCAPED_UNICODE));

    case 'reunion_choque':
        // Para el formulario de reunión: ¿Zoom está libre a esa hora? Se pregunta al
        // cambiar la fecha, la duración o la repetición, y si choca se bloquea «Crear».
        header('Content-Type: application/json; charset=utf-8');
        $reuC = (int)($_POST['id'] ?? 0) > 0 ? (new ReunionRepo())->buscar((int)$_POST['id']) : null;
        $pidC = $reuC ? (int)$reuC['proyecto_id'] : (int)($_POST['proyecto_id'] ?? 0);
        $platC = $reuC ? (string)($reuC['plataforma'] ?? 'zoom') : Reuniones::resolverPlataforma($_POST['plataforma'] ?? '', $pidC > 0 ? $proyectos->buscar($pidC) : null);
        // proyecto_id = 0: la reunión general de la agenda (permiso propio)
        $puedeC = $reuC ? puedeEditarReunion($reuC) : ($pidC > 0 ? puedeReunionesDelProyecto($pidC) : puedeReunionesGenerales());
        $inicioC = str_replace('T', ' ', trim((string)($_POST['inicio'] ?? '')));
        $durC = (int)($_POST['duracion'] ?? Reuniones::duracionDefecto());
        $serieC = !empty($_POST['recurrente']);
        $diasC = $serieC ? Reuniones::diasValidos($_POST['dias'] ?? []) : [];
        $hastaC = $serieC ? trim((string)($_POST['hasta'] ?? '')) : '';
        if ($serieC && $diasC) $inicioC = Reuniones::primerInicio($inicioC, $diasC);
        // Editando sin tocar el horario: lo que ya estaba no se vuelve a juzgar
        $mismoC = $reuC && $inicioC === (string)($reuC['inicio'] ?? '') && $durC === (int)($reuC['duracion'] ?? 0)
            && $serieC === !empty($reuC['recurrente']) && $hastaC === (string)($reuC['hasta'] ?? '')
            && $diasC === Reuniones::diasValidos($reuC['dias'] ?? []);
        // La cuenta pedida ('' = la que esté libre); al editar, la suya si no se cambió
        $pedidaC = (string)($_POST['zoom_cuenta'] ?? ($reuC ? Reuniones::cuentaDe($reuC) : ''));
        if ($mismoC && $reuC && $pedidaC === Reuniones::cuentaDe($reuC)) exit('{"libre":true}');
        if ($platC !== 'zoom' || !$puedeC || !strtotime($inicioC)) exit('{"libre":true}');
        $libreC = Reuniones::cuentaLibre($inicioC, $durC, $diasC, $hastaC, (int)($reuC['id'] ?? 0), $pedidaC);
        if ($libreC['cuenta'] === null) {
            exit(json_encode(['libre' => false, 'texto' => Reuniones::textoSinCuenta($libreC, $durC, $serieC, $pedidaC, $inicioC, $diasC, $hastaC, (int)($reuC['id'] ?? 0))], JSON_UNESCAPED_UNICODE));
        }
        // Libre: con varias licencias, en cuál va (y si al editar cambia de cuenta, que el enlace cambia)
        $nota = '';
        if (Zoom::varias()) {
            $nota = $reuC && $libreC['cuenta'] !== Reuniones::cuentaDe($reuC)
                ? 'Pasa a ' . Zoom::nombre($libreC['cuenta']) . ': el enlace de la reunión cambia y se avisa a los invitados.'
                : 'Va en ' . Zoom::nombre($libreC['cuenta']) . ($pedidaC === '' ? ', la que está libre a esa hora.' : '.');
        }
        exit(json_encode(['libre' => true, 'cuenta' => $libreC['cuenta'], 'nota' => $nota], JSON_UNESCAPED_UNICODE));

    case 'reunion_editar':
        $reuniones = new ReunionRepo();
        $reu = $reuniones->buscar((int)($_POST['id'] ?? 0));
        if (!$reu) {
            redirigir('index.php', 'Reunión no encontrada.', 'error');
        }
        $pid = (int)$reu['proyecto_id'];
        $general = Reuniones::esGeneral($reu);   // la de la agenda, sin proyecto
        if (!puedeEditarReunion($reu)) {
            redirigir($general ? 'agenda.php' : 'proyecto.php?id=' . $pid, $general
                ? 'Una reunión general la editan el administrador y el Scrum Master que la creó.'
                : 'Solo puedes editar reuniones de tus proyectos.', 'error');
        }
        // Abierto desde el detalle (reunion.php): «volver» lo trae y se regresa ahí (volverAqui: solo páginas del panel)
        $volver = volverAqui($general ? 'agenda.php' : 'proyecto.php?id=' . $pid . '#vista-reuniones');
        $topic = trim($_POST['topic'] ?? '');
        $inicio = str_replace('T', ' ', trim($_POST['inicio'] ?? ''));
        $duracion = (int)($_POST['duracion'] ?? Reuniones::duracionDefecto());
        if ($topic === '' || $inicio === '') {
            redirigir($volver, 'Indica el tema y la fecha/hora de la reunión.', 'error');
        }
        $esMeet = ($reu['plataforma'] ?? 'zoom') === 'meet';
        [$recurrente, $dias, $hasta, $inicio] = repeticionReunion($_POST, $inicio, $esMeet ? 'meet' : 'zoom', $volver);
        // Cambiar el tema o los invitados de una que ya empezó, sí; moverla a una hora que ya pasó, no
        if (substr($inicio, 0, 16) !== substr((string)($reu['inicio'] ?? ''), 0, 16)) reunionNoPasada($inicio, $volver);
        if (mb_strlen($topic) > 120 || strtotime($inicio) === false) {
            redirigir($volver, 'Revisa el tema (hasta 120 caracteres) y la fecha y la hora.', 'error');
        }
        $invitadosAntes = array_map('intval', (array)($reu['invitados'] ?? []));
        $invitados = invitadosReunion($_POST['invitados'] ?? [], $miembros);
        if ($general && !$invitados) {
            redirigir($volver, 'Invita al menos a una persona: una reunión general no es de ningún proyecto, así que nadie más la vería.', 'error');
        }
        // En Zoom, moverla a la hora de otra reunión de su misma cuenta no (sumar invitados a una que ya estaba, sí)
        $cambiaHorario = $inicio !== (string)($reu['inicio'] ?? '') || $duracion !== (int)($reu['duracion'] ?? 0)
            || (bool)$recurrente !== !empty($reu['recurrente']) || (string)$hasta !== (string)($reu['hasta'] ?? '')
            || Reuniones::diasValidos($dias) !== Reuniones::diasValidos($reu['dias'] ?? []);
        $esZoomE = !$esMeet && ($reu['plataforma'] ?? 'zoom') === 'zoom';
        $cuentaAntes = Reuniones::cuentaDe($reu);
        // La cuenta en la que queda: la suya, u otra si se eligió (Zoom no cambia el anfitrión: se crea de nuevo)
        $cuentaPedidaE = (string)($_POST['zoom_cuenta'] ?? $cuentaAntes);
        $cambiaCuenta = $esZoomE && !empty($reu['zoom_id']) && Zoom::listo() && $cuentaPedidaE !== '' && $cuentaPedidaE !== $cuentaAntes
            && isset(Zoom::activas()[$cuentaPedidaE]);
        $cuentaE = $cambiaCuenta ? $cuentaPedidaE : $cuentaAntes;
        if ($esZoomE && ($cambiaHorario || $cambiaCuenta)) {
            $libreE = Reuniones::cuentaLibre($inicio, $duracion, $recurrente ? $dias : [], $recurrente ? $hasta : '', (int)$reu['id'], $cuentaE);
            if ($libreE['cuenta'] === null) {
                redirigir($volver, Reuniones::textoSinCuenta($libreE, $duracion, (bool)$recurrente, $cuentaE, $inicio, $recurrente ? $dias : [], $recurrente ? $hasta : '', (int)$reu['id']), 'error');
            }
        }

        // Actualiza en la plataforma correspondiente
        if ($esMeet && !empty($reu['gcal_event'])) {
            $creador = $miembros->buscar((int)($reu['creador_id'] ?? 0));
            $refresh = (string)($creador['gcal_refresh'] ?? (Auth::usuario()['gcal_refresh'] ?? ''));
            $emails = [];
            foreach ($invitados as $mid) {
                $m = $miembros->buscar($mid);
                if ($m && !empty($m['email'])) $emails[] = $m['email'];
            }
            $ok = GoogleCalendar::actualizarMeet($refresh, (string)$reu['gcal_event'], [
                'topic' => $topic, 'inicio' => $inicio, 'duracion' => $duracion,
                'dias'  => $dias,  'hasta'  => $hasta, 'invitados' => $emails,
            ]);
            if ($ok !== true) {
                redirigir($volver, $ok, 'error');
            }
        } elseif (!empty($reu['zoom_id']) && Zoom::listo() && $cambiaCuenta) {
            // A otra licencia: Zoom no cambia el anfitrión de una reunión, así que se crea
            // en la cuenta nueva y se borra la de antes. El enlace cambia: se avisa a todos.
            Zoom::usar($cuentaE);
            $nuevaZ = Zoom::crearReunion(['topic' => $topic, 'inicio' => $inicio, 'duracion' => $duracion, 'dias' => $dias, 'hasta' => $hasta]);
            if (isset($nuevaZ['error'])) {
                redirigir($volver, $nuevaZ['error'], 'error');
            }
            Zoom::usarDe($reu);
            Zoom::eliminarReunion((string)$reu['zoom_id']);
            $reuniones->actualizar((int)$reu['id'], [
                'zoom_id' => (string)($nuevaZ['id'] ?? ''), 'join_url' => (string)($nuevaZ['join_url'] ?? ''),
                'start_url' => (string)($nuevaZ['start_url'] ?? ''), 'password' => (string)($nuevaZ['password'] ?? ''), 'zoom_cuenta' => $cuentaE,
            ]);
        } elseif (!empty($reu['zoom_id']) && Zoom::listo()) {
            Zoom::usarDe($reu);
            $ok = Zoom::actualizarReunion((string)$reu['zoom_id'], [
                'topic' => $topic, 'inicio' => $inicio, 'duracion' => $duracion,
                'dias'  => $dias,  'hasta'  => $hasta,
            ]);
            if ($ok !== true) {
                redirigir($volver, $ok, 'error');
            }
        }
        // ¿Cambió algo que los invitados tengan que saber? (para avisarles por WhatsApp)
        $cambioReu = $cambiaCuenta || $topic !== (string)($reu['topic'] ?? '') || $inicio !== (string)($reu['inicio'] ?? '')
            || $duracion !== (int)($reu['duracion'] ?? 0) || (bool)$recurrente !== !empty($reu['recurrente'])
            || (string)$hasta !== (string)($reu['hasta'] ?? '')
            || Reuniones::diasValidos($dias) !== Reuniones::diasValidos($reu['dias'] ?? []);
        $reuniones->actualizar((int)$reu['id'], [
            'topic'      => $topic,
            'inicio'     => $inicio,
            'duracion'   => $duracion,
            'invitados'  => $invitados,
            'recurrente' => $recurrente,
            'dias'       => $dias,
            'hasta'      => $hasta,
        ]);
        // Reagenda las copias: la hora, la repeticion o los invitados pudieron cambiar
        $pReu = $general ? Reuniones::proyectoGeneral() : $proyectos->buscar($pid);
        agendarReunionEnCalendarios($reuniones->buscar((int)$reu['id']), (array)$pReu, $miembros, $reuniones);
        // Avisa solo a los invitados NUEVOS
        $nuevos = array_diff($invitados, $invitadosAntes);
        $avisados = 0;
        $p = $pReu;
        $reuActual = $reuniones->buscar((int)$reu['id']);
        avisoPanel($nuevos, 'reunion', 'Te invitaron a una reunión',
            ($reuActual['topic'] ?? 'Reunión') . ' · ' . ($reuActual['inicio'] ?? '') . ' · ' . ($p['nombre'] ?? ''),
            $general ? 'reunion.php?id=' . (int)$reu['id'] : $volver);
        // Con WhatsApp: los nuevos reciben la invitación y los que ya estaban, el cambio.
        // Por correo (WhatsApp apagado o sin teléfono válido), solo los nuevos, como siempre.
        $porWa = 0;
        $paraCorreo = $nuevos;
        if (class_exists('Whatsapp') && Whatsapp::activo() && $reuActual) {
            $yoReu = (int)(Auth::usuario()['id'] ?? 0);
            [$porWa, $sinTelWa] = Whatsapp::avisarReunion($reuActual, $nuevos, (array)$p, 'nueva', $yoReu);
            $paraCorreo = array_map(fn($m) => (int)$m['id'], $sinTelWa);
            if ($cambioReu) {
                [$nCambio, $sinTelCambio] = Whatsapp::avisarReunion($reuActual, array_intersect($invitados, $invitadosAntes), (array)$p, 'cambio', $yoReu);
                $porWa += $nCambio;
                // Pasó a otra cuenta de Zoom: el enlace es otro; quien no tiene WhatsApp, por correo
                if ($cambiaCuenta) $paraCorreo = array_merge($paraCorreo, array_map(fn($m) => (int)$m['id'], $sinTelCambio));
            }
        } elseif ($cambiaCuenta) {
            // Sin WhatsApp: el enlace nuevo les llega por correo a los que ya estaban
            $paraCorreo = array_merge($paraCorreo, array_intersect($invitados, $invitadosAntes));
        }
        if ($paraCorreo && $p && Mailer::listo()) {
            foreach ($paraCorreo as $mid) {
                $m = $miembros->buscar((int)$mid);
                if ($m && Mailer::notificarReunion($reuActual, $m, $p) === true) $avisados++;
            }
        }
        redirigir($volver, 'Reunión actualizada.'
            . ($cambiaCuenta ? ' Pasó a ' . Zoom::nombre($cuentaE) . ': el enlace cambió y se avisó a los invitados.' : '')
            . ($porWa ? ' ' . $porWa . ' aviso(s) por WhatsApp en camino.' : '')
            . ($avisados ? ' ' . $avisados . ' invitado(s) nuevo(s) notificado(s) por correo.' : '')
            . (isset($libreE) && is_array($libreE) ? Reuniones::textoPegada($libreE) : ''));

    case 'reunion_transcripcion':
        // Descarga la transcripción de la reunión como .md con contexto, para
        // pasársela a Claude (resúmenes, tareas, decisiones).
        $reuniones = new ReunionRepo();
        $reu = $reuniones->buscar((int)($_POST['id'] ?? 0));
        if (!$reu) {
            redirigir('index.php', 'Reunión no encontrada.', 'error');
        }
        if (!puedeVerReunion($reu)) {
            redirigir('index.php', 'Esa reunión no está disponible para ti.', 'error');
        }
        $volver = Reuniones::esGeneral($reu) ? 'reunion.php?id=' . (int)$reu['id'] : 'proyecto.php?id=' . $reu['proyecto_id'] . '#vista-reuniones';

        // Transcripción de UN día (ocurrencia de una serie) o de la reunión; de Drive
        $ocurrenciaT = Reuniones::esRecurrente($reu) ? trim((string)($_POST['ocurrencia'] ?? '')) : '';
        $tr = transcripcionReunion($reu, $ocurrenciaT);
        if ($tr['estado'] !== 'ok') {
            redirigir($volver, $tr['msg'], $tr['estado'] === 'error' ? 'error' : 'info');
        }
        $p = Reuniones::proyectoDe($reu);
        $nombres = [];
        foreach ((array)($reu['invitados'] ?? []) as $mid) {
            $m = $miembros->buscar((int)$mid);
            if ($m) $nombres[] = $m['nombre'];
        }
        $cab = '# Transcripción de reunión — ' . ($reu['topic'] ?? '') . "\n\n"
            . (!empty($p['general']) ? 'Reunión general' : 'Proyecto: ' . ($p['nombre'] ?? '')) . "\n"
            . 'Fecha: ' . ($ocurrenciaT !== '' ? $ocurrenciaT : ($reu['inicio'] ?? '')) . "\n"
            . ($nombres ? 'Participantes: ' . implode(', ', $nombres) . "\n" : '')
            . "\nContexto para Claude: esto es la transcripción automática (Zoom) de una reunión "
            . "del equipo de InnoTech Hub. Úsala para resumir lo hablado, decisiones y tareas pendientes. "
            . "Las tareas del panel se referencian con su #id.\n\n---\n\n";
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(($reu['topic'] ?? 'reunion') . ($ocurrenciaT !== '' ? '-' . $ocurrenciaT : '')));
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="transcripcion-' . trim($slug, '-') . '.md"');
        header('Cache-Control: no-store');
        echo $cab . $tr['texto'];
        exit;

    case 'reunion_eliminar':
        $reuniones = new ReunionRepo();
        $reu = $reuniones->buscar((int)($_POST['id'] ?? 0));
        if ($reu && !puedeEditarReunion($reu)) {
            redirigir(Reuniones::esGeneral($reu) ? 'agenda.php' : 'proyecto.php?id=' . (int)$reu['proyecto_id'], Reuniones::esGeneral($reu)
                ? 'Una reunión general la eliminan el administrador y el Scrum Master que la creó.'
                : 'Solo puedes eliminar reuniones de tus proyectos.', 'error');
        }
        if ($reu) {
            // Con WhatsApp: si le quedaba alguna fecha por delante, los invitados se enteran
            // de que se canceló, y se quita de la cola lo que faltaba (el recordatorio)
            if (class_exists('Whatsapp') && Whatsapp::activo()) {
                Whatsapp::quitarDeReunion((int)$reu['id']);
                if (Whatsapp::quedaPorDelante($reu)) {
                    Whatsapp::avisarReunion($reu, (array)($reu['invitados'] ?? []), (array)Reuniones::proyectoDe($reu),
                        'cancelada', (int)(Auth::usuario()['id'] ?? 0));
                }
            }
            // Las copias en los calendarios de los invitados se van con ella
            borrarCopiasReunion($reu, $miembros);
            if (($reu['plataforma'] ?? 'zoom') === 'meet' && !empty($reu['gcal_event'])) {
                $creador = $miembros->buscar((int)($reu['creador_id'] ?? 0));
                $refresh = (string)($creador['gcal_refresh'] ?? (Auth::usuario()['gcal_refresh'] ?? ''));
                GoogleCalendar::borrarEvento($refresh, (string)$reu['gcal_event']);
            } elseif (!empty($reu['zoom_id']) && Zoom::listo()) {
                Zoom::usarDe($reu);
                Zoom::eliminarReunion($reu['zoom_id']);
            }
            $reuniones->eliminar((int)$reu['id']);
            // Desde el detalle se vuelve a la suite del proyecto (o a su historial); volverAqui solo deja páginas del panel
            redirigir(volverAqui(Reuniones::urlLista($reu)), 'Reunión eliminada.');
        }
        redirigir('index.php', 'Reunión no encontrada.', 'error');

    /* ---------- Deploys: "los cambios ya están arriba" ---------- */

    case 'deploy_registrar':
        // Un solo botón: la fecha y la hora las pone el servidor. Lo único que
        // elige el encargado es a qué proyectos afecta esta subida — una misma
        // subida suele tocar varios— y, si quiere, una nota corta. Saturar a
        // quien sube los cambios es la forma de que deje de marcarlo.
        if (!puedeDesplegar()) {
            redirigir('index.php', 'No estás como encargado de los despliegues.', 'error');
        }
        $volverDep = ($_POST['volver'] ?? '') === 'index' ? 'index.php' : 'deploys.php';

        // A qué proyectos afecta. El encargado lo elige al registrar, en el
        // modal, marcado por defecto todo lo que el administrador configuró:
        // quien sube un solo microservicio desmarca el resto, y quien sube
        // todo confirma y ya. El campo 'elegidos' distingue "no marcó ninguno"
        // —que es un error y hay que decírselo— de una petición sin lista
        // (la tira vieja, o un enlace directo), donde valen los configurados.
        $cfgDep   = configDeploys();
        $eligio   = !empty($_POST['elegidos']);
        $pedidos  = (array)($_POST['proyectos'] ?? []);
        if (!$pedidos && $eligio) {
            redirigir($volverDep, 'Marca al menos un proyecto para registrar la subida.', 'error');
        }
        if (!$pedidos) {
            $pedidos = $cfgDep['proyectos']
                ?: array_map(fn($pp) => (int)$pp['id'], $proyectos->todos());
        }
        $pidsDep = [];
        foreach ($pedidos as $pidRaw) {
            $pidDep = (int)$pidRaw;
            if ($pidDep <= 0 || isset($pidsDep[$pidDep])) continue;
            if (!$proyectos->buscar($pidDep) || !proyectoConDeploys($pidDep)) continue;
            $pidsDep[$pidDep] = true;
        }
        $pidsDep = array_keys($pidsDep);
        if (!$pidsDep) {
            redirigir($volverDep, 'No hay proyectos configurados para despliegues. Elígelos en Ajustes → Despliegues.', 'error');
        }

        // Lo que sube este despliegue: las tareas ya completadas de esos
        // proyectos que ningún despliegue anterior se llevó. Una tarea
        // terminada anoche entra sola en la subida de esta mañana, que es como
        // trabaja el equipo.
        $finalesDep = Catalogo::estadosFinales();
        $pendientesDep = [];
        foreach ($pidsDep as $pidDep) {
            foreach ($tareas->delProyecto($pidDep) as $t) {
                if (!in_array($t['estado'] ?? '', $finalesDep, true)) continue;
                if ((int)($t['deploy_id'] ?? 0) > 0) continue;
                $pendientesDep[] = (int)$t['id'];
            }
        }

        $deploysRepo = new DeployRepo();
        $nuevoDep = $deploysRepo->crear([
            'proyectos' => $pidsDep,
            'autor_id'  => (int)(Auth::usuario()['id'] ?? 0),
            'entorno'   => $cfgDep['entorno'],
            // Hasta 1500: las notas de la versión (a mano o con IA) van por líneas.
            'nota'      => mb_substr(trim(str_replace("\r", '', (string)($_POST['nota'] ?? ''))), 0, 1500),
            'tareas'    => $pendientesDep,
        ]);
        foreach ($pendientesDep as $tid) {
            $tDepE = $tareas->buscar($tid);
            $tareas->actualizar($tid, [
                'deploy_id'     => (int)$nuevoDep['id'],
                'desplegada_en' => $nuevoDep['fecha'],
            // Subida = en el servidor de pruebas (lo que ya se marcó desplegado se queda así)
            ] + (($tDepE['entrega'] ?? '') === 'desplegado' ? [] : ['entrega' => 'pruebas']));
        }
        // Se lleva los builds de GitLab en cola de esos proyectos y avisa a todos (lib/deploys/Cronograma.php)
        if (is_file(__DIR__ . '/lib/deploys/Cronograma.php')) {
            require_once __DIR__ . '/lib/deploys/Cronograma.php';
            try { Cronograma::alRegistrarAMano($nuevoDep); } catch (Throwable $e) { /* el registro ya quedó */ }
        }
        // El mensaje dice A QUÉ se registró, por su alias: "en 3 proyectos" no
        // le sirve de nada a quien acaba de subir ms-academico y quiere estar
        // seguro de que marcó ese y no otro.
        $nDep = count($pendientesDep);
        $comoSeLlaman = array_map(function ($pidDep) use ($proyectos) {
            $pDep = $proyectos->buscar($pidDep);
            return aliasDeploy($pidDep) ?: ($pDep['nombre'] ?? ('#' . $pidDep));
        }, $pidsDep);
        redirigir($volverDep, 'Subida registrada a las ' . substr($nuevoDep['fecha'], 11, 5)
            . ' en ' . implode(', ', $comoSeLlaman)
            . ($nDep ? ' con ' . $nDep . ' tarea' . ($nDep === 1 ? '' : 's') . '.' : '. No había tareas nuevas completadas.'));

    case 'deploy_eliminar':
        // Solo el administrador, y las tareas vuelven a quedar "sin subir":
        // si se borra el registro por error, el PO no puede quedarse creyendo
        // que algo está arriba cuando no lo está.
        $depRepo = new DeployRepo();
        $dep = $depRepo->buscar((int)($_POST['id'] ?? 0));
        if (!$dep) {
            redirigir('deploys.php', 'Ese despliegue ya no existe.', 'error');
        }
        foreach (DeployRepo::tareasDe($dep) as $tid) {
            $t = $tareas->buscar($tid);
            if ($t && (int)($t['deploy_id'] ?? 0) === (int)$dep['id']) {
                $tareas->actualizar($tid, ['deploy_id' => 0, 'desplegada_en' => '']
                    + (($t['entrega'] ?? '') === 'pruebas' ? ['entrega' => ''] : []));
            }
        }
        $depRepo->eliminar((int)$dep['id']);
        redirigir('deploys.php', 'Despliegue eliminado.');

    /* ---------- Firma de documentos (lib/firmas/Firmas.php) ----------
       Cada quien guarda SU firma; los documentos los crea cualquiera y en cada
       acción se comprueba por dentro quién puede qué (su turno, su documento). */
    case 'firma_mia_guardar':
        $yoF = Auth::usuario();
        $volverF = volverAqui('perfil.php#mi-firma');
        $bytesF = '';
        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', trim((string)($_POST['firma_png'] ?? '')), $mF)) {
            $bytesF = (string)base64_decode($mF[1], true);
        } elseif (($_FILES['firma_archivo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($_FILES['firma_archivo']['tmp_name'])) {
            $bytesF = (string)file_get_contents($_FILES['firma_archivo']['tmp_name']);
        }
        $rF = Firmas::guardarMiFirma((int)$yoF['id'], $bytesF);
        if ($rF !== true) redirigir($volverF, $rF, 'error');
        redirigir($volverF, 'Tu firma quedó guardada. Solo tú la puedes usar, al pulsar «Firmar».');

    /* ---------- Informe semanal de actividades (lib/firmas/InformeSemanal.php) ---------- */
    case 'informes_conf':
        // Solo el administrador (no está en $accionesDeCualquiera)
        $revI = [];
        foreach ([0, 1] as $iI) {
            $uI = (int)($_POST['revisores'][$iI]['uid'] ?? 0);
            if ($uI > 0) $revI[] = ['uid' => $uI, 'rol' => mb_substr(trim((string)($_POST['revisores'][$iI]['rol'] ?? '')), 0, 60) ?: ($iI ? 'Aprobado por' : 'Revisado por'),
                                    'cargo' => mb_substr(trim((string)($_POST['revisores'][$iI]['cargo'] ?? '')), 0, 120)];
        }
        $horaI = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['hora'] ?? '')) ? (string)$_POST['hora'] : '16:00';
        InformeSemanal::guardarConf([
            'activo'    => !empty($_POST['activo']),
            'personas'  => array_values(array_unique(array_filter(array_map('intval', (array)($_POST['personas'] ?? []))))),
            'revisores' => $revI,
            'avisar'    => array_values(array_unique(array_filter(array_map('intval', (array)($_POST['avisar'] ?? []))))),
            'dia'       => max(1, min(5, (int)($_POST['dia'] ?? 5))),
            'dia_mes'   => max(1, min(28, (int)($_POST['dia_mes'] ?? 1))),
            'hora'      => $horaI,
            'ia'        => !empty($_POST['ia']),
        ]);
        $cI = InformeSemanal::conf();
        redirigir('firmas_param.php?tab=informes', $cI['activo']
            ? 'Listo. Cada ' . mb_strtolower(InformeSemanal::DIAS[$cI['dia']]) . ' a las ' . $cI['hora'] . ' se arman los informes de ' . count($cI['personas']) . ($cI['personas'] && count($cI['personas']) === 1 ? ' persona.' : ' personas.')
            : 'Guardado. Los informes semanales están apagados.');

    case 'informes_catalogo':
        // Solo el administrador: el catálogo de justificaciones y observaciones del informe semanal
        $nCatI = InformeSemanal::guardarCatalogo($_POST);
        redirigir('firmas_param.php?tab=informes', 'Catálogo guardado: ' . $nCatI . ($nCatI === 1 ? ' motivo.' : ' motivos.'));

    /* ---------- Parámetros de firmas: coordinaciones y cargos (solo el administrador) ---------- */
    case 'firma_coord_guardar':
        $nomC = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['nombre'] ?? ''))), 0, 60);
        if ($nomC === '') redirigir('firmas_param.php', 'Escribe el nombre de la coordinación.', 'error');
        $idC = preg_replace('/[^a-z0-9-]/', '', (string)($_POST['id'] ?? ''));
        $revC = [];
        foreach ((array)($_POST['revisores'] ?? []) as $rvC) {
            $uC = (int)($rvC['uid'] ?? 0);
            if ($uC <= 0) continue;
            $revC[] = ['uid' => $uC, 'rol' => mb_substr(trim((string)($rvC['rol'] ?? '')), 0, 60) ?: 'Revisado por', 'cargo' => mb_substr(trim((string)($rvC['cargo'] ?? '')), 0, 120)];
        }
        $lista = Firmas::coordinaciones();
        $nuevaC = ['id' => $idC, 'nombre' => $nomC, 'personas' => array_values(array_unique(array_filter(array_map('intval', (array)($_POST['personas'] ?? []))))), 'revisores' => $revC];
        $esta = false;
        foreach ($lista as $kC => $cC) {
            if ($idC !== '' && $cC['id'] === $idC) { $lista[$kC] = $nuevaC; $esta = true; }
        }
        if (!$esta) {
            $nuevaC['id'] = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nomC) ?: 'coord')), '-') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            $lista[] = $nuevaC;
        }
        Firmas::guardarCoordinaciones($lista);
        redirigir('firmas_param.php', $esta ? 'Coordinación «' . $nomC . '» actualizada.' : 'Coordinación «' . $nomC . '» creada.');

    case 'firma_coord_eliminar':
        $idC = (string)($_POST['id'] ?? '');
        Firmas::guardarCoordinaciones(array_values(array_filter(Firmas::coordinaciones(), fn($cC) => $cC['id'] !== $idC)));
        redirigir('firmas_param.php', 'Coordinación eliminada.');

    case 'firma_cargo_guardar':
        $uC = (int)($_POST['uid'] ?? 0);
        $mC = $miembros->buscar($uC);
        if (!$mC) redirigir('firmas_param.php?tab=cargos', 'Esa persona ya no está en el equipo.', 'error');
        $limpioC = fn(string $k, int $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST[$k] ?? ''))), 0, $n);
        $miembros->actualizar($uC, ['cargo_firma' => $limpioC('cargo_firma', 120), 'titulo_firma' => $limpioC('titulo_firma', 20), 'nombre_firma' => $limpioC('nombre_firma', 80)]);
        redirigir('firmas_param.php?tab=cargos', 'Cargo de ' . $mC['nombre'] . ' guardado.');

    case 'informes_generar':
        // El administrador: los de esta semana, ya (los que falten)
        @set_time_limit(300);
        $cI = InformeSemanal::conf();
        $mapaI = $miembros->mapa();
        $hechosI = 0; $erroresI = [];
        foreach ($cI['personas'] as $uI) {
            if (!isset($mapaI[$uI]) || MiembroRepo::deBaja($mapaI[$uI])) continue;
            $rI = InformeSemanal::generar($mapaI[$uI], null, (int)Auth::usuario()['id']);
            if (is_string($rI)) $erroresI[] = $mapaI[$uI]['nombre'] . ': ' . $rI; elseif (empty($rI['_ya'])) $hechosI++;
        }
        if (!$cI['personas']) redirigir('firmas.php', 'Primero elige quiénes hacen informe (Informes semanales).', 'error');
        redirigir('firmas.php?tab=todos', $erroresI ? 'Algunos no se pudieron armar. ' . implode(' · ', $erroresI)
            : ($hechosI ? 'Listo: ' . $hechosI . ($hechosI === 1 ? ' informe nuevo' : ' informes nuevos') . ' de esta semana. A cada persona le avisamos para que lo revise y lo firme.'
                        : 'Ya estaban todos los informes de esta semana.'), $erroresI ? 'error' : 'success');

    case 'informe_generar_mio':
        $yoI = Auth::usuario();
        if (!in_array((int)$yoI['id'], InformeSemanal::conf()['personas'], true)) redirigir('firmas.php', 'Tu informe semanal no está activado. Pídeselo al administrador.', 'error');
        @set_time_limit(120);
        $rI = InformeSemanal::generar($yoI, null, (int)$yoI['id']);
        if (is_string($rI)) redirigir('firmas.php', $rI, 'error');
        redirigir('firma.php?id=' . $rI['id'], 'Tu informe de esta semana está listo. Revísalo y fírmalo.');

    case 'informe_editar':
        $yoI = Auth::usuario();
        $docI = Firmas::buscar((int)($_POST['id'] ?? 0));
        if (!$docI || !Firmas::puedeGestionar($docI, $yoI)) redirigir('firmas.php', 'Solo la persona del informe (o un administrador) puede corregirlo.', 'error');
        $rI = InformeSemanal::editarContenido($docI, $yoI, $_POST);
        if ($rI === true && InformeSemanal::$quitadas !== '') redirigir('firma.php?id=' . $docI['id'], 'Informe actualizado. ' . InformeSemanal::$quitadas, 'warning');
        redirigir('firma.php?id=' . $docI['id'], $rI === true ? 'Informe actualizado.' : $rI, $rI === true ? 'success' : 'error');

    case 'firma_cert_guardar':
        // «Mi firma» → Firma electrónica: se comprueba el .p12 con su contraseña y se guarda cifrado (la contraseña no)
        $yoF = Auth::usuario();
        $volverF = volverAqui('perfil.php#mi-firma');
        if (($_FILES['p12']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['p12']['tmp_name'])) {
            redirigir($volverF, 'Elige tu archivo de firma electrónica (.p12 o .pfx).', 'error');
        }
        if ((int)$_FILES['p12']['size'] > 200 * 1024) redirigir($volverF, 'Ese archivo es demasiado grande para ser una firma electrónica.', 'error');
        $p12F = (string)file_get_contents($_FILES['p12']['tmp_name']);
        try {
            $certF = PdfFirmas::abrirCertificado($p12F, (string)($_POST['clave_cert'] ?? ''));
        } catch (Throwable $e) {
            redirigir($volverF, $e->getMessage(), 'error');
        }
        if (!Firmas::recordarCert((int)$yoF['id'], $p12F, mb_substr(basename((string)$_FILES['p12']['name']), 0, 120), $certF['cn'], $certF['emisor'], $certF['hasta'] ? date('Y-m-d', $certF['hasta']) : '')) {
            redirigir($volverF, 'No se pudo guardar el archivo de firma. Inténtalo de nuevo.', 'error');
        }
        redirigir($volverF, 'Tu firma electrónica quedó cargada hasta que cierres sesión (' . $certF['cn'] . ($certF['hasta'] ? ', vence el ' . date('d/m/Y', $certF['hasta']) : '') . '). Al firmar, elige «Firma electrónica» y escribe tu contraseña.');

    case 'firma_cert_olvidar':
        Firmas::olvidarCert((int)Auth::usuario()['id']);
        redirigir(volverAqui('firmas.php'), 'Borramos tu archivo de firma electrónica de esta sesión. La próxima vez cárgalo de nuevo.');

    case 'firma_mia_quitar':
        Firmas::quitarMiFirma((int)Auth::usuario()['id']);
        redirigir('perfil.php#mi-firma', 'Quitamos tu firma. Los documentos que ya firmaste la conservan.');

    case 'firma_doc_crear':
        $yoF = Auth::usuario();
        $tituloF = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['titulo'] ?? ''))), 0, 160);
        if ($tituloF === '') redirigir('firmas.php', 'Escribe el título del documento.', 'error');
        $firmF = Firmas::firmantesDe((array)($_POST['firmantes'] ?? []));
        if (is_string($firmF)) redirigir('firmas.php', $firmF, 'error');
        $subF = Firmas::leerSubida((array)($_FILES['pdf'] ?? []));
        if (is_string($subF)) redirigir('firmas.php', $subF, 'error');
        $docF = Firmas::crear($yoF, $tituloF, $subF, $firmF, !empty($_POST['enviar']));
        redirigir('firma.php?id=' . $docF['id'], !empty($_POST['enviar'])
            ? (Firmas::esMiTurno(Firmas::buscar((int)$docF['id']) ?? [], (int)$yoF['id']) ? 'Documento creado. Te toca firmar primero.' : 'Documento enviado a firmar. Le avisamos a quien le toca.')
            : 'Documento guardado como borrador. Envíalo a firmar cuando esté listo.');

    case 'firma_doc_editar':
    case 'firma_doc_enviar':
    case 'firma_doc_firmar':
    case 'firma_doc_rechazar':
    case 'firma_doc_eliminar':
        $yoF = Auth::usuario();
        $docF = Firmas::buscar((int)($_POST['id'] ?? 0));
        if (!$docF || !Firmas::puedeVer($docF, $yoF)) redirigir('firmas.php', 'Ese documento ya no existe o no participas en él.', 'error');
        $aquiF = 'firma.php?id=' . $docF['id'];
        if (in_array($accion, ['firma_doc_editar', 'firma_doc_enviar', 'firma_doc_eliminar'], true) && !Firmas::puedeGestionar($docF, $yoF)) {
            redirigir($aquiF, 'Solo quien creó el documento (o un administrador) puede hacer eso.', 'error');
        }
        if ($accion === 'firma_doc_editar') {
            $tituloF = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['titulo'] ?? ''))), 0, 160);
            if ($tituloF === '') redirigir($aquiF, 'Escribe el título del documento.', 'error');
            $firmF = Firmas::firmantesDe((array)($_POST['firmantes'] ?? []));
            if (is_string($firmF)) redirigir($aquiF, $firmF, 'error');
            $subF = null;
            if (($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $subF = Firmas::leerSubida((array)$_FILES['pdf']);
                if (is_string($subF)) redirigir($aquiF, $subF, 'error');
            }
            $rF = Firmas::editar($docF, $yoF, $tituloF, $firmF, $subF);
            redirigir($aquiF, $rF === true ? 'Cambios guardados.' : $rF, $rF === true ? 'success' : 'error');
        }
        if ($accion === 'firma_doc_enviar') {
            $rF = Firmas::enviar($docF, $yoF);
            if ($rF !== true) redirigir($aquiF, $rF, 'error');
            $docF = Firmas::buscar((int)$docF['id']) ?? $docF;
            redirigir($aquiF, Firmas::esMiTurno($docF, (int)$yoF['id']) ? 'Enviado. Te toca firmar primero.' : 'Enviado a firmar. Le avisamos a quien le toca.');
        }
        if ($accion === 'firma_doc_firmar' && ($docF['estado'] ?? '') === 'borrador' && Firmas::puedeGestionar($docF, $yoF)
            && (int)($docF['firmantes'][0]['uid'] ?? 0) === (int)$yoF['id']) {
            // «Firmar y enviar» (el informe semanal, por ejemplo): se envía y se firma de una vez
            $rF = Firmas::enviar($docF, $yoF);
            if ($rF !== true) redirigir($aquiF, $rF, 'error');
            $docF = Firmas::buscar((int)$docF['id']) ?? $docF;
        }
        if ($accion === 'firma_doc_firmar' && ($_POST['modo'] ?? '') === 'electronica') {
            // Con el certificado .p12/.pfx: el que sube ahora o el que dejó recordado
            $p12F = '';
            $nombreP12 = '';
            if (($_FILES['p12']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($_FILES['p12']['tmp_name'])) {
                if ((int)$_FILES['p12']['size'] > 200 * 1024) redirigir($aquiF, 'Ese archivo es demasiado grande para ser una firma electrónica (.p12 o .pfx).', 'error');
                $p12F = (string)file_get_contents($_FILES['p12']['tmp_name']);
                $nombreP12 = mb_substr(basename((string)$_FILES['p12']['name']), 0, 120);
            } else {
                $p12F = Firmas::leerCert((int)$yoF['id']);
            }
            if ($p12F === '') redirigir($aquiF, 'Carga tu archivo de firma electrónica (.p12 o .pfx).', 'error');
            $fallosF = array_filter((array)($_SESSION['firma_fallos'] ?? []), fn($t) => $t > time() - 600);
            if (count($fallosF) >= 5) redirigir($aquiF, 'Demasiados intentos con la contraseña equivocada. Espera unos minutos y vuelve a intentarlo.', 'error');
            $claveF = (string)($_POST['clave_cert'] ?? '');
            $rF = Firmas::firmarElectronica($docF, $yoF, $p12F, $claveF);
            if ($rF !== true) {
                if (str_contains($rF, 'contraseña')) { $fallosF[] = time(); $_SESSION['firma_fallos'] = $fallosF; }
                redirigir($aquiF, $rF, 'error');
            }
            unset($_SESSION['firma_fallos']);
            if ($nombreP12 !== '' && !empty($_POST['recordar'])) {
                $certF = PdfFirmas::abrirCertificado($p12F, $claveF);
                Firmas::recordarCert((int)$yoF['id'], $p12F, $nombreP12, $certF['cn'], $certF['emisor'], $certF['hasta'] ? date('Y-m-d', $certF['hasta']) : '');
            }
            $docF = Firmas::buscar((int)$docF['id']) ?? $docF;
            redirigir($aquiF, ($docF['estado'] ?? '') === 'firmado' ? 'Firmaste con tu certificado. Con tu firma quedó firmado por todos.' : 'Firmaste con tu certificado. Le avisamos a quien sigue.');
        }
        if ($accion === 'firma_doc_firmar') {
            // Se confirma con la contraseña de entrada; quien entra solo con Google marca la casilla
            if (!empty($yoF['pass_hash'])) {
                $fallosF = (array)($_SESSION['firma_fallos'] ?? []);
                $fallosF = array_filter($fallosF, fn($t) => $t > time() - 600);
                if (count($fallosF) >= 5) redirigir($aquiF, 'Demasiados intentos con la contraseña equivocada. Espera unos minutos y vuelve a intentarlo.', 'error');
                if (!password_verify((string)($_POST['clave'] ?? ''), (string)$yoF['pass_hash'])) {
                    $fallosF[] = time();
                    $_SESSION['firma_fallos'] = $fallosF;
                    redirigir($aquiF, 'La contraseña no es correcta. No se firmó.', 'error');
                }
                unset($_SESSION['firma_fallos']);
            } elseif (empty($_POST['confirmo'])) {
                redirigir($aquiF, 'Marca la casilla para confirmar que firmas.', 'error');
            }
            $rF = Firmas::firmar($docF, $yoF);
            if ($rF !== true) redirigir($aquiF, $rF, 'error');
            $docF = Firmas::buscar((int)$docF['id']) ?? $docF;
            redirigir($aquiF, ($docF['estado'] ?? '') === 'firmado' ? 'Firmaste. Con tu firma quedó firmado por todos.' : 'Firmaste. Le avisamos a quien sigue.');
        }
        if ($accion === 'firma_doc_rechazar') {
            $rF = Firmas::rechazar($docF, $yoF, (string)($_POST['motivo'] ?? ''));
            redirigir($aquiF, $rF === true ? 'Observaste el documento. Le avisamos a quien lo elaboró para que lo corrija.' : $rF, $rF === true ? 'success' : 'error');
        }
        $rF = Firmas::eliminar($docF, $yoF);
        if ($rF !== true) redirigir($aquiF, $rF, 'error');
        redirigir('firmas.php', 'Documento eliminado.');

    case 'firma_masiva':
        // Firma masiva (coordinación, subgerencia o cualquiera con varios pendientes): firma con su firma gráfica
        // todos los documentos seleccionados donde esté en turno, confirmando una sola vez.
        $yoM = Auth::usuario();
        $idsM = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))))));
        if (!$idsM) redirigir('firmas.php#turno', 'No seleccionaste ningún documento.', 'error');
        if (!empty($yoM['pass_hash'])) {
            $fallosM = array_filter((array)($_SESSION['firma_fallos'] ?? []), fn($t) => $t > time() - 600);
            if (count($fallosM) >= 5) redirigir('firmas.php#turno', 'Demasiados intentos con la contraseña equivocada. Espera unos minutos.', 'error');
            if (!password_verify((string)($_POST['clave'] ?? ''), (string)$yoM['pass_hash'])) {
                $fallosM[] = time(); $_SESSION['firma_fallos'] = $fallosM;
                redirigir('firmas.php#turno', 'La contraseña no es correcta. No se firmó nada.', 'error');
            }
            unset($_SESSION['firma_fallos']);
        } elseif (empty($_POST['confirmo'])) {
            redirigir('firmas.php#turno', 'Marca la casilla para confirmar que firmas.', 'error');
        }
        if (!Firmas::tieneFirma((int)$yoM['id'])) redirigir('firmas.php#turno', 'Primero guarda tu firma gráfica en «Mi firma».', 'error');
        $okM = $noM = 0;
        foreach (array_slice($idsM, 0, 60) as $idM) {
            $dM = Firmas::buscar($idM);
            if (!$dM || !Firmas::puedeVer($dM, $yoM) || !Firmas::esMiTurno($dM, (int)$yoM['id'])) { $noM++; continue; }
            // El informe propio en borrador: se envía y se firma de una vez (como en la pantalla del documento)
            if (($dM['estado'] ?? '') === 'borrador' && Firmas::puedeGestionar($dM, $yoM) && (int)($dM['firmantes'][0]['uid'] ?? 0) === (int)$yoM['id']) {
                if (Firmas::enviar($dM, $yoM) !== true) { $noM++; continue; }
                $dM = Firmas::buscar($idM) ?? $dM;
            }
            if (Firmas::firmar($dM, $yoM) === true) $okM++; else $noM++;
        }
        redirigir('firmas.php#turno', $okM ? 'Firmaste ' . $okM . ' documento(s)' . ($noM ? ' · ' . $noM . ' no se pudieron (no era tu turno o faltaba algo)' : '') . '.'
            : 'No se pudo firmar ninguno' . ($noM ? ' (' . $noM . ' no estaban en tu turno o faltaba tu firma)' : '') . '.', $okM ? 'success' : 'error');

    default:
        redirigir('index.php', 'Acción no reconocida.', 'error');
}
