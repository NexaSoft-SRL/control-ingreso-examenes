<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * El aula que se abre en el examen.
 */
final class AbrirAulaRequest extends FormRequest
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
            'aula_id' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'aula_id.required' => 'Elija el aula.',
            'aula_id.integer' => 'El aula no es válida.',
        ];
    }

    public function aulaId(): int
    {
        return $this->integer('aula_id');
    }
}
