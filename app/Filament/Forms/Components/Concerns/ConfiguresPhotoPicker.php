<?php

namespace App\Filament\Forms\Components\Concerns;

use Closure;

/**
 * The options of the photo picker, shared by PickMediaAction and
 * MediaPickerField. The class declares $isMultiple, since the default differs.
 */
trait ConfiguresPhotoPicker
{
    protected string|Closure|null $confirmLabel = null;

    protected int|Closure|null $scopeAlbumId = null;

    protected string|Closure|null $scope = null;

    protected string|Closure|null $uploadTo = null;

    protected int|Closure|null $limitToAlbumId = null;

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function confirmLabel(string|Closure|null $label): static
    {
        $this->confirmLabel = $label;

        return $this;
    }

    /** @param 'only'|'exclude' $mode */
    public function scopeAlbum(int|Closure|null $albumId, string|Closure $mode = 'only'): static
    {
        $this->scopeAlbumId = $albumId;
        $this->scope = $mode;

        return $this;
    }

    /** "album:{id}", "inbox", "page-images" or "site-images"; null disables uploading in the picker. */
    public function uploadTo(string|Closure|null $target): static
    {
        $this->uploadTo = $target;

        return $this;
    }

    /** Only this album's photos and the person's own uploads (AlbumCollaboration::pickerAlbumId()). */
    public function limitToAlbum(int|Closure|null $albumId): static
    {
        $this->limitToAlbumId = $albumId;

        return $this;
    }
}
