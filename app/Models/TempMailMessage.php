<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TempMailMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'temp_mail_id',
        'sender',
        'subject',
        'text_body',
        'html_body',
        'received_at',
    ];

    protected $casts = [
        'received_at' => 'datetime',
    ];

    public function tempMail(): BelongsTo
    {
        return $this->belongsTo(TempMail::class);
    }

    /**
     * Body terbaik buat ditampilin: text dulu, fallback strip tag html
     */
    public function getDisplayBodyAttribute(): string
    {
        if (!empty($this->text_body)) {
            return $this->text_body;
        }

        if (!empty($this->html_body)) {
            return trim(strip_tags($this->html_body));
        }

        return '(Tidak ada isi pesan)';
    }
}
