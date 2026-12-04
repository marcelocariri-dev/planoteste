<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Src\Domain\Flow\Entities\SincronizacaoFlow;
use Src\Domain\Flow\Enums\SituacaoSincronizacao;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\CasoFlowModel;
use Src\Infrastructure\Persistence\Eloquent\Models\SincronizacaoFlowModel;

final class EloquentSincronizacaoFlowRepository implements SincronizacaoFlowRepositoryInterface
{
    public function buscarPorId(int $id): ?SincronizacaoFlow
    {
        $m = SincronizacaoFlowModel::find($id);

        return $m ? $this->paraEntidade($m) : null;
    }

    public function buscarPorChave(string $chave): ?SincronizacaoFlow
    {
        $m = SincronizacaoFlowModel::where('chave_idempotencia', $chave)->first();

        return $m ? $this->paraEntidade($m) : null;
    }

    public function listar(?string $situacao = null, ?int $planoId = null, ?int $numeroCaso = null): array
    {
        return SincronizacaoFlowModel::query()
            ->when($situacao === 'abertas', fn ($q) => $q->whereIn('situacao', ['pendente', 'processando', 'erro']))
            ->when($situacao && $situacao !== 'abertas', fn ($q) => $q->where('situacao', $situacao))
            ->when($planoId, fn ($q) => $q->whereIn('caso_flow_id', CasoFlowModel::where('plano_id', $planoId)->select('id')))
            ->when($numeroCaso, fn ($q) => $q->where('numero_caso', $numeroCaso))
            ->orderByDesc('id')
            ->get()
            ->map(fn (SincronizacaoFlowModel $m) => $this->paraEntidade($m))
            ->all();
    }

    public function pendentesDoCaso(int $casoFlowId): array
    {
        return SincronizacaoFlowModel::where('caso_flow_id', $casoFlowId)->whereIn('situacao', ['pendente', 'processando', 'erro'])
            ->orderBy('id')->get()->map(fn (SincronizacaoFlowModel $m) => $this->paraEntidade($m))->all();
    }

    public function salvar(SincronizacaoFlow $s): SincronizacaoFlow
    {
        $model = $s->id() ? SincronizacaoFlowModel::findOrFail($s->id()) : new SincronizacaoFlowModel();

        $model->fill([
            'caso_flow_id' => $s->casoFlowId(),
            'numero_caso' => $s->numeroCaso(),
            'operacao' => $s->operacao(),
            'status_qa' => $s->statusQa()->value,
            'status_flow_destino' => $s->statusFlowDestino(),
            'status_flow_destino_id' => $s->statusFlowDestinoId(),
            'anotacao' => $s->anotacao(),
            'situacao' => $s->situacao()->value,
            'tentativas' => $s->tentativas(),
            'ultimo_erro' => $s->ultimoErro(),
            'chave_idempotencia' => $s->chaveIdempotencia(),
            'solicitado_por' => $s->solicitadoPor(),
            'sincronizado_por' => $s->sincronizadoPor(),
            'sincronizado_em' => $s->sincronizadoEm() ? Carbon::instance($s->sincronizadoEm()) : null,
        ])->save();

        return $this->paraEntidade($model->refresh());
    }

    private function paraEntidade(SincronizacaoFlowModel $m): SincronizacaoFlow
    {
        return SincronizacaoFlow::restaurar(
            id: $m->id,
            casoFlowId: $m->caso_flow_id,
            numeroCaso: $m->numero_caso,
            operacao: $m->operacao,
            statusQa: StatusQaCaso::tryFrom($m->status_qa) ?? StatusQaCaso::PENDENTE,
            statusFlowDestino: $m->status_flow_destino,
            statusFlowDestinoId: $m->status_flow_destino_id,
            anotacao: $m->anotacao,
            situacao: SituacaoSincronizacao::tryFrom($m->situacao) ?? SituacaoSincronizacao::PENDENTE,
            tentativas: (int) $m->tentativas,
            ultimoErro: $m->ultimo_erro,
            chaveIdempotencia: $m->chave_idempotencia,
            solicitadoPor: $m->solicitado_por,
            sincronizadoPor: $m->sincronizado_por,
            sincronizadoEm: $m->sincronizado_em ? DateTimeImmutable::createFromInterface($m->sincronizado_em) : null,
            criadoEm: $m->created_at ? DateTimeImmutable::createFromInterface($m->created_at) : null,
        );
    }
}
