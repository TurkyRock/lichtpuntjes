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
        'automatic'=>in_array($key,['rotterdam','cbs','knmi','rijkswaterstaat','raad-voor-cultuur','scp','owid','eurostat','onderzoek-amsterdam'],true),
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
    'landing'=>'https://www.cbs.nl/nl-nl/zoeken?q=keyword%3Aprijsindex+bestaande+koopwoningen',
    'topic_landings'=>[
        'https://www.cbs.nl/nl-nl/zoeken?q=prijsstijging+bestaande+koopwoningen+Groningen',
        'https://www.cbs.nl/nl-nl/zoeken?q=prijsstijging+bestaande+koopwoningen+Drenthe',
        'https://www.cbs.nl/nl-nl/zoeken?q=bevolking+groeit+sterkst+Flevoland',
        'https://www.cbs.nl/nl-nl/zoeken?q=prijzen+bestaande+koopwoningen+Oost+Gelre+Noord-Beveland',
        'https://www.cbs.nl/nl-nl/zoeken?q=sterkste+toename+prijzen+bestaande+koopwoningen+Woudenberg+Asten',
        'https://www.cbs.nl/nl-nl/zoeken?q=bevolkingsdichtheid+15+procent+Zuid-Holland',
    ],
    'regional_title_places'=>['Fryslân'=>'Friesland','Groningen','Drenthe','Flevoland', 'Bevolking groeit het sterkst in Flevoland en de Gelderse Vallei'=>['Noord-Holland','Gelderland','Overijssel'], 'In 6 gemeenten daalden prijzen bestaande koopwoningen'=>['Oost Gelre','Noord-Beveland'], 'Sterkste toename prijzen bestaande koopwoningen in Oost- en Noord-Nederland'=>['Woudenberg','Oldebroek','Asten'], 'Bevolkingsdichtheid 15 procent hoger dan in 2000'=>['Zuid-Holland','Drenthe','Flevoland']],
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
$sources['onderzoek-amsterdam']['regional_title_places']=['Amsterdam','Amsterdammers'=>'Amsterdam','Amsterdamse'=>'Amsterdam'];
$sources['raad-voor-cultuur']=array_replace($sources['raad-voor-cultuur'],[
    'landing'=>'https://www.raadvoorcultuur.nl/actueel','require_cc0_metadata'=>true,
    'regional_news_sitemaps'=>['https://www.raadvoorcultuur.nl/sitemap/1.xml'],
    'regional_sitemap_terms'=>['advies draag pride amsterdam voor bij unesco'],
    'regional_title_places'=>['30 jaar Raad voor Cultuur'=>'Den Haag','Pride Amsterdam'=>'Amsterdam'],
    'editorial_markup'=>'government','license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'no_endorsement'=>true,
]);
foreach (['knmi','rijkswaterstaat'] as $key) {
    $sources[$key]=array_replace($sources[$key],[
        'editorial_markup'=>$key,'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
        'no_endorsement'=>true,
    ]);
}
$sources['rijkswaterstaat']['regional_news_sitemaps']=['https://www.rijkswaterstaat.nl/sitemap.xml'];
$sources['rijkswaterstaat']['regional_sitemap_terms']=['aanleg tijdelijke turborotonde bij bemmel'];
$sources['rijkswaterstaat']['topic_landings']=[
    'https://www.rijkswaterstaat.nl/water/projectenoverzicht/ijssel-groot-onderhoud-molenbrug-bij-kampen',
    'https://www.rijkswaterstaat.nl/water/projectenoverzicht/ijmuiden-groot-onderhoud-op-en-om-het-sluizencomplex/nieuws',
];
$sources['rijkswaterstaat']['regional_title_places']=[
    'Born','Dishoek','Schiermonnikoog','Haghorst','Markerwaarddijk'=>'Lelystad',
    'Kampen','Galecopperbrug'=>'Utrecht',
    'A15/N839: aanleg tijdelijke turborotonde'=>'Lingewaard',
    'A28: groot onderhoud in Drenthe'=>'Hoogeveen','Noordersluis in IJmuiden'=>'Velsen',
    'Gerrit Krolbrug'=>'Groningen',
    'A15: afsluiting in de nacht richting Rotterdam; 14 - 15 december 2026'=>'Voorne aan Zee',
];
$sources['knmi']['topic_landings']=['https://www.knmi.nl/over-het-knmi/nieuws?page=3','https://www.knmi.nl/over-het-knmi/nieuws?page=4','https://www.knmi.nl/over-het-knmi/nieuws?page=6','https://www.knmi.nl/over-het-knmi/nieuws?page=7'];
$sources['knmi']['topic_landing_limit']=12;
$sources['knmi']['regional_title_places']=[
    'Internationale erkenning voor KNMI-meetstations'=>['Den Helder','Tynaarlo','Beek','Vlissingen'],
    'KNMI waarschuwt vanaf november gerichter voor gevaarlijk weer'=>['Flevoland','Friesland'],
    'Open dag 2026: van weerballon tot seismoselfie'=>'De Bilt',
    'Nieuwe stormnamen voor seizoen 2026-2027'=>'Groningen',
    'Noordzee was niet eerder zo warm'=>'Zuid-Holland',
];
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
    'https://journals.plos.org/plosone/browse/games?resultView=list',
    'https://journals.plos.org/plosone/browse/sports?resultView=list',
];
$sources['govuk']=[
    'automatic'=>true,'name'=>'GOV.UK','hosts'=>['www.gov.uk'],'paths'=>['/government/news/'],
    'landing'=>'https://www.gov.uk/api/search.json','editorial_markup'=>'govuk',
    'organisations'=>['environment-agency','department-for-energy-security-and-net-zero','department-for-digital-culture-media-and-sport','department-for-culture-media-and-sport'],
    'gaming_organisation'=>'department-for-digital-culture-media-and-sport',
    'license'=>'Open Government Licence v3.0','license_url'=>'https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/',
    'policy'=>'https://www.gov.uk/help/reuse-govuk-content','credit'=>'Contains public sector information licensed under the Open Government Licence v3.0.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-01','author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
foreach ([
    'uk-sport'=>'UK Sport',
    'sport-england'=>'Sport England',
    'arts-council-england'=>'Arts Council England',
    'historic-england'=>'Historic England',
    'natural-england'=>'Natural England',
    'department-for-science-innovation-and-technology'=>'Department for Science, Innovation and Technology',
] as $organisation=>$name) {
    $sources[$organisation]=array_replace($sources['govuk'],[
        'name'=>$name,'organisations'=>[$organisation],'gaming_organisation'=>null,'reviewed'=>'2026-12-05',
    ]);
}
foreach ([
    'active-travel-england'=>'Active Travel England',
    'great-british-energy'=>'Great British Energy',
    'ofgem'=>'Ofgem',
    'mining-remediation-authority'=>'Mining Remediation Authority',
    'national-energy-system-operator'=>'National Energy System Operator',
    'office-for-zero-emission-vehicles'=>'Office for Zero Emission Vehicles',
    'nuclear-decommissioning-authority'=>'Nuclear Decommissioning Authority',
    'marine-management-organisation'=>'Marine Management Organisation',
] as $organisation=>$name) {
    $sources[$organisation]=array_replace($sources['govuk'],[
        'name'=>$name,'organisations'=>[$organisation],'gaming_organisation'=>null,
        'category'=>'energy','reviewed'=>'2026-12-10',
    ]);
}
$sources['department-for-transport-clean-transport']=array_replace($sources['govuk'],[
    'name'=>'Department for Transport','organisations'=>['department-for-transport'],'gaming_organisation'=>null,
    'search_term'=>'zero emission transport','category'=>'energy','reviewed'=>'2026-12-10',
]);
$sources['ukri-renewable-energy']=array_replace($sources['govuk'],[
    'name'=>'UK Research and Innovation','organisations'=>['uk-research-and-innovation'],'gaming_organisation'=>null,
    'search_term'=>'renewable energy','category'=>'energy','reviewed'=>'2026-12-10',
]);
$sources['cefas-sustainable-fisheries']=array_replace($sources['govuk'],[
    'name'=>'Centre for Environment, Fisheries and Aquaculture Science',
    'organisations'=>['centre-for-environment-fisheries-and-aquaculture-science'],'gaming_organisation'=>null,
    'search_term'=>'sustainable fisheries','category'=>'energy','reviewed'=>'2026-12-12',
]);
$sources['frontiers-computer-science']=[
    'automatic'=>true,'name'=>'Frontiers in Computer Science','hosts'=>['www.frontiersin.org'],
    'paths'=>['/journals/computer-science/articles/10.3389/fcomp.','/articles/10.3389/fcomp.'],
    'feed'=>'https://www.frontiersin.org/journals/computer-science/rss','editorial_markup'=>'frontiers',
    'policy'=>'https://www.frontiersin.org/journals/computer-science/for-authors/author-guidelines',
    'license'=>'Per artikel','commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-01',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['gamesphere']=[
    'automatic'=>true,'name'=>'GameSphere Magazine','hosts'=>['gamespheremagazine.com'],'paths'=>['/20'],
    'feed'=>'https://gamespheremagazine.com/feed/','editorial_markup'=>'gamesphere',
    'policy'=>'https://gamespheremagazine.com/content-license/',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-01',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['game-preservation-society']=[
    'automatic'=>true,'name'=>'Game Preservation Society','hosts'=>['www.gamepres.org'],'paths'=>['/en/20'],
    'feed'=>'https://www.gamepres.org/en/feed/','editorial_markup'=>'game-preservation-society',
    'policy'=>'https://www.gamepres.org/en/media/contents/citation/',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['creative-commons-open-culture']=[
    'automatic'=>true,'name'=>'Creative Commons','hosts'=>['creativecommons.org'],'paths'=>['/20'],
    'feed'=>'https://creativecommons.org/category/open-culture/feed/','editorial_markup'=>'creative-commons-open-culture',
    'policy'=>'https://creativecommons.org/terms/',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['library-of-congress']=[
    'automatic'=>true,'name'=>'Library of Congress','hosts'=>['blogs.loc.gov'],'paths'=>['/loc/20'],
    'feed'=>'https://blogs.loc.gov/loc/feed/','editorial_markup'=>'library-of-congress',
    'policy'=>'https://blogs.loc.gov/about/',
    'license'=>'Library of Congress staff blog reuse policy','license_url'=>'https://blogs.loc.gov/about/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['agencia-sinc']=[
    'automatic'=>true,'name'=>'Agencia SINC','hosts'=>['www.agenciasinc.es'],'paths'=>['/Noticias/'],
    'landing'=>'https://www.agenciasinc.es/','editorial_markup'=>'agencia-sinc',
    'policy'=>'https://www.agenciasinc.es/Sobre-SINC/Licencia-CC',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'es','no_endorsement'=>true,
];
$sources['uit-septentrio']=[
    'automatic'=>true,'name'=>'Septentrio Academic Publishing (UiT)','hosts'=>['eludamos.org'],
    'paths'=>['/index.php/eludamos/article/view/'],'feed'=>'https://eludamos.org/index.php/eludamos/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Eludamos: Journal for Computer Game Culture','category'=>'games',
    'policy'=>'https://eludamos.org/index.php/eludamos',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['ren-press']=[
    'automatic'=>true,'name'=>'REN Press','hosts'=>['renpress.it'],
    'paths'=>['/index.php/gsdj/en/article/view/'],'feed'=>'https://renpress.it/index.php/gsdj/en/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'ITALIAN JOURNAL OF HEALTH EDUCATION, SPORT AND INCLUSIVE DIDACTICS',
    'journal_language_prefix'=>'/index.php/gsdj/en/','journal_canonical_prefix'=>'/index.php/gsdj/',
    'journal_title_filter'=>'/\b(?:sport\w*|physical education|physical activity|physical literacy|motor skills|athlet\w*)\b/iu',
    'category'=>'sport','policy'=>'https://renpress.it/index.php/gsdj/en',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['vilnius-university-press']=[
    'automatic'=>true,'name'=>'Vilnius University Press','hosts'=>['www.zurnalai.vu.lt'],
    'paths'=>['/IM/en/article/view/'],'landing'=>'https://www.zurnalai.vu.lt/IM/en/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Information & Media',
    'journal_language_prefix'=>'/IM/en/','journal_canonical_prefix'=>'/IM/',
    'journal_issue_prefix'=>'/IM/en/issue/view/','journal_citation_required'=>true,
    'category'=>'media','policy'=>'https://www.zurnalai.vu.lt/IM/en/journalpolicy',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['rr-publications']=[
    'automatic'=>true,'name'=>'RR Publications – Journal of ROL Sport Sciences','hosts'=>['rrpubs.com'],
    'paths'=>['/index.php/rol/article/view/'],'feed'=>'https://rrpubs.com/index.php/rol/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal of ROL Sport Sciences','journal_english_metadata'=>true,
    'category'=>'sport','policy'=>'https://rrpubs.com/index.php/rol/licensing',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['nz-conservation']=[
    'automatic'=>true,'name'=>'Department of Conservation (NZ)','hosts'=>['www.doc.govt.nz'],
    'paths'=>['/news/media-releases/'],'landing'=>'https://www.doc.govt.nz/news/media-releases/',
    'editorial_markup'=>'nz-conservation','category'=>'nature',
    'policy'=>'https://www.doc.govt.nz/footer-links/copyright','credit'=>'Source: Department of Conservation (NZ)',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['uk-space-agency']=[
    'automatic'=>true,'name'=>'UK Space Agency','hosts'=>['space.blog.gov.uk'],'paths'=>['/20'],
    'landing'=>'https://space.blog.gov.uk/','editorial_markup'=>'govuk-staff-blog',
    'staff_author_url'=>'https://space.blog.gov.uk/author/uk-space-agency/','category'=>'science',
    'policy'=>'https://www.gov.uk/help/reuse-govuk-content',
    'license'=>'Open Government Licence v3.0','license_url'=>'https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/',
    'credit'=>'Contains public sector information from the UK Space Agency licensed under the Open Government Licence v3.0.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['department-for-education'] = array_replace($sources['uk-space-agency'],[
    'name'=>'Department for Education','hosts'=>['educationhub.blog.gov.uk'],
    'landing'=>'https://educationhub.blog.gov.uk/category/school-sport/',
    'staff_author_url'=>'https://educationhub.blog.gov.uk/author/gneophytou/',
    'staff_blog_category_url'=>'https://educationhub.blog.gov.uk/category/school-sport/',
    'category'=>'sport',
    'credit'=>'Contains public sector information from the Department for Education licensed under the Open Government Licence v3.0.',
]);
$sources['defra-environment'] = array_replace($sources['uk-space-agency'],[
    'name'=>'Department for Environment, Food & Rural Affairs','hosts'=>['defraenvironment.blog.gov.uk'],
    'landing'=>'https://defraenvironment.blog.gov.uk/author/environmental-team/',
    'staff_author_url'=>'https://defraenvironment.blog.gov.uk/author/environmental-team/',
    'category'=>'nature',
    'credit'=>'Contains public sector information from Defra licensed under the Open Government Licence v3.0.',
]);
$sources['marine-management-organisation'] = array_replace($sources['uk-space-agency'],[
    'name'=>'Marine Management Organisation','hosts'=>['marinedevelopments.blog.gov.uk'],
    'landing'=>'https://marinedevelopments.blog.gov.uk/author/adam-tillotson-regulatory-reform-unit-manager/',
    'staff_author_url'=>'https://marinedevelopments.blog.gov.uk/author/adam-tillotson-regulatory-reform-unit-manager/',
    'category'=>'nature',
    'credit'=>'Contains public sector information from the Marine Management Organisation licensed under the Open Government Licence v3.0.',
]);
$sources['forestry-commission'] = array_replace($sources['uk-space-agency'],[
    'name'=>'Forestry Commission','hosts'=>['forestrycommission.blog.gov.uk'],
    'landing'=>'https://forestrycommission.blog.gov.uk/author/neil-riddle/',
    'staff_author_url'=>'https://forestrycommission.blog.gov.uk/author/neil-riddle/',
    'category'=>'nature',
    'credit'=>'Contains public sector information from the Forestry Commission licensed under the Open Government Licence v3.0.',
]);
$sources['mhclg'] = array_replace($sources['uk-space-agency'],[
    'name'=>'Ministry of Housing, Communities and Local Government','hosts'=>['mhclgdigital.blog.gov.uk'],
    'landing'=>'https://mhclgdigital.blog.gov.uk/author/sian-goodwin-senior-content-designer/',
    'staff_author_url'=>'https://mhclgdigital.blog.gov.uk/author/sian-goodwin-senior-content-designer/',
    'category'=>'people',
    'credit'=>'Contains public sector information from the Ministry of Housing, Communities and Local Government licensed under the Open Government Licence v3.0.',
]);
$sources['byteis-games']=[
    'automatic'=>true,'name'=>'Byteis – Game Innovation and Creative Industries','hosts'=>['ojs.gamedev.science'],
    'paths'=>['/index.php/GIKI/article/view/'],'feed'=>'https://ojs.gamedev.science/index.php/GIKI/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Геймификация, игры, креативные индустрии',
    'category'=>'games','policy'=>'https://gamedevscience.ru/index-en.html',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'ru','no_endorsement'=>true,
];
$sources['scottish-government']=[
    'automatic'=>true,'name'=>'Scottish Government','hosts'=>['www.gov.scot'],'paths'=>['/news/'],
    'landing'=>'https://www.gov.scot/news/?topic=arts-culture-and-sport','editorial_markup'=>'scottish-government',
    'policy'=>'https://www.gov.scot/crown-copyright/',
    'license'=>'Open Government Licence v3.0','license_url'=>'https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/',
    'credit'=>'Contains Scottish Government information licensed under the Open Government Licence v3.0.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['360info']=[
    'automatic'=>true,'name'=>'360info','hosts'=>['360info.org'],'paths'=>['/'],
    'feed'=>'https://360info.org/feed/','editorial_markup'=>'360info',
    'policy'=>'https://360info.org/how-to-use-our-content/',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'credit'=>'Oorspronkelijk gepubliceerd onder Creative Commons door 360info. Samengevat en vertaald door Jouw Lichtpuntjes (with 360info).',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['balkanistic-worlds']=[
    'automatic'=>true,'name'=>'Balkanistic Worlds Publishing House','hosts'=>['journal.balkanistica.com'],
    'paths'=>['/index.php/journal/en/article/view/'],
    'feed'=>'https://journal.balkanistica.com/index.php/journal/en/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'BALKANISTIC WORLDS',
    'journal_language_prefix'=>'/index.php/journal/en/','journal_canonical_prefix'=>'/index.php/journal/',
    'journal_title_filter'=>'/\b(?:cinema|film|photography|literature|theatre|music|folk|heritage|museum)\b/iu',
    'category'=>'media','policy'=>'https://journal.balkanistica.com/index.php/journal/bg/copyright-licensing',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['balkan-diskurs']=[
    'automatic'=>true,'name'=>'Balkan Diskurs','hosts'=>['balkandiskurs.com'],'paths'=>['/en/20'],
    'feed'=>'https://balkandiskurs.com/en/category/art/feed/','editorial_markup'=>'balkan-diskurs','category'=>'media',
    'policy'=>'https://balkandiskurs.com/en/republishing-guidelines/',
    'license'=>'CC BY 3.0','license_url'=>'https://creativecommons.org/licenses/by/3.0/',
    'credit'=>'Oorspronkelijk gepubliceerd door Balkan Diskurs. Samengevat en vertaald door Jouw Lichtpuntjes.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['editora-recima21-sport']=[
    'automatic'=>true,'name'=>'Editora Recima21','hosts'=>['rcpef.org'],
    'paths'=>['/cpef/en/article/view/'],'feed'=>'https://rcpef.org/cpef/en/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Coleção Pesquisa em Educação Física',
    'journal_language_prefix'=>'/cpef/en/','journal_canonical_prefix'=>'/cpef/',
    'journal_english_metadata'=>true,
    'journal_title_filter'=>'/\b(?:sport\w*|physical education|educação física|tennis|soccer|football|futebol|esporte\w*|esportiv\w*)\b/iu',
    'category'=>'sport','policy'=>'https://rcpef.org/cpef/en/about',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['university-valladolid-sport']=[
    'automatic'=>true,'name'=>'Ediciones Universidad de Valladolid','hosts'=>['revistas.uva.es'],
    'paths'=>['/index.php/agora/en/article/view/'],'landing'=>'https://revistas.uva.es/index.php/agora/en/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Ágora para la Educación Física y el Deporte',
    'journal_language_prefix'=>'/index.php/agora/en/','journal_canonical_prefix'=>'/index.php/agora/',
    'journal_issue_prefix'=>'/index.php/agora/en/issue/view/',
    'category'=>'sport','policy'=>'https://revistas.uva.es/index.php/agora/en/about',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'es','journal_require_language'=>true,'no_endorsement'=>true,
];
$sources['luanti-blog']=[
    'automatic'=>true,'name'=>'Luanti Blog','hosts'=>['blog.luanti.org'],'paths'=>['/20'],
    'feed'=>'https://blog.luanti.org/feed.rss','editorial_markup'=>'luanti-blog','category'=>'games',
    'policy'=>'https://blog.luanti.org/about/',
    'license'=>'MIT','license_url'=>'https://github.com/luanti-org/blog/blob/master/LICENSE.txt',
    'credit'=>'Copyright 2022 rubenwardy, MisterE, and contributors. Oorspronkelijk gepubliceerd op het Luanti Blog.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['godot-engine-news']=[
    'automatic'=>true,'name'=>'Godot Engine','hosts'=>['godotengine.org'],'paths'=>['/article/'],
    'feed_hosts'=>['raw.githubusercontent.com'],'feed'=>'https://godotengine.org/rss.xml',
    'landing'=>'https://godotengine.org/blog/showcase/',
    'topic_landings'=>['https://godotengine.org/blog/events/'],'topic_landing_limit'=>5,
    'editorial_markup'=>'godot-news','category'=>'games',
    'policy'=>'https://contributing.godotengine.org/en/latest/development/other/website.html',
    'license'=>'MIT','license_url'=>'https://github.com/godotengine/godot-website/blob/master/LICENSE.txt',
    'credit'=>'Copyright (c) 2017-present Godot Engine contributors. Oorspronkelijk gepubliceerd door Godot Engine.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['bevy-engine-news']=[
    'automatic'=>true,'name'=>'Bevy Engine','hosts'=>['bevy.org'],'paths'=>['/news/'],
    'feed_hosts'=>['raw.githubusercontent.com'],'landing'=>'https://bevy.org/news/',
    'editorial_markup'=>'bevy-news','category'=>'games',
    'policy'=>'https://bevy.org/learn/contribute/introduction/',
    'license'=>'MIT','license_url'=>'https://github.com/bevyengine/bevy-website/blob/main/LICENSE',
    'credit'=>'Copyright (c) 2020 Bevy Engine. Oorspronkelijk gepubliceerd door Bevy Engine.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['stride-engine-news']=[
    'automatic'=>true,'name'=>'Stride Game Engine','hosts'=>['www.stride3d.net'],'paths'=>['/blog/'],
    'feed_hosts'=>['raw.githubusercontent.com'],'feed'=>'https://www.stride3d.net/feed.xml',
    'editorial_markup'=>'stride-news','category'=>'games',
    'policy'=>'https://github.com/stride3d/stride-website',
    'license'=>'MIT','license_url'=>'https://github.com/stride3d/stride-website/blob/master/LICENSE.md',
    'credit'=>'Copyright (c) 2022 Stride Contributors. Oorspronkelijk gepubliceerd door Stride Game Engine.',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['press-start-game-studies']=[
    'automatic'=>true,'name'=>'Press Start (Matthew Barr, University of Glasgow)','hosts'=>['press-start.gla.ac.uk'],
    'paths'=>['/article/view/'],'landing'=>'https://press-start.gla.ac.uk/issue/archive.html',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Press Start','journal_static_export'=>true,
    'journal_canonical_prefix'=>'/press-start/','journal_issue_prefix'=>'/issue/view/',
    'category'=>'games','policy'=>'https://press-start.gla.ac.uk/about.html',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];
$sources['ibero-ciencias-games']=[
    'automatic'=>true,'name'=>'Ibero Ciencias / Redilat','hosts'=>['revistaiberociencias.org'],
    'paths'=>['/index.php/multidisciplinar/article/view/'],
    'landing'=>'https://revistaiberociencias.org/index.php/multidisciplinar/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Ibero Ciencias - Revista Científica y Académica',
    'journal_issue_prefix'=>'/index.php/multidisciplinar/issue/view/',
    'journal_title_filter'=>'/\b(?:video[ -]?games?|videogames?|videojuegos?|gaming|gameplay|esports)\b/iu',
    'category'=>'games','policy'=>'https://revistaiberociencias.org/index.php/multidisciplinar/about',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];
$sources['universidade-federal-paraiba-media']=[
    'automatic'=>true,'name'=>'Universidade Federal da Paraíba','hosts'=>['periodicos.ufpb.br'],
    'paths'=>['/index.php/ies/en/article/view/'],'landing'=>'https://periodicos.ufpb.br/index.php/ies/en/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Informação & Sociedade',
    'journal_language_prefix'=>'/index.php/ies/en/','journal_canonical_prefix'=>'/index.php/ies/',
    'journal_issue_prefix'=>'/index.php/ies/en/issue/view/',
    'journal_visible_publication_date'=>true,'journal_english_metadata'=>true,
    'journal_title_filter'=>'/\b(?:museums?|museus?|heritage|patrim[oô]nio|exhibitions?|exposiç(?:ão|ões)|literatur[ae]|storytelling|media literacy)\b/iu',
    'category'=>'media','policy'=>'https://periodicos.ufpb.br/index.php/ies/en/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['ceeinter-school-sport']=[
    'automatic'=>true,'name'=>'CEEINTER','hosts'=>['revistas.ceeinter.com.br'],
    'paths'=>['/revistadeestudosinterdisciplinar/en/article/view/'],
    'landing'=>'https://revistas.ceeinter.com.br/revistadeestudosinterdisciplinar/en/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'REVISTA DE ESTUDOS INTERDISCIPLINARES',
    'journal_language_prefix'=>'/revistadeestudosinterdisciplinar/en/','journal_canonical_prefix'=>'/revistadeestudosinterdisciplinar/',
    'journal_issue_prefix'=>'/revistadeestudosinterdisciplinar/en/issue/view/','journal_issue_count'=>5,
    'journal_title_filter'=>'/\b(?:volleyball|voleibol|football|futebol|tennis|tênis|handball|handebol|esporte escolar|school sports?)\b/iu',
    'category'=>'sport','policy'=>'https://revistas.ceeinter.com.br/revistadeestudosinterdisciplinar/en/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['bentham-open-sports']=[
    'automatic'=>true,'name'=>'Bentham Open','hosts'=>['www.opensportssciencesjournal.com'],
    'paths'=>['/VOLUME/'],'landing'=>'https://www.opensportssciencesjournal.com/VOLUME/',
    'editorial_markup'=>'bentham-sports','category'=>'sport',
    'policy'=>'https://www.opensportssciencesjournal.com/',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['porcelain-publishing-media']=[
    'automatic'=>true,'name'=>'Porcelain Publishing International','hosts'=>['www.ppipress.com'],
    'paths'=>['/journal/IVC/'],'landing'=>'https://www.ppipress.com/journal/IVC/articles/current_issue',
    'editorial_markup'=>'porcelain-media','category'=>'media',
    'policy'=>'https://www.ppipress.com/journal/IVC/about/overview',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['claec-school-sport']=[
    'automatic'=>true,'name'=>'Centro Latino-Americano de Estudos em Cultura (CLAEC)','hosts'=>['periodicos.claec.org'],
    'paths'=>['/relacult/es/article/view/'],'landing'=>'https://periodicos.claec.org/relacult/es/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'RELACult - Revista Latino-Americana de Estudos em Cultura e Sociedade',
    'journal_language_prefix'=>'/relacult/es/','journal_canonical_prefix'=>'/relacult/',
    'journal_issue_prefix'=>'/relacult/es/issue/view/','journal_english_metadata'=>true,
    'journal_title_filter'=>'/\b(?:sport\w*|deport\w*|esport\w*|futebol|fútbol|football|educaç(?:ão|oes) física|educación física)\b/iu',
    'category'=>'sport','policy'=>'https://periodicos.claec.org/relacult/es/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['unijui-education-games']=[
    'automatic'=>true,'name'=>'Editora Unijuí','hosts'=>['www.revistas.unijui.edu.br'],
    'paths'=>['/contextoeducacao/pt_BR/article/view/'],'landing'=>'https://www.revistas.unijui.edu.br/contextoeducacao/pt_BR/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Revista Contexto & Educação',
    'journal_language_prefix'=>'/contextoeducacao/pt_BR/','journal_canonical_prefix'=>'/contextoeducacao/',
    'journal_issue_prefix'=>'/contextoeducacao/pt_BR/issue/view/',
    'journal_title_filter'=>'/\b(?:RPG|videojogos?|videogames?|video games?|jogos? digitais?|digital games?)\b/iu',
    'category'=>'games','policy'=>'https://www.revistas.unijui.edu.br/contextoeducacao/pt_BR/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'pt-BR','journal_require_language'=>true,'no_endorsement'=>true,
];
$sources['mahadewa-university-sport']=[
    'automatic'=>true,'name'=>'Universitas PGRI Mahadewa Indonesia','hosts'=>['ojs.mahadewa.ac.id'],
    'paths'=>['/index.php/ijed/article/view/'],'landing'=>'https://ojs.mahadewa.ac.id/index.php/ijed/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Indonesian Journal of Educational Development (IJED)',
    'journal_issue_prefix'=>'/index.php/ijed/issue/view/','journal_issue_count'=>5,
    'journal_title_filter'=>'/\b(?:sport|sports|physical education)\b/iu',
    'category'=>'sport','policy'=>'https://ojs.mahadewa.ac.id/index.php/ijed/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['journal-of-education-culture-and-society-games']=[
    'automatic'=>true,'name'=>'Journal of Education Culture and Society','hosts'=>['www.jecs.pl'],
    'paths'=>['/index.php/jecs/article/view/'],'landing'=>'https://www.jecs.pl/index.php/jecs/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal of Education Culture and Society',
    'journal_issue_prefix'=>'/index.php/jecs/issue/view/',
    'journal_title_filter'=>'/\b(?:video games?|videogames?|gaming|esports)\b/iu',
    'category'=>'games','policy'=>'https://www.jecs.pl/index.php/jecs/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['socine-documentary']=[
    'automatic'=>true,'name'=>'Sociedade Brasileira de Estudos de Cinema e Audiovisual','hosts'=>['rebeca.socine.org.br'],
    'paths'=>['/1/article/view/'],'landing'=>'https://rebeca.socine.org.br/1/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Rebeca - Revista Brasileira de Estudos de Cinema e Audiovisual',
    'journal_issue_prefix'=>'/1/issue/view/',
    'category'=>'media','policy'=>'https://rebeca.socine.org.br/1/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['federal-ceara-film']=[
    'automatic'=>true,'name'=>'Universidade Federal do Ceará','hosts'=>['periodicos.ufc.br'],
    'paths'=>['/passagens/article/view/'],'landing'=>'https://periodicos.ufc.br/passagens/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Passagens: Revista do Programa de Pós-Graduação em Comunicação da Universidade Federal do Ceará',
    'journal_issue_prefix'=>'/passagens/issue/view/',
    'category'=>'media','policy'=>'https://periodicos.ufc.br/passagens/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['panamericana-cinema']=[
    'automatic'=>true,'name'=>'Universidad Panamericana','hosts'=>['revistas.up.edu.mx'],
    'paths'=>['/rpc/en/article/view/'],'feed'=>'https://revistas.up.edu.mx/rpc/en/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Revista Panamericana de Comunicación',
    'journal_language_prefix'=>'/rpc/en/','journal_canonical_prefix'=>'/rpc/',
    'category'=>'media','policy'=>'https://revistas.up.edu.mx/rpc/en/about',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];

$sources['ufmg-book-media']=[
    'automatic'=>true,'name'=>'Universidade Federal de Minas Gerais','hosts'=>['periodicos.ufmg.br'],
    'paths'=>['/index.php/textolivre/article/view/'],'landing'=>'https://periodicos.ufmg.br/index.php/textolivre/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Texto Livre',
    'journal_issue_prefix'=>'/index.php/textolivre/issue/view/','journal_issue_count'=>5,
    'journal_title_filter'=>'/\b(?:booktok|booktube|bookstagram|literatur\w*|reading|leitura)\b/iu',
    'category'=>'media','policy'=>'https://periodicos.ufmg.br/index.php/textolivre/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['rsd-games']=[
    'automatic'=>true,'name'=>'Research, Society and Development','hosts'=>['rsdjournal.org'],
    'paths'=>['/rsd/article/view/'],'landing'=>'https://rsdjournal.org/rsd/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Research, Society and Development',
    'journal_issue_prefix'=>'/rsd/issue/view/','journal_issue_count'=>6,
    'journal_title_filter'=>'/\b(?:video gam\w*|videogames?|digital games?|jogos? digitais?|gaming|esports)\b/iu',
    'category'=>'games','policy'=>'https://rsdjournal.org/rsd/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];

$sources['jasdg-community-sport']=[
    'automatic'=>true,'name'=>'Journal for the Advancement of Sustainable Development Goals','hosts'=>['jasdg.com'],
    'paths'=>['/index.php/jasdg/article/view/'],'landing'=>'https://jasdg.com/index.php/jasdg/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal for the Advancement of Sustainable Development Goals',
    'journal_issue_prefix'=>'/index.php/jasdg/issue/view/',
    'journal_title_filter'=>'/\b(?:sport\w*|football|volleyball|basketball)\b/iu',
    'category'=>'sport','policy'=>'https://jasdg.com/index.php/jasdg/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['rijksdienst-cultureel-erfgoed']=[
    'automatic'=>true,'name'=>'Rijksdienst voor het Cultureel Erfgoed',
    'landing'=>'https://www.cultureelerfgoed.nl/actueel',
    'hosts'=>['www.cultureelerfgoed.nl'],'paths'=>['/actueel/nieuws/'],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'media',
    'regional_news_sitemaps'=>['https://www.cultureelerfgoed.nl/sitemap/2.xml','https://www.cultureelerfgoed.nl/sitemap/5.xml','https://www.cultureelerfgoed.nl/sitemap/6.xml','https://www.cultureelerfgoed.nl/sitemap/7.xml','https://www.cultureelerfgoed.nl/sitemap/9.xml','https://www.cultureelerfgoed.nl/sitemap/19.xml'],
    'regional_sitemap_terms'=>['erfgoed duurzaamheidsprijs 2026','winnaar monumententalentprijs 2026','3 van 2026','2 van 2026'],
    'regional_title_places'=>[
        'Reizende tentoonstelling loodisotopenproject van start'=>'Castricum',
        'Internationale samenwerking toekomst Atlantikwall versterkt'=>'Vlissingen',
        'Hengelo','Middeleeuwse IJsselkogge op transport naar Zwartsluis'=>['Zwartewaterland','Lelystad'],
        'Genomineerden Erfgoed Duurzaamheidsprijs 2026 bekend'=>['Groningen','Leiden','Utrecht','Zeist'],
        'Simone Nieuwenbroek is Monumententalent 2026'=>'Apeldoorn',
        'Tijdschrift 3 in 2026: Hoe je een kasteelruïne in stand houdt'=>'Gennep',
        'Een klassieke illusie in Friesland'=>'Friesland',
    ],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.cultureelerfgoed.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];

$sources['raad-volksgezondheid-samenleving']=[
    'automatic'=>true,'name'=>'Raad voor Volksgezondheid en Samenleving',
    'landing'=>'https://www.raadrvs.nl/actueel',
    'hosts'=>['www.raadrvs.nl'],'paths'=>['/actueel/nieuws/'],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.raadrvs.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];

$sources['inspectie-leefomgeving-transport']=[
    'automatic'=>true,'name'=>'Inspectie Leefomgeving en Transport',
    'landing'=>'https://www.ilent.nl/actueel',
    'hosts'=>['www.ilent.nl'],'paths'=>['/actueel/nieuws/'],
    'regional_news_sitemaps'=>['https://www.ilent.nl/sitemap/16.xml'],
    'regional_title_places'=>[
        'Regionale luchthavens bleven binnen geluidsnormen in 2025'=>['Lelystad','Beek (L.)','Rotterdam'],
    ],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'energy',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.ilent.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];

$sources['digitale-overheid']=[
    'automatic'=>true,'name'=>'Digitale Overheid','feed'=>'https://www.digitaleoverheid.nl/feed/',
    'hosts'=>['www.digitaleoverheid.nl'],'paths'=>['/nieuws/'],
    'editorial_markup'=>'digitale-overheid','category'=>'people','province_in_title'=>true,
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.digitaleoverheid.nl/copyright/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];

foreach ([
    'journal-circular-economy'=>['circulareconomyjournal.org','/ojs/JoCE','Journal of Circular Economy'],
    'sustainability-civil-engineering'=>['journalcendekia.com','/SICEJ','Sustainability in Civil Engineering Journal'],
    'sciencerise-clean-energy'=>['journal.eu-jr.eu','/sciencerise','ScienceRise'],
    'eureka-circular-construction'=>['eurekaoa.com','/index.php/8','Eureka Journal of Civil, Architecture and Urban Studies'],
    'darma-loka-community-recycling'=>['ejournal.unesa.ac.id','/index.php/darmaloka','Darma Loka Journal'],
    'csic-circular-materials'=>['materconstrucc.revistas.csic.es','/index.php/materconstrucc','Materiales de Construcción'],
    'pubmedia-circular-building'=>['journal.pubmedia.id','/index.php/civilengineering','Sustainable Civil Building Management and Engineering Journal'],
    'jeasd-clean-energy'=>['jeasd.uomustansiriyah.edu.iq','/index.php/jeasd','Journal of Engineering and Sustainable Development'],
    'jurutera-clean-energy'=>['ejurnalunsam.id','/index.php/jurutera','JURUTERA - Jurnal Umum Teknik Terapan'],
    'terys-circular-economy'=>['aldeser.org','/journals/index.php/TERYS','Tendencias en energías renovables y sustentabilidad'],
    'eco-welfare-circularity'=>['www.journal-iasssf.com','/index.php/JSSEW','Journal of Sustainability, Society, and Eco-Welfare'],
    'jamsi-community-recycling'=>['jamsi.jurnal-id.com','/index.php/jamsi','Jurnal Abdi Masyarakat Indonesia'],
    'ijrbs-circular-economy'=>['www.ssbfnet.com','/ojs/index.php/ijrbs','International Journal of Research in Business and Social Science (2147-4478)'],
    'jps-community-compost'=>['ejournal.jurnalpengabdiansosial.com','/index.php/jps','Jurnal Pengabdian Sosial'],
    'dinamika-community-compost'=>['publikasi.polije.ac.id','/j-dinamika','J-Dinamika : Jurnal Pengabdian Masyarakat'],
    'kolaboratif-community-compost'=>['journals.usm.ac.id','/index.php/KOLABORATIF','Jurnal Pengabdian KOLABORATIF'],
    'ranah-community-recycling'=>['jurnal.ranahresearch.com','/index.php/R2J','Ranah Research : Journal of Multidisciplinary Research and Development'],
    'recima21-recycling'=>['recima21.com.br','/recima21/en','RECIMA21 - Revista Científica Multidisciplinar - ISSN 2675-6218'],
    'gerenciamento-cidades-recycling'=>['publicacoes.amigosdanatureza.org.br','/index.php/gerenciamento_de_cidades/en','Revista Nacional de Gerenciamento de Cidades'],
] as $key=>[$host,$path,$title]) {
    $sources[$key]=[
        'automatic'=>true,'name'=>$title,'hosts'=>[$host],'paths'=>[$path.'/article/view/'],
        'landing'=>'https://'.$host.$path.'/issue/archive','journal_issue_prefix'=>$path.'/issue/view/',
        'editorial_markup'=>'open-journal-systems','journal_title'=>$title,
        'journal_title_filter'=>'/\b(?:circular\w*|recycl\w+|waste|solar|photovoltaic\w*|renewable\w*|sustainable|green building|energy efficiency|rainwater)\b/iu',
        'category'=>'energy','policy'=>'https://'.$host.$path.'/about/submissions',
        'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
        'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
        'author_required'=>true,'language'=>'en','no_endorsement'=>true,
    ];
}
$sources['terys-circular-economy']['language']='es';
$sources['jeasd-clean-energy']['feed']='https://jeasd.uomustansiriyah.edu.iq/index.php/jeasd/gateway/plugin/WebFeedGatewayPlugin/rss2';
$sources['jamsi-community-recycling']['language']='id';
$sources['darma-loka-community-recycling']['language']='id';
$sources['darma-loka-community-recycling']['journal_title_filter']='/\b(?:waste|sampah|kompos\w*|recycl\w+)\b/iu';
foreach (['recima21-recycling','gerenciamento-cidades-recycling'] as $key) {
    $sources[$key]['language']='pt';
    $sources[$key]['journal_title_filter']='/\b(?:compost\w*|recicl\w+|res[ií]duos?|recycl\w+|waste|circular\w*)\b/iu';
}
$sources['recima21-recycling']['journal_language_prefix']='/recima21/en/';
$sources['recima21-recycling']['journal_canonical_prefix']='/recima21/';
foreach (['jps-community-compost','dinamika-community-compost','kolaboratif-community-compost'] as $key) {
    $sources[$key]['language']='id';
    $sources[$key]['journal_title_filter']='/\b(?:kompos\w*|compost\w*|daur ulang|recycl\w+)\b/iu';
}
$sources['nsw-climate-energy']=[
    'automatic'=>true,'name'=>'NSW Climate and Energy Action','hosts'=>['www.energy.nsw.gov.au'],
    'paths'=>['/news/'],'landing'=>'https://www.energy.nsw.gov.au/media-centre',
    'editorial_markup'=>'nsw-climate-energy','category'=>'energy',
    'policy'=>'https://www.energy.nsw.gov.au/copyright',
    'credit'=>'© State of New South Wales and NSW Department of Climate Change, Energy, the Environment and Water',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['arena-renewable-energy']=[
    'automatic'=>true,'name'=>'Australian Renewable Energy Agency (ARENA)','hosts'=>['arena.gov.au'],
    'paths'=>['/news/'],'landing'=>'https://arena.gov.au/','editorial_markup'=>'arena','category'=>'energy',
    'license'=>'CC BY 2.5 Australia','license_url'=>'https://creativecommons.org/licenses/by/2.5/au/',
    'policy'=>'https://arena.gov.au/terms-of-use/','credit'=>'Australian Renewable Energy Agency (ARENA), Commonwealth of Australia',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['nederland-circulair-2050']=[
    'automatic'=>true,'name'=>'Nederland circulair in 2050','hosts'=>['www.nederlandcirculairin2050.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.nederlandcirculairin2050.nl/actueel',
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'energy',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.nederlandcirculairin2050.nl/service/copyright',
    'credit'=>'Nederland circulair in 2050, ministerie van Infrastructuur en Waterstaat',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['ienw-contact-duurzaamheid']=[
    'automatic'=>true,'name'=>'Ministerie van Infrastructuur en Waterstaat','hosts'=>['magazines-ienw.rijksoverheid.nl'],
    'paths'=>['/actueel/magazines/ienw-contact/'],'landing'=>'https://magazines-ienw.rijksoverheid.nl/actueel/magazines/ienw-contact',
    'journal_issue_prefix'=>'/actueel/magazines/ienw-contact/','editorial_markup'=>'ienw-magazine',
    'category'=>'energy','require_cc0_metadata'=>true,'license'=>'CC0 1.0',
    'license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/','policy'=>'https://magazines-ienw.rijksoverheid.nl/service/copyright',
    'credit'=>'Magazines ministerie van Infrastructuur en Waterstaat, IenW CONTACT',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['iplo-energiebesparing']=[
    'automatic'=>true,'name'=>'Informatiepunt Leefomgeving (IPLO)','hosts'=>['iplo.nl'],
    'paths'=>['/thema/energiebesparing/nieuws-energiebesparing/'],
    'landing'=>'https://iplo.nl/thema/energiebesparing/nieuws-energiebesparing/',
    'editorial_markup'=>'iplo','category'=>'energy',
    'license'=>'Hergebruikvoorwaarden IPLO','license_url'=>'https://iplo.nl/verantwoording/',
    'policy'=>'https://iplo.nl/verantwoording/','credit'=>'Bron: Informatiepunt Leefomgeving (IPLO)',
    'credit_retrieval_date'=>true,'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['nederlandse-emissieautoriteit']=[
    'automatic'=>true,'name'=>'Nederlandse Emissieautoriteit',
    'landing'=>'https://www.emissieautoriteit.nl/actueel',
    'hosts'=>['www.emissieautoriteit.nl'],'paths'=>['/actueel/nieuws/'],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'energy',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.emissieautoriteit.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];

$sources['acta-innovations-games']=[
    'automatic'=>true,'name'=>'Rotherham Academic Press – Acta Innovations','hosts'=>['actainnovations.com'],
    'paths'=>['/index.php/pub/article/view/'],'landing'=>'https://actainnovations.com/index.php/pub/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'ACTA INNOVATIONS','journal_axis_layout'=>true,
    'journal_issue_prefix'=>'/index.php/pub/issue/view/',
    'journal_title_filter'=>'/\b(?:video games?|videogames?|gaming|esports|play, culture and heritage)\b/iu',
    'category'=>'games','policy'=>'https://actainnovations.com/index.php/pub/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['scimago-infonomy']=[
    'automatic'=>true,'name'=>'Ediciones Profesionales de la Información – Infonomy','hosts'=>['infonomy.scimagoepi.com'],
    'paths'=>['/index.php/infonomy/en/article/view/'],
    'landing'=>'https://infonomy.scimagoepi.com/index.php/infonomy/en/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Infonomy',
    'journal_language_prefix'=>'/index.php/infonomy/en/','journal_canonical_prefix'=>'/index.php/infonomy/',
    'journal_issue_prefix'=>'/index.php/infonomy/en/issue/view/','journal_issue_count'=>6,
    'journal_title_filter'=>'/\b(?:cine(?:ma)?|film\w*|documental\w*|documentar\w*|media|periodismo|journalism)\b/iu',
    'category'=>'media','policy'=>'https://infonomy.scimagoepi.com/index.php/infonomy/en/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'es','no_endorsement'=>true,
];

$sources['federal-lavras-film']=[
    'automatic'=>true,'name'=>'Universidade Federal de Lavras','hosts'=>['cienciadainformacaoexpress.ufla.br'],
    'paths'=>['/index.php/revista/pt_BR/article/view/'],
    'landing'=>'https://cienciadainformacaoexpress.ufla.br/index.php/revista/pt_BR/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Ciência da Informação Express',
    'journal_language_prefix'=>'/index.php/revista/pt_BR/','journal_canonical_prefix'=>'/index.php/revista/',
    'journal_issue_prefix'=>'/index.php/revista/pt_BR/issue/view/',
    'journal_title_filter'=>'/\b(?:cinema\w*|film\w*|biblioteca\w*|librar\w*|patrim[oô]nio|museu\w*)\b/iu',
    'category'=>'media','policy'=>'https://cienciadainformacaoexpress.ufla.br/index.php/revista/pt_BR/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['nusantara-pgri-kediri-sport']=[
    'automatic'=>true,'name'=>'Universitas Nusantara PGRI Kediri','hosts'=>['jurnal.unpkediri.ac.id'],
    'paths'=>['/JSPG/article/view/'],'landing'=>'https://jurnal.unpkediri.ac.id/JSPG/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Jurnal Simki Postgraduate',
    'journal_issue_prefix'=>'/JSPG/issue/view/',
    'journal_title_filter'=>'/\b(?:volleyball|bola voli|badminton|sport\w*|olahraga|sepak bola|football)\b/iu',
    'category'=>'sport','policy'=>'https://jurnal.unpkediri.ac.id/JSPG/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'id','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['eureka-sport']=[
    'automatic'=>true,'name'=>'Eureka Open Access','hosts'=>['eurekaoa.com'],
    'paths'=>['/index.php/2/article/view/'],'landing'=>'https://eurekaoa.com/index.php/2/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Eureka Journal of Education & Learning Technologies',
    'journal_issue_prefix'=>'/index.php/2/issue/view/','journal_issue_count'=>7,
    'journal_title_filter'=>'/\b(?:volleyball|badminton|basketball|football|physical education)\b/iu',
    'category'=>'sport','policy'=>'https://eurekaoa.com/index.php/2/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['parana-state-music']=[
    'automatic'=>true,'name'=>'Universidade Estadual do Paraná','hosts'=>['periodicos.unespar.edu.br'],
    'paths'=>['/vortex/en/article/view/'],'landing'=>'https://periodicos.unespar.edu.br/vortex/en/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Revista Vórtex',
    'journal_language_prefix'=>'/vortex/en/','journal_canonical_prefix'=>'/vortex/',
    'journal_issue_prefix'=>'/vortex/en/issue/view/',
    'category'=>'media','policy'=>'https://periodicos.unespar.edu.br/vortex/en/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['santa-catarina-music']=[
    'automatic'=>true,'name'=>'Universidade do Estado de Santa Catarina','hosts'=>['revistas.udesc.br'],
    'paths'=>['/index.php/orfeu/pt_BR/article/view/'],'landing'=>'https://revistas.udesc.br/index.php/orfeu/pt_BR/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Orfeu',
    'journal_language_prefix'=>'/index.php/orfeu/pt_BR/','journal_canonical_prefix'=>'/index.php/orfeu/',
    'journal_issue_prefix'=>'/index.php/orfeu/pt_BR/issue/view/',
    'category'=>'media','policy'=>'https://revistas.udesc.br/index.php/orfeu/pt_BR/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['fundarte-music']=[
    'automatic'=>true,'name'=>'Fundação Municipal de Artes de Montenegro','hosts'=>['seer.fundarte.rs.gov.br'],
    'paths'=>['/RevistadaFundarte/pt_BR/article/view/'],
    'landing'=>'https://seer.fundarte.rs.gov.br/RevistadaFundarte/pt_BR/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Revista da FUNDARTE',
    'journal_language_prefix'=>'/RevistadaFundarte/pt_BR/','journal_canonical_prefix'=>'/RevistadaFundarte/',
    'journal_issue_prefix'=>'/RevistadaFundarte/pt_BR/issue/view/',
    'journal_title_filter'=>'/\b(?:m[uú]sica\w*|music\w*|arte\w*|dança|teatro|cinema)\b/iu',
    'category'=>'media','policy'=>'https://seer.fundarte.rs.gov.br/RevistadaFundarte/pt_BR/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];

$sources['lviv-state-sport']=[
    'automatic'=>true,'name'=>'Lviv State University of Physical Culture','hosts'=>['journals.ldufk.lviv.ua'],
    'paths'=>['/index.php/pahs/article/view/'],'landing'=>'https://journals.ldufk.lviv.ua/index.php/pahs/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Фізична активність, здоров’я і спорт',
    'journal_issue_prefix'=>'/index.php/pahs/issue/view/',
    'journal_title_filter'=>'/волейбол|баскетбол|футбол|плаванн|кросфіт|бадмінтон|теніс|легка атлетика/iu',
    'category'=>'sport','policy'=>'https://journals.ldufk.lviv.ua/index.php/pahs/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'uk','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['junior-academy-ukraine-games']=[
    'automatic'=>true,'name'=>'Junior Academy of Sciences of Ukraine','hosts'=>['snman.science'],
    'paths'=>['/index.php/sn/uk/article/view/'],'landing'=>'https://snman.science/index.php/sn/uk/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Наукові записки Малої академії наук України',
    'journal_language_prefix'=>'/index.php/sn/uk/','journal_canonical_prefix'=>'/index.php/sn/',
    'journal_issue_prefix'=>'/index.php/sn/uk/issue/view/','journal_issue_count'=>5,
    'journal_title_filter'=>'/гейміфікац|відеоігр|відеоігор|відеоігри|цифрові ігри/iu',
    'category'=>'games','policy'=>'https://snman.science/index.php/sn/uk/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'uk','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['ufms-parasport']=[
    'automatic'=>true,'name'=>'Universidade Federal de Mato Grosso do Sul','hosts'=>['periodicos.ufms.br'],
    'paths'=>['/index.php/persdia/article/view/'],'landing'=>'https://periodicos.ufms.br/index.php/persdia/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Perspectivas em Diálogo: Revista de Educação e Sociedade',
    'journal_issue_prefix'=>'/index.php/persdia/issue/view/',
    'journal_title_filter'=>'/\b(?:paral[ií]mpic\w*|para[- ]?pan[\p{L}-]*|paradesport\w*|esport\w*|educação física)\b/iu',
    'category'=>'sport','policy'=>'https://periodicos.ufms.br/index.php/persdia/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['omega-inclusive-sport']=[
    'automatic'=>true,'name'=>'Omega Journals','hosts'=>['omegajournals.org'],
    'paths'=>['/index.php/4/article/view/'],'landing'=>'https://omegajournals.org/index.php/4/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Omega Journal of Inclusive Education and Practice',
    'journal_section_layout'=>true,'journal_issue_prefix'=>'/index.php/4/issue/view/','journal_issue_count'=>8,
    'journal_title_filter'=>'/\b(?:athletics|sport\w*|physical education)\b/iu',
    'category'=>'sport','policy'=>'https://omegajournals.org/index.php/4/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['puc-sao-paulo-cinema']=[
    'automatic'=>true,'name'=>'Pontifícia Universidade Católica de São Paulo','hosts'=>['revistas.pucsp.br'],
    'paths'=>['/index.php/galaxia/article/view/'],'landing'=>'https://revistas.pucsp.br/index.php/galaxia/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'GALÁxIA - Revista Interdisciplinar de Comunicação e Cultura',
    'journal_issue_prefix'=>'/index.php/galaxia/issue/view/',
    'journal_title_filter'=>'/\b(?:cine\w*|film\w*|audiovisua\w*|document[aá]ri\w*)\b/iu',
    'category'=>'media','policy'=>'https://revistas.pucsp.br/index.php/galaxia/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['naples-fine-arts-blackout']=[
    'automatic'=>true,'name'=>'Accademia di Belle Arti di Napoli','hosts'=>['blackout.abana.it'],
    'paths'=>['/index.php/blackout/it/article/view/'],
    'landing'=>'https://blackout.abana.it/index.php/blackout/it/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'BLACKOUT. Cinema e altre visioni',
    'journal_language_prefix'=>'/index.php/blackout/it/','journal_canonical_prefix'=>'/index.php/blackout/',
    'journal_issue_prefix'=>'/index.php/blackout/it/issue/view/',
    'category'=>'media','policy'=>'https://blackout.abana.it/index.php/blackout/it/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'it','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['mmtc-animation']=[
    'automatic'=>true,'name'=>'Sekolah Tinggi Multi Media MMTC','hosts'=>['ojs.mmtc.ac.id'],
    'paths'=>['/index.php/jimk/article/view/'],'landing'=>'https://ojs.mmtc.ac.id/index.php/jimk/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Jurnal Ilmiah Multimedia dan Komunikasi',
    'journal_issue_prefix'=>'/index.php/jimk/issue/view/',
    'journal_title_filter'=>'/\b(?:film\w*|anima\w*|media|cinema\w*|multimedia)\b/iu',
    'category'=>'media','policy'=>'https://ojs.mmtc.ac.id/index.php/jimk/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];

$sources['journal-media-rights']=[
    'automatic'=>true,'name'=>'AOSIS – Journal of Media and Rights','hosts'=>['journalmediarights.org'],
    'paths'=>['/index.php/jmr/article/view/'],'feed'=>'https://journalmediarights.org/index.php/jmr/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal of Media and Rights','journal_aosis_layout'=>true,
    'category'=>'media','policy'=>'https://journalmediarights.org/index.php/jmr/pages/view/journal-information',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['pens-cultural-media']=[
    'automatic'=>true,'name'=>'Politeknik Elektronika Negeri Surabaya','hosts'=>['journals.pens.ac.id'],
    'paths'=>['/jmagic/article/view/'],'landing'=>'https://journals.pens.ac.id/jmagic/issue/archive',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal of Multimedia, Animation, Game, Interaction, and Creative',
    'journal_issue_prefix'=>'/jmagic/issue/view/',
    'journal_title_filter'=>'/\b(?:film\w*|anima\w*|media|cinema\w*|storytelling|cultural)\b/iu',
    'category'=>'media','policy'=>'https://journals.pens.ac.id/jmagic/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$sources['binus-game-art']=[
    'automatic'=>true,'name'=>'Journal of Games, Game Art, and Gamification','hosts'=>['journal.binus.ac.id'],
    'paths'=>['/index.php/jggag/article/view/'],'landing'=>'https://journal.binus.ac.id/index.php/jggag/issue/archive',
    'journal_issue_prefix'=>'/index.php/jggag/issue/view/',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal of Games, Game Art, and Gamification',
    'journal_dual_cc_by'=>true,'category'=>'games','policy'=>'https://journal.binus.ac.id/index.php/jggag/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
foreach ([
    'jupiter-games'=>['jurnal.polsri.ac.id','/index.php/jupiter','JUPITER: Jurnal Penelitian Ilmu dan Teknologi Komputer','id'],
    'tin-games'=>['ejurnal.seminar-id.com','/index.php/tin','TIN: Terapan Informatika Nusantara','id'],
    'jkpm-games'=>['newjournal.lppmunindra.ac.id','/index.php/jkpm','JKPM (Jurnal Kajian Pendidikan Matematika)','id'],
    'hydrogen-games'=>['e-journal.undikma.ac.id','/index.php/hydrogen','Hydrogen: Jurnal Kependidikan Kimia','id'],
    'sosialita-games'=>['journal.upy.ac.id','/index.php/sosialita','Jurnal Sosialita','id'],
    'jukanti-games'=>['ojs.cbn.ac.id','/index.php/jukanti','JUKANTI (Journal of Information Technology Education)','id'],
    'at-talim-games'=>['ejournal.uniib.ac.id','/index.php/attaklim',"AT TA'LIM : Jurnal Madrasah Ibtidaiyah",'id'],
    'uis-filosofia-games'=>['revistas.uis.edu.co','/index.php/revistafilosofiauis','Revista Filosofía UIS','es'],
    'pedagogy-games'=>['e-journal.my.id','/pedagogy','Pedagogy: Jurnal Pendidikan Matematika','id'],
    'jisbt-games'=>['journal.jci.co.id','/jisbt','Journal of Information Systems and Business Technology','id'],
    'emr-rs-games'=>['www.sbembrasil.org.br','/periodicos/index.php/EMR-RS','Educação Matemática em Revista - RS','pt'],
    'ijsis-games'=>['graspepress.com','/ijsis','International Journal of Sustainable and Integrated Studies','en'],
    'estudios-perspectivas-games'=>['estudiosyperspectivas.org','/index.php/EstudiosyPerspectivas','Estudios y Perspectivas  Revista Científica y Académica ','es'],
] as $key=>[$host,$path,$title,$language]) {
    $sources[$key]=[
        'automatic'=>true,'name'=>$title,'hosts'=>[$host],'paths'=>[$path.'/article/view/'],
        'landing'=>'https://'.$host.$path.'/issue/archive','journal_issue_prefix'=>$path.'/issue/view/',
        'editorial_markup'=>'open-journal-systems','journal_title'=>$title,
        'journal_title_filter'=>'/\b(?:games?|gaming|videogames?|gim|gimkit|permainan|gamifi[\p{L}]+|exergam\w+|videojuegos?|jogos?|minecraft)\b/iu',
        'category'=>'games','policy'=>'https://'.$host.$path.'/about/submissions',
        'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
        'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-10',
        'author_required'=>true,'language'=>$language,'no_endorsement'=>true,
    ];
}

$sources['interface-tecnologica-games']=array_replace($sources['emr-rs-games'],[
    'name'=>'Revista Interface Tecnológica','journal_title'=>'Revista Interface Tecnológica',
    'hosts'=>['revista.fatectq.edu.br'],'paths'=>['/interfacetecnologica/en/article/view/'],
    'landing'=>'https://revista.fatectq.edu.br/interfacetecnologica/en/issue/archive',
    'journal_issue_prefix'=>'/interfacetecnologica/en/issue/view/',
    'journal_language_prefix'=>'/interfacetecnologica/en/','journal_canonical_prefix'=>'/interfacetecnologica/',
    'policy'=>'https://revista.fatectq.edu.br/interfacetecnologica/en/about/submissions',
]);
$sources['ijins-games']=array_replace($sources['pedagogy-games'],[
    'name'=>'Indonesian Journal of Innovation Studies','journal_title'=>'Indonesian Journal of Innovation Studies',
    'hosts'=>['ijins.umsida.ac.id'],'paths'=>['/index.php/ijins/article/view/'],
    'landing'=>'https://ijins.umsida.ac.id/index.php/ijins/issue/archive',
    'feed'=>'https://ijins.umsida.ac.id/index.php/ijins/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'journal_issue_prefix'=>'/index.php/ijins/issue/view/',
    'journal_app_layout'=>true,'journal_english_metadata'=>true,'language'=>'en',
    'policy'=>'https://ijins.umsida.ac.id/index.php/ijins/about/submissions',
]);

$sources['makassar-state-university-sport']=[
    'automatic'=>true,'name'=>'Universitas Negeri Makassar','hosts'=>['competitor.ojsunm.ac.id'],
    'paths'=>['/index.php/competitor/article/view/'],
    'landing'=>'https://competitor.ojsunm.ac.id/index.php/competitor/issue/archive',
    'journal_issue_prefix'=>'/index.php/competitor/issue/view/','journal_issue_count'=>4,
    'journal_priority_issue'=>'https://competitor.ojsunm.ac.id/index.php/competitor/issue/view/9',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'COMPETITOR: Jurnal Pendidikan Kepelatihan Olahraga',
    'category'=>'sport','policy'=>'https://competitor.ojsunm.ac.id/index.php/competitor/about/submissions',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];

$openJournals=[
    'johmos-sport'=>[
        'name'=>'Prince Abubakar Audu University','base'=>'https://www.johmos.org.ng/index.php/johmos',
        'journal_title'=>'Journal of Health and Human Movement Studies','policy_path'=>'/about/submissions','journal_main_layout'=>true,
        'journal_title_filter'=>'/\b(?:sport\w*|coaching|football|volleyball|physical education)\b/iu',
    ],
    'surabaya-state-sport'=>[
        'name'=>'Universitas Negeri Surabaya','base'=>'https://journal.unesa.ac.id/index.php/jscpe',
        'journal_title'=>'Journal of Sports Coaching and Performance Education ','policy_path'=>'/about/submissions','language'=>'en',
    ],
    'danish-musicology'=>[
        'name'=>'Danish Musicological Society','base'=>'https://tidsskrift.dk/music',
        'journal_title'=>'Danish Journal of Musicology','policy_path'=>'/about/submissions','category'=>'media','language'=>'da','journal_require_language'=>false,
    ],
    'adolescencia-sport'=>[
        'name'=>'Adolescência e Saúde','base'=>'https://adolescenciaesaude.com/index.php/aes',
        'journal_title'=>'Adolescência e Saúde','policy_path'=>'/about/submissions',
        'journal_title_filter'=>'/\b(?:football|soccer|volleyball|sport\w*)\b/iu',
    ],
    'medan-state-university-sport'=>[
        'name'=>'Universitas Negeri Medan','base'=>'https://jurnal.unimed.ac.id/2012/index.php/jpor',
        'journal_title'=>'Jurnal Pedagogik Olahraga','policy_path'=>'/about/submissions',
    ],
    'academic-hub-games'=>[
        'name'=>'Academic Hub','base'=>'https://academichub.eu/CreativePerspectives/index.php/journal',
        'journal_title'=>'Journal of Creative Perspectives','policy_path'=>'/about/submissions','category'=>'games',
        'journal_title_filter'=>'/\b(?:video gam\w*|videogames?|digital games?|gaming|esports)\b/iu',
    ],
    'phedss-sport'=>[
        'name'=>'FIEPS Serbia – Physical Education and Sport Through The Centuries','base'=>'https://phedss.fsfv-pr.rs/index.php/phedss',
        'journal_title'=>'Physical Education and Sport Through The Centuries','policy_path'=>'/about/submissions',
    ],
    'sportif-bakis'=>[
        'name'=>'Sportif Bakış','base'=>'https://sportifbakis.com/index.php/pub',
        'journal_title'=>'Sportif Bakış: Spor ve Eğitim Bilimleri Dergisi','policy_path'=>'/copyright','journal_atlas_layout'=>true,
    ],
    'vilnius-tech-games'=>[
        'name'=>'Vilnius Gediminas Technical University','base'=>'https://journals.vilniustech.lt/index.php/CS',
        'journal_title'=>'Creativity Studies','policy_path'=>'/about/submissions','category'=>'games',
        'journal_title_filter'=>'/\b(?:video games?|videogames?|gaming|esports)\b/iu',
    ],
    'bhayangkara-jakarta-raya-university'=>[
        'name'=>'Universitas Bhayangkara Jakarta Raya','base'=>'https://ejurnal.ubharajaya.ac.id/index.php/JCESPORTS',
        'journal_title'=>'Journal Coaching Education Sports','policy_path'=>'/about/submissions',
    ],
    'universidad-de-la-frontera-sport'=>[
        'name'=>'Universidad de La Frontera','base'=>'https://redfisica.ufro.cl/index.php/redfisica',
        'journal_title'=>'Revista de Educación Física y Calidad de Vida','policy_path'=>'/about','language'=>'es',
    ],
    'universidad-de-jaen-jump'=>[
        'name'=>'Universidad de Jaén – JUMP','base'=>'https://revistaselectronicas.ujaen.es/index.php/JUMP',
        'journal_title'=>'JUMP','policy_path'=>'/about/submissions','feed_date_locale'=>'es','language'=>'es',
    ],
    'state-university-of-maringa-sport'=>[
        'name'=>'Universidade Estadual de Maringá','base'=>'https://www.periodicos.uem.br/ojs/index.php/RevEducFis',
        'journal_title'=>'Journal of Physical Education','policy_path'=>'/about','feed_date_locale'=>'pt',
        'journal_english_metadata'=>true,
    ],
    'media-digital-publikasi-culture'=>[
        'name'=>'Media Digital Publikasi',
        'base'=>'https://journal.mediadigitalpublikasi.com/index.php/athena',
        'journal_title'=>'Athena: Journal of Social, Culture and Society','policy_path'=>'/about','category'=>'media',
        'journal_title_filter'=>'/\b(?:arts?|artistic|music|ethnomusicology|folklore|heritage|cinema|film|theatre|museum|photography|literature)\b/iu',
    ],
    'asers-publishing-sport'=>[
        'name'=>'ASERS Publishing','base'=>'https://www.journals.aserspublishing.eu/jarsia',
        'journal_title'=>'Journal of Advanced Research in Sports: Interdisciplinary Approach','policy_path'=>'/about/submissions',
        'journal_require_language'=>false,
        'journal_license_notice'=>'/^Copyright\s*©\s*\d{4} The Author\(s\)\. Published by ASERS Publishing \d{4}\. This is an open access article distributed under the terms of CC-BY 4\.0 license\.$/uD',
    ],
    'iermakov-sport-pedagogy'=>[
        'name'=>'Sergii Iermakov – Pedagogy of Physical Culture and Sports',
        'base'=>'https://sportpedagogy.org.ua/index.php/ppcs',
        'journal_title'=>'Pedagogy of Physical Culture and Sports','policy_path'=>'/pages/view/ot-redakcii-e',
        'journal_english_metadata'=>true,
    ],
    'brazilian-computer-society-games'=>[
        'name'=>'Sociedade Brasileira de Computação',
        'base'=>'https://journals-sol.sbc.org.br/index.php/jis',
        'journal_title'=>'Journal on Interactive Systems','policy_path'=>'/about/submissions','category'=>'games',
        'journal_title_filter'=>'/\b(?:games?|gaming|gamification|gameplay|videogames?|videojogos?|jogos?(?: digitais?)?)\b/iu',
    ],
    'lithuanian-sports-university'=>[
        'name'=>'Lithuanian Sports University',
        'base'=>'https://journals.lsu.lt/baltic-journal-of-sport-health',
        'journal_title'=>'Baltic Journal of Sport and Health Sciences','policy_path'=>'/about',
    ],
    'federal-university-northern-tocantins'=>[
        'name'=>'Universidade Federal do Norte do Tocantins',
        'base'=>'https://periodicos.ufnt.edu.br/index.php/abeducacaofisica',
        'journal_title'=>'Brazilian Archives of Physical Education','policy_path'=>'/about','language'=>'pt',
    ],
    'jossa'=>[
        'name'=>'Journal of Sports Science Academy (JOSSA)',
        'base'=>'https://jossajournal.com/index.php/pub',
        'journal_title'=>'Journal of Sports Science Academy','policy_path'=>'/CopyrightPolicy',
    ],
    'skopje-university-sport'=>[
        'name'=>'Ss. Cyril and Methodius University in Skopje – Sport and Health',
        'base'=>'https://journal.pesh.mk/pesh',
        'journal_title'=>'Research in Physical Education, Sport and Health','policy_path'=>'/copyright_policy',
    ],
    'balikesir-university-sport'=>[
        'name'=>'Balıkesir University – Eurasian Journal of Sport Sciences and Education',
        'base'=>'https://ejsse.com/index.php/pub',
        'journal_title'=>'Eurasian Journal of Sport Sciences and Education','policy_path'=>'/about',
    ],
    'jakarta-state-university-media'=>[
        'name'=>'Universitas Negeri Jakarta – Communications',
        'base'=>'https://journal.unj.ac.id/unj/index.php/communications',
        'journal_title'=>'Communications','policy_path'=>'/about','category'=>'media',
    ],
    'edinburgh-university-forum'=>[
        'name'=>'University of Edinburgh – FORUM',
        'base'=>'https://journals.ed.ac.uk/forum',
        'journal_title'=>'FORUM: University of Edinburgh Postgraduate Journal of Culture & the Arts','policy_path'=>'/about','category'=>'media',
    ],
    'polish-academy-of-sciences-film'=>[
        'name'=>'Institute of Art, Polish Academy of Sciences – Kwartalnik Filmowy',
        'base'=>'https://czasopisma.ispan.pl/index.php/kf',
        'journal_title'=>'Kwartalnik Filmowy','policy_path'=>'/about','category'=>'media','language'=>'pl',
        'polish_film_layout'=>true,
    ],
    'adam-mickiewicz-university-film'=>[
        'name'=>'Adam Mickiewicz University – Images',
        'base'=>'https://pressto.amu.edu.pl/index.php/i',
        'journal_title'=>'Images. The International Journal of European Film, Performing Arts and Audiovisual Communication',
        'policy_path'=>'/index','category'=>'media','language'=>'pl',
    ],
];
foreach ($openJournals as $key=>$journal) {
    $base=$journal['base'];
    $sources[$key]=[
        'automatic'=>true,'name'=>$journal['name'],'hosts'=>[parse_url($base,PHP_URL_HOST)],
        'paths'=>[parse_url($base,PHP_URL_PATH).'/article/view/'],'feed'=>$base.'/gateway/plugin/WebFeedGatewayPlugin/rss2',
        'editorial_markup'=>'open-journal-systems','journal_title'=>$journal['journal_title'],
        'category'=>$journal['category']??'sport','policy'=>$base.$journal['policy_path'],
        'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
        'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-05',
        'author_required'=>true,'language'=>$journal['language']??'en','journal_require_language'=>$journal['journal_require_language']??true,'no_endorsement'=>true,
    ]+array_intersect_key($journal,['polish_film_layout'=>true,'journal_title_filter'=>true,'journal_english_metadata'=>true,'journal_license_notice'=>true,'feed_date_locale'=>true,'journal_atlas_layout'=>true,'journal_main_layout'=>true]);
}
$sources['european-centre-for-minority-issues']=[
    'automatic'=>true,'name'=>'European Centre for Minority Issues','hosts'=>['www.ecmi.de'],
    'paths'=>['/JEMIE/index.php/journal/article/view/'],'feed'=>'https://www.ecmi.de/JEMIE/index.php/journal/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal on Ethnopolitics and Minority Issues in Europe',
    'jemie_layout'=>true,'journal_title_filter'=>'/\b(?:documentar\w*|filmmak\w*|cinema|media)\b/iu',
    'category'=>'media','policy'=>'https://www.ecmi.de/JEMIE/index.php/journal/about',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'en','journal_require_language'=>true,'no_endorsement'=>true,
];
$sources['universidad-complutense-madrid']=[
    'automatic'=>true,'name'=>'Universidad Complutense de Madrid','hosts'=>['revistas.ucm.es'],
    'paths'=>['/index.php/DCIN/es/article/view/'],
    'feed'=>'https://revistas.ucm.es/index.php/DCIN/es/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'feed_date_locale'=>'es',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Documentación de las Ciencias de la Información',
    'journal_language_prefix'=>'/index.php/DCIN/es/','journal_canonical_prefix'=>'/index.php/DCIN/',
    'journal_require_language'=>true,'journal_copyright_license_link'=>true,
    'category'=>'media','policy'=>'https://revistas.ucm.es/index.php/DCIN/en/about',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-06',
    'author_required'=>true,'language'=>'es','no_endorsement'=>true,
];
$sustainabilityPublishers = [
    'pbl' => [
        'name'=>'Planbureau voor de Leefomgeving','hosts'=>['www.pbl.nl'],'paths'=>['/actueel/nieuws/','/publicaties/'],
        'landing'=>'https://www.pbl.nl/actueel',
        'topic_landings'=>['https://www.pbl.nl/publicaties?page=5'],'topic_landing_limit'=>12,
        'regional_title_places'=>['Strategische autonomie vraagt om regio- en bedrijfstakspecifiek beleid'=>['Noord-Holland','Zuid-Holland','Noord-Brabant','Flevoland','Gelderland'],'Stresstest kwetsbare gebieden'=>['Drenthe','Overijssel']],
        'feed'=>'https://www.pbl.nl/feed/topic/17/article/rss.xml',
        'topic_feeds'=>['https://www.pbl.nl/feed/topic/1/article/rss.xml','https://www.pbl.nl/feed/article/rss.xml'],
        'policy'=>'https://www.pbl.nl/over-het-pbl/copyright','language'=>'nl',
    ],
    'eea' => [
        'name'=>'European Environment Agency','hosts'=>['www.eea.europa.eu'],'paths'=>['/en/newsroom/news/'],
        'feed'=>'https://www.eea.europa.eu/en/newsroom/newsletter/eea-press-releases-rss-feed/rss.xml',
        'policy'=>'https://www.eea.europa.eu/en/legal-notice',
    ],
    'us-doe' => [
        'name'=>'U.S. Department of Energy','hosts'=>['www.energy.gov'],
        'paths'=>['/articles/','/cmei/articles/','/cmei/ammto/articles/','/cmei/systems/articles/','/cmei/wind/articles/','/cmei/solar/articles/'],
        'landing'=>'https://www.energy.gov/cmei/ammto/advanced-materials-and-manufacturing-technologies-office',
        'policy'=>'https://www.energy.gov/web-policies',
        'license'=>'U.S. government public domain','license_url'=>'https://www.energy.gov/web-policies',
    ],
];
foreach ($sustainabilityPublishers as $key=>$publisher) {
    $sources[$key]=$publisher+[
        'automatic'=>true,'editorial_markup'=>$key,'language'=>'en','license'=>'CC BY 4.0',
        'license_url'=>'https://creativecommons.org/licenses/by/4.0/','reviewed'=>'2026-12-01',
        'commercial_reuse'=>true,'adaptations'=>true,'author_required'=>true,'no_endorsement'=>true,
    ];
}
$nswSport='https://www.nsw.gov.au/departments-and-agencies/office-of-sport';
$sources['nsw-office-of-sport']=[
    'automatic'=>true,'name'=>'NSW Office of Sport','hosts'=>['www.nsw.gov.au'],
    'paths'=>['/departments-and-agencies/office-of-sport/news-media/'],'landing'=>$nswSport.'/news-media',
    'editorial_markup'=>'nsw-office-of-sport','language'=>'en',
    'policy'=>$nswSport.'/copyright-and-disclaimer','credit'=>'© State of New South Wales (Office of Sport)',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-04','author_required'=>true,'no_endorsement'=>true,
];
$sources['al-kindi-media']=[
    'automatic'=>true,'name'=>'Al-Kindi Center for Research and Development','hosts'=>['al-kindipublisher.com'],
    'paths'=>['/index.php/smjc/article/view/'],'feed'=>'https://al-kindipublisher.com/index.php/smjc/gateway/plugin/WebFeedGatewayPlugin/rss2',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Studies in Media, Journalism and Communications',
    'category'=>'media','policy'=>'https://al-kindipublisher.com/index.php/smjc/article/view/13384',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['university-of-milan-film']=[
    'automatic'=>true,'name'=>'University of Milan – Cinéma & Cie.','hosts'=>['riviste.unimi.it'],
    'paths'=>['/index.php/cinemaetcie/article/view/'],'landing'=>'https://riviste.unimi.it/index.php/cinemaetcie/issue/archive',
    'journal_issue_prefix'=>'/index.php/cinemaetcie/issue/view/',
    'journal_priority_issue'=>'https://riviste.unimi.it/index.php/cinemaetcie/issue/view/2873',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Cinéma & Cie. Film and Media Studies Journal',
    'category'=>'media','policy'=>'https://riviste.unimi.it/index.php/cinemaetcie/article/view/30769',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['holistence-journal-of-arts']=[
    'automatic'=>true,'name'=>'Holistence Publications – Journal of Arts','hosts'=>['journals.gen.tr'],
    'paths'=>['/index.php/arts/article/view/'],'landing'=>'https://journals.gen.tr/index.php/arts/issue/archive',
    'journal_issue_prefix'=>'/index.php/arts/issue/view/',
    'journal_priority_issue'=>'https://journals.gen.tr/index.php/arts/issue/view/235',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Journal of Arts',
    'category'=>'media','policy'=>'https://journals.gen.tr/index.php/arts/article/view/3096',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'en','no_endorsement'=>true,
];
$sources['federal-university-goias-museology']=[
    'automatic'=>true,'name'=>'Universidade Federal de Goiás – Hawò','hosts'=>['revistas.ufg.br'],
    'paths'=>['/hawo/article/view/'],'landing'=>'https://revistas.ufg.br/hawo/issue/archive',
    'journal_issue_prefix'=>'/hawo/issue/view/',
    'journal_priority_issue'=>'https://revistas.ufg.br/hawo/issue/view/2600',
    'editorial_markup'=>'open-journal-systems','journal_title'=>'Hawò',
    'journal_title_filter'=>'~\bmuse\w*~iu',
    'category'=>'media','policy'=>'https://revistas.ufg.br/hawo/article/view/86803',
    'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'pt','no_endorsement'=>true,
];
$filmJournals=[
    'transilvania-university-documentary'=>[
        'name'=>'Transilvania University of Brașov','base'=>'https://webbut.unitbv.ro/index.php/Series_VII',
        'journal_title'=>'Bulletin of the Transilvania University of Braşov. Series VII: Social Sciences • Law',
        'journal_title_filter'=>'~\b(?:film|films|filmmaking|documentary|cinema)\b~iu','sample'=>'11771',
    ],
    'university-of-bologna-film'=>[
        'name'=>'University of Bologna – Cinergie','base'=>'https://cinergie.unibo.it',
        'journal_title'=>'Cinergie – Il Cinema e le altre Arti','sample'=>'23353',
    ],
    'medicine-humanity-media-film'=>[
        'name'=>'The Journal of Medicine, Humanity and Media','base'=>'https://mhmjournal.net/mhm',
        'journal_title'=>'The Journal of Medicine, Humanity and Media',
        'journal_title_filter'=>'~\b(?:film|films|filmmaking|documentary|cinema)\b~iu','sample'=>'301',
    ],
];
foreach ($filmJournals as $key=>$journal) {
    $base=$journal['base'];
    $sample=$journal['sample'];
    unset($journal['base'],$journal['sample']);
    $sources[$key]=$journal+[
        'automatic'=>true,'hosts'=>[parse_url($base,PHP_URL_HOST)],
        'paths'=>[(parse_url($base,PHP_URL_PATH)??'').'/article/view/'],
        'feed'=>$base.'/gateway/plugin/WebFeedGatewayPlugin/rss2',
        'editorial_markup'=>'open-journal-systems','journal_english_metadata'=>true,
        'category'=>'media','policy'=>$base.'/article/view/'.$sample,
        'license'=>'CC BY 4.0','license_url'=>'https://creativecommons.org/licenses/by/4.0/',
        'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
        'author_required'=>true,'language'=>'en','no_endorsement'=>true,
    ];
}
$sources['rijksvastgoedbedrijf']=[
    'automatic'=>true,'name'=>'Rijksvastgoedbedrijf','hosts'=>['www.rijksvastgoedbedrijf.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.rijksvastgoedbedrijf.nl/actueel',
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people',
    'regional_news_sitemaps'=>[
        'https://www.rijksvastgoedbedrijf.nl/sitemap/1.xml',
        'https://www.rijksvastgoedbedrijf.nl/sitemap/2.xml',
    ],
    'regional_title_places'=>[
        'Amsterdam','Utrecht','Leeuwarden','Zaandam','Maastricht','Assen','Zwolle','Lelystad','Arnhem','Den Haag',
        'Mandemaat 3'=>'Assen','Park Sorghvliet'=>'Den Haag','Karelspoort'=>'Eindhoven',
        'Francesco Veenstra blikt terug op vijf jaar Rijksbouwmeesterschap'=>'Groningen',
    ],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.rijksvastgoedbedrijf.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['nationaal-coordinator-groningen']=[
    'automatic'=>true,'name'=>'Nationaal Coördinator Groningen','hosts'=>['www.nationaalcoordinatorgroningen.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.nationaalcoordinatorgroningen.nl/actueel',
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people','regions'=>['groningen'],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.nationaalcoordinatorgroningen.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['staatstoezicht-op-de-mijnen']=[
    'automatic'=>true,'name'=>'Staatstoezicht op de Mijnen','hosts'=>['www.sodm.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.sodm.nl/actueel',
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people',
    'topic_landings'=>['https://www.sodm.nl/sectoren/zoutwinning/zoutwinning-bij-harlingen'],
    'regional_title_places'=>['Groningen','Noord-Drenthe'=>'Drenthe','Utrecht','SodM adviseert over veiligheid zoutwinning onder Waddenzee'=>'Harlingen'],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.sodm.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['adviescollege-veiligheid-groningen']=[
    'automatic'=>true,'name'=>'Adviescollege Veiligheid Groningen','hosts'=>['www.adviescollegeveiligheidgroningen.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.adviescollegeveiligheidgroningen.nl/actueel',
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people','regions'=>['groningen'],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.adviescollegeveiligheidgroningen.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['deltaprogramma']=[
    'automatic'=>true,'name'=>'Deltaprogramma','hosts'=>['www.deltaprogramma.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.deltaprogramma.nl/actueel',
    'regional_news_sitemaps'=>['https://www.deltaprogramma.nl/sitemap/3.xml','https://www.deltaprogramma.nl/sitemap/4.xml'],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'energy',
    'regional_title_places'=>[
        'Versterking Afsluitdijk officieel afgerond'=>['Hollands Kroon','Friesland'],
        'Groningse kust'=>'Groningen','Apeldoorn','Zuid-Limburg'=>'Limburg',
        'Eerste deelproject Meanderende Maas opgeleverd'=>['West Maas en Waal','Oss'],'Schiermonnikoog',
        'Zwolle','Hansweert'=>'Reimerswaal',
        'Het leven in de Nederlandse delta gaat ingrijpend veranderen'=>'Rotterdam',
        'Watertekort door aanhoudende droogte'=>'Vijfheerenlanden',
    ],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.deltaprogramma.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['hoogwaterbeschermingsprogramma']=[
    'automatic'=>true,'name'=>'Hoogwaterbeschermingsprogramma','hosts'=>['www.hwbp.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.hwbp.nl/actueel',
    'regional_news_sitemaps'=>['https://www.hwbp.nl/sitemap/1.xml','https://www.hwbp.nl/sitemap/2.xml'],
    'regional_sitemap_terms'=>['dijkwerkersdag','dijkwerkers on tour 2026'],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'energy',
    'regional_title_places'=>['Belfeld'=>'Venlo','Hansweert'=>'Reimerswaal', 'Samen doorpakken'=>'Den Bosch','Dijkwerkers on Tour 2026: najaarsprogramma bekend'=>['Velsen','Neder-Betuwe','Olst-Wijhe','Wijk bij Duurstede','Krimpenerwaard'],'Nieuw Dijkwerkersmagazine: droge zomer, waterschapsbezoeken en afscheidscolumn Eric Withaar'=>'Flevoland'],
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.hwbp.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-07',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['volkshuisvesting-nederland']=[
    'automatic'=>true,'name'=>'Rijksoverheid (Volkshuisvesting Nederland)',
    'hosts'=>['www.volkshuisvestingnederland.nl'],'paths'=>['/actueel/nieuws/'],
    'landing'=>'https://www.volkshuisvestingnederland.nl/actueel',
    'regional_news_sitemaps'=>['https://www.volkshuisvestingnederland.nl/sitemap/3.xml'],
    'regional_sitemap_terms'=>['5 nieuwe locaties voor versnelde bouw'],
    'regional_title_places'=>[
        '5 nieuwe locaties voor versnelde bouw 30.000 huizen'=>['Deventer','Haarlem','Leeuwarden','Maastricht','Weert'],
    ],
    'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.volkshuisvestingnederland.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-08',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['nvwa']=[
    'automatic'=>true,'name'=>'NVWA','hosts'=>['www.nvwa.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.nvwa.nl/actueel',
    'regional_news_sitemaps'=>['https://www.nvwa.nl/sitemap/5.xml','https://www.nvwa.nl/sitemap/20.xml','https://www.nvwa.nl/sitemap/31.xml','https://www.nvwa.nl/sitemap/32.xml'],
    'regional_sitemap_terms'=>['runderen weg bij houder in noord brabant','tijgermuggen aan in emmen','illegale slachterij in friesland'],
    'regional_title_places'=>[
        'NVWA-IOD verdenkt handelaar van verkoop gestroopte tapijtschelpen'=>'Zeeland',
        'Tijgermuggen aan in Emmen'=>'Emmen',
        'Vernieuwde Benelux-afspraken voor verplaatsen van paarden zonder diergezondheidscertificaat'=>['Zeeland','Noord-Brabant','Limburg'],
    ],
    'province_in_title'=>true,'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'nature',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.nvwa.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-09',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['rijksinspectie-digitale-infrastructuur']=[
    'automatic'=>true,'name'=>'Rijksinspectie Digitale Infrastructuur','hosts'=>['www.rdi.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.rdi.nl/actueel',
    'regional_news_sitemaps'=>['https://www.rdi.nl/sitemap/3.xml'],
    'regional_title_places'=>[
        'Mobiel bereik op orde: alle providers slagen voor RDI-metingen begin 2026'=>[
            'Hilvarenbeek','Goirle','Aalten','Oost Gelre','Emmen','Hardenberg','Tubbergen','Dinkelland',
            'Assen','Ooststellingwerf','Roerdalen','Venlo','Vaals','Maasgouw','Berg en Dal','Apeldoorn','Veere','Hulst',
        ],
    ],
    'province_in_title'=>true,'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.rdi.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-09',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
$sources['inspectie-gezondheidszorg-jeugd']=[
    'automatic'=>true,'name'=>'Inspectie Gezondheidszorg en Jeugd','hosts'=>['www.igj.nl'],
    'paths'=>['/actueel/nieuws/'],'landing'=>'https://www.igj.nl/actueel',
    'regional_news_sitemaps'=>['https://www.igj.nl/sitemap/3.xml','https://www.igj.nl/sitemap/7.xml','https://www.igj.nl/sitemap/8.xml','https://www.igj.nl/sitemap/12.xml','https://www.igj.nl/sitemap/13.xml'],
    'regional_sitemap_terms'=>['noaberhuus emmen','zorggroep exact nijmegen','woonzorgzeeland in vlissingen','kwaliteit zorg in almere is gestopt','stichting latouche kampen','zorg vleugel locatie zwaluw tilburg'],
    'regional_title_places'=>[
        'Noaberhuus in Emmen'=>'Emmen','Zorggroep Exact in Nijmegen'=>'Nijmegen',
        'WoonZorgZeeland in Vlissingen'=>'Vlissingen',
        'Kwaliteit Zorg in Almere'=>'Almere','Stichting Latouche in Kampen'=>'Kampen',
        'locatie Zwaluw in Tilburg'=>'Tilburg',
    ],
    'province_in_title'=>true,'editorial_markup'=>'government','require_cc0_metadata'=>true,'category'=>'people',
    'license'=>'CC0 1.0','license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'policy'=>'https://www.igj.nl/service/copyright',
    'commercial_reuse'=>true,'adaptations'=>true,'reviewed'=>'2026-12-09',
    'author_required'=>true,'language'=>'nl','no_endorsement'=>true,
];
foreach ([
    'charity-commission'=>['Charity Commission','volunteers','people'],
    'department-for-culture-media-and-sport'=>['Department for Culture, Media and Sport','grassroots sport','sport'],
    'department-for-education'=>['Department for Education','school sport','sport'],
    'department-for-transport'=>['Department for Transport','active travel','energy'],
    'forestry-commission'=>['Forestry Commission','woodland restoration','nature'],
    'the-national-archives'=>['The National Archives','community archives','media'],
    'the-national-lottery-community-fund'=>['National Lottery Community Fund','community projects','people'],
    'homes-england'=>['Homes England','community led housing','people'],
] as $organisation=>[$name,$term,$category]) {
    $sources['govuk-initiative-'.$organisation]=array_replace($sources['govuk'],[
        'name'=>$name,'organisations'=>[$organisation],'gaming_organisation'=>null,
        'search_term'=>$term,'category'=>$category,'reviewed'=>'2026-12-22',
    ]);
}
foreach (['enkhuizen'=>'Enkhuizen', 'drechterland'=>'Drechterland', 'stedebroec'=>'Stede Broec'] as $slug=>$place) {
    $host = 'www.'.$slug.'.nl';
    $sources['gemeente-'.$slug] = [
        'automatic'=>true, 'name'=>'Gemeente '.$place, 'hosts'=>[$host], 'paths'=>['/actueel/'],
        'landing'=>'https://'.$host.'/actueel/', 'editorial_markup'=>'sed-municipal',
        'policy'=>'https://'.$host.'/colofon/', 'license'=>'CC0 1.0',
        'license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
        'commercial_reuse'=>true, 'adaptations'=>true, 'reviewed'=>'2026-12-22', 'language'=>'nl',
        'places'=>[$place], 'regions'=>['Noord-Holland'], 'category'=>'people',
        'credit'=>'Gemeente '.$place.' · Samenvatting door Jouw Lichtpuntjes', 'no_endorsement'=>true,
    ];
}
$sources['gemeente-soest'] = array_replace($sources['gemeente-enkhuizen'], [
    'name'=>'Gemeente Soest', 'hosts'=>['www.soest.nl'],
    'landing'=>'https://www.soest.nl/actueel',
    'policy'=>'https://www.soest.nl/over-de-site/copyright',
    'reviewed'=>'2026-12-30', 'places'=>[], 'regions'=>[], 'category'=>null,
    'credit'=>'Gemeente Soest · Samenvatting door Jouw Lichtpuntjes',
]);
$sources['nederlandse-sportraad'] = [
    'automatic'=>true, 'name'=>'Nederlandse Sportraad', 'hosts'=>['www.nederlandse-sportraad.nl'],
    'paths'=>['/actueel/nieuws/'], 'landing'=>'https://www.nederlandse-sportraad.nl/actueel',
    'editorial_markup'=>'government', 'require_cc0_metadata'=>true, 'category'=>'sport',
    'policy'=>'https://www.nederlandse-sportraad.nl/service/copyright',
    'license'=>'CC0 1.0', 'license_url'=>'https://creativecommons.org/publicdomain/zero/1.0/',
    'commercial_reuse'=>true, 'adaptations'=>true, 'reviewed'=>'2026-12-22', 'language'=>'nl',
    'author_required'=>true, 'no_endorsement'=>true,
];
$sources['noaa-marine-rescue'] = [
    'automatic'=>true, 'name'=>'NOAA Fisheries', 'hosts'=>['www.fisheries.noaa.gov'],
    'paths'=>['/feature-story/', '/news/'],
    'landing'=>'https://www.fisheries.noaa.gov/news-and-announcements/news?title=rescue',
    'topic_landings'=>[
        'https://www.fisheries.noaa.gov/news-and-announcements/news?title=rehabilitation',
        'https://www.fisheries.noaa.gov/news-and-announcements/news?title=rescued',
    ],
    'editorial_markup'=>'noaa-marine-rescue', 'category'=>'nature',
    'policy'=>'https://library.noaa.gov/blogs/news-research-highlights/question-of-the-quarter-noaacopyright',
    'license'=>'U.S. federal government public domain',
    'license_url'=>'https://library.noaa.gov/blogs/news-research-highlights/question-of-the-quarter-noaacopyright',
    'commercial_reuse'=>true, 'adaptations'=>true, 'reviewed'=>'2026-12-22', 'language'=>'en',
    'author_required'=>true, 'no_endorsement'=>true,
    'credit'=>'Source: NOAA Fisheries. Summary by Jouw Lichtpuntjes.',
];
$sources['govuk-initiative-community-gaming'] = array_replace($sources['govuk'], [
    'name'=>'Department for Culture, Media and Sport · games',
    'organisations'=>['department-for-culture-media-and-sport'],
    'gaming_organisation'=>null, 'search_term'=>'video games studios',
    'category'=>'games', 'reviewed'=>'2026-12-22',
]);$sources['iplo-circulair-en-water'] = array_replace($sources['iplo-energiebesparing'], [
    'paths'=>['/nieuws/', '/thema/water/nieuws-water/'],
    'landing'=>'https://iplo.nl/thema/water/nieuws-water/',
    'topic_landings'=>[
        'https://iplo.nl/nieuws/',
        'https://iplo.nl/thema/water/nieuws-water/?pager_page=1',
    ],
    'discovery_title_filter'=>'/hergebruik|circulair|recycl|energiebespar|drinkwaterbespar|waterbespar|reparatie|wateropvang|regenwater/iu',
    'reviewed'=>'2026-12-22',
]);
$sources['cadw']=[
    'automatic'=>true, 'name'=>'Cadw', 'hosts'=>['cadw.gov.wales'],
    'paths'=>['/about-us/news/'], 'landing'=>'https://cadw.gov.wales/about-us/news',
    'editorial_markup'=>'cadw', 'language'=>'en', 'story_country'=>'GB',
    'license'=>'Open Government Licence v3.0',
    'license_url'=>'https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/',
    'policy'=>'https://cadw.gov.wales/copyright-statement',
    'credit'=>'Source: Cadw, Welsh Government. Contains public sector information licensed under the Open Government Licence v3.0.',
    'commercial_reuse'=>true, 'adaptations'=>true, 'reviewed'=>'2026-12-28',
    'author_required'=>true, 'no_endorsement'=>true,
];
return $sources;
