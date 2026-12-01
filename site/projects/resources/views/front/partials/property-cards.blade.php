@php $websiteData = $websiteData ?? app(\App\Services\WebsiteData::class); $homeCards = $homeCards ?? false; @endphp
@foreach($websiteData->properties($homeCards) as $property)
@php
    $cardName = $property->card_heading ?: $property->name;
    $cardImage = $property->feature_image ?: optional($property->galleryImages->first())->image;
    $cardDescription = $homeCards ? ($property->card_description ?: $property->short_description) : ($property->subtitle ?: $property->short_description);
@endphp
<article class="stay-card{{ $homeCards ? ' reveal' : '' }}"><div class="stay-image tall"><img alt="{{ $property->name }}" src="{{ $websiteData->media($cardImage) }}" width="900" height="700">
@if($homeCards && $property->card_tag)<span class="stay-tag">{{ $property->card_tag }}</span>@elseif(!$homeCards && (float) $property->standard_rate > 0)<span class="stay-tag">{{ $websiteData->setting('property_card_from_label', 'From') }} ${{ number_format((float) $property->standard_rate, (float) $property->standard_rate == floor((float) $property->standard_rate) ? 0 : 2) }} / {{ $websiteData->setting('property_card_night_label', 'night') }}</span>@endif
@if($homeCards)<button aria-label="{{ $websiteData->copy('property_card_photo_label', ['name'=>$property->name]) }}" class="photo-open" data-gallery="{{ $websiteData->propertyKey($property) }}"><svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>@endif
</div><div class="stay-body">
@if($homeCards)<span class="stay-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }} / {{ $siteContent->text($data ?? null, 'collection_label', 'THE COLLECTION') }}</span>@endif
<h3 class="stay-name">{{ $cardName }}</h3>
@if($homeCards && $property->card_subtitle)<p class="stay-sub">{{ $property->card_subtitle }}</p>@endif
<p class="stay-description">{{ strip_tags((string) $cardDescription) }}</p><div class="stay-facts"><span>{{ $homeCards && $websiteData->setting('property_card_up_to_label', 'Up to') !== '' ? $websiteData->setting('property_card_up_to_label', 'Up to').' ' : '' }}{{ (int) $property->sleeps }} {{ $websiteData->setting((int) $property->sleeps === 1 ? 'property_card_guest_singular' : 'property_card_guest_plural', (int) $property->sleeps === 1 ? 'guest' : 'guests') }}</span><span>{{ (int) $property->beds }} {{ $websiteData->setting((int) $property->beds === 1 ? 'property_card_bed_singular' : 'property_card_bed_plural', (int) $property->beds === 1 ? 'bed' : 'beds') }}</span><span>{{ (int) $property->bathroom }} {{ $websiteData->setting((int) $property->bathroom === 1 ? 'property_card_bath_singular' : 'property_card_bath_plural', (int) $property->bathroom === 1 ? 'bath' : 'baths') }}</span>@if($homeCards && $property->card_feature)<span>{{ $property->card_feature }}</span>@endif</div>
@if($homeCards)<div class="stay-bottom stay-actions">@endif<a class="button primary" href="{{ $websiteData->propertyUrl($property) }}">{{ $property->card_button_label ?? 'Check dates' }} <svg class="arrow" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h9M8 3.5 12.5 8 8 12.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>@if($homeCards)</div>@endif
</div></article>
@endforeach
