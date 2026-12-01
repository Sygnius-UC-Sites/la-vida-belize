@php
    $websiteData = $websiteData ?? app(\App\Services\WebsiteData::class);
    $prefix = $prefix ?? 'guestSelector';
    $adults = max(1, (int) ($adults ?? request('adults', 1)));
    $children = max(0, (int) ($children ?? request('children', 0)));
    $pets = max(0, (int) ($pets ?? request('pets', 0)));
    $maxGuests = max(1, (int) ($maxGuests ?? 12));
    $maxPets = max(0, (int) ($maxPets ?? 5));
    $showPets = (bool) ($showPets ?? true);
@endphp

<div class="vr-guest-selector {{ $class ?? '' }}"
     data-vr-guest-selector
     data-guest-singular="{{ $websiteData->setting('booking_guest_singular', 'guest') }}"
     data-guest-plural="{{ $websiteData->setting('booking_guest_plural', 'guests') }}"
     data-pet-singular="{{ $websiteData->copy('booking_pet_singular') }}"
     data-pet-plural="{{ $websiteData->copy('booking_pet_plural') }}"
     data-max-guests="{{ $maxGuests }}"
     data-max-pets="{{ $maxPets }}">
    <button type="button"
            class="vr-guest-trigger"
            aria-haspopup="true"
            aria-expanded="false">
        <span class="vr-guest-summary" data-vr-guest-summary>{{ $adults + $children }} {{ $websiteData->setting(($adults+$children)===1 ? 'booking_guest_singular' : 'booking_guest_plural', ($adults+$children)===1 ? 'guest' : 'guests') }}{{ $pets>0 ? ', '.$pets.' '.$websiteData->copy($pets===1 ? 'booking_pet_singular' : 'booking_pet_plural') : '' }}</span>
        <svg class="vr-guest-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true">
            <path d="M6 9l6 6 6-6"></path>
        </svg>
    </button>

    <div class="vr-guest-popover" role="dialog" hidden>
        <div class="vr-guest-row" data-target="adults">
            <div class="vr-guest-row__label">
                <strong>{{ $websiteData->setting('booking_adults_label', 'Adults') }}</strong>
                <small>{{ $websiteData->setting('booking_adults_note', 'Ages 13+') }}</small>
            </div>
            <div class="vr-stepper">
                <button type="button" class="vr-stepper-btn" data-action="dec" aria-label="{{ $websiteData->copy('booking_remove_adult_label') }}">-</button>
                <span class="vr-stepper-value" data-vr-value="adults">{{ $adults }}</span>
                <button type="button" class="vr-stepper-btn" data-action="inc" aria-label="{{ $websiteData->copy('booking_add_adult_label') }}">+</button>
            </div>
        </div>
        <div class="vr-guest-row" data-target="children">
            <div class="vr-guest-row__label">
                <strong>{{ $websiteData->setting('booking_children_label', 'Children') }}</strong>
                <small>{{ $websiteData->setting('booking_children_note', 'Ages 2-12') }}</small>
            </div>
            <div class="vr-stepper">
                <button type="button" class="vr-stepper-btn" data-action="dec" aria-label="{{ $websiteData->copy('booking_remove_child_label') }}">-</button>
                <span class="vr-stepper-value" data-vr-value="children">{{ $children }}</span>
                <button type="button" class="vr-stepper-btn" data-action="inc" aria-label="{{ $websiteData->copy('booking_add_child_label') }}">+</button>
            </div>
        </div>
        @if($showPets)
            <div class="vr-guest-row" data-target="pets">
                <div class="vr-guest-row__label">
                    <strong>{{ $websiteData->copy('booking_pets_label') }}</strong>
                    <small>{{ $websiteData->copy('booking_pets_note') }}</small>
                </div>
                <div class="vr-stepper">
                    <button type="button" class="vr-stepper-btn" data-action="dec" aria-label="{{ $websiteData->copy('booking_remove_pet_label') }}">-</button>
                    <span class="vr-stepper-value" data-vr-value="pets">{{ $pets }}</span>
                    <button type="button" class="vr-stepper-btn" data-action="inc" aria-label="{{ $websiteData->copy('booking_add_pet_label') }}">+</button>
                </div>
            </div>
        @endif
        <button type="button" class="vr-guest-popover-close">{{ $websiteData->setting('booking_close_label', 'Close') }}</button>
    </div>

    <input type="hidden" name="adults" value="{{ $adults }}" data-vr-input="adults">
    <input type="hidden" name="children" value="{{ $children }}" data-vr-input="children">
    <input type="hidden" name="pets" value="{{ $pets }}" data-vr-input="pets">
</div>
