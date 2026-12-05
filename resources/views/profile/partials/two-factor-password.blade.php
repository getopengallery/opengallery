{{-- A dialog of the two-factor section that asks for the password before doing something. --}}
<x-modal :name="$name" :show="$errors->getBag($bag)->isNotEmpty()" focusable>
    <form method="post" action="{{ $action }}" class="p-6">
        @csrf
        @method($method)

        <x-section-heading :id="$name.'-title'" class="pe-10" :title="$title" :text="$text" />

        <div class="mt-6">
            <x-field name="current_password" :id="$name.'-password'" :bag="$bag" type="password" :label="__('Password')" autocomplete="current-password" />
        </div>

        <div class="mt-6 flex justify-end gap-3">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Cancel') }}</x-secondary-button>
            <x-primary-button>{{ $button }}</x-primary-button>
        </div>
    </form>
</x-modal>
