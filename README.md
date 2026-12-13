# Anvil

[![CI](https://github.com/WindowsGlazer76/anvil/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/WindowsGlazer76/anvil/actions/workflows/ci.yml)

> **Demo-Projekt.** Anvil hat keinen echten Betreiber. Bitte keine echten personenbezogenen Daten eingeben.

Anvil ist ein Webservice für Reparatur- und Wartungsaufträge an Haushalts- und Unterhaltungselektronik. Kunden stellen ohne Konto Anträge, die Firma macht im geschützten Bereich daraus Aufträge und Auftragsabschlüsse.

## Stack

Symfony 7.4 LTS · PHP 8.4 · Twig · Doctrine ORM · PostgreSQL 17 · NGINX + PHP-FPM · Docker Compose

## Lokal starten

Voraussetzung: Docker Desktop. Der erste Start lädt unter anderem das Gotenberg-Image für die PDFs (rund 2,4 GB) und dauert entsprechend.

```bash
docker compose up -d --build
```

Danach läuft die Anwendung unter <http://localhost:8080>. Alle weiteren Befehle (Logs, Bereinigung, Backups, Datenbank, Tests) stehen in [docs/rules/commands.md](docs/rules/commands.md).

Beim ersten Start Abhängigkeiten installieren und die Datenbank anlegen:

```bash
docker compose exec php composer install
docker compose exec php bin/console doctrine:migrations:migrate --no-interaction
```

### Zugang zum Firmenbereich

Der Firmenbereich liegt unter <http://localhost:8080/admin>. Benutzername und Passwort werden nie eingecheckt. So richtest du es lokal ein:

```bash
docker compose exec php bin/console security:hash-password
```

Einen Benutzernamen und den ausgegebenen Hash in eine Datei `.env.local` im Projektordner schreiben, **in einfachen Anführungszeichen**, weil der Hash `$`-Zeichen enthält:

```dotenv
ADMIN_USERNAME='...'
ADMIN_PASSWORD_HASH='$2y$13$...'
```

Fehlt einer der beiden Einträge, kann sich niemand anmelden.

### Löschfristen und Cron

Der Dienst `cron` führt jede Nacht `app:cleanup-expired-data` aus. Der Befehl entfernt IP-Adressen nach 7 Tagen und löscht unbearbeitete Anträge sowie Kontaktanfragen ohne Antrag nach 30 Tagen. Die Ausgaben stehen in `docker compose logs cron`. Von Hand, zuerst als Probelauf:

```bash
docker compose exec php bin/console app:cleanup-expired-data --dry-run
docker compose exec php bin/console app:cleanup-expired-data
```

### Backups

Der Dienst `cron` sichert die Datenbank und die Fotos der Anträge jede Nacht um 02:30 UTC, eine halbe Stunde nach dem Cleanup, nach `var/backups/` (nicht im Git). Backups älter als 7 Tage löscht er dabei. Von Hand:

```bash
docker compose exec cron sh /etc/anvil/backup.sh
```

Wiederherstellen (überschreibt die aktuellen Daten, ganz oder gar nicht):

```bash
docker compose exec cron sh /etc/anvil/restore.sh var/backups/anvil-<zeit>.dump --yes
```

### Tests

```bash
docker compose exec php bin/console --env=test doctrine:database:create --if-not-exists
docker compose exec php bin/console --env=test doctrine:migrations:migrate --no-interaction
docker compose exec php bin/phpunit
```

### Codequalität

Dieselben Prüfungen wie in der GitHub-Actions-Pipeline:

```bash
docker compose exec php composer ci       # alles: Code-Stil, PHPStan, Lint, Tests
docker compose exec php composer cs:fix   # Code-Stil automatisch korrigieren
```

Einzeln: `composer cs` (PHP-CS-Fixer), `composer stan` (PHPStan, Stufe max), `composer lint`, `composer test`.

## Funktionen

- **Kundenbereich** (`/fix`, `/kontakt`): Reparatur- oder Wartungsantrag stellen, ohne Konto. Dazu Kontaktformular und Rechtstexte.
- **Firmenbereich** (`/admin`): Überblick mit Kennzahlen, Anträge, Aufträge, Auftragsabschlüsse und Kundendaten mit Filtern. Aus Anträgen werden Aufträge, aus Aufträgen Abschlüsse, jeweils mit Storno.
- PDF-Dokumente für Auftrag (mit Unterschriftsfeld) und Auftragsabschluss, gerendert mit Gotenberg (Chromium) im eigenen Container.
- Fortlaufende, tagesbezogene Nummern wie `AN-R-202611260001`, atomar vergeben.
- Statusübergänge mit Zeilensperren und partiellen Unique-Indizes abgesichert.
- Bis zu 3 Fotos pro Antrag, privat abgelegt und nur im Firmenbereich sichtbar, benannt nach Antragsnummer und Eingangszeit.
- Nächtliche Backups von Datenbank und Fotos mit 7 Tagen Aufbewahrung, abgestimmt auf die Löschfristen.

## Dokumentation

- [Architekturentscheidungen (ADR)](docs/decisions/ADR_0.0.2.md), in Arbeit für 0.0.2
- [Fachliche Entscheidungen (Changes)](docs/decisions/Changes_0.0.2.md), in Arbeit für 0.0.2
- Frühere Releases: [0.0.1](https://github.com/WindowsGlazer76/anvil/releases/tag/v0.0.1) ([ADR](docs/decisions/ADR_0.0.1.md), [Changes](docs/decisions/Changes_0.0.1.md))
- [Runbook](docs/rules/runbook.md)
- [Befehle für die lokale Umgebung](docs/rules/commands.md)
- [Betrieb auf einem Server](docs/rules/deployment.md)
