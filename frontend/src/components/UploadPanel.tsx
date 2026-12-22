import { useRef, useState } from 'react';
import {
  FileUp,
  Layers,
  Pencil,
  Send,
  Sparkles,
  Trash2,
  X,
} from 'lucide-react';
import type { ExtractionTemplate, SampleDocument } from '../types/extraction';

interface UploadPanelProps {
  templates: ExtractionTemplate[];
  samples: SampleDocument[];
  selectedTemplateId: string;
  onSelectTemplate: (id: string) => void;
  onEditTemplate: (template: ExtractionTemplate) => void;
  onDeleteTemplate: (template: ExtractionTemplate) => void;
  onUploadSingle: (file: File, forceReprocess: boolean) => Promise<void>;
  onUploadBatch: (files: File[], batchName: string, forceReprocess: boolean) => Promise<void>;
  onRunSample: (slug: string, forceReprocess: boolean) => Promise<void>;
  isUploading: boolean;
}

export function UploadPanel({
  templates,
  samples,
  selectedTemplateId,
  onSelectTemplate,
  onEditTemplate,
  onDeleteTemplate,
  onUploadSingle,
  onUploadBatch,
  onRunSample,
  isUploading,
}: UploadPanelProps) {
  const [mode, setMode] = useState<'single' | 'batch'>('single');
  const [selectedFiles, setSelectedFiles] = useState<File[]>([]);
  const [batchName, setBatchName] = useState('');
  const [forceReprocess, setForceReprocess] = useState(false);
  const [isDragging, setIsDragging] = useState(false);
  const [localError, setLocalError] = useState<string | null>(null);
  const [runningSampleSlug, setRunningSampleSlug] = useState<string | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const selectedTemplate = templates.find((t) => t.id === selectedTemplateId) ?? null;
  const autoDetectTemplate = templates.find((t) => t.slug === 'auto-detect') ?? null;
  const specificTemplates = templates.filter((t) => t.slug !== 'auto-detect');

  function handleIncomingFiles(fileList: FileList | null) {
    setLocalError(null);
    if (!fileList || fileList.length === 0) return;

    const valid: File[] = [];
    for (const file of Array.from(fileList)) {
      if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
        setLocalError('Envie apenas arquivos no formato PDF.');
        return;
      }
      valid.push(file);
    }

    if (mode === 'single') {
      setSelectedFiles([valid[0]]);
    } else {
      setSelectedFiles((prev) => [...prev, ...valid].slice(0, 20));
    }
  }

  function removeFileAt(index: number) {
    setSelectedFiles((prev) => prev.filter((_, i) => i !== index));
  }

  async function handleSubmit(e: React.SyntheticEvent<HTMLFormElement>) {
    e.preventDefault();
    if (selectedFiles.length === 0 || !selectedTemplateId) return;

    setLocalError(null);
    if (mode === 'single') {
      await onUploadSingle(selectedFiles[0], forceReprocess);
    } else {
      await onUploadBatch(selectedFiles, batchName, forceReprocess);
      setBatchName('');
    }

    setSelectedFiles([]);
    if (inputRef.current) {
      inputRef.current.value = '';
    }
  }

  async function handleSampleClick(slug: string) {
    setLocalError(null);
    setRunningSampleSlug(slug);
    try {
      await onRunSample(slug, forceReprocess);
    } finally {
      setRunningSampleSlug(null);
    }
  }

  return (
    <section className="card">
      <div className="card-header">
        <h2 className="card-title">
          {mode === 'single' ? <FileUp size={17} /> : <Layers size={17} />}
          {mode === 'single' ? 'Nova extração' : 'Novo lote'}
        </h2>

        <div className="segmented-control" role="tablist" aria-label="Modo de envio">
          <button
            type="button"
            className={`segmented-btn ${mode === 'single' ? 'active' : ''}`}
            onClick={() => {
              setMode('single');
              setSelectedFiles((prev) => prev.slice(0, 1));
            }}
          >
            1 PDF
          </button>
          <button
            type="button"
            className={`segmented-btn ${mode === 'batch' ? 'active' : ''}`}
            onClick={() => setMode('batch')}
          >
            Lote
          </button>
        </div>
      </div>

      <form onSubmit={handleSubmit}>
        <div className="field-group">
          <div className="row-between">
            <label className="field-label" htmlFor="template-select">
              Template de Schema
            </label>

            {selectedTemplate && (
              <div className="inline-actions">
                <span className="pill pill-mono">v{selectedTemplate.version ?? 1}</span>
                <button
                  type="button"
                  className="btn btn-sm btn-ghost"
                  onClick={() => onEditTemplate(selectedTemplate)}
                  disabled={isUploading}
                  title="Editar template selecionado"
                >
                  <Pencil size={12} /> Editar
                </button>
                <button
                  type="button"
                  className="btn btn-sm btn-icon-danger"
                  onClick={() => onDeleteTemplate(selectedTemplate)}
                  disabled={isUploading}
                  title="Excluir template selecionado"
                  aria-label="Excluir template selecionado"
                >
                  <Trash2 size={13} />
                </button>
              </div>
            )}
          </div>

          <select
            id="template-select"
            className="select"
            value={selectedTemplateId}
            onChange={(e) => onSelectTemplate(e.target.value)}
            disabled={isUploading || templates.length === 0}
          >
            {templates.length === 0 ? (
              <option value="">Nenhum template cadastrado</option>
            ) : (
              <>
                <option value="" disabled>
                  Selecione um template
                </option>

                {autoDetectTemplate && (
                  <optgroup label="Modo livre">
                    <option value={autoDetectTemplate.id}>
                      {autoDetectTemplate.name} ({autoDetectTemplate.fields.length} campos · v
                      {autoDetectTemplate.version ?? 1})
                    </option>
                  </optgroup>
                )}

                <optgroup label="Schemas específicos">
                  {specificTemplates.map((template) => (
                    <option key={template.id} value={template.id}>
                      {template.name} ({template.fields.length} campos · v{template.version ?? 1})
                    </option>
                  ))}
                </optgroup>
              </>
            )}
          </select>

          {selectedTemplate?.description && (
            <span className="muted">{selectedTemplate.description}</span>
          )}
        </div>

        {mode === 'batch' && (
          <div className="field-group">
            <label className="field-label" htmlFor="batch-name">
              Nome do Lote (opcional)
            </label>
            <input
              id="batch-name"
              className="input"
              placeholder="Ex: Notas fiscais — dezembro 2026"
              value={batchName}
              onChange={(e) => setBatchName(e.target.value)}
              disabled={isUploading}
            />
          </div>
        )}

        <div className="field-group">
          <span className="field-label">
            {mode === 'single'
              ? 'Documento PDF'
              : `Documentos PDF (${selectedFiles.length}/20)`}
          </span>
          <div
            className={`dropzone ${isDragging ? 'active' : ''}`}
            onClick={() => inputRef.current?.click()}
            onDragOver={(e) => {
              e.preventDefault();
              setIsDragging(true);
            }}
            onDragLeave={() => setIsDragging(false)}
            onDrop={(e) => {
              e.preventDefault();
              setIsDragging(false);
              handleIncomingFiles(e.dataTransfer.files);
            }}
          >
            <input
              ref={inputRef}
              type="file"
              accept="application/pdf,.pdf"
              multiple={mode === 'batch'}
              hidden
              onChange={(e) => handleIncomingFiles(e.target.files)}
            />

            {selectedFiles.length === 1 && mode === 'single' ? (
              <div>
                <strong>{selectedFiles[0].name}</strong>
                <div className="muted mono">
                  {(selectedFiles[0].size / 1024).toFixed(1)} KB — clique para trocar
                </div>
              </div>
            ) : selectedFiles.length > 0 && mode === 'batch' ? (
              <div>
                <strong>{selectedFiles.length} PDFs selecionados</strong>
                <div className="muted">Clique ou arraste para adicionar mais arquivos</div>
              </div>
            ) : (
              <div>
                <strong>
                  {mode === 'single'
                    ? 'Arraste um PDF ou clique para selecionar'
                    : 'Arraste até 20 PDFs ou clique para selecionar'}
                </strong>
                <div className="muted">Máximo 10 MB por arquivo</div>
              </div>
            )}
          </div>

          {mode === 'batch' && selectedFiles.length > 0 && (
            <div className="batch-file-list">
              {selectedFiles.map((file, idx) => (
                <div key={`${file.name}-${idx}`} className="batch-file-chip">
                  <span className="mono" style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>
                    {file.name}
                  </span>
                  <button
                    type="button"
                    className="chip-remove"
                    onClick={() => removeFileAt(idx)}
                    aria-label={`Remover ${file.name}`}
                  >
                    <X size={12} />
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>

        <label className="checkbox-row" style={{ marginBottom: '0.85rem' }}>
          <input
            type="checkbox"
            checked={forceReprocess}
            onChange={(e) => setForceReprocess(e.target.checked)}
            disabled={isUploading}
          />
          Ignorar resultado em cache (forçar nova leitura pela IA)
        </label>

        {localError && (
          <div className="alert-error" style={{ marginBottom: '0.9rem' }}>
            {localError}
          </div>
        )}

        <button
          type="submit"
          className="btn btn-primary"
          style={{ width: '100%' }}
          disabled={selectedFiles.length === 0 || !selectedTemplateId || isUploading}
        >
          <Send size={15} />
          {isUploading
            ? 'Enviando para a fila...'
            : mode === 'single'
              ? 'Extrair dados'
              : `Enfileirar lote (${selectedFiles.length})`}
        </button>
      </form>

      {samples.length > 0 && (
        <div className="sample-strip">
          <div className="sample-strip-header">
            <Sparkles size={13} />
            <span>Testar com PDF pronto (1 clique)</span>
          </div>
          <div className="sample-buttons">
            {samples.map((sample) => (
              <button
                key={sample.slug}
                type="button"
                className="btn btn-sm btn-ghost sample-btn"
                disabled={!sample.available || isUploading || runningSampleSlug !== null}
                onClick={() => handleSampleClick(sample.slug)}
                title={sample.description}
              >
                {runningSampleSlug === sample.slug
                  ? 'Gerando...'
                  : sample.template_name ?? sample.title}
              </button>
            ))}
          </div>
        </div>
      )}
    </section>
  );
}