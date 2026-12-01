@php
    $websiteData = app(\App\Services\WebsiteData::class);
    $websiteFields = [
        'announcement_text'=>['Announcement strip','AN INTIMATE BEACHFRONT RETREAT ✦ PLACENCIA PENINSULA, BELIZE'],
        'header_cta_label'=>['Header booking button','Book Now'],
        'header_cta_url'=>['Header booking destination (blank uses the booking area on this page)',''],
        'mobile_booking_url'=>['Mobile booking destination (blank uses the booking area on this page)',''],
        'property_card_from_label'=>['Listing price prefix','From'],
        'property_card_up_to_label'=>['Home-card guest prefix','Up to'],
        'property_card_guest_singular'=>['One guest unit on cards','guest'],
        'property_card_guest_plural'=>['Multiple guests unit on cards','guests'],
        'property_card_bed_singular'=>['One bed unit on cards','bed'],
        'property_card_bed_plural'=>['Multiple beds unit on cards','beds'],
        'property_card_bath_singular'=>['One bath unit on cards','bath'],
        'property_card_bath_plural'=>['Multiple baths unit on cards','baths'],
        'property_card_night_label'=>['Listing rate period','night'],

        'footer_brand_sub'=>['Footer introduction','Three unique accommodations, a peaceful beachfront setting and a little place to call your own near Placencia, Belize.'],
        'footer_discover_heading'=>['Discover column heading','Discover'],
        'footer_stay_heading'=>['Your stay column heading','Your stay'],
        'footer_contact_heading'=>['Contact column heading','Find us in paradise'],
        'footer_privacy_label'=>['Privacy link label','Privacy'],
        'footer_terms_label'=>['Terms link label','Terms'],
        'mobile_booking_label'=>['Mobile booking button','Check dates & book your stay'],
        'whatsapp_number'=>['WhatsApp phone number','+501-627-8977'],
        'booking_checkin_prompt'=>['Calendar check-in prompt','Choose your check-in date'],
        'booking_checkout_prompt'=>['Calendar check-out prompt','Choose your check-out date'],
        'booking_clear_label'=>['Clear dates button','Clear dates'],
        'booking_hint'=>['Calendar hint','Select your dates'],
        'booking_adults_label'=>['Adult counter label','Adults'],
        'booking_adults_note'=>['Adult counter note','Ages 13+'],
        'booking_children_label'=>['Children counter label','Children'],
        'booking_children_note'=>['Children counter note','Ages 2–12'],
        'booking_close_label'=>['Guest picker close button','Close'],
        'booking_guest_singular'=>['One guest unit','guest'],
        'booking_guest_plural'=>['Multiple guests unit','guests'],
    ];
    foreach($websiteData->copyDefinitions() as $copyKey=>$definition) $websiteFields[$copyKey]=[$definition['label'],$definition['default']];
@endphp
<h5 class="mt-4">Website header and footer</h5>
<p class="text-muted">These fields appear on every current website page. Navigation links to draft or disabled pages are hidden automatically.</p>
<div class="row">
@foreach($websiteFields as $key=>$field)
<div class="form-group col-md-{{ $key==='footer_brand_sub' ? '12' : '6' }}"><label for="setting-{{ $key }}">{{ $field[0] }}</label><input id="setting-{{ $key }}" name="{{ $key }}" class="form-control" value="{{ old($key,$websiteData->setting($key,$field[1])) }}"></div>
@endforeach
</div>
@foreach([
    'footer_discover_links'=>['Discover links', [['label'=>'Home','url'=>'/'],['label'=>'About Us','url'=>'/about-us'],['label'=>'About Owner','url'=>'/about-owner'],['label'=>'Properties','url'=>'/properties'],['label'=>'Attractions','url'=>'/attractions'],['label'=>'Experience','url'=>'/experience'],['label'=>'Group Stays','url'=>'/groups']]],
    'footer_stay_links'=>['Your stay links', [['label'=>'Book Now','url'=>'/#booking'],['label'=>'Guest Reviews','url'=>'/reviews'],['label'=>'FAQs','url'=>'/faq'],['label'=>'Contact Us','url'=>'/contact']]]
] as $linksKey=>$linksGroup)
@php $links = json_decode($websiteData->setting($linksKey),true); if(!is_array($links)) $links=$linksGroup[1]; @endphp
<div class="card mb-3 website-links" data-setting="{{ $linksKey }}"><div class="card-header">{{ $linksGroup[0] }}</div><div class="card-body">
<div class="website-link-rows">
@foreach($links as $link)<div class="row website-link-row mb-2"><div class="col-md-4"><label>Link label</label><input class="form-control" data-link-label value="{{ $link['label'] ?? '' }}"></div><div class="col-md-6"><label>Destination</label><input class="form-control" data-link-url value="{{ $link['url'] ?? '' }}" placeholder="/contact"></div><div class="col-md-2"><button type="button" class="btn btn-outline-danger mt-4" data-remove-link>Remove</button></div></div>@endforeach
</div><button type="button" class="btn btn-outline-primary" data-add-link>Add footer link</button><input type="hidden" name="{{ $linksKey }}" value="{{ json_encode($links) }}" data-links-value>
</div></div>
@endforeach
<script>
document.querySelectorAll('.website-links').forEach(function(group){
    var rows=group.querySelector('.website-link-rows'), value=group.querySelector('[data-links-value]');
    function update(){ value.value=JSON.stringify(Array.from(rows.querySelectorAll('.website-link-row')).map(function(row){return {label:row.querySelector('[data-link-label]').value,url:row.querySelector('[data-link-url]').value};})); }
    group.addEventListener('input',update);
    group.addEventListener('click',function(event){if(event.target.closest('[data-remove-link]')){event.target.closest('.website-link-row').remove();update();}});
    group.querySelector('[data-add-link]').addEventListener('click',function(){var row=document.createElement('div');row.className='row website-link-row mb-2';row.innerHTML='<div class="col-md-4"><label>Link label</label><input class="form-control" data-link-label></div><div class="col-md-6"><label>Destination</label><input class="form-control" data-link-url placeholder="/contact"></div><div class="col-md-2"><button type="button" class="btn btn-outline-danger mt-4" data-remove-link>Remove</button></div>';rows.appendChild(row);row.querySelector('input').focus();update();});
});
</script>
