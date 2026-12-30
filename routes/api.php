<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LaptopImageController;
Route::prefix('laptop-images')->middleware([\App\Http\Middleware\LaptopWorkerToken::class,'throttle:120,1,laptop-worker:'])->group(function(){
 Route::post('/health',fn()=>response()->json(['ready'=>true]));
 Route::post('/progress',fn()=>response()->json(app(\App\Services\PipelineStatus::class)->imageWorkerProgress()));
 Route::post('/sources',fn()=>response()->json(app(\App\Services\PipelineStatus::class)->sourceProgress()));
 Route::post('/claim',[LaptopImageController::class,'claim']);
 Route::post('/{id}/heartbeat',[LaptopImageController::class,'heartbeat'])->whereNumber('id');
 Route::post('/{id}/complete',[LaptopImageController::class,'complete'])->whereNumber('id');
 Route::post('/{id}/fail',[LaptopImageController::class,'fail'])->whereNumber('id');
});

Route::prefix('local-ai')->middleware([\App\Http\Middleware\LocalAiWorkerToken::class,'throttle:120,1,local-ai-worker:'])->group(function(){
 Route::post('/health',fn()=>response()->json([
  'ready'=>true,
  'model'=>config('local-ai.model'),
  'vision_model'=>config('local-ai.vision_model'),
  'news_shadow_enabled'=>config('local-ai.news_shadow') && config('local-ai.model')==='qwen3:8b',
  'news_repair_enabled'=>config('local-ai.news_repair') && config('local-ai.model')==='qwen3:8b',
  'news_text_provider'=>config('openai.enabled')?'openai':((config('news.gemini_enabled')||!config('news.use_local_text_ai')) && !app(\App\Services\AiAvailability::class)->usingGeminiFallback()?'gemini':'ollama'),
  'news_gemini_configured'=>(bool)config('news.gemini_key'),
  'pipeline'=>app(\App\Services\PipelineStatus::class)->snapshot(
      includeNewsArticles:true,
      articleId:request()->integer('article_id') ?: null,
  ),
 ]));
 Route::post('/claim',[\App\Http\Controllers\LocalAiWorkerController::class,'claim']);
 Route::post('/{id}/heartbeat',[\App\Http\Controllers\LocalAiWorkerController::class,'heartbeat'])->whereNumber('id');
 Route::post('/{id}/complete',[\App\Http\Controllers\LocalAiWorkerController::class,'complete'])->whereNumber('id');
 Route::post('/{id}/fail',[\App\Http\Controllers\LocalAiWorkerController::class,'fail'])->whereNumber('id');
});
