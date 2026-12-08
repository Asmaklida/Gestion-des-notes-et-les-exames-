import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import { JOURNAL_COURRIELS } from '../playwright.config';
import { notifications, seConnecter } from './outils';

// Compte réservé à ce scénario : son mot de passe change pendant le test.
const EMAIL = 'etudiant3@example.com';

/** Dernier lien de réinitialisation « envoyé » à EMAIL (l'API écrit ses e-mails dans un journal). */
async function dernierLien() {
  let lien;
  await expect.poll(() => {
    const contenu = fs.existsSync(JOURNAL_COURRIELS) ? fs.readFileSync(JOURNAL_COURRIELS, 'utf8') : '';
    const liens = [...contenu.matchAll(/https?:\/\/[^\s"<\]]+\/reinitialiser-mot-de-passe\?token=[A-Za-z0-9]+&(?:amp;)?email=[^\s"<\]&]+/g)]
      .map(([url]) => url.replace('&amp;', '&'))
      .filter((url) => new URL(url).searchParams.get('email') === EMAIL);
    lien = liens.at(-1);
    return Boolean(lien);
  }, { message: `un e-mail de réinitialisation pour ${EMAIL}` }).toBe(true);
  return lien;
}

test.describe('Mot de passe oublié', () => {
  test('demande par e-mail, nouveau mot de passe, lien à usage unique', async ({ page }) => {
    // 1. Demande depuis la page de connexion.
    await page.goto('/connexion');
    await page.getByRole('link', { name: 'Mot de passe oublié ?' }).click();
    await expect(page).toHaveURL(/\/mot-de-passe-oublie$/);
    // La page de connexion a aussi un champ « Adresse e-mail » et reste affichée
    // un instant après le changement d'URL : attendre la nouvelle page.
    await expect(page.getByRole('heading', { name: 'Mot de passe oublié' })).toBeVisible();
    await page.getByLabel('Adresse e-mail').fill(EMAIL);
    await page.getByRole('button', { name: 'Recevoir le lien' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Si un compte actif correspond' })).toBeVisible();

    // 2. Le lien reçu ouvre la page de choix du mot de passe.
    const lien = await dernierLien();
    await page.goto(lien);
    await expect(page.getByText(`Compte : ${EMAIL}`)).toBeVisible();

    // Un mot de passe trop faible est refusé sous le champ.
    await page.getByLabel('Nouveau mot de passe').fill('sanschiffre');
    await page.getByLabel('Confirmation').fill('sanschiffre');
    await page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click();
    await expect(page.locator('#password-error')).toHaveText('Le mot de passe doit contenir au moins un chiffre.');

    await page.getByLabel('Nouveau mot de passe').fill('Retrouve2027');
    await page.getByLabel('Confirmation').fill('Retrouve2027');
    await page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click();
    await expect(page).toHaveURL(/\/connexion$/);
    await expect(notifications(page)).toContainText('Votre mot de passe a été modifié.');

    // 3. L'ancien mot de passe ne marche plus, le nouveau oui.
    await seConnecter(page, EMAIL);
    await expect(page.locator('#email-error')).toHaveText('Les identifiants fournis sont incorrects.');
    await seConnecter(page, EMAIL, 'Retrouve2027');
    await expect(page).toHaveURL(/\/etudiant\/dashboard$/);

    // 4. Le même lien ne sert pas deux fois.
    // Attendre la fin du chargement du tableau de bord : une requête encore en
    // cours après l'effacement du jeton répondrait 401 et renverrait vers la
    // connexion, en interrompant l'ouverture du lien.
    await expect(page.getByRole('heading', { name: 'Mon tableau de bord' })).toBeVisible();
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => localStorage.clear());
    await page.goto(lien);
    await page.getByLabel('Nouveau mot de passe').fill('Encore2028x');
    await page.getByLabel('Confirmation').fill('Encore2028x');
    await page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click();
    await expect(page.getByRole('alert')).toContainText('Ce lien de réinitialisation est invalide ou a expiré.');
  });

  test('une adresse inconnue reçoit la même réponse, sans e-mail', async ({ page }) => {
    await page.goto('/mot-de-passe-oublie');
    await page.getByLabel('Adresse e-mail').fill('inconnu@example.com');
    await page.getByRole('button', { name: 'Recevoir le lien' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Si un compte actif correspond' })).toBeVisible();
    const contenu = fs.existsSync(JOURNAL_COURRIELS) ? fs.readFileSync(JOURNAL_COURRIELS, 'utf8') : '';
    expect(contenu).not.toContain('inconnu%40example.com');
  });

  test('un lien incomplet est signalé', async ({ page }) => {
    await page.goto('/reinitialiser-mot-de-passe');
    await expect(page.getByRole('heading', { name: 'Lien incomplet' })).toBeVisible();
    await expect(page.getByRole('link', { name: /Nouvelle demande/ })).toHaveAttribute('href', '/mot-de-passe-oublie');
  });
});
