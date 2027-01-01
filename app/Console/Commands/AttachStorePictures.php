<?php

namespace App\Console\Commands;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\Store;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\File as PictureFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Gives stores and their items the pictures in a folder, one sub-folder per store
 * slug: "hola-tacos/logo.jpg", "hola-tacos/cover.jpg", "hola-tacos/Beef Burrito.jpg".
 *
 * Unlike waddy:attach-images, a file only ever reaches the store it was filed under,
 * and a picture that is already there is never replaced, so it is safe to run again.
 */
class AttachStorePictures extends Command
{
    protected $signature = 'waddy:store-pictures
                            {folder : Folder holding one sub-folder per store slug}
                            {--dry-run : Report the matches without saving anything}';

    protected $description = 'Add pictures to stores and items that have none, one folder per store';

    private const SUPPORTED = ['jpg', 'jpeg', 'png', 'webp'];

    public function handle(): int
    {
        $folder = $this->argument('folder');
        if (!File::isDirectory($folder)) {
            $this->error("Folder not found: {$folder}");

            return self::FAILURE;
        }

        $failed = false;
        foreach (File::directories($folder) as $directory) {
            $slug = basename($directory);
            $stores = Store::withoutGlobalScopes()->where('slug', $slug)->get();
            if ($stores->count() !== 1) {
                $this->error("{$slug}: {$stores->count()} stores have this slug, skipped.");
                $failed = true;
                continue;
            }
            $failed = !$this->store($stores->first(), $directory) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function store(Store $store, string $directory): bool
    {
        $items = Item::withoutGlobalScopes()->where('store_id', $store->id)->get()
            ->groupBy(fn (Item $item) => $this->key($item->getRawOriginal('name')));
        $added = $kept = 0;
        $unmatched = $failed = [];

        foreach (File::files($directory) as $file) {
            if (!in_array(strtolower($file->getExtension()), self::SUPPORTED, true)) {
                continue;
            }
            $name = $file->getFilenameWithoutExtension();
            [$records, $field, $dir] = match ($name) {
                'logo' => [[$store], 'logo', 'store/'],
                'cover' => [[$store], 'cover_photo', 'store/cover/'],
                default => [$items->get($this->key($name), []), 'image', 'product/'],
            };
            if (!count($records)) {
                $unmatched[] = $file->getFilename();
            }
            foreach ($records as $record) {
                if (!in_array($record->getRawOriginal($field), [null, '', 'def.png'], true)) {
                    $kept++;
                } elseif ($this->option('dry-run') || $this->attach($record, $field, $dir, $file->getPathname(), strtolower($file->getExtension()))) {
                    $added++;
                } else {
                    $failed[] = $file->getFilename();
                }
            }
        }

        $word = $this->option('dry-run') ? 'would be added' : 'added';
        $this->info("{$store->getRawOriginal('name')} (#{$store->id}): {$added} {$word}, {$kept} already had a picture.");
        if ($unmatched) {
            $this->warn('  No item with this name: ' . implode(', ', $unmatched));
        }
        if ($failed) {
            $this->error('  Could not be saved: ' . implode(', ', $failed));
        }

        return !$failed;
    }

    private function attach(Model $record, string $field, string $dir, string $path, string $extension): bool
    {
        $name = Helpers::upload($dir, $extension, new PictureFile($path));
        // upload() hides its own errors, so look for the file before pointing at it.
        if (!Storage::disk(Helpers::getDisk())->exists($dir . $name)) {
            return false;
        }
        $record->$field = $name;

        return $record->save();
    }

    /** Case, spacing and punctuation do not count: a file name cannot hold "/". */
    private function key(string $name): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name)));
    }
}
