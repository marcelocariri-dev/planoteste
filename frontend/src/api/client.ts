export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

export async function request<T>(method: string, url: string, body?: unknown): Promise<T> {
  const res = await fetch(`/api${url}`, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  if (res.status === 204) return undefined as T;

  const json = await res.json().catch(() => ({}));

  if (!res.ok) {
    throw new ApiError(json.message ?? `Erro ${res.status}`, res.status, json.errors ?? {});
  }

  return json.data as T;
}

/** Upload multipart (não define Content-Type: o navegador coloca o boundary). */
export async function upload<T>(url: string, form: FormData): Promise<T> {
  let res: Response;
  try {
    res = await fetch(`/api${url}`, { method: 'POST', headers: { Accept: 'application/json' }, body: form });
  } catch {
    throw new ApiError('Não foi possível falar com a API (o container plano-teste-api está no ar?).', 0);
  }
  const json = await res.json().catch(() => ({}));
  if (!res.ok) {
    const detalhe = json.errors ? Object.values(json.errors as Record<string, string[]>).flat().join(' ') : '';
    const msg = res.status === 413
      ? 'Arquivo maior que o limite do servidor (25 MB).'
      : detalhe || json.message || `Erro ${res.status} ao enviar o arquivo.`;
    throw new ApiError(msg, res.status, json.errors ?? {});
  }
  return json.data as T;
}

export function mensagemErro(e: unknown, padrao = 'Erro inesperado.'): string {
  if (e instanceof ApiError) return e.message;
  return e instanceof Error && e.message ? `${padrao} (${e.message})` : padrao;
}
