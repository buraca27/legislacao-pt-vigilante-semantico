<?php

namespace Database\Factories;

use App\Models\Publicacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Publicacao>
 */
class PublicacaoFactory extends Factory
{
    protected $model = Publicacao::class;

    public function definition(): array
    {
        return [
            'eli_id' => 'DRE-DL-'.$this->faker->unique()->numberBetween(1, 999999).'-2024',
            'tipo' => 'decreto-lei',
            'serie' => 'I',
            'data_publicacao' => $this->faker->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'titulo' => 'Decreto-Lei de teste '.$this->faker->words(3, true),
            'texto_completo' => $this->faker->paragraphs(3, true),
            'hash_commit_origem' => $this->faker->sha1(),
            'origem_path' => 'pt/fixture.md',
            'embedding' => null,
            'processado_em' => null,
            'erro_processamento' => null,
            'tentativas_embedding' => 0,
        ];
    }
}
