<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePerfilInteresseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'nome_perfil' => ['required', 'string', 'max:255'],
            'descricao_texto' => ['required', 'string', 'min:10', 'max:2000'],
            'threshold_similaridade' => ['nullable', 'numeric', 'between:0,1'],
        ];
    }

    public function messages(): array
    {
        return [
            'descricao_texto.min' => 'Descreve o teu interesse com um pouco mais de detalhe (mínimo 10 caracteres) — é este texto que é comparado com cada publicação nova.',
            'descricao_texto.max' => 'A descrição não pode ultrapassar 2000 caracteres.',
        ];
    }
}
