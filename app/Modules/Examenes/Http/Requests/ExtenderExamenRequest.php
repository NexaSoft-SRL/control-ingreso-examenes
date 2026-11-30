<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Los minutos que se suman a un examen que se alarga.
 */
final class ExtenderExamenRequest extends FormRequest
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
            'minutos' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'minutos.required' => 'Indique cuántos minutos.',
            'minutos.integer' => 'Los minutos no son válidos.',
        ];
    }

    public function minutos(): int
    {
        return $this->integer('minutos');
    }
}
