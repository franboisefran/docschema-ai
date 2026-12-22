import type { ExtractionJob, FieldValue } from '../types/extraction';

function formatFieldForCsv(value: FieldValue | undefined): string {
  if (value === null || value === undefined) return '';
  if (typeof value === 'boolean') return value ? 'true' : 'false';
  if (typeof value === 'string' || typeof value === 'number') return String(value);

  if (Array.isArray(value)) {
    const allScalars = value.every(
      (item) => typeof item === 'string' || typeof item === 'number' || typeof item === 'boolean',
    );
    if (allScalars) {
      return value.map((item) => String(item)).join('; ');
    }
    return JSON.stringify(value);
  }

  return JSON.stringify(value);
}

function neutralizeCsvFormula(text: string): string {
  if (text === '' || /^-\d+(\.\d+)?$/.test(text)) {
    return text;
  }
  if (/^[=+\-@\t\r]/.test(text)) {
    return `'${text}`;
  }
  return text;
}

function escapeCsvCell(value: FieldValue | undefined): string {
  const raw = formatFieldForCsv(value);
  const text = typeof value === 'number' ? raw : neutralizeCsvFormula(raw);
  if (/[",\r\n;]/.test(text)) {
    return `"${text.replace(/"/g, '""')}"`;
  }
  return text;
}

function downloadCsvFile(content: string, filename: string): void {
  const blob = new Blob(['\uFEFF' + content], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename.endsWith('.csv') ? filename : `${filename}.csv`;
  link.click();
  URL.revokeObjectURL(url);
}

export function resolveJobValues(job: ExtractionJob): Record<string, FieldValue> {
  const result: Record<string, FieldValue> = {};
  for (const field of job.schema_snapshot) {
    const reviewed = job.reviewed_data?.[field.name];
    const extracted = job.extracted_data?.[field.name]?.value;
    result[field.name] = reviewed !== undefined ? reviewed : (extracted ?? null);
  }
  return result;
}

export function exportJobToCsv(
  job: ExtractionJob,
  values?: Record<string, FieldValue>,
): void {
  const data = values ?? resolveJobValues(job);
  const fieldKeys = job.schema_snapshot.map((f) => f.name);
  const headers = ['arquivo', 'template', 'status', ...fieldKeys];
  const row: FieldValue[] = [
    job.original_filename,
    job.template?.name ?? '',
    job.status,
    ...fieldKeys.map((key) => data[key] ?? null),
  ];

  const csv = [
    headers.map(escapeCsvCell).join(','),
    row.map(escapeCsvCell).join(','),
  ].join('\r\n');

  const baseName = job.original_filename.replace(/\.pdf$/i, '');
  downloadCsvFile(csv, `${baseName}.csv`);
}

export function exportBatchToCsv(jobs: ExtractionJob[], label = 'extracoes'): void {
  if (jobs.length === 0) return;

  const dynamicKeys: string[] = [];
  const seen = new Set<string>();

  for (const job of jobs) {
    for (const field of job.schema_snapshot) {
      if (!seen.has(field.name)) {
        seen.add(field.name);
        dynamicKeys.push(field.name);
      }
    }
  }

  const headers = ['arquivo', 'template', 'status', 'processado_em', ...dynamicKeys];
  const rows = jobs.map((job) => {
    const data = resolveJobValues(job);
    const values: FieldValue[] = [
      job.original_filename,
      job.template?.name ?? '',
      job.status,
      job.completed_at ?? job.created_at ?? '',
      ...dynamicKeys.map((key) => data[key] ?? null),
    ];
    return values.map(escapeCsvCell).join(',');
  });

  const csv = [headers.map(escapeCsvCell).join(','), ...rows].join('\r\n');
  const slug = label
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

  downloadCsvFile(csv, `docschema-${slug || 'lote'}.csv`);
}