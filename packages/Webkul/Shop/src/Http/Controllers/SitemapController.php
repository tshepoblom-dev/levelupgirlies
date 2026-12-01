<?php

namespace Webkul\Shop\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class SitemapController extends Controller
{
    /**
     * Serve the generated sitemap files from the root of the store. Search engines only accept
     * addresses which are below the folder of the sitemap.
     */
    public function show(string $file): Response
    {
        $disk = Storage::disk('public');

        abort_unless($disk->exists($file), 404);

        return response($disk->get($file), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
