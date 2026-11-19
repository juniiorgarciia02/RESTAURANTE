<?php

namespace App\Services\Ecf\Dgii;

/**
 * Lee el "Set de Datos" (.xlsx) que la DGII entrega en la certificación de e-CF.
 *
 * Hojas: "ECF" (un e-CF completo por fila) y "RFCE" (resumen de facturas de
 * consumo menores a RD$250,000). La fila 1 trae los nombres de los campos.
 * Las celdas se leen como texto, tal cual (montos "400000.00", fechas "dd-mm-aaaa").
 */
class SetDatosReader
{
    /**
     * @return array<string, array<int, array<string, string>>>  hoja => filas (campo => valor)
     */
    public static function read(string $path): array
    {
        $zip = self::open($path);
        $strings = self::sharedStrings($zip);
        $sheets = [];

        foreach (self::sheetFiles($zip) as $name => $file) {
            $xml = $zip->getFromName($file);
            if ($xml !== false) {
                $sheets[$name] = self::rows($xml, $strings);
            }
        }

        return $sheets;
    }

    /**
     * Un .xlsx es un .zip. Con la extensión "zip" de PHP se usa ZipArchive; si no está
     * activa (XAMPP y Laragon la traen apagada), se lee con zlib, que PHP trae siempre.
     *
     * @return object{getFromName: callable}  objeto con getFromName(string): string|false
     */
    private static function open(string $path): object
    {
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                throw new \InvalidArgumentException('No se pudo abrir el archivo Excel. ¿Es el .xlsx que descargó del portal?');
            }

            return new class($zip) {
                public function __construct(private \ZipArchive $zip) {}

                public function getFromName(string $name): string|false
                {
                    return $this->zip->getFromName($name);
                }
            };
        }

        return new class(self::unzip($path)) {
            public function __construct(private array $files) {}

            public function getFromName(string $name): string|false
            {
                return $this->files[$name] ?? false;
            }
        };
    }

    /**
     * Lector mínimo de ZIP (directorio central + "deflate"), suficiente para un .xlsx.
     *
     * @return array<string, string>  nombre => contenido
     */
    private static function unzip(string $path): array
    {
        $data = @file_get_contents($path);
        $fail = fn () => throw new \InvalidArgumentException('No se pudo abrir el archivo Excel. ¿Es el .xlsx que descargó del portal?');

        if ($data === false || ($end = strrpos($data, "PK\x05\x06")) === false) {
            $fail();
        }

        $eocd = unpack('ventries/Vsize/Voffset', substr($data, $end + 10, 10));
        $pos = $eocd['offset'];
        $files = [];

        for ($i = 0; $i < $eocd['entries']; $i++) {
            if (substr($data, $pos, 4) !== "PK\x01\x02") {
                $fail();
            }

            $h = unpack('vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/vxlen/vclen/vdisk/vint/Vext/Vlocal', substr($data, $pos + 10, 36));
            $name = substr($data, $pos + 46, $h['nlen']);
            $pos += 46 + $h['nlen'] + $h['xlen'] + $h['clen'];

            $local = unpack('vnlen/vxlen', substr($data, $h['local'] + 26, 4));
            $raw = substr($data, $h['local'] + 30 + $local['nlen'] + $local['xlen'], $h['csize']);

            $content = match ($h['method']) {
                0 => $raw,
                8 => @gzinflate($raw),
                default => false,
            };

            if ($content !== false && !str_ends_with($name, '/')) {
                $files[$name] = $content;
            }
        }

        return $files;
    }

    private static function sharedStrings(object $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $strings = [];
        $reader = new \XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_PARSEHUGE);

        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'si') {
                $si = new \DOMDocument();
                $si->loadXML($reader->readOuterXml(), LIBXML_NONET);
                $text = '';
                foreach ($si->getElementsByTagName('t') as $t) {
                    $text .= $t->textContent;
                }
                $strings[] = $text;
            }
        }

        return $strings;
    }

    /** Nombre de cada hoja => archivo dentro del .xlsx */
    private static function sheetFiles(object $zip): array
    {
        $workbook = new \DOMDocument();
        $workbook->loadXML((string) $zip->getFromName('xl/workbook.xml'), LIBXML_NONET);
        $rels = new \DOMDocument();
        $rels->loadXML((string) $zip->getFromName('xl/_rels/workbook.xml.rels'), LIBXML_NONET);

        $targets = [];
        foreach ($rels->getElementsByTagName('Relationship') as $rel) {
            $target = ltrim($rel->getAttribute('Target'), '/');
            $targets[$rel->getAttribute('Id')] = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
        }

        $files = [];
        foreach ($workbook->getElementsByTagName('sheet') as $sheet) {
            $id = $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            if (isset($targets[$id])) {
                $files[trim($sheet->getAttribute('name'))] = $targets[$id];
            }
        }

        return $files;
    }

    private static function rows(string $xml, array $strings): array
    {
        $reader = new \XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_PARSEHUGE);

        $headers = null;
        $rows = [];

        while ($reader->read()) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }

            $row = new \DOMDocument();
            $row->loadXML($reader->readOuterXml(), LIBXML_NONET);

            $cells = [];
            foreach ($row->getElementsByTagName('c') as $c) {
                $column = preg_replace('/\d+/', '', $c->getAttribute('r'));
                $v = $c->getElementsByTagName('v')->item(0)?->textContent ?? '';
                $cells[$column] = match ($c->getAttribute('t')) {
                    's' => $strings[(int) $v] ?? '',
                    'inlineStr' => $c->getElementsByTagName('t')->item(0)?->textContent ?? '',
                    default => $v,
                };
            }

            if ($headers === null) {
                $headers = array_map(fn ($h) => trim((string) $h), $cells);
                continue;
            }

            $record = [];
            foreach ($headers as $column => $name) {
                if ($name !== '') {
                    $record[$name] = (string) ($cells[$column] ?? '');
                }
            }

            if (array_filter($record, fn ($v) => $v !== '' && $v !== XsdDocument::EMPTY)) {
                $rows[] = $record;
            }
        }

        return $rows;
    }
}
