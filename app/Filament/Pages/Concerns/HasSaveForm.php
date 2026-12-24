<?php

namespace App\Filament\Pages\Concerns;

use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;

/** The content of a settings page: the page's form with a Save button (also Ctrl/Cmd+S) calling save(). */
trait HasSaveForm
{
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('saveAndRemember')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('Save'))->submit('save')->keyBindings(['mod+s']),
                        ...$this->extraFormActions(),
                    ])->sticky(),
                ]),
        ]);
    }

    /** Save, then the page's data counts as saved (the unsaved changes warning), also for pages whose save() does not remember it. */
    public function saveAndRemember(): void
    {
        $this->save();

        if (method_exists($this, 'rememberData')) {
            $this->rememberData();
        }
    }

    /** @return list<Action> shown next to Save */
    protected function extraFormActions(): array
    {
        return [];
    }
}
