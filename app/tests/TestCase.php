<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Os testes de feature não precisam dos assets compilados pelo Vite —
     * sem isto, qualquer resposta Inertia falha à procura de
     * public/build/manifest.json. Nunca deu erro em local porque esse
     * manifest já existia de builds anteriores do `npm run build`; só
     * apareceu ao correr o CI a sério, com um checkout limpo sem build
     * nenhum (ver README, secção de bugs reais).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
