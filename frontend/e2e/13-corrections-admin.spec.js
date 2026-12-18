import { expect, test } from '@playwright/test';
import { connecterRole, notifications } from './outils';

/*
 * Corrections réservées à l'administration, avant publication : une note
 * validée (verrouillée pour l'enseignant) et une décision validée du jury.
 */
test.describe('Corrections de l’administration', () => {
  test('corriger une note validée, avec motif, et seulement avant publication', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.getByRole('link', { name: 'Suivi des notes' }).click();

    // Développement Digital S1 est publié : la note ne change plus que par réclamation.
    await page.getByRole('button', { name: 'Corriger une note validée — Programmation Web' }).first().click();
    let fenetre = page.getByRole('dialog', { name: 'Corriger une note — Programmation Web' });
    await expect(fenetre).toContainText('ne peut plus changer que par une réclamation');
    await expect(fenetre.getByRole('button', { name: /Corriger la note de/ })).toHaveCount(0);
    await fenetre.getByRole('button', { name: 'Fermer' }).last().click();

    // Infrastructure Digitale S1 n'est pas publiée : correction possible.
    await page.getByRole('button', { name: 'Corriger une note validée — Réseaux et systèmes' }).first().click();
    fenetre = page.getByRole('dialog', { name: 'Corriger une note — Réseaux et systèmes' });
    await fenetre.getByRole('button', { name: /Corriger la note de/ }).first().click();
    await fenetre.getByLabel('Nouvelle note').fill('11');
    await fenetre.getByLabel('Motif de la correction').fill('abc');
    await fenetre.getByRole('button', { name: 'Enregistrer la correction' }).click();
    await expect(fenetre.getByLabel('Motif de la correction')).toBeVisible(); // 5 caractères minimum
    await fenetre.getByLabel('Motif de la correction').fill('Erreur de report de la copie');
    await fenetre.getByRole('button', { name: 'Enregistrer la correction' }).click();
    await expect(notifications(page)).toContainText('Note mise à jour');
    await expect(fenetre.getByRole('cell', { name: '11,00 / 20' }).first()).toBeVisible();
  });

  test('rouvrir une décision validée avant publication', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.getByRole('link', { name: 'Sessions de délibération' }).click();
    await page.getByRole('row').filter({ hasText: 'Infrastructure Digitale' }).getByRole('button', { name: 'Voir les résultats' }).click();

    const resultats = page.getByRole('dialog', { name: /Résultats — Infrastructure Digitale/ });
    const rouvrir = resultats.getByRole('button', { name: /Rouvrir la décision de/ });
    await expect(rouvrir.first()).toBeVisible();
    const avant = await rouvrir.count();
    await rouvrir.first().click();
    await expect(notifications(page)).toContainText('Décision rouverte');
    await expect(rouvrir).toHaveCount(avant - 1);
  });
});
