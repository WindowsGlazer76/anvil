# Anvil – Betrieb auf einem Server

Anleitung für Einrichtung, Updates und Zurückrollen (technisch: `ADR_<version>.md`, ADR-019). Alle Befehle laufen auf dem Server im Projektordner. Auf einem echten Server wurde sie noch nicht ausgeführt, nur lokal mit selbstsigniertem Zertifikat.

Stand: 2026-11-30

---

## 1. Voraussetzungen

- Server: x86, 2 vCPU, 4 GB RAM, mindestens 40 GB Speicher (Schätzung), Ubuntu oder Debian mit aktuellen Updates.
- Docker Engine mit Compose-Plugin (nach der Anleitung von Docker), `git` und `openssl`.
- Domain, deren DNS-Eintrag auf den Server zeigt.
- Firewall beim Anbieter: nur 22 (SSH), 80 und 443 offen. Docker umgeht `ufw`, deshalb die Firewall des Anbieters nutzen.
- SSH nur mit Schlüssel, Passwort-Login aus.
- Lokale Testdaten kommen nicht auf den Server.

## 2. Einrichten

```bash
sh docker/prod/setup.sh          # fragt Domain und Zugangsdaten ab, erzeugt die Geheimnisse
sh docker/prod/deploy.sh         # baut, legt die Datenbank an, startet
sh docker/prod/certificate.sh --dry-run
sh docker/prod/certificate.sh    # Let's Encrypt, fragt nach E-Mail und Nutzungsbedingungen
```

`setup.sh` schreibt `.env.prod.local`. Die Datei enthält Geheimnisse: nie einchecken, eine Kopie in den Passwortmanager legen. Bis zum Zertifikat läuft die Seite mit einem selbstsignierten; der Browser warnt davor.

Danach prüfen:
- `sh docker/prod/compose.sh ps`: alle Dienste laufen, `web` und `db` sind `healthy`.
- Antrag mit Foto absenden, anmelden, Auftrag anlegen, PDF laden.
- Am Antrag im Firmenbereich steht die eigene öffentliche IP-Adresse und nicht eine Docker-Adresse (172.…). Sonst greifen Rate Limiter und `ANVIL_ADMIN_IPS` nicht richtig.
- Probe-Wiederherstellung (Abschnitt 5), Neustart des Servers.

## 3. Einstellungen in `.env.prod.local`

| Wert | Bedeutung |
|---|---|
| `ANVIL_SITE_PROTECTION` | `on`: Passwort vor der ganzen Seite (Standard). `off` erst, wenn die Rechtstexte vollständig sind. |
| `ANVIL_SITE_AUTH` | Benutzer und Hash für dieses Passwort |
| `ANVIL_ADMIN_IPS` | nur diese Adressen dürfen `/admin` öffnen, mit Leerzeichen getrennt, leer = alle |
| `ADMIN_USERNAME`, `ADMIN_PASSWORD_HASH` | Anmeldung im Firmenbereich |
| `APP_SECRET`, `POSTGRES_PASSWORD` | zufällig erzeugt, nicht ändern |

Nach einer Änderung: `sh docker/prod/compose.sh up -d --wait`.

## 4. Updates und Zurückrollen

```bash
git pull --ff-only
sh docker/prod/deploy.sh
```

`deploy.sh` sichert vor den Migrationen und merkt sich die vorigen Images. Zurückrollen:

```bash
docker tag anvil-app:previous anvil-app:latest
docker tag anvil-web:previous anvil-web:latest
sh docker/prod/compose.sh up -d --no-build --wait
```

Das setzt nur den Code zurück. Hat das Update die Datenbank geändert, zusätzlich das Backup von davor einspielen; Daten, die danach entstanden sind, gehen dabei verloren. Ein zweites `deploy.sh` überschreibt die vorigen Images.

## 5. Backups

| Zweck | Befehl |
|---|---|
| Von Hand sichern | `sh docker/prod/compose.sh exec cron sh /etc/anvil/run-job.sh sh /etc/anvil/backup.sh` |
| Anzeigen | `sh docker/prod/compose.sh exec cron ls -l var/backups` |
| Einspielen (**überschreibt die Daten**) | `sh docker/prod/compose.sh exec cron sh /etc/anvil/restore.sh var/backups/anvil-<zeit>.dump --yes` |

Die Backups liegen im Volume `anvil-prod_backups`, also noch **auf demselben Server**. Der Upload in einen Cloud-Speicher fehlt (Runbook §4).

> **Achtung:** `sh docker/prod/compose.sh down -v` löscht Datenbank, Fotos, Backups und Zertifikat.

## 6. Logs

`sh docker/prod/compose.sh logs -f web`, ebenso `php` und `cron`. Je Dienst höchstens 3 × 10 MB. Das Zugriffs-Log enthält gekürzte IP-Adressen und keine Suchparameter.
