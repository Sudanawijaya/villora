<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    use HasUuids;

    protected $table = 'media';

    protected $fillable = ['tenant_id', 'unit_id', 'object_key', 'alt', 'mime_type', 'sort_order'];
}
