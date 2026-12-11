# DevOps Take-Home Tasks

## Overview

A containerized PHP web application that displays the
container hostname and a visit counter stored in MySQL.
The application also provides a database health endpoint.

## Task 1 - Docker Compose

### Technologies

- PHP 8.4
- Apache
- MySQL 8.4
- Docker
- Docker Compose

### Prerequisites

- Git
- Docker Desktop with Docker Compose


### Installation and Usage

From a fresh clone:

```bash
git clone https://github.com/Asaad-Sukhon/devops-task-Asaad.git
cd devops-task-Asaad
cp .env.example .env
```

Edit `.env` locally, using the variable names from `.env.example` and
setting your own database credentials before starting MySQL.
Do not overwrite an existing `.env` or commit credentials to Git.
Keep the same credentials when reusing an initialized database volume.

```bash
docker compose config --quiet
docker compose up -d --build
docker compose ps
```

Open http://localhost:8080 and refresh the page to increment the counter.

```bash
curl -i http://localhost:8080/health.php
```

The health endpoint should return HTTP 200 when MySQL is reachable.
The initialization script is now located at `k8s/base/init.sql` and is
mounted read-only by Compose. MySQL runs initialization scripts when
initializing an empty data directory, not on every restart.

Use `docker compose down` to stop and remove the containers while
retaining the named database volume. Do not add `-v` unless you intend
to delete the database data.

### Persistent Storage

MySQL stores its data in a named Docker volume
called mysql_data.

The visit counter survives container restarts
and container removal and recreation because
the data is stored independently of the containers.

### Testing

The following tests were performed successfully:

- The webpage displays the container hostname.
- Refreshing the webpage increments the visit counter.
- The counter survives container restarts.
- The counter survives container recreation.
- The health endpoint returns HTTP 503 when MySQL stops.
- The health endpoint returns HTTP 200 after MySQL recovers.
- Database credentials are excluded from Git.

### Assignment Questions

#### 1. What is the difference between an image and a container?

A Docker image is a packaged template containing
application code, dependencies and runtime components.

A container is an instance of an image with its own
runtime environment and writable layer.

Multiple containers can be created from the same image.

#### 2. When is the counter lost, and why?

The counter is stored in MySQL using a persistent
Docker volume.

Restarting or recreating the containers does not
delete the counter.

However, running docker compose down -v removes
the named volume and therefore deletes the stored
database data.

The counter can also be lost if the database data
is manually deleted or the volume is destroyed.

#### 3. A password was pushed to Git by mistake.
#### What do you do?

First, revoke or rotate the exposed password immediately.

Remove the password from the source code and store
the replacement securely outside Git.

Remove the sensitive information from Git history
using a tool such as git-filter-repo, and coordinate
the required history rewrite with collaborators.

Update the .gitignore file if necessary and verify
that no other credentials have been exposed.

Deleting the password in a new commit is not enough
because it may still exist in previous commits.

## Task 2 - Kubernetes and GitOps


### Technologies

- Kubernetes
- kind (Kubernetes in Docker)
- kubectl
- Kustomize
- Argo CD
- PHP 8.4
- MySQL 8.4

### Architecture

The PHP application runs as a Kubernetes Deployment
with two replicas.

A Kubernetes Service routes traffic to ready PHP pods.

MySQL runs as a separate Deployment with one replica
and a PersistentVolumeClaim to preserve database data.

A ConfigMap provides non-sensitive configuration,
while a Kubernetes Secret provides database credentials.

Argo CD manages the application using Git as the
source of truth.

### Prerequisites

- Docker Desktop running
- Git
- kind
- kubectl with Kustomize
- Argo CD CLI
- OpenSSL

### Installation and Usage

Run the following commands from the repository root
after cloning the repository.

#### 1. Create the Kubernetes cluster

```bash
kind create cluster --name devops
kubectl config current-context
kubectl get nodes
```

The active context should be kind-devops.

#### 2. Build and load the application image

```bash
docker build -t devops-app:1.1 .
kind load docker-image devops-app:1.1 --name devops
```

The image is loaded directly into the local kind cluster.
An external container registry is not required.

#### 3. Create the application namespace

```bash
kubectl create namespace devops
```

#### 4. Generate database credentials

```bash
mkdir -p secrets

(
  umask 077
  if [ ! -e secrets/k8s.env ]; then
    cat > secrets/k8s.env <<EOF
DB_USER=app_user
DB_PASSWORD=$(openssl rand -hex 24)
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
EOF
  fi
)
```

Create the Kubernetes Secret:

```bash
kubectl create secret generic db-credentials \
  --from-env-file=secrets/k8s.env \
  -n devops
```

The credentials file is excluded from Git.

Kubernetes manifests reference the Secret without
containing the actual passwords.

#### 5. Install Argo CD

```bash
kubectl create namespace argocd

kubectl apply -n argocd --server-side --force-conflicts \
  -f https://raw.githubusercontent.com/argoproj/argo-cd/v3.6.3/manifests/install.yaml
```

Monitor the installation:

```bash
kubectl get pods -n argocd -w
```

Continue once all Argo CD components are ready.

#### 6. Register the Argo CD Application

```bash
kubectl apply -f argocd/application.yaml
```

Argo CD retrieves the Kustomize configuration from
the public GitHub repository and deploys the application.

The application manifests are not manually applied.

#### 7. Verify the deployment

```bash
kubectl get pods -n devops
kubectl get deployments -n devops
kubectl get pvc -n devops
kubectl get applications -n argocd
```

Expected results:

- Two ready PHP replicas.
- One ready MySQL replica.
- MySQL PVC is Bound.
- Argo CD is Synced and Healthy.

#### 8. Access the application

```bash
kubectl port-forward svc/php-app -n devops 8084:80
```

Open:

http://localhost:8084

Database health endpoint:

http://localhost:8084/health.php

Keep the port-forwarding terminal running.

#### 9. Access the Argo CD dashboard

In a separate terminal:

```bash
kubectl port-forward svc/argocd-server -n argocd 8083:443
```

Open:

https://localhost:8083

Username: admin

Retrieve the initial password locally:

```bash
argocd admin initial-password -n argocd
```

### Kustomize

Kustomize combines the Kubernetes manifests and
generates ConfigMaps for application configuration
and the MySQL initialization script.

The rendered manifests can be inspected using:

```bash
kubectl kustomize .
```

### Readiness Probes

Each PHP replica has an HTTP readiness probe that
requests /health.php.

The endpoint returns HTTP 200 when MySQL is reachable
and HTTP 503 when it is unavailable.

Kubernetes excludes unready pods from normal Service
traffic without restarting their containers.

### Persistent Storage

MySQL uses a 1 GiB PersistentVolumeClaim with the
standard storage class.

Database data survives MySQL pod deletion and recreation.

Deleting the PVC or the entire local kind cluster
may result in data loss.

### GitOps and Automatic Synchronization

Argo CD monitors the main branch of the GitHub repository.

Automatic synchronization, pruning and self-healing
are enabled.

During the original Task 2 GitOps experiment, I changed APP_MESSAGE in
the then-current root kustomization.yaml from:

Welcome to Kubernetes!

To:

Successfully deployed using GitOps and Argo CD!

I committed and pushed the configuration change.

Argo CD automatically detected the new Git revision
and synchronized the cluster.

Kustomize generated a ConfigMap with a new content-based
name, causing the affected Deployments to update.

The new message appeared on the webpage without
manually applying the application manifests.

The synchronized Git revision was:

8f78b30e58f572a626130c0ae8f7fcf1f092f724

### Screenshots

#### Argo CD Dashboard

![Argo CD Dashboard](screenshots/agrocd%20dashboard.png)

#### Application after GitOps Synchronization

![Application webpage](screenshots/agrocd.png)

### Failure Experiments

#### Experiment 1 - Delete a PHP Pod

Command:

```bash
kubectl delete pod php-app-8585949546-b94xx -n devops
```

Observation:

Kubernetes automatically created a replacement pod
named php-app-8585949546-sxfg7.

The other PHP pod remained running.

The Deployment returned to two ready replicas.

Explanation:

The ReplicaSet controller continuously maintains
the number of replicas specified in the Deployment.

This demonstrates Kubernetes self-healing.

#### Experiment 2 - Stop MySQL

I temporarily disabled Argo CD automatic synchronization
to prevent immediate recovery during the experiment.

```bash
kubectl patch application devops-app -n argocd \
  --type merge \
  -p '{"spec":{"syncPolicy":{"automated":{"enabled":false}}}}'

kubectl scale deployment mysql --replicas=0 -n devops
```

Observations:

- Both PHP pods became 0/1 Ready.
- The PHP containers remained running.
- The health endpoint returned HTTP 503.
- The database-dependent readiness probes failed.
- Unready pods were excluded from normal Service traffic.

I restored MySQL:

```bash
kubectl scale deployment mysql --replicas=1 -n devops
```

After recovery:

- The health endpoint returned HTTP 200.
- Both PHP replicas became ready again.
- The visit counter was preserved.
- The persistent volume remained unchanged.

Explanation:

Readiness probes prevent unhealthy replicas from
receiving traffic.

The PersistentVolumeClaim preserves database data
independently of the MySQL pod lifecycle.

I re-enabled automatic synchronization:

```bash
kubectl patch application devops-app -n argocd \
  --type merge \
  -p '{"spec":{"syncPolicy":{"automated":{"enabled":true}}}}'
```

#### Experiment 3 - Manually Change Replica Count

Command:

```bash
kubectl scale deployment php-app --replicas=5 -n devops
```

Observation:

Argo CD detected the difference between the live
Kubernetes configuration and the configuration in Git.

The Deployment automatically returned to two replicas.

Argo CD returned to Synced and Healthy.

Explanation:

Git specifies two replicas.

Argo CD self-healing corrects manual configuration
changes and restores the desired state defined in Git.

Unlike Experiment 1, this demonstrates Argo CD
self-healing rather than ReplicaSet self-healing.

### Security

- Database credentials are generated locally.
- Passwords are not hardcoded in the PHP application.
- Credential files are excluded from Git.
- Sensitive values are provided through Kubernetes Secrets.
- Non-sensitive values are provided through ConfigMaps.
- Kubernetes Secret Base64 encoding is not encryption.

### Limitations

This project uses a single-node local Kubernetes cluster
and one MySQL replica.

Application image changes require rebuilding and loading
a new image into kind.

Configuration changes are automatically deployed
through Argo CD.

Persistent storage protects against pod replacement,
but it is not a database backup or protection against
complete cluster deletion.

In the original Task 2 architecture, PHP and MySQL shared a generated
ConfigMap, so a page-message change could trigger both Deployments to
roll out. Phase 2 resolves this by separating application and database
configuration. See the Phase 2 section below.

### Conclusion

This project demonstrates containerization,
persistent storage, Kubernetes orchestration,
health checks, declarative configuration,
GitOps and automated recovery from failures.

## Phase 2 - Environments with Kustomize

### Overview and architecture

I refactored the original Kubernetes manifests into a reusable Kustomize
base and two overlays, `dev` and `prod`, without duplicating the workload
manifests. Each environment has its own namespace, PHP Deployment,
MySQL Deployment, Services, ConfigMaps, database Secret and persistent
storage. The original `devops` environment is retained for compatibility
with Task 2.

```text
GitHub (main)
    |
    +-- Argo CD: devops-app  -> .                 -> devops
    +-- Argo CD: devops-dev  -> k8s/overlays/dev  -> devops-dev
    +-- Argo CD: devops-prod -> k8s/overlays/prod -> devops-prod

All three configurations inherit k8s/base.
Each namespace has its own PHP -> MySQL Service -> MySQL -> PVC.
```

### Repository structure

```text
.
├── app/
├── Dockerfile
├── compose.yaml
├── kustomization.yaml
├── argocd/
│   ├── application.yaml
│   ├── application-dev.yaml
│   └── application-prod.yaml
└── k8s/
    ├── base/
    │   ├── kustomization.yaml
    │   ├── app-deployment.yaml
    │   ├── app-service.yaml
    │   ├── mysql-deployment.yaml
    │   ├── mysql-service.yaml
    │   ├── mysql-pvc.yaml
    │   └── init.sql
    └── overlays/
        ├── dev/
        │   ├── kustomization.yaml
        │   └── resources-patch.yaml
        └── prod/
            ├── kustomization.yaml
            └── resources-patch.yaml
```

The tree shows the main implementation files, not every repository file.

### Environment configuration

| Property | Development | Production |
|---|---|---|
| Namespace | `devops-dev` | `devops-prod` |
| Argo CD Application | `devops-dev` | `devops-prod` |
| PHP replicas | 1 | 3 |
| PHP CPU request | 50m | 200m |
| PHP CPU limit | 100m | 500m |
| PHP memory request | 64Mi | 128Mi |
| PHP memory limit | 128Mi | 256Mi |
| MySQL replicas | 1 | 1 |
| Database | `visits` | `visits` |
| PVC | `mysql-pvc` (1Gi) | `mysql-pvc` (1Gi) |
| Page message | Welcome to the Development Environment! | Welcome to Production - GitOps Update! |

The production message reflects the production-only change experiment.
Resource requests and limits are per PHP container and are illustrative
values for this local project, not production load-tested sizing.

Both overlays use the same PHP image (`devops-app:1.1`) and MySQL image
(`mysql:8.4`). The `replicas` transformer sets the PHP replica count,
`configMapGenerator` with `behavior: merge` overrides the page message,
and `patches` merges the environment-specific resource settings into
the PHP container.

### Configuration and database isolation

The shared base generates three ConfigMaps:

- `app-config`: application page message, used only by PHP.
- `db-config`: database hostname and name, referenced by PHP and MySQL.
- `mysql-init`: SQL initialization script.

Kustomize generates content-based ConfigMap name suffixes and rewrites
the corresponding workload references. Separating the application and
database settings prevents page-message changes from triggering a MySQL
rollout.

Both environments use `DB_HOST=mysql`. Kubernetes DNS resolves the
short Service name in the requesting pod's namespace by default.
Each environment has its own `db-credentials` Secret and `mysql-pvc`
claim. The claims bind to separate persistent volumes, so the visit
counters are stored independently.

Namespaces provide logical resource isolation but do not automatically
block cross-namespace network traffic.

### Run both environments from a fresh clone

#### 1. Prepare kind and Argo CD

Prerequisites: Git, Docker Desktop, kind, kubectl with Kustomize,
OpenSSL, and Argo CD.

```bash
git clone https://github.com/Asaad-Sukhon/devops-task-Asaad.git
cd devops-task-Asaad
kind create cluster --name devops
kubectl config current-context
docker build -t devops-app:1.1 .
kind load docker-image devops-app:1.1 --name devops
```

Confirm the context is `kind-devops`. If the cluster and image already
exist, reuse them instead of creating a new cluster.

Install Argo CD using the Task 2 instructions above if it is not already
installed. Wait for its components to become ready. Only one Argo CD
installation is required. Registering the original Task 2 Application
is optional when running only dev and prod; follow Task 2 to run all three.

#### 2. Create namespaces and credentials

For new environments:

```bash
kubectl create namespace devops-dev
kubectl create namespace devops-prod
```

Skip creation for namespaces that already exist. Verify that neither
namespace has an existing `db-credentials` Secret before running the
following command. Do not regenerate credentials for an already
initialized database without a coordinated password rotation.

```bash
for ns in devops-dev devops-prod; do
  (
    db_password=$(openssl rand -hex 24) || exit 1
    root_password=$(openssl rand -hex 24) || exit 1

    printf 'DB_USER=appuser\nDB_PASSWORD=%s\nMYSQL_ROOT_PASSWORD=%s\n' \
      "$db_password" "$root_password" |
      kubectl create secret generic db-credentials \
        -n "$ns" \
        --from-env-file=/dev/stdin
  ) || break
done
```

The passwords are generated independently and passed directly to
`kubectl` without writing their values into Git or printing them.
These Secrets are provisioned separately from Argo CD.

Verify only the key names and lengths:

```bash
kubectl describe secret db-credentials -n devops-dev
kubectl describe secret db-credentials -n devops-prod
```

Do not share the encoded Secret values. Base64 encoding is not encryption.

#### 3. Preview the manifests

```bash
kubectl kustomize k8s/overlays/dev
kubectl kustomize k8s/overlays/prod
```

Each overlay renders eight resources: three ConfigMaps, two Services,
one PVC and two Deployments.

#### 4. Register both Argo CD Applications

```bash
kubectl apply -f argocd/application-dev.yaml
kubectl apply -f argocd/application-prod.yaml
```

These commands bootstrap the Application resources in the `argocd`
namespace. Argo CD reads the relevant overlay directory from GitHub
and deploys its workloads into the destination namespace. Automated
sync, pruning and self-healing are enabled.

Do not manually apply the workload overlays when using this GitOps
workflow. Push changes to `main` and let Argo CD reconcile them.

#### 5. Verify deployment

```bash
kubectl get applications -n argocd
kubectl get deployments -n devops-dev
kubectl get deployments -n devops-prod
kubectl get pods -n devops-dev
kubectl get pods -n devops-prod
kubectl get pvc -A
```

Expect dev and prod to be Synced and Healthy, with one and three
ready PHP replicas respectively, one ready MySQL pod each and
different bound persistent volume IDs.

#### 6. Access both websites

Run these commands in separate terminals and keep them running:

```bash
kubectl port-forward svc/php-app 8081:80 -n devops-dev
```

```bash
kubectl port-forward svc/php-app 8082:80 -n devops-prod
```

- Development: http://localhost:8081
- Production: http://localhost:8082

```bash
curl -i http://localhost:8081/health.php
curl -i http://localhost:8082/health.php
```

Both health endpoints returned HTTP 200 with
`{"status":"healthy","database":"reachable"}` during testing.
Both websites incremented their visit counters.

Port forwarding a Service selects a backing pod and does not
demonstrate load balancing across all replicas. Reconnect the
port-forward if its selected pod is replaced during a rollout.

### Environment isolation experiments

#### Experiment 1 - Production-only configuration change

Commit: `a83486e` (`test: demonstrate production configuration isolation`).

I changed only `APP_MESSAGE` in `k8s/overlays/prod/kustomization.yaml`,
rendered both overlays locally, committed the change and pushed it to
GitHub.

Observed behavior: the production page message changed while development
remained unchanged. The production PHP pods rolled out without an
unnecessary MySQL rollout. The test was confirmed during the live
development session.

Explanation: the production overlay changes the production ConfigMap
name and PHP pod template. Development inherits no change from the
production overlay. MySQL does not reference `app-config`.

#### Experiment 2 - Shared base propagation

Commit: `9009be167eb42e147246407d6d14c7b38d65acd7`.

I added this annotation to the PHP pod template in
`k8s/base/app-deployment.yaml`:

```yaml
spec:
  template:
    metadata:
      annotations:
        demo-revision: "phase-2"
```

After pushing the change, all three Argo CD Applications reported the
new Git revision. All three PHP Deployments completed their rollouts,
and the existing MySQL pods and persistent volumes were preserved during
the experiment. The dev and prod replica counts remained one and three.

I verified the annotation in both live Deployments:

```bash
kubectl get deployment php-app -n devops-dev \
  -o jsonpath='{.spec.template.metadata.annotations}'
kubectl get deployment php-app -n devops-prod \
  -o jsonpath='{.spec.template.metadata.annotations}'
```

Both returned `{"demo-revision":"phase-2"}`.

Explanation: each overlay inherits the same base. A change inside the
pod template triggers a Kubernetes rollout without overriding the
environment-specific replica count, page message or resource settings.

#### Experiment 3 - Independent database counters

I read the counter directly from both MySQL databases before and after
sending requests only to the development website.

```bash
for ns in devops-dev devops-prod; do
  echo "$ns:"
  kubectl exec -n "$ns" deployment/mysql -- \
    sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -h 127.0.0.1 -u "$MYSQL_USER" "$MYSQL_DATABASE" -N -e "SELECT visit_count FROM visits WHERE id=1;"'
done
```

With development port forwarding active:

```bash
for i in 1 2 3 4 5; do
  curl -fsS http://localhost:8081/ > /dev/null || break
done
```

I repeated the read-only SQL query afterward. The development counter
increased and the production counter remained unchanged. Exact before
and after counts were not recorded in this documentation.

The separate volume bindings observed during deployment were:

| Namespace | Persistent volume |
|---|---|
| `devops` | `pvc-f3b67176-c51e-4df4-bb60-23520d76959e` |
| `devops-dev` | `pvc-fcdd8892-365e-482f-ae74-9c75f1f6fb23` |
| `devops-prod` | `pvc-13f07449-1f30-4017-a6c7-7fe213e1c235` |

These are the observed IDs from this cluster, not values to copy into
the manifests. Fresh installations will generate their own IDs.

### Assignment questions

#### 1. What belongs in the base, and what belongs in an environment? Why?

The base contains shared Deployment, Service and PVC definitions,
ConfigMap generators, and the MySQL initialization script. It has no
environment-specific namespace. The overlays specify the namespace,
PHP replica count, page message and resource requests and limits.

This avoids duplicated YAML and allows shared changes to reach both
environments while keeping their differences independent. Database
credentials are supplied separately as Secrets rather than stored in Git.

#### 2. When you change the page message, why do the pods restart?

Kustomize generates a new content-based suffix for `app-config` when
the message changes, and rewrites the PHP Deployment's ConfigMap
reference. After Argo CD synchronizes the manifests, Kubernetes detects
the change to `spec.template` and performs a Deployment rollout.

Existing container environment variables do not automatically update
when a ConfigMap changes. The replacement pods receive the new message
when their containers start. Because MySQL uses a separate `db-config`,
a page-message change does not alter its pod template.

#### 3. How do you check what an environment will deploy before you push?

Render each overlay locally with `kubectl kustomize`.

```bash
kubectl kustomize k8s/overlays/dev > /tmp/dev-before.yaml
kubectl kustomize k8s/overlays/prod > /tmp/prod-before.yaml
```

After editing the manifests:

```bash
kubectl kustomize k8s/overlays/dev > /tmp/dev-after.yaml
kubectl kustomize k8s/overlays/prod > /tmp/prod-after.yaml
diff -u /tmp/dev-before.yaml /tmp/dev-after.yaml
diff -u /tmp/prod-before.yaml /tmp/prod-after.yaml
git diff
```

Inspect the namespaces, replica counts, resource limits, generated
ConfigMaps and workload references. Rendering is local and does not
change the cluster. A successful render does not guarantee successful
runtime behavior, so live health and readiness checks are still required.

### What I learned

- How Kustomize bases, overlays, patches, generators and replica
  transformations keep shared configuration reusable.
- How content-based ConfigMap names trigger Deployment rollouts and how
  separating configuration reduces unnecessary dependencies.
- How namespace-scoped Services, Secrets and PVCs make independent
  environments possible in a single cluster.
- How CPU requests affect scheduling, CPU limits can cause throttling,
  and exceeding memory limits can result in OOMKilled containers.
- How Argo CD manages multiple Applications from one Git repository,
  and how to distinguish Git revision, synchronization and health.
- How to validate changes locally and verify their actual effects
  through controlled live experiments.

### Limitations and safety

- Dev and prod are logical environments within one single-node kind
  cluster, not separate fault domains or hardened production systems.
- Each MySQL Deployment has one replica; increasing its replica count
  does not configure database replication.
- PHP resource settings have not been validated through load testing.
- The local image must be rebuilt and loaded into kind for code changes.
- Secrets are provisioned manually outside Git; there is no external
  secret manager configured.
- Namespace separation does not enforce network isolation.
- PVCs use the local `standard` StorageClass with a `Delete` reclaim
  policy. Deleting claims or the cluster may destroy database data.
  Argo CD pruning should be used carefully around persistent storage.
- Persistent volumes are not backups.
