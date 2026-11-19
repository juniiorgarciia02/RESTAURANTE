<?php

namespace App\Services\Ecf\Dgii;

/**
 * Representación Impresa (RI) de un e-CF a partir de su XML firmado, según el
 * "Informe Técnico e-CF" de la DGII, sección 18:
 *
 *  - Encabezado derecho: tipo de e-CF en palabras, e-NCF, fecha de vencimiento (excepto E32 y E34),
 *    e-NCF modificado y código de modificación en palabras (notas de débito y crédito).
 *  - Encabezado izquierdo: nombre comercial, razón social, sucursal, RNC, dirección, municipio,
 *    provincia, fecha de emisión; debajo, el cliente (razón social y RNC).
 *  - Centro: cantidad, "E" si es exento, descripción, unidad, precio, ITBIS, descuento, recargo, valor.
 *  - Totales: subtotal gravado, exento, ISC, ITBIS, total.
 *  - Abajo a la izquierda: QR (mín. 22 x 22 mm), código de seguridad y fecha de firma digital.
 *
 * Los datos se toman TAL CUAL del XML enviado (la DGII lo exige).
 */
class RepresentacionImpresa
{
    public const TYPE_NAMES = [
        '31' => 'Factura de Crédito Fiscal Electrónica',
        '32' => 'Factura de Consumo Electrónica',
        '33' => 'Nota de Débito Electrónica',
        '34' => 'Nota de Crédito Electrónica',
        '41' => 'Compras Electrónico',
        '43' => 'Gastos Menores Electrónico',
        '44' => 'Regímenes Especiales Electrónico',
        '45' => 'Gubernamental Electrónico',
        '46' => 'Comprobante de Exportaciones Electrónico',
        '47' => 'Comprobante para Pagos al Exterior Electrónico',
    ];

    public const MODIFICATION_CODES = [
        '1' => 'Anula el NCF modificado',
        '2' => 'Corrige texto del comprobante fiscal modificado',
        '3' => 'Corrige montos del NCF modificado',
        '4' => 'Reemplazo NCF emitido en contingencia',
    ];

    /** Códigos de provincia/municipio más comunes (el resto se muestra con su código) */
    private const PLACES = [
        '010000' => 'Distrito Nacional', '010100' => 'Santo Domingo de Guzmán',
        '250000' => 'Santiago', '250100' => 'Santiago de los Caballeros', '250400' => 'Villa Bisonó (Navarrete)',
        '320000' => 'Santo Domingo',
    ];

    private const AMBIENTES = ['test' => 'testecf', 'cert' => 'certecf', 'prod' => 'ecf'];

    /**
     * URL del código QR. $consumo = factura de consumo menor a DOP$250 mil (consulta simplificada).
     */
    public static function qrUrl(array $p, bool $consumo, string $environment): string
    {
        $env = self::AMBIENTES[$environment] ?? $environment;

        // RFC 3986: el espacio de FechaFirma va como %20 (no "+") y el "+" o "/" del código se codifican
        if ($consumo) {
            return "https://fc.dgii.gov.do/{$env}/ConsultaTimbreFC?" . http_build_query([
                'RncEmisor' => $p['RncEmisor'],
                'ENCF' => $p['ENCF'],
                'MontoTotal' => $p['MontoTotal'],
                'CodigoSeguridad' => $p['CodigoSeguridad'],
            ], '', '&', PHP_QUERY_RFC3986);
        }

        // Como el ejemplo oficial: "FechaFirma=dd-MM-yyyy%20HH:mm:ss" (los ":" sin codificar)
        return "https://ecf.dgii.gov.do/{$env}/ConsultaTimbre?" . str_replace('%3A', ':', http_build_query(array_filter([
            'RncEmisor' => $p['RncEmisor'],
            'RncComprador' => $p['RncComprador'] ?? null, // sin comprador (p. ej. gastos menores) no va
            'ENCF' => $p['ENCF'],
            'FechaEmision' => $p['FechaEmision'],
            'MontoTotal' => $p['MontoTotal'],
            'FechaFirma' => $p['FechaFirma'],
            'CodigoSeguridad' => $p['CodigoSeguridad'],
        ], fn ($v) => $v !== null && $v !== ''), '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * Datos para la vista, leídos del XML firmado.
     */
    public static function fromXml(string $signedXml, string $environment, bool $consumo = false): array
    {
        $doc = new \DOMDocument();
        if (!@$doc->loadXML($signedXml, LIBXML_NONET)) {
            throw new \InvalidArgumentException('El XML del e-CF no es válido.');
        }
        $xp = new \DOMXPath($doc);
        $v = fn (string $path, ?\DOMNode $ctx = null) => ($n = $xp->query($path, $ctx)->item(0)) ? trim($n->textContent) : null;

        $type = $v('/ECF/Encabezado/IdDoc/TipoeCF');
        $rates = ['1' => (float) ($v('/ECF/Encabezado/Totales/ITBIS1') ?? 18), '2' => (float) ($v('/ECF/Encabezado/Totales/ITBIS2') ?? 16), '3' => (float) ($v('/ECF/Encabezado/Totales/ITBIS3') ?? 0)];
        $taxIncluded = $v('/ECF/Encabezado/IdDoc/IndicadorMontoGravado') === '1';
        $units = self::units($type);

        $items = [];
        foreach ($xp->query('/ECF/DetallesItems/Item') as $item) {
            $indicator = $v('IndicadorFacturacion', $item);
            $amount = (float) $v('MontoItem', $item);
            $rate = $rates[$indicator] ?? 0;
            $itbis = $rate > 0 ? ($taxIncluded ? $amount - $amount / (1 + $rate / 100) : $amount * $rate / 100) : 0;

            $items[] = [
                'cantidad' => $v('CantidadItem', $item),
                'exento' => $indicator === '4',
                'descripcion' => $v('NombreItem', $item) . (($d = $v('DescripcionItem', $item)) ? ' - ' . $d : ''),
                'unidad' => ($u = $v('UnidadMedida', $item)) ? ($units[$u] ?? $u) : null,
                'precio' => $v('PrecioUnitarioItem', $item),
                'itbis' => $rate > 0 ? number_format($itbis, 2, '.', '') : null,
                'descuento' => $v('DescuentoMonto', $item),
                'recargo' => $v('RecargoMonto', $item),
                'valor' => $v('MontoItem', $item),
            ];
        }

        $t = '/ECF/Encabezado/Totales/';
        $gravado = array_sum(array_map(fn ($k) => (float) $v($t . $k), ['MontoGravadoI1', 'MontoGravadoI2', 'MontoGravadoI3']));
        $signature = $xp->query('//*[local-name()="SignatureValue"]')->item(0);
        $code = $signature ? substr(preg_replace('/\s+/', '', $signature->textContent), 0, 6) : null;
        $signedAt = $v('/ECF/FechaHoraFirma');

        $qr = [
            'RncEmisor' => $v('/ECF/Encabezado/Emisor/RNCEmisor'),
            'RncComprador' => $v('/ECF/Encabezado/Comprador/RNCComprador'),
            'ENCF' => $v('/ECF/Encabezado/IdDoc/eNCF'),
            'FechaEmision' => $v('/ECF/Encabezado/Emisor/FechaEmision'),
            'MontoTotal' => $v($t . 'MontoTotal'),
            'FechaFirma' => $signedAt,
            'CodigoSeguridad' => $code,
        ];

        $place = fn ($code) => $code ? (self::PLACES[$code] ?? $code) : null;
        $modCode = $v('/ECF/InformacionReferencia/CodigoModificacion');

        return [
            'tipo' => $type,
            'tipo_nombre' => self::TYPE_NAMES[$type] ?? "e-CF tipo {$type}",
            'encf' => $qr['ENCF'],
            // La fecha de vencimiento no aplica a notas de crédito ni facturas de consumo
            'vencimiento' => in_array($type, ['32', '34'], true) ? null : $v('/ECF/Encabezado/IdDoc/FechaVencimientoSecuencia'),
            'ncf_modificado' => $v('/ECF/InformacionReferencia/NCFModificado'),
            'codigo_modificacion' => $modCode ? (self::MODIFICATION_CODES[$modCode] ?? $modCode) : null,
            'emisor' => [
                'nombre_comercial' => $v('/ECF/Encabezado/Emisor/NombreComercial'),
                'razon_social' => $v('/ECF/Encabezado/Emisor/RazonSocialEmisor'),
                'sucursal' => $v('/ECF/Encabezado/Emisor/Sucursal'),
                'rnc' => $qr['RncEmisor'],
                'direccion' => $v('/ECF/Encabezado/Emisor/DireccionEmisor'),
                'municipio' => $place($v('/ECF/Encabezado/Emisor/Municipio')),
                'provincia' => $place($v('/ECF/Encabezado/Emisor/Provincia')),
                'telefonos' => array_map(fn ($n) => trim($n->textContent), iterator_to_array($xp->query('/ECF/Encabezado/Emisor/TablaTelefonoEmisor/TelefonoEmisor'))),
                'fecha_emision' => $qr['FechaEmision'],
            ],
            'comprador' => [
                'razon_social' => $v('/ECF/Encabezado/Comprador/RazonSocialComprador'),
                'rnc' => $qr['RncComprador'],
                'extranjero' => $v('/ECF/Encabezado/Comprador/IdentificadorExtranjero'),
            ],
            'items' => $items,
            'totales' => [
                'gravado' => $gravado > 0 ? number_format($gravado, 2, '.', '') : null,
                'exento' => $v($t . 'MontoExento'),
                'isc' => $v($t . 'MontoImpuestoAdicional'),
                'itbis' => $v($t . 'TotalITBIS'),
                'itbis_retenido' => $v($t . 'TotalITBISRetenido'),
                'isr_retenido' => $v($t . 'TotalISRRetencion'),
                'total' => $qr['MontoTotal'],
                'moneda' => $v('/ECF/Encabezado/OtraMoneda/TipoMoneda'),
                'tipo_cambio' => $v('/ECF/Encabezado/OtraMoneda/TipoCambio'),
                'total_otra_moneda' => $v('/ECF/Encabezado/OtraMoneda/MontoTotalOtraMoneda'),
            ],
            'codigo_seguridad' => $code,
            'fecha_firma' => $signedAt,
            'qr_url' => self::qrUrl($qr, $consumo, $environment),
        ];
    }

    /** Unidades de medida en palabras, tomadas de los comentarios del XSD oficial ("<!--BOT Bote-->") */
    private static function units(?string $type): array
    {
        static $cache = [];
        $file = resource_path('dgii/xsd/ECF' . ($type ?: '31') . '.xsd');
        if (!is_file($file)) {
            return [];
        }

        return $cache[$file] ??= (function () use ($file) {
            $xsd = (string) file_get_contents($file);
            $start = strpos($xsd, 'name="UnidadMedidaType"');
            $block = $start === false ? '' : substr($xsd, $start, strpos($xsd, '</xs:simpleType>', $start) - $start);
            preg_match_all('/<xs:enumeration value=\s*"(\d+)"\s*\/>\s*<!--\s*\S+\s+(.*?)\s*-->/', $block, $m, PREG_SET_ORDER);

            return collect($m)->mapWithKeys(fn ($x) => [$x[1] => trim($x[2])])->all();
        })();
    }
}
