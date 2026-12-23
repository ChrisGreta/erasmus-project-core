# Erasmus Project Core

Extension compagnon du thème Erasmus Project Universal : types de contenu Projet, Partenaire et Livrable, réglages du site et du réseau, champs ACF versionnés en PHP, profils sociaux et palette.

Pour déployer : cloner ce dépôt directement dans `wp-content/plugins/erasmus-project-core`, puis activer l'extension sur le réseau ou sur le site.

La documentation complète est dans le dépôt du thème, `erasmus-project-universal`.

## Kanban, livrables et traductions (1.1.0)

- **Project Kanban** : un tableau par site projet, une colonne par livrable (WP1 exclu automatiquement), triée par date de début, et une colonne **Trad** pour les cartes de traduction du site. Le contenu du tableau (colonnes, cartes, descriptions, checklists) est conservé en anglais ; l'administration WordPress suit la langue du profil.
- **Dates des livrables** : nouvelle boîte « Kanban schedule » sur la fiche livrable avec date de début et date de fin. L'image à la une du livrable sert de visuel de colonne et figure dans la liste des livrables. Les cartes reprennent par défaut la date de fin et leur échéance est bornée à la période du livrable. La case de propagation met à jour l'échéance de toutes les cartes du livrable quand la date de fin change.
- **Checklists** : chaque carte peut contenir des items texte cochables, ordonnés, avec progression calculée, repris à l'export Deck.
- **Cartes de traduction** : à la publication d'un contenu source anglais (article, page ou livrable), une carte est créée pour chaque langue cible activée, avec contenu source, langue cible, partenaire et compte traducteur préassignés si un partenaire porte cette langue, échéance par défaut et checklist anglaise. La colonne Trad les regroupe. Le compte traducteur peut désormais être autorisé sur plusieurs langues.
- **Partenaires et comptes** : champ « Langues du partenaire » multiple sur la fiche partenaire, repris en badges dans le profil utilisateur. Le profil WordPress permet de rattacher le compte à un partenaire du site courant et de régler les langues de traduction autorisées (droits Polylang). L'assistant réseau accepte plusieurs langues par partenaire.
- **Nextcloud Deck** : export JSON depuis le tableau (projet → board, livrables → piles, cartes → cartes, statut → étiquette, checklists → items Deck) et import JSON idempotent par identifiant externe. Une table de correspondance compte WordPress → identifiant Nextcloud est disponible sous le bouton d'export ; les emails/logins WordPress sont aussi exportés dans les métadonnées pour faciliter le rapprochement.

Les fichiers PHP, CSS et JS ajoutés sont chargés par le plugin ; aucune table personnalisée n'est créée (les cartes sont des contenus internes `epc_card`).

## Import JSON d'un handbook (1.2.0)

Le bouton **Import handbook JSON** du tableau Kanban charge un fichier JSON idempotent contenant le projet, ses partenaires, ses livrables et leurs cartes. Les clés `key` des partenaires et livrables et l'identifiant `handbook:projet:livrable:tâche` des cartes permettent de relancer l'import pour mettre à jour sans créer de doublon. Les dates de livrables et les échéances des cartes sont contrôlées ; WP1 reste exclu du Kanban. Un exemple complet figure dans `examples/we-net-project.json`.

Structure attendue : `project` (titre, sigle, dates, coordinateur, description, résumé, site), `settings` et `languages` facultatifs, `partners` avec `key`, `title`, `country`, `flag_code`, coordonnées et langues, puis `deliverables` avec `key`, `title`, `description`, `start_date`, `end_date`, `work_package`, `deliverable_type` et `tasks` (titre, description, statut, échéance, partenaire, checklist).
