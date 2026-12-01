<?php

namespace Tests\Unit\Domain;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\RegraNegocio\Entities\RegraNegocio;
use Src\Domain\RegraNegocio\Enums\DecisaoValidacao as D;
use Src\Domain\RegraNegocio\Enums\PapelValidador as P;
use Src\Domain\RegraNegocio\Enums\TipoMarcador;
use Src\Domain\RegraNegocio\Enums\TipoRegra;
use Src\Domain\RegraNegocio\Services\ExtratorMarcadores;

class ExtratorAninhadoTest extends TestCase
{
    private const TEXTO = <<<'MD'
    ## Regras
    ::: regra #RN01 Limite por perfil
    Padrão 5%
    :::

    ::: caso #CT-01 [critica] Desconto acima do limite
    Pré-condições: operador com limite de 5%
    Passos:
    1. Aplicar 10%
    Resultado esperado: pede senha do gerente
    ::: regra
    Só gerente autoriza
    :::
    ::: criterio Log de autorização
    Registra quem autorizou
    :::
    ::: excecao Contingência
    Senha validada localmente
    :::
    ::: duvida
    Limite por item ou total?
    :::
    :::

    ::: caso [alta] #CT-02 Desconto dentro do limite
    Passos: aplicar 5%
    :::
    ::: caso Sem número
    Passos: x
    MD;

    public function test_tags_dentro_do_caso_e_numero(): void
    {
        $extrator = new ExtratorMarcadores();

        $arvore = $extrator->arvore(self::TEXTO);
        $this->assertCount(4, $arvore); // regra solta + 3 casos
        $this->assertSame('RN01', $arvore[0]->numero);
        $this->assertSame('CT-01', $arvore[1]->numero);
        $this->assertCount(4, $arvore[1]->filhos);
        $this->assertSame('CT-02', $arvore[2]->numero); // número depois da prioridade
        $this->assertSame(Prioridade::ALTA, $arvore[2]->prioridade);
        $this->assertNull($arvore[3]->numero);

        $plana = $extrator->extrair(self::TEXTO);
        $this->assertCount(8, $plana);
        $filhos = array_values(array_filter($plana, fn ($m) => $m->linhaPai !== null));
        $this->assertCount(4, $filhos);
        $this->assertSame($arvore[1]->linha, $filhos[0]->linhaPai);
        $this->assertSame(TipoMarcador::DUVIDA, $filhos[3]->tipo);

        [$c1, $c2, $c3] = $extrator->casos(self::TEXTO);

        $this->assertSame('CT-01', $c1->numero);
        $this->assertSame('CT-01 - Desconto acima do limite', $c1->tituloComNumero());
        $this->assertSame("operador com limite de 5%\nRegra: Só gerente autoriza", $c1->preCondicoes);
        $this->assertSame("1. Aplicar 10%\nExceção: Contingência\nSenha validada localmente", $c1->passos);
        $this->assertSame("pede senha do gerente\nCritério de aceite: Log de autorização\nRegistra quem autorizou", $c1->resultadoEsperado);
        $this->assertSame(['Limite por item ou total?'], $c1->duvidas);
        $this->assertStringNotContainsString('Limite por item', $c1->passos . $c1->resultadoEsperado . $c1->preCondicoes);

        $this->assertSame('aplicar 5%', $c2->passos);
        $this->assertSame('Sem número', $c3->tituloComNumero());
    }

    public function test_caso_nao_fechado_e_fechado_pelo_proximo_caso(): void
    {
        $casos = (new ExtratorMarcadores())->casos("::: caso A\nPassos: a\n::: criterio\nok\n:::\n::: caso B\nPassos: b\n:::");
        $this->assertCount(2, $casos);
        $this->assertSame("Critério de aceite: ok", $casos[0]->resultadoEsperado);
        $this->assertSame('b', $casos[1]->passos);
    }

    public function test_data_de_entrega_atrasada(): void
    {
        $regra = RegraNegocio::criar(1, 'X', TipoRegra::MELHORIA, 'texto', null, new DateTimeImmutable('2026-11-20'));
        $hoje = new DateTimeImmutable('2026-12-01');

        $this->assertTrue($regra->entregaAtrasada($hoje));
        $this->assertSame(-11, $regra->diasParaEntrega($hoje));

        // aprovada não conta como atrasada
        $regra->enviarParaValidacao();
        $regra->definirDataEntrega(new DateTimeImmutable('2026-12-10')); // pode mudar em validação
        $this->assertSame(9, $regra->diasParaEntrega($hoje));
        $regra->definirDataEntrega(new DateTimeImmutable('2026-11-01'));
        $regra->registrarParecer(P::PM, D::APROVADO, 'Ana', null);
        $regra->registrarParecer(P::PO, D::APROVADO, 'Bia', null);
        $this->assertFalse($regra->entregaAtrasada($hoje));
    }
}
