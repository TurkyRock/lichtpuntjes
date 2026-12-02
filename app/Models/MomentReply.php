<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MomentReply extends Model
{
    protected $fillable=['user_id','moment_id','body','status','approved_at'];
    protected $casts=['approved_at'=>'datetime'];
    public function user(){return $this->belongsTo(User::class);}
    public function moment(){return $this->belongsTo(PositiveMoment::class);}
    public function scopeVisible($query){return $query->where('status','approved')->whereHas('user',fn($user)=>$user->where('is_suspended',false));}
}
