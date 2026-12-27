<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_id', 'page'])]
class HiddenEventPage extends Model
{
    public $timestamps = false;
}
