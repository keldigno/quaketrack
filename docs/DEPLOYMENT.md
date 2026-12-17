# Docker CI/CD deployment

Pushes to `main` run the CI checks and deploy QuakeTrack to the VPS over SSH. The workflow builds and starts the Compose stack in CI, checks the web app, then sends a source archive to the VPS and runs `docker compose up -d --build` there. You can also start the workflow manually from GitHub Actions.

## One-time VPS setup

1. Install Docker Engine and the Docker Compose plugin on the VPS. Make sure the deployment SSH user can run Docker commands without an interactive password prompt.
2. Create `/home/night/quaketrack` and place a private `.env` file there. Start from `.env.example`, then set strong, unique values for `DB_PASSWORD` and `DB_ROOT_PASSWORD`. Keep `.env` on the VPS; it is ignored by Git and is not included in deployments.
3. If this is a new installation, the first Compose startup initializes the database from `database/database.sql`. The MariaDB data is retained in the `database-data` Docker volume between deployments.
4. Allow the VPS to access the required web port through its reverse proxy. The app binds to `127.0.0.1:8082` and phpMyAdmin to `127.0.0.1:8083` by default; neither port is exposed directly to the public network.

## GitHub repository secrets

Add these under **Settings → Secrets and variables → Actions → New repository secret**:

- `VPS_HOST`: VPS hostname or IP address.
- `VPS_USER`: SSH user that can write to `/home/night` and manage Docker.
- `VPS_SSH_KEY`: private SSH key for that user; add the matching public key to the VPS user's `authorized_keys`.

Once these are configured, each successful push to `main` is deployed automatically. Without them, the workflow still tests the change but reports that deployment was skipped.

## Deploy behavior and troubleshooting

- Deployments replace tracked project files under `/home/night/quaketrack`; they do not include or overwrite `.env`.
- The Compose `database-data` volume is not removed or recreated by deployment. Do not run `docker compose down -v` on the VPS unless you intend to delete the database.
- Check the GitHub Actions run for build, HTTP check, or SSH errors. On the VPS, inspect the services with `cd /home/night/quaketrack && docker compose ps` and `docker compose logs --tail=100 app db`.
