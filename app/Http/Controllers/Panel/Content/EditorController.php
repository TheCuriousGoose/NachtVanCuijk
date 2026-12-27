<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\EditorBlocksRequest;
use App\Http\Requests\Panel\Content\EditorPhotoRequest;
use App\Http\Requests\Panel\Content\EditorRevisionRequest;
use App\Models\Event;
use App\Services\Content\EditorConfigBuilder;
use App\Services\Content\PageDraftService;
use App\Services\Content\PageService;
use App\Services\Images\ImageUploadService;
use App\Support\Content\SitePage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class EditorController extends Controller
{
    public function __construct(private PageDraftService $drafts, private EditorConfigBuilder $config, private PageService $pages) {}

    public function show(Event $event, string $page): Response
    {
        $page = $this->pages->findOrFail($page);

        return response()
            ->view('panel.content.editor.show', [
                'event' => $event,
                'page' => $page,
                'pageNames' => collect($this->pages->all())->mapWithKeys(fn (SitePage $other) => [$other->key() => $this->pages->label($other)]),
                'hidden' => $this->pages->isHidden($page, $event),
                'config' => $this->config->for($event, $page, $this->drafts->open($event, $page)),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function document(Event $event, string $page): Response
    {
        $page = $this->pages->findOrFail($page);
        $rendered = $this->drafts->render($event, $page, $this->drafts->current($event, $page));

        return response()
            ->view('components.editor.document', [
                'event' => $event,
                'title' => $this->pages->title($page),
            ] + $rendered)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function update(EditorBlocksRequest $request, Event $event, string $page): JsonResponse
    {
        $page = $this->pages->findOrFail($page);
        $draft = $this->drafts->save($event, $page, (int) $request->validated('revision'), $request->blocks(), $request->user()->getKey());

        return response()->json(['revision' => $draft->revision, 'savedAt' => $draft->updated_at->toIso8601String()]);
    }

    public function render(EditorBlocksRequest $request, Event $event, string $page): JsonResponse
    {
        $page = $this->pages->findOrFail($page);
        $rendered = $this->drafts->render($event, $page, $this->drafts->preview($event, $page, $request->blocks()));

        return response()->json(['html' => (object) $rendered['html']]);
    }

    public function photo(EditorPhotoRequest $request, Event $event, string $page): JsonResponse
    {
        $page = $this->pages->findOrFail($page);
        $path = $this->drafts->upload($event, $page, $request->file('photo'));
        [$width, $height] = ImageUploadService::sizeFromName($path);

        return response()->json(['path' => $path, 'url' => asset($path), 'width' => $width, 'height' => $height], 201);
    }

    public function publish(EditorRevisionRequest $request, Event $event, string $page): JsonResponse
    {
        $page = $this->pages->findOrFail($page);
        $result = $this->drafts->publish($event, $page, (int) $request->validated('revision'), $request->user()->getKey());

        return response()->json([
            'revision' => $result['revision'],
            'blocks' => $this->config->blocks($result['blocks']),
            'message' => match (true) {
                ! $result['published'] => 'Er was niets te wijzigen.',
                (bool) $event->is_active => 'De pagina op de website is bijgewerkt.',
                default => 'Opgeslagen voor deze editie.',
            },
        ]);
    }

    public function discard(EditorRevisionRequest $request, Event $event, string $page): JsonResponse
    {
        $page = $this->pages->findOrFail($page);
        $result = $this->drafts->discard($event, $page, (int) $request->validated('revision'), $request->user()->getKey());

        return response()->json(['revision' => $result['revision'], 'blocks' => $this->config->blocks($result['blocks'])]);
    }
}
