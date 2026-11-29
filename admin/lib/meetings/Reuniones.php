<?php
/**
 * Reuniones - parametrizacion del admin y reglas de repeticion.
 *
 * Concentra dos cosas que antes estaban dispersas o no existian:
 *
 *  1. La configuracion (Ajustes -> Reuniones): que plataforma se usa por
 *     defecto, si el equipo puede cambiarla, duracion, zona horaria y si la
 *     reunion se agenda en el calendario de cada invitado.
 *
 *  2. La repeticion semanal ("lunes a viernes a las 9"). Se guarda una sola
 *     reunion con sus dias y su fecha final; cada plataforma quiere ese mismo
 *     dato en su propio formato, asi que la traduccion vive aqui:
 *       - Google Calendar: RRULE (BYDAY=MO,TU,... ; UNTIL en UTC)
 *       - Zoom:            recurrence.weekly_days ("1"=domingo ... "7"=sabado)
 *
 * Los dias se manejan siempre en formato ISO (1=lunes ... 7=domingo), que es
 * lo que devuelve date('N').
 */
require_once __DIR__ . '/../core/Models.php';

class Reuniones
{
    /** Dias de la semana en ISO: clave => [etiqueta corta, nombre]. */
    public const DIAS = [
        1 => ['L', 'Lunes'],
        2 => ['M', 'Martes'],
        3 => ['X', 'Miércoles'],
        4 => ['J', 'Jueves'],
        5 => ['V', 'Viernes'],
        6 => ['S', 'Sábado'],
        7 => ['D', 'Domingo'],
    ];

    /**
     * Los dias en cristiano: "De lunes a viernes", "Solo los jueves",
     * "L · X · V". Siete letras con cinco encendidas obligan a descifrar en
     * cada fila lo que se puede decir de una vez.
     */
    public static function diasTexto(array $dias): string
    {
        $d = self::diasValidos($dias);
        return match (true) {
            !$d                  => 'Sin días',
            $d === [1,2,3,4,5]   => 'De lunes a viernes',
            $d === [1,2,3,4,5,6,7] => 'Todos los días',
            $d === [6,7]         => 'Fines de semana',
            // "lunes" ya es plural; "sábado" y "domingo" piden la -s
            count($d) === 1      => 'Solo los ' . self::enPlural(self::DIAS[$d[0]][1]),
            default              => implode(' · ', array_map(fn($i) => self::DIAS[$i][0], $d)),
        };
    }

    private static function enPlural(string $dia): string
    {
        $d = mb_strtolower($dia);
        return mb_substr($d, -1) === 's' ? $d : $d . 's';
    }

    /** Codigo de dia para la RRULE de Google, por dia ISO. */
    private const RRULE_DIAS = [1 => 'MO', 2 => 'TU', 3 => 'WE', 4 => 'TH', 5 => 'FR', 6 => 'SA', 7 => 'SU'];

    /* ---------------- Reuniones generales (sin proyecto) ---------------- */

    /**
     * ¿Es una reunión general? (proyecto_id = 0: la «de todos» o la de varios
     * equipos, creada desde agenda.php). No pertenece a ningún proyecto.
     */
    public static function esGeneral(array $r): bool
    {
        return (int)($r['proyecto_id'] ?? 0) <= 0;
    }

    /**
     * El «proyecto» de una reunión general: lo que piden las piezas que pintan
     * o avisan con el proyecto (correo, WhatsApp, Google Calendar, el chip de
     * la agenda). Lleva 'general' => true para que digan «Reunión general» en
     * vez de «Proyecto: …».
     */
    public static function proyectoGeneral(): array
    {
        return ['id' => 0, 'nombre' => 'Reunión general', 'general' => true, 'icono' => 'ds-usuarios', 'color' => 0, 'plataforma' => ''];
    }

    /** El proyecto de una reunión, o el de las generales (null si su proyecto ya no existe). */
    public static function proyectoDe(array $r): ?array
    {
        return self::esGeneral($r) ? self::proyectoGeneral() : (new ProyectoRepo())->buscar((int)$r['proyecto_id']);
    }

    /** A dónde se mira una reunión en el panel: la agenda (las generales) o la pestaña del proyecto. */
    public static function urlLista(array $r): string
    {
        return self::esGeneral($r) ? 'agenda.php' : 'proyecto.php?id=' . (int)$r['proyecto_id'] . '#vista-reuniones';
    }

    /* ---------------- Configuracion ---------------- */

    public static function conf(): array
    {
        return array_merge([
            'plataforma'      => 'zoom',
            'permitir_elegir' => true,
            'duracion'        => 60,
            'zona'            => '',
            'agendar'         => true,
        ], (array)Config::get('reuniones'));
    }

    /** Plataformas realmente disponibles: clave => etiqueta. */
    public static function disponibles(): array
    {
        $out = [];
        if (Zoom::listo())           $out['zoom'] = 'Zoom';
        if (GoogleCalendar::listo()) $out['meet'] = 'Google Meet';
        // El enlace propio no necesita configuración: siempre está. Sirve
        // cuando la sala de Zoom está ocupada y hay que hacer una revisión
        // igual — a cambio, esa reunión no queda grabada.
        $out['enlace'] = 'Enlace propio';
        return $out;
    }

    /**
     * Plataforma que debe usarse. Manda la del proyecto si tiene una propia;
     * si no, la del panel; y si esa no esta configurada, la otra que si lo este
     * (o '' cuando no hay ninguna).
     */
    public static function plataformaDefecto(?array $proyecto = null): string
    {
        $disp = self::disponibles();
        if (!$disp) return '';
        $delProyecto = ProyectoRepo::plataformaEntrada($proyecto['plataforma'] ?? '');
        $pref = $delProyecto !== ''
            ? $delProyecto
            : (self::conf()['plataforma'] === 'meet' ? 'meet' : 'zoom');
        if (isset($disp[$pref])) return $pref;
        // 'enlace' siempre está, pero no debe ganar por descarte: solo queda si
        // de verdad no hay ninguna plataforma conectada.
        foreach (['zoom', 'meet'] as $k) {
            if (isset($disp[$k])) return $k;
        }
        return 'enlace';
    }

    /** Etiqueta de la plataforma para mostrar ('' -> ''). */
    public static function etiquetaPlataforma(string $clave): string
    {
        return match ($clave) {
            'meet'   => 'Google Meet',
            'zoom'   => 'Zoom',
            'enlace' => 'Enlace propio',
            default  => '',
        };
    }

    /** ¿Se le ofrece el selector de plataforma a quien crea la reunion? */
    public static function puedeElegir(): bool
    {
        return !empty(self::conf()['permitir_elegir']) && count(self::disponibles()) > 1;
    }

    /**
     * Plataforma final de una reunion que se esta creando: lo que pidio el
     * formulario solo cuenta si el admin permite elegir y esa plataforma
     * esta lista. Si no, manda la configurada.
     */
    public static function resolverPlataforma(?string $pedida, ?array $proyecto = null): string
    {
        $pedida = in_array($pedida, ['zoom', 'meet', 'enlace'], true) ? $pedida : '';
        // El enlace propio se permite SIEMPRE, aunque el panel fuerce una
        // plataforma: es la salida para cuando la sala está ocupada y hay que
        // hacer la revisión igual. No necesita nada configurado y quien la crea
        // ya sabe que no quedará grabada.
        if ($pedida === 'enlace') {
            return 'enlace';
        }
        if ($pedida !== '' && self::puedeElegir() && isset(self::disponibles()[$pedida])) {
            return $pedida;
        }
        return self::plataformaDefecto($proyecto);
    }

    /** ¿Hay que copiar la reunion al calendario de cada invitado? */
    public static function agendaEnCalendarios(): bool
    {
        return !empty(self::conf()['agendar']) && GoogleCalendar::listo();
    }

    /** Zona horaria de las reuniones (la propia, o la de Zoom como respaldo). */
    public static function zona(): string
    {
        $z = trim((string)self::conf()['zona']);
        if ($z !== '') return $z;
        $zoom = (array)Config::get('zoom');
        return trim((string)($zoom['zona'] ?? '')) ?: 'America/Guayaquil';
    }

    /** Duraciones ofrecidas en los formularios. */
    public static function duraciones(): array
    {
        return [15 => '15 min', 30 => '30 min', 45 => '45 min', 60 => '1 hora', 90 => '1h 30m', 120 => '2 horas', 180 => '3 horas'];
    }

    /** Duracion por defecto, siempre una de las ofrecidas. */
    public static function duracionDefecto(): int
    {
        $d = (int)self::conf()['duracion'];
        return isset(self::duraciones()[$d]) ? $d : 60;
    }

    /* ---------------- Repeticion ---------------- */

    /** Limpia la lista de dias: enteros 1..7, sin repetidos y ordenados. */
    public static function diasValidos(mixed $dias): array
    {
        $out = [];
        foreach ((array)$dias as $d) {
            $d = (int)$d;
            if ($d >= 1 && $d <= 7 && !in_array($d, $out, true)) $out[] = $d;
        }
        sort($out);
        return $out;
    }

    /** ¿Esta reunion se repite? (tiene dias marcados y fecha de fin) */
    public static function esRecurrente(array $reunion): bool
    {
        return !empty($reunion['recurrente'])
            && self::diasValidos($reunion['dias'] ?? []) !== []
            && trim((string)($reunion['hasta'] ?? '')) !== '';
    }

    /**
     * Adelanta el inicio al primer dia que cumpla la regla. Si alguien pone
     * "repetir L-V" con fecha de un sabado, la serie empezaria en el sabado y
     * Google/Zoom sumarian una ocurrencia fuera de los dias elegidos.
     * $inicio: "Y-m-d H:i". Devuelve el inicio corregido.
     */
    public static function primerInicio(string $inicio, array $dias): string
    {
        $dias = self::diasValidos($dias);
        if (!$dias) return $inicio;
        $ts = strtotime($inicio);
        if ($ts === false) return $inicio;
        for ($i = 0; $i < 7; $i++) {
            if (in_array((int)date('N', $ts), $dias, true)) break;
            $ts = strtotime('+1 day', $ts);
        }
        return date('Y-m-d H:i', $ts);
    }

    /**
     * Cuántas veces caería la reunión entre $inicio y $hasta. Zoom no admite
     * series de más de 60, así que conviene avisar antes de que lo rechace él.
     */
    public static function ocurrencias(string $inicio, array $dias, string $hasta): int
    {
        $dias = self::diasValidos($dias);
        $ts   = strtotime(substr($inicio, 0, 10));
        $fin  = strtotime($hasta);
        if (!$dias || $ts === false || $fin === false || $fin < $ts) return 0;
        $n = 0;
        while ($ts <= $fin && $n <= 500) {              // tope de seguridad
            if (in_array((int)date('N', $ts), $dias, true)) $n++;
            $ts = strtotime('+1 day', $ts);
        }
        return $n;
    }

    /**
     * Las FECHAS de cada ocurrencia de una serie, "Y-m-d H:i" (misma hora que
     * el inicio). Es lo que permite tratar una reunión recurrente como lo que
     * el equipo espera: una reunión POR DÍA, no una sola fila. Sirve para el
     * historial ("¿qué días hubo reunión?") y para pedir la grabación de un día.
     */
    public static function fechasOcurrencias(string $inicio, array $dias, string $hasta): array
    {
        $dias = self::diasValidos($dias);
        $hora = substr($inicio, 11, 5) ?: '00:00';
        $ts   = strtotime(substr($inicio, 0, 10));
        $fin  = strtotime($hasta);
        if (!$dias || $ts === false || $fin === false || $fin < $ts) return [];
        $out = [];
        while ($ts <= $fin && count($out) <= 500) {          // tope de seguridad
            // Un feriado nacional (lib/releases/Feriados.php) no tiene la reunión que se repite: ni recordatorio ni agenda
            if (in_array((int)date('N', $ts), $dias, true) && !Feriados::es(date('Y-m-d', $ts))) {
                $out[] = date('Y-m-d', $ts) . ' ' . $hora;
            }
            $ts = strtotime('+1 day', $ts);
        }
        return $out;
    }

    /**
     * RRULE semanal para Google Calendar. $hasta es "Y-m-d" (inclusive) y se
     * convierte a UTC porque UNTIL con 'Z' debe ir en tiempo universal.
     * Devuelve '' si la regla no aplica.
     */
    public static function rrule(array $dias, string $hasta): string
    {
        $dias = self::diasValidos($dias);
        $hasta = trim($hasta);
        if (!$dias || $hasta === '') return '';
        $codigos = array_map(fn($d) => self::RRULE_DIAS[$d], $dias);
        return 'RRULE:FREQ=WEEKLY;BYDAY=' . implode(',', $codigos) . ';UNTIL=' . self::finUtc($hasta);
    }

    /** Fin del dia $hasta (hora local del equipo) en UTC, con el formato pedido. */
    private static function finEnUtc(string $hasta, string $formato): string
    {
        try {
            $dt = new DateTime($hasta . ' 23:59:59', new DateTimeZone(self::zona()));
            $dt->setTimezone(new DateTimeZone('UTC'));
            return $dt->format($formato);
        } catch (Exception $e) {
            // Zona invalida o fecha rara: se cae al UTC del servidor
            return gmdate($formato, strtotime($hasta . ' 23:59:59') ?: time());
        }
    }

    /** UNTIL de la RRULE de Google: "20261219T235959Z". */
    public static function finUtc(string $hasta): string
    {
        return self::finEnUtc($hasta, 'Ymd\THis\Z');
    }

    /** end_date_time de Zoom: "2026-12-19T23:59:59Z". */
    public static function finUtcZoom(string $hasta): string
    {
        return self::finEnUtc($hasta, 'Y-m-d\TH:i:s\Z');
    }

    /**
     * Dias para Zoom: su semana empieza en domingo (1=domingo ... 7=sabado),
     * mientras que la nuestra empieza en lunes. Devuelve "2,3,4,5,6" para L-V.
     */
    public static function zoomDias(array $dias): string
    {
        $out = [];
        foreach (self::diasValidos($dias) as $d) {
            $out[] = ($d % 7) + 1;      // ISO 7 (domingo) -> 1; ISO 1 (lunes) -> 2
        }
        sort($out);
        return implode(',', $out);
    }

    /**
     * Texto corto de la repeticion: "Lunes a viernes", "L, X, V", "Todos los días".
     * Sirve para la tarjeta de la reunion y para los correos.
     */
    public static function etiqueta(array $dias): string
    {
        $dias = self::diasValidos($dias);
        if (!$dias) return '';
        if ($dias === [1, 2, 3, 4, 5, 6, 7]) return 'Todos los días';
        if ($dias === [1, 2, 3, 4, 5])       return 'Lunes a viernes';
        if ($dias === [6, 7])                return 'Fines de semana';
        if (count($dias) === 1)              return self::DIAS[$dias[0]][1];
        return implode(', ', array_map(fn($d) => self::DIAS[$d][0], $dias));
    }

    /** Resumen completo para mostrar: "Lunes a viernes · 09:00 · hasta 2026-12-19". */
    public static function resumen(array $reunion): string
    {
        if (!self::esRecurrente($reunion)) return '';
        $hora = substr((string)($reunion['inicio'] ?? ''), 11, 5);
        return self::etiqueta((array)$reunion['dias']) . ($hora ? ' · ' . $hora : '')
             . ' · hasta ' . (string)$reunion['hasta'];
    }

    /* ---------- Choques en Zoom ---------- */

    /** La cuenta (licencia) de Zoom en la que está una reunión; las de antes, en la principal. */
    public static function cuentaDe(array $r): string
    {
        return (string)($r['zoom_cuenta'] ?? '') ?: Zoom::PRINCIPAL;
    }

    /**
     * Una licencia de Zoom da UNA reunión a la vez: dos a la misma hora en la
     * misma cuenta se pisan (la gente entra y se encuentra con otra). Devuelve la
     * primera reunión de Zoom de esa cuenta ($cuenta; null = de cualquiera) que
     * se cruza con la que se quiere crear o mover, en cualquier proyecto y con
     * sus repeticiones, o null si la hora está libre.
     * Pegadas (una acaba a las 10:00 y la otra empieza a las 10:00) no chocan.
     *
     * @return array{reunion: array, inicio: int, fin: int}|null
     */
    public static function choqueZoom(string $inicio, int $duracion, array $dias = [], string $hasta = '', int $excluirId = 0, ?string $cuenta = null): ?array
    {
        $dur = max(1, $duracion) * 60;
        $propias = self::inicios($inicio, $dias, $hasta);
        if (!$propias) return null;
        $min = min($propias);
        $max = max($propias) + $dur;
        foreach ((new ReunionRepo())->todas() as $r) {
            if ((int)($r['id'] ?? 0) === $excluirId || ($r['plataforma'] ?? 'zoom') !== 'zoom') continue;
            if ($cuenta !== null && self::cuentaDe($r) !== $cuenta) continue;
            $durR = max(1, (int)($r['duracion'] ?? 60)) * 60;
            $serie = !empty($r['recurrente']);
            foreach (self::inicios((string)($r['inicio'] ?? ''), $serie ? (array)($r['dias'] ?? []) : [], $serie ? (string)($r['hasta'] ?? '') : '') as $t) {
                if ($t + $durR <= $min || $t >= $max) continue;
                foreach ($propias as $p) {
                    if ($p < $t + $durR && $t < $p + $dur) return ['reunion' => $r, 'inicio' => $t, 'fin' => $t + $durR];
                }
            }
        }
        return null;
    }

    /**
     * ¿En qué cuenta de Zoom cabe? $pedida = la que eligió quien la crea ('' = la
     * que esté libre, en el orden de Ajustes). → ['cuenta' => id o null si no
     * cabe, 'choques' => [id => choque de esa cuenta]].
     */
    public static function cuentaLibre(string $inicio, int $duracion, array $dias = [], string $hasta = '', int $excluirId = 0, string $pedida = ''): array
    {
        $activas = array_keys(Zoom::activas()) ?: [Zoom::PRINCIPAL];
        $orden = $pedida !== '' && in_array($pedida, $activas, true) ? [$pedida] : $activas;
        // 1) Con margen: una licencia donde la reunión anterior pueda alargarse sin
        //    dejar fuera a esta (ni esta a la siguiente). Así la de 12 a 1 no va en la
        //    misma cuenta que la de 11 a 12 si hay otra libre.
        $colchon = self::colchon();
        if ($colchon > 0 && ($t0 = strtotime($inicio)) !== false) {
            $conMargen = date(str_contains($inicio, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d H:i', $t0 - $colchon * 60);
            foreach ($orden as $id) {
                if (!self::choqueZoom($conMargen, $duracion + 2 * $colchon, $dias, $hasta, $excluirId, $id)) return ['cuenta' => $id, 'choques' => [], 'pegada' => null];
            }
        }
        // 2) Sin margen: se puede, pero queda pegada a otra reunión de la misma licencia (se avisa)
        $choques = [];
        foreach ($orden as $id) {
            $c = self::choqueZoom($inicio, $duracion, $dias, $hasta, $excluirId, $id);
            if (!$c) {
                $pegada = $colchon > 0 && isset($conMargen) ? self::choqueZoom($conMargen, $duracion + 2 * $colchon, $dias, $hasta, $excluirId, $id) : null;
                return ['cuenta' => $id, 'choques' => $choques, 'pegada' => $pegada];
            }
            $choques[$id] = $c;
        }
        return ['cuenta' => null, 'choques' => $choques, 'pegada' => null];
    }

    /**
     * Minutos de margen entre dos reuniones de la misma licencia de Zoom (Config
     * 'reuniones' → colchon_zoom; de fábrica 30): si la anterior se alarga, la
     * siguiente no se queda sin poder empezar. 0 = sin margen.
     */
    public static function colchon(): int
    {
        $c = (array)(Config::get('reuniones') ?? []);
        return max(0, min(120, (int)($c['colchon_zoom'] ?? 30)));
    }

    /** El aviso cuando quedó pegada a otra reunión de la misma licencia ('' si no). */
    public static function textoPegada(array $libre): string
    {
        $c = $libre['pegada'] ?? null;
        if (!$c) return '';
        $tema = trim((string)($c['reunion']['topic'] ?? $c['reunion']['tema'] ?? '')) ?: 'otra reunión';
        return ' Ojo: queda en ' . Zoom::nombre((string)$libre['cuenta']) . ' pegada a «' . $tema . '» ('
            . date('H:i', (int)$c['inicio']) . '–' . date('H:i', (int)$c['fin']) . '): si esa se alarga, esta no podrá empezar a tiempo. '
            . (count(Zoom::activas()) > 1 ? 'Si puedes, pásala a otra licencia o muévela ' . self::colchon() . ' minutos.' : 'Si puedes, déjale ' . self::colchon() . ' minutos de margen.');
    }

    /**
     * El aviso cuando no cabe: con una cuenta, como siempre (con qué choca y desde
     * qué hora está libre); con varias, qué tiene cada una y si otra está libre.
     */
    public static function textoSinCuenta(array $libre, int $duracion, bool $serie = false, string $pedida = '', string $inicio = '', array $dias = [], string $hasta = '', int $excluirId = 0): string
    {
        $choques = $libre['choques'];
        if (!Zoom::varias() || count($choques) === 1 && $pedida === '') return self::textoChoque(reset($choques), $duracion, $serie);
        if ($pedida !== '' && $inicio !== '') {
            // La elegida está ocupada: ¿alguna otra está libre?
            $otra = self::cuentaLibre($inicio, $duracion, $dias, $hasta, $excluirId);
            $c = $choques[$pedida] ?? reset($choques);
            $txt = Zoom::nombre($pedida) . ' ya tiene «' . ($c['reunion']['topic'] ?? 'Reunión') . '» de ' . date('H:i', $c['inicio']) . ' a ' . date('H:i', $c['fin']) . '.';
            return $txt . ($otra['cuenta'] ? ' ' . Zoom::nombre($otra['cuenta']) . ' está libre a esa hora: elígela.' : ' Las demás cuentas también están ocupadas: elige otra hora.');
        }
        $partes = [];
        foreach ($choques as $id => $c) {
            $partes[] = Zoom::nombre($id) . ' con «' . ($c['reunion']['topic'] ?? 'Reunión') . '» (' . date('H:i', $c['inicio']) . '–' . date('H:i', $c['fin']) . ')';
        }
        $txt = 'Las ' . count($choques) . ' cuentas de Zoom están ocupadas a esa hora: ' . implode('; ', $partes) . '.';
        if (!$serie && ($desde = self::libreDesde(max(array_map(fn($c) => $c['inicio'], $choques)), $duracion))) {
            $txt .= ' Hay una libre desde las ' . date('H:i', $desde) . '.';
        }
        return $txt . ' Elige otra hora o usa un enlace propio.';
    }

    /**
     * Lo que Zoom ya tiene un día (todas las reuniones de Zoom del panel, con sus
     * repeticiones), en minutos desde la medianoche:
     * [['ini','fin','tema','proyecto','cuenta']]. Es lo que el selector de hora
     * pinta: con varias cuentas, cada franja dice cuáles quedan libres.
     */
    public static function ocupadoZoom(string $fecha, int $excluirId = 0): array
    {
        $d0 = strtotime($fecha . ' 00:00');
        if ($d0 === false) return [];
        $d1 = $d0 + 86400;
        $nombres = [];
        $out = [];
        foreach ((new ReunionRepo())->todas() as $r) {
            if ((int)($r['id'] ?? 0) === $excluirId || ($r['plataforma'] ?? 'zoom') !== 'zoom') continue;
            $dur = max(1, (int)($r['duracion'] ?? 60)) * 60;
            $serie = !empty($r['recurrente']);
            foreach (self::inicios((string)($r['inicio'] ?? ''), $serie ? (array)($r['dias'] ?? []) : [], $serie ? (string)($r['hasta'] ?? '') : '') as $t) {
                if ($t + $dur <= $d0 || $t >= $d1) continue;
                $pid = (int)($r['proyecto_id'] ?? 0);
                $nombres[$pid] ??= $pid > 0 ? (string)((new ProyectoRepo())->buscar($pid)['nombre'] ?? '') : 'Reunión general';
                $out[] = ['ini' => (int)((max($t, $d0) - $d0) / 60), 'fin' => (int)((min($t + $dur, $d1) - $d0) / 60),
                          'tema' => (string)($r['topic'] ?? 'Reunión'), 'proyecto' => $nombres[$pid], 'cuenta' => self::cuentaDe($r)];
            }
        }
        usort($out, fn($a, $b) => $a['ini'] <=> $b['ini']);
        return $out;
    }

    /**
     * Cuándo empieza la vez que toca de una reunión: la que está en curso
     * ahora o la siguiente (timestamp). 0 si ya no queda ninguna.
     */
    public static function proximoInicio(array $reunion, ?int $ahora = null): int
    {
        $ahora ??= time();
        $dur = max(1, (int)($reunion['duracion'] ?? 60)) * 60;
        $dias = self::esRecurrente($reunion) ? (array)($reunion['dias'] ?? []) : [];
        foreach (self::inicios((string)($reunion['inicio'] ?? ''), $dias, (string)($reunion['hasta'] ?? '')) as $t) {
            if ($t + $dur > $ahora) return $t;
        }
        return 0;
    }

    /**
     * «Tu reunión empieza en 10 minutos», a cada invitado y a quien la creó:
     * en la campana, como notificación nativa en sus dispositivos (Notif::crear
     * se encarga) y por correo. Lo llama cron_correo.php cada minuto.
     * Una vez por cada vez que toca (las que se repiten avisan cada día); si
     * el cron se atrasó, avisa igual mientras no haya empezado.
     */
    public static function recordarProximas(int $minutos = 10, ?int $ahora = null): int
    {
        $ahora ??= time();
        if (is_file(__DIR__ . '/../notifications/Notificaciones.php')) require_once __DIR__ . '/../notifications/Notificaciones.php';
        $hechos = new JsonStore('reunion_recordatorios');
        $ya = [];
        foreach ($hechos->all() as $h) {
            if (strtotime((string)($h['t'] ?? '')) < $ahora - 3 * 86400) { $hechos->delete((int)$h['id']); continue; }   // poda
            $ya[(string)$h['clave']] = true;
        }
        $proyectos = new ProyectoRepo();
        $miembros  = (new MiembroRepo())->mapa();
        $n = 0;
        foreach ((new ReunionRepo())->todas() as $r) {
            $dias = self::esRecurrente($r) ? (array)($r['dias'] ?? []) : [];
            $t = 0;
            foreach (self::inicios((string)($r['inicio'] ?? ''), $dias, (string)($r['hasta'] ?? '')) as $i) {
                if ($i > $ahora) { $t = $i; break; }
            }
            if (!$t || $t - $ahora > $minutos * 60) continue;
            $clave = (int)$r['id'] . '@' . date('Y-m-d H:i', $t);
            if (isset($ya[$clave])) continue;
            // Se anota antes de avisar: si algo falla a medias, no se repite cada minuto
            $hechos->insert(['clave' => $clave, 'reunion_id' => (int)$r['id'], 't' => date('Y-m-d H:i:s', $ahora)]);

            $para = array_map('intval', (array)($r['invitados'] ?? []));
            $para[] = (int)($r['creador_id'] ?? 0);
            $para = array_values(array_unique(array_filter($para, fn($m) => $m > 0 && isset($miembros[$m]))));
            if (!$para) continue;
            // Las generales no tienen proyecto: dicen «Reunión general» y llevan a la agenda
            $p = self::esGeneral($r) ? self::proyectoGeneral()
                : ($proyectos->buscar((int)$r['proyecto_id']) ?? ['id' => (int)$r['proyecto_id'], 'nombre' => '']);
            $faltan = max(1, (int)ceil(($t - $ahora) / 60));
            $entrar = preg_match('#^https?://#i', trim((string)($r['join_url'] ?? '')));
            if (class_exists('Notif')) {
                Notif::crear($para, 'reunion_pronto', 'En ' . $faltan . ' min: ' . ($r['topic'] ?? 'Reunión'),
                    date('g:i a', $t) . ' · ' . self::etiquetaPlataforma((string)($r['plataforma'] ?? 'zoom'))
                    . (($p['nombre'] ?? '') !== '' ? ' · ' . $p['nombre'] : ''),
                    $entrar ? 'reunion_entrar.php?id=' . (int)$r['id'] : self::urlLista($r), 0);
            }
            foreach ($para as $mid) {
                try { Mailer::recordatorioReunion($r, $miembros[$mid], $p, $t); } catch (\Throwable $e) { error_log('Recordatorio de reunión: ' . $e->getMessage()); }
            }
            $n++;
        }
        return $n;
    }

    /** Los inicios (timestamps) de una reunión: el suyo, o el de cada día si se repite. */
    private static function inicios(string $inicio, array $dias, string $hasta): array
    {
        if (trim($inicio) === '') return [];
        $dias = self::diasValidos($dias);
        $fechas = $dias && $hasta !== '' ? self::fechasOcurrencias($inicio, $dias, $hasta) : [substr($inicio, 0, 16)];
        return array_values(array_filter(array_map(fn($f) => strtotime($f) ?: 0, $fechas)));
    }

    /**
     * El aviso para quien la quería a esa hora: con qué choca y, si es una
     * reunión suelta, desde qué hora está libre (con la misma duración).
     */
    public static function textoChoque(array $c, int $duracion, bool $serie = false): string
    {
        $r = $c['reunion'];
        $p = self::proyectoDe($r);
        $txt = (Zoom::varias() ? Zoom::nombre(self::cuentaDe($r)) . ' ya está ocupada' : 'Zoom ya está ocupado') . ' a esa hora: «' . ($r['topic'] ?? 'Reunión') . '»' . ($p ? ' (' . $p['nombre'] . ')' : '')
            . ' el ' . date('d/m', $c['inicio']) . ' de ' . date('H:i', $c['inicio']) . ' a ' . date('H:i', $c['fin']) . '.';
        if (!$serie && ($libre = self::libreDesde($c['fin'], $duracion))) {
            $txt .= ' Está libre desde las ' . date('H:i', $libre) . (date('Y-m-d', $libre) !== date('Y-m-d', $c['inicio']) ? ' del ' . date('d/m', $libre) : '') . '.';
        }
        return $txt . ' Elige otra hora o usa un enlace propio.';
    }

    /** La primera hora, desde $ts, en que cabe una reunión de $duracion minutos en alguna cuenta. */
    private static function libreDesde(int $ts, int $duracion): int
    {
        for ($i = 0; $i < 12; $i++) {
            $l = self::cuentaLibre(date('Y-m-d H:i', $ts), $duracion);
            if ($l['cuenta'] !== null) return $ts;
            $ts = min(array_map(fn($c) => $c['fin'], $l['choques']));
        }
        return 0;
    }
}
