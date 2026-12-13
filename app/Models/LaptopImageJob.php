<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LaptopImageJob extends Model {
 protected static function booted(): void
 {
  static::updated(function (self $job): void {
   if ($job->target_type !== 'article' || ! $job->wasChanged('status') || ! in_array($job->status, ['failed', 'rejected', 'applied'], true)) return;
   if (! Article::whereKey($job->target_id)->where('origin', 'news')->exists()) return;
   app(\App\Services\NewsProductionLog::class)->record('image', [
    'article_id' => $job->target_id,
    'job_id' => $job->id,
    'status' => $job->status,
    'reason' => $job->result['visual_review']['reason'] ?? $job->failure_code,
   ]);
  });
 }
 protected $guarded=['id'];
 protected $hidden=['payload','result','lease_hash','completion_hash','worker_id'];
 protected function casts():array{return ['payload'=>'encrypted:array','result'=>'array','lease_until'=>'datetime','available_at'=>'datetime','claims'=>'integer','attempt'=>'integer'];}
}
