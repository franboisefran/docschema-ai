import { useState } from 'react';
import {
  Activity,
  AlertTriangle,
  BarChart3,
  Edit3,
  RefreshCw,
} from 'lucide-react';
import type { MetricsData } from '../types/extraction';

interface MetricsViewProps {
  metrics: MetricsData | null;
  onRefresh: () => Promise<void>;
}

function formatUsd(value: number): string {
  if (value === 0) return '$0.0000';
  return `$${value.toFixed(value < 0.01 ? 5 : 4)}`;
}

export function MetricsView({ metrics, onRefresh }: MetricsViewProps) {
  const [isRefreshing, setIsRefreshing] = useState(false);

  async function handleRefresh() {
    setIsRefreshing(true);
    try {
      await onRefresh();
    } finally {
      setIsRefreshing(false);
    }
  }

  const summary = metrics?.summary;

  return (
    <div className="stack-md">
      <section className="card stack-md">
        <div className="card-header" style={{ marginBottom: 0 }}>
          <div>
            <h2 className="card-title">
              <BarChart3 size={17} /> Telemetria & Qualidade de Extração
            </h2>
            <div className="muted">
              Acurácia de primeira passagem, taxa de recuperação do auto-reparo, latência, consumo
              de tokens e custo estimado em USD
            </div>
          </div>

          <button
            type="button"
            className="btn btn-sm btn-ghost"
            onClick={handleRefresh}
            disabled={isRefreshing}
          >
            <RefreshCw size={14} className={isRefreshing ? 'spin' : undefined} />
            Atualizar
          </button>
        </div>

        {!summary ? (
          <p className="muted mono">Carregando métricas...</p>
        ) : (
          <div className="kpi-grid">
            <div className="kpi-card">
              <span className="kpi-label">Extrações Totais</span>
              <span className="kpi-value">{summary.total_jobs}</span>
              <span className="kpi-sub">
                {summary.completed_jobs} OK · {summary.needs_review_jobs} revisar ·{' '}
                {summary.failed_jobs} falhas
              </span>
            </div>

            <div className="kpi-card">
              <span className="kpi-label">Acurácia 1ª Passagem</span>
              <span className="kpi-value">{summary.first_pass_accuracy_rate}%</span>
              <span className="kpi-sub">
                {summary.reviewed_jobs} revisões humanas ({summary.human_edited_fields_count}{' '}
                campos editados)
              </span>
            </div>

            <div className="kpi-card">
              <span className="kpi-label">Auto-Reparo</span>
              <span className="kpi-value">{summary.self_healing_recovery_rate}%</span>
              <span className="kpi-sub">
                Acionado em {summary.self_healing_triggered_jobs} jobs
              </span>
            </div>

            <div className="kpi-card">
              <span className="kpi-label">Latência Média</span>
              <span className="kpi-value">{summary.avg_processing_time_ms} ms</span>
              <span className="kpi-sub">
                {summary.deduplicated_jobs} reusos de cache SHA-256
              </span>
            </div>

            <div className="kpi-card">
              <span className="kpi-label">Tokens Consumidos</span>
              <span className="kpi-value">
                {summary.total_tokens.toLocaleString('pt-BR')}
              </span>
              <span className="kpi-sub">
                In: {summary.total_prompt_tokens.toLocaleString('pt-BR')} · Out:{' '}
                {summary.total_completion_tokens.toLocaleString('pt-BR')}
              </span>
            </div>

            <div className="kpi-card">
              <span className="kpi-label">Custo Estimado</span>
              <span className="kpi-value">{formatUsd(summary.total_estimated_cost_usd)}</span>
              <span className="kpi-sub">
                {summary.total_batches} lotes · {summary.active_webhooks} webhooks ativos
              </span>
            </div>
          </div>
        )}
      </section>

      <section className="card stack-md">
        <div className="card-header" style={{ marginBottom: 0 }}>
          <h3 className="card-title">
            <Activity size={16} /> Desempenho por Template
          </h3>
        </div>

        {!metrics || metrics.by_template.length === 0 ? (
          <p className="muted">Ainda não há extrações suficientes para agrupar por template</p>
        ) : (
          <div className="table-editor-wrap">
            <table className="editorial-table">
              <thead>
                <tr>
                  <th>Template</th>
                  <th>Total</th>
                  <th>OK</th>
                  <th>Revisar</th>
                  <th>Falhas</th>
                  <th>Latência média</th>
                  <th>Tokens</th>
                  <th>Custo USD</th>
                </tr>
              </thead>
              <tbody>
                {metrics.by_template.map((row) => (
                  <tr key={row.template_id ?? row.template_name}>
                    <td>
                      <strong>{row.template_name}</strong>
                      {row.template_slug && (
                        <div className="muted mono" style={{ fontSize: '0.72rem' }}>
                          {row.template_slug}
                        </div>
                      )}
                    </td>
                    <td className="mono">{row.total_jobs}</td>
                    <td className="mono">{row.completed_jobs}</td>
                    <td className="mono">{row.needs_review_jobs}</td>
                    <td className="mono">{row.failed_jobs}</td>
                    <td className="mono">{row.avg_processing_time_ms} ms</td>
                    <td className="mono">{row.total_tokens.toLocaleString('pt-BR')}</td>
                    <td className="mono">{formatUsd(row.estimated_cost_usd)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <div className="two-col-grid">
        <section className="card stack-md">
          <div className="card-header" style={{ marginBottom: 0 }}>
            <h3 className="card-title">
              <AlertTriangle size={16} /> Alertas de Validação Frequentes
            </h3>
          </div>

          {!metrics || metrics.top_validation_issues.length === 0 ? (
            <p className="muted">Nenhum alerta de validação registrado até o momento</p>
          ) : (
            <div className="table-editor-wrap">
              <table className="editorial-table">
                <thead>
                  <tr>
                    <th>Campo</th>
                    <th>Código</th>
                    <th>Ocorrências</th>
                  </tr>
                </thead>
                <tbody>
                  {metrics.top_validation_issues.map((item) => (
                    <tr key={`${item.field}-${item.code}`}>
                      <td className="mono">{item.field}</td>
                      <td className="mono">{item.code}</td>
                      <td className="mono">
                        <strong>{item.count}</strong>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <section className="card stack-md">
          <div className="card-header" style={{ marginBottom: 0 }}>
            <h3 className="card-title">
              <Edit3 size={16} /> Campos Mais Editados por Humanos
            </h3>
          </div>

          {!metrics || metrics.most_edited_fields.length === 0 ? (
            <p className="muted">
              Nenhuma correção humana registrada ainda - quando revisões alterarem valores da IA, o ranking aparecerá aqui
            </p>
          ) : (
            <div className="table-editor-wrap">
              <table className="editorial-table">
                <thead>
                  <tr>
                    <th>Campo</th>
                    <th>Edições</th>
                  </tr>
                </thead>
                <tbody>
                  {metrics.most_edited_fields.map((item) => (
                    <tr key={item.field}>
                      <td className="mono">{item.field}</td>
                      <td className="mono">
                        <strong>{item.edits_count}</strong>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      </div>
    </div>
  );
}