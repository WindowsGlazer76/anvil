# Anvil

> **Demo-Projekt.** Anvil hat keinen echten Betreiber. Bitte keine echten personenbezogenen Daten eingeben.

Anvil ist ein Webservice für Reparatur- und Wartungsaufträge an Haushalts- und Unterhaltungselektronik. Kunden stellen ohne Konto Anträge, die Firma macht im geschützten Bereich daraus Aufträge und Auftragsabschlüsse.

## Stack

Symfony 7.4 LTS · PHP 8.4 · Twig · Doctrine ORM · PostgreSQL 17 · NGINX + PHP-FPM · Docker Compose

## Lokal starten

Voraussetzung: Docker Desktop.

```bash
docker compose up -d --build
```

Danach läuft die Anwendung unter <http://localhost:8080>.

Composer- und Symfony-Befehle laufen im Container:

```bash
docker compose exec php composer install
docker compose exec php bin/console about
```

## Dokumentation

- [Architekturentscheidungen (ADR)](docs/decisions/ADR_0.0.1.md)
- [Fachliche Entscheidungen (Changes)](docs/decisions/Changes_0.0.1.md)
- [Runbook](docs/rules/runbook.md)
