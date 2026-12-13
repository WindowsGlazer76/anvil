# Anvil – Runbook

Dieses Runbook sammelt verbindliche Regeln und Verhaltensweisen für die Entwicklung von Anvil. Die Befehle für die lokale Umgebung stehen in `commands.md`, der Betrieb auf einem Server in `deployment.md`. Es wird im Laufe der Zeit erweitert. Code, Bezeichner und Dateinamen sind englisch, Fließtext ist deutsch.

Stand: 2026-12-13

---

## 1. Release-Dokumentation: ADR und Changes

Für jeden Release werden zwei Dokumentationsdateien geführt:

| Datei | Inhalt |
|---|---|
| `ADR_<version>.md` | **Architektonische** Entscheidungen und Änderungen (wie das System gebaut ist): Architekturmodell, Stack, Datenbankstruktur, Sicherheitsarchitektur, technische Grundentscheidungen. |
| `Changes_<version>.md` | **Fachliche / sachliche** Entscheidungen und Änderungen (was das System tut): Geschäftsregeln, Feldfestlegungen, Abläufe, Fristen, Nummernformate, Validierung. |

**Ablaufregel:**

1. **Vor** Beginn der Arbeit an einem Release werden beide Dateien für diesen Release angelegt (`ADR_<version>.md` und `Changes_<version>.md`).
2. **Während** der Entwicklung werden beide Dateien fortlaufend aktualisiert, sobald eine Entscheidung getroffen oder geändert wird. Keine Entscheidung bleibt undokumentiert.
3. **Zum** Release sind beide Dateien der verbindliche Stand dieses Release.

**Namensgebung:** `<version>` ist die semantische Version des Release im Format `MAJOR.MINOR.PATCH`, z. B. `ADR_0.0.1.md` und `Changes_0.0.1.md`. Pro Release je eine Datei; ältere Dateien bleiben unverändert erhalten und werden nie überschrieben, damit die Historie nachvollziehbar bleibt.

**Releases auf GitHub:** Zum Release bekommt der Stand einen Tag `v<version>` und einen GitHub-Release; vor Version 1.0 als Pre-Release. Danach werden sofort die Dateien der nächsten Version angelegt: eine Kopie des eingefrorenen Stands mit neuem Kopf und einem Abschnitt „Änderungen in <version>“ am Ende. Die alten Dateien werden nicht mehr geändert. Vor 1.0 gilt: PATCH für Korrekturen und Kleinigkeiten, MINOR für neue Funktionen.

**Abgrenzung im Zweifel:** Geht es darum, *wie* etwas technisch umgesetzt oder strukturiert ist, gehört es in die ADR. Geht es darum, *was* fachlich gilt (Regeln, Werte, Abläufe), gehört es in die Changes. Betrifft eine Änderung beides, wird sie in beiden Dateien notiert und gegenseitig referenziert.

---

## 2. Versionierung und Rollback

- Versionierung und Rollback-Absicherung laufen über GitHub.
- Schema-Änderungen an der Datenbank erfolgen ausschließlich über Doctrine Migrations (mit `down()`-Methoden), nie von Hand an der laufenden Datenbank.

---

## 3. Geheimnisse und Zugangsdaten

- Zugangsdaten, Schlüssel und Passwörter kommen niemals ins Repository. Sie stehen in `.env.local`, die von Anfang an in `.gitignore` steht.
- Das gilt besonders, weil das Repository als Portfolio öffentlich werden kann. Derzeit ist es privat.

---

## 4. Datensicherung

- GitHub sichert nur den Code, nicht die Daten.
- Die Datenbank wird separat gesichert (`pg_dump`), die Ablage liegt außerhalb des Servers.
  - **Warum:** Ein Backup soll genau die Fälle abdecken, in denen der Server selbst verloren geht. Liegt es auf demselben Server, ist es dann ebenfalls weg: bei einem Hardware-Ausfall, wenn der Server beim Hoster gelöscht oder gekündigt wird, bei einem Angriff (wer den Server übernimmt, kann auch die Backups löschen oder verschlüsseln) und bei eigenen Fehlern wie `docker compose down -v`.
  - Grundlage ist die 3-2-1-Regel: drei Kopien der Daten, auf zwei verschiedenen Medien, eine davon an einem anderen Ort.
  - Lokal in der Entwicklung reicht `var/backups/` zum Üben und Testen. Im echten Betrieb gilt ein Backup erst als vorhanden, wenn es außerhalb des Servers liegt.
- Die Aufbewahrungsdauer der Backups muss zu den Löschfristen aus den Datenschutzregeln passen (siehe `Changes_<version>.md`).
- Umsetzung: nächtliches `pg_dump` plus Archiv der Antragsfotos im Cron-Container nach `var/backups/`, 7 Tage Aufbewahrung (ADR-012, ADR-018, Changes §11). Datenbank und Fotos gehören zusammen: immer beide sichern und beide wiederherstellen. Wiederhergestellt wird nur mit `docker/cron/restore.sh`; vorher ein Backup zur Probe in eine eigene Datenbank einspielen (`RESTORE_DATABASE_URL`).
- Cloud-Backups sind verschlüsselt (ADR-020). Der private Schlüssel liegt nie auf dem Server und an mindestens zwei sicheren Orten. Einmal im Vierteljahr ein Backup aus der Cloud holen und zur Probe wiederherstellen.
- Backups enthalten personenbezogene Daten: nie ins Repository, nie in Tickets oder Chats, nicht unverschlüsselt weitergeben.

---

## 5. Demo-Betrieb

- Anvil ist ein Demo-Projekt ohne echten Betreiber. In Formulare gehören keine echten personenbezogenen Daten.
- Das Projekt wird im README als Demo gekennzeichnet. Oberfläche und PDFs tragen keine Demo-Labels (Changes §13); wer die Anwendung vorführt, weist mündlich darauf hin.

---

## 6. Qualitätsprüfung vor dem Push

- Vor jedem Push läuft lokal `docker compose exec php composer ci` (Code-Stil, PHPStan, Lint, Tests). Code-Stil-Fehler behebt `composer cs:fix`.
- Die GitHub-Actions-Pipeline (`.github/workflows/ci.yml`) muss grün sein. Ein roter Lauf auf `main` wird sofort behoben, bevor weitere Änderungen dazukommen.
- Neuer Code kommt mit Tests. PHPStan-Fehler werden behoben, nicht stummgeschaltet; eine Ausnahme in `phpstan.dist.neon` braucht eine Begründung im Kommentar.
- Details: `ADR_<version>.md`, ADR-017.

---

*Dieses Runbook wird mit jeder neuen Regel ergänzt.*
