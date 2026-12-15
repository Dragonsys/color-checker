# Changelog

All notable changes to this project are recorded here. Versions follow [Semantic Versioning 2.0.0](https://semver.org/).

## [Unreleased] - 0.1.0-dev

### Added
- CI: GitHub Actions checks PHP syntax (8.4, 8.5, 8.6), JSON syntax, PHPStan and the test suite on every push to main and dev and on every pull request (#1).
- Color Checker web page: reads the colors a model needs from a Bambu Studio / OrcaSlicer 3MF (sliced or unsliced, including painted faces) or from a pasted list, reads the inventory from Spoolman, a Spoolman JSON export or a Bambu Studio `spools.json`, and sorts each color into have, close or missing with a CIEDE2000 color distance and a grams check (#2).
- On wide screens the page has two columns: the form on the left and the results on the right (#9).
- The 3MF file can be dragged and dropped onto the form, or browsed for as before (#7).
- A small ZIP reader (ZIP64 included) so large 3MF files can be read without the zip extension or loading them into memory (#2).
