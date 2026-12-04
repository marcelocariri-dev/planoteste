<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Src\Domain\Codigo\Entities\AnaliseCommit;
use Src\Domain\Codigo\Repositories\AnaliseCommitRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\AnaliseCommitModel;
use Src\Infrastructure\Persistence\Eloquent\Models\CasoFlowModel;

final class EloquentAnaliseCommitRepository implements AnaliseCommitRepositoryInterface
{
    public function listarPorCasoFlow(int $casoFlowId): array
    {
        return AnaliseCommitModel::where('caso_flow_id', $casoFlowId)->orderBy('id')->get()
            ->map(fn (AnaliseCommitModel $m) => $this->paraEntidade($m))->all();
    }

    public function listarPorPlano(int $planoId): array
    {
        return AnaliseCommitModel::whereIn('caso_flow_id', CasoFlowModel::where('plano_id', $planoId)->select('id'))
            ->orderBy('caso_flow_id')->orderBy('id')->get()
            ->map(fn (AnaliseCommitModel $m) => $this->paraEntidade($m))->all();
    }

    public function buscar(int $casoFlowId, string $repositorio, ?string $sha): ?AnaliseCommit
    {
        $m = AnaliseCommitModel::where('caso_flow_id', $casoFlowId)->where('repositorio', $repositorio)
            ->when($sha === null, fn ($q) => $q->whereNull('sha'), fn ($q) => $q->where('sha', $sha))
            ->first();

        return $m ? $this->paraEntidade($m) : null;
    }

    public function salvar(AnaliseCommit $a): AnaliseCommit
    {
        $model = $a->id() ? AnaliseCommitModel::findOrFail($a->id()) : new AnaliseCommitModel();
        $d = $a->dados();
        if (! empty($d['data_commit'])) {
            $d['data_commit'] = Carbon::parse($d['data_commit']);
        } else {
            $d['data_commit'] = null;
        }
        $d['arquivos'] = $d['arquivos'] ?: null;
        $d['modulos_afetados'] = $d['modulos_afetados'] ?: null;
        $d['migrations'] = $d['migrations'] ?: null;
        $d['regras_criticas'] = $d['regras_criticas'] ?: null;
        $d['brainiac_documentos'] = $d['brainiac_documentos'] ?: null;
        $d['criterios_sugeridos'] = $d['criterios_sugeridos'] ?: null;
        $d['areas_regressao'] = $d['areas_regressao'] ?: null;

        $model->fill(['caso_flow_id' => $a->casoFlowId()] + $d)->save();

        return $this->paraEntidade($model->refresh());
    }

    private function paraEntidade(AnaliseCommitModel $m): AnaliseCommit
    {
        $d = $m->only(['repositorio', 'sha', 'branch', 'autor', 'mensagem', 'arquivos_qtde', 'linhas_adicionadas', 'linhas_removidas',
            'tem_migration', 'migration_destrutiva', 'altera_regra_critica', 'risco_probabilidade', 'risco_impacto', 'risco_nivel',
            'risco_justificativa', 'resumo_brainiac', 'fonte_fatos', 'registrado_por']);
        foreach (['arquivos', 'modulos_afetados', 'migrations', 'regras_criticas', 'brainiac_documentos', 'criterios_sugeridos', 'areas_regressao'] as $c) {
            $d[$c] = $m->{$c} ?? [];
        }
        $d['data_commit'] = $m->data_commit?->format(DATE_ATOM);

        return AnaliseCommit::restaurar($m->id, $m->caso_flow_id, $d, $m->created_at ? DateTimeImmutable::createFromInterface($m->created_at) : null);
    }
}
