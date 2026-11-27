# Changes 0.0.1 – Fachliche / sachliche Entscheidungen

Fachliche und sachliche Festlegungen für den Release **Anvil 0.0.1**. Hält fest, *was* das System tut. Architektonische Entscheidungen stehen in `ADR_0.0.1.md`. Diese Datei wird während der Entwicklung von 0.0.1 fortlaufend aktualisiert und zum Release eingefroren.

Stand: 2026-11-26

---

## 1. Zweck des Service

Webservice für Reparatur- und Wartungsaufträge für Privatpersonen im Bereich Haushaltselektronik (z. B. Staubsauger, Kaffeemaschinen) und Unterhaltungsgeräte (Computer, Laptops, Tablets, Smartphones, Fernseher).

## 2. Kein Kundenkonto

Zur Nutzung des Kundenbereichs ist kein Konto nötig. Es gibt keine Authentifizierung und keine Passwortspeicherung für Kunden. (Der Firmenbereich ist davon ausgenommen, siehe `ADR_0.0.1.md`, ADR-006.)

## 3. Kein Kundenstamm

Jedes abgeschickte Antragsformular erzeugt ein eigenes Kontaktformular. Ein wiederkehrender Kunde erscheint mehrfach. Bewusste MVP-Entscheidung.

## 4. Währung

Alle Preise sind in **EUR**. Keine Währungsspalte; `estimated_price` ist `NUMERIC(12,2)`, die Währung wird nur bei der Anzeige angehängt.

## 5. Kontaktdaten und Pflichtfelder

- **Pflicht** im Antragsformular: alle Felder außer privater Telefonnummer und der zusätzlichen Nachricht. Insbesondere sind **E-Mail und Mobilnummer Pflicht**, die private Telefonnummer ist optional.
- Auf der Seite `/kontakt` ist zusätzlich die Nachricht Pflicht.
- Das **Land** wird als Freitext eingetragen (kein Dropdown).

**Feldlängen** (gegenüber der Ursprungsfassung erweitert, weil 20/35/30 zu knapp waren):

| Feld | Länge |
|---|---|
| Vorname, Nachname | 100 |
| Ort | 100 |
| Adresse (Straße) | 150 |
| PLZ | 10 |
| Land (Freitext) | 50 |
| Telefon (mobil / privat) | je 25 |
| E-Mail | 254 |
| Nachricht | 1000 |
| Gerät | 50 |
| Defekt-/Wartungsbeschreibung | 1000 |

## 6. Labels: Sendungs- und Rechnungsnummer

- Jeder Auftrag trägt ein **Einsendelabel** (Reparatur und Wartung), jeder Auftragsabschluss ein **Rücksendelabel**.
- Je Label sind **Sendungsnummer und Rechnungsnummer Pflicht**. Die Rechnungsnummer ist die Rechnungsnummer des Label-Kaufs. Damit bleibt nachvollziehbar, welches gekaufte Label bei welcher Sendung benutzt wurde.
- Erfasst werden beide Nummern des Einsendelabels beim Erstellen des Auftrags, beide Nummern des Rücksendelabels beim Auftragsabschluss (siehe Abschnitt 8).

## 7. Nummernformate

| Dokument | Format | Beispiel |
|---|---|---|
| Kontaktformular | `KF-JJJJMMDDXXXX` | KF-202611210001 |
| Reparaturantrag | `AN-R-JJJJMMDDXXXX` | AN-R-202611210001 |
| Wartungsantrag | `AN-W-JJJJMMDDXXXX` | AN-W-202611210001 |
| Reparaturauftrag | `AU-R-JJJJMMDDXXXX` | AU-R-202611210001 |
| Wartungsauftrag | `AU-W-JJJJMMDDXXXX` | AU-W-202611210001 |
| Auftragsabschluss | `AA-JJJJMMDDXXXX` | AA-202611210001 |

`XXXX` ist ein vierstelliger Zähler, der pro Präfix und Tag bei 0001 beginnt (max. 9999/Tag). Die interne Abschlussnummer heißt bewusst `AA-…` statt `RE-…`, damit sie nicht mit einer echten Rechnung verwechselt wird.

- **Datum:** `JJJJMMDD` und der tägliche Neustart des Zählers richten sich nach deutscher Ortszeit (`Europe/Berlin`), damit die Nummer dem Datum entspricht, das Kunde und Firma sehen. Auch alle angezeigten Zeitstempel sind deutsche Ortszeit.
- **Mehr als 9999 Vorgänge pro Tag und Präfix:** Der Vorgang wird nicht angelegt, die Oberfläche meldet „Heute können keine weiteren Vorgänge angelegt werden. Bitte versuchen Sie es morgen erneut.“

## 8. Abläufe

**A) Antrag (Kunde).** Antragsteil plus eingebettetes Kontaktformular. Nach Validierung werden Kontaktformular (mit `source = WEB` und IP) und Antrag (`OPEN`) in einer Transaktion angelegt, danach Weiterleitung auf eine Bestätigungsseite mit den Nummern.

**B) Auftrag erstellen (Firma).** Auf einem offenen Antrag: Gerät und Beschreibung werden nur angezeigt; eingegeben werden voraussichtlicher Preis (EUR) sowie Sendungs- und Rechnungsnummer des Einsendelabels. Beim Bestätigen entsteht der Auftrag (mit der aktuellen AGB-Version), der Antrag wird `CONVERTED`, und das Auftrags-PDF wird heruntergeladen.

**C) Auftragsabschluss (Firma).** Eingabe des **Endpreises (EUR, Pflicht)** sowie von Sendungs- und Rechnungsnummer des Rücksendelabels. Der Auftrag wird `COMPLETED`, ein Auftragsabschluss entsteht, das Abschluss-PDF wird heruntergeladen. Der Endpreis ist der tatsächlich berechnete Betrag; er steht neben dem voraussichtlichen Preis des Auftrags. Der Auftragsabschluss bleibt trotzdem keine Rechnung (siehe Abschnitt 7).

**Stand der Umsetzung (2026-11-26):** Abläufe A–D sind umgesetzt. Die PDF-Downloads in B und C fehlen noch; nach dem Bestätigen leitet die Anwendung auf die Detailseite des neuen Auftrags bzw. Abschlusses weiter.

**D) Storno.** Es gelten ausschließlich die Übergänge aus Abschnitt 9. Jede Aktion läuft in einer Transaktion samt Folgewirkung.

Manuell angelegte Anträge (+ Button im Firmenbereich) nutzen dasselbe Formular wie Kunden, bekommen aber `source = MANUAL` und keine IP.

## 9. Status und Übergänge

| Objekt | Von → Nach | Auslöser | Folgewirkung |
|---|---|---|---|
| Antrag | OPEN → CONVERTED | Auftrag erstellen | Auftrag wird angelegt |
| Antrag | OPEN → CANCELLED | Storno | – |
| Antrag | CONVERTED → OPEN | Auftrag storniert | – |
| Auftrag | OPEN → COMPLETED | Abschluss erstellen | Abschluss wird angelegt |
| Auftrag | OPEN → CANCELLED | Storno | Antrag wird wieder OPEN |
| Auftrag | COMPLETED → OPEN | Abschluss storniert | – |
| Abschluss | COMPLETED → CANCELLED | Storno | Auftrag wird wieder OPEN |

Nicht erlaubt: einen umgewandelten Antrag oder einen abgeschlossenen Auftrag direkt zu stornieren, oder stornierte Datensätze wieder zu öffnen. Ein Antrag kann nacheinander mehrere Aufträge haben (nach Storno), aber höchstens einen nicht stornierten; dasselbe gilt für Abschlüsse pro Auftrag (partielle Unique-Indizes).

**Filter in der Oberfläche:** „Offen" = OPEN, „Abgeschlossen" = CONVERTED bzw. COMPLETED, „Storno" = CANCELLED.

## 10. Listenansichten

In den Listen erscheint jeder Eintrag mit seiner Nummer (Antrags-, Auftrags- bzw. Auftragsabschlussnummer), in der Kundendatenliste die Kontaktformularsnummer, jeweils als Link zur Detailseite, neueste zuerst.

## 11. Aufbewahrung und Löschung

Ein täglicher Command (`app:cleanup-expired-data`) setzt die Fristen ab `created_at` um. Er läuft jede Nacht um 3 Uhr (Winterzeit) bzw. 4 Uhr (Sommerzeit) im Cron-Container, technisch siehe `ADR_0.0.1.md`, ADR-015. Gerechnet wird ab dem genauen Zeitpunkt: „nach 7 Tagen“ heißt älter als 7 × 24 Stunden.

| Daten | Regel |
|---|---|
| IP-Adresse | nach 7 Tagen auf NULL gesetzt |
| Unbearbeitete Anträge (Status OPEN, nie ein Auftrag dazu) | nach 30 Tagen samt Kontaktformular gelöscht |
| Eigenständige Kontaktformulare (ohne Antrag) | nach 30 Tagen gelöscht |
| Alles andere | bleibt erhalten |

„Unbearbeitet" heißt: Status OPEN und nie ein Auftrag angelegt. Ein Antrag mit (auch storniertem) Auftrag sowie ein stornierter Antrag gelten als bearbeitet und bleiben. Hinweis: „Alles andere bleibt erhalten" ist eine bewusste Entscheidung; im echten Betrieb sind gesetzliche Aufbewahrungsfristen und anschließende Löschung/Anonymisierung rechtlich zu prüfen. Die Datenschutzerklärung muss die Fristen nennen.

## 12. Rechtstexte (Platzhalter)

Impressum, Datenschutzerklärung und AGB werden als Platzhalter angelegt und sind im Footer jeder Seite verlinkt. Inhalte kommen vom späteren Betreiber. Rechtlicher Hinweis: Für einen echten, geschäftsmäßigen Betrieb sind ein Impressum nach § 5 DDG, eine Datenschutzerklärung nach DSGVO und ggf. eine Widerrufsbelehrung verpflichtend.

## 13. Demo-Charakter

Anvil ist ein Demo-Projekt ohne echten Betreiber. In der Oberfläche und im README wird darauf hingewiesen, keine echten Daten einzugeben.

Es gibt keinen öffentlichen Demo-Zugang zum Firmenbereich. Bei Vorführungen zeigt der Entwickler den Firmenbereich selbst (technisch: `ADR_0.0.1.md`, ADR-006).

## 14. Oberfläche

**Auf jeder Seite:** Eine oben fixierte Titelleiste mit dem Schriftzug „Anvil“ und darunter dem Namen der Firma, darunter die Menüleiste. Jede Seite hat eine kurze, prägnante Überschrift. Im Footer stehen Impressum, Datenschutz und AGB, darüber ein Demo-Hinweis.

**Kundenbereich** (Menü: „Fix!“, „Kontakt“, „Impressum“):
- **Fix!** ist die Startseite (`/` leitet auf `/fix` weiter). Zwei große Schaltflächen führen zu Reparatur und Wartung.
- `/fix/reparatur` bzw. `/fix/wartung`: Antragsformular, darunter das Kontaktformular und der Absende-Button. Danach folgt eine Bestätigungsseite mit Antrags- und Kontaktformularnummer.
- **Kontakt** (`/kontakt`): Kontaktformular mit Pflicht-Nachricht. Darunter ein Banner mit Telefon/WhatsApp und E-Mail der Firma.

**Firmenbereich** (Menü: „Home“, „Anträge“, „Aufträge“, „Auftragsabschlüsse“, „Kundendaten“, dazu „Abmelden“):
- **Home:** Zahlen zu offenen, abgeschlossenen und stornierten Anträgen und Aufträgen, zu abgeschlossenen und stornierten Auftragsabschlüssen und zu Kundendaten mit und ohne Kontext. Jede Zahl führt zur gefilterten Liste.
- **Anträge:** Filter „Alle / Offen / Abgeschlossen / Storno“ und Buttons „+ Reparaturantrag“ und „+ Wartungsantrag“. Die Detailseite eines offenen Antrags bietet „Auftrag erstellen“ und „Stornieren“.
- **Aufträge:** dieselben Filter. Die Detailseite eines offenen Auftrags bietet „Auftragsabschluss“ und „Stornieren“.
- **Auftragsabschlüsse:** Filter „Alle / Abgeschlossen / Storno“. Die Detailseite eines aktiven Abschlusses bietet „Stornieren“.
- **Kundendaten:** Filter „Alle / Ohne Kontext / Mit Kontext“. Die Detailseite zeigt alle Kundendaten und verlinkt, falls vorhanden, Antrag, Aufträge und Auftragsabschlüsse.
- Vor jedem Storno fragt die Oberfläche nach einer Bestätigung.

**Schutz der öffentlichen Formulare:** höchstens 5 Einsendungen je IP-Adresse in 15 Minuten, danach ein Hinweis „Zu viele Anfragen“. Im Firmenbereich sind höchstens 5 Login-Versuche in 15 Minuten möglich.

**Firmenstammdaten** (Name, Telefon, E-Mail) stehen zentral in `config/services.yaml` und sind vorerst Platzhalter („Musterwerkstatt GmbH“).

---

## Offene fachliche Punkte

- **Rechtstexte-Inhalt:** Impressum, Datenschutzerklärung, AGB-Text und ggf. Widerrufsbelehrung kommen vom Betreiber.
- **Firmenstammdaten:** Name, Logo, Telefon, E-Mail der Firma stehen noch nicht fest. Derzeit stehen Platzhalter in `config/services.yaml` (siehe Abschnitt 14).
- **Stornierte Anträge ohne Auftrag:** bleiben nach aktueller Festlegung dauerhaft erhalten; falls sie nach 30 Tagen gelöscht werden sollen, ist das noch zu entscheiden.
- **Verwendung der E-Mail-Adresse:** E-Mail ist Pflichtfeld, ihre Verwendung ist aber nicht festgelegt. Zu entscheiden: Bestätigungs- oder Status-Mails an den Kunden, oder nur Kontaktmöglichkeit für die Firma? (Hat Auswirkungen auf die Datenschutzerklärung.) Derzeit werden keine E-Mails verschickt.
- **Captcha:** Laut `ADR_0.0.1.md` (ADR-007) „optional“. Zu entscheiden, ob es in 0.0.1 kommt und welches (datenschutzfreundlich, z. B. selbst gehostet). Derzeit schützen Rate Limiter, Honeypot und CSRF.
- **Listen ohne Seitenaufteilung:** Die Listen zeigen derzeit alle Einträge. Für die Demo reicht das; bei vielen Einträgen wäre eine Seitenaufteilung nötig.

**Entschieden am 2026-11-26:** Datum in den Nummern (Abschnitt 7: deutsche Ortszeit), mehr als 9999 Vorgänge pro Tag (Abschnitt 7: Fehlermeldung), Endpreis (Abschnitt 8 C: Pflichtfeld beim Abschluss), Demo-Zugang (Abschnitt 13: kein öffentlicher Demo-Login).
