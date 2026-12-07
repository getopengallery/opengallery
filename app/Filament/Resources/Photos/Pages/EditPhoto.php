<?php

namespace App\Filament\Resources\Photos\Pages;

use App\Filament\Resources\Concerns\ShortBreadcrumbs;
use App\Filament\Resources\Photos\Pages\Concerns\PhotoPageActions;
use App\Filament\Resources\Photos\PhotoResource;
use App\Models\Album;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * The photo page for people who may edit the photo. A photo in the trash is
 * restored first, so it opens read-only on ViewPhoto.
 */
class EditPhoto extends EditRecord
{
    use PhotoPageActions;
    use ShortBreadcrumbs;

    protected static string $resource = PhotoResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if ($this->getRecord()->trashed()) {
            $this->redirect(PhotoResource::getUrl('view', ['record' => $this->getRecord()]));
        }
    }

    /** Changing the album moves the files with it, so it goes through Photo::moveToAlbum(), not the form fill. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $albumId = (int) ($data['album_id'] ?? $record->album_id);
        unset($data['album_id']);

        $record = parent::handleRecordUpdate($record, $data);

        if ($albumId !== $record->album_id) {
            $record->moveToAlbum(Album::findOrFail($albumId));
        }

        return $record;
    }

    /** Stay on the photo after saving. */
    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
