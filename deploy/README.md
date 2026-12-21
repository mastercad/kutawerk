# Deployment für kutawerk.byte-artist.de

GitHub Actions prüft die Anwendung, veröffentlicht PHP- und Web-Images in GHCR,
kopiert die benötigte Compose-Datei auf den privaten Server und aktualisiert dort
die Container. Auf dem Server wird kein Git-Repository angelegt.

## GitHub-Secrets

- `DEPLOY_SSH_HOST`: Hostname oder IP des Servers
- `DEPLOY_SSH_USER`: SSH-Benutzer
- `DEPLOY_SSH_KEY`: privater SSH-Schlüssel
- `DEPLOY_SSH_PORT`: SSH-Port, normalerweise `22`
- `DEPLOY_PATH`: Zielverzeichnis, beispielsweise `/opt/kutawerk`
- `APP_SECRET`: mindestens 32 zufällige Zeichen
- `MYSQL_PASSWORD`: URL-sicheres Passwort für den Anwendungsbenutzer
- `MYSQL_ROOT_PASSWORD`: separates URL-sicheres Root-Passwort
- `MAILER_DSN`: produktiver Symfony-Mailer-DSN
- `GHCR_TOKEN`: Token mit `read:packages` und `write:packages`

Die GitHub-Variable `MAILER_FROM` legt die Absenderadresse fest. Sie muss zum
SMTP-Zugang passen. Ohne Variable verwendet der Deploy `info@kutawerk.de`.

## Einmalige Servereinrichtung

1. DNS für `kutawerk.byte-artist.de` auf den Server zeigen lassen.
2. `deploy/nginx-kutawerk.conf` in die Konfiguration des zentralen nginx
   übernehmen und nginx neu laden.
3. Das Wildcard-Zertifikat für `*.byte-artist.de` muss unter
   `/etc/letsencrypt/live/byte-artist.de/` vorhanden sein.
4. Sicherstellen, dass Port `8098` auf dem Server noch nicht lokal belegt ist.
5. Die genannten GitHub-Secrets hinterlegen.

Der Anwendungscontainer ist nicht direkt öffentlich erreichbar. Er bindet nur
an `127.0.0.1:8098`; HTTPS endet am zentralen nginx.

## Ablauf

Ein Push auf `master` startet nacheinander:

1. `Quality Assurance`
2. `Build & Push Docker Images`
3. `Deploy Application`

Vor jedem Anwendungsstart werden Datenbankmigrationen und die idempotente
Initialisierung aus `resources/initial-data.sql` ausgeführt. Datenbank und
Uploads liegen in persistenten Docker-Volumes.
