<?php
/**
 * Traspasar tareas: las abiertas de una persona (se fue, cambió de área o no da
 * abasto) pasan a otra, que toma su lugar. No es «Pedir ayuda»: quien las tenía
 * SALE de la tarea. Lo usan el tablero (proyecto.php: su PO, su SM o el admin)
 * y la ficha de la persona (colaborador.php: el admin, con todos sus proyectos
 * y sus requerimientos sueltos). Lo guarda actions.php → tareas_traspasar.
 */
final class Traspaso
{
    /** ¿Sigue en el equipo? (quien se dio de baja no recibe nada) */
    public static function activo(?array $m): bool
    {
        return $m !== null && !MiembroRepo::deBaja($m);
    }

    /** La gente activa de un proyecto: su equipo (todos si está abierto), su PO y su SM. id => miembro */
    public static function genteDe(array $p, array $miembros): array
    {
        $lista = ProyectoRepo::miembrosDe($p);
        $ids = array_merge($lista === null ? array_keys($miembros) : $lista,
            [ProyectoRepo::poDe($p), (int)($p['po_relevo'] ?? 0), ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p)]);
        $out = [];
        foreach ($ids as $mid) {
            $mid = (int)$mid;
            if ($mid > 0 && self::activo($miembros[$mid] ?? null)) $out[$mid] = $miembros[$mid];
        }
        uasort($out, fn($a, $b) => strnatcasecmp((string)$a['nombre'], (string)$b['nombre']));
        return $out;
    }

    /** <option> de una persona con su foto o sus iniciales (MecaSelect, admin.js, las pinta). */
    public static function opcion(array $m, string $valor, string $texto = '', string $extra = ''): string
    {
        return '<option value="' . e($valor) . '"'
            . (!empty($m['foto']) ? ' data-foto="' . e((string)$m['foto']) . '"' : ' data-ini="' . e(MiembroRepo::iniciales($m)) . '"')
            . ' data-color="' . e(Catalogo::colorDe($m['color'] ?? 0)) . '"' . $extra . '>'
            . e($texto !== '' ? $texto : (string)$m['nombre']) . '</option>';
    }

    /**
     * «¿A quién se las pasas?»: «Responsables internos» (la gente del proyecto) y
     * «Responsables externos» con un encabezado del color de cada equipo. Los
     * externos van como «persona:proyecto», igual que al crear o editar una tarea:
     * la tarea queda compartida y sale también en el tablero de su equipo.
     */
    public static function selectReceptor(string $name, array $p, array $miembros, array $proyectos, ?array $internos = null): string
    {
        $pid = (int)$p['id'];
        $internos = array_filter($internos ?? self::genteDe($p, $miembros), fn($m) => self::activo($m));
        $h = '<select name="' . e($name) . '" class="select-meca" data-tr-a data-ms-ancho="320">'
           . '<option value="" hidden>Elige a quién…</option>';
        $h .= '<optgroup label="' . e((string)$p['nombre']) . '" data-seccion="Responsables internos" data-color="' . e(ProyectoRepo::colorBase($p)) . '">';
        foreach ($internos as $mid => $m) $h .= self::opcion($m, (string)(int)$mid);
        $h .= '</optgroup>';
        $primero = true;
        $otros = $proyectos;
        uasort($otros, fn($a, $b) => strnatcasecmp((string)$a['nombre'], (string)$b['nombre']));
        foreach ($otros as $pO) {
            if ((int)$pO['id'] === $pid || ($pO['estado'] ?? 'activo') === 'completado' || ProyectoRepo::miembrosDe($pO) === null) continue;
            $gente = array_diff_key(self::genteDe($pO, $miembros), $internos);
            if (!$gente) continue;
            $col = ProyectoRepo::colorBase($pO);
            $h .= '<optgroup label="' . e((string)$pO['nombre']) . '" data-color="' . e($col) . '"'
                . ($primero ? ' data-seccion="Responsables externos · otros equipos"' : '') . '>';
            foreach ($gente as $mid => $m) {
                $h .= self::opcion($m, (int)$mid . ':' . (int)$pO['id'], '',
                    ' data-eq-color="' . e($col) . '" data-q="' . e(mb_strtolower($m['nombre'] . ' ' . $pO['nombre'] . ' externo')) . '"');
            }
            $h .= '</optgroup>';
            $primero = false;
        }
        return $h . '</select>';
    }

    /** Descripción corta de una tarea en la lista: estado, fecha y con quién la lleva. */
    public static function detalle(array $t): string
    {
        return implode(' · ', array_filter([
            $t['estado'],
            $t['fin'] !== '' ? 'vence ' . $t['fin'] : 'sin fecha límite',
            $t['con'] > 0 ? 'la lleva con ' . $t['con'] . ($t['con'] === 1 ? ' persona más' : ' personas más') : '',
            !empty($t['suelta']) ? 'hoy no la tiene nadie' : '',
        ]));
    }

    /** Una casilla de la lista (la del design system), marcada: «#787 Título» y su detalle. */
    public static function casilla(string $name, string $valor, string $codigo, string $titulo, string $desc): string
    {
        return '<label class="mc-check is-checked"><input type="checkbox" class="mc-sr-only" name="' . e($name) . '" value="' . e($valor) . '" checked>'
            . '<span class="mc-check__box" aria-hidden="true">' . UI::checkDibujado(12) . '</span><span class="mc-check__text">'
            . '<span class="mc-check__label"><em>' . e($codigo) . '</em>' . e($titulo) . '</span>'
            . ($desc !== '' ? '<span class="mc-check__desc">' . e($desc) . '</span>' : '') . '</span></label>';
    }

    /**
     * Las tareas abiertas que lleva cada persona: mid => [tarea resumida]. También las
     * que soltó al darse de baja y nadie tomó (van a su nombre) y, en 0, las que
     * no tienen responsable. Con $pid, solo las de ese proyecto.
     */
    public static function abiertasPorPersona(array $tareas, array $miembros, ?int $pid = null): array
    {
        $finales = Catalogo::estadosFinales();
        $estados = Catalogo::estadosTarea();
        $soltadas = [];
        foreach ($miembros as $m) {
            if (!MiembroRepo::deBaja($m)) continue;
            foreach ((array)($m['baja_tareas'] ?? []) as $tid) $soltadas[(int)$tid] = (int)$m['id'];
        }
        $out = [];
        foreach ($tareas as $t) {
            if ($pid !== null && (int)$t['proyecto_id'] !== $pid) continue;
            if (in_array($t['estado'] ?? '', $finales, true)) continue;
            $asig = TareaRepo::asignadosDe($t);
            $duenos = $asig ?: [$soltadas[(int)$t['id']] ?? 0];
            foreach ($duenos as $mid) {
                $out[$mid][] = [
                    'id'     => (int)$t['id'],
                    'pid'    => (int)$t['proyecto_id'],
                    'titulo' => (string)($t['titulo'] ?? ''),
                    'estado' => (string)($estados[$t['estado'] ?? ''][0] ?? ($t['estado'] ?? '')),
                    'fin'    => (string)($t['fecha_limite'] ?? ''),
                    'con'    => count($asig) - (in_array($mid, $asig, true) ? 1 : 0),   // la lleva con alguien más
                    'suelta' => !$asig,                                                  // hoy no la tiene nadie
                ];
            }
        }
        return $out;
    }
}
