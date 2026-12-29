# Audit de sécurité

Décembre 2026, sur tout le code du bundle (étapes 1 à 19). Lecture du code, attaques écrites en tests, puis correction. `tests/Functional/Security/HardeningTest.php` rejoue ces attaques, qui réussissaient toutes sur l'ancien code. Deux corrections ont un test plus étroit : la modification en masse (`EncryptedFieldTest`, à la compilation) et les adresses IPv6 (`ClientIpTest`, le calcul du réseau seulement).

Ce n'est pas un test d'intrusion par un tiers, et l'audit ne couvre ni l'application qui utilise le bundle, ni son serveur.

## Failles corrigées

| Gravité | Faille | Ce qu'un attaquant pouvait faire | Correction |
|---|---|---|---|
| Haute | Lien de réinitialisation bâti sur l'en-tête `Host` | Demander une réinitialisation pour quelqu'un avec un faux `Host` : l'e-mail officiel pointait vers le site de l'attaquant, qui recevait le jeton au clic | L'adresse vient de `framework.router.default_uri`, ou de la requête si `trusted_hosts` est réglé. Sinon, erreur |
| Haute | 2FA activable dans le back-office sans mot de passe | Avec une session laissée ouverte, brancher sa propre application, puis se connecter avec le seul code. Le propriétaire était enfermé dehors | Mot de passe demandé, comme dans l'API |
| Haute, si un rôle inclut `ROLE_SUPER_ADMIN` | Élévation de privilège | Un gestionnaire de la sécurité s'attribuait un rôle placé au-dessus du super admin dans `role_hierarchy` | Tout rôle qui inclut le super admin est réservé au super admin : attribution, héritage, modification, suppression |
| Moyenne | Droit d'impersonation attribuable par un gestionnaire | Se donner le droit d'utiliser le compte des autres | Réservé au super admin, comme la gestion de la sécurité |
| Moyenne | Essais illimités depuis une session ouverte (back-office) | Deviner le mot de passe actuel, ou le code qui désactive la 2FA | 5 essais par quart d'heure, règle commune avec l'API (`IdentityCheck`) |
| Moyenne | Réponse plus lente, ou en erreur, pour une adresse connue | Savoir qui a un compte par « mot de passe oublié » ou l'inscription | L'envoi se fait après la réponse (`AfterResponse`), sous PHP-FPM ou FrankenPHP. Avec un serveur qui attend la fin du script, l'écart de durée reste |
| Moyenne | Droits gardés en cache sans limite de durée | Avec plusieurs serveurs, un droit retiré restait valable sur les autres | Relus au moins chaque minute |
| Basse | Valeur scellée modifiable en masse | Écraser les données scellées des autres avec `bulkEdit()` | Refusé à la compilation |
| Basse | Code 2FA réutilisable à la deuxième étape | Rejouer un code vu, pendant sa validité, avec le mot de passe | Chaque code sert une fois |
| Basse | Connexions API conservées quand la 2FA change dans le back-office | Garder un accès ouvert | Elles prennent fin |
| Basse | Limites par adresse IPv6 | Changer d'adresse dans son propre réseau pour obtenir de nouveaux essais (API, réinitialisation) | Un réseau /64 compte pour un client |
| Basse | Identifiant d'une connexion ratée écrit tel quel | Lire dans le journal un mot de passe tapé dans le mauvais champ | Seules les adresses e-mail sont écrites |
| Basse | Codes de secours de 50 bits, simple SHA-256 | Les retrouver par calcul après une fuite de la base | 16 caractères (79 bits). Les anciens restent valables : à régénérer |

Corrigé pendant l'étape 17 : `egulias/email-validator` 4.0.5 (injection SMTP, GHSA-gqww-hx7q-rvqm). La version publiée 0.1.7 du bundle permet encore de l'installer.

## Risques restants, à décider

1. **Secret 2FA en clair dans la base (haute, configuration par défaut).** Un code remplace le mot de passe : qui lit la base, ou une sauvegarde, calcule les codes et ouvre ces comptes. Activer `crud_kit.encryption`, ou `two_factor.require_password`. Conseillé : les deux pour des données sensibles.
2. **Une liste montre tous les éléments (haute pour une application où chacun a ses données).** Les droits portent sur la ressource, et un voter de l'application filtre chaque élément ouvert, mais ni la liste, ni sa recherche, ni ses compteurs, ni l'autocomplétion, ni l'API ne se limitent aux éléments de la personne. Le coffre cache les valeurs scellées, pas les titres, les dates ni l'existence des éléments. Il manque un point d'extension qui filtre la requête.
3. **L'hébergeur sert le JavaScript du coffre.** Il ne lit pas la base, mais pourrait modifier la page pour capter la phrase secrète. Pour s'en protéger : hébergement chez le client, ou front livré séparément.
4. **Texte forgé pour un mandataire.** Le coffre garantit la confidentialité, pas l'auteur : un serveur malveillant peut montrer à un mandataire un texte que le propriétaire n'a pas écrit. Il ne peut pas lire le vrai.
5. **Composant expérimental.** `symfony/key-management`, utilisé par `crud_kit.encryption`, peut changer sans préavis.

## Vérifié, sans problème trouvé

- Injection SQL : champs de tri, de recherche et de filtre en liste blanche, valeurs en paramètres, jokers `LIKE` échappés.
- XSS : aucun `|raw`, aucun `innerHTML`, CSP avec nonce sans `unsafe-inline`.
- CSRF : jeton sur chaque changement par la session. L'API n'accepte que le jeton de l'en-tête.
- Droits : refus par défaut, actions en masse vérifiées élément par élément.
- Jetons d'API et de réinitialisation : 256 bits aléatoires, seule leur empreinte est stockée, usage et durée limités.
- Limites d'essais protégées par un verrou : des requêtes simultanées ne les contournent pas.
- Impersonation : jamais vers un gestionnaire ou un compte plus puissant, revérifiée à chaque requête, fermée sur la sécurité du compte et sur le coffre.
- Coffre : aucun secret dans 1 294 requêtes d'un parcours réel sous Chromium ; clé échangée par le serveur détectée.
- Redirections : chemins locaux seulement. Aucun téléversement, aucune requête sortante dictée par l'utilisateur, aucun `unserialize`.
- Dépendances : `composer audit` sans alerte. Historique Git : pas de secret réel (l'ancienne démo ne contenait que des valeurs de développement).

## Avant la mise en production

La liste est dans le [README](../README.md#before-going-live).
