<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReferralStatusHistory extends Model
{
    use HasFactory;

    protected $table = 'referral_status_history';

    protected $fillable = [
        'referral_id',
        'from_status',
        'to_status',
        'changed_by',
        'note',
    ];

    protected $casts = [
        'from_status' => 'string',
        'to_status' => 'string',
    ];

    public function referral()
    {
        return $this->belongsTo(Referral::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
