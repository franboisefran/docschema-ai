import { useEffect, useMemo, useState } from 'react';
import {
  ArrowUpRight,
  BookOpen,
  FileSpreadsheet,
  History,
  Moon,
  Plus,
  Sun,
  Trash2,
} from 'lucide-react';
import { ConfirmModal } from './components/ConfirmModal';
import { ExtractionViewer } from './components/ExtractionViewer';
import { NewTemplateModal } from './components/NewTemplateModal';
import { StatusStamp } from './components/StatusStamp';
import { UploadPanel } from './components/UploadPanel';
import {
  createExtraction,
  createTemplate,
  deleteExtraction,
  deleteTemplate,
  getExtraction,
  listExtractions,
  listTemplates,
  retryExtraction,
  reviewExtraction,
  updateTemplate,
  type TemplatePayload,
} from './services/api';
import type { ExtractionJob, ExtractionTemplate } from './types/extraction';
import { exportBatchToCsv } from './utils/csv';

interface ConfirmDialogState {
  title: string;
  message: string;
  targetName: string;
  confirmLabel: string;
  onConfirm: () => Promise<void>;
}

const AUTHOR_HANDLE = '@franboisefran';
const AUTHOR_URL = 'https://github.com/franboisefran';
const API_DOCS_URL = (import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api').replace(
  /\/api\/?$/,
  '/docs/api',
);

export function App() {
  const [theme, setTheme] = useState<'light' | 'dark'>(() => {
    return (localStorage.getItem('docschema-theme') as 'light' | 'dark') || 'light';
  });

  const [templates, setTemplates] = useState<ExtractionTemplate[]>([]);
  const [selectedTemplateId, setSelectedTemplateId] = useState('');
  const [jobs, setJobs] = useState<ExtractionJob[]>([]);
  const [selectedJobId, setSelectedJobId] = useState<string | null>(null);
  const [isUploading, setIsUploading] = useState(false);
  const [apiError, setApiError] = useState<string | null>(null);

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

  const completedFilteredJobs = useMemo(
    () => filteredJobs.filter((j) => j.status === 'completed'),
    [filteredJobs],
  );

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('docschema-theme', theme);
  }, [theme]);

  useEffect(() => {
    async function bootstrap() {
      try {
        const [loadedTemplates, loadedJobs] = await Promise.all([
          listTemplates(),
          listExtractions(),
        ]);
        setTemplates(loadedTemplates);
        if (loadedTemplates.length > 0) {
          setSelectedTemplateId(loadedTemplates[0].id);
        }
        setJobs(loadedJobs);
        if (loadedJobs.length > 0) {
          setSelectedJobId(loadedJobs[0].id);
        }
      } catch (err) {
        setApiError(err instanceof Error ? err.message : 'Falha ao conectar na API.');
      }
    }

    bootstrap();
  }, []);

  // Polling automático a cada 2s enquanto houver job pendente ou processando
  useEffect(() => {
    const activeJobs = jobs.filter(
      (j) => j.status === 'pending' || j.status === 'processing',
    );
    if (activeJobs.length === 0) return;

    const timer = window.setInterval(async () => {
      try {
        const updated = await Promise.all(activeJobs.map((j) => getExtraction(j.id)));
        const byId = new Map(updated.map((j) => [j.id, j]));
        setJobs((prev) => prev.map((j) => byId.get(j.id) ?? j));
      } catch {
        // Silencia erro transitório de polling
      }
    }, 2000);

    return () => window.clearInterval(timer);
  }, [jobs]);

  async function handleUpload(file: File) {
    setApiError(null);
    setIsUploading(true);
    try {
      const created = await createExtraction(selectedTemplateId, file);
      setJobs((prev) => [created, ...prev]);
      setSelectedJobId(created.id);
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao enviar arquivo.');
    } finally {
      setIsUploading(false);
    }
  }

  async function handleSaveReview(
    jobId: string,
    reviewedData: Record<string, string | number | boolean | null>,
  ) {
    const updated = await reviewExtraction(jobId, reviewedData);
    setJobs((prev) => prev.map((j) => (j.id === updated.id ? updated : j)));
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
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao excluir extração.');
    }
  }

  function requestDeleteJob(jobId: string) {
    const target = jobs.find((j) => j.id === jobId);
    if (!target) return;

    setConfirmDialog({
      title: 'Excluir extração',
      targetName: target.original_filename,
      message:
        'Esta ação remove o registro do histórico e apaga o arquivo PDF armazenado no servidor.',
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
          setSelectedTemplateId(next[0]?.id ?? '');
        }
        return next;
      });
      if (templateFilter === template.id) {
        setTemplateFilter('');
      }
    } catch (err) {
      setApiError(err instanceof Error ? err.message : 'Erro ao excluir template.');
    }
  }

  function requestDeleteTemplate(template: ExtractionTemplate) {
    setConfirmDialog({
      title: 'Excluir template',
      targetName: `${template.name} (${template.fields.length} campos)`,
      message:
        'O schema será removido da lista, mas as extrações já processadas continuam preservadas no histórico.',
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
    exportBatchToCsv(completedFilteredJobs, selectedFilterTemplate?.name ?? 'extracoes');
  }

  return (
    <div className="app-shell">
      <header className="topbar">
        <div className="brand">
          <span className="brand-mark">DS/AI</span>
          <div>
            <h1 className="brand-title">DocSchema AI</h1>
            <div className="brand-sub">Extração Estruturada de Documentos</div>
          </div>
        </div>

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

      <main className={`main-grid ${isPdfOpen ? 'main-grid--wide' : ''}`}>
        <aside className="stack-md">
          {apiError && <div className="alert-error">{apiError}</div>}

          <UploadPanel
            templates={templates}
            selectedTemplateId={selectedTemplateId}
            onSelectTemplate={setSelectedTemplateId}
            onEditTemplate={(template) => {
              setEditingTemplate(template);
              setIsTemplateModalOpen(true);
            }}
            onDeleteTemplate={requestDeleteTemplate}
            onUpload={handleUpload}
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
                disabled={completedFilteredJobs.length === 0}
                title="Exportar todas as extrações concluídas exibidas em um único CSV"
              >
                <FileSpreadsheet size={13} /> CSV ({completedFilteredJobs.length})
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
                      </div>
                      <div className="row-between">
                        <span className="muted mono" style={{ fontSize: '0.74rem' }}>
                          {job.template?.name ?? '—'}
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

      <footer className="app-footer">
        <div className="footer-colophon">
          <span className="footer-dot" aria-hidden="true" />
          <span>DOCSCHEMA AI</span>
          <span>·</span>
          <span>Laravel + React + Redis</span>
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