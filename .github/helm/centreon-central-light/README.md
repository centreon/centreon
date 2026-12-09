# Central léger sans gorgone : chart Helm (PoC MON-215448 / MON-215451)

Portage Kubernetes de la stack docker compose du PoC (central léger sans gorgone). Le chart part de `centreon-central` 26.17.5-mon214850.1 (`oci://registry-dev.int.centreon.com/default/centreon/charts/centreon-central`), réduit aux besoins du central léger.

- **Composants** : db (MariaDB intégrée ou externe), valkey, fpm, httpd, rrdcached, autodiscovery-worker, centreon-broker (cbd) et central-engine. Le job license-ci est optionnel. Les tâches planifiées de Centreon sont des CronJobs.
- **Retiré** : gorgone, les pollers distants, Vault, la migration des anciens volumes.
- **Images** : fixées par digest dans `values.yaml`, comme dans `images.env`.

## Choix de conception

- **Aucun volume partagé entre le web et collect.** Volumes partagés, comme dans le compose :
  - `centreon-rrd` (status, metrics) : fpm, rrdcached et cbd ;
  - `centreon-web` (media, license.d) : fpm, httpd, le worker et license-ci.
  - Sur plusieurs nœuds, ces deux volumes doivent être en ReadWriteMany (`persistence.sharedStorageClass`, `persistence.sharedAccessMode`).
- **Le central-engine est un poller comme les autres** : aucun volume partagé avec cbd, comme dans le compose.
  - Il a son propre PVC `engine-broker-etc` (`/etc/centreon-broker` : config cbmod livrée, `certs/ca.crt`).
  - Sa config arrive seulement par le flux BBDO. La config de cbd (`central-broker.json`) fait partie de l'export du poller central : cbd l'écrit lui-même dans son PVC `broker-etc` quand le déploiement vers son uid passe à APPLIED, puis se recharge.
  - Il récupère la CA de cbd par l'API web (`GET /centreon/api/latest/configuration/pollers/<uid>/broker-ca`, Service `httpd`), avec le token poller `CENTRAL_POLLER_TOKEN`, comme `install.sh`. Le bootstrap réessaie jusqu'à `centralEngine.caFetchTimeoutSeconds` (1200 s) ; la startupProbe laisse ce délai plus 5 min.
  - Le Job install crée ce token, le garde ou le fait tourner. Les répliques fpm ne le reçoivent pas.
  - Plus de podAffinity vers cbd ni d'init container `wait-ca` : l'engine peut tourner sur un autre nœud que cbd.
- **cbd** : un StatefulSet à une réplique. PVC etc (cbd seul), certs (la CA auto-générée est conservée), state et le volume RRD.
  - Le Service `centreon-broker` est en ClusterIP, ports 5669 et 8099.
  - Le Service `centreon-broker-public` expose seulement 5669, en LoadBalancer ou NodePort.
  - `BROKER_TLS_SAN` contient le nom du Service (court, `.svc`, `.svc.cluster.local`) et `broker.publicHost`.
- **Install et répliques** : l'install de l'image fpm ne prend aucun verrou, donc un seul pod s'occupe de la base.
  - Le Job `install` lance l'install ou la mise à jour de la base et des modules, puis écrit le marqueur `options.helm_install_id`.
  - Le Job `config-delivery` attend ce marqueur, puis livre la config du central par l'API cbd.
  - Les répliques fpm (`fpm.replicas`) et le worker attendent aussi le marqueur. Ils ne font que les étapes propres au container (`INSTALL_DB_STEPS=false`).
  - Les Jobs sont relancés quand l'image fpm, la version du chart ou `install.runId` changent.
  - Un Job tué en cours est relancé (`backoffLimit: 3`) : l'install est idempotente.
- **Répliques** : fpm et httpd passent en horizontal (`fpm.replicas`, `httpd.replicas`). cbd, le central-engine, le worker, rrdcached, valkey et la base intégrée restent des singletons.
  - Répartition : une contrainte de spread par nœud (`spread.whenUnsatisfiable`, `ScheduleAnyway` par défaut, `DoNotSchedule` dans `values-k3d.yaml`) et une anti-affinité préférée (`spread.preferredAntiAffinity`).
  - PDB `minAvailable: 1` sur fpm et httpd quand ils ont plusieurs répliques (`podDisruptionBudget.enabled`) : un drain garde une réplique en service.
  - Le scheduler ne déplace jamais un pod déjà lancé. Après le retour d'un nœud, les répliques restent sur l'autre nœud : un [descheduler](https://github.com/kubernetes-sigs/descheduler) (stratégie `RemovePodsViolatingTopologySpreadConstraint`) ou un `kubectl rollout restart` les rééquilibre.
  - Ressources : aucune par défaut. `values.yaml` propose en commentaire des requests et limits pour fpm, httpd et le worker.
- **Perte d'un nœud** : avec un stockage lié au nœud (local-path), les singletons ne peuvent pas redémarrer ailleurs et le central est coupé jusqu'au retour du nœud (voir `RESILIENCE.md`).
  - En production : base externe (`database.bundled=false`) et une classe de stockage RWO détachable (EBS dans une seule AZ, Longhorn...). La coupure se limite alors à l'éviction (~5 min par défaut) et au rattachement du volume.
- **Affinité de session** (`stickySessions`, activée par défaut) : le cache de config généré reste local à chaque fpm (emptyDir), sans partage.
  - L'export de l'UI génère la config (`generateFiles.php`) puis la déplace (`moveFiles.php`) en deux requêtes, qui doivent arriver sur le même fpm.
  - Un cookie sticky (`centreon_lb`) fixe l'httpd de chaque utilisateur. Il est posé par une annotation sur le Service httpd pour traefik, et sur l'Ingress pour ingress-nginx.
  - L'affinité ClientIP du Service fpm fixe ensuite le fpm de chaque httpd.
  - Sans cette affinité, l'export ne tombe pas en erreur : un fpm qui a déjà généré la config pour ce poller renvoie silencieusement ses anciens fichiers.
  - L'export par l'API REST (`generate-and-reload`) se fait en une seule requête et n'est pas concerné.
  - Avec un autre ingress controller, ajoute son annotation de cookie sticky dans `ingress.annotations`.
- **CronJobs** (`cronJobs`) : un CronJob par tâche de `/etc/cron.d/centreon`, sur l'image cron du même build web que fpm, sans gorgone.
  - Actifs : centacl, downtime-manager, event-report-builder, dashboard-builder, token-removal, storage-purge, partitioning. Désactivés : knowledge-synchronizer (il faut un wiki) et send-stats.
  - downtime-manager envoie ses commandes externes à cbd (`POST /v1/commands`) : tous les pollers doivent être sur le canal broker.
  - `concurrencyPolicy: Forbid` et `activeDeadlineSeconds` par tâche. Lancer une tâche à la main : `kubectl create job <nom> --from=cronjob/gls-cron-<tâche>`.
- **Sessions** : valkey ne garde rien par défaut (comme le compose), donc un redémarrage de valkey déconnecte les utilisateurs de l'UI. `valkey.persistence.enabled=true` les conserve (AOF sur un PVC, activé dans `values-k3d.yaml`).
- **Secrets** (`<release>-secrets`) : une valeur fournie dans les values est prioritaire. Sinon le chart garde la clé déjà présente dans le cluster (lookup), ou la génère. Le Secret est conservé à la désinstallation (`resource-policy: keep`).
  - En GitOps (ArgoCD, `helm template`), il n'y a pas de lookup : utilise `secrets.existingSecret`. Il doit contenir `CENTRAL_POLLER_TOKEN` (`<nom>:<valeur>`, sans espace), sinon le Job install et le central-engine ne démarrent pas.
  - `CENTRAL_POLLER_TOKEN` n'est jamais affiché (ni dans les NOTES, ni dans les logs).
- **NetworkPolicy** :
  - 8099 n'est ouvert qu'à fpm, au worker et au CronJob downtime-manager ;
  - 42217 qu'à fpm et cbd ;
  - valkey qu'à fpm et au Job install ;
  - 5669 est ouvert à tous, ou limité par `networkPolicy.bbdoFrom` ;
  - 80 (httpd) est ouvert à tous : l'ingress, et le central-engine qui y récupère sa CA.

## Cluster k3d de test

Deux nœuds (1 server, 1 agent) et un volume Docker monté sur les deux nœuds, qui sert de stockage RWX (classe `shared-path`, voir `docs/k3d/shared-path.yaml`). Commandes lancées depuis la racine du dépôt :

```powershell
docker volume create k3d-centreon-helm-shared
k3d cluster create centreon-helm --servers 1 --agents 1 `
  --registry-config "$HOME\.k3d\registries.yaml" -v "k3d-centreon-helm-shared:/shared@all" `
  -p "80:80@loadbalancer" -p "443:443@loadbalancer" -p "5669:5669@loadbalancer" `
  -p "4317:4317@loadbalancer" -p "162:162/udp@loadbalancer" --wait
kubectl --context k3d-centreon-helm apply -f .github\helm\centreon-central-light\docs\k3d\shared-path.yaml
```

`k3d cluster create` change le contexte kubectl courant : repasse ensuite sur ton contexte habituel.

## Installer

```powershell
cd .github\helm\centreon-central-light
helm upgrade --install gls . -n gls-central --create-namespace `
  --kube-context k3d-centreon-helm -f values-k3d.yaml
kubectl --context k3d-centreon-helm -n gls-central get pods -w
```

- **Accès web** : http://localhost/centreon, par l'ingress traefik sur le port 80 du load balancer k3d.
- **Identifiants** : `admin`. Le mot de passe est dans le Secret `gls-secrets`, clé `CENTREON_API_PASSWORD` ; lis-le toi-même, il n'est jamais affiché.
- **Licence CI** : `values-k3d.yaml` active `licenseCi` (job post-install). Après le premier install, redémarre fpm et le worker :

  ```powershell
  kubectl --context k3d-centreon-helm -n gls-central rollout restart deploy/gls-fpm deploy/gls-autodiscovery-worker
  ```

- **Base externe** : `database.bundled=false`, `database.externalHost`, et `database.tls.*` pour RDS.
- **Valkey externe** : `valkey.enabled=false` et `valkey.external.*`.

## Mettre à jour

```powershell
helm upgrade gls . -n gls-central --kube-context k3d-centreon-helm -f values-k3d.yaml
```

- Change les digests dans `values.yaml` (ou en `--set images.<x>.digest=...`). Ne prends que des digests issus d'un e2e vert.
- fpm met à jour la base et les modules à son redémarrage.
- Changer `broker.publicHost` renouvelle le certificat serveur de cbd au redémarrage. La CA ne change pas, donc les pollers existants restent valides.
- Ne change jamais `APP_SECRET`, `SALT` ni `CENTRAL_POLLER_UID` sur une plateforme existante.
- Depuis une release antérieure au central-engine « poller » (volume `/etc/centreon-broker` partagé avec cbd) : le nouveau PVC `engine-broker-etc` est vide, alors que `engine-etc` garde un `centengine.cfg` livré qui pointe vers l'ancien JSON cbmod. Le bootstrap garde ce `centengine.cfg` et l'engine s'arrête. Supprime le PVC `<release>-engine-etc` (et le pod) avant l'upgrade, ou réinstalle dans un namespace neuf.
- Changer `secrets.centralPollerToken` (ou la clé de l'existingSecret) ne relance pas le Job install : incrémente `install.runId` pour que le nouveau token soit appliqué en base. Le central-engine ne s'en sert qu'au premier démarrage, tant que sa CA n'est pas sur son PVC.

## Ajouter un poller

1. `broker.publicHost` et `broker.publicPort` doivent correspondre à l'adresse que le poller utilise pour joindre `centreon-broker-public`. Ce nom est dans le SAN du certificat cbd.
2. Crée le poller dans l'UI, en type docker. Par l'API, il faut d'abord un token de type `poller` (`POST /administration/tokens`), puis `POST /configuration/pollers` avec `name`, `poller_type: docker`, `address`, `poller_token_name` et `central_address`. `central_address` est l'adresse web que la machine du poller joint (ici `localhost`).
3. Lance la commande d'install générée sur la machine du poller, dans un dossier vide. Elle contient `--channel broker`, l'adresse publique et l'empreinte du CA. Le poller télécharge le CA, vérifie son empreinte, puis se connecte en gRPC TLS sur 5669.
   - La commande contient l'appsecret, le salt et le token en clair : ne la colle pas dans un ticket ni un log.
   - Elle utilise le tag de la branche. Pour fixer le digest, ajoute `--no-start`, mets `ENGINE_TAG=<tag>@sha256:<digest>` dans `.env`, puis lance `docker compose up -d`.
4. Exporte la configuration du poller depuis l'UI.

En k3d, le load balancer publie 5669 sur l'hôte. Un poller Docker sur ce PC utilise donc `host.docker.internal:5669`. Testé le 2026-11-30 : le poller s'est connecté en TLS et son export est arrivé à APPLIED.

## Désinstaller

```powershell
helm uninstall gls -n gls-central --kube-context k3d-centreon-helm
```

Le Secret reste en place, ainsi que le PVC de la base intégrée (`data-db-0`, créé par le StatefulSet). Les autres PVC restent seulement si `persistence.keepOnUninstall=true`. Pour repartir de zéro, supprime le namespace : une ancienne base avec un nouveau CA cbd ou de nouveaux secrets ne fonctionne pas.

## Vérifications

```powershell
helm lint . -f ci\k3d-values.yaml --kube-version 1.29.0
helm template gls . -n gls-central -f ci\k3d-values.yaml | docker run --rm -i ghcr.io/yannh/kubeconform:v0.6.7 -strict -summary -
```

La CI (`.github/workflows/helm.yml`) fait la même chose pour chaque `ci/*-values.yaml`. `ci/k3d-values.yaml` est une copie de `values-k3d.yaml`.

## Résilience

[RESILIENCE.md](RESILIENCE.md) : campagne de résilience (pods, crashs, nœuds, réseau, ressources, upgrade). Banc de test : `docs/resilience/omnisim.yaml` (simulateur SNMP) et `docs/resilience/snmp-hosts.yaml` (noms DNS des hôtes de test).


