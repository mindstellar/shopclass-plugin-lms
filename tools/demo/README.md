# Demo data: Fernhill Academy

A made-up school for a shop site: 12 courses in 6 topics, 6 teachers, 10 students, orders, reviews and a Campus home page. The plugin never loads these files.

## Build it

```bash
php tools/demo/fetch-photos.php                 # once, on a machine with network; needs a Pexels key
php tools/seed-demo.php --yes --password=<pw>   # on the site
```

- Without `--password` a random one is made and printed.
- Without photos the demo still builds; courses, teachers and the hero have no picture.
- `--photos=<dir>` reads photos from another folder. `--core=<path>` names the Shopclass folder when the plugin is not under `oc-content/plugins/`. `--url=<address>` gives the site address when the site has none fixed.
- The home page sections and the Campus settings are written only when Campus is the active theme; `--home` writes them anyway.
- Practice files need the Digital Goods plugin. Reviews need comments and star ratings switched on.
- Buying a course and the orders page need billing switched on (**Settings → Billing**); the seed says so when it is off.
- Run it again at any time: it removes its own rows first, then builds the same demo.

The site must be in shop mode with the LMS plugin on. The script refuses anywhere else, and through a web server.

## Remove it

```bash
php tools/seed-demo.php --clear --yes
```

This deletes the courses, students, orders, reviews, practice files, topics and home sections the seed made, deletes the photos under `oc-content/uploads/lms-demo/`, shows the home sections it hid and puts back the settings it changed, the site title among them. A topic that now holds other products stays. Nothing the seed did not make is touched: it keeps a list of its rows in the key-value group `lms_demo`.

## Files

| File | What |
|---|---|
| `school.php` | school name, topics, teachers, hero and notice text |
| `courses/*.php` | one course each: price, teacher, sections, lessons, quizzes, practice files |
| `students.php` | the students, what each is enrolled in and how far they are, and the reviews |
| `videos.php` | the only videos used: Blender Foundation open films, with licence and source |
| `photos.json` | the Pexels photo behind each file name |
| `CREDITS.md` | photo and video credits, written by `fetch-photos.php` |
| `photos/` | the downloaded photos; not in the repository |
