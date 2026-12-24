<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Assignment extends Model
{
    use HasUuids;

    protected $table = 'assignments';

    protected $fillable = ['tenant_id', 'membership_id', 'property_id'];
}
