import { useEffect, useState } from 'react';
import { History, Plus, RotateCcw, Save, ShieldCheck, Trash2, X } from 'lucide-react';
import { listTemplateVersions, type TemplatePayload } from '../services/api';
import type {
  ExtractionTemplate,
  FieldType,
  ScalarFieldType,
  SchemaField,
  TableColumn,
  TemplateVersion,
  ValidationRule,
} from '../types/extraction';

interface NewTemplateModalProps {
  initialTemplate?: ExtractionTemplate | null;
  onClose: () => void;
  onSave: (input: TemplatePayload, templateId?: string) => Promise<void>;
}

interface DraftColumn {
  id: string;
  name: string;
  type: ScalarFieldType;
  description: string;
  required: boolean;
  optionsText: string;
}

interface DraftField {
  id: string;
  name: string;
  type: FieldType;
  description: string;
  required: boolean;
  group: string;
  optionsText: string;
  columns: DraftColumn[];
  customKey: boolean;
}

interface DraftRule {
  id: string;
  type: ValidationRule['type'];
  field: string;
  after_or_equal: string;
  max_field: string;
  table: string;
  column: string;
  target: string;
  tolerance: string;
}

const SCALAR_TYPES: { value: ScalarFieldType; label: string }[] = [
  { value: 'string', label: 'Texto (string)' },
  { value: 'number', label: 'Decimal (number)' },
  { value: 'integer', label: 'Inteiro (integer)' },
  { value: 'currency', label: 'Moeda (currency)' },
  { value: 'percentage', label: 'Percentual (percentage)' },
  { value: 'date', label: 'Data ISO (date)' },
  { value: 'cpf_cnpj', label: 'CPF / CNPJ (cpf_cnpj)' },
  { value: 'email', label: 'E-mail (email)' },
  { value: 'phone', label: 'Telefone (phone)' },
  { value: 'url', label: 'URL (url)' },
  { value: 'boolean', label: 'Booleano (boolean)' },
  { value: 'enum', label: 'Lista fixa (enum)' },
];

const ALL_FIELD_TYPES: { value: FieldType; label: string }[] = [
  ...SCALAR_TYPES,
  { value: 'string_list', label: 'Lista de textos (string_list)' },
  { value: 'table', label: 'Tabela estruturada (table)' },
];

function createEmptyColumn(): DraftColumn {
  return {
    id: crypto.randomUUID(),
    name: '',
    type: 'string',
    description: '',
    required: false,
    optionsText: '',
  };
}

function createEmptyField(): DraftField {
  return {
    id: crypto.randomUUID(),
    name: '',
    type: 'string',
    description: '',
    required: true,
    group: '',
    optionsText: '',
    columns: [],
    customKey: false,
  };
}

function createEmptyRule(): DraftRule {
  return {
    id: crypto.randomUUID(),
    type: 'date_gte',
    field: '',
    after_or_equal: '',
    max_field: '',
    table: '',
    column: '',
    target: '',
    tolerance: '0.05',
  };
}

function mapSchemaFieldsToDraft(fields: SchemaField[]): DraftField[] {
  return fields.map((field) => ({
    id: crypto.randomUUID(),
    name: field.name,
    type: field.type,
    description: field.description,
    required: field.required,
    group: field.group ?? '',
    optionsText: (field.options ?? []).join(', '),
    columns: (field.columns ?? []).map((col) => ({
      id: crypto.randomUUID(),
      name: col.name,
      type: col.type,
      description: col.description,
      required: col.required,
      optionsText: (col.options ?? []).join(', '),
    })),
    customKey: true,
  }));
}

function mapRulesToDraft(rules: ValidationRule[]): DraftRule[] {
  return rules.map((rule) => ({
    id: crypto.randomUUID(),
    type: rule.type,
    field: rule.field ?? '',
    after_or_equal: rule.after_or_equal ?? '',
    max_field: rule.max_field ?? '',
    table: rule.table ?? '',
    column: rule.column ?? '',
    target: rule.target ?? '',
    tolerance: rule.tolerance !== undefined ? String(rule.tolerance) : '0.05',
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

  const [activeTab, setActiveTab] = useState<'schema' | 'rules' | 'versions'>('schema');
  const [name, setName] = useState(initialTemplate?.name ?? '');
  const [description, setDescription] = useState(initialTemplate?.description ?? '');
  const [changeNote, setChangeNote] = useState('');
  const [confidenceThreshold, setConfidenceThreshold] = useState(
    String(initialTemplate?.confidence_threshold ?? 0.75),
  );
  const [fields, setFields] = useState<DraftField[]>(() =>
    initialTemplate && initialTemplate.fields.length > 0
      ? mapSchemaFieldsToDraft(initialTemplate.fields)
      : [createEmptyField()],
  );
  const [rules, setRules] = useState<DraftRule[]>(() =>
    initialTemplate ? mapRulesToDraft(initialTemplate.validation_rules ?? []) : [],
  );
  const [versions, setVersions] = useState<TemplateVersion[]>([]);
  const [isLoadingVersions, setIsLoadingVersions] = useState(Boolean(initialTemplate));
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!initialTemplate) return;
    let active = true;

    listTemplateVersions(initialTemplate.id)
      .then((loaded) => {
        if (active) setVersions(loaded);
      })
      .catch(() => {
        // Histórico de versões é informativo
      })
      .finally(() => {
        if (active) setIsLoadingVersions(false);
      });

    return () => {
      active = false;
    };
  }, [initialTemplate]);

  function updateField(id: string, patch: Partial<DraftField>) {
    setFields((prev) => prev.map((f) => (f.id === id ? { ...f, ...patch } : f)));
  }

  function handleFieldTypeChange(field: DraftField, nextType: FieldType) {
    updateField(field.id, {
      type: nextType,
      columns:
        nextType === 'table' && field.columns.length === 0
          ? [createEmptyColumn()]
          : field.columns,
    });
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

  function addColumn(fieldId: string) {
    setFields((prev) =>
      prev.map((f) =>
        f.id === fieldId && f.columns.length < 15
          ? { ...f, columns: [...f.columns, createEmptyColumn()] }
          : f,
      ),
    );
  }

  function updateColumn(fieldId: string, colId: string, patch: Partial<DraftColumn>) {
    setFields((prev) =>
      prev.map((f) =>
        f.id === fieldId
          ? {
              ...f,
              columns: f.columns.map((c) => (c.id === colId ? { ...c, ...patch } : c)),
            }
          : f,
      ),
    );
  }

  function removeColumn(fieldId: string, colId: string) {
    setFields((prev) =>
      prev.map((f) =>
        f.id === fieldId && f.columns.length > 1
          ? { ...f, columns: f.columns.filter((c) => c.id !== colId) }
          : f,
      ),
    );
  }

  function updateRule(ruleId: string, patch: Partial<DraftRule>) {
    setRules((prev) => prev.map((r) => (r.id === ruleId ? { ...r, ...patch } : r)));
  }

  function restoreVersionIntoEditor(version: TemplateVersion) {
    setFields(mapSchemaFieldsToDraft(version.fields));
    setRules(mapRulesToDraft(version.validation_rules ?? []));
    setConfidenceThreshold(String(version.confidence_threshold ?? 0.75));
    setChangeNote(`Restaurado a partir da v${version.version}`);
    setActiveTab('schema');
  }

  async function handleSubmit(e: React.SyntheticEvent<HTMLFormElement>) {
    e.preventDefault();
    setError(null);

    if (!name.trim()) {
      setError('Informe um nome para o template.');
      return;
    }

    const parsedThreshold = Number(confidenceThreshold.replace(',', '.'));
    if (Number.isNaN(parsedThreshold) || parsedThreshold < 0 || parsedThreshold > 1) {
      setError('O limite mínimo de confiança deve ser um número entre 0 e 1 (ex: 0.75).');
      return;
    }

    const prepared: SchemaField[] = [];
    const seenNames = new Set<string>();

    for (const f of fields) {
      const cleanName = normalizeSnakeCase(f.name);
      if (!/^[a-z][a-z0-9_]*$/.test(cleanName)) {
        setError(
          `Chave inválida "${f.name || '(vazia)'}". Use snake_case começando com letra (ex: valor_total).`,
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
        setError(`Informe ao menos uma opção separada por vírgula para o campo "${cleanName}".`);
        return;
      }

      const preparedColumns: TableColumn[] = [];
      if (f.type === 'table') {
        if (f.columns.length === 0) {
          setError(`A tabela "${cleanName}" precisa ter ao menos uma coluna.`);
          return;
        }

        const seenCols = new Set<string>();
        for (const col of f.columns) {
          const cleanCol = normalizeSnakeCase(col.name);
          if (!/^[a-z][a-z0-9_]*$/.test(cleanCol)) {
            setError(
              `Coluna inválida "${col.name || '(vazia)'}" na tabela "${cleanName}". Use snake_case.`,
            );
            return;
          }
          if (seenCols.has(cleanCol)) {
            setError(`A coluna "${cleanCol}" está duplicada na tabela "${cleanName}".`);
            return;
          }
          seenCols.add(cleanCol);

          const colOptions =
            col.type === 'enum'
              ? col.optionsText
                  .split(',')
                  .map((o) => o.trim())
                  .filter(Boolean)
              : [];

          preparedColumns.push({
            name: cleanCol,
            type: col.type,
            description: col.description.trim(),
            required: col.required,
            options: colOptions,
          });
        }
      }

      prepared.push({
        name: cleanName,
        type: f.type,
        description: f.description.trim(),
        required: f.required,
        group: f.group.trim() || null,
        options,
        columns: preparedColumns,
      });
    }

    const preparedRules: ValidationRule[] = [];
    for (const r of rules) {
      if (r.type === 'date_gte' && r.field && r.after_or_equal) {
        preparedRules.push({
          type: 'date_gte',
          field: r.field,
          after_or_equal: r.after_or_equal,
        });
      } else if (r.type === 'number_lte' && r.field && r.max_field) {
        preparedRules.push({
          type: 'number_lte',
          field: r.field,
          max_field: r.max_field,
        });
      } else if (r.type === 'table_sum_matches' && r.table && r.column && r.target) {
        const tol = Number(r.tolerance.replace(',', '.'));
        preparedRules.push({
          type: 'table_sum_matches',
          table: r.table,
          column: r.column,
          target: r.target,
          tolerance: Number.isNaN(tol) ? 0.05 : tol,
        });
      }
    }

    setIsSubmitting(true);
    try {
      await onSave(
        {
          name: name.trim(),
          description: description.trim() || undefined,
          change_note: changeNote.trim() || undefined,
          confidence_threshold: parsedThreshold,
          validation_rules: preparedRules,
          fields: prepared,
        },
        initialTemplate?.id,
      );
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erro ao salvar template.');
    } finally {
      setIsSubmitting(false);
    }
  }

  const dateFields = fields
    .filter((f) => f.type === 'date' && f.name.trim() !== '')
    .map((f) => normalizeSnakeCase(f.name));
  const numericFields = fields
    .filter(
      (f) =>
        (f.type === 'number' ||
          f.type === 'currency' ||
          f.type === 'integer' ||
          f.type === 'percentage') &&
        f.name.trim() !== '',
    )
    .map((f) => normalizeSnakeCase(f.name));
  const tableFields = fields.filter((f) => f.type === 'table' && f.name.trim() !== '');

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
      <div className="modal-card modal-card--lg stack-md">
        <div className="card-header" style={{ marginBottom: 0 }}>
          <div className="inline-actions">
            <h2 id="template-modal-title" className="card-title">
              {isEditing ? <Save size={17} /> : <Plus size={17} />}
              {isEditing ? 'Editar Template de Schema' : 'Novo Template de Schema'}
            </h2>
            {initialTemplate && (
              <span className="pill pill-mono">v{initialTemplate.version ?? 1}</span>
            )}
          </div>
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

        <div className="inline-actions">
          <button
            type="button"
            className={`btn btn-sm ${activeTab === 'schema' ? 'btn-primary' : 'btn-ghost'}`}
            onClick={() => setActiveTab('schema')}
          >
            Campos ({fields.length}/50)
          </button>
          <button
            type="button"
            className={`btn btn-sm ${activeTab === 'rules' ? 'btn-primary' : 'btn-ghost'}`}
            onClick={() => setActiveTab('rules')}
          >
            <ShieldCheck size={14} /> Regras ({rules.length})
          </button>
          {isEditing && (
            <button
              type="button"
              className={`btn btn-sm ${activeTab === 'versions' ? 'btn-primary' : 'btn-ghost'}`}
              onClick={() => setActiveTab('versions')}
            >
              <History size={14} /> Versões ({versions.length})
            </button>
          )}
        </div>

        <form onSubmit={handleSubmit} className="stack-md">
          {activeTab === 'schema' && (
            <>
              <div className="two-col-grid" style={{ gap: '0.75rem' }}>
                <div className="field-group" style={{ marginBottom: 0 }}>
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
                  <label className="field-label" htmlFor="tpl-threshold">
                    Confiança mínima (0.0 a 1.0)
                  </label>
                  <input
                    id="tpl-threshold"
                    className="input mono"
                    type="number"
                    step="0.05"
                    min="0"
                    max="1"
                    value={confidenceThreshold}
                    onChange={(e) => setConfidenceThreshold(e.target.value)}
                  />
                </div>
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

              {isEditing && (
                <div className="field-group" style={{ marginBottom: 0 }}>
                  <label className="field-label" htmlFor="tpl-note">
                    Nota da nova versão (opcional)
                  </label>
                  <input
                    id="tpl-note"
                    className="input"
                    placeholder="Ex: Adicionado campo de CNPJ e regra de vencimento"
                    value={changeNote}
                    onChange={(e) => setChangeNote(e.target.value)}
                  />
                </div>
              )}

              <div className="stack-md" style={{ gap: '0.75rem' }}>
                <div className="row-between">
                  <span className="field-label">Campos do Schema ({fields.length}/50)</span>
                  <button
                    type="button"
                    className="btn btn-sm btn-ghost"
                    onClick={() => setFields((prev) => [...prev, createEmptyField()])}
                    disabled={fields.length >= 50}
                  >
                    <Plus size={14} /> Adicionar campo
                  </button>
                </div>

                {fields.map((field, index) => (
                  <div key={field.id} className="schema-field-row">
                    <div className="two-col-grid" style={{ gap: '0.6rem' }}>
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

                      <div className="field-group" style={{ marginBottom: 0 }}>
                        <label className="field-label" htmlFor={`f-group-${field.id}`}>
                          Seção / Grupo (opcional)
                        </label>
                        <input
                          id={`f-group-${field.id}`}
                          className="input"
                          placeholder="Ex: Financeiro, Partes, Itens"
                          value={field.group}
                          onChange={(e) => updateField(field.id, { group: e.target.value })}
                        />
                      </div>
                    </div>

                    <div className="schema-field-grid">
                      <div className="field-group" style={{ marginBottom: 0 }}>
                        <label className="field-label" htmlFor={`f-name-${field.id}`}>
                          Chave JSON (snake_case)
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
                            handleFieldTypeChange(field, e.target.value as FieldType)
                          }
                        >
                          {ALL_FIELD_TYPES.map((t) => (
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

                    {field.type === 'table' && (
                      <div className="sub-card">
                        <div className="row-between">
                          <span className="field-label">
                            Colunas da tabela ({field.columns.length}/15)
                          </span>
                          <button
                            type="button"
                            className="btn btn-sm btn-ghost"
                            onClick={() => addColumn(field.id)}
                            disabled={field.columns.length >= 15}
                          >
                            <Plus size={12} /> Coluna
                          </button>
                        </div>

                        {field.columns.map((col) => (
                          <div key={col.id} className="stack-md" style={{ gap: '0.35rem' }}>
                            <div className="column-row-grid">
                              <input
                                className="input input-sm mono"
                                placeholder="chave_coluna"
                                value={col.name}
                                onChange={(e) =>
                                  updateColumn(field.id, col.id, { name: e.target.value })
                                }
                                onBlur={(e) =>
                                  updateColumn(field.id, col.id, {
                                    name: normalizeSnakeCase(e.target.value),
                                  })
                                }
                              />
                              <select
                                className="select select-sm"
                                value={col.type}
                                onChange={(e) =>
                                  updateColumn(field.id, col.id, {
                                    type: e.target.value as ScalarFieldType,
                                  })
                                }
                              >
                                {SCALAR_TYPES.map((t) => (
                                  <option key={t.value} value={t.value}>
                                    {t.value}
                                  </option>
                                ))}
                              </select>
                              <input
                                className="input input-sm"
                                placeholder="Descrição da coluna"
                                value={col.description}
                                onChange={(e) =>
                                  updateColumn(field.id, col.id, { description: e.target.value })
                                }
                              />
                              <label className="checkbox-row">
                                <input
                                  type="checkbox"
                                  checked={col.required}
                                  onChange={(e) =>
                                    updateColumn(field.id, col.id, {
                                      required: e.target.checked,
                                    })
                                  }
                                />
                                Obrig.
                              </label>
                              <button
                                type="button"
                                className="btn btn-sm btn-ghost"
                                onClick={() => removeColumn(field.id, col.id)}
                                disabled={field.columns.length === 1}
                                aria-label="Remover coluna"
                              >
                                <Trash2 size={13} />
                              </button>
                            </div>
                            {col.type === 'enum' && (
                              <input
                                className="input input-sm mono"
                                placeholder="Opções enum separadas por vírgula (ex: low, medium, high)"
                                value={col.optionsText}
                                onChange={(e) =>
                                  updateColumn(field.id, col.id, { optionsText: e.target.value })
                                }
                              />
                            )}
                          </div>
                        ))}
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
            </>
          )}

          {activeTab === 'rules' && (
            <div className="stack-md">
              <div className="row-between">
                <div>
                  <span className="field-label">Regras cruzadas determinísticas</span>
                  <div className="muted">
                    Executadas após a IA; violações disparam auto-reparo automático no worker.
                  </div>
                </div>
                <button
                  type="button"
                  className="btn btn-sm btn-ghost"
                  onClick={() => setRules((prev) => [...prev, createEmptyRule()])}
                  disabled={rules.length >= 20}
                >
                  <Plus size={14} /> Adicionar regra
                </button>
              </div>

              {rules.length === 0 ? (
                <p className="muted">Nenhuma regra cruzada configurada para este template.</p>
              ) : (
                rules.map((rule) => {
                  const selectedTable = tableFields.find(
                    (f) => normalizeSnakeCase(f.name) === rule.table,
                  );

                  return (
                    <div key={rule.id} className="sub-card">
                      <div className="row-between">
                        <select
                          className="select select-sm"
                          style={{ maxWidth: 280 }}
                          value={rule.type}
                          onChange={(e) =>
                            updateRule(rule.id, {
                              type: e.target.value as ValidationRule['type'],
                            })
                          }
                        >
                          <option value="date_gte">Data A ≥ Data B (date_gte)</option>
                          <option value="number_lte">Número A ≤ Número B (number_lte)</option>
                          <option value="table_sum_matches">
                            Soma de coluna da tabela = Campo (table_sum_matches)
                          </option>
                        </select>

                        <button
                          type="button"
                          className="btn btn-sm btn-icon-danger"
                          onClick={() =>
                            setRules((prev) => prev.filter((item) => item.id !== rule.id))
                          }
                          aria-label="Remover regra"
                        >
                          <Trash2 size={13} />
                        </button>
                      </div>

                      {rule.type === 'date_gte' && (
                        <div className="two-col-grid" style={{ gap: '0.55rem' }}>
                          <select
                            className="select select-sm"
                            value={rule.field}
                            onChange={(e) => updateRule(rule.id, { field: e.target.value })}
                          >
                            <option value="">Data posterior (ex: due_date)</option>
                            {dateFields.map((f) => (
                              <option key={f} value={f}>
                                {f}
                              </option>
                            ))}
                          </select>
                          <select
                            className="select select-sm"
                            value={rule.after_or_equal}
                            onChange={(e) =>
                              updateRule(rule.id, { after_or_equal: e.target.value })
                            }
                          >
                            <option value="">Data base (ex: issue_date)</option>
                            {dateFields.map((f) => (
                              <option key={f} value={f}>
                                {f}
                              </option>
                            ))}
                          </select>
                        </div>
                      )}

                      {rule.type === 'number_lte' && (
                        <div className="two-col-grid" style={{ gap: '0.55rem' }}>
                          <select
                            className="select select-sm"
                            value={rule.field}
                            onChange={(e) => updateRule(rule.id, { field: e.target.value })}
                          >
                            <option value="">Campo menor (ex: discount_amount)</option>
                            {numericFields.map((f) => (
                              <option key={f} value={f}>
                                {f}
                              </option>
                            ))}
                          </select>
                          <select
                            className="select select-sm"
                            value={rule.max_field}
                            onChange={(e) => updateRule(rule.id, { max_field: e.target.value })}
                          >
                            <option value="">Campo teto (ex: total_amount)</option>
                            {numericFields.map((f) => (
                              <option key={f} value={f}>
                                {f}
                              </option>
                            ))}
                          </select>
                        </div>
                      )}

                      {rule.type === 'table_sum_matches' && (
                        <div className="two-col-grid" style={{ gap: '0.55rem' }}>
                          <select
                            className="select select-sm"
                            value={rule.table}
                            onChange={(e) =>
                              updateRule(rule.id, { table: e.target.value, column: '' })
                            }
                          >
                            <option value="">Tabela (ex: line_items)</option>
                            {tableFields.map((f) => {
                              const key = normalizeSnakeCase(f.name);
                              return (
                                <option key={key} value={key}>
                                  {key}
                                </option>
                              );
                            })}
                          </select>

                          <select
                            className="select select-sm"
                            value={rule.column}
                            onChange={(e) => updateRule(rule.id, { column: e.target.value })}
                          >
                            <option value="">Coluna numérica</option>
                            {(selectedTable?.columns ?? []).map((c) => {
                              const key = normalizeSnakeCase(c.name);
                              return (
                                <option key={key} value={key}>
                                  {key}
                                </option>
                              );
                            })}
                          </select>

                          <select
                            className="select select-sm"
                            value={rule.target}
                            onChange={(e) => updateRule(rule.id, { target: e.target.value })}
                          >
                            <option value="">Campo total alvo</option>
                            {numericFields.map((f) => (
                              <option key={f} value={f}>
                                {f}
                              </option>
                            ))}
                          </select>

                          <input
                            className="input input-sm mono"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="Tolerância (ex: 0.05)"
                            value={rule.tolerance}
                            onChange={(e) => updateRule(rule.id, { tolerance: e.target.value })}
                          />
                        </div>
                      )}
                    </div>
                  );
                })
              )}
            </div>
          )}

          {activeTab === 'versions' && (
            <div className="stack-md">
              {isLoadingVersions ? (
                <p className="muted mono">Carregando histórico de versões...</p>
              ) : versions.length === 0 ? (
                <p className="muted">Nenhuma versão anterior registrada.</p>
              ) : (
                versions.map((ver) => (
                  <div key={ver.id} className="sub-card">
                    <div className="row-between">
                      <div className="inline-actions">
                        <span className="pill pill-mono">v{ver.version}</span>
                        <strong style={{ fontSize: '0.86rem' }}>
                          {ver.change_note || 'Snapshot de versão'}
                        </strong>
                      </div>
                      <button
                        type="button"
                        className="btn btn-sm btn-ghost"
                        onClick={() => restoreVersionIntoEditor(ver)}
                      >
                        <RotateCcw size={13} /> Carregar no editor
                      </button>
                    </div>
                    <div className="muted mono" style={{ fontSize: '0.75rem' }}>
                      {ver.fields.length} campos · {(ver.validation_rules ?? []).length} regras ·
                      confiança ≥ {Math.round((ver.confidence_threshold ?? 0.75) * 100)}%
                      {ver.created_at
                        ? ` · ${new Date(ver.created_at).toLocaleString('pt-BR')}`
                        : ''}
                    </div>
                  </div>
                ))
              )}
            </div>
          )}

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
                  ? 'Salvar nova versão'
                  : 'Criar template'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}