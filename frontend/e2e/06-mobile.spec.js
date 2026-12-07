import { expect, test } from '@playwright/test';
import { connecterRole } from './outils';

/** Vérifie qu'aucun élément ne dépasse horizontalement de l'écran. */
async function sansDefilementHorizontal(page) {
  const { large, ecran } = await page.evaluate(() => ({
    large: document.documentElement.scrollWidth,
    ecran: document.documentElement.clientWidth,
  }));
  expect(large, `contenu de ${large}px pour un écran de ${ecran}px`).toBeLessThanOrEqual(ecran);
}

test.describe('Affichage mobile (390 × 844)', () => {
  test.use({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });

  test('accueil et connexion tiennent dans la largeur de l’écran', async ({ page }) => {
    await page.goto('/');
    await sansDefilementHorizontal(page);
    await page.goto('/connexion');
    await sansDefilementHorizontal(page);
  });

  test('le menu mobile s’ouvre, navigue et se referme', async ({ page }) => {
    await connecterRole(page, 'etudiant');
    await sansDefilementHorizontal(page);

    const navigation = page.getByRole('navigation', { name: 'Navigation principale' });
    await expect(navigation).toBeHidden();
    await page.getByRole('button', { name: 'Ouvrir le menu' }).click();
    await navigation.getByRole('link', { name: 'Mes résultats' }).click();

    await expect(page).toHaveURL(/\/etudiant\/resultats$/);
    await expect(navigation).toBeHidden();
    await sansDefilementHorizontal(page);
  });
});
