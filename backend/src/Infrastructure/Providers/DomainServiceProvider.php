<?php

namespace Src\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Src\Application\Backlog\Ports\GeradorBacklogInterface;
use Src\Application\Codigo\Ports\RepositorioCodigoInterface;
use Src\Application\Flow\Ports\FlowStatusWriterInterface;
use Src\Application\IntegracaoMcp\Ports\ClienteMcpInterface;
use Src\Application\Shared\ArmazenamentoArquivosInterface;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\Backlog\Repositories\BacklogRepositoryInterface;
use Src\Domain\Backlog\Repositories\PadraoBacklogRepositoryInterface;
use Src\Domain\CasoTeste\Repositories\CasoTesteRepositoryInterface;
use Src\Domain\Codigo\Repositories\AnaliseCommitRepositoryInterface;
use Src\Domain\Codigo\Repositories\ConsultaCodigoRepositoryInterface;
use Src\Domain\Cofre\Repositories\CategoriaRepositoryInterface;
use Src\Domain\Cofre\Repositories\DocumentoRepositoryInterface;
use Src\Domain\Execucao\Repositories\ExecucaoRepositoryInterface;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;
use Src\Domain\IntegracaoMcp\Repositories\ConexaoMcpRepositoryInterface;
use Src\Domain\Modulo\Repositories\ModuloRepositoryInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\RegraNegocio\Repositories\RegraNegocioRepositoryInterface;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Infrastructure\Codigo\RepositorioCodigoGit;
use Src\Infrastructure\Flow\FlowStatusWriterManual;
use Src\Infrastructure\Flow\FlowStatusWriterMcp;
use Src\Infrastructure\IA\ClaudeGeradorBacklog;
use Src\Infrastructure\Mcp\ClienteMcpHttp;
use Src\Infrastructure\Persistence\Eloquent\Repositories as Repo;
use Src\Infrastructure\Persistence\LaravelTransactionManager;
use Src\Infrastructure\Storage\ArmazenamentoLocal;

/**
 * Liga as interfaces do domínio/aplicação às implementações de infraestrutura.
 */
class DomainServiceProvider extends ServiceProvider
{
    public array $bindings = [
        PlanoTesteRepositoryInterface::class => Repo\EloquentPlanoTesteRepository::class,
        CasoTesteRepositoryInterface::class => Repo\EloquentCasoTesteRepository::class,
        ExecucaoRepositoryInterface::class => Repo\EloquentExecucaoRepository::class,
        ModuloRepositoryInterface::class => Repo\EloquentModuloRepository::class,
        RegraNegocioRepositoryInterface::class => Repo\EloquentRegraNegocioRepository::class,
        CategoriaRepositoryInterface::class => Repo\EloquentCategoriaRepository::class,
        DocumentoRepositoryInterface::class => Repo\EloquentDocumentoRepository::class,
        PadraoBacklogRepositoryInterface::class => Repo\EloquentPadraoBacklogRepository::class,
        BacklogRepositoryInterface::class => Repo\EloquentBacklogRepository::class,
        ConexaoMcpRepositoryInterface::class => Repo\EloquentConexaoMcpRepository::class,
        ReleaseRepositoryInterface::class => Repo\EloquentReleaseRepository::class,
        CasoFlowRepositoryInterface::class => Repo\EloquentCasoFlowRepository::class,
        SincronizacaoFlowRepositoryInterface::class => Repo\EloquentSincronizacaoFlowRepository::class,
        AnaliseCommitRepositoryInterface::class => Repo\EloquentAnaliseCommitRepository::class,
        ConsultaCodigoRepositoryInterface::class => Repo\EloquentConsultaCodigoRepository::class,
        RepositorioCodigoInterface::class => RepositorioCodigoGit::class,
        TransactionManagerInterface::class => LaravelTransactionManager::class,
        ArmazenamentoArquivosInterface::class => ArmazenamentoLocal::class,
        ClienteMcpInterface::class => ClienteMcpHttp::class,
    ];

    public function register(): void
    {
        // Escrita no Flow: manual (outbox) por padrão; MCP só com FLOW_STATUS_WRITER=mcp e a ferramenta configurada
        $this->app->bind(FlowStatusWriterInterface::class, fn ($app) => config('flow.writer') === 'mcp' && config('flow.ferramentas.alterar_status')
            ? $app->make(FlowStatusWriterMcp::class)
            : $app->make(FlowStatusWriterManual::class));

        $this->app->bind(GeradorBacklogInterface::class, fn () => new ClaudeGeradorBacklog(
            config('services.anthropic.key'),
            config('services.anthropic.model'),
            (int) config('services.anthropic.max_tokens'),
        ));
    }
}
