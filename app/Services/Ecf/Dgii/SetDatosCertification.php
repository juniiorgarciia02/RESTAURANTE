<?php

namespace App\Services\Ecf\Dgii;

/**
 * Paso "Pruebas de datos e-CF" de la certificación de la DGII.
 *
 * Con el Set de Datos (.xlsx) que entrega el portal:
 *   1. prepare(): genera cada XML según el XSD oficial, lo firma, verifica la firma
 *      y lo valida. Guarda todo en la carpeta de trabajo.
 *   2. send():    los envía al ambiente de certificación y consulta el resultado.
 *
 * Las facturas de consumo menores a RD$250,000 (las que aparecen en la hoja RFCE)
 * NO se envían completas: se firma el e-CF para obtener su código de seguridad y se
 * envía el resumen (RFCE) con ese código.
 *
 * El estado se guarda en estado.json: si se corta a mitad, se vuelve a correr y
 * sigue donde quedó (lo aceptado no se reenvía).
 */
class SetDatosCertification
{
    private array $state = [];

    public function __construct(
        private string $workDir,
        private ?XmlSigner $signer = null,
    ) {
        if (!is_dir($workDir) && !mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            throw new \RuntimeException("No se pudo crear la carpeta {$workDir}");
        }

        $file = $this->stateFile();
        $this->state = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    /**
     * Genera, firma y valida todos los casos.
     *
     * @return array<int, array{caso: string, tipo: string, encf: string, envio: string, archivo: ?string, codigo: ?string, errores: string[]}>
     */
    public function prepare(string $excelPath): array
    {
        $sheets = SetDatosReader::read($excelPath);
        $ecfRows = $this->sheet($sheets, 'ECF');
        $rfceRows = $this->sheet($sheets, 'RFCE');

        // Paso "Pruebas de Datos Aprobación Comercial": hoja "ACEECF_Generadas"
        $approvalRows = [];
        foreach ($sheets as $rows) {
            if ($rows && array_key_exists('FechaHoraAprobacionComercial', $rows[0])) {
                $approvalRows = array_merge($approvalRows, $rows);
            }
        }
        if ($approvalRows) {
            return array_map(fn ($row) => $this->buildApproval($row), $approvalRows);
        }

        if (!$ecfRows && !$rfceRows) {
            throw new \InvalidArgumentException('El archivo no es un Set de Datos de la DGII (no tiene las hojas "ECF"/"RFCE" ni aprobaciones comerciales).');
        }

        return $this->prepareRows($ecfRows, $rfceRows);
    }

    /**
     * Paso "Pruebas Simulación e-CF": la DGII no da datos; el sistema emite sus propios e-CF
     * con secuencias nuevas, la misma cantidad por tipo que en "Pruebas de Datos".
     *
     * Se toman como modelo los casos del Set de Datos del paso 2 (que la DGII ya aceptó) y se
     * cambia: e-NCF nuevo (nunca reutilizado), fecha de hoy (las demás fechas se corren igual),
     * datos del emisor (la empresa) y las referencias de notas de débito/crédito a los nuevos.
     *
     * @param  array{name: string, commercial_name: ?string, address: ?string}  $company
     * @param  callable(string $type): int  $nextNumber  siguiente número para el tipo ("31", "32"...)
     */
    public function simulate(string $excelPath, array $company, callable $nextNumber): array
    {
        $sheets = SetDatosReader::read($excelPath);
        $ecfRows = $this->sheet($sheets, 'ECF');
        $rfceRows = $this->sheet($sheets, 'RFCE');

        if (!$ecfRows) {
            throw new \InvalidArgumentException('Para la simulación use el Excel del paso "Pruebas de Datos e-CF" (el que tiene las hojas ECF y RFCE).');
        }

        $today = now('America/Santo_Domingo')->startOfDay();
        $map = [];
        foreach ($ecfRows as $row) {
            $old = strtoupper(trim($row['ENCF'] ?? ''));
            $type = (string) $row['TipoeCF'];
            $map[$old] = 'E' . $type . str_pad((string) $nextNumber($type), 10, '0', STR_PAD_LEFT);
        }

        $isDate = fn ($v) => is_string($v) && preg_match('/^\d{2}-\d{2}-\d{4}$/', $v);
        $emitter = function (array $row) use ($company) {
            // Solo se reemplazan los campos que el modelo trae llenos
            $values = [
                'RazonSocialEmisor' => $company['name'],
                'NombreComercial' => $company['commercial_name'] ?: $company['name'],
                'DireccionEmisor' => $company['address'] ? trim(preg_replace('/\s+/', ' ', $company['address'])) : null,
            ];
            foreach ($values as $key => $value) {
                if ($value && isset($row[$key]) && $row[$key] !== '' && $row[$key] !== XsdDocument::EMPTY) {
                    $row[$key] = mb_substr($value, 0, $key === 'DireccionEmisor' ? 100 : 150);
                }
            }

            return $row;
        };

        $ecfRows = array_map(function ($row) use ($map, $today, $isDate, $emitter) {
            $old = strtoupper(trim($row['ENCF']));
            $original = \Carbon\Carbon::createFromFormat('d-m-Y', $row['FechaEmision'])->startOfDay();
            $days = (int) $original->diffInDays($today, false);

            foreach ($row as $key => $value) {
                if ($isDate($value) && $key !== 'FechaVencimientoSecuencia') {
                    $row[$key] = \Carbon\Carbon::createFromFormat('d-m-Y', $value)->addDays($days)->format('d-m-Y');
                }
            }

            $row['ENCF'] = $map[$old];
            $row['FechaEmision'] = $today->format('d-m-Y');
            $row['CasoPrueba'] = 'Simulación ' . $map[$old] . ' (modelo ' . $old . ')';

            $ref = strtoupper(trim($row['NCFModificado'] ?? ''));
            if (isset($map[$ref])) {
                $row['NCFModificado'] = $map[$ref];
                $row['FechaNCFModificado'] = $today->format('d-m-Y');
                if (array_key_exists('IndicadorNotaCredito', $row) && $row['IndicadorNotaCredito'] !== XsdDocument::EMPTY) {
                    $row['IndicadorNotaCredito'] = '0'; // dentro de los 30 días de la factura
                }
            }

            return $emitter($row);
        }, $ecfRows);

        $rfceRows = array_map(function ($row) use ($map, $today, $emitter) {
            $old = strtoupper(trim($row['ENCF'] ?? ''));
            $row['ENCF'] = $map[$old] ?? $old;
            $row['FechaEmision'] = $today->format('d-m-Y');
            $row['CasoPrueba'] = 'Simulación ' . $row['ENCF'];

            return $emitter($row);
        }, $rfceRows);

        return $this->prepareRows($ecfRows, $rfceRows);
    }

    private function prepareRows(array $ecfRows, array $rfceRows): array
    {
        $rfceEncf = array_flip(array_map(fn ($r) => strtoupper(trim($r['ENCF'] ?? '')), $rfceRows));
        $cases = [];
        $codes = [];

        foreach ($ecfRows as $row) {
            $encf = strtoupper(trim($row['ENCF'] ?? ''));
            $case = $this->build($row, (string) ($row['TipoeCF'] ?? ''), $encf, isset($rfceEncf[$encf]) ? 'firmar' : 'ecf');
            // Sin certificado no hay código real; se usa uno de relleno solo para validar el RFCE
            $codes[$encf] = $case['codigo'] ?? ($this->signer ? null : '000000');
            $cases[] = $case;
        }

        foreach ($rfceRows as $row) {
            $encf = strtoupper(trim($row['ENCF'] ?? ''));
            $case = ['caso' => $row['CasoPrueba'] ?? $encf, 'tipo' => 'RFCE', 'encf' => $encf, 'envio' => 'rfce', 'archivo' => null, 'codigo' => null, 'errores' => []];

            if (empty($codes[$encf])) {
                $case['errores'][] = "Falta el e-CF {$encf} en la hoja ECF (de ahí sale el código de seguridad del resumen).";
                $cases[] = $case;
                continue;
            }

            // La hoja trae la columna vacía ("#e"): se llena con el código del e-CF firmado
            $case = $this->build(array_merge($row, ['CodigoSeguridadeCF' => $codes[$encf]]), 'RFCE', $encf, 'rfce');
            $case['codigo'] = $this->signer ? $codes[$encf] : null; // el que se imprime en la factura
            $cases[] = $case;
        }

        return $cases;
    }

    /**
     * Envía los casos preparados y consulta su resultado.
     *
     * @param  callable(array $case, array $result): void  $progress
     */
    /**
     * @param  float|null  $until  hora límite (microtime): desde la pantalla se envía por tandas para
     *                             no pasar el tiempo máximo de una página; lo que falte se envía en la
     *                             siguiente tanda (ver remaining()).
     */
    public function send(array $cases, DgiiClient $client, ?callable $progress = null, int $pollSeconds = 3, int $pollTries = 20, ?float $until = null): array
    {
        $results = [];

        foreach ($this->sendOrder($cases) as $case) {
            $key = $case['tipo'] . ':' . $case['encf'];
            $previous = $this->state[$key] ?? null;

            if ($previous && in_array($previous['estado'], ['Aceptado', 'Aceptado Condicional'], true)) {
                $results[$key] = $previous + ['omitido' => true];
                $progress && $progress($case, $results[$key]);
                continue;
            }

            if ($until !== null && microtime(true) >= $until) {
                break;
            }

            try {
                $result = $this->sendOne($case, $client, $previous, $pollSeconds, $pollTries);
            } catch (\App\Services\Ecf\EcfConnectionException|\DomainException $e) {
                $result = ['estado' => 'Error', 'mensajes' => [$e->getMessage()]];
            }

            $this->state[$key] = $result + ['fecha' => now()->toDateTimeString()];
            $this->saveState();

            $results[$key] = $this->state[$key];
            $progress && $progress($case, $results[$key]);

            // Sin conexión o sin token: el mismo problema afecta a todos; no seguir intentando
            if ($result['estado'] === 'Error') {
                break;
            }
        }

        return $results;
    }

    public function state(): array
    {
        return $this->state;
    }

    /**
     * Casos que faltan por enviar o por recibir respuesta ("En Proceso"), en orden de envío.
     */
    public function remaining(array $cases): array
    {
        return array_values(array_filter($this->sendOrder($cases), function ($c) {
            $estado = $this->state[$c['tipo'] . ':' . $c['encf']]['estado'] ?? null;

            return !in_array($estado, ['Aceptado', 'Aceptado Condicional', 'Rechazado'], true);
        }));
    }

    public function workDir(): string
    {
        return $this->workDir;
    }

    // ------------------------------------------------------------------

    private function build(array $row, string $type, string $encf, string $mode, ?string $fileRnc = null): array
    {
        $label = in_array($type, ['RFCE', 'ACECF'], true) ? $type : 'E' . $type;
        $case = ['caso' => $row['CasoPrueba'] ?? $encf, 'tipo' => $label, 'encf' => $encf, 'envio' => $mode, 'archivo' => null, 'codigo' => null, 'errores' => []];

        try {
            $xsd = XsdDocument::for($type);
            $xml = $xsd->fromColumns($row)->saveXML();
        } catch (\InvalidArgumentException $e) {
            $case['errores'][] = $e->getMessage();

            return $case;
        }

        $rnc = $fileRnc ?? preg_replace('/\D/', '', (string) ($row['RNCEmisor'] ?? ''));
        $fileName = $rnc . $encf . '.xml';
        $folder = match ($type) { 'RFCE' => 'rfce', 'ACECF' => 'acecf', default => 'ecf' };
        $path = $this->workDir . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $fileName;

        if (!$this->signer) {
            // Solo generar (sin certificado): se valida todo menos la firma
            $errors = array_filter($xsd->validate($xml), fn ($e) => !preg_match('/FechaHoraFirma|Signature|\{\*\}\*/', $e));
            $case['errores'] = array_values($errors);
            $this->write($path, $xml);
            $case['archivo'] = $path;

            return $case;
        }

        // Si ya se firmó antes (corrida anterior), se reutiliza: reenviar el mismo XML,
        // no uno nuevo con otra fecha de firma y otro código de seguridad.
        $signed = is_file($path) && str_contains((string) file_get_contents($path), 'SignatureValue')
            ? (string) file_get_contents($path)
            : (in_array($type, ['RFCE', 'ACECF'], true) ? $this->signer->sign($xml) : $this->signer->signEcf($xml));

        if (!XmlSigner::verify($signed)) {
            $case['errores'][] = 'La firma no pasó la verificación.';
        }
        $case['errores'] = array_merge($case['errores'], $xsd->validate($signed));
        $case['codigo'] = XmlSigner::securityCode($signed);

        $this->write($path, $signed);
        $case['archivo'] = $path;

        return $case;
    }

    /**
     * Aprobación comercial (ACECF): el comprador (nosotros) acepta o rechaza un e-CF recibido.
     * Excel guarda el monto como número ("228460.5"); la DGII lo exige con 2 decimales.
     */
    private function buildApproval(array $row): array
    {
        if (is_numeric($row['MontoTotal'] ?? null)) {
            $row['MontoTotal'] = number_format((float) $row['MontoTotal'], 2, '.', '');
        }

        $encf = strtoupper(trim($row['eNCF'] ?? ''));
        // Archivo: RNC del comprador (quien aprueba) + e-NCF
        $case = $this->build($row, 'ACECF', $encf, 'acecf', fileRnc: preg_replace('/\D/', '', (string) ($row['RNCComprador'] ?? '')));
        $case['caso'] = 'Aprobación ' . $encf . ' de ' . ($row['RNCEmisor'] ?? '');
        $case['codigo'] = null;

        return $case;
    }

    private function sendOne(array $case, DgiiClient $client, ?array $previous, int $pollSeconds, int $pollTries): array
    {
        $xml = (string) file_get_contents($case['archivo']);
        $fileName = basename($case['archivo']);

        if ($case['envio'] === 'acecf') {
            $r = $client->sendApproval($xml, $fileName);
            $estado = self::estado($r);

            // El servicio responde 200 sin "estado" cuando la recibe bien
            if ($estado === 'Desconocido' && ($r['_http'] ?? 0) < 300 && empty($r['error']) && empty($r['errors'])) {
                $estado = 'Aceptado';
            }

            return ['estado' => $estado, 'mensajes' => self::messages($r), 'respuesta' => $r];
        }

        if ($case['envio'] === 'rfce') {
            $r = $client->sendRfce($xml, $fileName);

            return [
                'estado' => self::estado($r),
                'codigo_seguridad' => $case['codigo'],
                'mensajes' => self::messages($r),
                'respuesta' => $r,
            ];
        }

        // e-CF: si ya tiene trackId de una corrida anterior, solo se consulta
        $trackId = $previous['trackId'] ?? null;

        if (!$trackId || ($previous['estado'] ?? '') === 'Rechazado') {
            $r = $client->sendEcf($xml, $fileName);
            $trackId = $r['trackId'] ?? null;

            if (!$trackId) {
                return ['estado' => 'Rechazado', 'mensajes' => self::messages($r) ?: ['La DGII no devolvió trackId.'], 'respuesta' => $r];
            }
        }

        $r = [];
        for ($i = 0; $i < $pollTries; $i++) {
            if ($pollSeconds > 0) {
                sleep($i === 0 ? 1 : $pollSeconds);
            }
            $r = $client->status($trackId);
            if (self::estado($r) !== 'En Proceso') {
                break;
            }
        }

        return [
            'estado' => self::estado($r),
            'trackId' => $trackId,
            'codigo_seguridad' => $case['codigo'],
            'mensajes' => self::messages($r),
            'respuesta' => $r,
        ];
    }

    /**
     * Orden de envío: primero las facturas, después las notas de débito/crédito
     * (33, 34), que hacen referencia a facturas ya enviadas; los RFCE al final.
     */
    private function sendOrder(array $cases): array
    {
        $rank = fn ($c) => match (true) {
            $c['envio'] === 'rfce' => 3,
            in_array($c['tipo'], ['E33', 'E34'], true) => 2,
            default => 1,
        };

        $sendable = array_filter($cases, fn ($c) => $c['envio'] !== 'firmar' && !$c['errores'] && $c['archivo']);
        usort($sendable, fn ($a, $b) => [$rank($a), $a['encf']] <=> [$rank($b), $b['encf']]);

        return $sendable;
    }

    /** Estado normalizado como lo nombra la DGII */
    public static function estado(array $r): string
    {
        $codigo = $r['codigo'] ?? null;
        $estado = mb_strtolower(trim((string) ($r['estado'] ?? '')));

        return match (true) {
            $codigo === 1 || $codigo === '1' || $estado === 'aceptado' => 'Aceptado',
            $codigo === 4 || $codigo === '4' || str_contains($estado, 'condicional') => 'Aceptado Condicional',
            $codigo === 2 || $codigo === '2' || $estado === 'rechazado' => 'Rechazado',
            $codigo === 3 || $codigo === '3' || str_contains($estado, 'proceso') => 'En Proceso',
            $codigo === 0 || $codigo === '0' || str_contains($estado, 'no encontrado') => 'No encontrado',
            !empty($r['error']) || ($r['_http'] ?? 200) >= 400 => 'Rechazado',
            default => 'Desconocido',
        };
    }

    public static function messages(array $r): array
    {
        $messages = [];
        foreach ((array) ($r['mensajes'] ?? []) as $m) {
            $messages[] = is_array($m) ? trim(($m['codigo'] ?? '') . ' ' . ($m['valor'] ?? json_encode($m, JSON_UNESCAPED_UNICODE))) : (string) $m;
        }
        foreach (['error', 'mensaje', 'message', 'title'] as $field) {
            if (!empty($r[$field]) && is_string($r[$field])) {
                $messages[] = $r[$field];
            }
        }
        if (!empty($r['errors']) && is_array($r['errors'])) {
            foreach ($r['errors'] as $field => $list) {
                $messages[] = $field . ': ' . implode(' ', (array) $list);
            }
        }

        return array_values(array_unique(array_filter($messages)));
    }

    private function sheet(array $sheets, string $name): array
    {
        foreach ($sheets as $sheet => $rows) {
            if (strcasecmp(trim($sheet), $name) === 0) {
                return $rows;
            }
        }

        return [];
    }

    private function write(string $path, string $content): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $content);
    }

    private function stateFile(): string
    {
        return $this->workDir . DIRECTORY_SEPARATOR . 'estado.json';
    }

    private function saveState(): void
    {
        file_put_contents($this->stateFile(), json_encode($this->state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
