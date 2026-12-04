<?php

namespace Src\Application\Flow\UseCases;

use Src\Application\CasoTeste\Services\CriadorCasosEmPlano;
use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\Codigo\Repositories\AnaliseCommitRepositoryInterface;
use Src\Domain\CasoTeste\Enums\OrigemCaso;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\CasoTeste\ValueObjects\ParametrosCaso;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Modulo\Repositories\ModuloRepositoryInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\RegraNegocio\ValueObjects\CasoExtraido;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;
use Src\Domain\Shared\Support\Texto;

/**
 * Registra (idempotente) os critérios de aceite e os casos de teste de um caso do Flow dentro do plano da release.
 * Casos de teste são deduplicados pela referência "flow:{versao}:{numero}:{CT-xx}".
 */
final class RegistrarCasosDoCasoFlow
{
    public function __construct(
        private readonly LocalizadorCasoFlow $localizador,
        private readonly CasoFlowRepositoryInterface $casosFlow,
        private readonly ReleaseRepositoryInterface $releases,
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ModuloRepositoryInterface $modulos,
        private readonly AnaliseCommitRepositoryInterface $analises,
        private readonly CriadorCasosEmPlano $criador,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    /**
     * @param array{caso: int, versao?: ?string, analise?: ?string, parecer?: ?string, modulo?: ?string, criterios_aceite: array, casos: array} $dados
     * @return array{caso_flow: array, plano_id: int, casos_criados: int, casos_ignorados: int, avisos: string[], url: string}
     */
    public function executar(array $dados): array
    {
        $criterios = array_values((array) ($dados['criterios_aceite'] ?? []));
        $casos = array_values((array) ($dados['casos'] ?? []));
        if ($criterios === []) {
            throw new DomainException('Informe ao menos um critério de aceite.');
        }
        if ($casos === []) {
            throw new DomainException('Informe ao menos um caso de teste.');
        }

        $caso = $this->localizador->porNumero((int) ($dados['caso'] ?? 0), $dados['versao'] ?? null);
        $release = $this->releases->buscarPorId($caso->releaseId()) ?? throw EntidadeNaoEncontradaException::para('Release', $caso->releaseId());
        $plano = $caso->planoId() ? $this->planos->buscarPorId($caso->planoId()) : $this->planos->buscarPorRelease($release->id());
        $plano ?? throw new EntidadeNaoEncontradaException("A release {$release->versao()} não tem plano de teste.");
        $plano->garantirEditavel();

        $moduloId = $this->moduloId($dados['modulo'] ?? null);

        $resultado = $this->transacao->executar(function () use ($caso, $plano, $release, $dados, $criterios, $casos, $moduloId) {
            $caso->mesclarCriterios($criterios);
            $caso->registrarAnalise($dados['analise'] ?? null, $dados['parecer'] ?? null, $moduloId);
            $caso->definirPlano($plano->id());
            $caso = $this->casosFlow->salvar($caso);

            $candidatos = $this->candidatos($casos, $caso);
            $res = $this->criador->executar(
                $candidatos,
                OrigemCaso::FLOW,
                fn (CasoExtraido $c) => mb_substr("flow:{$release->versao()}:{$caso->numero()}:" . ($c->numero ?? $c->idExterno), 0, 150),
                $plano->id(),
                null,
                $moduloId,
            );

            return ['caso' => $caso, 'res' => $res];
        });

        /** @var \Src\Domain\Flow\Entities\CasoFlow $salvo */
        $salvo = $resultado['caso'];
        $avisos = $this->avisos($salvo, $casos);

        return [
            'caso_flow' => $salvo->toArray(),
            'plano_id' => $plano->id(),
            'casos_criados' => $resultado['res']['criados'],
            'casos_ignorados' => $resultado['res']['ignorados'],
            'avisos' => $avisos,
            'url' => rtrim((string) config('app.frontend_url', 'http://localhost:5180'), '/') . '/planos/' . $plano->id(),
        ];
    }

    /** @return CasoExtraido[] */
    private function candidatos(array $casos, \Src\Domain\Flow\Entities\CasoFlow $caso): array
    {
        $lista = [];
        foreach ($casos as $i => $c) {
            $c = (array) $c;
            $titulo = trim((string) ($c['titulo'] ?? ''));
            if ($titulo === '') {
                throw new DomainException('Caso de teste #' . ($i + 1) . ': informe o título.');
            }

            $codigos = [];
            foreach ((array) ($c['criterios'] ?? []) as $codigo) {
                $n = \Src\Domain\PlanoTeste\ValueObjects\CriteriosAceite::normalizarCodigo((string) $codigo);
                if ($n === null) {
                    continue;
                }
                if (! $caso->possuiCriterio($n)) {
                    throw new DomainException(sprintf('Caso de teste "%s" referencia o critério "%s", que não existe no caso #%d. Códigos disponíveis: %s.',
                        $titulo, $codigo, $caso->numero(), implode(', ', $caso->codigosDosCriterios())));
                }
                $codigos[$n] = $n;
            }

            $numero = Texto::vazioParaNull(isset($c['numero']) ? (string) $c['numero'] : null);
            $qa = ParametrosCaso::deArray([
                'caso_flow_id' => $caso->id(),
                'numero' => $numero,
                'tipo_teste' => $c['tipo_teste'] ?? null,
                'tecnica' => $c['tecnica'] ?? null,
                'risco_probabilidade' => $c['risco_probabilidade'] ?? null,
                'risco_impacto' => $c['risco_impacto'] ?? null,
                'evidencia_obrigatoria' => $c['evidencia_obrigatoria'] ?? null,
                'criterios' => array_values($codigos),
                'requisito_ref' => $c['requisito_ref'] ?? "Flow #{$caso->numero()}",
                'automatizado' => $c['automatizado'] ?? false,
            ]);
            // risco alto/crítico exige evidência, salvo se o autor decidiu explicitamente o contrário
            if (! array_key_exists('evidencia_obrigatoria', $c) && $qa->riscoNivel()?->exigeAtencao()) {
                $qa = ParametrosCaso::deArray(array_merge($qa->toArray(), ['evidencia_obrigatoria' => true]));
            }

            $pre = Texto::vazioParaNull($c['pre_condicoes'] ?? null);
            if ($codigos !== []) {
                $pre = trim(($pre !== null ? $pre . "\n" : '') . 'Critérios cobertos: ' . implode(', ', $codigos));
            }

            $lista[] = new CasoExtraido(
                titulo: mb_substr($numero ? "{$numero} - {$titulo}" : $titulo, 0, 200),
                passos: (string) ($c['passos'] ?? ''),
                resultadoEsperado: (string) ($c['resultado_esperado'] ?? ''),
                prioridade: Prioridade::tryFrom((string) ($c['prioridade'] ?? '')) ?? Prioridade::MEDIA,
                preCondicoes: $pre,
                idExterno: mb_strtolower(Texto::tag($titulo)) ?: md5($titulo),
                numero: $numero,
                qa: $qa,
            );
        }

        return $lista;
    }

    /** @return string[] */
    private function avisos(\Src\Domain\Flow\Entities\CasoFlow $caso, array $enviados): array
    {
        $avisos = [];
        $analises = $this->analises->listarPorCasoFlow($caso->id());
        $temMigration = (bool) array_filter($analises, fn ($a) => $a->temMigration());
        $temMigracaoDados = (bool) array_filter($enviados, fn ($c) => ($c['tipo_teste'] ?? null) === 'migracao_dados');
        if ($temMigration && ! $temMigracaoDados) {
            $avisos[] = 'A análise de commit tem migration, mas nenhum caso do tipo migracao_dados foi enviado (envie um caso de migração de dados).';
        }
        if ($analises === []) {
            $avisos[] = 'Este caso ainda não tem análise de commit (registrar_analise_commit).';
        }

        return $avisos;
    }

    private function moduloId(?string $tag): ?int
    {
        if ($tag === null || trim($tag) === '') {
            return null;
        }
        $modulo = $this->modulos->buscarPorTag(Texto::tag($tag));
        if (! $modulo) {
            foreach ($this->modulos->listar() as $m) {
                if (mb_strtolower($m->nome()) === mb_strtolower(trim($tag))) {
                    $modulo = $m;
                }
            }
        }

        return $modulo?->id() ?? throw new DomainException(sprintf(
            'Módulo "%s" não encontrado. Disponíveis: %s.', $tag,
            implode(', ', array_map(fn ($m) => $m->tag(), $this->modulos->listar())) ?: 'nenhum (cadastre em Módulos)',
        ));
    }
}
