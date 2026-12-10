<?php

namespace App\Support;

use Illuminate\Support\Str;

class MenuPhoto
{
    public static function pathFor(string $productName): string
    {
        $photo = 'menu-photos/'.Str::slug($productName).'.webp';

        return is_file(public_path($photo)) ? $photo : 'menu-photos/bakery-placeholder.webp';
    }
}
