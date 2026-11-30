<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * El motivo por el que no se tomo el examen.
 */
final class PostergarExamenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Indique el motivo.',
            'motivo.string' => 'El motivo no es válido.',
            'motivo.max' => 'El motivo admite hasta 500 caracteres.',
        ];
    }

    public function motivo(): string
    {
        return $this->string('motivo')->toString();
    }
}
