<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class RestockSubscription extends Model
{
    protected $table = 'sales_restock_subscriptions';

    protected $guarded = ['id'];
}
