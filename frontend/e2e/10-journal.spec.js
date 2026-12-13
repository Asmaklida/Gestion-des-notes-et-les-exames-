import { expect, test } from '@playwright/test';
import { connecterRole } from './outils';

/*
 * Journal d'activité (administrateur) : lecture seule. Le jeu de démonstration
 * le remplit avec les saisies des enseignants et les publications du jury.
 */
test.describe('Journal d’activité', () => {
  test('l’administrateur consulte, filtre et recherche dans le journal', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.getByRole('link', { name: 'Journal d’activité', exact: true }).click();
    await expect(page).toHaveURL(/\/admin\/journal$/);
    await expect(page.getByRole('heading', { name: 'Journal d’activité' })).toBeVisible();

    const entrees = page.getByRole('list', { name: 'Entrées du journal' }).getByRole('listitem');
    await expect(entrees.first()).toBeVisible();
    await expect(entrees.filter({ hasText: 'Notes validées' }).first()).toContainText('Par Karim Benali (Enseignant)');

    await page.getByLabel('Catégorie').selectOption('deliberations');
    // Les tests précédents (jury) ajoutent des décisions plus récentes : on cherche dans toute la liste.
    await expect(entrees.filter({ hasText: 'Résultats publiés' }).first()).toBeVisible();
    await expect(entrees.filter({ hasText: 'Notes validées' })).toHaveCount(0);

    await page.getByLabel('Catégorie').selectOption('');
    await page.getByRole('searchbox').fill('Comptabilité');
    await expect(entrees.first()).toContainText('Comptabilité générale');
    for (const texte of await entrees.allInnerTexts()) {
      expect(texte).toContain('Comptabilité');
    }
  });

  test('le journal est réservé à l’administrateur', async ({ page }) => {
    await connecterRole(page, 'enseignant');
    await expect(page.getByRole('link', { name: 'Journal d’activité' })).toHaveCount(0);
    await page.goto('/admin/journal');
    await expect(page).toHaveURL(/\/403$/);
  });
});
