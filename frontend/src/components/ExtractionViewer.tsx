import { useEffect, useState } from 'react';
import { Check, Code2, Copy, Download, FileText, RotateCcw, Save } from 'lucide-react';
import type { ExtractionJob, SchemaField } from '../types/extraction';
import { StatusStamp } from './StatusStamp';

interface ExtractionViewerProps {
  job: ExtractionJob | null;
  onSaveReview: (
    jobId: string,
    reviewedData: Record<string, string | number | boolean | null>,
  ) => Promise<void>;
  onRetry: (jobId: string) => Promise<void>;
}

function getConfidenceClass(pct: number): string {
  if (pct >= 85) return 'confidence-high';
  if (pct >= 60) return 'confidence-mid';
  return 'confidence-low';
}

function isLongTextField(field: SchemaField, value: string): boolean {
  if (field.type !== 'string') return false;
  const longNames = ['summary', 'description', 'notes', 'observations', 'address'];
  return longNames.includes(field.name.toLowerCase()) || value.length > 80;
}

export function ExtractionViewer({ job, onSaveReview, onRetry }: ExtractionViewerProps) {
  const [draft, setDraft] = useState<Record<string, string>>({});
  const [showJson, setShowJson] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [savedFeedback, setSavedFeedback] = useState(false);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    if (!job) {
      setDraft({});
      return;
    }

    const initial: Record<string, string> = {};
    for (const field of job.schema_snapshot) {
      const reviewed = job.reviewed_data?.[field.name];
      const extracted = job.extracted_data?.[field.name]?.value;
      const val = reviewed !== undefined ? reviewed : extracted;
      initial[field.name] = val === null || val === undefined ? '' : String(val);
    }
    setDraft(initial);
    setSavedFeedback(false);
  }, [job]);

  if (!job) {
    return (
      <section className="card">
        <div className="card-header">
          <h2 className="card-title">
            <FileText size={17} /> Ficha de Extração
          </h2>
        </div>
        <p className="muted">
          Selecione uma extração no histórico ou envie um PDF ao lado para visualizar e revisar os dados estruturados.
        </p>
      </section>
    );
  }

  function buildFinalPayload(): Record<string, string | number | boolean | null> {
    const result: Record<string, string | number | boolean | null> = {};
    for (const field of job!.schema_snapshot) {
      const raw = draft[field.name] ?? '';
      if (raw.trim() === '') {
        result[field.name] = null;
      } else if (field.type === 'number') {
        const parsed = Number(raw);
        result[field.name] = Number.isNaN(parsed) ? raw : parsed;
      } else if (field.type === 'integer') {
        const parsed = parseInt(raw, 10);
        result[field.name] = Number.isNaN(parsed) ? raw : parsed;
      } else if (field.type === 'boolean') {
        result[field.name] = raw === 'true';
      } else {
        result[field.name] = raw;
      }
    }
    return result;
  }

  async function handleSave() {
    if (!job) return;
    setIsSaving(true);
    try {
      await onSaveReview(job.id, buildFinalPayload());
      setSavedFeedback(true);
      setTimeout(() => setSavedFeedback(false), 2500);
    } finally {
      setIsSaving(false);
    }
  }

  async function handleCopyJson() {
    await navigator.clipboard.writeText(JSON.stringify(buildFinalPayload(), null, 2));
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  }

  function handleDownloadJson() {
    if (!job) return;
    const blob = new Blob([JSON.stringify(buildFinalPayload(), null, 2)], {
      type: 'application/json',
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${job.original_filename.replace(/\.pdf$/i, '')}.json`;
    a.click();
    URL.revokeObjectURL(url);
  }

  return (
    <section className="card stack-md">
      <div className="card-header" style={{ marginBottom: 0 }}>
        <div>
          <h2 className="card-title">
            <FileText size={17} /> {job.original_filename}
          </h2>
          <div className="muted mono" style={{ marginTop: '0.25rem' }}>
            {job.template?.name ?? 'Template removido'}
            {job.model ? ` · ${job.model}` : ''}
            {job.processing_time_ms ? ` · ${job.processing_time_ms} ms` : ''}
          </div>
        </div>
        <StatusStamp status={job.status} />
      </div>

      {(job.status === 'pending' || job.status === 'processing') && (
        <div className="muted mono">
          Aguardando worker do Redis processar o documento... atualizando automaticamente.
        </div>
      )}

      {job.status === 'failed' && (
        <div className="stack-md">
          <div className="alert-error">
            <strong>Erro na extração:</strong> {job.error_message ?? 'Erro desconhecido.'}
          </div>
          <div>
            <button type="button" className="btn btn-warm" onClick={() => onRetry(job.id)}>
              <RotateCcw size={15} /> Tentar novamente
            </button>
          </div>
        </div>
      )}

      {job.status === 'completed' && (
        <>
          <div className="row-between" style={{ flexWrap: 'wrap' }}>
            <div style={{ display: 'flex', gap: '0.5rem' }}>
              <button
                type="button"
                className={`btn btn-sm ${!showJson ? 'btn-primary' : 'btn-ghost'}`}
                onClick={() => setShowJson(false)}
              >
                Campos ({job.schema_snapshot.length})
              </button>
              <button
                type="button"
                className={`btn btn-sm ${showJson ? 'btn-primary' : 'btn-ghost'}`}
                onClick={() => setShowJson(true)}
              >
                <Code2 size={14} /> JSON
              </button>
            </div>

            <div style={{ display: 'flex', gap: '0.5rem' }}>
              <button type="button" className="btn btn-sm btn-ghost" onClick={handleCopyJson}>
                {copied ? <Check size={14} /> : <Copy size={14} />}
                {copied ? 'Copiado' : 'Copiar JSON'}
              </button>
              <button type="button" className="btn btn-sm btn-ghost" onClick={handleDownloadJson}>
                <Download size={14} /> Baixar
              </button>
            </div>
          </div>

          {showJson ? (
            <pre className="json-box">{JSON.stringify(buildFinalPayload(), null, 2)}</pre>
          ) : (
            <div className="stack-md">
              {job.schema_snapshot.map((field) => {
                const extracted = job.extracted_data?.[field.name];
                const confidencePct =
                  extracted && typeof extracted.confidence === 'number'
                    ? Math.round(extracted.confidence * 100)
                    : null;
                const value = draft[field.name] ?? '';
                const useTextarea = isLongTextField(field, value);

                return (
                  <div key={field.name} className="field-group" style={{ marginBottom: 0 }}>
                    <div className="row-between" style={{ alignItems: 'flex-start' }}>
                      <div className="field-meta">
                        <label className="field-title" htmlFor={`field-${field.name}`}>
                            {field.description || field.name}
                        </label>
                        <span className="field-tech-key">
                            {field.name} · {field.type}
                        </span>
                        </div>

                      {confidencePct !== null && (
                        <span className={`confidence-badge ${getConfidenceClass(confidencePct)}`}>
                          {confidencePct}%
                        </span>
                      )}
                    </div>

                    {field.type === 'enum' && field.options.length > 0 ? (
                      <select
                        id={`field-${field.name}`}
                        className="select"
                        value={value}
                        onChange={(e) =>
                          setDraft((prev) => ({ ...prev, [field.name]: e.target.value }))
                        }
                      >
                        <option value="">— vazio —</option>
                        {field.options.map((opt) => (
                          <option key={opt} value={opt}>
                            {opt}
                          </option>
                        ))}
                      </select>
                    ) : useTextarea ? (
                      <textarea
                        id={`field-${field.name}`}
                        className="textarea"
                        rows={3}
                        value={value}
                        onChange={(e) =>
                          setDraft((prev) => ({ ...prev, [field.name]: e.target.value }))
                        }
                      />
                    ) : (
                      <input
                        id={`field-${field.name}`}
                        className="input"
                        value={value}
                        onChange={(e) =>
                          setDraft((prev) => ({ ...prev, [field.name]: e.target.value }))
                        }
                      />
                    )}

                    {extracted?.evidence && (
                      <span className="muted" style={{ fontSize: '0.76rem' }}>
                        Trecho: “{extracted.evidence}”
                      </span>
                    )}
                  </div>
                );
              })}

              <div className="row-between" style={{ paddingTop: '0.5rem' }}>
                <span className="muted mono" style={{ fontSize: '0.75rem' }}>
                  {job.reviewed_data ? 'Revisão salva no banco' : 'Dados originais da IA'}
                </span>
                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={handleSave}
                  disabled={isSaving}
                >
                  {savedFeedback ? <Check size={15} /> : <Save size={15} />}
                  {isSaving ? 'Salvando...' : savedFeedback ? 'Revisão salva!' : 'Salvar revisão'}
                </button>
              </div>
            </div>
          )}
        </>
      )}
    </section>
  );
}