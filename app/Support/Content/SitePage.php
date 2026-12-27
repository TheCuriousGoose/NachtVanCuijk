<?php

namespace App\Support\Content;

interface SitePage
{
    public function key(): string;

    public function label(): string;

    public function path(): string;

    public function needsContent(): bool;
}
