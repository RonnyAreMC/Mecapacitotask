<?php
/**
 * Mesa de ayuda de un cliente (la primera: la de la UAE, del 2 al 31 de
 * diciembre de 2026): las salas de Teams, los responsables con su cuenta y
 * el cronograma de turnos, con los avisos a cada responsable el día anterior
 * y unos minutos antes de su turno (campana, notificación del dispositivo y
 * correo; WhatsApp si está encendido).
 *
 * Los datos NO van en el repositorio (es público): las cuentas, la clave
 * provisional y los enlaces de las salas viven en la configuración del
 * servidor (data/config.json, clave 'mesa_ayuda') y los turnos en la
 * colección 'mesa_turnos' (data/panel.sqlite). Se cargan con importar().
 *
 * Config 'mesa_ayuda':
 *   titulo, cliente, desde, hasta (Y-m-d), abre, cierra (H:i),
 *   clave (la provisional de las cuentas),
 *   aviso_hora (H:i del aviso del día anterior), aviso_min (minutos antes),
 *   salas: [clave => [nombre, url, id, codigo]],
 *   responsables: [n => [miembro (id del panel), correo]],
 *   coordinadores: [ids que ven todo, como el administrador].
 * Turno: fecha, sala, turno (manana|tarde), inicio, fin, n (responsable),
 *   nota, aviso_dia, aviso_min (cuándo salió cada aviso).
 */
final class MesaAyuda
{
    public const TURNOS = ['manana' => 'Mañana', 'tarde' => 'Tarde'];
    /** Tono del DS de cada sala (las que no estén aquí, petróleo) */
    public const TONOS = ['docentes' => 'azul', 'estudiantes' => 'verde'];

    private static ?array $conf = null;
    private static ?array $turnos = null;

    public static function conf(): array
    {
        if (self::$conf !== null) return self::$conf;
        $c = (array)(Config::get('mesa_ayuda') ?? []);
        return self::$conf = $c + [
            'titulo' => 'Mesa de ayuda', 'cliente' => '', 'desde' => '', 'hasta' => '',
            'abre' => '07:00', 'cierra' => '18:00', 'clave' => '',
            'aviso_hora' => '17:00', 'aviso_min' => 10,
            'salas' => [], 'responsables' => [], 'coordinadores' => [],
        ];
    }

    /** ¿Hay una mesa cargada? (sin datos, ni el menú ni la página aparecen) */
    public static function activa(): bool
    {
        $c = self::conf();
        return !empty($c['salas']) && !empty($c['responsables']);
    }

    private static function store(): JsonStore
    {
        return new JsonStore('mesa_turnos');
    }

    /** Todos los turnos, del primero al último. */
    public static function turnos(): array
    {
        if (self::$turnos !== null) return self::$turnos;
        $t = self::store()->all();
        usort($t, fn($a, $b) => [$a['fecha'], $a['inicio'], $a['sala']] <=> [$b['fecha'], $b['inicio'], $b['sala']]);
        return self::$turnos = $t;
    }

    public static function olvidar(): void
    {
        self::$conf = null;
        self::$turnos = null;
    }

    /* ---------------- Quién es quién ---------------- */

    /** n => id del miembro */
    public static function miembrosResp(): array
    {
        $out = [];
        foreach (self::conf()['responsables'] as $n => $r) $out[(int)$n] = (int)($r['miembro'] ?? 0);
        return $out;
    }

    /** El número de responsable de una persona (0 si no lo es). */
    public static function numeroDe(int $mid): int
    {
        if ($mid <= 0) return 0;
        $n = array_search($mid, self::miembrosResp(), true);
        return $n === false ? 0 : (int)$n;
    }

    public static function esCoordinador(int $mid): bool
    {
        return in_array($mid, array_map('intval', (array)self::conf()['coordinadores']), true);
    }

    /** Lo ven los responsables, los coordinadores y el administrador. */
    public static function puedeVer(?array $u = null): bool
    {
        $u ??= Auth::usuario();
        if (!$u || !self::activa()) return false;
        $id = (int)($u['id'] ?? 0);
        return Auth::esAdmin() || self::esCoordinador($id) || self::numeroDe($id) > 0;
    }

    /** Cambia las salas, la clave y los responsables (administrador o coordinación). */
    public static function puedeEditar(): bool
    {
        $u = Auth::usuario();
        return $u && (Auth::esAdmin() || self::esCoordinador((int)$u['id']));
    }

    /* ---------------- El tiempo ---------------- */

    public static function ini(array $t): int
    {
        return (int)strtotime($t['fecha'] . ' ' . $t['inicio']);
    }

    public static function fin(array $t): int
    {
        return (int)strtotime($t['fecha'] . ' ' . $t['fin']);
    }

    /** 'pasado', 'vivo' o 'futuro' */
    public static function estado(array $t, ?int $ahora = null): string
    {
        $ahora ??= time();
        if ($ahora >= self::fin($t)) return 'pasado';
        return $ahora >= self::ini($t) ? 'vivo' : 'futuro';
    }

    /** Los turnos en curso, por sala. */
    public static function enVivo(?int $ahora = null): array
    {
        $out = [];
        foreach (self::turnos() as $t) if (self::estado($t, $ahora) === 'vivo') $out[$t['sala']] = $t;
        return $out;
    }

    /** El siguiente turno de una sala (o de una persona con $n). */
    public static function siguiente(?string $sala = null, int $n = 0, ?int $ahora = null): ?array
    {
        $ahora ??= time();
        foreach (self::turnos() as $t) {
            if ($sala !== null && $t['sala'] !== $sala) continue;
            if ($n && (int)$t['n'] !== $n) continue;
            if (self::ini($t) > $ahora) return $t;
        }
        return null;
    }

    /** ¿La mesa está atendiendo ahora? */
    public static function abierta(?int $ahora = null): bool
    {
        return (bool)self::enVivo($ahora);
    }

    /** "miércoles 2 de diciembre" */
    public static function fechaLarga(string $f): string
    {
        $dias  = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $ts = strtotime($f);
        return $dias[(int)date('w', $ts)] . ' ' . (int)date('j', $ts) . ' de ' . $meses[(int)date('n', $ts) - 1];
    }

    /** "hoy", "mañana" o "el jueves 3 de diciembre" */
    public static function cuando(string $f, ?int $ahora = null): string
    {
        $ahora ??= time();
        if ($f === date('Y-m-d', $ahora)) return 'hoy';
        if ($f === date('Y-m-d', strtotime('+1 day', $ahora))) return 'mañana';
        return 'el ' . self::fechaLarga($f);
    }

    public static function nombreSala(string $sala): string
    {
        return (string)(self::conf()['salas'][$sala]['nombre'] ?? ucfirst($sala));
    }

    public static function tono(string $sala): string
    {
        return self::TONOS[$sala] ?? 'petroleo';
    }

    /* ---------------- Avisos ---------------- */

    /**
     * Una vuelta del cron (cada minuto): el aviso del día anterior, a la hora
     * de la configuración, con los turnos que tiene cada quien al día
     * siguiente; y el de unos minutos antes de cada turno. Cada turno anota
     * cuándo salió cada aviso para no repetirlo. Devuelve cuántos salieron.
     */
    public static function avisar(?int $ahora = null): int
    {
        if (!self::activa()) return 0;
        $ahora ??= time();
        $c = self::conf();
        $min = max(1, (int)$c['aviso_min']);
        $n = 0;

        // 1) Unos minutos antes (si el cron se atrasó, mientras el turno no haya empezado)
        foreach (self::turnos() as $t) {
            $ini = self::ini($t);
            if (!empty($t['aviso_min']) || $ini <= $ahora || $ini - $ahora > $min * 60) continue;
            self::store()->update((int)$t['id'], ['aviso_min' => date('Y-m-d H:i:s', $ahora)]);
            if (self::enviar($t, [$t], 'pronto', $ahora)) $n++;
        }

        // 2) El día anterior, desde la hora del aviso hasta el final de ese día
        $hora = preg_match('/^\d\d:\d\d$/', (string)$c['aviso_hora']) ? $c['aviso_hora'] : '17:00';
        if (date('H:i', $ahora) >= $hora) {
            $manana = date('Y-m-d', strtotime('+1 day', $ahora));
            $porPersona = [];
            foreach (self::turnos() as $t) {
                if ($t['fecha'] === $manana && empty($t['aviso_dia'])) $porPersona[(int)$t['n']][] = $t;
            }
            foreach ($porPersona as $lista) {
                foreach ($lista as $t) self::store()->update((int)$t['id'], ['aviso_dia' => date('Y-m-d H:i:s', $ahora)]);
                if (self::enviar($lista[0], $lista, 'dia', $ahora)) $n++;
            }
        }
        if ($n) self::$turnos = null;
        return $n;
    }

    /** El aviso a un responsable por la campana (y su dispositivo), el correo y WhatsApp. */
    private static function enviar(array $t, array $lista, string $tipo, int $ahora): bool
    {
        $c = self::conf();
        $mid = (int)($c['responsables'][(int)$t['n']]['miembro'] ?? 0);
        $m = $mid ? (new MiembroRepo())->buscar($mid) : null;
        if (!$m) return false;
        $correo = (string)($c['responsables'][(int)$t['n']]['correo'] ?? '');
        $sala = $c['salas'][$t['sala']] ?? [];
        $hor = fn(array $x) => self::nombreSala($x['sala']) . ', ' . mb_strtolower(self::TURNOS[$x['turno']] ?? '') . ' de ' . $x['inicio'] . ' a ' . $x['fin'];
        $mesa = trim($c['titulo'] . ($c['cliente'] !== '' ? ' · ' . $c['cliente'] : ''));

        if ($tipo === 'pronto') {
            $faltan = max(1, (int)ceil((self::ini($t) - $ahora) / 60));
            $titulo = 'En ' . $faltan . ' min: tu turno de la ' . mb_strtolower($c['titulo']);
            $texto  = 'Sala de ' . $hor($t) . ($correo !== '' ? '. Entra con ' . $correo : '') . '.';
        } else {
            $titulo = 'Mañana tienes turno en la ' . mb_strtolower($c['titulo']);
            $texto  = ucfirst(self::fechaLarga($t['fecha'])) . ': ' . implode(' y ', array_map($hor, $lista)) . '.';
        }
        if (!empty($t['nota'])) $texto .= ' ' . $t['nota'];

        if (is_file(__DIR__ . '/../notifications/Notificaciones.php')) require_once __DIR__ . '/../notifications/Notificaciones.php';
        if (class_exists('Notif')) Notif::crear([$mid], 'mesa', $titulo, $texto, 'mesa_ayuda.php', 0);

        $filas = ['Mesa' => $mesa];
        foreach ($lista as $x) {
            $filas[count($lista) > 1 ? 'Turno ' . $x['inicio'] : 'Turno'] = $hor($x);
        }
        if ($correo !== '') $filas['Tu cuenta'] = $correo;
        if (count($lista) === 1 && !empty($sala['id'])) $filas['ID de la reunión'] = $sala['id'];
        if (count($lista) === 1 && !empty($sala['codigo'])) $filas['Código de acceso'] = $sala['codigo'];
        try {
            Mailer::avisoMesa($m, $titulo, $titulo, $tipo === 'pronto'
                    ? 'tu turno empieza a las ' . $t['inicio'] . '. Entra a la sala de Teams con la cuenta de la mesa.'
                    : 'te recordamos tu turno de ' . self::cuando($t['fecha'], $ahora) . ', ' . self::fechaLarga($t['fecha']) . '.',
                $filas, (string)($t['nota'] ?? ''),
                $tipo === 'pronto' && preg_match('#^https://#i', (string)($sala['url'] ?? '')) ? (string)$sala['url'] : '',
                $tipo === 'pronto' ? 'Entrar a la sala de Teams' : 'Ver el cronograma');
        } catch (\Throwable $e) {
            error_log('Mesa de ayuda (correo): ' . $e->getMessage());
        }
        if (is_file(__DIR__ . '/../notifications/Whatsapp.php')) {
            require_once __DIR__ . '/../notifications/Whatsapp.php';
            if (Whatsapp::activo()) {
                $wa = ($tipo === 'pronto' ? '⏰ *' : '📅 *') . $titulo . "*\n" . $texto
                    . ($tipo === 'pronto' && !empty($sala['url']) ? "\nEntrar: " . $sala['url'] : '');
                Whatsapp::encolar($m, $wa, 'recordatorio', 'mesa:' . $tipo . ':' . (int)$t['id']);
            }
        }
        return true;
    }

    /* ---------------- Cambios ---------------- */

    public static function guardarConf(array $cambios): void
    {
        Config::guardar(['mesa_ayuda' => array_replace(self::conf(), $cambios)]);
        self::olvidar();
    }

    /** Cambia quién cubre un turno (los avisos vuelven a salir para quien entra). */
    public static function cambiarResponsable(int $turnoId, int $n): bool
    {
        $t = self::store()->find($turnoId);
        if (!$t || !isset(self::conf()['responsables'][$n])) return false;
        if ((int)$t['n'] === $n) return true;
        self::store()->update($turnoId, ['n' => $n, 'aviso_dia' => '', 'aviso_min' => '']);
        self::$turnos = null;
        return true;
    }

    /**
     * Carga una mesa completa: ['conf' => …, 'turnos' => [[fecha, sala, turno, inicio, fin, n, nota?], …]].
     * Reemplaza los turnos y respeta los avisos que ya salieron de los que no cambiaron.
     */
    public static function importar(array $datos): int
    {
        if (!empty($datos['conf'])) self::guardarConf((array)$datos['conf']);
        if (!isset($datos['turnos'])) return 0;
        $antes = [];
        foreach (self::store()->all() as $t) {
            $antes[$t['fecha'] . '|' . $t['sala'] . '|' . $t['turno'] . '|' . $t['n']] = $t;
            self::store()->delete((int)$t['id']);
        }
        $n = 0;
        foreach ((array)$datos['turnos'] as $t) {
            if (!preg_match('/^\d{4}-\d\d-\d\d$/', (string)($t['fecha'] ?? '')) || !preg_match('/^\d\d:\d\d$/', (string)($t['inicio'] ?? ''))) continue;
            $previo = $antes[$t['fecha'] . '|' . $t['sala'] . '|' . $t['turno'] . '|' . (int)$t['n']] ?? [];
            self::store()->insert([
                'fecha' => $t['fecha'], 'sala' => (string)$t['sala'], 'turno' => (string)$t['turno'],
                'inicio' => $t['inicio'], 'fin' => (string)$t['fin'], 'n' => (int)$t['n'],
                'nota' => (string)($t['nota'] ?? ''),
                'aviso_dia' => (string)($previo['aviso_dia'] ?? ''), 'aviso_min' => (string)($previo['aviso_min'] ?? ''),
            ]);
            $n++;
        }
        self::olvidar();
        return $n;
    }
}
