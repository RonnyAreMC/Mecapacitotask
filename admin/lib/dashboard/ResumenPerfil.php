<?php
/**
 * Lo que el Resumen (resumen.php) muestra según el perfil de la persona
 * (lib/team/Perfiles.php), además de «Lo de hoy»:
 *
 *   · analista (procesos): las historias de usuario que subió, las reuniones a
 *     las que entró desde el panel y sus requerimientos sueltos. No se le cuentan
 *     tareas como a un dev.
 *   · diseño: sus materiales en Recursos de diseño, cuántas veces se bajaron y lo
 *     último que subió el equipo.
 *   · PO: por cada proyecto suyo, las historias por estado, lo que ya está en el
 *     servidor de pruebas para que lo revise y lo que falta subir.
 *   · coordinación: su gente (desarrollo → Programadores; procesos → Analistas),
 *     una tarjeta por persona con lo suyo de los últimos 7 días.
 *   · gerencia y subgerencia: los proyectos con su avance y lo atrasado, y cómo
 *     van desarrollo y procesos.
 *
 * Todo sale de lo que ya guarda el panel; lo que no hay queda vacío.
 */
final class ResumenPerfil
{
    public static function datos(array $yo, ?int $ahora = null): array
    {
        $ahora ??= time();
        $mid = (int)($yo['id'] ?? 0);
        $hoy = date('Y-m-d', $ahora);
        $hace7 = date('Y-m-d', strtotime($hoy . ' -6 days'));
        $mesIni = date('Y-m-01', $ahora);
        $finales = Catalogo::estadosFinales();
        $miembros = (new MiembroRepo())->mapa();
        $proyectos = [];
        foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
        $tareas = (new TareaRepo())->todas();
        $reqs = (new RequerimientoRepo())->todos();
        // Las historias (Backlog) usan los ítems de Releases: se cargan los dos o ninguno
        if (!class_exists('Releases') && is_file(__DIR__ . '/../releases/Releases.php')) require_once __DIR__ . '/../releases/Releases.php';
        if (class_exists('Releases') && !class_exists('Backlog') && is_file(__DIR__ . '/../backlog/Backlog.php')) require_once __DIR__ . '/../backlog/Backlog.php';
        $historias = class_exists('Releases') && class_exists('Backlog') ? Backlog::historias() : [];
        $estadosHu = class_exists('Backlog') ? Backlog::ESTADOS : [];
        // Entró a una reunión desde el panel (reunion_entrar.php): la asistencia que sí queda
        $ingresos = (new JsonStore('reunion_ingresos'))->all();
        $reuniones = [];
        foreach ((new ReunionRepo())->todas() as $r) $reuniones[(int)$r['id']] = $r;

        $out = ['enfoque' => Perfiles::enfoque($yo), 'cargo' => Perfiles::cargo($yo), 'etiqueta' => Perfiles::etiqueta($yo),
                'hoy' => $hoy, 'hace7' => $hace7, 'proyectos' => $proyectos, 'miembros' => $miembros];

        // Lo de una persona en los últimos 7 días (para las tarjetas de coordinación y la de análisis)
        $dePersona = function (int $p) use ($tareas, $reqs, $historias, $ingresos, $reuniones, $finales, $hoy, $hace7, $mesIni): array {
            $abiertas = $atrasadas = $hechas7 = 0;
            $ultimo = '';
            foreach ($tareas as $t) {
                foreach ((array)($t['historial'] ?? []) as $h) {
                    if ((int)($h['por'] ?? 0) === $p && (string)($h['t'] ?? '') > $ultimo) $ultimo = (string)$h['t'];
                }
                if (!TareaRepo::tieneAsignado($t, $p)) continue;
                if (in_array($t['estado'] ?? '', $finales, true)) {
                    if (substr((string)($t['completada_en'] ?? ''), 0, 10) >= $hace7) $hechas7++;
                    continue;
                }
                $abiertas++;
                $f = (string)($t['fecha_limite'] ?? '');
                if ($f !== '' && $f < $hoy && ($t['estado'] ?? '') !== 'revision') $atrasadas++;
            }
            $hu7 = $huTotal = 0;
            $huUltimas = [];
            foreach ($historias as $h) {
                if ((int)($h['creado_por'] ?? 0) !== $p) continue;
                $huTotal++;
                $c = substr((string)($h['creado'] ?? ''), 0, 10);
                if ($c >= $hace7) $hu7++;
                if ((string)($h['creado'] ?? '') > $ultimo) $ultimo = (string)$h['creado'];
                $huUltimas[] = $h;
            }
            usort($huUltimas, fn($a, $b) => strcmp((string)($b['creado'] ?? ''), (string)($a['creado'] ?? '')));
            $reqAb = $reqCerr = 0;
            foreach ($reqs as $r) {
                if (!RequerimientoRepo::tieneAsignado($r, $p)) continue;
                if (RequerimientoRepo::cerrado($r)) { if (substr((string)($r['cerrado_en'] ?? ''), 0, 10) >= $mesIni) $reqCerr++; }
                else $reqAb++;
            }
            $reu7 = [];
            foreach ($ingresos as $in) {
                if ((int)($in['miembro_id'] ?? 0) !== $p) continue;
                if ((string)($in['t'] ?? '') > $ultimo) $ultimo = (string)$in['t'];
                if (substr((string)($in['t'] ?? ''), 0, 10) < $hace7) continue;
                $rid = (int)($in['reunion_id'] ?? 0);
                $reu7[$rid] = ['t' => max((string)$in['t'], (string)($reu7[$rid]['t'] ?? '')), 'reunion' => $reuniones[$rid] ?? null];
            }
            uasort($reu7, fn($a, $b) => strcmp($b['t'], $a['t']));
            return ['abiertas' => $abiertas, 'atrasadas' => $atrasadas, 'hechas7' => $hechas7, 'hu7' => $hu7, 'huTotal' => $huTotal,
                    'huUltimas' => array_slice($huUltimas, 0, 5), 'reqAbiertos' => $reqAb, 'reqCerradosMes' => $reqCerr,
                    'reuniones7' => $reu7, 'ultimo' => $ultimo];
        };

        /* ---------- Análisis (procesos) ---------- */
        if (Perfiles::esAnalista($yo)) {
            $an = $dePersona($mid);
            // Con cargo, lo propio de análisis sale solo si tiene algo (si no, eran ceros que estorban)
            if (Perfiles::cargo($yo) === '' || $an['huTotal'] || $an['reqAbiertos'] || $an['reqCerradosMes'] || $an['reuniones7']) $out['analisis'] = $an;
        }

        /* ---------- Diseño ---------- */
        if (Perfiles::esDiseno($yo) && is_file(__DIR__ . '/../design/Diseno.php')) {
            require_once __DIR__ . '/../design/Diseno.php';
            $todos = Diseno::todos();
            $mios = array_values(array_filter($todos, fn($r) => (int)($r['creado_por'] ?? 0) === $mid));
            usort($todos, fn($a, $b) => strcmp((string)($b['creado'] ?? ''), (string)($a['creado'] ?? '')));
            $out['diseno'] = [
                'mios' => count($mios),
                'descargas' => array_sum(array_map(fn($r) => (int)($r['descargas'] ?? 0), $mios)),
                'masBajado' => $mios ? array_reduce($mios, fn($c, $r) => (int)($r['descargas'] ?? 0) > (int)($c['descargas'] ?? -1) ? $r : $c) : null,
                'ultimos' => array_slice($todos, 0, 4),
                'total' => count($todos),
            ];
        }

        /* ---------- Product Owner ---------- */
        $misPo = Perfiles::proyectosPO($mid, $proyectos);
        if ($misPo) {
            $po = [];
            foreach ($misPo as $pid => $p) {
                $porEstado = array_fill_keys(array_keys($estadosHu), 0);
                foreach ($historias as $h) if ((int)$h['proyecto_id'] === $pid) $porEstado[$h['estado']] = ($porEstado[$h['estado']] ?? 0) + 1;
                $enPruebas = $porSubir = [];
                foreach ($tareas as $t) {
                    if ((int)($t['proyecto_id'] ?? 0) !== $pid) continue;
                    $ent = TareaRepo::entregaDe($t);
                    if ($ent === 'pruebas') $enPruebas[] = $t;
                    elseif ($ent === 'por_subir') $porSubir[] = $t;
                }
                usort($enPruebas, fn($a, $b) => strcmp((string)($b['desplegada_en'] ?? $b['completada_en'] ?? ''), (string)($a['desplegada_en'] ?? $a['completada_en'] ?? '')));
                $po[$pid] = ['p' => $p, 'hu' => $porEstado, 'huTotal' => array_sum($porEstado), 'enPruebas' => $enPruebas, 'porSubir' => count($porSubir)];
            }
            // Arriba, el que tiene más esperando su revisión en pruebas
            uasort($po, fn($a, $b) => count($b['enPruebas']) <=> count($a['enPruebas']) ?: strcasecmp($a['p']['nombre'], $b['p']['nombre']));
            $out['po'] = $po;
        }

        /* ---------- Coordinación: su gente ---------- */
        if (Perfiles::cargo($yo) !== '') {
            $gente = [];
            foreach (Perfiles::gente($yo, $miembros) as $gid => $g) $gente[$gid] = ['m' => $g] + $dePersona($gid);
            $out['equipo'] = $gente;
            $out['equipoDe'] = Perfiles::equipoDe(Perfiles::cargo($yo));
        }

        /* ---------- Gerencia y subgerencia: el panorama ---------- */
        if (Perfiles::esDireccion($yo)) {
            $panorama = [];
            foreach ($proyectos as $pid => $p) {
                if (($p['estado'] ?? 'activo') !== 'activo') continue;
                $ab = $atr = $tot = $hechas = 0;
                foreach ($tareas as $t) {
                    if ((int)($t['proyecto_id'] ?? 0) !== $pid) continue;
                    $tot++;
                    if (in_array($t['estado'] ?? '', $finales, true)) { $hechas++; continue; }
                    $ab++;
                    $f = (string)($t['fecha_limite'] ?? '');
                    if ($f !== '' && $f < $hoy && ($t['estado'] ?? '') !== 'revision') $atr++;
                }
                if (!$tot) continue;
                $panorama[] = ['p' => $p, 'total' => $tot, 'abiertas' => $ab, 'atrasadas' => $atr, 'avance' => (int)round($hechas * 100 / $tot)];
            }
            usort($panorama, fn($a, $b) => $b['atrasadas'] <=> $a['atrasadas'] ?: $a['avance'] <=> $b['avance']);
            // Desarrollo y procesos, sumados
            $sumar = function (string $eq) use ($miembros, $dePersona): array {
                $s = ['personas' => 0, 'atrasadas' => 0, 'hechas7' => 0, 'hu7' => 0, 'reqAbiertos' => 0, 'sinMovimiento' => 0];
                foreach ($miembros as $m) {
                    if (MiembroRepo::deBaja($m) || !MiembroRepo::enEquipo($m, $eq)) continue;
                    if (MiembroRepo::tieneAcceso($m, 'supervisor') && !MiembroRepo::tieneAcceso($m, 'admin')) continue;
                    $x = $dePersona((int)$m['id']);
                    $s['personas']++;
                    foreach (['atrasadas', 'hechas7', 'hu7', 'reqAbiertos'] as $k) $s[$k] += $x[$k];
                    if ($x['ultimo'] === '' || substr($x['ultimo'], 0, 10) < date('Y-m-d', strtotime('-3 days'))) $s['sinMovimiento']++;
                }
                return $s;
            };
            $out['panorama'] = ['proyectos' => $panorama, 'desarrollo' => $sumar('programacion'), 'procesos' => $sumar('analistas')];
        }
        return $out;
    }

    /** «hoy», «ayer», «hace 3 días», «12 nov» o «sin movimiento». */
    public static function cuando(string $f, string $hoy): string
    {
        $d = substr($f, 0, 10);
        if ($d === '') return 'sin movimiento';
        $dias = (int)floor((strtotime($hoy) - strtotime($d)) / 86400);
        if ($dias <= 0) return 'hoy';
        if ($dias === 1) return 'ayer';
        if ($dias < 7) return 'hace ' . $dias . ' días';
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        return (int)date('j', strtotime($d)) . ' ' . $meses[(int)date('n', strtotime($d)) - 1];
    }
}
