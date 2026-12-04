<?php

namespace Src\Application\Flow\Services;

use Src\Domain\Flow\Entities\CasoFlow;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Release\Services\ClassificadorVersao;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Localiza um caso do Flow pelo número (e, opcionalmente, pela versão da release). */
final class LocalizadorCasoFlow
{
    public function __construct(
        private readonly CasoFlowRepositoryInterface $casos,
        private readonly ReleaseRepositoryInterface $releases,
    ) {
    }

    public function porNumero(int $numero, ?string $versao = null): CasoFlow
    {
        $releaseId = null;
        if ($versao !== null && trim($versao) !== '') {
            $v = ClassificadorVersao::classificar($versao)['versao'];
            $release = $this->releases->buscarPorVersao((string) config('flow.produto'), $v);
            if ($release === null) {
                // pode ter sido importado com outro nome de produto
                foreach ($this->releases->listar() as $r) {
                    if ($r->versao() === $v) {
                        $release = $r;
                        break;
                    }
                }
            }
            $releaseId = ($release ?? throw new EntidadeNaoEncontradaException("Release \"{$versao}\" não encontrada. Importe os casos com importar_casos_flow."))->id();
        }

        return $this->casos->buscarPorNumero($numero, $releaseId)
            ?? throw new EntidadeNaoEncontradaException("Caso do Flow #{$numero} não encontrado" . ($versao ? " na release {$versao}" : '') . '. Importe os casos da versão com importar_casos_flow.');
    }

    public function porId(int $id): CasoFlow
    {
        return $this->casos->buscarPorId($id) ?? throw EntidadeNaoEncontradaException::para('Caso do Flow', $id);
    }
}
