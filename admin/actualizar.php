<?php
/**
 * Actualizar el panel después de subir una versión nueva: UN solo comando.
 *
 *   php admin/actualizar.php                 deja todo listo (se puede repetir sin riesgo)
 *   php admin/actualizar.php --seco          solo dice qué haría, sin escribir nada
 *   php admin/actualizar.php --openai=sk-… --gemini=AIza…
 *                                            además guarda esas claves de IA (cifradas)
 *
 * Las claves también se leen de las variables de entorno OPENAI_API_KEY y
 * GEMINI_API_KEY. Nunca se escriben en este archivo ni en el repositorio.
 *
 * Sin terminal (hosting solo por FTP): entra como administrador a
 * admin/actualizar.php y pulsa «Actualizar ahora». Hace lo mismo.
 *
 * Qué hace, en orden:
 *  1. Revisa que el servidor tenga lo necesario (PHP 8, SQLite, OpenSSL, cURL, zlib, mbstring).
 *  2. Revisa que estén subidos todos los archivos de esta versión, y que no
 *     haya quedado alguno viejo (los que faltan o están desactualizados, los nombra).
 *  3. Revisa los permisos de escritura (data/, uploads/) y que data/ siga cerrada a la web.
 *  4. Crea las tablas nuevas: notificaciones, pedidos entre equipos y consumo de IA.
 *  5. Semilla de IA: modelos con sus precios de referencia y qué modelo usa cada
 *     función (con su respaldo), sin pisar lo que ya se haya cambiado en la
 *     Consola de IA; crea la llave con la que se cifran las claves.
 *  6. Resume lo que conviene revisar: portada de cada proyecto, quién no tiene
 *     teléfono (se le pedirá al entrar) y qué proyectos tienen PO de relevo.
 *  7. Vacía la caché de PHP (OPcache) para que el servidor use los archivos nuevos.
 */
$esCli = PHP_SAPI === 'cli';
require_once __DIR__ . '/lib/core/bootstrap.php';
if (!$esCli) Auth::requiereAdmin();

/* ---------- Registro de lo que va pasando ---------- */
$pasos = [];          // [titulo, [[nivel, texto], ...]]
$hayError = false;
function paso(string $titulo): void { global $pasos; $pasos[] = [$titulo, []]; }
function nota(string $nivel, string $texto): void
{
    global $pasos, $hayError;
    $pasos[count($pasos) - 1][1][] = [$nivel, $texto];
    if ($nivel === 'error') $hayError = true;
}

/* ---------- Opciones ---------- */
$opc = ['seco' => false, 'openai' => '', 'gemini' => ''];
if ($esCli) {
    foreach (array_slice($argv, 1) as $a) {
        if ($a === '--seco' || $a === '--dry-run') $opc['seco'] = true;
        elseif (preg_match('/^--(openai|gemini)=(.+)$/', $a, $mm)) $opc[$mm[1]] = trim($mm[2]);
    }
    $opc['openai'] = $opc['openai'] ?: trim((string)getenv('OPENAI_API_KEY'));
    $opc['gemini'] = $opc['gemini'] ?: trim((string)getenv('GEMINI_API_KEY'));
}
$ejecutar = $esCli || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

function actualizarPanel(array $opc): void
{
    $seco = $opc['seco'];
    $dir  = __DIR__;

    /* 1. Servidor */
    paso('Servidor');
    version_compare(PHP_VERSION, '8.0.0', '>=')
        ? nota('ok', 'PHP ' . PHP_VERSION)
        : nota('error', 'PHP ' . PHP_VERSION . ': el panel necesita PHP 8.0 o más nuevo.');
    $ext = [
        'pdo_sqlite' => ['error', 'la base de datos del panel (data/panel.sqlite)'],
        'openssl'    => ['aviso', 'cifrar las claves de IA y conectar el correo InnoTech (sin él no aparece el correo)'],
        'dom'        => ['aviso', 'mostrar los correos con su formato (sin él se leen como texto)'],
        'curl'       => ['aviso', 'llamar a OpenAI y Gemini (sin él se usa un método más lento)'],
        'zlib'       => ['aviso', 'generar los reportes en PowerPoint y Word comprimidos'],
        'mbstring'   => ['error', 'textos con tildes y eñes'],
    ];
    foreach ($ext as $e => [$nivel, $para]) {
        extension_loaded($e) ? nota('ok', 'Extensión ' . $e) : nota($nivel, 'Falta la extensión ' . $e . ': se usa para ' . $para . '.');
    }

    /* 2. Archivos de esta versión */
    paso('Archivos de esta versión');
    $archivos = [
        'actualizar.php', 'ia.php', 'notificaciones.php', 'pedidos.php', 'reporteria.php', '.htaccess',
        'assets/ds.css', 'assets/ds.js', 'assets/ia.js', 'assets/admin.css', 'assets/admin.js',
        'assets/fonts/Inter-Variable.woff2', 'assets/fonts/PlusJakartaSans-Variable.woff2',
        'lib/ai/IA.php', 'lib/ai/IAFunciones.php', 'lib/notifications/Notificaciones.php', 'lib/tasks/Pedidos.php',
        'lib/reports/Reporte.php', 'lib/reports/ReporteDocx.php', 'lib/reports/ReportePptx.php', 'lib/reports/reporte_documento.php',
        'lib/reporteria/plantilla-pptx.json', 'lib/reporteria/plantilla-docx.json', 'lib/reporteria/semilla.json',
        'lib/reporteria/logo-color.png', 'lib/reporteria/logo-blanco.png',
        'iconos/OfficeEditing/Reporteria.svg', 'iconos/DS/ds-requerimiento.svg',
        'lib/mail/Correo.php', 'lib/mail/correo_vista.php', 'assets/entrada.js',
        'lib/notifications/Push.php', 'sw.js', 'manifest.webmanifest', 'scripts/cron_correo.php', 'scripts/.htaccess',
        'iconos/pwa/icono-192.png', 'iconos/pwa/icono-512.png', 'iconos/pwa/icono-maskable-512.png',
        'iconos/pwa/apple-touch-180.png', 'iconos/pwa/insignia-96.png',
        'tutoriales.php', 'lib/help/Tutoriales.php', 'lib/requirements/ReqCorreo.php', 'lib/requirements/ReqSeguimiento.php', 'scripts/arreglar_tildes.php', 'lib/releases/releases_ui.php', 'lib/integrations/CPanel.php', 'buzones.php', 'assets/buzones.js', 'lib/mail/CorreoCopias.php',
        'iconos/DS/ds-programadores.svg', 'iconos/DS/ds-analistas.svg', 'iconos/DS/ds-procesos.svg', 'iconos/ilustraciones/procesos.svg', 'iconos/DS/ds-design-system.svg', 'iconos/ilustraciones/design-system.svg', 'agenda.php', 'assets/agenda.css', 'assets/invitados.js', 'iconos/DS/ds-reuniones.svg', 'assets/req-reparto.css', 'assets/req-reparto.js', 'lib/requirements/req_avisos.php', 'assets/navidad.css', 'assets/navidad.js', 'assets/navidad/santa.js', 'assets/navidad/three.min.js', 'iconos/navidad/logo-gorro.png',
        'firmas.php', 'firma.php', 'firma_archivo.php', 'firmas_param.php', 'assets/firmas.css', 'assets/firmas.js', 'iconos/DS/ds-pdf.svg', 'iconos/DS/ds-firma.svg', 'iconos/DS/ds-editar-cuadro.svg', 'iconos/DS/ds-ver-documento.svg', 'iconos/DS/ds-eliminar-bote.svg', 'iconos/DS/ds-ver-cambiar.svg',
        'lib/firmas/PdfFirmas.php', 'lib/firmas/HojaFirmas.php', 'lib/firmas/Qr.php', 'lib/firmas/Firmas.php', 'lib/firmas/firmas_ui.php', 'lib/firmas/InformeSemanal.php', 'lib/firmas/InformePdf.php', 'lib/firmas/plantilla/innotech-logo.png', 'lib/firmas/plantilla/innotech-pie.png', 'iconos/ilustraciones/crm.svg', 'scripts/seed_crm.php', 'tablero_equipos.php',
        'lib/notifications/Whatsapp.php', 'scripts/cron_whatsapp.php',
        // APIs de los proyectos (apis.php): la página, su lógica, el catálogo de proveedores, el JS y un logo de muestra
        // Año nuevo · año viejo (Ajustes → Identidad)
        'assets/anionuevo.css', 'assets/anionuevo.js', 'assets/anionuevo/monigote3d.js', 'assets/anionuevo/monigote.png',
        'apis.php', 'lib/apis/Apis.php', 'lib/apis/proveedores.php', 'assets/apis.js', 'assets/apis/openai.svg',
        'diseno.php', 'diseno_archivo.php', 'lib/design/Diseno.php', 'assets/diseno.js', 'iconos/DS/ds-abrir-afuera.svg', 'iconos/DS/ds-paleta.svg', 'lib/team/Perfiles.php', 'lib/dashboard/ResumenPerfil.php', 'lib/dashboard/resumen_perfil.php', 'lib/dashboard/Gestion.php', 'gestion.php', 'gestion_persona.php', 'assets/gestion.js', 'iconos/DS/ds-apple.svg', 'iconos/DS/ds-windows.svg', 'iconos/DS/ds-linux.svg', 'planificacion.php', 'lib/planning/PlanEstrategico.php', 'assets/planificacion.js', 'assets/apis/zoom-app.svg', 'claude_licencias.php', 'claude_uso_api.php', 'lib/ai/ClaudeUso.php', 'assets/claude_licencias.js', 'iconos/DS/ds-claude.svg', 'codigo.php', 'lib/security/Codigo.php', 'lib/security/Secretos.php', 'scripts/cron_codigo.php',
        // Mesa de ayuda (mesa_ayuda.php): la página, su lógica y sus estilos
        'mesa_ayuda.php', 'lib/support/MesaAyuda.php', 'assets/mesa.css', 'assets/mesa.js', 'assets/teams.svg', 'iconos/DS/ds-soporte.svg',
        // Actividades complementarias (actividades.php): tareas y requerimientos propios, participaciones y su validación
        'actividades.php', 'lib/tasks/Actividades.php', 'lib/tasks/actividades_ui.php', 'assets/actividades.css', 'assets/actividades.js', 'iconos/DS/ds-estado-check-cuadro.svg',
        'correo.php', 'manifest-correo.webmanifest',
        'iconos/pwa/correo-192.png', 'iconos/pwa/correo-512.png', 'iconos/pwa/correo-apple-180.png', 'iconos/pwa/correo-maskable-512.png', 'iconos/pwa/app-correo.svg', 'iconos/ilustraciones/ia-mascota.svg',
        'iconos/ilustraciones/equipo-programadores.svg', 'iconos/ilustraciones/equipo-analistas.svg',
        'equipos.php', 'iconos/DS/ds-disenadores.svg', 'iconos/ilustraciones/equipo-disenadores.svg',
        'iconos/Equipos/eq-programacion.svg', 'iconos/Equipos/eq-analistas.svg', 'iconos/Equipos/eq-disenadores.svg',
        'iconos/Archivos/adj-pdf.svg', 'iconos/Archivos/adj-excel.svg', 'iconos/Archivos/adj-word.svg', 'iconos/Archivos/adj-ppt.svg', 'iconos/Archivos/adj-imagen.svg', 'iconos/Archivos/adj-otro.svg', 'iconos/ilustraciones/correo-bandeja.svg',
        'lib/meetings/ZoomDrive.php', 'zoom_drive.php', 'scripts/cron_zoom_drive.php', 'lib/mail/TareasCorreo.php', 'tarea_traza.php', 'requerimiento.php', 'reunion_entrar.php', 'api.php', 'lib/core/ApiToken.php', 'lib/tasks/ContextoTareas.php', 'lib/tasks/Traspaso.php', 'video.php', 'assets/codex.svg', 'assets/copilot.svg',
        'lib/releases/Releases.php', 'releases.php', 'assets/releases.js', 'assets/rl-graficos.js', 'assets/apexcharts.min.js', 'lib/backlog/Backlog.php', 'lib/backlog/backlog_ui.php', 'assets/backlog.js', 'historia.php', 'lib/backlog/BacklogImport.php', 'historias_importar.php', 'analitica.php', 'assets/analitica.js', 'assets/analitica.css', 'sprint.php', 'lib/backlog/sprint_ui.php', 'assets/sprint.js', 'lib/whiteboard/PizarraHU.php', 'assets/pizarra-hu.js', 'assets/pizarra-hu.css', 'iconos/Pizarra/pz-historia.svg', 'iconos/Pizarra/pz-ilustracion.svg', 'iconos/Pizarra/pz-linea-recta.svg', 'iconos/Pizarra/pz-linea-curva.svg', 'iconos/Pizarra/pz-linea-codo.svg', 'scripts/seed_releases.php', 'scripts/mover_items.php', 'calendario.php', 'lib/releases/Feriados.php', 'colorimetria.php', 'lib/releases/Colorimetria.php', 'lib/releases/colorimetria_ui.php', 'iconos/DS/ds-estado-alerta.svg', 'iconos/DS/ds-estado-critico.svg', 'iconos/DS/ds-estado-insignia-alerta.svg', 'iconos/DS/ds-estado-pregunta.svg', 'iconos/DS/ds-estado-pausado.svg', 'iconos/DS/ds-estado-cumple.svg', 'iconos/DS/ds-estado-check-cuadro.svg', 'iconos/DS/ds-estado-check-octagono.svg', 'iconos/DS/ds-estado-finalizado.svg', 'iconos/DS/ds-estado-sin-medicion.svg', 'iconos/DS/ds-estado-sin-iniciar.svg', 'semillas/releases-siau-ube-v08.1.json', 'semillas/.htaccess',
        'lib/firmas/Sello.php', 'lib/deploys/Cronograma.php', 'scripts/cron_deploys.php', 'lib/integrations/GitLab.php', 'lib/deploys/deploy_tira.php', 'deploys.php', 'assets/sonidos/correo.mp3', 'assets/sonidos/reunion.mp3', 'lib/dashboard/resumen_tira.php', 'resumen.php', 'lib/dashboard/ResumenPersona.php', 'lib/whiteboard/Pizarra.php', 'pizarra_api.php', 'pizarra.php', 'assets/pizarra.js', 'assets/pizarra.css', 'iconos/Pizarra/pz-pizarra.svg', 'iconos/Pizarra/pz-traer.svg', 'iconos/Pizarra/pz-calculadora.svg', 'iconos/Pizarra/pz-atras.svg', 'reuniones.php', 'reunion.php', 'lib/meetings/reuniones_ui.php', 'videoteca.php', 'notas.php', 'notas_api.php', 'nota_ver.php', 'lib/whiteboard/Notas.php', 'assets/notas.js', 'assets/notas.css', 'iconos/Notas/nt-fijar.svg', 'iconos/Notas/nt-color.svg', 'iconos/Notas/nt-compartir.svg', 'iconos/Notas/nt-nueva.svg',
    ];
    $faltan = array_values(array_filter($archivos, fn($f) => !is_file($dir . '/' . $f)));
    $faltan ? nota('error', 'Faltan por subir: ' . implode(', ', $faltan) . '.') : nota('ok', count($archivos) . ' archivos principales en su lugar');

    $nNexo = count(glob($dir . '/iconos/nexo/*.webp') ?: []);
    $nNexo >= 40 ? nota('ok', $nNexo . ' poses de Nexo (iconos/nexo)') : nota('error', 'Solo hay ' . $nNexo . ' imágenes de Nexo en iconos/nexo: falta subir la carpeta completa (40).');
    $nIconos = count(glob($dir . '/iconos/DS/ds-*.svg') ?: []);
    $nIconos >= 131 ? nota('ok', $nIconos . ' íconos del sistema (iconos/DS)') : nota('error', 'Solo hay ' . $nIconos . ' íconos en iconos/DS: falta subir la carpeta completa (131).');
    $ilus = ['notificaciones-vacio', 'reportes-vacio', 'instructores-equipo', 'asistente-ia', 'sin-resultados-cursos', 'curso-sin-modulos',
             'banco-vacio', 'sin-ordenes', 'error-amable', 'construccion', 'despliegue', 'universidad-agraria', 'ingles',
             'unidad-educativa', 'academico', 'talento-humano', 'financiero', 'mesa-ayuda', 'sitios-web', 'asistente-virtual',
             'app-movil', 'emprendimiento', 'entrada-colaborativo', 'entrada-equipo', 'entrada-reunion', 'entrada-crm',
             'entrada-avance', 'correo-sincronizar', 'releases-tablero', 'releases-release', 'releases-equipos', 'releases-revisiones',
             'releases-hitos', 'releases-importar'];
    $faltanIlus = array_values(array_filter($ilus, fn($n) => !is_file($dir . '/iconos/ilustraciones/' . $n . '.svg')));
    $faltanIlus ? nota('error', 'Faltan ilustraciones en iconos/ilustraciones: ' . implode(', ', $faltanIlus) . '.') : nota('ok', count($ilus) . ' ilustraciones (portadas y estados vacíos)');

    // Un archivo subido a medias o de la versión anterior se reconoce por lo que le falta adentro
    $marcas = [
        // Grupos de correo (Cuentas de correo → Grupos)
        'buzones.php'       => ['MiembroRepo::deBaja($m)', 'bz-dlg-grupo', 'grupo_guardar'],
        'lib/integrations/CPanel.php' => ['function guardarGrupo', 'CPANEL_PRUEBA'],
        'assets/buzones.js' => ['data-bz-grupo-nuevo'],
        'lib/core/UI.php'        => ['\'vida_claude\' => max(100', '\'herr_libres\' => $si(\'herr_libres\')', '?? 40000)))', 'data-v3d=', "'vida'     => max(100", 'data-an-pirotecnia', 'function anioNuevo', 'href="claude_licencias.php"', 'href="gestion.php"', "'ds-gitlab'", "'codigo.php', 'codigo'", 'href="planificacion.php"', 'data-plegado="1"><?php', "UI::icono('ds-paleta')", "'diseno.php', 'diseno'", ' por confirmar', 'actividades.php', 'mesa_ayuda.php', 'ds-sq--correo', "'apis.php', 'apis'", 'data-pegar', 'data-hp-cuentas', 'function celdaEstadoTarea', "'crm'                 => 'CRM", "'design-system'       => 'Design System", '<b>clic derecho</b> cierra', 'est-pill estado-', 'public static function volver(', 'col-tokens', 'colorimetria.php', 'calendario.php', 'fa-money-bill-wave', 'Mi espacio', 'sb-atajos', "'ia-estrellas'", 'notas.php', 'PASOS_OBSERVACION', 'dialogTelefonoHtml', 'atributosPagina', 'selectorPortada', 'barraSuperior', 'TELEFONO_PATRON', "'app-movil'", 'entradaArte', 'data-push-modal', 'tutoriales.php', 'data-correo-n-menu', 'modalAviso', 'iconoEquipo', 'function nexo', 'nexo:descansando', 'releases.php', 'SIDEBAR_RECOGIDO', 'navGrupo', 'stroke-width="1.9"', 'Qué tiene que saber', 'buzones.php', 'function menuRadial', 'rad-aguja', '$icono: el del', 'PASOS_DETALLE_TAREA', 'PASOS_EDITAR_TAREA', 'data-icono', 'PASOS_ASISTENTE', 'function selectorHora', 'assets/invitados.js', 'title="Agenda de reuniones"', 'public static function navidad(', 'assets/navidad.css', 'data-nv-santa', 'logo-gorro.png', 'assets/firmas.css', 'Firmas::porFirmar', 'firmas_param.php'],
        'lib/notifications/Notificaciones.php' => ["'licencia'      => ['Licencias de Claude'", "'codigo'        => ['Cuidado del código'", "'diseno'        => ['Recursos de diseño', 'paleta'", "'actividad'     => ['Actividad complementaria'", "'mesa'          => ['Mesa de ayuda'", "'video'         => ['Video'", "'recordatorio'", "'reunion_pronto'", 'Push::avisar', 'function pendientes', "'deploy'", "'release'", "'firma'         =>"],
        'lib/notifications/Push.php'      => ['push_claves', 'estadoPagina', 'atributosPagina'],
        'sw.js'             => ['meca-push', 'clavePanel'],
        'scripts/cron_correo.php'   => ['MesaAyuda::avisar', 'recordatorios de Mis notas', 'avisarRecordatorios', 'recordarProximas', 'Notif::pendientes', 'ReqCorreo', 'CorreoCopias', 'Cronograma::paso', 'cronCallado', 'Releases::paso', 'ReqSeguimiento::paso', 'InformeSemanal::tick'],
        'scripts/cron_zoom_drive.php' => ['cronCallado'],
        'tarea_traza.php'   => ['Se la traspasaron', 'participacionesEn', "'entrega'   =>", 'equipos_imp', 'impedimentos', 'inicio_real', 'commits_api'],
        'reunion_entrar.php' => ['reunion_ingresos', 'puedeVerReunion($reu)', 'Reuniones::urlLista($reu)'],
        'api.php'            => ['apiLicencias', 'entregaDe', 'MCH_API', 'r=commit', 'case \'req_terminar\':', 'case \'requerimientos\':', 'case \'propia\':', 'case \'req_propio\':'],
        'lib/core/ApiToken.php'   => ['function miembro', 'function anotarUso'],
        'scripts/cron_whatsapp.php' => ['cronCallado'],
        'scripts/cron_deploys.php' => ['cronCallado'],
        'bandeja.php'       => ['requerimiento.php?id='],
        'requerimiento.php' => ['también el admin, si es uno de los responsables', 'rq-cierre__imgs', 'rq-grid', 'req_obs_estado', 'dialogoEditarReq', 'req-reparto.js'],
        'colaborador.php'   => ['Traspaso::casilla', 'mb-baja-traspaso', 'dlg-baja', 'kp-tiles'],
        'scripts/cron_recordatorios.php' => ['Feriados::hoy', 'cronCallado', "'id' => (int)(\$r['id']"],
        'lib/core/Models.php'    => ['function compartidaCon', "'propia' => 'tarea propia'", 'function smRelevoDe', 'function darDeBaja', 'function marcarAvisado', 'function proyectosDe', 'class VideoExternoRepo', 'cierre_adjuntos', "'zoom_cuenta' => preg_replace", 'function correccionesDe', 'function entregaDe', 'function equiposDe', "'impedimento']", 'function correosAvisos', 'function respaldos', 'ds-programadores', 'ds-design-system', 'telefonoValido', 'ds-disenadores', "'origen'", 'function agregadaPor', 'function agregarColaborador', 'function cambiosHistoria', 'function colaboradoresDe(array $t)', 'function mezclar(array $def', 'desde Claude Code', "'cancelado'  => ['Cancelado'", "', desde Claude Code'"],
        'assets/mesa.css'           => ['.page-head:has(~ .ma-pagina)', 'max-width: 1760px'],
        'lib/team/Perfiles.php'     => ['function enfoque', 'coord_procesos', 'function gente', 'function puedePlanificar'],
        'lib/planning/PlanEstrategico.php' => ['function armarConIA', 'function aRequerimiento', 'function urlCrearReunion'],
        'claude_licencias.php' => ['ClaudeUso::tablero', 'dlg-cl-conectar', 'ClaudeUso::AVISO'],
        'claude_uso_api.php' => ['ApiToken::miembro', 'ClaudeUso::instalador', "r'] ?? '') === 'codigo'"],
        'lib/ai/ClaudeUso.php' => ['function ofrecer', 'function empresa', 'function instalador', 'MCHUB_LOCAL'],
        'codigo.php' => ['Codigo::snapshot', 'cd-lista', 'Secretos en el código', 'Secretos::hallazgos'],
        'lib/security/Codigo.php' => ['function refrescar', 'function registrarLocal', 'function scriptLocal'],
        'lib/security/Secretos.php' => ['function revisar', 'function escanearCommit', 'function tapar'],
        'planificacion.php' => ['zoom-app.svg', 'pe-ac--naranja', 'PlanEstrategico::semana', 'dlg-pe-ia', 'mc-iconbtn--verde" data-pe-nuevo'],
        'gestion.php' => ['Gestion::rendimiento', 'gx-cifras', 'gx-graf', 'gx-rank', 'gestion_persona.php?id='],
        'gestion_persona.php' => ['InformeSemanal::datos', 'Proyectos a los que contribuye', 'gxd-kpi'],
        'lib/dashboard/Gestion.php' => ['function rendimiento', 'function cuando', 'flojo', 'también aparece'],
        'assets/planificacion.js' => ['data-pe-ia-ok', 'Armando la semana'],
        'lib/dashboard/ResumenPerfil.php' => ['reunion_ingresos', 'function cuando', 'Releases.php'],
        'lib/dashboard/resumen_perfil.php' => ['function resumenPerfilHtml', 'Tu equipo · '],
        'lib/team/campos_persona.php' => ['Cargo de gestión'],
        'lib/design/Diseno.php'     => ['function guardarArchivos', 'const CATEGORIAS', 'function puedeAdministrar'],
        'diseno.php'                => ['mc-btn--success mc-btn--sm" for="dz-portada-inp', 'dz-paso3', 'DZ_ICONOS', 'data-dz-pagina', 'dlg-dz', 'tpl-dz-enlace', "iconoDS('abrir-afuera'"],
        'diseno_archivo.php'        => ['HTTP_RANGE', 'session_write_close'],
        'assets/diseno.js'          => ['analizarEnlace', 'pintarPortada', 'data-dz-quitar-ex', 'upload.addEventListener'],
        'lib/tasks/Traspaso.php'    => ['function selectReceptor', 'function abiertasPorPersona', 'function casilla'],
        'lib/tasks/Actividades.php' => ["'registrada'", 'const INICIATIVA', 'function quienPidio'],
        'lib/tasks/ImportadorTareas.php' => ['$origen', 'item_release', 'para usarlo en los commits'],
        'lib/core/bootstrap.php' => ['function esSMde', "'devuelta' => ''", '/Colorimetria.php', '/Feriados.php', "'notas_api.php'", "'pizarra_api.php'", 'function esPOde', 'avisarTareaTerminada', 'opcache_limpiar', 'function cronogramaDeploys', 'function cronCallado', 'De fábrica: lunes y jueves a las 22:00', 'MCH_API', 'function chequearEntrega', "'video.php'", 'function puedeReunionesGenerales(', 'function puedeEditarReunion('],
        'actions.php'       => ['\'claude_dano\' =>', '$avLibres = !empty', 'av_tareas', '[\'ok\' => true, \'vida\' =>', "case 'anioviejo_golpes'", "case 'anionuevo_conf'", "case 'firma_masiva'", "case 'codigo_refrescar'", "case 'plan_ia'", "'plan_ia', 'plan_item_guardar',", 'PlanEstrategico::armarConIA', 'Perfiles::cargoEntrada', "case 'diseno_guardar'", "'diseno_guardar', 'diseno_quitar',", 'lo mismo que ofrece el selector', 'Tu equipo recibe ', "case 'tareas_traspasar'", "'tareas_traspasar',", 'function compartirTareaPorResponsables', 'Tu equipo ayuda a ', "case 'act_validar'", 'mesa_sala', 'mesa_cuenta', "case 'mesa_turno'", "case 'apis_copiar'", "case 'miembro_baja'", "case 'video_externo_avisar'", "case 'video_externo_guardar'", 'req_fin_', 'Reuniones::cuentaLibre', 'BacklogImport::previas', "case 'req_obs_estado'", "case 'tarea_entrega'", 'reabiertas', "\$modoEq = in_array", "case 'bl_planificacion_calcular'", "case 'bl_planificacion'", '(releases|reunion)', "case 'req_cancelar'", 'rel_reorganizar_aplicar', 'Colabora con el equipo ', 'an-salud)?', 'bl_tareas_repartir', "\$_POST['ia_tareas']", '$finSp = function', "'bl_sprint_plan', 'bl_sprint_retro'", 'bl_importar', 'bl_historia_mover', 'ia_plan_descripcion', 'imp_resolver', 'De vuelta a la página donde se abrió', 'col_medir', 'feriado_traer', 'rel_revision_externo', 'externos_asistio', 'Una casilla puede traer una conversación entera', 'correo_marcar_varios', 'Abierto desde el detalle (reunion.php)', 'email_avisos', 'perfil_telefono', 'po_relevo', 'pedido_crear', 'ia_guardar', 'exigirTelefonoValido', 'correo_conectar', 'tutorial_crear', 'UI::hayIcono', 'auth_recuperar_pedir', 'whatsapp_estado', 'enAppC', 'req_correo_conf', 'ia_req_correo', 'CorreoCopias::quitar', 'equipo_mover', 'tareas_correo_crear', 'ia_tareas_correo', 'ia_responder_correo', 'correo_respuesta_ia', 'alRegistrarAMano', 'cronogramaDeploys', 'impIa->origen', 'rel_item_guardar', 'relMoverReunion', 'rel_daily_registrar', 'relAmarrar', 'req_colaborador', 'reqObsGuardar', 'function transcripcionReunion', 'function reunionNoPasada', 'correo_leidos', 'tarea_colaborador', 'api_token_crear', "'reunion_choque'", "'reunion_agenda'", 'contexto_tareas_json', 'function invitadosReunion(', 'puedeReunionesGenerales()', '\'requirements/req_avisos\'', 'BacklogImport::conParejas(', 'case \'navidad_conf\':', '\'santa\' => !empty($_POST[\'santa\'])', "case 'firma_doc_crear'", "case 'firma_cert_olvidar'", "case 'informes_conf'", "case 'firma_coord_guardar'", 'firmas/InformeSemanal'],
        'assets/ds.js'      => ['svgGrupo', 'avatarOp = (o)', 'dataset.dsAncho', 'a[href*="pizarra.php"]', 'yaInstalada', 'MCSonido', "tocar('reunion')", 'mc:correo', 'soloNumerosTel', 'data-correo-marco', 'data-adjuntos', 'MCPush', 'DSTutorial', 'data-destinatarios', 'j.telefono', 'pintarTotal', 'appAislada', 'MCInstalar', 'mcinstalar:cambio'],
        'assets/ia.js'      => ['data-ia-plan-gente', 'ia_plan_descripcion', 'const ESTRELLAS', 'input[name="tarea_id[]"]:checked', 'conGiro', 'data-ia-correo', 'tcw-listo', 'data-ia-responder', 'mostrarCarga', 'iconos/nexo/', 'responsables: elegidos'],
        'planificar.php'    => ['ia-plan-datos', 'dlg-ia-plan', 'item_release', 'plan-item', 'item_json', 'plan_descripcion'],
        'lib/requirements/req_ui.php'    => ['req-tr', 'data-req-id', 'function dialogoEditarReq', 'function campoPlazoCorreccion', 'function chipCorreccion', 'function cargaParaAsignar', 'function reqRepartoPorPersona', 'REQ_GRUPOS', 'dv-sugeridos'],
        'assets/ds.css'     => ['dz-paso3 { gap', '.dz-enlaces__mas:hover', '.dz-enlace__ico', '.dz-portada__marco', '.dz-ficha__grid', '.dz-subida__barra', '.mc-btn--danger):disabled', '.bl-lee__tiempo', '.ds-sq--correo {', '.api-card {', '.mb-chip {', '.bz-grupo {', '.vt-avisar__quien', '.vt-dur--falta', '.rq-cierre__imgs {', '.hp-cuentas {', '.bl-imp-ya {', '.kp-tiles {', '.rq-tl__paso', '.rq-grid {', '.est-celda {', '.tg-celda__sub', '.tg-paneles', '.pp-equipos', '.bl-plan__rels', '.bl-plan-vista__tabla', 'html .bl-aj-grid > form.rl-card', '.bl-aj-grid', '.mc-option__av', '.tt2-filtro', '.ru-daily__btn', '.est-pill', '.tt-vistas', '.pg-vidrio', '.fq-cancelando', '.rl-d--justificada', '.rl-ro__op', '.rl-reorg__txt', '.ph-cifra-ir::after', '.bl-barra__tit', '.bl-cbtn__lbl {', '.bl-cbtn {', '.bl-hu__lbl', '.bl-fila__dor .bls-dor', '.bl-pag a.rl-pag__n', '.bl-ht__a', '.bl-dg__vacio', '.bl-rep__op', '.bl-iat__cargando[hidden]', '.bl-hu__cab .bl-borrar', '.bl-lee__escena', '.bls-cap__fila', 'max-height: none; }', 'Scrum: objetivo, retro, DoR y capacidad', '.bls-accf__tarea', 'has(> .bl-bd.col-s-ok)', '.rl-graf--tiempo', '.bl-imp__drop', '.bl-hu__grid', '.bl-esc__fila', '.bl-vista[data-activa', '.rl-revdet__nav', '.bl-fila__asa', '.rl-subnav__op', '.rl-pan__cab', '.rl-itab__dim', '.col-ind__sin', '.mc-iconbtn--tinte', '.col-mes__grid', '.rl-pag__n', '.rl-cobchip', '.rl-arbol__txt', '.rl-dgente { display: grid', '--table-head-suave', '.rl-arbol__abrir', '.rl-eqres__datos', '.rl-tchip--mas', '.col-est', '.col-bala__zona', '.fcal-fer__dia', '.rl-fechas__porque', '.rl-ext__fila', '.rl-motivos__barra', '.correo-leidos-menu__pop', '.correo-sel-barra', 'la fila casi no lleva relleno', 'del tamaño de los atajos de abajo (42 px', 'Lo activo del menú, solo en el ícono', 'completo y parejo alrededor', 'Lo activo del menú lateral, en vidrio líquido', 'el toque de los atajos de abajo', '.sb-atajo__n', 'correo-lado-mini', 'html.es-apple', '.ia-carga', '.ds-enc', '.pac-portada', '.req-tabla', '.ent-arte', '.correo-lado', '.ds-adjuntos', '.ds-push', '.ds-tutorial', '.ds-dest__chip', '.page-head__arte', '.celda-contacto', '.push-aqui', '.correo-app__enc', '.ins-boton', '.ins-pasos__lista', '.pm-tarea__abrir', '.req-propuestas', '.eqo-tablero', '.mc-toast__accion', '.ico-equipo', '.zd-tiles', '.tc-tarea', '.tcw-listo', '.dep-crono', '.tarea-autor', '.ent-nexo', '.page-head__nexo', '.dep-tira-url', '.eq-card', '.rl-res__main', '.rl-dailies', '.rl-ses__editar', '.bz-kpis', 'clamp(320px, 34%', '.zd-tr-errores', '.correo-fila__marcar', '.correo-todos-leidos .mc-btn.is-off', '.dep-dia--hecho', '.page-actions .btn-icono .tab-txt', 'max-width: min(280px, calc(100vw - 16px)); white-space: normal', '.bl-imp__par {', '.nvaj__datos'],
        'notificaciones.php' => ['tab=correo', 'correoVista', 'pushDispositivos', 'dialogTelefonoHtml', 'data-push-aqui', 'pushInstalarApps', 'data-instalar-app', 'ReqCorreo.php', 'TareasCorreo.php', 'nexo:descansando'],
        'lib/mail/Correo.php'    => ['koi8-[a-z]+|macintosh', "'Ă' => 0xC3", 'VENTANA_HILOS', "\$cambios['ultimos']", 'revisarNuevos', 'anotarRecientes', 'function sellar', 'Disposition-Notification-To', 'function hilo', 'adjuntosDe', 'prioridadDe', 'fechaLista', 'function sinMojibake', 'HtmlRico::paraCorreo', 'guion invisible', 'function actualizarClave', 'function marcarVarios'],
        'lib/help/Tutoriales.php' => ['innotech-hub-reuniones', 'function pendiente', 'function sembrarDelDeploy', 'function enlaceCompartir'],
        'tutoriales.php'    => ['tutorial_avisar'],
        'lib/mail/correo_vista.php' => ["'correo_grupos'", 'data-correo-elegir', 'correo_marcar_varios', 'data-correo-plegar', 'correoDirectorio', 'correoPagina', 'correoBloqueRequerimiento', 'CorreoCopias::mensaje', 'data-ia-correo', 'correoTipoVisible', 'correo-dest-fila', 'correo-opciones', 'correoHilo', 'correo-adjs', 'correoPrioridad', 'correo_respuesta_ia', 'solo_cabecera', 'nexo:descansando', 'correoTextoAHtml', 'correo-fila__marcar', 'No hay nada sin leer'],
        'lib/requirements/ReqCorreo.php' => ['Feriados::esHabil', 'crudoCopia', 'function plazoDe', 'function gente'],
        'lib/requirements/ReqSeguimiento.php' => ['Feriados::es', 'function avisarTerminado', '_adj_entrega'],
        'lib/releases/Releases.php'  => ['reuDeUuid', 'function dailyInvitados', 'function dailyDeReunion', 'DAILY_MOTIVOS', 'Feriados::esHabil', 'function moverItems', 'function buscarEquipo', 'function fechasFila', 'function invitarExterno', 'function diasTarde', 'MOTIVOS', 'function importar', 'function tablero', 'function paso', 'function sembrar', 'dependencias', 'function veTodo', 'function resumenDailies', 'function itemsDeProyecto', 'function mismoNombre', 'function dailiesDelDia', '$diasPasados', 'function ingresosDelDia'],
        'releases.php'      => ['los invitados a la daily', 'data-rl-dl-just', 'data-rl-reorg', 'UI::volver($urlRev', 'data-rl-graf', 'rl-rfila--detalle', "'sprints' => ['Sprints'", 'rl-subnav', 'rl-itab__fila', 'mc-iconbtn--tinte', 'colPagina(', '$tonoDl', 'rl-arbol__fila', 'rl-dlg-eq-', 'rl-ses__info', 'Feriados::mapa', 'rl-dlg-externo', 'data-rl-fecha-real', 'Debía quedar listo esta semana', 'Por qué no se llegó', 'Releases::', 'rl-rfila__cuerpo', 'VISTAS_LECTOR', 'rl-dlg--ancho', 'rl-dlg-daily', 'data-rl-editar-rev', '$pasadosDl', 'separados por comas', 'según el panel', 'rl-tabs-bar'],
        'lib/releases/Colorimetria.php' => ['$conImp', 'function aLaPrimera', 'function obsPendientes', '$todasHechas'],
        'lib/releases/colorimetria_ui.php' => ['function colPagina', 'col-bala col-s-', 'col-ind__sin', '$anotables'],
        'lib/tasks/obs_item.php'  => ['obs-tipo-imp'],
        'tablero_equipos.php' => ['Días en que se hizo la daily', 'justificadas'],
        'sprint.php'        => ['Backlog::usarProyecto($pid)', 'blSprintPagina('],
        'lib/backlog/sprint_ui.php' => ['bl-cbtn__lbl">Tablero', 'Cada acción una sola vez', 'data-bls-dlg-cap', 'bls-cap__fila', 'function blSprintPagina', 'function blDorChip'],
        'assets/sprint.js'  => ['data-dlg-guardar', 'data-bls-abrir-pd', 'data-bls-pasar'],
        'lib/backlog/Backlog.php'   => ['function releasesPlan', 'function calcularPlan', 'function planificaciones', 'de donde la pizarra arma el diagrama', 'uploads/hu_dg_', 'function guardarRetro', 'DOR_DEFECTO = ', "new JsonStore('bl_sprints')", 'escenarios', 'function arrastrar', 'function epicas', '$codDoc'],
        'analitica.php'     => ["UI::volver('proyecto.php?id='", 'id="an-salud"', 'colPagina($colP', 'data-an-fases', 'id="an-pasos"', 'an-filtros__arriba', 'data-an-rango', 'id="an-datos"'],
        'assets/analitica.js' => ['const pasosSprints', "type: 'radialBar', height: 310", 'sin asistencia medida', 'tonoReal', 'Los colores son SOLO los de la colorimetría', 'const DL_PEOR', 'function pintarTodo', 'Tendencia (5 días)', 'const eje4'],
        'assets/analitica.css' => ['.an-paso__fase', '.an-fases {', '.an-filtros__fila--5', 'data-an-kpi="salud"', '.an-tabla-caja'],
        'lib/backlog/BacklogImport.php' => ['function previas', 'Backlog::planDe($pid)', 'function bloquesDocx', 'function repartir', 'function candidatos', 'function conParejas(', 'public static function cambios(', 'function clave('],
        'historias_importar.php' => ['BL_LEE_MAX', 'data-bl-lee-tiempo', 'is-solo-nuevas', 'data-bl-lee-pasos', 'bl-doc--grande', 'data-bl-imp-subir', 'bl_importar', 'BacklogImport::candidatos', 'data-bl-imp-par', 'bl-imp__antes'],
        'lib/backlog/backlog_ui.php' => ['bl-plan__rels', 'function blTablaPlan', 'function blAjustesPlanes', 'bl-barra__tit', 'bl-cbtn--peligro', 'data-bl-hist-dlg', 'bl-hu__acc', 'bl-fila__minis', 'data-bl-paginar="5"', 'PizarraHU::vista($h)', 'bl-dg__img', '$verIds = !esPOde', 'data-bl-ia-dlg', 'data-bl-rep-dlg', 'pizarra.php?mia=1&amp;hu=', 'bl-cbtn--peligro" data-bl-borrar-hu', 'blSprintCab($pid', 'blDorPanel($h', '$exceso <= 0.05', 'historias_importar.php?p=', 'function blFormHistoria', 'bl-notas', 'rs-vista bl-vista', 'function blPestana', 'function blAjustesSprints'],
        'assets/backlog.js' => ['[data-bl-hist-dlg]', 'ul[data-bl-paginar]', 'data-bl-iat-crear', 'escenarios_json', 'data-bl-dor-aviso', 'dorFalta', 'data-bl-borrar-hu', 'data-bl-esc-mas', 'bl_historia_mover'],
        'lib/releases/releases_ui.php' => ['data-rl-anillo', 'function rlGrafAvance', 'rl-graficos.js', 'function rlDona', 'function rlBala', 'Colorimetria::estado', 'function rlFechasFila', 'function rlValidaFecha', 'function rlVistaRelease', 'function rlRecursosJs', 'releases juntos', 'rl-buscar--fila'],
        'assets/rl-graficos.js' => ['--col-nm-solid', 'no_cumplido', 'showForSingleSeries', 'data-g-lienzo', 'stepline', 'function anillo'],
        'assets/apexcharts.min.js' => ['ApexCharts v6'],
        'assets/releases.js' => ['releases_txt', 'bl_planificacion_calcular', 'soloJustificar', 'rel_reorganizar_aplicar', 'data-ro-aplicar', 'data-rl-guardar-ir', 'data-rl-abrir-dlg', 'POR_PAG = 15', 'data-rl-tchips', 'data-rl-arbol-abrir', 'data-rl-ext', 'md-sync', 'data-rl-abrir-fila', 'rl-frase', 'data-rl-agenda', 'data-rl-daily-reg', 'rl-gfila__lbl', 'DL.pasados'],
        'lib/meetings/Zoom.php'      => ['function probarCuenta', 'function participantes'],
        'assets/admin.css'  => ['.cl-anillo', '.pf-as-uso', '.cd-fila', '.cd-maquina', '.gx-cifras', '.gx-tr--quieto', '.kanban .kb-head[class*="estado-"]', '.mc-iconbtn.pe-ac--cian', '.pe-dias', '.mc-iconbtn--solido.mc-iconbtn--verde', '.page-actions > .mc-iconbtn', '.pf-gente', '.pf-grid-po > .pf-po', '.kb-meta small.kb-fecha--vencida', '.nav-grupo.plegado:not(.cuenta-menu) > .nav-grupo-btn', '.dt-carga__ver', '.tr-grupo__cab', 'form.is-intento.is-falta-a', '.tr-falta {', '.ms-grupo--color', '.ms-grupo', '.kb-de-otro', '.nav-vivo', 'el pie es su propia barra', '.ia-plan-grid', '.dt-imp-form .campo[hidden]', '.dt-imp-cab', 'rgb(34 197 94 / .85)', '.ru-cab__acc', '.vt-portada__gen', '.vt-panel', '.ru-tabs__pieza', '.ru-quedo__item', '.ru-chip[aria-current]', 'ia-brillo', '.ob-card__tit', '.rt-b .ico', '--elegido-canto', 'rt-llenar', '.rs-vista__pieza', '@keyframes rs-borde', '.rs-col__hit', 'pf-avisos-op','nav-grupo.plegado', 'rt--correo', 'fq-hist', 'rt--obs', 'fq-colab-abrir', 'fq-terminar-acc', '.rad-menu', '.rad-aguja', 'tabla-toolbar--tareas', 'rad-op.is-sel { z-index: 3; }', '.grab-espera', '.dlg-detalle-wz', '.dt-colab-btn', '.pf-con.is-on', '.pf-api-ia--marca', '.pf-dlg-pie', '--wz-margen', '.lg-lente', '.dep-ico--subir', '.hp-op.is-ocupado'],
        'lib/mail/CorreoCopias.php' => ['function deLimpio', 'function crudoDe', 'function marcarCarpeta'],
        'requerimientos.php' => ['cargaParaAsignar', 'dlg-req-correo', 'propuesta', 'dlg-req-seg', 'panelObservacion', 'data-rp-tira', 'REQ_REPARTO', 'agenda.php?nueva=1', 'rs-boton rs-boton--icono rs-boton--primario', 'dlg-reparto'],
        'lib/ai/IAFunciones.php' => ['function reorganizarItem', 'mejor pocas y seguras: vincula', 'function tareasHistoria', 'historiasDocumento', '$itemFijo', 'Por qué: ', 'requerimientoCorreo', 'tareasCorreo', 'respuestaCorreo', 'releaseTareas', 'PLAZO_REQ', 'itemsRel', 'planDescripcion'],
        'lib/ai/IA.php'        => ["'plan_estrategico'", 'function transitorio', 'rel_reorganizar', 'bl_tareas_hu', 'bl_historias', 'req_desde_correo', 'tareas_desde_correo', 'responder_correo', 'release_tareas', 'plan_descripcion', "'informe_semanal'"],
        'login.php'         => ['entradaArte', 'auth_recuperar_cambiar', 'ent-nexo'],
        'ajustes.php'       => ['La mascota de Claude Code al lado', 'Todas las herramientas desbloqueadas', 'y la camareta 30', 'Vida del año viejo', 'Mini pirotecnia en el menú', 'dlg-anionuevo', 'data-zc-agregar', 'whatsapp[activo]', 'deploys[cronograma][hora]', 'deploys[url]', 'dlg-navidad', 'navidad_conf', 'Papá Noel en las esquinas', 'Una vez por hora aparece'],
        'lib/core/Auth.php'      => ['MiembroRepo::deBaja($m)', 'buscarPorUsuario', 'trasLogin'],
        'registro.php'      => ['entradaArte'],
        'assets/admin.js'   => ['selCargo', 'la fila del grupo plegado lo despliega', 'data-wz-sin-foco', ".ms, .md, .rt, .mc-select'", 'if (o.hidden) return;', 'form[data-traspaso]', 'dtCargaAbierta', "traspaso: 'fa-people-arrows'", 'ms-seccion', 'ms-grupo', 'data-dt-colab-equipo', "participacion: 'fa-handshake'", 'n: [18 * 60, 24 * 60]', 'data-pp-pasante-hasta', '[data-archivo][data-pegar]', 'reu-choque--nota', 'data-rq-plazo', 'rq-nueva', 'function reflejarEntrega', 'reabrirTareaEnPantalla', 'data-pp-equipos', 'Clic derecho: cierra', 'dataset.msAncho', "closest('.est-pill')", 'pg-vidrio', 'Uno a la vez: al abrir este', 'function dtFoco', 'dtImpEnviar', 'data-vt-tabs', "quitar('volver')", 'data-ru-abrir', 'nueva_reunion', 'data-ru-serie', 'function obsTarjetas', 'MecaWizard.CHECK', 'ACTIVAS:', "setProperty('--lx'", 'data-rt-mover', 'mchub.rs.plegada.', '.rs-vista__op, .rs-boton', 'dataset.ya', '.req-tr[data-href]','mc-toast-slot', '--spin-c', 'proyectoVistaCelular', 'mc-toast__accion', 'data-visor-grupo', 'data-cuenta-regresiva', 'dt-autor', 'data-buscar-lista', 'meca-nav-plegados', 'insertTable', 'js-et-rel', 'data-rad-btn', 'tipoPuntero', 'function dtPintarTraza', 'function abrirTareaEnlazada', 'const LenteVidrio', 'wz-ceja', 'dataset.wzIr', 'reu-choque', 'const SelectorHora', 'tk(\'--col-none-solid\', P.pendiente)'],
        'index.php'         => ['Perfiles::enfoque', 'sm_relevo', 'pac-resumen__ico', 'Colorimetria::proyectos', 'Feriados::es', 'nexo:saludando', 'portadaDe', 'resumen_tira.php', 'data-activa="proyectos"', 'rs-boton--primario', 'pac-ir'],
        'lib/dashboard/resumen_tira.php' => ['data-rt-correo-n', 'data-rt-pista', 'rt-radar', 'Por revisar como PO', 'puedeVerReunion($rtRV)', '\'Agenda de reuniones\''],
        'lib/whiteboard/Pizarra.php'   => ['function bloqueadoPara', 'function conDueno', 'self::bloqueadoPara($viejo, $por)', 'function ridNota', 'function tareasDe', 'function avisarRecordatorios', 'final class Pizarra', 'piz_elementos', 'function subirImagen', 'puedeVerReunion($r)', 'puedeEditarReunion($r)'],
        'pizarra_api.php'   => ["case 'guardar_hu_imagen':", '$origenHu = $idNota', 'PizarraHU::guardarImagen', 'notaCompartida(', 'Pizarra::tareasDe', 'accion=guardar', 'Pizarra::presentes'],
        'reuniones.php'     => ['ReunionesUI::proximasHtml', 'data-ru-tabs', 'ReunionesUI::cabecera'],
        'videoteca.php'     => ['vt-partes', 'dlg-vt-avisar', 'data-ph="No aplica"', 'dlg-vt-ext', 'ReunionesUI::grabadas', 'data-vt-tabs', 'vt-buscar', 'data-visor-grupo', '$urlCanal', 'Reuniones::proyectoGeneral()'],
        'reunion.php'       => ['ru-partes', 'Zoom::varias()', 'ru-dlg-justificar', 'ReunionesUI::vezDelDia', 'data-ru-serie', 'ru-quedo', 'ru-borrar', 'trasEliminar', 'puedeEditarReunion($r)', '\'agenda_hist\''],
        'lib/meetings/reuniones_ui.php' => ['function parteTexto', "'zoom_cuenta' =>", 'Regresar</a>', 'function tarjetaVideo', 'function cabecera', 'PIZARRA_EMBED = true', 'final class ReunionesUI', 'reunion_entrar.php?id=', 'function rastros', 'function filaPasada', 'MARGEN_INGRESO', 'function selectorInvitados(', 'function marcaProyecto('],
        'notas.php'         => ['nt-bienvenida'],
        'nota_ver.php'      => ['target="_blank" rel="noopener"', 'Ábrela en el panel'],
        'notas_api.php'     => ['API de «Mis notas»'],
        'lib/whiteboard/Notas.php'     => ['final class Notas'],
        'assets/notas.js'   => ["window.open('', '_blank')", 'function renacer'],
        'assets/notas.css'  => ['sin bandas vacías', '.nt-pop--ancho'],
        'historia.php'      => ['Backlog::usarProyecto($pid)', 'PizarraHU', 'blFormHistoria('],
        'lib/whiteboard/PizarraHU.php' => ['public static function vista(array $historia): string', 'function guardarImagen', "'diagrama_texto'", 'final class PizarraHU', 'function guardarEnHistoria', 'function proyectosQuePuede'],
        'assets/pizarra-hu.js' => ['const CATALOGO = [', 'function alternarIlus', 'function ponerIlu', 'basedatos: S(', 'function imagenDe', 'function apiVista', 'function armarVistas', 'data-ctx="hu-candado"', 'function partesComo', 'function guardarEnHistoria', 'function alCargar', 'pz-hu-texto-abierto'],
        'assets/pizarra-hu.css' => ['.pz-ilu__fondo', '.pz-ilu-grid', '.pz-ilu-fantasma', '.pz-hu__candado', '.pz-hu-ctx-dueno', '.pz-hu-vista {', '.pz-hu-texto__nums', '.pz-hu__bocadillo', '.pz-menu__op', '.pz-hu-panel__lista'],
        'iconos/Pizarra/pz-historia.svg' => ['M11.6 12.6h3.6'],
        'iconos/Pizarra/pz-ilustracion.svg' => ['M19.5 2.8v3.4'],
        'iconos/Pizarra/pz-linea-recta.svg' => ['M12.5 5H19v6.5'],
        'iconos/Pizarra/pz-linea-curva.svg' => ['M4.5 19.5C4.5 10.5'],
        'iconos/Pizarra/pz-linea-codo.svg' => ['M16 7.5 19 4.5l3 3'],
        'pizarra.php'       => ["'pz-linea-curva'", 'data-ilu-panel', "'pz-ilustracion'", '<dt>D</dt>', "'yoNombre' =>", 'reunion=R&hu=ID', 'data-hu-panel', 'PizarraHU::proyectosQuePuede', "\$datos['hu']['abrir']", 'pizarra-hu.css', 'history.length > 1', 'Pizarra::puedeEditar($reu) && !$embed', 'pz-body--embed', 'Pizarra::rid(true)', 'pz-pop-aviso', 'pz-calc-cinta', 'Solo tú la ves', 'pz-iconos', 'Pizarra::puedeEditar', 'pz-datos', 'Volver a la reunión', 'Reuniones::proyectoGeneral()'],
        'assets/pizarra.js' => ['function trazaFlecha', 'function caminoFlecha', "case 'dobla': {", 'flechaForma', 'function crearIlu', "case 'ilu': return", 'HU?.alternarIlus()', 'const bloqueado = (el)', 'const avisoBloqueo', 'lista.every(bloqueado)', 'window.PizarraHU', 'function crearHU', 'HU?.alCargar()', 'HU?.alElegir(sel)', 'function evaluar', 'function abrirAviso', 'aviso_por', 'Traer mis tareas', 'function reintentarSubidas', 'function urlDe', '{ red: true }', 'retomarSaltados', 'function traerTareas', 'CLAVE_PEND', 'function exportarPNG'],
        'assets/pizarra.css' => ['.pz-asa[data-asa="m"]', '.pz-ctx__grupo', '.pz-calc__teclas', '.pz-pop__chips', '.pz-aviso-fuera', '.pz-pista__ok', '.pz-barra__pieza', '.pz-kanban__traer', '--pz-canto'],
        'lib/meetings/Reuniones.php' => ['function cuentaLibre', 'Feriados::es', 'function recordarProximas', 'function proximoInicio', 'function choqueZoom', 'function proyectoGeneral(', 'function urlLista('],
        'resumen.php'       => ['resumenPerfilHtml', 'conComoVas', 'pizarra.php?reunion=', 'data-rs-sec="hoy"', 'rs-col__hit', 'ResumenPersona::datos', 'Ver la reunión', 'desde=agenda'],
        'lib/dashboard/ResumenPersona.php' => ['Feriados::nombre', 'final class ResumenPersona', 'function siguientePaso', 'Reuniones::proyectoGeneral()'],
        'deploys.php'       => ['Horario de subidas', 'data-cuenta-regresiva', 'dep-cards', 'ultimoDeGitLab', 'dep-semana__dias'],
        'lib/deploys/Cronograma.php' => ['function vigilar', "'entrega' => 'pruebas'", 'Feriados::es', 'function deDeploy', 'deploysExitosos', 'no sale en ningún lado', 'public static function semana(', 'function diaCorto', 'function diaLargo'],
        'lib/deploys/deploy_tira.php' => ['dep-acc', 'dep-ico--subir', 'dep-dato__txt', 'dtCarrusel'],
        'lib/integrations/GitLab.php'    => ['function deploysEnCurso', 'deploysExitosos', 'GITLAB_PRUEBA'],
        'proyecto.php'      => ['kb-fecha--', 'mc-iconbtn--verde kb-nueva', 'mc-iconbtn--verde" onclick=', 'ProyectoRepo::smRelevoDe($pO), ProyectoRepo::poDe($pO)', 'dlg-traspaso', 'Traspaso::abiertasPorPersona', '<details class="dt-carga" hidden>', 'Responsables externos · otros equipos', 'selectResponsables', 'valoresAsignados', 'compartidasCon', 'dt-equipos', 'dlg-act-propia', 'sm_relevo', 'tpl-entrega', 'Backlog::usarProyecto($id)', 'opcionesFiltroDevs', 'tt2-fila--sub', 'ph-cifra--entrar', 'Entrar al dashboard', 'data-vista-panel="sprints"', 'data-dt-colab-quien></select></div>', 'dt-iconos', 'dlg-col-proyecto', 'Colorimetria::delProyecto', "'desde' => 'proyecto'", 'ruVolver', 'ReunionesUI::proximasHtml', 'data-ru-abrir', 'ru-ultimas', 'data-ob-tareas', 'ph-limpio', 'dlg-obs-nueva', 'po_relevo', 'pm-tarea__abrir', 'tarea-autor', 'relChips', 'relCampo', 'rlVistaRelease', 'radVistas', 'dlg-detalle-wz', 'tarea-abrir', 'Escribe un título para la tarea.', 'PASOS_REUNION', 'ReunionesUI::selectorInvitados(', '$invProyecto'],
        'perfil.php'        => ['pf-as-uso', 'pf-avisos', 'dlg-asistente', 'data-abrir-dlg', 'pf-conexiones', 'f-contexto', '?r=req_terminar', 'id="mi-firma"', 'modalMiFirma', '?r=propia'],
        'equipo.php'        => ['eq-bajas', 'Copiar teléfono', 'eq-cards', 'equipos.php?desde='],
        'equipos.php'       => ['equipo_mover', 'data-eqo-mover'],
        'zoom_drive.php'    => ['ZoomDrive::paso', 'data-zd-seguir', 'List users', 'auto_estado', 'traspaso_paso'],
        'lib/meetings/ZoomDrive.php' => ['function completarDuraciones', 'function credenciales', 'function errorDrive', 'function faltanPermisos', 'function automatico', 'function deReuniones', 'function traspasoPaso'],
        'lib/integrations/GoogleLogin.php' => ["'scope'", 'function flujo', 'oauth_drive_dueno'],
        'lib/mail/Mailer.php'    => ['function avisoMesa', 'function avisoDespliegue', 'function avisoVideo', '_adj_entrega', 'function urlRequerimiento', 'function invitacionRevision', 'Abrir la nota', 'function recordatorioNota', 'function recordatorioReunion', 'function enviarDirecto', 'codigoRecuperacion', '/auth/gmail.send', 'avisoRelease', 'seguimientoRequerimientos', 'function requerimientoCancelado', '\'Tipo\' => \'Reunión general\'', 'tienes una reunión general.', 'function avisoFirma'],
        'oauth_google.php'  => ['todosConBaja', 'oauth_drive', '/auth/drive', 'oauth_drive_dueno'],
        'lib/notifications/Whatsapp.php' => ['$lineas[] = \'Reunión general\'', 'Reuniones::proyectoGeneral()'],
        'lib/integrations/GoogleCalendar.php' => ['\' · Reunión general\''],
        'req_dashboard.php'          => ['rd-ancho-3', 'reqRepartoPorPersona'],
        'assets/req-reparto.js'      => ['data-rp-tira', 'data-rp-abrir'],
        'assets/req-reparto.css'     => ['.rp-tira', '.rp-dlg'],
        'assets/navidad.css'         => ['nv-chispa', '--elegido-canto', '.nv-santa {', '.nv-gorro {', '.nv-nevado {', 'nv-halo', 'nv-gorro-mece'],
        'assets/navidad.js'          => ['function estallido(', 'function gorritos(', 'function visitaDeSanta(', 'function proyecto(', 'nv-santa-ultima'],
        'assets/navidad/santa.js'    => ['export function mostrar('],
        'firmas.php'                 => ['dlg-doc-nuevo', 'informe_generar_mio', 'firmas_param.php', 'filaInforme', 'data-fd-masiva', 'firma_masiva'],
        'lib/firmas/Sello.php'       => ['function registrar', 'function verificar', 'informes_sello'],
        'firma.php'                  => ['dlg-historial', 'dlg-observar', 'data-fd-visor', 'Firmar y enviar', 'f-olvidar-cert'],
        'firma_archivo.php'          => ['registrarDescarga', 'rutaFirmaUsada'],
        'firmas_param.php'           => ['modalCoordinacion', 'data-fc-editar', 'panel-informes', 'avatarStack', 'fp-banda', 'dlg-catalogo', 'Informes mensuales'],
        'assets/firmas.css'          => ['.fd-masiva__bar', '.fd-hist__linea', '.fd-vw__barra', '.fp-coords', '.fd-obs', '.fd-inf', '.fd-firmando', '.fi-just'],
        'assets/firmas.js'           => ['data-fd-visor', 'data-fd-firmar', 'data-fd-hist', 'data-fd-coord', 'data-mf-form', 'fd-firmando', 'data-fd-espera', 'data-fi-just-agregar'],
        'lib/firmas/PdfFirmas.php'   => ['function firmarDigital', 'function reemplazarPaginas', 'function nuevo(', 'ANCHOS_B', 'apariencia', 'function anchoMono'],
        'lib/firmas/Qr.php'          => ['function matriz', 'function penalidad'],
        'lib/firmas/HojaFirmas.php'  => ['Firmado electrónicamente', '$this->rects', 'function sello', 'Fecha: '],
        'lib/firmas/Firmas.php'      => ['Sello::registrar', 'function firmarElectronica', 'function coordinaciones', 'function cargoDe', 'function recordarCert', 'observadores', 'function sesionCert', 'function textoQr', 'hoja_sha'],
        'lib/firmas/firmas_ui.php'   => ['complementarias', 'data-mf-tipo', 'dia_mes', 'function modalCoordinacion', 'function modalInformes', 'function modalInforme(', 'data-fd-coords', 'function modalCatalogo'],
        'lib/firmas/InformeSemanal.php' => ['complementariasDe', 'quitadas', "date('Y-m', ", 'dia_mes', 'function tick', 'function generar', 'coordinacionDe', 'function commits(', 'function reuniones(', 'function catalogo('],
        'lib/firmas/InformePdf.php'  => ['Actividades complementarias', 'Informe mensual de actividades', 'Resumen del mes', 'function tabla', 'innotech-logo.png', 'Cumplimiento de reuniones', 'Reuniones con ingreso', 'BORDE', 'Justificaciones y observaciones'],
    ];
    $viejos = [];
    foreach ($marcas as $f => $buscar) {
        $txt = is_file($dir . '/' . $f) ? (string)file_get_contents($dir . '/' . $f) : '';
        foreach ($buscar as $b) {
            if (!str_contains($txt, $b)) { $viejos[] = $f; break; }
        }
    }
    // equipo.php no lleva name="telefono" (eso está en campos_persona.php): lo revisa aparte
    $viejos = array_values(array_diff($viejos, ['equipo.php']));
    $txtEquipo = (string)@file_get_contents($dir . '/equipo.php');
    if (!str_contains($txtEquipo, 'Copiar teléfono') || !str_contains($txtEquipo, 'eq-cards')) $viejos[] = 'equipo.php';
    $txtCampos = (string)@file_get_contents($dir . '/lib/team/campos_persona.php');
    if (!str_contains($txtCampos, 'name="telefono"') || !str_contains($txtCampos, 'TELEFONO_PATRON') || !str_contains($txtCampos, 'pasante_hasta')) $viejos[] = 'lib/team/campos_persona.php';
    $viejos ? nota('error', 'Estos archivos son de la versión anterior (vuelve a subirlos): ' . implode(', ', array_unique($viejos)) . '.')
            : nota('ok', 'Todos los archivos modificados son de esta versión');

    /* 3. Permisos y protección */
    paso('Permisos y protección');
    foreach (['data', 'uploads'] as $d) {
        if (!is_dir($dir . '/' . $d) && !$seco) @mkdir($dir . '/' . $d, 0775, true);
        // Prueba de verdad (crear y borrar un archivo): is_writable() se equivoca
        // en Windows/OneDrive, que marcan las carpetas como «solo lectura».
        $prueba = $dir . '/' . $d . '/.prueba-escritura-' . bin2hex(random_bytes(3));
        $sePuede = is_dir($dir . '/' . $d) && @file_put_contents($prueba, 'x') !== false;
        if ($sePuede) @unlink($prueba);
        $sePuede ? nota('ok', $d . '/ se puede escribir') : nota('error', $d . '/ no se puede escribir: dale permisos de escritura (775).');
    }
    $hta = $dir . '/data/.htaccess';
    if (!is_file($hta)) {
        if (!$seco) {
            file_put_contents($hta, "# Bloquea TODO acceso web a la carpeta de datos.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        nota('aviso', 'data/.htaccess no estaba' . ($seco ? ' (se crearía)' : ': lo creé') . '. Sin él, la base de datos y las claves quedarían visibles en la web.');
    } else {
        nota('ok', 'data/ cerrada a la web (data/.htaccess)');
    }

    /* 4. Tablas nuevas */
    paso('Base de datos');
    if (!JsonStore::disponible()) {
        nota('error', 'Este PHP no tiene SQLite: no se pueden crear las tablas.');
    } else {
        foreach (['notificaciones' => 'Notificaciones (campana)', 'pedidos' => 'Pedidos entre equipos', 'ia_uso' => 'Consumo de IA',
                  'correo_cuentas' => 'Correo InnoTech (cuentas sincronizadas)',
                  'push_suscripciones' => 'Notificaciones nativas (dispositivos)',
                  'tutoriales' => 'Tutoriales en video',
                  'req_correo' => 'Requerimientos desde el correo',
                  'correo_copias' => 'Copias de los correos en el panel',
                  'tutoriales_vistos' => 'Quién ya vio cada tutorial',
                  'zoom_drive' => 'Grabaciones de Zoom → Drive', 'zoom_drive_carpetas' => 'Carpetas creadas en Drive',
                  'tareas_correo' => 'Tareas creadas desde un correo', 'deploy_builds' => 'Builds de GitLab del horario de subidas'] as $t => $etq) {
            if ($seco) { nota('info', $etq . ': se crearía la tabla «' . $t . '» si no existe'); continue; }
            $n = count((new JsonStore($t))->all());
            nota('ok', $etq . ' — tabla «' . $t . '» lista (' . $n . ' registro' . ($n === 1 ? '' : 's') . ')');
        }
    }

    /* 5. Semilla de IA */
    paso('Semilla de IA');
    if (!is_file($dir . '/lib/ai/IA.php')) {
        nota('error', 'Falta lib/ai/IA.php: súbelo y vuelve a ejecutar.');
    } else {
        require_once $dir . '/lib/ai/IA.php';
        $archivoIa = $dir . '/data/ia.json';
        $existia   = is_file($archivoIa);
        $cfg       = IA::config();          // ya completa lo que falte con los valores de fábrica
        $base      = (new ReflectionClassConstant('IA', 'MODELOS_BASE'))->getValue();
        $hay       = [];
        foreach ($cfg['modelos'] as $m) $hay[$m['proveedor'] . ':' . $m['codigo']] = true;
        $nuevosModelos = 0;
        foreach ($base as [$p, $c, $n, $e, $s]) {
            if (isset($hay[$p . ':' . $c])) continue;
            $cfg['modelos'][] = ['proveedor' => $p, 'codigo' => $c, 'nombre' => $n, 'entrada' => $e, 'salida' => $s, 'activo' => true];
            $nuevosModelos++;
        }
        $bruto = $existia ? (json_decode((string)file_get_contents($archivoIa), true) ?: []) : [];
        $funcionesNuevas = count(array_diff_key(IA::TAREAS, (array)($bruto['asignaciones'] ?? [])));

        // Claves pasadas por la terminal o el entorno (sin repetir una ya guardada)
        $clavesNuevas = 0;
        foreach (['openai', 'gemini'] as $prov) {
            $valor = $opc[$prov] ?? '';
            if ($valor === '') continue;
            $repetida = false;
            foreach ($cfg['claves'][$prov] ?? [] as $k) {
                if (IA::descifrar((string)$k['valor']) === $valor) { $repetida = true; break; }
            }
            if ($repetida) { nota('info', 'La clave de ' . IA::PROVEEDORES[$prov]['nombre'] . ' ya estaba guardada'); continue; }
            if (!$seco) {
                $cfg['claves'][$prov][] = ['id' => bin2hex(random_bytes(4)), 'etiqueta' => 'Principal', 'valor' => IA::cifrar($valor),
                                           'final' => mb_substr($valor, -4), 'activa' => true];
            }
            $clavesNuevas++;
        }

        if (!$seco && (!$existia || $nuevosModelos || $funcionesNuevas || $clavesNuevas)) IA::guardar($cfg);
        $verbo = $seco ? 'se agregaría' : 'agregué';
        nota('ok', $existia ? 'Configuración de IA existente: se respetan los cambios hechos en la consola'
                            : ($seco ? 'Se crearía data/ia.json con los valores de fábrica' : 'Creé data/ia.json con los valores de fábrica'));
        nota($nuevosModelos ? 'ok' : 'info', $nuevosModelos ? $nuevosModelos . ' modelo(s) de referencia nuevos: ' . $verbo : count($cfg['modelos']) . ' modelos con sus precios');
        nota($funcionesNuevas && $existia ? 'ok' : 'info', count(IA::TAREAS) . ' funciones de IA con modelo principal y de respaldo'
            . ($funcionesNuevas && $existia ? ' (' . $funcionesNuevas . ' nueva' . ($funcionesNuevas === 1 ? '' : 's') . ')' : ''));
        nota('info', 'Tope de gasto mensual: US$ ' . number_format((float)$cfg['tope_mensual'], 2) . ($cfg['activa'] ? '' : ' · la IA está apagada en la consola'));
        if (!$seco) IA::cifrar('prueba');   // crea data/ia.secreto (la llave de cifrado) si no existe
        is_file($dir . '/data/ia.secreto') ? nota('ok', 'Llave de cifrado de las claves (data/ia.secreto)') : nota('info', 'La llave de cifrado se crearía al ejecutar sin --seco');
        if ($clavesNuevas) nota('ok', $clavesNuevas . ' clave(s) de IA ' . ($seco ? 'se guardarían' : 'guardadas') . ' cifradas');
        $nClaves = array_sum(array_map('count', IA::config()['claves']));
        $nClaves ? nota('ok', $nClaves . ' clave(s) de IA activas en la consola')
                 : nota('aviso', 'Todavía no hay claves de IA: agrégalas en Consola de IA → Claves (o con --openai= / --gemini=). Sin clave, los botones de IA no aparecen.');
    }

    /* 6. Lo que conviene revisar */
    paso('Para revisar');
    $proyectos = (new ProyectoRepo())->todos();
    $conPortada = $sinPortada = [];
    $conRelevo = $conRelevoSm = 0;
    foreach ($proyectos as $p) {
        $port = UI::portadaDe($p);
        if ($port !== '') $conPortada[] = $p['nombre'] . ' → ' . UI::PORTADAS[$port];
        else $sinPortada[] = $p['nombre'];
        if ((int)($p['po_relevo'] ?? 0) > 0) $conRelevo++;
        if ((int)($p['sm_relevo'] ?? 0) > 0) $conRelevoSm++;
    }
    nota('info', count($conPortada) . ' de ' . count($proyectos) . ' proyectos con portada' . ($conPortada ? ': ' . implode('; ', $conPortada) : ''));
    if ($sinPortada) nota('aviso', 'Sin portada (se elige en Editar proyecto → Portada): ' . implode(', ', $sinPortada) . '.');
    nota('info', $conRelevo . ' proyecto(s) con PO de relevo y ' . $conRelevoSm . ' con SM de relevo');
    // Deploys de GitLab: no se muestra quién lanzó el pipeline. Lo que ya se registró con
    // «lo lanzó …» (y con su autor) queda sin nombre; los pipelines guardados, sin quién.
    $repoDep = new DeployRepo();
    $depLimpios = 0;
    foreach ($repoDep->todos() as $dL) {
        if (($dL['origen'] ?? '') !== 'gitlab') continue;
        $notaL = preg_replace('/ · lo lanzó [^\n]*?\.(?=\n|$)/u', '.', (string)($dL['nota'] ?? ''));
        if ($notaL === (string)($dL['nota'] ?? '') && (int)($dL['autor_id'] ?? 0) === 0) continue;
        $depLimpios++;
        if (!$seco) $repoDep->actualizar((int)$dL['id'], ['nota' => $notaL, 'autor_id' => 0]);
    }
    $storeBuilds = new JsonStore('deploy_builds');
    foreach ($storeBuilds->all() as $bL) {
        if (!isset($bL['lanzo']) && !isset($bL['usuario']) && !isset($bL['autor'])) continue;
        if (!$seco) $storeBuilds->update((int)$bL['id'], ['lanzo' => null, 'usuario' => null, 'autor' => null]);
    }
    if ($depLimpios) nota('ok', $depLimpios . ' deploy(s) de GitLab ' . ($seco ? 'quedarían' : 'quedaron') . ' sin el nombre de quién lo lanzó');
    // Teléfonos: van solo con números. Los guardados con +, espacios o guiones quedan en dígitos.
    $repoTel = new MiembroRepo();
    $telLimpios = 0;
    $telMalos = [];
    foreach ($repoTel->todos() as $m) {
        $tel = trim((string)($m['telefono'] ?? ''));
        if ($tel === '' || preg_match('/^\d{7,15}$/', $tel)) continue;
        $digitos = preg_replace('/\D/', '', $tel);
        $nuevo = preg_match('/^\d{7,15}$/', $digitos) ? $digitos : '';
        $nuevo === '' ? $telMalos[] = $m['nombre'] : $telLimpios++;
        if (!$seco) $repoTel->actualizar((int)$m['id'], ['telefono' => $nuevo]);
    }
    if ($telLimpios) nota('ok', $telLimpios . ' teléfono(s) ' . ($seco ? 'se dejarían' : 'dejados') . ' solo con números (sin +, espacios ni guiones)');
    if ($telMalos) nota('aviso', 'Teléfono no válido ' . ($seco ? '(se borraría' : '(lo borré') . ' y el panel lo pedirá de nuevo): ' . implode(', ', $telMalos) . '.');
    // Mal escritos (les falta un dígito, no empiezan con 09…): no se borran, el panel les pide corregirlos al entrar
    $telDe = fn($m) => trim((string)($m['telefono'] ?? ''));
    $telInvalidos = array_values(array_filter($repoTel->todos(), fn($m) => $telDe($m) !== '' && !MiembroRepo::telefonoValido($telDe($m))));
    if ($telInvalidos) {
        nota('aviso', count($telInvalidos) . ' persona(s) con el teléfono mal escrito: el panel les pedirá corregirlo cuando entren ('
            . implode(', ', array_map(fn($m) => $m['nombre'] . ' · ' . $telDe($m), array_slice($telInvalidos, 0, 8))) . (count($telInvalidos) > 8 ? '…' : '') . ').');
    }
    $sinTel = array_values(array_filter($repoTel->todos(), fn($m) => trim((string)($m['telefono'] ?? '')) === ''));
    nota($sinTel ? 'aviso' : 'ok', $sinTel ? count($sinTel) . ' persona(s) sin teléfono: el panel se lo pedirá cuando entren.' : 'Todas las personas tienen teléfono');
    // Notificaciones nativas: las claves del panel y el cron que avisa los correos
    if (is_file($dir . '/lib/notifications/Push.php')) {
        require_once $dir . '/lib/notifications/Push.php';
        if ($seco && !is_file($dir . '/data/push.json')) {
            nota('info', 'Notificaciones nativas: se crearían las claves del panel (data/push.json)');
        } elseif (Push::activo()) {
            $subsP = $seco ? [] : (new JsonStore('push_suscripciones'))->all();
            $malP  = count(array_filter($subsP, fn($sP) => (Push::estado($sP)['tono'] ?? '') === 'error'));
            nota('ok', 'Notificaciones nativas listas (claves fijas en data/push.json, respaldadas en la base) · ' . count($subsP) . ' dispositivo(s) anotado(s)');
            if ($malP) nota('aviso', $malP . ' dispositivo(s) con el último aviso rechazado: el motivo está en Notificaciones → Tus dispositivos.');
        } else {
            nota('aviso', 'Este PHP no pudo crear las claves de las notificaciones nativas (falta openssl con curvas EC): el panel funciona igual, sin avisos al celular.');
        }
        $cronC = json_decode((string)@file_get_contents($dir . '/data/cron_correo.json'), true);
        $haceC = is_array($cronC) ? time() - (int)($cronC['t'] ?? 0) : null;
        ($haceC !== null && $haceC < 300)
            ? nota('ok', 'Cron de correos nuevos corriendo (última revisión hace ' . max(1, (int)round($haceC / 60)) . ' min)')
            : nota('aviso', 'Programa en cPanel → Cron Jobs, cada minuto: /usr/local/bin/php ' . str_replace('\\', '/', $dir) . '/scripts/cron_correo.php (avisa los correos al instante).');
    }
    // Correo InnoTech: a qué servidor se conecta y cuántos ya lo sincronizaron
    if (is_file($dir . '/lib/mail/Correo.php')) {
        require_once $dir . '/lib/mail/Correo.php';
        // Semilla: el buzón del mismo cPanel (mail.innotech-solutions.com.ec, IMAP 993 y SMTP 465,
        // certificado verificado). Solo si nunca se configuró: lo que el admin cambió se respeta.
        // Con un Models.php anterior, Config::guardar() reescribe el archivo entero y
        // borraría Zoom, GitHub y Google: en ese caso no se siembra.
        if (empty((array)(Config::get('correo_buzon') ?? []))) {
            if (!method_exists('Config', 'respaldos')) {
                nota('error', 'No se sembró el servidor de correo: lib/core/Models.php es de la versión anterior y borraría el resto de la configuración. Súbelo de nuevo y repite.');
            } else {
                if (!$seco) Config::guardar(['correo_buzon' => Correo::DEFECTO]);
                nota('ok', 'Servidor de correo ' . ($seco ? 'se sembraría' : 'sembrado') . ': ' . Correo::DEFECTO['imap_host'] . ' (IMAP ' . Correo::DEFECTO['imap_puerto'] . ', SMTP ' . Correo::DEFECTO['smtp_puerto'] . ') para @' . Correo::DEFECTO['dominio']);
            }
        }
        $cc = Correo::conf();
        if (!Correo::activo()) {
            nota('aviso', 'Correo InnoTech apagado' . (function_exists('openssl_encrypt') ? ' (se prende en Notificaciones → Correo → Servidor de correo)' : ': falta la extensión openssl'));
        } else {
            $tc = $seco ? ['ok' => 0, 'reconectar' => 0] : Correo::totalCuentas();
            nota('info', 'Correo InnoTech: lee de ' . $cc['imap_host'] . ':' . $cc['imap_puerto'] . ' y envía por ' . $cc['smtp_host'] . ':' . $cc['smtp_puerto']
                . ' · ' . $tc['ok'] . ' persona(s) sincronizada(s)' . ($tc['reconectar'] ? ', ' . $tc['reconectar'] . ' por reconectar' : ''));
        }
    }

    /* Credenciales de Ajustes: si faltan todas, la config probablemente se reinició */
    /* Íconos de los catálogos: guardar Ajustes solo aceptaba fa-*, y los del
       design system quedaban con el genérico (todos los equipos con el mismo,
       todos los estados con el mismo). Los que vienen de fábrica vuelven al suyo. */
    paso('Íconos de estados, prioridades y equipos');
    $genericos = ['estados_tarea' => 'fa-circle-dot', 'prioridades' => 'fa-equals', 'estados_proyecto' => 'fa-flag', 'equipos' => 'fa-users'];
    $defC   = Config::defaults();
    $crudoC = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
    $arreglos = [];
    $nArreglos = 0;
    foreach ($genericos as $cat => $gen) {
        $lista = $crudoC[$cat] ?? null;
        if (!is_array($lista)) continue;
        foreach ($lista as $k => $item) {
            $defIco = $defC[$cat][$k]['icono'] ?? '';
            if (is_array($item) && ($item['icono'] ?? '') === $gen && $defIco !== '' && $defIco !== $gen) {
                $lista[$k]['icono'] = $defIco;
                $arreglos[$cat] = $lista;
                $nArreglos++;
            }
        }
    }
    if ($arreglos && !$seco) Config::guardar($arreglos);
    $nArreglos
        ? nota('ok', $nArreglos . ' ícono(s) ' . ($seco ? 'volverían' : 'volvieron') . ' al del design system: ' . implode(', ', array_keys($arreglos)))
        : nota('ok', 'Cada estado, prioridad y equipo tiene su ícono');

    /* Equipo de Diseñadores: se agrega UNA vez a los equipos guardados (si
       luego alguien lo quita en Ajustes, no vuelve). Si nunca se guardaron
       equipos, ya sale de los de fábrica (Config::defaults). */
    /* Íconos de proyecto: los de «Procesos» y «Design System» (iconos/DS/) entran a la lista
       corta del selector UNA vez cada uno (semillas.icono_*): si luego los quitan en Ajustes, no vuelven. */
    paso('Íconos de proyecto');
    foreach (['ds-procesos' => ['icono_procesos', 'Procesos'], 'ds-design-system' => ['icono_design_system', 'Design System']] as $icI => [$banderaI, $nombreI]) {
        $crudoI   = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
        $semillaI = (array)($crudoI['semillas'] ?? []);
        $listaI   = $crudoI['iconos'] ?? null;
        if (!empty($semillaI[$banderaI])) {
            nota('ok', 'El ícono «' . $nombreI . '» ya está en el selector de íconos de proyecto');
        } elseif (!method_exists('Config', 'respaldos')) {
            nota('error', 'No se agregó el ícono «' . $nombreI . '»: lib/core/Models.php es de la versión anterior y borraría el resto de la configuración. Súbelo de nuevo y repite.');
        } else {
            $nuevaI = is_array($listaI) && $listaI !== [] && !in_array($icI, $listaI, true) ? [...$listaI, $icI] : null;
            if (!$seco) Config::guardar(($nuevaI ? ['iconos' => $nuevaI] : []) + ['semillas' => [$banderaI => date('Y-m-d')] + $semillaI]);
            nota('ok', 'Ícono «' . $nombreI . '» ' . ($seco ? 'se agregaría' : 'agregado') . ' al selector de íconos de proyecto (al crear o editar un proyecto)');
        }
    }

    /* Portada «Procesos» (iconos/ilustraciones/procesos.svg): a Buinco se le pone UNA vez
       (semillas.portada_buinco), aunque tuviera «Sin portada». Luego se cambia al editar el proyecto. */
    paso('Portada de Buinco');
    $crudoB   = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
    $semillaB = (array)($crudoB['semillas'] ?? []);
    if (!empty($semillaB['portada_buinco'])) {
        nota('ok', 'Buinco ya tiene su portada de procesos (desde el ' . $semillaB['portada_buinco'] . ')');
    } elseif (!method_exists('Config', 'respaldos') || !isset(UI::PORTADAS['procesos'])) {
        nota('error', 'No se puso la portada de Buinco: lib/core/Models.php o lib/core/UI.php son de la versión anterior. Súbelos de nuevo y repite.');
    } else {
        $nB = 0;
        $repoB = new ProyectoRepo();
        foreach ($repoB->todos() as $pB) {
            if (mb_strtolower(trim((string)($pB['nombre'] ?? ''))) !== 'buinco' || ($pB['portada'] ?? '') === 'procesos') continue;
            if (!$seco) (new JsonStore('proyectos'))->update((int)$pB['id'], ['portada' => 'procesos']);
            $nB++;
        }
        if (!$seco) Config::guardar(['semillas' => ['portada_buinco' => date('Y-m-d')] + $semillaB]);
        nota('ok', $nB ? 'Buinco ' . ($seco ? 'quedaría' : 'quedó') . ' con la portada de procesos (el diagrama de flujo con los engranajes)'
            : 'No hay un proyecto «Buinco» sin la portada de procesos: nada que cambiar');
    }

    /* Colorimetría automática: los indicadores que el panel no calcula (CPI, presupuesto, margen,
       cobertura de pruebas, satisfacción y salud del equipo) se apagan UNA vez (semillas.col_solo_auto)
       en la configuración ya guardada; de fábrica ya salen apagados. Si la PMO los quiere anotar, los
       prende en Configuración y vuelve el formulario del mes. */
    paso('Colorimetría automática');
    $crudoC   = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
    $semillaC = (array)($crudoC['semillas'] ?? []);
    if (!empty($semillaC['col_solo_auto'])) {
        nota('ok', 'La colorimetría ya mide solo lo que calcula el panel (desde el ' . $semillaC['col_solo_auto'] . ')');
    } elseif (!method_exists('Config', 'respaldos') || !class_exists('Colorimetria') || !isset(Colorimetria::COMO['acep'])) {
        nota('error', 'No se ajustó la colorimetría: lib/core/Models.php o lib/releases/Colorimetria.php son de la versión anterior. Súbelos de nuevo y repite.');
    } else {
        $colC = (array)($crudoC['colorimetria'] ?? []);
        $apagC = [];
        foreach (Colorimetria::IND as $idC => $iC) {
            if (!empty($iC['auto']) || empty($colC['ind'][$idC]['act'])) continue;
            $colC['ind'][$idC]['act'] = false;
            $apagC[] = $iC['n'];
        }
        if (!$seco) Config::guardar(($apagC ? ['colorimetria' => $colC] : []) + ['semillas' => ['col_solo_auto' => date('Y-m-d')] + $semillaC]);
        nota('ok', $apagC ? 'Indicadores que se anotan a mano ' . ($seco ? 'se apagarían' : 'apagados') . ': ' . implode(', ', $apagC) . ' (se prenden en Configuración → Colorimetría)'
            : 'La colorimetría mide solo lo que calcula el panel');
    }

    paso('Equipos');
    $crudoE   = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
    $listaE   = $crudoE['equipos'] ?? null;
    $semillaE = (array)($crudoE['semillas'] ?? []);
    if (is_array($listaE) && $listaE !== [] && empty($semillaE['equipo_disenadores'])) {
        $yaHayE = false;
        foreach ($listaE as $kE => $vE) {
            $etqE = mb_strtolower(strtr((string)($vE['label'] ?? $kE), ['ñ' => 'n', 'Ñ' => 'n']));
            if ($kE === 'disenadores' || str_starts_with($etqE, 'disen')) $yaHayE = true;
        }
        if (!method_exists('Config', 'respaldos')) {
            nota('error', 'No se agregó el equipo Diseñadores: lib/core/Models.php es de la versión anterior y borraría el resto de la configuración. Súbelo de nuevo y repite.');
        } else {
            if (!$yaHayE) $listaE['disenadores'] = ['label' => 'Diseñadores', 'icono' => 'ds-disenadores'];
            if (!$seco) Config::guardar(($yaHayE ? [] : ['equipos' => $listaE]) + ['semillas' => ['equipo_disenadores' => date('Y-m-d')] + $semillaE]);
            nota('ok', $yaHayE ? 'Ya había un equipo de diseño: no se agrega otro'
                : 'Equipo «Diseñadores» ' . ($seco ? 'se agregaría' : 'agregado') . ': sale en el menú de la izquierda, debajo de Analistas');
        }
    }
    $cuentaE = array_fill_keys(array_keys(Catalogo::equipos()), 0);
    foreach ((new MiembroRepo())->todos() as $mE) foreach (MiembroRepo::equiposDe($mE) as $kE) $cuentaE[$kE] = ($cuentaE[$kE] ?? 0) + 1;
    $partesE = [];
    foreach (Catalogo::equipos() as $kE => [$etqE]) $partesE[] = $etqE . ': ' . $cuentaE[$kE];
    nota('info', implode(' · ', $partesE) . '. Para pasar gente de un equipo a otro: cualquier equipo → «Organizar equipos».');

    /* Grabaciones de Zoom → Google Drive (zoom_drive.php) */
    if (is_file($dir . '/lib/meetings/ZoomDrive.php')) {
        foreach (['mail/Correo', 'meetings/ZoomDrive'] as $mZ) if (is_file($dir . '/lib/' . $mZ . '.php')) require_once $dir . '/lib/' . $mZ . '.php';
        paso('Grabaciones de Zoom → Drive');
        if (!function_exists('curl_init')) nota('error', 'Falta la extensión cURL de PHP: sin ella no se pueden pasar las grabaciones a Drive.');
        $cZ = ZoomDrive::conf();
        if (!ZoomDrive::driveListo()) {
            nota('info', 'Sin conectar: entra a Ajustes → Reuniones → «Grabaciones a Drive» y pulsa «Conectar Google Drive».');
        } else {
            $rZ = ZoomDrive::resumen();
            nota('ok', 'Google Drive conectado (' . $cZ['email'] . ') · en cola: ' . $rZ['cola'] . ' · en Drive: ' . $rZ['drive']
                . ' · liberado de Zoom: ' . ZoomDrive::bytes((int)$rZ['liberado_bytes']) . ($rZ['errores'] ? ' · con error: ' . $rZ['errores'] : ''));
            // Reuniones que Zoom grabó en varias partes el mismo día: cuánto dura cada una (de Drive)
            if (method_exists('ZoomDrive', 'completarDuraciones')) {
                $durZ = ZoomDrive::completarDuraciones(150);
                if ($durZ) nota('ok', 'Duración leída de Drive para ' . $durZ . ' parte(s) de grabaciones cortadas en varias instancias');
            }
            $cronZ = json_decode((string)@file_get_contents($dir . '/data/cron_zoom_drive.json'), true);
            $haceZ = is_array($cronZ) ? time() - (int)($cronZ['t'] ?? 0) : null;
            ($haceZ !== null && $haceZ < 900)
                ? nota('ok', 'Cron de grabaciones corriendo (última vuelta hace ' . max(1, (int)round($haceZ / 60)) . ' min)')
                : nota('aviso', 'Para que las grabaciones pasen solas a Drive, en cPanel → Cron Jobs, cada 5 minutos: /usr/local/bin/php ' . str_replace('\\', '/', $dir) . '/scripts/cron_zoom_drive.php');
        }
    }

    /* Horario de subidas: lunes y jueves a las 22:00, todos los proyectos a la misma
       hora (se quitan las horas propias). Se aplica UNA vez (semillas.deploys_lun_jue_22):
       si luego alguien lo cambia en Ajustes → Despliegues, no vuelve. */
    paso('Horario de subidas');
    $crudoH   = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
    $semillaH = (array)($crudoH['semillas'] ?? []);
    if (!empty($semillaH['deploys_lun_jue_22'])) {
        nota('ok', 'Ya está el horario de lunes y jueves (desde el ' . $semillaH['deploys_lun_jue_22'] . '); lo que se cambie en Ajustes → Despliegues se respeta');
    } elseif (!method_exists('Config', 'respaldos')) {
        nota('error', 'No se cambió el horario: lib/core/Models.php es de la versión anterior y borraría el resto de la configuración. Súbelo de nuevo y repite.');
    } else {
        $depH = (array)($crudoH['deploys'] ?? []);
        $depH['cronograma'] = array_replace((array)($depH['cronograma'] ?? []), ['dias' => [1, 4], 'hora' => '22:00', 'horas' => []]);
        if (!$seco) Config::guardar(['deploys' => $depH, 'semillas' => ['deploys_lun_jue_22' => date('Y-m-d')] + $semillaH]);
        nota('ok', 'Horario de subidas ' . ($seco ? 'quedaría' : 'quedó') . ' en lunes y jueves a las 10:00 pm, igual para todos los proyectos. El contador muestra la más cercana; se cambia en Ajustes → Despliegues');
    }

    /* Releases: la planificación estratégica. Si el módulo está vacío y el repo trae
       la semilla (admin/semillas/releases-*.json, sacada de los Excel), se carga sola. */
    if (is_file($dir . '/lib/releases/Releases.php')) {
        require_once $dir . '/lib/releases/Releases.php';
        paso('Releases');
        try {
            $nRel = count((new JsonStore('rel_items'))->all());
            $semRel = Releases::semilla();
            if ($nRel === 0 && $semRel) {
                $rRel = Releases::sembrar($semRel, 'agregar', $seco);
                nota('ok', ($seco ? 'Cargaría' : 'Cargada') . ' la semilla ' . basename($semRel) . ': ' . $rRel['items_nuevos'] . ' ítems, '
                    . $rRel['revisiones'] . ' revisiones y ' . $rRel['hitos'] . ' hitos. Los equipos se vinculan solos a los proyectos «Equipo Alpha», «Equipo Beta»…');
            } elseif ($nRel === 0) {
                nota('info', 'Sin datos todavía: en el panel, Releases → Ajustes → Importar los dos Excel del cronograma.');
            } else {
                $tRel = Releases::tablero();
                nota('ok', $nRel . ' ítems · avance general ' . $tRel['total']['pct'] . ' % (esperado ' . $tRel['total']['esperado'] . ' %) · '
                    . $tRel['total']['atrasados'] . ' atrasados' . ($semRel ? ' · para volver a cargar la semilla: php admin/scripts/seed_releases.php' : ''));
            }
        } catch (Throwable $e) {
            nota('error', 'Releases: ' . $e->getMessage());
        }

        /* Orden de Felipe (30/10/2026): cuatro ítems de Alpha pasan a Beta, que es el
           equipo académico. Se aplica UNA vez (semillas.rel_beta_felipe): si después
           alguien los cambia desde el panel, no se vuelven a mover. Si la versión anterior
           alcanzó a crear el equipo «Académico» (semillas.rel_academico_felipe) y quedó
           vacío, se borra. */
        paso('Ítems de Alpha a Beta (académico)');
        try {
            $crudoAc = json_decode((string)@file_get_contents($dir . '/data/config.json'), true) ?: [];
            $semAc   = (array)($crudoAc['semillas'] ?? []);
            $codAc   = ['R1-A04', 'R2-A01', 'R2-A06', 'R3-A07'];
            if (!empty($semAc['rel_beta_felipe'])) {
                nota('ok', 'Los 4 ítems que pidió Felipe ya pasaron a Beta (el ' . $semAc['rel_beta_felipe'] . ').');
            } elseif (!(new JsonStore('rel_items'))->all()) {
                nota('info', 'Sin ítems todavía: nada que pasar a Beta.');
            } elseif (!Releases::equipo('Beta')) {
                nota('error', 'No hay un equipo «Beta»: no se movieron R1-A04, R2-A01, R2-A06 ni R3-A07. Usa php admin/scripts/mover_items.php con el nombre del equipo académico.');
            } else {
                $quienAc = 0;
                foreach ((new MiembroRepo())->todos() as $mAc) {
                    if (str_contains(Releases::normal((string)($mAc['nombre'] ?? '')), 'ronny')) { $quienAc = (int)$mAc['id']; break; }
                }
                $resAc = Releases::moverItems('Beta', $codAc, 'Por orden de Felipe (Beta es el equipo académico)', $quienAc, $seco);
                $hechosAc = array_keys(array_filter($resAc, fn($r) => $r['hecho']));
                // El equipo «Académico» que creó la versión anterior, si quedó sin nada
                $borradoAc = false;
                $eqAc = Releases::equipo('Académico');
                if ($eqAc && !empty($semAc['rel_academico_felipe']) && !$eqAc['miembros'] && !$eqAc['proyectos'] && empty($eqAc['sm_id'])
                    && !array_filter(Releases::items(), fn($it) => $it['equipo'] === 'Académico' && !in_array($it['codigo'], $codAc, true))
                    && !Releases::revisiones(['equipo' => 'Académico'])) {
                    if (!$seco) (new JsonStore('rel_equipos'))->delete((int)$eqAc['id']);
                    $borradoAc = true;
                }
                if (!$seco && method_exists('Config', 'respaldos')) Config::guardar(['semillas' => ['rel_beta_felipe' => date('Y-m-d')] + $semAc]);
                nota('ok', ($hechosAc ? ($seco ? 'Pasarían' : 'Pasaron') . ' a Beta (por orden de Felipe): ' . implode(', ', $hechosAc) . '. Salen de las revisiones que aún no se hacen.' : 'Los 4 ítems ya eran de Beta.')
                    . ($borradoAc ? ' ' . ($seco ? 'Borraría' : 'Borrado') . ' el equipo «Académico» que había quedado vacío.' : ''));
            }
        } catch (Throwable $e) {
            nota('error', 'Pasar a Beta: ' . $e->getMessage());
        }
    }

    /* Calendario general de feriados (lib/releases/Feriados.php): la primera vez carga los de este año
       y el siguiente (y los del Excel de Releases); después, solo los del año que viene si faltan.
       Esos días no son hábiles en todo el panel: sin daily, sin plazos ni avisos automáticos. */
    if (class_exists('Feriados')) {
        paso('Calendario de feriados');
        try {
            $guardadosF = Feriados::lista();
            $relF = class_exists('Releases') ? (array)(Releases::conf()['feriados'] ?? []) : [];
            if (!$guardadosF) {
                $nF = Feriados::sembrar($relF, $seco);
                nota('ok', ($seco ? 'Cargaría ' : 'Cargados ') . $nF . ' feriados nacionales (' . date('Y') . ' y ' . (date('Y') + 1) . '). Se ven y se corrigen en Calendario (menú «Mi espacio»).');
            } else {
                $sigF = (int)date('Y') + 1;
                $nF = array_filter($guardadosF, fn($f) => str_starts_with((string)$f['fecha'], $sigF . '-')) ? 0 : count(Feriados::sincronizar($sigF, $seco)['nuevos']);
                nota('ok', count(array_filter($guardadosF, fn($f) => !empty($f['activo']))) . ' feriados en el calendario' . ($nF ? ' · ' . ($seco ? 'agregaría' : 'agregados') . ' ' . $nF . ' de ' . $sigF : ''));
            }
            if (($hoyF = Feriados::hoy()) !== '') nota('info', 'Hoy es feriado (' . $hoyF . '): no hay daily ni avisos automáticos.');
        } catch (Throwable $e) {
            nota('error', 'Calendario de feriados: ' . $e->getMessage());
        }
    }

    /* Tutoriales que vienen con el deploy (el video en Drive): se publican una vez */
    if (is_file($dir . '/lib/help/Tutoriales.php')) {
        require_once $dir . '/lib/help/Tutoriales.php';
        paso('Tutoriales');
        try {
            $tutNuevos = Tutoriales::sembrarDelDeploy($seco);
            nota('ok', $tutNuevos
                ? ($seco ? 'Publicaría: ' : 'Publicado: ') . implode(' · ', $tutNuevos) . '. Cada uno tiene su «Copiar enlace» para compartirlo.'
                : count(Tutoriales::todos()) . ' tutoriales en el panel; los del deploy ya estaban.');
        } catch (Throwable $e) {
            nota('error', 'Tutoriales: ' . $e->getMessage());
        }
    }

    /* WhatsApp: reuniones y código para recuperar la contraseña */
    if (is_file($dir . '/lib/notifications/Whatsapp.php')) {
        require_once $dir . '/lib/notifications/Whatsapp.php';
        paso('WhatsApp');
        $waC = Whatsapp::conf();
        if (!Whatsapp::activo()) {
            nota('info', 'WhatsApp apagado: las reuniones y el código para recuperar la contraseña van por correo (se enciende en Ajustes → Reuniones → WhatsApp).');
        } else {
            $waOk = $seco ? null : Whatsapp::salud();
            $waOk === false
                ? nota('aviso', 'La pasarela de WhatsApp no contesta en ' . $waC['url'] . ': revisa la app en cPanel → Setup Node.js App (servicios/whatsapp/README.md).')
                : nota('ok', 'Pasarela de WhatsApp: ' . $waC['url'] . ($waOk ? ' (contesta)' : ''));
            $waCron = json_decode((string)@file_get_contents($dir . '/data/cron_whatsapp.json'), true);
            $waHace = is_array($waCron) ? time() - (int)($waCron['t'] ?? 0) : null;
            ($waHace !== null && $waHace < 300)
                ? nota('ok', 'Cron de WhatsApp corriendo (última vuelta hace ' . max(1, (int)round($waHace / 60)) . ' min)')
                : nota('aviso', 'Programa en cPanel → Cron Jobs, cada minuto: /usr/local/bin/php ' . str_replace('\\', '/', $dir) . '/scripts/cron_whatsapp.php (manda los avisos y los recordatorios).');
            if (!$seco) {
                $waCola = Whatsapp::resumenCola();
                if ($waCola['pendientes'] || $waCola['fallidos']) nota('info', 'Mensajes de WhatsApp en cola: ' . $waCola['pendientes'] . ' · fallidos en 24 h: ' . $waCola['fallidos']);
            }
        }
    }

    paso('Credenciales de Ajustes');
    $cfgA  = Config::all();
    $zoomA = (array)($cfgA['zoom'] ?? []);
    $corA  = (array)($cfgA['correo'] ?? []);
    $glA   = (array)($cfgA['google_login'] ?? []);
    $cred = [
        'Token de GitHub'          => ($cfgA['github_token'] ?? '') !== '',
        'Zoom (Account y Client)'  => ($zoomA['account_id'] ?? '') !== '' && ($zoomA['client_id'] ?? '') !== '' && ($zoomA['client_secret'] ?? '') !== '',
        'Correo de avisos (Gmail)' => !empty($corA['activo']) && (($corA['refresh_token'] ?? '') !== '' || ($corA['clave'] ?? '') !== ''),
        'Google (Client ID)'       => ($glA['client_id'] ?? '') !== '' || ($corA['client_id'] ?? '') !== '',
    ];
    foreach ($cred as $nombre => $hay) {
        $hay ? nota('ok', $nombre . ': guardado') : nota('aviso', $nombre . ': vacío (Ajustes → Integraciones)');
    }
    $respA = method_exists('Config', 'respaldos') ? Config::respaldos() : [];
    if ($respA) {
        nota('info', 'Respaldos de la configuración en data/: ' . implode(', ', array_map('basename', array_slice($respA, 0, 5)))
            . '. Para volver a uno: cp ' . $respA[0] . ' ' . $dir . '/data/config.json');
    }
    if (!in_array(true, $cred, true) && $respA) {
        nota('aviso', 'No hay ninguna credencial guardada pero sí respaldos: es probable que la configuración se haya reiniciado.');
    }

    /* Tareas programadas: los cron_*.php pasaron a admin/scripts/ (6/11/2026). Si el crontab de
       este usuario todavía llama a los de antes, se corrigen SOLO esas rutas y se dice cuáles. */
    paso('Tareas programadas (cron)');
    $cronViejos = ['cron_correo', 'cron_deploys', 'cron_recordatorios', 'cron_whatsapp', 'cron_zoom_drive'];
    $sinShell = !function_exists('shell_exec') || in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true);
    if ($sinShell) {
        nota('aviso', 'No se pudo revisar el crontab desde PHP. En cPanel → Cron Jobs cambia admin/cron_… por admin/scripts/cron_… si quedó alguno.');
    } else {
        $tabAntes = (string)@shell_exec('crontab -l 2>/dev/null');
        if (trim($tabAntes) === '') {
            nota('info', 'Este usuario no tiene tareas programadas en el crontab.');
        } else {
            $nCron = 0;
            $tabNuevo = preg_replace_callback('#/admin/(' . implode('|', $cronViejos) . ')\.php#', function ($m) use (&$nCron) { $nCron++; return '/admin/scripts/' . $m[1] . '.php'; }, $tabAntes);
            if (!$nCron) {
                nota('ok', 'El crontab ya llama a admin/scripts/.');
            } elseif ($seco) {
                nota('aviso', 'Se corregirían ' . $nCron . ' ruta(s) del crontab a admin/scripts/.');
            } else {
                $tmpCron = $dir . '/data/crontab.nuevo';
                @file_put_contents($tmpCron, $tabNuevo);
                @shell_exec('crontab ' . escapeshellarg($tmpCron) . ' 2>&1');
                @unlink($tmpCron);
                $ok = (string)@shell_exec('crontab -l 2>/dev/null') === $tabNuevo;
                $ok ? nota('ok', 'Crontab: ' . $nCron . ' ruta(s) ahora llaman a admin/scripts/ (los avisos, recordatorios y WhatsApp siguen solos).')
                    : nota('error', 'No se pudo corregir el crontab: en cPanel → Cron Jobs cambia admin/cron_… por admin/scripts/cron_….');
            }
        }
    }

    /* 7. Caché de PHP */
    paso('Caché');
    if (PHP_SAPI === 'cli' && !$seco) {
        // La caché de la web es otra: la vacía la primera visita al panel (lib/core/bootstrap.php)
        @file_put_contents($dir . '/data/opcache_limpiar.json', json_encode(['t' => date('c')])) !== false
            ? nota('ok', 'La web vacía su caché de PHP (OPcache) sola en la primera visita al panel: entra y ya ves la versión nueva.')
            : nota('aviso', 'No se pudo dejar la marca para vaciar la caché de la web: entra como administrador a Ajustes → Actualizar el panel → «Actualizar ahora».');
        if (function_exists('opcache_reset')) @opcache_reset();
    } elseif (function_exists('opcache_reset') && !$seco) {
        @opcache_reset();
        nota('ok', 'Caché de PHP (OPcache) vaciada');
    } else {
        nota('info', 'Sin OPcache que vaciar');
    }
    nota('info', 'El CSS y el JS se actualizan solos en el navegador: cada archivo va con la fecha en que se subió.');
}

if ($ejecutar) actualizarPanel($opc);

/* ---------- En la terminal: cada paso con su título ---------- */
if ($esCli) {
    echo PHP_EOL . 'Actualizando el panel' . ($opc['seco'] ? ' (solo mirando, sin escribir)' : '') . PHP_EOL;
    $marcas = ['ok' => '  OK     ', 'aviso' => '  AVISO  ', 'error' => '  ERROR  ', 'info' => '  ·      '];
    foreach ($pasos as [$titulo, $notas]) {
        echo PHP_EOL . '— ' . $titulo . PHP_EOL;
        foreach ($notas as [$nivel, $texto]) echo ($marcas[$nivel] ?? '  ') . $texto . PHP_EOL;
    }
    echo PHP_EOL . ($hayError ? 'Terminó CON ERRORES: revisa las líneas ERROR de arriba.'
        : ($opc['seco'] ? 'Revisión terminada: no se escribió nada (quita --seco para aplicarlo).' : 'Listo: el panel quedó actualizado.')) . PHP_EOL;
    exit($hayError ? 1 : 0);
}

/* ---------- En el navegador (solo administrador) ---------- */
UI::inicio('Actualizar el panel', 'ajustes');
UI::cabecera(
    'Actualizar el <span class="text-secondary">panel</span>',
    'Después de subir una versión nueva por FTP: revisa que esté todo, crea lo que falte y deja la IA con sus valores de fábrica (sin pisar lo que ya cambiaste). Se puede repetir sin riesgo.',
    '<form method="post"><button class="mc-btn mc-btn--primary mc-btn--md">' . UI::iconoDS('reintentar', 18) . '<span class="mc-btn__label">' . ($ejecutar ? 'Volver a ejecutar' : 'Actualizar ahora') . '</span></button></form>'
);
$tonos = ['ok' => ['success', 'exito'], 'aviso' => ['warning', 'alerta'], 'error' => ['danger', 'error'], 'info' => ['neutral', 'info']];
?>
<div class="ds" style="display:grid;gap:var(--space-4)">
  <?php if (!$ejecutar): ?>
    <?= UI::alertaDS('info', 'Todavía no se ha ejecutado', 'Pulsa «Actualizar ahora». Si tienes terminal, también puedes usar: <code class="mc-code-inline">php admin/actualizar.php</code>') ?>
  <?php else: ?>
    <?= $hayError
        ? UI::alertaDS('danger', 'Terminó con errores', 'Revisa los puntos en rojo: casi siempre es un archivo que no se subió.')
        : UI::alertaDS('success', 'El panel quedó actualizado', 'Los avisos en amarillo no impiden usarlo; son cosas para revisar.') ?>
    <?php foreach ($pasos as [$titulo, $notas]): ?>
    <section class="mc-card">
      <header class="mc-card__head"><div class="mc-card__titles"><h3 class="mc-card__title"><?= e($titulo) ?></h3></div></header>
      <div class="mc-card__body" style="display:grid;gap:8px">
        <?php foreach ($notas as [$nivel, $texto]): [$tono, $ico] = $tonos[$nivel]; ?>
        <div class="ds-fila" style="align-items:flex-start;flex-wrap:nowrap">
          <span class="mc-status mc-status--pill mc-status--<?= $tono ?>" style="flex:none"><span class="mc-status__content"><?= UI::iconoDS($ico, 14) ?><span class="mc-status__label"><?= ['ok' => 'Listo', 'aviso' => 'Revisar', 'error' => 'Error', 'info' => 'Dato'][$nivel] ?></span></span></span>
          <span style="font-size:var(--mc-fs-sm,.8125rem);line-height:1.5"><?= e($texto) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php UI::fin(); ?>
