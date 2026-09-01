<?php

namespace Database\Factories;

use App\Models\PerfilInteresse;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PerfilInteresse>
 */
class PerfilInteresseFactory extends Factory
{
    protected $model = PerfilInteresse::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nome_perfil' => fake()->words(2, true),
            'descricao_texto' => fake()->paragraph(),
            'embedding' => null,
            'threshold_similaridade' => 0.75,
            'ativo' => true,
        ];
    }
}
