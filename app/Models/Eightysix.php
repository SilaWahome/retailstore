<?php

namespace App\Models;

use App\Traits\HasTenant;
use Illuminate\Database\Eloquent\Model;

class Eightysix extends Model
{
    use HasTenant;

    protected $fillable = ['tenant_id', 'menu_item_id', 'since', 'by_user', 'reason'];

    protected $casts = ['since' => 'datetime'];

    public function menuItem()
    {
        return $this->belongsTo(MenuItem::class);
    }
}
