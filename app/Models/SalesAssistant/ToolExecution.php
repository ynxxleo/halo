<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class ToolExecution extends Model
{
    protected $table = 'sales_tool_executions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['result' => 'encrypted:array'];
    }
}
