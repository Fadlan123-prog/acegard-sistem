<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class InvoicePayment extends Model
{
    use Auditable;

    protected $fillable = [
        'payable_type', 'payable_id', 'amount', 'kind', 'method', 'paid_at',
        'received_by', 'notes', 'voided_at', 'voided_by',
    ];

    protected $casts = [
        'amount'    => 'integer',
        'paid_at'   => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function payable()
    {
        return $this->morphTo();
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }
}
