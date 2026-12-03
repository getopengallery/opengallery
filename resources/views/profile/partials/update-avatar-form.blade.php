<section>
    <header>
        <h2 class="text-title font-semibold text-ink">{{ __('Profile picture') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('Shown next to your name. JPG, PNG, WebP or GIF, up to :size MB. After choosing it, you can move and zoom it to fit the circle.', ['size' => \App\Support\Avatars::MAX_KB / 1024]) }}</p>
    </header>

    {{-- crop: the chosen square in percent of the picture (App\Support\CropArea), set in the crop dialog and sent with the file. --}}
    <div class="mt-6" x-data="{
        preview: null,
        crop: null,
        choose(file) {
            if (this.preview) URL.revokeObjectURL(this.preview)
            this.crop = null
            this.preview = file ? URL.createObjectURL(file) : null
            if (this.preview) this.adjust()
        },
        adjust() { this.$dispatch('og-image-dialog', { name: 'avatar', src: this.preview, value: this.crop }) },
        discard() {
            this.choose(null)
            this.$refs.file.value = ''
        },
    }">
        <div class="flex items-center gap-5">
            <span class="relative shrink-0">
                <x-avatar :user="$user" size="lg" x-show="! preview" />
                <span x-cloak x-show="preview" class="og-avatar relative h-20 w-20">
                    <img :src="preview" alt="" class="h-full w-full object-cover"
                         x-bind:style="crop ? { position: 'absolute', maxWidth: 'none', width: 10000 / crop.w + '%', height: 10000 / crop.h + '%', left: -100 * crop.x / crop.w + '%', top: -100 * crop.y / crop.h + '%' } : {}">
                </span>
            </span>

            <div class="flex flex-wrap items-center gap-3">
                <form method="post" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <label class="og-btn-secondary cursor-pointer focus-within:ring-2 focus-within:ring-primary">
                        <span x-text="preview ? @js(__('Choose another')) : @js($user->avatar_path ? __('Change picture') : __('Upload picture'))">{{ $user->avatar_path ? __('Change picture') : __('Upload picture') }}</span>
                        <input type="file" name="avatar" accept="{{ implode(',', \App\Support\Avatars::MIME_TYPES) }}" class="sr-only" required
                               x-ref="file" x-on:change="choose($event.target.files[0])">
                    </label>
                    <template x-if="crop">
                        <span>
                            <input type="hidden" name="crop[x]" x-bind:value="crop.x">
                            <input type="hidden" name="crop[y]" x-bind:value="crop.y">
                            <input type="hidden" name="crop[w]" x-bind:value="crop.w">
                            <input type="hidden" name="crop[h]" x-bind:value="crop.h">
                        </span>
                    </template>
                    <button type="button" class="og-link text-sm text-muted hover:text-ink" x-cloak x-show="preview" x-on:click="adjust()">{{ __('Adjust') }}</button>
                    <x-primary-button x-cloak x-show="preview">{{ __('Save picture') }}</x-primary-button>
                </form>

                @if ($user->avatar_path)
                    <form method="post" action="{{ route('profile.avatar.destroy') }}" x-show="! preview">
                        @csrf
                        @method('delete')
                        <button type="submit" class="og-link text-sm text-muted hover:text-ink">{{ __('Remove') }}</button>
                    </form>
                @endif

                @if (in_array(session('status'), ['avatar-updated', 'avatar-removed'], true))
                    <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)" class="text-sm text-muted">
                        {{ session('status') === 'avatar-updated' ? __('Picture saved.') : __('Picture removed.') }}
                    </p>
                @endif
            </div>
        </div>

        {{-- Cancelling before the first Apply drops the chosen file. --}}
        <x-crop-dialog name="avatar" :ratio="1" round :title="__('Position your picture')"
                       on-apply="(area) => crop = area" on-cancel="() => { if (! crop) discard() }" />
    </div>

    <x-input-error class="mt-2" :messages="[...$errors->avatar->get('avatar'), ...$errors->avatar->get('crop')]" />
</section>
