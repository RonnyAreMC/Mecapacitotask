<?php
/**
 * Sello de integridad de los informes (principios básicos de blockchain, sin
 * cadena externa): cuando un informe queda firmado por todos, se guarda una huella
 * (hash) del PDF firmado encadenada con la del informe anterior. Si alguien cambia
 * un informe viejo, su huella deja de cuadrar y la cadena se rompe: se nota.
 *
 * No cifra ni bloquea nada; solo da constancia de que los informes no se alteraron.
 * Cadena en la colección 'informes_sello' (doc_id, persona, periodo, pdf, prev, sello).
 */
require_once __DIR__ . '/../core/Models.php';

final class Sello
{
    private const CERO = '0000000000000000000000000000000000000000000000000000000000000000';

    private static function store(): JsonStore { return new JsonStore('informes_sello'); }

    private static function calc(string $prev, int $persona, string $periodo, string $pdf): string
    {
        return hash('sha256', $prev . '|' . $persona . '|' . $periodo . '|' . $pdf);
    }

    /**
     * Encadena (o vuelve a sellar) un informe ya firmado. $pdfHash: sha256 del PDF
     * firmado (Firmas ya lo calcula como hash_final). Devuelve el sello guardado.
     */
    public static function registrar(array $doc, string $pdfHash): array
    {
        if ($pdfHash === '') return [];
        $st = self::store();
        $filas = $st->all();
        usort($filas, fn($a, $b) => (int)($a['en'] ?? 0) <=> (int)($b['en'] ?? 0) ?: (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        $persona = (int)($doc['persona'] ?? 0);
        $periodo = (string)($doc['semana'] ?? '');
        $docId = (int)($doc['id'] ?? 0);

        // Si este informe ya estaba en la cadena (se volvió a firmar), se re-sella en su mismo lugar
        $propia = null;
        foreach ($filas as $f) if ((int)($f['doc_id'] ?? 0) === $docId) { $propia = $f; break; }
        if ($propia) {
            $sello = self::calc((string)$propia['prev'], $persona, $periodo, $pdfHash);
            $st->update((int)$propia['id'], ['pdf' => $pdfHash, 'sello' => $sello, 'en' => time()]);
            return ['hash' => $sello, 'prev' => (string)$propia['prev'], 'en' => date('Y-m-d H:i:s')];
        }
        $prev = $filas ? (string)(end($filas)['sello'] ?? self::CERO) : self::CERO;
        $sello = self::calc($prev, $persona, $periodo, $pdfHash);
        $st->insert(['doc_id' => $docId, 'persona' => $persona, 'periodo' => $periodo, 'pdf' => $pdfHash, 'prev' => $prev, 'sello' => $sello, 'en' => time()]);
        return ['hash' => $sello, 'prev' => $prev, 'en' => date('Y-m-d H:i:s')];
    }

    /** El sello guardado de un documento (o null). */
    public static function deDoc(int $docId): ?array
    {
        foreach (self::store()->where('doc_id', $docId) as $f) return $f;
        return null;
    }

    /**
     * Verifica toda la cadena. Devuelve por entrada si cuadra el encadenado y si el
     * PDF firmado sigue igual (comparando con el hash_final actual del documento).
     * @return array{ok:bool, total:int, rotos:int, entradas:array}
     */
    public static function verificar(?callable $hashActual = null): array
    {
        $filas = self::store()->all();
        usort($filas, fn($a, $b) => (int)($a['en'] ?? 0) <=> (int)($b['en'] ?? 0) ?: (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
        $prev = self::CERO;
        $rotos = 0;
        $entradas = [];
        foreach ($filas as $f) {
            $persona = (int)($f['persona'] ?? 0);
            $periodo = (string)($f['periodo'] ?? '');
            $pdf = (string)($f['pdf'] ?? '');
            $encadena = (string)($f['prev'] ?? '') === $prev && (string)($f['sello'] ?? '') === self::calc($prev, $persona, $periodo, $pdf);
            $pdfOk = true;
            if ($hashActual) { $h = $hashActual((int)($f['doc_id'] ?? 0)); $pdfOk = $h === null || $h === '' || $h === $pdf; }
            $ok = $encadena && $pdfOk;
            if (!$ok) $rotos++;
            $entradas[] = ['doc_id' => (int)($f['doc_id'] ?? 0), 'periodo' => $periodo, 'persona' => $persona, 'ok' => $ok, 'encadena' => $encadena, 'pdf_ok' => $pdfOk, 'sello' => (string)($f['sello'] ?? ''), 'en' => (int)($f['en'] ?? 0)];
            $prev = (string)($f['sello'] ?? '');
        }
        return ['ok' => $rotos === 0, 'total' => count($filas), 'rotos' => $rotos, 'entradas' => $entradas];
    }
}
