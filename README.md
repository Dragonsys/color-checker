# Color Checker

Before I print a model, I want to know whether my spools have the colors it needs. Color Checker compares each color against my inventory and sorts it into **have**, **close** or **missing**, then checks that enough grams are left.

## What it does

You give it the colors the model needs, either as a Bambu Studio or OrcaSlicer 3MF (drag it onto the drop zone, or browse for it) or as a pasted list of colors, which suits STL models. You also point it at your spools, through Spoolman or an uploaded file.

It then compares every needed color with every spool and shows a table. Each row has the needed color with its slot, material and grams, a status badge (have, close or missing), the best spool and how far its color is from the needed one (delta E), and the grams left on the matching spools with a note on whether that is enough. Short notes such as "Different material" appear under the best spool, along with an "Other spools" fold-out that lists up to three more near spools.

At the top it prints a summary such as "3 have, 1 close, 1 missing — 2 short on grams".

On screens at least 75rem (1200 px) wide, the form is on the left and the results on the right. On narrower screens they are stacked, and on phones the results table becomes one card per color.

The drop zone takes one `.3mf` file and gives a short message for anything else. Without JavaScript the plain file field still works.

## Requirements

- PHP 8.4 or newer (tested on 8.4, 8.5 and 8.6).
- Only standard extensions: core, json, zlib, xml/simplexml and session. The curl extension is optional. Without it the app talks to Spoolman through PHP streams, which needs `allow_url_fopen` on.
- No Composer packages and no framework. The app reads ZIP files with its own small reader, so the `zip` extension is not needed.

## Install on a web server

1. Copy the whole folder to the server.
2. Make the folder itself the document root. This is how Synology Web Station works, since PHP only sees the project folder.
3. The `.htaccess` in the root sends every request to `public/`, and `config/`, `src/`, `templates/` and `tests/` each have an `.htaccess` that denies direct access. These files need Apache with `mod_rewrite` and `AllowOverride All`, which Synology Web Station's Apache profile has. If your server can use a different document root, as nginx can, point it at `public/` instead and keep the other folders unreachable.
4. Copy `config/local.php.example` to `config/local.php` and edit it.
5. The form uses a PHP session, so PHP's session save path must be writable.

The page sends a strict Content-Security-Policy that allows only its own script (`public/assets/dropzone.js`) and style sheet, plus the inline colors of the swatches, so a proxy or CDN that injects scripts will have them blocked. The form carries a CSRF token.

### Settings (`config/local.php`)

| Key | Default | Meaning |
| --- | --- | --- |
| `spoolman_url` | `''` | Address of your Spoolman server, such as `http://192.168.1.20:7912`. Empty means not set up. |
| `spoolman_timeout` | `5` | Seconds to wait for Spoolman (1 to 60). |
| `have_max_delta_e` | `3.0` | A spool is "have" up to this color distance. |
| `close_max_delta_e` | `12.0` | A spool is "close" up to this distance (never lower than `have_max_delta_e`). |
| `max_upload_mb` | `300` | The largest file you expect (at least 1). Shown on the page only. |

## Inventory sources

- **Spoolman.** Set `spoolman_url` and the app reads `GET /api/v1/spool`, skipping archived spools. If Spoolman cannot be reached, the page says so and you can upload a file instead. A Spoolman JSON export can be uploaded too.
- **Bambu Studio `spools.json`.** Upload the file from Bambu Studio's filament library. Spools with any status other than "active" are skipped, and a spool with no status counts as active. The remaining grams come from `net_weight`, or from `initial_weight` times `remain_percent` when `net_weight` is 0.

The app works out from the content whether a file is a spools.json or a Spoolman export, so you never have to say which.

Spools without a readable color are skipped, with a warning. A multi-color spool matches if any of its colors fits. An uploaded inventory file or a Spoolman answer can be at most 32 MB.

## Pasted color list

Put one color on each line:

```
# a comment
// another comment
#FF0000 PLA 120g Fire red
00AA00, PETG, 50 g, Green
#0F0    PLA Silk 10g
```

- Hex codes can be `#RGB`, `#RRGGBB` or `#RRGGBBAA`. The `#` is optional for six or eight digits, but a three-digit code without `#` must come first on the line. The alpha part is dropped.
- The material is optional: PLA, PLA+, PETG, ABS, ASA, TPU, PC, PA (also PA6, PA12…), PVA, HIPS, PP or PET, with suffixes such as `-CF` and `-GF`, or words such as CF, GF, Silk, Matte, Basic and HF.
- Grams are optional too: `120g`, `120 g` or `120.5g` (`gr` and `grams` work as well).
- Whatever is left on the line becomes the name.
- Separate the words with spaces, tabs, commas or semicolons. A bad line is reported with its line number, and the other lines still count.

## 3MF files

- A **sliced** project (or a `.gcode.3mf`) lists the filaments it uses, with grams. The app takes that as it is and adds up the grams over all plates.
- An **unsliced** project has no grams. The app works out which slots are used from the object and part settings plus any painted faces (multi-color painting), and shows the colors and materials of those slots. To get grams, slice the plate and save the project, or use the `.gcode.3mf`.
- When it cannot tell which slots are used, it lists every slot and warns you.
- Big files are fine. The app reads only the `Metadata/` entries and scans the model files in small pieces, so it never loads a whole archive.
- A 3MF without Bambu Studio or OrcaSlicer filament data cannot be read. Paste the colors instead.

## How a color is judged

Colors are compared with the CIEDE2000 formula (delta E). A difference of about 1 is barely visible, about 3 is small, and above 12 is clearly another color.

- **Have:** a spool within `have_max_delta_e` whose material fits.
- **Close:** the nearest spool within `close_max_delta_e` (any material), or a spool within the have limit with a different material, in which case the page says "Different material".
- **Missing:** nothing within the close limit. The nearest spool is still shown.

A material fits when either side is unknown or both have the same base material. "PLA", "PLA+", "PLA Basic", "PLA Matte" and "PLA Silk" share a base, but "PLA-CF" is not "PLA" and "PETG-GF" is not "PETG".

### Grams

For a have color, the grams of all spools in the have group are added up. For a close color, only the nearest spool counts. Needs are handled in slot order, and each spool's grams are reduced by whatever earlier needs already took from it, using the spools with the least left first. The result reads "Enough", "Short by X g" or "Unclear if it is enough". A missing color reads "No spool to check", because there is nothing to take grams from. The result is unclear when the model has no grams (an unsliced project, or a pasted line without grams), or when the weights of the matching spools are unknown and the known ones do not cover the need.

## Upload size limits

The limits come from PHP rather than from this app: `upload_max_filesize` and `post_max_size` in `php.ini` (on Synology Web Station, in the PHP profile). Both must be larger than your biggest 3MF, and files with pictures and many objects can reach 200 MB. The page shows your server's limits, and a file that is too big gets a clear message. If a request is bigger than `post_max_size`, PHP drops it completely; the app notices and says so.

## Running the tests

```
php tests/run.php
```

Syntax check:

```
git ls-files -z '*.php' '*.php.example' | xargs -0 -n1 php -l
```

Static analysis: `phpstan analyse` (level 6, see `phpstan.neon.dist`).

On every push to `main` and `dev` and every pull request, GitHub Actions (`.github/workflows/check.yml`) checks the PHP and JSON syntax and runs the tests on PHP 8.4, 8.5 and 8.6, and it runs PHPStan on 8.4. It also runs a [SonarQube Cloud](https://sonarcloud.io/project/overview?id=Dragonsys_color-checker) scan, with its settings in `sonar-project.properties`. The scan needs the `SONAR_TOKEN` repository secret and is skipped with a notice without it.

One test reads a real Bambu Studio or OrcaSlicer project. It runs only when `COLOR_CHECKER_SAMPLE_3MF` names such a file, for example:

```
COLOR_CHECKER_SAMPLE_3MF=/path/to/model.3mf php tests/run.php
```

## Contributing

To report a bug, ask for a feature or send a pull request, see [CONTRIBUTING.md](CONTRIBUTING.md).
