import { expect, test } from '@playwright/test';
import { choisirOption, connecterRole, notifications } from './outils';

test.describe('Enseignant : saisie des notes', () => {
  test('brouillon, refus des notes invalides ou manquantes, puis validation qui verrouille', async ({ page }) => {
    await connecterRole(page, 'enseignant');
    await page.getByRole('link', { name: 'Saisie des notes' }).click();

    // Examen du 18/01/2027 (Programmation Web) : notes pas encore validées.
    const examen = page.getByLabel('Examen');
    await choisirOption(examen, /18\/01\/2027/);
    const champsNote = page.locator('input[aria-label^="Note de"]');
    await expect(champsNote.first()).toBeVisible();
    const nombre = await champsNote.count();
    expect(nombre).toBeGreaterThan(1);

    // Une note hors de 0–20 est refusée par l'API.
    // Le message nomme l'étudiant, et le champ fautif est signalé et reçoit le focus.
    const fautif = champsNote.first();
    const nomFautif = (await fautif.getAttribute('aria-label')).replace('Note de ', '');
    await fautif.fill('25');
    await page.getByRole('button', { name: 'Brouillon' }).click();
    await expect(notifications(page)).toContainText(`${nomFautif} : Une note doit être comprise entre 0 et 20.`);
    await expect(fautif).toHaveAttribute('aria-invalid', 'true');
    await expect(fautif).toHaveAccessibleDescription('Une note doit être comprise entre 0 et 20.');
    await expect(fautif).toBeFocused();
    // Corriger la note efface le signalement.
    await fautif.fill('12');
    await expect(fautif).toHaveAttribute('aria-invalid', 'false');

    // Toutes les notes sauf la dernière : le brouillon passe…
    for (let i = 0; i < nombre - 1; i += 1) await champsNote.nth(i).fill(String(10 + (i % 8)));
    await champsNote.nth(nombre - 1).fill('');
    await page.getByRole('button', { name: 'Brouillon' }).click();
    await expect(notifications(page)).toContainText('Brouillon enregistré avec succès.');

    // … mais la validation est refusée tant qu'une note manque.
    await page.getByRole('button', { name: 'Valider' }).click();
    await expect(notifications(page)).toContainText('Toutes les notes doivent être renseignées ou marquées absentes avant validation.');

    // Absence explicite pour le dernier étudiant, puis validation.
    await page.locator('input[aria-label^="Absence de"]').nth(nombre - 1).check();
    await page.getByRole('button', { name: 'Valider' }).click();
    await expect(notifications(page)).toContainText('Notes validées avec succès.');

    // Les notes validées sont verrouillées pour l'enseignant.
    await expect(champsNote.first()).toBeDisabled();
    await expect(page.getByText('Notes validées', { exact: true }).locator('..')).toContainText(String(nombre));

    // Elles apparaissent dans l'historique.
    await page.getByRole('link', { name: 'Historique des notes' }).click();
    await expect(page.getByRole('row').nth(1)).toBeVisible();
  });
});

test.describe('Enseignant : import Excel des notes', () => {
  test('modèle téléchargé, fichier importé dans la grille puis enregistré en brouillon', async ({ page }) => {
    await connecterRole(page, 'enseignant');
    await page.getByRole('link', { name: 'Saisie des notes' }).click();

    // Programmation Web du 18/01/2027 : l’autre examen de cette date est validé par le test précédent.
    await choisirOption(page.getByLabel('Examen'), /Programmation Web · 18\/01\/2027/);
    const champsNote = page.locator('input[aria-label^="Note de"]');
    await expect(champsNote.first()).toBeVisible();

    // Le modèle Excel se télécharge.
    const telechargement = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Modèle Excel' }).click();
    expect((await telechargement).suggestedFilename()).toMatch(/\.xlsx$/);

    // Fichier CSV « à la française » : point-virgule, virgule décimale, ABS.
    const matricules = await page.locator('tbody td.font-mono').allInnerTexts();
    const csv = [
      'Matricule;Note /20;Absent (oui/non);Commentaire',
      `${matricules[0]};15,5;non;Très bon travail`,
      `${matricules[1]};ABS;;`,
      'INCONNU-99;12;non;',
    ].join('\r\n');
    await page.getByLabel('Fichier de notes à importer').setInputFiles({ name: 'notes.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });

    // Rapport : 2 notes placées, 1 ligne à corriger, rien n'est encore enregistré.
    const rapport = page.getByRole('status').filter({ hasText: 'notes.csv' });
    await expect(rapport).toContainText('2 note(s) placée(s) dans la grille, 1 ligne(s) à corriger');
    await expect(rapport).toContainText('Ligne 4 : Matricule INCONNU-99');
    await expect(champsNote.nth(0)).toHaveValue('15.5');
    await expect(page.locator('input[aria-label^="Absence de"]').nth(1)).toBeChecked();
    await expect(page.locator('input[aria-label^="Commentaire pour"]').first()).toHaveValue('Très bon travail');

    // Le brouillon enregistre les notes importées.
    await page.getByRole('button', { name: 'Brouillon' }).click();
    await expect(notifications(page)).toContainText('Brouillon enregistré avec succès.');
    await expect(rapport).toHaveCount(0);
    await expect(champsNote.nth(0)).toHaveValue('15.5');
  });
});

test.describe('Enseignant : profil', () => {
  test('le téléphone enregistré s’affiche et se met à jour', async ({ page }) => {
    await connecterRole(page, 'enseignant');
    await page.goto('/profil');
    const telephone = page.getByLabel('Téléphone');
    // Le numéro existant est chargé (le champ restait vide auparavant).
    await expect(telephone).toHaveValue(/^06\d{8}$/);

    await telephone.fill('0698765432');
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await expect(notifications(page)).toContainText('Profil mis à jour avec succès.');
    await page.reload();
    await expect(page.getByLabel('Téléphone')).toHaveValue('0698765432');
  });
});
