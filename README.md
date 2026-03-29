# Run the Project with Docker

This repository has been prepared to run with Docker (PHP + Apache + MariaDB).

What I added:
- `Dockerfile` — builds a PHP 8.2 Apache image with pdo_mysql and mysqli
- `docker-compose.yml` — defines `app` (PHP) and `db` (MariaDB) services
- `docker/php.ini` — small php.ini for development (errors on)
- `docker/mysql/init.sql` — the provided `student_db.sql` dump imported on first DB init

Quick start (Windows PowerShell):

1. Build and start containers:

   docker-compose up --build

2. Open the app in your browser at http://localhost:8082/ (note: host port changed to avoid conflicts)

Notes and tips:
- The app's DB connection now reads environment variables: `DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` (with sensible defaults for backward compatibility). The update was made in `backend/config.php`.
- Compose sets DB credentials as:
  - host: `db`
  - database: `student_db`
  - user: `psu_user`
  - password: `psu_pass`
  - root password: `rootpassword`

- The SQL dump is mounted to `/docker-entrypoint-initdb.d/init.sql` and will be executed only the first time the MariaDB data directory is created. If you want to re-import, remove the `db_data` volume or stop containers and delete the `db_data` volume.
 
 Important for Windows users / OneDrive
 - If your project is inside OneDrive or a path with non-ASCII characters or spaces (like the current path), Docker bind-mounts can fail and prevent the `app` container from starting. To avoid this the image now copies project files into the image at build time, and the compose file does not bind-mount the project folder by default. This makes the container start reliably.
 - If you need live code editing (hot-reload), move the project to a simple path such as `C:\projects\ProjectNew` and restore the bind-mount in `docker-compose.yml` by re-adding the `volumes:` mapping.

Troubleshooting:
- If you see DB connection errors, confirm the containers are up: `docker ps` and `docker logs projectnew_db`.
- To connect to MySQL locally (from host) use host `127.0.0.1`, port `3306`, user `psu_user` and password `psu_pass`.

Security: change passwords for production.

If you'd like, I can also:
- run `docker-compose up` for you (if you want me to attempt a build here)
- add a small health-check or environment file `.env` to keep credentials out of source

phpMyAdmin
- I added a phpMyAdmin service to `docker-compose.yml`. After starting the compose stack you can open the DB GUI at:

  http://localhost:8081/

- Credentials to use (from `docker-compose.yml` defaults):
  - Server/Host: db
  - User: psu_user
  - Password: psu_pass
  - Or login as root with password: rootpassword
