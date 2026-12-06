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
$openJournals=[
    'brazilian-computer-society-games'=>[
        'name'=>'Sociedade Brasileira de Computação',
        'base'=>'https://journals-sol.sbc.org.br/index.php/jis',
        'journal_title'=>'Journal on Interactive Systems','policy_path'=>'/about','category'=>'games',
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
        'author_required'=>true,'language'=>$journal['language']??'en','journal_require_language'=>true,'no_endorsement'=>true,
    ]+array_intersect_key($journal,['polish_film_layout'=>true,'journal_title_filter'=>true]);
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
        'name'=>'Planbureau voor de Leefomgeving','hosts'=>['www.pbl.nl'],'paths'=>['/actueel/nieuws/'],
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
return $sources;
