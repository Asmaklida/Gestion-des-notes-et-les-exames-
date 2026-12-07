import { expect, test } from '@playwright/test';
import { connecterRole, notifications, seConnecter } from './outils';

test.describe('Administrateur', () => {
  test.beforeEach(async ({ page }) => {
    await connecterRole(page, 'administrateur');
  });

  test('cycle complet d’une filière : création, doublon refusé, modification, suppression', async ({ page }) => {
    await page.getByRole('link', { name: 'Filières' }).click();
    await expect(page).toHaveURL(/\/admin\/filieres$/);

    // Création
    await page.getByRole('button', { name: 'Nouvelle filière' }).click();
    const fenetre = page.getByRole('dialog', { name: 'Nouveau filière' });
    await fenetre.getByLabel('Nom').fill('Intelligence artificielle');
    await fenetre.getByLabel('Code').fill('IA');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(notifications(page)).toContainText('Enregistrement créé.');
    const ligne = page.getByRole('row').filter({ hasText: 'Intelligence artificielle' });
    await expect(ligne).toBeVisible();

    // Un code déjà utilisé est refusé, avec le message sous le champ.
    await page.getByRole('button', { name: 'Nouvelle filière' }).click();
    await fenetre.getByLabel('Nom').fill('Doublon');
    await fenetre.getByLabel('Code').fill('DD');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(fenetre.getByText('La valeur de code est déjà utilisée.')).toBeVisible();
    await fenetre.getByRole('button', { name: 'Annuler' }).click();

    // Modification
    await ligne.getByRole('button', { name: 'Modifier' }).click();
    const edition = page.getByRole('dialog', { name: 'Modifier filière' });
    await edition.getByLabel('Nom').fill('Intelligence artificielle appliquée');
    await edition.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(notifications(page)).toContainText('Modification enregistrée.');
    const ligneModifiee = page.getByRole('row').filter({ hasText: 'Intelligence artificielle appliquée' });
    await expect(ligneModifiee).toBeVisible();

    // Suppression avec confirmation
    await ligneModifiee.getByRole('button', { name: 'Supprimer' }).click();
    await page.getByRole('dialog', { name: 'Confirmer la suppression' }).getByRole('button', { name: 'Supprimer' }).click();
    await expect(notifications(page)).toContainText('Enregistrement supprimé.');
    await expect(page.getByRole('row').filter({ hasText: 'Intelligence artificielle' })).toHaveCount(0);
  });

  test('un compte étudiant exige un mot de passe solide, puis permet de se connecter', async ({ page }) => {
    await page.getByRole('link', { name: 'Étudiants' }).click();
    await page.getByRole('button', { name: 'Nouvel étudiant' }).click();
    const fenetre = page.getByRole('dialog', { name: 'Nouveau étudiant' });

    // Plus de mot de passe par défaut : le champ est obligatoire à la création.
    const motDePasse = fenetre.getByLabel('Mot de passe');
    await expect(motDePasse).toHaveAttribute('required', '');
    await expect(fenetre.getByText(/Demo@1234/)).toHaveCount(0);

    await fenetre.getByLabel('Nom', { exact: true }).fill('Testeur');
    await fenetre.getByLabel('Prénom').fill('Nadia');
    await fenetre.getByLabel('E-mail').fill('nadia.testeur@example.com');
    await fenetre.getByLabel('Matricule').fill('E2E-0001');

    // Mot de passe sans chiffre : refusé par l'API, message affiché sous le champ.
    await motDePasse.fill('motdepasse');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(fenetre.getByText('Le mot de passe doit contenir au moins un chiffre.')).toBeVisible();

    await motDePasse.fill('Bienvenue2026');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(notifications(page)).toContainText('Enregistrement créé.');

    // En modification, le mot de passe redevient facultatif.
    await page.getByRole('searchbox').fill('E2E-0001');
    const ligne = page.getByRole('row').filter({ hasText: 'E2E-0001' });
    await ligne.getByRole('button', { name: 'Modifier' }).click();
    await expect(page.getByRole('dialog', { name: 'Modifier étudiant' }).getByLabel('Mot de passe')).not.toHaveAttribute('required', '');
    await page.getByRole('dialog', { name: 'Modifier étudiant' }).getByRole('button', { name: 'Annuler' }).click();

    // Le nouveau compte fonctionne avec le mot de passe choisi.
    await page.evaluate(() => localStorage.clear());
    await seConnecter(page, 'nadia.testeur@example.com', 'Bienvenue2026');
    await expect(page).toHaveURL(/\/etudiant\/dashboard$/);
  });

  test('profil administrateur : pas de téléphone fantôme, mot de passe solide exigé', async ({ page }) => {
    await page.goto('/profil');
    await expect(page.getByLabel('Nom', { exact: true })).toHaveValue('Admin');
    // Un administrateur n'a pas de fiche où stocker un téléphone : le champ
    // n'est plus proposé (il était auparavant ignoré sans prévenir).
    await expect(page.getByLabel('Téléphone')).toHaveCount(0);

    await page.getByLabel('Nouveau mot de passe').fill('aaaaaaaa');
    await page.getByLabel('Confirmation').fill('aaaaaaaa');
    await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
    await expect(page.getByRole('main').getByText('Le mot de passe doit contenir au moins un chiffre.')).toBeVisible();
  });
});
