import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';
import { connecterRole, notifications, seConnecter } from './outils';

test.describe('Étudiant', () => {
  test('consulte ses notes et ses résultats publiés', async ({ page }) => {
    await connecterRole(page, 'etudiant');

    await page.getByRole('link', { name: 'Mes notes' }).click();
    await expect(page.getByRole('row').nth(1)).toBeVisible();
    await expect(page.getByText('/ 20').first()).toBeVisible();

    await page.getByRole('link', { name: 'Mes résultats' }).click();
    await expect(page.getByText('Moyenne générale')).toBeVisible();
    await expect(page.getByText(/Décision finale du jury : Admis/)).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'M101' })).toBeVisible();
  });

  test('télécharge son relevé de notes en PDF et en Excel', async ({ page }) => {
    await connecterRole(page, 'etudiant');
    await page.getByRole('link', { name: 'Relevé de notes' }).click();

    const [pdf] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('button', { name: 'PDF' }).click(),
    ]);
    expect(pdf.suggestedFilename()).toBe('releve-pdf.pdf');
    const contenuPdf = await readFile(await pdf.path());
    expect(contenuPdf.subarray(0, 5).toString()).toBe('%PDF-');
    await expect(notifications(page)).toContainText('Relevé téléchargé.');

    const [excel] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('button', { name: 'Excel' }).click(),
    ]);
    expect(excel.suggestedFilename()).toBe('releve-xlsx.xlsx');
    const contenuExcel = await readFile(await excel.path());
    expect(contenuExcel.subarray(0, 2).toString()).toBe('PK'); // archive .xlsx
  });

  test('sans résultats publiés, rien n’est exposé et le relevé est indisponible', async ({ page }) => {
    // ENF-2026-021 : filière Infrastructure Digitale, session non publiée.
    await seConnecter(page, 'etudiant21@example.com');
    await expect(page).toHaveURL(/\/etudiant\/dashboard$/);

    await page.getByRole('link', { name: 'Mes résultats' }).click();
    await expect(page.getByText('Résultats non disponibles')).toBeVisible();

    await page.getByRole('link', { name: 'Relevé de notes' }).click();
    await expect(page.getByRole('button', { name: 'PDF' })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Excel' })).toBeDisabled();
  });

  test('la cloche signale la publication des résultats', async ({ page }) => {
    await connecterRole(page, 'etudiant');

    // Base de test commune : un essai précédent a pu déjà tout marquer comme lu.
    const cloche = page.getByRole('button', { name: /^Notifications, / });
    await expect(cloche).toBeVisible();
    await cloche.click();
    await expect(cloche).toHaveAttribute('aria-expanded', 'true');

    const panneau = page.getByRole('region', { name: 'Notifications' });
    await panneau.getByRole('button', { name: /Résultats publiés/ }).first().click();
    await expect(page).toHaveURL(/\/etudiant\/resultats$/);
    await expect(page.getByText('Moyenne générale')).toBeVisible();

    // Une fois tout marqué comme lu, le compteur disparaît.
    await page.getByRole('button', { name: /^Notifications/ }).click();
    const toutLire = panneau.getByRole('button', { name: 'Tout marquer comme lu' });
    if (await toutLire.isVisible()) await toutLire.click();
    await expect(page.getByRole('button', { name: 'Notifications, aucune non lue' })).toBeVisible();
  });

  test('ajoute, voit puis supprime sa photo de profil', async ({ page }) => {
    await connecterRole(page, 'etudiant');
    await page.goto('/profil');
    await expect(page.getByRole('heading', { name: 'Mon profil' })).toBeVisible();

    // Un fichier qui n'est pas une image est refusé avant l'envoi.
    await page.getByLabel('Photo de profil').setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('pas une image') });
    await expect(page.getByRole('alert')).toHaveText('Formats acceptés : JPG, PNG ou WebP.');

    // Une vraie image : la photo remplace les initiales, jusque dans la barre du haut.
    await page.getByLabel('Photo de profil').setInputFiles(fileURLToPath(new URL('../src/assets/est-agadir.webp', import.meta.url)));
    await expect(notifications(page)).toContainText('Photo de profil mise à jour.');
    const photoBarre = page.locator('header img');
    await expect(photoBarre).toHaveAttribute('src', /\/storage\/photos\/\w+\.jpg$/);
    // L'image est réellement servie (lien public/storage en place).
    await expect.poll(() => photoBarre.evaluate((img) => img.naturalWidth)).toBe(320);
    await expect(page.getByRole('button', { name: 'Changer la photo' })).toBeVisible();

    await page.getByRole('button', { name: 'Supprimer' }).click();
    await expect(notifications(page)).toContainText('Photo de profil supprimée.');
    await expect(page.locator('header img')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Ajouter une photo' })).toBeVisible();
  });
});
