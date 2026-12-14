import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { COMPTES, MOT_DE_PASSE_DEMO, connecterRole } from './outils';

/**
 * Contrôle automatique d'accessibilité (axe-core, règles WCAG 2.1 A et AA)
 * des pages publiques. Il ne remplace pas un essai au clavier et au lecteur
 * d'écran, mais détecte contrastes, libellés, titres et rôles manquants.
 */
const PAGES = [
  ['accueil', '/'],
  ['connexion', '/connexion'],
  ['mot de passe oublié', '/mot-de-passe-oublie'],
  ['nouveau mot de passe', '/reinitialiser-mot-de-passe?token=abc&email=etudiant%40example.com'],
];

async function analyser(page) {
  // Contrastes mesurés sur l'état final : pas pendant l'apparition en fondu
  // (180 ms) des pages, où le texte est encore à moitié transparent.
  // Les animations en boucle (décor de l’accueil) ne se terminent jamais : on attend seulement les autres.
  // Seules les animations décoratives de l’accueil (« landing-… ») tournent en boucle sans fin ;
  // les squelettes de chargement aussi bouclent, mais eux doivent disparaître avant l’analyse.
  await page.waitForFunction(() => document.getAnimations().every((x) => x.playState !== 'running' || x.animationName?.startsWith('landing-')));
  // Puis une seconde passe : des cartes peuvent apparaître en fondu juste après l’arrivée des données.
  await page.waitForTimeout(300);
  await page.waitForFunction(() => document.getAnimations().every((x) => x.playState !== 'running' || x.animationName?.startsWith('landing-')));
  const { violations } = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze();
  // Message lisible en cas d'échec : règle, impact, éléments concernés.
  return violations.map((v) => `${v.id} (${v.impact}) : ${v.help}\n${v.nodes.map((n) => `    ${n.target.join(' ')} — ${n.failureSummary?.split('\n')[1]?.trim() ?? ''}`).join('\n')}`);
}

for (const largeur of [1280, 390]) {
  test.describe(`Accessibilité (${largeur === 1280 ? 'bureau' : 'mobile'})`, () => {
    test.use({ viewport: { width: largeur, height: largeur === 1280 ? 800 : 844 } });

    for (const [nom, chemin] of PAGES) {
      test(`${nom} : aucune violation WCAG A/AA`, async ({ page }) => {
        await page.goto(chemin);
        await page.waitForLoadState('networkidle');
        expect(await analyser(page)).toEqual([]);
      });
    }

    test('connexion avec erreurs affichées : aucune violation', async ({ page }) => {
      await page.goto('/connexion');
      await page.getByLabel('Adresse e-mail').fill('admin@example.com');
      await page.getByLabel('Mot de passe', { exact: true }).fill('mauvais');
      await page.getByRole('button', { name: 'Se connecter' }).click();
      await expect(page.locator('#email-error')).toBeVisible();
      expect(await analyser(page)).toEqual([]);
    });
  });
}

test.describe('Accessibilité : navigation', () => {
  test('chaque page a son propre titre d’onglet', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveTitle('ExamNote — Gestion des examens et des notes');
    await page.goto('/connexion');
    await expect(page).toHaveTitle('Connexion — ExamNote');
    await page.goto('/mot-de-passe-oublie');
    await expect(page).toHaveTitle('Mot de passe oublié — ExamNote');

    await connecterRole(page, 'administrateur');
    await expect(page).toHaveTitle('Tableau de bord — ExamNote');
    await page.getByRole('link', { name: 'Filières' }).click();
    await expect(page).toHaveTitle('Filières — ExamNote');
  });

  test('connexion entièrement au clavier, avec un focus toujours visible', async ({ page }) => {
    await page.goto('/connexion');
    const focusVisible = () => page.evaluate(() => {
      const s = getComputedStyle(document.activeElement);
      return (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || s.boxShadow !== 'none';
    });
    const ordre = [];
    for (let i = 0; i < 7; i += 1) {
      await page.keyboard.press('Tab');
      expect(await focusVisible()).toBe(true);
      ordre.push(await page.evaluate(() => document.activeElement.getAttribute('aria-label')
        || document.activeElement.labels?.[0]?.textContent || document.activeElement.textContent.trim()));
    }
    // Ordre logique : champs, bouton d'affichage, lien d'oubli, puis bouton de connexion.
    expect(ordre.slice(-5)).toEqual(['Adresse e-mail', 'Mot de passe', 'Afficher le mot de passe', 'Mot de passe oublié ?', 'Se connecter']);

    await page.getByLabel('Adresse e-mail').focus();
    await page.keyboard.type(COMPTES.etudiant.email);
    await page.keyboard.press('Tab');
    await page.keyboard.type(MOT_DE_PASSE_DEMO);
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/etudiant\/dashboard$/);
  });
});

test.describe('Accessibilité : espaces connectés', () => {
  const ESPACES = {
    administrateur: ['/admin/dashboard', '/admin/etudiants', '/admin/examens', '/admin/resultats', '/admin/journal', '/admin/agenda?mois=2027-01', '/admin/analyses'],
    enseignant: ['/enseignant/dashboard', '/enseignant/saisie-notes', '/enseignant/statistiques', '/enseignant/reclamations'],
    jury: ['/jury/dashboard', '/jury/validation', '/jury/publication', '/jury/analyses'],
    etudiant: ['/etudiant/dashboard', '/etudiant/notes', '/etudiant/releve', '/etudiant/reclamations', '/etudiant/agenda?mois=2027-01', '/profil'],
  };
  for (const [role, chemins] of Object.entries(ESPACES)) {
    test(`${role} : pages principales sans violation WCAG A/AA`, async ({ page }) => {
      test.setTimeout(90_000); // jusqu’à 8 pages, chacune analysée par axe
      await connecterRole(page, role);
      const resultats = {};
      for (const chemin of chemins) {
        await page.goto(chemin);
        await page.waitForLoadState('networkidle');
        const violations = await analyser(page);
        if (violations.length) resultats[chemin] = violations;
      }
      expect(resultats).toEqual({});
    });
  }
});

test.describe('Accessibilité : fenêtres et boutons de liste', () => {
  test('une fenêtre prend le focus, le garde, se ferme par Échap et le rend', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    await page.getByRole('link', { name: 'Filières' }).click();

    // Les boutons d'une ligne disent sur quoi ils agissent.
    const modifier = page.getByRole('button', { name: 'Modifier Développement Digital', exact: true });
    await expect(modifier).toBeVisible();
    await expect(page.getByRole('button', { name: 'Supprimer Développement Digital', exact: true })).toBeVisible();

    // Ouverture au clavier : le focus entre dans le premier champ.
    const nouvelle = page.getByRole('button', { name: 'Nouvelle filière' });
    await nouvelle.focus();
    await page.keyboard.press('Enter');
    const fenetre = page.getByRole('dialog', { name: 'Nouvelle filière' });
    await expect(fenetre.getByLabel('Nom')).toBeFocused();

    // Tab ne sort jamais de la fenêtre.
    for (let i = 0; i < 8; i++) {
      await page.keyboard.press('Tab');
      expect(await fenetre.evaluate((el) => el.contains(document.activeElement))).toBe(true);
    }
    await page.keyboard.press('Shift+Tab');
    expect(await fenetre.evaluate((el) => el.contains(document.activeElement))).toBe(true);

    // Échap ferme, et le focus revient au bouton qui l'avait ouverte.
    await page.keyboard.press('Escape');
    await expect(fenetre).toBeHidden();
    await expect(nouvelle).toBeFocused();

    // Confirmation de suppression : le focus va sur « Annuler », le choix sans risque.
    const supprimer = page.getByRole('button', { name: 'Supprimer Développement Digital', exact: true });
    await supprimer.focus();
    await page.keyboard.press('Enter');
    const confirmation = page.getByRole('dialog', { name: 'Confirmer la suppression' });
    await expect(confirmation.getByRole('button', { name: 'Annuler' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(confirmation).toBeHidden();
    await expect(supprimer).toBeFocused();
  });
});

test.describe('Accessibilité : ce qu’entend un lecteur d’écran', () => {
  test('erreurs de formulaire : le focus va sur le champ fautif, qui porte son message', async ({ page }) => {
    await page.goto('/connexion');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    const email = page.getByLabel('Adresse e-mail');
    await expect(email).toBeFocused();
    await expect(email).toHaveAttribute('aria-invalid', 'true');

    await email.fill('admin@example.com');
    await page.getByLabel('Mot de passe', { exact: true }).fill('mauvais-mot-de-passe');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(email).toBeFocused();
    await expect(email).toHaveAccessibleDescription(/identifiants/i);

    // Mot de passe oublié : même chose, puis la confirmation reçoit le focus.
    await page.goto('/mot-de-passe-oublie');
    await page.getByRole('button', { name: 'Recevoir le lien' }).click();
    await expect(page.getByLabel('Adresse e-mail')).toBeFocused();
    await page.getByLabel('Adresse e-mail').fill('personne@example.com');
    await page.getByRole('button', { name: 'Recevoir le lien' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Si un compte actif correspond' })).toBeFocused();
  });

  test('changements de page et de liste annoncés, un seul titre de niveau 1', async ({ page }) => {
    await connecterRole(page, 'administrateur');
    // Après la connexion, le focus est sur le titre de la page d'arrivée.
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    await expect(page.getByRole('heading', { level: 1, name: 'Tableau de bord' })).toBeFocused();

    // Navigation au clavier depuis le menu : le titre de la nouvelle page reçoit le focus.
    await page.getByRole('link', { name: 'Étudiants' }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { level: 1, name: 'Étudiants' })).toBeFocused();

    // Résultat d'une recherche et changement de page : annoncés (régions live).
    await page.getByRole('searchbox').fill('Zerhouni');
    await expect(page.getByRole('status').filter({ hasText: /^2 enregistrement\(s\)$/ })).toBeAttached();
    await page.getByRole('searchbox').fill('');
    const pagination = page.locator('[aria-live="polite"]').filter({ hasText: /page \d+ sur \d+/ });
    await expect(pagination).toContainText('page 1 sur');
    await page.getByRole('button', { name: 'Page suivante' }).click();
    await expect(pagination).toContainText('page 2 sur');
  });
});
