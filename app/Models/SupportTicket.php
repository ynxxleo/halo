<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    protected $fillable=['number','user_id','name','email','assigned_to','subject','description','category','priority','status'];
    protected static function booted():void{static::creating(fn($ticket)=>$ticket->number??='SUP-'.strtoupper(Str::random(8)));}
    public function user(){return $this->belongsTo(User::class);}
    public function assignee(){return $this->belongsTo(User::class,'assigned_to');}
}
