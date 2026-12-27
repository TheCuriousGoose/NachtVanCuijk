<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/** Own cookie and folder: the short website sessions would garbage-collect the longer panel ones. */
class EnsureSeparatePanelSession
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('panel', 'panel/*')) {
            return $next($request);
        }

        $original = config('session');
        $files = $original['files'].DIRECTORY_SEPARATOR.'panel';

        if ($original['driver'] === 'file') {
            File::ensureDirectoryExists($files);
        }

        config([
            'session.lifetime' => max($original['lifetime'], $original['panel_lifetime']),
            'session.cookie' => $original['cookie'].'-panel',
            'session.files' => $files,
        ]);

        // A long running process may have built the session store already.
        app('session')->driver()->setName(config('session.cookie'));

        try {
            return $next($request);
        } finally {
            config(['session' => $original]);
            app('session')->driver()->setName($original['cookie']);
        }
    }
}
