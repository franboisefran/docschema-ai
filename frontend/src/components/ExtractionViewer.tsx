import { useMemo, useState } from 'react';
import {
  AlertTriangle,
  Check,
  Code2,
  Coins,
  Copy,
  Cpu,
  Download,
  ExternalLink,
  Eye,
  EyeOff,
  FileSpreadsheet,
  FileText,
  GitCompare,
  Plus,
  RotateCcw,
  Save,
  Trash2,
  Wrench,
  Zap,
} from 'lucide-react';
import { getExtractionFileUrl } from '../services/api';
import type {
  ExtractedPrimitive,
  ExtractionJob,
  FieldValue,
  ScalarFieldType,
  SchemaField,
  TableColumn,
  TableRowValue,
  ValidationIssue,
} from '../types/extraction';
import { exportJobToCsv } from '../utils/csv';
import { StatusStamp } from './StatusStamp';

interface ExtractionViewerProps {
  job: ExtractionJob | null;
  isPdfOpen: boolean;
  onTogglePdf: () => void;
  onSaveReview: (
    jobId: string,
    reviewedData: Record<string, FieldValue>,
    approve?: boolean,
  ) => Promise<void>;
  onRetry: (jobId: string) => Promise<void>;
  onDelete: (jobId: string) => void;
}

type DraftValue = string | string[] | Array<Record<string, string>>;
type ViewerTab = 'fields' | 'json' | 'diff' | 'repairs';

function getConfidenceClass(pct: number): string {
  if (pct >= 85) return 'confidence-high';
  if (pct >= 60) return 'confidence-mid';
  return 'confidence-low';
}

function isLongTextField(field: SchemaField, value: string): boolean {
  if (field.type !== 'string') return false;
  const longNames = [
    'summary',
    'description',
    'notes',
    'observations',
    'address',
    'methodology',
    'key_findings',
    'contract_object',
    'termination_summary',
    'positions_summary',
    'main_specs',
    'scope',
    'conclusion',
  ];
  return longNames.includes(field.name.toLowerCase()) || value.length > 85;
}

function toDraftValue(field: SchemaField, raw: FieldValue | undefined): DraftValue {
  if (field.type === 'string_list') {
    if (Array.isArray(raw)) {
      return raw.map((item) => (item === null || item === undefined ? '' : String(item)));
    }
    if (typeof raw === 'string' && raw.trim() !== '') {
      return [raw];
    }
    return [];
  }

  if (field.type === 'table') {
    const columns = field.columns ?? [];
    if (!Array.isArray(raw)) return [];

    return raw
      .filter((row): row is TableRowValue => typeof row === 'object' && row !== null)
      .map((row) => {
        const mapped: Record<string, string> = {};
        for (const col of columns) {
          const cell = row[col.name];
          mapped[col.name] = cell === null || cell === undefined ? '' : String(cell);
        }
        return mapped;
      });
  }

  if (raw === null || raw === undefined) return '';
  if (Array.isArray(raw)) return JSON.stringify(raw);
  return String(raw);
}

function buildInitialDraft(job: ExtractionJob | null): Record<string, DraftValue> {
  if (!job) return {};

  const initial: Record<string, DraftValue> = {};
  for (const field of job.schema_snapshot) {
    const reviewed = job.reviewed_data?.[field.name];
    const extracted = job.extracted_data?.[field.name]?.value;
    const val = reviewed !== undefined ? reviewed : extracted;
    initial[field.name] = toDraftValue(field, val);
  }
  return initial;
}

function parseScalarValue(raw: string, type: ScalarFieldType): ExtractedPrimitive {
  const trimmed = raw.trim();
  if (trimmed === '') return null;

  if (type === 'number' || type === 'currency' || type === 'percentage') {
    const normalized = trimmed.replace(',', '.');
    const parsed = Number(normalized);
    return Number.isNaN(parsed) ? trimmed : parsed;
  }

  if (type === 'integer') {
    const parsed = parseInt(trimmed, 10);
    return Number.isNaN(parsed) ? trimmed : parsed;
  }

  if (type === 'boolean') {
    return trimmed === 'true';
  }

  return trimmed;
}

function formatAuditValue(value: FieldValue | undefined): string {
  if (value === null || value === undefined || value === '') return '— vazio —';
  if (typeof value === 'boolean') return value ? 'true' : 'false';
  if (typeof value === 'string' || typeof value === 'number') return String(value);
  return JSON.stringify(value, null, 2);
}

function formatCostUsd(cost: number | null | undefined): string {
  if (cost === null || cost === undefined) return '';
  if (cost === 0) return '$0.0000';
  return `$${cost.toFixed(cost < 0.01 ? 5 : 4)}`;
}

export function ExtractionViewer({
  job,
  isPdfOpen,
  onTogglePdf,
  onSaveReview,
  onRetry,
  onDelete,
}: ExtractionViewerProps) {
  const jobSyncKey = job
    ? `${job.id}:${job.status}:${job.completed_at ?? ''}:${job.reviewed_at ?? ''}`
    : null;

  const [syncedKey, setSyncedKey] = useState<string | null>(jobSyncKey);
  const [draft, setDraft] = useState<Record<string, DraftValue>>(() => buildInitialDraft(job));
  const [activeTab, setActiveTab] = useState<ViewerTab>('fields');
  const [isSaving, setIsSaving] = useState(false);
  const [savedFeedback, setSavedFeedback] = useState(false);
  const [copied, setCopied] = useState(false);

  if (syncedKey !== jobSyncKey) {
    setSyncedKey(jobSyncKey);
    setDraft(buildInitialDraft(job));
    setSavedFeedback(false);
    setActiveTab('fields');
  }

  const groupedFields = useMemo(() => {
    if (!job) return [];

    const groups = new Map<string, SchemaField[]>();
    for (const field of job.schema_snapshot) {
      const groupName = field.group?.trim() || 'Dados Extraídos';
      const current = groups.get(groupName) ?? [];
      current.push(field);
      groups.set(groupName, current);
    }

    return Array.from(groups.entries());
  }, [job]);

  if (!job) {
    return (
      <section className="card">
        <div className="card-header">
          <h2 className="card-title">
            <FileText size={17} /> Ficha de extração
          </h2>
        </div>
        <p className="muted">
          Selecione uma extração no histórico, envie um PDF ou teste um documento de amostra ao lado
          para inspecionar e revisar os dados estruturados.
        </p>
      </section>
    );
  }

  const currentJob = job;
  const pdfUrl = getExtractionFileUrl(currentJob.id);
  const issues = currentJob.validation_issues ?? [];
  const repairHistory = currentJob.repair_history ?? [];
  const reviewDiff = currentJob.review_diff ?? [];
  const canInspectData =
    currentJob.status === 'completed' || currentJob.status === 'needs_review';

  function getFieldIssues(fieldName: string): ValidationIssue[] {
    return issues.filter(
      (issue) =>
        issue.field === fieldName ||
        issue.field.startsWith(`${fieldName}[`) ||
        issue.field.startsWith(`${fieldName}.`),
    );
  }

  function buildFinalPayload(): Record<string, FieldValue> {
    const result: Record<string, FieldValue> = {};

    for (const field of currentJob.schema_snapshot) {
      const entry = draft[field.name];

      if (field.type === 'string_list') {
        const items = Array.isArray(entry)
          ? (entry as string[]).map((item) => item.trim()).filter(Boolean)
          : [];
        result[field.name] = items;
        continue;
      }

      if (field.type === 'table') {
        const columns = field.columns ?? [];
        const rows = Array.isArray(entry) ? (entry as Array<Record<string, string>>) : [];
        const parsedRows: TableRowValue[] = [];

        for (const row of rows) {
          const parsedRow: TableRowValue = {};
          let hasAnyValue = false;

          for (const col of columns) {
            const cellVal = parseScalarValue(row[col.name] ?? '', col.type);
            parsedRow[col.name] = cellVal;
            if (cellVal !== null) {
              hasAnyValue = true;
            }
          }

          if (hasAnyValue) {
            parsedRows.push(parsedRow);
          }
        }

        result[field.name] = parsedRows;
        continue;
      }

      result[field.name] = parseScalarValue(
        typeof entry === 'string' ? entry : '',
        field.type as ScalarFieldType,
      );
    }

    return result;
  }

  function updateScalar(fieldName: string, value: string) {
    setDraft((prev) => ({ ...prev, [fieldName]: value }));
  }

  function updateListItem(fieldName: string, index: number, value: string) {
    setDraft((prev) => {
      const current = Array.isArray(prev[fieldName]) ? [...(prev[fieldName] as string[])] : [];
      current[index] = value;
      return { ...prev, [fieldName]: current };
    });
  }

  function addListItem(fieldName: string) {
    setDraft((prev) => {
      const current = Array.isArray(prev[fieldName]) ? [...(prev[fieldName] as string[])] : [];
      current.push('');
      return { ...prev, [fieldName]: current };
    });
  }

  function removeListItem(fieldName: string, index: number) {
    setDraft((prev) => {
      const current = Array.isArray(prev[fieldName]) ? [...(prev[fieldName] as string[])] : [];
      current.splice(index, 1);
      return { ...prev, [fieldName]: current };
    });
  }

  function addTableRow(field: SchemaField) {
    const emptyRow: Record<string, string> = {};
    for (const col of field.columns ?? []) {
      emptyRow[col.name] = '';
    }

    setDraft((prev) => {
      const current = Array.isArray(prev[field.name])
        ? [...(prev[field.name] as Array<Record<string, string>>)]
        : [];
      current.push(emptyRow);
      return { ...prev, [field.name]: current };
    });
  }

  function updateTableCell(
    fieldName: string,
    rowIndex: number,
    colName: string,
    value: string,
  ) {
    setDraft((prev) => {
      const current = Array.isArray(prev[fieldName])
        ? (prev[fieldName] as Array<Record<string, string>>).map((row, i) =>
            i === rowIndex ? { ...row, [colName]: value } : row,
          )
        : [];
      return { ...prev, [fieldName]: current };
    });
  }

  function removeTableRow(fieldName: string, rowIndex: number) {
    setDraft((prev) => {
      const current = Array.isArray(prev[fieldName])
        ? (prev[fieldName] as Array<Record<string, string>>).filter((_, i) => i !== rowIndex)
        : [];
      return { ...prev, [fieldName]: current };
    });
  }

  async function handleSave() {
    setIsSaving(true);
    try {
      await onSaveReview(currentJob.id, buildFinalPayload(), true);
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
    const blob = new Blob([JSON.stringify(buildFinalPayload(), null, 2)], {
      type: 'application/json',
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${currentJob.original_filename.replace(/\.pdf$/i, '')}.json`;
    a.click();
    URL.revokeObjectURL(url);
  }

  function renderTableCellInput(
    fieldName: string,
    rowIndex: number,
    column: TableColumn,
    cellValue: string,
  ) {
    if (column.type === 'enum' && column.options.length > 0) {
      return (
        <select
          className="select table-cell-input"
          value={cellValue}
          onChange={(e) => updateTableCell(fieldName, rowIndex, column.name, e.target.value)}
        >
          <option value="">—</option>
          {column.options.map((opt) => (
            <option key={opt} value={opt}>
              {opt}
            </option>
          ))}
        </select>
      );
    }

    if (column.type === 'boolean') {
      return (
        <select
          className="select table-cell-input"
          value={cellValue}
          onChange={(e) => updateTableCell(fieldName, rowIndex, column.name, e.target.value)}
        >
          <option value="">—</option>
          <option value="true">Sim (true)</option>
          <option value="false">Não (false)</option>
        </select>
      );
    }

    return (
      <input
        type={column.type === 'date' ? 'date' : 'text'}
        className="input table-cell-input"
        value={cellValue}
        onChange={(e) => updateTableCell(fieldName, rowIndex, column.name, e.target.value)}
      />
    );
  }

  function renderFieldInput(field: SchemaField) {
    const entry = draft[field.name];

    if (field.type === 'string_list') {
      const items = Array.isArray(entry) ? (entry as string[]) : [];
      return (
        <div className="list-editor">
          {items.length === 0 ? (
            <div className="muted mono" style={{ fontSize: '0.78rem' }}>
              Nenhum item extraído.
            </div>
          ) : (
            items.map((item, idx) => (
              <div key={`${field.name}-${idx}`} className="list-item-row">
                <input
                  className="input"
                  value={item}
                  onChange={(e) => updateListItem(field.name, idx, e.target.value)}
                />
                <button
                  type="button"
                  className="btn btn-sm btn-icon-danger"
                  onClick={() => removeListItem(field.name, idx)}
                  title="Remover item"
                  aria-label="Remover item"
                >
                  <Trash2 size={13} />
                </button>
              </div>
            ))
          )}
          <div>
            <button
              type="button"
              className="btn btn-sm btn-ghost"
              onClick={() => addListItem(field.name)}
            >
              <Plus size={13} /> Adicionar item
            </button>
          </div>
        </div>
      );
    }

    if (field.type === 'table') {
      const columns = field.columns ?? [];
      const rows = Array.isArray(entry) ? (entry as Array<Record<string, string>>) : [];

      return (
        <div className="stack-md" style={{ gap: '0.55rem' }}>
          <div className="table-editor-wrap">
            <table className="editorial-table">
              <thead>
                <tr>
                  {columns.map((col) => (
                    <th key={col.name} title={col.description || col.name}>
                      {col.description || col.name}
                      <div style={{ fontWeight: 400, opacity: 0.75 }}>
                        {col.name} · {col.type}
                      </div>
                    </th>
                  ))}
                  <th style={{ width: 44 }} />
                </tr>
              </thead>
              <tbody>
                {rows.length === 0 ? (
                  <tr>
                    <td colSpan={columns.length + 1} className="muted mono">
                      Nenhuma linha extraída nesta tabela.
                    </td>
                  </tr>
                ) : (
                  rows.map((row, rowIndex) => (
                    <tr key={`${field.name}-row-${rowIndex}`}>
                      {columns.map((col) => (
                        <td key={col.name}>
                          {renderTableCellInput(field.name, rowIndex, col, row[col.name] ?? '')}
                        </td>
                      ))}
                      <td>
                        <button
                          type="button"
                          className="btn btn-sm btn-icon-danger"
                          onClick={() => removeTableRow(field.name, rowIndex)}
                          title="Remover linha"
                          aria-label="Remover linha"
                        >
                          <Trash2 size={13} />
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>

          <div>
            <button
              type="button"
              className="btn btn-sm btn-ghost"
              onClick={() => addTableRow(field)}
            >
              <Plus size={13} /> Adicionar linha
            </button>
          </div>
        </div>
      );
    }

    const value = typeof entry === 'string' ? entry : '';

    if (field.type === 'enum' && field.options.length > 0) {
      return (
        <select
          id={`field-${field.name}`}
          className="select"
          value={value}
          onChange={(e) => updateScalar(field.name, e.target.value)}
        >
          <option value="">— vazio —</option>
          {field.options.map((opt) => (
            <option key={opt} value={opt}>
              {opt}
            </option>
          ))}
        </select>
      );
    }

    if (field.type === 'boolean') {
      return (
        <select
          id={`field-${field.name}`}
          className="select"
          value={value}
          onChange={(e) => updateScalar(field.name, e.target.value)}
        >
          <option value="">— vazio —</option>
          <option value="true">Sim (true)</option>
          <option value="false">Não (false)</option>
        </select>
      );
    }

    if (isLongTextField(field, value)) {
      return (
        <textarea
          id={`field-${field.name}`}
          className="textarea"
          rows={3}
          value={value}
          onChange={(e) => updateScalar(field.name, e.target.value)}
        />
      );
    }

    return (
      <input
        id={`field-${field.name}`}
        type={field.type === 'date' ? 'date' : 'text'}
        className="input"
        value={value}
        onChange={(e) => updateScalar(field.name, e.target.value)}
      />
    );
  }

  const contentPanel = (
    <div className="stack-md">
      {(currentJob.status === 'pending' || currentJob.status === 'processing') && (
        <div className="muted mono">
          Processando o documento... a tela atualiza automaticamente
        </div>
      )}

      {currentJob.status === 'failed' && (
        <div className="stack-md">
          <div className="alert-error">
            <strong>Erro na extração:</strong> {currentJob.error_message ?? 'Erro desconhecido'}
          </div>
          <div>
            <button type="button" className="btn btn-warm" onClick={() => onRetry(currentJob.id)}>
              <RotateCcw size={15} /> Tentar novamente
            </button>
          </div>
        </div>
      )}

      {canInspectData && (
        <>
          {issues.length > 0 && (
            <div className="alert-warning stack-md" style={{ gap: '0.45rem' }}>
              <div className="inline-actions" style={{ fontWeight: 700 }}>
                <AlertTriangle size={16} />
                <span>
                  A conferência automática encontrou {issues.length}{' '}
                  {issues.length === 1 ? 'alerta' : 'alertas'}
                  {currentJob.status === 'needs_review'
                    ? ' — revise os campos abaixo e clique em Aprovar revisão.'
                    : ' (revisão aprovada).'}
                </span>
              </div>
              <ul style={{ margin: 0, paddingLeft: '1.2rem' }} className="mono">
                {issues.map((issue, idx) => (
                  <li key={`${issue.field}-${issue.code}-${idx}`} style={{ fontSize: '0.76rem' }}>
                    <strong>[{issue.field}]</strong> {issue.message}
                  </li>
                ))}
              </ul>
            </div>
          )}

          <div className="row-between" style={{ flexWrap: 'wrap' }}>
            <div className="inline-actions">
              <button
                type="button"
                className={`btn btn-sm ${activeTab === 'fields' ? 'btn-primary' : 'btn-ghost'}`}
                onClick={() => setActiveTab('fields')}
              >
                Campos ({currentJob.schema_snapshot.length})
              </button>
              <button
                type="button"
                className={`btn btn-sm ${activeTab === 'json' ? 'btn-primary' : 'btn-ghost'}`}
                onClick={() => setActiveTab('json')}
              >
                <Code2 size={14} /> JSON
              </button>
              <button
                type="button"
                className={`btn btn-sm ${activeTab === 'diff' ? 'btn-primary' : 'btn-ghost'}`}
                onClick={() => setActiveTab('diff')}
              >
                <GitCompare size={14} /> Alterações ({reviewDiff.length})
              </button>
              {repairHistory.length > 0 && (
                <button
                  type="button"
                  className={`btn btn-sm ${activeTab === 'repairs' ? 'btn-primary' : 'btn-ghost'}`}
                  onClick={() => setActiveTab('repairs')}
                >
                  <Wrench size={14} /> Correções da IA ({repairHistory.length})
                </button>
              )}
            </div>

            <div className="inline-actions">
              <button type="button" className="btn btn-sm btn-ghost" onClick={handleCopyJson}>
                {copied ? <Check size={14} /> : <Copy size={14} />}
                {copied ? 'Copiado' : 'Copiar JSON'}
              </button>
              <button type="button" className="btn btn-sm btn-ghost" onClick={handleDownloadJson}>
                <Download size={14} /> JSON
              </button>
              <button
                type="button"
                className="btn btn-sm btn-sage"
                onClick={() => exportJobToCsv(currentJob, buildFinalPayload())}
              >
                <FileSpreadsheet size={14} /> CSV
              </button>
            </div>
          </div>

          {activeTab === 'json' && (
            <pre className="json-box">{JSON.stringify(buildFinalPayload(), null, 2)}</pre>
          )}

          {activeTab === 'diff' && (
            <div className="stack-md">
              {reviewDiff.length === 0 ? (
                <p className="muted">
                  {currentJob.reviewed_at
                    ? 'Revisão salva sem alterações em relação aos valores originais da IA'
                    : 'Nenhuma revisão salva ainda - ao editar campos e salvar, você verá aqui o comparativo entre o que a IA extraiu e o que foi ajustado'}
                </p>
              ) : (
                <div className="diff-list">
                  {reviewDiff.map((entry) => (
                    <div key={entry.field} className="diff-row">
                      <div className="row-between">
                        <strong className="mono" style={{ fontSize: '0.82rem' }}>
                          {entry.field}
                        </strong>
                        {entry.ai_confidence !== null && (
                          <span
                            className={`confidence-badge ${getConfidenceClass(
                              Math.round(entry.ai_confidence * 100),
                            )}`}
                          >
                            IA {Math.round(entry.ai_confidence * 100)}%
                          </span>
                        )}
                      </div>
                      <div className="diff-compare">
                        <div className="diff-box ai">
                          <div className="field-label" style={{ marginBottom: '0.2rem' }}>
                            Extraído pela IA
                          </div>
                          {formatAuditValue(entry.ai_value)}
                        </div>
                        <div className="diff-box human">
                          <div className="field-label" style={{ marginBottom: '0.2rem' }}>
                            Corrigido por humano
                          </div>
                          {formatAuditValue(entry.human_value)}
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}

          {activeTab === 'repairs' && (
            <div className="stack-md">
              {repairHistory.map((log) => (
                <div key={log.attempt} className="sub-card">
                  <div className="row-between">
                    <strong className="mono" style={{ fontSize: '0.82rem' }}>
                      Passagem de auto-reparo #{log.attempt}
                    </strong>
                    <span className="pill pill-mono">
                      {log.issues_before_count} → {log.issues_after_count} alertas ·{' '}
                      {log.processing_time_ms} ms
                    </span>
                  </div>
                  <ul style={{ margin: 0, paddingLeft: '1.15rem' }} className="mono">
                    {log.issues_before.map((issue, idx) => (
                      <li key={`${issue.field}-${idx}`} style={{ fontSize: '0.76rem' }}>
                        <strong>[{issue.field}]</strong> ({issue.code}): {issue.message}
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
          )}

          {activeTab === 'fields' && (
            <div className="stack-md">
              {groupedFields.map(([groupName, groupFields]) => (
                <div key={groupName} className="section-group">
                  <h3 className="section-group-title">{groupName}</h3>

                  {groupFields.map((field) => {
                    const extracted = currentJob.extracted_data?.[field.name];
                    const confidencePct =
                      extracted && typeof extracted.confidence === 'number'
                        ? Math.round(extracted.confidence * 100)
                        : null;
                    const fieldIssues = getFieldIssues(field.name);

                    return (
                      <div key={field.name} className="field-group" style={{ marginBottom: 0 }}>
                        <div className="row-between" style={{ alignItems: 'flex-start' }}>
                          <div className="field-meta">
                            <label className="field-title" htmlFor={`field-${field.name}`}>
                              {field.description || field.name}
                              {field.required ? ' *' : ''}
                            </label>
                            <span className="field-tech-key">
                              {field.name} · {field.type}
                            </span>
                          </div>

                          {confidencePct !== null && (
                            <span
                              className={`confidence-badge ${getConfidenceClass(confidencePct)}`}
                            >
                              {confidencePct}%
                            </span>
                          )}
                        </div>

                        {renderFieldInput(field)}

                        {extracted?.warning && (
                          <span className="muted" style={{ fontSize: '0.76rem' }}>
                            Aviso da IA: {extracted.warning}
                          </span>
                        )}

                        {fieldIssues.map((issue, idx) => (
                          <div
                            key={`${issue.code}-${idx}`}
                            className={`field-issue-note ${
                              issue.severity === 'warning' ? 'warning' : ''
                            }`}
                          >
                            {issue.message}
                          </div>
                        ))}
                      </div>
                    );
                  })}
                </div>
              ))}

              <div className="row-between" style={{ paddingTop: '0.5rem', flexWrap: 'wrap' }}>
                <span className="muted mono" style={{ fontSize: '0.75rem' }}>
                  {currentJob.reviewed_at
                    ? `Revisado em ${new Date(currentJob.reviewed_at).toLocaleString('pt-BR')} (${reviewDiff.length} alterações)`
                    : 'Dados originais da IA'}
                </span>
                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={handleSave}
                  disabled={isSaving}
                >
                  {savedFeedback ? <Check size={15} /> : <Save size={15} />}
                  {isSaving
                    ? 'Salvando...'
                    : savedFeedback
                      ? 'Revisão salva!'
                      : currentJob.status === 'needs_review'
                        ? 'Aprovar e salvar revisão'
                        : 'Salvar revisão'}
                </button>
              </div>
            </div>
          )}
        </>
      )}
    </div>
  );

  return (
    <section className="card stack-md">
      <div className="card-header" style={{ marginBottom: 0, flexWrap: 'wrap' }}>
        <div className="stack-md" style={{ gap: '0.4rem' }}>
          <div className="title-with-stamp">
            <h2 className="card-title">
              <FileText size={17} /> {currentJob.original_filename}
            </h2>
            <StatusStamp status={currentJob.status} />
          </div>

          <div className="inline-actions">
            <span className="pill pill-mono">
              {currentJob.template?.name ?? 'Template removido'} · v
              {currentJob.template_version ?? 1}
            </span>

            {currentJob.is_deduplicated && (
              <span className="pill pill-sage pill-mono">
                <Zap size={12} /> Reaproveitado (sem custo)
              </span>
            )}

            {(currentJob.repair_attempts ?? 0) > 0 && (
              <span className="pill pill-ochre pill-mono">
                <Wrench size={12} /> Corrigido pela IA ({currentJob.repair_attempts}x)
              </span>
            )}

            {currentJob.model && (
              <span className="pill pill-mono">
                <Cpu size={12} /> {currentJob.model}
              </span>
            )}

            {currentJob.processing_time_ms !== null && currentJob.processing_time_ms > 0 && (
              <span className="pill pill-mono">{currentJob.processing_time_ms} ms</span>
            )}

            {currentJob.total_tokens !== null &&
              currentJob.total_tokens !== undefined &&
              currentJob.total_tokens > 0 && (
                <span className="pill pill-mono">
                  {currentJob.total_tokens.toLocaleString('pt-BR')} tokens
                </span>
              )}

            {currentJob.estimated_cost_usd !== null &&
              currentJob.estimated_cost_usd !== undefined && (
                <span className="pill pill-mono">
                  <Coins size={12} /> {formatCostUsd(currentJob.estimated_cost_usd)}
                </span>
              )}
          </div>
        </div>

        <div className="inline-actions">
          {currentJob.status !== 'processing' && currentJob.status !== 'pending' && (
            <button
              type="button"
              className="btn btn-sm btn-ghost"
              onClick={() => onRetry(currentJob.id)}
              title="Reprocessar documento na IA"
            >
              <RotateCcw size={14} /> Reprocessar
            </button>
          )}
          <button
            type="button"
            className={`btn btn-sm ${isPdfOpen ? 'btn-primary' : 'btn-ochre'}`}
            onClick={onTogglePdf}
          >
            {isPdfOpen ? <EyeOff size={14} /> : <Eye size={14} />}
            {isPdfOpen ? 'Ocultar PDF' : 'Ver PDF'}
          </button>
          <button
            type="button"
            className="btn btn-sm btn-icon-danger"
            onClick={() => onDelete(currentJob.id)}
            title="Excluir extração"
            aria-label="Excluir extração"
          >
            <Trash2 size={14} />
          </button>
        </div>
      </div>

      {isPdfOpen ? (
        <div className="viewer-split">
          {contentPanel}

          <aside className="pdf-pane">
            <div className="pdf-pane-bar">
              <span>PDF Original</span>
              <a
                href={pdfUrl}
                target="_blank"
                rel="noreferrer"
                className="btn btn-sm btn-ghost"
              >
                <ExternalLink size={12} /> Abrir aba
              </a>
            </div>
            <iframe
              key={currentJob.id}
              src={pdfUrl}
              title={`Visualização de ${currentJob.original_filename}`}
              className="pdf-frame"
            />
          </aside>
        </div>
      ) : (
        contentPanel
      )}
    </section>
  );
}