import { useEffect, useState } from 'react';
import { History, Moon, Plus, Sun } from 'lucide-react';
import { ExtractionViewer } from './components/ExtractionViewer';
import { NewTemplateModal } from './components/NewTemplateModal';
import { StatusStamp } from './components/StatusStamp';
import { UploadPanel } from './components/UploadPanel';
import {
  createExtraction,
  createTemplate,
  getExtraction,
  listExtractions,
  listTemplates,
  retryExtraction,
  reviewExtraction,
} from './services/api';
import type { ExtractionJob, ExtractionTemplate, SchemaField } from './types/extraction';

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
  const [isNewTemplateOpen, setIsNewTemplateOpen] = useState(false);

  const selectedJob = jobs.find((j) => j.id === selectedJobId) ?? null;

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
        setApiError(err instanceof Error ? err.message : 'Falha ao conectar na API');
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
      setApiError(err instanceof Error ? err.message : 'Erro ao enviar arquivo');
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

  async function handleCreateTemplate(input: {
    name: string;
    description?: string;
    fields: SchemaField[];
  }) {
    const created = await createTemplate(input);
    setTemplates((prev) =>
      [...prev, created].sort((a, b) => a.name.localeCompare(b.name)),
    );
    setSelectedTemplateId(created.id);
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

        <div className="topbar-actions">
          <button
            type="button"
            className="btn btn-sm btn-primary"
            onClick={() => setIsNewTemplateOpen(true)}
          >
            <Plus size={15} /> Novo Template
          </button>
          <button
            type="button"
            className="btn btn-sm btn-ghost"
            onClick={() => setTheme((t) => (t === 'light' ? 'dark' : 'light'))}
          >
            {theme === 'light' ? <Moon size={15} /> : <Sun size={15} />}
            {theme === 'light' ? 'Editorial Noturno' : 'Arquivo Retrô'}
          </button>
        </div>
      </header>

      <main className="main-grid">
        <aside className="stack-md">
          {apiError && <div className="alert-error">{apiError}</div>}

          <UploadPanel
            templates={templates}
            selectedTemplateId={selectedTemplateId}
            onSelectTemplate={setSelectedTemplateId}
            onUpload={handleUpload}
            isUploading={isUploading}
          />

          <section className="card">
            <div className="card-header">
              <h2 className="card-title">
                <History size={17} /> Histórico ({jobs.length})
              </h2>
            </div>

            {jobs.length === 0 ? (
              <p className="muted">Nenhuma extração registrada ainda</p>
            ) : (
              <div className="job-list">
                {jobs.map((job) => (
                  <button
                    key={job.id}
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
                ))}
              </div>
            )}
          </section>
        </aside>

        <ExtractionViewer
          job={selectedJob}
          onSaveReview={handleSaveReview}
          onRetry={handleRetry}
        />
      </main>

      {isNewTemplateOpen && (
        <NewTemplateModal
          onClose={() => setIsNewTemplateOpen(false)}
          onCreate={handleCreateTemplate}
        />
      )}
    </div>
  );
}

export default App;