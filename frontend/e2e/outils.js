import { expect } from '@playwright/test';

/** Comptes de démonstration créés par le seeder (mot de passe commun). */
export const COMPTES = {
  administrateur: { email: 'admin@example.com', accueil: '/admin/dashboard' },
  enseignant: { email: 'enseignant@example.com', accueil: '/enseignant/dashboard' },
  jury: { email: 'jury@example.com', accueil: '/jury/dashboard' },
  etudiant: { email: 'etudiant@example.com', accueil: '/etudiant/dashboard' },
};
export const MOT_DE_PASSE_DEMO = 'Demo@1234';

/** Connexion par le vrai formulaire, puis attente du tableau de bord. */
export async function seConnecter(page, email, motDePasse = MOT_DE_PASSE_DEMO) {
  await page.goto('/connexion');
  await page.getByLabel('Adresse e-mail').fill(email);
  await page.getByLabel('Mot de passe', { exact: true }).fill(motDePasse);
  await page.getByRole('button', { name: 'Se connecter' }).click();
}

export async function connecterRole(page, role) {
  const compte = COMPTES[role];
  await seConnecter(page, compte.email);
  await expect(page).toHaveURL(new RegExp(`${compte.accueil}$`));
}

/** Zone des notifications (toasts), annoncée aux lecteurs d'écran (aria-live). */
export const notifications = (page) => page.locator('div[role="status"][aria-live="polite"]');

/**
 * Choisit dans un <select> la première option dont le libellé correspond,
 * en attendant que la liste (chargée depuis l'API) soit remplie.
 */
export async function choisirOption(select, motif) {
  let choisi;
  // Lecture et sélection ensemble, réessayées : si la liste est re-rendue
  // entre les deux (libellés modifiés), on relit au lieu d'attendre en vain.
  await expect(async () => {
    const libelles = await select.locator('option').allTextContents();
    const libelle = libelles.find((texte) => motif.test(texte));
    expect(libelle, `une option correspondant à ${motif}`).toBeDefined();
    await select.selectOption({ label: libelle }, { timeout: 2_000 });
    await expect(select).not.toHaveValue('', { timeout: 1_000 });
    choisi = libelle;
  }).toPass({ timeout: 15_000 });
  return choisi;
}
