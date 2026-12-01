<?php

namespace Src\Application\Ia\UseCases;

use Src\Domain\IntegracaoMcp\Repositories\ConexaoMcpRepositoryInterface;
use Src\Domain\IntegracaoMcp\Services\MapeadorCasosExternos;
use Src\Domain\IntegracaoMcp\ValueObjects\ResultadoFerramenta;
use Src\Domain\RegraNegocio\ValueObjects\CasoExtraido;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;
use Src\Infrastructure\IA\ClienteIaComMcp;
use Src\Infrastructure\Mcp\OAuthMcp;
use Src\Infrastructure\Persistence\Eloquent\Models\ProvedorIaModel;

/**
 * "Agente": uma IA (Claude, GPT ou compatível) que já tem acesso a servidores MCP responde a um pedido do usuário
 * usando as ferramentas deles. Opcionalmente a resposta vira casos de teste candidatos para importar nos planos.
 */
final class AgenteIa
{
    private const INSTRUCAO_CASOS = <<<'TXT'


Responda SOMENTE com JSON válido, sem texto antes ou depois, neste formato:
{"casos":[{"id":"código ou id de origem","titulo":"...","pre_condicoes":"...","passos":["..."],"resultado_esperado":"...","prioridade":"baixa|media|alta|critica"}]}
TXT;

    public function __construct(
        private readonly ConexaoMcpRepositoryInterface $conexoes,
        private readonly OAuthMcp $oauth,
        private readonly ClienteIaComMcp $cliente,
        private readonly MapeadorCasosExternos $mapeador,
    ) {
    }

    public function listar(): array
    {
        return ProvedorIaModel::orderBy('nome')->get()->map->paraArray()->all();
    }

    public function salvar(?int $id, array $d): array
    {
        $m = $id ? (ProvedorIaModel::find($id) ?? throw EntidadeNaoEncontradaException::para('Provedor de IA', $id)) : new ProvedorIaModel();
        $m->fill([
            'nome' => trim($d['nome']), 'tipo' => $d['tipo'], 'modelo' => trim($d['modelo']),
            'base_url' => ($d['base_url'] ?? '') !== '' ? rtrim($d['base_url'], '/') : null,
            'ativo' => (bool) ($d['ativo'] ?? true),
        ]);
        if (! empty($d['api_key'])) {
            $m->api_key = $d['api_key'];
        } elseif (! $m->exists) {
            throw new DomainException('Informe a chave de API do provedor.');
        }
        $m->save();

        return $m->paraArray();
    }

    public function excluir(int $id): void
    {
        ProvedorIaModel::whereKey($id)->delete();
    }

    /**
     * @param  int[]  $conexaoIds
     * @return array{texto: string, ferramentas: string[], casos: ?array}
     */
    public function consultar(int $provedorId, array $conexaoIds, string $prompt, bool $extrairCasos): array
    {
        $provedor = ProvedorIaModel::find($provedorId) ?? throw EntidadeNaoEncontradaException::para('Provedor de IA', $provedorId);
        if (! $provedor->ativo) {
            throw new DomainException('O provedor de IA está desativado.');
        }

        $servidores = [];
        foreach ($conexaoIds as $id) {
            $c = $this->conexoes->buscarPorId((int) $id) ?? throw EntidadeNaoEncontradaException::para('Conexão MCP', (int) $id);
            $c->garantirAtiva();
            $servidores[] = [
                'nome' => trim(preg_replace('/[^a-z0-9_-]+/', '-', strtolower($c->nome())), '-') ?: "mcp-{$c->id()}",
                'url' => $c->url(),
                'token' => $c->token() ?: $this->oauth->tokenValido($c),
            ];
        }

        try {
            $r = $this->cliente->consultar($provedor, $servidores, $prompt . ($extrairCasos ? self::INSTRUCAO_CASOS : ''));
        } catch (\RuntimeException $e) {
            throw new DomainException($e->getMessage());
        }

        $casos = null;
        if ($extrairCasos) {
            $json = $this->extrairJson($r['texto']);
            $casos = array_map(fn (CasoExtraido $c) => $c->toArray(), $this->mapeador->mapear(new ResultadoFerramenta([$json], null, false)));
        }

        return $r + ['casos' => $casos];
    }

    /** Tira cercas ```json e texto em volta, devolvendo só o JSON. */
    private function extrairJson(string $texto): string
    {
        if (preg_match('/```(?:json)?\s*(.+?)```/su', $texto, $m)) {
            $texto = $m[1];
        }
        $ini = min(array_filter([strpos($texto, '{'), strpos($texto, '[')], fn ($p) => $p !== false) ?: [0]);
        $fim = max(strrpos($texto, '}') ?: 0, strrpos($texto, ']') ?: 0);

        return trim(substr($texto, $ini, max(0, $fim - $ini + 1)));
    }
}
