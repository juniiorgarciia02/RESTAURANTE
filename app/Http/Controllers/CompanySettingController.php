<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CompanySetting;
use App\Services\Ecf\Dgii\XmlSigner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanySettingController extends Controller
{
    public function index()
    {
        $companySetting = CompanySetting::first();

        if (!$companySetting) {
            return redirect()->route('company-settings.create');
        }

        return view('company-settings.show', compact('companySetting'));
    }

    public function create()
    {
        $companySetting = new CompanySetting();

        return view('company-settings.create', compact('companySetting'));
    }

    private function validated(Request $request): array
    {
        $request->merge(['rnc' => preg_replace('/\D/', '', (string) $request->rnc) ?: null]);

        $data = $request->validate([
            'name' => 'required|max:255',
            'commercial_name' => 'nullable|max:255',
            'rnc' => [($request->boolean('ncf_enabled') || $request->boolean('ecf_enabled')) ? 'required' : 'nullable', 'regex:/^(\d{9}|\d{11})$/'],
            'currency' => 'nullable|max:3',
            'phone' => 'nullable|max:50',
            'email' => 'nullable|email',
            'website' => 'nullable|max:255',
            'address' => 'nullable',
            'facebook' => 'nullable|max:255',
            'instagram' => 'nullable|max:255',
            'receipt_footer' => 'nullable',
            'logo' => 'nullable|image|max:2048',
            'scale_barcode_prefix' => 'nullable|digits_between:1,2',
            'scale_item_code_length' => 'nullable|integer|between:4,6',
            'scale_value_type' => 'nullable|in:weight,price',
            'scale_value_decimals' => 'nullable|integer|between:0,4',
            'ecf_provider' => 'nullable|in:sandbox,http,dgii',
            'ecf_environment' => 'nullable|in:test,cert,prod',
            'ecf_api_url' => 'nullable|required_if:ecf_provider,http|url|max:255',
            'ecf_api_key' => 'nullable|string|max:2000',
            'ecf_certificate' => 'nullable|file|max:100',
            'ecf_certificate_password' => 'nullable|string|max:200',
            'closed_until' => 'nullable|date|before:today',
            'inventory_mode' => 'nullable|in:none,recipes',
            'service_charge_rate' => 'nullable|numeric|min:0|max:100',
            'kitchen_output' => 'nullable|in:screen,printer,both',
            'bar_output' => 'nullable|in:screen,printer,both',
        ], [
            'closed_until.before' => 'Solo se pueden cerrar períodos pasados (la fecha debe ser anterior a hoy).',
            'ecf_api_url.required_if' => 'Indique la URL de la API del PSFE.',
            'rnc.regex' => 'El RNC debe tener 9 dígitos (o 11 si es persona física).',
            'rnc.required' => 'El RNC de la empresa es obligatorio para emitir comprobantes fiscales.',
        ]);

        if (($data['ecf_environment'] ?? null) === 'prod' && ($data['ecf_provider'] ?? 'sandbox') === 'sandbox') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ecf_provider' => 'En producción elija "DGII directo" o un PSFE; el simulador no envía nada a la DGII.',
            ]);
        }

        unset($data['ecf_certificate']);
        $data = array_merge($data, $this->certificate($request, $data['ecf_provider'] ?? 'sandbox'));

        $data['currency'] = $data['currency'] ?? 'DOP';
        $data['ecf_provider'] = $data['ecf_provider'] ?? 'sandbox';
        $data['ecf_environment'] = $data['ecf_environment'] ?? 'test';

        // Clave vacía = conservar la guardada
        if (blank($data['ecf_api_key'] ?? null)) {
            unset($data['ecf_api_key']);
        }
        $data['ncf_enabled'] = $request->boolean('ncf_enabled');
        $data['ecf_enabled'] = $request->boolean('ecf_enabled');
        $data['allow_negative_stock'] = $request->boolean('allow_negative_stock');
        $data['scale_barcode_enabled'] = $request->boolean('scale_barcode_enabled');
        $data['scale_barcode_prefix'] = $data['scale_barcode_prefix'] ?? '2';
        $data['scale_item_code_length'] = $data['scale_item_code_length'] ?? 5;
        $data['scale_value_type'] = $data['scale_value_type'] ?? 'weight';
        $data['scale_value_decimals'] = $data['scale_value_decimals'] ?? 3;
        $data['inventory_mode'] = $data['inventory_mode'] ?? 'none';
        $data['service_charge_rate'] = $data['service_charge_rate'] ?? 10;
        $data['kitchen_output'] = $data['kitchen_output'] ?? 'screen';
        $data['bar_output'] = $data['bar_output'] ?? 'screen';

        if ($data['ecf_enabled'] && !$data['ncf_enabled']) {
            $data['ncf_enabled'] = true; // e-CF implica facturar con comprobante
        }

        return $data;
    }

    /**
     * Certificado digital para el envío directo a la DGII: se comprueba que abra con
     * la contraseña y que esté vigente ANTES de guardarlo. Contraseña vacía = conservar.
     */
    private function certificate(Request $request, string $provider): array
    {
        $current = CompanySetting::first();
        $password = (string) $request->input('ecf_certificate_password', '');
        $fail = fn (string $message) => throw \Illuminate\Validation\ValidationException::withMessages(['ecf_certificate' => $message]);

        if (!$request->hasFile('ecf_certificate')) {
            if ($provider === 'dgii' && !$current?->ecf_certificate_path) {
                $fail('Suba el certificado digital (.p12) para enviar directo a la DGII.');
            }

            // Cambió solo la contraseña: se prueba con el certificado guardado
            if ($password !== '' && $current?->ecf_certificate_path) {
                try {
                    XmlSigner::fromPkcs12(Storage::disk('local')->path($current->ecf_certificate_path), $password);
                } catch (\InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }

                return ['ecf_certificate_password' => $password];
            }

            return [];
        }

        $file = $request->file('ecf_certificate');
        if (!in_array(strtolower($file->getClientOriginalExtension()), ['p12', 'pfx'], true)) {
            $fail('El certificado debe ser un archivo .p12 o .pfx.');
        }

        $password = $password !== '' ? $password : (string) $current?->ecf_certificate_password;

        try {
            $info = XmlSigner::fromPkcs12($file->getRealPath(), $password)->info();
        } catch (\InvalidArgumentException $e) {
            $fail($e->getMessage());
        }

        if ($info['vencido']) {
            $fail('El certificado venció el ' . $info['hasta']->format('d/m/Y') . ' (o todavía no es válido).');
        }

        $path = 'ecf/certificado-' . now()->format('YmdHis') . '.p12';
        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

        if ($current?->ecf_certificate_path && $current->ecf_certificate_path !== $path) {
            Storage::disk('local')->delete($current->ecf_certificate_path);
        }

        ActivityLog::record('company.ecf_certificate', 'Cargó el certificado digital de ' . $info['nombre'] . ' (vence ' . $info['hasta']->format('d/m/Y') . ')', $current);

        return ['ecf_certificate_path' => $path, 'ecf_certificate_password' => $password];
    }

    /**
     * Probador de etiquetas de balanza: interpreta un código con la
     * configuración que está en pantalla (aunque no se haya guardado).
     */
    public function scaleTest(Request $request, \App\Services\ProductLookupService $lookup)
    {
        $config = $request->validate([
            'code' => 'required|string|max:20',
            'prefix' => 'required|digits_between:1,2',
            'item_length' => 'required|integer|between:4,6',
            'value_type' => 'required|in:weight,price',
            'decimals' => 'required|integer|between:0,4',
        ]);

        $result = $lookup->parseScaleLabel($config['code'], [
            'prefix' => (string) $config['prefix'],
            'item_length' => (int) $config['item_length'],
            'value_type' => $config['value_type'],
            'decimals' => (int) $config['decimals'],
        ]);

        if (isset($result['product'])) {
            $product = $result['product'];
            $result['product'] = $product->name;
            $result['unit'] = $product->unit;
            $result['total'] = round($result['quantity'] * (float) $product->sale_price, 2);
        }

        return response()->json($result);
    }

    public function store(Request $request)
    {
        if (CompanySetting::exists()) {
            return redirect()->route('company-settings.index');
        }

        $data = $this->validated($request);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('company', 'public');
        }

        CompanySetting::create($data);

        return redirect()
            ->route('company-settings.index')
            ->with('success', 'Datos de la empresa guardados correctamente.');
    }

    public function show(CompanySetting $companySetting)
    {
        return view('company-settings.show', compact('companySetting'));
    }

    public function edit(CompanySetting $companySetting)
    {
        return view('company-settings.edit', compact('companySetting'));
    }

    public function update(Request $request, CompanySetting $companySetting)
    {
        $data = $this->validated($request);
        $ncfWasEnabled = $companySetting->ncf_enabled;
        $ecfWasEnabled = $companySetting->ecf_enabled;

        if ($request->hasFile('logo')) {

            if ($companySetting->logo) {
                Storage::disk('public')->delete($companySetting->logo);
            }

            $data['logo'] = $request->file('logo')->store('company', 'public');
        }

        $companySetting->update($data);

        if ($ncfWasEnabled !== $data['ncf_enabled']) {
            ActivityLog::record(
                'company.ncf_toggle',
                $data['ncf_enabled']
                    ? 'Activó la facturación con Comprobantes Fiscales (NCF)'
                    : 'Desactivó la facturación con Comprobantes Fiscales (NCF)',
                $companySetting
            );
        }

        if ($ecfWasEnabled !== $data['ecf_enabled']) {
            ActivityLog::record(
                'company.ecf_toggle',
                $data['ecf_enabled'] ? 'Activó la facturación electrónica (e-CF)' : 'Desactivó la facturación electrónica (e-CF)',
                $companySetting
            );
        }

        return redirect()
            ->route('company-settings.index')
            ->with('success', 'Datos actualizados correctamente.');
    }
}
