<?php

namespace Src\Application\Release\UseCases;

use DateTimeImmutable;
use Src\Application\Release\Services\ParametrosQaPadrao;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\Flow\Entities\CasoFlow;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Flow\Services\MapeadorStatusFlow;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Release\Entities\Release;
use Src\Domain\Release\Enums\TipoRelease;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Release\Services\ClassificadorVersao;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Importa (idempotente) os casos do Flow de uma versão, lidos pela IA no SoftFlow: cria/atualiza a release, o plano de teste
 * da release (com parâmetros de QA padrão) e os casos do Flow. Nunca sobrescreve status de QA nem critérios.
 */
final class ImportarCasosFlow
{
    public function __construct(
        private readonly ReleaseRepositoryInterface $releases,
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly CasoFlowRepositoryInterface $casosFlow,
        private readonly ParametrosQaPadrao $padrao,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    /**
     * @param array{versao: string, flow_versao_id?: ?int, produto?: ?string, flow_produto_id?: ?int, data_prevista?: ?string, casos: array<int, array<string, mixed>>} $dados
     * @return array{release: array, plano_id: int, casos_criados: int, casos_atualizados: int, fora_da_lista: int[], url: string}
     */
    public function executar(array $dados): array
    {
        $itens = array_values((array) ($dados['casos'] ?? []));
        if ($itens === []) {
            throw new DomainException('Informe ao menos um caso do Flow para importar.');
        }
        $classe = ClassificadorVersao::classificar((string) ($dados['versao'] ?? ''));
        $produto = trim((string) ($dados['produto'] ?? '')) ?: (string) config('flow.produto', 'SOFTCOMSHOP');
        $produtoId = isset($dados['flow_produto_id']) ? (int) $dados['flow_produto_id'] : ((int) config('flow.produto_id') ?: null);
        $versaoFlowId = isset($dados['flow_versao_id']) ? (int) $dados['flow_versao_id'] : null;
        $prevista = $this->data($dados['data_prevista'] ?? null);

        // validação completa antes de gravar
        $normalizados = [];
        foreach ($itens as $i => $item) {
            $item = (array) $item;
            $numero = (int) ($item['numero'] ?? 0);
            if ($numero <= 0) {
                throw new DomainException('Caso #' . ($i + 1) . ': informe o número do caso do Flow.');
            }
            if (isset($normalizados[$numero])) {
                throw new DomainException("Caso #{$numero} aparece repetido na lista.");
            }
            $normalizados[$numero] = $item;
        }

        return $this->transacao->executar(function () use ($classe, $produto, $produtoId, $versaoFlowId, $prevista, $normalizados) {
            $release = $this->releases->buscarPorVersao($produto, $classe['versao']);
            if ($release === null) {
                $release = Release::criar($produto, $classe, $produtoId, $versaoFlowId, $prevista);
            } else {
                $release->definirIdsDoFlow($produtoId, $versaoFlowId);
                $release->atualizarDatas($prevista);
            }
            $release->registrarImportacao();
            $release = $this->releases->salvar($release);

            $plano = $this->planos->buscarPorRelease($release->id());
            if ($plano === null) {
                $rotulo = match ($release->tipo()) {
                    TipoRelease::RELEASE => 'Release',
                    TipoRelease::HOTFIX => 'Hotfix',
                    TipoRelease::OUTRO => 'Versão',
                };
                $plano = $this->planos->salvar(PlanoTeste::criarRelease(
                    "{$rotulo} {$release->versao()}", $release->id(), $release->versao(), $release->produto(), $this->padrao->paraRelease($release),
                ));
            }

            $criados = $atualizados = 0;
            $agora = new DateTimeImmutable();
            $existentes = [];
            foreach ($this->casosFlow->listarPorRelease($release->id()) as $c) {
                $existentes[$c->numero()] = $c;
            }
            $mapa = MapeadorStatusFlow::dasConfiguracoes();
            $urlBase = rtrim((string) config('flow.url_casos'), '/');

            foreach ($normalizados as $numero => $item) {
                $statusFlow = trim((string) ($item['status_flow'] ?? ''));
                $dadosCaso = [
                    'numero' => $numero,
                    'resumo' => $item['resumo'] ?? '',
                    'status_flow' => $statusFlow,
                    'status_flow_id' => $item['status_flow_id'] ?? $mapa->idPorNome($statusFlow),
                    'tipo' => $this->tipoAbertura($item['tipo'] ?? null),
                    'modulo' => $item['modulo'] ?? null,
                    'dev' => $item['dev'] ?? null,
                    'qa' => $item['qa'] ?? null,
                    'importancia' => $item['importancia'] ?? null,
                    'aberto_em' => $this->data($item['aberto_em'] ?? null),
                    'url' => $item['url'] ?? "{$urlBase}/{$numero}",
                    'versao_flow' => $release->versao(),
                ];

                if (isset($existentes[$numero])) {
                    $caso = $existentes[$numero];
                    $caso->atualizarDoFlow($dadosCaso, $agora);
                    $caso->definirPlano($plano->id());
                    $atualizados++;
                } else {
                    $caso = CasoFlow::criar($release->id(), $plano->id(), $dadosCaso, $agora);
                    $criados++;
                }
                $this->casosFlow->salvar($caso);
            }

            return [
                'release' => $release->toArray(),
                'plano_id' => $plano->id(),
                'casos_criados' => $criados,
                'casos_atualizados' => $atualizados,
                // casos que já estavam na release e não vieram nesta importação (só informativo; nada é removido)
                'fora_da_lista' => array_values(array_diff(array_keys($existentes), array_keys($normalizados))),
                'url' => rtrim((string) config('app.frontend_url', 'http://localhost:5180'), '/') . '/planos/' . $plano->id(),
            ];
        });
    }

    private function tipoAbertura(mixed $tipo): ?string
    {
        $t = mb_strtoupper(trim((string) $tipo));

        return $t === '' ? null : (in_array($t, ['CASO', 'REPORT'], true) ? $t : throw new DomainException('Tipo do caso inválido. Use CASO ou REPORT.'));
    }

    /** Aceita AAAA-MM-DD ou DD/MM/AAAA. */
    private function data(mixed $valor): ?string
    {
        $v = trim((string) $valor);
        if ($v === '') {
            return null;
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)) {
            $v = "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
            throw new DomainException("Data inválida: \"{$valor}\". Use AAAA-MM-DD ou DD/MM/AAAA.");
        }

        return $v;
    }
}
