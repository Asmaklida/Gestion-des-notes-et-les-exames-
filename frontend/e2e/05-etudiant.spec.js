import { readFile } from 'node:fs/promises';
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
});
