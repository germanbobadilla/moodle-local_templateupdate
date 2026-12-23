# Template Update

**Template Update** is a Moodle local plugin that compares a course with another one, side by
side, section by section, and imports into it what it is missing or what changed. Use it to
bring a live course's improvements back into its template, or a template's updates into the
courses made from it.

## Description

In a course, a teacher finds another course by its shortname or name. Template Update lists both
courses' activities and resources side by side, section by section, and labels each item of the
other course:

| Label | Meaning | Importing it |
| --- | --- | --- |
| **Same** | Same type, name and content | Nothing to import |
| **Differs** | Same type and name, different content | Replaces the item here |
| **Possibly renamed** | Same type and section, and the same content or a similar name. The item here that it probably matches is shown | Replaces that item |
| **Missing here** | Not in this course | Adds it |

Items that only this course has are shown as **Only here** and are never touched. Rows with
something to import are lightly shaded, with a thin edge in their label's colour, so differences
stand out.

Sections are compared too, by number:

| Label | Meaning | Importing it |
| --- | --- | --- |
| **Section missing here** | The other course has a section this one doesn't | Creates it with its name, description and the description's images. Ticking it ticks its items too |
| **Name differs** | Both have the section, with different names | Renames this course's section to the other course's name |

Content always comes **into the course the teacher is in**, so it works both ways: run it in a
template and enter a live course, or the other way around. The teacher ticks the items to bring
and imports them. The import runs while they watch: a progress bar shows each item as it is done,
then a summary. The **Report** tab lists every import into the course and what happened to each
item.

## Requirements

* Moodle 4.5 LTS to 5.3 LTS.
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
2. On the **Compare** tab, type part of the other course's shortname or name, choose it from the
   list and click *Compare*. Only courses where your role can compare courses are listed.
3. Read the comparison. *Hide items that are the same* leaves only the differences.
4. Tick the items to bring into this course (or *Select all*) and click *Import selected items*.
   Each item is listed as it is done, with a link to it, and a summary follows.
5. The **Report** tab lists every import into the course: who made it, from which course, and
   what happened to each item.

The **Guide** tab walks teachers through these steps, explains each label and what importing it
does, and answers the questions people ask (replaced items, student work, what counts as the
same).

Where items go:

* An item that **replaces** one takes its place, and the old one goes to the course recycle bin,
  where it can be restored from.
* A **missing** item goes into the section with the same number, after the nearest item before
  it in the other course that this course has too, or at the top of the section.
* Ticked sections are handled first. A section that is missing gets created when it, or an item
  in it, is imported, with the other course's name, description and the description's files.

## Settings

Settings are in *Site administration > Plugins > Local plugins > Template update*. They apply to
everyone; who can do what is set in the role definitions (see [Capabilities](#capabilities)).

| Setting | Default | Description |
| --- | --- | --- |
| Enable template update | On | Shows *Update from another course* in the course menu to people whose role can compare courses. |
| Similar names | 70 | How similar two names in the same section must be, in percent, for an item to show as possibly renamed. Items in the same section with identical content always do. |

## Capabilities

Set for each role in *Site administration > Users > Permissions > Define roles*, under "Template
update", and can be overridden in a category or course like any Moodle capability. Site
administrators can always do everything.

| Capability | Default roles | Description |
| --- | --- | --- |
| `local/templateupdate:compare` | Editing teacher, Manager | Compare a course with another one. Needed in both courses. |
| `local/templateupdate:import` | Editing teacher, Manager | Import items from the other course into this one, replacing the ones that differ. If the role lacks Moodle's own backup and restore permissions, the copy runs as the main site administrator; the person who imported is still the one recorded. |

## How it works

Each item's content is compared through a fingerprint: the activity's settings and text, its
files, and the parts some activities keep elsewhere (book chapters, lesson pages and answers, choice
options, feedback questions, database fields, assignment submission types, the questions a quiz uses
with their answers, and the items in a subsection). Ids, dates and the item's name are left out,
since they always differ between courses, and so are students' files.

Items are copied with Moodle's backup and restore, without user data, the way Moodle's own import
copies activities. The import runs in the page, like Moodle's own import, without a time limit,
and goes on if the page is closed; each item's result is saved as soon as it is done. Only one
import runs in a course at a time.

## Limitations

* Activities, resources and section names are compared. Course settings, blocks, the gradebook
  setup and the descriptions of sections both courses have are not.
* Sections are matched by their number. Two unnamed sections count as having the same name, even
  when their course formats name them differently (by week or by number).
* An item moved to another section and renamed shows as missing here, and the old one as only
  here: importing it adds a copy rather than replacing an item it might not be.
* Replacing an item replaces its student work too: submissions, attempts and posts stay with the
  old item in the recycle bin.
* Access restrictions here that depend on a replaced item are moved to the new one. An imported item
  whose own restrictions depend on other activities or grades loses that link, and the import warns
  about it: fix or remove them in its settings.
* Glossary entries, workshop assessment forms, access restrictions, completion settings and the type
  settings of quiz questions other than their answers are not compared.
* Items can only be replaced while the course recycle bin is on and automated backups include
  activities, since the bin keeps nothing otherwise.
* Matching is by type and name, so two items of the same type and name in one course are matched
  in order.
* A very large import (dozens of items with big files) can run into the web server's own time
  limit, as Moodle's own import can. Import in smaller batches if that happens.

## Privacy

The plugin stores, for each import, the user who started it, the user the copy ran as (when not
them), the courses involved and the results. It implements Moodle's Privacy API, so this data is included in data exports and
deletion requests.

## Support

Please use the [GitHub issue tracker](https://github.com/germanbobadilla/moodle-local_templateupdate/issues)
to report bugs or request features.

## License

2026 German Bobadilla, MA

This program is free software: you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation, either version 3 of the
License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without
even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
[GNU General Public License](https://www.gnu.org/licenses/gpl-3.0.html) for more details.
