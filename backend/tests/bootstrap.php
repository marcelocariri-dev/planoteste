<?php

// Garante que os testes NUNCA usem o banco de desenvolvimento (MySQL do docker):
// o ambiente real do container define DB_* e tem precedência sobre o phpunit.xml.
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => ''] as $chave => $valor) {
    putenv("{$chave}={$valor}");
    $_ENV[$chave] = $valor;
    $_SERVER[$chave] = $valor;
}

require __DIR__.'/../vendor/autoload.php';
