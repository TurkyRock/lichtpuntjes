<?php
return [
    'enabled'=>(bool)env('NEWS_DAILY_STOCK_ENABLED',true),
    'per_category'=>10,
    'source_days'=>60,
    'background_source_days'=>365,
    'publication_hours'=>range(7,16),
    'preparation_hours'=>[22,23,0,1,2,3,4,5,6],
    'timezone'=>'Europe/Amsterdam',
];
