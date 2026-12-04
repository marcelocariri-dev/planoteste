import { useEffect, useState } from 'react';
import { Link, Navigate, useParams } from 'react-router-dom';
import { mensagemErro } from '../api/client';
import { releaseApi } from '../api/releaseApi';

/** Rota /releases/:id: resolve o plano da release e abre o detalhe. */
export function ReleaseRedirect() {
  const id = Number(useParams().id);
  const [planoId, setPlanoId] = useState<number | null>(null);
  const [erro, setErro] = useState('');
  useEffect(() => {
    releaseApi.obter(id).then((d) => setPlanoId(d.plano.id)).catch((e) => setErro(mensagemErro(e, 'Release não encontrada.')));
  }, [id]);
  if (planoId) return <Navigate to={`/planos/${planoId}`} replace />;
  return erro ? <div className="alerta erro">{erro} <Link to="/releases">Voltar</Link></div> : <p className="muted">Carregando…</p>;
}
