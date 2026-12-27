<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use FlushesPublicContent;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;
}
