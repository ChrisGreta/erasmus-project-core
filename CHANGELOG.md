## 1.7.13 – 26/12/2026
- Correctif : suppression du double encodage base64 qui touchait les fichiers PHP publiés depuis la 1.7.10 (fichier principal, assistant, import handbook, Kanban) et le journal des modifications.

## 1.7.12 – 26/12/2026
- L'import rapproche aussi les partenaires déjà créés par l'assistant par leur nom exact lorsque le JSON ne fournit pas d'e-mail, afin d'éviter les doublons.

## 1.7.11 – 26/12/2026
- L'import handbook devient l'étape 6 « Import contents » de l'assistant, après le logo et les couleurs, avec fichier ou JSON collé et option « Skip for now ».
- L'import quitte la barre d'outils du Kanban et dispose désormais d'une page dédiée dans Apparence > Project content (logique conservée dans le plugin).
- L'import retrouve le projet et les partenaires déjà créés par l'assistant (projet local et e-mail partenaire) pour les mettre à jour sans doublon.

## 1.7.10 – 26/12/2026
- Import handbook : en plus du fichier JSON, la page Project Kanban accepte désormais le JSON collé directement dans une zone de texte, avec le même contrôle et le même import idempotent.

## 1.7.9 – 26/12/2026
- Assistant, étape 5 : téléversement du logo projet avec aperçu ; le logo est enregistré comme logo du site, image à la une et champ logo du projet.
- Bouton « Suggest colours from the logo » : analyse les couleurs dominantes du logo et propose une palette accessible pour les six champs, modifiable avant publication.

## 1.7.8 – 26/12/2026
- Étape 4 : le sélecteur propose désormais tous les comptes WordPress existants, quel que soit leur rôle (administrateur, éditeur, abonné, traducteur, super-administrateur…).
- Le compte choisi conserve son rôle ; les droits de traduction lui sont accordés pour le site. Un abonné du sous-site devient traducteur, un compte sans rôle y est ajouté comme traducteur.

## 1.7.7 – 26/12/2026
- Reconnaissance renforcée de Greta Auvergne : le partenaire est aussi créé si le nom du coordonnateur est vide ou différent, dès que le projet ou le site mentionne WE-NET.
- Corrige l'absence de Greta en privé après synchronisation CRI ou rechargement de l'assistant.

## 1.7.6 – 26/12/2026
- Greta Auvergne est placée en premier dans la liste des partenaires de l'assistant (étapes 2 et 4), devant les autres partenaires.

## 1.7.5 – 26/12/2026
- Le partenaire Greta Auvergne est créé automatiquement (statut privé) dès qu'un administrateur ouvre l'administration du sous-site, sans attendre de repasser par l'assistant. Le champ « Partner » du profil utilisateur propose alors Greta immédiatement.

## 1.7.4 – 26/12/2026
- Greta Auvergne est ajoutée automatiquement comme partenaire (statut privé) si elle manque, pour permettre d'associer le compte de la personne qui traduira en français. Elle est reconnue par son nom ou par les URLs greta-auvergne.fr et conseil-recherche-innovation.net (y compris le sous-domaine new.).
- L'assistant l'ajoute à l'étape Partenaires et à l'étape Comptes ; la synchronisation CRI la crée également si le projet CRI ne la renvoie pas dans ses partenaires.

## 1.7.3 – 26/12/2026
- Assistant, étape 4 : plus aucune création de compte automatique. Pour chaque partenaire, on recherche et on associe un compte WordPress existant (nom, identifiant ou email), puis on lui affecte ses langues de traduction. Un compte déjà membre du site avec un autre rôle, un super-administrateur ou un compte déjà associé à un autre partenaire est refusé.
- Le compte est facultatif : on peut poursuivre sans compte associé (les langues cochées sont enregistrées sur la fiche partenaire), puis rattacher un compte plus tard. Le champ email/login et la case de notification de création de compte disparaissent de l'étape 4.

## 1.7.2 – 25/12/2026
- Assistant : bouton « ← Back to languages » en tête des étapes 4 (comptes) et 5 (couleurs) pour revenir à l'étape 3 et corriger la sélection des langues sans recréer le site ni les contenus.

## 1.7.1 – 25/12/2026
- Assistant, étape Langues : correction de la lecture Polylang dans l'administration réseau. Les langues du sous-site sont lues directement dans sa base (terms de taxonomie language + option polylang) au lieu d'appeler les fonctions Polylang, absentes quand le plugin n'est activé que sur le sous-site. Le message demandant une activation réseau disparaît.
- L'attribution de la langue par défaut au projet et aux partenaires fonctionne aussi sans Polylang chargé (écriture directe de la relation de langue).

## 1.7.0 – 25/12/2026
- Drapeau SVG automatique : le champ ACF « Flag SVG » (flag-svg) des partenaires est désormais rempli automatiquement depuis la bibliothèque locale de drapeaux (flag-icons) selon le code pays : SVG importé une seule fois dans la médiathèque puis rattaché au partenaire.
- Remplissage à la synchronisation CRI, à l'enregistrement d'un partenaire (assistant ou administration) et rattrapage automatique des partenaires existants au premier chargement après mise à jour.
- Un SVG personnalisé téléchargé manuellement reste prioritaire ; un drapeau auto suit le code pays s'il change et est retiré si le drapeau est effacé. Repli sur le nom du pays quand flag_code est vide.

## 1.6.3 – 25/12/2026
- Assistant, étape des comptes traducteurs : chaque partenaire a désormais un champ Email et un champ Login (identifiant WordPress) modifiables, préremplis (email de la fiche, login du compte existant s'il est déjà lié). Laisser l'email vide ignore le partenaire ; un login vide est déduit de l'email.
- Case « Send the new accounts the WordPress notification email » cochée par défaut, à décocher pour créer les comptes sans aucun envoi de mail (phase de test).
- Un login déjà utilisé par un autre compte est signalé par un message clair ; l'email saisi est enregistré sur la fiche partenaire.

## 1.6.2 – 25/12/2026
- Assistant sur un sous-site existant, étape 2 : simple liste en lecture seule des fiches Partenaires déjà présentes (nom, pays, email), puis bouton « Continue to languages ». Plus de saisie manuelle ni d'email obligatoire à cette étape.
- Message affiché : pour ajouter ou modifier un partenaire, le faire sur new.cri, lancer Projets > Synchroniser avec le CRI puis relancer l'assistant ; le partenaire apparaît avec son email pour les comptes traducteurs.
- Étape 4 (comptes traducteurs) : les partenaires sans email, ou sans langue sélectionnée, sont ignorés au lieu de bloquer ; ils pourront être traités lors d'une relance ultérieure. L'assistant peut aussi se poursuivre sans aucun partenaire.

## 1.6.1 – 25/12/2026
- Assistant réseau, étape 1 : choix d'un projet hébergé par le CRI et préremplissage automatique du formulaire depuis les données de la synchronisation CRI (nom, sous-domaine déduit de l'URL du site, sigle, convention, programme, dates, coordinateur, financement, résumé) ; tous les champs restent modifiables.
- L'identifiant du projet CRI choisi est conservé sur le projet créé.
- Libellé du bouton clarifié : « Create the project site » (le site reste privé, c'est-à-dire visible des seuls administrateurs, jusqu'à l'étape finale qui le publie).

# Journal des versions

## 1.6.0 – 25/12/2026
- Assistant hybride : le même assistant se lance depuis le réseau (Sites > Créer un site projet) pour un nouveau sous-site, ou depuis un sous-site déjà créé (Réglages > Setup assistant, et alerte « Run the Setup Wizard » sur la page Extensions du site).
- Sur un sous-site existant, l'assistant reprend ce qui est déjà en place : identité du projet, partenaires (préremplis, modifiables, sans doublon), langues Polylang, comptes traducteurs liés aux partenaires et palette de couleurs ; il ne crée pas de second site et ne change pas la visibilité.
- Chaque étape est préremplie avec les valeurs du site ; les partenaires existants sont mis à jour et non recréés.

## 1.5.3 – 24/12/2026
- Synchronisation CRI : retrait du préfixe « Privé : » ajouté par WordPress aux projets privés, afin de conserver le vrai titre et de ne plus fausser le sigle.
- Sigle : les titres courts à tiret comme « We-net » donnent proprement « WE-NET ».

## 1.5.2 – 24/12/2026
- Synchronisation CRI : dans un premier temps, le bouton unique assure uniquement la descente du projet et de ses partenaires vers le sous-site.
- Remontée automatique des livrables désactivée jusqu’à définition de son fonctionnement ; le mécanisme et la route de réception côté CRI restent prêts pour la suite.

## 1.5.1 – 24/12/2026
- Synchronisation CRI : reprise du sigle déduit du titre, des dates de début et de fin extraites de la période, et des champs facultatifs coordinateur, programme, code de projet et financement lorsqu’ils existent côté CRI.
- La période, le statut et le crédit sont conservés en texte (sans traitement URL).

## 1.5.0 – 24/12/2026
- Synchronisation CRI : un bouton unique récupère un seul projet, choisi par l’URL de son site web la plus proche de celle du sous-site, avec ses partenaires, son logo et ses données principales (description, site, Facebook, LinkedIn, YouTube, lien livrable).
- Livrables : envoi automatique du titre et du fichier PDF vers le projet CRI lors de l’enregistrement, et lors de la synchronisation ; suivi des ajouts, mises à jour et fichiers inchangés.
- Accès API CRI (identifiant WordPress et mot de passe d’application) géré dans le plugin ; l’ancien module de synchronisation du thème est retiré.

## 1.4.0 – 24/12/2026
- Page Extensions (site principal et réseau) : alerte de bienvenue « Run the Setup Wizard » comme Polylang, avec boutons « Run the Setup Wizard » / « Skip setup », croix de fermeture mémorisée par utilisateur et lien « Setup Wizard » dans la ligne du plugin.
- L'alerte devient « Resume the Setup Wizard » si un assistant est en cours et disparaît automatiquement une fois le site créé.

## 1.3.0 – 24/12/2026
- Livrables : nouveau champ « Creative Commons licence » (CC BY-SA 4.0 ou CC BY-NC-SA 4.0) et badge affiché sur la fiche et les cartes, avec lien vers la licence.
- Pied de page : logo « Co-funded by the European Union », code du projet et mention officielle Erasmus+ par défaut.
- Import handbook : reprise de la licence des livrables et des logos locaux du projet et des partenaires (dossier examples/we-net/media).

## 1.2.1 – 23/12/2026
- Correctif critique : apostrophe non échappée dans le bouton Supprimer des cartes Kanban qui provoquait une erreur fatale PHP sur tout le site.

## 1.2.0 – 23/12/2026
- Import JSON idempotent d'un handbook : projet, réglages, langues, partenaires, livrables datés et cartes avec checklists.
- Exemple WE-NET complet avec 5 partenaires, 12 livrables et 47 cartes.


## 1.1.0 – 23/12/2026
- Kanban projet : colonnes par livrable (WP1 exclu), colonne Trad, cartes, checklists et statuts.
- Dates de début et de fin des livrables, échéance des cartes par défaut et bornée, propagation de la date de fin.
- Image à la une des livrables reprise dans la liste et en visuel de colonne.
- Cartes de traduction automatiques à la publication des contenus anglais.
- Langues multiples par partenaire, rattachement du compte WordPress au partenaire et langues de traduction multiples.
- Export et import JSON Nextcloud Deck avec correspondance des comptes.

## 1.0.0 – 21/12/2026
- Première version du plugin : types de contenu Projet, Partenaire et Livrable, réglages site et réseau, ACF versionné, assistant réseau, palette et traducteurs.
