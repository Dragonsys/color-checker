# Contributing to Color Checker

Thank you for helping. Bug reports and feature ideas are just as welcome as code. This page explains how to write an issue I can act on quickly; for code changes, see [Pull requests](#pull-requests) at the end. On GitHub, the "Bug report" and "Feature request" forms ask for these details, so you can follow them as you fill them in.

## Before you open an issue

- **Search first.** Look through the [open and closed issues](https://github.com/Dragonsys/color-checker/issues?q=is%3Aissue) for the same bug or idea. If you find it, add what you know as a comment (or a thumbs-up reaction) instead of opening a new one.
- **Use the latest release.** Check the [releases page](https://github.com/Dragonsys/color-checker/releases); the problem may already be fixed.
- **Read the README.** It explains how colors are judged (have, close, missing), how the grams check works and what the settings do. Something that looks like a bug may be a setting such as `have_max_delta_e`.
- **One topic per issue.** Two bugs, or a bug and an idea, belong in two issues, so each can be fixed and closed on its own.
- **Security problems are never public.** See [Security problems](#security-problems) below.

## A good bug report

**Title:** what goes wrong, in a few words. "Unsliced 3MF with painted faces lists every slot" helps; "3MF doesn't work" doesn't.

**In the report:**

1. **App version.** It is printed in the footer of the page ("Color Checker 0.3.0"). It comes from `src/Version.php`. A version ending in `-dev` is a development copy.
2. **Your server.** PHP version and web server (Apache, nginx, Synology Web Station, PHP's built-in server), and whether the `curl` extension is installed.
3. **Which input you used.**
   - A 3MF: from Bambu Studio or OrcaSlicer, which version, and whether the project was sliced (or a `.gcode.3mf`) or not.
   - Or a pasted list: the lines you pasted, and the lines the app complained about.
4. **Which inventory you used.** Spoolman (and its version), a Spoolman JSON export, or a Bambu Studio `spools.json`.
5. **What you did,** step by step.
6. **What you expected,** and **what happened instead.** Copy the exact message from the page, and any lines from the PHP error log around that time.
7. **A sample file, if you can share one.** A small 3MF (or a few-line spools.json or list) that shows the problem is the best thing you can attach. Remove anything private first. If GitHub will not take the `.3mf` as it is, put it in a `.zip`; if it is too big, say so and I will tell you what to look up in it instead.

### Color problems

When a color is read or matched wrongly, give me the numbers, not a photo:

- the hex the app read (shown in the table) and the hex you expected;
- the spool's name, material and brand, and the hex your inventory has for it;
- the delta E and status (have, close or missing) the app showed, and the status you expected.

### Keep private things out

- Do not paste a Spoolman address that can be reached from the internet. "A Spoolman on my home network" is enough.
- Never post API keys, passwords or tokens.
- Do not share `config/local.php` whole. If a setting matters, quote only that line.
- Check screenshots, spools.json files and 3MF files for names, paths or other personal data before you attach them.

## A good feature request

The more of these questions your request answers, the sooner I can plan it:

1. **The problem first.** What is awkward or missing today, and who it helps. Start from the situation ("I print multi-color models and want to see which of my spools could be swapped in"), not only the solution.
2. **An example with real inputs.** The 3MF or pasted list, the inventory, and what you would like to see on the page. A mock-up or a few lines of expected output is plenty.
3. **What you do today.** Your workaround, if any, and why it is not enough.
4. **Limits.** The app works without JavaScript for the basics, has no Composer packages and no framework, and needs PHP 8.4 or newer. If your idea needs something different, say so and why.
5. **Must-have and nice-to-have.** Which parts matter most, so a first version can ship sooner.

One idea per issue, please.

## Security problems

If you find a vulnerability, do **not** open a public issue. Report it privately through GitHub's private vulnerability reporting: open the repository's **Security** tab, choose **Report a vulnerability**, or go straight to <https://github.com/Dragonsys/color-checker/security/advisories/new>. Include what you found, how to reproduce it and what an attacker could do with it.

## Pull requests

I am happy to review code. Please open an issue first (or comment on an existing one) so we agree on the change before you write it.

- **Branch from `dev`**, not `main`. Name the branch `feature/`, `fix/`, `docs/` or `chore/` plus a short description. Pull requests go back into `dev`; only releases go to `main`.
- **One change per pull request.**
- **Run the tests** with `php tests/run.php` and keep them passing. Add a test for new behavior or a fixed bug.
- **CI must be green:** the PHP syntax check on 8.4, 8.5 and 8.6, PHPStan at level 6, the tests and the SonarQube Cloud scan. The README's "Running the tests" section shows how to run each locally.
- **Link the issue** in the description with "Closes #n".
- **Versions follow [Semantic Versioning 2.0.0](https://semver.org/).** Add a line to [CHANGELOG.md](CHANGELOG.md) under "Unreleased" (with the issue number, as the existing entries do). I set the version number when I merge.
- Keep to the project's limits: no Composer packages, no framework, only standard PHP extensions.
