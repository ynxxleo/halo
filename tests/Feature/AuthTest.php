<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\HaloMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;
    public function test_user_can_register(): void {
        Mail::fake();$code=null;
        $this->post('/register',['name'=>'Test User','email'=>'test@example.com','phone'=>'+2348012345678','password'=>'password','password_confirmation'=>'password'])->assertRedirect(route('login.otp'));
        $this->assertGuest();Mail::assertSent(HaloMail::class,function($mail)use(&$code){$code=$mail->data['code']??null;return $mail->template==='login-otp';});
        $this->post(route('login.otp.verify'),['code'=>$code])->assertRedirect(route('onboarding.plans'));
        $this->assertAuthenticated();$this->assertNotNull(User::first()->email_verified_at);Mail::assertQueued(HaloMail::class,fn($mail)=>$mail->template==='signup');
    }
    public function test_admin_area_rejects_regular_users(): void {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }
}
