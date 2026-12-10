<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/** A message a customer sent from the store website's contact form. */
class ContactMessage extends Model
{
    protected $table = 'ecom_contact_messages';

    protected $fillable = [
        'business_id', 'store_id', 'name', 'email', 'phone', 'subject', 'message', 'fields', 'branch', 'read_at', 'ip',
    ];

    protected function casts(): array
    {
        return [
            'fields'  => 'array',
            'read_at' => 'datetime',
        ];
    }
}
