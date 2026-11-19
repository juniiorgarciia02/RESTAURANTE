<?php

namespace App\Services\Ecf\Dgii;

/**
 * Genera el XML de un e-CF / RFCE siguiendo el XSD oficial de la DGII.
 *
 * El orden de los elementos sale del propio XSD (resources/dgii/xsd), así que
 * el mismo código sirve para todos los tipos (31, 32, 33, 34, 41, 43-47, RFCE).
 * Solo se escriben los elementos que tienen dato; las secciones vacías se omiten.
 *
 * Dos formas de entregar los datos:
 *  - fromColumns(): columnas planas como en el Set de Datos de la DGII
 *    ("FormaPago[1]", "TipoCodigo[2][1]"...: un índice por cada nivel que se repite).
 *  - fromArray(): arreglo anidado con los nombres de los elementos; lo que se
 *    repite (Item, FormaDePago...) va como lista.
 */
class XsdDocument
{
    /** Valor que la DGII usa en el Set de Datos para "sin dato" */
    public const EMPTY = '#e';

    private array $root;

    private static array $cache = [];

    private function __construct(private string $xsdPath)
    {
        $this->root = self::$cache[$xsdPath] ??= $this->parse($xsdPath);
    }

    /**
     * XSD según el tipo: "31".."47" para e-CF, "RFCE" para el resumen de consumo.
     */
    public static function for(string $type): self
    {
        $type = strtoupper(ltrim($type, 'Ee'));
        $file = match ($type) {
            'RFCE', 'RFCE32' => 'RFCE32',
            'ACECF' => 'ACECF', // aprobación comercial
            'ARECF' => 'ARECF', // acuse de recibo
            'ANECF' => 'ANECF', // anulación de secuencias
            default => 'ECF' . $type,
        };
        $path = resource_path("dgii/xsd/{$file}.xsd");

        if (!is_file($path)) {
            throw new \InvalidArgumentException("No hay formato (XSD) de la DGII para el tipo {$type}.");
        }

        return new self($path);
    }

    public function rootName(): string
    {
        return $this->root['name'];
    }

    /**
     * @param  array<string, scalar|null>  $columns
     */
    public function fromColumns(array $columns): \DOMDocument
    {
        $values = [];
        foreach ($columns as $key => $value) {
            $value = trim((string) $value);
            if ($value !== '' && $value !== self::EMPTY) {
                $values[mb_strtolower(trim((string) $key))] = $value;
            }
        }

        $doc = $this->newDocument();
        $doc->appendChild($this->buildFromColumns($doc, $this->root, $values, []) ?? $doc->createElement($this->root['name']));

        return $doc;
    }

    public function fromArray(array $data): \DOMDocument
    {
        $doc = $this->newDocument();
        $doc->appendChild($this->buildFromArray($doc, $this->root, $data) ?? $doc->createElement($this->root['name']));

        return $doc;
    }

    /**
     * Columnas que no corresponden a ningún elemento del XSD (para detectar nombres mal escritos).
     *
     * @return string[]
     */
    public function unknownColumns(array $columns): array
    {
        $known = [];
        $this->collectLeafNames($this->root, $known);
        foreach (self::COLUMN_ALIASES as $alias) {
            $known[mb_strtolower($alias)] = true;
        }
        $known['casoprueba'] = true; // identificador del caso, no va en el XML

        return array_values(array_filter(array_keys($columns), function ($key) use ($known) {
            $base = mb_strtolower(trim(preg_replace('/(\[\d+\])+$/', '', (string) $key)));

            return !isset($known[$base]);
        }));
    }

    /**
     * Valida contra el XSD. Devuelve la lista de errores (vacía si es válido).
     *
     * @return string[]
     */
    public function validate(\DOMDocument|string $xml): array
    {
        if (is_string($xml)) {
            $doc = new \DOMDocument();
            if (!@$doc->loadXML($xml, LIBXML_NONET)) {
                return ['El XML no está bien formado.'];
            }
            $xml = $doc;
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xml->schemaValidateSource(self::schemaSource($this->xsdPath));
        $errors = array_map(fn ($e) => trim($e->message) . " (línea {$e->line})", libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $errors;
    }

    /**
     * Texto del XSD con dos correcciones a los archivos publicados por la DGII,
     * que de otro modo no compilan en libxml (PHP):
     *  - nombres con espacios sobrantes (ECF31: name=" IndicadorServicioTodoIncluidoType")
     *  - grupos "(?:...)" de .NET, que no existen en las expresiones de XSD; equivalen a "(...)"
     */
    public static function schemaSource(string $path): string
    {
        $xsd = (string) file_get_contents($path);
        $xsd = preg_replace('/\b(name|type)="\s*([^"]*?)\s*"/', '$1="$2"', $xsd);

        return preg_replace_callback('/(<xs:pattern\s+value=)(["\'])(.*?)\2/s', fn ($m) => $m[1] . $m[2] . str_replace('(?:', '(', $m[3]) . $m[2], $xsd);
    }

    // ------------------------------------------------------------------

    private function newDocument(): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = false; // la firma se calcula sobre el texto exacto

        return $doc;
    }

    /**
     * Columnas del Set de Datos con nombre distinto al elemento del XSD
     * (el padre se indica para no confundir NumeroLinea del ítem con el del descuento).
     */
    private const COLUMN_ALIASES = [
        'DescuentoORecargo/NumeroLinea' => 'NumeroLineaDoR',
    ];

    private function buildFromColumns(\DOMDocument $doc, array $node, array $values, array $indices, string $parent = ''): ?\DOMElement
    {
        if (!$node['children']) {
            $name = self::COLUMN_ALIASES[$parent . '/' . $node['name']] ?? $node['name'];
            $value = $this->columnValue($values, mb_strtolower($name), $indices);

            return $value !== null ? $this->leaf($doc, $node['name'], $value) : null;
        }

        $element = $doc->createElement($node['name']);
        $hasContent = false;

        foreach ($node['children'] as $child) {
            if ($child['repeat']) {
                // Se repite mientras haya datos con ese índice (Item 1, 2, 3...)
                for ($i = 1; $i <= $child['max']; $i++) {
                    $built = $this->buildFromColumns($doc, $child, $values, [...$indices, $i], $node['name']);
                    if (!$built) {
                        break;
                    }
                    $element->appendChild($built);
                    $hasContent = true;
                }
                continue;
            }

            if ($built = $this->buildFromColumns($doc, $child, $values, $indices, $node['name'])) {
                $element->appendChild($built);
                $hasContent = true;
            } elseif ($child['required'] && $child['children']) {
                // Sección obligatoria aunque no tenga datos (p. ej. <Comprador/> en consumo)
                $element->appendChild($doc->createElement($child['name']));
            }
        }

        return $hasContent ? $element : null;
    }

    /**
     * Busca "Nombre[1][2]". El Set de Datos no siempre numera igual que el XSD:
     *  - Subtotal (se repite) viene sin índice: "NumeroSubTotal" = Subtotal 1
     *  - SubtotalImpuestoAdicional (no se repite) viene con uno de más: "SubtotalOtrosImpuesto[1][1]"
     */
    private function columnValue(array $values, string $name, array $indices): ?string
    {
        $key = $name . implode('', array_map(fn ($i) => "[{$i}]", $indices));

        if (isset($values[$key])) {
            return $values[$key];
        }
        if ($indices && end($indices) === 1) {
            $shorter = $name . implode('', array_map(fn ($i) => "[{$i}]", array_slice($indices, 0, -1)));
            if (isset($values[$shorter])) {
                return $values[$shorter];
            }
        }

        return $values[$key . '[1]'] ?? null;
    }

    private function buildFromArray(\DOMDocument $doc, array $node, mixed $value): ?\DOMElement
    {
        if (!$node['children']) {
            if (is_array($value) || $value === null || trim((string) $value) === '' || $value === self::EMPTY) {
                return null;
            }

            return $this->leaf($doc, $node['name'], (string) $value);
        }

        if (!is_array($value)) {
            return null;
        }

        $element = $doc->createElement($node['name']);
        $hasContent = false;

        foreach ($node['children'] as $child) {
            if (!array_key_exists($child['name'], $value)) {
                continue;
            }
            $childValue = $value[$child['name']];

            $list = $child['repeat'] && is_array($childValue) && array_is_list($childValue) ? $childValue : [$childValue];
            foreach ($list as $item) {
                if ($built = $this->buildFromArray($doc, $child, $item)) {
                    $element->appendChild($built);
                    $hasContent = true;
                }
            }
        }

        // Secciones obligatorias que no vinieron en los datos: van vacías, en su lugar
        foreach ($node['children'] as $position => $child) {
            if ($child['required'] && $child['children'] && !$this->hasChild($element, $child['name'])) {
                $next = null;
                foreach (array_slice($node['children'], $position + 1) as $later) {
                    if ($next = $this->firstChild($element, $later['name'])) {
                        break;
                    }
                }
                $element->insertBefore($doc->createElement($child['name']), $next);
            }
        }

        return $hasContent ? $element : null;
    }

    private function hasChild(\DOMElement $element, string $name): bool
    {
        return $this->firstChild($element, $name) !== null;
    }

    private function firstChild(\DOMElement $element, string $name): ?\DOMElement
    {
        foreach ($element->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->nodeName === $name) {
                return $node;
            }
        }

        return null;
    }

    private function leaf(\DOMDocument $doc, string $name, string $value): \DOMElement
    {
        $element = $doc->createElement($name);
        $element->appendChild($doc->createTextNode(trim($value)));

        return $element;
    }

    private function collectLeafNames(array $node, array &$names): void
    {
        if (!$node['children']) {
            $names[mb_strtolower($node['name'])] = true;
        }
        foreach ($node['children'] as $child) {
            $this->collectLeafNames($child, $names);
        }
    }

    /**
     * Árbol de elementos del XSD: [name, repeat, max, children[]]
     */
    private function parse(string $path): array
    {
        $doc = new \DOMDocument();
        $doc->loadXML(self::schemaSource($path), LIBXML_NONET);
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('xs', 'http://www.w3.org/2001/XMLSchema');

        $types = [];
        foreach ($xp->query('/xs:schema/xs:complexType') as $t) {
            $types[$t->getAttribute('name')] = $t;
        }

        $rootElement = $xp->query('/xs:schema/xs:element')->item(0);

        return $this->parseElement($rootElement, $xp, $types);
    }

    private function parseElement(\DOMElement $el, \DOMXPath $xp, array $types): array
    {
        $max = $el->getAttribute('maxOccurs');
        $max = $max === 'unbounded' ? 10000 : (int) ($max ?: 1);

        $complex = $xp->query('./xs:complexType', $el)->item(0);
        if (!$complex && isset($types[$el->getAttribute('type')])) {
            $complex = $types[$el->getAttribute('type')];
        }

        $children = [];
        if ($complex) {
            foreach ($xp->query('.//xs:element', $complex) as $child) {
                // Solo hijos directos (no los nietos de un complexType anidado)
                if ($this->ownerElement($child) === $el || ($this->ownerElement($child) === null && $complex !== $xp->query('./xs:complexType', $el)->item(0))) {
                    $children[] = $this->parseElement($child, $xp, $types);
                }
            }
        }

        return [
            'name' => $el->getAttribute('name'),
            'max' => $max,
            'repeat' => $max > 1,
            'required' => $el->getAttribute('minOccurs') !== '0',
            'children' => $children,
        ];
    }

    /** Elemento xs:element que contiene a $node (null si está en un complexType global) */
    private function ownerElement(\DOMNode $node): ?\DOMElement
    {
        for ($p = $node->parentNode; $p; $p = $p->parentNode) {
            if ($p instanceof \DOMElement && $p->localName === 'element') {
                return $p;
            }
        }

        return null;
    }
}
