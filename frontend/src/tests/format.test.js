import { describe, expect, it } from 'vitest';
import { formatDate, formatNote, formatPct, libelle, queryString } from '../lib/format';

describe('formatage des valeurs', () => {
  it('formate les notes en virgule décimale française', () => {
    expect(formatNote(15.5)).toBe('15,50');
    expect(formatNote(0)).toBe('0,00');
    expect(formatNote('12')).toBe('12,00');
    expect(formatNote(null)).toBe('—');
    expect(formatNote(undefined)).toBe('—');
  });

  it('renvoie un tiret pour une date absente ou invalide', () => {
    expect(formatDate(null)).toBe('—');
    expect(formatDate('pas-une-date')).toBe('—');
    expect(formatDate('2026-09-15')).toMatch(/2026/);
  });

  it('traduit les libellés métier', () => {
    expect(libelle('etudiant')).toBe('Étudiant');
    expect(libelle('incomplet')).toBe('Résultat incomplet');
    // Statuts d'examen et de compte : affichés en français, jamais en code brut.
    expect(libelle('programme')).toBe('Programmé');
    expect(libelle('archive')).toBe('Archivé');
    expect(libelle('inactif')).toBe('Inactif');
    expect(libelle('etat_inconnu')).toBe('etat_inconnu');
  });

  it('arrondit les pourcentages', () => {
    expect(formatPct(72.6)).toBe('73 %');
    expect(formatPct(null)).toBe('0 %');
  });

  it('construit une query string sans paramètres vides', () => {
    expect(queryString({ q: 'Dupont', statut: '', page: 2, filiere_id: null })).toBe('?q=Dupont&page=2');
    expect(queryString({})).toBe('');
  });
});
