<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('articles')
            ->where('origin', 'news')
            ->where('source_url', 'like', '%10.1371%journal.pbio.3003805%')
            ->where('nl->title', 'Biodiversiteit onder vogels vergroot informatie over predatie')
            ->update([
                'nl' => json_encode([
                    'title' => 'Vogels roepen vaker bij gevaar waar meer soorten leven',
                    'teaser' => 'In natuurgebieden met meer vogelsoorten lieten meer vogels van zich horen bij gevaar.',
                    'body' => [
                        'Hoe waarschuwen vogels elkaar als er een dier in de buurt is dat op ze jaagt? In tien natuurgebieden gebruikten onderzoekers modellen van roofdieren om te horen hoe vogels op gevaar reageerden.',
                        'Waar meer vogelsoorten leefden, deden meer soorten en meer individuele vogels mee. Ze riepen er ook vaker. Dat gold zowel bij lager gevaar, wanneer vogels samen een roofdier proberen weg te jagen, als bij alarmroepen bij groter gevaar.',
                        'Roepen van verschillende soorten klonken anders en vulden elkaar aan. De onderzoekers speelden ook opnamen af: vogels reageerden vaker op waarschuwingen van meer verschillende soorten.',
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'en' => json_encode([
                    'title' => 'Birds call more often at signs of danger where more species live',
                    'teaser' => 'In nature reserves with more bird species, more birds made their presence heard when danger appeared.',
                    'body' => [
                        'How do birds warn each other when an animal that hunts them is nearby? Researchers used model predators in ten nature reserves to listen to how birds responded to danger.',
                        'Where more bird species lived, more species and more individual birds called, and calls were more frequent. This held both when birds joined together to drive away a predator at lower risk and when they gave alarm calls at higher risk.',
                        'Calls from different species sounded different and complemented one another. The researchers also played recordings: birds responded more often to warnings from a wider range of species.',
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'content_updated_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // A rollback should leave editorial corrections in place.
    }
};
