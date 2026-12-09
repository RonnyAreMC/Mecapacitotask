<?php
/**
 * Perfiles: con qué enfoque ve el panel cada persona.
 *
 *   · Automáticos, por su equipo: dev (Programadores), analista o «procesos»
 *     (Analistas) y diseño (Diseñadores). PO, si es Product Owner de algún
 *     proyecto. Una persona puede tener varios (Kevin es analista y diseñador).
 *   · A mano, el cargo de gestión que pone el administrador en la ficha de la
 *     persona (campo 'cargo'): gerencia, subgerencia, coordinación de desarrollo,
 *     coordinación de procesos y dirección de procesos.
 *   · Cada coordinación ve a SU gente: la de desarrollo, a Programadores; la de
 *     procesos y su dirección, a Analistas. Gerencia y subgerencia, a todos.
 *
 * Lo usan el Resumen del dashboard (resumen.php, lo que muestra a cada perfil),
 * el inicio (index.php, a dónde entra cada uno) y la planificación estratégica.
 */
final class Perfiles
{
    /** clave => [nombre, equipo que lleva ('' = todos)] */
    public const CARGOS = [
        'gerencia'          => ['Gerencia', ''],
        'subgerencia'       => ['Subgerencia', ''],
        'coord_desarrollo'  => ['Coordinación de desarrollo', 'programacion'],
        'coord_procesos'    => ['Coordinación de procesos', 'analistas'],
        'director_procesos' => ['Dirección de procesos', 'analistas'],
    ];

    /** El cargo de gestión de la persona ('' si no tiene). */
    public static function cargo(?array $m): string
    {
        $c = (string)($m['cargo'] ?? '');
        return isset(self::CARGOS[$c]) ? $c : '';
    }

    public static function nombreCargo(string $cargo): string
    {
        return self::CARGOS[$cargo][0] ?? '';
    }

    /** Lo que llega del formulario (solo valores del catálogo). */
    public static function cargoEntrada(mixed $v): string
    {
        $v = (string)$v;
        return isset(self::CARGOS[$v]) ? $v : '';
    }

    public static function esDev(array $m): bool      { return MiembroRepo::enEquipo($m, 'programacion'); }
    public static function esAnalista(array $m): bool { return MiembroRepo::enEquipo($m, 'analistas'); }
    public static function esDiseno(array $m): bool   { return MiembroRepo::enEquipo($m, 'disenadores'); }

    /** Los proyectos donde es Product Owner (o su relevo). id => proyecto */
    public static function proyectosPO(int $mid, ?array $proyectos = null): array
    {
        $out = [];
        foreach ($proyectos ?? (new ProyectoRepo())->todos() as $p) {
            if (($p['estado'] ?? 'activo') === 'completado') continue;
            if (esPOde($p, $mid)) $out[(int)$p['id']] = $p;
        }
        return $out;
    }

    /** ¿Gerencia o subgerencia? (ven a todos y la planificación estratégica) */
    public static function esDireccion(?array $m): bool
    {
        return in_array(self::cargo($m), ['gerencia', 'subgerencia'], true);
    }

    /** ¿Coordina a alguien? (coordinaciones y dirección de procesos) */
    public static function esCoordinacion(?array $m): bool
    {
        return in_array(self::cargo($m), ['coord_desarrollo', 'coord_procesos', 'director_procesos'], true);
    }

    /** La planificación estratégica: gerencia, subgerencia, coordinaciones, dirección de procesos y el administrador. */
    public static function puedePlanificar(?array $m): bool
    {
        return self::cargo($m) !== '' || (Auth::usuario() && Auth::esAdmin() && (int)($m['id'] ?? 0) === (int)(Auth::usuario()['id'] ?? 0));
    }

    /** El equipo que lleva un cargo ('' = todos). */
    public static function equipoDe(string $cargo): string
    {
        return self::CARGOS[$cargo][1] ?? '';
    }

    /**
     * La gente que ve el cargo (activa, sin la persona misma): la de su equipo o,
     * para gerencia y subgerencia, todo el equipo. id => miembro, por nombre.
     */
    public static function gente(array $yo, ?array $miembros = null): array
    {
        $cargo = self::cargo($yo);
        if ($cargo === '') return [];
        $eq = self::equipoDe($cargo);
        $out = [];
        foreach ($miembros ?? (new MiembroRepo())->mapa() as $m) {
            if (MiembroRepo::deBaja($m) || (int)$m['id'] === (int)($yo['id'] ?? 0)) continue;
            if (MiembroRepo::tieneAcceso($m, 'supervisor') && !MiembroRepo::tieneAcceso($m, 'admin')) continue;
            if ($eq !== '' && !MiembroRepo::enEquipo($m, $eq)) continue;
            $out[(int)$m['id']] = $m;
        }
        uasort($out, fn($a, $b) => strnatcasecmp((string)$a['nombre'], (string)$b['nombre']));
        return $out;
    }

    /**
     * El enfoque con el que entra al panel: 'direccion', 'coordinacion', 'po',
     * 'analista', 'diseno' o 'dev'. Quien también programa entra como dev (sus
     * tareas mandan); el cargo manda sobre todo.
     */
    public static function enfoque(array $m): string
    {
        if (self::esDireccion($m)) return 'direccion';
        if (self::esCoordinacion($m)) return 'coordinacion';
        if (self::esDev($m)) return 'dev';
        if (self::proyectosPO((int)$m['id'])) return 'po';
        if (self::esAnalista($m)) return 'analista';
        if (self::esDiseno($m)) return 'diseno';
        return 'dev';
    }

    /** Cómo se nombra el perfil (para la cabecera del Resumen y la ficha). */
    public static function etiqueta(array $m): string
    {
        $c = self::cargo($m);
        if ($c !== '') return self::nombreCargo($c);
        $partes = [];
        if (self::esDev($m)) $partes[] = 'Desarrollo';
        if (self::esAnalista($m)) $partes[] = 'Procesos';
        if (self::esDiseno($m)) $partes[] = 'Diseño';
        if (self::proyectosPO((int)$m['id'])) $partes[] = 'Product Owner';
        return implode(' · ', $partes);
    }
}
