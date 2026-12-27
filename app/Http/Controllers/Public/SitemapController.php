<?php

namespace App\Http\Controllers\Public;

use App\Enums\StandardPage;
use App\Http\Controllers\Controller;
use App\Services\Content\PageService;
use App\Support\Content\SitePage;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function sitemap(PageService $pages): Response
    {
        $addresses = array_map(
            fn (SitePage $page) => $page === StandardPage::Home ? url('/').'/' : url($page->path()),
            array_values(array_filter($pages->linkable(), $pages->isOnWebsite(...))),
        );

        return response()
            ->view('pages.sitemap', ['addresses' => $addresses])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        return response("User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
