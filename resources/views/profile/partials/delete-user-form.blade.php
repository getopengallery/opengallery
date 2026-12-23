<section class="space-y-6">
    <x-section-heading :title="__('Delete account')">
        {{ __('Deleting your account is permanent. Your albums and their photos are deleted with it. To keep your albums, ask an administrator to give them to someone else first.') }}
        @if (($uploadedPhotos ?? 0) > 0)
            {{ __('To keep a copy of your photos, use "Download my photos" above.') }}
        @endif
    </x-section-heading>

    <button
        type="button"
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
        class="og-btn bg-canvas text-danger ring-1 ring-inset ring-danger hover:bg-danger hover:text-on-danger"
    >{{ __('Delete account') }}</button>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
            @csrf
            @method('delete')

            <x-section-heading id="confirm-user-deletion-title" class="pe-10" :title="__('Are you sure you want to delete your account?')"
                :text="__('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.')" />

            @if ($ownedAlbums->isNotEmpty())
                <x-callout class="mt-4">
                    <p class="font-semibold">
                        {{ trans_choice('You still own :count album. It will be deleted with your account:|You still own :count albums. They will be deleted with your account:', $ownedAlbums->count()) }}
                    </p>
                    <ul class="mt-2 list-disc ps-5">
                        @foreach ($ownedAlbums->take(10) as $album)
                            <li>{{ $album->title }}</li>
                        @endforeach
                        @if ($ownedAlbums->count() > 10)
                            <li>{{ __('and :count more', ['count' => $ownedAlbums->count() - 10]) }}</li>
                        @endif
                    </ul>
                    <p class="mt-2 text-muted">
                        {{ __('Their photos are deleted too, unless they are also in someone else\'s album. To keep the albums, cancel and ask an administrator to give them to someone else.') }}
                    </p>

                    <label for="delete_albums" class="mt-3 inline-flex items-center gap-2">
                        <input id="delete_albums" type="checkbox" class="og-checkbox" name="delete_albums" value="1">
                        {{ __('Delete my albums and photos with my account') }}
                    </label>

                    <x-input-error :messages="$errors->userDeletion->get('delete_albums')" class="mt-2" />
                </x-callout>
            @endif

            <div class="mt-6">
                <x-field name="password" bag="userDeletion" type="password" :label="__('Password')" autocomplete="current-password" />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button x-on:click="$dispatch('close')">
                    {{ __('Cancel') }}
                </x-secondary-button>

                <x-danger-button>
                    {{ __('Delete account') }}
                </x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
