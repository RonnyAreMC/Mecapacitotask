<?php
/**
 * Firma de correo de cada persona: el bloque que el panel agrega solo al pie de
 * los correos que escribe, armado con su nombre, su cargo y sus datos. No se
 * escribe a mano en cada correo («no quemado»): cada quien la prende o apaga y
 * elige qué muestra en Mi perfil → «Firma de correo», y aquí se arma el HTML ya
 * con estilos EN LÍNEA para que se vea igual en Gmail, Outlook y el resto.
 *
 * Va aparte del editor a propósito: el cuerpo que se escribe pasa por HtmlRico,
 * que borra los estilos y re-aplica los suyos; por eso la firma se pega al
 * cuerpo ya armado dentro de Correo::enviar, sin volver a sanearse.
 */
class FirmaCorreo
{
    public const EMPRESA = 'Innotech Solutions S.A.S.';

    // Colores de la marca (los mismos del DS y de la firma del Webmail).
    private const AZUL  = '#000080';
    private const AZUL2 = '#1A4B99';

    /** Si llega un id, carga la ficha; si llega la ficha, la usa tal cual. */
    private static function miembro(int|array $m): array
    {
        if (is_array($m)) return $m;
        return (new MiembroRepo())->buscar($m) ?? [];
    }

    /**
     * Ajustes ya normalizados con sus valores por defecto. Cuando nunca se
     * configuró, la firma va PRENDIDA (la quiere todo el equipo) y muestra el
     * correo pero no el teléfono.
     */
    public static function ajustes(int|array $m): array
    {
        $m = self::miembro($m);
        $f = $m['firma_correo'] ?? null;
        if (!is_array($f)) {
            return ['on' => true, 'cargo' => '', 'mostrar_tel' => false, 'mostrar_correo' => true];
        }
        return [
            'on'             => !empty($f['on']),
            'cargo'          => trim((string)($f['cargo'] ?? '')),
            'mostrar_tel'    => !empty($f['mostrar_tel']),
            'mostrar_correo' => array_key_exists('mostrar_correo', $f) ? !empty($f['mostrar_correo']) : true,
        ];
    }

    /** ¿Se agrega sola al pie de los correos? */
    public static function activa(int|array $m): bool
    {
        return self::ajustes($m)['on'];
    }

    /**
     * El cargo que sale en la firma: el que la persona escribió o, si lo dejó
     * en blanco, el cargo oficial con el que firma documentos (Firmas) o, si no,
     * su rol del Hub.
     */
    public static function cargoDe(int|array $m): string
    {
        $m = self::miembro($m);
        $propio = self::ajustes($m)['cargo'];
        if ($propio !== '') return $propio;
        if (class_exists('Firmas')) return Firmas::cargoDe($m);
        return trim((string)($m['cargo_firma'] ?? '')) ?: trim((string)($m['rol'] ?? ''));
    }

    /** Pasa los campos del formulario (Mi perfil) a la forma que se guarda. */
    public static function entrada(array $post): array
    {
        return [
            'on'             => !empty($post['firma_on']),
            'cargo'          => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($post['firma_cargo'] ?? ''))), 0, 120),
            'mostrar_tel'    => !empty($post['firma_mostrar_tel']),
            'mostrar_correo' => !empty($post['firma_mostrar_correo']),
        ];
    }

    /** URL pública del logo institucional para la firma ('' si no se puede). */
    public static function logoUrl(): string
    {
        return class_exists('Mailer') ? Mailer::firmaLogoUrl() : '';
    }

    /**
     * El HTML de la firma, con estilos en línea y listo para pegarse al pie del
     * correo. Dos columnas: el logo institucional a la izquierda y los datos de
     * la persona a la derecha. $email es el de la cuenta con la que se envía (más
     * fiable que el de la ficha); $logoUrl se resuelve solo si no se pasa (en un
     * envío por consola sin URL de panel configurada queda sin logo y la empresa
     * sale como texto). Cadena vacía si no hay ni nombre ni cargo.
     */
    public static function html(int|array $m, ?string $email = null, ?string $logoUrl = null): string
    {
        $m = self::miembro($m);
        $a = self::ajustes($m);
        $nombre = trim((string)($m['nombre'] ?? ''));
        $cargo  = self::cargoDe($m);
        $correo = $a['mostrar_correo'] ? trim((string)($email ?? $m['email'] ?? '')) : '';
        $tel    = $a['mostrar_tel'] ? trim((string)($m['telefono'] ?? '')) : '';
        if ($nombre === '' && $cargo === '') return '';
        if ($logoUrl === null) $logoUrl = self::logoUrl();
        $conLogo = $logoUrl !== null && $logoUrl !== '';

        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $F = 'font-family:Arial,Helvetica,sans-serif;';

        // Columna de texto: nombre, cargo, (empresa solo si no hay logo) y contacto.
        $txt  = '';
        if ($nombre !== '') $txt .= '<div style="font-size:15px;font-weight:bold;color:' . self::AZUL . ';line-height:1.3;">' . $e($nombre) . '</div>';
        if ($cargo !== '')  $txt .= '<div style="font-size:13px;color:' . self::AZUL2 . ';line-height:1.3;">' . $e($cargo) . '</div>';
        if (!$conLogo)      $txt .= '<div style="font-size:13px;font-weight:bold;color:' . self::AZUL . ';margin-top:6px;">' . $e(self::EMPRESA) . '</div>';
        $cont = '';
        if ($correo !== '') $cont .= '<div><a href="mailto:' . $e($correo) . '" style="color:' . self::AZUL2 . ';text-decoration:none;">' . $e($correo) . '</a></div>';
        if ($tel !== '')    $cont .= '<div>Tel. ' . $e($tel) . '</div>';
        if ($cont !== '')   $txt .= '<div style="font-size:12px;color:#6B7280;margin-top:7px;line-height:1.5;">' . $cont . '</div>';

        $celdas = '';
        if ($conLogo) {
            $celdas .= '<td style="vertical-align:middle;padding-right:18px;border-right:2px solid #E3E7EF;">'
                . '<img src="' . $e($logoUrl) . '" alt="Innotech Solutions" width="160" height="37" style="display:block;width:160px;height:37px;border:0;"></td>';
            $celdas .= '<td style="' . $F . 'color:#1f2937;vertical-align:middle;padding-left:18px;">' . $txt . '</td>';
        } else {
            $celdas .= '<td style="' . $F . 'color:#1f2937;vertical-align:middle;">' . $txt . '</td>';
        }
        return '<table cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin-top:22px;' . $F . '"><tr>' . $celdas . '</tr></table>';
    }

    /** La firma en texto plano, para quien lee el correo sin formato. */
    public static function texto(int|array $m, ?string $email = null): string
    {
        $m = self::miembro($m);
        $a = self::ajustes($m);
        $nombre = trim((string)($m['nombre'] ?? ''));
        $cargo  = self::cargoDe($m);
        if ($nombre === '' && $cargo === '') return '';
        $tel = trim((string)($m['telefono'] ?? ''));
        $lineas = array_filter([
            $nombre,
            $cargo,
            self::EMPRESA,
            $a['mostrar_correo'] ? trim((string)($email ?? $m['email'] ?? '')) : '',
            $a['mostrar_tel'] && $tel !== '' ? 'Tel. ' . $tel : '',
        ], fn($l) => $l !== '');
        return "\n\n-- \n" . implode("\n", $lineas);
    }
}
