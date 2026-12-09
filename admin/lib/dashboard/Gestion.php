<?php
/**
 * Panel de gestión: el rendimiento de los últimos 7 días de la gente que uno lleva,
 * para coordinación, subgerencia y gerencia. Quién hizo cuánto, quién está cargado o
 * atrasado y quién lleva días sin moverse. Todo con datos del Hub; no reemplaza el
 * informe formal (ese es mensual y firmado), es la vista rápida del día a día.
 *
 * Quién ve a quién: coordinación ve a su equipo; dirección (gerencia y subgerencia),
 * a todos. Usa Perfiles::gente(). Pantalla: gestion.php.
 */
require_once __DIR__ . '/../team/Perfiles.php';

final class Gestion
{
    /** @return array{grupos:array, resumen:array, hace7:string} */
    public static function rendimiento(array $yo, ?int $ahora = null): array
    {
        $ahora = $ahora ?? time();
        $hoy = date('Y-m-d', $ahora);
        $hace7 = date('Y-m-d', $ahora - 7 * 86400);
        $mesIni = date('Y-m-01', $ahora);

        $miembros = (new MiembroRepo())->mapa();
        $gente = Perfiles::gente($yo, $miembros);   // la gente que uno lleva (su equipo o todos)
        // El admin sin cargo ve a todos (como la dirección)
        if (!$gente && (Auth::esAdmin() || Perfiles::esDireccion($yo))) {
            foreach ($miembros as $m) {
                if (MiembroRepo::deBaja($m) || (int)$m['id'] === (int)($yo['id'] ?? 0)) continue;
                if (MiembroRepo::tieneAcceso($m, 'supervisor') && !MiembroRepo::tieneAcceso($m, 'admin')) continue;
                $gente[(int)$m['id']] = $m;
            }
        }
        // El que mira también aparece (sale en su propio equipo), salvo que esté de baja
        if (!MiembroRepo::deBaja($yo)) $gente[(int)$yo['id']] = $yo;
        $finales = class_exists('Catalogo') ? Catalogo::estadosFinales() : ['hecho'];

        $tareas = (new TareaRepo())->todas();
        $reqs = (new RequerimientoRepo())->todos();
        $historias = [];
        if (class_exists('Releases')) { try { $historias = (new JsonStore('bl_historias'))->all(); } catch (\Throwable $e) {} }
        $ingresos = (new JsonStore('reunion_ingresos'))->all();

        $stat = function (int $p) use ($tareas, $reqs, $historias, $ingresos, $finales, $hoy, $hace7, $mesIni): array {
            $abiertas = $atrasadas = $hechas7 = $enCurso = 0;
            $ultimo = '';
            foreach ($tareas as $t) {
                foreach ((array)($t['historial'] ?? []) as $h) if ((int)($h['por'] ?? 0) === $p && (string)($h['t'] ?? '') > $ultimo) $ultimo = (string)$h['t'];
                if (!TareaRepo::tieneAsignado($t, $p)) continue;
                if (in_array($t['estado'] ?? '', $finales, true)) {
                    if (substr((string)($t['completada_en'] ?? ''), 0, 10) >= $hace7) $hechas7++;
                    continue;
                }
                $abiertas++;
                if (($t['estado'] ?? '') === 'en_curso') $enCurso++;
                $f = (string)($t['fecha_limite'] ?? '');
                if ($f !== '' && $f < $hoy && ($t['estado'] ?? '') !== 'revision') $atrasadas++;
            }
            $hu7 = 0;
            foreach ($historias as $h) {
                if ((int)($h['creado_por'] ?? 0) !== $p) continue;
                if (substr((string)($h['creado'] ?? ''), 0, 10) >= $hace7) $hu7++;
                if ((string)($h['creado'] ?? '') > $ultimo) $ultimo = (string)$h['creado'];
            }
            $reqAb = 0;
            foreach ($reqs as $r) {
                if (!RequerimientoRepo::tieneAsignado($r, $p)) continue;
                if (!RequerimientoRepo::cerrado($r)) $reqAb++;
            }
            $reu7 = [];
            foreach ($ingresos as $in) {
                if ((int)($in['miembro_id'] ?? 0) !== $p) continue;
                if ((string)($in['t'] ?? '') > $ultimo) $ultimo = (string)$in['t'];
                if (substr((string)($in['t'] ?? ''), 0, 10) >= $hace7) $reu7[(int)($in['reunion_id'] ?? 0)] = 1;
            }
            // «Actividad»: lo que movió esta semana (para ordenar de menos a más)
            $actividad = $hechas7 * 2 + $hu7 * 2 + count($reu7) + (substr($ultimo, 0, 10) >= $hace7 ? 1 : 0);
            return ['abiertas' => $abiertas, 'enCurso' => $enCurso, 'atrasadas' => $atrasadas, 'hechas7' => $hechas7,
                    'hu7' => $hu7, 'reqAbiertos' => $reqAb, 'reuniones7' => count($reu7), 'ultimo' => $ultimo, 'actividad' => $actividad];
        };

        $equipos = ['programacion' => 'Desarrollo', 'analistas' => 'Procesos', 'disenadores' => 'Diseño'];
        $grupos = [];
        $resumen = ['personas' => 0, 'hechas7' => 0, 'atrasadas' => 0, 'sinMovimiento' => 0, 'flojos' => 0];
        foreach ($gente as $m) {
            if (MiembroRepo::deBaja($m)) continue;
            $eq = '';
            foreach (array_keys($equipos) as $e) if (MiembroRepo::enEquipo($m, $e)) { $eq = $e; break; }
            if ($eq === '') $eq = 'otros';
            $s = $stat((int)$m['id']);
            $s['id'] = (int)$m['id'];
            $s['nombre'] = trim((string)$m['nombre']);
            $s['miembro'] = $m;
            $s['sinMov'] = $s['ultimo'] === '' || substr($s['ultimo'], 0, 10) < $hace7;
            $s['flojo'] = $s['actividad'] <= 1 && $s['abiertas'] > 0;   // poco movimiento pero con trabajo pendiente
            $s['cargado'] = $s['atrasadas'] >= 3 || $s['abiertas'] >= 12;
            $grupos[$eq][] = $s;
            $resumen['personas']++;
            $resumen['hechas7'] += $s['hechas7'];
            $resumen['atrasadas'] += $s['atrasadas'];
            if ($s['sinMov']) $resumen['sinMovimiento']++;
            if ($s['flojo']) $resumen['flojos']++;
        }
        // Dentro de cada equipo: primero quien menos movió (lo que pidió la coordinación)
        $orden = [];
        foreach ($equipos as $k => $tit) if (!empty($grupos[$k])) {
            usort($grupos[$k], fn($a, $b) => [$a['actividad'], $b['atrasadas']] <=> [$b['actividad'], $a['atrasadas']]);
            $orden[$tit] = $grupos[$k];
        }
        if (!empty($grupos['otros'])) { usort($grupos['otros'], fn($a, $b) => $a['actividad'] <=> $b['actividad']); $orden['Otros'] = $grupos['otros']; }

        return ['grupos' => $orden, 'resumen' => $resumen, 'hace7' => $hace7, 'hoy' => $hoy];
    }

    /** «hoy», «ayer», «hace 3 días», «—» */
    public static function cuando(string $iso): string
    {
        if ($iso === '') return 'nunca';
        $d = substr($iso, 0, 10);
        $hoy = date('Y-m-d');
        if ($d === $hoy) return 'hoy';
        if ($d === date('Y-m-d', strtotime('-1 day'))) return 'ayer';
        $dias = (int)round((strtotime($hoy) - strtotime($d)) / 86400);
        return $dias > 0 ? 'hace ' . $dias . ' días' : $d;
    }
}
