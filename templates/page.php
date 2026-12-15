<?php

declare(strict_types=1);

/**
 * @var \ColorChecker\Web\PageModel $page
 * @var \Closure(string): string $e
 */

use ColorChecker\Matching\Candidate;
use ColorChecker\Matching\MatchResult;
use ColorChecker\Web\Format;

$report = $page->report;
// The file's modified time in the URL, so browsers and Cloudflare fetch a changed asset at once.
$asset = static function (string $path) use ($e): string {
    $mtime = @filemtime(__DIR__ . '/../public/' . $path);

    return $e($path . ($mtime === false ? '' : '?v=' . $mtime));
};
$swatch = static fn (string $hex): string => '<span class="swatch" style="background:' . htmlspecialchars($hex, ENT_QUOTES) . '" aria-hidden="true"></span>';
$spoolText = static function (Candidate $c) use ($e): string {
    $parts = array_filter([$c->spool->vendor, $c->spool->material]);

    return $e($c->spool->name) . ($parts === [] ? '' : ' <span class="muted">(' . $e(implode(', ', $parts)) . ')</span>');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title>Color Checker</title>
<link rel="stylesheet" href="<?= $asset('assets/style.css') ?>">
<script src="<?= $asset('assets/dropzone.js') ?>" defer></script>
</head>
<body>
<main>
<h1>Color Checker</h1>
<p class="lead">Check, before you print, whether your filament has the colors the model needs.</p>

<?php foreach ($page->pageErrors as $message) : ?>
<div class="alert alert-error" role="alert"><?= $e($message) ?></div>
<?php endforeach; ?>

<div class="layout">
<div class="layout-form">
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= $e($page->csrfToken) ?>">

<fieldset>
<legend>1. Colors the model needs</legend>
<p>
<input type="radio" id="model_3mf" name="model_source" value="3mf"<?= $page->modelSource === '3mf' ? ' checked' : '' ?>>
<label for="model_3mf">Bambu Studio / OrcaSlicer 3MF file</label>
</p>
<div class="indent dropzone" data-dropzone>
<label for="model_file">3MF file: drop it here, or browse for it</label>
<input type="file" id="model_file" name="model_file" accept=".3mf">
<p class="dropzone-status" aria-live="polite"></p>
</div>
<p>
<input type="radio" id="model_paste_choice" name="model_source" value="paste"<?= $page->modelSource === 'paste' ? ' checked' : '' ?>>
<label for="model_paste_choice">Pasted color list (for STL models)</label>
</p>
<p class="indent">
<label for="model_paste">One color per line: hex code, then optional material, grams and name</label>
<textarea id="model_paste" name="model_paste" rows="5" placeholder="#FF0000 PLA 120g Fire red&#10;00AA00 PETG Green"><?= $e($page->pastedColors) ?></textarea>
</p>
<p class="hint">Files up to about <?= $e((string) $page->maxUploadMb) ?> MB are expected. <?= $e($page->uploadLimits) ?></p>
</fieldset>

<fieldset>
<legend>2. Your filament inventory</legend>
<?php if ($page->spoolmanConfigured) : ?>
<p>
<input type="radio" id="inv_spoolman" name="inventory_source" value="spoolman"<?= $page->inventorySource === 'spoolman' ? ' checked' : '' ?>>
<label for="inv_spoolman">Spoolman (read from the server)</label>
</p>
<?php endif; ?>
<p>
<input type="radio" id="inv_file" name="inventory_source" value="file"<?= $page->inventorySource === 'file' ? ' checked' : '' ?>>
<label for="inv_file">Upload a file</label>
</p>
<p class="indent">
<label for="inventory_file">Bambu Studio spools.json or Spoolman export</label>
<input type="file" id="inventory_file" name="inventory_file" accept=".json">
</p>
<?php if (!$page->spoolmanConfigured) : ?>
<p class="hint">Spoolman is not set up. To use it, set <code>spoolman_url</code> in <code>config/local.php</code>.</p>
<?php endif; ?>
</fieldset>

<p class="settings">
Settings (change them in <code>config/local.php</code>):
have = delta E up to <?= $e(Format::deltaE($page->haveMaxDeltaE)) ?>,
close = delta E up to <?= $e(Format::deltaE($page->closeMaxDeltaE)) ?>.
</p>
<p><button type="submit">Check my colors</button></p>
</form>
</div>

<section class="layout-results" aria-labelledby="results-heading">
<h2 id="results-heading">Results</h2>
<?php if ($report === null) : ?>
<p class="placeholder">Choose the model and your inventory, then press <strong>Check my colors</strong>. The results show here.</p>
<?php else : ?>

<?php foreach ($report->errors as $message) : ?>
<div class="alert alert-error" role="alert"><?= $e($message) ?></div>
<?php endforeach; ?>

<?php if ($report->results !== []) : ?>
<p class="summary"><strong><?= $e($report->summary()) ?></strong></p>

<?php if ($report->warnings !== [] || $report->info !== []) : ?>
<ul class="notes">
<?php foreach ($report->warnings as $message) : ?>
<li class="alert alert-warning"><?= $e($message) ?></li>
<?php endforeach; ?>
<?php foreach ($report->info as $message) : ?>
<li class="alert alert-info"><?= $e($message) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<table class="results">
<caption class="sr-only">Needed colors and the best matching spool for each</caption>
<thead>
<tr>
<th scope="col">Needed color</th>
<th scope="col">Slot</th>
<th scope="col">Material</th>
<th scope="col">Grams needed</th>
<th scope="col">Status</th>
<th scope="col">Best spool</th>
<th scope="col">Grams left</th>
</tr>
</thead>
<tbody>
<?php foreach ($report->results as $result) : /** @var MatchResult $result */ ?>
<?php $best = $result->best; ?>
<tr>
<td data-label="Needed color"><?= $swatch($result->need->hex) ?> <code><?= $e($result->need->hex) ?></code><?= $result->need->name !== null ? '<br><span class="muted">' . $e($result->need->name) . '</span>' : '' ?></td>
<td data-label="Slot"><?= $result->need->slot === null ? '-' : $e((string) $result->need->slot) ?></td>
<td data-label="Material"><?= $e($result->need->material ?? 'any') ?></td>
<td data-label="Grams needed"><?= $e(Format::grams($result->need->grams)) ?></td>
<td data-label="Status"><span class="badge badge-<?= $e($result->status->value) ?>"><?= $e(ucfirst($result->status->value)) ?></span></td>
<td data-label="Best spool">
<?php if ($best === null) : ?>
<span class="muted">No spool</span>
<?php else : ?>
<?= $swatch($best->spool->hexes[0]) ?> <?= $spoolText($best) ?>
<br><span class="muted">delta E <?= $e(Format::deltaE($best->deltaE)) ?><?= $best->spool->colorFromName ? ', color guessed from its name' : '' ?></span>
<?php endif; ?>
<?php foreach ($result->notes as $note) : ?>
<br><span class="note"><?= $e($note) ?></span>
<?php endforeach; ?>
<?php if ($result->others !== []) : ?>
<details>
<summary>Other spools</summary>
<ul>
<?php foreach ($result->others as $other) : ?>
<li><?= $swatch($other->spool->hexes[0]) ?> <?= $spoolText($other) ?> <span class="muted">delta E <?= $e(Format::deltaE($other->deltaE)) ?></span></li>
<?php endforeach; ?>
</ul>
</details>
<?php endif; ?>
</td>
<td data-label="Grams left"><?= $e(Format::gramsOutcome($result->grams)) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
<?php endif; ?>
</section>
</div>
</main>
<footer>
<p>Color Checker <?= $e($page->version) ?></p>
</footer>
</body>
</html>
