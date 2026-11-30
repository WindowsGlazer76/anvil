# Anvil – Befehle für die lokale Umgebung

Alle Befehle laufen im Projektordner, in PowerShell genauso wie in einer Linux-Shell. PHP, Composer und die Datenbank-Werkzeuge laufen nur in den Containern, deshalb beginnen die meisten Befehle mit `docker compose exec <dienst>`.

Dienste: `nginx` (Webserver, Port 8080), `php` (Anwendung), `db` (PostgreSQL 17), `cron` (nächtliche Jobs), `gotenberg` (PDF-Erzeugung).

Stand: 2026-11-28

---

## 1. Starten und Stoppen

| Zweck | Befehl |
|---|---|
| Alles starten (baut Images bei Bedarf) | `docker compose up -d --build` |
| Alles starten, ohne neu zu bauen | `docker compose up -d` |
| Alles stoppen (Daten bleiben erhalten) | `docker compose stop` |
| Container stoppen und entfernen (Daten bleiben erhalten) | `docker compose down` |
| Einen Dienst neu starten, z. B. nach einer Änderung an der Crontab | `docker compose restart cron` |
| Status aller Dienste | `docker compose ps` |

Danach läuft die Anwendung unter <http://localhost:8080>, der Firmenbereich unter <http://localhost:8080/admin>.

> **Achtung:** `docker compose down -v` löscht zusätzlich das Volume `db_data`, also **die gesamte Datenbank**. Nur verwenden, wenn das wirklich gewollt ist, und vorher ein Backup ziehen (Abschnitt 5).

## 2. Ersteinrichtung

Einmalig nach dem ersten Start oder nach einem frischen Checkout:

```bash
docker compose exec php composer install
docker compose exec php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php bin/console security:hash-password
```

Benutzername und Hash in `.env.local` eintragen, in einfachen Anführungszeichen: `ADMIN_USERNAME='...'` und `ADMIN_PASSWORD_HASH='$2y$13$...'` (siehe README). `.env.local` wird nie eingecheckt (Runbook §3).

## 3. Logs und Fehlersuche

| Zweck | Befehl |
|---|---|
| Logs aller Dienste fortlaufend | `docker compose logs -f` |
| Logs eines Dienstes, z. B. der nächtlichen Jobs | `docker compose logs cron` |
| Letzte 50 Zeilen eines Dienstes | `docker compose logs --tail 50 php` |
| Symfony-Log (Entwicklung) | `docker compose exec php tail -n 50 var/log/dev.log` |
| Symfony-Cache leeren | `docker compose exec php bin/console cache:clear` |
| Shell im PHP-Container | `docker compose exec php sh` |
| Installierte Crontab anzeigen | `docker compose exec cron cat /etc/crontabs/root` |
| Hochgeladene Fotos anzeigen | `docker compose exec php ls -l var/uploads/requests` |

## 4. Datenbereinigung (Löschfristen)

Läuft automatisch jede Nacht um 02:00 UTC (Changes §11, ADR-015). Von Hand:

| Zweck | Befehl |
|---|---|
| Probelauf: zeigt, was gelöscht bzw. anonymisiert würde, ändert nichts | `docker compose exec php bin/console app:cleanup-expired-data --dry-run` |
| Bereinigung ausführen | `docker compose exec php bin/console app:cleanup-expired-data` |

## 5. Backups

Läuft automatisch jede Nacht um 02:30 UTC und behält 7 Tage (ADR-012, Runbook §4). Backups liegen in `var/backups/`, je Lauf zwei Dateien: `anvil-<zeit>.dump` (Datenbank) und `anvil-<zeit>.images.tar` (Fotos der Anträge). Die Wiederherstellung spielt beide ein.

| Zweck | Befehl |
|---|---|
| Backup von Hand erstellen | `docker compose exec cron sh /etc/anvil/backup.sh` |
| Vorhandene Backups anzeigen | `docker compose exec cron ls -l var/backups` |
| Backup wiederherstellen (**überschreibt die aktuellen Daten**) | `docker compose exec cron sh /etc/anvil/restore.sh var/backups/anvil-<zeit>.dump --yes` |

Ein Backup zuerst zur Probe in eine eigene Datenbank einspielen (Runbook §4):

```bash
docker compose exec db createdb -U anvil anvil_restore_check
docker compose exec -e RESTORE_DATABASE_URL=postgresql://anvil:anvil@db:5432/anvil_restore_check cron sh /etc/anvil/restore.sh var/backups/anvil-<zeit>.dump --yes
docker compose exec db dropdb -U anvil anvil_restore_check
```

## 6. Datenbank

| Zweck | Befehl |
|---|---|
| SQL-Konsole (psql) | `docker compose exec db psql -U anvil -d anvil` |
| Stand der Migrationen | `docker compose exec php bin/console doctrine:migrations:status` |
| Ausstehende Migrationen ausführen | `docker compose exec php bin/console doctrine:migrations:migrate --no-interaction` |
| Neue Migration aus geänderten Entities erzeugen | `docker compose exec php bin/console doctrine:migrations:diff` |
| Letzte Migration zurücknehmen | `docker compose exec php bin/console doctrine:migrations:migrate prev --no-interaction` |
| Prüfen, ob Mapping und Datenbank zusammenpassen | `docker compose exec php bin/console doctrine:schema:validate` |

Schema-Änderungen nur über Migrationen, nie von Hand (Runbook §2).

## 7. Tests und Codequalität

Test-Datenbank einmalig anlegen:

```bash
docker compose exec php bin/console --env=test doctrine:database:create --if-not-exists
docker compose exec php bin/console --env=test doctrine:migrations:migrate --no-interaction
```

| Zweck | Befehl |
|---|---|
| Alle Prüfungen wie in der CI (vor jedem Push, Runbook §6) | `docker compose exec php composer ci` |
| Nur Tests | `docker compose exec php composer test` |
| Code-Stil prüfen | `docker compose exec php composer cs` |
| Code-Stil automatisch korrigieren | `docker compose exec php composer cs:fix` |
| Statische Analyse (PHPStan) | `docker compose exec php composer stan` |
| Lint (Composer, Container, YAML, Twig, Übersetzungen) | `docker compose exec php composer lint` |
| Abhängigkeiten auf Sicherheitslücken prüfen | `docker compose exec php composer audit` |

## 8. Abhängigkeiten

| Zweck | Befehl |
|---|---|
| Abhängigkeiten nach `composer.lock` installieren | `docker compose exec php composer install` |
| Veraltete Pakete anzeigen | `docker compose exec php composer outdated --direct` |
| Pakete aktualisieren (danach `composer ci`) | `docker compose exec php composer update` |
| PHP-Image neu bauen, z. B. nach Änderung am Dockerfile | `docker compose build --pull php cron` |
