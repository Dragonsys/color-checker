# Changelog

Every notable change to this project is recorded here. Versions follow [Semantic Versioning 2.0.0](https://semver.org/).

## [Unreleased] - 0.3.2-dev

## [0.3.1] - 2026-12-22

### Changed
- Tidied the wording of the README, CONTRIBUTING.md, the issue forms and the text on the page itself so it reads more plainly. On the page, the grams column now says "Unclear if it is enough" and "No spool to check", and the skipped-spool warnings read correctly for a single spool (#35).

### Removed
- The "Report a security problem" link on the new-issue page, which repeated GitHub's own "Report a security vulnerability" entry (#33).

## [0.3.0] - 2026-12-21

### Added
- CONTRIBUTING.md, covering how to report a bug, ask for a feature, report a security problem privately and send a pull request (#25).
- Issue forms for bug reports and feature requests, plus a link to private security reporting when opening an issue (#27).

## [0.2.0] - 2026-12-15

### Added
- CI: a SonarQube Cloud scan on every push to main and dev and on every pull request (#19).

### Changed
- The test that reads a real Bambu Studio or OrcaSlicer project now takes its file from the `COLOR_CHECKER_SAMPLE_3MF` environment variable, and is skipped when that is not set (#17).

### Removed
- Unused code left over from the CSV import that guessed a spool color from its name (#15).

## [0.1.0] - 2026-12-15

### Added
- CI: GitHub Actions checks PHP syntax (8.4, 8.5, 8.6), JSON syntax, PHPStan and the test suite on every push to main and dev and on every pull request (#1).
- The Color Checker web page. It reads the colors a model needs from a Bambu Studio or OrcaSlicer 3MF (sliced or unsliced, painted faces included) or from a pasted list. It reads the inventory from Spoolman, a Spoolman JSON export or a Bambu Studio `spools.json`, then sorts each color into have, close or missing using a CIEDE2000 color distance, and checks the grams (#2).
- On screens 75rem (1200 px) wide or more, the page has two columns, with the form on the left and the results on the right (#9).
- The 3MF file can be dragged onto a drop zone in the form (one `.3mf` file) or browsed for as before. Without JavaScript the plain file field still works (#7).
- The form carries a CSRF token, and the page sends a strict Content-Security-Policy that allows only its own script and styles (#2, #7).
- A small ZIP reader (ZIP64 included), so large 3MF files can be read without the zip extension or loading them into memory (#2).
