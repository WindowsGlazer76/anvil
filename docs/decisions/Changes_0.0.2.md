# Changes 0.0.2 – Fachliche / sachliche Entscheidungen

Fachliche und sachliche Festlegungen für den Release **Anvil 0.0.2**. Hält fest, *was* das System tut. Architektonische Entscheidungen stehen in `ADR_0.0.2.md`. Diese Datei wird während der Entwicklung von 0.0.2 fortlaufend aktualisiert und zum Release eingefroren. Ausgangspunkt ist der eingefrorene Stand von 0.0.1 (Tag `v0.0.1`), unverändert übernommen bis auf die Verweise auf die neuen Dateien. Was sich in 0.0.2 ändert, steht im Abschnitt „Änderungen in 0.0.2“ am Ende.

Stand: 2026-12-13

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

**Fotos zum Antrag (festgelegt am 2026-11-28).** Mit dem Antrag lassen sich Fotos vom Gerät oder vom Fehler mitschicken:
- **Optional**, höchstens **3 Fotos** je Antrag, je höchstens **10 MB**, nur **JPEG, PNG oder WebP**. Ob es wirklich ein Foto ist, prüft die Anwendung am Inhalt der Datei, nicht am Namen.
- Die Fotos werden **unverändert** gespeichert, also auch mit Metadaten wie dem Aufnahmeort. Das Formular weist darauf hin; die Datenschutzerklärung muss es nennen.
- **Dateiname:** `<Antragsnummer>_<JJJJ.MM.TT-hh.mm.ss>_<Nr>.<Endung>`, z. B. `AN-R-202611280001_2026.11.28-04.01.53_1.jpg`. Die Zeit ist der Eingang des Antrags in deutscher Ortszeit (wie in Abschnitt 7). Abweichungen vom ursprünglich gewünschten Format `[Antragsnummer]_JJJJ.MM.DD-hh:mm:ss`: Punkte statt Doppelpunkten, weil Windows keine Doppelpunkte in Dateinamen erlaubt, und eine laufende Nummer 1–3, weil alle Fotos eines Antrags denselben Zeitstempel haben.
- **Verknüpfung:** Die Fotos gehören zum Antrag. Auftrag und Auftragsabschluss erreichen sie über ihren Antrag; nichts wird kopiert. Die Detailseiten von Antrag und Auftrag zeigen sie.
- **Sichtbar** nur im Firmenbereich. Der Kunde sieht seine Fotos nach dem Absenden nicht mehr, und sie stehen nicht in den PDFs.
- Manuell angelegte Anträge (+ Button) können ebenfalls Fotos haben.

**B) Auftrag erstellen (Firma).** Auf einem offenen Antrag: Gerät und Beschreibung werden nur angezeigt; eingegeben werden voraussichtlicher Preis (EUR) sowie Sendungs- und Rechnungsnummer des Einsendelabels. Beim Bestätigen entsteht der Auftrag (mit der aktuellen AGB-Version), der Antrag wird `CONVERTED`, und das Auftrags-PDF wird heruntergeladen.

**C) Auftragsabschluss (Firma).** Eingabe des **Endpreises (EUR, Pflicht)** sowie von Sendungs- und Rechnungsnummer des Rücksendelabels. Der Auftrag wird `COMPLETED`, ein Auftragsabschluss entsteht, das Abschluss-PDF wird heruntergeladen. Der Endpreis ist der tatsächlich berechnete Betrag; er steht neben dem voraussichtlichen Preis des Auftrags. Der Auftragsabschluss bleibt trotzdem keine Rechnung (siehe Abschnitt 7).

**PDF-Download (Stand 2026-11-27, Abweichung von B und C):** Das PDF wird nicht direkt beim Bestätigen heruntergeladen. Die Anwendung leitet auf die Detailseite des neuen Auftrags bzw. Abschlusses weiter und meldet dort, dass das PDF bereitsteht. Der Button „PDF herunterladen“ liefert es, jederzeit erneut und für stornierte Vorgänge mit dem Stempel „STORNIERT“. So bleibt ein Neuladen der Seite ohne doppelte Aktion möglich, und ein verlorenes PDF lässt sich neu erzeugen.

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
| Fotos eines Antrags | werden mit dem Antrag gelöscht, bleiben sonst so lange wie der Antrag |
| Alles andere | bleibt erhalten |

„Unbearbeitet" heißt: Status OPEN und nie ein Auftrag angelegt. Ein Antrag mit (auch storniertem) Auftrag sowie ein stornierter Antrag gelten als bearbeitet und bleiben. Hinweis: „Alles andere bleibt erhalten" ist eine bewusste Entscheidung; im echten Betrieb sind gesetzliche Aufbewahrungsfristen und anschließende Löschung/Anonymisierung rechtlich zu prüfen. Die Datenschutzerklärung muss die Fristen nennen.

**Backups:** Die Datenbank und die Fotos der Anträge werden jede Nacht gesichert, 30 Minuten nach dem Cleanup. So enthält ein neues Backup nie Daten, deren Frist schon abgelaufen ist. Backups werden **7 Tage** aufbewahrt und danach gelöscht. Gelöschte Daten sind damit spätestens 7 Tage nach ihrer Löschung auch aus allen Backups verschwunden; eine IP-Adresse existiert also höchstens rund 14 Tage. Eine Wiederherstellung kann bereits gelöschte Daten aus den letzten 7 Tagen zurückbringen; der nächste nächtliche Cleanup entfernt sie wieder. Technisch siehe `ADR_0.0.1.md`, ADR-012.

**Cloud-Backups:** Auf dem Server werden die Backups zusätzlich verschlüsselt in einen Cloud-Speicher geladen und dort nach 7 Tagen gelöscht. Durch die Versionierung und weil Anbieter solche Löschungen meist einmal täglich ausführen, kann es rund zwei Tage länger dauern. Ein nachgeholter Upload zählt ab dem Hochladen. Der Speicheranbieter ist Auftragsverarbeiter und gehört in die Datenschutzerklärung. Technisch: ADR-020.

**Server-Logs:** Auf dem Server enthält das Zugriffs-Log nur gekürzte IP-Adressen (letzter Teil entfernt), damit die 7-Tage-Frist nicht über die Logs umgangen wird.

## 12. Rechtstexte (Platzhalter)

Impressum, Datenschutzerklärung und AGB werden als Platzhalter angelegt und sind im Footer jeder Seite verlinkt. Inhalte kommen vom späteren Betreiber. Rechtlicher Hinweis: Für einen echten, geschäftsmäßigen Betrieb sind ein Impressum nach § 5 DDG, eine Datenschutzerklärung nach DSGVO und ggf. eine Widerrufsbelehrung verpflichtend.

## 13. Demo-Charakter

Anvil ist ein Demo-Projekt ohne echten Betreiber. Das README weist darauf hin, keine echten Daten einzugeben. **Oberfläche und PDFs tragen seit 2026-11-28 keine Demo- und Platzhalter-Labels mehr** (kein Demo-Hinweis unter der Menüleiste, kein Demo-Hinweis am Ende der PDFs, kein Platzhalter-Hinweis auf Impressum und Datenschutz). Eine Ausnahme ist die AGB-Fassung vom 2026-11-26: Sie ist versioniert und darf nicht mehr geändert werden (ADR-009), ihr Platzhalter-Hinweis bleibt deshalb stehen.

Es gibt keinen öffentlichen Demo-Zugang zum Firmenbereich. Bei Vorführungen zeigt der Entwickler den Firmenbereich selbst (technisch: `ADR_0.0.1.md`, ADR-006).

**Betrieb auf dem Server:** Die ganze Seite liegt zunächst hinter einem Passwort. Abgeschaltet wird es erst, wenn Impressum, Datenschutzerklärung und AGB vollständig sind (technisch: `ADR_0.0.1.md`, ADR-019).

## 14. Oberfläche

**Auf jeder Seite:** Eine oben fixierte Titelleiste mit dem Schriftzug „Anvil“ und darunter dem Namen der Firma, darunter die Menüleiste. Jede Seite hat eine kurze, prägnante Überschrift. Im Footer stehen Impressum, Datenschutz und AGB.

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

**Anmeldeseite** (`/admin/login`): Überschrift und Anmeldefeld stehen waagerecht und senkrecht in der Mitte des Inhaltsbereichs. Benutzername und Passwort-Hash stehen nur in `.env.local` (seit 2026-11-30, technisch: `ADR_0.0.1.md`, ADR-006).

**Schutz der öffentlichen Formulare:** höchstens 5 Einsendungen je IP-Adresse in 15 Minuten, danach ein Hinweis „Zu viele Anfragen“. Im Firmenbereich sind höchstens 5 Login-Versuche in 15 Minuten möglich.

**Firmenstammdaten** (Name, Adresse, Telefon, E-Mail) stehen zentral in `config/services.yaml` und sind vorerst Platzhalter („Musterwerkstatt GmbH“).

## 15. PDF-Dokumente

Beide Dokumente sind A4 im Stil eines Geschäftsbriefs: Briefkopf mit Anvil-Logo und Firmenadresse, Absenderzeile und Kundenadresse (passend für ein Fensterkuvert), rechts ein Block mit den Nummern, unten auf jeder Seite eine Fußzeile mit Firmenadresse, Dokumentnummer und Seitenzahl.

**Auftrag (Reparatur- bzw. Wartungsauftrag):**
- Nummern: Auftrag, Datum, Antrag, Kontaktformular.
- Anrede und Einleitung, Gerät und Beschreibung, voraussichtlicher Preis.
- „So geht es weiter“: unterschreiben und beilegen, mit dem Einsendelabel verschicken (mit Sendungsnummer), Rücksendung mit Auftragsabschluss.
- Kasten „Auftrag und Unterschrift“: Beauftragung und Zustimmung zu den AGB **in der Fassung des Auftrags**, mit Link auf genau diese Fassung (`/agb/<version>`). Die AGB werden nur verwiesen, nicht angehängt. Darunter Linien für Ort, Datum und Unterschrift.
- Das Dokument passt auf eine Seite, damit der Kunde nur ein Blatt ausdrucken und beilegen muss. Bei sehr langen Beschreibungen rutscht der Unterschriftskasten vollständig auf Seite 2.

**Auftragsabschluss:**
- Nummern: Abschluss, Datum, Auftrag, Antrag, Kontaktformular.
- Ausdrücklicher Hinweis „Dieses Dokument ist keine Rechnung.“ (Abschnitt 7).
- Gerät, Beschreibung und Auftragsdatum, voraussichtlicher Preis und Endpreis nebeneinander, Sendungsnummer des Rücksendelabels, Dankeszeile.

**Nicht im PDF** (nur intern relevant): Rechnungsnummern der Label-Käufe, IP-Adresse, Quelle (Web/manuell), Fotos des Antrags.

**Stornierte Vorgänge:** Das PDF bleibt abrufbar, trägt aber quer über der Seite den Stempel „STORNIERT“.

## 16. Erscheinungsbild: Farben und Logo

Festgelegt am 2026-11-27, überarbeitet am 2026-11-28. Layout und Aufbau von Webseiten und PDFs bleiben wie sie sind, es ändern sich nur Farbe und Logo.

**Verlauf:** Am 2026-11-28 wurde zuerst `#7334fa` als Hauptton für alle Akzente umgesetzt, mit hellgrünen Hauptbuttons. Noch am selben Tag wurde das ersetzt durch das folgende Schema.

**Logo-Farbe `#6155ff`.** Nur das Logo behält eine Signature-Farbe: Das Feld hinter dem Amboss ist `#6155ff`, in der Titelleiste, im Favicon und im Briefkopf der PDFs. Daneben gibt es nur zwei Ableitungen: die Linien und Bereichsmarkierungen in einer helleren Variante (siehe unten) und den Status „Offen“. Sonst gibt es keine violetten Akzente.

**Linien und Bereichsmarkierungen in hellem Logo-Ton `#8a81ff`** (festgelegt am 2026-11-28): die Markierung des aktiven Menüpunkts, der linke Rand der Schritte auf „Fix!“, der obere Rand der neutralen Kennzahl-Karten und in den PDFs die Trennlinie unter dem Briefkopf und der linke Rand der Preisfelder. Feine graue Trennlinien (Tabellen, Abschnittsüberschriften im PDF) bleiben grau.

**Grau mit grünen Akzenten.** Kopf-, Menü- und Fußleiste sind **rein neutrales** Dunkelgrau ohne Farbstich (`#1e1e1e` und `#2a2a2a`, korrigiert am 2026-11-28; vorher leicht getönt). Grün färbt:
- Links (dunkles Grün) und die Fokus-Rahmen,
- die Symbole der Karten auf der Startseite „Fix!“,
- in den PDFs den Hintergrund der Preisfelder.

**Buttons Minzgrün** (`#4cc095`), mit dunkler Schrift; Ausnahme sind die roten Storno-Buttons. **Jeder Button wird beim Überfahren heller.**
- Hauptbuttons (Absenden, Anmelden, Auftrag erstellen, Auftragsabschluss, Bestätigen, „+ Reparaturantrag“ …): kräftiges Minz.
- Nebenbuttons (z. B. „PDF herunterladen“) und die Filter in den Listen: helles Minz mit Minz-Rand; der aktive Filter kräftiges Minz.
- Storno-Buttons: Rot (`#b42318`) mit weißer Schrift, damit ein Storno sofort als solches erkennbar ist.
- In der Antragsliste des Firmenbereichs stehen „+ Reparaturantrag“ und „+ Wartungsantrag“ rechts in derselben Zeile wie die Filter und sind genauso hoch.
- Der Knopf „Dateien auswählen“ bei den Fotos ist ebenfalls Minz.

**Eingabefelder weiß** (korrigiert am 2026-11-28; Minzgrün für Felder war ein Versehen): weißer Hintergrund mit grauem Rand, beim Tippen ein grüner Rand mit grünem Schimmer.

Status-Markierungen: „Offen“ ist eine hellere Variante der Logo-Farbe (Hellviolett statt des früheren Blaus), damit nicht zu viele verschiedene Farbtöne nebeneinander stehen; „Abgeschlossen“ bleibt grün, „Storno“ grau. Alle Schrift- und Hintergrundfarben haben ausreichenden Kontrast (WCAG AA).

**Alle Indigo-Töne sind aus `#6155ff` abgeleitet** (geprüft am 2026-11-28; vorher waren sie nur nach Augenmaß gewählt und wichen leicht ab). Dunklere Töne entstehen durch Multiplizieren aller drei Kanäle mit demselben Faktor und haben damit dasselbe RGB-Verhältnis 97 : 85 : 255 (bis auf Rundung auf ganze Werte). Hellere Töne können dieses Verhältnis nicht behalten, weil Blau schon den Höchstwert 255 hat; sie entstehen durch Mischen mit Weiß und behalten so denselben Farbton. Verwendet werden:
- `#6155ff` Logo-Feld (Original),
- `#8a81ff` Linien und Bereichsmarkierungen (26 % Weiß),
- `#4e44cc` Schrift von „Offen“ (Faktor 0,8),
- `#e9e7ff` Hintergrund von „Offen“ (86 % Weiß).

**Anvil-Logo (umgesetzt am 2026-11-28).** Das Logo zeigt einen detaillierteren Amboss als **Pixelgrafik** (16 × 16 Pixel) im Stil von Blockgrafik-Spielen, angelehnt an die Ambosse aus Minecraft: Arbeitsfläche mit Horn und Loch, schmaler Hals, breiter Fuß, in fünf Grautönen mit dunklem Umriss. Es ist eine eigene Zeichnung, keine Kopie der Minecraft-Grafik. Es ersetzt das alte Symbol in der Titelleiste, im Favicon und im Briefkopf der PDFs.

Technische Umsetzung siehe `ADR_0.0.2.md`, ADR-014.

---

## Offene fachliche Punkte

- **Rechtstexte-Inhalt:** Impressum, Datenschutzerklärung, AGB-Text und ggf. Widerrufsbelehrung kommen vom Betreiber.
- **Firmenstammdaten:** Name, Logo, Telefon, E-Mail der Firma stehen noch nicht fest. Derzeit stehen Platzhalter in `config/services.yaml` (siehe Abschnitt 14).
- **Stornierte Anträge ohne Auftrag:** bleiben nach aktueller Festlegung dauerhaft erhalten; falls sie nach 30 Tagen gelöscht werden sollen, ist das noch zu entscheiden.
- **Verwendung der E-Mail-Adresse:** E-Mail ist Pflichtfeld, ihre Verwendung ist aber nicht festgelegt. Zu entscheiden: Bestätigungs- oder Status-Mails an den Kunden, oder nur Kontaktmöglichkeit für die Firma? (Hat Auswirkungen auf die Datenschutzerklärung.) Derzeit werden keine E-Mails verschickt.
- **Captcha:** Laut `ADR_0.0.2.md` (ADR-007) „optional“. Zu entscheiden, ob und in welchem Release es kommt und welches (datenschutzfreundlich, z. B. selbst gehostet). Derzeit schützen Rate Limiter, Honeypot und CSRF.
- **Listen ohne Seitenaufteilung:** Die Listen zeigen derzeit alle Einträge. Für die Demo reicht das; bei vielen Einträgen wäre eine Seitenaufteilung nötig.

**Entschieden am 2026-11-26:** Datum in den Nummern (Abschnitt 7: deutsche Ortszeit), mehr als 9999 Vorgänge pro Tag (Abschnitt 7: Fehlermeldung), Endpreis (Abschnitt 8 C: Pflichtfeld beim Abschluss), Demo-Zugang (Abschnitt 13: kein öffentlicher Demo-Login).

**Entschieden am 2026-11-28:** Aufbewahrung der Backups (Abschnitt 11: 7 Tage), Farbschema mit Logo-Farbe `#6155ff`, Grau und Minzgrün sowie Pixel-Logo (Abschnitt 16), Fotos zum Antrag mit Dateinamen-Format (Abschnitt 8 A).

---

## Änderungen in 0.0.2

Gegenüber 0.0.1 (Tag `v0.0.1`). Jede Änderung an einem Abschnitt oben wird hier mit Datum und Abschnitt vermerkt.

- Noch keine fachlichen Änderungen.
