<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use App\Support\DatabaseExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Hands out the database file App\Support\DatabaseExport wrote, to the super
 * administrator whose session asked for it, once. The file is deleted when sent.
 */
class DatabaseExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        abort_unless(DatabaseExport::allowed($request->user()), 403);

        $export = DatabaseExport::find((string) $request->session()->pull('database_export'));

        abort_unless($export?->isComplete(), 404);

        ActivityLog::databaseDownloaded($request->user());

        return response()
            ->download($export->file(), 'opengallery-database-'.now()->format('Y-m-d-His').'.sql.gz', ['Content-Type' => 'application/gzip'])
            ->deleteFileAfterSend();
    }
}
