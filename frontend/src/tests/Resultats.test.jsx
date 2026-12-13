import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { DecisionBadge, FriseParcours, JaugeMoyenne, MentionBadge, NoteColoree } from '../components/Resultats';
import { niveauNote } from '../lib/format';

describe('niveauNote', () => {
  it('suit les seuils 5 et 10 et signale une note hors échelle', () => {
    expect(niveauNote(4.99)).toBe('rouge');
    expect(niveauNote(5)).toBe('ambre');
    expect(niveauNote(9.99)).toBe('ambre');
    expect(niveauNote(10)).toBe('vert');
    expect(niveauNote(25)).toBe('rouge');
    expect(niveauNote('')).toBeNull();
    expect(niveauNote(null)).toBeNull();
  });
});

describe('affichage des résultats', () => {
  it('colore la note et affiche « Absence » pour une absence', () => {
    const { rerender } = render(<NoteColoree valeur={8.4} />);
    expect(screen.getByText('8,40 / 20')).toHaveClass('text-amber-700');
    rerender(<NoteColoree valeur={null} absence />);
    expect(screen.getByText('Absence')).toBeInTheDocument();
  });

  it('distingue les mentions et précise la compensation', () => {
    render(<><MentionBadge mention="Très bien" /><DecisionBadge value="admis" compensation /></>);
    expect(screen.getByText('Très bien')).toHaveClass('bg-amber-100');
    expect(screen.getByText('Admis')).toBeInTheDocument();
    expect(screen.getByText('par compensation')).toBeInTheDocument();
  });

  it('décrit la jauge pour les lecteurs d’écran', () => {
    render(<JaugeMoyenne valeur={14.83} />);
    expect(screen.getByRole('img', { name: 'Moyenne générale : 14,83 sur 20' })).toBeInTheDocument();
  });

  it('frise : semestres, bilan de l’année et choix d’un semestre', () => {
    const onChoisir = vi.fn();
    render(
      <FriseParcours
        historique={[
          { session_id: 7, semestre: 'Semestre 1', annee_universitaire: '2025-2026', moyenne_generale: 11.67, decision_finale: 'admis', compensation: false },
          { session_id: 8, semestre: 'Semestre 2', annee_universitaire: '2025-2026', moyenne_generale: 8.73, decision_finale: 'admis', compensation: true },
        ]}
        bilans={[{ annee_universitaire: '2025-2026', moyenne_annuelle: 10.2, valide: true, mode: 'compensation' }]}
        sessionActive={8}
        onChoisir={onChoisir}
      />,
    );
    expect(screen.getByText('Année 2025-2026')).toBeInTheDocument();
    expect(screen.getByText('Validée par compensation')).toBeInTheDocument();
    expect(screen.getByText('par compensation')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Semestre 1/ }));
    expect(onChoisir).toHaveBeenCalledWith('7');
    expect(screen.getByRole('button', { name: /Semestre 2/ })).toHaveAttribute('aria-pressed', 'true');
  });

  it('frise : un semestre impair seul annonce le semestre suivant', () => {
    render(<FriseParcours historique={[{ session_id: 1, semestre: 'Semestre 1', annee_universitaire: '2026-2027', moyenne_generale: 14.83, decision_finale: 'admis' }]} />);
    expect(screen.getByText('Semestre 2')).toBeInTheDocument();
    expect(screen.getByText('2026-2027 · à venir')).toBeInTheDocument();
  });
});
