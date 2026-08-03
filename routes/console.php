<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Mail\HaloMail;

Artisan::command('inspire', function () {
    $this->comment('Build something people want to tap.');
})->purpose('Display a Halo message');

Artisan::command('halo:weekly-reports',function(){
    $from=now()->subWeek();$sent=0;
    User::with('planRecord')->where('is_active',true)->chunkById(200,function($users)use($from,&$sent){foreach($users as $user){
        if(!$user->hasPlanFeature('weekly_reports'))continue;
        $subscribers=$user->subscribers()->where('created_at','>=',$from)->count();
        $orders=$user->sales()->where('created_at','>=',$from)->count();
        $revenue=(int)$user->sales()->where('created_at','>=',$from)->where('payment_status','paid')->sum('total');
        Mail::to($user)->send(new HaloMail('Your weekly Halo report','weekly-report',compact('user','subscribers','orders','revenue')));$sent++;
    }});$this->info("Sent {$sent} weekly Halo reports.");
})->purpose('Email weekly audience and commerce reports');
Schedule::command('halo:weekly-reports')->mondays()->at('08:00')->timezone('Africa/Lagos')->withoutOverlapping();
