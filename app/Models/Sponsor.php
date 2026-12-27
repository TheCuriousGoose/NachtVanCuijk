<?php

namespace App\Models;

use App\Models\Concerns\HasUploadedImage;
use Database\Factories\SponsorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** logo_path is relative to public/, so render it with asset(). */
#[Fillable(['name', 'logo_path', 'website_url'])]
class Sponsor extends Model
{
    /** @use HasFactory<SponsorFactory> */
    use HasFactory;

    use HasUploadedImage;

    public function imageColumn(): string
    {
        return 'logo_path';
    }

    public function imageFolder(): string
    {
        return 'sponsors';
    }
}
