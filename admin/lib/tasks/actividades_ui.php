<?php
/**
 * Los modales de las actividades complementarias (lib/tasks/Actividades.php):
 * «Registrar actividad» (elegir), tarea propia, requerimiento propio,
 * participación y «No cuenta». Los usan actividades.php y el
 * tablero del proyecto (proyecto.php), con assets/actividades.js y .css.
 * Envían por fetch: si el filtro rechaza algo, el error sale arriba del
 * modal y no se pierde lo escrito.
 */
require_once __DIR__ . '/Actividades.php';

class ActividadesUI
{
    private static function cabeza(string $id, string $icono, string $tono, string $titulo, string $sub): string
    {
        return '<header class="ds-modal__head"><span class="mc-tile mc-tile--sm mc-tile--' . $tono . '">' . UI::iconoDS($icono, 18) . '</span>'
            . '<div><h2 class="ds-modal__title" id="' . $id . '-t">' . e($titulo) . '</h2><p class="ds-modal__sub">' . e($sub) . '</p></div>'
            . '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar">' . UI::iconoDS('cerrar', 18) . '</button></header>';
    }

    private static function pie(string $texto, string $icono, string $variante = 'primary'): string
    {
        return '<footer class="ds-modal__foot"><button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>'
            . '<button class="mc-btn mc-btn--' . $variante . ' mc-btn--md" data-act-enviar>' . UI::iconoDS($icono, 18) . '<span class="mc-btn__label">' . e($texto) . '</span></button></footer>';
    }

    /** El aviso de error del filtro (lo llena actividades.js). */
    private static function error(): string
    {
        return '<div class="mc-alert mc-alert--danger mc-alert--compact" role="alert" data-act-error hidden>' . UI::iconoDS('alerta', 20, 'mc-alert__icon')
            . '<div class="mc-alert__content"><p class="mc-alert__desc" data-act-error-txt></p></div></div>';
    }

    private static function tipos(): array
    {
        return array_map(fn($t) => $t[0], Actividades::TIPOS);
    }

    /**
     * Tarea propia. $proyectos [id => nombre]; con $pidFijo el proyecto ya
     * está elegido (desde su tablero).
     */
    public static function modalPropia(array $proyectos, int $pidFijo = 0, string $volver = 'actividades.php'): string
    {
        ob_start(); ?>
<dialog class="ds-modal ac-dlg" id="dlg-act-propia" aria-labelledby="dlg-act-propia-t">
  <form method="post" action="actions.php" class="ds" data-act-form novalidate>
    <input type="hidden" name="accion" value="act_propia"><input type="hidden" name="volver" value="<?= e($volver) ?>">
    <?= self::cabeza('dlg-act-propia', 'mas', 'azul', 'Tarea propia', 'Lo que haces y nadie te pidió. Queda en el tablero del proyecto y en tu informe semanal.') ?>
    <div class="ds-modal__body">
      <?= self::error() ?>
      <?php if ($pidFijo > 0): ?>
      <input type="hidden" name="proyecto_id" value="<?= $pidFijo ?>">
      <?php else: ?>
      <div class="mc-field"><span class="mc-field__label">Proyecto</span>
        <?= UI::selectDS('proyecto_id', $proyectos, count($proyectos) === 1 ? (string)array_key_first($proyectos) : '', ['tam' => 'md', 'vacio' => 'Elige el proyecto…', 'aria' => 'Proyecto', 'buscar' => count($proyectos) > 8]) ?></div>
      <?php endif; ?>
      <div class="mc-field"><label class="mc-field__label" for="ac-p-titulo">Qué hiciste</label>
        <div class="mc-input"><input class="mc-input__control" id="ac-p-titulo" name="titulo" maxlength="160" required autocomplete="off" placeholder="Ej.: Corregir el filtro de fechas del reporte de notas"></div></div>
      <div class="mc-field"><span class="mc-field__label">Tipo</span>
        <?= UI::selectDS('tipo', self::tipos(), '', ['tam' => 'md', 'vacio' => 'Elige…', 'aria' => 'Tipo de actividad']) ?></div>
      <div class="ac-fila"><?= self::cuando('ac-p', 'Ya la hice', 'Por hacer') ?></div>
      <div class="mc-field"><label class="mc-field__label" for="ac-p-detalle">Qué resultado dejó</label>
        <div class="mc-input mc-input--multiline"><textarea class="mc-input__control" id="ac-p-detalle" name="detalle" rows="3" maxlength="1500" required placeholder="Lo que construiste, corregiste, probaste o documentaste, y dónde quedó."></textarea></div>
        <span class="mc-field__hint">Lo personal (un café, el almuerzo) no cuenta.</span></div>
    </div>
    <?= self::pie('Crear tarea', 'mas') ?>
  </form>
</dialog>
        <?php
        return (string)ob_get_clean();
    }

    /** El campo «Ya lo hice / Por hacer» y su fecha (tarea o requerimiento propio). */
    private static function cuando(string $pre, string $hecho, string $porHacer): string
    {
        $hoy = date('Y-m-d');
        $min = date('Y-m-d', strtotime('-' . Actividades::DIAS_ATRAS . ' days'));
        return '<div class="mc-field"><span class="mc-field__label">Estado</span>'
            . '<div class="mc-tabs mc-tabs--segmented ac-cuando" role="radiogroup" aria-label="Estado">'
            . '<label class="mc-tab is-active"><input type="radio" name="cuando" value="hecha" class="mc-sr-only" checked data-act-cuando>' . UI::iconoDS('check', 16) . e($hecho) . '</label>'
            . '<label class="mc-tab"><input type="radio" name="cuando" value="por_hacer" class="mc-sr-only" data-act-cuando>' . UI::iconoDS('reloj', 16) . e($porHacer) . '</label>'
            . '</div></div>'
            . '<div class="mc-field"><label class="mc-field__label" for="' . $pre . '-fecha" data-act-fecha-label>Cuándo</label>'
            . '<div class="ac-fecha"><input type="date" id="' . $pre . '-fecha" name="fecha" value="' . $hoy . '" min="' . $min . '" max="' . $hoy . '" required data-act-fecha data-hoy="' . $hoy . '" data-min="' . $min . '"></div></div>';
    }

    /**
     * Requerimiento propio: un requerimiento suelto que alguien le pidió directo
     * y que atendió (o va a atender). Queda en Requerimientos a su nombre.
     */
    public static function modalReq(string $volver = 'actividades.php'): string
    {
        ob_start(); ?>
<dialog class="ds-modal ac-dlg" id="dlg-act-req" aria-labelledby="dlg-act-req-t">
  <form method="post" action="actions.php" class="ds" data-act-form novalidate>
    <input type="hidden" name="accion" value="act_req"><input type="hidden" name="volver" value="<?= e($volver) ?>">
    <?= self::cabeza('dlg-act-req', 'requerimiento', 'naranja', 'Requerimiento propio', 'Algo que te pidieron directo o que salió de ti. Queda en Requerimientos a tu nombre y en tu informe semanal.') ?>
    <div class="ds-modal__body">
      <?= self::error() ?>
      <div class="mc-field"><label class="mc-field__label" for="ac-q-titulo">Qué atendiste</label>
        <div class="mc-input"><input class="mc-input__control" id="ac-q-titulo" name="titulo" maxlength="160" required autocomplete="off" placeholder="Ej.: Habilitar el acceso al aula virtual de un docente de Agronomía"></div></div>
      <div class="ac-fila">
        <div class="mc-field"><label class="mc-field__label" for="ac-q-sol">Quién lo pidió <span class="ac-opc">(opcional)</span></label>
          <div class="mc-input"><input class="mc-input__control" id="ac-q-sol" name="solicitante" maxlength="120" autocomplete="off" placeholder="Vacío si salió de ti"></div></div>
        <div class="mc-field"><span class="mc-field__label">Tipo</span>
          <?= UI::selectDS('tipo', self::tipos(), '', ['tam' => 'md', 'vacio' => 'Elige…', 'aria' => 'Tipo de actividad']) ?></div>
      </div>
      <div class="ac-fila"><?= self::cuando('ac-q', 'Ya lo atendí', 'Por atender') ?></div>
      <div class="mc-field"><label class="mc-field__label" for="ac-q-detalle">Qué resultado dejó</label>
        <div class="mc-input mc-input--multiline"><textarea class="mc-input__control" id="ac-q-detalle" name="detalle" rows="3" maxlength="1500" required placeholder="Qué hiciste y cómo quedó (por ejemplo, el usuario ya entra y ve sus cursos)."></textarea></div>
        <span class="mc-field__hint">Lo personal no cuenta.</span></div>
    </div>
    <?= self::pie('Registrar', 'check') ?>
  </form>
</dialog>
        <?php
        return (string)ob_get_clean();
    }

    /** «Registrar actividad»: las tres formas, cada una abre su modal. */
    public static function modalElegir(bool $conProyectos): string
    {
        $op = fn(string $dlg, string $icono, string $tono, string $titulo, string $sub) =>
            '<button type="button" class="ac-opcion" data-act-abrir="' . $dlg . '"><span class="mc-tile mc-tile--' . $tono . '">' . UI::iconoDS($icono, 20) . '</span>'
            . '<span class="ac-opcion__txt"><b>' . e($titulo) . '</b><small>' . e($sub) . '</small></span>' . UI::iconoDS('chevron-der', 18, 'ac-opcion__ir') . '</button>';
        ob_start(); ?>
<dialog class="ds-modal ac-dlg ac-dlg--sm" id="dlg-act-nueva" aria-labelledby="dlg-act-nueva-t">
  <div class="ds">
    <?= self::cabeza('dlg-act-nueva', 'mas', 'azul', 'Registrar actividad', 'Lo que hiciste fuera de tus tareas asignadas.') ?>
    <div class="ds-modal__body ac-opciones">
      <?php if ($conProyectos) echo $op('dlg-act-propia', 'estado-check-cuadro', 'azul', 'Tarea propia', 'En uno de tus proyectos: lo que haces y nadie te pidió.'); ?>
      <?= $op('dlg-act-req', 'requerimiento', 'naranja', 'Requerimiento propio', 'Algo suelto que te pidieron directo o que salió de ti.') ?>
      <?= $op('dlg-act-part', 'usuarios', 'petroleo', 'Participé en algo de otro', 'Una tarea de otro proyecto o un requerimiento. Lo confirma su responsable.') ?>
    </div>
  </div>
</dialog>
        <?php
        return (string)ob_get_clean();
    }

    /** Participación en una tarea de otro proyecto o en un requerimiento suelto (con buscador). */
    public static function modalParticipar(string $volver = 'actividades.php'): string
    {
        $hoy = date('Y-m-d');
        $min = date('Y-m-d', strtotime('-' . Actividades::DIAS_ATRAS . ' days'));
        ob_start(); ?>
<dialog class="ds-modal ac-dlg ac-dlg--lg" id="dlg-act-part" aria-labelledby="dlg-act-part-t">
  <form method="post" action="actions.php" class="ds" data-act-form novalidate>
    <input type="hidden" name="accion" value="act_participar"><input type="hidden" name="volver" value="<?= e($volver) ?>">
    <input type="hidden" name="tipo" value="" data-act-ref-tipo><input type="hidden" name="ref_id" value="" data-act-ref-id>
    <?= self::cabeza('dlg-act-part', 'usuarios', 'petroleo', 'Participé en una actividad', 'Sigue siendo de su responsable; tu aporte queda registrado y va a tu informe.') ?>
    <div class="ds-modal__body">
      <?= self::error() ?>
      <div class="mc-field" data-act-buscador><label class="mc-field__label" for="ac-buscar">Tarea o requerimiento</label>
        <div class="mc-input ac-buscar"><?= UI::iconoDS('buscar', 18, 'ac-buscar__ico') ?><input class="mc-input__control" type="search" id="ac-buscar" autocomplete="off" placeholder="Busca por el nombre o el #id" data-act-buscar></div>
        <div class="ac-res" data-act-res aria-live="polite"><p class="ac-res__nota">Escribe al menos 3 letras. Salen las tareas de todos los proyectos y los requerimientos sueltos.</p></div>
      </div>
      <div class="ac-elegida" data-act-elegida hidden>
        <span class="mc-tile mc-tile--sm mc-tile--petroleo" data-act-elegida-ico></span>
        <span class="ac-elegida__txt"><b class="truncate" data-act-elegida-tit></b><small class="truncate" data-act-elegida-sub></small></span>
        <button type="button" class="mc-btn mc-btn--ghost mc-btn--sm" data-act-cambiar><span class="mc-btn__label">Cambiar</span></button>
      </div>
      <div class="ac-fila">
        <div class="mc-field"><span class="mc-field__label">Tipo</span>
          <?= UI::selectDS('tipo_act', self::tipos(), '', ['tam' => 'md', 'vacio' => 'Elige…', 'aria' => 'Tipo de actividad']) ?></div>
        <div class="ac-fila ac-fila--par">
          <div class="mc-field"><label class="mc-field__label" for="ac-r-fecha">Fecha</label>
            <div class="ac-fecha"><input type="date" id="ac-r-fecha" name="fecha" value="<?= $hoy ?>" min="<?= $min ?>" max="<?= $hoy ?>" required></div></div>
          <div class="mc-field"><label class="mc-field__label" for="ac-r-horas">Horas</label>
            <div class="mc-input"><input class="mc-input__control mc-num" type="number" id="ac-r-horas" name="horas" min="0.5" max="12" step="0.5" inputmode="decimal" placeholder="Opcional"></div></div>
        </div>
      </div>
      <div class="mc-field"><label class="mc-field__label" for="ac-r-detalle">Qué hiciste tú</label>
        <div class="mc-input mc-input--multiline"><textarea class="mc-input__control" id="ac-r-detalle" name="detalle" rows="3" maxlength="1000" required placeholder="Ej.: Revisé con QA el endpoint de matrículas y encontré por qué fallaba el token."></textarea></div>
        <span class="mc-field__hint">Lo confirma quien tiene esa actividad. Mientras tanto sale «por confirmar».</span></div>
    </div>
    <?= self::pie('Registrar', 'check') ?>
  </form>
  <template data-act-ico="tarea"><?= UI::iconoDS('estado-check-cuadro', 18) ?></template>
  <template data-act-ico="req"><?= UI::iconoDS('requerimiento', 18) ?></template>
</dialog>
        <?php
        return (string)ob_get_clean();
    }

    /** «No cuenta», con el motivo que le llega a la persona. */
    public static function modalNoCuenta(string $volver = 'actividades.php'): string
    {
        ob_start(); ?>
<dialog class="ds-modal ac-dlg ac-dlg--sm" id="dlg-act-no" aria-labelledby="dlg-act-no-t">
  <form method="post" action="actions.php" class="ds" data-act-form novalidate>
    <input type="hidden" name="accion" value="act_validar"><input type="hidden" name="volver" value="<?= e($volver) ?>">
    <input type="hidden" name="cuenta" value="0"><input type="hidden" name="clase" value="" data-act-no-clase><input type="hidden" name="id" value="" data-act-no-id>
    <?= self::cabeza('dlg-act-no', 'cerrar', 'naranja', 'No cuenta', 'No sale en su informe semanal. Le llega tu motivo.') ?>
    <div class="ds-modal__body">
      <?= self::error() ?>
      <p class="ac-no__que truncate" data-act-no-que></p>
      <div class="mc-field"><label class="mc-field__label" for="ac-n-motivo">Por qué</label>
        <div class="mc-input mc-input--multiline"><textarea class="mc-input__control" id="ac-n-motivo" name="motivo" rows="3" maxlength="400" required placeholder="Ej.: Es parte de la tarea #812, que ya está en su informe."></textarea></div></div>
    </div>
    <?= self::pie('No cuenta', 'cerrar', 'danger') ?>
  </form>
</dialog>
        <?php
        return (string)ob_get_clean();
    }
}
