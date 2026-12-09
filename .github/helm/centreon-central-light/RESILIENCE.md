# Campagne de résilience : central léger sur k3d (2026-11-30)

Release `gls`, namespace `gls-central`, cluster k3d `centreon-helm` (1 server, 1 agent). Chart `centreon-central-light` 0.1.0-mon215451.1, web 09d75e4c60, collect d8b55845b4.

**Banc de test**
- Supervision : 3 hôtes SNMP (`snmp-a`, `snmp-b`, `snmp-c`) vers le simulateur omnisim. Chaque hôte a un Service ExternalName dans `gls-central` et 3 services (Cpu, Load, Memory), checkés toutes les minutes.
- Découverte : un provider de découverte d'hôtes « stub » (fixture e2e) et les règles de découverte de services du pack Linux SNMP.

**Mesures**
- Web : `platform/versions` toutes les secondes, et une API authentifiée par token. Pour la session UI, PHPSESSID avec `internal.php` et `main.get.php`.
- Temps réel : `services.last_check`.
- Pertes de données : lignes `data_bin` par minute, et trous dans un fichier RRD (`rrdtool fetch`).
- cbd : `/v1/pollers` (connexion et tls).

Une pression mémoire sur le PC a interrompu une fois les sondes de fond. Les groupes 4 à 8 ont donc été mesurés avec des commandes courtes.

## 1. Suppression de pods (`kubectl delete`, puis `--force`)

| Pod | Attendu | Observé | Coupure web | Données perdues | Correctif / limite |
|---|---|---|---|---|---|
| fpm (1 sur 2) | pas de coupure | Ready en 17 s / 19 s | 0 s | non | — |
| httpd (1 sur 2) | pas de coupure | Ready en 8 s / 3 s | 0 s | non | — |
| autodiscovery-worker | redémarre | Ready en 23 s / 23 s | 0 s | non | — |
| rrdcached | redémarre | Ready en 5 s / 5 s | 0 s | non (RRD sans NaN) | — |
| valkey | sessions perdues | Ready en 8 s / 6 s. **Session UI perdue** : retour au login, `internal.php` en 401. Les tokens API et l'API v2 avec cookie survivent (session reconstruite depuis la base) | 0 s | sessions UI | **Ajouté :** `valkey.persistence` (AOF sur PVC). Session conservée au redémarrage ; un 401 passager une fois sur deux essais |
| cbd | l'engine se reconnecte | Ready en 12 s / 5 s, reconnexion immédiate | 0 s | non | — |
| central-engine | rétention conservée | Ready en 18 s / 16 s. Les checks reprennent 1 à 6 min plus tard, et les plugins sont réinstallés par apt (~25 s) | 0 s | aucun résultat produit pendant 1 à 6 min par redémarrage (Cpu de snmp-b/c sans résultat de 17:17 à 17:30 sur 2 redémarrages) | Produit : voir « Rétention de l'engine » et « Plugins » |
| db | coupure courte | Ready en 6 s / 3 s | 2 × 500, puis 1 timeout | non | — |

## 2. Crash dans le conteneur (kill -9 du PID 1 depuis le nœud)

| Processus | Attendu | Observé | Coupure web | Données perdues | Correctif / limite |
|---|---|---|---|---|---|
| centengine | redémarrage du conteneur | Ready en 13 s | 0 s | aucun résultat pendant 1 à 6 min (étalement des checks) | idem 1 |
| cbd | idem | Ready en 3 s | 0 s | non | — |
| php-fpm master | idem | Ready en 15 s | 0 s | non | — |
| httpd | idem | Ready en 3 s | 0 s | non | — |

## 3. Crash pendant une opération

| Cas | Attendu | Observé | Données perdues | Correctif / limite |
|---|---|---|---|---|
| cbd tué pendant un export REST | erreur, jamais bloqué | 409 en 1 s : « central broker remote API could not be reached ». Le nouvel essai passe (204, APPLIED) | non | — |
| worker tué pendant un scan de services manuel | pas de scan bloqué en `running` | Au redémarrage du worker, le scan passe en `failed` « interrupted by a worker stop » (17 s). Un nouveau scan va au bout | non | — |
| worker tué pendant un job de découverte d'hôtes | reprise | Le nouveau worker reprend le polling de la requête déjà soumise, et le job se termine | non | Un programme hors liste blanche est refusé par le poller (« REJECTED: program not in the allow-list ») |
| pod du Job install tué | relance, idempotence | **Avant correctif :** le Job passe en Failed (`backoffLimit: 0`). Les nouveaux pods fpm, worker et config-delivery attendent le marqueur indéfiniment, et relancer le même upgrade ne relance pas le Job. Supprimer le Job puis relancer l'upgrade donne une install idempotente (« already installed », marqueur écrit). **Après correctif :** relance automatique, Complete en 35 s | non | **Corrigé :** `backoffLimit: 3` |
| pod du Job config-delivery tué | relance | relance automatique (failed=1, succeeded=1), config livrée | non | — |
| engine tué (SIGKILL) pendant un export | erreur claire | 409 « poller disconnected during the deployment ». Engine revenu en 56 s (backoff de kubelet après plusieurs kills). Le nouvel essai passe (204) | non | — |

## 4. Perte de nœud

Toutes les PVC local-path en RWO sont sur `agent-0` : db, `broker-etc`, `broker-certs`, `broker-state`, `engine-etc`, `engine-state`, journal rrdcached et `valkey-data`.

| Cas | Attendu | Observé | Coupure web | Données perdues | Correctif / limite |
|---|---|---|---|---|---|
| `docker stop agent-0` (brutal), 8 min | les singletons restent Pending | Web en 500 pendant toute la panne. Au bout de 5 min 45, éviction des pods par le taint manager ; seul le worker (sans PVC locale) est replanifié sur server-0. Tout est Ready 40 s après le retour du nœud | ~9 min (toute la panne) | aucune donnée produite pendant la panne. Au redémarrage, l'engine rejoue une rétention vieille de 50 min | Limite local-path : un singleton ne quitte jamais son nœud. Voir « Rétention de l'engine » |
| `kubectl drain agent-0` | Pending, puis retour | Drain fait en 23 s (aucun PDB). db, cbd, engine, rrdcached et valkey en Pending : « didn't match PersistentVolume's node affinity ». L'engine s'arrête proprement et sauve sa rétention. Tout est Ready 17 s après `uncordon` | toute la durée du drain | non | Idem |
| arrêt de server-0 (control plane), 2 min | ? | Web coupé (traefik, coredns, fpm et httpd y tournaient). L'engine, cbd et la db continuent de tourner sur agent-0, mais les checks passent en UNKNOWN faute de DNS (« SNMP Session: unable to create »). Web en 200 82 s après le redémarrage | ~3 min 30 | non (fausses alertes UNKNOWN) | Après le retour, fpm et httpd ne se rééquilibrent pas : toutes leurs répliques restent sur un seul nœud |

## 5. Réseau

| Cas | Attendu | Observé | Données perdues | Correctif / limite |
|---|---|---|---|---|
| coupure engine → cbd pendant 4 min (NetworkPolicy en egress) | rejeu de la file cbmod | Une NetworkPolicy ajoutée ne coupe pas un flux BBDO déjà établi (conntrack) : il a fallu redémarrer cbd. Pendant la coupure, les checks restent OK et la file cbmod est en mémoire. L'engine se reconnecte 58 s après la levée de la coupure (backoff). `data_bin` est complet sur toutes les minutes coupées | non | La file ne passe sur disque qu'au-delà de 100 000 événements (`muxer.cc`). Un arrêt brutal de l'engine pendant une coupure perd la partie en mémoire |
| coupure fpm → cbd:8099 pendant un export | NOT_CONNECTED ou TIMEOUT | 409 en 1 s : « remote API could not be reached ». Le nouvel essai passe | non | — |

Un premier essai de 5a a été invalidé : la règle n'autorisait que l'UDP 161, alors que le Service omnisim cible le port 1161 du pod.

## 6. Ressources

| Cas | Attendu | Observé | Coupure | Données perdues | Correctif / limite |
|---|---|---|---|---|---|
| OOMKill de fpm (limite 160 Mi, 12 clients en parallèle) | redémarrage | Les 2 fpm sont OOMKilled 2 fois, avec reprise automatique. 37 × 503 et 1 timeout pendant les redémarrages. 19 × 409 « superseded by a newer deployment » sur les exports concurrents (le dernier gagne) | partielle, quelques secondes | non | Le chart ne pose pas de limite mémoire par défaut. Une limite doit couvrir `pm.max_children` × `memory_limit` (256 M) |
| PVC rrd plein | comportement de cbd | **Non réalisé.** local-path et shared-path n'appliquent pas la taille du PVC (le PVC de 1 Gi voit les 860 Go du disque de l'hôte) : le remplir remplirait le disque du PC | — | — | À tester sur une classe avec quota (EBS, Longhorn). Sur local-path, ce qui grossit remplit le disque du nœud |

## 7. Redémarrage complet (`k3d cluster stop`, puis `start`)

| Attendu | Observé | Coupure | Données perdues | Limite |
|---|---|---|---|---|
| retour sans action manuelle, rétention et CA conservés | Retour sans action manuelle : web en 200 après 56 s, tout Ready après 62 s. CA de cbd inchangé, Central en `tls=True`. **Rétention non sauvée** : `k3d cluster stop` n'arrête pas l'engine proprement, donc l'état rejoué est celui de la sauvegarde précédente | durée de l'arrêt + 1 min | état temps réel ancien jusqu'aux nouveaux checks | voir « Rétention de l'engine » |

## 8. Upgrade et rollback sous charge

| Attendu | Observé | Coupure | Données perdues |
|---|---|---|---|
| rolling update avec web en 200 partout, puis rollback | `helm upgrade` (`fpm.extraEnv`), puis `helm rollback` : 74 sondes sur 74 en 200 (anonymes et authentifiées), variable appliquée puis retirée | 0 s | non |

À noter avec Helm 4 (server-side apply) :
- une valeur d'env passée avec `--set` est envoyée en entier et l'upgrade échoue : utiliser `--set-string` ;
- après un `kubectl set` manuel, l'upgrade est en conflit de field manager : il faut `--force-conflicts` et retirer à la main les champs que le chart ne gère pas.

## Correctifs appliqués au chart

- **Job install en `backoffLimit: 3`** : un Job tué est relancé (install idempotente), alors qu'avant le rollout restait bloqué indéfiniment. Retesté.
- **NetworkPolicy de valkey ouverte au Job install** : sans elle, `session_start()` échoue dans `installBakedModules.php` et PHP écrit le `session.save_path` de valkey, mot de passe compris, dans les logs. Retesté : plus de warning.
- **`valkey.persistence`** : AOF (fsync toutes les secondes) sur le PVC `<release>-valkey-data`. Désactivé par défaut (comme le compose), activé dans `values-k3d.yaml`. Retesté.
- **Avant la campagne :** `/etc/centreon-broker` partagé entre cbd et l'engine, et CronJobs réintroduits.
- **Après la campagne (2026-12-09) :** l'engine ne partage plus aucun volume avec cbd. Il a son PVC `engine-broker-etc` et récupère la CA par l'API web ; cbd écrit lui-même sa config. La podAffinity vers cbd et l'init container `wait-ca` sont retirés : l'engine n'est plus lié au nœud de cbd, seulement au nœud de ses propres PVC (`engine-etc`, `engine-broker-etc`, `engine-state`). Les mesures ci-dessus ont été faites avec l'ancien placement.
  - Retesté sur k3d (réinstallation propre, PVC supprimées) : CA récupérée par l'API web (un 503 au démarrage, réessayé, puis écrite), aucune PVC commune entre l'engine et cbd, Central en `tls=True`, export APPLIED avec `central-broker.json written` puis rechargement de cbd, CronJobs et worker OK.
  - Restart du pod engine : Central reconnecté en 14 s. Restart du pod cbd : reconnecté en 16 s. `k3d cluster stop`/`start` : tout Ready en 35 s, web en 200. Aucune action manuelle. Les autres scénarios n'ont pas été rejoués.

## Répartition fpm / httpd (ajoutée le 2026-12-01, puis retestée)

Ajouts au chart :
- PDB `minAvailable: 1` sur fpm et httpd quand ils ont plusieurs répliques (`podDisruptionBudget.enabled`) ;
- spread par nœud avec `whenUnsatisfiable` configurable (`ScheduleAnyway` par défaut, `DoNotSchedule` dans `values-k3d.yaml`) et `matchLabelKeys: [pod-template-hash]` ;
- anti-affinité préférée par nœud ;
- `preStop` de 5 s sur httpd ;
- requests et limits proposées en commentaire pour fpm, httpd et le worker.

| Cas | Observé | Coupure |
|---|---|---|
| rollout (upgrade du chart) | **Premier essai :** les 2 fpm et les 2 httpd sur server-0, parce que le spread comptait aussi les pods de l'ancienne révision, et une 502 au remplacement d'httpd. **Après `matchLabelKeys` et `preStop` :** 1 fpm et 1 httpd par nœud | 0 sur 34 sondes |
| drain de server-0 (aucun singleton) | Drain en 9 s, le PDB laisse une réplique sur agent-0. Les remplaçants restent en Pending (`DoNotSchedule`, nœud cordonné) et se placent dès l'`uncordon` | 0 sur 19 sondes |
| drain d'agent-0 (singletons) | Le PDB est respecté : une réplique fpm/httpd reste sur server-0. db, cbd, engine, rrdcached et valkey passent en Pending (PV liés au nœud). Tout est Ready 41 s après l'`uncordon` | API en 500 et pages en timeout pendant toute la durée du drain : `index.php` attend la base (`SQLSTATE[HY000] [2002]` dans fpm), pas le PDB |

Le scheduler ne déplace pas les pods déjà lancés : le rééquilibrage après le retour d'un nœud se fait avec un descheduler (`RemovePodsViolatingTopologySpreadConstraint`) ou un `rollout restart` (voir le README).

## Limites restantes

- **Perte de nœud des singletons :** avec local-path, db, cbd, engine, rrdcached et valkey ne peuvent pas changer de nœud. L'engine n'est plus forcé sur le nœud de cbd : chacun reste sur le nœud de ses propres PVC. En production, il faut une classe RWO détachable (EBS dans une seule AZ, ou Longhorn) et une base externe (`database.bundled=false`). La coupure dure alors le temps de l'éviction (~5 min) plus le rattachement.
- **Limites mémoire de fpm :** pas de valeur par défaut. Les valeurs proposées sont à ajuster selon le pic observé (`pm.max_children` 30 × `memory_limit`).
## Bugs et limites produit (non corrigés)

- **Rétention de l'engine :** `retention_update_interval=60` (minutes), délivré par le web. Après un arrêt brutal (crash, perte de nœud, `k3d cluster stop`), l'engine rejoue un état vieux de jusqu'à 60 min : `services.last_check` est revenu en arrière (17:18 au lieu de 17:30 et plus). Une valeur bien plus basse est à prévoir pour les conteneurs.
- **Reprise des checks lente :** `use_retained_scheduling_info=1` et `max_service_check_spread=15` étalent les premiers checks sur plusieurs minutes après chaque redémarrage.
- **Plugins :** ils sont réinstallés par apt à chaque nouveau conteneur engine (~25 s, et `packages.centreon.com` doit être joignable), parce que les paquets ne sont pas persistés.
- **Fuite du mot de passe valkey :** `installBakedModules.php:34` lance une session. Si valkey est injoignable, PHP écrit `session.save_path`, donc `auth=<mot de passe>`, dans les logs (contourné côté chart par la NetworkPolicy).
- **`config_version` vide après un redémarrage de cbd :** après un restart du pod cbd ou un `k3d cluster stop`/`start`, `/v1/pollers` renvoie le Central avec un `config_version` vide jusqu'au prochain export. Un restart de l'engine seul ne le remplit pas : seul un déploiement le renseigne. Les données continuent de passer (`instances.last_alive` à jour), et le web ne lit pas ce champ.
- **File cbmod :** elle ne passe sur disque qu'au-delà de 100 000 événements. La partie en mémoire est perdue en cas d'arrêt brutal pendant une coupure.

## Incident pendant la campagne

Le warning PHP ci-dessus a affiché une fois le mot de passe valkey du cluster de test dans une sortie de console pendant la campagne. Une rotation de ce mot de passe a été proposée.
