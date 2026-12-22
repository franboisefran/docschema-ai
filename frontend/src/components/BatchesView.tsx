import { useState } from 'react';
import {
  ChevronDown,
  ChevronRight,
  Download,
  FileSpreadsheet,
  Layers,
  RefreshCw,
  Zap,
} from 'lucide-react';
import { getBatch, getBatchExportUrl } from '../services/api';
import type { ExtractionBatch } from '../types/extraction';
import { StatusStamp } from './StatusStamp';

interface BatchesViewProps {
  batches: ExtractionBatch[];
  onSelectJob: (jobId: string) => void;
  onRefresh: () => Promise<void>;
}

export function BatchesView({ batches, onSelectJob, onRefresh }: BatchesViewProps) {
  const [expandedBatchId, setExpandedBatchId] = useState<string | null>(null);
  const [loadedBatches, setLoadedBatches] = useState<Record<string, ExtractionBatch>>({});
  const [loadingBatchId, setLoadingBatchId] = useState<string | null>(null);
  const [isRefreshing, setIsRefreshing] = useState(false);

  async function toggleBatch(batch: ExtractionBatch) {
    if (expandedBatchId === batch.id) {
      setExpandedBatchId(null);
      return;
    }

    setExpandedBatchId(batch.id);
    setLoadingBatchId(batch.id);
    try {
      const detailed = await getBatch(batch.id);
      setLoadedBatches((prev) => ({ ...prev, [batch.id]: detailed }));
    } finally {
      setLoadingBatchId(null);
    }
  }

  async function handleRefresh() {
    setIsRefreshing(true);
    try {
      await onRefresh();
      if (expandedBatchId) {
        const detailed = await getBatch(expandedBatchId);
        setLoadedBatches((prev) => ({ ...prev, [expandedBatchId]: detailed }));
      }
    } finally {
      setIsRefreshing(false);
    }
  }

  return (
    <section className="card stack-md">
      <div className="card-header" style={{ marginBottom: 0 }}>
        <div>
          <h2 className="card-title">
            <Layers size={17} /> Processamento em Lote ({batches.length})
          </h2>
          <div className="muted">
            Acompanhe o envio de vários PDFs de uma vez, o reaproveitamento de arquivos repetidos e as
            exportações consolidadas em CSV ou JSON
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

      {batches.length === 0 ? (
        <p className="muted">
          Nenhum lote enviado ainda - na aba Extração, alterne o card de envio para{' '}
          <strong>Lote</strong> e selecione até 20 PDFs de uma vez
        </p>
      ) : (
        <div className="stack-md">
          {batches.map((batch) => {
            const detailed = loadedBatches[batch.id] ?? batch;
            const isExpanded = expandedBatchId === batch.id;
            const hasWarnings =
              batch.counts.failed > 0 || batch.counts.needs_review > 0;
            const jobs = detailed.jobs ?? [];

            return (
              <div key={batch.id} className="sub-card stack-md" style={{ gap: '0.75rem' }}>
                <div className="row-between" style={{ flexWrap: 'wrap' }}>
                  <div className="inline-actions">
                    <button
                      type="button"
                      className="btn btn-sm btn-ghost"
                      onClick={() => toggleBatch(batch)}
                      aria-expanded={isExpanded}
                    >
                      {isExpanded ? <ChevronDown size={14} /> : <ChevronRight size={14} />}
                      {isExpanded ? 'Ocultar itens' : 'Ver itens'}
                    </button>

                    <div>
                      <div className="title-with-stamp">
                        <strong style={{ fontSize: '0.96rem' }}>
                          {batch.name || 'Lote sem nome'}
                        </strong>
                        <StatusStamp status={batch.status} />
                      </div>
                      <div className="muted mono" style={{ fontSize: '0.74rem' }}>
                        {batch.template?.name ?? 'Template removido'} · v{batch.template_version} ·{' '}
                        {batch.created_at
                          ? new Date(batch.created_at).toLocaleString('pt-BR')
                          : ''}
                      </div>
                    </div>
                  </div>

                  <div className="inline-actions">
                    <a
                      href={getBatchExportUrl(batch.id, 'csv')}
                      className="btn btn-sm btn-sage"
                    >
                      <FileSpreadsheet size={14} /> Exportar CSV
                    </a>
                    <a
                      href={getBatchExportUrl(batch.id, 'json')}
                      className="btn btn-sm btn-ghost"
                    >
                      <Download size={14} /> Exportar JSON
                    </a>
                  </div>
                </div>

                <div className="stack-md" style={{ gap: '0.4rem' }}>
                  <div className="row-between mono" style={{ fontSize: '0.74rem' }}>
                    <span>
                      Progresso: {batch.finished_files}/{batch.total_files} arquivos (
                      {batch.progress_percent}%)
                    </span>
                    <div className="inline-actions">
                      <span className="pill pill-sage pill-mono">
                        OK: {batch.counts.completed}
                      </span>
                      {batch.counts.needs_review > 0 && (
                        <span className="pill pill-ochre pill-mono">
                          Revisar: {batch.counts.needs_review}
                        </span>
                      )}
                      {batch.counts.failed > 0 && (
                        <span className="pill pill-danger pill-mono">
                          Falhas: {batch.counts.failed}
                        </span>
                      )}
                      {batch.deduplicated_files > 0 && (
                        <span className="pill pill-mono">
                          <Zap size={11} /> Cache: {batch.deduplicated_files}
                        </span>
                      )}
                    </div>
                  </div>

                  <div className="progress-track">
                    <div
                      className={`progress-fill ${hasWarnings ? 'has-warnings' : ''}`}
                      style={{ width: `${batch.progress_percent}%` }}
                    />
                  </div>
                </div>

                {isExpanded && (
                  <div className="table-editor-wrap">
                    {loadingBatchId === batch.id ? (
                      <div className="muted mono" style={{ padding: '0.75rem' }}>
                        Carregando arquivos do lote...
                      </div>
                    ) : jobs.length === 0 ? (
                      <div className="muted mono" style={{ padding: '0.75rem' }}>
                        Nenhum arquivo vinculado a este lote
                      </div>
                    ) : (
                      <table className="editorial-table">
                        <thead>
                          <tr>
                            <th>Arquivo</th>
                            <th>Status</th>
                            <th>Alertas / Reparos</th>
                            <th>Tokens</th>
                            <th style={{ width: 110 }}>Ação</th>
                          </tr>
                        </thead>
                        <tbody>
                          {jobs.map((job) => (
                            <tr key={job.id}>
                              <td className="mono" style={{ fontWeight: 600 }}>
                                {job.original_filename}
                                {job.is_deduplicated && (
                                  <span
                                    className="pill pill-sage pill-mono"
                                    style={{ marginLeft: '0.45rem' }}
                                  >
                                    cache
                                  </span>
                                )}
                              </td>
                              <td>
                                <StatusStamp status={job.status} />
                              </td>
                              <td className="mono">
                                {(job.validation_issues ?? []).length} alertas ·{' '}
                                {job.repair_attempts ?? 0} reparos
                              </td>
                              <td className="mono">
                                {job.total_tokens !== null && job.total_tokens !== undefined
                                  ? job.total_tokens.toLocaleString('pt-BR')
                                  : '—'}
                              </td>
                              <td>
                                <button
                                  type="button"
                                  className="btn btn-sm btn-ghost"
                                  onClick={() => onSelectJob(job.id)}
                                >
                                  Abrir ficha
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
          })}
        </div>
      )}
    </section>
  );
}