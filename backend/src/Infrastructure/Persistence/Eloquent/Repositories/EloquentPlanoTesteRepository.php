<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;
use Src\Domain\PlanoTeste\Enums\StatusPlano;
use Src\Domain\PlanoTeste\Enums\TipoPlano;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\PlanoTesteModel;

final class EloquentPlanoTesteRepository implements PlanoTesteRepositoryInterface
{
    public function buscarPorId(int $id): ?PlanoTeste
    {
        $model = PlanoTesteModel::find($id);

        return $model ? $this->paraEntidade($model) : null;
    }

    public function listar(?string $busca = null, ?string $status = null, ?string $tipo = null): array
    {
        return PlanoTesteModel::query()
            ->when($busca, function ($q) use ($busca) {
                $q->where(function ($q) use ($busca) {
                    $q->where('nome', 'like', "%{$busca}%")
                        ->orWhere('projeto', 'like', "%{$busca}%")
                        ->orWhere('versao', 'like', "%{$busca}%")
                        ->orWhere('referencia_externa', 'like', "%{$busca}%");
                });
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PlanoTesteModel $m) => $this->paraEntidade($m))
            ->all();
    }

    public function buscarCorrecaoPorReferencia(string $referencia): ?PlanoTeste
    {
        $model = PlanoTesteModel::query()
            ->where('tipo', TipoPlano::CORRECAO->value)
            ->whereRaw('lower(referencia_externa) = ?', [mb_strtolower(trim($referencia))])
            ->orderBy('id')
            ->first();

        return $model ? $this->paraEntidade($model) : null;
    }

    public function salvar(PlanoTeste $plano): PlanoTeste
    {
        $model = $plano->id() ? PlanoTesteModel::findOrFail($plano->id()) : new PlanoTesteModel();

        $model->fill([
            'nome' => $plano->nome(),
            'descricao' => $plano->descricao(),
            'projeto' => $plano->projeto(),
            'versao' => $plano->versao(),
            'responsavel' => $plano->responsavel(),
            'status' => $plano->status()->value,
            'tipo' => $plano->tipo()->value,
            'referencia_externa' => $plano->referenciaExterna(),
            'origem_externa' => $plano->origemExterna()?->value,
            'analise' => $plano->analise(),
            'criterios_aceite' => $plano->criteriosAceite() ?: null,
            'etapa' => $plano->etapa()?->value,
            'parecer' => $plano->parecer(),
            'rastreabilidade' => $plano->rastreabilidade() ?: null,
        ])->save();

        return $this->paraEntidade($model->refresh());
    }

    public function excluir(int $id): void
    {
        PlanoTesteModel::whereKey($id)->delete();
    }

    private function paraEntidade(PlanoTesteModel $m): PlanoTeste
    {
        return PlanoTeste::restaurar(
            id: $m->id,
            nome: $m->nome,
            descricao: $m->descricao,
            projeto: $m->projeto,
            versao: $m->versao,
            responsavel: $m->responsavel,
            status: StatusPlano::from($m->status),
            criadoEm: $m->created_at ? DateTimeImmutable::createFromInterface($m->created_at) : null,
            atualizadoEm: $m->updated_at ? DateTimeImmutable::createFromInterface($m->updated_at) : null,
            tipo: TipoPlano::tryFrom((string) $m->tipo) ?? TipoPlano::GERAL,
            referenciaExterna: $m->referencia_externa,
            origemExterna: $m->origem_externa ? OrigemExterna::tryFrom($m->origem_externa) : null,
            analise: $m->analise,
            criteriosAceite: $m->criterios_aceite ?? [],
            etapa: $m->etapa ? EtapaCorrecao::tryFrom($m->etapa) : null,
            parecer: $m->parecer,
            rastreabilidade: $m->rastreabilidade ?? [],
        );
    }
}
