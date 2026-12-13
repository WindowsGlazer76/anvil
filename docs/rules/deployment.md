# Anvil – Betrieb auf einem Server

Anleitung für Einrichtung, Updates und Zurückrollen (technisch: `ADR_<version>.md`, ADR-019). Alle Befehle laufen auf dem Server im Projektordner. Erprobt seit 2026-12-05 auf einem VPS mit Debian 13 (Projektordner `/opt/anvil`); der Cloud-Speicher für Backups ist dort noch nicht eingerichtet.

Stand: 2026-12-13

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

Solange kein Cloud-Speicher eingetragen ist, liegen die Backups nur im Volume `anvil-prod_backups`, also **auf demselben Server** (Runbook §4).

### Cloud-Speicher einrichten

1. **Schlüsselpaar auf dem eigenen Rechner** erzeugen, nicht auf dem Server (lokale Umgebung muss laufen):
   ```bash
   docker compose exec cron age-keygen
   ```
   Die Zeile `AGE-SECRET-KEY-…` ist der private Schlüssel: in den Passwortmanager und zusätzlich an einen zweiten sicheren Ort. **Ohne ihn sind die Cloud-Backups wertlos.** Er kommt nie auf den Server und nie in einen Chat.
2. **Bucket** in der EU anlegen, nicht öffentlich, möglichst bei einem anderen Anbieter als der Server. Versionierung einschalten.
3. **Lifecycle-Regel:** aktuelle Objekte nach 7 Tagen löschen, **alte Versionen nach 1 Tag** (nicht 7: die Frist beginnt erst mit dem Löschen des aktuellen Objekts, sonst wären es 14 Tage), abgebrochene Uploads nach 1 Tag. Ohne diese Regel wird in der Cloud nichts gelöscht.
4. **Zugangsschlüssel** nur für diesen Bucket, mit Schreiben (PutObject), Lesen (GetObject) und Auflisten (ListBucket), **ohne Löschen**. Lesen braucht das Upload-Werkzeug zum Prüfen; der Inhalt ist verschlüsselt.
5. Werte in `.env.prod.local` eintragen (`BACKUP_S3_…`, `BACKUP_AGE_RECIPIENT` = öffentlicher Schlüssel `age1…`), dann `sh docker/prod/compose.sh up -d`.
6. Einmal von Hand sichern, auflisten, **zurückholen und zur Probe wiederherstellen**.

### Aus der Cloud zurückholen

```bash
sh docker/prod/compose.sh exec -T cron sh /etc/anvil/fetch.sh    # auf dem Server: auflisten
```

Entschlüsseln **vom eigenen Rechner aus**, damit der Schlüssel nicht als Datei auf dem Server landet:

```bash
ssh <server> 'cd <projektordner> && sh docker/prod/compose.sh exec -T cron sh /etc/anvil/fetch.sh anvil-<zeit>' < schluessel.txt
```

Der Schlüssel ist dabei kurz im Arbeitsspeicher des Servers. Nach einem Einbruch deshalb nur auf einem frischen Server wiederherstellen. Danach wie gewohnt `restore.sh`.

### Warnung bei Ausfall

- `sh docker/prod/compose.sh ps` zeigt `cron` als `unhealthy`, wenn das letzte Backup älter als 26 Stunden ist oder nicht in der Cloud ankam.
- Für eine Nachricht aufs Handy oder per E-Mail: bei einem Überwachungsdienst einen „Heartbeat“ anlegen (Abstand 1 Tag) und die Adresse als `BACKUP_HEARTBEAT_URL` eintragen. Bleibt der Aufruf aus, meldet sich der Dienst. Übertragen wird nur der Aufruf selbst.
- Nach einem Update kann der erste Upload fehlschlagen, ohne das Update aufzuhalten; `deploy.sh` warnt dann.

> **Achtung:** `sh docker/prod/compose.sh down -v` löscht Datenbank, Fotos, Backups und Zertifikat.

## 6. Logs

`sh docker/prod/compose.sh logs -f web`, ebenso `php` und `cron`. Je Dienst höchstens 3 × 10 MB. Das Zugriffs-Log enthält gekürzte IP-Adressen und keine Suchparameter.

Es gibt keinen eigenen Log-Ordner im Projekt: Alle Dienste schreiben auf die Standardausgabe, Docker speichert das als JSON-Datei unter `/var/lib/docker/containers/<id>/<id>-json.log` (Pfad je Dienst: `docker inspect -f '{{.LogPath}}' anvil-prod-php-1`). Die Dateien nicht von Hand ändern oder löschen; sie werden von Docker rotiert und beim Neuerstellen eines Containers entfernt.
