# Plan : bundle Symfony « core » (base CRUD)

## Socle technique
- Écrit entièrement de zéro : aucun code repris de `gingerminds/symfony-core`. De MAJ2028, on ne garde que l'organisation Docker et Traefik.
- Paquet `crudkit/crudkit-bundle`, namespace `CrudKit\Bundle`.
- PHP 8.5, Symfony 8.2, Doctrine ORM 3. Le bundle est un `AbstractBundle` avec sa config en PHP.
- Une petite app hôte dans `tests/App` pour les tests fonctionnels automatisés.
- Une app de démo dans `demo/` pour tester le front à la main : une vraie app Symfony qui charge le bundle par un dépôt Composer `path` (les modifications sont visibles tout de suite). Elle a 2 ou 3 resources d'exemple générées par le maker, des fixtures et un compte admin, et elle est servie sur `core.dev.localhost`. Elle n'est pas publiée sur Packagist.
- Plus tard, un projet skeleton séparé (son propre dépôt) pour démarrer un vrai projet avec `composer create-project`.
- Docker repris de MAJ2028 : php-fpm + nginx, le réseau `traefik-public` (externe), l'URL `core.dev.localhost`, PostgreSQL 18 (le core n'utilise que Doctrine, donc reste compatible MySQL), Mailpit, Adminer, ports calculés par `make ports`. Redis et le worker seulement si besoin.
- Un Makefile dans le même style : `up`, `shell`, `test`, `phpstan`, `rector`, `lint`, `qa` (tout d'un coup), `fix`.

## Qualité (bloquante)
- PHPStan niveau 10 avec strict-rules et les extensions symfony, doctrine et phpunit. Pas de baseline.
- Rector (sets PHP 8.5, Symfony, Doctrine), PHP-CS-Fixer @Symfony:risky, plus PHPCS PSR-12 en filet de sécurité.
- PHPUnit 13 : tests unitaires des services, tests fonctionnels du CRUD complet sur l'app hôte, et un test par règle de sécurité.

## Sécurité (refus par défaut)
- Un voter par resource et par action. Sans règle explicite, l'accès est refusé.
- CSRF sur tous les formulaires. Suppression en POST uniquement. Formulaires avec liste blanche de champs (aucune affectation en masse).
- En-têtes : CSP stricte avec nonce (pas d'inline), HSTS, X-Frame-Options DENY, Referrer-Policy, Permissions-Policy. Cookies Secure, HttpOnly et SameSite.
- Rate limiter sur le login et les écritures, Validator sur chaque entrée, échappement Twig jamais désactivé.
- `composer audit` et roave/security-advisories dans `make qa`.

## Performance (aussi importante que la sécurité)
- Pas de N+1 : les listes chargent seulement les colonnes affichées, avec des jointures explicites. Un test fonctionnel compte les requêtes SQL de chaque page CRUD et échoue si le nombre dépasse le seuil.
- Pagination côté base (aucun count ni chargement complet inutile). Le maker ajoute un index sur chaque colonne triable ou filtrable.
- Pas de réflexion ni de lecture d'attributs à l'exécution : les définitions de resource sont compilées dans le container. Cache des métadonnées Doctrine et du container, préchargement OPcache en prod, APCu.
- Front léger : pas de framework JS, Turbo et Stimulus chargés à la demande, CSS sans build, ressources versionnées et mises en cache longue durée. Cache HTTP (ETag ou Last-Modified) quand la page s'y prête.

## Authentification (fournie par le core)
- Une entité User surchargeable avec sa langue d'interface, des rôles hiérarchiques, un login par formulaire, la déconnexion et la réinitialisation du mot de passe.
- 2FA en option (désactivée par défaut, activée dans la config) : codes TOTP pour une appli d'authentification via scheb/2fa-bundle, plus des codes de secours.

## Architecture d'une resource (simple, surchargeable)
- Une resource = une entité + une classe `ResourceDefinition` (colonnes de liste, filtres, FormType, voter, routes).
- Un `CrudController` générique gère liste, détail, création, édition et suppression. On le surcharge par héritage, ou en remplaçant un seul service (pas d'événements dans tous les sens).
- Un service `ResourceLister` fournit la pagination, la recherche et le tri en liste blanche, sans imposer de classe parente aux repositories.
- Les templates Twig sont surchargeables par le mécanisme natif `templates/bundles/`.
- API JSON en option, activée resource par resource dans sa `ResourceDefinition` : un `ApiController` générique (Serializer, `#[MapRequestPayload]`, groupes de sérialisation en liste blanche) qui réutilise les mêmes voters. Accès sans session, par jeton d'accès Symfony, avec un rate limiter.

## Maker extensible
- `make:core:resource Product` génère l'entité, le repository, le FormType, la définition, le voter, un test fonctionnel et la migration. Avec l'option `--api`, il active l'API et ajoute ses groupes de sérialisation et ses tests.
- Les générateurs sont des services tagués et les squelettes sont surchargeables par l'app. On ajoute un générateur sans toucher au core.

## Interface : ma proposition CSS
- CSS maison sans Node : AssetMapper, design tokens en variables CSS, `@layer`, des classes composant (`.c-card`, `.c-table`…), Twig Components et Stimulus/Turbo.
- Pourquoi pas Tailwind : il faut un build, les classes utilitaires dans les templates du bundle sont dures à surcharger côté app, et ça cadre moins bien avec la CSP stricte.
- Responsive, mobile d'abord : tout se consulte et se traite sur mobile (listes en cartes sur petit écran, formulaires et actions utilisables au doigt, navigation repliable).
- Mise en page bento pour le tableau de bord et les fiches détail. Thème clair/sombre en changeant seulement les tokens.

## Avancement
Légende : [x] fait, [~] en cours, [ ] à faire. Mis à jour à chaque étape terminée.

### Étape 1 : socle (terminée, MR !1 à fusionner)
- [x] Git, remote GitLab, plan dans le dépôt
- [x] Docker (php-fpm 8.5, nginx, PostgreSQL 18, Mailpit, Adminer, Traefik)
- [x] Makefile
- [x] Squelette du bundle (composer.json, AbstractBundle, config)
- [x] Outils qualité (PHPStan 10, Rector, PHP-CS-Fixer, PHPCS, PHPUnit) au vert
- [x] Kernel de test `tests/App` et premier test
- [x] App de démo `demo/` sur `core.dev.localhost`
- [x] CLAUDE.md (règles sécurité, tests, qualité)
- [x] CI GitLab (`make qa` dans le pipeline, vert sur la MR !1)

### Étape 2 : CRUD générique et sécurité (branche `step-2-crud-security`, partie de `step-1-foundation`)
- [x] 2.1 En-têtes de sécurité : CSP avec nonce par requête, HSTS, X-Frame-Options, Referrer-Policy, Permissions-Policy, COOP, nosniff. Tests.
- [x] 2.2 Utilisateurs : `AbstractUser` (MappedSuperclass) que l'app étend, option `user_class`, provider, hasher `auto`, rôles en JSON, commande `core:user:create`. Tests.
- [x] 2.3 Login : contrôleur et template de login/logout, CSRF, `login_throttling`, messages d'erreur génériques (pas d'énumération des comptes). Config sécurité de la démo et du kernel de test. Tests.
- [x] 2.4 Resources : `ResourceDefinition` (champs liste, tri et filtres en liste blanche, FormType, rôle requis), tag et registre compilé dans le container, routes générées sous `route_prefix`.
- [x] 2.5 Liste : fait avec un service générique `ResourceLister` plutôt qu'un `AbstractResourceRepository`, donc les repositories de l'app restent libres. Colonnes en scalaires, une jointure par association, 2 requêtes au maximum (et 1 sur une première page incomplète), recherche avec jokers échappés, tri en liste blanche.
- [x] 2.6 `CrudController` générique (liste, détail, création, édition, suppression en POST + CSRF) et `ResourceVoter` (refus par défaut). Templates Twig sans style (le style arrive à l'étape 4). Tests fonctionnels de chaque action et de chaque refus, et compteur de requêtes SQL.
- [x] 2.7 Traductions EN/FR des écrans fournis. Langue d'interface par utilisateur (`locale` sur le compte, appliquée à la connexion, limitée à `enabled_locales`, option `--locale` de la commande).
- [x] 2.8 Réinitialisation du mot de passe (jeton à usage unique haché, expiration, rate limiter, Mailpit en dev).
- [x] 2.9 API JSON optionnelle par resource (jeton d'accès, groupes de sérialisation, mêmes voters).
- [x] 2.10 2FA TOTP optionnelle (scheb/2fa-bundle) et codes de secours.
- [x] 2.11 Rôle global d'accès à l'API (`api.role`, `ROLE_API` par défaut), vérifié avant tout le reste.
- [x] 2.12 OpenAPI filtré par droits : `/admin/api/openapi.json` ne décrit que les routes et méthodes autorisées pour l'appelant. Interface Swagger hébergée dans le bundle (compatible CSP) à l'étape 4.

### Étape 3 : maker
Choix : une commande à nous plutôt que symfony/maker-bundle (son API se prête mal à l'extension par générateurs), disponible seulement en mode debug.

- [x] 3.1 `make:core:resource Product --field=name:string:120 --field=price:integer --field=category:relation:Category.name --sortable=name,price --search=name [--filter=price,category] [--api]`. Sans `--field`, les champs sont demandés un par un. Types : string, email, text, integer, decimal, boolean, date, datetime, relation (ManyToOne). Suffixe `?` pour un champ facultatif.
- [x] 3.2 Générateurs tagués (`ResourceFileGeneratorInterface`) : entité (UUID v7, contraintes, index sur chaque colonne triable ou recherchée), FormType (liste blanche explicite, `empty_data ''` sur les textes), définition, test fonctionnel (droits refusés et accordés, nombre de requêtes), traductions en/fr. Un projet ajoute un générateur en implémentant l'interface, en remplace un en le décorant, en saute un avec `--skip=test`.
- [x] 3.3 Squelettes PHP surchargeables dans `templates/bundles/CrudKitBundle/maker/<nom>.tpl.php`. Les fichiers existants ne sont jamais écrasés.
- [x] 3.4 La commande affiche la suite : `doctrine:migrations:diff`, puis `migrate`.
- [x] 3.5 Démo : 3 resources générées (catégorie, produit avec `--api`, client), fixtures, phpunit dans la démo pour lancer les tests générés.

### Étape 3 bis : rôles et permissions gérés dans le back-office
- [x] Rôles en base (code `ROLE_X`, libellé, rôles hérités) : la hiérarchie vient de la base, mise en cache et invalidée à chaque modification (aucune requête SQL par page).
- [x] Matrice de permissions resource × action × rôle. Les rôles déclarés dans le code (`->role()`) servent de valeurs initiales, la base les remplace. Le voter lit la matrice en cache.
- [x] Écrans du back-office : rôles, matrice, utilisateurs (attribution des rôles). Accès par la permission `core.security.manage` : `ROLE_SUPER_ADMIN` l'a toujours, et tout rôle à qui on la donne.
- [x] Garde-fous : `ROLE_SUPER_ADMIN` garde tous les droits et ne peut pas être modifié ni supprimé ; impossible de retirer la dernière personne capable de gérer les droits ; un changement de rôles déconnecte l'utilisateur concerné. Chaque garde-fou a son test.

### Étape 4 : interface et composants
Choix : CSS sur mesure en couches (`@layer reset, tokens, base, layout, components, utilities`), découpé en un fichier par couche et par composant (`assets/styles/`, `components/*.css`), servi par AssetMapper sans étape de build. Aucun JavaScript : le menu mobile est un tiroir piloté par une case à cocher en CSS, le thème est un formulaire POST (CSRF) qui pose un cookie. La couleur de marque passe par un `<style>` avec le nonce de la CSP. Aucun attribut `style` ni script inline (vérifié par un test sur toutes les pages).

- [x] 4.1 Socle : AssetMapper (chemin `assets/` du bundle), design tokens (couleurs, espacements, rayons, typographie), thèmes clair et sombre (préférence du système, puis choix mémorisé), layout responsive mobile d'abord : barre latérale repliable en tiroir sur mobile, barre du haut, zone de contenu.
- [x] 4.2 Composants Twig anonymes (`<twig:CrudKit:Button>`, `Card`, `Badge`, `PageHeader`, `Flash`, `EmptyState`, `Pagination`, `DataTable`) et thème de formulaire. Chacun se surcharge dans `templates/bundles/CrudKitBundle/components/`. Les tableaux deviennent des cartes empilées sur mobile.
- [x] 4.3 Menu d'administration : chaque resource y figure d'office (groupe, ordre, icône via `->menu()` dans la définition) ; `#[AsMenuItem]` sur une action de contrôleur routée y ajoute une entrée ; `MenuProviderInterface` pour les cas dynamiques. Menu compilé dans le conteneur, filtré par les voters à l'affichage, template surchargeable.
- [x] 4.4 Emplacements de templates : `core_slot('crud.index.toolbar', context)` rend les contenus déclarés par `#[AsSlotContent(slot, template, priority)]` (un projet ou un bundle s'y branche sans surcharger le template), plus des blocs Twig dans chaque template.
- [x] 4.5 Accueil en bento : cartes par groupe du menu, accès rapides.
- [x] 4.6 Page « Mon compte » : langue, mot de passe (mot de passe actuel demandé, sessions fermées), lien vers la 2FA.
- [x] 4.7 Marque : `crud_kit.brand` (nom, logo, couleur principale) utilisée par l'interface et par un gabarit d'e-mail commun aux couleurs de l'interface (CSS inliné), appliqué à l'e-mail de réinitialisation.
  - Fait : la config `brand` (couleur validée en `#rrggbb`, logo en chemin d'asset simple) et son usage dans l'interface.
  - Fait : `twig/cssinliner-extra` (filtre `inline_css`), `email/layout.html.twig` (tableaux, CSS inliné, logo ou initiale, couleur, pied de page traduit) et `email/_button.html.twig` ; l'e-mail de réinitialisation l'utilise, dans la langue de l'utilisateur.
- [x] 4.9 Retours sur l'interface :
  - plus de barre du haut : marque, compte, thème et déconnexion dans la barre latérale (panneau arrondi, repliable en colonne d'icônes, choix en cookie) ;
  - groupes du menu en accordéon exclusif (`<details name>`), entrée et groupe actifs mis en évidence, y compris sur les sous-pages (`activeRoutePrefix`) ;
  - style plus fin : couleurs pastel, aucun dégradé ;
  - listes : actions voir, modifier et supprimer selon les droits (`core_can_any`, une vérification par page), suppression confirmée en deux clics sans script ;
  - pagination numérotée (deux pages de chaque côté, début et fin) ;
  - barre d'enregistrement en haut des formulaires, collante.
- [x] 4.10 Permissions éditées dans l'écran de chaque rôle (cartes par resource, pastilles), y compris pour les rôles déclarés en configuration ; la matrice est supprimée. Les applications déclarent leurs propres permissions avec `#[AsPermission('report.export', label:, group:, roles:)]`, vérifiées par `PermissionVoter` (refus par défaut).
- [x] 4.11 Champs de formulaire : option `width` sur tout champ (`full`, `two_thirds`, `half`, `third`, `quarter`) sur une grille de 12 colonnes, une seule colonne sur mobile ; le maker met les champs courts en `half`. Style commun à tous les champs (texte, select, textarea, date, nombre, fichier, cases et radios), case à cocher seule rendue en interrupteur (`role="switch"`).
- [x] 4.12 Retours suivants :
  - menu replié réparé (ses styles passent dans la couche components) et replié sans rechargement : `assets/scripts/display.js` envoie les formulaires de repli et de thème en arrière-plan (réponse 204, jeton CSRF toujours vérifié), la page marche sans script ;
  - `SectionType` (inherit_data) : une carte par section, avec sa grille, les sections côte à côte via `width` ; plus de fond autour du formulaire, un formulaire sans section garde une carte ;
  - retour à la liste, Annuler et redirections après enregistrement ou suppression gardent page, tri et recherche (`ListState`, en session, revalidés par `ListQuery`) ;
  - suppression confirmée dans une modale centrée (`<dialog>` ouvert par `command="show-modal"`, repli en script), partout : listes, fiche, rôles.
- [x] 4.8 Documentation de l'API dans le back-office (`/api-docs`, entrée « API » du menu Administration), rendue côté serveur depuis l'OpenAPI filtré par droits (Swagger UI injecte des styles inline, incompatibles avec la CSP stricte). Voter `core.api.docs` : rôle API et au moins une resource avec API. Par resource, les opérations dépliables : paramètres, schéma JSON du corps et des réponses (références résolues, comme Swagger UI), format d'erreur, exemple curl ; OpenAPI téléchargeable avec la session. Les champs de l'API restent à plat quelles que soient les sections du formulaire (`FormSections`).

### Étape 5 : tri, recherche, filtres et autocomplétion (branche `step-5-list-tools`)
Principe : déclarer sur l'entité, par attributs PHP, ce qu'une liste permet. Les attributs sont lus à la compilation (`ResourcePass`) et rangés dans la définition compilée : aucune réflexion à la requête. Les méthodes de la définition (`->listField(sortable:)`, `->search()`) restent pour les entités qu'on ne peut pas annoter ; l'attribut et la méthode se cumulent.

```php
#[ORM\Entity]
#[ORM\Index(fields: ['name'])]
class Product
{
    #[Sortable(default: 'asc')]
    #[Searchable]
    private string $name;

    #[Sortable]
    #[Filter]                          // type déduit : nombre -> intervalle min/max
    private int $stock;

    #[Filter]                          // booléen -> Oui / Non / Tous
    private bool $active;

    #[Filter]                          // date -> du / au
    private \DateTimeImmutable $createdAt;

    #[Filter(label: 'Catégorie')]      // relation -> choix multiple en autocomplétion
    #[Searchable(path: 'name')]        // la recherche passe aussi par category.name
    #[Sortable(path: 'name')]
    private Category $category;
}
```

- [x] 5.1 `#[Sortable]` et `#[Searchable]` sur les propriétés (relation : `path:` vers le champ de la cible ; recherche `mode:` contient, commence par, égal). Lus à la compilation, chemins vérifiés contre le mapping Doctrine (erreur claire sinon). Tri et recherche existants passent par cette liste blanche ; démo, app de test et maker passent aux attributs.
- [x] 5.0 Listes en mobile : une carte compacte par ligne (titre et actions sur la première ligne, autres colonnes en petit, deux par ligne).
- [x] 5.2 Filtres : `#[Filter]` sur une propriété, type déduit du mapping (booléen, date et date-heure en intervalle, nombre en intervalle, texte, enum en liste, relation ManyToOne en choix multiple) ou imposé (`type:`). Un type de filtre est un service (`FilterTypeInterface` : champ de formulaire, validation, condition DQL paramétrée), les applications en ajoutent avec `#[AsFilterType('nom')]`. Fait : types `boolean`, `text`, `number_range`, `date_range`, `choice`, `entity` ; valeurs vérifiées par leur type (une valeur invalide désactive le filtre) ; type inconnu refusé à la compilation ; filtres appliqués dans la liste HTML et l'API, décrits dans l'OpenAPI. Gabarits `filter/*.html.twig` (champ et pastille). Choix et relation : une liste déroulante à une valeur à l'écran (pas de cases multiples, demande du 22/12), plusieurs valeurs possibles par l'API.
- [x] 5.3 Liste : recherche et filtres dans un accordéon au-dessus de la liste, fermé par défaut, ouvert dès qu'un champ est rempli, avec un bouton « Réinitialiser » qui vide tout (formulaire GET, sans script), filtres actifs en pastilles retirables, compteur ; valeurs dans l'URL (`f[active]=1`, `f[createdAt][from]=…`), validées, gardées par `ListState`. Mêmes filtres dans l'API (`index`) et dans sa documentation (paramètres OpenAPI).
- [x] 5.4 Autocomplétion, une seule pour les filtres et les formulaires. Déclaration sur la relation : `#[Autocomplete(label: 'name')]`, ou `#[Filter(path: 'name')]` qui l'active (`autocomplete: false` pour une simple liste). Formulaire : `->add('category', AutocompleteType::class)`, sans option (la resource vient de l'entité du formulaire, `resource:` si plusieurs). Point d'accès `GET /autocomplete/{resource}/{propriété}?q=` et `GET /api/autocomplete/…` (jeton, décrit dans l'OpenAPI) : ouvert à qui peut lister, créer ou modifier la resource, limité en débit (120/min par utilisateur), 20 résultats au plus, identifiant et libellé seulement, requête paramétrée. L'identifiant soumis est rechargé : inconnu, c'est une violation (422). Rendu : un `<select>` des 100 premiers éléments (marche sans script), enrichi par `autocomplete.js` (combobox ARIA, clavier) ; recherche dans la page si la liste est complète, sinon au serveur.
- [x] 5.5 Maker : `--sortable`, `--search`, `--filter` écrivent les attributs et les `#[ORM\Index]` des colonnes triables ou filtrables ; les relations se génèrent en `AutocompleteType`, avec `#[Filter(path: …)]` si filtrées, sinon `#[Autocomplete(label: …)]`. Pas d'index pour une relation (Doctrine indexe sa colonne).
- [x] 5.6 Tests : refus d'un tri, d'une recherche ou d'un filtre hors liste blanche, valeurs invalides ignorées, autocomplétion refusée sans droit ou sur une entité non déclarée, nombre de requêtes SQL par page avec filtres.
- [x] 5.7 Nombre d'éléments par page au-dessus de la liste (10, 25, 50, 100 et le défaut de la resource ; `perPage` dans l'URL et l'API, gardé par les liens, les filtres et le retour à la liste ; une autre valeur revient au défaut).
- [x] 5.8 Page d'arrivée après enregistrement, par resource : `->redirectAfter(new: Action::New, edit: Action::Index)` (liste, détail, édition ou nouveau formulaire ; détail par défaut ; la liste si la page est refusée à l'utilisateur ; une page désactivée bloque la compilation).

### Étape 6 : correctifs et améliorations (branche `step-6-layout` pour 6.1)

- [x] 6.1 Arborescence : un seul dossier par sorte de classe (`Controller/`, `Entity/`, `Form/`, `Command/`, `DependencyInjection/`, `EventListener/`, `Security/`, `Twig/`, `Routing/`), subdivisé par fonctionnalité : `Resource` (CRUD, listes, filtres, autocomplétion), `Api`, `User` (comptes, connexion, mot de passe, 2FA), `Access` (rôles et permissions), `Ui` (accueil, thème, menu, slots, sections et largeurs de champs), `Http` (CSP, en-têtes). Le code métier reste dans le dossier de sa fonctionnalité (`Resource/`, `Api/`, `User/`, `Access/`, `Ui/Menu`, `Ui/Slot`, `Maker/`). Les tests suivent la même découpe. Un commit par fonctionnalité.
- [x] 6.2 Nom : CrudKit. Paquet `crudkit/crudkit-bundle`, namespace `CrudKit\Bundle`, classe `CrudKitBundle`, gabarits `@CrudKit` (surcharge dans `templates/bundles/CrudKitBundle/`), composants `<twig:CrudKit:…>`, clé de config `crud_kit`, domaine de traduction `CrudKit`. Les routes (`core_…`) et les clés de traduction (`core.…`) gardent leur préfixe.
- [x] 6.3 Journal d'activité (branche `step-6-audit`), détail ci-dessous.
- [x] 6.4 Actions groupées sur les listes : cases à cocher, suppression groupée, actions de l'application déclarées par `#[AsBulkAction]`, et modification groupée des seules propriétés listées par la resource (`->bulkEdit('active', 'category')`, rien sans liste). CSRF, POST, voter vérifié élément par élément, confirmation dans la modale.
- [x] 6.5 Utilisateurs : invitation par e-mail (lien pour choisir son mot de passe), désactivation d'un compte, refus des mots de passe fuités (`NotCompromisedPassword`), page « mes jetons d'API et mes sessions » avec révocation.
- [x] 6.6 Tableau de bord : tuiles bento déclarées par `#[AsDashboardWidget]` (compteurs, derniers éléments, raccourcis), visibles selon les droits.
- [x] 6.7 Documentation : README, guide des points d'extension, recette Symfony Flex.
- [x] 6.7 bis Revue qualité globale : chercher et corriger les usines à gaz, les optimisations possibles et les anti-patterns, dans tout le projet (code, gabarits, CSS, JS, tests, outillage).
- [ ] 6.8 Versionnage (branche `step-6-8-versioning`) :
  - [x] CHANGELOG (format Keep a Changelog, SemVer) avec la 0.1.0 ;
  - [x] dépôt GitHub public `ThibaultLenoble/crudkit-bundle`, miroir push depuis GitLab par clé SSH (clé de déploiement en écriture, limitée au dépôt ; seules les branches protégées et les tags partent) ;
  - [x] tag `v0.1.0` sur `main` (GitLab), publié sur GitHub par le miroir ;
  - [x] paquet `crudkit/crudkit-bundle` enregistré sur Packagist depuis le dépôt GitHub (v0.1.0 et dev-main) ;
  - [ ] mise à jour automatique de Packagist (intégration GitHub de Packagist, à activer par le propriétaire du compte) ;
  - [ ] recette Flex proposée à symfony/recipes-contrib (plus tard, une fois le paquet installable).

#### 6.4 Actions groupées (branche `step-6-bulk`, partie de `step-6-audit`)
- Liste : une case par ligne et une barre « N sélectionnés · action · Appliquer » liée au formulaire par l'attribut `form` (pas de JS requis ; « tout cocher » en amélioration). Affichées seulement si l'utilisateur peut au moins une action groupée.
- `POST /{resource}/bulk` (jeton CSRF par resource, 100 identifiants au plus, chargés en une requête) : page de confirmation listant les éléments, puis exécution au second POST. Chaque élément passe par le voter de l'action requise (suppression : delete, modification : edit) ; un seul refus et rien n'est fait (403). Un seul flush.
- Suppression groupée : offerte dès que la resource a l'action delete. Hook `removeMany()` du contrôleur (à surcharger avec `remove()`).
- Modification groupée : `->bulkEdit('active', 'category')` sur la définition, rien sans cette liste (propriétés vérifiées à la compilation, présentes dans le formulaire). Le formulaire de la resource réduit à ces champs, une case « modifier ce champ » par champ : seuls les champs cochés sont appliqués. Chaque élément est validé après modification ; un seul invalide et rien n'est enregistré. Hook `saveMany()`.
- Actions de l'application : `#[AsBulkAction(resource: 'product', name: 'feature', label: '…', requires: Action::Edit)]` sur un service `BulkActionInterface::execute(ResourceDefinition, list<object>)`, le core vérifie les droits, confirme et flush. Compilé dans la définition.
- Le journal d'activité enregistre chaque élément modifié ou supprimé.
- Tests : sans jeton, sans droit sur un élément, champ hors liste, action inconnue, plus de 100 identifiants, GET refusés ; nombre de requêtes de la suppression groupée.

#### 6.7 bis Revue qualité (branche `step-6-review`)
Constats de la revue, corrigés un par un (un commit chacun) :
1. Performance : la hiérarchie des rôles est recalculée à chaque vote (des dizaines par page). Mémoïsée par jeu de rôles, invalidée quand le modèle de sécurité change.
2. Couplage : le registre des resources lance une exception HTTP (404) alors qu'il sert aussi au tableau de bord, au journal et aux commandes. `InvalidArgumentException` : un nom inconnu y est une erreur de programmation.
3. Performance : la modification groupée crée un PropertyAccessor sans cache à chaque fois. Le service du framework (en cache) à la place.
4. Intégrité : une modification groupée refusée laisse les valeurs posées sur les entités chargées ; un flush ultérieur dans la requête les enregistrerait. Les éléments sont rechargés en cas d'échec.
5. Duplication : `setPrivate()` + `no-store` recopiés dans 12 endroits, déjà incohérents (accueil sans no-store, redirections et erreurs sans rien). Un seul écouteur de réponse sur le préfixe du back-office.
6. Règle CLAUDE.md : une vingtaine de services en `final readonly class`, réservé aux DTO et objets valeur. `final class` avec propriétés `readonly`.
7. Montée en charge : supprimer un rôle hydrate tous les utilisateurs. Lecture des seuls identifiants et rôles en tableaux, puis chargement des seuls concernés.
8. Mémoire : le modèle de sécurité (cache manqué) et l'écran de rôle de configuration hydratent des entités pour lire des codes. Lecture en tableaux / depuis le modèle en cache.
9. Lisibilité : deux blocs de limiteurs de débit préfixés séparément dans le bundle ; fusionnés. Le paramètre `password_reset.lifetime` vérifié comme les autres.
10. CSS : la case à cocher des listes et le petit select recopiés à la main ; une classe partagée chacun.
11. Tests : `entityManager()`, `logIn()`, `user()` recopiés dans jusqu'à 9 classes ; un trait commun.
12. CI : installeur Composer exécuté sans vérifier sa signature ; vérifié (SHA-384). La clé de cache sur `composer.json` est la bonne : un bundle ne versionne pas son `composer.lock`.
13. Journal : les données d'une suppression sont copiées avant de savoir si l'entité est journalisée ; vérification d'abord.
14. Couplage : `AuditPass` lit la clé brute `audited` au lieu de passer par la définition (`isAudited()` jamais appelé).
Tous corrigés, avec un test qui échoue sans le correctif pour 1, 4, 5 et 7. Rector n'impose plus `readonly` sur les classes (règle `ReadOnlyClassRector` écartée).
Rien à retirer côté JS ; pas de code mort (les méthodes sans appel direct sont des actions, fonctions Twig ou callbacks du framework).

#### 6.7 Documentation (branche `step-6-docs`)
- `README.md` (livré dans le paquet) : ce que fait le bundle, installation (utilisateur, configuration, sécurité, base, premier compte), une resource, les commandes.
- `docs/extending.md` : quel point d'extension pour quel besoin, gabarits (blocs par page), contrôleur (méthodes protégées), droits, menu, slots, tableau de bord, actions groupées, types de filtre, journal, maker, traductions.
- Recette Flex dans `recipe/` (à proposer à symfony/recipes-contrib avec la publication, 6.8) : configuration, routes, entité utilisateur ; la sécurité est à recopier depuis le README (une recette ne modifie pas un fichier existant).
- Corrigé en écrivant : le bloc `item_actions` de la page détail ne se surchargeait pas (dans un composant), test à l'appui.

#### 6.6 Tableau de bord (branche `step-6-dashboard`)
- `#[AsDashboardWidget(template:, order:, wide:, permission:)]` sur une classe qui implémente `DashboardWidgetInterface::context(): ?array` (null : tuile cachée). Lu à la compilation (tag), rendu en tuiles bento en tête de l'accueil, avant les raccourcis du menu, qui restent.
- Aide `DashboardData` pour les cas courants, en passant par le moteur des listes (colonnes affichées seulement, filtres de la liste blanche) et le voter de la resource (pas le droit de lister : null, la tuile se cache) :
  - `count('product', filters: ['active' => '1'])` : une requête COUNT ;
  - `latest('customer', 5)` : les N premières lignes, sans requête de comptage.
- Gabarits fournis : `@CrudKit/dashboard/stat.html.twig` (chiffre, libellé, lien) et `@CrudKit/dashboard/latest.html.twig` (derniers éléments avec lien vers chacun).
- Démo : produits actifs, clients, derniers produits, dernières activités (super admin seulement).
- Options de `latest()` : `title:` et `detail:` (colonnes affichées), car la première colonne n'est pas toujours un bon titre (la date pour le journal).
- Tests : tuile cachée sans le droit (permission de l'attribut ou voter de la resource), contexte null, ordre, nombre de requêtes de l'accueil, déclaration invalide refusée à la compilation.

#### 6.5 Utilisateurs (branche `step-6-users`, partie de `step-6-bulk`)
- Désactivation : déjà là (interrupteur « actif » de la page utilisateur, déconnexion à la requête suivante, connexion et lien de réinitialisation refusés). Rien à ajouter.
- Invitation : bouton « Inviter » de la page Utilisateurs (droit de gérer la sécurité, mêmes règles d'attribution des rôles) et commande `core:user:invite`. Le compte est créé sans mot de passe utilisable ; l'e-mail aux couleurs de l'interface porte un lien valable 7 jours vers la page « choisir un mot de passe » (même mécanisme que la réinitialisation : jeton haché, usage unique). Disponible quand `password_reset` est activé (il faut l'expéditeur).
- Mots de passe fuités : `NotCompromisedPassword` dans les règles communes de mot de passe (k-anonymat : seuls 5 caractères du SHA-1 partent vers Have I Been Pwned). Désactivable par `framework.validation.not_compromised_password.enabled: false` (réseau fermé). Tests sans réseau : client HTTP simulé.
- Page « Mon compte » : la liste de mes jetons d'API (nom, création, expiration) avec révocation, et « Déconnecter mes autres sessions » : un tampon de session dans l'utilisateur, comparé à chaque requête ; le renouveler déconnecte partout sauf ici. POST et CSRF, seulement mes propres jetons.
- Écart : Symfony ne tient pas de liste des sessions d'un utilisateur, d'où « déconnecter mes autres sessions » plutôt qu'une liste.
- En passant : colonnes en snake_case par défaut (stratégie de nommage ajoutée par le bundle, migration de la démo par renommage), cases à cocher des listes plus petites et centrées.
- Tests : invitation (e-mail, lien, mot de passe choisi, rôle non attribuable refusé, sans droit refusé), mot de passe fuité refusé partout où un mot de passe se choisit, jeton d'un autre utilisateur non révocable, autres sessions déconnectées et la mienne gardée.

#### 6.3 Journal d'activité
- Entité `AuditEntry` (table `core_audit_log`, id UUID v7) : date, action (`create`, `update`, `delete`, `login`, `login_failure`), auteur (identifiant de l'utilisateur au moment des faits, pas de clé étrangère pour survivre à sa suppression ; vide pour la console), type et id de l'élément, libellé de l'élément au moment des faits, changements (JSON `champ => {old, new}`, ajouts et retraits pour les collections), IP. Index sur la date, l'action, l'auteur et (type, id).
- Écritures : un listener Doctrine relève en `onFlush` les créations, modifications et suppressions (une suppression garde les dernières valeurs), puis écrit les lignes en `postFlush` par une seule requête DBAL paramétrée. Entités suivies : celles des resources (`->audit(false)` pour en sortir une), l'utilisateur, les rôles, les permissions et les jetons d'API. La liste est compilée dans le conteneur, sans réflexion à l'exécution.
- Données sensibles : `#[Sensitive]` sur une propriété note qu'elle a changé, jamais ses valeurs (mot de passe, secret 2FA, codes de secours, jeton de réinitialisation, empreinte des jetons d'API). Textes longs tronqués.
- Connexions : réussites et échecs des connexions interactives (formulaire), pas des appels d'API ni du « se souvenir de moi ». Échec : identifiant tenté et IP.
- Consultation : une resource du bundle (`audit_log`, liste et détail seulement), réservée à ROLE_SUPER_ADMIN par défaut et attribuable à d'autres rôles depuis l'édition des rôles. Tri par date, filtres action, auteur, type et période, recherche sur l'auteur et le libellé. Le détail montre le tableau avant / après et un lien vers l'élément s'il existe encore.
- Rétention : commande `core:audit:purge --older-than=365` (jours, 365 par défaut).
- Tests : chaque écriture produit sa ligne, les valeurs sensibles n'apparaissent jamais, la page est refusée sans le droit, l'écriture n'est pas possible (pas de création, modification ni suppression d'une ligne du journal), nombre de requêtes par page.

### Étape 7 : nouvelle interface (branche `step-7-ui`)
Direction choisie sur les maquettes (artifact « CrudKit UI proposals », page « Proposition complète ») : bandeau de couleur derrière l'en-tête de page, cartes posées dessus, bleu pastel en couleur principale, thèmes clair et sombre. Toujours sans JavaScript obligatoire, sans style ni script inline (CSP stricte) : les panneaux qui s'ouvrent passent par l'API Popover du navigateur (`popover`, `popovertarget`), qui ferme d'elle-même au clic en dehors et à Échap.

- [x] 7.1 Tokens : palette bleu pastel claire et sombre (fond, surfaces, bandeau, accents pastel par groupe et leur version vive), ombres plus douces, police Figtree, texte et titres, hébergée dans le bundle (woff2 variable, licence OFL ; d'abord Plus Jakarta Sans et Bricolage Grotesque, changée le 23/12), plus d'espace partout.
- [x] 7.2 Menu : un rail d'icônes de 72 px, toujours visible, une vignette pastel par groupe (icône du groupe : celle de sa première entrée), la vignette du groupe actif dans une version vive de la même teinte. Un clic sur un groupe ouvre sa colonne d'entrées par-dessus la page (popover), un clic en dehors la ferme ; colonne blanche avec une ombre, entrée active en bleu pastel. Plus de repli du menu : la route `core_menu_fold`, son cookie et le code de `display.js` qui l'envoie disparaissent. En bas du rail, le compte ouvre un panneau : mon compte, thème, déconnexion. Sur mobile, le rail sort d'un bouton ☰ (tiroir existant).
- [x] 7.3 En-tête de page dans le bandeau (fil d'Ariane, titre, actions) ; le contenu qui suit le chevauche.
- [x] 7.4 Filtres en pastilles : la recherche, puis une pastille par filtre qui ouvre ses seuls champs (popover) avec « Appliquer » et « Effacer », « + N more » qui liste les autres filtres, « Clear all » à droite. Quatre filtres visibles : ceux de `->primaryFilters('a', 'b', …)` dans la définition, sinon les quatre premiers déclarés ; un filtre utilisé rejoint toujours la rangée. Toujours un formulaire GET.
- [x] 7.5 Liste : filtres, actions groupées et tableau dans trois cartes séparées ; cases à cocher fines (15 px) ; actions voir, modifier, supprimer en petits boutons bordés ; tri par les en-têtes ; pagination aérée (boutons de 36 px, « par page » à côté).
- [x] 7.6 Formulaires et rôles : interrupteurs pour les cases seules (déjà là), cartes de section plus aérées ; permissions d'un rôle en cartes par resource, un interrupteur par action. Toujours un rôle à la fois.
- [x] 7.7 Connexion, tableau de bord, mon compte, journal, docs de l'API : même style. Captures d'écran de la démo en clair et en sombre, sur ordinateur et sur mobile.
- Plus tard : sous-niveaux du menu (une entrée enfant d'une autre), vues enregistrées des listes.

### Étape 8 : préparer la livraison du package (branche `step-8-release`)

- [x] 8.1 Retirer la démo : le dossier `demo/`, ses cibles make (`demo-*`, `console`), le service nginx et les labels Traefik qui la servaient, ses lignes dans `.gitignore`, `.gitattributes`, l'entrypoint, `php.ini`, `.env.example`, `CLAUDE.md`, le README et la recette. Le noyau de test (`tests/App`) reste l'application de test du bundle.
- [x] 8.2 Contrôles du package : `composer validate --strict`, contenu de l'archive (`composer archive` : ni tests, ni docker, ni docs internes), dépendances (`require` contre `require-dev`, aucune inutilisée, `composer audit`), licences, métadonnées (description, mots-clés, `type: symfony-bundle`, autoload), recette Flex à jour.
- [x] 8.3 Contrôles de qualité : `make qa`, couverture, aucune règle ignorée sans raison, doc (README, `docs/`) à jour et sans référence à la démo, traductions EN et FR complètes.
- [x] 8.4 Corriger ce que 8.2 et 8.3 trouvent, en petits commits : 17 dépendances utilisées directement déclarées dans `require`, fichier `LICENSE` ajouté, couverture mesurée sur un container neuf (85 % → 94,5 % des lignes), tests des refus du voter des resources, de la session d'un utilisateur supprimé, des filtres texte (jokers `%` et `_`) et dates, des erreurs des commandes et du maker interactif.
- Publié en 0.1.0 (6.8). Pour une version : CHANGELOG, tag `vX.Y.Z` sur `main` dans GitLab, le miroir le pousse sur GitHub, Packagist le lit.

### Étape 9 : just à la place de make (branche `just`)

- [x] 9.1 `justfile` avec les mêmes recettes que le Makefile, regroupées (`just` les liste) ; les arguments suivent la recette (`just test --filter=…`, `just composer require …`) ; nouvelle recette `just console …` pour la console du noyau de test.
- [x] 9.2 La CI installe just (paquet Debian) et lance `just qa` ; `CLAUDE.md`, `.env.example`, `.gitattributes`, `.editorconfig` et les commentaires suivent.
- [x] 9.3 Le skeleton passe aussi à just (sa MR !5).

### Étape 10 : cacher les tuiles du menu sur le tableau de bord (branche `step-10-dashboard-menu-tiles`)

- [x] 10.1 Option `crud_kit.dashboard.menu_tiles` (booléen, `true` par défaut) : à `false`, le tableau de bord n'affiche plus une tuile par entrée du menu, seulement les widgets et les slots. Le menu ne change pas.
- [x] 10.2 Test fonctionnel dans un environnement de test où l'option vaut `false`, doc (README, guide d'extension) et CHANGELOG.
- Publié en 0.1.1.

### Étape 11 : colonne principale et colonne de droite dans les formulaires (branche `step-11-form-columns`)

- [x] 11.1 Option `column` de `SectionType` : `main` (par défaut) ou `side`. Dès qu'une section est en `side`, le formulaire a deux colonnes indépendantes, 8 sur 12 pour la principale et 4 sur 12 pour la droite ; chaque colonne empile ses sections. Sur un écran de moins de 64rem, la colonne de droite passe sous la principale. Sans section `side`, rien ne change (les `width` des sections restent).
- [x] 11.2 Tests du rendu, doc des sections et des largeurs dans le guide d'extension (elles n'y étaient pas), CHANGELOG.

### Étape 12 : champ à tags pour les choix multiples (branche `step-12-tags-select`)

- [x] 12.1 Un `select` à choix multiples (`multiple`, pas `expanded`) reçoit `data-core-tags` dans le thème ; `tags.js` met devant lui les choix en tags (bouton pour retirer chacun, Retour arrière retire le dernier) et un champ de recherche parmi les autres, avec la liste de l'autocomplétion (combobox ARIA). Le select reste la valeur envoyée et marche seul sans JavaScript. Même cadre que les autres champs.
- [x] 12.2 Tests du rendu (attribut posé seulement sur les selects multiples, choix gardés) et du chargement du script, doc et CHANGELOG.
- [x] 12.3 (0.1.3) Recherche sans accents et sur tous les mots tapés, dans les tags et dans la recherche locale de l'autocomplétion ; les `attr` du champ l'emportent sur ceux du thème (`data-placeholder`, `data-core-tags: false` pour garder le select). Vu sur maj2028-crudkit, dont le picker maison est remplacé par les tags.
- Publié en 0.1.2 (étapes 11 et 12, correctifs CSP et routes), puis 0.1.3 (recherche des tags) et 0.1.4 (texte des modales).

### Étape 13 : sélection multiple dans les filtres (branche `step-13-multiple-filters`)

- [x] 13.1 Option `multiple` de `#[Filter]` (et `'multiple' => true` dans les options de `filter()`) pour les filtres `choice` et `entity` : un select multiple affiché en tags, sans « Tous » ; avec `path`, la recherche passe par le serveur (`data-source` lu par `tags.js`, le point d'autocomplétion de l'association). Refusée à la compilation sur `boolean`, `text`, `number_range` et `date_range`. Le serveur acceptait déjà plusieurs valeurs (`IN`). Le filtre des actions du journal d'activité s'en sert.
- [x] 13.2 Correctif trouvé en route : en debug, les fichiers des entités (et de leurs parents) sont suivis par le conteneur, sinon un changement de `#[Filter]`, `#[Sortable]`, `#[Searchable]` ou `#[Sensitive]` (posés sur des propriétés privées, que la ressource de réflexion ne signe pas) attendait un `cache:clear`.
- [x] 13.3 Tests : options lues et refus sur un filtre à valeur unique, filtre du journal sur deux actions, rendu du filtre d'association (tags, recherche serveur ou dans la page, valeur unique inchangée), suivi des fichiers.
- Publié en 0.1.5. En 0.1.6 : les rôles d'un utilisateur se choisissent en tags (`UserAccessType` sans `expanded`) ; les tests qui vérifient que `ROLE_SUPER_ADMIN` n'est pas proposé cherchent l'élément quel qu'il soit, plus seulement une case.

### Étape 14 : fonctionner sans le back-office (branche `step-14-headless`)

Deux usages : l'API seule (full headless), ou un front de l'application qui se sert des services du bundle. Rien ne change pour une application existante.

- [x] 14.1 `crud_kit.admin.enabled` (`true` par défaut) : à `false`, aucune route du back-office n'existe (404, pas un refus). Un seul chargeur de routes (`CoreRouteLoader`) décide de ce qui est importé ; `config/routes.php` reste le point d'import de l'application.
- [x] 14.2 `crud_kit.api.prefix` (`{route_prefix}/api` par défaut). Les réponses sous ce préfixe ne sont jamais mises en cache, comme celles du back-office.
- [x] 14.3 `crud_kit.password_reset.url` : page du front qui reçoit le jeton (`https://app.example.com/reset?token={token}`) dans les e-mails d'invitation et de mot de passe. Obligatoire sans back-office, vérifié à la compilation.
- [x] 14.4 Environnement de test `test_headless`, tests, doc (`docs/headless.md`), CHANGELOG.

### Étape 15 : connexion et comptes par l'API (branche `step-15-api-auth`)

- [x] 15.1 2FA à la place du mot de passe : un compte avec le 2FA entre avec son e-mail et un code (application ou secours), sur le web comme par l'API. Le mot de passe seul ne suffit jamais : il mène à l'étape du code. `crud_kit.two_factor.require_password: true` exige toujours mot de passe + code. Un code seul est plus faible (6 chiffres) : 5 essais par quart d'heure et 20 par jour et par compte, un code ne sert qu'une fois, et un échec ne dit pas si le compte a le 2FA.
- [x] 15.2 `crud_kit.api.auth` (désactivé par défaut) : `POST /login` donne un jeton de connexion (table `core_api_token`, colonne `login`), `POST /account/logout` le révoque. Un changement de mot de passe révoque les jetons de connexion, pas les jetons personnels.
- [x] 15.3 Mot de passe oublié, et inscription (`api.auth.registration`) : l'adresse seule est demandée, le lien reçu sert à choisir le mot de passe. Même réponse que l'adresse soit connue ou non ; aucun rôle donné.
- [x] 15.4 Mon compte : profil, langue, mot de passe, jetons, autres sessions, 2FA. Ce qui touche à la sécurité du compte demande un jeton de connexion, pas un jeton personnel.
- [x] 15.5 Tests, doc, CHANGELOG (migration : colonne `login`).

### Étape 16 : le back-office par l'API (branche `step-16-admin-api`)

- [x] 16.1 `crud_kit.api.admin` (désactivé par défaut) : rôles, rôles de la configuration, permissions, utilisateurs et invitations, sous la permission `core.security.manage` et avec les garde-fous de `SecurityManager` ; journal d'activité.
- [x] 16.2 Actions groupées des resources (`POST /{resource}/bulk`), avec le droit vérifié sur chaque élément.
- [x] 16.3 Ces routes dans l'OpenAPI, filtrées selon les droits. Tests, doc, CHANGELOG.
- Hors périmètre : les widgets du tableau de bord (leurs données sont faites pour Twig), le thème et le menu (affaire du front).

### Étape 17 : impersonation (branche `step-17-impersonation`)

- [x] 17.1 Permission `core.user.impersonate`, à `ROLE_SUPER_ADMIN` seul par défaut, attribuable à d'autres rôles. Jamais vers soi-même, un compte désactivé, un super admin, quelqu'un qui gère les droits ou qui a un rôle que l'auteur n'a pas, et jamais depuis une impersonation. Vérifié à chaque requête.
- [x] 17.2 Back-office : bouton sur la page d'un utilisateur (POST, CSRF), bandeau visible sur toutes les pages avec « Revenir à mon compte ». API : un jeton court, lié à l'utilisateur et à son auteur, refusé dès que l'auteur perd le droit.
- [x] 17.3 Pendant l'impersonation, rien de ce qui touche à la sécurité du compte (mot de passe, 2FA, jetons, sessions). Le journal d'activité garde les deux identités, le début et la fin.
- [x] 17.4 Point d'accroche `ImpersonationPolicyInterface` : le core l'appelle après ses propres règles, avec le code saisi. L'application le remplace (`#[AsAlias]`) pour exiger l'accord de l'utilisateur. Un voter ne suffirait pas : avec la stratégie par défaut de Symfony, il peut accorder mais pas bloquer.

### Étape 18 : chiffrer les données personnelles (branche `step-18-encryption`)

- But : créer des applications sans pouvoir voir les données des gens ni les relier à quelqu'un. Décidé le 29/12/2026 : l'application est hébergée tantôt par un client, tantôt par nous. Client : clé et hébergement chez lui, sans accès pour nous (cette étape). Nous : chiffrement de bout en bout des données métier (étape 19), car avec la clé sur le serveur, l'hébergeur peut toujours lire.
- [x] 18.1 Option `crud_kit.encryption`, désactivée par défaut : e-mail et secret 2FA chiffrés avec le composant KeyManagement de Symfony 8.2 (expérimental, hors promesse de compatibilité). Une empreinte à clé (`email_index`) porte l'unicité et sert à toutes les recherches de compte (`UserLookup`).
- [x] 18.2 Copies en clair retirées : journal (auteur par identifiant, ni IP, ni libellé, ni valeur chiffrée), sessions, limiteurs, journaux de Symfony (`getUserIdentifier()` rend l'identifiant, avec ou sans l'option).
- [x] 18.3 Liste des utilisateurs : recherche par adresse entière, plus de tri par e-mail. Une resource qui cherche, trie ou filtre une propriété chiffrée est refusée à la compilation.
- [x] 18.4 Reprise de l'existant : `core:encryption:encrypt-existing` (utilisateurs et colonnes texte `#[Encrypted]` de l'application) et `core:audit:anonymize`.
- [x] 18.5 `docs/encryption.md` : clé hors de l'application, migration, limites.
- Nom et prénom sont dans l'entité de l'application, qui pose `#[Encrypted(key: 'app')]` elle-même.

### Étape 19 : coffre, chiffrement de bout en bout en option (branche `step-19-end-to-end`)

Décidé le 29/12/2026 : seule la personne qui saisit lit ses données. Elle peut mandater quelqu'un pour les lire, et cela ne peut venir que d'elle.

- [x] 19.1 Option `crud_kit.vault`, désactivée par défaut. Tout le chiffrement se fait dans le navigateur (WebCrypto, `assets/scripts/vault/crypto.js`, sans dépendance). Le serveur ne reçoit ni la phrase secrète, ni une clé en clair.
- [x] 19.2 Clés : une paire RSA-OAEP par personne et une clé AES-GCM pour ses données. Ses secrets sont enveloppés par une phrase secrète (PBKDF2, 600 000 tours), différente du mot de passe, et par un code de secours affiché une fois.
- [x] 19.3 Mandat : le mandataire donne son code (empreinte de sa clé publique), la personne le saisit, son navigateur vérifie que la clé reçue du serveur y correspond puis lui enveloppe ses clés. Lecture seule, date de fin possible. Retrait : accès supprimé et nouvelle clé pour la suite.
- [x] 19.4 Champ `#[Sealed]` et `SealedType` : le serveur refuse un texte en clair, une valeur scellée par un autre, et une ancienne clé. Ni recherche, ni tri, ni filtre, ni valeur dans le journal.
- [x] 19.5 Back-office (page « Mon coffre », déverrouillage, affichage) et API (`/account/vault`), fermés pendant une impersonation.
- [x] 19.6 Tests PHP de chaque refus, tests du chiffrement avec Node, parcours complet dans un vrai navigateur. Doc `docs/vault.md`.
- Limites à écrire : phrase et code de secours perdus, données perdues ; un mandataire a pu garder ce qu'il a lu ; l'hébergeur sert le JavaScript, donc la promesse tient contre la lecture de la base, pas contre un hébergeur qui piégerait la page.

### Étape 20 : audit de sécurité complet (en dernier, quand tout le reste est fini)

- [x] 20.1 Tout le projet : authentification, 2FA, jetons, impersonation, droits, API, formulaires, requêtes, en-têtes, e-mails, chiffrement, maker, dépendances, CI, configuration demandée à l'application. Rapport des risques classés par gravité, avec preuve et correctif. Rapport : `docs/security-audit.md`.
- [x] 20.2 Limiter les listes aux éléments de chaque personne : étape 21.

### Étape 21 : à chacun ses éléments (branche `step-21-own-items`)

Décidé le 29/12/2026 : les listes ne montrent que les éléments de la personne.

- [x] 21.1 `#[Owner]` sur l'association vers l'utilisateur, lu à la compilation. Le core pose le propriétaire à la création.
- [x] 21.2 `ItemOwnership` applique la règle à toutes les lectures du core : listes, compteurs, pages, actions en masse, tableau de bord, filtres, autocomplétion, `EntityType`. Super admin compris. Sans utilisateur, rien.
- [x] 21.3 Les personnes mandatées par le coffre lisent sans modifier. Une impersonation n'hérite pas de ces mandats.
- [x] 21.4 Le journal d'activité ne garde ni nom ni valeur de ces éléments.
- [x] 21.5 Tests de chaque contournement, API et back-office. Doc `docs/extending.md`.

### Étape 22 : 2FA protégée par défaut (branche `step-22-two-factor-default`)

- [x] 22.1 Un code remplace le mot de passe seulement avec `crud_kit.encryption`. Sans elle, les deux sont demandés, sauf `require_password: false` écrit exprès.

### Étape 23 : passage sur les performances et la simplicité (branche `step-23-performance`)

- [x] 23.1 Mesures sur 200 000 lignes : 2 à 5 requêtes et moins de 25 ms par page, hors recherche (0,4 s sans index adapté) et pages très lointaines (0,3 s). Doc « Large tables ».
- [x] 23.2 `QueryBudgetTest` : nombre maximum de requêtes par page, back-office et API.
- [x] 23.3 `ItemFinder` : une seule lecture des éléments pour le back-office et l'API. Le maker ne crée plus d'index inutile sur les champs cherchés.
- Publié en 2.0.1.

### Étape 24 : changer toutes les clés (branche `step-24-key-renewal`)

Décidé le 29/12/2026 : pouvoir repartir de clés neuves après la compromission d'un serveur, et l'écrire dans la doc.

- [x] 24.1 Coffre : « Renouveler mon coffre ». Le navigateur fait une nouvelle paire, de nouvelles clés, une nouvelle phrase et un nouveau code (`POST /account/vault/renew`, une transaction). Les anciennes clés restent, emballées par la nouvelle, le temps de rechiffrer.
- [x] 24.2 `POST /account/vault/reseal` : le serveur liste les valeurs `#[Sealed]` encore sous une ancienne clé, le navigateur les rend rechiffrées, par lots. Une coupure ne perd rien, on reprend. Une ancienne clé n'est supprimée que lorsqu'aucune valeur ne s'en sert.
- [x] 24.3 Les accès donnés et reçus s'arrêtent : ceux qui laissaient lire cette personne changent de clé avant d'écrire à nouveau (mécanisme des accès terminés).
- [x] 24.4 `core:encryption:rotate-key` : rechiffre toutes les colonnes `#[Encrypted]` avec la nouvelle clé maître et recalcule les empreintes d'adresses. Reprend après une coupure, ne supprime jamais l'ancienne clé.
- [x] 24.5 `core:user:close-sessions` : ferme toutes les sessions et tous les jetons, et peut oublier mots de passe et 2FA.
- [x] 24.6 `docs/incident.md` : la marche à suivre, dans l'ordre. Le renouvellement des coffres vient en dernier, sur un serveur sain.
- [x] 24.7 Audit de l'ensemble, une fois la toolbox branchée dessus : sécurité, performances, qualité (`docs/security-audit.md`).
- Publié en 2.1.0.

### Étape 25 : animations plus douces (branche `step-25-motion`)

Demandé le 30/12/2026 : reprendre dans le back-office le mouvement de la toolbox.

- [x] 25.1 Tokens `--core-speed`, `--core-speed-move` et `--core-ease`, à zéro avec `prefers-reduced-motion`.
- [x] 25.2 `components/motion.css` : appui sur les boutons, ouverture et fermeture des modales, du menu et des panneaux, sans script.
- Publié en 2.2.0.

### Étape 26 : couleurs des actions (branche `step-26-action-colours`)

Demandé le 30/12/2026 : un fond coloré sur les boutons d'action, cohérent partout.

- [x] 26.1 Quatre tons partagés par les boutons, les actions de ligne et les entrées de menu : rouge (supprime, met fin à la session), ambre (ferme, demande de l'attention), vert (ouvre), bleu doux (modifie, consulte). Texte coloré au repos, fond au survol. Contraste d'au moins 5,5 dans les deux thèmes.
- [x] 26.2 « Verrouiller mon coffre » dans le menu de la personne, quand il est ouvert.
- Publié en 2.3.0.

### Version 2.0.0 (branche `release-2.0.0`)

- [x] CHANGELOG avec les étapes de mise à jour depuis la 0.1, recette Flex sous `2.0`.
- [x] Merge requests des étapes 14 à 22 fusionnées dans l'ordre, puis tag `v2.0.0` sur `main`.

## Dépôt, CI et langues
- Dépôt `git@gitlab.com:modules9222652/core.git` (vide pour l'instant, accessible via `glab`) : `git init`, remote `origin`, branche `main`, puis une branche par étape avec une merge request.
- CI sur GitLab (`.gitlab-ci.yml` qui lance `make qa` et les tests), avec un miroir GitHub pour la publication sur Packagist.
- Interface traduite en anglais (langue par défaut, clés de traduction en anglais) et en français.
