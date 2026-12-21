# Color Checker

Checks the filament colors a 3D model needs against my spool inventory, before I print. Each color is sorted into **have**, **close** or **missing**, and the app checks that enough grams are left.

## What it does

1. You tell it which colors the model needs: upload a Bambu Studio or OrcaSlicer 3MF (drag it onto the drop zone, or browse for it), or paste a list of colors (for STL models).
2. You tell it which spools you own: Spoolman, or an uploaded file.
3. It compares every needed color with every spool and shows a table:
   - the needed color, slot, material and grams;
   - a status badge (have, close or missing);
   - the best spool and how far its color is from the needed one (delta E);
   - the grams left on the matching spools, and whether that is enough;
   - short notes such as "Different material", and an "Other spools" fold-out with up to three more near spools.

At the top it prints a summary such as "3 have, 1 close, 1 missing — 2 short on grams".

On screens at least 75rem (1200 px) wide, the form is on the left and the results on the right. On narrower screens they are stacked, and on phones the results table becomes one card per color.

The drop zone takes one `.3mf` file; anything else gets a short message. Without JavaScript the plain file field still works.

## Requirements

- PHP 8.4 or newer (tested on 8.4, 8.5 and 8.6).
- Only standard extensions: core, json, zlib, xml/simplexml and session. The curl extension is optional: without it the app uses PHP streams to talk to Spoolman, which needs `allow_url_fopen` on.
- No Composer packages and no framework. The app reads ZIP files with its own small reader, so the `zip` extension is not needed.

## Install on a web server

1. Copy the whole folder to the server.
2. Make the folder itself the document root (this is how Synology Web Station works: PHP only sees the project folder).
3. The `.htaccess` in the root sends every request to `public/`. `config/`, `src/`, `templates/` and `tests/` also have an `.htaccess` that denies direct access. These files need Apache with `mod_rewrite` and `AllowOverride All` (Synology Web Station's Apache profile has both). On a server that can use a different document root, such as nginx, point it at `public/` instead and keep the other folders unreachable.
4. Copy `config/local.php.example` to `config/local.php` and edit it.
5. The form uses a PHP session, so PHP's session save path must be writable.

The page sends a strict Content-Security-Policy that allows only its own script (`public/assets/dropzone.js`) and styles, so a proxy or CDN that injects scripts will have them blocked. The form carries a CSRF token.

### Settings (`config/local.php`)

| Key | Default | Meaning |
| --- | --- | --- |
| `spoolman_url` | `''` | Address of your Spoolman server, such as `http://192.168.1.20:7912`. Empty means not set up. |
| `spoolman_timeout` | `5` | Seconds to wait for Spoolman (1 to 60). |
| `have_max_delta_e` | `3.0` | A spool is "have" up to this color distance. |
| `close_max_delta_e` | `12.0` | A spool is "close" up to this distance (never lower than `have_max_delta_e`). |
| `max_upload_mb` | `300` | The largest file you expect (at least 1). Shown on the page only. |

## Inventory sources

- **Spoolman.** Set `spoolman_url`. The app reads `GET /api/v1/spool`. Archived spools are skipped. If Spoolman cannot be reached, the page says so and you can upload a file instead. A Spoolman JSON export can also be uploaded.
- **Bambu Studio `spools.json`.** Upload the file from Bambu Studio's filament library. Spools whose status is anything other than "active" are skipped; a spool without a status counts as active. The remaining grams come from `net_weight`, or from `initial_weight` times `remain_percent` when `net_weight` is 0.

The file type (spools.json or Spoolman export) is detected from its content, so you do not choose it.

Spools without a readable color are skipped, with a warning. A multi-color spool matches if any of its colors fits. An uploaded inventory file or a Spoolman answer can be at most 32 MB.

## Pasted color list

One color per line:

```
# a comment
// another comment
#FF0000 PLA 120g Fire red
00AA00, PETG, 50 g, Green
#0F0    PLA Silk 10g
```

- Hex codes: `#RGB`, `#RRGGBB` or `#RRGGBBAA`. The `#` is optional for six or eight digits; a three-digit code without `#` must come first on the line. The alpha part is dropped.
- Material (optional): PLA, PLA+, PETG, ABS, ASA, TPU, PC, PA (also PA6, PA12…), PVA, HIPS, PP, PET, with suffixes such as `-CF` and `-GF`, or words such as CF, GF, Silk, Matte, Basic, HF.
- Grams (optional): `120g`, `120 g` or `120.5g` (`gr` and `grams` work too).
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

For a have color, the grams of all spools in the have group are added up. For a close color, only the nearest spool counts. Needs are handled in slot order, and a spool's grams are reduced by what earlier needs already took from it (spools with the least left are used first). The result is "enough", "short by X g" or "unknown if enough". A missing color shows "not applicable", because there is no spool to take grams from. It is unknown when the model has no grams (unsliced project, or a pasted line without grams), or when the weights of the matching spools are not known and the known ones do not cover the need.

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

GitHub Actions (`.github/workflows/check.yml`) runs the syntax check, PHPStan and the tests on PHP 8.4, 8.5 and 8.6 for every push to `main` and `dev` and every pull request, plus a [SonarQube Cloud](https://sonarcloud.io/project/overview?id=Dragonsys_color-checker) scan (settings in `sonar-project.properties`). The scan needs the `SONAR_TOKEN` repository secret and is skipped with a notice without it.

One test reads a real Bambu Studio or OrcaSlicer project. It runs only when `COLOR_CHECKER_SAMPLE_3MF` names such a file, for example:

```
COLOR_CHECKER_SAMPLE_3MF=/path/to/model.3mf php tests/run.php
```

## Contributing

To report a bug, ask for a feature or send a pull request, see [CONTRIBUTING.md](CONTRIBUTING.md).
