import { useEffect } from 'react';
import { AlertTriangle, Trash2, X } from 'lucide-react';

interface ConfirmModalProps {
  title: string;
  message: string;
  targetName: string;
  confirmLabel?: string;
  isLoading?: boolean;
  onCancel: () => void;
  onConfirm: () => void;
}

export function ConfirmModal({
  title,
  message,
  targetName,
  confirmLabel = 'Excluir',
  isLoading = false,
  onCancel,
  onConfirm,
}: ConfirmModalProps) {
  useEffect(() => {
    function handleKeyDown(e: KeyboardEvent) {
      if (e.key === 'Escape' && !isLoading) {
        onCancel();
      }
    }

    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isLoading, onCancel]);

  return (
    <div
      className="modal-backdrop"
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="confirm-modal-title"
      aria-describedby="confirm-modal-desc"
      onClick={(e) => {
        if (e.target === e.currentTarget && !isLoading) onCancel();
      }}
    >
      <div className="modal-card modal-card--sm stack-md">
        <div className="card-header" style={{ marginBottom: 0 }}>
          <h2 id="confirm-modal-title" className="card-title">
            <span className="confirm-icon-badge">
              <AlertTriangle size={15} />
            </span>
            {title}
          </h2>
          <button
            type="button"
            className="btn btn-sm btn-ghost"
            onClick={onCancel}
            disabled={isLoading}
            aria-label="Fechar"
          >
            <X size={15} />
          </button>
        </div>

        <div className="stack-md" style={{ gap: '0.75rem' }}>
          <div className="confirm-target">{targetName}</div>
          <p id="confirm-modal-desc" className="muted" style={{ margin: 0 }}>
            {message}
          </p>
        </div>

        <div className="row-between">
          <button
            type="button"
            className="btn btn-ghost"
            onClick={onCancel}
            disabled={isLoading}
          >
            Cancelar
          </button>
          <button
            type="button"
            className="btn btn-danger"
            onClick={onConfirm}
            disabled={isLoading}
          >
            <Trash2 size={15} />
            {isLoading ? 'Excluindo...' : confirmLabel}
          </button>
        </div>
      </div>
    </div>
  );
}