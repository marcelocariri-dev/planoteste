<?php

namespace Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Src\Domain\RegraNegocio\Enums\TipoMarcador;
use Src\Domain\RegraNegocio\Services\ExtratorMarcadores;

class ExtratorCodigoTest extends TestCase
{
    private const TEXTO = <<<'MD'
    ::: caso #CT-01 [alta] Doação com CST 000
    Passos:
    1. Emitir a nota
    ::: regra Vínculo da flag
    Precisa informar o indicador
    ::: xml Estrutura esperada
      <IBSCBS>
        <CST>000</CST>
        <indDoacao>1</indDoacao>
    ::: nao e tag, e conteudo literal
      </IBSCBS>
    :::
    :::
    ::: json Retorno
    {"cClassTrib": "000001"}
    :::
    Resultado esperado: XML válido
    :::

    ::: xml
    <solto/>
    :::
    MD;

    public function test_xml_e_literal_e_aninha_em_regra_dentro_do_caso(): void
    {
        $arvore = (new ExtratorMarcadores())->arvore(self::TEXTO);
        $this->assertCount(2, $arvore);

        $caso = $arvore[0];
        $this->assertSame(TipoMarcador::CASO, $caso->tipo);
        $regra = $caso->filhos[0];
        $xml = $regra->filhos[0];
        $this->assertSame(TipoMarcador::XML, $xml->tipo);
        $this->assertSame('Estrutura esperada', $xml->titulo);
        $this->assertStringStartsWith('  <IBSCBS>', $xml->conteudo); // indentação preservada
        $this->assertStringContainsString('::: nao e tag', $xml->conteudo);
        $this->assertStringEndsWith('</IBSCBS>', $xml->conteudo);
        $this->assertSame(TipoMarcador::JSON, $caso->filhos[1]->tipo);
        $this->assertSame(TipoMarcador::XML, $arvore[1]->tipo);
    }

    public function test_codigo_vai_para_o_caso_como_bloco_markdown(): void
    {
        $caso = (new ExtratorMarcadores())->casos(self::TEXTO)[0];

        $this->assertStringContainsString("```xml\n  <IBSCBS>", $caso->preCondicoes);
        $this->assertStringContainsString('```json', $caso->passos);
        $this->assertStringContainsString('{"cClassTrib": "000001"}', $caso->passos);
        $this->assertCount(1, (new ExtratorMarcadores())->casos(self::TEXTO));
    }

    public function test_lista_plana_inclui_todos_os_niveis(): void
    {
        $tipos = array_map(fn ($m) => $m->tipo->value, (new ExtratorMarcadores())->extrair(self::TEXTO));
        $this->assertSame(['caso', 'regra', 'xml', 'json', 'xml'], $tipos);
    }
}
