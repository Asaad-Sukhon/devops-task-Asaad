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
kubectl port-forward svc/php-app -n devops 8080:80
```

Open:

http://localhost:8080

Database health endpoint:

http://localhost:8080/health.php

Keep the port-forwarding terminal running.

#### 9. Access the Argo CD dashboard

In a separate terminal:

```bash
kubectl port-forward svc/argocd-server -n argocd 8081:443
```

Open:

https://localhost:8081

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

To demonstrate GitOps, I changed APP_MESSAGE in
kustomization.yaml from:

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

The application and MySQL share a generated configuration
ConfigMap, so changing APP_MESSAGE may also trigger
a MySQL Deployment update.

### Conclusion

This project demonstrates containerization,
persistent storage, Kubernetes orchestration,
health checks, declarative configuration,
GitOps and automated recovery from failures.