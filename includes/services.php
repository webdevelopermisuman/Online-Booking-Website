<?php
// Mirror of src/lib/services.ts
const FREQUENCIES = [
  'one-off' => 'One-off', 'weekly' => 'Weekly',
  'bi-weekly' => 'Bi-weekly', 'monthly' => 'Monthly',
];

function services_catalog(): array {
  return [
    // Indoor
    ['id'=>'window-clean','label'=>'Window cleaning','category'=>'indoor','frequency'=>true,
      'addons'=>[
        ['id'=>'windows','label'=>'Number of windows','type'=>'number','required'=>true,'min'=>1,'max'=>200],
        ['id'=>'storeys','label'=>'Storeys','type'=>'select','required'=>true,'options'=>[
          ['value'=>'1','label'=>'Single storey'],['value'=>'2','label'=>'Two storeys'],['value'=>'3+','label'=>'Three or more']]],
      ]],
    ['id'=>'carpet-clean','label'=>'Carpet cleaning','category'=>'indoor','addons'=>[
      ['id'=>'rooms','label'=>'Rooms to clean','type'=>'number','required'=>true,'min'=>1,'max'=>30],
      ['id'=>'stairs','label'=>'Includes stairs?','type'=>'select','required'=>true,'options'=>[
        ['value'=>'no','label'=>'No'],['value'=>'yes','label'=>'Yes']]],
    ]],
    ['id'=>'general-tidy','label'=>'General tidy up','category'=>'indoor','frequency'=>true,'addons'=>[
      ['id'=>'bedrooms','label'=>'Bedrooms','type'=>'number','required'=>true,'min'=>0,'max'=>20],
      ['id'=>'bathrooms','label'=>'Bathrooms','type'=>'number','required'=>true,'min'=>0,'max'=>20],
    ]],
    ['id'=>'dust-wipe','label'=>'Dust & wipe walls / surfaces','category'=>'indoor','frequency'=>true],
    ['id'=>'oven-deep','label'=>'Oven, fridge & cupboards deep clean','category'=>'indoor','addons'=>[
      ['id'=>'items','label'=>"What's included?",'type'=>'select','required'=>true,'options'=>[
        ['value'=>'oven','label'=>'Oven only'],['value'=>'oven-hob','label'=>'Oven + hob'],
        ['value'=>'oven-hob-fridge','label'=>'Oven + hob + fridge'],
        ['value'=>'full','label'=>'Full kitchen (oven, hob, fridge, cupboards)']]],
    ]],
    ['id'=>'regrout','label'=>'Regrouting','category'=>'indoor','addons'=>[
      ['id'=>'area','label'=>'Approx. tile area','type'=>'select','required'=>true,'options'=>[
        ['value'=>'<5','label'=>'Up to 5 m²'],['value'=>'5-15','label'=>'5–15 m²'],['value'=>'>15','label'=>'More than 15 m²']]],
    ]],
    ['id'=>'general-repairs','label'=>'General repairs','category'=>'indoor','addons'=>[
      ['id'=>'description','label'=>'Describe the repair(s) needed','type'=>'text','required'=>true],
    ]],

    // Outdoor
    ['id'=>'outdoor-tidy','label'=>'Garden tidy & waste removal','category'=>'outdoor','addons'=>[
      ['id'=>'waste-removal','label'=>'Remove green waste?','type'=>'select','required'=>true,'options'=>[
        ['value'=>'yes','label'=>'Yes, take it away'],['value'=>'no','label'=>'No, leave on site']]],
    ]],
    ['id'=>'cutback-clear','label'=>'Cutback & clear','category'=>'outdoor'],
    ['id'=>'garden-maintenance','label'=>'Garden maintenance','category'=>'outdoor','frequency'=>true,'addons'=>[
      ['id'=>'size','label'=>'Garden size','type'=>'select','required'=>true,'options'=>[
        ['value'=>'small','label'=>'Small (< 50 m²)'],['value'=>'medium','label'=>'Medium (50–200 m²)'],['value'=>'large','label'=>'Large (> 200 m²)']]],
    ]],
    ['id'=>'lawn-maintenance','label'=>'Lawn maintenance','category'=>'outdoor','frequency'=>true,'addons'=>[
      ['id'=>'lawn_sqm','label'=>'Lawn size (m²)','type'=>'number','required'=>true,'min'=>1,'max'=>5000],
    ]],
    ['id'=>'fences','label'=>'Fence repair & treatment','category'=>'outdoor','addons'=>[
      ['id'=>'length','label'=>'Approx. fence length (m)','type'=>'number','required'=>true,'min'=>1,'max'=>500],
      ['id'=>'work','label'=>'Work needed','type'=>'select','required'=>true,'options'=>[
        ['value'=>'repair','label'=>'Repair only'],['value'=>'treat','label'=>'Treat / paint only'],['value'=>'both','label'=>'Repair and treat']]],
    ]],
    ['id'=>'jetwash','label'=>'Jet washing (patios, drives)','category'=>'outdoor','addons'=>[
      ['id'=>'area_sqm','label'=>'Area to wash (m²)','type'=>'number','required'=>true,'min'=>1,'max'=>1000],
    ]],
  ];
}

function service_by_id(string $id): ?array {
  foreach (services_catalog() as $s) if ($s['id'] === $id) return $s;
  return null;
}
