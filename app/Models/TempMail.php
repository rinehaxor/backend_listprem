<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TempMail extends Model
{
    use HasFactory;

    protected $fillable = [
        'email',
        'token',
        'keterangan',
        'source',
        'source_user',
    ];

    protected $hidden = [
        'token',
    ];

    /**
     * Pesan yang masuk ke inbox temp mail ini
     */
    public function messages(): HasMany
    {
        return $this->hasMany(TempMailMessage::class)->latest('received_at')->latest('id');
    }
}
