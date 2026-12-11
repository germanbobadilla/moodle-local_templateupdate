# Template Update

**Template Update** is a Moodle local plugin that compares a course with another one, side by
side, section by section, and imports into it what it is missing or what changed. Use it to
bring a live course's improvements back into its template, or a template's updates into the
courses made from it.

## Description

In a course, a teacher enters the shortname of another course. Template Update lists both
courses' activities and resources side by side, section by section, and labels each item of the
other course:

| Label | Meaning | Importing it |
| --- | --- | --- |
| **Same** | Same type, name and content | Nothing to import |
| **Differs** | Same type and name, different content | Replaces the item here |
| **Possibly renamed** | Same type, and the same content or (in the same section) a similar name. The item here that it probably matches is shown | Replaces that item |
| **Missing here** | Not in this course | Adds it |

Items that only this course has are shown as **Only here** and are never touched.

Content always comes **into the course the teacher is in**, so it works both ways: run it in a
template and enter a live course, or the other way around. The teacher ticks the items to bring
and imports them. The import runs in the background, and the teacher gets a notification when it
finishes.

## Requirements

* Moodle 4.5 LTS to 5.3 LTS.
* Cron running. Imports are ad hoc tasks and stay queued without it.
* The course recycle bin turned on, to replace items (the replaced ones go there). Without it,
  items can only be added.
* Optional: [Quiz Import](https://github.com/germanbobadilla/moodle-local_quizimport). When it is
  installed, quizzes are copied through it, so they bring only the questions they use and reuse
  the ones the course already has.

## Installation

### Installing via uploaded ZIP file

1. Log in to your Moodle site as an admin and go to *Site administration > Plugins > Install
   plugins*.
2. Upload the ZIP file with the plugin code.
3. Check the plugin validation report and finish the installation.

### Installing manually

Put the contents of this repository in:

* `local/templateupdate` on Moodle 4.5 and 5.0;
* `public/local/templateupdate` on Moodle 5.1 and later.

Then log in as an admin and go to *Site administration > Notifications* to complete the
installation, or run:

```sh
php admin/cli/upgrade.php
```

See <https://docs.moodle.org/en/Installing_plugins> for more help with installing plugins.

## Usage

1. In a course, go to *More > Update from another course*.
2. Enter the other course's shortname and click *Compare*. The list only accepts courses where
   your role can compare courses.
3. Read the comparison. *Hide items that are the same* leaves only the differences.
4. Tick the items to bring into this course (or *Select all*) and click *Import selected items*.

The import page lists the course's recent imports and each item's result. Where items go:

* An item that **replaces** one takes its place, and the old one goes to the course recycle bin,
  where it can be restored from.
* A **missing** item goes into the section with the same number, after the nearest item before
  it in the other course that this course has too, or at the top of the section.
* A missing section is created first, with the other course's name for it.

## Settings

Settings are in *Site administration > Plugins > Local plugins > Template update*. They apply to
everyone; who can do what is set in the role definitions (see [Capabilities](#capabilities)).

| Setting | Default | Description |
| --- | --- | --- |
| Enable template update | On | Shows *Update from another course* in the course menu to people whose role can compare courses. |
| Similar names | 70 | How similar two names in the same section must be, in percent, for an item to show as possibly renamed. Items with identical content always do. |

## Capabilities

Set for each role in *Site administration > Users > Permissions > Define roles*, under "Template
update", and can be overridden in a category or course like any Moodle capability. Site
administrators can always do everything.

| Capability | Default roles | Description |
| --- | --- | --- |
| `local/templateupdate:compare` | Editing teacher, Manager | Compare a course with another one. Needed in both courses. |
| `local/templateupdate:import` | Editing teacher, Manager | Import items from the other course into this one, replacing the ones that differ. If the role lacks Moodle's own backup and restore permissions, the copy runs as the main site administrator; the person who imported is still the one recorded and notified. |

## How it works

Each item's content is compared through a fingerprint: the activity's settings and text, its
files, and the parts some activities keep elsewhere (book chapters, lesson pages, the questions a
quiz uses). Ids, dates and the item's name are left out, since they always differ between
courses.

Items are copied with Moodle's backup and restore, without user data, the way Moodle's own import
copies activities. Only one import runs in a course at a time; a second one waits a minute and
tries again.

## Limitations

* Activities and resources are compared, with the sections they need. Course settings, blocks,
  the gradebook setup and section summaries are not.
* Sections are matched by their number.
* Replacing an item replaces its student work too: submissions, attempts and posts stay with the
  old item in the recycle bin.
* Matching is by type and name, so two items of the same type and name in one course are matched
  in order.

## Privacy

The plugin stores, for each import, the user who started it, the courses involved and the
results. It implements Moodle's Privacy API, so this data is included in data exports and
deletion requests.

## License

2026 German Bobadilla, MA

This program is free software: you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation, either version 3 of the
License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without
even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
[GNU General Public License](https://www.gnu.org/licenses/gpl-3.0.html) for more details.
