| File Path                         | Description |
|-----------------------------------|-------------|
| amd/                              | [JavaScript modules][JS]. Can be included by templates for interaction |
| ├─ build/                         | Compiled/minified JS files, generated |
| └─ src/                           | Source JS files |
|    ├─ repository.js               | Module containing functions that make AJAX-requests |
|    ├─ wrapper.js                  | JS included (**and run**) by the wrapper template |
|    └─ nudge/                      | JS included by nudges |
|       ├─ nudge_header.js          | JS included by the nudge_header template |
|       └─ welcome_back.js          | JS included by the welcome_back nudge |
| classes/                          | Standard dir for PHP classes |
| ├─ event/                         | Dir for Events defined in the plugin. When Events are Triggered they are written to the Moodle logs |
| │  ├─ nudge_dismissed.php         | Triggered when a user dismisses a nudge |
| │  └─ nudge_triggered.php         | Triggered whenever a nudge is triggered by the plugin |
| ├─ external/                      | Dir for [webservices][WS] |
| │  ├─ dismiss_nudge.php           | Webservice to mark nudge as dismissed. Called from JS |
| │  └─ read_nudge.php              | Webservice that reads nudges from DB and returns their data to calling JS. Used when the block is displayed |
| ├─ local/                         |  |
| │  └─ hook_callbacks.php          | Class with functions that are called by [hooks][H] |
| ├─ nudge/                         | Nudge-related classes |
| │  ├─ nudge.php                   | Parent class of every nudge, has some logic applicable to all nudges |
| │  └─ welcome_back.php            | Logic for welcome back nudge, covers generating a new nudge of this type, writing it to DB, checking its limits,... |
| ├─ privacy/                       | Should the plugin need a privacy provider implementation it goes in here |
| ├─ task/                          | Scheduled task classes |
| │  └─ every_minute.php            | Example scheduled task running every minute - currently unused |
| └─ trigger/                       | Trigger-related classes |
|    ├─ old_login.php               | Trigger that checks if a user login is old. Used via hook_callbacks to be checked on login |
|    └─ trigger.php                 | Parent class of every trigger type, has some logic applicable to all triggers |
| db/                               | Dir for providing information Moodle needs to correcty setup and manage the plugin |
| ├─ access.php                     | Describes how the plugin uses the DB. [Capabilities][C] are defined here |
| ├─ hooks.php                      | Describes how the plugin uses [hooks][H] |
| ├─ install.php                    | Additional code being run during plugin installation. Usually empty |
| ├─ install.xml                    | Definiton of database tables needed (and created by the plugin) |
| ├─ services.php                   | Describes [webservices][WS] added by the plugin |
| ├─ tasks.php                      | Describes [tasks][T] added bt the plugin |
| ├─ uninstall.php                  | Additional code being run during plugin uninstallation. Usually empty |
| └─ upgrade.php                    | Additional code being run during plugin upgrades. Usually has code to update database tables that are changed/updated in a new plugin version |
| lang/                             | Language files |
| └─ en/                            | Files for english language |
|    └─ block_nudger.php            | English strings for block_nudger |
| templates/                        | [Mustache templates][MT] for UI |
| ├─ nudge_header.mustache          | Template for nudge header, included by nudges. See nudge_welcome_back |
| ├─ nudge_welcome_back.mustache    | Template for welcome back nudge. Defines its contents with placeholders and runs JS. |
| └─ wrapper.mustache               | Template that provides a wrapper for nudges. JS run by this file loads and inserts nudges into the block |
| block_nudger.php                  | Main PHP file for block nudger. Defines how moodle displays the block. Entrypoint when the block is displayed: `get_content` |
| settings.php                      | Should the block define settings a site admin has to set, add them here |
| version.php                       | block version information, increasing the version triggers the upgrade process in Moodle. Sometimes needed to register new hook callbacks, whenever capabilities, webservices etc, are changed |


## Wie das Plugin funktioniert:


Das Plugin besteht aus zwei Systemen, die unabhängig voneinander arbeiten:

1. Anzeige des Plugins in Kursen (oder anderswo in Moodle)
2. Erzeugen und verwalten von Nudges im Hintergrund

### Anzeige des Plugins (benutzt [Templates][MT], [JS][JS], [Webservices][WS])

Wenn der Block angezeigt werden soll, ruft Moodle `get_content` in `block_nudger.php` auf. Dort stellt der Block dann seinen eigenen Inhalt bereit. Der Programmfluss verläuft dabei wie folgt:

1. In `get_content()` wird das Template `wrapper.mustache` gerendert. Dies stellt einen Container für Nudges dar. Der Inhalt ist quasi HTML mit Platzhaltern, die beim Rendern gefüllt werden.
2. Das Template ruft das JavaScript Modul `wrapper.js` auf wenn es fertig gerendert ist. 
3. Der JS-Code im Modul lädt die Informationen zu verfügbaren Nudges über AJAX-Requests aus der Datenbank (inklusive der benötigten Daten für die Anzeige) ab. Basierend auf den Daten rendert der Code die Nudges. Der Nudgetyp entscheidet dabei, welches Template benutzt wird. Ist also ein welcome_back-Nudge verfügbar, wird das `nudge_welcome_back.mustache`-Template gerendert. Das passiert für jeden verfügbaren Nudge.
4. Das Nudge-Template läd wiederum sein eigenes JS-Modul `welcome_back.js` (auskommentiert) und
`nudge_header.js` - über die inklusion des `nudge_header`-Templates. Dort ist dann jeweils implementiert, wie mit nudge (header) elementen interagiert werden kann. Aktuell ist beispielhaft die aktion hinter dem "Schließen"-Button implementiert.

### Erzeugen und verwalten von Nudges (benutzt [Hooks][H], [Tasks][T], Nudge-, Trigger-Klassen)

Der "Welcome Back" Nudge ist wie folgt implementiert:

1. Über Hooks reagiert das Plugin auf alle logins auf der Moodleseite. In `classes/local/hook_callbacks.php` ist definiert was bei einem Login im Plugin passieren soll. Dort wird ein neues Trigger-Objekt vom Typ `old_login` erzeugt. In diesem werden dann die Triggerbedingungen ge`check()`t.
2. Wird dabei erkannt, dass ein Nudge fällig ist, wird dieser Erzeugt und
3. Limits überprüft. Diese können verhindern, dass der Nudge in die Datenbank geschrieben wird (z. B. weil der Nudge kürzlich zu oft getriggert wurde).
4. Landet ein Nudge in der DB kann er nun beim nächsten Anzeigen des Blocks abgerufen und angezeigt werden.


## Erstellen eines neuen Nudgetypen

Neue Nudgetypen können wie folgt implementiert werden:

1. wähle einen namen für den Nudgeypen. Dieser wird intern immer für Nudges dieses Typs wiederverwendet. Beispiel: welcome_back landet als typ in der Datenbank, das Template wird anhand des Namend automatisch für diesen Typ gerendert....
     - Beispielname: cool_name

2. Erstelle ein neues Template mit minimalem Inhalt, der das nudge_header template einbindet und am Ende ein JS-Modul mit dem eigenen Namen lädt (`{{#js}}`-block in welcome_back als beispiel)

    - Beispieldatei: nudge_cool_name.mustache

3. In `amd/src/nudge/` erstelle eine neue JS-Datei mit dem Nudgetypen als Name. Hier wird später interaktion programmiert.

 - Beispieldatei: cool_name.js

 4. In `classes/nudge/` erstelle eine neue PHP-Datei mit dem Nudgetypen als Name. In der Datei muss eine Klasse mit dem selben Namen erstellt werden, diese erweitert `nudge`.

    - Beispieldatei: cool_name.php
    - mit `class cool_name extends nudge`
Hier wird analog zu welcome_back die Logik fürs erstellen neuer Nudges dieses Typs programmiert. Auch die Logik zum bereitstellen von Anzeigedaten ist hier.

5. Erstelle in `classes/trigger` neue Trigger, die den Nudge auslösen können. Trigger liefern über `check()` zurück, ob sie einen Nudge auslösen. Neue Trigger erweitern die Klassse `trigger`.

6. Je nach Art des Triggers schreibe Code, der in Reaktion auf Hooks oder als Teil von Tasks ein neues Trigger-Objekt erstellt und den Trigger `check()`t. Hier für ein Beispiel mal schauen wann der vorhandene `old_login`-Trigger erstellt wird (suche nach `new old_login`) und was `check()` dann tut.
Ggf. neue benötigte Hook-Callbacks und Tasks einrichten.

## [Events][E]

Das Plugin kann Events definieren, die von Moodle geloggt werden.
Als Beispiel wird geloggt, wenn ein neuer Nudge erstellt wird. Logik, dieses Event zu erstllen muss manuell dem Code zur Nudgeerstellung hinzugefügt werden.



[JS]: https://moodledev.io/docs/4.5/guides/javascript
[WS]: https://moodledev.io/docs/4.5/apis/subsystems/external
[MT]: https://moodledev.io/docs/4.5/guides/templates
[H]:  https://moodledev.io/docs/4.5/apis/core/hooks
[C]:  https://moodledev.io/docs/4.5/apis/subsystems/access
[T]:  https://moodledev.io/docs/4.5/apis/subsystems/task
[E]:  https://docs.moodle.org/dev/Events_API