<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PerformanceGallery;

/** The audit's gallery: `small` or `large` (see Tests\Support\PerformanceGallery). */
function performanceGallery(string $size): PerformanceGallery
{
    Storage::fake('gallery');

    return PerformanceGallery::ofSize($size);
}

/**
 * Adds one measurement to the audit's results (JSON lines, git-ignored):
 * storage/framework/testing/performance.jsonl, or the file in PERFORMANCE_RESULTS.
 *
 * @param  array<string, mixed>  $measured
 * @return array<string, mixed>
 */
function recordPerformance(string $stage, string $page, string $size, string $who, array $measured): array
{
    $file = env('PERFORMANCE_RESULTS') ?: storage_path('framework/testing/performance.jsonl');
    File::ensureDirectoryExists(dirname($file));
    File::append($file, json_encode(['stage' => $stage, 'page' => $page, 'size' => $size, 'who' => $who] + collect($measured)->except('content')->all(), JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL);

    return $measured;
}

/**
 * Expects a Livewire update that answered with an effect (the component was rendered), not an error page.
 *
 * @param  array<string, mixed>  $measured
 */
function expectLivewireUpdated(array $measured): void
{
    expect($measured['status'])->toBe(200)
        ->and($measured['content'])->toContain('"effects"');
}
