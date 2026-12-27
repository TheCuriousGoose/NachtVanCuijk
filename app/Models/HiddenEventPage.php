<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_id', 'page'])]
class HiddenEventPage extends Model
{
    use FlushesPublicContent;

    public $timestamps = false;
}
