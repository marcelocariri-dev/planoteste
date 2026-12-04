<?php

namespace Src\Infrastructure\Persistence\Eloquent\Repositories;

use Src\Domain\Execucao\Entities\Execucao;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Execucao\Enums\Severidade;
use Src\Domain\Execucao\Repositories\ExecucaoRepositoryInterface;
use Src\Infrastructure\Persistence\Eloquent\Models\ExecucaoModel;

final class EloquentExecucaoRepository implements ExecucaoRepositoryInterface
{
    public function salvar(Execucao $execucao): Execucao
    {
        $model = ExecucaoModel::create([
            'caso_id' => $execucao->casoId(),
            'resultado' => $execucao->resultado()->value,
            'observacao' => $execucao->observacao(),
            'executado_por' => $execucao->executadoPor(),
            'executado_em' => $execucao->executadoEm(),
            'severidade' => $execucao->severidade()?->value,
            'defeito_ref' => $execucao->defeitoRef(),
            'evidencia' => $execucao->evidencia(),
            'ambiente' => $execucao->ambiente(),
            'defeito_resolvido' => $execucao->defeitoResolvido(),
        ]);

        return $this->paraEntidade($model->refresh());
    }

    public function listarPorCaso(int $casoId): array
    {
        return ExecucaoModel::where('caso_id', $casoId)
            ->orderByDesc('executado_em')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ExecucaoModel $m) => $this->paraEntidade($m))
            ->all();
    }

    public function ultimosResultados(array $casoIds): array
    {
        if ($casoIds === []) {
            return [];
        }

        // última execução = maior id por caso (execuções são só inseridas, nunca editadas)
        $ultimosIds = ExecucaoModel::selectRaw('MAX(id) as id')
            ->whereIn('caso_id', $casoIds)
            ->groupBy('caso_id');

        return ExecucaoModel::whereIn('id', $ultimosIds)
            ->get(['caso_id', 'resultado'])
            ->mapWithKeys(fn (ExecucaoModel $m) => [$m->caso_id => ResultadoExecucao::from($m->resultado)])
            ->all();
    }

    public function ultimas(array $casoIds): array
    {
        if ($casoIds === []) {
            return [];
        }
        $ultimosIds = ExecucaoModel::selectRaw('MAX(id) as id')->whereIn('caso_id', $casoIds)->groupBy('caso_id');

        return ExecucaoModel::whereIn('id', $ultimosIds)->get()
            ->mapWithKeys(fn (ExecucaoModel $m) => [$m->caso_id => $this->paraEntidade($m)])
            ->all();
    }

    public function falhasDosCasos(array $casoIds): array
    {
        if ($casoIds === []) {
            return [];
        }

        return ExecucaoModel::whereIn('caso_id', $casoIds)->where('resultado', ResultadoExecucao::FALHOU->value)->orderBy('id')->get()
            ->map(fn (ExecucaoModel $m) => $this->paraEntidade($m))->all();
    }

    public function marcarDefeitoResolvido(int $execucaoId, bool $resolvido): ?Execucao
    {
        $model = ExecucaoModel::find($execucaoId);
        if (! $model) {
            return null;
        }
        $model->update(['defeito_resolvido' => $resolvido]);

        return $this->paraEntidade($model->refresh());
    }

    private function paraEntidade(ExecucaoModel $m): Execucao
    {
        return Execucao::restaurar(
            id: $m->id,
            casoId: $m->caso_id,
            resultado: ResultadoExecucao::from($m->resultado),
            observacao: $m->observacao,
            executadoPor: $m->executado_por,
            executadoEm: $m->executado_em,
            severidade: $m->severidade ? Severidade::tryFrom($m->severidade) : null,
            defeitoRef: $m->defeito_ref,
            evidencia: $m->evidencia,
            ambiente: $m->ambiente,
            defeitoResolvido: (bool) $m->defeito_resolvido,
        );
    }
}
