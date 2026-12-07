import { expect, test } from '@playwright/test';
import { choisirOption, connecterRole, notifications } from './outils';

/*
 * Pages d'administration non couvertes par 02-administrateur : listes
 * (pagination, recherche, filtres) et cycle création / modification /
 * suppression de chaque référentiel. Chaque test remet la base comme il l'a
 * trouvée, pour ne pas fausser les suivants.
 */

const lignesDonnees = (page) => page.getByRole('row').filter({ has: page.getByRole('button', { name: 'Modifier' }) });

async function ouvrirMenu(page, libelle, url) {
  await page.getByRole('link', { name: libelle, exact: true }).click();
  await expect(page).toHaveURL(url);
}

async function creer(page, bouton, remplir) {
  await page.getByRole('button', { name: bouton }).click();
  const fenetre = page.getByRole('dialog', { name: bouton });
  await remplir(fenetre);
  await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
  await expect(notifications(page)).toContainText('Enregistrement créé.');
  await expect(fenetre).toBeHidden();
}

async function modifier(page, ligne, titre, remplir) {
  await ligne.getByRole('button', { name: 'Modifier' }).click();
  const fenetre = page.getByRole('dialog', { name: titre });
  await remplir(fenetre);
  await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
  await expect(notifications(page)).toContainText('Modification enregistrée.');
  await expect(fenetre).toBeHidden();
}

async function supprimer(page, ligne) {
  await ligne.getByRole('button', { name: 'Supprimer' }).click();
  await page.getByRole('dialog', { name: 'Confirmer la suppression' }).getByRole('button', { name: 'Supprimer' }).click();
  await expect(notifications(page)).toContainText('Enregistrement supprimé.');
  await expect(ligne).toHaveCount(0);
}

test.describe('Administration : listes et référentiels', () => {
  test.beforeEach(async ({ page }) => {
    await connecterRole(page, 'administrateur');
  });

  test('étudiants : pagination, recherche et filtre de statut', async ({ page }) => {
    await ouvrirMenu(page, 'Étudiants', /\/admin\/etudiants$/);

    // 40 étudiants de démonstration (et plus), 15 par page.
    const resume = page.getByText(/résultat\(s\) — page \d+ sur \d+/);
    await expect(resume).toContainText('page 1 sur 3');
    await expect(lignesDonnees(page)).toHaveCount(15);
    await expect(page.getByRole('button', { name: 'Page précédente' })).toBeDisabled();
    const premier = (await lignesDonnees(page).first().locator('td').first().textContent()).trim();
    expect(premier).toMatch(/^[A-Z0-9-]+$/);

    await page.getByRole('button', { name: 'Page suivante' }).click();
    await expect(resume).toContainText('page 2 sur 3');
    await expect(page.getByRole('row').filter({ hasText: premier })).toHaveCount(0);
    await page.getByRole('button', { name: '3', exact: true }).click();
    await expect(resume).toContainText('page 3 sur 3');
    await expect(page.getByRole('button', { name: 'Page suivante' })).toBeDisabled();

    // La recherche revient en page 1 et ne garde que les correspondances.
    await page.getByRole('searchbox', { name: 'Matricule, nom, e-mail…' }).fill('Zerhouni');
    await expect(lignesDonnees(page)).toHaveCount(2);
    await expect(lignesDonnees(page).filter({ hasNotText: 'Zerhouni' })).toHaveCount(0);
    await expect(resume).toBeHidden();

    await page.getByRole('searchbox').fill('aucun-etudiant-de-ce-nom');
    await expect(page.getByText('Aucun enregistrement. Utilisez le bouton « Nouveau » pour en créer un.')).toBeVisible();

    // Filtre de statut : les comptes actifs, affichés en français.
    await page.getByRole('searchbox').fill('');
    await page.getByRole('combobox', { name: 'Statut' }).selectOption({ label: 'Actifs' });
    await expect(lignesDonnees(page).first()).toBeVisible();
    await expect(lignesDonnees(page).filter({ hasNotText: 'Actif' })).toHaveCount(0);
  });

  test('utilisateurs : filtre par rôle, désactivation puis réactivation d’un compte', async ({ page }) => {
    await ouvrirMenu(page, 'Utilisateurs', /\/admin\/utilisateurs$/);
    const filtreRole = page.getByRole('combobox', { name: 'Tous les rôles' });
    await filtreRole.selectOption({ label: 'Jury' });
    await expect(lignesDonnees(page)).toHaveCount(3);
    await expect(lignesDonnees(page).filter({ hasNotText: 'Jury' })).toHaveCount(0);

    await creer(page, 'Nouvel utilisateur', async (fenetre) => {
      await fenetre.getByLabel('Nom', { exact: true }).fill('Lahlou');
      await fenetre.getByLabel('Prénom').fill('Rim');
      await fenetre.getByLabel('E-mail').fill('rim.lahlou@example.com');
      await fenetre.getByLabel('Mot de passe').fill('Jury2026ok');
      await fenetre.getByLabel('Rôle').selectOption('jury');
      await fenetre.getByLabel('Compte actif').check();
    });
    await expect(lignesDonnees(page)).toHaveCount(4);
    const ligne = page.getByRole('row').filter({ hasText: 'rim.lahlou@example.com' });
    await expect(ligne).toContainText('Actif');

    await ligne.getByRole('button', { name: 'Désactiver' }).click();
    await expect(notifications(page)).toContainText('Statut du compte mis à jour.');
    await expect(ligne).toContainText('Inactif');

    // Le filtre « Inactifs » ne montre que les comptes désactivés.
    await page.getByRole('combobox', { name: 'Statut' }).selectOption({ label: 'Inactifs' });
    await expect(lignesDonnees(page)).toHaveCount(1);
    await expect(ligne).toBeVisible();
    await ligne.getByRole('button', { name: 'Activer' }).click();
    await expect(notifications(page)).toContainText('Statut du compte mis à jour.');
    await expect(ligne).toHaveCount(0);

    // Le nouveau membre apparaît aussi dans la page des jurys, où on le supprime.
    await ouvrirMenu(page, 'Jurys', /\/admin\/jurys$/);
    await page.getByRole('searchbox', { name: 'Nom ou e-mail…' }).fill('Lahlou');
    const membre = page.getByRole('row').filter({ hasText: 'rim.lahlou@example.com' });
    await expect(membre).toContainText('Actif');
    await supprimer(page, membre);
  });

  test('semestres (accessibles depuis le menu) et années universitaires', async ({ page }) => {
    await ouvrirMenu(page, 'Semestres', /\/admin\/semestres$/);
    await creer(page, 'Nouveau semestre', async (fenetre) => {
      await fenetre.getByLabel('Nom').fill('Semestre 3');
      await fenetre.getByLabel('Numéro').fill('3');
    });
    await modifier(page, page.getByRole('row').filter({ hasText: 'Semestre 3' }), 'Modifier semestre', async (fenetre) => {
      await expect(fenetre.getByLabel('Numéro')).toHaveValue('3');
      await fenetre.getByLabel('Nom').fill('Semestre 3 (été)');
    });
    await supprimer(page, page.getByRole('row').filter({ hasText: 'Semestre 3 (été)' }));

    await ouvrirMenu(page, 'Années universitaires', /\/admin\/annees-universitaires$/);
    await creer(page, 'Nouvelle année', async (fenetre) => {
      await fenetre.getByLabel('Libellé').fill('2027-2028');
      await fenetre.getByLabel('Date de début').fill('2027-09-01');
      await fenetre.getByLabel('Date de fin').fill('2028-08-31');
    });
    const annee = page.getByRole('row').filter({ hasText: '2027-2028' });
    await expect(annee).toContainText('Inactif');
    await modifier(page, annee, 'Modifier année universitaire', async (fenetre) => {
      await fenetre.getByLabel('Date de fin').fill('2028-06-30');
    });
    await expect(annee).toContainText('30/06/2028');
    await supprimer(page, annee);
  });

  test('module, enseignant, affectation et examen : création liée, filtres, suppression', async ({ page }) => {
    // 1. Module
    await ouvrirMenu(page, 'Modules', /\/admin\/modules$/);
    await creer(page, 'Nouveau module', async (fenetre) => {
      await fenetre.getByLabel('Nom').fill('Intelligence artificielle');
      await fenetre.getByLabel('Code').fill('M301');
      await fenetre.getByLabel('Coefficient').fill('2');
      await choisirOption(fenetre.getByLabel('Filière'), /Développement Digital/);
      await choisirOption(fenetre.getByLabel('Semestre'), /Semestre 2/);
    });
    const module = page.getByRole('row').filter({ hasText: 'M301' });
    await expect(module).toContainText('Développement Digital');
    await modifier(page, module, 'Modifier module', async (fenetre) => {
      await fenetre.getByLabel('Nom').fill('Intelligence artificielle appliquée');
    });
    await expect(module).toContainText('Intelligence artificielle appliquée');

    // 2. Enseignant (avec mot de passe obligatoire à la création)
    await ouvrirMenu(page, 'Enseignants', /\/admin\/enseignants$/);
    await creer(page, 'Nouvel enseignant', async (fenetre) => {
      await fenetre.getByLabel('Nom', { exact: true }).fill('Lahrichi');
      await fenetre.getByLabel('Prénom').fill('Hicham');
      await fenetre.getByLabel('E-mail').fill('hicham.lahrichi@example.com');
      await fenetre.getByLabel('Mot de passe').fill('Enseigne2026');
      await fenetre.getByLabel('Spécialité').fill('Apprentissage automatique');
    });
    await page.getByRole('searchbox', { name: 'Nom, spécialité, e-mail…' }).fill('Lahrichi');
    const enseignant = page.getByRole('row').filter({ hasText: 'hicham.lahrichi@example.com' });
    await modifier(page, enseignant, 'Modifier enseignant', async (fenetre) => {
      await fenetre.getByLabel('Spécialité').fill('Intelligence artificielle');
    });
    await expect(enseignant).toContainText('Intelligence artificielle');

    // 3. Affectation de ce module à cet enseignant
    await ouvrirMenu(page, 'Affectations', /\/admin\/affectations$/);
    await creer(page, 'Nouvelle affectation', async (fenetre) => {
      await choisirOption(fenetre.getByLabel('Enseignant'), /Lahrichi/);
      await choisirOption(fenetre.getByLabel('Module'), /^M301 — /);
      await choisirOption(fenetre.getByLabel('Année universitaire'), /2026-2027/);
    });
    await page.getByRole('searchbox', { name: 'Module ou enseignant…' }).fill('Lahrichi');
    const affectation = page.getByRole('row').filter({ hasText: 'M301' });
    await expect(affectation).toContainText('2026-2027');

    // 4. Examen sur cette affectation
    await ouvrirMenu(page, 'Examens', /\/admin\/examens$/);
    await creer(page, 'Nouvel examen', async (fenetre) => {
      await choisirOption(fenetre.getByLabel('Affectation'), /^M301 — /);
      await fenetre.getByLabel('Date', { exact: true }).fill('2027-03-10');
      await fenetre.getByLabel('Salle').fill('E2E-12');
      await fenetre.getByLabel('Type').selectOption('examen');
      await fenetre.getByRole('combobox', { name: 'Session', exact: true }).selectOption('normale');
      await fenetre.getByLabel('Coefficient').fill('2');
      await fenetre.getByLabel('Statut').selectOption('archive');
    });

    // Filtres : statut « Archivé » (libellé français, plus de code brut), puis session.
    const filtreStatut = page.getByRole('combobox', { name: 'Tous les statuts' });
    await expect(filtreStatut.locator('option')).toContainText(['Tous les statuts', 'Programmé', 'En cours', 'Terminé', 'Archivé']);
    await filtreStatut.selectOption({ label: 'Archivé' });
    const examen = page.getByRole('row').filter({ hasText: 'Intelligence artificielle appliquée' });
    await expect(lignesDonnees(page)).toHaveCount(1);
    await expect(examen).toContainText('Archivé');
    await expect(examen).toContainText('10/03/2027');

    const filtreSession = page.getByRole('combobox', { name: 'Toutes sessions' });
    await filtreSession.selectOption({ label: 'Rattrapage' });
    await expect(lignesDonnees(page)).toHaveCount(0);
    await filtreSession.selectOption({ label: 'Toutes sessions' });
    await expect(examen).toBeVisible();

    await modifier(page, examen, 'Modifier examen', async (fenetre) => {
      await expect(fenetre.getByLabel('Salle')).toHaveValue('E2E-12');
      await fenetre.getByLabel('Statut').selectOption('termine');
    });
    // Il ne correspond plus au filtre « Archivé ».
    await expect(examen).toHaveCount(0);
    await filtreStatut.selectOption({ label: 'Terminé' });
    await page.getByRole('searchbox', { name: 'Module, salle…' }).fill('Intelligence');
    await expect(examen).toContainText('Terminé');

    // 5. Nettoyage dans l'ordre inverse des dépendances.
    await supprimer(page, examen);
    await ouvrirMenu(page, 'Affectations', /\/admin\/affectations$/);
    await page.getByRole('searchbox', { name: 'Module ou enseignant…' }).fill('Lahrichi');
    await supprimer(page, page.getByRole('row').filter({ hasText: 'M301' }));
    await ouvrirMenu(page, 'Modules', /\/admin\/modules$/);
    await supprimer(page, page.getByRole('row').filter({ hasText: 'M301' }));
    await ouvrirMenu(page, 'Enseignants', /\/admin\/enseignants$/);
    await page.getByRole('searchbox', { name: 'Nom, spécialité, e-mail…' }).fill('Lahrichi');
    await supprimer(page, page.getByRole('row').filter({ hasText: 'hicham.lahrichi@example.com' }));
  });

  test('sessions, résultats et suivi des notes : filtres sur les données de démonstration', async ({ page }) => {
    await ouvrirMenu(page, 'Sessions de délibération', /\/admin\/sessions$/);
    const sessions = page.locator('tbody tr');
    await expect(sessions.filter({ hasText: 'Infrastructure Digitale' })).toBeVisible();
    await page.getByRole('combobox', { name: 'Statut' }).selectOption({ label: 'Publié' });
    await expect(sessions.filter({ hasText: 'Développement Digital' })).toContainText('Publié');
    await expect(sessions.filter({ hasText: 'Infrastructure Digitale' })).toHaveCount(0);

    await ouvrirMenu(page, 'Résultats', /\/admin\/resultats$/);
    const resultats = page.locator('tbody tr');
    await expect(resultats.first()).toBeVisible();
    await choisirOption(page.getByRole('combobox', { name: 'Session', exact: true }), /Développement Digital/);
    await expect(resultats.first()).toContainText('Développement Digital');
    await expect(resultats.filter({ hasNotText: 'Développement Digital' })).toHaveCount(0);
    await page.getByRole('searchbox', { name: 'Matricule ou nom…' }).fill('ENF-2026-001');
    await expect(resultats).toHaveCount(1);
    await expect(resultats.first()).toContainText('ENF-2026-001');

    await ouvrirMenu(page, 'Suivi des notes', /\/admin\/suivi-notes$/);
    await expect(page.locator('tbody tr').filter({ hasText: 'Programmation Web' }).first()).toBeVisible();
  });
});
