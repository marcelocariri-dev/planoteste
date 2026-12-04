<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Src\Domain\Flow\Entities\CasoFlow;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\CasoFlowModel;

final class EloquentCasoFlowRepository implements CasoFlowRepositoryInterface
{
    public function buscarPorId(int $id): ?CasoFlow
    {
        $m = CasoFlowModel::find($id);

        return $m ? $this->paraEntidade($m) : null;
    }

    public function buscarPorNumero(int $numero, ?int $releaseId = null): ?CasoFlow
    {
        $m = CasoFlowModel::where('numero', $numero)
            ->when($releaseId, fn ($q) => $q->where('release_id', $releaseId))
            ->orderByDesc('id')
            ->first();

        return $m ? $this->paraEntidade($m) : null;
    }

    public function listarPorPlano(int $planoId): array
    {
        return CasoFlowModel::where('plano_id', $planoId)->orderBy('numero')->get()
            ->map(fn (CasoFlowModel $m) => $this->paraEntidade($m))->all();
    }

    public function listarPorRelease(int $releaseId): array
    {
        return CasoFlowModel::where('release_id', $releaseId)->orderBy('numero')->get()
            ->map(fn (CasoFlowModel $m) => $this->paraEntidade($m))->all();
    }

    public function salvar(CasoFlow $c): CasoFlow
    {
        $model = $c->id() ? CasoFlowModel::findOrFail($c->id()) : new CasoFlowModel();

        $model->fill([
            'release_id' => $c->releaseId(),
            'plano_id' => $c->planoId(),
            'modulo_id' => $c->moduloId(),
            'numero' => $c->numero(),
            'resumo' => $c->resumo(),
            'tipo_abertura' => $c->tipoAbertura(),
            'modulo_flow' => $c->moduloFlow(),
            'versao_flow' => $c->versaoFlow(),
            'status_flow' => $c->statusFlow(),
            'status_flow_id' => $c->statusFlowId(),
            'status_qa' => $c->statusQa()->value,
            'status_sincronizacao' => $c->statusSincronizacao(),
            'dev' => $c->dev(),
            'qa' => $c->qa(),
            'importancia' => $c->importancia(),
            'aberto_em' => $c->abertoEm(),
            'url' => $c->url(),
            'criterios_aceite' => $c->criterios()->vazia() ? null : $c->criterios()->toArray(),
            'analise' => $c->analise(),
            'parecer' => $c->parecer(),
            'importado_em' => $c->importadoEm() ? Carbon::instance($c->importadoEm()) : null,
            'status_qa_em' => $c->statusQaEm() ? Carbon::instance($c->statusQaEm()) : null,
            'status_qa_por' => $c->statusQaPor(),
        ])->save();

        return $this->paraEntidade($model->refresh());
    }

    private function paraEntidade(CasoFlowModel $m): CasoFlow
    {
        $dt = fn ($v) => $v ? DateTimeImmutable::createFromInterface($v) : null;

        return CasoFlow::restaurar(
            id: $m->id,
            releaseId: $m->release_id,
            planoId: $m->plano_id,
            moduloId: $m->modulo_id,
            numero: $m->numero,
            resumo: $m->resumo,
            tipoAbertura: $m->tipo_abertura,
            moduloFlow: $m->modulo_flow,
            versaoFlow: $m->versao_flow,
            statusFlow: $m->status_flow,
            statusFlowId: $m->status_flow_id,
            statusQa: StatusQaCaso::tryFrom($m->status_qa) ?? StatusQaCaso::PENDENTE,
            statusSincronizacao: $m->status_sincronizacao,
            dev: $m->dev,
            qa: $m->qa,
            importancia: $m->importancia,
            abertoEm: $m->getRawOriginal('aberto_em') ? substr((string) $m->getRawOriginal('aberto_em'), 0, 10) : null,
            url: $m->url,
            criterios: $m->criterios_aceite ?? [],
            analise: $m->analise,
            parecer: $m->parecer,
            importadoEm: $dt($m->importado_em),
            statusQaEm: $dt($m->status_qa_em),
            statusQaPor: $m->status_qa_por,
        );
    }
}
