<?php

declare(strict_types=1);

namespace ColorChecker\Web;

use ColorChecker\Config;
use ColorChecker\InputException;
use ColorChecker\Inventory\InventoryDetector;
use ColorChecker\Inventory\InventoryResult;
use ColorChecker\Inventory\SpoolmanSource;
use ColorChecker\Matching\Matcher;
use ColorChecker\Model\ColorListParser;
use ColorChecker\Model\NeedsResult;
use ColorChecker\Model\ThreeMfReader;

/**
 * Runs one check from the submitted form: reads the needed colors and the inventory, then matches them.
 */
final class CheckService
{
    private const int MAX_INVENTORY_FILE_BYTES = 33554432;

    public function __construct(
        private readonly Config $config,
        private readonly SpoolmanSource $spoolman,
        private readonly Upload $upload,
    ) {
    }

    /**
     * @param array<mixed> $post
     * @param array<mixed> $files
     */
    public function run(array $post, array $files): CheckReport
    {
        $errors = [];
        $model = null;
        $inventory = null;
        try {
            $model = $this->readModel($post, $files);
        } catch (InputException $e) {
            $errors[] = $e->getMessage();
        }
        try {
            $inventory = $this->readInventory($post, $files);
        } catch (InputException $e) {
            $errors[] = $e->getMessage();
        }
        if ($model === null || $inventory === null) {
            return new CheckReport([], $model->warnings ?? [], $inventory->info ?? [], $errors);
        }
        $warnings = array_merge($model->warnings, $inventory->warnings);
        if ($inventory->spools === []) {
            return new CheckReport([], $warnings, $inventory->info, ['No spools were found in the inventory.']);
        }
        $matcher = new Matcher($this->config->haveMaxDeltaE(), $this->config->closeMaxDeltaE());

        return new CheckReport($matcher->match($model->needs, $inventory->spools), $warnings, $inventory->info);
    }

    /**
     * @param array<mixed> $post
     * @param array<mixed> $files
     */
    private function readModel(array $post, array $files): NeedsResult
    {
        if (($post['model_source'] ?? '3mf') === 'paste') {
            $text = $post['model_paste'] ?? '';
            $result = (new ColorListParser())->parse(is_string($text) ? $text : '');
            if ($result->needs === []) {
                throw new InputException(trim('No colors found in the pasted list. ' . implode(' ', $result->warnings)));
            }

            return $result;
        }
        $path = $this->upload->path($files, 'model_file', '3MF file');
        if ($path === null) {
            throw new InputException('Choose a 3MF file, or paste the colors instead.');
        }

        return (new ThreeMfReader())->read($path);
    }

    /**
     * @param array<mixed> $post
     * @param array<mixed> $files
     */
    private function readInventory(array $post, array $files): InventoryResult
    {
        if (($post['inventory_source'] ?? '') === 'spoolman') {
            return $this->readSpoolman();
        }
        $path = $this->upload->path($files, 'inventory_file', 'Inventory file');
        if ($path === null) {
            throw new InputException('Choose an inventory file (Bambu Studio spools.json, Spoolman export or CSV).');
        }
        $size = filesize($path);
        $contents = $size !== false && $size <= self::MAX_INVENTORY_FILE_BYTES ? file_get_contents($path) : false;
        if ($contents === false) {
            throw new InputException('Inventory file: the file is too large or cannot be read.');
        }

        return InventoryDetector::fromContents($contents);
    }

    private function readSpoolman(): InventoryResult
    {
        $url = $this->config->spoolmanUrl();
        if ($url === '') {
            throw new InputException('Spoolman is not set up. Upload an inventory file instead.');
        }
        try {
            return $this->spoolman->load($url, $this->config->spoolmanTimeout());
        } catch (InputException $e) {
            throw new InputException($e->getMessage() . ' You can upload an inventory file instead.');
        }
    }
}
