import { useEffect } from 'react';

/**
 * Titre de l'onglet propre à chaque page (WCAG 2.4.2) : c'est la première
 * chose annoncée par un lecteur d'écran après un changement de page.
 */
export function useTitrePage(titre) {
  useEffect(() => {
    document.title = titre ? `${titre} — ExamNote` : 'ExamNote — Gestion des examens et des notes';
  }, [titre]);
}
