# ADR 0.0.2 – Architektonische Entscheidungen

Architecture Decision Record für den Release **Anvil 0.0.2**. Hält fest, *wie* das System gebaut ist. Fachliche Entscheidungen stehen in `Changes_0.0.2.md`. Diese Datei wird während der Entwicklung von 0.0.2 fortlaufend aktualisiert und zum Release eingefroren. Ausgangspunkt ist der eingefrorene Stand von 0.0.1 (Tag `v0.0.1`), unverändert übernommen bis auf die Verweise auf die neuen Dateien. Was sich in 0.0.2 ändert, steht im Abschnitt „Änderungen in 0.0.2“ am Ende.

Status aller Einträge: **Angenommen** · Stand: 2026-12-13

---

## ADR-001 – Architekturmodell: Monolith

**Kontext:** Anvil ist ein kleiner, funktional überschaubarer Webservice. Ein Portfolio-Projekt, das zeitnah fertig werden soll.

**Entscheidung:** Ein Monolith (eine Anwendung, eine Codebasis, eine Datenbank) statt verteilter Dienste.

**Konsequenzen:** Weniger Infrastruktur und schnellere Entwicklung. Für diesen Umfang angemessen; eine spätere Aufteilung ist bei Bedarf möglich, aber nicht vorgesehen.

---

## ADR-002 – Technischer Stack

**Entscheidung:** Symfony mit Twig-Templates, Doctrine ORM, PostgreSQL als Datenbank, ausgeliefert über NGINX mit PHP-FPM.

**Versionen:** Symfony **7.4 LTS** (Bugfixes bis 11/2028, Sicherheitsupdates bis 11/2029), PHP **8.4**, PostgreSQL **17**. Symfony 8.1 wurde verworfen: keine Langzeitpflege, Wartungsende bereits 01/2027. Für ein Portfolio-Projekt, das länger verlinkt bleibt, ist die LTS-Version die stabilere Wahl. Composer ist per `extra.symfony.require: "7.4.*"` auf 7.4 festgelegt.

**Konsequenzen:** NGINX liefert PHP nicht selbst aus, daher ist PHP-FPM zwingend. Die Datenbank wird fest auf PostgreSQL gelegt (nicht „SQL allgemein"), damit PostgreSQL-spezifische Mittel wie partielle Unique-Indizes nutzbar sind.

---

## ADR-003 – Betrieb über Docker Compose

**Kontext:** Das Projekt soll in Bewerbungen vorführbar sein und mit wenig Aufwand starten.

**Entscheidung:** Drei Dienste in Docker Compose: `nginx`, `php` (PHP-FPM), `db` (PostgreSQL). Ergänzt am 2026-11-27 um `cron` für zeitgesteuerte Aufgaben (ADR-015) und `gotenberg` für die PDF-Erzeugung (ADR-016).

**Konsequenzen:** Start mit einem Befehl, der NGINX-Betrieb ist von Anfang an abgedeckt und reproduzierbar.

---

## ADR-004 – Datenbankstruktur

**Entscheidung:**
- Reparatur und Wartung teilen sich je eine gemeinsame Tabelle über ein Feld `type` (`REPAIR` / `MAINTENANCE`): `service_request`, `service_order`. Dazu `contact_form`, `order_completion` und `number_counter`.
- Jede Tabelle hat eine technische `id` als Primärschlüssel. Die lesbaren Nummern (z. B. `AN-R-…`) sind eine eigene eindeutige Spalte, kein Schlüssel.
- Aufträge kopieren keine Antragsdaten, sondern verweisen per Fremdschlüssel auf den Antrag.
- Zeitstempel werden in UTC (`TIMESTAMPTZ`) gespeichert und erst in Twig als `DD.MM.JJJJ-hh:mm:ss` formatiert.
- Statt zweier Booleans (Storno / Abgeschlossen) trägt jede Fachtabelle ein Feld `status`.

**Umsetzung (Migration `Version20261126212734`):**
- Typ, Status und Quelle sind PHP-Enums, gespeichert als Text (`REPAIR`, `OPEN`, `WEB` …). Zusätzliche CHECK-Constraints lassen nur gültige Werte zu, ebenso nicht-negative Preise und Zählerwerte von 1 bis 9999. Die CHECK-Constraints sind in der Migration von Hand ergänzt, Doctrine verfolgt sie nicht.
- Abweichung von der ersten Fassung: Nur `service_request` hat eine Spalte `type`. `service_order` speichert keinen eigenen Typ, er ergibt sich aus dem verknüpften Antrag. So können Antrag und Auftrag nie unterschiedliche Typen haben (keine kopierten Antragsdaten, siehe oben).
- „Höchstens ein nicht stornierter Auftrag pro Antrag“ und „höchstens ein nicht stornierter Abschluss pro Auftrag“ (Changes §9) sind partielle Unique-Indizes. Ihre `WHERE`-Bedingung steht im Mapping genau so, wie PostgreSQL sie normalisiert (`((status)::text <> 'CANCELLED'::text)`), sonst meldet Doctrine bei jedem Schemavergleich eine Abweichung.
- `contact_form.ip_address` ist `VARCHAR(45)` (IPv6), `contact_form.source` unterscheidet `WEB` und `MANUAL`.
- Löscht man ein Kontaktformular, wird der zugehörige Antrag mitgelöscht (`ON DELETE CASCADE`). Anträge mit Aufträgen lassen sich nicht löschen (Fremdschlüssel ohne Cascade). Das passt zu den Löschregeln in Changes §11.

**Konsequenzen:** Der Auftragsabschluss kann per Fremdschlüssel sauber auf genau eine Auftragstabelle zeigen (ginge mit getrennten Reparatur-/Wartungstabellen nicht). Rund die Hälfte an doppeltem Code entfällt. Ein `status`-Feld schließt widersprüchliche Zustände aus, die zwei Booleans erlaubt hätten.

---

## ADR-005 – Fortlaufende Nummern über einen atomaren Zähler

**Kontext:** Nummern wie `AN-R-JJJJMMDDXXXX` müssen pro Tag lückenlos und ohne Doppelvergabe entstehen, auch bei gleichzeitigen Anfragen.

**Entscheidung:** Eine Tabelle `number_counter` (`prefix`, `counter_date`, `current_value`) wird per `INSERT … ON CONFLICT … DO UPDATE … RETURNING` in derselben Transaktion wie der Datensatz hochgezählt.

**Umsetzung (`App\Numbering\NumberGenerator`):**
- Das Datum der Nummer und der Tageswechsel des Zählers richten sich nach `Europe/Berlin` (Parameter `app.business_timezone`), nicht nach UTC.
- Der Generator verweigert den Aufruf außerhalb einer Transaktion.
- Überlauf: Das Upsert erhöht nur, solange der Wert unter 9999 liegt (`DO UPDATE … WHERE current_value < 9999`). Kommt keine Zeile zurück, wirft der Generator `NumberRangeExhaustedException`. Der CHECK-Constraint aus ADR-004 sichert das zusätzlich ab.

**Konsequenzen:** Keine Doppelvergaben, bei Fehlern rollt der Zähler mit zurück. Der Zähler startet pro Präfix und Tag bei 0001.

---

## ADR-006 – Zugriffsschutz für den Firmenbereich

**Kontext:** Der Firmenbereich enthält personenbezogene Kundendaten. Verschleierte oder „verschlüsselte" URLs sind kein Zugriffsschutz, weil URLs in Logs, Verläufen und Screenshots landen.

**Entscheidung:**
- Symfony-Security-Firewall auf dem Präfix `/admin`, ein einzelner Benutzer ohne Benutzertabelle. Seit 2026-11-30 liefert ihn `App\Security\EnvAdminUserProvider`; Symfonys `memory`-Provider kann den Namen nicht aus der Umgebung lesen, weil er dort ein Konfigurationsschlüssel ist.
- Benutzername und Passwort-Hash stehen **nicht** in der Konfiguration, sondern in den Umgebungsvariablen `ADMIN_USERNAME` und `ADMIN_PASSWORD_HASH` in `.env.local`. Das Repo ist privat, soll aber als Portfolio öffentlich werden können; dort wäre ein Hash offline per Brute-Force angreifbar. Ist eine der Variablen leer, kann sich niemand anmelden. Eine Änderung beendet bestehende Sitzungen.
- Login per Formular mit CSRF-Token, Login-Throttling (5 Versuche je 15 Minuten), Logout nur per POST mit CSRF-Token.
- Es gibt keinen öffentlichen Demo-Login. Für Vorführungen zeigt der Entwickler den Firmenbereich selbst.
- Zusätzlich IP-Freigabe (`allow`/`deny`) für `/admin` in NGINX, nur im echten Betrieb (in `docker/nginx/default.conf` vorbereitet, auskommentiert). Bei wechselnden IPs ein VPN mit fester IP.
- Die Firmen-URLs dürfen normal und lesbar sein.

**Konsequenzen:** Echter Schutz statt Verstecken. Der Kundenbereich bleibt öffentlich.

---

## ADR-007 – Schutz der öffentlichen Formulare

**Entscheidung:** Für die Kundenformulare: Symfony Rate Limiter, Honeypot-Feld, optional ein datenschutzfreundliches Captcha (kein Google reCAPTCHA), CSRF-Schutz (bei Symfony-Formularen aktiv), serverseitige Validierung.

**Umsetzung:** Rate Limiter `public_form` (Sliding Window, 5 Einsendungen je IP in 15 Minuten, im Testmodus aus). Das Honeypot-Feld `website` ist per CSS aus dem sichtbaren Bereich geschoben, nicht `type="hidden"`, damit einfache Bots es ausfüllen. Ein Captcha ist noch nicht eingebaut (siehe offene Punkte in `Changes_0.0.1.md`).

**Konsequenzen:** Grundschutz gegen Spam und Massen-Einsendungen, ohne zusätzliche Datenschutzprobleme durch Drittanbieter.

---

## ADR-008 – Transport, echte Client-IP, Geheimnisse

**Entscheidung:**
- HTTPS (z. B. Let's Encrypt), HSTS und Sicherheits-Header (CSP, X-Frame-Options) in NGINX.
- Trusted Proxies in Symfony konfigurieren, damit hinter NGINX die echte Client-IP erkannt wird.
- Zugangsdaten in `.env.local`, von Anfang an in `.gitignore`.
- Twig-Autoescaping (XSS) und Doctrine-Prepared-Statements (SQL-Injection) als Standard.

**Konsequenzen:** Ohne Trusted Proxies wäre die gespeicherte IP falsch oder fälschbar. Da das Repo öffentlich werden kann, dürfen keine Geheimnisse eingecheckt werden.

**Präzisierung (Umsetzung):** In der aktuellen Aufstellung spricht NGINX per FastCGI direkt mit PHP-FPM und übergibt die Client-IP als `REMOTE_ADDR`. Symfony ist damit nicht „hinter einem Proxy“, Trusted Proxies sind noch nicht nötig. Sie werden erst konfiguriert, wenn ein weiterer Reverse Proxy (z. B. ein Load Balancer) vor NGINX kommt, und dann nur für dessen Adresse. Eine pauschale Freigabe würde `X-Forwarded-For` fälschbar machen. Lokal unter Docker Desktop erscheint die IP des Docker-Gateways.

---

## ADR-009 – AGB als versionierte Twig-Dateien

**Kontext:** Ein erzeugtes Auftrags-PDF muss die AGB zeigen, die zum Zeitpunkt des Auftrags galten, auch wenn sich die AGB später ändern.

**Entscheidung:** Die AGB liegen als versionierte Twig-Dateien (`templates/legal/terms/<version>.html.twig`, Version = Datum des Inkrafttretens). Bestehende Versionsdateien werden nie geändert, Änderungen bekommen eine neue Datei. Der Auftrag speichert in `service_order.terms_version` die bei seiner Erstellung gültige Version.

**Konsequenzen:** Einfacher als eine eigene Datenbanktabelle, und Git dokumentiert die Historie. Das Auftrags-PDF ist jederzeit reproduzierbar und zeigt den damals vereinbarten Text.

**Umsetzung:** Das Auftrags-PDF verweist auf die Route `/agb/<version>`. Sie zeigt genau die Fassung des Auftrags, auch wenn es inzwischen eine neuere gibt (mit Hinweis und Link zur aktuellen Fassung). `/agb` zeigt immer die aktuelle Fassung.

---

## ADR-010 – Routing: getrennte Bereiche, sprechende URLs

**Entscheidung:**
- Kundenbereich mit sprechenden, deutschen URLs (`/fix`, `/fix/reparatur`, `/kontakt`, `/impressum` …).
- Firmenbereich unter dem Präfix `/admin`, geschützt (ADR-006).
- Datenändernde Aktionen laufen als POST mit CSRF-Token, nie als einfacher Link.

**Konsequenzen:** Die lesbaren Nummern dürfen in Admin-URLs stehen, weil der Bereich ohnehin geschützt ist.

---

## ADR-011 – Sprachtrennung Code / Oberfläche

**Entscheidung:** Code, Tabellen und Bezeichner sind englisch und einheitlich benannt. Die Oberfläche ist deutsch über das Symfony-Übersetzungssystem (englische Schlüssel, deutsche Werte). URLs sind deutsch, als bewusste Ausnahme von der englischen Namensregel.

**Konsequenzen:** Klare, konsistente Benennung im Code; die Oberfläche bleibt für deutsche Nutzer verständlich.

---

## ADR-012 – Backups und Schema-Rollback

**Entscheidung:** Schema-Änderungen ausschließlich über Doctrine Migrations (mit `down()`). Datenbank-Backups über `pg_dump`, Ablage außerhalb des Servers.

**Begründung der externen Ablage:** Ein Backup auf demselben Server schützt nicht vor den Fällen, für die es gedacht ist. Bei einem Hardware-Ausfall, wenn der Hoster den Server löscht, bei einem Angriff oder nach einem eigenen Fehler (z. B. `docker compose down -v`) wären Datenbank und Backup gleichzeitig verloren. Ein Angreifer mit Zugriff auf den Server könnte die Backups zudem löschen oder verschlüsseln. Die Ablage folgt deshalb der 3-2-1-Regel: drei Kopien, zwei verschiedene Medien, eine davon an einem anderen Ort (Runbook §4).

**Konsequenzen:** GitHub sichert nur den Code. Die Aufbewahrungsdauer der Backups muss zu den Löschfristen (`Changes_0.0.2.md`) passen.

**Umsetzung (2026-11-28):**
- Der Cron-Container (ADR-015) führt jede Nacht um 02:30 UTC `docker/cron/backup.sh` aus, eine halbe Stunde nach dem Cleanup. Das Image enthält dafür `postgresql17-client`, also `pg_dump` und `pg_restore` in derselben Hauptversion wie der Server.
- Format: `pg_dump --format=custom` (komprimiert, Tabellen einzeln wiederherstellbar), ohne Eigentümer und Rechte, damit sich das Backup in jede Datenbank einspielen lässt. Dateiname `anvil-<UTC-Zeit>.dump`.
- Das Skript schreibt zuerst in eine `.partial`-Datei, prüft sie mit `pg_restore --list` und benennt sie erst dann um. Ein abgebrochenes oder unlesbares Backup bleibt also nie liegen, und der Job endet mit einem Fehler im Log.
- Ablage in `var/backups/` (nicht im Git, `/var/` steht in `.gitignore`), Dateirechte nur für den Eigentümer (`umask 077`), weil die Backups personenbezogene Daten enthalten.
- Aufbewahrung 7 Tage (Changes §11): Nach jedem Backup löscht das Skript Backups, die älter als 7 Tage sind. Einstellbar über `BACKUP_RETENTION_DAYS`, der Ordner über `BACKUP_DIR`.
- Wiederherstellung mit `docker/cron/restore.sh <Datei> --yes`: `pg_restore --clean --if-exists --single-transaction`, also ganz oder gar nicht. Ohne `--yes` bricht das Skript ab. Mit `RESTORE_DATABASE_URL` lässt sich ein Backup in eine andere Datenbank einspielen und prüfen, ohne die echten Daten anzufassen.
- `DATABASE_URL` wird wiederverwendet; die Doctrine-Parameter (`serverVersion`, `charset`) schneiden die Skripte ab, weil libpq sie nicht kennt.
- Die CI prüft alle Skripte in `docker/cron/` mit ShellCheck (ADR-017).
- Verworfen: eigenes Backup-Image oder ein Symfony-Command. `pg_dump` ist ein einzelner Aufruf, ein Shell-Skript im vorhandenen Cron-Container ist das Einfachste.
- **Fotos (ADR-018, ergänzt am 2026-11-28):** Jedes Backup besteht aus zwei Dateien mit demselben Zeitstempel: `anvil-<Zeit>.dump` und `anvil-<Zeit>.images.tar` mit dem Foto-Ordner (unkomprimiert, Fotos sind schon komprimiert). Beide werden vor dem Umbenennen geprüft (`tar -tf`) und gemeinsam nach 7 Tagen gelöscht. `restore.sh` stellt die Fotos aus dem Archiv neben dem Dump wieder her: erst in einen Nachbarordner entpacken, dann tauschen, Eigentümer `www-data` (`UPLOAD_OWNER`), damit PHP-FPM sie lesen kann. Im Prüfmodus (`RESTORE_DATABASE_URL`) wird das Archiv nur gelesen. Ältere Backups ohne Archiv lassen die Fotos unverändert. Der Foto-Ordner wird nie vom Backup-Skript angelegt, weil er sonst root gehören würde.

**Ablage außerhalb des Servers:** seit 2026-11-30 vorbereitet, siehe ADR-020.

---

## ADR-013 – Statusübergänge in einem Workflow-Service mit Zeilensperren

**Kontext:** Jede Aktion (Auftrag erstellen, Abschluss, Storno) ändert zwei Datensätze und muss die erlaubten Übergänge aus Changes §9 einhalten, auch wenn zwei Personen gleichzeitig klicken.

**Entscheidung:**
- Alle Übergänge liegen in `App\Workflow\ServiceWorkflow`, Controller rufen nur diesen Service auf.
- Jede Aktion läuft in einer Transaktion. Die beteiligten Datensätze werden zuerst gesperrt und neu gelesen (`SELECT … FOR UPDATE`), erst dann wird der Status geprüft.
- Unerlaubte Übergänge werfen `InvalidTransitionException`. Ihre Meldung ist ein Übersetzungsschlüssel, den der Controller als Hinweis anzeigt.
- Eigene Transaktionsklammer statt `EntityManager::wrapInTransaction()`, weil Letzteres den EntityManager bei jeder Exception schließt. Alle Prüfungen laufen, bevor etwas geändert wird.

**Konsequenzen:** Geschäftsregeln stehen an einer Stelle und sind ohne HTTP testbar. Die partiellen Unique-Indizes (ADR-004) bleiben als letzte Absicherung.

---

## ADR-014 – Oberfläche: eigenes CSS ohne Build-Schritt

**Entscheidung:**
- Ein eigenes Stylesheet (`assets/styles/app.css`), ausgeliefert über Symfony AssetMapper. Kein CSS-Framework, kein Node, kein Build-Schritt.
- Kein Inline-JavaScript. Die einzige Interaktion (Rückfrage vor einem Storno) hängt `assets/app.js` über `data-confirm` an Formulare, damit eine spätere CSP (ADR-008) ohne `unsafe-inline` auskommt.
- Ein gemeinsames Formular-Theme (`templates/form/theme.html.twig`) und kleine Twig-Bausteine unter `templates/components/`.
- Mobil: Die Menüleiste lässt sich horizontal wischen, Tabellen werden unter 720 px zu Karten.
- Zeitstempel werden über die Twig-Konfiguration in `Europe/Berlin` und im Format `d.m.Y-H:i:s` angezeigt, Beträge mit deutschem Zahlenformat.

**Konsequenzen:** Wenig Abhängigkeiten, schneller Start, das CSS zeigt eigenes Können. Bei wachsendem Umfang wäre ein Framework später nachrüstbar.

**Farbschema (Changes §16, Stand 2026-11-28, ersetzt das Indigo-Schema vom selben Tag):**
- Alle Farben stehen als CSS-Variablen an zwei Stellen: in `:root` von `assets/styles/app.css` (Webseiten) und in `:root` von `templates/pdf/_base.html.twig` (PDFs, dort inline, ADR-016). Fest eingetragene Akzentwerte gibt es nicht mehr; nur `public/favicon.svg` enthält die Logo-Farbe direkt.
- `--c-brand: #6155ff` für das Logo-Feld, `--c-brand-light: #8a81ff` für Linien und Bereichsmarkierungen (aktiver Menüpunkt, Schritte, neutrale Kennzahlen; im PDF `--brand-light` für Briefkopf-Linie und Preisfeld-Rand). Gegen die dunkle Menüleiste 4,6 : 1, gegen Weiß 3,2 : 1. Alle Indigo-Töne sind rechnerisch aus `#6155ff` abgeleitet: dunkler = alle Kanäle × Faktor (gleiches RGB-Verhältnis), heller = Mischung mit Weiß (gleicher Farbton; das Verhältnis selbst kann nicht bleiben, weil Blau schon 255 ist). Die Herleitung steht im Kommentar in `:root`.
- Grüne Akzente: `--c-accent: #2f9e76`, `--c-accent-strong: #1f7a5a` (Links), `--c-accent-soft`/`--c-accent-border` (helle Flächen), `--c-accent-ink` (Schrift darauf), `--c-accent-on-dark` (auf den dunklen Leisten). `--c-primary` verweist auf das dunkle Grün.
- Buttons: eigene Variablen `--c-mint*` (Minz `#4cc095`, Rand `#2f9e76`, helles Minz für Nebenbuttons und Filter, dunkle Schrift `#05301f`). Eingabefelder sind weiß mit grauem Rand `--c-field-border: #8b95a1` (3,0 : 1 gegen Weiß), beim Fokus grüner Rand und grüner Schatten. Jeder Hover ist heller als der Ruhezustand (`--c-mint-hover`, `--c-mint-soft-hover`, `--c-danger-hover`). Storno-Buttons: `--c-danger: #b42318` mit weißer Schrift, Hover `#c62f22`; ein noch helleres Rot würde mit Weiß den Mindestkontrast verfehlen. `.button--compact` hat dieselbe Höhe wie die Filter, `.toolbar` setzt Filter und Aktionen in eine Zeile.
- Dunkle Leisten rein neutral grau ohne Farbstich (`--c-ink: #1e1e1e`, `--c-ink-soft: #2a2a2a`), Schrift darauf `--c-on-ink: #d4d4d4` und `--c-on-ink-muted: #a8a8a8`. Status „Offen“ (`--c-info`) ist eine dunklere Schrift `#4e44cc` (× 0,8) auf hellem `#e9e7ff` (86 % Weiß); „Abgeschlossen“ grün, „Storno“ grau.
- Kontraste nach WCAG AA berechnet (Schrift mindestens 4,5 : 1, Ränder, Fokus und Logo mindestens 3 : 1). Alle Paare erfüllen das, zum Beispiel Buttonschrift auf Minz 6,4 : 1 (Hover 8,1 : 1), Weiß auf Storno-Rot 6,6 : 1 (Hover 5,5 : 1), Status „Offen“ 5,7 : 1, Feldrand gegen Weiß 3,0 : 1, grüne Links auf Weiß 5,3 : 1, Logo-Feld gegen die Titelleiste 3,4 : 1.

**Pixel-Logo (Changes §16, umgesetzt am 2026-11-28):**
- Der Amboss ist eine SVG-Pixelgrafik auf einem 16 × 16-Raster mit `shape-rendering="crispEdges"`, ohne Rasterbild. Gleichfarbige Pixel einer Zeile sind zu einem `<rect>` zusammengefasst (54 Rechtecke).
- Baustein `templates/components/_logo.svg.twig` (Parameter `size`; Vielfache von 16 halten die Pixel scharf). Die Pixelzeichnung steht als Zeichenraster im Kommentar der Datei, damit sie sich nachvollziehen und ändern lässt. Titelleiste (32 px) und PDF-Briefkopf (36 px) binden den Baustein inline ein, die PDFs laden nichts nach (ADR-016).
- `public/favicon.svg` enthält dieselben Pixel auf dem Logo-Feld `#6155ff`. Das alte Data-URI-Favicon in `base.html.twig` ist entfernt.
- Der Amboss ist eine eigene Zeichnung im Blockgrafik-Stil. Pixelvorlagen aus Minecraft wurden nicht übernommen, weil sie urheberrechtlich geschützt sind.

---

## ADR-015 – Zeitgesteuerte Aufgaben im eigenen Cron-Container

**Kontext:** Die Löschfristen (Changes §11) müssen täglich umgesetzt werden. Docker Compose hatte keinen Dienst dafür.

**Entscheidung:**
- Eigener Dienst `cron` in `compose.yaml`. Er nutzt dasselbe Image und denselben Code wie `php`, startet aber busybox `crond` statt PHP-FPM. Ein Prozess pro Container bleibt gewahrt.
- Die Jobs stehen in `docker/cron/crontab`. `docker/cron/entrypoint.sh` installiert die Crontab und sichert die Container-Umgebung (`DATABASE_URL` …) in `/run/anvil-cron.env`, nur für root lesbar. Der Grund: `crond` startet Jobs ohne Umgebungsvariablen.
- Ausgaben der Jobs landen im Container-Log (`docker compose logs cron`).
- Zeiten in der Crontab sind UTC. Der Cleanup läuft um 02:00 UTC, also nachts um 3 bzw. 4 Uhr deutscher Zeit.
- Die Jobs laufen als root, genau wie `docker compose exec php …`. Für einen echten Linux-Server müssten Jobs und PHP-FPM unter demselben Benutzer laufen, damit es keine Rechteprobleme in `var/` gibt (offener Punkt).
- Verworfen: Cron im `php`-Container (zwei Prozesse in einem Container) und Symfony Scheduler (braucht einen dauerhaft laufenden Messenger-Worker, mehr Aufwand für eine einzige tägliche Aufgabe).

**Umsetzung der Löschfristen:** `App\Retention\DataRetention` setzt die Regeln mit drei SQL-Anweisungen in einer Transaktion um. Unbearbeitete Anträge werden über ihr Kontaktformular gelöscht, der Antrag folgt per `ON DELETE CASCADE` (ADR-004). Der Command `app:cleanup-expired-data` ruft das auf. Mit `--dry-run` führt er dieselben Anweisungen aus und rollt sie zurück, die angezeigten Zahlen sind also exakt.

**Konsequenzen:** Ein Befehl startet alles, Zeitpläne sind versioniert. Weitere Jobs kommen als neue Zeile in die Crontab, so wie das nächtliche Backup (ADR-012).

---

## ADR-016 – PDF-Erzeugung mit Gotenberg

**Kontext:** Auftrag und Auftragsabschluss werden als PDF an den Kunden gegeben (Changes §8 B/C). Die Dokumente sollen sauber gestaltet sein und sich jederzeit identisch neu erzeugen lassen.

**Entscheidung:**
- Eigener Dienst `gotenberg` (Image `gotenberg/gotenberg:8`) in Docker Compose. Er rendert HTML mit Chromium zu PDF. Twig erzeugt das HTML, `App\Pdf\GotenbergClient` schickt es über den Symfony-HTTP-Client (`GOTENBERG_URL`) an Gotenberg.
- Die Dokumente werden nicht gespeichert, sondern bei jedem Download aus den Datenbankdaten erzeugt. Weil Nummern, Preise und AGB-Version unveränderlich am Datensatz hängen, sieht ein erneut erzeugtes PDF gleich aus.
- Download per GET-Route im Firmenbereich (`/admin/auftraege/{nummer}/pdf`, `/admin/abschluesse/{nummer}/pdf`). Die Antwort trägt `Content-Disposition: attachment` und `Cache-Control: no-store`, weil sie personenbezogene Daten enthält.
- Absicherung von Gotenberg: kein veröffentlichter Port (nur im Docker-Netz erreichbar), JavaScript in Chromium aus, Chromium darf nur Gotenbergs eigene Dateien unter `/tmp` öffnen (`--chromium-allow-list`), also keine Anfragen ins Netz. LibreOffice-Routen und Webhooks sind abgeschaltet. Alle Styles und das Logo stehen inline im HTML.
- Fehler beim Rendern führen zu einem Hinweis auf der Detailseite statt zu einer Fehlerseite.
- In Tests ersetzt `tests/Pdf/FakeGotenberg` den Dienst (`mock_response_factory`), die Tests brauchen keinen laufenden Gotenberg.
- Verworfen: Dompdf (reines PHP, kein zusätzlicher Dienst, aber nur eingeschränktes CSS ohne Flexbox und Grid).

**Konsequenzen:** Layouts mit modernem CSS wie im Browser, Seitenzahlen über die Chromium-Fußzeile. Dafür ein zusätzlicher Dienst mit einem großen Image (rund 2,4 GB).

---

## ADR-017 – Codequalität und Continuous Integration

**Kontext:** Das Repo ist ein Portfolio-Projekt. Jede Änderung soll automatisch geprüft werden, und die Prüfungen sollen lokal genauso laufen wie auf GitHub.

**Entscheidung:**
- **Code-Stil:** PHP-CS-Fixer mit dem Symfony-Regelwerk inklusive der „riskanten“ Regeln und `declare(strict_types=1)` in jeder Datei (`.php-cs-fixer.dist.php`).
- **Statische Analyse:** PHPStan auf der strengsten Stufe (`max`) mit den Erweiterungen für Symfony (kennt den echten Service-Container), Doctrine (prüft DQL und Mappings) und PHPUnit (`phpstan.dist.neon`). Skeleton-Dateien von Symfony (`bin/`, `public/`) werden nicht analysiert.
- **Bewusste Ausnahmen, jeweils mit Begründung in der Konfiguration:**
  - Entity-Felder dürfen `?string` sein, obwohl die Spalte `NOT NULL` ist. Sie werden über Formulare befüllt und sind bis zur Validierung leer.
  - `NumberCounter` wird nie über das ORM geschrieben (ADR-005).
- **Lint:** `composer.json` (inklusive Abgleich mit `composer.lock`), Service-Container, YAML, Twig und Übersetzungen.
- **Ergebnisse aus der Datenbank** werden nicht ungeprüft umgewandelt, sondern vorher auf ihren Typ geprüft (z. B. `App\Repository\StatusCounts`, Test-Helfer `fetchInt()`/`fetchString()`).
- **Composer-Skripte** als einzige Quelle der Prüfbefehle: `composer cs`, `cs:fix`, `stan`, `lint`, `test` und `composer ci` für alles zusammen.
- **GitHub Actions** (`.github/workflows/ci.yml`) bei jedem Push auf `main`, bei Pull Requests und von Hand. Zwei parallele Jobs:
  - *Code quality:* Stil, PHPStan, Lint, `composer audit` (bekannte Sicherheitslücken in Abhängigkeiten) und ShellCheck für die Skripte in `docker/cron/`.
  - *Tests:* echte PostgreSQL 17 als Service-Container, Migrationen ausführen, `doctrine:schema:validate` (Migrationen passen zum Mapping), PHPUnit. Gotenberg wird in Tests gefälscht (ADR-016) und braucht in der CI keinen Dienst.
- Der Workflow darf nur lesen (`permissions: contents: read`). Ein neuer Push bricht den noch laufenden Lauf derselben Branch ab.

**Konsequenzen:** Fehler fallen vor dem Merge auf, das README zeigt den Status als Badge. Die strenge PHPStan-Stufe zwingt zu sauberen Typen, kostet aber bei neuem Code etwas Mehraufwand.

---

## ADR-018 – Fotos zu Anträgen: Ablage im Dateisystem

**Kontext:** Kunden sollen zu einem Antrag bis zu drei Fotos mitschicken (Changes §8 A). Die Fotos enthalten personenbezogene Daten, müssen gesichert und mit dem Antrag gelöscht werden.

**Entscheidung:**
- **Ablage:** Dateien im privaten Ordner `var/uploads/requests/` (`app.upload_dir`), außerhalb von `public/`, also nie direkt über NGINX erreichbar. In Tests `var/test/uploads/`. Die Datenbank speichert nur Metadaten in der Tabelle `request_image`: Antrag (FK mit `ON DELETE CASCADE`), Position 1–3, Dateiname (eindeutig), MIME-Typ, Größe, Zeitpunkt. CHECK-Constraints sichern Position, Typ und Größe ab, ein Unique-Index (Antrag, Position) verhindert doppelte Positionen.
- **Kein Kopieren:** Auftrag und Abschluss erreichen die Fotos über `ServiceOrder → ServiceRequest → images`.
- **Prüfung im Formular** (`ServiceRequestType`, nicht gemapptes Feld `images`): `Count(max: 3)` und je Datei `Image` (max. 10 MB, MIME-Typ aus dem Dateiinhalt per fileinfo, nur `image/jpeg`, `image/png`, `image/webp`, außerdem muss `getimagesize` ein Bild erkennen). Der Dateiname des Nutzers wird nie verwendet.
- **Speichern** (`App\Upload\RequestImageStorage`): Der Name folgt Changes §8 A und braucht die Antragsnummer. Deshalb verschiebt `ServiceWorkflow::submitRequest()` die Dateien innerhalb der Transaktion, nachdem die Nummer vergeben ist. Scheitert etwas, rollt die Datenbank zurück und bereits verschobene Dateien werden gelöscht. Dateirechte `0600`.
- **Unverändert gespeichert** (Wunsch des Betreibers, Changes §8 A): keine Neukodierung, keine Verkleinerung, Metadaten bleiben erhalten. Deshalb kein GD/Imagick im Image.
- **Auslieferung** nur im Firmenbereich über `GET /admin/fotos/{dateiname}` (`Admin\ImageController`). Die Datei wird über ihren Datensatz gesucht, beliebige Pfade sind damit ausgeschlossen. Header: `Content-Type` aus dem Datensatz, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`, `Cache-Control: no-store`.
- **Grenzen:** PHP `upload_max_filesize=10M`, `post_max_size=32M` (Dockerfile), NGINX `client_max_body_size 32m`.
- **Löschen** (ADR-015): `DataRetention` liest vor dem Löschen eines Antrags die Dateinamen seiner Fotos und löscht die Dateien nach dem Commit. Zusätzlich entfernt der nächtliche Cleanup Dateien ohne Datensatz, wenn sie älter als eine Stunde sind (Reste nach einem Absturz). Ein Probelauf zählt nur.
- **Backup** gemeinsam mit der Datenbank (ADR-012).
- **Rechte im Container:** PHP-FPM schreibt als `www-data`, Cron und Backups laufen als root. Root darf alles lesen; damit der Webserver nach einer Wiederherstellung wieder lesen kann, setzt `restore.sh` den Eigentümer zurück.
- Verworfen: Fotos als `BYTEA` in PostgreSQL (aufgeblähte Dumps, Speicher bei jeder Abfrage) und direkt ein Objektspeicher (S3) für die Uploads (zusätzliche Abhängigkeit, solange es keinen Server gibt).

**Konsequenzen:** Einfache, schnelle Ablage ohne zusätzliche Dienste. Datenbank und Dateien müssen gemeinsam gesichert und wiederhergestellt werden; das übernehmen `backup.sh` und `restore.sh`. Wird später auf mehrere Server oder einen Objektspeicher umgestellt, ändert sich nur `RequestImageStorage`.

---

## ADR-019 – Produktionsbetrieb

**Kontext:** Anvil soll auf einem gemieteten Server laufen. Die bisherige Aufstellung ist nur für die Entwicklung gedacht: eingehängter Code, `APP_ENV=dev`, HTTP, Standardpasswörter.

**Entscheidung (2026-11-30):**
- **Eigene Datei `compose.prod.yaml`** mit eigenem Projektnamen `anvil-prod` statt einer Überlagerung der Entwicklungsdatei. Aufruf nur über `docker/prod/compose.sh`, Werte aus `.env.prod.local` (nicht im Git).
- **Images:** ein Dockerfile mit den Stufen `dev`, `prod` (Code, Abhängigkeiten ohne Entwicklungspakete, kompilierte Assets, vorgewärmter Cache) und `web` (NGINX mit den öffentlichen Dateien desselben Builds). Der Code gehört root, beschreibbar ist nur `var/`. `.dockerignore` hält Geheimnisse und private Notizen aus den Images.
- **HTTPS:** NGINX mit Let's Encrypt, Certbot im eigenen Container (Webroot-Verfahren, Erneuerung zweimal täglich geprüft, NGINX lädt alle 12 Stunden neu). Ohne Zertifikat startet NGINX mit einem selbstsignierten. HSTS (30 Tage) nur mit echtem Zertifikat. Lokal bleibt es bei HTTP.
- **Seitenschutz:** Basic Auth vor der ganzen Seite, standardmäßig an; ohne Zugangsdaten startet NGINX nicht. Ausgenommen ist nur der Nachweis für Let's Encrypt. Optional IP-Liste für `/admin`.
- **CSP** ohne Inline-Skripte und fremde Domains. Dafür ersetzt ein einfacher Stylesheet- und Skript-Link die Import-Map; damit entfällt auch ein Polyfill, das alte Browser von einer fremden Domain geladen hätten.
- **Netze:** Datenbank, PHP und Gotenberg liegen in einem internen Netz ohne Internetzugang; Cron erreicht zusätzlich den Cloud-Speicher (ADR-020). Nach außen offen sind nur 80 und 443. Anfragen an andere Hostnamen beantwortet NGINX nicht.
- **Logs:** IP-Adressen gekürzt, ohne Query-String; Fehler-Log nur ab `crit`, weil es volle Adressen enthielte. Größe je Dienst begrenzt.
- **Benutzer der Cron-Jobs:** `run-job.sh` startet Jobs in Produktion als `www-data`, demselben Benutzer wie PHP-FPM (`JOB_USER`), lokal weiter als root.
- **Geheimnisse** erzeugt `docker/prod/setup.sh` zufällig, Passwörter werden nur gehasht gespeichert. `deploy.sh` baut, sichert, migriert, startet und prüft eine Seite über NGINX und PHP.
- `symfony/monolog-bundle` ist jetzt eine normale Abhängigkeit; als Entwicklungspaket fehlte es in Produktion.
- Verworfen: Caddy oder Traefik vor NGINX (zusätzlicher Proxy, dann wären Trusted Proxies nötig) und ein Image-Registry (ein Server, Build dort genügt).

**Konsequenzen:** Lokal und auf dem Server laufen dieselben Basis-Images. Geprüft wurde lokal mit selbstsigniertem Zertifikat; Let's Encrypt, echte Client-IP und Verhalten auf Linux erst auf dem Server (`docs/rules/deployment.md`). Während eines Updates ist die Seite kurz nicht erreichbar.

---

## ADR-020 – Verschlüsselter Backup-Upload in einen Cloud-Speicher

**Kontext:** Backups müssen außerhalb des Servers liegen (ADR-012). Sie enthalten personenbezogene Daten, und ein Angreifer auf dem Server soll sie weder lesen noch löschen können.

**Entscheidung (2026-11-30):**
- Nach jedem Backup verschlüsselt `docker/cron/upload.sh` beide Dateien mit **age** und lädt sie mit **rclone** in einen S3-kompatiblen Bucket. Der Anbieter bleibt frei wählbar.
- **Nur der öffentliche Schlüssel** liegt auf dem Server. Entschlüsseln kann nur, wer den privaten Schlüssel hat; `fetch.sh` liest ihn von der Standardeingabe und speichert ihn nicht.
- **Löschen nach 7 Tagen** übernimmt eine Lifecycle-Regel des Buckets. Der Zugangsschlüssel darf deshalb nicht löschen. Gegen Überschreiben hilft die Versionierung, aber nur einen Tag lang: Länger aufgehobene alte Versionen würden die 7-Tage-Frist verlängern.
- Fehlgeschlagene Uploads werden beim nächsten Backup nachgeholt (Merker in `var/backups/.uploaded/`). Das lokale Backup bleibt erhalten, der Job endet mit einem Fehler. Eine halbe Konfiguration ist ein Fehler, keine ist erlaubt (lokal).
- **Warnung:** Healthcheck des Cron-Containers (`check.sh`, 26 Stunden) und optionaler Aufruf eines Überwachungsdienstes (`BACKUP_HEARTBEAT_URL`), der bei Ausbleiben Alarm schlägt. So fällt auch ein ganz ausgefallener Server auf.
- Cron hat dafür als einziger interner Dienst Internetzugang; die Zugangsdaten bekommt nur er. `deploy.sh` lässt sich von einem Speicherausfall nicht aufhalten.
- Verworfen: restic (braucht zum Aufräumen Löschrechte und das Passwort auf dem Server), rclone crypt (symmetrischer Schlüssel auf dem Server).

**Konsequenzen:** Geht der private Schlüssel verloren, sind die Cloud-Backups unbrauchbar. Jedes Backup enthält alle Fotos; bei vielen Fotos wächst die Datenmenge entsprechend. Getestet gegen einen lokalen S3-Server, nicht gegen einen echten Anbieter.

---

## Offene architektonische Punkte

- **Cloud-Speicher (ADR-020):** Der Upload ist fertig; Anbieter, Bucket mit Lifecycle-Regel und Schlüsselpaar fehlen noch.

**Erledigt am 2026-11-26:** Admin-Passwort-Hash (jetzt ADR-006), IP-Freigabe vs. Vorführbarkeit (ADR-006: kein öffentlicher Demo-Login, IP-Sperre nur im echten Betrieb), Zeitzone (ADR-005, ADR-014: `Europe/Berlin`), Zählerüberlauf (ADR-005).

**Erledigt am 2026-11-27:** Scheduler und Cleanup-Command (ADR-015), PDF-Erzeugung sowie Inhalt und Layout der PDF-Dokumente (ADR-016, Changes §8).

**Erledigt am 2026-11-28:** Backup-Aufbewahrung, Rotation und lokale Ablage (ADR-012), Farbschema mit Logo-Farbe `#6155ff`, Grau und Minzgrün sowie Pixel-Logo (ADR-014), Fotos zu Anträgen (ADR-018).

**Erledigt am 2026-11-30:** Benutzername aus der Umgebung (ADR-006), TLS, Benutzer der Cron-Jobs und Produktionsbetrieb (ADR-019), Backup-Upload und Warnung bei Ausfall (ADR-020).

---

## Änderungen in 0.0.2

Gegenüber 0.0.1 (Tag `v0.0.1`). Jede Änderung an einem Eintrag oben wird hier mit Datum und Nummer vermerkt.

- **2026-12-13, ADR-019:** Was in 0.0.1 nur lokal geprüft war, ist auf dem echten Server bestätigt (Debian 13, seit 2026-12-05): Let's-Encrypt-Zertifikat mit automatischer Verlängerung, echte Client-IP im Log, Firewall des Anbieters, Probe-Wiederherstellung eines nächtlichen Backups. Keine Änderung an der Architektur.
