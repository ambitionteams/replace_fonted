<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A contact / sales enquiry from /contact. Admin inbox arrives in Phase 5. */
class Inquiry extends Model
{
    protected $fillable = ['department', 'name', 'email', 'phone', 'company', 'gstin', 'subject', 'message', 'status', 'ip', 'user_agent'];
}
