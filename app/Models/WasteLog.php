<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class WasteLog extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'ingredient_id', 'qty', 'reason', 'logged_by', 'logged_at', 'notes'];

    protected $casts = [
        'qty' => 'decimal:3',
        'logged_at' => 'datetime',
    ];

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}
