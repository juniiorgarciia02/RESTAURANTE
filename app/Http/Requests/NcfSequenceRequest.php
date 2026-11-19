<?php

namespace App\Http\Requests;

use App\Models\NcfSequence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class NcfSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $max = str_repeat('9', NcfSequence::sequenceDigits((string) $this->ncf_type));

        return [
            'ncf_type' => 'required|in:' . implode(',', array_keys(NcfSequence::TYPES)),
            'range_from' => 'required|integer|min:1|max:' . $max,
            'range_to' => 'required|integer|gt:range_from|max:' . $max,
            'expiration_date' => 'required|date|after:today',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {

            if ($validator->errors()->hasAny(['ncf_type', 'range_from', 'range_to'])) {
                return;
            }

            $overlaps = NcfSequence::where('ncf_type', $this->ncf_type)
                ->where('range_from', '<=', $this->range_to)
                ->where('range_to', '>=', $this->range_from)
                ->exists();

            if ($overlaps) {
                $validator->errors()->add(
                    'range_from',
                    'Este rango se solapa con números ya asignados a otro rango del mismo tipo (aunque esté desactivado o vencido). Elige números que no se hayan usado antes.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'ncf_type.required' => 'Debe seleccionar un tipo de comprobante.',
            'ncf_type.in' => 'El tipo de comprobante seleccionado no es válido.',
            'range_from.required' => 'Debe indicar el número inicial del rango.',
            'range_from.integer' => 'El número inicial debe ser un número entero.',
            'range_from.min' => 'El número inicial debe ser mayor a 0.',
            'range_to.required' => 'Debe indicar el número final del rango.',
            'range_to.integer' => 'El número final debe ser un número entero.',
            'range_to.gt' => 'El número final debe ser mayor que el número inicial.',
            'range_from.max' => 'El número inicial es demasiado grande.',
            'range_to.max' => 'El número final es demasiado grande.',
            'expiration_date.required' => 'Debe indicar la fecha de vencimiento.',
            'expiration_date.date' => 'La fecha de vencimiento no es válida.',
            'expiration_date.after' => 'La fecha de vencimiento debe ser posterior a hoy.',
        ];
    }
}
