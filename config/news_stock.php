<?php
return [
    'enabled'=>(bool)env('NEWS_DAILY_STOCK_ENABLED',true),
    'per_category'=>10,
    'publication_hours'=>range(9,18),
    'timezone'=>'Europe/Amsterdam',
];
