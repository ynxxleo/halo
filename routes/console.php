<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Mail\HaloMail;

Artisan::command('inspire', function () {
    $this->comment('Build something people want to tap.');
})->purpose('Display a MyGee message');

Artisan::command('halo:admin {email}',function(){
    $email=strtolower(trim((string)$this->argument('email')));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$this->error('Enter a valid email address.');return 1;}
    $user=User::whereRaw('LOWER(email) = ?',[$email])->first();
    if(!$user){$this->error('No MyGee account uses that email. Register normally first, then run this command again.');return 1;}
    $user->update(['role'=>'super_admin','is_active'=>true]);
    $this->info("{$user->email} is now a MyGee super administrator.");
    $this->line('Sign in at /admin/login with the same email, password, and emailed OTP.');
    return 0;
})->purpose('Promote an existing MyGee account to super administrator');

Artisan::command('halo:weekly-reports',function(){
    $from=now()->subWeek();$sent=0;
    User::with('planRecord')->where('is_active',true)->chunkById(200,function($users)use($from,&$sent){foreach($users as $user){
        if(!$user->hasPlanFeature('weekly_reports'))continue;
        $subscribers=$user->subscribers()->where('created_at','>=',$from)->count();
        $orders=$user->sales()->where('created_at','>=',$from)->count();
        $revenue=(int)$user->sales()->where('created_at','>=',$from)->where('payment_status','paid')->sum('total');
        Mail::to($user)->send(new HaloMail('Your weekly MyGee report','weekly-report',compact('user','subscribers','orders','revenue')));$sent++;
    }});$this->info("Sent {$sent} weekly MyGee reports.");
})->purpose('Email weekly audience and commerce reports');
Schedule::command('halo:weekly-reports')->mondays()->at('08:00')->timezone('Africa/Lagos')->withoutOverlapping();

if(config('sales_assistant.cron_worker'))Schedule::command('sales:work')->everyMinute()->withoutOverlapping(4);
Schedule::command('sales:maintain')->hourly()->withoutOverlapping(10);
