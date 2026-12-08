<?php
/**
 * Recursos de diseño (diseno.php): la biblioteca del equipo de Diseño.
 *
 *   · Lo administran los de Diseñadores (UX/UI) y el administrador: suben cada
 *     material (presentaciones, formatos, fondos, banners, logos, videos…) con
 *     sus archivos, sus enlaces (Figma, Canva, Drive, YouTube) y las
 *     instrucciones de cómo usarlo.
 *   · Lo ve y lo descarga todo el equipo; el supervisor (cliente) no entra.
 *   · Los archivos viven en data/diseno/ (la carpeta data no se sirve por la
 *     web) y salen solo por diseno_archivo.php, con la sesión iniciada.
 *   · Los enlaces de YouTube o Drive se ven dentro del panel con el mismo
 *     reproductor de Tutoriales (lib/help/Tutoriales.php).
 *
 * Se carga con is_file (no desde bootstrap): si falta, el resto sigue igual.
 */
final class Diseno
{
    /** El equipo que lo administra (además del administrador). */
    public const EQUIPO = 'disenadores';

    /** Hasta cuánto pesa cada archivo (el servidor acepta 512 MB por envío). */
    public const MAX_MB = 250;

    /** clave => [nombre, ícono del DS, tono] */
    public const CATEGORIAS = [
        'presentaciones' => ['Presentaciones',         'reportes',      'naranja'],
        'formatos'       => ['Formatos y plantillas',  'documento',     'azul'],
        'fondos'         => ['Fondos',                 'computadora',   'cian'],
        'banners'        => ['Banners y redes',        'bandera',       'amarillo'],
        'marca'          => ['Logos y marca',          'insignia',      'verde'],
        'videos'         => ['Videos',                 'video',         'rojo'],
        'graficos'       => ['Íconos e ilustraciones', 'design-system', 'petroleo'],
        'tipografias'    => ['Tipografías',            'letra',         'azul'],
        'guias'          => ['Guías y manuales',       'leccion',       'verde'],
        'otros'          => ['Otros',                  'carpeta',       'petroleo'],
    ];

    /** Los archivos que se aceptan: extensión => [grupo, nombre, tipo MIME con el que se sirve]. */
    public const TIPOS = [
        'jpg'  => ['imagen', 'JPG', 'image/jpeg'],      'jpeg' => ['imagen', 'JPG', 'image/jpeg'],
        'png'  => ['imagen', 'PNG', 'image/png'],       'webp' => ['imagen', 'WebP', 'image/webp'],
        'gif'  => ['imagen', 'GIF', 'image/gif'],       'svg'  => ['imagen', 'SVG', 'image/svg+xml'],
        'pdf'  => ['pdf', 'PDF', 'application/pdf'],
        'ppt'  => ['presentacion', 'PowerPoint', 'application/vnd.ms-powerpoint'],
        'pptx' => ['presentacion', 'PowerPoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'ppsx' => ['presentacion', 'PowerPoint', 'application/vnd.openxmlformats-officedocument.presentationml.slideshow'],
        'key'  => ['presentacion', 'Keynote', 'application/octet-stream'],
        'odp'  => ['presentacion', 'Presentación', 'application/vnd.oasis.opendocument.presentation'],
        'doc'  => ['documento', 'Word', 'application/msword'],
        'docx' => ['documento', 'Word', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'odt'  => ['documento', 'Documento', 'application/vnd.oasis.opendocument.text'],
        'txt'  => ['documento', 'Texto', 'text/plain'],
        'xls'  => ['hoja', 'Excel', 'application/vnd.ms-excel'],
        'xlsx' => ['hoja', 'Excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'csv'  => ['hoja', 'CSV', 'text/csv'],
        'psd'  => ['diseno', 'Photoshop', 'image/vnd.adobe.photoshop'],
        'ai'   => ['diseno', 'Illustrator', 'application/postscript'],
        'eps'  => ['diseno', 'EPS', 'application/postscript'],
        'indd' => ['diseno', 'InDesign', 'application/octet-stream'],
        'fig'  => ['diseno', 'Figma', 'application/octet-stream'],
        'sketch' => ['diseno', 'Sketch', 'application/octet-stream'],
        'xd'   => ['diseno', 'Adobe XD', 'application/octet-stream'],
        'mp4'  => ['video', 'MP4', 'video/mp4'],        'm4v'  => ['video', 'MP4', 'video/mp4'],
        'mov'  => ['video', 'MOV', 'video/quicktime'],  'webm' => ['video', 'WebM', 'video/webm'],
        'mp3'  => ['audio', 'MP3', 'audio/mpeg'],       'wav'  => ['audio', 'WAV', 'audio/wav'],
        'm4a'  => ['audio', 'M4A', 'audio/mp4'],
        'ttf'  => ['fuente', 'TTF', 'font/ttf'],        'otf'  => ['fuente', 'OTF', 'font/otf'],
        'woff' => ['fuente', 'WOFF', 'font/woff'],      'woff2' => ['fuente', 'WOFF2', 'font/woff2'],
        'zip'  => ['comprimido', 'ZIP', 'application/zip'],
        'rar'  => ['comprimido', 'RAR', 'application/vnd.rar'],
        '7z'   => ['comprimido', '7Z', 'application/x-7z-compressed'],
    ];

    /** El tono de cada grupo de archivos (la baldosa con la extensión). */
    public const TONO_GRUPO = [
        'imagen' => 'cian', 'pdf' => 'rojo', 'presentacion' => 'naranja', 'documento' => 'azul', 'hoja' => 'verde',
        'diseno' => 'petroleo', 'video' => 'rojo', 'audio' => 'amarillo', 'fuente' => 'petroleo', 'comprimido' => 'amarillo',
    ];

    /** Lo que el navegador puede mostrar sin descargarlo (vista previa). */
    private const EN_LINEA = ['imagen', 'pdf', 'video', 'audio'];

    private static function repo(): JsonStore
    {
        return new JsonStore('diseno');
    }

    /* ---------------- Permisos ---------------- */

    /** Todo el equipo; el supervisor (cliente) no. */
    public static function puedeVer(): bool
    {
        return Auth::usuario() !== null && !Auth::esSupervisor();
    }

    /** Los de Diseñadores y el administrador. */
    public static function puedeAdministrar(): bool
    {
        $yo = Auth::usuario();
        if (!$yo || Auth::esSupervisor()) return false;
        return Auth::esAdmin() || MiembroRepo::enEquipo($yo, self::EQUIPO);
    }

    /* ---------------- Lectura ---------------- */

    /** Todos: los destacados primero y luego lo último que se cambió. */
    public static function todos(): array
    {
        $l = self::repo()->all();
        usort($l, fn($a, $b) => [(int)!empty($b['destacado']), (string)($b['actualizado'] ?? $b['creado'] ?? '')]
                              <=> [(int)!empty($a['destacado']), (string)($a['actualizado'] ?? $a['creado'] ?? '')]);
        return $l;
    }

    public static function buscar(int $id): ?array
    {
        return $id > 0 ? self::repo()->find($id) : null;
    }

    /** [clave, nombre, ícono, tono] */
    public static function categoria(array $r): array
    {
        $k = isset(self::CATEGORIAS[$r['categoria'] ?? '']) ? (string)$r['categoria'] : 'otros';
        return [$k, ...self::CATEGORIAS[$k]];
    }

    public static function proyectosDe(array $r): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array)($r['proyectos'] ?? [])), fn($n) => $n > 0)));
    }

    /** Los archivos, cada uno con su grupo, su nombre de tipo y si se puede ver en el navegador. */
    public static function archivosDe(array $r): array
    {
        $out = [];
        foreach ((array)($r['archivos'] ?? []) as $a) {
            if (!is_array($a) || empty($a['k']) || empty($a['ruta'])) continue;
            $ext = strtolower((string)($a['ext'] ?? ''));
            [$grupo, $tipo] = self::TIPOS[$ext] ?? ['otro', strtoupper($ext)];
            $out[] = $a + ['grupo' => $grupo, 'tipo' => $tipo, 'en_linea' => in_array($grupo, self::EN_LINEA, true)];
        }
        return $out;
    }

    /**
     * Los enlaces. Los de YouTube o Drive que son un video llevan 'video'
     * (lo que pide el reproductor de Tutoriales); los demás, su clase (figma,
     * canva, drive, web) para el texto del botón.
     */
    public static function enlacesDe(array $r): array
    {
        $out = [];
        foreach ((array)($r['enlaces'] ?? []) as $l) {
            $url = trim((string)($l['url'] ?? ''));
            if ($url === '') continue;
            $host = strtolower((string)preg_replace('/^www\./', '', (string)parse_url($url, PHP_URL_HOST)));
            $clase = match (true) {
                str_ends_with($host, 'figma.com')                   => 'figma',
                str_ends_with($host, 'canva.com')                   => 'canva',
                in_array($host, ['youtube.com', 'youtu.be', 'm.youtube.com'], true) => 'youtube',
                in_array($host, ['drive.google.com', 'docs.google.com'], true)      => 'drive',
                default                                             => 'web',
            };
            $video = null;
            if (in_array($clase, ['youtube', 'drive'], true) && self::tutoriales()) {
                $an = Tutoriales::analizarEnlace($url);
                // Un enlace de Drive puede ser un PDF o una carpeta: solo se reproduce si el material es de videos o es YouTube
                if (empty($an['error']) && ($an['proveedor'] === 'youtube' || ($l['video'] ?? false))) {
                    $video = ['proveedor' => $an['proveedor'], 'video_id' => $an['id'], 'titulo' => (string)($l['texto'] ?? '')];
                }
            }
            $out[] = ['texto' => trim((string)($l['texto'] ?? '')), 'url' => $url, 'clase' => $clase, 'host' => $host, 'video' => $video];
        }
        return $out;
    }

    private static function tutoriales(): bool
    {
        if (!class_exists('Tutoriales') && is_file(__DIR__ . '/../help/Tutoriales.php')) require_once __DIR__ . '/../help/Tutoriales.php';
        return class_exists('Tutoriales');
    }

    /** Los atributos que abren el reproductor de Tutoriales (assets/ds.js). */
    public static function datosVideo(array $v, string $titulo): string
    {
        return self::tutoriales() ? Tutoriales::datos($v + ['titulo' => $titulo !== '' ? $titulo : 'Video']) : '';
    }

    public static function miniaturaVideo(array $v): string
    {
        return self::tutoriales() ? Tutoriales::miniatura($v) : '';
    }

    /** La dirección de un archivo (con $descargar, se baja; si no, se ve en el navegador). */
    public static function urlArchivo(array $r, array $a, bool $descargar = false): string
    {
        return 'diseno_archivo.php?r=' . (int)$r['id'] . '&a=' . rawurlencode((string)$a['k']) . ($descargar ? '&dl=1' : '');
    }

    /** La imagen de la tarjeta: la portada, la primera imagen o la miniatura del primer video; '' si no hay. */
    public static function portada(array $r): string
    {
        if (!empty($r['portada']['k'])) return self::urlArchivo($r, $r['portada']);
        foreach (self::archivosDe($r) as $a) if ($a['grupo'] === 'imagen') return self::urlArchivo($r, $a);
        foreach (self::enlacesDe($r) as $l) if ($l['video']) return self::miniaturaVideo($l['video']);
        return '';
    }

    /** «12,4 MB» */
    public static function peso(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return number_format($bytes / 1024, 0, ',', '.') . ' KB';
        if ($bytes < 1073741824) return number_format($bytes / 1048576, $bytes < 10485760 ? 1 : 0, ',', '.') . ' MB';
        return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
    }

    /* ---------------- Archivos en disco ---------------- */

    /** data/diseno, con su candado por si alguien cambiara el de data/. */
    public static function carpeta(): string
    {
        $dir = __DIR__ . '/../../data/diseno';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "# Los archivos de Diseño salen solo por diseno_archivo.php (con sesión)\n"
                . "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        return $dir;
    }

    /** Ruta en disco de un archivo guardado ('' si el nombre no es de los nuestros). */
    public static function rutaDisco(array $a): string
    {
        $ruta = (string)($a['ruta'] ?? '');
        return preg_match('/^[a-f0-9]{24}\.[a-z0-9]{1,6}$/', $ruta) ? self::carpeta() . '/' . $ruta : '';
    }

    /**
     * Guarda los archivos de un input múltiple. Devuelve la lista para el
     * registro; lo que no se pudo (tipo no admitido, muy pesado, error al
     * subir) sale en $rechazados con el motivo.
     */
    public static function guardarArchivos(string $campo, array &$rechazados = [], bool $soloImagen = false): array
    {
        $out = [];
        if (empty($_FILES[$campo]) || empty($_FILES[$campo]['name'])) return $out;
        $f = $_FILES[$campo];
        $nombres = is_array($f['name']) ? $f['name'] : [$f['name']];
        $max = self::MAX_MB * 1048576;
        foreach ($nombres as $i => $original) {
            $original = (string)$original;
            $error = (int)(is_array($f['error']) ? $f['error'][$i] : $f['error']);
            $tmp   = (string)(is_array($f['tmp_name']) ? $f['tmp_name'][$i] : $f['tmp_name']);
            $tam   = (int)(is_array($f['size']) ? $f['size'][$i] : $f['size']);
            if ($error === UPLOAD_ERR_NO_FILE || $original === '') continue;
            $nom = mb_substr(basename(str_replace('\\', '/', $original)), 0, 120);
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $tam > $max) { $rechazados[] = $nom . ' (pesa más de ' . self::MAX_MB . ' MB)'; continue; }
            if ($error !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) { $rechazados[] = $nom . ' (no terminó de subir)'; continue; }
            $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
            if (!isset(self::TIPOS[$ext]) || ($soloImagen && self::TIPOS[$ext][0] !== 'imagen')) {
                $rechazados[] = $nom . ($soloImagen ? ' (la portada tiene que ser una imagen)' : ' (ese tipo de archivo no se admite)');
                continue;
            }
            // Una imagen que no es imagen (salvo SVG, que es texto) no entra
            if (self::TIPOS[$ext][0] === 'imagen' && $ext !== 'svg' && !@getimagesize($tmp)) { $rechazados[] = $nom . ' (no es una imagen válida)'; continue; }
            $ruta = bin2hex(random_bytes(12)) . '.' . $ext;
            if (!move_uploaded_file($tmp, self::carpeta() . '/' . $ruta)) { $rechazados[] = $nom . ' (no se pudo guardar)'; continue; }
            @chmod(self::carpeta() . '/' . $ruta, 0644);
            $out[] = ['k' => bin2hex(random_bytes(5)), 'ruta' => $ruta, 'nombre' => $nom, 'ext' => $ext, 'tam' => $tam, 'subido' => date('Y-m-d H:i')];
        }
        return $out;
    }

    public static function borrarArchivos(array $lista): void
    {
        foreach ($lista as $a) {
            $p = is_array($a) ? self::rutaDisco($a) : '';
            if ($p !== '' && is_file($p)) @unlink($p);
        }
    }

    /* ---------------- Escritura ---------------- */

    /** Los enlaces que llegan del formulario: texto + URL (solo http y https). */
    private static function enlacesEntrada(array $post, array &$malos): array
    {
        $textos = (array)($post['enlace_texto'] ?? []);
        $out = [];
        foreach ((array)($post['enlace_url'] ?? []) as $i => $url) {
            $url = trim((string)$url);
            $texto = mb_substr(trim((string)($textos[$i] ?? '')), 0, 80);
            if ($url === '') continue;
            if (!preg_match('~^https?://~i', $url)) $url = 'https://' . $url;
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) { $malos[] = $url; continue; }
            $out[] = ['texto' => $texto, 'url' => mb_substr($url, 0, 1000)];
            if (count($out) >= 20) break;
        }
        return $out;
    }

    /**
     * Crea o edita un material con lo del formulario y los archivos subidos.
     * Devuelve [material, avisos (lo que no entró)] o el error.
     */
    public static function guardar(int $id, array $post, int $quien): array|string
    {
        $antes = $id ? self::buscar($id) : null;
        if ($id && !$antes) return 'Ese material ya no existe.';
        $titulo = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($post['titulo'] ?? ''))), 0, 120);
        if ($titulo === '') return 'Ponle un título al material.';
        $cat = (string)($post['categoria'] ?? '');
        if (!isset(self::CATEGORIAS[$cat])) return 'Elige la categoría del material.';
        $proyectos = array_values(array_intersect(
            array_values(array_unique(array_filter(array_map('intval', (array)($post['proyectos'] ?? [])), fn($n) => $n > 0))),
            array_map(fn($p) => (int)$p['id'], (new ProyectoRepo())->todos())
        ));

        $avisos = [];
        $malos = [];
        $enlaces = self::enlacesEntrada($post, $malos);
        if ($malos) $avisos[] = 'No se guardó ' . (count($malos) === 1 ? 'un enlace que no es válido' : count($malos) . ' enlaces que no son válidos') . ': revisa que empiecen con https://.';
        // En un material de videos, un enlace de Drive se reproduce dentro del panel
        if ($cat === 'videos') foreach ($enlaces as &$l) $l['video'] = true;
        unset($l);

        // Archivos: los que se quedan, los que se quitan y los nuevos
        $quitar = array_map('strval', (array)($post['quitar_archivo'] ?? []));
        $siguen = $quitados = [];
        foreach ((array)($antes['archivos'] ?? []) as $a) {
            if (in_array((string)($a['k'] ?? ''), $quitar, true)) $quitados[] = $a; else $siguen[] = $a;
        }
        $rech = [];
        $nuevos = self::guardarArchivos('archivos', $rech);
        $portada = $antes['portada'] ?? null;
        $portadaVieja = null;
        if (!empty($post['quitar_portada']) && $portada) { $portadaVieja = $portada; $portada = null; }
        $nuevaPortada = self::guardarArchivos('portada', $rech, true);
        if ($nuevaPortada) { if ($portada) $portadaVieja = $portada; $portada = $nuevaPortada[0]; }
        if ($rech) $avisos[] = 'No se pudo subir: ' . implode(', ', $rech) . '.';
        $archivos = array_slice(array_merge($siguen, $nuevos), 0, 40);

        $datos = [
            'titulo' => $titulo, 'categoria' => $cat,
            'descripcion'   => mb_substr(trim((string)($post['descripcion'] ?? '')), 0, 240),
            'instrucciones' => mb_substr(trim(str_replace("\r\n", "\n", (string)($post['instrucciones'] ?? ''))), 0, 6000),
            'proyectos' => $proyectos, 'enlaces' => $enlaces, 'archivos' => $archivos, 'portada' => $portada,
            'destacado' => !empty($post['destacado']),
            'actualizado' => date('Y-m-d H:i:s'), 'actualizado_por' => $quien,
        ];
        if ($antes) {
            self::repo()->update($id, $datos);
            $r = self::buscar($id);
        } else {
            $r = self::repo()->insert($datos + ['creado' => date('Y-m-d H:i:s'), 'creado_por' => $quien, 'descargas' => 0]);
        }
        // Se borran del disco solo cuando el registro ya quedó guardado sin ellos
        self::borrarArchivos(array_merge($quitados, $portadaVieja ? [$portadaVieja] : []));
        return [$r, $avisos];
    }

    /** Lo quita con sus archivos. Devuelve el que se quitó o null. */
    public static function quitar(int $id): ?array
    {
        $r = self::buscar($id);
        if (!$r) return null;
        self::repo()->delete($id);
        self::borrarArchivos(array_merge((array)($r['archivos'] ?? []), !empty($r['portada']) ? [$r['portada']] : []));
        return $r;
    }

    /** Una descarga más (se cuenta la descarga, no cada vista previa). */
    public static function contarDescarga(int $id): void
    {
        $r = self::buscar($id);
        if ($r) self::repo()->update($id, ['descargas' => (int)($r['descargas'] ?? 0) + 1]);
    }
}
