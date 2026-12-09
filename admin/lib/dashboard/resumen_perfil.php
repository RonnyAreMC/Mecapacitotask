<?php
/**
 * Las secciones del Resumen según el perfil (datos: ResumenPerfil). Usa las
 * mismas piezas del Resumen (rs-sec, rs-card, rs-fila, rs-tag) para verse
 * igual. Cada una se pliega y se recuerda como las demás (data-rs-sec).
 */
function resumenPerfilHtml(array $pf): string
{
    $miembros = $pf['miembros'];
    $hoy = $pf['hoy'];
    $plural = fn(int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);
    $sec = function (string $clave, string $titulo, string $cuerpo, string $extra = ''): string {
        return '<section class="rs-sec rs-sec--perfil" data-rs-sec="' . e($clave) . '" aria-labelledby="rs-sec-' . e($clave) . '">'
            . '<header class="rs-sec__cab"><h2 class="rs-sec__t" id="rs-sec-' . e($clave) . '">' . e($titulo) . $extra . '</h2>'
            . '<button type="button" class="rs-sec__plegar" data-rs-plegar aria-expanded="true" aria-controls="rs-sec-c-' . e($clave) . '" aria-label="Plegar ' . e($titulo) . '" data-ds-tip="Plegar">'
            . UI::icono('ds-chevron-arriba') . '</button></header>'
            . '<div class="rs-sec__cuerpo" id="rs-sec-c-' . e($clave) . '">' . $cuerpo . '</div></section>';
    };
    $vacio = fn(string $txt) => '<p class="rs-nota pf-vacio">' . $txt . '</p>';
    $tag = fn(string $tono, string $txt, string $tip = '') => '<span class="rs-tag rs-tag--' . $tono . '"' . ($tip !== '' ? ' title="' . e($tip) . '"' : '') . '>' . $txt . '</span>';
    $cifra = fn(string $valor, string $rot, string $tono = '') => '<div class="pf-cifra' . ($tono !== '' ? ' pf-cifra--' . $tono : '') . '"><b>' . $valor . '</b><span>' . e($rot) . '</span></div>';
    $nombreCorto = fn(array $m) => explode(' ', trim((string)$m['nombre']))[0];
    $html = '';

    /* ---------- Gerencia y subgerencia: el panorama ---------- */
    if (!empty($pf['panorama'])) {
        $pn = $pf['panorama'];
        $d = $pn['desarrollo'];
        $pr = $pn['procesos'];
        $cards = '<article class="rs-card pf-area"><header class="rs-card__cab"><h3 class="rs-card__t">Desarrollo</h3>'
            . '<span class="rs-card__extra">' . $plural($d['personas'], 'persona', 'personas') . '</span></header><div class="pf-cifras">'
            . $cifra((string)$d['atrasadas'], 'tareas atrasadas', $d['atrasadas'] ? 'rosa' : 'verde')
            . $cifra((string)$d['hechas7'], 'terminadas en 7 días', 'azul')
            . $cifra((string)$d['sinMovimiento'], 'sin movimiento en 3 días', $d['sinMovimiento'] ? 'ambar' : 'verde')
            . '</div></article>'
            . '<article class="rs-card pf-area"><header class="rs-card__cab"><h3 class="rs-card__t">Procesos</h3>'
            . '<span class="rs-card__extra">' . $plural($pr['personas'], 'persona', 'personas') . '</span></header><div class="pf-cifras">'
            . $cifra((string)$pr['hu7'], 'historias en 7 días', 'azul')
            . $cifra((string)$pr['reqAbiertos'], 'requerimientos abiertos', 'lila')
            . $cifra((string)$pr['sinMovimiento'], 'sin movimiento en 3 días', $pr['sinMovimiento'] ? 'ambar' : 'verde')
            . '</div></article>';
        $filas = '';
        foreach (array_slice($pn['proyectos'], 0, 8) as $x) {
            $p = $x['p'];
            $filas .= '<li><a class="rs-fila" href="proyecto.php?id=' . (int)$p['id'] . '">'
                . '<span class="pf-avance" style="--pc:' . e(ProyectoRepo::colorBase($p)) . ';--v:' . (int)$x['avance'] . '"><b>' . (int)$x['avance'] . '%</b></span>'
                . '<span class="rs-fila__txt"><b title="' . e((string)$p['nombre']) . '">' . e((string)$p['nombre']) . '</b>'
                . '<small>' . $plural($x['abiertas'], 'tarea abierta', 'tareas abiertas') . ' de ' . $x['total'] . '</small></span>'
                . ($x['atrasadas'] ? $tag('rosa', $plural($x['atrasadas'], 'atrasada', 'atrasadas')) : $tag('verde', 'al día')) . '</a></li>';
        }
        $cards .= '<article class="rs-card pf-proyectos"><header class="rs-card__cab"><h3 class="rs-card__t">Proyectos activos</h3>'
            . '<span class="rs-card__extra">' . count($pn['proyectos']) . '</span></header>'
            . ($filas !== '' ? '<ul class="rs-filas">' . $filas . '</ul>' : $vacio('Todavía no hay proyectos con tareas.')) . '</article>';
        $html .= $sec('panorama', 'Panorama del equipo', '<div class="rs-grid pf-grid-panorama">' . $cards . '</div>');
    }

    /* ---------- Coordinación: su gente ---------- */
    if (!empty($pf['equipo']) && empty($pf['panorama'])) {
        $esProcesos = $pf['equipoDe'] === 'analistas';
        $gente = $pf['equipo'];
        // Arriba, quien necesita atención: atrasos y sin movimiento
        uasort($gente, function ($a, $b) use ($hoy) {
            $quieto = fn($x) => $x['ultimo'] === '' || substr($x['ultimo'], 0, 10) < date('Y-m-d', strtotime($hoy . ' -3 days')) ? 1 : 0;
            return [$b['atrasadas'], $quieto($b)] <=> [$a['atrasadas'], $quieto($a)] ?: strnatcasecmp($a['m']['nombre'], $b['m']['nombre']);
        });
        $tarjetas = '';
        foreach ($gente as $gid => $g) {
            $m = $g['m'];
            $quieto = $g['ultimo'] === '' || substr($g['ultimo'], 0, 10) < date('Y-m-d', strtotime($hoy . ' -3 days'));
            $chips = $esProcesos
                ? $tag('azul', $plural($g['hu7'], 'historia', 'historias'), 'Historias de usuario que subió en los últimos 7 días')
                  . $tag('lila', $plural($g['reqAbiertos'], 'requerimiento', 'requerimientos'), 'Requerimientos sueltos abiertos')
                  . $tag('cian', $plural(count($g['reuniones7']), 'reunión', 'reuniones'), 'Reuniones a las que entró desde el panel en 7 días')
                  . ($g['atrasadas'] ? $tag('rosa', $plural($g['atrasadas'], 'atrasada', 'atrasadas')) : '')
                : $tag('azul', $plural($g['abiertas'], 'abierta', 'abiertas'), 'Tareas abiertas')
                  . ($g['atrasadas'] ? $tag('rosa', $plural($g['atrasadas'], 'atrasada', 'atrasadas')) : $tag('verde', 'al día'))
                  . $tag('verde', $plural($g['hechas7'], 'hecha', 'hechas') . ' en 7 días', 'Tareas terminadas en los últimos 7 días')
                  . $tag('cian', $plural(count($g['reuniones7']), 'reunión', 'reuniones'), 'Reuniones a las que entró desde el panel en 7 días');
            $tarjetas .= '<a class="pf-persona" href="colaborador.php?id=' . (int)$gid . '">'
                . '<span class="pf-persona__cab">' . UI::avatar($m, 36) . '<span class="pf-persona__txt"><b title="' . e((string)$m['nombre']) . '">' . e((string)$m['nombre']) . '</b>'
                . '<small>' . e(trim((string)($m['rol'] ?? '')) ?: 'Sin rol') . '</small></span></span>'
                . '<span class="pf-persona__chips">' . $chips . '</span>'
                . '<small class="pf-persona__ultimo' . ($quieto ? ' is-quieto' : '') . '">' . UI::icono('ds-reloj') . ' Último movimiento: ' . e(ResumenPerfil::cuando($g['ultimo'], $hoy)) . '</small></a>';
        }
        $titulo = 'Tu equipo · ' . ($esProcesos ? 'Procesos' : 'Desarrollo');
        $html .= $sec('equipo', $titulo, $tarjetas !== '' ? '<div class="pf-gente">' . $tarjetas . '</div>' : $vacio('Todavía no hay nadie en ' . ($esProcesos ? 'Analistas' : 'Programadores') . '.'),
            ' <span class="rs-sec__n">' . count($gente) . '</span>');
    }

    /* ---------- Product Owner ---------- */
    if (!empty($pf['po'])) {
        $cards = '';
        foreach ($pf['po'] as $pid => $x) {
            $p = $x['p'];
            $hu = '';
            foreach ($x['hu'] as $k => $n) {
                $tono = ['por_hacer' => 'gris', 'en_curso' => 'azul', 'en_revision' => 'ambar', 'hecho' => 'verde'][$k] ?? 'gris';
                $hu .= $tag($tono, $n . ' ' . mb_strtolower((string)((class_exists('Backlog') ? Backlog::ESTADOS : [])[$k][0] ?? $k)));
            }
            $filas = '';
            foreach (array_slice($x['enPruebas'], 0, 4) as $t) {
                $f = (string)(($t['desplegada_en'] ?? '') ?: ($t['completada_en'] ?? ''));
                $filas .= '<li><a class="rs-fila" href="proyecto.php?id=' . (int)$pid . '&amp;tarea=' . (int)$t['id'] . '">'
                    . '<span class="rs-ic pf-ic--pruebas" aria-hidden="true">' . UI::icono('ds-laboratorio') . '</span>'
                    . '<span class="rs-fila__txt"><b title="' . e((string)$t['titulo']) . '">' . e((string)$t['titulo']) . '</b>'
                    . '<small>En pruebas desde ' . e(ResumenPerfil::cuando($f, $hoy)) . '</small></span></a></li>';
            }
            $nP = count($x['enPruebas']);
            $cards .= '<article class="rs-card pf-po" style="--pc:' . e(ProyectoRepo::colorBase($p)) . '"><header class="rs-card__cab">'
                . '<h3 class="rs-card__t"><span class="pf-punto" aria-hidden="true"></span>' . e((string)$p['nombre']) . '</h3>'
                . '<a class="rs-card__ver" href="proyecto.php?id=' . (int)$pid . '">Abrir</a></header>'
                . '<div class="pf-bloque"><span class="pf-rot">Historias de usuario</span><span class="pf-chips">' . ($x['huTotal'] ? $hu : '<small class="pf-nada">Todavía no tiene historias.</small>') . '</span></div>'
                . '<div class="pf-bloque"><span class="pf-rot">En el servidor de pruebas' . ($nP ? ' <em class="pf-n">' . $nP . '</em>' : '') . '</span>'
                . ($filas !== '' ? '<ul class="rs-filas">' . $filas . '</ul>' : '<small class="pf-nada">Nada esperando tu revisión en pruebas.</small>') . '</div>'
                . ($x['porSubir'] ? '<p class="rs-nota">' . $plural($x['porSubir'], 'tarea terminada falta', 'tareas terminadas faltan') . ' subir al servidor de pruebas.</p>' : '')
                . '</article>';
        }
        $html .= $sec('po', 'Como Product Owner', '<div class="rs-grid pf-grid-po">' . $cards . '</div>');
    }

    /* ---------- Análisis (procesos) ---------- */
    if (!empty($pf['analisis'])) {
        $a = $pf['analisis'];
        $filasHu = '';
        foreach ($a['huUltimas'] as $h) {
            [$estTxt, $estTono] = (class_exists('Backlog') ? Backlog::ESTADOS : [])[$h['estado']] ?? [$h['estado'], 'gris'];
            $filasHu .= '<li><a class="rs-fila" href="proyecto.php?id=' . (int)$h['proyecto_id'] . '#vista-sprints">'
                . '<span class="rs-ic pf-ic--hu" aria-hidden="true">' . UI::icono('ds-documento') . '</span>'
                . '<span class="rs-fila__txt"><b title="' . e((string)$h['titulo']) . '">' . e((string)$h['codigo'] . ' · ' . $h['titulo']) . '</b>'
                . '<small>' . e((string)($pf['proyectos'][(int)$h['proyecto_id']]['nombre'] ?? 'Proyecto')) . ' · ' . e(ResumenPerfil::cuando((string)($h['creado'] ?? ''), $hoy)) . '</small></span>'
                . $tag(['ambar' => 'ambar', 'verde' => 'verde', 'azul' => 'azul'][$estTono] ?? 'gris', e(mb_strtolower((string)$estTxt))) . '</a></li>';
        }
        $filasReu = '';
        foreach (array_slice($a['reuniones7'], 0, 4, true) as $rid => $x) {
            $r = $x['reunion'];
            $ts = strtotime($x['t']);
            $filasReu .= '<li><div class="rs-fila"><span class="rs-dia rs-dia--lila"><b>' . (int)date('j', $ts) . '</b><small>' . e(['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', $ts) - 1]) . '</small></span>'
                . '<span class="rs-fila__txt"><b>' . e(trim((string)($r['topic'] ?? '')) ?: 'Reunión') . '</b>'
                . '<small>' . e((string)($pf['proyectos'][(int)($r['proyecto_id'] ?? 0)]['nombre'] ?? 'Reunión general')) . ' · entró a las ' . e(date('H:i', $ts)) . '</small></span></div></li>';
        }
        $cards = '<article class="rs-card"><header class="rs-card__cab"><h3 class="rs-card__t">Historias de usuario</h3>'
            . '<span class="rs-card__extra">' . $a['hu7'] . ' en 7 días · ' . $a['huTotal'] . ' en total</span></header>'
            . ($filasHu !== '' ? '<ul class="rs-filas">' . $filasHu . '</ul>' : $vacio('Todavía no subiste historias. Se suben en la pestaña Sprints de cada proyecto o con «Importar historias».')) . '</article>'
            . '<article class="rs-card"><header class="rs-card__cab"><h3 class="rs-card__t">Reuniones con tu equipo</h3>'
            . '<span class="rs-card__extra">' . $plural(count($a['reuniones7']), 'en 7 días', 'en 7 días') . '</span></header>'
            . ($filasReu !== '' ? '<ul class="rs-filas">' . $filasReu . '</ul>' : $vacio('En los últimos 7 días no entraste a reuniones desde el panel. Entra con el botón «Entrar» para que quede tu asistencia.')) . '</article>'
            . '<article class="rs-card"><header class="rs-card__cab"><h3 class="rs-card__t">Requerimientos sueltos</h3>'
            . '<a class="rs-card__ver" href="bandeja.php">Ver</a></header><div class="pf-cifras">'
            . $cifra((string)$a['reqAbiertos'], 'abiertos', $a['reqAbiertos'] ? 'lila' : 'verde')
            . $cifra((string)$a['reqCerradosMes'], 'cerrados este mes', 'verde') . '</div></article>';
        $html .= $sec('analisis', 'Tu trabajo de análisis', '<div class="rs-grid rs-grid--3 pf-grid-3">' . $cards . '</div>');
    }

    /* ---------- Diseño ---------- */
    if (!empty($pf['diseno'])) {
        $x = $pf['diseno'];
        $mini = '';
        foreach ($x['ultimos'] as $r) {
            $port = Diseno::portada($r);
            [, $cNom, $cIco, $cTono] = Diseno::categoria($r);
            $mini .= '<a class="pf-mat" href="diseno.php?id=' . (int)$r['id'] . '" title="' . e((string)$r['titulo']) . '">'
                . ($port !== '' ? '<img src="' . e($port) . '" alt="" loading="lazy" decoding="async">' : '<span class="pf-mat__sin dz-tono--' . e($cTono) . '">' . UI::iconoDS($cIco, 28) . '</span>')
                . '<span class="pf-mat__t">' . e((string)$r['titulo']) . '</span></a>';
        }
        $mas = $x['masBajado'] && (int)($x['masBajado']['descargas'] ?? 0) > 0
            ? '<p class="rs-nota">El más bajado: <b>' . e((string)$x['masBajado']['titulo']) . '</b> (' . $plural((int)$x['masBajado']['descargas'], 'descarga', 'descargas') . ').</p>' : '';
        $cards = '<article class="rs-card"><header class="rs-card__cab"><h3 class="rs-card__t">Tus materiales</h3><a class="rs-card__ver" href="diseno.php">Abrir</a></header>'
            . '<div class="pf-cifras">' . $cifra((string)$x['mios'], 'materiales subidos', 'azul') . $cifra((string)$x['descargas'], 'descargas del equipo', 'verde') . '</div>' . $mas . '</article>'
            . '<article class="rs-card pf-ultimos"><header class="rs-card__cab"><h3 class="rs-card__t">Lo último en Recursos de diseño</h3>'
            . '<span class="rs-card__extra">' . $x['total'] . '</span></header>'
            . ($mini !== '' ? '<div class="pf-mats">' . $mini . '</div>' : $vacio('Todavía no hay materiales. Sube el primero en Recursos de diseño.')) . '</article>';
        $html .= $sec('diseno', 'Diseño', '<div class="rs-grid pf-grid-diseno">' . $cards . '</div>');
    }
    return $html;
}
