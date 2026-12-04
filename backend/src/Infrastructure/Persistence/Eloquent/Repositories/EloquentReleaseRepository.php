<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Src\Domain\Release\Entities\Release;
use Src\Domain\Release\Enums\StatusRelease;
use Src\Domain\Release\Enums\TipoRelease;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\ReleaseModel;

final class EloquentReleaseRepository implements ReleaseRepositoryInterface
{
    public function buscarPorId(int $id): ?Release
    {
        $m = ReleaseModel::find($id);

        return $m ? $this->paraEntidade($m) : null;
    }

    public function buscarPorVersao(string $produto, string $versao): ?Release
    {
        $m = ReleaseModel::where('produto', $produto)->where('versao', $versao)->first();

        return $m ? $this->paraEntidade($m) : null;
    }

    public function listar(?string $tipo = null, ?string $status = null): array
    {
        return ReleaseModel::query()
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('versao')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ReleaseModel $m) => $this->paraEntidade($m))
            ->all();
    }

    public function salvar(Release $release): Release
    {
        $model = $release->id() ? ReleaseModel::findOrFail($release->id()) : new ReleaseModel();

        $model->fill([
            'produto' => $release->produto(),
            'flow_produto_id' => $release->flowProdutoId(),
            'versao' => $release->versao(),
            'versao_git' => $release->versaoGit(),
            'flow_versao_id' => $release->flowVersaoId(),
            'tipo' => $release->tipo()->value,
            'branch' => $release->branch(),
            'status' => $release->status()->value,
            'data_prevista' => $release->dataPrevista(),
            'data_inicio_testes' => $release->dataInicioTestes(),
            'data_fim_testes' => $release->dataFimTestes(),
            'data_liberacao' => $release->dataLiberacao(),
            'ultima_importacao_em' => $release->ultimaImportacaoEm() ? Carbon::instance($release->ultimaImportacaoEm()) : null,
            'observacoes' => $release->observacoes(),
        ])->save();

        return $this->paraEntidade($model->refresh());
    }

    private function paraEntidade(ReleaseModel $m): Release
    {
        $data = fn ($v) => $v ? substr((string) $v, 0, 10) : null;

        return Release::restaurar(
            id: $m->id,
            produto: $m->produto,
            flowProdutoId: $m->flow_produto_id,
            versao: $m->versao,
            versaoGit: $m->versao_git,
            flowVersaoId: $m->flow_versao_id,
            tipo: TipoRelease::tryFrom($m->tipo) ?? TipoRelease::OUTRO,
            branch: $m->branch,
            status: StatusRelease::tryFrom($m->status) ?? StatusRelease::PLANEJADA,
            dataPrevista: $data($m->getRawOriginal('data_prevista')),
            dataInicioTestes: $data($m->getRawOriginal('data_inicio_testes')),
            dataFimTestes: $data($m->getRawOriginal('data_fim_testes')),
            dataLiberacao: $data($m->getRawOriginal('data_liberacao')),
            ultimaImportacaoEm: $m->ultima_importacao_em ? DateTimeImmutable::createFromInterface($m->ultima_importacao_em) : null,
            observacoes: $m->observacoes,
            criadoEm: $m->created_at ? DateTimeImmutable::createFromInterface($m->created_at) : null,
        );
    }
}
