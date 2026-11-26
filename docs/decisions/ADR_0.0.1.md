# ADR 0.0.1 – Architektonische Entscheidungen

Architecture Decision Record für den Release **Anvil 0.0.1**. Hält fest, *wie* das System gebaut ist. Fachliche Entscheidungen stehen in `Changes_0.0.1.md`. Diese Datei wird während der Entwicklung von 0.0.1 fortlaufend aktualisiert und zum Release eingefroren.

Status aller Einträge: **Angenommen** · Stand: 2026-11-21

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

**Entscheidung:** Drei Dienste in Docker Compose: `nginx`, `php` (PHP-FPM), `db` (PostgreSQL).

**Konsequenzen:** Start mit einem Befehl, der NGINX-Betrieb ist von Anfang an abgedeckt und reproduzierbar.

---

## ADR-004 – Datenbankstruktur

**Entscheidung:**
- Reparatur und Wartung teilen sich je eine gemeinsame Tabelle über ein Feld `type` (`REPAIR` / `MAINTENANCE`): `service_request`, `service_order`. Dazu `contact_form`, `order_completion` und `number_counter`.
- Jede Tabelle hat eine technische `id` als Primärschlüssel. Die lesbaren Nummern (z. B. `AN-R-…`) sind eine eigene eindeutige Spalte, kein Schlüssel.
- Aufträge kopieren keine Antragsdaten, sondern verweisen per Fremdschlüssel auf den Antrag.
- Zeitstempel werden in UTC (`TIMESTAMPTZ`) gespeichert und erst in Twig als `DD.MM.JJJJ-hh:mm:ss` formatiert.
- Statt zweier Booleans (Storno / Abgeschlossen) trägt jede Fachtabelle ein Feld `status`.

**Konsequenzen:** Der Auftragsabschluss kann per Fremdschlüssel sauber auf genau eine Auftragstabelle zeigen (ginge mit getrennten Reparatur-/Wartungstabellen nicht). Rund die Hälfte an doppeltem Code entfällt. Ein `status`-Feld schließt widersprüchliche Zustände aus, die zwei Booleans erlaubt hätten.

---

## ADR-005 – Fortlaufende Nummern über einen atomaren Zähler

**Kontext:** Nummern wie `AN-R-JJJJMMDDXXXX` müssen pro Tag lückenlos und ohne Doppelvergabe entstehen, auch bei gleichzeitigen Anfragen.

**Entscheidung:** Eine Tabelle `number_counter` (`prefix`, `counter_date`, `current_value`) wird per `INSERT … ON CONFLICT … DO UPDATE … RETURNING` in derselben Transaktion wie der Datensatz hochgezählt.

**Konsequenzen:** Keine Doppelvergaben, bei Fehlern rollt der Zähler mit zurück. Der Zähler startet pro Präfix und Tag bei 0001.

---

## ADR-006 – Zugriffsschutz für den Firmenbereich

**Kontext:** Der Firmenbereich enthält personenbezogene Kundendaten. Verschleierte oder „verschlüsselte" URLs sind kein Zugriffsschutz, weil URLs in Logs, Verläufen und Screenshots landen.

**Entscheidung:**
- Symfony-Security-Firewall auf dem Präfix `/admin`, ein Benutzer mit gehashtem Passwort in der Konfiguration (keine Benutzertabelle nötig).
- Zusätzlich IP-Freigabe (`allow`/`deny`) für `/admin` in NGINX. Bei wechselnden IPs ein VPN mit fester IP.
- Die Firmen-URLs dürfen normal und lesbar sein.

**Konsequenzen:** Echter Schutz statt Verstecken. Der Kundenbereich bleibt öffentlich.

---

## ADR-007 – Schutz der öffentlichen Formulare

**Entscheidung:** Für die Kundenformulare: Symfony Rate Limiter, Honeypot-Feld, optional ein datenschutzfreundliches Captcha (kein Google reCAPTCHA), CSRF-Schutz (bei Symfony-Formularen aktiv), serverseitige Validierung.

**Konsequenzen:** Grundschutz gegen Spam und Massen-Einsendungen, ohne zusätzliche Datenschutzprobleme durch Drittanbieter.

---

## ADR-008 – Transport, echte Client-IP, Geheimnisse

**Entscheidung:**
- HTTPS (z. B. Let's Encrypt), HSTS und Sicherheits-Header (CSP, X-Frame-Options) in NGINX.
- Trusted Proxies in Symfony konfigurieren, damit hinter NGINX die echte Client-IP erkannt wird.
- Zugangsdaten in `.env.local`, von Anfang an in `.gitignore`.
- Twig-Autoescaping (XSS) und Doctrine-Prepared-Statements (SQL-Injection) als Standard.

**Konsequenzen:** Ohne Trusted Proxies wäre die gespeicherte IP falsch oder fälschbar. Da das Repo öffentlich ist, dürfen keine Geheimnisse eingecheckt werden.

---

## ADR-009 – AGB als versionierte Twig-Dateien

**Kontext:** Ein erzeugtes Auftrags-PDF muss die AGB zeigen, die zum Zeitpunkt des Auftrags galten, auch wenn sich die AGB später ändern.

**Entscheidung:** Die AGB liegen als versionierte Twig-Dateien (`templates/legal/terms/<version>.html.twig`, Version = Datum des Inkrafttretens). Bestehende Versionsdateien werden nie geändert, Änderungen bekommen eine neue Datei. Der Auftrag speichert in `service_order.terms_version` die bei seiner Erstellung gültige Version.

**Konsequenzen:** Einfacher als eine eigene Datenbanktabelle, und Git dokumentiert die Historie. Das Auftrags-PDF ist jederzeit reproduzierbar und zeigt den damals vereinbarten Text.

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

**Konsequenzen:** GitHub sichert nur den Code. Die Aufbewahrungsdauer der Backups muss zu den Löschfristen (`Changes_0.0.1.md`) passen.

---

## Offene architektonische Punkte

- Inhalt und genaues Layout der PDF-Dokumente (Auftrag, Auftragsabschluss) sind noch nicht festgelegt.
- **PDF-Erzeugung:** Bibliothek bzw. Dienst noch offen (z. B. Dompdf, Gotenberg). Außerdem offen, wie der Download technisch läuft: Ein Datei-Download direkt als Antwort auf den POST verträgt sich schlecht mit Post/Redirect/Get. Vorschlag: nach dem POST auf die Detailseite weiterleiten und das PDF dort per GET-Link (jederzeit erneut) anbieten.
- **Admin-Passwort-Hash (ADR-006):** Liegt der Hash „in der Konfiguration“ im öffentlichen Repo, ist er offline per Brute-Force angreifbar. Vorschlag: Hash als Umgebungsvariable in `.env.local` (vgl. ADR-008 und Runbook §3), in der Konfiguration nur der Verweis darauf.
- **IP-Freigabe vs. Vorführbarkeit (ADR-003 / ADR-006):** Die NGINX-IP-Sperre für `/admin` verhindert, dass Dritte (z. B. Recruiter) den Firmenbereich ansehen können. Zu entscheiden: IP-Sperre nur im echten Betrieb, und für die Demo ein eigener Modus (z. B. öffentlich genannter Demo-Login, regelmäßiger Daten-Reset)?
- **Zeitzone:** Gespeichert wird in UTC (ADR-004). Offen ist die Anzeigezeitzone (vermutlich `Europe/Berlin`) und in welcher Zeitzone das Datum `JJJJMMDD` für die Nummern (ADR-005) und der Tageswechsel des Zählers bestimmt wird. Bei UTC bekäme z. B. ein Antrag um 00:30 Uhr deutscher Zeit das Datum des Vortags. Siehe auch `Changes_0.0.1.md`.
- **Scheduler für den Cleanup-Command:** Docker Compose (ADR-003) enthält keinen Dienst, der `app:cleanup-expired-data` täglich ausführt. Zu entscheiden: eigener Cron-Container, Cron im `php`-Container oder Symfony Scheduler mit Messenger-Worker.
- **TLS-Zertifikate:** Für Let's Encrypt (ADR-008) fehlt ein Dienst in Docker Compose (z. B. Certbot). Offen ist auch, wie die lokale Entwicklung läuft (HTTP oder selbstsigniertes Zertifikat).
- **Backup-Aufbewahrung (ADR-012):** Eine konkrete Aufbewahrungsdauer für `pg_dump`-Backups fehlt noch. Gelöschte Daten (30-Tage-Frist, IP nach 7 Tagen) bleiben sonst in Backups erhalten. Dauer, Rotation und Ablageort festlegen.
- **Zählerüberlauf (ADR-005):** Verhalten bei mehr als 9999 Nummern pro Präfix und Tag ist nicht festgelegt. Mindestens ein definierter Fehler statt einer fünfstelligen Nummer.
