<?php
/**
 * Planificación estratégica (planificacion.php): la reunión semanal de
 * subgerencia y coordinaciones (lib/team/Perfiles.php) y el cronograma de lo que
 * se acordó, semana por semana.
 *
 *   · Cada semana (de lunes a domingo) tiene su reunión: una reunión general del
 *     panel cuyo tema empieza con «Planificación estratégica» (se crea desde la
 *     Agenda, el día que decidan). Con su transcripción —o con notas pegadas— la
 *     IA arma los pendientes de la semana.
 *   · Cada pendiente tiene responsable, día y proyecto, y dice si YA ESTÁ en el
 *     panel (una tarea #id o un requerimiento R id) o no; lo que no está se
 *     convierte en requerimiento con un clic. Se agregan, editan o quitan a mano.
 *   · Lo enlazado toma su estado del panel (si la tarea se completó, el pendiente
 *     está hecho); lo demás se marca a mano. Las semanas pasadas quedan de historial.
 *
 * Datos: colección «plan_semanas» (una fila por semana, con sus pendientes).
 */
final class PlanEstrategico
{
    public const ESTADOS = ['pendiente' => ['Pendiente', 'azul'], 'hecho' => ['Hecho', 'verde'], 'no' => ['No se hizo', 'rosa']];
    public const TEMA = 'Planificación estratégica';
    private const DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private static function repo(): JsonStore
    {
        return new JsonStore('plan_semanas');
    }

    /* ---------------- Semanas ---------------- */

    /** El lunes de la semana de $fecha (Y-m-d). */
    public static function lunes(string $fecha = ''): string
    {
        $ts = $fecha !== '' && strtotime($fecha) ? strtotime($fecha) : time();
        return date('Y-m-d', strtotime('monday this week', $ts));
    }

    /** Los días de la semana: Y-m-d => «Lunes 7» */
    public static function dias(string $lunes, bool $conFinde = false): array
    {
        $out = [];
        for ($i = 0; $i < ($conFinde ? 7 : 5); $i++) {
            $f = date('Y-m-d', strtotime($lunes . ' +' . $i . ' days'));
            $out[$f] = self::DIAS[$i] . ' ' . (int)date('j', strtotime($f));
        }
        return $out;
    }

    /** «7 al 11 dic» */
    public static function rango(string $lunes): string
    {
        $vie = strtotime($lunes . ' +4 days');
        $l = strtotime($lunes);
        return (int)date('j', $l) . (date('n', $l) !== date('n', $vie) ? ' ' . self::MESES[(int)date('n', $l) - 1] : '')
            . ' al ' . (int)date('j', $vie) . ' ' . self::MESES[(int)date('n', $vie) - 1];
    }

    public static function semana(string $lunes): array
    {
        foreach (self::repo()->all() as $s) {
            if (($s['semana'] ?? '') === $lunes) return $s + ['items' => [], 'resumen' => ''];
        }
        return ['id' => 0, 'semana' => $lunes, 'items' => [], 'resumen' => ''];
    }

    /** Las semanas que tienen algo, de la más nueva a la más vieja. */
    public static function semanas(): array
    {
        $l = array_values(array_filter(self::repo()->all(), fn($s) => !empty($s['items']) || trim((string)($s['resumen'] ?? '')) !== ''));
        usort($l, fn($a, $b) => strcmp((string)$b['semana'], (string)$a['semana']));
        return $l;
    }

    private static function guardarSemana(array $s, int $quien): array
    {
        $datos = ['semana' => $s['semana'], 'items' => array_values($s['items']), 'resumen' => (string)($s['resumen'] ?? ''),
                  'fuente' => (string)($s['fuente'] ?? ''), 'armado_por' => (int)($s['armado_por'] ?? 0), 'armado_en' => (string)($s['armado_en'] ?? ''),
                  'actualizado' => date('Y-m-d H:i'), 'actualizado_por' => $quien];
        if (!empty($s['id'])) { self::repo()->update((int)$s['id'], $datos); return self::semana($s['semana']); }
        return self::repo()->insert($datos + ['creado' => date('Y-m-d H:i')]) + ['items' => [], 'resumen' => ''];
    }

    /* ---------------- La reunión de la semana ---------------- */

    /** La reunión cuyo tema empieza con «Planificación estratégica» en esa semana (o null). */
    public static function reunion(string $lunes): ?array
    {
        $ini = strtotime($lunes . ' 00:00');
        $fin = strtotime($lunes . ' +7 days 00:00');
        $mejor = null;
        foreach ((new ReunionRepo())->todas() as $r) {
            if (stripos(trim((string)($r['topic'] ?? '')), self::TEMA) !== 0) continue;
            $ts = method_exists('Reuniones', 'proximoInicio') ? Reuniones::proximoInicio($r, $ini) : (strtotime((string)($r['inicio'] ?? '')) ?: 0);
            if (!$ts || $ts < $ini || $ts >= $fin) continue;
            if (!$mejor || $ts < $mejor['_ts']) $mejor = $r + ['_ts' => $ts];
        }
        return $mejor;
    }

    /** Agenda la reunión: el formulario de la Agenda con el tema y los invitados de siempre. */
    public static function urlCrearReunion(string $lunes, array $invitados): string
    {
        return 'agenda.php?' . http_build_query(['nueva' => 1, 'p' => 0,
            'tema' => self::TEMA . ' · semana del ' . self::rango($lunes), 'invitados' => implode(',', $invitados)]);
    }

    /** Quienes van a la reunión: los que tienen cargo de gestión (y quien mira, si es admin). */
    public static function participantes(array $miembros): array
    {
        $ids = [];
        foreach ($miembros as $m) if (!MiembroRepo::deBaja($m) && Perfiles::cargo($m) !== '') $ids[] = (int)$m['id'];
        return $ids;
    }

    /* ---------------- Pendientes ---------------- */

    /** El pendiente con lo que dice el panel hoy de lo que tiene enlazado. */
    public static function vivo(array $it, array $tareas, array $reqs, array $proyectos): array
    {
        $it += ['tipo' => 'nuevo', 'ref' => 0, 'estado' => 'pendiente', 'responsable' => 0, 'proyecto_id' => 0, 'dia' => '', 'nota' => '', 'origen' => 'manual'];
        $it['enlace'] = null;
        $it['hechoPanel'] = false;
        if ($it['tipo'] === 'tarea' && isset($tareas[(int)$it['ref']])) {
            $t = $tareas[(int)$it['ref']];
            $fin = in_array($t['estado'] ?? '', Catalogo::estadosFinales(), true);
            $it['enlace'] = ['url' => 'proyecto.php?id=' . (int)$t['proyecto_id'] . '&tarea=' . (int)$t['id'], 'cod' => '#' . (int)$t['id'],
                'titulo' => (string)$t['titulo'], 'estado' => (string)(Catalogo::estadosTarea()[$t['estado'] ?? ''][0] ?? ''), 'fin' => $fin];
            $it['hechoPanel'] = $fin;
            if (!$it['proyecto_id']) $it['proyecto_id'] = (int)$t['proyecto_id'];
        } elseif ($it['tipo'] === 'requerimiento' && isset($reqs[(int)$it['ref']])) {
            $r = $reqs[(int)$it['ref']];
            $cerr = RequerimientoRepo::cerrado($r);
            $it['enlace'] = ['url' => 'requerimiento.php?id=' . (int)$r['id'], 'cod' => 'R' . (int)$r['id'], 'titulo' => (string)$r['titulo'],
                'estado' => (string)(RequerimientoRepo::ESTADOS[RequerimientoRepo::estadoValido($r['estado'] ?? '')][0] ?? ''), 'fin' => $cerr];
            $it['hechoPanel'] = $cerr;
        } elseif ($it['tipo'] !== 'nuevo') {
            $it['tipo'] = 'nuevo';   // lo enlazado ya no existe
        }
        // Lo que se cumplió en el panel cuenta como hecho
        $it['estadoVivo'] = $it['hechoPanel'] ? 'hecho' : (isset(self::ESTADOS[$it['estado']]) ? $it['estado'] : 'pendiente');
        return $it;
    }

    /** «#123» o «R45» del formulario → [tipo, ref] (o ['nuevo', 0]). */
    public static function enlaceEntrada(string $v): array
    {
        $v = strtoupper(trim($v));
        if (preg_match('/^#?(\d{1,7})$/', $v, $m) && (new TareaRepo())->buscar((int)$m[1])) return ['tarea', (int)$m[1]];
        if (preg_match('/^R\s*(\d{1,7})$/', $v, $m) && (new RequerimientoRepo())->buscar((int)$m[1])) return ['requerimiento', (int)$m[1]];
        return ['nuevo', 0];
    }

    /** Agrega o edita un pendiente (a mano). Devuelve la semana o el error. */
    public static function guardarItem(string $lunes, array $post, int $quien): array|string
    {
        $s = self::semana($lunes);
        $texto = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($post['texto'] ?? ''))), 0, 300);
        if ($texto === '') return 'Escribe qué hay que hacer.';
        $dia = (string)($post['dia'] ?? '');
        if ($dia !== '' && !isset(self::dias($lunes, true)[$dia])) $dia = '';
        [$tipo, $ref] = self::enlaceEntrada((string)($post['enlace'] ?? ''));
        $datos = ['texto' => $texto, 'responsable' => max(0, (int)($post['responsable'] ?? 0)), 'proyecto_id' => max(0, (int)($post['proyecto_id'] ?? 0)),
                  'dia' => $dia, 'tipo' => $tipo, 'ref' => $ref, 'nota' => mb_substr(trim((string)($post['nota'] ?? '')), 0, 500)];
        $iid = (string)($post['item'] ?? '');
        $hallado = false;
        foreach ($s['items'] as &$it) {
            if ((string)$it['id'] === $iid && $iid !== '') { $it = $datos + $it; $hallado = true; break; }
        }
        unset($it);
        if (!$hallado) $s['items'][] = $datos + ['id' => bin2hex(random_bytes(4)), 'estado' => 'pendiente', 'origen' => 'manual', 'creado' => date('Y-m-d H:i'), 'creado_por' => $quien];
        return self::guardarSemana($s, $quien);
    }

    public static function estadoItem(string $lunes, string $iid, string $estado, int $quien): bool
    {
        if (!isset(self::ESTADOS[$estado])) return false;
        $s = self::semana($lunes);
        foreach ($s['items'] as &$it) if ((string)$it['id'] === $iid) { $it['estado'] = $estado; $it['estado_por'] = $quien; $it['estado_en'] = date('Y-m-d H:i'); self::guardarSemana($s, $quien); return true; }
        return false;
    }

    public static function quitarItem(string $lunes, string $iid, int $quien): ?array
    {
        $s = self::semana($lunes);
        foreach ($s['items'] as $k => $it) if ((string)$it['id'] === $iid) { unset($s['items'][$k]); self::guardarSemana($s, $quien); return $it; }
        return null;
    }

    /** Lo que no estaba en el panel pasa a ser un requerimiento suelto, asignado a su responsable. */
    public static function aRequerimiento(string $lunes, string $iid, int $quien): array|string
    {
        $s = self::semana($lunes);
        foreach ($s['items'] as &$it) {
            if ((string)$it['id'] !== $iid) continue;
            if (($it['tipo'] ?? 'nuevo') !== 'nuevo') return 'Ese pendiente ya está en el panel.';
            $rq = new RequerimientoRepo();
            $r = $rq->crear(['titulo' => mb_substr((string)$it['texto'], 0, 200), 'detalle' => trim('Salió de la planificación estratégica de la semana del ' . self::rango($lunes) . '.' . ((string)($it['nota'] ?? '') !== '' ? "\n" . $it['nota'] : '')),
                'solicitante' => 'Planificación estratégica', 'fecha_fin' => (string)($it['dia'] ?? ''), 'creado_por' => $quien]);
            if ((int)($it['responsable'] ?? 0) > 0) $rq->asignar((int)$r['id'], [(int)$it['responsable']], ['fecha_fin' => (string)($it['dia'] ?? '')]);
            $rq->anotar((int)$r['id'], $quien, 'Se creó desde la planificación estratégica de la semana del ' . self::rango($lunes) . '.');
            $it['tipo'] = 'requerimiento';
            $it['ref'] = (int)$r['id'];
            self::guardarSemana($s, $quien);
            return $r;
        }
        return 'Ese pendiente ya no existe.';
    }

    /* ---------------- La IA ---------------- */

    /**
     * Arma los pendientes de la semana con la IA a partir del texto de la reunión
     * (transcripción o notas). Cruza con lo abierto del panel: si ya existe, lo
     * enlaza; si no, lo deja como «no está en el panel». $reemplazar quita lo que
     * armó la IA antes y aún está pendiente (lo manual y lo ya marcado se queda).
     */
    public static function armarConIA(string $lunes, string $texto, string $fuente, bool $reemplazar, int $quien): array|string
    {
        if (!class_exists('IA')) return 'La IA no está disponible en este servidor.';
        $texto = trim($texto);
        if (mb_strlen($texto) < 40) return 'Hace falta la transcripción o unas notas de la reunión (al menos un par de frases).';
        $hoy = date('Y-m-d');
        $finales = Catalogo::estadosFinales();
        $miembros = (new MiembroRepo())->mapa();
        $personas = $proyectos = $tareas = $reqs = [];
        foreach ($miembros as $m) if (!MiembroRepo::deBaja($m)) $personas[] = ['id' => (int)$m['id'], 'nombre' => (string)$m['nombre']];
        foreach ((new ProyectoRepo())->todos() as $p) if (($p['estado'] ?? 'activo') !== 'completado') $proyectos[] = ['id' => (int)$p['id'], 'nombre' => (string)$p['nombre']];
        // Lo abierto que más se puede mencionar: atrasado, por vencer, en revisión y lo de la semana
        $lim = date('Y-m-d', strtotime($hoy . ' +21 days'));
        $abiertas = [];
        foreach ((new TareaRepo())->todas() as $t) {
            if (in_array($t['estado'] ?? '', $finales, true)) continue;
            $f = (string)($t['fecha_limite'] ?? '');
            $peso = ($f !== '' && $f < $hoy ? 0 : (($t['estado'] ?? '') === 'revision' ? 1 : ($f !== '' && $f <= $lim ? 2 : 3)));
            $abiertas[] = [$peso, $t];
        }
        usort($abiertas, fn($a, $b) => $a[0] <=> $b[0]);
        foreach (array_slice($abiertas, 0, 260) as [, $t]) {
            $tareas[] = ['id' => (int)$t['id'], 'titulo' => mb_substr((string)$t['titulo'], 0, 120), 'proyecto_id' => (int)$t['proyecto_id'],
                         'responsables' => TareaRepo::asignadosDe($t), 'vence' => (string)($t['fecha_limite'] ?? ''), 'estado' => (string)($t['estado'] ?? '')];
        }
        foreach ((new RequerimientoRepo())->todos() as $r) {
            if (RequerimientoRepo::cerrado($r)) continue;
            $reqs[] = ['id' => (int)$r['id'], 'titulo' => mb_substr((string)$r['titulo'], 0, 120), 'responsables' => RequerimientoRepo::asignadosDe($r), 'entrega' => RequerimientoRepo::fechaFin($r)];
            if (count($reqs) >= 140) break;
        }
        $dias = self::dias($lunes);
        $sistema = 'Eres el asistente de planificación estratégica de InnoTech (equipos de desarrollo de software y de procesos de una empresa de Ecuador). '
            . 'Recibes la transcripción o las notas de la reunión semanal de la subgerencia y las coordinaciones, y el catálogo de lo que hay abierto en su panel. '
            . 'Arma el cronograma de pendientes de la semana: lo que se acordó revisar, hacer o seguir. Reglas: '
            . '1) Un pendiente por cosa concreta, en español, corto y accionable (máximo 200 caracteres). No inventes pendientes que no se mencionen. '
            . '2) Si el pendiente corresponde a una tarea o un requerimiento del catálogo, ponlo en "tipo" ("tarea" o "requerimiento") con su "ref_id"; si no está en el catálogo, "tipo": "nuevo" y "ref_id": 0. '
            . '3) "responsable_id" y "proyecto_id" solo con ids del catálogo; si no se sabe, 0. '
            . '4) "dia": una fecha de la semana (' . implode(', ', array_keys($dias)) . ') si se dijo cuándo; si no, "". '
            . '5) "resumen": 2 a 4 frases con lo principal de la reunión. '
            . 'Devuelve SOLO JSON: {"resumen": "...", "pendientes": [{"texto": "...", "tipo": "tarea|requerimiento|nuevo", "ref_id": 0, "responsable_id": 0, "proyecto_id": 0, "dia": "", "nota": ""}]}';
        $entrada = "SEMANA: " . self::rango($lunes) . " (lunes $lunes)\n\nCATÁLOGO DEL PANEL (JSON):\n"
            . json_encode(['personas' => $personas, 'proyectos' => $proyectos, 'tareas_abiertas' => $tareas, 'requerimientos_abiertos' => $reqs], JSON_UNESCAPED_UNICODE)
            . "\n\nTEXTO DE LA REUNIÓN (" . ($fuente === 'transcripcion' ? 'transcripción' : 'notas') . "):\n" . mb_substr($texto, 0, 60000);
        try {
            $r = IA::completar('plan_estrategico', $sistema, $entrada, [], ['json' => true, 'max' => 6000]);
        } catch (Throwable $e) {
            return $e->getMessage();
        }
        $j = IA::json((string)($r['texto'] ?? ''));
        $lista = is_array($j['pendientes'] ?? null) ? $j['pendientes'] : [];
        if (!$lista && trim((string)($j['resumen'] ?? '')) === '') return 'La IA no devolvió pendientes. Revisa que el texto sea de la reunión y vuelve a intentarlo.';

        $idsT = array_flip(array_column($tareas, 'id'));
        $idsR = array_flip(array_column($reqs, 'id'));
        $idsP = array_flip(array_column($proyectos, 'id'));
        $idsM = array_flip(array_column($personas, 'id'));
        $s = self::semana($lunes);
        if ($reemplazar) $s['items'] = array_values(array_filter($s['items'], fn($it) => ($it['origen'] ?? '') !== 'ia' || ($it['estado'] ?? 'pendiente') !== 'pendiente'));
        $ya = [];
        foreach ($s['items'] as $it) $ya[($it['tipo'] ?? 'nuevo') === 'nuevo' ? 'n:' . mb_strtolower((string)$it['texto']) : $it['tipo'] . ':' . (int)$it['ref']] = true;
        $nuevos = $enPanel = 0;
        foreach ($lista as $p) {
            if (!is_array($p)) continue;
            $txt = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($p['texto'] ?? ''))), 0, 300);
            if ($txt === '') continue;
            $tipo = (string)($p['tipo'] ?? 'nuevo');
            $ref = (int)($p['ref_id'] ?? 0);
            if (!(($tipo === 'tarea' && isset($idsT[$ref])) || ($tipo === 'requerimiento' && isset($idsR[$ref])))) { $tipo = 'nuevo'; $ref = 0; }
            $clave = $tipo === 'nuevo' ? 'n:' . mb_strtolower($txt) : $tipo . ':' . $ref;
            if (isset($ya[$clave])) continue;
            $ya[$clave] = true;
            $dia = (string)($p['dia'] ?? '');
            $s['items'][] = ['id' => bin2hex(random_bytes(4)), 'texto' => $txt, 'tipo' => $tipo, 'ref' => $ref,
                'responsable' => isset($idsM[(int)($p['responsable_id'] ?? 0)]) ? (int)$p['responsable_id'] : 0,
                'proyecto_id' => isset($idsP[(int)($p['proyecto_id'] ?? 0)]) ? (int)$p['proyecto_id'] : 0,
                'dia' => isset($dias[$dia]) ? $dia : '', 'nota' => mb_substr(trim((string)($p['nota'] ?? '')), 0, 500),
                'estado' => 'pendiente', 'origen' => 'ia', 'creado' => date('Y-m-d H:i'), 'creado_por' => $quien];
            $nuevos++;
            if ($tipo !== 'nuevo') $enPanel++;
        }
        $res = mb_substr(trim((string)($j['resumen'] ?? '')), 0, 2000);
        if ($res !== '') $s['resumen'] = $res;
        $s['fuente'] = $fuente;
        $s['armado_por'] = $quien;
        $s['armado_en'] = date('Y-m-d H:i');
        $s = self::guardarSemana($s, $quien);
        return ['semana' => $s, 'nuevos' => $nuevos, 'enPanel' => $enPanel];
    }
}
