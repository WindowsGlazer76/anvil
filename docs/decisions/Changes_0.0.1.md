# Changes 0.0.1 – Fachliche / sachliche Entscheidungen

Fachliche und sachliche Festlegungen für den Release **Anvil 0.0.1**. Hält fest, *was* das System tut. Architektonische Entscheidungen stehen in `ADR_0.0.1.md`. Diese Datei wird während der Entwicklung von 0.0.1 fortlaufend aktualisiert und zum Release eingefroren.

Stand: 2026-11-21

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

## 8. Abläufe

**A) Antrag (Kunde).** Antragsteil plus eingebettetes Kontaktformular. Nach Validierung werden Kontaktformular (mit `source = WEB` und IP) und Antrag (`OPEN`) in einer Transaktion angelegt, danach Weiterleitung auf eine Bestätigungsseite mit den Nummern.

**B) Auftrag erstellen (Firma).** Auf einem offenen Antrag: Gerät und Beschreibung werden nur angezeigt; eingegeben werden voraussichtlicher Preis (EUR) sowie Sendungs- und Rechnungsnummer des Einsendelabels. Beim Bestätigen entsteht der Auftrag (mit der aktuellen AGB-Version), der Antrag wird `CONVERTED`, und das Auftrags-PDF wird heruntergeladen.

**C) Auftragsabschluss (Firma).** Eingabe von Sendungs- und Rechnungsnummer des Rücksendelabels. Der Auftrag wird `COMPLETED`, ein Auftragsabschluss entsteht, das Abschluss-PDF wird heruntergeladen.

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

Ein täglicher Command (`app:cleanup-expired-data`, per Cron) setzt die Fristen ab `created_at` um:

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

---

## Offene fachliche Punkte

- **Rechtstexte-Inhalt:** Impressum, Datenschutzerklärung, AGB-Text und ggf. Widerrufsbelehrung kommen vom Betreiber.
- **Firmenstammdaten:** Name, Logo, Telefon, E-Mail der Firma stehen noch nicht fest (zentral in der Konfiguration).
- **Stornierte Anträge ohne Auftrag:** bleiben nach aktueller Festlegung dauerhaft erhalten; falls sie nach 30 Tagen gelöscht werden sollen, ist das noch zu entscheiden.
- **Datum in den Nummern (Abschnitt 7):** Festlegen, ob `JJJJMMDD` und der tägliche Neustart des Zählers nach deutscher Ortszeit oder nach UTC gelten. Vorschlag: deutsche Ortszeit, damit die Nummer dem Datum entspricht, das der Kunde sieht. Technische Umsetzung siehe `ADR_0.0.1.md`.
- **Mehr als 9999 Vorgänge pro Tag:** Was passiert, wenn der Zähler eines Präfixes an einem Tag 9999 erreicht? (Für die Demo unkritisch, aber festzulegen, z. B. Fehlermeldung „Bitte später erneut versuchen“.)
- **Endpreis:** Erfasst wird nur der voraussichtliche Preis beim Auftrag. Offen ist, ob beim Auftragsabschluss ein tatsächlicher Endpreis erfasst wird.
- **Verwendung der E-Mail-Adresse:** E-Mail ist Pflichtfeld, ihre Verwendung ist aber nicht festgelegt. Zu entscheiden: Bestätigungs- oder Status-Mails an den Kunden, oder nur Kontaktmöglichkeit für die Firma? (Hat Auswirkungen auf die Datenschutzerklärung.)
- **Captcha:** Laut `ADR_0.0.1.md` (ADR-007) „optional“. Zu entscheiden, ob es in 0.0.1 kommt und welches (datenschutzfreundlich, z. B. selbst gehostet).
- **Demo-Zugang zum Firmenbereich:** Soll der Firmenbereich für die Vorführung zugänglich sein (z. B. Demo-Login, regelmäßiger Daten-Reset)? Technische Seite siehe `ADR_0.0.1.md`.
