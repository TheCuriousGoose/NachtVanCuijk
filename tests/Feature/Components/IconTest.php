<?php

namespace Tests\Feature\Components;

use BladeUI\Icons\Exceptions\SvgNotFound;
use Illuminate\Support\Facades\File;
use Illuminate\View\ViewException;

class IconTest extends ComponentTestCase
{
    public function test_an_icon_is_inline_decoration_that_follows_the_text(): void
    {
        $html = $this->render('<x-icon name="plus" />');

        $this->assertXpathCount(1, '//svg[@class="icon"][@aria-hidden="true"][@focusable="false"][@width="1.25em"][@height="1.25em"][@stroke="currentColor"]', $html);
        $this->assertXpathCount(0, '//svg[@role]', $html);
        $this->assertXpathCount(0, '//svg[@aria-label]', $html);
        $this->assertXpathCount(2, '//svg/path', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_a_label_names_the_icon_and_is_escaped_once(): void
    {
        $label = 'Verwijder "A" & <B> $1';

        $html = $this->render('<x-icon name="trash-2" :label="$label" />', ['label' => $label]);

        $this->assertStringContainsString('aria-label="Verwijder &quot;A&quot; &amp; &lt;B&gt; $1"', $html);
        $this->assertXpathCount(1, '//svg[@role="img"]', $html);
        $this->assertXpathCount(0, '//svg[@aria-hidden]', $html);
        $this->assertXpathCount(0, '//b', $html);
    }

    public function test_classes_and_attributes_are_added(): void
    {
        $html = $this->render('<x-icon name="users" class="panel-stat__icon" data-kind="x" :title="$title" data-flag />', ['title' => 'a"b']);

        $this->assertXpathCount(1, '//svg[@class="icon panel-stat__icon"][@data-kind="x"][@title=\'a"b\'][@data-flag]', $html);
    }

    public function test_an_unknown_name_fails(): void
    {
        try {
            $this->render('<x-icon name="bestaat-niet" />');
            $this->fail('An unknown icon name was drawn.');
        } catch (ViewException $exception) {
            $cause = $exception;

            while ($cause instanceof ViewException) {
                $cause = $cause->getPrevious();
            }

            $this->assertInstanceOf(SvgNotFound::class, $cause);
        }
    }

    public function test_the_pack_registers_no_components_of_its_own(): void
    {
        $this->assertArrayNotHasKey('lucide-plus', app('blade.compiler')->getClassComponentAliases());
        $this->assertArrayNotHasKey('icon', app('blade.compiler')->getClassComponentAliases());
    }

    /** A misspelled name only fails when that part of a page is drawn, so check them all. */
    public function test_every_icon_named_in_a_view_exists(): void
    {
        $names = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $source = $file->getContents();
            preg_match_all('/<x-icon\s+name="([a-z0-9-]+)"/', $source, $written);
            preg_match_all('/\s(?:empty-)?icon="([a-z0-9-]+)"/', $source, $passed);
            $names = [...$names, ...$written[1], ...$passed[1]];
        }

        $this->assertNotEmpty($names);

        foreach (array_unique($names) as $name) {
            $this->assertStringContainsString('<svg', svg('lucide-'.$name)->contents(), $name);
        }
    }
}
