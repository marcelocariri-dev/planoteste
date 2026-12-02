<?php

namespace Src\Application\Correcao\UseCases;

use Src\Application\CasoTeste\Services\CriadorCasosEmPlano;
use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\CasoTeste\Enums\OrigemCaso;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\Modulo\Repositories\ModuloRepositoryInterface;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\RegraNegocio\ValueObjects\CasoExtraido;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Support\Texto;

/**
 * Registra (de forma idempotente por ticket) o plano de validação de uma correção:
 * critérios de aceite, análise da IA e casos de teste ligados aos critérios.
 */
final class RegistrarValidacaoCorrecao
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ModuloRepositoryInterface $modulos,
        private readonly CriadorCasosEmPlano $criador,
        private readonly ObterPlanoTeste $obterPlano,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    /**
     * @param array{
     *   ticket: string, titulo: string, origem?: ?string, etapa?: ?string, parecer?: ?string, rastreabilidade?: ?array, modulo?: ?string, analise?: ?string, responsavel?: ?string,
     *   criterios_aceite: array<int, string|array{codigo?: ?string, descricao?: ?string}>,
     *   casos: array<int, array{numero?: ?string, titulo: string, pre_condicoes?: ?string, passos: string, resultado_esperado: string, prioridade?: ?string, criterios?: ?array}>
     * } $dados
     * @return array{plano: array, plano_criado: bool, casos_criados: int, casos_ignorados: int, url: string}
     */
    public function executar(array $dados): array
    {
        $ticket = trim((string) ($dados['ticket'] ?? ''));
        $titulo = trim((string) ($dados['titulo'] ?? ''));
        if ($ticket === '') {
            throw new DomainException('Informe o ticket da correção (ex.: #103073).');
        }
        if ($titulo === '') {
            throw new DomainException('Informe o título da correção.');
        }
        $criterios = array_values((array) ($dados['criterios_aceite'] ?? []));
        $casos = array_values((array) ($dados['casos'] ?? []));
        if ($criterios === []) {
            throw new DomainException('Informe ao menos um critério de aceite.');
        }
        if ($casos === []) {
            throw new DomainException('Informe ao menos um caso de teste.');
        }

        $origemTexto = trim((string) ($dados['origem'] ?? '')) ?: OrigemExterna::SOFTFLOW->value;
        $origem = OrigemExterna::tryFrom(mb_strtolower($origemTexto))
            ?? throw new DomainException('Origem inválida. Use: ' . implode(', ', array_column(OrigemExterna::cases(), 'value')) . '.');
        $moduloId = $this->moduloId($dados['modulo'] ?? null);
        $analise = Texto::vazioParaNull($dados['analise'] ?? null);
        $responsavel = Texto::vazioParaNull($dados['responsavel'] ?? null);
        $etapa = EtapaCorrecao::tryFrom(mb_strtolower(trim((string) ($dados['etapa'] ?? '')) ?: EtapaCorrecao::CORRECAO->value))
            ?? throw new DomainException('Etapa inválida. Use: report ou correcao.');
        $parecer = Texto::vazioParaNull($dados['parecer'] ?? null);
        $rastreabilidade = (array) ($dados['rastreabilidade'] ?? []);
        $nome = mb_substr("Correção {$ticket} - {$titulo}", 0, 150);

        $resultado = $this->transacao->executar(function () use ($ticket, $nome, $origem, $etapa, $parecer, $rastreabilidade, $analise, $responsavel, $criterios, $casos, $moduloId) {
            $plano = $this->planos->buscarCorrecaoPorReferencia($ticket);
            $criado = $plano === null;

            if ($criado) {
                $plano = PlanoTeste::criarCorrecao($nome, $ticket, $origem, $analise, null, $responsavel);
            } else {
                $plano->garantirEditavel();
                $plano->atualizarCorrecao($nome, $analise, $responsavel);
            }

            $plano->registrarAnalise($etapa, $parecer, $rastreabilidade);
            $plano->mesclarCriterios($criterios);
            $candidatos = $this->candidatos($casos, $plano);
            $plano = $this->planos->salvar($plano);

            $res = $this->criador->executar(
                $candidatos,
                OrigemCaso::CORRECAO,
                fn (CasoExtraido $c) => mb_substr('correcao:' . $ticket . ':' . ($c->numero ?? $c->idExterno), 0, 150),
                $plano->id(),
                null,
                $moduloId,
            );

            return ['plano_id' => $plano->id(), 'plano_criado' => $criado, 'casos_criados' => $res['criados'], 'casos_ignorados' => $res['ignorados']];
        });

        return [
            'plano' => $this->obterPlano->executar($resultado['plano_id']),
            'plano_criado' => $resultado['plano_criado'],
            'casos_criados' => $resultado['casos_criados'],
            'casos_ignorados' => $resultado['casos_ignorados'],
            'url' => rtrim((string) config('app.frontend_url', 'http://localhost:5180'), '/') . '/planos/' . $resultado['plano_id'],
        ];
    }

    /** @return CasoExtraido[] */
    private function candidatos(array $casos, PlanoTeste $plano): array
    {
        $lista = [];
        foreach ($casos as $i => $c) {
            $c = (array) $c;
            $tituloCaso = trim((string) ($c['titulo'] ?? ''));
            if ($tituloCaso === '') {
                throw new DomainException('Caso #' . ($i + 1) . ': informe o título.');
            }

            $codigos = [];
            foreach ((array) ($c['criterios'] ?? []) as $codigo) {
                $normalizado = PlanoTeste::normalizarCodigo((string) $codigo);
                if ($normalizado === null) {
                    continue;
                }
                if (! $plano->possuiCriterio($normalizado)) {
                    throw new DomainException(sprintf(
                        'Caso "%s" referencia o critério "%s", que não existe. Códigos disponíveis: %s.',
                        $tituloCaso, $codigo, implode(', ', $plano->codigosDosCriterios()),
                    ));
                }
                $codigos[$normalizado] = $normalizado;
            }

            $pre = Texto::vazioParaNull($c['pre_condicoes'] ?? null);
            if ($codigos !== []) {
                $pre = trim(($pre !== null ? $pre . "\n" : '') . 'Critérios cobertos: ' . implode(', ', $codigos));
            }

            $numero = Texto::vazioParaNull(isset($c['numero']) ? (string) $c['numero'] : null);
            $lista[] = new CasoExtraido(
                titulo: mb_substr($numero ? "{$numero} - {$tituloCaso}" : $tituloCaso, 0, 200),
                passos: (string) ($c['passos'] ?? ''),
                resultadoEsperado: (string) ($c['resultado_esperado'] ?? ''),
                prioridade: Prioridade::tryFrom((string) ($c['prioridade'] ?? '')) ?? Prioridade::MEDIA,
                preCondicoes: $pre,
                idExterno: self::slug($tituloCaso),
                numero: $numero,
            );
        }

        return $lista;
    }

    private static function slug(string $titulo): string
    {
        return mb_strtolower(Texto::tag($titulo)) ?: md5($titulo);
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
