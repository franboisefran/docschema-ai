import { useState } from 'react';
import { Plus, Save, Trash2, X } from 'lucide-react';
import type { ExtractionTemplate, FieldType, SchemaField } from '../types/extraction';
import type { TemplatePayload } from '../services/api';

interface NewTemplateModalProps {
  initialTemplate?: ExtractionTemplate | null;
  onClose: () => void;
  onSave: (input: TemplatePayload, templateId?: string) => Promise<void>;
}

interface DraftField {
  id: string;
  name: string;
  type: FieldType;
  description: string;
  required: boolean;
  optionsText: string;
  customKey: boolean;
}

const FIELD_TYPES: { value: FieldType; label: string }[] = [
  { value: 'string', label: 'Texto (string)' },
  { value: 'number', label: 'Decimal (number)' },
  { value: 'integer', label: 'Inteiro (integer)' },
  { value: 'date', label: 'Data (date)' },
  { value: 'boolean', label: 'Booleano (boolean)' },
  { value: 'enum', label: 'Lista fixa (enum)' },
];

function createEmptyField(): DraftField {
  return {
    id: crypto.randomUUID(),
    name: '',
    type: 'string',
    description: '',
    required: true,
    optionsText: '',
    customKey: false,
  };
}

function mapExistingFields(template: ExtractionTemplate): DraftField[] {
  return template.fields.map((field) => ({
    id: crypto.randomUUID(),
    name: field.name,
    type: field.type,
    description: field.description,
    required: field.required,
    optionsText: field.options.join(', '),
    customKey: true,
  }));
}

function normalizeSnakeCase(raw: string): string {
  return raw
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9_]+/g, '_')
    .replace(/^_+|_+$/g, '');
}

export function NewTemplateModal({
  initialTemplate = null,
  onClose,
  onSave,
}: NewTemplateModalProps) {
  const isEditing = Boolean(initialTemplate);

  const [name, setName] = useState(initialTemplate?.name ?? '');
  const [description, setDescription] = useState(initialTemplate?.description ?? '');
  const [fields, setFields] = useState<DraftField[]>(() =>
    initialTemplate && initialTemplate.fields.length > 0
      ? mapExistingFields(initialTemplate)
      : [createEmptyField()],
  );
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  function updateField(id: string, patch: Partial<DraftField>) {
    setFields((prev) => prev.map((f) => (f.id === id ? { ...f, ...patch } : f)));
  }

  function handleDescriptionChange(field: DraftField, nextDescription: string) {
    updateField(field.id, {
      description: nextDescription,
      ...(field.customKey ? {} : { name: normalizeSnakeCase(nextDescription) }),
    });
  }

  function handleKeyChange(field: DraftField, nextKey: string) {
    updateField(field.id, {
      name: nextKey,
      customKey: nextKey.trim() !== '',
    });
  }

  function removeField(id: string) {
    setFields((prev) => (prev.length > 1 ? prev.filter((f) => f.id !== id) : prev));
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);

    if (!name.trim()) {
      setError('Informe um nome para o template');
      return;
    }

    const prepared: SchemaField[] = [];
    const seenNames = new Set<string>();

    for (const f of fields) {
      const cleanName = normalizeSnakeCase(f.name);
      if (!/^[a-z][a-z0-9_]*$/.test(cleanName)) {
        setError(
          `Chave inválida "${f.name || '(vazia)'}". Use snake_case começando com letra (ex: valor_total)`,
        );
        return;
      }
      if (seenNames.has(cleanName)) {
        setError(`A chave "${cleanName}" está duplicada.`);
        return;
      }
      seenNames.add(cleanName);

      const options =
        f.type === 'enum'
          ? f.optionsText
              .split(',')
              .map((o) => o.trim())
              .filter(Boolean)
          : [];

      if (f.type === 'enum' && options.length === 0) {
        setError(`Informe ao menos uma opção separada por vírgula para o campo "${cleanName}"`);
        return;
      }

      prepared.push({
        name: cleanName,
        type: f.type,
        description: f.description.trim(),
        required: f.required,
        options,
      });
    }

    setIsSubmitting(true);
    try {
      await onSave(
        {
          name: name.trim(),
          description: description.trim() || undefined,
          fields: prepared,
        },
        initialTemplate?.id,
      );
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao salvar template');
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div
      className="modal-backdrop"
      role="dialog"
      aria-modal="true"
      aria-labelledby="template-modal-title"
      onClick={(e) => {
        if (e.target === e.currentTarget && !isSubmitting) onClose();
      }}
    >
      <div className="modal-card stack-md">
        <div className="card-header" style={{ marginBottom: 0 }}>
          <h2 id="template-modal-title" className="card-title">
            {isEditing ? <Save size={17} /> : <Plus size={17} />}
            {isEditing ? 'Editar Template de Schema' : 'Novo Template de Schema'}
          </h2>
          <button
            type="button"
            className="btn btn-sm btn-ghost"
            onClick={onClose}
            disabled={isSubmitting}
            aria-label="Fechar"
          >
            <X size={15} />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="stack-md">
          <div>
            <div className="field-group">
              <label className="field-label" htmlFor="tpl-name">
                Nome do Template
              </label>
              <input
                id="tpl-name"
                className="input"
                placeholder="Ex: Contrato de Locação"
                value={name}
                onChange={(e) => setName(e.target.value)}
                required
              />
            </div>

            <div className="field-group" style={{ marginBottom: 0 }}>
              <label className="field-label" htmlFor="tpl-desc">
                Descrição (opcional)
              </label>
              <input
                id="tpl-desc"
                className="input"
                placeholder="Ex: Extrai partes, valor do aluguel, vigência e índice de reajuste"
                value={description}
                onChange={(e) => setDescription(e.target.value)}
              />
            </div>
          </div>

          <div className="stack-md" style={{ gap: '0.75rem' }}>
            <div className="row-between">
              <span className="field-label">Campos do Schema ({fields.length}/25)</span>
              <button
                type="button"
                className="btn btn-sm btn-ghost"
                onClick={() => setFields((prev) => [...prev, createEmptyField()])}
                disabled={fields.length >= 25}
              >
                <Plus size={14} /> Adicionar campo
              </button>
            </div>

            {fields.map((field, index) => (
              <div key={field.id} className="schema-field-row">
                <div className="field-group" style={{ marginBottom: 0 }}>
                  <label className="field-label" htmlFor={`f-desc-${field.id}`}>
                    Campo #{index + 1} — Rótulo / instrução para a IA
                  </label>
                  <input
                    id={`f-desc-${field.id}`}
                    className="input"
                    placeholder="Ex: Valor mensal do aluguel em reais"
                    value={field.description}
                    onChange={(e) => handleDescriptionChange(field, e.target.value)}
                    required
                  />
                </div>

                <div className="schema-field-grid">
                  <div className="field-group" style={{ marginBottom: 0 }}>
                    <label className="field-label" htmlFor={`f-name-${field.id}`}>
                      Chave JSON (automática ou editável)
                    </label>
                    <input
                      id={`f-name-${field.id}`}
                      className="input mono"
                      placeholder="ex: valor_mensal_aluguel"
                      value={field.name}
                      onChange={(e) => handleKeyChange(field, e.target.value)}
                      onBlur={(e) =>
                        updateField(field.id, { name: normalizeSnakeCase(e.target.value) })
                      }
                      required
                    />
                  </div>

                  <div className="field-group" style={{ marginBottom: 0 }}>
                    <label className="field-label" htmlFor={`f-type-${field.id}`}>
                      Tipo
                    </label>
                    <select
                      id={`f-type-${field.id}`}
                      className="select"
                      value={field.type}
                      onChange={(e) =>
                        updateField(field.id, { type: e.target.value as FieldType })
                      }
                    >
                      {FIELD_TYPES.map((t) => (
                        <option key={t.value} value={t.value}>
                          {t.label}
                        </option>
                      ))}
                    </select>
                  </div>

                  <button
                    type="button"
                    className="btn btn-sm btn-ghost"
                    onClick={() => removeField(field.id)}
                    disabled={fields.length === 1}
                    title="Remover campo"
                    aria-label="Remover campo"
                  >
                    <Trash2 size={14} />
                  </button>
                </div>

                {field.type === 'enum' && (
                  <div className="field-group" style={{ marginBottom: 0 }}>
                    <label className="field-label" htmlFor={`f-opts-${field.id}`}>
                      Opções permitidas (separadas por vírgula)
                    </label>
                    <input
                      id={`f-opts-${field.id}`}
                      className="input mono"
                      placeholder="ex: residencial, comercial, temporada"
                      value={field.optionsText}
                      onChange={(e) => updateField(field.id, { optionsText: e.target.value })}
                    />
                  </div>
                )}

                <label className="checkbox-row">
                  <input
                    type="checkbox"
                    checked={field.required}
                    onChange={(e) => updateField(field.id, { required: e.target.checked })}
                  />
                  Campo obrigatório
                </label>
              </div>
            ))}
          </div>

          {error && <div className="alert-error">{error}</div>}

          <div className="row-between">
            <button
              type="button"
              className="btn btn-ghost"
              onClick={onClose}
              disabled={isSubmitting}
            >
              Cancelar
            </button>
            <button type="submit" className="btn btn-primary" disabled={isSubmitting}>
              {isEditing ? <Save size={15} /> : <Plus size={15} />}
              {isSubmitting
                ? 'Salvando...'
                : isEditing
                  ? 'Salvar alterações'
                  : 'Criar template'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}