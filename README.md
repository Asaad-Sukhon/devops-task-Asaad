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

Implementation in progress.