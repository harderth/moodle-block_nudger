# Block Nudger

**Ein Moodle-Plugin für personalisierte Lernhinweise**

Block Nudger ist ein Hinweissystem, das Studierende durch kontextbezogene Nudges beim Lernen unterstützt. Das Plugin wird als Block in der Seitenleiste eines Moodle-Kurses eingebunden und zeigt automatisch relevante Hinweise basierend auf dem individuellen Lernverhalten an - beispielsweise nach längerer Abwesenheit, vor Prüfungen oder bei Gruppenaktivitäten.

---

## Features

### Nudge-Kategorien

| Kategorie | Nudges | Beschreibung |
|-----------|--------|--------------|
| **Selbststudium** | Welcome Back, Next Steps | Überblick nach Abwesenheit, anstehende Aufgaben |
| **Gruppenarbeit** | Create Team, Group Activity Reminder | Team-Absprachen, Aktivitäts-Erinnerungen |
| **Prüfungsvorbereitung** | Exam Prep Activate, Exam Personal, Exam Generic | Countdown, Fortschritt, Materialempfehlungen |
| **Soziale Unterstützung** | Forum Stats, Forum Activity, Forum Reaction | Forum-Statistiken, Partizipations-Ermutigung |
| **Lehrenden-Interaktion** | Early Questions, Lecture Active | Fragen stellen, Dozenten-Aktivität |

### Kernfunktionen

- **Automatische Auslösung**: Nudges erscheinen basierend auf Nutzerverhalten, Zeitpunkten und Semesterwochen
- **Priorisierung**: Maximal 2 Nudges gleichzeitig, sortiert nach Dringlichkeit (kritisch > hoch > normal)
- **Persönliche Team-Notizen**: Private Dokumentation von Gruppenzielen und Verantwortlichkeiten (nur für Nutzer selbst sichtbar)
- **Transparenz**: Info-Button bei jedem Nudge erklärt verwendete Daten und Zweck
- **Historie**: Alle vergangenen Hinweise bleiben einsehbar mit Zeitstempel
- **Anti-Spam**: Frequenz-Limits verhindern zu häufige Anzeige (z.B. Forum-Nudges: 48h Pause zwischen verschiedenen Typen)

---

## Nudge-Übersicht

### 1. Welcome Back
Begrüßt Studierende nach ≥5 Tagen Inaktivität und zeigt neue, ungeöffnete Materialien seit letztem Kursbesuch.

**Trigger:** Nach ≥5 Tagen Inaktivität + ≥1 neues, ungeöffnetes Material | Max. 2x/Woche

### 2. Next Steps
Zeigt nach längerer Inaktivität den Semesterfortschritt und priorisierte anstehende Aufgaben (nächste 7 Tage).

**Trigger:** Nach ≥10 Tagen Inaktivität + Deadline ≤7 Tage + Nudge 1 nicht aktiv | Max. 1x/Woche

### 3. Create Team
Erscheint beim Gruppenbeitritt mit einem Template für persönliche Team-Notizen (Ziel, Verantwortlichkeiten, nächstes Treffen).

**Trigger:** Beim Beitritt zur Gruppe | 1x pro Nutzer pro Gruppe

### 4. Group Activity Reminder
Erinnert die Gruppe nach längerer Inaktivität an ein kurzes Check-in mit strukturierten Fragen.

**Trigger:** Nach ≥7 Tagen ohne Gruppenaktivität | Max. 1x/Woche pro Gruppe

### 5.0 Exam Prep Activate
Fordert stufenweise zur Eingabe des Prüfungsdatums und -typs auf (Phase 1: sanft, Phase 2a/b: dringend).

**Trigger:** Woche 1-6: 1x/Woche | Woche 7-9: 1x/Woche mit Warnung | Woche 10-11: Max. 1x/Tag

### 5.1 Exam Personal
Zeigt zu zwei Meilensteinen (T-14 und T-3) vor der Prüfung Countdown, Fortschrittsbalken und typ-spezifische Tipps.

**Trigger:** 14 Tage und 3 Tage vor hinterlegtem Prüfungsdatum

### 5.2 Exam Generic
Fallback ab Woche 12 für Studierende ohne Prüfungsdatum mit allgemeinen Empfehlungen (T-14/T-3 vor Semesterende).

**Trigger:** Ab Woche 12 wenn kein Datum hinterlegt | Aktualisiert nach jedem Login

### 6. Forum Stats
Aggregierte, anonymisierte Forum-Statistiken (Lesende, Fragen, Antworten, durchschn. Antwortzeit).

**Trigger:** Forum aktiv (≥3 Posts/Woche) + (≥14 Tage seit letzter Anzeige oder ≥3 Views ohne Post)

### 7. Forum Activity
Ermutigt "stille Leser" aus dem Top-Quartil zur aktiven Teilnahme nach längerer Pause.

**Trigger:** Ab Woche 6: Top-Quartil Forum-Viewer + 0 Posts + letzte Interaktion ≥7 Tage | 1x/Semester

### 8. Forum Reaction
Erscheint nach mehrfachem Lesen derselben unbeantworteten Frage mit Einstiegspunkten für eine Antwort.

**Trigger:** ≥3 Views derselben Frage in 24h + 0 eigener Beitrag + Frage hat < 3 Antworten | Max. 1x/Woche

### 9. Early Questions
Ermutigt in zwei Semesterphasen zum frühzeitigen Fragenstellen mit konkreten Vorteilen.

**Trigger:** Semesterwoche 4 oder 9 + 0 Forum-Posts im Kurs | 2x/Semester

### 10. Lecture Active
Signalisiert, wenn der Dozent kürzlich im Forum aktiv war und ermutigt zum Fragenstellen.

**Trigger:** Teacher-Post + Student-Login innerhalb 24h (erste Session) | Max. 2x/Woche

---

## Installation

### Voraussetzungen

- Moodle 4.0.5+
- PHP 8.1+

### Via ZIP-Upload

1. Als Admin einloggen
2. *Website-Administration > Plugins > Plugins installieren*
3. ZIP-Datei hochladen und Installation abschließen

### Manuell

```bash
cd /path/to/moodle/blocks
git clone <repository-url> nudger
php admin/cli/upgrade.php
```

### Block aktivieren

Kurs öffnen → Bearbeiten einschalten → Block hinzufügen → **"Deine Hinweise"**

---

## Konfiguration

Das Plugin arbeitet weitgehend automatisch. Relevante Einstellungen:

| Einstellung | Beschreibung |
|-------------|--------------|
| Semesterstart | Basis für zeitbasierte Trigger (Woche 4, 9, 12) |
| Semesterdauer | Standard: 15 Wochen |

---

## Entwicklung & Testing

### Nudges manuell triggern

Für Tests können Nudges über ein CLI-Script ausgelöst werden:

```bash
# Von der Moodle-Root aus
php blocks/nudger/cli/trigger_nudge.php --setup --type=welcome_back --userid=2 --courseid=3
```

**Optionen:**

```bash
# Hilfe anzeigen
php blocks/nudger/cli/trigger_nudge.php --help

# Setup mit automatischer Testdaten-Erstellung
php blocks/nudger/cli/trigger_nudge.php --setup --type=next_steps --userid=2 --courseid=3

# Nudge ohne Bedingungsprüfung erzwingen
php blocks/nudger/cli/trigger_nudge.php --force --type=forum_stats --userid=2 --courseid=3

# Gruppen-Nudges (benötigen --groupid)
php blocks/nudger/cli/trigger_nudge.php --setup --type=create_team --userid=2 --courseid=3 --groupid=5

# Alle Nudges aufräumen
php blocks/nudger/cli/trigger_nudge.php --cleanup-all --userid=2 --courseid=3
```

**Was macht `--setup`?**

Das Setup-Flag erstellt automatisch die notwendigen Testdaten, damit die Trigger-Bedingungen erfüllt sind:

- User-Inaktivität simulieren (lastaccess zurücksetzen)
- Aktivitäten erstellen (Assignments, Resources, Forum-Posts)
- Log-Einträge für Views/Interaktionen generieren
- Blockierende Nudges löschen
- Trigger-Frequenz-Limits zurücksetzen

Alle 12 Nudge-Typen werden unterstützt. Für Details siehe `cli/trigger_nudge.php --help`.

---

## Screenshots

*Coming soon*

---

## Lizenz

GNU GPL v3 or later

Copyright 2025 Thorleif Harder <hardert@th-luebeck.de>
