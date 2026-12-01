<?php

declare(strict_types=1);

namespace App\Modules\Academico\Http\Requests;

use App\Modules\Academico\Domain\Enums\TipoDeAmbiente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CrearAmbienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:2', 'max:30'],
            'tipo' => ['required', 'string', Rule::in(TipoDeAmbiente::valores())],
            'edificio_id' => ['nullable', 'integer', Rule::exists('edificios', 'id')],
            'facultad_id' => ['nullable', 'integer', Rule::exists('facultades', 'id')],
            'piso' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Indique el nombre.',
            'nombre.min' => 'El nombre es muy corto.',
            'nombre.max' => 'El nombre no puede pasar de 30 caracteres.',
            'tipo.required' => 'Elija el tipo.',
            'tipo.in' => 'El tipo no es válido.',
            'edificio_id.exists' => 'El edificio no existe.',
            'facultad_id.exists' => 'La facultad no existe.',
            'piso.max' => 'El piso no puede pasar de 40 caracteres.',
        ];
    }

    public function nombre(): string
    {
        $valor = $this->validated('nombre');

        return is_string($valor) ? $valor : '';
    }

    public function tipo(): TipoDeAmbiente
    {
        $valor = $this->validated('tipo');

        return TipoDeAmbiente::from(is_string($valor) ? $valor : 'AULA');
    }

    public function edificioId(): ?int
    {
        $valor = $this->validated('edificio_id');

        return is_numeric($valor) ? (int) $valor : null;
    }

    public function facultadId(): ?int
    {
        $valor = $this->validated('facultad_id');

        return is_numeric($valor) ? (int) $valor : null;
    }

    public function piso(): ?string
    {
        $valor = $this->validated('piso');

        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }
}
