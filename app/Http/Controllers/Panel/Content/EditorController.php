<?php

namespace App\Http\Controllers\Panel\Content;

use App\Enums\BlockPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\EditorBlocksRequest;
use App\Http\Requests\Panel\Content\EditorPhotoRequest;
use App\Http\Requests\Panel\Content\EditorRevisionRequest;
use App\Models\Event;
use App\Services\Content\EditorConfig;
use App\Services\Content\PageDrafts;
use App\Services\Images\ImageUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** The visual editor of one page of an edition. Changes go to a draft until they are published. */
class EditorController extends Controller
{
    public function __construct(private PageDrafts $drafts, private EditorConfig $config) {}

    public function show(Event $event, BlockPage $page): Response
    {
        return response()
            ->view('panel.content.editor.show', [
                'event' => $event,
                'page' => $page,
                'config' => $this->config->for($event, $page, $this->drafts->open($event, $page)),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /** The full page for the frame of the editor. */
    public function document(Event $event, BlockPage $page): Response
    {
        $rendered = $this->drafts->render($event, $page, $this->drafts->current($event, $page));

        return response()
            ->view('components.editor.document', [
                'event' => $event,
                // As the views in resources/views/pages do.
                'title' => $page->title(),
            ] + $rendered)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function update(EditorBlocksRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $draft = $this->drafts->save($event, $page, (int) $request->validated('revision'), $request->blocks(), $request->user()->getKey());

        return response()->json(['revision' => $draft->revision, 'savedAt' => $draft->updated_at->toIso8601String()]);
    }

    public function render(EditorBlocksRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $rendered = $this->drafts->render($event, $page, $this->drafts->preview($event, $page, $request->blocks()));

        // An object, also for a page without blocks.
        return response()->json(['html' => (object) $rendered['html']]);
    }

    public function photo(EditorPhotoRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $path = $this->drafts->upload($event, $page, $request->file('photo'));
        [$width, $height] = ImageUploads::sizeFromName($path);

        return response()->json(['path' => $path, 'url' => asset($path), 'width' => $width, 'height' => $height], 201);
    }

    public function publish(EditorRevisionRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $result = $this->drafts->publish($event, $page, (int) $request->validated('revision'), $request->user()->getKey());

        return response()->json([
            'revision' => $result['revision'],
            'blocks' => $this->config->blocks($result['blocks']),
            'message' => match (true) {
                ! $result['published'] => 'Er was niets te wijzigen.',
                (bool) $event->is_active => 'De pagina op de website is bijgewerkt.',
                default => 'Opgeslagen. Deze editie staat nog niet op de website.',
            },
        ]);
    }

    public function discard(EditorRevisionRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $result = $this->drafts->discard($event, $page, (int) $request->validated('revision'), $request->user()->getKey());

        return response()->json(['revision' => $result['revision'], 'blocks' => $this->config->blocks($result['blocks'])]);
    }
}
