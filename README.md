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

- **Automatische Auslösung**: Nudges erscheinen basierend auf Nutzerverhalten und Zeitpunkten
- **Priorisierung**: Maximal 3 Nudges gleichzeitig, sortiert nach Dringlichkeit
- **Team-Absprachen**: Persistente Dokumentation von Gruppenzielen und Verantwortlichkeiten
- **Transparenz**: Info-Button bei jedem Nudge erklärt verwendete Daten und Zweck
- **Historie**: Alle vergangenen Hinweise bleiben einsehbar

---

## Nudge-Übersicht

### 1. Welcome Back
Begrüßt Studierende nach >3 Tagen Abwesenheit und zeigt neue Materialien, Forenbeiträge und Ankündigungen.

### 2. Next Steps
Zeigt nach >5 Tagen Inaktivität den Semesterfortschritt, anstehende Aufgaben mit Deadline und neue Materialien.

### 3. Create Team
Erscheint beim Gruppenbeitritt mit einem Template für Team-Absprachen (Ziel, Verantwortlichkeiten, nächstes Treffen).

### 4. Group Activity Reminder
Erinnert die Gruppe nach >7 Tagen ohne gemeinsame Aktivität an ein kurzes Check-in.

### 5.0 Exam Prep Activate
Fordert in Woche 1-11 zur Eingabe des Prüfungsdatums und -typs auf (Phase 1: freundlich, Phase 2: dringend).

### 5.1 Exam Personal
Zeigt ab T-14 und T-3 vor der Prüfung einen Countdown, Fortschrittsbalken und typ-spezifische Tipps.

### 5.2 Exam Generic
Fallback ab Woche 12 für Studierende ohne hinterlegtes Prüfungsdatum mit allgemeinen Empfehlungen.

### 6. Forum Stats
Aggregierte, anonymisierte Forum-Statistiken (Lesende, Fragen, Antworten, Antwortzeit).

### 7. Forum Activity
Ermutigt nach ≥15 gelesenen Beiträgen ohne eigenen Post zur aktiven Teilnahme.

### 8. Forum Reaction
Erscheint nach mehrfachem Lesen derselben Frage mit Einstiegspunkten für eine Antwort.

### 9. Early Questions
Ermutigt in Woche 4 und 9 zum frühzeitigen Fragenstellen.

### 10. Lecture Active
Signalisiert, wenn der Dozent kürzlich im Forum aktiv war.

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

## Screenshots

*Coming soon*

---

## Lizenz

GNU GPL v3 or later

Copyright 2025 Thorleif Harder <hardert@th-luebeck.de>
