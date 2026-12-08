<?php
/**
 * Recursos de diseño: presentaciones, formatos, fondos, banners, logos, videos…
 * del equipo de Diseño, cada uno con sus archivos, sus enlaces y cómo usarlo.
 *
 *   · diseno.php          la biblioteca: buscador, categorías y tarjetas.
 *   · diseno.php?id=N     la ficha del material: vista previa, instrucciones,
 *                         archivos para descargar y enlaces (los videos se ven aquí).
 *   · Diseñadores y el administrador suben y editan con «Nuevo material» (un
 *     asistente de tres pasos, con barra de progreso al subir).
 *
 * Lógica: lib/design/Diseno.php · archivos: diseno_archivo.php · estilos: ds.css
 * («Recursos de diseño») · JS: assets/diseno.js.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
if (is_file(__DIR__ . '/lib/design/Diseno.php')) require_once __DIR__ . '/lib/design/Diseno.php';
if (!Auth::usuario()) redirigir('login.php');
if (!class_exists('Diseno')) redirigir('index.php', 'Falta lib/design/Diseno.php en el servidor.', 'error');
if (!Diseno::puedeVer()) redirigir('index.php', 'Recursos de diseño es para el equipo.', 'info');

$puede     = Diseno::puedeAdministrar();
$miembros  = (new MiembroRepo())->mapa();
$proyectos = [];
foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
$nombre    = fn(int $mid) => trim((string)($miembros[$mid]['nombre'] ?? ''));
$fechaCorta = function (string $f): string {
    $t = strtotime($f);
    if (!$t) return '—';
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return (int)date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1] . (date('Y', $t) !== date('Y') ? ' ' . date('Y', $t) : '');
};
$chipCat = function (array $r): string {
    [, $nom, $ico, $tono] = Diseno::categoria($r);
    return '<span class="dz-chip dz-tono--' . e($tono) . '">' . UI::iconoDS($ico, 14) . e($nom) . '</span>';
};
$baldosaExt = fn(array $a, string $clase = '') => '<span class="dz-ext dz-tono--' . e(Diseno::TONO_GRUPO[$a['grupo']] ?? 'azul') . ($clase !== '' ? ' ' . $clase : '') . '" aria-hidden="true">'
    . e(strtoupper(mb_substr((string)$a['ext'], 0, 4))) . '</span>';
// Lo que viaja al modal para editar
$datosEditar = fn(array $r) => json_encode([
    'id' => (int)$r['id'], 'titulo' => (string)$r['titulo'], 'categoria' => (string)$r['categoria'],
    'descripcion' => (string)($r['descripcion'] ?? ''), 'instrucciones' => (string)($r['instrucciones'] ?? ''),
    'proyectos' => Diseno::proyectosDe($r), 'destacado' => !empty($r['destacado']),
    'archivos' => array_map(fn($a) => ['k' => $a['k'], 'nombre' => $a['nombre'], 'ext' => $a['ext'], 'tipo' => $a['tipo'], 'peso' => Diseno::peso((int)($a['tam'] ?? 0))], Diseno::archivosDe($r)),
    'portada' => !empty($r['portada']['k']) ? ['url' => Diseno::urlArchivo($r, $r['portada']), 'nombre' => (string)$r['portada']['nombre']] : null,
    'enlaces' => array_map(fn($l) => ['texto' => (string)($l['texto'] ?? ''), 'url' => (string)$l['url']], (array)($r['enlaces'] ?? [])),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$botonesAdm = function (array $r, bool $grande = false) use ($datosEditar): string {
    $cls = 'mc-iconbtn' . ($grande ? '' : ' mc-iconbtn--sm');
    return '<button type="button" class="' . $cls . '" aria-label="Editar" data-ds-tip="Editar" data-dz-editar="' . e($datosEditar($r)) . '">' . UI::iconoDS('editar', $grande ? 18 : 16) . '</button>'
        . '<form method="post" action="actions.php" class="inline-form" data-confirmar="Se quita «' . e((string)$r['titulo']) . '» con todos sus archivos. Los enlaces externos (Figma, Drive…) no se tocan."'
        . ' data-confirmar-titulo="¿Quitar este material?" data-confirmar-ok="Sí, quitar">'
        . '<input type="hidden" name="accion" value="diseno_quitar"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'
        . '<button class="' . $cls . '" aria-label="Quitar" data-ds-tip="Quitar">' . UI::iconoDS('eliminar', $grande ? 18 : 16) . '</button></form>';
};
$btnNuevo = $puede ? '<button type="button" class="mc-btn mc-btn--primary mc-btn--md" data-dz-nuevo>' . UI::iconoDS('mas', 18) . '<span class="mc-btn__label">Nuevo material</span></button>' : '';

/* ======================= Ficha de un material ======================= */
$verId = (int)($_GET['id'] ?? 0);
if ($verId) {
    $r = Diseno::buscar($verId);
    if (!$r) redirigir('diseno.php', 'Ese material ya no existe.', 'error');
    $archivos = Diseno::archivosDe($r);
    $enlaces  = Diseno::enlacesDe($r);
    $imagenes = array_values(array_filter($archivos, fn($a) => $a['grupo'] === 'imagen'));
    $videosA  = array_values(array_filter($archivos, fn($a) => $a['grupo'] === 'video'));
    $videoL   = array_values(array_filter($enlaces, fn($l) => $l['video'] !== null));
    $portada  = Diseno::portada($r);
    $susP     = array_values(array_filter(array_map(fn($pid) => $proyectos[$pid] ?? null, Diseno::proyectosDe($r))));
    [, $catNom] = Diseno::categoria($r);

    UI::inicio((string)$r['titulo'] . ' · Recursos de diseño', 'diseno');
    UI::cabecera(e((string)$r['titulo']),
        e(trim((string)($r['descripcion'] ?? '')) !== '' ? (string)$r['descripcion'] : $catNom),
        ($puede ? $botonesAdm($r, true) . '<span class="ru-cab__sep" aria-hidden="true"></span>' : '')
        . '<a class="mc-iconbtn" href="diseno.php" aria-label="Regresar a Recursos de diseño" data-ds-tip="Regresar a Recursos de diseño">' . UI::iconoDS('chevron-izq', 18) . '</a>');
    ?>
<div class="ds dz dz-ficha" data-dz-pagina>
  <div class="dz-ficha__grid">
    <div class="dz-ficha__main">
      <?php // La vista grande: el primer video (enlace o archivo), si no la portada o la primera imagen ?>
      <?php if ($videoL): $v = $videoL[0]; ?>
      <button type="button" class="dz-vista dz-vista--video" <?= Diseno::datosVideo($v['video'], $v['texto'] !== '' ? $v['texto'] : (string)$r['titulo']) ?> aria-label="Ver el video">
        <img src="<?= e(Diseno::miniaturaVideo($v['video'])) ?>" alt="" loading="lazy" decoding="async">
        <span class="dz-vista__play" aria-hidden="true"><?= UI::iconoDS('play', 28) ?></span>
      </button>
      <?php elseif ($videosA): ?>
      <div class="dz-vista dz-vista--archivo"><video controls preload="metadata" src="<?= e(Diseno::urlArchivo($r, $videosA[0])) ?>"<?= $portada !== '' ? ' poster="' . e($portada) . '"' : '' ?>></video></div>
      <?php elseif ($portada !== ''): ?>
      <a class="dz-vista" href="<?= e($portada) ?>" target="_blank" rel="noopener" aria-label="Ver la imagen completa"><img src="<?= e($portada) ?>" alt="" decoding="async"></a>
      <?php else: [, , $icoC, $tonoC] = Diseno::categoria($r); ?>
      <div class="dz-vista dz-vista--sin dz-tono--<?= e($tonoC) ?>"><?= UI::iconoDS($icoC, 56) ?></div>
      <?php endif; ?>

      <section class="dz-bloque">
        <h2 class="dz-bloque__t"><?= UI::iconoDS('info', 18) ?> Cómo usarlo</h2>
        <?php if (trim((string)($r['instrucciones'] ?? '')) !== ''): ?>
        <div class="dz-instrucciones"><?= nl2br(preg_replace('~(https?://[^\s<]+)~', '<a href="$1" target="_blank" rel="noopener">$1</a>', e((string)$r['instrucciones']))) ?></div>
        <?php else: ?>
        <p class="dz-nada">Este material todavía no tiene instrucciones.<?= $puede ? ' Agrégalas con «Editar».' : '' ?></p>
        <?php endif; ?>
      </section>

      <?php if (count($imagenes) > 1): ?>
      <section class="dz-bloque">
        <h2 class="dz-bloque__t"><?= UI::iconoDS('ver', 18) ?> Vista previa <small><?= count($imagenes) ?></small></h2>
        <div class="dz-galeria">
          <?php foreach ($imagenes as $img): ?>
          <a class="dz-galeria__it" href="<?= e(Diseno::urlArchivo($r, $img)) ?>" target="_blank" rel="noopener" title="<?= e($img['nombre']) ?>">
            <img src="<?= e(Diseno::urlArchivo($r, $img)) ?>" alt="<?= e($img['nombre']) ?>" loading="lazy" decoding="async"></a>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>

    <aside class="dz-ficha__lado">
      <section class="dz-bloque">
        <h2 class="dz-bloque__t"><?= UI::iconoDS('descargar', 18) ?> Archivos <?php if ($archivos): ?><small><?= count($archivos) ?></small><?php endif; ?></h2>
        <?php if ($archivos): ?>
        <ul class="dz-lista">
          <?php foreach ($archivos as $a): ?>
          <li class="dz-lista__it">
            <?= $baldosaExt($a) ?>
            <span class="dz-lista__txt"><b title="<?= e($a['nombre']) ?>"><?= e($a['nombre']) ?></b><small><?= e($a['tipo']) ?> · <?= e(Diseno::peso((int)($a['tam'] ?? 0))) ?></small></span>
            <?php if ($a['en_linea']): ?>
            <a class="mc-iconbtn mc-iconbtn--sm" href="<?= e(Diseno::urlArchivo($r, $a)) ?>" target="_blank" rel="noopener" aria-label="Ver <?= e($a['nombre']) ?>" data-ds-tip="Ver"><?= UI::iconoDS('ver', 16) ?></a>
            <?php endif; ?>
            <a class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--primary" href="<?= e(Diseno::urlArchivo($r, $a, true)) ?>" aria-label="Descargar <?= e($a['nombre']) ?>" data-ds-tip="Descargar"><?= UI::iconoDS('descargar', 16) ?></a>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <p class="dz-nada">No tiene archivos para descargar<?= $enlaces ? ': usa los enlaces.' : '.' ?></p>
        <?php endif; ?>
      </section>

      <?php if ($enlaces): ?>
      <section class="dz-bloque">
        <h2 class="dz-bloque__t"><?= UI::iconoDS('enlace', 18) ?> Enlaces <small><?= count($enlaces) ?></small></h2>
        <ul class="dz-lista">
          <?php foreach ($enlaces as $l):
              $rot = $l['texto'] !== '' ? $l['texto'] : match ($l['clase']) { 'figma' => 'Abrir en Figma', 'canva' => 'Abrir en Canva', 'youtube' => 'Video en YouTube', 'drive' => 'Abrir en Drive', default => $l['host'] };
              $origen = match ($l['clase']) { 'figma' => 'Figma', 'canva' => 'Canva', 'youtube' => 'YouTube', 'drive' => 'Google Drive', default => $l['host'] }; ?>
          <li class="dz-lista__it">
            <span class="dz-ext dz-ext--ico dz-tono--<?= $l['video'] ? 'rojo' : 'azul' ?>" aria-hidden="true"><?= UI::iconoDS($l['video'] ? 'play' : 'enlace', 18) ?></span>
            <span class="dz-lista__txt"><b title="<?= e($rot) ?>"><?= e($rot) ?></b><small title="<?= e($l['url']) ?>"><?= e($origen) ?></small></span>
            <?php if ($l['video']): ?>
            <button type="button" class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--primary" <?= Diseno::datosVideo($l['video'], $rot) ?> aria-label="Ver el video" data-ds-tip="Ver aquí"><?= UI::iconoDS('play', 16) ?></button>
            <?php endif; ?>
            <a class="mc-iconbtn mc-iconbtn--sm" href="<?= e($l['url']) ?>" target="_blank" rel="noopener" aria-label="Abrir <?= e($rot) ?> en otra pestaña" data-ds-tip="Abrir"><?= UI::iconoDS('abrir-afuera', 16) ?></a>
          </li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>

      <section class="dz-bloque">
        <dl class="dz-datos">
          <div><dt>Categoría</dt><dd><?= $chipCat($r) ?></dd></div>
          <div><dt>Para</dt><dd class="dz-datos__proys"><?php if ($susP): foreach ($susP as $p): ?><span class="eq-chip" style="--pc:<?= e(ProyectoRepo::colorBase($p)) ?>"><?= e((string)$p['nombre']) ?></span><?php endforeach; else: ?>Todos los proyectos<?php endif; ?></dd></div>
          <div><dt>Subido por</dt><dd><?= e($nombre((int)($r['creado_por'] ?? 0)) ?: '—') ?></dd></div>
          <div><dt>Actualizado</dt><dd title="<?= e((string)($r['actualizado'] ?? '')) ?>"><?= e($fechaCorta((string)($r['actualizado'] ?? $r['creado'] ?? ''))) ?><?= (int)($r['actualizado_por'] ?? 0) && (int)$r['actualizado_por'] !== (int)($r['creado_por'] ?? 0) ? ' · ' . e(explode(' ', $nombre((int)$r['actualizado_por']))[0]) : '' ?></dd></div>
          <?php if ($puede): ?><div><dt>Descargas</dt><dd class="dz-num"><?= (int)($r['descargas'] ?? 0) ?></dd></div><?php endif; ?>
        </dl>
      </section>
    </aside>
  </div>
</div>
<?php
} else {
/* ======================= La biblioteca ======================= */
    $lista = Diseno::todos();
    $nCat = [];
    foreach ($lista as $r) { [$k] = Diseno::categoria($r); $nCat[$k] = ($nCat[$k] ?? 0) + 1; }

    UI::inicio('Recursos de diseño', 'diseno');
    UI::cabecera('<span class="text-secondary">Recursos</span> de diseño',
        'Presentaciones, formatos, fondos, banners y todo lo del equipo de Diseño, con cómo usar cada uno.',
        $lista ? $btnNuevo : '', 'equipo-disenadores');   // sin materiales, el botón va solo en el estado vacío
    ?>
<div class="ds dz" data-dz-pagina>
  <?php if ($lista): ?>
  <div class="dz-filtros">
    <label class="mc-input mc-input--md dz-buscar"><?= UI::iconoDS('buscar', 18, 'mc-input__icon') ?>
      <input class="mc-input__control" type="search" placeholder="Buscar por nombre, proyecto o para qué sirve" data-dz-buscar aria-label="Buscar materiales" autocomplete="off"></label>
    <nav class="vt-chips dz-chips" aria-label="Filtrar por categoría">
      <button type="button" class="vt-chip is-on" data-dz-filtro="">Todos <small><?= count($lista) ?></small></button>
      <?php foreach (Diseno::CATEGORIAS as $k => [$nom]): if (empty($nCat[$k])) continue; ?>
      <button type="button" class="vt-chip" data-dz-filtro="<?= e($k) ?>"><?= e($nom) ?> <small><?= $nCat[$k] ?></small></button>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="dz-grid" data-dz-grid>
    <?php foreach ($lista as $r):
        $rid = (int)$r['id'];
        [$ck, $cNom, $cIco, $cTono] = Diseno::categoria($r);
        $archivos = Diseno::archivosDe($r);
        $enl = Diseno::enlacesDe($r);
        $port = Diseno::portada($r);
        $susP = array_values(array_filter(array_map(fn($pid) => $proyectos[$pid] ?? null, Diseno::proyectosDe($r))));
        $exts = array_values(array_unique(array_map(fn($a) => strtoupper((string)$a['ext']), $archivos)));
        $buscar = mb_strtolower(implode(' ', [$r['titulo'], $cNom, $r['descripcion'] ?? '', $r['instrucciones'] ?? '', implode(' ', $exts),
            implode(' ', array_map(fn($p) => (string)$p['nombre'], $susP)), implode(' ', array_map(fn($a) => (string)$a['nombre'], $archivos))]));
        $partes = array_filter([$archivos ? count($archivos) . (count($archivos) === 1 ? ' archivo' : ' archivos') : '',
                                $enl ? count($enl) . (count($enl) === 1 ? ' enlace' : ' enlaces') : '']);
    ?>
    <article class="dz-card" id="dz-<?= $rid ?>" data-dz-card data-cat="<?= e($ck) ?>" data-buscar="<?= e($buscar) ?>">
      <a class="dz-card__vista<?= $port === '' ? ' dz-card__vista--sin dz-tono--' . e($cTono) : '' ?>" href="diseno.php?id=<?= $rid ?>" tabindex="-1" aria-hidden="true">
        <?php if ($port !== ''): ?><img src="<?= e($port) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><?= UI::iconoDS($cIco, 40) ?><?php endif; ?>
        <?php if (!empty($r['destacado'])): ?><span class="dz-card__dest"><?= UI::iconoDS('favorito', 14) ?> Destacado</span><?php endif; ?>
      </a>
      <div class="dz-card__cuerpo">
        <?= $chipCat($r) ?>
        <h2 class="dz-card__t"><a href="diseno.php?id=<?= $rid ?>" title="<?= e((string)$r['titulo']) ?>"><?= e((string)$r['titulo']) ?></a></h2>
        <?php if (trim((string)($r['descripcion'] ?? '')) !== ''): ?><p class="dz-card__d"><?= e((string)$r['descripcion']) ?></p><?php endif; ?>
      </div>
      <footer class="dz-card__pie">
        <span class="dz-card__meta">
          <?php foreach (array_slice($exts, 0, 2) as $x): ?><span class="dz-tag"><?= e(mb_substr($x, 0, 5)) ?></span><?php endforeach; ?>
          <?= e($partes ? implode(' · ', $partes) : 'Sin archivos aún') ?>
        </span>
        <?php if ($puede): ?><span class="dz-card__adm"><?= $botonesAdm($r) ?></span><?php endif; ?>
      </footer>
    </article>
    <?php endforeach; ?>
  </div>
  <p class="dz-sin" data-dz-sin hidden>Ningún material coincide. Prueba con otra palabra u otra categoría.</p>
  <?php else: ?>
    <?= UI::vacioDS('equipo-disenadores', 'Todavía no hay materiales', $puede
        ? 'Sube el primero: una presentación, un formato, un fondo o un banner, con sus archivos y cómo usarlo.'
        : 'Cuando el equipo de Diseño suba presentaciones, formatos, fondos o banners, salen aquí para descargarlos.', $btnNuevo) ?>
  <?php endif; ?>
</div>
<?php
}

/* ======================= Subir o editar (Diseñadores y admin) ======================= */
if ($puede):
    $opcProy = array_map(fn($p) => (string)$p['nombre'], $proyectos);
    asort($opcProy, SORT_NATURAL | SORT_FLAG_CASE);
    $pasos = [
        ['Material', 'Qué es', 'Nombre, categoría y para quién es.', 'ds-disenadores'],
        ['Cómo usarlo', 'Las instrucciones', 'Cuándo usarlo, qué cambiar y qué no.', 'ds-info'],
        ['Archivos', 'Archivos y enlaces', 'Lo que se descarga, la portada y los enlaces.', 'ds-descargar'],
    ];
?>
<dialog id="dlg-dz" class="dlg-meca dlg-wizard dlg-dz">
  <form method="post" action="actions.php" class="dlg-form wz" enctype="multipart/form-data" data-dz-form autocomplete="off">
    <input type="hidden" name="accion" value="diseno_guardar">
    <input type="hidden" name="id" value="">
    <?= UI::wizardRiel('ds-disenadores', 'Nuevo material', 'Recursos de diseño', $pasos) ?>
    <div class="wz-cuerpo">
      <header>
        <div>
          <h4 class="wz-titulo-paso"></h4>
          <p class="wz-ayuda-paso"></p>
        </div>
        <button type="button" class="dlg-close" onclick="this.closest('dialog').close()" aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
      </header>

      <section class="wz-panel">
        <label class="campo"><span>Título</span>
          <input class="input-meca" name="titulo" required maxlength="120" placeholder="Ej. Plantilla de presentación institucional UBE"></label>
        <div class="campo-doble">
          <label class="campo"><span>Categoría</span>
            <?= UI::selectDS('categoria', array_map(fn($c) => $c[0], Diseno::CATEGORIAS), '', ['aria' => 'Categoría', 'vacio' => 'Elige la categoría', 'attrs' => 'required data-dz-cat', 'tam' => 'md']) ?></label>
          <label class="campo"><span>Para <small>(si no eliges, es para todos)</small></span>
            <?= str_replace('<select ', '<select data-ph="Todos los proyectos" aria-label="Proyectos" data-dz-proys ', UI::select('proyectos', $opcProy, [], false, '', true)) ?></label>
        </div>
        <label class="campo"><span>Descripción corta <small>(opcional)</small></span>
          <input class="input-meca" name="descripcion" maxlength="240" placeholder="Ej. 16:9, con portada, agenda y cierre. Colores y letras de la marca."></label>
        <div class="campo" data-sin-resumen><?= UI::checkDS('destacado', false, 'Destacarlo', 'Sale primero en la biblioteca, con una estrella.') ?></div>
      </section>

      <section class="wz-panel">
        <label class="campo"><span>Cómo usarlo <small>(opcional, pero ayuda mucho)</small></span>
          <textarea class="input-meca dz-instr" name="instrucciones" rows="11" maxlength="6000"
                    placeholder="Ej.&#10;1. Duplica la presentación antes de editarla.&#10;2. Cambia solo los textos y las fotos; el logo y los colores no se tocan.&#10;3. Exporta en PDF para enviarla por correo.&#10;Letra: Montserrat (está en la carpeta Tipografías)."></textarea>
          <small class="campo-ayuda">Cuándo se usa, qué se puede cambiar, qué no, con qué programa se abre y cómo exportarlo.</small></label>
      </section>

      <section class="wz-panel dz-paso3" data-wz-sin-foco>
        <div class="campo" data-sin-resumen><span>Archivos para descargar</span>
          <label class="dz-soltar" data-dz-soltar>
            <input type="file" name="archivos[]" multiple class="mc-sr-only" data-dz-archivos>
            <span class="dz-soltar__ico" aria-hidden="true"><?= UI::iconoDS('importar', 22) ?></span>
            <b>Arrastra tus archivos aquí</b>
            <small>o <u>elígelos de tu computadora</u></small>
            <small class="dz-soltar__max">Hasta <?= Diseno::MAX_MB ?> MB cada uno</small>
            <span class="dz-soltar__tipos" aria-label="Formatos aceptados">
              <?php foreach (['PPTX', 'PDF', 'PNG', 'JPG', 'SVG', 'PSD', 'AI', 'FIG', 'MP4', 'ZIP'] as $tx): ?><span><?= $tx ?></span><?php endforeach; ?>
            </span>
          </label>
          <ul class="dz-subir-lista" data-dz-lista hidden></ul>
        </div>

        <div class="campo" data-sin-resumen><span>Portada de la tarjeta <small>(opcional)</small></span>
          <div class="dz-portada">
            <label class="dz-portada__marco" for="dz-portada-inp" title="Elegir la portada">
              <img alt="" data-dz-portada-img hidden>
              <span class="dz-portada__vacio" data-dz-portada-vacio aria-hidden="true"><?= UI::iconoDS('ver', 22) ?></span>
            </label>
            <div class="dz-portada__txt">
              <b data-dz-portada-nombre>Sin portada</b>
              <small>JPG o PNG, mejor en 16:9 (1600 × 900). Si no eliges una, se usa la primera imagen de los archivos.</small>
              <span class="dz-portada__acc">
                <label class="mc-btn mc-btn--secondary mc-btn--sm" for="dz-portada-inp"><?= UI::iconoDS('importar', 16) ?><span class="mc-btn__label" data-dz-portada-txt>Elegir imagen</span></label>
                <button type="button" class="mc-btn mc-btn--ghost mc-btn--sm" data-dz-portada-quitar hidden><?= UI::iconoDS('eliminar', 16) ?><span class="mc-btn__label">Quitar</span></button>
              </span>
            </div>
            <input type="file" id="dz-portada-inp" name="portada" accept="image/png,image/jpeg,image/webp,image/gif" class="mc-sr-only" data-dz-portada>
            <input type="hidden" name="quitar_portada" value="0">
          </div>
        </div>

        <div class="campo" data-sin-resumen><span>Enlaces <small>(Figma, Canva, Drive, YouTube…)</small></span>
          <div class="dz-enlaces" data-dz-enlaces></div>
          <button type="button" class="mc-btn mc-btn--ghost mc-btn--sm dz-enlaces__mas" data-dz-enlace-mas><?= UI::iconoDS('mas', 16) ?><span class="mc-btn__label">Agregar otro enlace</span></button>
          <small class="campo-ayuda">Los videos de YouTube o Drive se ven dentro del panel. En Drive, compártelos con «Cualquier persona con el enlace».</small>
        </div>
        <div class="campo" data-sin-resumen data-dz-avisar><?= UI::checkDS('avisar', false, 'Avisar al equipo', 'Les llega a todos en la campana del panel.') ?></div>
      </section>

      <div class="wz-pie">
        <div class="dz-subida" data-dz-subida hidden role="status" aria-live="polite">
          <div class="dz-subida__barra"><span data-dz-barra></span></div>
          <p class="dz-subida__txt"><span data-dz-subida-txt>Subiendo…</span>
            <button type="button" class="dz-subida__acc" data-dz-cancelar>Cancelar</button>
            <button type="button" class="dz-subida__acc" data-dz-reintentar hidden>Reintentar</button></p>
        </div>

        <span class="wz-contador"></span>
        <div class="wz-acciones">
          <button type="button" class="btn-outline btn-meca btn-neutro wz-atras"><?= UI::iconoDS('chevron-izq', 16) ?> Atrás</button>
          <button type="button" class="btn-primary btn-meca wz-siguiente">Siguiente <?= UI::iconoDS('chevron-der', 16) ?></button>
          <button type="submit" class="btn-primary btn-meca wz-guardar"><?= UI::iconoDS('check', 16) ?> <span data-dz-guardar-txt>Publicar</span></button>
        </div>
      </div>
    </div>
  </form>
</dialog>
<template id="tpl-dz-enlace">
  <div class="dz-enlace">
    <label class="mc-input mc-input--md dz-enlace__url">
      <span class="dz-enlace__ico" data-dz-enl-ico aria-hidden="true"><?= UI::iconoDS('enlace', 18) ?></span>
      <input class="mc-input__control" name="enlace_url[]" type="url" inputmode="url" maxlength="1000" spellcheck="false" placeholder="Pega el enlace (https://…)" aria-label="Dirección del enlace">
    </label>
    <button type="button" class="mc-iconbtn mc-iconbtn--sm dz-enlace__quitar" data-dz-enlace-quitar aria-label="Quitar este enlace" data-ds-tip="Quitar"><?= UI::iconoDS('eliminar', 16) ?></button>
    <label class="mc-input mc-input--md dz-enlace__nombre">
      <span class="dz-enlace__ico dz-enlace__ico--sutil" aria-hidden="true"><?= UI::iconoDS('editar', 16) ?></span>
      <input class="mc-input__control" name="enlace_texto[]" maxlength="80" placeholder="Nombre que verá el equipo (ej. Archivo en Figma)" aria-label="Nombre del enlace">
    </label>
    <small class="dz-enlace__tipo" data-dz-enl-tipo hidden></small>
  </div>
</template>
<script>window.DZ_MAX_MB = <?= (int)Diseno::MAX_MB ?>;
window.DZ_ICONOS = <?= json_encode(['enlace' => UI::iconoDS('enlace', 18), 'video' => UI::iconoDS('play', 18), 'figma' => UI::iconoDS('design-system', 18),
    'canva' => UI::iconoDS('disenadores', 18), 'drive' => UI::iconoDS('carpeta', 18), 'error' => UI::iconoDS('alerta', 18)], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<?php endif; ?>
<script src="<?= asset('assets/diseno.js') ?>" defer></script>
<?php UI::fin(); ?>
