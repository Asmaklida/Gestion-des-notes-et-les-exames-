import { expect, test } from '@playwright/test';
import { connecterRole, notifications } from './outils';

/*
 * Agenda des examens (étudiant, administrateur) et analyse des résultats
 * d'une session (administrateur, jury).
 */
test.describe('Agenda des examens', () => {
  test('l’étudiant voit ses examens du mois et leur détail', async ({ page }) => {
    await connecterRole(page, 'etudiant');
    await page.getByRole('link', { name: 'Agenda des examens' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Agenda des examens' })).toBeVisible();

    // Navigation jusqu'à janvier 2027 par l'URL, puis retour d'un mois et avance.
    await page.goto('/etudiant/agenda?mois=2027-01');
    await expect(page.getByRole('heading', { name: 'janvier 2027' })).toBeVisible();
    await page.getByRole('button', { name: 'Mois précédent' }).click();
    await expect(page.getByRole('heading', { name: 'décembre 2026' })).toBeVisible();
    await page.getByRole('button', { name: 'Mois suivant' }).click();

    const examen = page.getByRole('button', { name: /08:30 M101/ });
    await expect(examen).toBeVisible();
    await expect(page.getByRole('button', { name: /R101/ })).toHaveCount(0); // autre filière
    await examen.click();
    const detail = page.getByRole('dialog', { name: 'Programmation Web' });
    await expect(detail).toContainText('08:30 → 11:30 (180 min)');
    await expect(detail).toContainText('A101');
    await detail.getByRole('button', { name: 'Fermer' }).last().click();

    const telechargement = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Ajouter à mon agenda (.ics)' }).click();
    expect((await telechargement).suggestedFilename()).toBe('examnote-examens.ics');
  });

  test('l’administrateur voit les examens de toutes les filières, sans conflit', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.goto('/admin/agenda?mois=2027-01');
    await expect(page.getByRole('button', { name: /08:30 G101/ })).toBeVisible();
    await expect(page.getByText(/en conflit de salle, de groupe ou d’enseignant/)).toHaveCount(0);
  });
});

test.describe('Analyse des résultats', () => {
  test('statistiques de la session publiée et modules', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.getByRole('link', { name: 'Analyse des résultats' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Analyse des résultats' })).toBeVisible();
    await expect(page.getByLabel('Session analysée')).toHaveValue(/\d+/);
    await expect(page.getByText('Taux de réussite', { exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Répartition des moyennes générales' })).toBeVisible();
    const modules = page.getByRole('table');
    await expect(modules).toContainText('M101 — Programmation Web');
    await expect(modules).toContainText('M102');
    await expect(page.getByRole('heading', { name: 'Meilleures moyennes' })).toBeVisible();
  });

  test('le jury analyse ses sessions', async ({ page }) => {
    await connecterRole(page, 'jury');
    await page.getByRole('link', { name: 'Analyse des résultats' }).click();
    await expect(page.getByRole('heading', { name: 'Résultats par module' })).toBeVisible();
  });
});

test.describe('Rappels d’examen', () => {
  test('l’administrateur envoie le rappel d’un examen depuis l’agenda', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.goto('/admin/agenda?mois=2027-01');
    await page.getByRole('button', { name: /08:30 M101/ }).click();
    const detail = page.getByRole('dialog', { name: 'Programmation Web' });
    await expect(detail).toContainText('Rappel automatique aux étudiants la veille au soir');
    const reponse = page.waitForResponse((r) => r.url().includes('/rappel'), { timeout: 30000 });
    await detail.getByRole('button', { name: 'Envoyer le rappel maintenant' }).click();
    expect((await reponse).status()).toBe(200);
    await expect(notifications(page)).toContainText(/Rappel envoyé à \d+ étudiant/);
    await expect(detail).toContainText('Rappel envoyé le');
    await expect(detail.getByRole('button', { name: 'Renvoyer le rappel' })).toBeVisible();
  });
});
