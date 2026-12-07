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
    administrateur: ['/admin/dashboard', '/admin/etudiants', '/admin/examens', '/admin/resultats'],
    enseignant: ['/enseignant/dashboard', '/enseignant/saisie-notes', '/enseignant/statistiques'],
    jury: ['/jury/dashboard', '/jury/validation', '/jury/publication'],
    etudiant: ['/etudiant/dashboard', '/etudiant/notes', '/etudiant/releve', '/profil'],
  };
  for (const [role, chemins] of Object.entries(ESPACES)) {
    test(`${role} : pages principales sans violation WCAG A/AA`, async ({ page }) => {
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
