<?php
namespace App\Services;

use App\Models\Article;

/** Conservative publication checks, not an independent factual verification. */
final class NewsEditorialQuality
{
    public const READER_CONTEXT = 'On first mention, explain what any unfamiliar project, product, organisation, event or acronym is and why it matters here, using a short plain-language description supported by the source. If an unfamiliar name is central, give readers enough context in the headline or teaser to understand the news without recognising the name. Use the same approach in both languages and never guess what a name refers to.';
    public const EXPLANATIONS = 'Keep the main text understandable on its own. For a necessary difficult term or passage, add up to three explanations under explanations in the corresponding language. Each term must be an exact short word or phrase present in a body paragraph; explanation gives the meaning in one plain, short sentence without adding facts about the story. Ordinary amounts, currencies, dates, percentages and familiar units do not need notes. Explain a specialised financial concept only if it is essential to understanding the story. Do not insert asterisks or Markdown yourself. Use an empty explanations array when none is needed.';
    public const TONE = 'Lead with the most vivid sourced detail: a kind gesture, an unexpected friendship, what makes a new animal remarkable, or a small idea people can use. Keep the funny turn in both languages when present. Let the scene carry the humour. Never invent jokes, reactions, advice or dialogue, or laugh at someone else’s expense.';
    public const READABILITY = self::TONE."\n".<<<'POLICY'
Write for curious adult readers with no specialist knowledge. Make the headline and teaser understandable on their own. For research, explain the observation in familiar words. Replace unnecessary jargon and keep specialist terms out of the headline and teaser whenever a plain alternative is accurate. Never explain one unfamiliar term with another. Use the same approach in Dutch and English. Use "hing samen met" or "was linked to" for an observed correlation and preserve uncertainty. If the source is too unclear to explain accurately, request review or mark the item insufficient, according to the response schema.
POLICY."\n".self::READER_CONTEXT."\n".self::EXPLANATIONS;

    public const POLICY = <<<'POLICY'
EDITORIAL STANDARD v2026-11-18-JOY-INDEPENDENT (new imported news only):
Write a short independent factual summary in your own wording, not a sentence-by-sentence translation or lightly reworded copy. Do not reproduce long source passages, distinctive narrative phrasing or quotations. Keep numbers and facts accurate. When the source contains few facts, keep the summary short instead of filling gaps.
Draft from a short list of verified facts, then write new sentences without following the source's sentence structure. In the source language, check each paragraph against the original and rewrite any sequence of 16 consecutive matching words. Preserve official names as needed but place them in your own sentences.
Lichtpuntjes is a gentle break from the business-news cycle. The reader should leave with a small smile, warmth, wonder or grounded hope. Prioritise animal rescues and recoveries, species returning, nature restoration and beautiful discoveries; everyday kindness, friendship and community volunteering; play, creativity, accessible cultural enjoyment, joyful shared activities and grassroots sporting achievements. Small, well-sourced stories are valuable; they need not be economically significant.
Reject a story whose main news value is commercial success: corporate partnerships, contracts, financing rounds, executive appointments, turnover, sales records, market forecasts, share performance, business awards or a new commercial product/service. A sustainability/innovation label or speculative 'could improve lives' ending does not turn a business announcement into a human or nature story. Keep a business-related story only when the supplied source clearly centres a specific action with a documented benefit or positive purpose for people, animals or their environment (for example reliable power now installed at a hospital, volunteers restoring a habitat, or an accessible community activity). Name companies only when necessary to understand that benefit; never replace their sales pitch with invented joy.
For public-interest plans, identify the actor, action and intended beneficiaries before deciding. A commissioned study into how housing associations can keep building and maintaining affordable homes can qualify for People. Describe the study as underway and any homes or improvements as goals. A financial update without a documented public purpose is insufficient. Apply this same distinction to other community initiatives.
Nature includes animals, seasonal experiences and restoration, not only climate threats and policy. Science should offer understandable wonder or a tangible benefit, not a software/enterprise launch. Sport should feature participants, inclusion, play or achievement, not betting or commercial deals. Media should offer creativity, cultural pleasure or a meaningful joyful milestone, not routine publicity or celebrity drama. Community stories should focus on people doing something kind or enjoyable together.
Use a warm, concrete, lightly written tone without hype, compulsory happiness or telling readers how they must feel. Let the sourced event evoke the emotion. Never add an imagined reaction, rescue, happy ending or benefit. A short story about a garden or a small act of kindness can outrank a multimillion-euro announcement. Prefer fewer strong stories to filling a category quota with weak business news.
Select a concrete benefit, genuine achievement, helpful initiative or joyful milestone that is explicitly supported by the supplied source. A cheerful adjective does not make a story good news.
Welcome joyful news about actors and athletes, including a birth or adoption they have publicly announced, a confirmed charitable donation, or a specific act of kindness. A personal milestone can qualify on its own. Use a public statement by the person or their representative, or reporting that attributes the confirmation to them or to the charity involved. Avoid rumours, paparazzi material and unnecessary private details about children. Route an actor's milestone to Media and an athlete's milestone to Sport; route a community initiative to People when the initiative itself is the main story.
A community clubhouse, meeting place or sports facility is positive when the source identifies who could use it and how it could help them meet, play or participate. A documented proposal or funding decision can qualify. Separate proposals and confirmed funding from construction or opening. A funding figure alone or party politics is insufficient. A well-sourced Games retrospective may offer reader value through nostalgia, cultural context or an engaging account of what made an older game memorable, even without a current event.
For Games, a well-sourced new game, engine, development technique, festival, demo, tournament or community event can qualify in its own right. The positive angle can be enjoyment, creativity, accessibility, collaboration, or a specific new possibility for players or game makers. Explain what is new and what people can play, make, experience or participate in. This Games rule also applies to a release or planned event when there is a concrete, reader-relevant angle. Reject pure promotion, changelog-only posts and gambling. Explain what an engine or new technique does in plain language when relevant.
Give first consideration to discoveries, animal rescues, nature recovery, and initiatives with a clearly sourced positive aim. Say what happened or is planned, who could benefit, and what the source established. A discovery or research project can be valuable for the wonder it inspires or the specific problem it aims to solve. Clearly separate demonstrated results from expected ones. Skip routine reports or announcements that give a general reader no clear reason to care.
Give priority to true stories that are genuinely funny, playful or delightfully unexpected. A harmless mishap, playful animal encounter, community joke or funny act of kindness can be a story in its own right. The humour must be apparent from the source and must not rely on humiliating people, distressing animals, inventing dialogue or presenting satire as fact. Preserve the funny detail in both languages and let readers discover it without forcing a punchline. For specialist research, look for a surprising discovery, a practical improvement in people's lives or a clear story about people or nature.
Reject gambling/betting/casino product promotions, market-size forecasts, stock tips, supplier sales pitches, routine product/TV guest announcements and celebrity photo updates with no meaningful positive development. Do not reject a genuine public benefit merely because a business is involved; distinguish an actual community/environment/health benefit from marketing claims.
Write idiomatic, professionally edited Dutch (B1/B2, adult readers) and natural English. Dutch titles use sentence case, never English Title Case. Headlines must be short, immediately understandable and inviting because of a specific sourced fact. Prefer a clear verb and fluent Dutch word order; create curiosity without clickbait, commands, hype or claims the source does not support. Do not copy an English headline's structure or leave ordinary foreign words untranslated. Translate unfamiliar terms by their meaning in context: Spanish 'bajante' about a lake means 'dalende waterstand', never 'bajante'. A suitable title for exposed tracks could be 'Dalende waterstand legt sporen op de bodem van het meer bloot' when supported by the source. Keep official names such as 'Open Floor' when needed, but explain the event in fluent Dutch. Translate ordinary English phrases, but preserve personal names, official programme/product names and titles of works. Avoid literal calques and invented words. Examples of errors to avoid: 'binnenkantehuiskunst', 'voertuigengeleidelijke', 'voetdenkbaar', 'milieuweters', 'EU-gebackte', 'een vaste tarief vooraf gekeken'. In a solar subsidy application, 'applications' means 'aanvragen', not 'toepassingen'. A sportsbook is a betting service, not a Dutch 'sportboek'. When a term is uncertain, use an accurate plain phrase or choose insufficient; never guess.
Every sentence must be traceable to the supplied title/description. Add no background, motivations, reactions, quotes, benefits, organisational names or expansions of acronyms that the source does not establish. Never invent a quote from a fragment. Do not complete a truncated source quote from imagination; omit it or choose insufficient.
Preserve who did what, tense, uncertainty, units, currency and scale. A plan to map genomes is not a completed or publicly available genome bank; research is not an available treatment or guaranteed prevention. Revenue is not market value; a report listing is not an award; an animal species is not a protected area. Keep 'could', 'aims to', estimates, planned dates and attribution. Do not convert currencies, lakh/crore, miles or units unless the supplied source explicitly gives the conversion. Omit an unclear amount rather than relabel it.
Use one to three short paragraphs, usually 60-140 words, and fewer if the evidence is thin. Never require three paragraphs. Every paragraph adds a distinct sourced fact or clarifies an essential term. Do not add generic conclusions such as 'Dit benadrukt het belang van samenwerking', 'een inspirerend voorbeeld', 'een stap naar een betere toekomst', 'This highlights the importance' or 'a testament to' just to sound positive. The facts themselves carry the warmth. Do not copy the headline into every paragraph.
Read the title and description before choosing the category. Choose by the main action in that article, regardless of the publisher, journal, feed, or discovery category. Film/music/TV/celebrities -> media; physical sports -> sport; videogames and esports -> games; emissions/renewables/circular economy -> energy; wildlife/habitats -> nature; research/technology -> science; volunteering/community/social help -> people. Turning household food waste into compost is a sustainability story (energy). A taxi booking app is not sustainability merely because the feed supplied it there. Gambling is not a sporting achievement.
Before returning JSON, silently proofread both complete versions: natural grammar, no nonsense compounds or untranslated fragments, complete sentences/quotes, no repeated filler, exactly the same facts and numbers, correct category. Repair any flaw before returning. If reliable text cannot be produced from this source, return insufficient and empty translations. Never invent material to meet a word count. Return only the requested schema.
POLICY;

    public const MISSING_HEADING = 'geef een latere alinea een kort, inhoudelijk tussenkopje';
    public const MISSING_ANCHOR = 'koppel elke uitleg aan een eigen woord of korte passage in de tekst';

    private const DELIGHT = [
        'rediscovered in', 'first fledgling', 'chick hatches', 'years hatches', 'back in the wild',
        'wildlife haven', 'voor het eerst uitgevlogen', 'uit het ei gekropen', 'jonge otters',
        'teruggevonden in', 'onverwacht bezoek', 'dierenvrienden', 'bijzondere ontmoeting',
        'game jam', 'gamejam', 'wild jam', 'bevy jam', 'game showcase', 'indie showcase',
        'playable demo', 'speelbare demo', 'co-op adventure', 'co-op game', 'gamefestival',
        'cozy game', 'cosy game', 'nieuwe game', 'new indie game', 'game festival',
        'aan het lachen', 'schaterlach', 'lachsalvo', 'grappige', 'komische', 'hilarisch',
        'ondeugende', 'onverwachte bezoeker', 'bijzondere vriendschap', 'onwaarschijnlijke vrienden',
        'made everyone laugh', 'burst out laughing', 'harmless prank', 'playful surprise',
        'unexpected visitor', 'unlikely friends', 'funny moment', 'cheeky penguin', 'playful otter',
        'new species', 'newly discovered species', 'nieuwe diersoort', 'nieuwe vogelsoort',
        'nieuwe kikkersoort', 'nieuwe vissoort', 'nieuwe vlindersoort', 'nieuwe keversoort',
    ];

    private const EVERYDAY_JOY = [
        'serious request', 'inzamelingsactie', 'benefietactie', 'vrijwilligersprijs',
        'gratis reparatie', 'buren helpen elkaar', 'geld op voor', 'vrijwilligers in het zonnetje',
        'vrienden voor het leven', 'vriendschap', 'buren verrassen', 'verrast met', 'maatjesproject',
        'samen eten', 'samen koken', 'buurtmaaltijd', 'wandelen met', 'samen wandelen', 'wandelgroep',
        'een klein gebaar', 'maakt de dag', 'een glimlach', 'vrienden maken', 'omkijken naar elkaar',
        'zo maak je', 'tips voor meer rust', 'beter slapen', 'kleine gewoontes', 'samen bewegen',
        'friendship', 'made their day', 'random act of kindness', 'walking group', 'community dinner',
        'making friends', 'simple habits', 'sleep better', 'small act of kindness', 'reunited with',
        'verwelkomt een dochter', 'verwelkomt een zoon', 'verwelkomen hun eerste kind',
        'welcomes first child', 'welcomes a daughter', 'welcomes a son',
        'doneert aan', 'donates to charity', 'benefietwedstrijd', 'charity match',
    ];

    private const SPECIALIST = [
        'game-based learning', 'game based learning', 'effectiveness of', 'gamification in education',
        'release candidate:', 'maintenance release',
        'meta-analysis', 'systematic review', 'randomized trial', 'cohort study', 'statistical model',
        'meta-analyse', 'literatuuronderzoek', 'cohortstudie', 'moleculair mechanisme', 'onderzoek naar',
    ];

    private const WARM_STORY_TOPICS = [
        'new species', 'newly discovered species', 'nieuwe soort', 'nieuwe diersoort',
        'animal rescue', 'rescued', 'released into the wild', 'terug in het wild', 'gered',
        'nature restoration', 'natuurherstel', 'community garden', 'buurtmoestuin',
        'repair café', 'repair cafe', 'reparatiecafé', 'food bank', 'voedselbank',
        'volunteer', 'vrijwilliger', 'friendship', 'vriendschap', 'kindness',
        'mutual aid', 'maaltijden delen', 'helps neighbours', 'helps neighbors',
        'buurtinitiatief', 'community clubhouse', 'buurthuis', 'tegen eenzaamheid',
        'got a laugh', 'onverwacht grappig', 'op de lachspieren', 'lach op het gezicht', 'lach op hun gezicht',
        'speelse actie', 'komische verrassing', 'brengt een glimlach', 'maakt de dag',
        'burenhulp', 'maatjesproject', 'sportmaatjes', 'vriendenteam', 'samen bewegen',
        'in het zonnetje', 'droom komt uit', 'wens in vervulling', 'weer herenigd',
        'dierenopvang', 'nieuwe vogelsoort', 'nieuwe kikkersoort', 'nieuwe vissoort',
        'made them smile', 'acts of kindness',
    ];

    public static function preferredTopic(string $title): bool
    {
        if (self::topicRank($title)<3) return true;
        return (bool) preg_match('/\b(?:new species|newly discovered species|nieuwe (?:dier)?soort|rescued|rehabilitated|gered|released into the wild|returned to the wild|terug in het wild|restored habitats?|nature restoration|natuurherstel|community gardens?|buurttuinen?|repair caf[eé]|food banks?|voedselbanken?|volunteers?|vrijwilligers)\b/iu',$title);
    }

    public static function topicRank(string $title, ?string $body=null): int
    {
        $headline=mb_strtolower($title);
        $lead=mb_strtolower(mb_substr($body??'',0,320));
        foreach (self::SPECIALIST as $term) {
            if (str_contains($headline,$term)) return 4;
        }
        foreach ([self::DELIGHT,self::EVERYDAY_JOY,self::WARM_STORY_TOPICS] as $rank=>$terms) {
            foreach ($terms as $term) {
                if (str_contains($headline,$term) || str_contains($lead,$term)) return $rank;
            }
        }
        return 3;
    }

    public static function prioritizeSourceTitles($query, bool $feed=false)
    {
        $column=$feed?'title':'source_title';
        $body=$feed?'body':'source_description';
        $sql='CASE';
        $bindings=[];
        foreach ([4=>self::SPECIALIST,0=>self::DELIGHT,1=>self::EVERYDAY_JOY,2=>self::WARM_STORY_TOPICS] as $rank=>$terms) {
            $conditions=[];
            foreach ($terms as $term) {
                $conditions[]="LOWER($column) LIKE ?";
                $bindings[]='%'.$term.'%';
                if ($rank<3) {
                    $conditions[]="LOWER(SUBSTR($body,1,320)) LIKE ?";
                    $bindings[]='%'.$term.'%';
                }
            }
            $sql.=' WHEN '.implode(' OR ',$conditions)." THEN $rank";
        }
        return $query->orderByRaw($sql.' ELSE 3 END',$bindings);
    }

    public function sourceRejection(Article $article): ?string
    {
        $title=mb_strtolower($article->source_title??'');
        $gambling=preg_match('/\b(sportsbook|sportsbetting|betting app|bet & icasino|bet25|gokapp|wedkantoor)\b/u',$title);
        $promotion=preg_match('/\b(launch\w*|introduc\w*|deploy\w*|reopen\w*|heropen\w*|lance\w*|nul.marge|zero.margin)\b/u',$title);
        if($gambling&&$promotion)return 'Gokproductpromotie is geen positief sportnieuws.';
        if(preg_match('/\b(cagr|compound annual growth rate)\b/iu',$article->source_description??'')&&preg_match('/\b(market|markt)\b/u',$title))return 'Marktprognose of commerciële marktanalyse zonder concreet lichtpuntje.';
        if(preg_match('/\b(market size|market forecast|market report|share price|stock picks|stock market|aandelentips|aandelenkoers|beurskoers)\b/u',$title))return 'Zakelijke markt- of beleggingsanalyse past niet bij een dagelijks lichtpuntje.';
        if(preg_match('/\b(oem|odm)\b/u',$title)&&preg_match('/\b(solutions|manufacturer\w*|manufacturing|oplossingen|fabrikant\w*)\b/u',$title))return 'Commerciële leverancierpromotie zonder concreet menselijk of natuurvoordeel.';
        return null;
    }

    public function issues(array $result, ?Article $article = null): array
    {
        $issues=[];
        $observational=$article && preg_match('/\b(?:cross[- ]sectional|observational study|association between)\b/iu',$article->source_title.' '.$article->source_description);
        foreach(['nl','en'] as $language){
            $text=$result[$language]??[];
            $body=$text['body']??[];
            if (!empty($text['explanations']) && is_array($text['explanations'])
                && count(\App\Support\StorySeo::readerText($text)['explanations'])!==count($text['explanations'])) {
                $issues[]="$language: ".self::MISSING_ANCHOR;
            }
            if ($article?->origin==='news' && count($body)>=2
                && !array_filter(array_keys(\App\Support\StorySeo::displayableSummaryHeadings($text)))) {
                $issues[]="$language: ".self::MISSING_HEADING;
            }
            $all=implode(' ',array_merge([$text['title']??'',$text['teaser']??''],$body));
            if ($this->untranslatedIndonesian($text)) $issues[]="$language: vertaal de Indonesische tekst volledig";
            $causalHeadline=$language==='nl'
                ? '/\b(?:verbetert|verbeteren|verhoogt|verlaagt|vermindert|bevordert|leidt tot|zorgt voor|veroorzaakt)\b/iu'
                : '/\b(?:improves?|boosts?|increases?|reduces?|enhances?|leads? to|causes?)\b/iu';
            if($observational && preg_match($causalHeadline,$text['title']??''))$issues[]="$language: kop trekt een oorzakelijke conclusie uit een waargenomen verband";
            if(preg_match('/<\/?[a-z][^>]*>|```/iu',$all))$issues[]="$language: opmaakcode in de tekst";
            $headlineJargon=$language==='nl'
                ? '/\b(?:predatie|predatiemodel\w*|gecorreleerd|cross-sectioneel|fylogenetisch\w*)\b/iu'
                : '/\b(?:predation|cross-sectional|phylogenetic)\b/iu';
            if(preg_match($headlineJargon,($text['title']??'').' '.($text['teaser']??''))) {
                $issues[]="$language: vervang vaktaal in kop of intro door gewone woorden";
            }
            if($language==='nl'){
                if(preg_match('/\bschoon\s+energie(?:banen|[- ]industrie|[- ]beroepen)\b/iu',$all))$issues[]='nl: gebruik banen in de schone energiesector';
                if(preg_match('/\bbajante\b/iu',$all))$issues[]='nl: onvertaald Spaans woord (bajante)';
                $words=preg_split('/[^\p{L}\p{N}]+/u',mb_strtolower($all),-1,PREG_SPLIT_NO_EMPTY);
                $english=count(array_filter($words,fn($w)=>in_array($w,['the','and','with','this','that','has','have','will','from','was','were'],true)));
                $dutch=count(array_filter($words,fn($w)=>in_array($w,['de','het','een','en','van','voor','met','dit','dat','heeft','wordt','zijn'],true)));
                if(count($words)>=40&&$english>=6&&$english/count($words)>.08&&$dutch/count($words)<.02)$issues[]='nl: tekst lijkt grotendeels onvertaald Engels';
            }
            foreach($body as $paragraph){
                if(!preg_match('/[.!?…][\x{201D}\x{2019}"\x{0027})\]]*$/u',trim($paragraph)))$issues[]="$language: onafgemaakte alinea";
                if(substr_count($paragraph,'"')%2!==0||substr_count($paragraph,'“')!==substr_count($paragraph,'”'))$issues[]="$language: onafgemaakt citaat";
            }
            $sentences=[];
            foreach($body as $paragraph)foreach(preg_split('/(?<=[.!?])\s+/u',$paragraph) as $sentence){
                $key=mb_strtolower(trim(preg_replace('/\s+/u',' ',$sentence)));
                if(mb_strlen($key)<45)continue;
                if(isset($sentences[$key]))$issues[]="$language: herhaalde zin";
                $sentences[$key]=true;
            }
            if($language==='nl'&&preg_match('/\b(binnenkantehuiskunst\w*|voertuigengeleidelijk\w*|voetdenkbaar|milieuweters|combatteren|EU-gebackt\w*|sportboek)\b/iu',$all))$issues[]='nl: onjuiste of onbegrijpelijke vertaling';
            if(preg_match('/^(Deze (samenwerking|ontwikkeling|investering|actie|initiatief) (benadrukt|toont)|Dit is een inspirerend voorbeeld|This (collaboration|development|initiative) (highlights|underscores)|This is an inspiring example)/iu',trim(end($body)?:'')))$issues[]="$language: algemene positieve slotzin zonder nieuwsfeit";
        }
        return array_values(array_unique($issues));
    }

    public function untranslatedIndonesian(?array $text): bool
    {
        foreach ([$text['title']??'', $text['teaser']??'', ...(array)($text['body']??[])] as $part) {
            if (!is_string($part)) continue;
            preg_match_all('/\b(?:sampah|limbah|masyarakat|mengubah|menjadi|mengurangi|pertanian|berkelanjutan|belajar|sayuran|lingkungan|pengolahan|kegiatan|dengan|untuk|yang|dapat|meningkatkan)\b/iu', mb_strtolower($part), $markers);
            if (count(array_unique($markers[0])) >= 3) return true;
        }
        return false;
    }
    /** Conservative copying signal, not a legal assessment or a safe-word-count rule. */
    public function sourceOverlap(string $source,array $result):array {
        return array_map(fn(array $match)=>$match['language'].': lange letterlijke passage uit de brontekst in alinea '.$match['paragraph'].'; vat de feiten samen in nieuwe zinnen',
            $this->copiedPassages($source,$result));
    }

    public function copiedPassages(string $source,array $result): array
    {
        $words=function(string $text):array {preg_match_all('/[\pL\pN]+/u',mb_strtolower($text),$m);return $m[0];};
        $original=$words($source);$phrases=[];
        for($i=0;$i<=count($original)-16;$i++)$phrases[implode(' ',array_slice($original,$i,16))]=true;
        if(!$phrases)return [];
        $issues=[];
        foreach(['nl','en'] as $locale)foreach(array_values($result[$locale]['body']??[]) as $index=>$paragraph){
            $w=$words($paragraph);
            for($i=0;$i<=count($w)-16;$i++){
                if(!isset($phrases[implode(' ',array_slice($w,$i,16))]))continue;
                $issues[]=['language'=>$locale,'paragraph'=>$index+1,'wording'=>implode(' ',array_slice($w,$i,16))];
                break;
            }
        }
        return $issues;
    }

}
