<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Rate extends Model
{
    use HasUuids;

    protected $table = 'rates';

    protected $fillable = ['tenant_id', 'unit_id', 'stay_date', 'amount_idr'];
}
