# Contributing to Color Checker

Thanks for helping out. Bug reports and feature ideas are just as welcome as code. This page covers how to write an issue I can act on quickly, and the [pull request](#pull-requests) notes at the end are for code changes. On GitHub, the "Bug report" and "Feature request" forms ask for the same details, so you can simply follow them.

## Before you open an issue

- **Search first.** Look through the [open and closed issues](https://github.com/Dragonsys/color-checker/issues?q=is%3Aissue) for the same bug or idea. If it is already there, add what you know as a comment (or a thumbs-up) instead of opening a new one.
- **Try the latest release.** Check the [releases page](https://github.com/Dragonsys/color-checker/releases), because the problem may already be fixed.
- **Skim the README.** It explains how colors are judged (have, close, missing), how the grams check works and what the settings do. Something that looks like a bug may turn out to be a setting such as `have_max_delta_e`.
- **Keep it to one topic.** Two bugs, or a bug and an idea, belong in two issues, so each can be fixed and closed on its own.
- **Never report a security problem in public.** See [Security problems](#security-problems) below.

## A good bug report

Start with a title that says what goes wrong in a few words. "Unsliced 3MF with painted faces lists every slot" helps, while "3MF doesn't work" doesn't.

Then tell me:

1. **Your app version.** It is printed in the footer of the page ("Color Checker 0.3.1") and comes from `src/Version.php`. A version ending in `-dev` is a development copy.
2. **Your server.** The PHP version and web server (Apache, nginx, Synology Web Station, PHP's built-in server), and whether the `curl` extension is installed.
3. **What you fed it.** For a 3MF, say whether it came from Bambu Studio or OrcaSlicer, which version, and whether the project was sliced (or a `.gcode.3mf`). For a pasted list, include the lines you pasted and the lines the app complained about.
4. **Your inventory.** Spoolman (and its version), a Spoolman JSON export, or a Bambu Studio `spools.json`.
5. **What you did,** step by step.
6. **What you expected, and what happened instead.** Copy the exact message from the page, plus any lines from the PHP error log around that time.
7. **A sample file, if you can share one.** A small 3MF (or a few-line spools.json or color list) that shows the problem is the best thing you can attach. Remove anything private first. If GitHub won't take the `.3mf` as it is, put it in a `.zip`. If it's too big, say so and I'll tell you what to look up in it instead.

### Color problems

When a color is read or matched wrongly, give me numbers rather than a photo:

- the hex the app read (shown in the table) and the hex you expected;
- the spool's name, material and brand, and the hex your inventory has for it;
- the delta E and status (have, close or missing) the app showed, and the status you expected.

### Keep private things out

Please don't paste a Spoolman address that can be reached from the internet. "A Spoolman on my home network" says enough. Never post API keys, passwords or tokens, and don't share your whole `config/local.php`; if one setting matters, quote just that line. Before you attach screenshots, spools.json files or 3MF files, check them for names, paths or other personal data.

## A good feature request

The more of these questions your request answers, the sooner I can plan it:

1. **The problem first.** What is awkward or missing today, and who would it help? Start from the situation ("I print multi-color models and want to see which of my spools could be swapped in") rather than only the solution.
2. **An example with real inputs.** Show the 3MF or pasted list, the inventory, and what you'd like to see on the page. A mock-up or a few lines of expected output is plenty.
3. **What you do today.** Your workaround, if you have one, and why it falls short.
4. **Limits.** The app works without JavaScript for the basics, has no Composer packages and no framework, and needs PHP 8.4 or newer. If your idea needs something different, say what and why.
5. **Must-have and nice-to-have.** Which parts matter most, so a first version can ship sooner.

One idea per issue, please.

## Security problems

If you find a vulnerability, please don't open a public issue. Report it privately through GitHub's private vulnerability reporting: open the repository's **Security** tab and choose **Report a vulnerability**, or go straight to <https://github.com/Dragonsys/color-checker/security/advisories/new>. Tell me what you found, how to reproduce it and what an attacker could do with it.

## Pull requests

I'm happy to review code. Please open an issue first, or comment on an existing one, so we agree on the change before you write it.

- **Branch from `dev`**, not `main`. Name the branch `feature/`, `fix/`, `docs/` or `chore/` plus a short description. Pull requests go back into `dev`, and only releases go to `main`.
- **One change per pull request.**
- **Run the tests** with `php tests/run.php` and keep them passing. A new behavior or a fixed bug should come with a test.
- **CI must be green.** That means the PHP and JSON syntax checks and the tests on 8.4, 8.5 and 8.6, PHPStan at level 6, and the SonarQube Cloud scan. The README's "Running the tests" section shows how to run each one locally.
- **Link the issue** in the description with "Closes #n".
- **Versions follow [Semantic Versioning 2.0.0](https://semver.org/).** Add a line to [CHANGELOG.md](CHANGELOG.md) under "Unreleased", with the issue number as the existing entries do. I set the version number when I merge.
- **Stay within the project's limits:** no Composer packages, no framework, and only standard PHP extensions.
