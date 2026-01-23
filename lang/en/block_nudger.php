<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     block_nudger
 * @category    string
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['event_nudge_created'] = "nudge created";
$string['event_nudge_dismissed'] = "nudge dismissed";
$string['nudger:addinstance'] = 'Add a new nudger block.';
$string['nudger:editnudge'] = 'Can edit a nudge.';
$string['nudger:myaddinstance'] = 'Add a new nudger block to my dashboard.';
$string['nudger:readnudge'] = 'Can read nudges.';
$string['pluginname'] = 'Deine Hinweise';
$string['welcome_back_detail_title_materials'] = 'Neue Materialien';
$string['welcome_back_detail_title_forum'] = 'Neue Forenbeiträge';
$string['welcome_back_detail_title_announcements'] = 'Neue Ankündigungen';
$string['welcome_back_detail_empty_materials'] = 'Keine neuen Materialien verfügbar.';
$string['welcome_back_detail_empty_forum'] = 'Keine neuen Forenbeiträge verfügbar.';
$string['welcome_back_detail_empty_announcements'] = 'Keine neuen Ankündigungen verfügbar.';
$string['welcome_back_detail_uploaded_on'] = 'Hochgeladen am';
$string['welcome_back_detail_back'] = 'Zurück zur Übersicht';
$string['welcome_back_open_material'] = 'Öffnen';
$string['invalidtype'] = 'Ungültiger Content-Typ angegeben.';
$string['nopermission'] = 'Sie haben keine Berechtigung, diesen Nudge anzusehen.';
$string['error:cannotdismissnudge'] = 'Sie können nur Ihre eigenen Hinweise entfernen.';
$string['welcome_back_title'] = 'Willkommen zurück, {$a}!';
$string['next_steps_title'] = 'Was steht in dieser Woche als nächstes an?';
$string['next_steps_semester_progress'] = 'Semester-<br>fortschritt';
$string['next_steps_week_of'] = 'Woche {$a->current} von {$a->total}';
$string['next_steps_task'] = 'AUFGABE';
$string['next_steps_material'] = 'MATERIAL';
$string['next_steps_new'] = 'NEU';
$string['next_steps_deadline'] = 'Abgabe in {$a} Tag(en)';
$string['next_steps_show_task'] = 'Aufgabe anzeigen';
$string['next_steps_info'] = '';
$string['create_team_title'] = 'Team-Absprachen erstellen';
$string['create_team_saved_title'] = 'Team-Absprachen';
$string['create_team_success'] = 'Gruppe "{$a}" wurde erstellt';
$string['create_team_success_title'] = 'Erfolgreich zugewiesen!';
$string['create_team_success_welcome'] = 'Willkommen in';
$string['create_team_members_label'] = 'Deine Teammitglieder';
$string['create_team_goal_label'] = 'Was ist euer Ziel?';
$string['create_team_goal_example'] = 'Beispiel: Eine funktionierende Prototype-App entwickeln und präsentieren';
$string['create_team_responsibilities_label'] = 'Wer ist wofür verantwortlich?';
$string['create_team_responsibilities_example'] = 'Beispiel: Max: Recherche...; Tina: Frontend...; Johann: Backend...';
$string['create_team_next_meeting_label'] = 'Wann treffen wir uns das nächste mal?';
$string['create_team_next_meeting_example'] = 'Beispiel: Mittwoch, 16.10., 14 Uhr, Bibliothek';
$string['create_team_next_meeting_example_dynamic'] = 'Vorschlag: {$a}';
$string['create_team_save'] = 'Speichern';
$string['create_team_later'] = 'Später ausfüllen';
$string['create_team_cancel'] = 'Abbrechen';
$string['create_team_team_active'] = 'Team aktiv';
$string['create_team_last_activity'] = 'Letzte Aktivität: {$a}';
$string['create_team_no_activity'] = 'keine Aktivität';
$string['create_team_goal_heading'] = 'Ziel';
$string['create_team_responsibilities_heading'] = 'Verantwortlichkeiten';
$string['create_team_next_meeting_heading'] = 'Nächstes Treffen';
$string['create_team_edit'] = 'Bearbeiten';
$string['create_team_actions_label'] = 'Weitere Aktionen';
$string['create_team_action_info'] = 'Info';
$string['create_team_action_dismiss'] = 'Schliessen';
$string['create_team_collapse'] = 'Ein- oder ausklappen';
$string['create_team_info_data_1'] = 'Deine Gruppenzugehörigkeit';
$string['create_team_info_data_2'] = 'Namen deiner Gruppenmitglieder (aus Moodle)';
$string['create_team_info_purpose'] = 'Dieser Hinweis zeigt dir, welcher Gruppe du zugeordnet bist und bietet eine Struktur für eure Team-Absprachen an.';
$string['create_team_info_notice'] = 'Die eingegebenen Absprachen (Ziel, Verantwortlichkeiten, Termin) werden nur für Dich gespeichert und entsprechend sichtbar. Jedes Teammitglied muss die Dokumentation individuell eintragen.';
$string['team_agreement_info_data_1'] = 'Die abgespeicherten Team-Absprachen';
$string['team_agreement_info_data_2'] = 'Letzter Kursbereichs-Zugriff jedes Gruppenmitglieds';
$string['team_agreement_info_purpose'] = 'Die Aktivitätsanzeige hilft euch zu sehen, ob alle Teammitglieder aktuell am Projekt arbeiten, ohne individuelle Aktionen offenzulegen.';
$string['team_agreement_info_notice'] = 'Es wird nur angezeigt, ob jemand kürzlich aktiv war oder länger nicht. Konkrete Aktionen werden nicht geteilt.';
$string['team_agreement_info_dismiss'] = 'Wenn du die Team-Absprachen schliesst, werden sie fuer 14 Tage ausgeblendet. Danach erscheinen sie automatisch wieder.';
$string['nudge_dismissed_notice_title'] = 'Hinweis entfernt';
$string['invalidgroup'] = 'Ungültige Gruppe angegeben.';

$string['task_check_group_inactivity'] = 'Check group inactivity and trigger reminders';
$string['task_cleanup_expired_nudges'] = 'Clean up expired nudges';
$string['group_activity_reminder_title'] = 'Gruppentreffen: {$a}';
$string['group_activity_reminder_tip_header'] = 'Ein kurzes Gespräch hält euch auf Kurs:';
$string['group_activity_reminder_question_1'] = 'Stand der Dinge klären?';
$string['group_activity_reminder_question_2'] = 'Was steht als Nächstes an?';
$string['group_activity_reminder_question_3'] = 'Gibt es Probleme / Fragen?';
$string['group_activity_reminder_btn_forum'] = 'Im Forum koordinieren';
$string['group_activity_reminder_btn_later'] = 'Später erinnern';
$string['group_activity_reminder_info_data_1'] = 'Letzter Kursbereichs-Zugriff der Gruppenmitglieder (individuell getrackt)';
$string['group_activity_reminder_info_data_2'] = 'Zeitraum ohne Aktivität, bevor diese Erinnerung angezeigt wird (Standard: 7 Tage)';
$string['group_activity_reminder_info_purpose'] = 'Wenn die Gruppe längere Zeit nicht gemeinsam im Kursbereich aktiv war, erinnern wir euch an einen möglichen Austausch.';
$string['group_activity_reminder_info_notice'] = 'Diese Erinnerung wird ausgelöst, wenn keines der Gruppenmitglieder innerhalb des Schwellenwerts auf den Kursbereich zugegriffen hat. Individuelle Zugriffe werden nicht im Detail angezeigt.';

// Nudge 5.0: Exam Prep Activate.
$string['exam_prep_activate_title_phase1'] = 'Prüfungsvorbereitung aktivieren';
$string['exam_prep_activate_title_phase2'] = 'Prüfungsvorbereitung: Datum liegt noch nicht vor';
$string['exam_prep_activate_info_phase1'] = 'Mit deinem Prüfungsdatum kann ich dir passende Erinnerungen und Materialempfehlungen anzeigen.';
$string['exam_prep_activate_info_phase2'] = 'Bitte hinterlege jetzt dein Prüfungsdatum, um rechtzeitig Unterstützung zu erhalten.';
$string['exam_prep_activate_date_label'] = 'Prüfungsdatum:';
$string['exam_prep_activate_date_example'] = 'Beispiel: 15.02.2026';
$string['exam_prep_activate_type_label'] = 'Prüfungstyp:';
$string['exam_prep_activate_type_klausur'] = 'Klausur';
$string['exam_prep_activate_type_portfolio'] = 'Portfolio-Prüfung';
$string['exam_prep_activate_hint'] = 'Du kannst die Angaben jederzeit später anpassen.';
$string['exam_prep_activate_save'] = 'Speichern';
$string['exam_prep_activate_later'] = 'Später ausfüllen';
$string['exam_prep_activate_info_purpose'] = 'Mit diesen Angaben können wir dir zeitbasierte Erinnerungen und passende Materialempfehlungen anzeigen.';
$string['exam_prep_activate_info_notice'] = 'Diese Daten gibst du freiwillig ein. Du kannst sie jederzeit ändern oder löschen. Ohne Eingabe werden keine prüfungsbezogenen Hinweise angezeigt.';

// Nudge 5.1: Exam Personal (Personalized exam preparation).
$string['exam_personal_title'] = 'Prüfungsvorbereitung';
$string['exam_personal_countdown_text'] = 'Noch {$a} Tage bis zur Prüfung';
$string['exam_personal_progress_title'] = 'Dein aktueller Fortschritt';
$string['exam_personal_steps_title'] = 'Empfohlene nächste Schritte';
$string['exam_personal_pending_title'] = 'Noch ausstehend / Nicht besucht';

// T-14 recommendations.
$string['exam_personal_step_t14_1'] = 'Bearbeite ausstehende Aufgaben';
$string['exam_personal_step_t14_2'] = 'Wiederhole die Materialien';

// T-3 recommendations.
$string['exam_personal_step_t3_1'] = 'Schließe letzte Aufgaben ab';
$string['exam_personal_step_t3_2'] = 'Wiederhole noch offene Themen';

// Klausur (exam) tips.
$string['exam_personal_tip_klausur_title'] = 'Tipps für deine Klausur';
$string['exam_personal_tip_klausur_t14'] = 'Übungsaufgaben und Wiederholungen bereiten dich am besten auf die Prüfungssituation vor.';
$string['exam_personal_tip_klausur_t3'] = 'Fokussiere dich jetzt auf Verständnis und Wiederholung – Probeklausuren helfen beim Zeitmanagement.';

// Portfolio tips.
$string['exam_personal_tip_portfolio_title'] = 'Tipp für deine Portfolio-Prüfung';
$string['exam_personal_tip_portfolio_t14'] = 'Kontinuierliche Arbeit über das Semester reduziert Stress vor der Abgabe.';
$string['exam_personal_tip_portfolio_t3'] = 'Nutze die letzten Tage für Qualitätskontrolle und Vollständigkeitsprüfung – Details zählen!';
$string['exam_personal_info_data_1'] = 'Dein hinterlegtes Prüfungsdatum';
$string['exam_personal_info_data_2'] = 'Deine hinterlegte Prüfungsform';
$string['exam_personal_info_data_3'] = 'Anzahl verfügbarer Kursmaterialien';
$string['exam_personal_info_data_4'] = 'Anzahl von dir aufgerufener/bearbeiteter Materialien';
$string['exam_personal_info_data_5'] = 'Materialien, die du noch nicht besucht hast';
$string['exam_personal_info_data_6'] = 'Deadlines der Aufgaben';
$string['exam_personal_info_purpose'] = 'Der Fortschrittsbalken und die Materialempfehlungen helfen dir, den Überblick über deine Vorbereitung zur Prüfung zu behalten.';
$string['exam_personal_info_notice'] = 'Der Fortschritt basiert auf Materialaufrufen, nicht auf inhaltlichem Verständnis. Er dient als Orientierung, nicht als Leistungsbewertung.';

// Nudge 5.2: Exam Generic (Generic exam preparation).
$string['exam_generic_title'] = 'Prüfungsvorbereitung';
$string['exam_generic_warning'] = 'Aufgrund fehlender Eingaben erhältst du lediglich generische Empfehlungen.';
$string['exam_generic_progress_title'] = 'Dein aktueller Fortschritt';
$string['exam_generic_steps_title'] = 'Empfohlene nächste Schritte';
$string['exam_generic_pending_title'] = 'Noch ausstehend / Nicht besucht';

// Generic recommendations.
$string['exam_generic_step_1'] = 'Schließe letzte Aufgaben ab';
$string['exam_generic_step_2'] = 'Wiederhole noch offene Themen';

// Generic tips.
$string['exam_generic_tip_title'] = 'Allgemeine Tipps';
$string['exam_generic_tip_early'] = 'Plane regelmäßig Zeit für deine Prüfungsvorbereitung ein – das reduziert Stress.';
$string['exam_generic_tip_late'] = 'Nutze die letzten Tage für finale Wiederholungen und Qualitätskontrolle.';
$string['exam_generic_info_data_1'] = 'Anzahl verfügbarer Kursmaterialien';
$string['exam_generic_info_data_2'] = 'Anzahl von dir aufgerufener/bearbeiteter Materialien';
$string['exam_generic_info_data_3'] = 'Materialien, die du noch nicht besucht hast';
$string['exam_generic_info_data_4'] = 'Deadlines der Aufgaben';
$string['exam_generic_info_purpose'] = 'Der Fortschrittsbalken und die Materialempfehlungen helfen dir, den Überblick über deine Vorbereitung zur Prüfung zu behalten.';
$string['exam_generic_info_notice'] = 'Der Fortschritt basiert auf Materialaufrufen, nicht auf inhaltlichem Verständnis. Er dient als Orientierung, nicht als Leistungsbewertung.';

// Nudge 6: Forum statistics.
$string['forum_stats_title'] = 'Foren-Aktivität in dieser Woche';
$string['forum_stats_updated'] = 'Zuletzt aktualisiert: vor {$a}';
$string['forum_stats_read_label'] = 'Studierende haben Beiträge gelesen.';
$string['forum_stats_questions_label'] = 'Neue Fragen wurden gestellt.';
$string['forum_stats_answers_label'] = 'Fragen wurden beantwortet.';
$string['forum_stats_response_label'] = 'Durchschnittliche Antwortzeit';
$string['forum_stats_motivation'] = 'Deine Kommilitonen nutzen das Forum aktiv. Auch Deine Frage ist willkommen!';
$string['forum_stats_open_forum'] = 'Forum öffnen';
$string['forum_stats_info_data_1'] = 'Gesamtzahl der Studierenden, die Beiträge gelesen haben (anonymisiert)';
$string['forum_stats_info_data_2'] = 'Anzahl neuer Fragen im Forum';
$string['forum_stats_info_data_3'] = 'Anzahl beantworteter Fragen';
$string['forum_stats_info_data_4'] = 'Durchschnittliche Antwortzeit (berechnet aus allen Beiträgen)';
$string['forum_stats_info_purpose'] = 'Diese aggregierten Statistiken zeigen dir, wie aktiv das Forum genutzt wird und Fragen beantwortet werden.';
$string['forum_stats_info_notice'] = 'Alle Zahlen sind anonymisiert und zusammengefasst. Es werden keine individuellen Nutzer identifiziert oder verglichen.';

// Nudge 7: Forum activity.
$string['forum_activity_title'] = 'Du nutzt das Forum sehr aktiv!';
$string['forum_activity_stats_prefix'] = 'In {$a} hast du';
$string['forum_activity_week_single'] = 'Woche';
$string['forum_activity_week_plural'] = 'Wochen';
$string['forum_activity_read_label_single'] = 'Beitrag';
$string['forum_activity_read_label_plural'] = 'Beiträge';
$string['forum_activity_read_suffix'] = 'gelesen.';
$string['forum_activity_question'] = 'Möchtest du auch etwas beitragen?';
$string['forum_activity_option_question'] = 'Eine eigene Frage stellen';
$string['forum_activity_option_answer'] = 'Auf eine offene Frage antworten';
$string['forum_activity_open_forum'] = 'Forum öffnen';
$string['forum_activity_info_data_1'] = 'Anzahl der von dir gelesenen Forenbeiträge (letzte 4 Wochen)';
$string['forum_activity_info_data_2'] = 'Ob du bereits eigene Beiträge verfasst hast';
$string['forum_activity_info_purpose'] = 'Wir erkennen, dass du das Forum aktiv zum lesen nutzt und möchten dich ermutigen, auch eigene Fragen zu stellen oder anderen zu helfen.';
$string['forum_activity_info_notice'] = 'Diese Information ist nur für dich sichtbar. Andere Studierende sehen nicht, wie viele Beiträge du gelesen hast.';

// Nudge 8: Forum reaction.
$string['forum_reaction_title'] = 'Du hast diese Frage bereits {$a}x gelesen.';
$string['forum_reaction_motivation'] = 'Interessiert Dich das Thema? Auch ein kurzer Beitrag kann weiterhelfen.';
$string['forum_reaction_entry_title'] = 'Einfache Einstiegspunkte';
$string['forum_reaction_entry_1'] = 'Hast du die gleiche Frage?';
$string['forum_reaction_entry_2'] = 'Kennst du ein ähnliches Problem?';
$string['forum_reaction_entry_3'] = 'Fällt dir eine Rückfrage ein?';
$string['forum_reaction_primary'] = 'An Diskussion beteiligen';
$string['forum_reaction_secondary'] = 'Eigene Frage stellen';
$string['forum_reaction_info_data_1'] = 'Anzahl deiner Aufrufe dieses spezifischen Forenbeitrags';
$string['forum_reaction_info_purpose'] = 'Wenn du eine Frage mehrfach liest, interessiert dich das Thema möglicherweise. Vielleicht kannst du zur Diskussion beitragen.';
$string['forum_reaction_info_notice'] = 'Nur du siehst diese Information. Andere Nutzer sehen nicht, wer oder wie oft einen Beitrag gelesen hat.';

// Nudge 9: Early Questions.
$string['early_questions_title'] = 'Frühzeitige Fragen stellen lohnt sich!';
$string['early_questions_intro'] = 'Je früher du fragst, desto mehr Zeit bleibt für ausführliche Antworten.';
$string['early_questions_advantages_title'] = 'Frühzeitige Fragen bedeutet oft:';
$string['early_questions_advantage_1'] = 'Zeit für Rückfragen';
$string['early_questions_advantage_2'] = 'Keine Panik in letzter Minute vor der Abgabe';
$string['early_questions_advantage_3'] = 'Besseres Verständnis';
$string['early_questions_motivation'] = 'Gibt es bereits ein Konzept, das dir noch unklar ist?';
$string['early_questions_forum_button'] = 'Frage im Forum stellen';
$string['early_questions_profile_button'] = 'Kontakt des Lehrenden';
$string['early_questions_info_text'] = 'Dieser Hinweis erscheint zweimal im Semester (Woche 4 und Woche 9), um dich zu ermutigen, frühzeitig Fragen zu stellen. Frühe Fragen geben dir und den Lehrenden mehr Zeit für ausführliche Antworten und Rückfragen.';
$string['early_questions_info_data_1'] = 'Zeitpunkt der letzten Aktivität des Dozierenden im Kursbereich';
$string['early_questions_info_data_2'] = 'Art der Aktivität (z.B. Forum-Antwort)';
$string['early_questions_info_purpose'] = 'Die Anzeige hilft dir einzuschätzen, ob der Dozent aktuell aktiv ist und deine Frage möglicherweise zeitnah beantwortet werden könnte.';
$string['early_questions_info_notice'] = 'Dies ist keine Verfügbarkeitsgarantie. Dozierende sind nicht verpflichtet, sofort zu antworten.';

// Nudge 10: Lecture Active.
$string['lecture_active_title'] = 'Dozent im Kurs aktiv';
$string['lecture_active_status_badge'] = 'Dozent aktiv';
$string['lecture_active_last_activity'] = 'Letzte Aktivität: vor {$a} Std.';
$string['lecture_active_intro'] = 'Dein Dozent hat heute Beiträge im Kurs-Forum beantwortet.';
$string['lecture_active_tip'] = 'Ein guter Zeitpunkt für deine Fragen.';
$string['lecture_active_button_forum'] = 'Forum öffnen';
$string['lecture_active_button_posts'] = 'Aktuelle Beiträge ansehen';
$string['lecture_active_info_text'] = 'Dieser Hinweis erscheint, wenn dein Dozent kürzlich im Forum aktiv war. Nutze die Gelegenheit, um Fragen zu stellen, während der Dozent online ist.';
$string['lecture_active_unknown_teacher'] = 'Dozent';
$string['lecture_active_info_data_1'] = 'Zeitpunkt der letzten Aktivität der Dozierenden im Forum';
$string['lecture_active_info_data_2'] = 'Information, dass Beiträge beantwortet wurden (ohne Details)';
$string['lecture_active_info_purpose'] = 'Diese Anzeige signalisiert dir, dass die Dozierenden kürzlich im Forum aktiv war und ein guter Zeitpunkt für eigene Fragen ist.';
$string['lecture_active_info_notice'] = 'Es wird nur der Zeitpunkt angezeigt, keine Details zu spezifischen Antworten oder Inhalten.';

// Info Modal - Generic strings (reusable across all nudges).
$string['info_modal_title'] = 'Informationen zu diesem Hinweis';
$string['info_modal_data_title'] = 'VERWENDETE DATEN';
$string['info_modal_purpose_title'] = 'ZWECK';
$string['info_modal_notice_title'] = 'HINWEIS';
$string['info_modal_footer'] = 'Deine Daten werden gemäß der DSGVO verarbeitet.';
$string['info_button_label'] = 'Informationen anzeigen';

// Welcome Back - Info Modal specific strings.
$string['welcome_back_info_data_1'] = 'Zeitpunkt deines letzten Logins';
$string['welcome_back_info_data_2'] = 'Anzahl neuer Materialien seit letztem Besuch';
$string['welcome_back_info_data_3'] = 'Anzahl neuer Forenbeiträge seit letztem Besuch';
$string['welcome_back_info_purpose'] = 'Diese Daten helfen dir, nach einer Pause schnell den Überblick zu bekommen und den wichtigsten nächsten Schritt zu identifizieren.';
$string['welcome_back_info_notice'] = 'Es werden nur deine eigenen Aktivitätsdaten verwendet. Keine Vergleiche mit anderen Studierenden werden hergestellt.';

// Welcome Back - Deadline recommendation strings.
$string['welcome_back_no_deadlines'] = 'Keine anstehenden Abgaben - weiter so!';
$string['welcome_back_deadline_today'] = 'Abgabe heute';
$string['welcome_back_deadline_tomorrow'] = 'Abgabe morgen';
$string['welcome_back_deadline_days'] = 'Abgabe in {$a} Tagen';

// Next Steps - Info Modal specific strings.
$string['next_steps_info_data_1'] = 'Aktuelle Semesterwoche (aus Kurseinstellungen)';
$string['next_steps_info_data_2'] = 'Aufgaben und deren Abgabefristen';
$string['next_steps_info_data_3'] = 'Upload-Datum neuer Materialien';
$string['next_steps_info_purpose'] = 'Die Übersicht zeigt dir anstehende Aufgaben und hebt kürzlich hinzugefügte Materialien hervor, damit du nichts Wichtiges verpasst.';
$string['next_steps_info_notice'] = 'Die NEU-Markierung basiert auf dem Upload-Datum (letzte 7 Tage), nicht auf deinem individuellen Leseverhalten.';

// Settings Modal strings.
$string['settings_modal_title'] = 'Hinweis-Einstellungen';
$string['settings_disable_toggle'] = 'Hinweise in diesem Kurs deaktivieren';
$string['settings_disable_explanation'] = 'Wenn deaktiviert, werden keine neuen Hinweise erstellt oder angezeigt. Du kannst sie jederzeit wieder aktivieren.';
$string['settings_save'] = 'Speichern';
$string['settings_cancel'] = 'Abbrechen';
$string['settings_disabled_message'] = 'Hinweise sind für diesen Kurs deaktiviert.';
$string['settings_reactivate'] = 'Hinweise aktivieren';
