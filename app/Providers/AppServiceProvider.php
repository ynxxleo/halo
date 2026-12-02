<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}
    public function boot(): void
    {
        \App\Models\Order::updated(function(\App\Models\Order $order){
            if(!config('sales_assistant.enabled')||data_get($order->metadata,'source')!=='whatsapp_ai'||!$order->wasChanged('fulfillment_status'))return;
            $id=$order->id;$status=$order->fulfillment_status;$conversationId=data_get($order->metadata,'sales_conversation_id');
            \DB::afterCommit(function()use($id,$status,$conversationId){
                $c=\App\Models\SalesAssistant\Conversation::find($conversationId);if(!$c)return;
                $service=app(\App\Services\SalesAssistant\Followups::class);
                $service->schedule($c,'delivery_update',$id.':'.$status);
                if(in_array($status,['fulfilled','delivered','completed'],true)){$service->schedule($c,'completion',(string)$id);$service->schedule($c,'feedback',(string)$id);}
            });
        });
    }
}
