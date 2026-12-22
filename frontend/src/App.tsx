import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  ArrowUpRight,
  BarChart3,
  BookOpen,
  FileSpreadsheet,
  FileText,
  History,
  Layers,
  Moon,
  Plus,
  Sun,
  Trash2,
  Webhook,
  Zap,
} from 'lucide-react';
import { BatchesView } from './components/BatchesView';
import { ConfirmModal } from './components/ConfirmModal';
import { ExtractionViewer } from './components/ExtractionViewer';
import { IntegrationsView } from './components/IntegrationsView';
import { MetricsView } from './components/MetricsView';
import { NewTemplateModal } from './components/NewTemplateModal';
import { StatusStamp } from './components/StatusStamp';
import { UploadPanel } from './components/UploadPanel';
import {
  API_BASE,
  createBatch,
  createExtraction,
  createTemplate,
  deleteExtraction,
  deleteTemplate,
  extractSample,
  getExtraction,
  getMetrics,
  listBatches,
  listExtractions,
  listSamples,
  listTemplates,
  retryExtraction,
  reviewExtraction,
  updateTemplate,
  type TemplatePayload,
} from './services/api';
import type {
  ExtractionBatch,
  ExtractionJob,
  ExtractionTemplate,
  FieldValue,
  MetricsData,
  SampleDocument,
} from './types/extraction';
import { exportBatchToCsv } from './utils/csv';

interface ConfirmDialogState {
  title: string;
  message: string;
  targetName: string;
  confirmLabel: string;
  onConfirm: () => Promise<void>;
}

type AppSection = 'workspace' | 'batches' | 'metrics' | 'integrations';

const AUTHOR_HANDLE = '@franboisefran';
const AUTHOR_URL = 'https://github.com/franboisefran';
const API_DOCS_URL = API_BASE.replace(/\/api\/?$/, '/docs/api');

export function App() {
  const [theme, setTheme] = useState<'light' | 'dark'>(() => {
    return (localStorage.getItem('docschema-theme') as 'light' | 'dark') || 'light';
  });

  const [activeSection, setActiveSection] = useState<AppSection>('workspace');

  const [templates, setTemplates] = useState<ExtractionTemplate[]>([]);
  const [samples, setSamples] = useState<SampleDocument[]>([]);
  const [batches, setBatches] = useState<ExtractionBatch[]>([]);
  const [metrics, setMetrics] = useState<MetricsData | null>(null);
  const [selectedTemplateId, setSelectedTemplateId] = useState('');
  const [jobs, setJobs] = useState<ExtractionJob[]>([]);
  const [selectedJobId, setSelectedJobId] = useState<string | null>(null);
  const [isUploading, setIsUploading] = useState(false);
  const [apiError, setApiError] = useState<string | null>(null);
  const [infoNotice, setInfoNotice] = useState<string | null>(null);

  const [isTemplateModalOpen, setIsTemplateModalOpen] = useState(false);
  const [editingTemplate, setEditingTemplate] = useState<ExtractionTemplate | null>(null);
  const [isPdfOpen, setIsPdfOpen] = useState(false);

  const [confirmDialog, setConfirmDialog] = useState<ConfirmDialogState | null>(null);
  const [isConfirming, setIsConfirming] = useState(false);

  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [templateFilter, setTemplateFilter] = useState('');

  const selectedJob = jobs.find((j) => j.id === selectedJobId) ?? null;

  const filteredJobs = useMemo(() => {
    const query = searchQuery.trim().toLowerCase();
    return jobs.filter((job) => {
      if (statusFilter && job.status !== statusFilter) return false;
      if (templateFilter && job.extraction_template_id !== templateFilter) return false;
      if (query && !job.original_filename.toLowerCase().includes(query)) return false;
      return true;
    });
  }, [jobs, searchQuery, statusFilter, templateFilter]);

  const exportableFilteredJobs = useMemo(
    () =>
      filteredJobs.filter((j) => j.status === 'completed' || j.status === 'needs_review'),
    [filteredJobs],
  );

  const activeBatchesCount = useMemo(
    () => batches.filter((b) => b.status === 'pending' || b.status === 'processing').length,
    [batches],
  );

  const refreshMetrics = useCallback(async () => {
    try {
      const loaded = await getMetrics();
      setMetrics(loaded);
    } catch {
      // Silencia erro transitório de telemetria
    }
  }, []);

  const refreshBatches = useCallback(async () => {
    try {
      const loaded = await listBatches();
      setBatches(loaded);
    } catch {
      // Silencia erro transitório de lotes
    }
  }, []);

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('docschema-theme', theme);
  }, [theme]);

  useEffect(() => {
    async function bootstrap() {
      try {
        const [loadedTemplates, loadedJobs, loadedSamples, loadedBatches, loadedMetrics] =
          await Promise.all([
            listTemplates(),
            listExtractions(),
            listSamples().catch(() => [] as SampleDocument[]),
            listBatches().catch(() => [] as ExtractionBatch[]),
            getMetrics().catch(() => null),
          ]);

        setTemplates(loadedTemplates);
        setJobs(loadedJobs);
        setSamples(loadedSamples);
        setBatches(loadedBatches);
        setMetrics(loadedMetrics);

        if (loadedJobs.length > 0) {
          setSelectedJobId(loadedJobs[0].id);
        }
      } catch (err) {
        setApiError(err instanceof Error ? err.message : 'Falha ao conectar na API');
      }
    }

    bootstrap();
  }, []);

  // Polling automático a cada 2s enquanto houver job ou lote em andamento
  useEffect(() => {
    const activeJobs = jobs.filter(
      (j) => j.status === 'pending' || j.status === 'processing',
    );
    const hasActiveBatches = batches.some(
      (b) => b.status === 'pending' || b.status === 'processing',
    );

    if (activeJobs.length === 0 && !hasActiveBatches) return;

    const timer = window.setInterval(async () => {
      try {
        if (activeJobs.length > 0) {
          const updated = await Promise.all(activeJobs.map((j) => getExtraction(j.id)));
          const byId = new Map(updated.map((j) => [j.id, j]));
          setJobs((prev) => prev.map((j) => byId.get(j.id) ?? j));
        }

        if (hasActiveBatches) {
          const [loadedBatches, loadedJobs] = await Promise.all([
            listBatches(),
            listExtractions(),
          ]);
          setBatches(loadedBatches);
          setJobs(loadedJobs);
        }

        await refreshMetrics();
      } catch {
        // Silencia erro transitório de polling
      }
    }, 2000);

    return () => window.clearInterval(timer);
  }, [jobs, batches, refreshMetrics]);

  async function handleUploadSingle(file: File, forceReprocess: boolean) {
    setApiError(null);
    setInfoNotice(null);
    setIsUploading(true);
    try {
      const { job: created, deduplicated } = await createExtraction(
        selectedTemplateId,
        file,
        forceReprocess,
      );
      setJobs((prev) => [created, ...prev]);
      setSelectedJobId(created.id);
      if (deduplicated) {
        setInfoNotice(
          `Arquivo já processado antes: os dados de "${created.original_filename}" foram reaproveitados instantaneamente, sem custo`,
        );
      }
      await refreshMetrics();
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao enviar arquivo');
    } finally {
      setIsUploading(false);
    }
  }

  async function handleUploadBatch(
    files: File[],
    batchName: string,
    forceReprocess: boolean,
  ) {
    setApiError(null);
    setInfoNotice(null);
    setIsUploading(true);
    try {
      const createdBatch = await createBatch(selectedTemplateId, files, {
        name: batchName,
        forceReprocess,
      });
      setBatches((prev) => [createdBatch, ...prev]);
      const reloadedJobs = await listExtractions();
      setJobs(reloadedJobs);
      if (reloadedJobs.length > 0) {
        setSelectedJobId(reloadedJobs[0].id);
      }
      setInfoNotice(
        `Lote "${createdBatch.name}" criado com ${createdBatch.total_files} arquivos (${createdBatch.deduplicated_files} reaproveitados do cache)`,
      );
      setActiveSection('batches');
      await refreshMetrics();
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao enviar lote');
    } finally {
      setIsUploading(false);
    }
  }

  async function handleRunSample(slug: string, forceReprocess: boolean) {
    setApiError(null);
    setInfoNotice(null);
    setIsUploading(true);
    try {
      const { job: created, deduplicated } = await extractSample(slug, forceReprocess);
      setJobs((prev) => [created, ...prev]);
      setSelectedJobId(created.id);
      if (deduplicated) {
        setInfoNotice(
          `Amostra "${created.original_filename}" carregada instantaneamente do histórico`,
        );
      } else {
        setInfoNotice(
          `PDF de amostra "${created.original_filename}" enviado para processamento`,
        );
      }
      await refreshMetrics();
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao executar amostra');
    } finally {
      setIsUploading(false);
    }
  }

  async function handleSaveReview(
    jobId: string,
    reviewedData: Record<string, FieldValue>,
    approve = true,
  ) {
    const updated = await reviewExtraction(jobId, reviewedData, approve);
    setJobs((prev) => prev.map((j) => (j.id === updated.id ? updated : j)));
    await refreshMetrics();
  }

  async function handleRetry(jobId: string) {
    const updated = await retryExtraction(jobId);
    setJobs((prev) => prev.map((j) => (j.id === updated.id ? updated : j)));
  }

  async function executeDeleteJob(jobId: string) {
    setApiError(null);
    try {
      await deleteExtraction(jobId);
      setJobs((prev) => {
        const next = prev.filter((j) => j.id !== jobId);
        if (selectedJobId === jobId) {
          setSelectedJobId(next[0]?.id ?? null);
        }
        return next;
      });
      await refreshMetrics();
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao excluir extração');
    }
  }

  function requestDeleteJob(jobId: string) {
    const target = jobs.find((j) => j.id === jobId);
    if (!target) return;

    setConfirmDialog({
      title: 'Excluir extração',
      targetName: target.original_filename,
      message:
        'Esta ação remove o registro do histórico e apaga o arquivo PDF armazenado quando não houver outros jobs referenciando o mesmo arquivo',
      confirmLabel: 'Excluir extração',
      onConfirm: () => executeDeleteJob(jobId),
    });
  }

  async function handleSaveTemplate(input: TemplatePayload, templateId?: string) {
    if (templateId) {
      const updated = await updateTemplate(templateId, input);
      setTemplates((prev) =>
        prev
          .map((t) => (t.id === updated.id ? updated : t))
          .sort((a, b) => a.name.localeCompare(b.name)),
      );
      setSelectedTemplateId(updated.id);
      return;
    }

    const created = await createTemplate(input);
    setTemplates((prev) =>
      [...prev, created].sort((a, b) => a.name.localeCompare(b.name)),
    );
    setSelectedTemplateId(created.id);
  }

  async function executeDeleteTemplate(template: ExtractionTemplate) {
    setApiError(null);
    try {
      await deleteTemplate(template.id);
      setTemplates((prev) => {
        const next = prev.filter((t) => t.id !== template.id);
        if (selectedTemplateId === template.id) {
          setSelectedTemplateId('');
        }
        return next;
      });
      if (templateFilter === template.id) {
        setTemplateFilter('');
      }
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao excluir template');
    }
  }

  function requestDeleteTemplate(template: ExtractionTemplate) {
    setConfirmDialog({
      title: 'Excluir template',
      targetName: `${template.name} (${template.fields.length} campos · v${template.version ?? 1})`,
      message:
        'O schema será removido da lista, mas as extrações já processadas continuam preservadas no histórico',
      confirmLabel: 'Excluir template',
      onConfirm: () => executeDeleteTemplate(template),
    });
  }

  async function handleConfirmDialog() {
    if (!confirmDialog) return;
    setIsConfirming(true);
    try {
      await confirmDialog.onConfirm();
      setConfirmDialog(null);
    } finally {
      setIsConfirming(false);
    }
  }

  function handleBatchExport() {
    const selectedFilterTemplate = templates.find((t) => t.id === templateFilter);
    exportBatchToCsv(exportableFilteredJobs, selectedFilterTemplate?.name ?? 'extracoes');
  }

  async function handleOpenJobFromBatch(jobId: string) {
    if (!jobs.some((j) => j.id === jobId)) {
      const loaded = await getExtraction(jobId);
      setJobs((prev) => [loaded, ...prev]);
    }
    setSelectedJobId(jobId);
    setActiveSection('workspace');
  }

  return (
    <div className="app-shell">
      <header className="topbar">
        <div className="brand">
          <span className="brand-mark">DS/AI</span>
          <div>
            <h1 className="brand-title">DocSchema AI</h1>
            <div className="brand-sub">Extração estruturada de documentos</div>
          </div>
        </div>

        <nav className="topbar-nav" aria-label="Navegação principal">
          <button
            type="button"
            className={`nav-tab ${activeSection === 'workspace' ? 'active' : ''}`}
            onClick={() => setActiveSection('workspace')}
          >
            <FileText size={14} /> Extração
          </button>
          <button
            type="button"
            className={`nav-tab ${activeSection === 'batches' ? 'active' : ''}`}
            onClick={() => {
              setActiveSection('batches');
              refreshBatches();
            }}
          >
            <Layers size={14} /> Lotes
            {activeBatchesCount > 0 && (
              <span className="nav-badge">{activeBatchesCount}</span>
            )}
          </button>
          <button
            type="button"
            className={`nav-tab ${activeSection === 'metrics' ? 'active' : ''}`}
            onClick={() => {
              setActiveSection('metrics');
              refreshMetrics();
            }}
          >
            <BarChart3 size={14} /> Telemetria
          </button>
          <button
            type="button"
            className={`nav-tab ${activeSection === 'integrations' ? 'active' : ''}`}
            onClick={() => setActiveSection('integrations')}
          >
            <Webhook size={14} /> Integrações
          </button>
        </nav>

        <div className="topbar-actions">
          <button
            type="button"
            className="btn btn-sm btn-primary"
            onClick={() => {
              setEditingTemplate(null);
              setIsTemplateModalOpen(true);
            }}
          >
            <Plus size={15} /> Novo template
          </button>
          <button
            type="button"
            className="btn btn-sm btn-ghost"
            onClick={() => setTheme((t) => (t === 'light' ? 'dark' : 'light'))}
          >
            {theme === 'light' ? <Moon size={15} /> : <Sun size={15} />}
            {theme === 'light' ? 'Editorial noturno' : 'Arquivo retrô'}
          </button>
        </div>
      </header>

      {activeSection === 'workspace' ? (
        <main className={`main-grid ${isPdfOpen ? 'main-grid--wide' : ''}`}>
          <aside className="stack-md">
            {apiError && <div className="alert-error">{apiError}</div>}
            {infoNotice && (
              <div className="alert-success row-between">
                <span>{infoNotice}</span>
                <button
                  type="button"
                  className="btn btn-sm btn-ghost"
                  onClick={() => setInfoNotice(null)}
                >
                  OK
                </button>
              </div>
            )}

            <UploadPanel
              templates={templates}
              samples={samples}
              selectedTemplateId={selectedTemplateId}
              onSelectTemplate={setSelectedTemplateId}
              onEditTemplate={(template) => {
                setEditingTemplate(template);
                setIsTemplateModalOpen(true);
              }}
              onDeleteTemplate={requestDeleteTemplate}
              onUploadSingle={handleUploadSingle}
              onUploadBatch={handleUploadBatch}
              onRunSample={handleRunSample}
              isUploading={isUploading}
            />

            <section className="card">
              <div className="card-header">
                <h2 className="card-title">
                  <History size={17} /> Histórico ({filteredJobs.length})
                </h2>

                <button
                  type="button"
                  className="btn btn-sm btn-sage"
                  onClick={handleBatchExport}
                  disabled={exportableFilteredJobs.length === 0}
                  title="Exportar todas as extrações concluídas ou em revisão exibidas em um único CSV"
                >
                  <FileSpreadsheet size={13} /> CSV ({exportableFilteredJobs.length})
                </button>
              </div>

              <div className="history-filters">
                <input
                  type="search"
                  className="input input-sm"
                  placeholder="Buscar por nome do arquivo..."
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />

                <div className="history-filter-row">
                  <select
                    className="select select-sm"
                    value={templateFilter}
                    onChange={(e) => setTemplateFilter(e.target.value)}
                    aria-label="Filtrar por template"
                  >
                    <option value="">Todos templates</option>
                    {templates.map((t) => (
                      <option key={t.id} value={t.id}>
                        {t.name}
                      </option>
                    ))}
                  </select>

                  <select
                    className="select select-sm"
                    value={statusFilter}
                    onChange={(e) => setStatusFilter(e.target.value)}
                    aria-label="Filtrar por status"
                  >
                    <option value="">Todos status</option>
                    <option value="completed">Concluído</option>
                    <option value="needs_review">Revisar</option>
                    <option value="processing">Processando</option>
                    <option value="pending">Pendente</option>
                    <option value="failed">Falhou</option>
                  </select>
                </div>
              </div>

              {filteredJobs.length === 0 ? (
                <p className="muted">
                  {jobs.length === 0
                    ? 'Nenhuma extração registrada'
                    : 'Nenhuma extração encontrada para os filtros aplicados'}
                </p>
              ) : (
                <div className="job-list">
                  {filteredJobs.map((job) => (
                    <div key={job.id} className="job-card-wrap">
                      <button
                        type="button"
                        className={`job-item ${job.id === selectedJobId ? 'selected' : ''}`}
                        onClick={() => setSelectedJobId(job.id)}
                      >
                        <div className="row-between">
                          <strong style={{ fontSize: '0.88rem', wordBreak: 'break-word' }}>
                            {job.original_filename}
                          </strong>
                          {job.is_deduplicated && (
                            <span title="Resultado reaproveitado do histórico">
                              <Zap size={13} />
                            </span>
                          )}
                        </div>
                        <div className="row-between">
                          <span className="muted mono" style={{ fontSize: '0.74rem' }}>
                            {job.template?.name ?? '—'} · v{job.template_version ?? 1}
                          </span>
                          <StatusStamp status={job.status} />
                        </div>
                      </button>

                      <button
                        type="button"
                        className="btn btn-icon-danger"
                        onClick={() => requestDeleteJob(job.id)}
                        title="Excluir extração"
                        aria-label={`Excluir ${job.original_filename}`}
                      >
                        <Trash2 size={14} />
                      </button>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </aside>

          <ExtractionViewer
            job={selectedJob}
            isPdfOpen={isPdfOpen}
            onTogglePdf={() => setIsPdfOpen((open) => !open)}
            onSaveReview={handleSaveReview}
            onRetry={handleRetry}
            onDelete={requestDeleteJob}
          />
        </main>
      ) : (
        <main className="single-column-main stack-md">
          {apiError && <div className="alert-error">{apiError}</div>}

          {activeSection === 'batches' && (
            <BatchesView
              batches={batches}
              onSelectJob={handleOpenJobFromBatch}
              onRefresh={refreshBatches}
            />
          )}

          {activeSection === 'metrics' && (
            <MetricsView metrics={metrics} onRefresh={refreshMetrics} />
          )}

          {activeSection === 'integrations' && (
            <IntegrationsView templates={templates} />
          )}
        </main>
      )}

      <footer className="app-footer">
        <div className="footer-colophon">
          <span className="footer-dot" aria-hidden="true" />
          <span>DOCSCHEMA AI</span>
          <span>·</span>
          <span>Laravel 13 + React + PostgreSQL + Redis</span>
        </div>

        <div className="footer-right">
          <a
            href={API_DOCS_URL}
            target="_blank"
            rel="noreferrer"
            className="footer-link"
          >
            <BookOpen size={13} />
            API Docs
          </a>

          <a
            href={AUTHOR_URL}
            target="_blank"
            rel="noreferrer"
            className="footer-link footer-author"
          >
            feito por {AUTHOR_HANDLE}
            <ArrowUpRight size={13} />
          </a>
        </div>
      </footer>

      {isTemplateModalOpen && (
        <NewTemplateModal
          initialTemplate={editingTemplate}
          onClose={() => {
            setIsTemplateModalOpen(false);
            setEditingTemplate(null);
          }}
          onSave={handleSaveTemplate}
        />
      )}

      {confirmDialog && (
        <ConfirmModal
          title={confirmDialog.title}
          message={confirmDialog.message}
          targetName={confirmDialog.targetName}
          confirmLabel={confirmDialog.confirmLabel}
          isLoading={isConfirming}
          onCancel={() => setConfirmDialog(null)}
          onConfirm={handleConfirmDialog}
        />
      )}
    </div>
  );
}

export default App;