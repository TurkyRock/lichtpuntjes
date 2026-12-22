<?php
return [
    'enabled'=>(bool)env('NEWS_DAILY_STOCK_ENABLED',true),
    'per_category'=>10,
    'national'=>7,
    'suitable_per_category'=>20,
    'source_days'=>60,
    'background_source_days'=>365,
    // Five spare hours for missed slots before overnight preparation starts.
    'publication_hours'=>range(7,21),
    'preparation_hours'=>[22,23,0,1,2,3,4,5,6],
    'timezone'=>'Europe/Amsterdam',
];
