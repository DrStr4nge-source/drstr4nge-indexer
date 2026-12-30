<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eine NZB, die ein Uploader hochgeladen hat (auch abgelehnte). */
class Upload extends Model
{
    protected $guarded = [];
    protected $casts = ['counts' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }
}
