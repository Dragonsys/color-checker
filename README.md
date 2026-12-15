# Color Checker

Checks the filament colors a 3D model needs against my spool inventory, before I print. Each color is sorted into **have**, **close** or **missing**, and the app checks that enough grams are left.

## What it does

1. You tell it which colors the model needs: upload a Bambu Studio or OrcaSlicer 3MF, or paste a list of colors (for STL models).
2. You tell it which spools you own: Spoolman, or an uploaded file.
3. It compares every needed color with every spool and shows a table:
   - the needed color, slot, material and grams;
   - a status badge (have, close or missing);
   - the best spool and how far its color is from the needed one (delta E);
   - the grams left on the matching spools, and whether that is enough.

At the top it prints a summary such as "3 have, 1 close, 1 missing — 2 short on grams".

## Requirements

- PHP 8.4 or newer (tested on 8.4, 8.5 and 8.6).
- Only the standard extensions: core, json, zlib, mbstring, xml/simplexml. The curl extension is optional: without it the app uses PHP streams to talk to Spoolman.
- No Composer packages and no framework. The app reads ZIP files with its own small reader, so the `zip` extension is not needed.

## Install on a web server

1. Copy the whole folder to the server.
2. Make the folder itself the document root (this is how Synology Web Station works: PHP only sees the project folder).
3. The `.htaccess` in the root sends every request to `public/`. `config/`, `src/`, `templates/` and `tests/` also have an `.htaccess` that denies direct access. On a server that can use a different document root, point it at `public/` instead.
4. Copy `config/local.php.example` to `config/local.php` and edit it.

### Settings (`config/local.php`)

| Key | Default | Meaning |
| --- | --- | --- |
| `spoolman_url` | `''` | Address of your Spoolman server, such as `http://192.168.1.20:7912`. Empty means not set up. |
| `spoolman_timeout` | `5` | Seconds to wait for Spoolman. |
| `have_max_delta_e` | `3.0` | A spool is "have" up to this color distance. |
| `close_max_delta_e` | `12.0` | A spool is "close" up to this distance. |
| `max_upload_mb` | `300` | The largest file you expect. Shown on the page only. |

## Inventory sources

- **Spoolman.** Set `spoolman_url`. The app reads `GET /api/v1/spool`. Archived spools are skipped. If Spoolman cannot be reached, the page says so and you can upload a file instead. A Spoolman JSON export can also be uploaded.
- **Bambu Studio `spools.json`.** Upload the file from Bambu Studio's filament library. Only spools with status "active" are used. The remaining grams come from `net_weight`, or from `initial_weight` times `remain_percent` when `net_weight` is 0.
- **3dfilamentprofiles.com CSV export.** Upload the CSV. I do not know the exact header of that export, so the app finds the columns by name (case, spaces, underscores and punctuation are ignored): hex (`color_hex`, `hex`, `hex code`, `rgb`), color name, material or type, brand or vendor, name, remaining weight, used weight, net or initial weight, quantity. It also copes with a BOM, comma, semicolon or tab delimiters, quoted fields, and values like `1000 g`, `1,000` and `0.75 kg`. If only used and net weight are given, remaining = net minus used. A quantity above 1 makes that many full spools. A row with only a color name gets a guessed color (marked on the page). Rows without any color are skipped and counted. The page shows which columns it read.

The file type is detected from its content, so you do not choose it.

## Pasted color list

One color per line:

```
# a comment
// another comment
#FF0000 PLA 120g Fire red
00AA00, PETG, 50 g, Green
#0F0    PLA Silk 10g
```

- Hex codes: `#RGB`, `#RRGGBB` or `#RRGGBBAA`, with or without the `#`. The alpha part is dropped.
- Material (optional): PLA, PLA+, PETG, ABS, ASA, TPU, PC, PA, PVA, HIPS, with suffixes such as `-CF`, `-GF`, Silk, Matte, Basic, HF.
- Grams (optional): `120g`, `120 g` or `120.5g`.
- The rest of the line is the name.
- Words can be separated by spaces, tabs, commas or semicolons. Bad lines are reported with their line number; the other lines still count.

## 3MF files

- A **sliced** project (or a `.gcode.3mf`) lists the filaments it uses, with grams. The app uses exactly that and adds up the grams over all plates.
- An **unsliced** project has no grams. The app works out the used slots from the object and part settings, plus any painted faces (multi-color painting), and shows the colors and materials of those slots. Slice the plate and save the project, or use the `.gcode.3mf`, to get grams.
- If it cannot tell which slots are used, it lists every slot and warns you.
- Big files are fine: the app only reads the `Metadata/` entries and scans the model files in small pieces, never loading a whole archive.
- A 3MF without Bambu Studio or OrcaSlicer filament data cannot be read; paste the colors instead.

## How a color is judged

Colors are compared with the CIEDE2000 formula (delta E). About 1 is barely visible, about 3 is a small difference, above 12 is clearly another color.

- **Have:** a spool within `have_max_delta_e` whose material fits.
- **Close:** the nearest spool within `close_max_delta_e` (any material), or a spool within the have limit with a different material (the page says "Different material").
- **Missing:** nothing within the close limit. The nearest spool is still shown.

A material fits when either side is unknown or both have the same base material. "PLA", "PLA+", "PLA Basic", "PLA Matte" and "PLA Silk" are the same base; "PLA-CF" is not "PLA", and "PETG-GF" is not "PETG".

### Grams

For a have color, the grams of all spools in the have group are added up. For a close color, only the nearest spool counts. Needs are handled in slot order, and a spool's grams are reduced by what earlier needs already took from it (spools with the least left are used first). The result is "enough", "short by X g" or "unknown". It is unknown when the model has no grams (unsliced project, or a pasted line without grams), or when the weights of the matching spools are not known and the known ones do not cover the need.

## Upload size limits

The limits come from PHP, not from this app: `upload_max_filesize` and `post_max_size` in `php.ini` (on Synology Web Station, in the PHP profile). Both must be larger than your biggest 3MF; 3MF files with pictures and many objects can reach 200 MB. The page shows the limits of your server, and a file that is too big gets a clear message. If a request is bigger than `post_max_size`, PHP drops it completely; the app detects this and says so.

## Running the tests

```
php tests/run.php
```

Syntax check:

```
git ls-files -z '*.php' '*.php.example' | xargs -0 -n1 php -l
```

Static analysis: `phpstan analyse` (level 6, see `phpstan.neon.dist`).

The test for a real project file is skipped when the file is not there.
