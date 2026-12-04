<?php

namespace Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Src\Domain\Release\Services\ClassificadorVersao;
use Src\Domain\Shared\Exceptions\DomainException;

class ClassificadorVersaoTest extends TestCase
{
    public function test_release_hotfix_e_outro(): void
    {
        $this->assertSame(
            ['versao' => '3.08.00', 'versao_git' => '03.08.00', 'tipo' => 'release', 'branch' => 'release/03.08.00'],
            ClassificadorVersao::classificar('3.08.00'),
        );
        $this->assertSame(
            ['versao' => '3.07.02', 'versao_git' => '03.07.02', 'tipo' => 'hotfix', 'branch' => 'hotfix/03.07.02'],
            ClassificadorVersao::classificar('3.07.02'),
        );
        $this->assertSame(['versao' => 'BUG', 'versao_git' => null, 'tipo' => 'outro', 'branch' => null], ClassificadorVersao::classificar('BUG'));
    }

    public function test_normaliza_a_forma_do_branch_para_a_do_flow(): void
    {
        $this->assertSame('3.07.02', ClassificadorVersao::classificar('03.07.02')['versao']);
        $this->assertSame('hotfix', ClassificadorVersao::classificar(' 03.07.02 ')['tipo']);
    }

    public function test_versao_vazia(): void
    {
        $this->expectException(DomainException::class);
        ClassificadorVersao::classificar('  ');
    }
}
