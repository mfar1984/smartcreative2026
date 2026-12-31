<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One word of a language's base list. Loaded from a file; staff change the list through WordChange. */
class WordEntry extends Model
{
    public $timestamps = false;

    protected $fillable = ['language', 'word'];
}
