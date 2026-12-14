import { useId } from 'react';
import { CartesianGrid } from 'recharts';

/** Réglages communs des graphiques : axes discrets, info-bulle en carte, survol doux. */
export const axes = { stroke: '#94a3b8', fontSize: 11, tickLine: false, axisLine: false };
export const styleInfobulle = {
  contentStyle: { borderRadius: 12, border: '1px solid #e2e8f0', boxShadow: '0 12px 28px -8px rgba(15, 23, 42, .18)', padding: '8px 12px', fontSize: 12 },
  labelStyle: { color: '#0f172a', fontWeight: 600, marginBottom: 2 },
  itemStyle: { color: '#475569', padding: 0 },
  cursor: { fill: '#f1f5f9', radius: 8 },
};
/** Recharts reconnaît ses enfants par leur type : on partage l'élément, pas un composant. */
export const grille = <CartesianGrid strokeDasharray="4 4" vertical={false} stroke="#eef2f7" />;

/** Une décision garde toujours la même couleur, quel que soit le graphique. */
export const COULEUR_DECISION = { admis: '#10b981', rattrapage: '#f59e0b', ajourne: '#ef4444', incomplet: '#94a3b8' };
export const cleDecision = (nom) => String(nom ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

/** Identifiant utilisable dans url(#…) : useId renvoie des « : ». */
export const useIdSvg = () => `g${useId().replace(/:/g, '')}`;
