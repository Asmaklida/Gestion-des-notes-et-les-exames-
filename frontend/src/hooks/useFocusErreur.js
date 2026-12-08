import { useEffect, useRef } from 'react';

/**
 * Après un envoi refusé, place le focus sur le premier champ marqué
 * aria-invalid du formulaire : un lecteur d'écran lit alors le champ et son
 * message d'erreur. Sans cela, le bouton désactivé pendant l'envoi perd le
 * focus et l'utilisateur ne sait plus où il en est.
 *
 * @param {unknown} erreurs Valeur qui change à chaque nouvel ensemble d'erreurs.
 * @returns {import('react').RefObject<HTMLFormElement>} À poser sur le <form>.
 */
export function useFocusErreur(erreurs) {
  const formulaire = useRef(null);
  useEffect(() => {
    const vide = !erreurs || (typeof erreurs === 'object' && Object.keys(erreurs).length === 0);
    if (vide) return;
    formulaire.current?.querySelector('[aria-invalid="true"]')?.focus();
  }, [erreurs]);
  return formulaire;
}
