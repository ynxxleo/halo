<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HaloAssistantTest extends TestCase
{
    use RefreshDatabase;

    private function user():User
    {
        $user=User::factory()->create(['name'=>'Kemi Ade']);
        Profile::create(['user_id'=>$user->id,'display_name'=>'Kemi','slug'=>'kemi']);
        Order::create(['seller_id'=>$user->id,'email'=>'buyer@example.com','status'=>'completed','payment_status'=>'paid','fulfillment_status'=>'delivered','currency'=>'NGN','subtotal'=>50000,'total'=>50000]);
        return $user;
    }

    public function test_account_assistant_answers_revenue_from_owned_data():void
    {
        config(['services.openai.key'=>null]);
        $user=$this->user();
        $this->actingAs($user)->get(route('halo-ai'))->assertOk()->assertSee('Ask about your MyGee');
        $this->actingAs($user)->postJson(route('halo-ai.message'),['content'=>'How much have I made?'])
            ->assertOk()->assertJsonPath('reply',fn($reply)=>str_contains($reply,'**₦50,000**')&&str_contains($reply,'my gee')&&str_contains($reply,'**1 paid order**'));
        $this->assertDatabaseHas('halo_assistant_messages',['user_id'=>$user->id,'role'=>'user']);
        $this->assertDatabaseHas('halo_assistant_messages',['user_id'=>$user->id,'role'=>'assistant']);
    }

    public function test_openai_responses_api_is_called_server_side_when_configured():void
    {
        config(['services.openai.key'=>'test-key','services.openai.model'=>'gpt-5.6-luna']);
        Http::fake(['api.openai.com/*'=>Http::response(['output'=>[['content'=>[['type'=>'output_text','text'=>'Your paid revenue is ₦50,000.']]]]],200)]);
        $user=$this->user();
        $this->actingAs($user)->postJson(route('halo-ai.message'),['content'=>'Summarize my account'])->assertOk()->assertJson(['reply'=>"My gee,\n\nYour paid revenue is ₦50,000."]);
        Http::assertSent(fn($request)=>$request->url()==='https://api.openai.com/v1/responses'&&$request['model']==='gpt-5.6-luna');
    }

    public function test_transaction_document_request_returns_private_download():void
    {
        config(['services.openai.key'=>null]);
        $user=$this->user();
        $user->sales()->first()->items()->create([
            'name'=>'Creator guide','quantity'=>1,'unit_price'=>50000,'total'=>50000,
        ]);

        $this->actingAs($user)->postJson(route('halo-ai.message'),[
            'content'=>'Please generate a document of all my transactions',
        ])->assertOk()
            ->assertJsonPath('attachment.url',route('halo-ai.transactions'))
            ->assertJsonPath('attachment.label','Download transaction report');

        $download=$this->actingAs($user)->get(route('halo-ai.transactions'));
        $download->assertOk()->assertHeader('content-type','text/csv; charset=UTF-8');
        $this->assertStringContainsString('Creator guide',$download->streamedContent());

        auth()->logout();
        $this->get(route('halo-ai.transactions'))->assertRedirect(route('login'));
    }

    public function test_assistant_can_update_owned_social_link():void
    {
        config(['services.openai.key'=>null]);
        $user=$this->user();

        $this->actingAs($user)->postJson(route('halo-ai.message'),[
            'content'=>'Change my X link to https://dribbble.com/sh',
        ])->assertOk()->assertJsonFragment([
            'reply'=>'Done, my gee — I added `https://dribbble.com/sh` as your **X / Twitter link**. The change is now live anywhere your social accounts are shown.',
        ]);

        $this->assertSame('https://dribbble.com/sh',$user->profile->fresh()->socials['x']);
    }

    public function test_assistant_answers_today_sales_from_dated_orders():void
    {
        config(['services.openai.key'=>null]);
        $user=$this->user();

        $this->actingAs($user)->postJson(route('halo-ai.message'),[
            'content'=>'Did I make sales today?',
        ])->assertOk()
            ->assertJsonPath('reply',fn($reply)=>str_contains($reply,'1 order today')&&str_contains($reply,'₦50,000'));
    }

    public function test_assistant_guides_and_publishes_a_real_product_with_collection():void
    {
        config(['services.openai.key'=>null]);$user=$this->user();
        $messages=['Can you help me create a product','Creator Playbook','A practical guide for new creators','digital','15000','unlimited','Guides'];
        foreach($messages as $message)$this->actingAs($user)->postJson(route('halo-ai.message'),['content'=>$message])->assertOk();
        $this->assertDatabaseMissing('products',['user_id'=>$user->id,'name'=>'Creator Playbook']);
        $this->postJson(route('halo-ai.message'),['content'=>'Yes, publish it'])->assertOk()->assertJsonPath('action.url',route('commerce'));
        $product=$user->products()->where('name','Creator Playbook')->firstOrFail();
        $this->assertSame(15000,$product->price);$this->assertSame('halo_ai',$product->metadata['created_by']);
        $this->assertTrue($product->collections()->where('name','Guides')->exists());
        $this->assertDatabaseHas('halo_assistant_actions',['user_id'=>$user->id,'type'=>'product_create','status'=>'completed']);
    }
}
