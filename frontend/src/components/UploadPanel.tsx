import { useRef, useState } from 'react';
import { FileUp, Pencil, Send, Trash2 } from 'lucide-react';
import type { ExtractionTemplate } from '../types/extraction';

interface UploadPanelProps {
  templates: ExtractionTemplate[];
  selectedTemplateId: string;
  onSelectTemplate: (id: string) => void;
  onEditTemplate: (template: ExtractionTemplate) => void;
  onDeleteTemplate: (template: ExtractionTemplate) => void;
  onUpload: (file: File) => Promise<void>;
  isUploading: boolean;
}

export function UploadPanel({
  templates,
  selectedTemplateId,
  onSelectTemplate,
  onEditTemplate,
  onDeleteTemplate,
  onUpload,
  isUploading,
}: UploadPanelProps) {
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [isDragging, setIsDragging] = useState(false);
  const [localError, setLocalError] = useState<string | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const selectedTemplate = templates.find((t) => t.id === selectedTemplateId) ?? null;
  const autoDetectTemplate = templates.find((t) => t.slug === 'auto-detect') ?? null;
  const specificTemplates = templates.filter((t) => t.slug !== 'auto-detect');

  function handleFile(file: File | undefined) {
    setLocalError(null);
    if (!file) return;

    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
      setLocalError('Envie apenas arquivos no formato PDF');
      return;
    }

    setSelectedFile(file);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    if (!selectedFile || !selectedTemplateId) return;

    setLocalError(null);
    await onUpload(selectedFile);
    setSelectedFile(null);
    if (inputRef.current) {
      inputRef.current.value = '';
    }
  }

  function handleDeleteClick() {
    if (!selectedTemplate) return;
    onDeleteTemplate(selectedTemplate);
  }

  return (
    <section className="card">
      <div className="card-header">
        <h2 className="card-title">
          <FileUp size={17} /> Nova extração
        </h2>
      </div>

      <form onSubmit={handleSubmit}>
        <div className="field-group">
          <div className="row-between">
            <label className="field-label" htmlFor="template-select">
              Template de Schema
            </label>

            {selectedTemplate && (
              <div className="inline-actions">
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
                  onClick={handleDeleteClick}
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
                      {autoDetectTemplate.name} ({autoDetectTemplate.fields.length} campos)
                    </option>
                  </optgroup>
                )}

                <optgroup label="Schemas específicos">
                  {specificTemplates.map((template) => (
                    <option key={template.id} value={template.id}>
                      {template.name} ({template.fields.length} campos)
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

        <div className="field-group">
          <span className="field-label">Documento PDF</span>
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
              handleFile(e.dataTransfer.files[0]);
            }}
          >
            <input
              ref={inputRef}
              type="file"
              accept="application/pdf,.pdf"
              hidden
              onChange={(e) => handleFile(e.target.files?.[0])}
            />
            {selectedFile ? (
              <div>
                <strong>{selectedFile.name}</strong>
                <div className="muted mono">
                  {(selectedFile.size / 1024).toFixed(1)} KB — clique para trocar
                </div>
              </div>
            ) : (
              <div>
                <strong>Arraste um PDF ou clique para selecionar</strong>
                <div className="muted">Máximo 10 MB</div>
              </div>
            )}
          </div>
        </div>

        {localError && (
          <div className="alert-error" style={{ marginBottom: '1rem' }}>
            {localError}
          </div>
        )}

        <button
          type="submit"
          className="btn btn-primary"
          style={{ width: '100%' }}
          disabled={!selectedFile || !selectedTemplateId || isUploading}
        >
          <Send size={15} />
          {isUploading ? 'Enviando para a fila...' : 'Extrair dados'}
        </button>
      </form>
    </section>
  );
}