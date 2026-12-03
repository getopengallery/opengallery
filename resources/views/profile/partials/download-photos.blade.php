{{-- Download of everything the user uploaded (ProfileController@downloadPhotos). --}}
<section>
    <x-section-heading :title="__('Your photos')"
        :text="trans_choice('You uploaded :count photo. Download it as a zip file, in a folder named after its album.|You uploaded :count photos. Download them as one zip file, in folders named after their albums.', $uploadedPhotos)" />

    <a href="{{ route('profile.photos.download') }}" class="og-btn-secondary mt-6" download>{{ __('Download my photos') }}</a>
</section>
