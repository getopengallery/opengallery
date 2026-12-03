<?php

namespace App\Filament\Actions;

use App\Filament\Forms\Components\Concerns\ConfiguresPhotoPicker;
use Closure;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * Opens the media pool picker (App\Livewire\MediaPicker) in a modal.
 * Configure per use, e.g.:
 *
 *   PickMediaAction::make('addFromLibrary')
 *       ->pickerKey('album-photos-12')
 *       ->multiple()
 *       ->scopeAlbum($album->id, 'exclude')
 *       ->uploadTo('album:12')
 *       ->confirmLabel(__('Add to album'))
 *       ->onPicked('$wire.call("addPickedPhotos", ids)');
 *
 * When photos are chosen the modal closes and the JavaScript in onPicked()
 * runs with `ids` (photo ids) and `items` ({id, thumb, title}) in scope.
 * Form fields use MediaPickerField, which wires this up for you.
 */
class PickMediaAction extends Action
{
    use ConfiguresPhotoPicker;

    protected string|Closure|null $pickerKey = null;

    protected bool|Closure $isMultiple = true;

    protected string|Closure|null $onPicked = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->icon(Heroicon::OutlinedPhoto)
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Cancel'))
            ->modalDescription(fn () => $this->evaluate($this->isMultiple)
                ? __('Click photos to select them, then choose ":action".', ['action' => $this->getConfirmLabel()])
                : __('Click a photo, then choose ":action".', ['action' => $this->getConfirmLabel()]))
            ->modalContent(fn () => view('filament.media-picker.modal', [
                'key' => $this->getPickerKey(),
                'multiple' => (bool) $this->evaluate($this->isMultiple),
                'confirmLabel' => $this->getConfirmLabel(),
                'scopeAlbumId' => $this->evaluate($this->scopeAlbumId),
                'scope' => $this->evaluate($this->scope),
                'uploadTo' => $this->evaluate($this->uploadTo),
                'onPicked' => $this->evaluate($this->onPicked),
                'limitToAlbumId' => $this->evaluate($this->limitToAlbumId),
            ]));
    }

    public function pickerKey(string|Closure $key): static
    {
        $this->pickerKey = $key;

        return $this;
    }

    public function getConfirmLabel(): string
    {
        return (string) ($this->evaluate($this->confirmLabel) ?? __('Use selected photos'));
    }

    /** JavaScript run on the page with `ids` and `items` when photos are chosen. */
    public function onPicked(string|Closure|null $js): static
    {
        $this->onPicked = $js;

        return $this;
    }

    public function getPickerKey(): string
    {
        return (string) ($this->evaluate($this->pickerKey) ?? $this->getName());
    }
}
