#!/bin/sh
# Runs once, when the database volume is first created.
#
# The app gets its own ordinary role. It must not be a superuser: PostgreSQL
# ignores row-level security for superusers, and that security is what keeps
# one network's data out of another's at the database level.
set -e

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
     -v app_password="$APP_DB_PASSWORD" <<'SQL'
CREATE ROLE sociel LOGIN PASSWORD :'app_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
CREATE DATABASE sociel OWNER sociel;
SQL
