<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $table = 'sales_templates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['components' => 'array'];
    }

    public function supportsStaticText(): bool
    {
        if (str_contains(json_encode($this->components), '{{')) {
            return false;
        }
        foreach ($this->components ?? [] as $part) {
            if (! in_array(strtoupper($part['type'] ?? ''), ['HEADER', 'BODY', 'FOOTER'], true) || strtoupper($part['format'] ?? 'TEXT') !== 'TEXT') {
                return false;
            }
        }

        return true;
    }
}
