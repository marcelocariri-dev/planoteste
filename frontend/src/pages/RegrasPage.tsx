import { Plus } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { moduloApi, regraApi } from '../api/produtoApi';
import { Campo } from '../components/Campo';
import { Modal } from '../components/Modal';
import { ModuloBadge } from '../components/ModuloBadge';
import { EntregaBadge } from '../components/EntregaBadge';
import { ContagemTags, DecisaoBadge, StatusRegraBadge } from '../components/RegraBadges';
import { useFormulario } from '../components/useFormulario';
import { formatarData } from '../lib/util';
import type { Modulo, RegraResumo } from '../types';

function NovaRegraForm({ modulos, onCancelar }: { modulos: Modulo[]; onCancelar: () => void }) {
  const navigate = useNavigate();
  const [d, setD] = useState({ modulo_id: modulos[0]?.id ?? 0, titulo: '', tipo: 'melhoria', autor: '', data_entrega: '' });
  const { salvando, erros, mensagem, enviar } = useFormulario();

  const submeter = (e: FormEvent) => {
    e.preventDefault();
    enviar(async () => {
      const r = await regraApi.criar({ ...d, conteudo: '', data_entrega: d.data_entrega || null });
      navigate(`/regras/${r.id}`);
    });
  };

  if (modulos.length === 0) {
    return <div className="alerta">Cadastre um módulo antes. <Link to="/modulos">Ir para módulos →</Link></div>;
  }

  return (
    <form className="form" onSubmit={submeter}>
      {mensagem && <div className="alerta erro">{mensagem}</div>}
      <Campo rotulo="Título" obrigatorio erro={erros.titulo}>
        <input value={d.titulo} onChange={(e) => setD({ ...d, titulo: e.target.value })} autoFocus placeholder="Ex.: Limite de desconto por perfil" />
      </Campo>
      <div className="linha">
        <Campo rotulo="Módulo" obrigatorio erro={erros.modulo_id}>
          <select value={d.modulo_id} onChange={(e) => setD({ ...d, modulo_id: Number(e.target.value) })}>
            {modulos.map((m) => <option key={m.id} value={m.id}>{m.tag} · {m.nome}</option>)}
          </select>
        </Campo>
        <Campo rotulo="Tipo" obrigatorio>
          <select value={d.tipo} onChange={(e) => setD({ ...d, tipo: e.target.value })}>
            <option value="melhoria">Melhoria</option>
            <option value="novo_modulo">Novo módulo</option>
          </select>
        </Campo>
      </div>
      <div className="linha">
        <Campo rotulo="Autor (PM/PO)">
          <input value={d.autor} onChange={(e) => setD({ ...d, autor: e.target.value })} />
        </Campo>
        <Campo rotulo="Data de entrega" erro={erros.data_entrega} dica="Prevista para a melhoria/módulo">
          <input type="date" value={d.data_entrega} onChange={(e) => setD({ ...d, data_entrega: e.target.value })} style={{ colorScheme: 'dark' }} />
        </Campo>
      </div>
      <footer className="form-acoes">
        <button type="button" className="btn" onClick={onCancelar}>Cancelar</button>
        <button className="btn btn-primario" disabled={salvando}>Criar e escrever a regra</button>
      </footer>
    </form>
  );
}

export function RegrasPage() {
  const [regras, setRegras] = useState<RegraResumo[]>([]);
  const [modulos, setModulos] = useState<Modulo[]>([]);
  const [filtro, setFiltro] = useState({ modulo_id: '' as number | '', status: '', tipo: '', busca: '' });
  const [entrega, setEntrega] = useState<'' | 'atrasadas' | 'proximas' | 'sem_data'>('');
  const [ordenarPorEntrega, setOrdenarPorEntrega] = useState(false);
  const [nova, setNova] = useState(false);

  useEffect(() => { moduloApi.listar().then(setModulos); }, []);
  useEffect(() => {
    const t = setTimeout(() => regraApi.listar(filtro).then(setRegras), 250);
    return () => clearTimeout(t);
  }, [filtro]);

  const visiveis = regras
    .filter((r) =>
      entrega === 'atrasadas' ? r.entrega_atrasada
        : entrega === 'proximas' ? !!r.data_entrega && !r.entrega_atrasada && r.status !== 'aprovada' && (r.dias_para_entrega ?? 99) <= 7
          : entrega === 'sem_data' ? !r.data_entrega
            : true)
    .sort((a, b) => (ordenarPorEntrega ? (a.data_entrega ?? '9999').localeCompare(b.data_entrega ?? '9999') : 0));

  return (
    <>
      <div className="topo-pagina">
        <div>
          <h1>Validação de regras de negócio</h1>
          <p className="muted">Documentos de melhorias e novos módulos, validados por PM e PO.</p>
        </div>
        <button className="btn btn-primario" onClick={() => setNova(true)}><Plus size={16} /> Nova regra</button>
      </div>

      <div className="filtros filtros-4">
        <input placeholder="Buscar no título ou no texto…" value={filtro.busca} onChange={(e) => setFiltro({ ...filtro, busca: e.target.value })} />
        <select value={filtro.modulo_id} onChange={(e) => setFiltro({ ...filtro, modulo_id: Number(e.target.value) || '' })}>
          <option value="">Todos os módulos</option>
          {modulos.map((m) => <option key={m.id} value={m.id}>{m.tag}</option>)}
        </select>
        <select value={filtro.status} onChange={(e) => setFiltro({ ...filtro, status: e.target.value })}>
          <option value="">Todos os status</option>
          <option value="rascunho">Rascunho</option>
          <option value="em_validacao">Em validação</option>
          <option value="aprovada">Aprovada</option>
          <option value="reprovada">Reprovada</option>
        </select>
        <select value={filtro.tipo} onChange={(e) => setFiltro({ ...filtro, tipo: e.target.value })}>
          <option value="">Melhoria e novo módulo</option>
          <option value="melhoria">Melhoria</option>
          <option value="novo_modulo">Novo módulo</option>
        </select>
      </div>

      <div className="linha-inline" style={{ marginBottom: 16 }}>
        <span className="muted">Entrega:</span>
        {([['', 'Todas'], ['atrasadas', 'Atrasadas'], ['proximas', 'Próximos 7 dias'], ['sem_data', 'Sem data']] as const).map(([v, rotulo]) => (
          <button key={v} className={`btn btn-pequeno ${entrega === v ? 'btn-primario' : ''}`} onClick={() => setEntrega(v)}>
            {rotulo}
            {v === 'atrasadas' && regras.some((r) => r.entrega_atrasada) && ` (${regras.filter((r) => r.entrega_atrasada).length})`}
          </button>
        ))}
        <label className="radio" style={{ marginLeft: 'auto' }}>
          <input type="checkbox" checked={ordenarPorEntrega} onChange={(e) => setOrdenarPorEntrega(e.target.checked)} /> Ordenar por data de entrega
        </label>
      </div>

      <table className="tabela">
        <thead>
          <tr>
            <th>Regra</th><th style={{ width: 120 }}>Módulo</th><th style={{ width: 120 }}>Status</th>
            <th style={{ width: 120 }}>PM / PO</th><th style={{ width: 200 }}>Entrega</th><th style={{ width: 150 }}>Tags</th><th style={{ width: 120 }}>Atualizada</th>
          </tr>
        </thead>
        <tbody>
          {visiveis.map((r) => (
            <tr key={r.id}>
              <td>
                <Link to={`/regras/${r.id}`} className="link">{r.titulo}</Link>
                <div className="muted pequeno">{r.tipo_rotulo} · v{r.versao}{r.autor && ` · ${r.autor}`}</div>
              </td>
              <td><ModuloBadge modulo={r.modulo} /></td>
              <td><StatusRegraBadge status={r.status} /></td>
              <td className="linha-inline">{r.validacoes.map((v) => <DecisaoBadge key={v.papel} papel={v.papel} decisao={v.decisao} />)}</td>
              <td><EntregaBadge regra={r} /></td>
              <td><ContagemTags c={r.contagem_marcadores} /></td>
              <td className="muted pequeno">{formatarData(r.atualizado_em)}</td>
            </tr>
          ))}
          {visiveis.length === 0 && <tr><td colSpan={7} className="muted centro">Nenhuma regra encontrada.</td></tr>}
        </tbody>
      </table>

      {nova && (
        <Modal titulo="Nova regra de negócio" onFechar={() => setNova(false)}>
          <NovaRegraForm modulos={modulos} onCancelar={() => setNova(false)} />
        </Modal>
      )}
    </>
  );
}
