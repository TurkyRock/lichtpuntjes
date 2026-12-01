<?php

// NewsData discovers articles from these publishers. Rights are checked on the original item.
$sources = [];
$publishers = [
    'rotterdam' => ['Gemeente Rotterdam','www.rotterdam.nl','/','/proclaimer'],
    'amsterdam' => ['Gemeente Amsterdam','www.amsterdam.nl','/nieuws/','/overdezesite'],
    'onderzoek-amsterdam' => ['Onderzoek en Statistiek Amsterdam','onderzoek.amsterdam.nl','/artikel/','/artikel/copyright'],
    'schoolwijzer' => ['Schoolwijzer Amsterdam','schoolwijzer.amsterdam.nl','/nl/','/nl/over-deze-site/'],
    'cbs' => ['CBS','www.cbs.nl','/nl-nl/nieuws/','/nl-nl/over-ons/website/copyright'],
    'knmi' => ['KNMI','www.knmi.nl','/over-het-knmi/nieuws/','/copyright'],
    'rijkswaterstaat' => ['Rijkswaterstaat','www.rijkswaterstaat.nl','/nieuws/','/copyright'],
    'scp' => ['Sociaal en Cultureel Planbureau','www.scp.nl','/actueel/','/service/copyright'],
    'raad-voor-cultuur' => ['Raad voor Cultuur','www.raadvoorcultuur.nl','/actueel/','/service/copyright'],
    'owid' => ['Our World in Data','ourworldindata.org','/','/about'],
    'eurostat' => ['Eurostat','ec.europa.eu','/eurostat/web/products-eurostat-news/','/eurostat/help/copyright-notice'],
];
$landing = [
    'rotterdam'=>'/nieuws','amsterdam'=>'/nieuws/','onderzoek-amsterdam'=>'/','schoolwijzer'=>'/nl/',
    'cbs'=>'/nl-nl/nieuws','knmi'=>'/over-het-knmi/nieuws','rijkswaterstaat'=>'/nieuws',
    'scp'=>'/actueel','raad-voor-cultuur'=>'/','owid'=>'/latest',
    'eurostat'=>'/eurostat/web/main/news',
];
foreach ($publishers as $key => [$name,$host,$path,$policy]) {
    $sources[$key] = [
        'automatic'=>in_array($key,['rotterdam','cbs','knmi','rijkswaterstaat','raad-voor-cultuur'],true),
        'name'=>$name, 'hosts'=>[$host], 'paths'=>[$path],
        'landing'=>'https://'.$host.$landing[$key], 'policy'=>'https://'.$host.$policy, 'license'=>'Per artikel', 'author_required'=>true,
        'commercial_reuse'=>true, 'adaptations'=>true, 'reviewed'=>'2026-11-30',
        'language'=>in_array($key,['owid','eurostat'],true)?'en':'nl',
    ];
}
unset($sources['cbs']['landing']);
$sources['cbs']['feed']='https://www.cbs.nl/nl-nl/rss-feeds/alle-nieuwsberichten';
$sources['cbs']=array_replace($sources['cbs'],[
    'editorial_markup'=>'cbs','license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'credit'=>'Bron: CBS',
    'no_endorsement'=>true,
]);
$sources['scp']=array_replace($sources['scp'],[
    'editorial_markup'=>'scp','license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'credit'=>'Sociaal en Cultureel Planbureau',
    'no_endorsement'=>true,
]);
$sources['eurostat']=array_replace($sources['eurostat'],[
    'paths'=>['/eurostat/web/products-eurostat-news/w/','/eurostat/en/web/products-eurostat-news/w/'],
    'editorial_markup'=>'eurostat','license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'no_endorsement'=>true,
]);
$sources['rotterdam']=array_replace($sources['rotterdam'],[
    'editorial_markup'=>'rotterdam','license'=>'Teksthergebruik volgens de gemeentelijke proclaimer',
    'license_url'=>'https://www.rotterdam.nl/proclaimer','no_endorsement'=>true,
    'places'=>['rotterdam'],'regions'=>['zuid-holland'],
]);
foreach (['onderzoek-amsterdam','owid'] as $key) {
    $sources[$key]=array_replace($sources[$key],[
        'editorial_markup'=>$key,'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
        'no_endorsement'=>true,
    ]);
}
$sources['raad-voor-cultuur']=array_replace($sources['raad-voor-cultuur'],[
    'editorial_markup'=>'government','license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'no_endorsement'=>true,
]);
foreach (['knmi','rijkswaterstaat'] as $key) {
    $sources[$key]=array_replace($sources[$key],[
        'editorial_markup'=>$key,'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
        'no_endorsement'=>true,
    ]);
}
foreach (['plosone'=>'ONE','plosbiology'=>'Biology','climate'=>'Climate','sustainabilitytransformation'=>'Sustainability and Transformation','water'=>'Water','ploscompbiol'=>'Computational Biology','plosgenetics'=>'Genetics','plospathogens'=>'Pathogens','plosntds'=>'Neglected Tropical Diseases','plosmedicine'=>'Medicine','globalpublichealth'=>'Global Public Health','digitalhealth'=>'Digital Health','mentalhealth'=>'Mental Health'] as $slug=>$journal) {
    $sources['plos-'.$slug] = [
        'automatic'=>true, 'name'=>'PLOS '.$journal, 'hosts'=>['journals.plos.org'],
        'paths'=>['/'.$slug.'/article'], 'language'=>'en', 'author_required'=>true,
        'license'=>'Per artikel','policy'=>'https://journals.plos.org/plosone/s/licenses-and-copyright',
        'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-11-30',
        'landing'=>'https://journals.plos.org/'.$slug.'/', 'journal'=>$slug,
    ];
}
$sources['plos-plosone']['topic_landings']=[
    'https://journals.plos.org/plosone/browse/video_games?resultView=list',
    'https://journals.plos.org/plosone/browse/sports?resultView=list',
];
$sources['govuk']=[
    'automatic'=>true,'name'=>'GOV.UK','hosts'=>['www.gov.uk'],'paths'=>['/government/news/'],
    'landing'=>'https://www.gov.uk/api/search.json','editorial_markup'=>'govuk',
    'organisations'=>['department-for-energy-security-and-net-zero','department-for-digital-culture-media-and-sport','department-for-culture-media-and-sport'],
    'license'=>'Open Government Licence v3.0','license_url'=>'https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/',
    'policy'=>'https://www.gov.uk/help/reuse-govuk-content','credit'=>'Contains public sector information licensed under the Open Government Licence v3.0.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-01','author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
return $sources;
