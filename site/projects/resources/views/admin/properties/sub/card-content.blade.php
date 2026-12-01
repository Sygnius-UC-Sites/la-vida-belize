<div class="card card-info"><div class="card-header"><h5 class="card-title m-0">Website listing cards</h5></div><div class="card-body">
<p class="text-muted">Photos, availability, capacity, rates, listing order and URLs use this property's main fields and gallery. The optional promotional copy below appears on the home-page cards. Leave the display heading empty to use the property name.</p>
<div class="row">
@foreach(['card_heading'=>'Optional card display heading','card_tag'=>'Home-page promotion tag','card_subtitle'=>'Home-page short subtitle','card_feature'=>'Home-page extra feature (for example Pool)','card_button_label'=>'Card button label'] as $key=>$label)
<div class="form-group col-md-6">{!! Form::label($key,$label) !!}{!! Form::text($key,null,['class'=>'form-control']) !!}</div>
@endforeach
<div class="form-group col-md-12">{!! Form::label('card_description','Home-page card description') !!}{!! Form::textarea('card_description',null,['class'=>'form-control','rows'=>3]) !!}</div>
</div></div></div>
