<?php
namespace Tests\Unit;

use App\Services\LocalAiSchema;
use PHPUnit\Framework\TestCase;

class NewsWorkerSchemaTest extends TestCase
{
    public function test_news_limits_apply_only_during_dispatch(): void
    {
        $list=['type'=>'ARRAY','items'=>['type'=>'STRING']];
        $version=['type'=>'OBJECT','properties'=>['body'=>$list,'headings'=>$list,'explanations'=>$list+['maxItems'=>2]]];
        $schema=['type'=>'OBJECT','properties'=>['nl'=>$version,'en'=>$version,'story_places'=>$list,
            'interest_topics'=>['type'=>'ARRAY','items'=>['type'=>'STRING','enum'=>['animals','friends']]]]];
        foreach (['news','news_repair'] as $kind) {
            $fields=LocalAiSchema::forWorker(['schema'=>$schema,'job_kind'=>$kind])['properties'];
            foreach (['nl','en'] as $lang) {
                $this->assertSame([3,3,2],array_column($fields[$lang]['properties'],'maxItems'));
            }
            $this->assertSame(8,$fields['story_places']['maxItems']);
            $this->assertSame(2,$fields['interest_topics']['maxItems']);
        }
        foreach (['moment','story','comment'] as $kind) {
            $this->assertSame(LocalAiSchema::convert($schema),LocalAiSchema::forWorker(['schema'=>$schema,'job_kind'=>$kind]));
        }
    }
}
