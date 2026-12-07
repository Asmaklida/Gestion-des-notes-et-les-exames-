import { createContext } from 'react';

/*
 * Objets de contexte partagés. Ils vivent hors des fichiers des providers afin
 * que ceux-ci n'exportent que des composants (compatibilité Fast Refresh).
 */
export const AuthContext = createContext(null);
export const ToastContext = createContext(null);
