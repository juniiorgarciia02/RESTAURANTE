<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => 'required|max:150',
            'phone' => ['nullable', 'max:20', new \App\Rules\DominicanPhone()],
            'email' => 'nullable|email|max:150',
            'document_type' => 'nullable|in:cedula,rnc,pasaporte',
            'document_number' => [
                'nullable',
                'max:30',
                function ($attribute, $value, $fail) {
                    if (!$value) {
                        return;
                    }

                    $digits = preg_replace('/\D/', '', (string) $value);

                    if ($this->document_type === 'rnc' && strlen($digits) !== 9) {
                        $fail('El RNC debe tener 9 dígitos.');
                    }

                    if ($this->document_type === 'cedula' && strlen($digits) !== 11) {
                        $fail('La cédula debe tener 11 dígitos.');
                    }
                },
            ],
            'address' => 'nullable|max:500',
            'credit_limit' => 'nullable|numeric|min:0',
            'credit_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|max:1000',
            'active' => 'boolean',
            'wholesale' => 'boolean',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'document_number' => $this->document_type === 'pasaporte'
                ? $this->document_number
                : (preg_replace('/\D/', '', (string) $this->document_number) ?: null),
            'credit_limit' => $this->credit_limit ?? 0,
            'credit_days' => $this->credit_days ?? 30,
            'active' => $this->boolean('active'),
            'wholesale' => $this->boolean('wholesale'),
        ]);
    }
}