import { useEffect, useState } from 'react';
import {
  Check,
  Copy,
  KeyRound,
  Plus,
  RotateCcw,
  Send,
  Trash2,
  Webhook,
} from 'lucide-react';
import {
  API_BASE,
  createApiKey,
  createWebhook,
  deleteApiKey,
  deleteWebhook,
  listApiKeys,
  listWebhookDeliveries,
  listWebhooks,
  retryWebhookDelivery,
  testWebhook,
  updateWebhook,
} from '../services/api';
import type {
  ApiKeyItem,
  ExtractionTemplate,
  WebhookDelivery,
  WebhookEndpoint,
} from '../types/extraction';

interface IntegrationsViewProps {
  templates: ExtractionTemplate[];
}

const WEBHOOK_EVENTS = [
  { value: 'extraction.completed', label: 'extraction.completed' },
  { value: 'extraction.needs_review', label: 'extraction.needs_review' },
  { value: 'extraction.failed', label: 'extraction.failed' },
  { value: 'extraction.reviewed', label: 'extraction.reviewed' },
  { value: 'batch.completed', label: 'batch.completed' },
];

export function IntegrationsView({ templates }: IntegrationsViewProps) {
  const [webhooks, setWebhooks] = useState<WebhookEndpoint[]>([]);
  const [apiKeys, setApiKeys] = useState<ApiKeyItem[]>([]);
  const [error, setError] = useState<string | null>(null);

  // Form Webhook
  const [whName, setWhName] = useState('');
  const [whUrl, setWhUrl] = useState('');
  const [whTemplateId, setWhTemplateId] = useState('');
  const [whEvents, setWhEvents] = useState<string[]>([
    'extraction.completed',
    'extraction.needs_review',
    'batch.completed',
  ]);
  const [isCreatingWh, setIsCreatingWh] = useState(false);
  const [revealedSecret, setRevealedSecret] = useState<string | null>(null);

  // Entregas de webhook
  const [expandedWhId, setExpandedWhId] = useState<string | null>(null);
  const [deliveriesByWh, setDeliveriesByWh] = useState<Record<string, WebhookDelivery[]>>({});

  // Form API Key
  const [keyName, setKeyName] = useState('');
  const [expiresInDays, setExpiresInDays] = useState('90');
  const [isCreatingKey, setIsCreatingKey] = useState(false);
  const [revealedToken, setRevealedToken] = useState<string | null>(null);
  const [copiedId, setCopiedId] = useState<string | null>(null);

  useEffect(() => {
    let active = true;

    async function load() {
      try {
        const [loadedWebhooks, loadedKeys] = await Promise.all([
          listWebhooks(),
          listApiKeys(),
        ]);
        if (!active) return;
        setWebhooks(loadedWebhooks);
        setApiKeys(loadedKeys);
      } catch (err) {
        if (!active) return;
        setError(err instanceof Error ? err.message : 'Falha ao carregar integrações.');
      }
    }

    load();
    return () => {
      active = false;
    };
  }, []);

  function toggleEvent(eventName: string) {
    setWhEvents((prev) =>
      prev.includes(eventName)
        ? prev.filter((item) => item !== eventName)
        : [...prev, eventName],
    );
  }

  async function copyText(id: string, text: string) {
    await navigator.clipboard.writeText(text);
    setCopiedId(id);
    setTimeout(() => setCopiedId(null), 2000);
  }

  async function handleCreateApiKey(e: React.SyntheticEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!whName.trim() || !whUrl.trim() || whEvents.length === 0) return;

    setError(null);
    setIsCreatingWh(true);
    try {
      const { webhook, signingSecret } = await createWebhook({
        name: whName.trim(),
        url: whUrl.trim(),
        events: whEvents,
        extraction_template_id: whTemplateId || null,
        is_active: true,
      });
      setWebhooks((prev) => [webhook, ...prev]);
      setRevealedSecret(signingSecret);
      setWhName('');
      setWhUrl('');
      setWhTemplateId('');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao criar webhook');
    } finally {
      setIsCreatingWh(false);
    }
  }

  async function handleToggleWebhook(endpoint: WebhookEndpoint) {
    setError(null);
    try {
      const updated = await updateWebhook(endpoint.id, {
        name: endpoint.name,
        url: endpoint.url,
        events: endpoint.events,
        extraction_template_id: endpoint.extraction_template_id,
        is_active: !endpoint.is_active,
      });
      setWebhooks((prev) => prev.map((w) => (w.id === updated.id ? updated : w)));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao atualizar webhook');
    }
  }

  async function handleDeleteWebhook(id: string) {
    setError(null);
    try {
      await deleteWebhook(id);
      setWebhooks((prev) => prev.filter((w) => w.id !== id));
      if (expandedWhId === id) setExpandedWhId(null);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao excluir webhook');
    }
  }

  async function handleTestWebhook(id: string) {
    setError(null);
    try {
      await testWebhook(id);
      const deliveries = await listWebhookDeliveries(id);
      setDeliveriesByWh((prev) => ({ ...prev, [id]: deliveries }));
      setExpandedWhId(id);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao disparar teste');
    }
  }

  async function handleToggleDeliveries(id: string) {
    if (expandedWhId === id) {
      setExpandedWhId(null);
      return;
    }

    setExpandedWhId(id);
    try {
      const deliveries = await listWebhookDeliveries(id);
      setDeliveriesByWh((prev) => ({ ...prev, [id]: deliveries }));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao carregar entregas');
    }
  }

  async function handleRetryDelivery(webhookId: string, deliveryId: string) {
    setError(null);
    try {
      await retryWebhookDelivery(deliveryId);
      const deliveries = await listWebhookDeliveries(webhookId);
      setDeliveriesByWh((prev) => ({ ...prev, [webhookId]: deliveries }));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao reenviar entrega');
    }
  }

  async function handleCreateWebhook(e: React.SyntheticEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!keyName.trim()) return;

    setError(null);
    setIsCreatingKey(true);
    try {
      const days = expiresInDays.trim() === '' ? null : Number(expiresInDays);
      const { apiKey, plainTextToken } = await createApiKey({
        name: keyName.trim(),
        expires_in_days: days && !Number.isNaN(days) ? days : null,
      });
      setApiKeys((prev) => [apiKey, ...prev]);
      setRevealedToken(plainTextToken);
      setKeyName('');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao gerar API Key');
    } finally {
      setIsCreatingKey(false);
    }
  }

  async function handleDeleteApiKey(id: number) {
    setError(null);
    try {
      await deleteApiKey(id);
      setApiKeys((prev) => prev.filter((k) => k.id !== id));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao revogar API Key');
    }
  }

  const curlExample = `curl -X GET "${API_BASE}/v1/templates" \\\n  -H "Authorization: Bearer ${revealedToken ?? '<SEU_TOKEN>'}" \\\n  -H "Accept: application/json"`;

  return (
    <div className="stack-md">
      {error && <div className="alert-error">{error}</div>}

      <div className="two-col-grid">
        <section className="card stack-md">
          <div className="card-header" style={{ marginBottom: 0 }}>
            <div>
              <h2 className="card-title">
                <Webhook size={17} /> Webhooks (HMAC-SHA256)
              </h2>
              <div className="muted">
                Receba callbacks assinados via <code>X-DocSchema-Signature</code> e{' '}
                <code>X-DocSchema-Timestamp</code>.
              </div>
            </div>
          </div>

          <form onSubmit={handleCreateWebhook} className="stack-md" style={{ gap: '0.75rem' }}>
            <div className="field-group" style={{ marginBottom: 0 }}>
              <label className="field-label" htmlFor="wh-name">
                Nome da integração
              </label>
              <input
                id="wh-name"
                className="input"
                placeholder="Ex: ERP financeiro produção"
                value={whName}
                onChange={(e) => setWhName(e.target.value)}
                required
              />
            </div>

            <div className="field-group" style={{ marginBottom: 0 }}>
              <label className="field-label" htmlFor="wh-url">
                URL de destino (HTTP/HTTPS)
              </label>
              <input
                id="wh-url"
                type="url"
                className="input mono"
                placeholder="https://sua-api.exemplo.com/webhooks/docschema"
                value={whUrl}
                onChange={(e) => setWhUrl(e.target.value)}
                required
              />
            </div>

            <div className="field-group" style={{ marginBottom: 0 }}>
              <label className="field-label" htmlFor="wh-tpl">
                Filtrar por template (opcional)
              </label>
              <select
                id="wh-tpl"
                className="select"
                value={whTemplateId}
                onChange={(e) => setWhTemplateId(e.target.value)}
              >
                <option value="">Todos os templates</option>
                {templates.map((tpl) => (
                  <option key={tpl.id} value={tpl.id}>
                    {tpl.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="field-group" style={{ marginBottom: 0 }}>
              <span className="field-label">Eventos assinados</span>
              <div className="inline-actions" style={{ gap: '0.65rem' }}>
                {WEBHOOK_EVENTS.map((ev) => (
                  <label key={ev.value} className="checkbox-row">
                    <input
                      type="checkbox"
                      checked={whEvents.includes(ev.value)}
                      onChange={() => toggleEvent(ev.value)}
                    />
                    {ev.label}
                  </label>
                ))}
              </div>
            </div>

            <button
              type="submit"
              className="btn btn-primary"
              disabled={isCreatingWh || whEvents.length === 0}
            >
              <Plus size={15} />
              {isCreatingWh ? 'Cadastrando...' : 'Cadastrar Webhook'}
            </button>
          </form>

          {revealedSecret && (
            <div className="secret-banner">
              <div className="row-between">
                <strong style={{ fontSize: '0.82rem' }}>
                  Signing Secret gerado (exibido apenas uma vez):
                </strong>
                <button
                  type="button"
                  className="btn btn-sm btn-ghost"
                  onClick={() => copyText('wh-secret', revealedSecret)}
                >
                  {copiedId === 'wh-secret' ? <Check size={13} /> : <Copy size={13} />}
                  {copiedId === 'wh-secret' ? 'Copiado' : 'Copiar'}
                </button>
              </div>
              <div className="secret-code">{revealedSecret}</div>
            </div>
          )}

          <div className="stack-md" style={{ gap: '0.65rem' }}>
            {webhooks.length === 0 ? (
              <p className="muted">Nenhum webhook cadastrado.</p>
            ) : (
              webhooks.map((wh) => {
                const deliveries = deliveriesByWh[wh.id] ?? [];
                const isExpanded = expandedWhId === wh.id;

                return (
                  <div key={wh.id} className="sub-card">
                    <div className="row-between" style={{ flexWrap: 'wrap' }}>
                      <div>
                        <div className="inline-actions">
                          <strong>{wh.name}</strong>
                          <span
                            className={`pill pill-mono ${
                              wh.is_active ? 'pill-sage' : 'pill-danger'
                            }`}
                          >
                            {wh.is_active ? 'ativo' : 'pausado'}
                          </span>
                        </div>
                        <div className="muted mono" style={{ fontSize: '0.74rem' }}>
                          {wh.url}
                        </div>
                        <div className="muted mono" style={{ fontSize: '0.72rem' }}>
                          Secret: {wh.secret_preview} · Eventos: {wh.events.join(', ')}
                        </div>
                      </div>

                      <div className="inline-actions">
                        <button
                          type="button"
                          className="btn btn-sm btn-ghost"
                          onClick={() => handleTestWebhook(wh.id)}
                          title="Enviar evento de teste assinado"
                        >
                          <Send size={13} /> Testar
                        </button>
                        <button
                          type="button"
                          className="btn btn-sm btn-ghost"
                          onClick={() => handleToggleDeliveries(wh.id)}
                        >
                          Logs ({wh.deliveries_count ?? deliveries.length})
                        </button>
                        <button
                          type="button"
                          className="btn btn-sm btn-ghost"
                          onClick={() => handleToggleWebhook(wh)}
                        >
                          {wh.is_active ? 'Pausar' : 'Ativar'}
                        </button>
                        <button
                          type="button"
                          className="btn btn-sm btn-icon-danger"
                          onClick={() => handleDeleteWebhook(wh.id)}
                          aria-label={`Excluir webhook ${wh.name}`}
                        >
                          <Trash2 size={13} />
                        </button>
                      </div>
                    </div>

                    {isExpanded && (
                      <div className="table-editor-wrap">
                        {deliveries.length === 0 ? (
                          <div className="muted mono" style={{ padding: '0.65rem' }}>
                            Nenhuma entrega registrada ainda.
                          </div>
                        ) : (
                          <table className="editorial-table">
                            <thead>
                              <tr>
                                <th>Evento</th>
                                <th>Status</th>
                                <th>HTTP</th>
                                <th>Tentativas</th>
                                <th style={{ width: 90 }} />
                              </tr>
                            </thead>
                            <tbody>
                              {deliveries.map((del) => (
                                <tr key={del.id}>
                                  <td className="mono">{del.event}</td>
                                  <td className="mono">{del.status}</td>
                                  <td className="mono">{del.http_status ?? '—'}</td>
                                  <td className="mono">{del.attempts}</td>
                                  <td>
                                    <button
                                      type="button"
                                      className="btn btn-sm btn-ghost"
                                      onClick={() => handleRetryDelivery(wh.id, del.id)}
                                    >
                                      <RotateCcw size={12} /> Reenviar
                                    </button>
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        )}
                      </div>
                    )}
                  </div>
                );
              })
            )}
          </div>
        </section>

        <section className="card stack-md">
          <div className="card-header" style={{ marginBottom: 0 }}>
            <div>
              <h2 className="card-title">
                <KeyRound size={17} /> API Keys (Sanctum `/api/v1/*`)
              </h2>
              <div className="muted">
                Emita Bearer Tokens para integrar ERPs, automações e scripts externos na API
                autenticada.
              </div>
            </div>
          </div>

          <form onSubmit={handleCreateApiKey} className="stack-md" style={{ gap: '0.75rem' }}>
            <div className="two-col-grid" style={{ gap: '0.65rem' }}>
              <div className="field-group" style={{ marginBottom: 0 }}>
                <label className="field-label" htmlFor="key-name">
                  Nome da chave
                </label>
                <input
                  id="key-name"
                  className="input"
                  placeholder="Ex: Pipeline Financeiro CI"
                  value={keyName}
                  onChange={(e) => setKeyName(e.target.value)}
                  required
                />
              </div>

              <div className="field-group" style={{ marginBottom: 0 }}>
                <label className="field-label" htmlFor="key-days">
                  Expiração (dias, opcional)
                </label>
                <input
                  id="key-days"
                  type="number"
                  min="1"
                  max="365"
                  className="input mono"
                  value={expiresInDays}
                  onChange={(e) => setExpiresInDays(e.target.value)}
                />
              </div>
            </div>

            <button type="submit" className="btn btn-primary" disabled={isCreatingKey}>
              <Plus size={15} />
              {isCreatingKey ? 'Gerando chave...' : 'Gerar nova API Key'}
            </button>
          </form>

          {revealedToken && (
            <div className="secret-banner">
              <div className="row-between">
                <strong style={{ fontSize: '0.82rem' }}>
                  Bearer Token gerado (copie agora — não poderá ser visualizado novamente):
                </strong>
                <button
                  type="button"
                  className="btn btn-sm btn-ghost"
                  onClick={() => copyText('api-token', revealedToken)}
                >
                  {copiedId === 'api-token' ? <Check size={13} /> : <Copy size={13} />}
                  {copiedId === 'api-token' ? 'Copiado' : 'Copiar'}
                </button>
              </div>
              <div className="secret-code">{revealedToken}</div>
            </div>
          )}

          <div className="stack-md" style={{ gap: '0.5rem' }}>
            <div className="row-between">
              <span className="field-label">Exemplo de chamada autenticada</span>
              <button
                type="button"
                className="btn btn-sm btn-ghost"
                onClick={() => copyText('curl-snippet', curlExample)}
              >
                {copiedId === 'curl-snippet' ? <Check size={13} /> : <Copy size={13} />}
                {copiedId === 'curl-snippet' ? 'Copiado' : 'Copiar cURL'}
              </button>
            </div>
            <pre className="json-box">{curlExample}</pre>
          </div>

          <div className="stack-md" style={{ gap: '0.6rem' }}>
            {apiKeys.length === 0 ? (
              <p className="muted">Nenhuma API Key ativa.</p>
            ) : (
              apiKeys.map((item) => (
                <div key={item.id} className="sub-card">
                  <div className="row-between">
                    <div>
                      <strong>{item.name}</strong>
                      <div className="muted mono" style={{ fontSize: '0.72rem' }}>
                        Criada em{' '}
                        {item.created_at
                          ? new Date(item.created_at).toLocaleDateString('pt-BR')
                          : '—'}
                        {item.expires_at
                          ? ` · Expira em ${new Date(item.expires_at).toLocaleDateString('pt-BR')}`
                          : ' · Sem expiração'}
                        {item.last_used_at
                          ? ` · Último uso: ${new Date(item.last_used_at).toLocaleString('pt-BR')}`
                          : ' · Nunca utilizada'}
                      </div>
                    </div>
                    <button
                      type="button"
                      className="btn btn-sm btn-icon-danger"
                      onClick={() => handleDeleteApiKey(item.id)}
                      title="Revogar chave"
                      aria-label={`Revogar chave ${item.name}`}
                    >
                      <Trash2 size={13} />
                    </button>
                  </div>
                </div>
              ))
            )}
          </div>
        </section>
      </div>
    </div>
  );
}