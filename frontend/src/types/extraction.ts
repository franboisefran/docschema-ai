export type ScalarFieldType =
  | 'string'
  | 'number'
  | 'integer'
  | 'boolean'
  | 'date'
  | 'enum'
  | 'cpf_cnpj'
  | 'currency'
  | 'percentage'
  | 'email'
  | 'phone'
  | 'url';

export type FieldType = ScalarFieldType | 'string_list' | 'table';

export type ExtractionStatus =
  | 'pending'
  | 'processing'
  | 'completed'
  | 'needs_review'
  | 'failed';

export type BatchStatus =
  | 'pending'
  | 'processing'
  | 'completed'
  | 'completed_with_warnings'
  | 'failed';

export type ExtractedPrimitive = string | number | boolean | null;
export type TableRowValue = Record<string, ExtractedPrimitive>;
export type FieldValue = ExtractedPrimitive | string[] | TableRowValue[];

export interface TableColumn {
  name: string;
  type: ScalarFieldType;
  description: string;
  required: boolean;
  options: string[];
}

export interface SchemaField {
  name: string;
  type: FieldType;
  description: string;
  required: boolean;
  group?: string | null;
  options: string[];
  columns?: TableColumn[];
}

export interface ValidationRule {
  type: 'date_gte' | 'number_lte' | 'table_sum_matches';
  field?: string;
  after_or_equal?: string;
  max_field?: string;
  table?: string;
  column?: string;
  target?: string;
  tolerance?: number;
}

export interface ExtractionTemplate {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  version: number;
  confidence_threshold: number;
  validation_rules: ValidationRule[];
  fields: SchemaField[];
  fields_count?: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface TemplateVersion {
  id: string;
  version: number;
  fields: SchemaField[];
  validation_rules: ValidationRule[];
  confidence_threshold: number;
  change_note: string | null;
  created_at: string | null;
}

export interface ExtractedFieldValue {
  name?: string;
  value: FieldValue;
  confidence: number;
  warning: string | null;
}

export interface ValidationIssue {
  field: string;
  code: string;
  message: string;
  severity: 'error' | 'warning';
}

export interface RepairAttemptLog {
  attempt: number;
  issues_before_count: number;
  issues_before: ValidationIssue[];
  issues_after_count: number;
  processing_time_ms: number;
}

export interface ReviewDiffEntry {
  field: string;
  ai_value: FieldValue;
  human_value: FieldValue;
  ai_confidence: number | null;
}

export interface ExtractionJob {
  id: string;
  extraction_template_id: string | null;
  extraction_batch_id?: string | null;
  template_version?: number;
  template?: {
    id: string;
    name: string;
    slug: string;
    version?: number;
  } | null;
  original_filename: string;
  file_size_bytes: number;
  file_sha256?: string | null;
  reused_from_job_id?: string | null;
  is_deduplicated?: boolean;
  status: ExtractionStatus;
  schema_snapshot: SchemaField[];
  validation_rules_snapshot?: ValidationRule[];
  confidence_threshold_snapshot?: number;
  extracted_data: Record<string, ExtractedFieldValue> | null;
  validation_issues?: ValidationIssue[];
  repair_attempts?: number;
  repair_history?: RepairAttemptLog[];
  reviewed_data: Record<string, FieldValue> | null;
  review_diff?: ReviewDiffEntry[];
  review_diff_count?: number;
  reviewed_at?: string | null;
  driver: string | null;
  model: string | null;
  processing_time_ms: number | null;
  prompt_tokens?: number | null;
  completion_tokens?: number | null;
  total_tokens?: number | null;
  estimated_cost_usd?: number | null;
  error_message: string | null;
  started_at: string | null;
  completed_at: string | null;
  created_at: string | null;
}

export interface ExtractionBatch {
  id: string;
  name: string | null;
  extraction_template_id: string | null;
  template_version: number;
  template?: {
    id: string;
    name: string;
    slug: string;
  } | null;
  laravel_batch_id: string | null;
  status: BatchStatus;
  total_files: number;
  finished_files: number;
  deduplicated_files: number;
  progress_percent: number;
  counts: {
    pending: number;
    processing: number;
    completed: number;
    needs_review: number;
    failed: number;
  };
  jobs?: ExtractionJob[];
  finished_at: string | null;
  created_at: string | null;
}

export interface SampleDocument {
  slug: string;
  title: string;
  filename: string;
  template_slug: string;
  description: string;
  template_id: string | null;
  template_name: string | null;
  available: boolean;
}

export interface MetricsData {
  summary: {
    total_jobs: number;
    total_batches: number;
    active_webhooks: number;
    completed_jobs: number;
    needs_review_jobs: number;
    failed_jobs: number;
    in_flight_jobs: number;
    deduplicated_jobs: number;
    reviewed_jobs: number;
    human_edited_fields_count: number;
    first_pass_accuracy_rate: number;
    self_healing_triggered_jobs: number;
    self_healing_recovery_rate: number;
    avg_processing_time_ms: number;
    total_prompt_tokens: number;
    total_completion_tokens: number;
    total_tokens: number;
    total_estimated_cost_usd: number;
  };
  by_template: Array<{
    template_id: string | null;
    template_name: string;
    template_slug: string | null;
    total_jobs: number;
    completed_jobs: number;
    needs_review_jobs: number;
    failed_jobs: number;
    avg_processing_time_ms: number;
    total_tokens: number;
    estimated_cost_usd: number;
  }>;
  top_validation_issues: Array<{
    field: string;
    code: string;
    count: number;
  }>;
  most_edited_fields: Array<{
    field: string;
    edits_count: number;
  }>;
}

export interface WebhookEndpoint {
  id: string;
  name: string;
  url: string;
  secret_preview: string;
  events: string[];
  extraction_template_id: string | null;
  template?: {
    id: string;
    name: string;
    slug: string;
  } | null;
  is_active: boolean;
  deliveries_count?: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface WebhookDelivery {
  id: string;
  webhook_endpoint_id: string;
  extraction_job_id: string | null;
  extraction_batch_id: string | null;
  event: string;
  status: string;
  http_status: number | null;
  attempts: number;
  signature_header: string;
  signature_timestamp: number;
  response_body: string | null;
  error_message: string | null;
  delivered_at: string | null;
  created_at: string | null;
}

export interface ApiKeyItem {
  id: number;
  name: string;
  abilities: string[];
  last_used_at: string | null;
  expires_at: string | null;
  created_at: string | null;
}