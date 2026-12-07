import { expect, test } from '@playwright/test';
import { choisirOption, connecterRole, notifications } from './outils';

test.describe('Jury : délibération', () => {
  test('préparer, modifier avec justification, valider, et publication bloquée tant que tout n’est pas validé', async ({ page }) => {
    await connecterRole(page, 'jury');

    // 1. Préparation de la session « Gestion des Entreprises » (encore en brouillon).
    await page.getByRole('link', { name: 'Préparation' }).click();
    await choisirOption(page.getByLabel('Session à préparer'), /Gestion des Entreprises/);
    await page.getByRole('button', { name: 'Préparer / recalculer' }).click();
    await expect(notifications(page)).toContainText(/\S/);
    await expect(page.getByRole('row').nth(1)).toBeVisible();
    // Les étudiants sans toutes leurs notes sont signalés comme incomplets.
    await expect(page.getByText('Résultats incomplets').locator('..')).not.toContainText(/^0$/);

    // 2. Validation des décisions.
    await page.getByRole('link', { name: 'Validation des décisions' }).click();
    await expect(page).toHaveURL(/\/jury\/validation$/);
    // Libellé exact : « Session » ne doit pas désigner « Session à préparer »
    // de la page précédente, encore affichée pendant la transition.
    await choisirOption(page.getByRole('combobox', { name: 'Session', exact: true }), /Gestion des Entreprises/);
    const lignes = page.getByRole('row').filter({ has: page.getByRole('button', { name: 'Modifier la décision' }) });
    await expect(lignes.first()).toBeVisible();

    // Changer la décision proposée exige une justification.
    const ligne = lignes.first();
    const etudiant = (await ligne.locator('td').nth(1).textContent()).trim();
    await ligne.getByRole('button', { name: 'Modifier la décision' }).click();
    const fenetre = page.getByRole('dialog', { name: `Décision — ${etudiant}` });
    const decision = fenetre.getByLabel('Décision finale');
    const proposee = await decision.inputValue();
    await decision.selectOption(proposee === 'admis' ? 'rattrapage' : 'admis');
    const justification = fenetre.getByLabel(/Justification/);
    await expect(justification).toHaveAttribute('required', '');
    await justification.fill('Progression remarquable constatée par le jury.');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(notifications(page)).toContainText('Décision mise à jour.');
    await expect(page.getByRole('row').filter({ hasText: etudiant })).toContainText('Progression remarquable constatée par le jury.');

    // Validation en lot (les résultats incomplets sont ignorés).
    await page.getByRole('button', { name: 'Valider tout' }).click();
    await page.getByRole('dialog', { name: 'Valider toutes les décisions' }).getByRole('button', { name: 'Tout valider' }).click();
    await expect(notifications(page)).toContainText(/\S/);
    await expect(page.getByRole('row').filter({ hasText: etudiant })).toContainText(/Valid/);

    // 3. Publication refusée sur la session « Infrastructure Digitale », où des
    //    décisions ne sont pas encore validées (la session GE, elle, l'est désormais).
    await page.getByRole('link', { name: 'Publication' }).click();
    const carteGE = page.locator('div')
      .filter({ has: page.getByRole('heading', { name: /Gestion des Entreprises/ }) })
      .filter({ has: page.getByRole('button', { name: 'Publier' }) }).last();
    await expect(carteGE).toContainText('Validé');
    const carte = page.locator('div')
      .filter({ has: page.getByRole('heading', { name: /Infrastructure Digitale/ }) })
      .filter({ has: page.getByRole('button', { name: 'Publier' }) }).last();
    await carte.getByRole('button', { name: 'Publier' }).click();
    await page.getByRole('dialog', { name: 'Publier les résultats' }).getByRole('button', { name: 'Publier' }).click();
    await expect(notifications(page)).toContainText('ne sont pas encore validées. La publication est impossible.');
  });

  test('une session publiée n’est plus proposée à la préparation', async ({ page }) => {
    await connecterRole(page, 'jury');
    await page.getByRole('link', { name: 'Préparation' }).click();
    const options = await page.getByLabel('Session à préparer').locator('option').allTextContents();
    expect(options.some((o) => /Développement Digital/.test(o))).toBe(false);
  });
});
