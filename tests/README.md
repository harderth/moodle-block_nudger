# Test-Struktur Block Nudger

## Verzeichnisstruktur

```
tests/
├── README.md                          # Diese Datei
├── behat/                             # UI/Akzeptanztests
│   └── *.feature (16 Dateien)
├── fixtures/                          # Test-Helfer (Mock-Klassen)
│   └── mock_*_trigger.php (11 Mocks)
├── generator/                         # Test-Daten-Generatoren
│   ├── lib.php
│   └── behat_block_nudger_generator.php
├── unit/                              # Unit Tests
│   ├── external/                      # External Service Tests (9)
│   ├── nudge/                         # Nudge Class Tests (12)
│   └── trigger/                       # Trigger Class Tests (12)
└── integration/                       # Integration Tests
    └── action_logging_test.php
```

## Übersicht

Das Block Nudger Plugin verwendet drei Arten von Tests:

- **PHPUnit Unit Tests** (`tests/unit/**/*_test.php`)
  - External Services (9 Tests), Nudges (12 Tests), Triggers (12 Tests)
  - 33 Tests total, schnell, isoliert
  - Fokus: Einzelne Klassen und Methoden

- **PHPUnit Integration Tests** (`tests/integration/*_test.php`)
  - End-to-End Flows mit Event-Logging-Verifikation
  - 1 Datei mit 7 Tests, langsamer, vollständige User-Flows
  - Fokus: User-Aktion → Event → DB-Update → Logstore

- **Behat Tests** (`tests/behat/*.feature`)
  - UI-Funktionalität, Navigation, Element-Existenz
  - 16 Feature-Files, Browser-basiert
  - Fokus: User-Interface und Interaktionen

## Tests ausführen

### Alle Unit Tests
```bash
# Alle External Service Tests
docker exec moodle-docker-webserver-1 vendor/bin/phpunit blocks/nudger/tests/unit/external/

# Alle Nudge Tests
docker exec moodle-docker-webserver-1 vendor/bin/phpunit blocks/nudger/tests/unit/nudge/

# Alle Trigger Tests
docker exec moodle-docker-webserver-1 vendor/bin/phpunit blocks/nudger/tests/unit/trigger/
```

### Integration Tests
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit blocks/nudger/tests/integration/
```

### Spezifischer Test
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit \
  blocks/nudger/tests/unit/external/dismiss_nudge_test.php
```

### Spezifische Testmethode
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit \
  --filter test_dismiss_nudge_logs_and_updates_state \
  blocks/nudger/tests/integration_action_logging_test.php
```

### Alle Behat-Tests
```bash
docker exec moodle-docker-webserver-1 vendor/bin/behat \
  --config /var/www/html/behatdata/behatrun/behat/behat.yml \
  --tags @block_nudger
```

### Spezifisches Behat-Feature
```bash
docker exec moodle-docker-webserver-1 vendor/bin/behat \
  --config /var/www/html/behatdata/behatrun/behat/behat.yml \
  blocks/nudger/tests/behat/create_team.feature
```

## Test-Abdeckung

| Bereich | PHPUnit Unit | PHPUnit Integration | Behat |
|---------|--------------|---------------------|-------|
| Trigger-Logik | ✅ | - | - |
| Nudge-Erstellung | ✅ | - | - |
| External Services | ✅ | ✅ | - |
| Event-Logging | ⚠️ (Simulation) | ✅ (End-to-End) | - |
| UI-Rendering | - | - | ✅ |
| Navigation | - | - | ✅ |
| User-Interaktionen | - | - | ✅ |

## Detaillierte Test-Beschreibungen

### PHPUnit Unit Tests

**Strukturiert nach Komponenten:**

- **External Services** (`tests/unit/external/`)
  - 9 Test-Dateien für Webservice-Endpoints
  - Tests: dismiss_nudge, read_nudge, save_exam_settings, etc.

- **Nudges** (`tests/unit/nudge/`)
  - 12 Test-Dateien für Nudge-Klassen
  - Tests: create_team, exam_prep_activate, forum_reaction, etc.

- **Triggers** (`tests/unit/trigger/`)
  - 12 Test-Dateien für Trigger-Logik
  - Tests: course_viewed, forum_reaction, exam_prep_activate, etc.

**Beispiel:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit \
  blocks/nudger/tests/unit/trigger/forum_reaction_test.php
```

### PHPUnit Integration Tests

**Datei:** `tests/integration/action_logging_test.php`

**Getestete Flows:**
1. `test_dismiss_nudge_logs_and_updates_state` - Dismiss Button → Event → State Update → Logstore
2. `test_info_button_triggers_logging_event` - Info Button → Event mit action=info
3. `test_form_submit_logs_with_context` - Form Submit (create_team) → Event mit Formular-Daten
4. `test_snooze_action_logs_correctly` - Snooze → Event → State bleibt ACTIVE
5. `test_checkbox_toggle_triggers_event` - Checkbox Toggle → Event mit Checkbox-Daten
6. `test_detail_expand_logs_correctly` - Detail Expand (welcome_back) → Event
7. `test_primary_click_logging` - Primary CTA Click → Event für verschiedene Nudge-Typen

**Beispiel:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit \
  --filter test_dismiss_nudge_logs_and_updates_state \
  blocks/nudger/tests/integration_action_logging_test.php
```

### Behat Tests

**Vorhandene Features:**
- `create_team.feature` - Team Agreement UI und Interaktionen
- `exam_prep_activate.feature` - Exam Prep Checklist UI
- `next_steps.feature` - Next Steps Nudge Display
- `welcome_back.feature` - Welcome Back Detail Expansion
- `forum_*.feature` - Forum-bezogene Nudges
- etc.

**Was Behat testet:**
- ✅ Element-Existenz (Buttons, Formulare, Text)
- ✅ Navigation-Flows (Klicken → Seite wechselt)
- ✅ Modal-Interaktionen (Info-Modal öffnen/schließen)
- ✅ Form-Validierung (Client-seitig)

**Was Behat NICHT testet:**
- ❌ Log-Einträge in DB (→ PHPUnit Integration Tests)
- ❌ Event-Auslösung (→ PHPUnit Integration Tests)
- ❌ Server-seitige Validierung (→ PHPUnit Unit Tests)

**Beispiel:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/behat \
  --config /var/www/html/behatdata/behatrun/behat/behat.yml \
  blocks/nudger/tests/behat/create_team.feature
```

## Test-Entwicklung

### Neue Unit Tests hinzufügen

1. Bestimme die richtige Kategorie:
   - External Services → `tests/unit/external/`
   - Nudge Classes → `tests/unit/nudge/`
   - Trigger Classes → `tests/unit/trigger/`

2. Datei erstellen: `tests/unit/{kategorie}/{feature}_test.php`
3. Klasse erweitern: `advanced_testcase`
4. Test-Methoden mit Präfix `test_` benennen
5. `resetAfterTest(true)` in jedem Test aufrufen
6. Aussagekräftige Assertions verwenden

**Benötigt der Test eine Mock-Klasse?**
- Mock-Klasse in `tests/fixtures/` erstellen
- In Test-Datei requiren: `require_once(__DIR__ . '/../../fixtures/mock_name.php');`

**Beispiel:**
```php
final class my_feature_test extends advanced_testcase {
    public function test_something(): void {
        $this->resetAfterTest(true);
        // Test implementation
        $this->assertEquals($expected, $actual);
    }
}
```

### Neue Integration Tests hinzufügen

1. Test zu `integration_action_logging_test.php` hinzufügen
2. Flow komplett abbilden: Setup → Action → Event Check → DB Check → Logstore Check
3. Event-Sink verwenden: `$sink = $this->redirectEvents()`
4. Alle beteiligten Komponenten verifizieren

**Beispiel:**
```php
public function test_new_action_flow(): void {
    global $DB;
    $this->resetAfterTest(true);

    // 1. Setup
    $user = $this->getDataGenerator()->create_user();
    // ...

    // 2. Capture events
    $sink = $this->redirectEvents();

    // 3. Execute action
    // ...

    // 4. Verify event
    $events = $sink->get_events();
    $sink->close();
    $this->assertCount(1, $events);

    // 5. Verify DB changes
    // ...
}
```

### Neue Behat Tests hinzufügen

1. Feature-Datei erstellen: `tests/behat/{feature}.feature`
2. Tag `@block_nudger` hinzufügen
3. Szenarien für UI-Interaktionen schreiben
4. Standard Moodle/Behat Steps verwenden
5. KEINE DB- oder Event-Checks in Behat

**Beispiel:**
```gherkin
@block_nudger @javascript
Feature: My new feature
  In order to achieve something
  As a student
  I need to interact with the nudge

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
    # ...

  Scenario: Student can see and interact with nudge
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "Nudge Title"
    And "button[data-action='primary']" "css_element" should exist
```

## Debugging

### PHPUnit Debugging

**Verbose Output:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit \
  --verbose \
  blocks/nudger/tests/integration_action_logging_test.php
```

**Mit Debugging-Informationen:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/phpunit \
  --debug \
  --verbose \
  blocks/nudger/tests/trigger_forum_reaction_test.php
```

### Behat Debugging

**Mit Screenshots bei Fehlern:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/behat \
  --config /var/www/html/behatdata/behatrun/behat/behat.yml \
  --tags @block_nudger \
  --format=pretty
```

**Einzelnes Szenario:**
```bash
docker exec moodle-docker-webserver-1 vendor/bin/behat \
  --config /var/www/html/behatdata/behatrun/behat/behat.yml \
  blocks/nudger/tests/behat/create_team.feature:15
```
(`:15` = Zeilennummer des Szenarios)

## CI/CD Integration

### Lokale CI-Simulation

```bash
# Alle Checks wie in CI
moodle-plugin-ci phplint
moodle-plugin-ci phpcs
moodle-plugin-ci phpdoc
moodle-plugin-ci mustache
moodle-plugin-ci grunt
moodle-plugin-ci phpunit
moodle-plugin-ci behat --profile chrome
```

### Schneller Pre-Commit Check

```bash
# Nur PHPUnit (schnell)
docker exec moodle-docker-webserver-1 vendor/bin/phpunit blocks/nudger/tests/

# PHPUnit + Coding Style
moodle-plugin-ci phplint && \
moodle-plugin-ci phpcs && \
docker exec moodle-docker-webserver-1 vendor/bin/phpunit blocks/nudger/tests/
```

## Best Practices

### PHPUnit

- ✅ Immer `resetAfterTest(true)` verwenden
- ✅ Aussagekräftige Test-Methoden-Namen (`test_dismiss_updates_state`)
- ✅ Ein Konzept pro Test (z.B. nur Event ODER nur DB Update testen)
- ✅ Assertions mit Beschreibungen: `$this->assertEquals($expected, $actual, 'Clear message')`
- ❌ Keine echten API-Calls oder externe Abhängigkeiten
- ❌ Keine Hard-coded IDs oder Timestamps

### Behat

- ✅ `@javascript` Tag für AJAX-Tests
- ✅ Warten auf Elemente: `I wait until "selector" "css_element" exists`
- ✅ Szenario-Namen beschreiben User-Story
- ✅ Background für gemeinsame Setup-Schritte
- ❌ Keine DB-Checks mit SQL
- ❌ Keine Event-Überprüfungen
- ❌ Keine zeitbasierten Tests (wegen DB-Reset)

### Integration Tests

- ✅ Kompletten Flow testen (Setup → Action → Alle Effekte)
- ✅ Event-Sink für Event-Capture nutzen
- ✅ DB-State vor UND nach Aktion prüfen
- ✅ Logstore-Einträge verifizieren (falls relevant)
- ❌ Nicht einzelne Units isoliert testen (→ Unit Tests)
- ❌ Nicht UI-Rendering testen (→ Behat)

## Häufige Probleme

### Problem: PHPUnit findet Test nicht

**Lösung:**
```bash
# Cache leeren
docker exec moodle-docker-webserver-1 php admin/cli/purge_caches.php

# Datei-Berechtigung prüfen
ls -la blocks/nudger/tests/
```

### Problem: Behat-Test findet Element nicht

**Lösung:**
- `@javascript` Tag hinzufügen
- `I wait` Steps verwenden
- CSS-Selektor in Browser DevTools testen

### Problem: Event wird nicht getriggert

**Lösung:**
- Event-Sink VOR der Aktion erstellen
- Capabilities prüfen (User hat Recht?)
- Event-Klasse korrekt importiert?
```php
use block_nudger\event\nudge_dismissed;
```

### Problem: DB-Record nicht gefunden

**Lösung:**
- `resetAfterTest(true)` gesetzt?
- Record wirklich erstellt? (ID zurückgegeben?)
- Richtige Tabelle? (`block_nudger_nudges`)

## Weitere Ressourcen

- [Moodle PHPUnit Dokumentation](https://moodledev.io/general/development/tools/phpunit)
- [Moodle Behat Dokumentation](https://moodledev.io/general/development/tools/behat)
- [Coding Style Guidelines](https://moodledev.io/general/development/policies/codingstyle)
- Block Nudger Spezifikation: `data/requirements_2026-01-30.md`
