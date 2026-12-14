<?php

return [
    /*
     * Règles académiques de démonstration.
     * Ces valeurs sont volontairement centralisées : une modification ici
     * impacte tous les calculs (services) sans toucher aux contrôleurs.
     */
    'notes' => [
        'minimum' => 0,
        'maximum' => 20,
        'precision_affichage' => 2,
        // Une absence validée est explicitement enregistrée et compte 0/20.
        'absence_compte_zero' => true,
    ],

    'seuils' => [
        'admis' => 10,
        'rattrapage' => 8,
        'module_obligatoire' => 5,
    ],

    'mentions' => [
        ['minimum' => 16, 'libelle' => 'Très bien'],
        ['minimum' => 14, 'libelle' => 'Bien'],
        ['minimum' => 12, 'libelle' => 'Assez bien'],
        ['minimum' => 10, 'libelle' => 'Passable'],
    ],

    'rattrapage' => [
        // Le rattrapage ne concerne que les étudiants ayant une note saisie à
        // cet examen ; il ne s'ajoute jamais à la note normale (pas de double comptage).
        //  - 'meilleure_note' : on retient la meilleure des deux notes (défaut) ;
        //  - 'remplace'       : la note de rattrapage remplace la note normale.
        // Dans les deux cas, une absence au rattrapage conserve la note normale.
        'politique' => env('RATTRAPAGE_POLITIQUE', 'meilleure_note'),
    ],

    'compensation' => [
        // CNPN Licence 2014 (RG 10) : deux semestres appariés d'une même année
        // (S1/S2, S3/S4, S5/S6) sont validés si la moyenne des deux est ≥ 10
        // et qu'aucun module n'est sous la note éliminatoire (seuils.module_obligatoire).
        'active' => (bool) env('COMPENSATION_SEMESTRES', true),
    ],

    'reclamations' => [
        // Nombre de jours après la publication pendant lesquels un étudiant peut
        // contester une note. Une seule réclamation par note.
        'delai_jours' => (int) env('RECLAMATIONS_DELAI_JOURS', 15),
    ],

    'rappels' => [
        // Rappel la veille de chaque examen programmé (cloche + e-mail), envoyé par
        // la tâche planifiée examens:rappels à l'heure indiquée.
        'actif' => (bool) env('RAPPELS_EXAMENS', true),
        'heure' => env('RAPPELS_EXAMENS_HEURE', '18:00'),
        'email' => (bool) env('RAPPELS_EXAMENS_EMAIL', true),
    ],

    'notifications' => [
        // E-mail « Résultats publiés » à chaque étudiant, en plus de la cloche.
        // Envoyé par la file d'attente : lancer `php artisan queue:work`.
        'email_resultats' => (bool) env('RESULTATS_PAR_EMAIL', true),
    ],

    'decisions' => [
        'admis' => 'Admis',
        'rattrapage' => 'Rattrapage',
        'ajourne' => 'Ajourné',
        'incomplet' => 'Résultat incomplet',
    ],

    'statuts' => [
        'note_brouillon' => 'brouillon',
        'note_valide' => 'valide',
        'session_brouillon' => 'brouillon',
        'session_en_cours' => 'en_cours',
        'session_valide' => 'valide',
        'session_publie' => 'publie',
    ],

    // Libellés affichés dans les documents (PDF, Excel) pour le statut d'une session.
    'libelles_statut_session' => [
        'brouillon' => 'Brouillon',
        'en_cours' => 'En cours',
        'valide' => 'Validée',
        'publie' => 'Publiée',
    ],
];
