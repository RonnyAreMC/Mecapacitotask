<?php
/**
 * Mailer - envio de correos por SMTP sin dependencias externas.
 * Habla SMTP directamente (STARTTLS en 587 o TLS implicito en 465),
 * pensado para Gmail con "contraseña de aplicación", pero sirve
 * con cualquier SMTP. La configuracion vive en Ajustes (Config 'correo').
 */
require_once __DIR__ . '/../core/Models.php';

class Mailer
{
    private static function conf(): array
    {
        return array_merge([
            'activo'    => false,
            'modo'      => 'smtp',            // 'smtp' | 'gmail_api'
            'host'      => 'smtp.gmail.com',
            'puerto'    => 587,
            'usuario'   => '',
            'clave'     => '',
            'remitente' => 'InnoTech Hub',
            'url_panel' => '',
            // Modo gmail_api (OAuth de un proyecto de Google Cloud)
            'client_id'     => '',
            'client_secret' => '',
            'refresh_token' => '',
            // Qué notificar
            'avisar_asignacion'   => true,
            'avisar_recordatorio' => false,
            'dias_recordatorio'   => 3,
            'avisar_completado'   => false,
            'admin_email'         => '',
            'correos_aviso'       => '',   // otros correos que también reciben los avisos de completado/terminado
        ], (array)Config::get('correo'));
    }

    public static function config(): array { return self::conf(); }

    /** true si las notificaciones estan activas y configuradas. */
    public static function listo(): bool
    {
        $c = self::conf();
        if (empty($c['activo']) || $c['usuario'] === '') {
            return false;
        }
        if ($c['modo'] === 'gmail_api') {
            return $c['client_id'] !== '' && $c['client_secret'] !== '' && $c['refresh_token'] !== '';
        }
        return $c['clave'] !== '';
    }

    /* ---------- Conectar la cuenta que envia (modo API de Gmail) ----------
       El refresh token no se teclea a mano: se consigue autorizando UNA vez
       con la cuenta que va a enviar. Ojo, tiene que ser esa cuenta y no la
       del administrador: Gmail manda desde quien autoriza. */

    /** Credenciales OAuth del envio: las del correo o, si faltan, las del acceso. */
    private static function credOauth(): array
    {
        $c = self::conf();
        $g = GoogleLogin::conf();
        return [
            'client_id'     => $c['client_id']     !== '' ? $c['client_id']     : $g['client_id'],
            'client_secret' => $c['client_secret'] !== '' ? $c['client_secret'] : $g['client_secret'],
        ];
    }

    /** ¿Hay credenciales de Google Cloud para poder conectar la cuenta? */
    public static function puedeConectar(): bool
    {
        $o = self::credOauth();
        return $o['client_id'] !== '' && $o['client_secret'] !== '';
    }

    /**
     * URL para autorizar el envio. access_type=offline + prompt=consent son
     * imprescindibles: sin ellos Google NO devuelve refresh token (y sin
     * refresh token el panel solo podria enviar durante una hora).
     */
    public static function urlConectar(): string
    {
        $o = self::credOauth();
        $_SESSION['oauth_state']  = bin2hex(random_bytes(16));
        GoogleLogin::flujo('correo');
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id'     => $o['client_id'],
            'redirect_uri'  => GoogleLogin::redirectUri(),
            'response_type' => 'code',
            'scope'         => 'openid email https://www.googleapis.com/auth/gmail.send',
            'state'         => $_SESSION['oauth_state'],
            'access_type'   => 'offline',
            'prompt'        => 'consent select_account',
        ]);
    }

    /**
     * Canjea el código y guarda el refresh token junto con la cuenta que
     * autorizó (esa pasa a ser el remitente: cualquier otra la rechaza Gmail).
     * Devuelve el correo conectado, o un string con el error.
     */
    public static function guardarConexion(string $code, string $state): array|string
    {
        if ($code === '' || !hash_equals((string)($_SESSION['oauth_state'] ?? ''), $state)) {
            return 'La respuesta de Google no es válida. Intenta de nuevo.';
        }
        unset($_SESSION['oauth_state']);
        $o = self::credOauth();

        [$codigo, $cuerpo] = self::httpPost('https://oauth2.googleapis.com/token', [
            'code'          => $code,
            'client_id'     => $o['client_id'],
            'client_secret' => $o['client_secret'],
            'redirect_uri'  => GoogleLogin::redirectUri(),
            'grant_type'    => 'authorization_code',
        ]);
        $tok = json_decode($cuerpo, true) ?: [];
        if ($codigo !== 200 || empty($tok['access_token'])) {
            return 'Google no autorizó el envío: ' . ($tok['error_description'] ?? $tok['error'] ?? ('HTTP ' . $codigo));
        }
        // Sin el permiso de enviar no se toca nada: quedaría el correo del panel sin poder salir
        if (!empty($tok['scope']) && !str_contains((string)$tok['scope'], '/auth/gmail.send')) {
            return 'Esa autorización no trae el permiso para enviar correos (gmail.send): no cambié nada. Vuelve a pulsar «Conectar cuenta de envío» y marca la casilla de Gmail.';
        }
        if (empty($tok['refresh_token'])) {
            // Pasa cuando ya habías concedido el permiso antes: hay que quitar
            // el acceso a la app en la cuenta de Google y volver a conectar.
            return 'Google no devolvió el token de larga duración. Entra a myaccount.google.com/permissions con esa cuenta, quita el acceso a esta app y vuelve a conectar.';
        }

        // ¿Qué cuenta autorizó? Es la que va a aparecer como remitente.
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 15, 'ignore_errors' => true,
            'header' => 'Authorization: Bearer ' . $tok['access_token'],
        ]]);
        $info  = json_decode((string)@file_get_contents('https://www.googleapis.com/oauth2/v3/userinfo', false, $ctx), true) ?: [];
        $email = strtolower(trim($info['email'] ?? ''));
        if ($email === '') {
            return 'No se pudo leer el correo de la cuenta que autorizó.';
        }

        $cfg = Config::all();
        $cfg['correo']['modo']          = 'gmail_api';
        $cfg['correo']['activo']        = true;
        $cfg['correo']['usuario']       = $email;
        $cfg['correo']['refresh_token'] = $tok['refresh_token'];
        $cfg['correo']['client_id']     = $o['client_id'];
        $cfg['correo']['client_secret'] = $o['client_secret'];
        Config::guardar($cfg);

        return ['email' => $email];
    }

    /**
     * Envia un correo HTML. Devuelve true si salio bien,
     * o un string con el motivo del fallo (para mostrarlo en un toast).
     *
     * Si $para es el correo de cuenta de alguien del equipo, el aviso va a
     * donde esa persona eligió en Mi perfil (su correo, otro o los dos). Basta
     * con que llegue a uno para darlo por enviado.
     */
    public static function enviar(string $para, string $asunto, string $html): true|string
    {
        $alguno = null;
        foreach (self::destinosDe($para) as $correo) {
            $r = self::enviarDirecto($correo, $asunto, $html);
            if ($r === true) $alguno = true;
            elseif ($alguno === null) $alguno = $r;
        }
        return $alguno ?? self::enviarDirecto($para, $asunto, $html);
    }

    /** Correos reales para $para: los de avisos de esa persona, o él mismo. */
    private static function destinosDe(string $para): array
    {
        static $porCuenta = null;
        if ($porCuenta === null) {
            $porCuenta = [];
            foreach ((new MiembroRepo())->todos() as $m) {
                $c = strtolower(trim((string)($m['email'] ?? '')));
                if ($c !== '') $porCuenta[$c] = $m;
            }
        }
        $m = $porCuenta[strtolower(trim($para))] ?? null;
        return $m ? MiembroRepo::correosAvisos($m) : [$para];
    }

    /**
     * Envía a esa dirección tal cual, sin mirar la preferencia de avisos: para
     * lo que tiene que llegar a la cuenta con la que se entra (el código para
     * cambiar la contraseña) y para el correo de prueba de Ajustes.
     */
    public static function enviarDirecto(string $para, string $asunto, string $html): true|string
    {
        if (self::conf()['modo'] === 'gmail_api') {
            return self::enviarGmailApi($para, $asunto, $html);
        }
        return self::enviarSmtp($para, $asunto, $html);
    }

    /** Ruta del logo a incrustar en los correos ('' si no existe). */
    private static function logoPath(): string
    {
        // Versión chica y liviana para el correo (el logo grande, 167 KB, se
        // veía "cargando"). Si no está, cae al logo normal.
        // Los clientes de correo NO renderizan SVG: siempre PNG. Preferimos el
        // logo de InnoTech (rasterizado del SVG) si existe.
        // En el correo va SOLO el ícono (sin el texto del wordmark), al lado de
        // la marca. Preferimos el ícono; si no, cae al wordmark o al logo base.

        // Antes que nada, el logo que se haya subido en Ajustes: es el de esta
        // instalación. Solo si es rasterizado; un SVG no se vería.
        $propio = trim((string)(Config::get('logo') ?? ''));
        if ($propio !== '' && preg_match('/\.(png|jpe?g|gif|webp)$/i', $propio)) {
            $ruta = __DIR__ . '/../../' . $propio;
            if (is_file($ruta)) return $ruta;
        }

        $base = __DIR__ . '/../../../assets/';
        foreach (['innotech-hub-icon-email.png', 'innotech-hub-logo-email.png', 'mecapacito-logo-email.png', 'mecapacito-logo.png'] as $f) {
            if (is_file($base . $f)) return $base . $f;
        }
        return '';
    }

    /**
     * Base del panel a partir de la URL de Ajustes, tolerante con lo que se
     * pega: sobra una barra final o incluso un archivo ("…/admin/index.php").
     * Si se deja el archivo, todo lo que se cuelgue detrás queda inservible:
     * "…/index.php/logo.php" acaba redirigido al panel y la imagen sale rota.
     */
    private static function baseUrl(): string
    {
        // Cuando el correo sale de un clic en el panel, la URL real del
        // navegador es más fiable que la escrita a mano en Ajustes: es la que
        // el administrador está usando ahora mismo y no puede estar mal.
        // Para los envíos por consola (recordatorios) no hay petición y se cae
        // a la de Ajustes.
        if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST']) && function_exists('rutaPanelBase')) {
            $esquema = (!empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                ? 'https' : 'http';
            return $esquema . '://' . $_SERVER['HTTP_HOST'] . rutaPanelBase();
        }
        $base = trim((string)(self::conf()['url_panel'] ?? ''));
        $base = preg_replace('#/[^/]*\.php.*$#i', '', $base);
        return rtrim((string)$base, '/');
    }

    /** URL del logo tal como se pone en los correos (vacía si no se puede). */
    public static function logoUrlPublica(): string
    {
        return self::logoUrl();
    }

    /**
     * URL pública del logo para el correo ('' si no se puede construir).
     *
     * Se ENLAZA en vez de adjuntarse: incrustarlo con cid: dejaba el PNG como
     * archivo adjunto del mensaje. Hace falta la URL del panel (Ajustes →
     * Correo); sin ella no hay imagen y la plantilla usa la inicial de la marca.
     */
    private static function logoUrl(): string
    {
        $base = self::baseUrl();
        $file = self::logoPath();
        if ($base === '' || $file === '') {
            return '';
        }
        // Se sirve desde el propio panel (logo.php) en vez de deducir dónde
        // queda la carpeta assets: la estructura de carpetas cambia según cómo
        // esté desplegado y así el enlace no depende de adivinarla.
        // La fecha del archivo evita que un cliente sirva una versión vieja.
        return $base . '/logo.php?v=' . (@filemtime($file) ?: 1);
    }

    /** Archivo del logo, para que logo.php sirva el mismo que usa el correo. */
    public static function logoArchivo(): string
    {
        return self::logoPath();
    }

    /**
     * Isotipo institucional (la marca sola, sin el texto) para la firma de los
     * correos de las personas. Es el mismo símbolo cuadrado de la marca.
     */
    public static function firmaLogoArchivo(): string
    {
        $f = __DIR__ . '/../../../assets/innotech-hub-icon-email.png';
        if (is_file($f)) return $f;
        return self::logoArchivo();   // respaldo: el logo de marca del panel
    }

    /** URL pública del logo de la firma ('' si no se puede construir). Lo sirve firma_logo.php. */
    public static function firmaLogoUrl(): string
    {
        $base = self::baseUrl();
        $file = self::firmaLogoArchivo();
        if ($base === '' || $file === '') return '';
        return $base . '/firma_logo.php?v=' . (@filemtime($file) ?: 1);
    }

    /**
     * Mezcla un color con blanco. $t=0 es el color puro, $t=1 blanco.
     * Se usa para los tintes claros de fondos y bordes: da un hex sólido de
     * 6 dígitos, que Outlook sí entiende (el hex de 8 con alfa no siempre).
     */
    private static function tinte(string $hex, float $t): string
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) return '#' . $hex;
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $mix = fn($c) => (int)round($c + (255 - $c) * $t);
        return sprintf('#%02x%02x%02x', $mix($r), $mix($g), $mix($b));
    }

    /**
     * Cuerpo MIME del correo: HTML y nada más.
     *
     * Antes armaba un multipart/related con el logo incrustado, pero eso deja
     * el PNG colgando como adjunto del mensaje (y algún cliente lo mostraba
     * roto). El logo ahora se enlaza por URL desde la plantilla.
     * Devuelve [ cabecerasContentType[], cuerpo ].
     */
    private static function cuerpoMime(string $html): array
    {
        return [
            ['Content-Type: text/html; charset=UTF-8', 'Content-Transfer-Encoding: base64'],
            rtrim(chunk_split(base64_encode($html), 76, "\r\n")),
        ];
    }

    /* ---------- Modo Gmail API (OAuth de Google Cloud) ---------- */

    /** POST JSON/form simple con streams; devuelve [codigoHttp, cuerpo]. */
    private static function httpPost(string $url, array|string $datos, array $cabeceras = []): array
    {
        $esJson = is_string($datos);
        $cabeceras[] = $esJson ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded';
        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => implode("\r\n", $cabeceras),
            'content'       => $esJson ? $datos : http_build_query($datos),
            'timeout'       => 20,
            'ignore_errors' => true,   // queremos leer el cuerpo aunque sea 4xx
        ]]);
        $cuerpo = @file_get_contents($url, false, $ctx);
        $codigo = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $codigo = (int)$m[1];
        }
        return [$codigo, (string)$cuerpo];
    }

    /** Cambia el refresh token por un access token vigente. */
    private static function accessToken(array $c): string|array
    {
        [$codigo, $cuerpo] = self::httpPost('https://oauth2.googleapis.com/token', [
            'client_id'     => $c['client_id'],
            'client_secret' => $c['client_secret'],
            'refresh_token' => $c['refresh_token'],
            'grant_type'    => 'refresh_token',
        ]);
        $json = json_decode($cuerpo, true) ?: [];
        if ($codigo !== 200 || empty($json['access_token'])) {
            $motivo = $json['error_description'] ?? $json['error'] ?? ('HTTP ' . $codigo);
            return ['error' => 'No se pudo renovar el token de Google: ' . $motivo];
        }
        return $json['access_token'];
    }

    private static function enviarGmailApi(string $para, string $asunto, string $html): true|string
    {
        $c = self::conf();
        $token = self::accessToken($c);
        if (is_array($token)) {
            return $token['error'];
        }

        [$ctHeaders, $cuerpo] = self::cuerpoMime($html);
        $mime = implode("\r\n", array_merge([
            'From: =?UTF-8?B?' . base64_encode($c['remitente']) . '?= <' . $c['usuario'] . '>',
            'To: <' . $para . '>',
            'Subject: =?UTF-8?B?' . base64_encode($asunto) . '?=',
            'MIME-Version: 1.0',
        ], $ctHeaders, ['', $cuerpo]));
        $raw = rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');

        [$codigo, $cuerpo] = self::httpPost(
            'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
            json_encode(['raw' => $raw]),
            ['Authorization: Bearer ' . $token]
        );
        if ($codigo === 200) {
            return true;
        }
        $json = json_decode($cuerpo, true) ?: [];
        return 'Gmail API rechazó el envío: ' . ($json['error']['message'] ?? ('HTTP ' . $codigo));
    }

    /* ---------- Modo SMTP clasico ---------- */

    private static function enviarSmtp(string $para, string $asunto, string $html): true|string
    {
        $c = self::conf();
        $host = $c['host'];
        $puerto = (int)$c['puerto'];
        $sslDirecto = $puerto === 465;

        $fp = @stream_socket_client(
            ($sslDirecto ? 'ssl://' : 'tcp://') . $host . ':' . $puerto,
            $errno, $errstr, 12
        );
        if (!$fp) {
            return "No se pudo conectar a $host:$puerto ($errstr)";
        }
        stream_set_timeout($fp, 15);

        $leer = function () use ($fp): string {
            $resp = '';
            while (($linea = fgets($fp, 515)) !== false) {
                $resp .= $linea;
                if (isset($linea[3]) && $linea[3] === ' ') break; // ultima linea "250 ..."
            }
            return $resp;
        };
        $mandar = function (string $cmd) use ($fp, $leer): string {
            fwrite($fp, $cmd . "\r\n");
            return $leer();
        };
        $ok = fn(string $resp, string $codigo) => str_starts_with($resp, $codigo);

        try {
            if (!$ok($leer(), '220')) return 'El servidor SMTP no respondió al conectar.';
            if (!$ok($r = $mandar('EHLO mecapacito.panel'), '250')) return 'Fallo EHLO: ' . trim($r);

            if (!$sslDirecto) {
                if (!$ok($r = $mandar('STARTTLS'), '220')) return 'Fallo STARTTLS: ' . trim($r);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    return 'No se pudo activar el cifrado TLS.';
                }
                if (!$ok($r = $mandar('EHLO mecapacito.panel'), '250')) return 'Fallo EHLO tras TLS: ' . trim($r);
            }

            if (!$ok($r = $mandar('AUTH LOGIN'), '334')) return 'El servidor no aceptó AUTH LOGIN: ' . trim($r);
            $mandar(base64_encode($c['usuario']));
            if (!$ok($r = $mandar(base64_encode($c['clave'])), '235')) {
                return 'Autenticación rechazada — revisa el usuario y la contraseña de aplicación. (' . trim($r) . ')';
            }

            if (!$ok($r = $mandar('MAIL FROM:<' . $c['usuario'] . '>'), '250')) return 'Fallo MAIL FROM: ' . trim($r);
            if (!$ok($r = $mandar('RCPT TO:<' . $para . '>'), '250'))         return 'Destinatario rechazado: ' . trim($r);
            if (!$ok($r = $mandar('DATA'), '354'))                             return 'Fallo DATA: ' . trim($r);

            [$ctHeaders, $cuerpo] = self::cuerpoMime($html);
            $mensaje = implode("\r\n", array_merge([
                'From: =?UTF-8?B?' . base64_encode($c['remitente']) . '?= <' . $c['usuario'] . '>',
                'To: <' . $para . '>',
                'Subject: =?UTF-8?B?' . base64_encode($asunto) . '?=',
                'MIME-Version: 1.0',
                'Date: ' . date('r'),
                'Message-ID: <' . uniqid('meca', true) . '@mecapacito.panel>',
            ], $ctHeaders, ['', $cuerpo]));
            if (!$ok($r = $mandar($mensaje . "\r\n."), '250')) return 'El servidor rechazó el mensaje: ' . trim($r);
            $mandar('QUIT');
            return true;
        } finally {
            fclose($fp);
        }
    }

    /** URL absoluta a un proyecto (o '' si no hay url_panel). */
    private static function urlProyecto(int $pid): string
    {
        $base = self::baseUrl();
        return $base !== '' ? $base . '/proyecto.php?id=' . $pid : '';
    }

    /** URL absoluta a una página del panel (o '' si no hay url_panel). */
    private static function urlPagina(string $pagina): string
    {
        $base = self::baseUrl();
        return $base !== '' ? $base . '/' . ltrim($pagina, '/') : '';
    }

    /**
     * El requerimiento en el panel, donde lo puede abrir quien recibe el correo:
     * el administrador en Requerimientos y los demás en su bandeja. Las dos
     * páginas abren su ficha con ?ver=id. $para: el miembro o, si solo se tiene
     * la dirección, el correo (una dirección suelta de Ajustes va a Requerimientos).
     */
    private static function urlRequerimiento(array $req, array|string $para): string
    {
        $m = is_array($para) ? $para : null;
        if ($m === null && trim($para) !== '') {
            foreach ((new MiembroRepo())->todos() as $x) {
                if (strcasecmp(trim((string)($x['email'] ?? '')), trim($para)) === 0) { $m = $x; break; }
            }
        }
        $admin = !$m || in_array('admin', MiembroRepo::accesosDe($m), true);
        return self::urlPagina(($admin ? 'requerimientos.php' : 'bandeja.php') . '?ver=' . (int)($req['id'] ?? 0));
    }

    /**
     * Envoltura del correo. Diseño minimalista: tarjeta blanca con borde
     * sutil, cabecera con logo + chip, título con barra de acento, chip de
     * aviso automático, tarjeta institucional y footer con línea de acento.
     * El color se toma de la marca (Ajustes → color secundario).
     */
    private static function plantilla(string $cuerpo, string $urlBoton = '', string $textoBoton = ''): string
    {
        $m        = Config::all();
        $marca    = e($m['titulo'] ?? 'Panel');
        $sub      = e($m['subtitulo'] ?? 'Notificación');
        $pri      = preg_match('/^#[0-9a-fA-F]{6}$/', $m['color_secundario'] ?? '') ? $m['color_secundario'] : '#2B76F7';
        $priLight = self::tinte($pri, 0.38);
        $chipBg   = self::tinte($pri, 0.90);
        $chipBd   = self::tinte($pri, 0.74);
        $infoBg   = self::tinte($pri, 0.92);
        $anio     = date('Y');
        $fuente   = "Helvetica,Arial,sans-serif";

        // El logo se ENLAZA, no se adjunta: incrustarlo con cid: lo dejaba
        // colgando como archivo adjunto del correo (y varios clientes lo
        // mostraban roto). Sin URL pública no hay imagen: se usa la inicial.
        $logoSrc   = self::logoUrl();
        $tieneLogo = $logoSrc !== '';
        // Solo el ícono (cuadrado), en su pastilla, al lado de la marca.
        $logoHead = $tieneLogo
            ? '<td valign="middle" width="52" style="padding:0 14px 0 0;">
                 <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                   <td align="center" valign="middle" width="44" height="44" style="width:44px;height:44px;background:#f9fafb;border:1px solid #ececec;border-radius:11px;text-align:center;">
                     <img src="' . e($logoSrc) . '" alt="' . $marca . '" width="30" height="30" style="display:inline-block;vertical-align:middle;border:0;width:30px;height:30px;">
                   </td>
                 </tr></table>
               </td>'
            : '';

        // Botón CTA: píldora sólida con el color de acento
        $boton = $urlBoton !== ''
            ? '<div style="text-align:center;margin-top:24px;">
                 <a href="' . e($urlBoton) . '" target="_blank" style="display:inline-block;background:' . $pri . ';color:#ffffff;text-decoration:none;font-family:' . $fuente . ';font-size:14px;font-weight:700;padding:12px 26px;border-radius:10px;letter-spacing:.2px;">' . e($textoBoton) . ' &rsaquo;</a>
               </div>'
            : '';

        // Tarjeta institucional del pie (logo enmarcado + marca)
        $logoPie = $tieneLogo
            ? '<td valign="middle" style="padding:22px 0 22px 22px;">
                 <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                   <td style="background:linear-gradient(135deg,' . $pri . ',' . $priLight . ');padding:3px;border-radius:16px;">
                     <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                       <td style="background:#ffffff;border-radius:13px;padding:9px;">
                         <img src="' . e($logoSrc) . '" alt="' . $marca . '" width="64" height="64" style="display:block;border:0;width:64px;height:64px;border-radius:8px;">
                       </td>
                     </tr></table>
                   </td>
                 </tr></table>
               </td>'
            : '';

        return '<!DOCTYPE html>
<html lang="es"><head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<title>' . $marca . '</title>
<style>
  @media only screen and (max-width:480px) {
    .mc-pad  { padding-left:18px !important; padding-right:18px !important; }
    .mc-h1   { font-size:19px !important; }
    .mc-lbl, .mc-val { display:block !important; width:100% !important; text-align:left !important; }
    .mc-lbl { padding:8px 0 0 !important; } .mc-val { padding:2px 0 0 !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background:#fafafa;font-family:' . $fuente . ';-webkit-text-size-adjust:100%;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#fafafa;"><tr>
<td align="center" style="padding:24px 8px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;">

  <!-- Tarjeta principal -->
  <tr><td style="padding:0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ffffff;border:1px solid #ececec;border-radius:18px;border-collapse:separate;overflow:hidden;">

      <!-- Cabecera: logo + marca + chip -->
      <tr><td class="mc-pad" style="padding:22px 28px 14px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
          . $logoHead .
          '<td valign="middle">
            <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:2.4px;color:#9ca3af;font-weight:700;margin-bottom:2px;">' . $sub . '</div>
            <div style="font-size:14px;color:#111827;font-weight:800;letter-spacing:-.005em;line-height:1.2;">' . $marca . '</div>
          </td>
          <td valign="middle" align="right" style="white-space:nowrap;">
            <span style="display:inline-block;padding:5px 11px;font-size:9.5px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:' . $pri . ';background:' . $chipBg . ';border:1px solid ' . $chipBd . ';border-radius:999px;">Notificación</span>
          </td>
        </tr></table>
      </td></tr>

      <!-- Puntos + línea -->
      <tr><td class="mc-pad" style="padding:0 28px 4px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
          <td valign="middle">
            <span style="display:inline-block;width:6px;height:6px;background:' . $pri . ';border-radius:50%;margin-right:5px;"></span>
            <span style="display:inline-block;width:5px;height:5px;background:' . $priLight . ';border-radius:50%;margin-right:5px;"></span>
            <span style="display:inline-block;width:4px;height:4px;background:' . $chipBd . ';border-radius:50%;"></span>
          </td>
          <td valign="middle" align="right">
            <div style="display:inline-block;width:64px;height:2px;background:' . $pri . ';border-radius:2px;"></div>
          </td>
        </tr></table>
      </td></tr>

      <!-- Cuerpo (con barra de acento a la izquierda) -->
      <tr><td class="mc-pad" style="padding:18px 28px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
          <td valign="top" width="4" style="padding-top:4px;"><div style="width:4px;background:' . $pri . ';border-radius:4px;height:40px;"></div></td>
          <td valign="top" style="padding-left:16px;">' . $cuerpo . $boton . '</td>
        </tr></table>
      </td></tr>

    </table>
  </td></tr>

  <!-- Chip de aviso automático -->
  <tr><td style="padding:14px 0 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ffffff;border:1px solid #ececec;border-radius:14px;border-collapse:separate;"><tr>
      <td valign="top" width="44" style="padding:14px 0 14px 16px;">
        <div style="width:28px;height:28px;background:' . $infoBg . ';border-radius:50%;text-align:center;line-height:28px;color:' . $pri . ';font-size:13px;font-weight:800;">i</div>
      </td>
      <td style="padding:14px 18px 14px 12px;font-size:12.5px;line-height:1.6;color:#6b7280;">Mensaje automático de <b>' . $marca . '</b>. No hace falta responder a este correo.</td>
    </tr></table>
  </td></tr>

  <!-- Tarjeta institucional -->
  <tr><td style="padding:14px 0 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ffffff;border:1px solid #ececec;border-radius:18px;border-collapse:separate;overflow:hidden;"><tr>
      <td style="padding:0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
          . $logoPie .
          '<td valign="middle" style="padding:22px 24px;">
            <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:2px;color:' . $priLight . ';font-weight:700;margin-bottom:6px;">' . $sub . '</div>
            <div style="font-size:17px;color:#111827;font-weight:800;letter-spacing:-.01em;line-height:1.25;">' . $marca . '</div>
          </td>
        </tr></table>
      </td>
    </tr></table>
  </td></tr>

  <!-- Footer -->
  <tr><td style="padding:14px 0 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
      <tr><td style="padding:0 0 8px;line-height:0;font-size:0;"><div style="height:3px;background:linear-gradient(90deg,' . $pri . ' 0%,' . $priLight . ' 100%);border-radius:2px;"></div></td></tr>
      <tr><td align="center" style="padding:6px 8px 4px;">
        <span style="font-size:11px;color:#6b7280;font-weight:600;">' . $marca . '</span>
        <span style="font-size:11px;color:#d1d5db;margin:0 6px;">|</span>
        <span style="font-size:11px;color:#6b7280;">Todos los derechos reservados</span>
        <span style="font-size:11px;color:#d1d5db;margin:0 6px;">|</span>
        <span style="font-size:11px;color:' . $pri . ';font-weight:800;letter-spacing:.5px;">' . $anio . '</span>
      </td></tr>
    </table>
  </td></tr>

  <tr><td style="height:18px;font-size:0;line-height:0;">&nbsp;</td></tr>
</table>
</td></tr></table>
</body></html>';
    }

    /** Encabezado: icono pequeño en círculo + título + descripción. */
    private static function encabezado(string $color, string $glifo, string $titulo, string $sub): string
    {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td width="34" style="padding-right:12px;vertical-align:middle;">'
            . '<div style="width:24px;height:24px;background:' . $color . ';border-radius:50%;color:#fff;font-size:13px;font-weight:700;text-align:center;line-height:24px;">' . $glifo . '</div>'
            . '</td>'
            . '<td class="mc-h1" style="vertical-align:middle;color:#1d1d1f;font-size:19px;font-weight:700;letter-spacing:-.3px;">' . $titulo . '</td>'
            . '</tr></table>'
            . '<div style="color:#6e6e73;font-size:15px;line-height:1.5;margin-top:12px;">' . $sub . '</div>';
    }

    /**
     * Caja de detalle minimalista con filas etiqueta / valor.
     *
     * $descHtml = true cuando $desc es texto enriquecido (descripción de tarea o
     * detalle de requerimiento): se saneia y se le ponen estilos en línea para
     * que las TABLAS y el formato se vean bien en el correo. Con false, $desc es
     * texto plano y se escapa.
     */
    private static function detalle(string $titulo, array $filas, string $desc = '', bool $descHtml = false): string
    {
        $rows = '';
        foreach ($filas as $k => $v) {
            $rows .= '<tr>'
                . '<td class="mc-lbl" style="padding:5px 0;color:#86868b;font-size:13px;">' . e($k) . '</td>'
                . '<td class="mc-val" style="padding:5px 0;color:#1d1d1f;font-size:13px;font-weight:600;text-align:right;">' . $v . '</td>'
                . '</tr>';
        }
        if ($descHtml) {
            $acento  = Config::all()['color_secundario'] ?? '#2B76F7';
            $descHtm = HtmlRico::paraCorreo($desc, $acento);
            $bloqueDesc = $descHtm !== ''
                ? '<div style="color:#4b5563;font-size:14px;line-height:1.5;margin-top:8px;">' . $descHtm . '</div>'
                : '';
        } else {
            $bloqueDesc = $desc !== ''
                ? '<div style="color:#6e6e73;font-size:14px;line-height:1.5;margin-top:6px;">' . e($desc) . '</div>'
                : '';
        }
        return '<div class="mc-det" style="margin-top:18px;background:#f5f5f7;border-radius:14px;padding:16px 18px;">'
            . '<div style="color:#1d1d1f;font-size:16px;font-weight:600;letter-spacing:-.2px;">' . e($titulo) . '</div>'
            . $bloqueDesc
            . ($rows !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:10px;">' . $rows . '</table>' : '')
            . '</div>';
    }

    private static function filasTarea(array $tarea, array $proyecto): array
    {
        $prioridades = Catalogo::prioridades();
        $prioridad = $prioridades[$tarea['prioridad'] ?? '']['0'] ?? ($tarea['prioridad'] ?? '');
        $filas = ['Proyecto' => e($proyecto['nombre']), 'Prioridad' => e($prioridad)];
        if (!empty($tarea['fecha_limite'])) $filas['Fecha límite'] = e($tarea['fecha_limite']);
        return $filas;
    }

    /** Aviso de asignación de tarea (al asignado). */
    public static function notificarAsignacion(array $tarea, array $miembro, array $proyecto): true|string|null
    {
        $c = self::conf();
        if (!self::listo() || empty($c['avisar_asignacion']) || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $cuerpo = self::encabezado($acento, '&#43;', 'Nueva tarea asignada',
                    'Hola ' . e($miembro['nombre']) . ', se te asignó una tarea en ' . e($proyecto['nombre']) . '.')
            . self::detalle($tarea['titulo'], self::filasTarea($tarea, $proyecto), $tarea['descripcion'] ?? '', true);
        return self::enviar($miembro['email'], 'Nueva tarea asignada: ' . $tarea['titulo'],
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver la tarea'));
    }

    /**
     * Resumen de TODAS las tareas que alguien tiene en un proyecto, en un solo
     * correo. Es lo que se manda tras cargar una planificación en lote: avisar
     * tarea por tarea sería una lluvia de correos por la misma noticia.
     *
     * A diferencia del aviso de asignación, este no depende de
     * 'avisar_asignacion': lo dispara un administrador a mano.
     */
    public static function resumenTareas(array $miembro, array $proyecto, array $tareas, string $nota = ''): true|string|null
    {
        if (!self::listo() || empty($miembro['email']) || !$tareas) {
            return null;
        }
        return self::enviar($miembro['email'],
            'Tus tareas en ' . $proyecto['nombre'] . ' (' . count($tareas) . ')',
            self::htmlResumen($miembro, $proyecto, $tareas, $nota));
    }

    /** HTML del correo de resumen (aparte, para poder revisarlo sin enviarlo). */
    private static function htmlResumen(array $miembro, array $proyecto, array $tareas, string $nota = ''): string
    {
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $n = count($tareas);
        $prioridades = Catalogo::prioridades();

        $filas = '';
        foreach ($tareas as $t) {
            $prio = $prioridades[$t['prioridad'] ?? '']['0'] ?? ($t['prioridad'] ?? '');
            $meta = [];
            if ($prio !== '')                 $meta[] = 'Prioridad ' . e($prio);
            if (!empty($t['fecha_limite']))   $meta[] = 'Hasta el ' . e($t['fecha_limite']);
            elseif (!empty($t['fecha_inicio'])) $meta[] = 'Desde el ' . e($t['fecha_inicio']);
            $filas .= '<tr><td style="padding:9px 0;border-top:1px solid #e5e5ea;">'
                . '<div style="color:#1d1d1f;font-size:14px;font-weight:600;line-height:1.4;">' . e($t['titulo'] ?? '') . '</div>'
                . ($meta ? '<div style="color:#86868b;font-size:12px;margin-top:3px;">' . implode(' · ', $meta) . '</div>' : '')
                . '</td></tr>';
        }

        $cuerpo = self::encabezado($acento, '&#9776;', 'Tus tareas en ' . e($proyecto['nombre']),
                    'Hola ' . e($miembro['nombre']) . ', esto es lo que quedó a tu nombre en la planificación: '
                    . $n . ($n === 1 ? ' tarea.' : ' tareas.'))
            // Nota que escribe quien envía, tal cual, antes de la lista
            . ($nota !== ''
                ? '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $acento . ';background:#fbfbfd;'
                  . 'color:#1d1d1f;font-size:14px;line-height:1.55;">' . nl2br(e($nota)) . '</div>'
                : '')
            . '<div class="mc-det" style="margin-top:18px;background:#f5f5f7;border-radius:14px;padding:6px 18px 14px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $filas . '</table>'
            . '</div>'
            . '<div style="color:#86868b;font-size:13px;line-height:1.5;margin-top:14px;">'
            . 'El detalle de cada una (descripción, dependencias y documentos de respaldo) está en el panel.'
            . '</div>';

        return self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver mis tareas');
    }

    /** Aviso de entrada al equipo de un proyecto (a quien se acaba de sumar). */
    public static function notificarEquipoProyecto(array $miembro, array $proyecto): true|string|null
    {
        $c = self::conf();
        if (!self::listo() || empty($c['avisar_proyecto']) || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $filas = ['Proyecto' => e($proyecto['nombre'])];
        if (!empty($proyecto['fecha_inicio'])) $filas['Inicia'] = e($proyecto['fecha_inicio']);
        $cuerpo = self::encabezado($acento, '&#9679;', 'Te sumaron a un proyecto',
                    'Hola ' . e($miembro['nombre']) . ', ya formas parte del equipo de ' . e($proyecto['nombre']) . '.')
            . self::detalle($proyecto['nombre'], $filas, $proyecto['descripcion'] ?? '');
        return self::enviar($miembro['email'], 'Ahora participas en ' . $proyecto['nombre'],
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver el proyecto'));
    }

    /**
     * Requerimiento suelto que el administrador acaba de asignar a alguien.
     *
     * El modulo de requerimientos es solo del administrador, asi que este
     * correo es lo UNICO que le llega a quien lo tiene que hacer: va con todo
     * dentro (plazo, quien lo pide, con quien lo comparte) y sin boton al
     * panel, que le rebotaria por no tener acceso a esa pagina.
     *
     * $companeros son los nombres de los demas responsables, si va a varios.
     */
    /**
     * Aviso de Releases (lib/releases/Releases.php): cambió una fecha o un estado, se
     * registró una revisión, algo vence pronto o va atrasado. $filas son los
     * datos de la tarjeta y $detalle el texto de abajo (con saltos de línea).
     */
    public static function avisoRelease(array $miembro, string $titulo, string $texto, array $filas, string $detalle, string $url): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $nombre = e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '');
        $cuerpo = self::encabezado($acento, '&#9679;', e($titulo), ($nombre !== '' ? 'Hola ' . $nombre . ', ' : '') . e($texto))
            . self::detalle($titulo, array_map(fn($v) => e((string)$v), array_filter($filas, fn($v) => (string)$v !== '')), nl2br(e($detalle)), true);
        // $url es la página del panel («releases.php?v=…»): con la dirección pública (url_panel), también desde el cron
        $abs = preg_match('#^https?://#i', $url) ? $url : self::urlPagina($url);
        return self::enviar($miembro['email'], 'Releases: ' . $titulo, self::plantilla($cuerpo, $abs, $abs !== '' ? 'Abrir en el panel' : ''));
    }

    /**
     * Videos: se agregó una grabación hecha por aparte (videoteca.php?x=ID) y el
     * administrador avisó a los integrantes de sus proyectos. $mensaje: lo que
     * escribió al avisar (puede ir vacío).
     */
    public static function avisoVideo(array $miembro, string $tema, string $proyectos, string $fecha, string $mensaje, string $url): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $nombre = e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '');
        $cuerpo = self::encabezado($acento, '&#9654;', 'Nuevo video: ' . e($tema),
                ($nombre !== '' ? 'Hola ' . $nombre . ', ' : '') . 'se agregó la grabación de «' . e($tema) . '» en Videos.')
            . self::detalle($tema, array_filter(['Proyecto' => e($proyectos), 'Fecha' => e($fecha)], fn($v) => $v !== ''),
                $mensaje !== '' ? nl2br(e($mensaje)) : '', true);
        $abs = preg_match('#^https?://#i', $url) ? $url : self::urlPagina($url);
        return self::enviar($miembro['email'], 'Nuevo video: ' . $tema, self::plantilla($cuerpo, $abs, $abs !== '' ? 'Ver el video' : ''));
    }

    /**
     * Firma de documentos (lib/firmas/Firmas.php): le toca firmar, alguien lo
     * observó o ya lo firmaron todos. $filas: [etiqueta => texto]; $nota, un
     * texto aparte (las observaciones); $url, la página del documento.
     */
    public static function avisoFirma(array $miembro, string $asunto, string $titulo, string $intro, array $filas, string $nota, string $url, string $color, string $boton = 'Abrir el documento'): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $nombre = e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '');
        $cuerpo = self::encabezado($color, '&#9998;', e($titulo), ($nombre !== '' ? 'Hola ' . $nombre . ', ' : '') . $intro)
            . self::detalle((string)($filas['Documento'] ?? ''), array_map(fn($v) => e((string)$v), array_diff_key(array_filter($filas, fn($v) => (string)$v !== ''), ['Documento' => 1])))
            . ($nota !== ''
                ? '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $color . ';background:#f7f8fa;color:#1d1d1f;font-size:14px;line-height:1.55;">'
                  . nl2br(e($nota)) . '</div>'
                : '');
        $abs = self::urlPagina($url);
        return self::enviar($miembro['email'], $asunto, self::plantilla($cuerpo, $abs, $abs !== '' ? $boton : ''));
    }

    /**
     * Mesa de ayuda (lib/support/MesaAyuda.php): el turno de mañana o el que
     * empieza en unos minutos. $filas: [etiqueta => texto]; $url, el enlace de
     * la sala de Teams (vacío: el botón lleva al cronograma del panel).
     */
    public static function avisoMesa(array $miembro, string $asunto, string $titulo, string $intro, array $filas, string $nota, string $url, string $boton): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $nombre = e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '');
        $cuerpo = self::encabezado($acento, '&#9200;', e($titulo), ($nombre !== '' ? 'Hola ' . $nombre . ', ' : '') . e($intro))
            . self::detalle((string)($filas['Mesa'] ?? 'Mesa de ayuda'), array_map(fn($v) => e((string)$v), array_diff_key(array_filter($filas, fn($v) => (string)$v !== ''), ['Mesa' => 1])))
            . ($nota !== ''
                ? '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $acento . ';background:#f7f8fa;color:#1d1d1f;font-size:14px;line-height:1.55;">' . e($nota) . '</div>'
                : '');
        $abs = preg_match('#^https://#i', $url) ? $url : self::urlPagina('mesa_ayuda.php');
        return self::enviar($miembro['email'], $asunto, self::plantilla($cuerpo, $abs, $abs !== '' ? $boton : ''));
    }

    /**
     * Despliegues (lib/deploys/Cronograma.php): a un correo o a un grupo (uae@…),
     * cuando empieza el despliegue de un proyecto, cuando ya está en el servidor
     * de pruebas o si se detuvo. $filas: [etiqueta => texto]; $lista: renglones
     * (las tareas que entraron).
     */
    public static function avisoDespliegue(string $para, string $asunto, string $titulo, string $intro, array $filas, array $lista, string $url, string $color, string $glifo): true|string|null
    {
        if (!self::listo() || !filter_var($para, FILTER_VALIDATE_EMAIL)) return null;
        $cuerpo = self::encabezado($color, $glifo, e($titulo), e($intro))
            . self::detalle((string)($filas['Proyecto'] ?? ''), array_map(fn($v) => e((string)$v), array_diff_key(array_filter($filas, fn($v) => (string)$v !== ''), ['Proyecto' => 1])));
        if ($lista) {
            $cuerpo .= '<div style="margin-top:16px;color:#1d1d1f;font-size:14px;font-weight:600;">Lo que entró</div><ul style="margin:8px 0 0;padding-left:18px;color:#1d1d1f;font-size:14px;line-height:1.6;">';
            foreach (array_slice($lista, 0, 20) as $l) $cuerpo .= '<li>' . e((string)$l) . '</li>';
            if (count($lista) > 20) $cuerpo .= '<li style="color:#6e6e73;">y ' . (count($lista) - 20) . ' más</li>';
            $cuerpo .= '</ul>';
        }
        $abs = $url !== '' ? (preg_match('#^https?://#i', $url) ? $url : self::urlPagina($url)) : '';
        return self::enviar($para, $asunto, self::plantilla($cuerpo, $abs, $abs !== '' ? 'Ver en el panel' : ''));
    }

    /**
     * Seguimiento de requerimientos (lib/requirements/ReqSeguimiento.php): a quien da
     * seguimiento, uno terminado o los que se pasaron de fecha. $bloques:
     * [[título, [etiqueta => texto], nota], …]. $url, página del panel.
     */
    public static function seguimientoRequerimientos(array $miembro, string $titulo, string $intro, array $bloques, string $url, string $color): true|string|null
    {
        if (!self::listo() || empty($miembro['email']) || !$bloques) {
            return null;
        }
        $nombre = e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '');
        $cuerpo = self::encabezado($color, '&#9679;', e($titulo), ($nombre !== '' ? 'Hola ' . $nombre . ', ' : '') . e($intro));
        foreach ($bloques as [$t, $filas, $nota]) {
            $cuerpo .= self::detalle((string)$t, array_map(fn($v) => e((string)$v), (array)$filas))
                . ((string)$nota !== '' ? '<div style="margin-top:10px;padding:10px 14px;border-left:3px solid ' . $color . ';background:#f7f8fa;color:#1d1d1f;font-size:13px;line-height:1.5;">'
                    . nl2br(e((string)$nota)) . '</div>' : '');
        }
        $abs = preg_match('#^https?://#i', $url) ? $url : self::urlPagina($url);
        return self::enviar($miembro['email'], $titulo, self::plantilla($cuerpo, $abs, $abs !== '' ? 'Abrir en el panel' : ''));
    }

    /** $nota: la observación que se escribió al asignarlo (HTML saneado, con formato), si hay. */
    public static function notificarRequerimiento(array $req, array $miembro, array $companeros = [], string $nota = ''): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $prioridades = Catalogo::prioridades();
        $inicio = RequerimientoRepo::fechaInicio($req);
        $fin    = RequerimientoRepo::fechaFin($req);

        $filas = [];
        if (!empty($req['solicitante']))  $filas['Lo pide']   = e($req['solicitante']);
        if (isset($prioridades[$req['prioridad'] ?? ''])) $filas['Prioridad'] = e($prioridades[$req['prioridad']][0]);
        if ($inicio !== '') $filas['Empieza'] = e($inicio);
        if ($fin !== '')    $filas['Entrega'] = e($fin);
        if ($companeros)    $filas['Contigo'] = e(implode(', ', $companeros));

        $cuerpo = self::encabezado($acento, '&#9679;', 'Te asignaron un requerimiento',
                    'Hola ' . e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '') . ', esto no pertenece a '
                    . 'ningún proyecto: llegó suelto y te lo asignaron.')
            . self::detalle($req['titulo'] ?? '', $filas, $req['detalle'] ?? '', true)
            . (($rico = $nota !== '' ? HtmlRico::paraCorreo($nota, $acento) : '') !== ''
                ? '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $acento . ';background:#f7f8fa;color:#1d1d1f;font-size:14px;line-height:1.55;">'
                  . '<b>Observaciones</b><br>' . $rico . '</div>'
                : '');

        $url = self::urlRequerimiento($req, $miembro);
        return self::enviar($miembro['email'], 'Requerimiento: ' . ($req['titulo'] ?? ''),
            self::plantilla($cuerpo, $url, $url !== '' ? 'Ver el requerimiento' : ''));
    }

    /**
     * Observación sobre un requerimiento suelto: la pregunta que alguien deja
     * escrita ("¿qué pasó con esto?") y que sale por correo a la otra parte.
     *
     * Lleva el plazo y el aviso de vencido en la cabecera de datos, que es el
     * motivo por el que casi siempre se escribe una.
     *
     * $responde, si viene, es la observación a la que esta contesta: el correo
     * cambia de cara —"te respondió"— y cita el texto de arriba, para que quien
     * lo abre sepa a qué le están contestando sin entrar al panel.
     */
    public static function observacionRequerimiento(
        array $req, array $autor, array $miembro, string $texto, ?array $responde = null
    ): true|string|null {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $vencido = RequerimientoRepo::vencido($req);
        $acento  = $vencido ? '#C66B2D' : (Config::all()['color_secundario'] ?? '#2B76F7');
        $nombre  = $autor['nombre'] ?? 'Alguien';
        $fin     = RequerimientoRepo::fechaFin($req);

        $filas = [];
        if (!empty($req['solicitante'])) $filas['Lo pide'] = e((string)$req['solicitante']);
        if ($fin !== '') {
            $filas['Entrega'] = e($fin) . ($vencido ? ' <b style="color:' . $acento . '">(vencido)</b>' : '');
        }
        $filas['Te escribe'] = e($nombre);

        // Con formato (viñetas, tablas) va con sus estilos de correo; el texto de antes, con sus saltos
        $recuadro = function (string $titulo, string $cuerpo, string $color, bool $html = false) {
            return '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $color . ';'
                 . 'background:#f7f8fa;color:#1d1d1f;font-size:14px;line-height:1.55;">'
                 . '<b>' . $titulo . '</b><br>' . ($html ? HtmlRico::paraCorreo($cuerpo, $color) : nl2br(e($cuerpo))) . '</div>';
        };

        $cuerpo = self::encabezado($acento, '&#128172;',
                    $responde ? 'Respuesta a tu observación' : 'Observación en un requerimiento',
                    'Hola ' . e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '') . ', <b>' . e($nombre) . '</b> '
                    . ($responde
                        ? 'respondió a la observación que dejaste.'
                        : 'dejó una observación sobre un requerimiento que tienes.'))
            . self::detalle($req['titulo'] ?? '', $filas, $req['detalle'] ?? '', true)
            // Lo que se responde va ARRIBA y apagado; la respuesta, debajo y
            // con el acento: se lee en el orden en que pasó.
            . ($responde ? $recuadro('Observación', (string)$responde['texto'], '#c9ced8', !empty($responde['html'])) : '')
            . $recuadro($responde ? 'Respuesta' : 'Observación', $texto, $acento, $texto !== strip_tags($texto));

        $url = self::urlRequerimiento($req, $miembro);
        return self::enviar($miembro['email'],
            ($responde ? 'Respuesta: ' : 'Observación: ') . ($req['titulo'] ?? ''),
            self::plantilla($cuerpo, $url, $url !== '' ? 'Ver el requerimiento y responder' : ''));
    }


    /**
     * Avisa de que un requerimiento suelto se TERMINÓ. Lo dispara el responsable
     * desde su bandeja; va a quien lo asignó ($para). Incluye la observación de
     * cómo lo dejó (rama, commits…).
     */
    public static function notificarRequerimientoHecho(array $req, array $quien, string $para, string $nota): true|string|null
    {
        if (!self::listo() || trim($para) === '') {
            return null;
        }
        $acento = '#2BB673';
        $nombre = $quien['nombre'] ?? 'Alguien';
        $filas  = ['Lo terminó' => e($nombre)];
        if (!empty($req['cerrado_en'])) $filas['Cuándo'] = e((string)$req['cerrado_en']);
        if (!empty($req['solicitante'])) $filas['Lo pedía'] = e((string)$req['solicitante']);

        $cuerpo = self::encabezado($acento, '&#10003;', 'Requerimiento terminado',
                    '<b>' . e($nombre) . '</b> marcó como terminado un requerimiento que asignaste.')
            . self::detalle($req['titulo'] ?? '', $filas, $req['detalle'] ?? '', true)
            . ($nota !== ''
                ? '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $acento . ';background:#f6fbf8;'
                  . 'color:#1d1d1f;font-size:14px;line-height:1.55;"><b>Cómo lo dejó</b><br>' . nl2br(e($nota)) . '</div>'
                : '');
        // Lo que adjuntó al terminarlo (capturas, archivos): los nombres; se abren en el requerimiento
        // (solo los de esta entrega, que pasa actions.php: si volvió a abrirse, lo de antes ya se avisó)
        $adj = array_values(array_filter((array)($req['_adj_entrega'] ?? []), fn($a) => is_array($a) && !empty($a['nombre'])));
        if ($adj) {
            $cuerpo .= '<div style="margin-top:12px;padding:12px 16px;border-radius:10px;background:#f4f6fb;color:#1d1d1f;font-size:14px;line-height:1.55;">'
                . '<b>Adjuntó ' . count($adj) . ' archivo' . (count($adj) === 1 ? '' : 's') . '</b><br>'
                . implode('<br>', array_map(fn($a) => '&#128206; ' . e((string)$a['nombre']), array_slice($adj, -10)))
                . '<br><span style="color:#6b7280;font-size:13px;">Los ves en el requerimiento.</span></div>';
        }

        $url = self::urlRequerimiento($req, $para);
        return self::enviar($para, 'Terminado: ' . ($req['titulo'] ?? ''), self::plantilla($cuerpo, $url, $url !== '' ? 'Ver el requerimiento' : ''));
    }

    /**
     * A quien tenía el requerimiento: se canceló y ya no hay que hacerlo, con el
     * porqué. Solo el nombre de quien lo canceló, sin su perfil.
     */
    public static function requerimientoCancelado(array $req, array $autor, array $miembro, string $motivo): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = '#6B7280';
        $nombre = $autor['nombre'] ?? 'Alguien';
        $filas  = ['Lo canceló' => e($nombre)];
        if (!empty($req['cancelado_en'])) $filas['Cuándo'] = e((string)$req['cancelado_en']);
        if (!empty($req['solicitante'])) $filas['Lo pedía'] = e((string)$req['solicitante']);

        $cuerpo = self::encabezado($acento, '&#10005;', 'Requerimiento cancelado',
                    '<b>' . e($nombre) . '</b> canceló un requerimiento que tenías asignado. Ya no hay que hacerlo.')
            . self::detalle($req['titulo'] ?? '', $filas, $req['detalle'] ?? '', true)
            . '<div style="margin-top:16px;padding:12px 16px;border-radius:10px;background:#f4f4f5;'
            . 'color:#1d1d1f;font-size:14px;line-height:1.55;"><b>Por qué se canceló</b><br>' . nl2br(e($motivo)) . '</div>';

        $url = self::urlRequerimiento($req, $miembro);
        return self::enviar($miembro['email'], 'Cancelado: ' . ($req['titulo'] ?? ''), self::plantilla($cuerpo, $url, $url !== '' ? 'Ver el requerimiento' : ''));
    }

    /**
     * Copia del requerimiento terminado al correo del administrador.
     *
     * Va con el mismo interruptor que los proyectos completados
     * (avisar_completado): es el mismo encargo — "avísame cuando algo se
     * termine" — y separarlo en dos casillas obligaría a marcar las dos.
     *
     * $yaAvisado evita el duplicado cuando quien lo pidió ES el administrador.
     */
    public static function avisarAdminRequerimientoHecho(
        array $req, array $quien, string $nota, string $yaAvisado = ''
    ): true|string|null {
        $destinos = self::listo() ? self::destinatariosAdmin($yaAvisado) : [];
        if (!$destinos) {
            return null;
        }
        $alguno = null;
        foreach ($destinos as $email) {
            $r = self::notificarRequerimientoHecho($req, $quien, $email, $nota);
            if ($r === true) $alguno = true;
            elseif ($alguno === null) $alguno = $r;
        }
        return $alguno;
    }

    /**
     * A quién avisar cuando algo se termina: todas las personas con acceso de
     * administrador, más la dirección suelta de Ajustes → Correo si la hay
     * (puede ser un buzón compartido que no es de nadie del equipo).
     *
     * Sin duplicados y saltándose $excluir, que es a quien ya se avisó por
     * otra vía — normalmente el propio administrador que pidió el trabajo.
     */
    public static function destinatariosAdmin(string $excluir = ''): array
    {
        $c = self::conf();
        $lista = [];

        // Los correos escritos A MANO en Ajustes → Correo SIEMPRE reciben (la
        // etiqueta lo promete): el "Correo del administrador" y la lista de
        // "Otros correos". No dependen de la casilla.
        $suelto = trim((string)($c['admin_email'] ?? ''));
        if ($suelto !== '') {
            $lista[] = $suelto;
        }
        foreach (preg_split('/[\s,;]+/', (string)($c['correos_aviso'] ?? '')) as $extra) {
            $extra = trim($extra);
            if ($extra !== '') $lista[] = $extra;
        }

        // La casilla "avisar_completado" añade, ADEMÁS, a todo el que tenga
        // acceso de administrador (aunque no esté en los campos de arriba).
        if (!empty($c['avisar_completado'])) {
            $lista = array_merge((new MiembroRepo())->correosAdmin(), $lista);
        }

        $fuera = strtolower(trim($excluir));
        $unicos = [];
        foreach ($lista as $email) {
            $k = strtolower(trim($email));
            if ($k === '' || $k === $fuera) continue;
            $unicos[$k] = $email;
        }
        return array_values($unicos);
    }

    /* ---------- Dependencias entre equipos ---------- */

    /**
     * Avisa a alguien del OTRO equipo de que una tarea nuestra pasó a depender
     * de la suya. Así se entera de que su trabajo bloquea a otro equipo aunque
     * no comparta tablero. $miembro es el destinatario (responsable de la
     * dependencia o su Scrum Master).
     */
    public static function notificarDependencia(
        array $tareaMia, array $proyectoMio, array $tareaDep, array $proyectoDep, array $miembro
    ): true|string|null {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $filas = [
            'Equipo que espera' => e($proyectoMio['nombre'] ?? ''),
            'Su tarea'          => e($tareaMia['titulo'] ?? ''),
        ];
        if (!empty($tareaDep['fecha_limite'])) $filas['Entrega tu tarea'] = e((string)$tareaDep['fecha_limite']);

        $cuerpo = self::encabezado($acento, '&#128279;', 'Otro equipo depende de tu tarea',
                    'Hola ' . e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '') . ', el equipo de <b>'
                    . e($proyectoMio['nombre'] ?? '') . '</b> registró que su tarea depende de la tuya. '
                    . 'Mientras no la termines, la de ellos queda en espera.')
            . self::detalle($tareaDep['titulo'] ?? '', $filas);

        return self::enviar($miembro['email'], 'Dependencia: tu tarea «' . ($tareaDep['titulo'] ?? '') . '» bloquea a otro equipo',
            self::plantilla($cuerpo, self::urlProyecto((int)$proyectoDep['id']), 'Ver mi tablero'));
    }

    /**
     * Recordatorio MANUAL: alguien que depende de una tarea de otro equipo le
     * pide avanzar. $quien lo envía, $para es el correo del responsable de la
     * dependencia, $nota es el mensaje ("necesito esto para avanzar…").
     */
    public static function recordatorioDependencia(
        array $tareaMia, array $proyectoMio, array $tareaDep, array $proyectoDep, array $quien, string $para, string $nota
    ): true|string|null {
        if (!self::listo() || trim($para) === '') {
            return null;
        }
        $acento = '#F59E0B';
        $filas = [
            'Te lo recuerda' => e($quien['nombre'] ?? 'Alguien'),
            'Su equipo'      => e($proyectoMio['nombre'] ?? ''),
            'Espera por'     => e($tareaDep['titulo'] ?? ''),
        ];
        if (!empty($tareaDep['fecha_limite'])) $filas['Entrega'] = e((string)$tareaDep['fecha_limite']);

        $cuerpo = self::encabezado($acento, '&#9200;', 'Recordatorio de una dependencia',
                    '<b>' . e($quien['nombre'] ?? 'Alguien') . '</b> está esperando tu tarea para avanzar con la suya («'
                    . e($tareaMia['titulo'] ?? '') . '», del equipo ' . e($proyectoMio['nombre'] ?? '') . ').')
            . self::detalle($tareaDep['titulo'] ?? '', $filas)
            . ($nota !== ''
                ? '<div style="margin-top:16px;padding:12px 16px;border-left:3px solid ' . $acento . ';background:#fffaf0;'
                  . 'color:#1d1d1f;font-size:14px;line-height:1.55;"><b>Mensaje</b><br>' . nl2br(e($nota)) . '</div>'
                : '');

        return self::enviar($para, 'Recordatorio: te esperan para «' . ($tareaDep['titulo'] ?? '') . '»',
            self::plantilla($cuerpo, self::urlProyecto((int)$proyectoDep['id']), 'Ver mi tablero'));
    }

    /**
     * Envía una observación a un destinatario elegido. Con el texto de la
     * observación y, si va sobre una tarea concreta, a cuál.
     */
    public static function notificarObservacion(
        array $obs, array $autor, array $proyecto, ?array $tareaRef, string $para
    ): true|string|null {
        if (!self::listo() || trim($para) === '') {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $filas = ['Proyecto' => e($proyecto['nombre'] ?? '')];
        if ($tareaRef) $filas['Sobre la tarea'] = e($tareaRef['titulo'] ?? '');
        else           $filas['Sobre'] = 'General de la entrega';

        $cuerpo = self::encabezado($acento, '&#128172;', 'Nueva observación',
                    '<b>' . e($autor['nombre'] ?? 'Alguien') . '</b> te dejó una observación en <b>'
                    . e($proyecto['nombre'] ?? '') . '</b>.')
            // El texto viene del editor enriquecido y se guarda como HTML ya
            // limpio: hay que decirle a detalle() que lo es. Sin el 'true' lo
            // escapaba, y en Gmail se leían las etiquetas: "<p>Hola</p>".
            . self::detalle($tareaRef['titulo'] ?? ($proyecto['nombre'] ?? ''), $filas, (string)($obs['texto'] ?? ''), true);

        return self::enviar($para, 'Observación en ' . ($proyecto['nombre'] ?? ''),
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver el proyecto'));
    }

    /* ---------- Registro público ---------- */

    /**
     * Avisa a un administrador de que alguien pidió acceso al panel.
     * No depende de los interruptores de "avisar_*": es un aviso de
     * seguridad, se rige por Ajustes → Registro.
     */
    public static function solicitudNueva(array $solicitud, string $paraEmail): true|string|null
    {
        if (!self::listo() || trim($paraEmail) === '') {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $filas = [
            'Correo'     => e($solicitud['email'] ?? ''),
            'Solicitado' => e($solicitud['creado'] ?? date('Y-m-d H:i')),
        ];

        $cuerpo = self::encabezado($acento, '&#9679;', 'Alguien pide acceso al panel',
                    '<b>' . e($solicitud['nombre'] ?? '') . '</b> pidió acceso con el correo de arriba '
                    . 'y espera tu aprobación. Hasta que la apruebes no ve nada del panel. Al aprobarla '
                    . 'eliges tú su equipo y su rol.')
            . self::detalle($solicitud['nombre'] ?? '', $filas);

        return self::enviar($paraEmail, 'Solicitud de acceso: ' . ($solicitud['nombre'] ?? ''),
            self::plantilla($cuerpo, self::urlPagina('equipo.php'), 'Revisar la solicitud'));
    }

    /** Avisa a la persona de que ya puede entrar. */
    public static function solicitudAprobada(array $miembro): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2BB673';
        // Puede llevar varios perfiles: se nombran todos, no solo el de más mando.
        $rol = MiembroRepo::accesosEnTexto($miembro);
        $cuerpo = self::encabezado($acento, '&#10003;', 'Tu acceso está aprobado',
                    'Hola ' . e(explode(' ', trim($miembro['nombre'] ?? ''))[0] ?: '') . ', ya puedes entrar al panel '
                    . 'con el botón «Continuar con Google», usando la misma cuenta con la que te registraste.')
            . self::detalle('Tu cuenta', [
                'Correo' => e($miembro['email']),
                'Equipo' => e(MiembroRepo::etiquetaEquipos($miembro)),
                'Rol'    => e($miembro['rol'] ?? ''),
                'Perfil' => e($rol),
            ])
            . '<div style="color:#86868b;font-size:13px;line-height:1.5;margin-top:14px;">'
            . 'Cuando entres, completa tu foto y tu usuario de Git en <b>Mi perfil</b>: con el usuario de Git '
            . 'tus commits aparecen en las métricas de cada proyecto.'
            . '</div>';
        return self::enviar($miembro['email'], 'Ya tienes acceso al panel',
            self::plantilla($cuerpo, self::urlPagina('login.php'), 'Entrar al panel'));
    }

    /** Avisa de que la solicitud no fue aceptada (con el motivo, si lo hay). */
    public static function solicitudRechazada(array $solicitud, string $motivo = ''): true|string|null
    {
        if (!self::listo() || empty($solicitud['email'])) {
            return null;
        }
        $cuerpo = self::encabezado('#86868b', '&#8212;', 'Tu solicitud no fue aprobada',
                    'Hola ' . e(explode(' ', trim($solicitud['nombre'] ?? ''))[0] ?: '') . ', por ahora no se te dio '
                    . 'acceso al panel. Si crees que es un error, responde a este correo.')
            . ($motivo !== '' ? self::detalle('Motivo', [], $motivo) : '');
        return self::enviar($solicitud['email'], 'Sobre tu solicitud de acceso', self::plantilla($cuerpo));
    }

    /** Invitación a una reunión de Zoom (a cada invitado). */
    /**
     * Código de 6 dígitos para cambiar la contraseña. Va por correo cuando el
     * WhatsApp está apagado o la persona no tiene un teléfono válido.
     */
    public static function codigoRecuperacion(array $miembro, string $codigo, int $minutos): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $nombre = explode(' ', trim((string)($miembro['nombre'] ?? '')))[0];
        $cuerpo = self::encabezado($acento, '&#128273;', 'Tu código para cambiar la contraseña',
                    'Hola ' . e($nombre) . ', escribe este código en la pantalla de entrada del panel.')
            . '<div style="font:700 34px/1.2 ui-monospace,Menlo,Consolas,monospace;letter-spacing:8px;text-align:center;'
            . 'margin:18px 0;color:#1d1d1f;">' . e($codigo) . '</div>'
            . '<div style="color:#86868b;font-size:13px;line-height:1.5;">Vence en ' . (int)$minutos . ' minutos. '
            . 'Si no lo pediste, ignora este correo: tu contraseña sigue igual.</div>';
        return self::enviarDirecto($miembro['email'], $codigo . ' es tu código para cambiar la contraseña', self::plantilla($cuerpo));
    }

    public static function notificarReunion(array $reunion, array $miembro, array $proyecto): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        // Una reunión general (agenda.php) no es de ningún proyecto
        $general = !empty($proyecto['general']);
        $filas = $general
            ? ['Tipo' => 'Reunión general', 'Cuándo' => e($reunion['inicio'] ?? '')]
            : ['Proyecto' => e($proyecto['nombre'] ?? ''), 'Cuándo' => e($reunion['inicio'] ?? '')];
        // Si se repite, la fecha suelta engaña: hay que decir los días y hasta cuándo.
        if (Reuniones::esRecurrente($reunion)) {
            $filas['Cuándo']  = e(Reuniones::etiqueta((array)$reunion['dias'])
                                  . ' a las ' . substr((string)$reunion['inicio'], 11, 5));
            $filas['Desde']   = e(substr((string)$reunion['inicio'], 0, 10));
            $filas['Se repite hasta'] = e((string)$reunion['hasta']);
        }
        if (!empty($reunion['duracion'])) $filas['Duración'] = (int)$reunion['duracion'] . ' min';
        if (!empty($reunion['password'])) $filas['Código'] = e($reunion['password']);
        $cuerpo = self::encabezado($acento, '&#9658;', 'Te invitaron a una reunión',
                    'Hola ' . e($miembro['nombre']) . ($general ? ', tienes una reunión general.' : ', tienes una reunión de ' . e($proyecto['nombre'] ?? '') . '.'))
            . self::detalle($reunion['topic'] ?? 'Reunión', $filas);
        return self::enviar($miembro['email'], 'Reunión: ' . ($reunion['topic'] ?? ''),
            self::plantilla($cuerpo, $reunion['join_url'] ?? '', 'Entrar a la reunión'));
    }

    /**
     * El recordatorio que alguien se puso en una nota de su pizarra (Mis notas o
     * la de una reunión): le llega a su hora (Pizarra::avisarRecordatorios).
     */
    public static function recordatorioNota(array $miembro, string $texto, string $donde, string $pagina): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento = Config::all()['color_secundario'] ?? '#2B76F7';
        $cuerpo = self::encabezado($acento, '&#9200;', 'Tu recordatorio',
                    'Hola ' . e(explode(' ', trim((string)($miembro['nombre'] ?? '')))[0]) . ', te pediste que te avisáramos ahora.')
            . self::detalle($texto, ['Dónde' => e($donde), 'Hora' => date('g:i a')]);
        return self::enviar($miembro['email'], 'Recordatorio: ' . mb_strimwidth($texto, 0, 60, '…'),
            self::plantilla($cuerpo, self::urlPagina($pagina), str_starts_with($pagina, 'notas.php') ? 'Abrir la nota' : 'Abrir la pizarra'));
    }

    /**
     * «Tu reunión empieza en 10 minutos»: el recordatorio que sale solo antes
     * de cada reunión (Reuniones::recordarProximas, desde cron_correo.php).
     * $inicio es la vez que toca (en las que se repiten, la de hoy).
     */
    public static function recordatorioReunion(array $reunion, array $miembro, array $proyecto, int $inicio): true|string|null
    {
        if (!self::listo() || empty($miembro['email'])) {
            return null;
        }
        $acento  = Config::all()['color_secundario'] ?? '#2B76F7';
        $faltan  = max(1, (int)ceil(($inicio - time()) / 60));
        $filas = [
            'Empieza'    => date('g:i a', $inicio) . ' (en ' . $faltan . ' min)',
            'Plataforma' => e(Reuniones::etiquetaPlataforma((string)($reunion['plataforma'] ?? 'zoom'))),
        ];
        // La general no es de ningún proyecto: lo dice así (y «Ver la reunión» lleva a la agenda)
        $filas = array_slice($filas, 0, 1, true) + (!empty($proyecto['general']) ? ['Tipo' => 'Reunión general'] : ['Proyecto' => e($proyecto['nombre'] ?? '')]) + array_slice($filas, 1, null, true);
        if (!empty($reunion['duracion'])) $filas['Duración'] = (int)$reunion['duracion'] . ' min';
        if (!empty($reunion['password'])) $filas['Código'] = e($reunion['password']);
        $cuerpo = self::encabezado($acento, '&#9200;', 'Tu reunión empieza en ' . $faltan . ' minutos',
                    'Hola ' . e(explode(' ', trim((string)($miembro['nombre'] ?? '')))[0]) . ', ya casi es hora de «'
                    . e($reunion['topic'] ?? 'la reunión') . '».')
            . self::detalle($reunion['topic'] ?? 'Reunión', $filas);
        $url = trim((string)($reunion['join_url'] ?? ''));
        return self::enviar($miembro['email'], 'En ' . $faltan . ' min: ' . ($reunion['topic'] ?? 'tu reunión'),
            self::plantilla($cuerpo, preg_match('#^https?://#i', $url) ? $url : (!empty($proyecto['general']) ? self::urlPagina('agenda.php') : self::urlProyecto((int)($proyecto['id'] ?? 0))),
                preg_match('#^https?://#i', $url) ? 'Entrar a la reunión' : 'Ver la reunión'));
    }

    /**
     * Revisión de Releases para alguien de fuera del equipo
     * (Releases::invitarExterno): cuándo, dónde o el enlace, quién invita y lo
     * que se va a revisar con la fecha en que debía terminar cada ítem. Sin
     * botón al panel, que no tiene cuenta: el de la reunión o el del calendario.
     * $tipo: 'invitacion', 'cambio' (otro día u hora) o 'cancelada'.
     * $filas: [['codigo', 'titulo', 'fin'], …].
     */
    public static function invitacionRevision(array $rev, array $ext, string $tipo, string $quien, array $filas): true|string|null
    {
        if (!self::listo() || empty($ext['email'])) {
            return null;
        }
        $acento  = Config::all()['color_secundario'] ?? '#2B76F7';
        $dias    = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $meses   = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        [$ini, $dur] = Releases::horario((string)($rev['hora'] ?? ''), (int)($rev['duracion'] ?? 90));
        $t       = strtotime($rev['fecha'] . ' ' . $ini);
        $hora    = trim((string)($rev['hora'] ?? '')) !== '' ? (string)$rev['hora'] : $ini;
        $cuando  = $dias[(int)date('w', $t)] . ' ' . (int)date('j', $t) . ' de ' . $meses[(int)date('n', $t) - 1] . ' de ' . date('Y', $t) . ' · ' . $hora;
        $virtual = ($rev['modalidad'] ?? '') === 'virtual';
        $url     = trim((string)($rev['join_url'] ?? ''));
        $donde   = $virtual
            ? 'Virtual · ' . (['zoom' => 'Zoom', 'meet' => 'Google Meet', 'enlace' => 'enlace de la reunión'][$rev['plataforma'] ?? ''] ?? 'reunión en línea')
            : 'Presencial' . (trim((string)($rev['lugar'] ?? '')) !== '' ? ' · ' . $rev['lugar'] : '');
        $equipo  = (string)$rev['equipo'];
        $datos   = ['Equipo' => e($equipo), 'Cuándo' => e($cuando), 'Dónde' => e($donde)];
        if (!empty($rev['duracion']) || preg_match('/[–-]/u', $hora)) $datos['Duración'] = $dur . ' min';
        if (trim((string)($rev['responsable'] ?? '')) !== '') $datos['La dirige'] = e($rev['responsable']);
        if ($quien !== '') $datos['Te invita'] = e($quien);
        // «Dr. Juan Pérez» → «Dr. Juan»: el título solo no saluda a nadie
        $partes  = preg_split('/\s+/u', trim((string)($ext['nombre'] ?? ''))) ?: [''];
        $nombre  = e(isset($partes[1]) && preg_match('/^(dr|dra|ing|lic|mg|msc|mgs|phd|sr|sra|srta|prof|abg|econ|arq)\.?$/iu', $partes[0]) ? $partes[0] . ' ' . $partes[1] : $partes[0]);
        [$glifo, $titulo, $sub] = match ($tipo) {
            'cambio'    => ['&#8635;', 'La revisión cambió de fecha', 'la revisión del equipo ' . e($equipo) . ' ahora es el <b>' . e($cuando) . '</b>.'],
            'cancelada' => ['&#10005;', 'Se canceló la revisión', 'la revisión del equipo ' . e($equipo) . ' del ' . e($cuando) . ' se canceló. No hace falta que hagas nada.'],
            default     => ['&#9679;', 'Te invitaron a una revisión', ($quien !== '' ? e($quien) . ' te invitó' : 'Te invitaron') . ' a la revisión del equipo ' . e($equipo) . '.'],
        };
        $cuerpo = self::encabezado($tipo === 'cancelada' ? '#86868b' : $acento, $glifo, $titulo, ($nombre !== '' ? 'Hola ' . $nombre . ', ' : '') . $sub)
            . self::detalle(trim((string)($rev['titulo'] ?? '')) !== '' ? (string)$rev['titulo'] : 'Revisión ' . $equipo, $datos);
        if (trim((string)($ext['nota'] ?? '')) !== '' && $tipo === 'invitacion') {
            $cuerpo .= '<div style="margin-top:14px;padding:12px 16px;border-radius:12px;background:#f5f5f7;color:#1d1d1f;font-size:14px;line-height:1.5;">' . nl2br(e((string)$ext['nota'])) . '</div>';
        }
        // Lo que se va a revisar y para cuándo debía estar cada cosa
        if ($filas && $tipo !== 'cancelada') {
            $lineas = '';
            foreach (array_slice($filas, 0, 25) as $f) {
                $fin = $f['fin'] !== '' ? date('d/m/Y', strtotime($f['fin'])) : '—';
                $lineas .= '<tr><td style="padding:7px 10px 7px 0;border-top:1px solid #e5e5ea;color:#1d1d1f;font-size:12px;font-weight:700;white-space:nowrap;vertical-align:top;font-family:ui-monospace,Menlo,monospace;">' . e($f['codigo']) . '</td>'
                    . '<td style="padding:7px 10px 7px 0;border-top:1px solid #e5e5ea;color:#1d1d1f;font-size:13px;line-height:1.4;vertical-align:top;">' . e($f['titulo']) . '</td>'
                    . '<td style="padding:7px 0;border-top:1px solid #e5e5ea;color:#6e6e73;font-size:12px;white-space:nowrap;text-align:right;vertical-align:top;">' . $fin . '</td></tr>';
            }
            $cuerpo .= '<div style="margin-top:18px;color:#1d1d1f;font-size:15px;font-weight:600;">Qué se va a revisar (' . count($filas) . ')</div>'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:8px;">'
                . '<tr><td style="padding:0 0 6px;color:#86868b;font-size:11px;">Código</td><td style="padding:0 0 6px;color:#86868b;font-size:11px;">Historia</td><td style="padding:0 0 6px;color:#86868b;font-size:11px;text-align:right;">Debía terminar</td></tr>'
                . $lineas . '</table>';
        }
        // Para guardarla en el calendario (Google Calendar; con la reunión, también su enlace)
        $cal = '';
        if ($tipo !== 'cancelada') {
            $cal = 'https://calendar.google.com/calendar/render?' . http_build_query([
                'action' => 'TEMPLATE', 'text' => 'Revisión ' . $equipo . (trim((string)($rev['titulo'] ?? '')) !== '' ? ' · ' . mb_strimwidth((string)$rev['titulo'], 0, 80, '…') : ''),
                'dates' => date('Ymd\THis', $t) . '/' . date('Ymd\THis', $t + $dur * 60), 'ctz' => date_default_timezone_get(),
                'details' => ($url !== '' ? 'Enlace: ' . $url . "\n" : '') . 'Equipo ' . $equipo, 'location' => $virtual ? $url : (string)($rev['lugar'] ?? ''),
            ]);
            if ($virtual && $url !== '') {
                $cuerpo .= '<div style="margin-top:16px;font-size:13px;"><a href="' . e($cal) . '" style="color:' . $acento . ';text-decoration:none;font-weight:600;">Agregar a mi calendario</a></div>';
            }
        }
        $asunto = ['cambio' => 'Cambio de fecha', 'cancelada' => 'Cancelada'][$tipo] ?? 'Invitación';
        $asunto .= ': Revisión ' . $equipo . ' · ' . date('d/m', $t) . ' ' . $ini;
        [$btn, $txt] = $virtual && $url !== '' && $tipo !== 'cancelada' ? [$url, 'Entrar a la reunión'] : [$cal, $cal !== '' ? 'Agregar a mi calendario' : ''];
        return self::enviar((string)$ext['email'], $asunto, self::plantilla($cuerpo, $btn, $txt));
    }

    /**
     * Propuesta de intercambio de tareas (a quien la recibe).
     * $de y $para son miembros; $tareaDe es la del proponente.
     */
    public static function notificarIntercambio(array $intercambio, array $de, array $para, array $tareaDe, array $tareaPara, array $proyecto): true|string|null
    {
        $c = self::conf();
        if (!self::listo() || empty($c['avisar_intercambio']) || empty($para['email'])) {
            return null;
        }
        $motivo = Catalogo::MOTIVOS_INTERCAMBIO[$intercambio['motivo']][0]
            ?? ($intercambio['motivo'] ?? '');
        $cuerpo = self::encabezado('#ff9500', '&#8646;', 'Te proponen un intercambio',
                    e($de['nombre']) . ' quiere intercambiar tareas contigo en ' . e($proyecto['nombre']) . '.')
            . self::detalle('Qué se intercambia', [
                'Pasarías a llevar' => e($tareaDe['titulo']),
                'Y ' . e(explode(' ', $de['nombre'])[0]) . ' tomaría' => e($tareaPara['titulo']),
                'Motivo'            => e($motivo),
            ], $intercambio['nota'] ?? '')
            . '<div style="color:#6e6e73;font-size:14px;line-height:1.5;margin-top:16px;">'
            . 'Nada cambia hasta que lo aceptes desde el panel.</div>';
        return self::enviar($para['email'], $de['nombre'] . ' quiere intercambiar tareas contigo',
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver la propuesta'));
    }

    /** Respuesta a la propuesta (a quien la hizo). */
    public static function notificarRespuestaIntercambio(array $intercambio, array $quienResponde, array $destino, array $proyecto, bool $aceptado): true|string|null
    {
        $c = self::conf();
        if (!self::listo() || empty($c['avisar_intercambio']) || empty($destino['email'])) {
            return null;
        }
        $cuerpo = $aceptado
            ? self::encabezado('#34c759', '&#10003;', 'Intercambio aceptado',
                e($quienResponde['nombre']) . ' aceptó el intercambio. Las tareas ya cambiaron de responsable.')
            : self::encabezado('#ff3b30', '&#10005;', 'Intercambio rechazado',
                e($quienResponde['nombre']) . ' no pudo aceptar el intercambio. Todo sigue como estaba.');
        $cuerpo .= self::detalle($proyecto['nombre'], [
            'Estado' => $aceptado ? '<span style="color:#34c759;">Aceptado</span>' : '<span style="color:#ff3b30;">Rechazado</span>',
        ], $intercambio['respuesta'] ?? '');
        return self::enviar($destino['email'],
            ($aceptado ? 'Aceptado' : 'Rechazado') . ': tu intercambio en ' . $proyecto['nombre'],
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver el proyecto'));
    }

    /** Recordatorio de una tarea próxima a vencer (al asignado). */
    public static function recordatorioTarea(array $tarea, array $miembro, array $proyecto, int $dias): true|string|null
    {
        $c = self::conf();
        if (!self::listo() || empty($c['avisar_recordatorio']) || empty($miembro['email'])) {
            return null;
        }
        $cuando = $dias <= 0 ? 'vence hoy' : ('vence en ' . $dias . ' día' . ($dias === 1 ? '' : 's'));
        $cuerpo = self::encabezado('#ff9500', '!', 'Tarea por vencer',
                    'Hola ' . e($miembro['nombre']) . ', tu tarea ' . $cuando . '.')
            . self::detalle($tarea['titulo'], self::filasTarea($tarea, $proyecto), $tarea['descripcion'] ?? '', true);
        return self::enviar($miembro['email'], 'Recordatorio: ' . $tarea['titulo'],
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver la tarea'));
    }

    /**
     * Parte diario al administrador: quien lleva requerimientos sueltos
     * pasados de fecha.
     *
     * Va agrupado POR PERSONA y no un correo por requerimiento: lo que se
     * quiere saber de un vistazo es a quien hay que preguntarle, y con quince
     * atrasados quince correos no los lee nadie.
     *
     * $porPersona: [ ['nombre' => …, 'items' => [ ['titulo','fin','dias'], … ] ], … ]
     */
    public static function atrasosRequerimientos(array $porPersona, string $para): true|string|null
    {
        if (!self::listo() || trim($para) === '' || !$porPersona) {
            return null;
        }
        $acento = '#C66B2D';
        $total  = array_sum(array_map(fn($p) => count($p['items']), $porPersona));

        $bloques = '';
        foreach ($porPersona as $p) {
            $filas = '';
            foreach ($p['items'] as $it) {
                $urlIt = !empty($it['id']) ? self::urlPagina('requerimientos.php?ver=' . (int)$it['id']) : '';
                $filas .= '<tr>'
                    . '<td style="padding:5px 10px 5px 0;font-size:14px;color:#1d1d1f;">'
                    . ($urlIt !== '' ? '<a href="' . e($urlIt) . '" style="color:#1d1d1f;text-decoration:underline;">' . e($it['titulo']) . '</a>' : e($it['titulo'])) . '</td>'
                    . '<td style="padding:5px 0;font-size:13px;color:' . $acento . ';white-space:nowrap;">'
                    . e($it['fin']) . ' · ' . (int)$it['dias'] . ' día' . ((int)$it['dias'] === 1 ? '' : 's')
                    . '</td></tr>';
            }
            $bloques .= '<div style="margin-top:14px;padding:12px 16px;border-left:3px solid ' . $acento . ';'
                . 'background:#f7f8fa;">'
                . '<b style="font-size:14px;color:#1d1d1f;">' . e($p['nombre']) . '</b>'
                . ' <span style="font-size:13px;color:#6b7280;">— ' . count($p['items'])
                . ' atrasado' . (count($p['items']) === 1 ? '' : 's') . '</span>'
                . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" '
                . 'style="width:100%;margin-top:6px;">' . $filas . '</table></div>';
        }

        $cuerpo = self::encabezado($acento, '!', 'Requerimientos pasados de fecha',
                    'Hay <b>' . $total . '</b> requerimiento' . ($total === 1 ? '' : 's')
                    . ' suelto' . ($total === 1 ? '' : 's') . ' con la entrega vencida, repartido'
                    . ($total === 1 ? '' : 's') . ' entre <b>' . count($porPersona) . '</b> persona'
                    . (count($porPersona) === 1 ? '' : 's') . '.')
            . $bloques;

        $url = self::urlPagina('requerimientos.php?sit=tarde');
        return self::enviar($para, 'Atrasados: ' . $total . ' requerimiento' . ($total === 1 ? '' : 's'),
            self::plantilla($cuerpo, $url, $url !== '' ? 'Ver los pasados de fecha' : ''));
    }

    /**
     * Una tarea acaba de darse por terminada: se avisa a quien LLEVA el
     * proyecto (su Scrum Master y su Product Owner) para que lo sepan en el
     * momento y no al revisar el tablero.
     *
     * $quien es la persona que la terminó, o null si la cerró un commit.
     */
    public static function notificarTareaTerminada(array $tarea, array $proyecto, ?array $quien, array $destino, string $rol): true|string|null
    {
        if (!self::listo() || empty($destino['email'])) {
            return null;
        }
        $autor  = $quien ? trim($quien['nombre'] ?? '') : '';
        $hizo   = $autor !== '' ? e($autor) : 'Un commit';
        $filas  = self::filasTarea($tarea, $proyecto);
        $filas['Terminada'] = e(date('Y-m-d H:i'));
        if ($autor !== '') $filas['La cerró'] = e($autor);

        $cuerpo = self::encabezado('#34c759', '&#10003;', 'Tarea terminada',
                    'Hola ' . e(explode(' ', trim($destino['nombre'] ?? ''))[0] ?: '') . ', te avisamos como '
                    . e($rol) . ' de ' . e($proyecto['nombre']) . ': ' . $hizo . ' dio por terminada una tarea.')
            . self::detalle($tarea['titulo'] ?? '', $filas, $tarea['descripcion'] ?? '', true);

        return self::enviar($destino['email'], 'Terminada: ' . ($tarea['titulo'] ?? ''),
            self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver el tablero'));
    }

    /** Aviso de proyecto/fase concluida — SOLO al correo del administrador. */
    public static function notificarProyectoCompleto(array $proyecto, int $total): true|string|null
    {
        $destinos = self::listo() ? self::destinatariosAdmin() : [];
        if (!$destinos) {
            return null;
        }
        $cuerpo = self::encabezado('#34c759', '&#10003;', 'Proyecto completado',
                    'Todas las tareas de ' . e($proyecto['nombre']) . ' ya se entregaron.')
            . self::detalle($proyecto['nombre'], [
                'Estado'  => '<span style="color:#34c759;">Completado</span>',
                'Tareas'  => $total . ' de ' . $total,
            ]);
        $html = self::plantilla($cuerpo, self::urlProyecto((int)$proyecto['id']), 'Ver el proyecto');
        $alguno = null;
        foreach ($destinos as $email) {
            $r = self::enviar($email, $proyecto['nombre'] . ' — proyecto completado', $html);
            if ($r === true) $alguno = true;
            elseif ($alguno === null) $alguno = $r;
        }
        return $alguno;
    }

    /**
     * Pedido entre equipos. $evento: nuevo (a quien lo recibe), respuesta (al
     * otro lado), hecho o rechazar (a quien lo pidió). $de es quien lo provoca.
     */
    public static function notificarPedido(array $pedido, array $de, array $destino, string $evento, string $nota = ''): true|string|null
    {
        if (!self::listo() || empty($destino['email'])) {
            return null;
        }
        $acento  = Config::all()['color_secundario'] ?? '#2B76F7';
        $equipos = Catalogo::equipos();
        $titulo  = (string)($pedido['titulo'] ?? 'Pedido');
        [$cab, $sub, $asunto, $color] = match ($evento) {
            'respuesta' => ['Respondieron un pedido', e($de['nombre'] ?? '') . ' escribió en «' . e($titulo) . '».', 'Respuesta en el pedido: ' . $titulo, $acento],
            'hecho'     => ['Tu pedido está hecho', e($de['nombre'] ?? '') . ' lo marcó como terminado.', 'Pedido hecho: ' . $titulo, '#34c759'],
            'rechazar'  => ['Rechazaron tu pedido', e($de['nombre'] ?? '') . ' no puede atenderlo.', 'Pedido rechazado: ' . $titulo, '#ff3b30'],
            default     => ['Te hicieron un pedido', 'Hola ' . e($destino['nombre'] ?? '') . ', ' . e($de['nombre'] ?? '') . ' le pide algo a '
                            . e($equipos[$pedido['para_equipo'] ?? ''][0] ?? 'tu equipo') . '.', 'Pedido de ' . ($de['nombre'] ?? '') . ': ' . $titulo, $acento],
        };
        $filas = [
            'De'   => e(($de['nombre'] ?? '') . ' · ' . ($equipos[$pedido['de_equipo'] ?? ''][0] ?? '')),
            'Para' => e($equipos[$pedido['para_equipo'] ?? ''][0] ?? ''),
        ];
        if (!empty($pedido['fecha_limite'])) $filas['Para cuándo'] = e((string)$pedido['fecha_limite']);
        $texto = $evento === 'nuevo' ? (string)($pedido['detalle'] ?? '') : $nota;
        $cuerpo = self::encabezado($color, '&#9993;', $cab, $sub) . self::detalle($titulo, $filas, mb_substr($texto, 0, 600));
        return self::enviar($destino['email'], $asunto,
            self::plantilla($cuerpo, self::urlPagina('pedidos.php#p-' . (int)($pedido['id'] ?? 0)), 'Ver el pedido'));
    }
}
