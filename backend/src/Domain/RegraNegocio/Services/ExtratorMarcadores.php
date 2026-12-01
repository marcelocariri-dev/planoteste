<?php

namespace Src\Domain\RegraNegocio\Services;

use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\RegraNegocio\Enums\TipoMarcador;
use Src\Domain\RegraNegocio\ValueObjects\CasoExtraido;
use Src\Domain\RegraNegocio\ValueObjects\Marcador;

/**
 * Lê os blocos marcados no texto da regra e transforma os de tipo "caso" em casos de teste.
 *
 *   ::: caso #CT-01 [alta] Venda com desconto acima do limite
 *   Pré-condições: usuário sem permissão de gerente
 *   Passos:
 *   1. Incluir produto
 *   2. Aplicar 15% de desconto
 *   Resultado esperado: sistema pede senha do gerente
 *
 *   ::: criterio
 *   O log registra quem autorizou
 *   :::
 *   ::: excecao Em contingência
 *   Senha validada localmente
 *   :::
 *   :::
 *
 * - "#CT-01" é o número do caso (opcional; também aceito depois da prioridade).
 * - Dentro de um caso podem existir blocos regra, criterio, excecao e duvida: eles complementam o caso.
 * - Também aceita Gherkin dentro do caso (Dado / Quando / Então / E).
 */
final class ExtratorMarcadores
{
    private const ABERTURA = '/^\s*:::\s*(caso|regra|criterio|excecao|duvida|xml|json)\b\s*(?:#([\w.\-\/]+))?\s*(?:\[([a-zA-Zçíé]+)\])?\s*(?:#([\w.\-\/]+))?\s*(.*)$/u';
    private const FECHAMENTO = '/^\s*:::\s*$/';

    /**
     * Lista plana (ordenada pela linha) de todos os marcadores, inclusive os que estão dentro de casos.
     *
     * @return Marcador[]
     */
    public function extrair(string $conteudo): array
    {
        $resultado = [];
        $achatar = function (Marcador $m) use (&$achatar, &$resultado): void {
            $resultado[] = $m;
            foreach ($m->filhos as $filho) {
                $achatar($filho);
            }
        };
        foreach ($this->arvore($conteudo) as $m) {
            $achatar($m);
        }
        usort($resultado, fn (Marcador $a, Marcador $b) => $a->linha <=> $b->linha);

        return $resultado;
    }

    /**
     * Marcadores de primeiro nível; os casos trazem suas tags internas em ->filhos.
     *
     * @return Marcador[]
     */
    public function arvore(string $conteudo): array
    {
        $linhas = preg_split('/\R/u', $conteudo);
        $raiz = [];
        $pilha = []; // blocos abertos: caso > (regra|criterio|...) > (xml|json)

        $fechar = function () use (&$pilha, &$raiz): void {
            $bloco = array_pop($pilha);
            if ($bloco === null) {
                return;
            }
            $topo = count($pilha) - 1;
            if ($topo >= 0) {
                $bloco['pai'] = $pilha[$topo]['linha'];
                $pilha[$topo]['filhos'][] = $this->criar($bloco);
            } else {
                $raiz[] = $this->criar($bloco);
            }
        };

        foreach ($linhas as $i => $linha) {
            $dentroDeCodigo = $pilha && TipoMarcador::from(end($pilha)['tipo'])->literal();

            // dentro de XML/JSON tudo é literal; só o ":::" sozinho fecha o bloco
            if (! $dentroDeCodigo && preg_match(self::ABERTURA, $linha, $m)) {
                $tipo = $m[1];
                if ($tipo === 'caso') {
                    while ($pilha) { // um caso nunca fica dentro de outro: fecha o anterior
                        $fechar();
                    }
                } elseif (! TipoMarcador::from($tipo)->literal()) {
                    while ($pilha && end($pilha)['tipo'] !== 'caso') {
                        $fechar(); // tag não fechada antes de abrir outra
                    }
                }

                $pilha[] = [
                    'tipo' => $tipo,
                    'numero' => ($m[2] ?? '') ?: (($m[4] ?? '') ?: null),
                    'prioridade' => $m[3] ?? '',
                    'titulo' => trim($m[5] ?? ''),
                    'linha' => $i + 1,
                    'corpo' => [],
                    'filhos' => [],
                    'pai' => null,
                ];
                continue;
            }

            if ($pilha && preg_match(self::FECHAMENTO, $linha)) {
                $fechar();
                continue;
            }

            if ($pilha) {
                $pilha[count($pilha) - 1]['corpo'][] = $linha;
            }
        }

        while ($pilha) {
            $fechar();
        }

        usort($raiz, fn (Marcador $a, Marcador $b) => $a->linha <=> $b->linha);

        return $raiz;
    }

    /** @return CasoExtraido[] */
    public function casos(string $conteudo): array
    {
        $casos = [];
        foreach ($this->arvore($conteudo) as $marcador) {
            if ($marcador->tipo === TipoMarcador::CASO) {
                $casos[] = $this->paraCaso($marcador);
            }
        }

        return $casos;
    }

    public function paraCaso(Marcador $marcador): CasoExtraido
    {
        $secoes = ['pre' => [], 'passos' => [], 'esperado' => []];
        $atual = 'passos';

        foreach (preg_split('/\R/u', $marcador->conteudo) as $linha) {
            $limpa = trim($linha);

            if (preg_match('/^pr[ée][\s-]?condi[çc](?:ões|oes|ão|ao)\s*:\s*(.*)$/iu', $limpa, $m)) {
                [$atual, $resto] = ['pre', $m[1]];
            } elseif (preg_match('/^passos\s*:\s*(.*)$/iu', $limpa, $m)) {
                [$atual, $resto] = ['passos', $m[1]];
            } elseif (preg_match('/^resultados?\s+esperados?\s*:\s*(.*)$/iu', $limpa, $m)) {
                [$atual, $resto] = ['esperado', $m[1]];
            } elseif (preg_match('/^(dado|quando|ent[ãa]o)\b/iu', $limpa, $m)) {
                $atual = match (mb_strtolower($m[1])) {
                    'dado' => 'pre',
                    'quando' => 'passos',
                    default => 'esperado',
                };
                $resto = $limpa;
            } else {
                $resto = $linha;
            }

            $secoes[$atual][] = $resto;
        }

        $texto = fn (array $l) => trim(implode("\n", $l));
        $titulo = $marcador->titulo !== '' ? $marcador->titulo : $this->primeiraLinha($marcador->conteudo, 'Caso sem título');

        $pre = $texto($secoes['pre']);
        $passos = $texto($secoes['passos']);
        $esperado = $texto($secoes['esperado']);
        $duvidas = [];

        // tags dentro do caso complementam o caso
        foreach ($marcador->filhos as $filho) {
            $bloco = $this->blocoFilho($filho);
            match ($filho->tipo) {
                TipoMarcador::REGRA => $pre = trim("{$pre}\n{$bloco}"),
                TipoMarcador::CRITERIO => $esperado = trim("{$esperado}\n{$bloco}"),
                TipoMarcador::EXCECAO => $passos = trim("{$passos}\n{$bloco}"),
                TipoMarcador::XML, TipoMarcador::JSON => $passos = trim("{$passos}\n{$bloco}"),
                TipoMarcador::DUVIDA => $duvidas[] = trim($filho->titulo . ($filho->conteudo !== $filho->titulo && $filho->conteudo !== '' ? ": {$filho->conteudo}" : '')),
                default => null,
            };
        }

        return new CasoExtraido(
            titulo: mb_substr($titulo, 0, 200),
            passos: $passos ?: "Executar o cenário: {$titulo}",
            resultadoEsperado: $esperado ?: 'Comportamento conforme descrito na regra de negócio.',
            prioridade: $marcador->prioridade ?? Prioridade::MEDIA,
            preCondicoes: $pre ?: null,
            numero: $marcador->numero,
            duvidas: $duvidas,
        );
    }

    /** "Critério de aceite: título\nconteúdo" (sem repetir o título quando o conteúdo é igual). */
    private function blocoFilho(Marcador $filho): string
    {
        if ($filho->tipo->literal()) {
            return $this->blocoCodigo($filho);
        }

        $cabecalho = $filho->tipo->rotulo() . ($filho->numero ? " {$filho->numero}" : '');
        $corpo = $filho->conteudo;
        $titulo = $filho->titulo;

        if ($titulo !== '' && $corpo !== '' && str_starts_with($corpo, $titulo)) {
            $titulo = ''; // título veio da 1ª linha do conteúdo
        }

        $texto = trim("{$cabecalho}:" . ($titulo !== '' ? " {$titulo}" : '') . ($corpo !== '' ? ($titulo !== '' ? "\n" : ' ') . $corpo : ''));
        foreach ($filho->filhos as $neto) { // XML/JSON dentro de regra, critério etc.
            if ($neto->tipo->literal()) {
                $texto .= "\n" . $this->blocoCodigo($neto);
            }
        }

        return $texto;
    }

    /** Bloco de código em markdown: ```xml ... ``` */
    private function blocoCodigo(Marcador $m): string
    {
        return ($m->titulo !== '' ? "{$m->titulo}:\n" : '') . '```' . $m->tipo->value . "\n{$m->conteudo}\n```";
    }

    private function criar(array $bloco): Marcador
    {
        $tipo = TipoMarcador::from($bloco['tipo']);
        // código fica como colado (mantém a indentação da 1ª linha); os demais são aparados
        $conteudo = $tipo->literal() ? trim(implode("\n", $bloco['corpo']), "\r\n") : trim(implode("\n", $bloco['corpo']));
        $titulo = $bloco['titulo'] !== '' || $tipo->literal() ? $bloco['titulo'] : $this->primeiraLinha($conteudo, '');

        return new Marcador(
            tipo: $tipo,
            titulo: $titulo,
            conteudo: $conteudo,
            linha: $bloco['linha'],
            prioridade: $this->prioridade($bloco['prioridade']),
            numero: $bloco['numero'],
            filhos: $bloco['filhos'],
            linhaPai: $bloco['pai'],
        );
    }

    private function prioridade(string $valor): ?Prioridade
    {
        return match (mb_strtolower($valor)) {
            'baixa' => Prioridade::BAIXA,
            'media', 'média' => Prioridade::MEDIA,
            'alta' => Prioridade::ALTA,
            'critica', 'crítica' => Prioridade::CRITICA,
            default => null,
        };
    }

    private function primeiraLinha(string $texto, string $padrao): string
    {
        foreach (preg_split('/\R/u', $texto) as $linha) {
            $linha = trim(ltrim(trim($linha), '#*-0123456789. '));
            if ($linha !== '') {
                return mb_substr($linha, 0, 120);
            }
        }

        return $padrao;
    }
}
