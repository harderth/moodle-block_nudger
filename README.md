[![Moodle](https://img.shields.io/badge/Moodle-4.1+-orange)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.1+-blue)](https://php.net)
[![License](https://img.shields.io/badge/License-GPL%20v3-green)](https://www.gnu.org/licenses/gpl-3.0)
[![Release](https://img.shields.io/badge/Release-0.0.34-blue)]()
[![Status](https://img.shields.io/badge/Status-Beta-orange)]()

# Block Nudger

**Context-aware nudges for Moodle**

Block Nudger is a Moodle block that gives students context-aware nudges based on their behaviour in a course. It sits in the course sidebar and automatically shows relevant hints at the moments that matter, such as after a longer absence, before exams, or during group work.

---

## Research foundation

The nudges in Block Nudger are based on empirical research. They implement
requirements from a mixed-methods study of STEM students, which found that many
students struggle to manage their own learning, procrastinate, and avoid asking
for help in public forums for fear of looking incompetent. Generic
learning-analytics tools rarely address these specific gaps, so the plugin's
nudge types, triggers, and timing target exactly those behavioural and
psychological barriers.

For the study these nudges are based on, including its methodology and detailed
findings, see:

> Thorleif Harder, Monique Janneck, and Amir Madany Mamlouk. 2026. Understanding
> and Supporting STEM Students Through Digital Nudging: Evidence-Based
> Requirements for Learning Analytics Interventions. In *Proceedings of the
> LAK26: 16th International Learning Analytics and Knowledge Conference (LAK '26)*.
> ACM, pages 171-181. https://doi.org/10.1145/3785022.3785045

---

## Features

### Nudge categories

| Category | Nudges | Description |
|----------|--------|-------------|
| **Self-study** | Welcome Back, Next Steps | Overview after an absence, upcoming tasks |
| **Group work** | Create Team, Group Activity Reminder | Team agreements, activity reminders |
| **Exam preparation** | Exam Prep Activate, Exam Personal, Exam Generic | Countdown, progress, material recommendations |
| **Social support** | Forum Stats, Forum Activity, Forum Reaction | Forum statistics, encouragement to participate |
| **Teacher interaction** | Early Questions, Lecture Active | Asking questions, lecturer activity |

### Core functionality

- **Automatic triggering**: Nudges appear based on user behaviour, timing, and semester weeks
- **Prioritisation**: At most 2 nudges at a time, sorted by urgency (critical > high > normal)
- **Personal team notes**: Private documentation of group meetings and notes (visible only to the user)
- **Settings modal**: Toggles to enable/disable nudge types and manage hidden nudges
- **Transparency**: An info button on every nudge explains the data used and its purpose
- **Anti-spam**: Frequency limits prevent overly frequent display (forum cooldown: 48h, global cooldown: 72h after dismissal)

---

## Nudge overview

![Overview of all Block Nudger nudges and block states as shown in the course sidebar](Overview-Nudges.png)

The figure shows every nudge as students see it in the course sidebar, together with the block's own states. The top row is the block frame itself. It contains the "About this system" panel behind the info button, the empty state before any nudge applies, and the settings with the on/off toggle. The two rows below show the twelve nudge types described in this section, from Welcome Back and the task overview to the team, forum, exam, and question nudges.

### 1. Welcome Back
Greets students after ≥5 days of inactivity and shows new materials, forum posts, and the next due task with a segmented progress bar. Includes a detail view for materials and forum posts.

**Trigger:** After ≥5 days of inactivity + ≥1 new, unopened material | Max. 2×/week

### 2. Next Steps
After a longer period of inactivity, shows the semester progress bar, the next task, and new material with checkboxes and direct links.

**Trigger:** After >10 days of inactivity + deadline ≤7 days + nudge 1 not active | Max. 1×/week

### 3. Create Team
Appears when joining a group, with a form for the next meeting (date/time) and shared notes.

**Trigger:** When joining a group | Once per user per group

### 4. Group Activity Reminder
After a longer period of inactivity, reminds the group to do a short check-in, with check-in questions and a direct link to the course forum.

**Trigger:** After ≥7 days without group activity | Max. 1×/week per group

### 5.0 Exam Prep Activate
Prompts step by step to enter the exam date and type (phase 1: gentle, phase 2a/b: urgent). From week 12 (phase 0), falls back to Exam Generic.

**Trigger:** Weeks 1–6: 1×/week | Weeks 7–9: 1×/week with warning | Weeks 10–11: Max. 1×/day | Week 12+: fallback to 5.2

### 5.1 Exam Personal
At two milestones (T-14 and T-3) before the exam, shows countdown banners (orange/red), a progress bar, recommended steps, open tasks with a deadline badge, and a collapsible tip box.

**Trigger:** 14 days and 3 days before the stored exam date

### 5.2 Exam Generic
Fallback from week 12 for students without an exam date. Progress bar, recommended steps, open tasks, and a collapsible generic tip box. No countdown banner.

**Trigger:** From week 12 when no date is stored | Updated after each login

### 6. Forum Stats
Aggregated, anonymised forum statistics (readers, questions, answers, average response time).

**Trigger:** Forum active (≥3 posts/week) + (≥14 days since last display or ≥3 views without a post)

### 7. Forum Activity
Encourages "silent readers" from the top quartile to participate actively after a longer break.

**Trigger:** From week 6: top-quartile forum viewer + 0 posts + last interaction ≥7 days | 1×/semester

### 8. Forum Reaction
Appears after reading the same unanswered question multiple times, offering entry points for an answer.

**Trigger:** ≥3 views of the same question within 24h + 0 own posts + question has < 3 answers | Max. 1×/week

### 9. Early Questions
Encourages asking questions early during two semester phases, with concrete benefits.

**Trigger:** Semester week 4 or 9 + 0 forum posts in the course | 2×/semester

### 10. Lecture Active
Signals when the lecturer has recently been active in the forum and encourages asking questions.

**Trigger:** Teacher post + student login within 24h (first session) | Max. 2×/week

---

## Installation

### Requirements

- Moodle 4.1+
- PHP 8.1+

### Via ZIP upload

1. Log in as an administrator
2. *Site administration > Plugins > Install plugins*
3. Upload the ZIP file and complete the installation

### Manually

```bash
cd /path/to/moodle/blocks
git clone <repository-url> nudger
php admin/cli/upgrade.php
```

### Enable the block

Open a course → Turn editing on → Add a block → **"Your nudges"**

### Required first-time configuration

After installing, **set the semester start date** (see
[Configuration](#configuration)). This is required. Until it is set, the plugin
creates no nudges. Moodle prompts you to review the new settings right after the
upgrade completes.

---

## Configuration

> [!IMPORTANT]
> **Set the semester start date before use.** Most nudges are timed relative to
> the start of the lecture period. Until an administrator configures the
> semester start date, **no nudges are created** and administrators see a
> reminder in the block. After installing or upgrading, Moodle also prompts you
> to review the new settings.

### Where to configure

*Site administration → Plugins → Blocks → Your nudges*
(`/admin/settings.php?section=blocksettingnudger`)

| Setting | Description | Default |
|---------|-------------|---------|
| **Semester start date** | Date the lecture period begins. All time-based triggers (e.g. weeks 4, 9, 12) and the exam-preparation phases are calculated relative to this date. Chosen with a date picker. **Required** (while empty, no nudges are created). | *(empty)* |
| **Semester length (weeks)** | Number of weeks the lecture period lasts. Caps the semester-week calculation and drives the progress indicator. | 15 |

Both settings are site-wide. Update the semester start date at the beginning of
each new semester.

---

## Development & testing

### Triggering nudges manually

For testing, nudges can be triggered via a CLI script:

```bash
# From the Moodle root
php blocks/nudger/cli/trigger_nudge.php --setup --type=welcome_back --userid=2 --courseid=3
```

**Options:**

```bash
# Show help
php blocks/nudger/cli/trigger_nudge.php --help

# Setup with automatic test-data creation
php blocks/nudger/cli/trigger_nudge.php --setup --type=next_steps --userid=2 --courseid=3

# Force a nudge without checking conditions
php blocks/nudger/cli/trigger_nudge.php --force --type=forum_stats --userid=2 --courseid=3

# Group nudges (require --groupid)
php blocks/nudger/cli/trigger_nudge.php --setup --type=create_team --userid=2 --courseid=3 --groupid=5

# Clean up all nudges
php blocks/nudger/cli/trigger_nudge.php --cleanup-all --userid=2 --courseid=3

# List all available nudge types
php blocks/nudger/cli/trigger_nudge.php --list

# Show the current nudge status
php blocks/nudger/cli/trigger_nudge.php --info --userid=2 --courseid=3

# Show priority and queue status
php blocks/nudger/cli/trigger_nudge.php --status --userid=2 --courseid=3

# Trigger all applicable nudge types at once
php blocks/nudger/cli/trigger_nudge.php --all --userid=2 --courseid=3

# Automatically create all missing entities (user, course, group)
php blocks/nudger/cli/trigger_nudge.php --create-all --setup --type=create_team
```

**What does `--setup` do?**

The setup flag automatically creates the test data needed so that the trigger conditions are met:

- Simulate user inactivity (reset lastaccess)
- Create activities (assignments, resources, forum posts)
- Generate log entries for views/interactions
- Delete blocking nudges
- Reset trigger frequency limits

All 12 nudge types are supported. For details, see `cli/trigger_nudge.php --help`.

---

## Privacy

Block Nudger implements the Moodle Privacy API. It stores per-user nudges, per-user exam settings, shared team agreements (recording the user who last edited them), and a set of per-course user preferences. All stored personal data can be exported and deleted through Moodle's privacy (GDPR) tools. Shared team agreements are group-owned: on user deletion the record is preserved but the user reference is anonymised.

---

## Screenshots

The [nudge overview figure](#nudge-overview) shows all nudge types and block states at a glance. The full-resolution source is available as [`Overview-Nudges.pdf`](Overview-Nudges.pdf).

---

## License

GNU GPL v3 or later

Copyright 2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
