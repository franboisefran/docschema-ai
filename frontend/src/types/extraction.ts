export type FieldType = 'string' | 'number' | 'integer' | 'boolean' | 'date' | 'enum';

export type ExtractionStatus = 'pending' | 'processing' | 'completed' | 'failed';

export interface SchemaField {
  name: string;
  type: FieldType;
  description: string;
  required: boolean;
  options: string[];
}

export interface ExtractionTemplate {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  fields: SchemaField[];
  created_at: string | null;
  updated_at: string | null;
}

export interface ExtractedFieldValue {
  value: string | number | boolean | null;
  confidence: number;
  evidence: string | null;
}

export interface ExtractionJob {
  id: string;
  extraction_template_id: string | null;
  template?: {
    id: string;
    name: string;
    slug: string;
  } | null;
  original_filename: string;
  file_size_bytes: number;
  status: ExtractionStatus;
  schema_snapshot: SchemaField[];
  extracted_data: Record<string, ExtractedFieldValue> | null;
  reviewed_data: Record<string, string | number | boolean | null> | null;
  driver: string | null;
  model: string | null;
  processing_time_ms: number | null;
  error_message: string | null;
  started_at: string | null;
  completed_at: string | null;
  created_at: string | null;
}