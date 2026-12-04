<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Src\Domain\Codigo\Entities\ConsultaCodigo;
use Src\Domain\Codigo\Repositories\ConsultaCodigoRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\CasoFlowModel;
use Src\Infrastructure\Persistence\Eloquent\Models\ConsultaCodigoModel;

final class EloquentConsultaCodigoRepository implements ConsultaCodigoRepositoryInterface
{
    public function listar(?int $planoId = null, ?int $casoFlowId = null, ?string $busca = null): array
    {
        return ConsultaCodigoModel::query()
            ->when($planoId, fn ($q) => $q->where(function ($q) use ($planoId) {
                $q->where('plano_id', $planoId)->orWhereIn('caso_flow_id', CasoFlowModel::where('plano_id', $planoId)->select('id'));
            }))
            ->when($casoFlowId, fn ($q) => $q->where('caso_flow_id', $casoFlowId))
            ->when($busca, fn ($q) => $q->where(fn ($q) => $q->where('pergunta', 'like', "%{$busca}%")->orWhere('conclusao', 'like', "%{$busca}%")))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()
            ->map(fn (ConsultaCodigoModel $m) => $this->paraEntidade($m))
            ->all();
    }

    public function salvar(ConsultaCodigo $c): ConsultaCodigo
    {
        $model = $c->id() ? ConsultaCodigoModel::findOrFail($c->id()) : new ConsultaCodigoModel();

        $model->fill([
            'plano_id' => $c->planoId(),
            'caso_flow_id' => $c->casoFlowId(),
            'caso_teste_id' => $c->casoTesteId(),
            'pergunta' => $c->pergunta(),
            'conclusao' => $c->conclusao(),
            'referencias' => $c->referencias() ?: null,
            'tags' => $c->tags() ?: null,
            'autor_tipo' => $c->autorTipo(),
            'autor' => $c->autor(),
            'confianca' => $c->confianca(),
        ])->save();

        return $this->paraEntidade($model->refresh());
    }

    private function paraEntidade(ConsultaCodigoModel $m): ConsultaCodigo
    {
        return ConsultaCodigo::restaurar($m->id, $m->plano_id, $m->caso_flow_id, $m->caso_teste_id, $m->pergunta, $m->conclusao,
            $m->referencias ?? [], $m->tags ?? [], $m->autor_tipo, $m->autor, $m->confianca,
            $m->created_at ? DateTimeImmutable::createFromInterface($m->created_at) : null);
    }
}
