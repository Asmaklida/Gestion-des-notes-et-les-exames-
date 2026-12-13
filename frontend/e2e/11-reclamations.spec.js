import { expect, test } from '@playwright/test';
import { connecterRole, notifications } from './outils';

/*
 * Réclamation de bout en bout : l'étudiant conteste une note publiée,
 * l'enseignant du module l'accepte en corrigeant la note, et le résultat
 * publié de l'étudiant est rectifié. Chaque rôle a son propre navigateur.
 */
test.describe('Réclamations', () => {
  test('contestation, correction par l’enseignant puis résultat rectifié', async ({ browser }) => {
    const etudiant = await (await browser.newContext()).newPage();
    await connecterRole(etudiant, 'etudiant');
    await etudiant.getByRole('link', { name: 'Mes notes', exact: true }).click();
    const ligne = etudiant.getByRole('row').filter({ hasText: 'Programmation Web' }).filter({ has: etudiant.getByRole('button', { name: 'Contester' }) }).first();
    await ligne.getByRole('button', { name: 'Contester' }).click();

    const fenetre = etudiant.getByRole('dialog', { name: 'Contester une note' });
    await fenetre.getByLabel('Motif').fill('court');
    await fenetre.getByRole('button', { name: 'Envoyer la réclamation' }).click();
    await expect(fenetre).toBeVisible(); // 15 caractères minimum : le navigateur bloque l'envoi
    await fenetre.getByLabel('Motif').fill('L’exercice 2 de ma copie ne semble pas avoir été compté.');
    await fenetre.getByRole('button', { name: 'Envoyer la réclamation' }).click();
    await expect(notifications(etudiant)).toContainText('Réclamation envoyée');
    await expect(etudiant.getByRole('row').filter({ hasText: 'En attente' })).toHaveCount(1);

    const enseignant = await (await browser.newContext()).newPage();
    await connecterRole(enseignant, 'enseignant');
    await enseignant.getByRole('link', { name: 'Réclamations', exact: true }).click();
    const reclamation = enseignant.getByRole('list', { name: 'Réclamations' }).getByRole('listitem').first();
    await expect(reclamation).toContainText('Ayoub Benali');
    await expect(reclamation).toContainText('L’exercice 2 de ma copie');
    await reclamation.getByRole('button', { name: 'Traiter' }).click();

    const traiter = enseignant.getByRole('dialog', { name: 'Traiter la réclamation' });
    await traiter.getByLabel('Note corrigée (sur 20)').fill('19,5');
    await traiter.getByLabel('Réponse à l’étudiant').fill('Exercice 2 oublié au report : note corrigée.');
    await traiter.getByRole('button', { name: 'Envoyer la réponse' }).click();
    await expect(notifications(enseignant)).toContainText('résultat publié rectifié');
    await expect(traiter).toBeHidden();

    await etudiant.getByRole('link', { name: 'Mes réclamations', exact: true }).click();
    const suivi = etudiant.getByRole('list', { name: 'Réclamations' }).getByRole('listitem').first();
    await expect(suivi).toContainText('Acceptée');
    await expect(suivi).toContainText(/19,50?/);
    await expect(suivi).toContainText('Exercice 2 oublié au report');

    await etudiant.getByRole('link', { name: 'Mes résultats', exact: true }).click();
    await expect(etudiant.getByText(/Résultat rectifié le/)).toBeVisible();
  });
});
