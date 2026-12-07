import { useCallback, useMemo, useState } from 'react';
import { ToastContext } from './contexts';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';


export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);

  const retirer = useCallback((id) => setToasts((list) => list.filter((t) => t.id !== id)), []);

  const notify = useCallback((message, type = 'success') => {
    const id = Date.now() + Math.random();
    setToasts((list) => [...list, { id, message, type }]);
    window.setTimeout(() => retirer(id), 4500);
  }, [retirer]);

  const value = useMemo(() => ({
    notify,
    success: (message) => notify(message, 'success'),
    error: (message) => notify(message, 'error'),
    info: (message) => notify(message, 'info'),
  }), [notify]);

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div className="fixed bottom-5 right-5 z-[100] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2" role="status" aria-live="polite">
        {toasts.map((toast) => (
          <div
            key={toast.id}
            className={`flex animate-fade-in items-start gap-3 rounded-xl border bg-white p-3.5 shadow-lg ${
              toast.type === 'error' ? 'border-red-200' : toast.type === 'info' ? 'border-sky-200' : 'border-emerald-200'
            }`}
          >
            {toast.type === 'error'
              ? <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-red-500" />
              : toast.type === 'info'
                ? <Info className="mt-0.5 h-5 w-5 shrink-0 text-sky-500" />
                : <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-500" />}
            <p className="flex-1 text-sm text-slate-700">{toast.message}</p>
            <button type="button" onClick={() => retirer(toast.id)} aria-label="Fermer" className="text-slate-400 hover:text-slate-600">
              <X className="h-4 w-4" />
            </button>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

