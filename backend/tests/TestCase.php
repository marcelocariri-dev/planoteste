<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Trava de segurança: RefreshDatabase apagaria o banco de desenvolvimento.
        if (config('database.default') !== 'sqlite') {
            throw new \RuntimeException('Testes só podem rodar em sqlite (em memória); abortado para proteger o banco de dev.');
        }
    }
}
