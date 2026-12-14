import { expect, test } from '@playwright/test';
import { COMPTES, connecterRole, seConnecter } from './outils';

test.describe('Authentification et accès', () => {
  for (const [role, compte] of Object.entries(COMPTES)) {
    test(`${role} : connexion puis arrivée sur son tableau de bord`, async ({ page }) => {
      await seConnecter(page, compte.email);
      await expect(page).toHaveURL(new RegExp(`${compte.accueil}$`));
      await expect(page.getByRole('navigation', { name: 'Navigation principale' })).toBeVisible();
      await expect(page.getByText(compte.email)).toBeVisible();
    });
  }

  test('l’année universitaire affichée vient de la base, même après rechargement', async ({ page }) => {
    await connecterRole(page, 'enseignant');
    // Barre latérale et pied de page : année active du seeder, plus de valeur figée.
    await expect(page.getByText('Année universitaire 2026-2027', { exact: true })).toBeVisible();
    await expect(page.getByRole('contentinfo')).toContainText('ExamNote · EST Agadir · Année universitaire 2026-2027');
    await page.reload(); // chemin /me
    await expect(page.getByText('Année universitaire 2026-2027', { exact: true })).toBeVisible();
  });

  test('les comptes de démonstration remplissent le formulaire en un clic', async ({ page }) => {
    await page.goto('/connexion');
    await page.getByRole('button', { name: 'Remplir avec le compte Jury' }).click();
    await expect(page.getByLabel('Adresse e-mail')).toHaveValue(COMPTES.jury.email);
    await expect(page.getByLabel('Mot de passe', { exact: true })).toHaveValue('Demo@1234');
    await expect(page.getByRole('button', { name: 'Remplir avec le compte Jury' })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(new RegExp(`${COMPTES.jury.accueil}$`));
  });

  test('un mauvais mot de passe est refusé avec un message clair', async ({ page }) => {
    await seConnecter(page, COMPTES.administrateur.email, 'mauvais-mot-de-passe');
    await expect(page.locator('#email-error')).toHaveText('Les identifiants fournis sont incorrects.');
    await expect(page).toHaveURL(/\/connexion$/);
  });

  test('une session expirée ou fermée renvoie à la connexion avec une explication', async ({ page }) => {
    await connecterRole(page, 'enseignant');
    // Jeton refusé par l'API, comme après 8 h ou un changement de mot de passe ailleurs.
    await page.evaluate(() => localStorage.setItem('examflow_token', '999|jeton-expire'));
    await page.reload();
    await expect(page).toHaveURL(/\/connexion$/);
    const message = page.getByRole('status').filter({ hasText: 'Votre session a expiré' });
    await expect(message).toBeVisible();

    // Le message disparaît une fois reconnecté.
    await connecterRole(page, 'enseignant');
    await page.goto('/connexion');
    await expect(message).toHaveCount(0);
  });

  test('une page protégée renvoie vers la connexion sans session', async ({ page }) => {
    await page.goto('/admin/etudiants');
    await expect(page).toHaveURL(/\/connexion$/);
  });

  test('un étudiant ne peut pas ouvrir une page administrateur', async ({ page }) => {
    await connecterRole(page, 'etudiant');
    await page.goto('/admin/etudiants');
    await expect(page).toHaveURL(/\/403$/);
    await expect(page.getByRole('heading', { name: 'Accès refusé' })).toBeVisible();
  });

  test('la déconnexion ferme réellement la session', async ({ page }) => {
    await connecterRole(page, 'jury');
    await page.getByRole('button').filter({ hasText: COMPTES.jury.email }).click();
    await page.getByRole('menuitem', { name: 'Se déconnecter' }).click();
    await expect(page).toHaveURL(/\/connexion$/);

    await page.goto('/jury/dashboard');
    await expect(page).toHaveURL(/\/connexion$/);
  });
});
