# Carte des concepts — tornado-php-sdk

Une ligne par concept du SDK PHP de l'API publique TornadoAPI. Tous les SDK partagent ces concepts ; seuls les fichiers changent. Petit dépôt : la carte tient en deux fichiers, sans dossier de
fiches. Le code reste la référence ; chaque ligne cite `chemin:ligne`. L'entrée du
dépôt reste [README.md](../README.md).

## Selon la question

| Question | Aller à |
|---|---|
| Qu'est-ce que X ? | la ligne ci-dessous, puis la source citée |
| Ce nom désigne deux choses ? Quel chemin est encore actif ? | [CONTEXT.md](CONTEXT.md) |
| Que touche un changement de X ? | la source citée et ses appelants ; si la question revient, écrire une fiche (voir Règles) |

## Concepts

Relevés sur `main` le 2026-12-05. Univers : `live` actif, `leftover` résiduel, `ghost` non branché.

| Concept | Ce que c'est | Univers | Source |
|---|---|---|---|
| client | Point d'entrée : clé API, URL de base, délais | live | `src/Client.php:48`, `:71` |
| create-job | Création d'un job et ses options (format, résolution, découpe, live, destination) | live | `src/Client.php:117`, `src/JobOptions.php:19` |
| job | Job renvoyé par l'API, avec son statut et ses fichiers | live | `src/Model/Job.php:17`, `src/Client.php:127` |
| job-status | Statuts d'un job et statuts terminaux | live | `src/Model/JobStatus.php:10`, `:32` |
| wait | Attente d'un job ou d'un lot jusqu'à un statut terminal | live | `src/Client.php:142`, `:255` |
| bulk | Création de plusieurs jobs en une requête | live | `src/Client.php:221`, `src/BulkOptions.php:12` |
| batch | Lot : lecture, renommage, démarrage | live | `src/Client.php:244`, `:280`, `:293`, `src/Model/Batch.php:12` |
| metadata | Métadonnées d'une URL, Short YouTube, vidéo d'émission Spotify | live | `src/Client.php:303`, `:311`, `:321`, `src/Model/Metadata.php:13` |
| usage | Consommation du compte | live | `src/Client.php:331`, `src/Model/Usage.php:13` |
| storage | Destination de stockage portée par le job ou par le compte | live | `src/Storage.php:16` |
| errors | Hiérarchie des erreurs par statut HTTP | live | `src/Exception/ApiException.php:16`, `src/Exception/ExceptionInterface.php` |
| retry | Nouvelles tentatives sur 429 et 5xx ; pas de nouvel essai aveugle des écritures (création, lot, retry) après un 5xx | live | `src/Client.php:42` |
| secret | Clé masquée dans les journaux et l'affichage | live | `src/Internal/Secret.php:17` |
| webhook | Vérification et lecture des webhooks | live | `src/Webhook.php:55`, `:72`, `:112`, `:128` |

## Règles

- Quand un concept demande plus qu'une ligne, créer `objects/<slug>.md` à partir du
  modèle de TornadoAPI (`internal-docs/map/_templates/object.md`) et lier la ligne.
- Ce fichier est la source ; `AGENTS.md` en est la copie générée par
  `python3 ../TornadoAPI/scripts/sync_map_entry.py --map-dir map`
  (depuis la racine du dépôt). Ne jamais éditer `AGENTS.md` à la main.
