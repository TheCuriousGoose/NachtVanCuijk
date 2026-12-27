<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Classroom;
use App\Models\EventBlock;
use App\Models\Sponsor;
use App\Services\Content\PageBlocks;
use App\Services\Settings\SiteSettings;
use DOMDocument;
use DOMXPath;

/** What the editor shows in its frame. */
class EditorRenderTest extends EditorTestCase
{
    private const HOSTILE = '"><script>alert(1)</script><img src=x onerror=alert(1)> {datum}';

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($document);
    }

    /** @return list<string> */
    private function values(DOMXPath $xpath, string $query): array
    {
        return array_map(fn ($node) => $node->nodeValue, iterator_to_array($xpath->query($query)));
    }

    public function test_the_document_is_the_public_page_with_editor_attributes(): void
    {
        $hero = $this->block(BlockType::Hero, ['title' => 'Nacht op {datum}', 'body' => 'Voor **{tijd}** [meer](/over-ons "{adres}")']);
        $hidden = $this->block(BlockType::TextImage, ['title' => 'Verborgen blok', 'is_visible' => false]);
        $facts = $this->block(BlockType::Facts, [], [['title' => '{frietkar}', 'body' => null]]);

        $response = $this->get($this->url('document'))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('public-nav', false)->assertSee('public-footer', false)
            ->assertDontSee('public-layout__preview', false);
        $xpath = $this->xpath($response->getContent());

        $this->assertSame(["b{$hero->id}", "b{$hidden->id}", "b{$facts->id}"], $this->values($xpath, '//@data-editor-block'));
        $this->assertSame(1, $xpath->query("//*[@data-editor-block='b{$hidden->id}'][@data-editor-hidden]")->length);
        $title = "//*[@data-editor-block='b{$hero->id}']//h1[@data-editor-field='title'][@data-editor-format='plain']";
        $this->assertSame(1, $xpath->query($title)->length);
        $this->assertSame(['{datum}'], $this->values($xpath, "{$title}/span[@contenteditable='false']/@data-editor-token"));
        $this->assertSame(['5 maart 2027'], $this->values($xpath, "{$title}/span"));
        $this->assertSame(['{tijd}'], $this->values($xpath, "//div[@data-editor-field='body'][@data-editor-format='rich']//strong/span/@data-editor-token"));
        // A word inside an attribute is only filled in, so the tag stays whole.
        $this->assertSame(['Jan van Cuijkstraat 52, 5431 GC Cuijk'], $this->values($xpath, '//div[@data-editor-field="body"]//a/@title'));
        // Empty fields are there, and empty.
        $this->assertSame([''], $this->values($xpath, "//*[@data-editor-block='b{$hero->id}']//a[@data-editor-field='button_label']"));
        $item = $facts->items[0]->id;
        $this->assertSame([''], $this->values($xpath, "//li[@data-editor-item='i{$item}']/span[@data-editor-field='items.i{$item}.body']"));
        $this->assertSame(1, $xpath->query("//*[@data-editor-block='b{$hero->id}']//*[@data-editor-image='image']")->length);
    }

    public function test_a_link_to_a_setting_stays_written_as_its_placeholder(): void
    {
        app(SiteSettings::class)->save(['discord_url' => 'https://discord.gg/voorbeeld']);
        $this->block(BlockType::TextImage, ['body' => 'Kom op [Discord]({discord})', 'button_label' => 'Discord', 'button_url' => '{discord}']);

        $xpath = $this->xpath($this->get($this->url('document'))->getContent());
        $this->assertSame(['{discord}'], $this->values($xpath, '//div[@data-editor-field="body"]//a/@href'));
        $this->assertSame(1, $xpath->query('//a[@data-editor-field="button_label"][contains(@class, "public-section__link")]')->length);

        $this->change(fn (array $blocks) => $blocks)->assertOk();

        $this->assertSame('{discord}', EventBlock::sole()->button_url);
        $this->get('/')->assertSee('href="https://discord.gg/voorbeeld"', false);
    }

    public function test_the_public_page_has_no_editor_attributes(): void
    {
        foreach (BlockPage::cases() as $page) {
            app(PageBlocks::class)->createDefaults($this->event, [$page]);
        }
        Sponsor::factory()->create();
        Classroom::factory()->create();

        foreach (['/', '/over-ons', '/make-a-wish', '/contact'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('data-editor', false)->assertDontSee('editor-', false);
        }
    }

    public function test_every_type_can_be_selected_and_edited_even_when_empty(): void
    {
        foreach (BlockPage::cases() as $page) {
            $types = array_values(array_filter(BlockType::cases(), fn (BlockType $type) => $type->allowedOn($page)));
            $blocks = array_map(fn (BlockType $type) => $this->newBlock($type, ['key' => "n-{$type->value}"]), $types);

            $html = $this->postJson($this->url('render', $page), ['blocks' => $blocks])->assertOk()->json('html');

            foreach ($types as $type) {
                $xpath = $this->xpath($html["n-{$type->value}"]);
                $this->assertSame(1, $xpath->query("//*[@data-editor-block='n-{$type->value}']")->length, $type->value);
                // Facts only have a title for screen readers; it is changed in the sidebar.
                $names = $this->values($xpath, '//@data-editor-field');

                foreach (array_diff(array_intersect(['title', 'body', 'button_label'], $type->fields()), $type === BlockType::Facts ? ['title'] : []) as $field) {
                    $this->assertContains($field, $names, "{$type->value} {$field}");
                }

                if (in_array('image_path', $type->fields(), true)) {
                    $this->assertContains('image', $this->values($xpath, '//@data-editor-image'), $type->value);
                }
            }
        }
    }

    public function test_items_are_marked_even_when_empty(): void
    {
        foreach ([BlockType::Facts, BlockType::Steps, BlockType::Columns, BlockType::Photos] as $type) {
            $block = $this->newBlock($type, ['key' => 'n-block', 'items' => [$this->newItem(['key' => 'n-item'])]]);
            $xpath = $this->xpath($this->postJson($this->url('render'), ['blocks' => [$block]])->assertOk()->json('html.n-block'));

            $this->assertSame(1, $xpath->query("//*[@data-editor-item='n-item']")->length, $type->value);

            if (in_array('image_path', $type->itemFields(), true)) {
                $this->assertContains('items.n-item.image', $this->values($xpath, '//@data-editor-image'), $type->value);
            }

            foreach (array_intersect(['title', 'body'], $type->itemFields()) as $field) {
                $this->assertContains("items.n-item.{$field}", $this->values($xpath, '//@data-editor-field'), "{$type->value} {$field}");
            }
        }
    }

    public function test_typed_markup_stays_harmless_in_every_text_field(): void
    {
        foreach (BlockPage::cases() as $page) {
            $types = array_filter(BlockType::cases(), fn (BlockType $type) => $type->allowedOn($page));
            $blocks = array_values(array_map(function (BlockType $type) {
                $texts = array_fill_keys(array_intersect(['title', 'body', 'button_label'], $type->fields()), self::HOSTILE);
                $item = array_fill_keys(array_intersect(['title', 'body', 'link_label'], $type->itemFields()), self::HOSTILE);

                if (in_array('image_path', $type->fields(), true)) {
                    $texts['image'] = null;
                }

                return $this->newBlock($type, $texts + ['items' => $type->itemFields() === [] ? [] : [$this->newItem($item)]]);
            }, $types));

            $config = $this->open($page);
            $this->save($config['revision'], $blocks, $page)->assertOk();
            $outputs = [
                $this->postJson($this->url('render', $page), ['blocks' => $blocks])->assertOk()->json('html'),
                [$this->get($this->url('document', $page))->assertOk()->getContent()],
                [$this->get(route('panel.pages.preview', [$this->event, $page->value, 'concept' => 1]))->assertOk()->getContent()],
            ];

            foreach (array_merge(...array_map('array_values', $outputs)) as $html) {
                $this->assertStringNotContainsString('<script>alert', $html);
                $this->assertStringNotContainsString('<img src=x', $html);
                $this->assertSame(0, $this->xpath($html)->query('//*[@onerror]')->length);
            }
        }
    }

    public function test_photo_descriptions_cannot_leave_their_attribute(): void
    {
        $block = $this->block(BlockType::TextImage, ['image_path' => 'images/home/welcome-1400.jpg']);
        $blocks = $this->open()['blocks'];
        $blocks[0]['image']['alt'] = '" onload="alert(1)';

        $html = $this->postJson($this->url('render'), ['blocks' => $blocks])->assertOk()->json("html.b{$block->id}");

        $this->assertSame(['" onload="alert(1)'], $this->values($this->xpath($html), '//img/@alt'));
        $this->assertSame(0, $this->xpath($html)->query('//*[@onload]')->length);
    }

    public function test_rendering_follows_the_order_and_writes_nothing(): void
    {
        $photo = 'images/home/welcome-1400.jpg';
        $first = $this->block(BlockType::TextImage, ['title' => 'Een', 'image_path' => $photo]);
        $second = $this->block(BlockType::TextImage, ['title' => 'Twee', 'image_path' => $photo]);
        $blocks = $this->open()['blocks'];

        $html = $this->postJson($this->url('render'), ['blocks' => [$blocks[1], $blocks[0]]])->assertOk()->json('html');

        $this->assertSame(["b{$second->id}", "b{$first->id}"], array_keys($html));
        $this->assertStringContainsString('<h1 class="public-section__title"', $html["b{$second->id}"]);
        $this->assertStringContainsString('public-story--reverse', $html["b{$first->id}"]);
        $this->assertStringNotContainsString('public-story--reverse', $html["b{$second->id}"]);
        $this->assertFalse($this->draft()->hasDraft());
        $this->assertSame(1, EventBlock::find($first->id)->position);

        // A hidden block in front changes neither heading nor sides.
        $blocks[0]['visible'] = false;
        $html = $this->postJson($this->url('render'), ['blocks' => $blocks])->json('html');
        $this->assertStringContainsString('<h1 class="public-section__title"', $html["b{$second->id}"]);
        $this->assertStringNotContainsString('public-story--reverse', $html["b{$second->id}"]);
    }

    public function test_data_blocks_show_real_data_or_say_why_not(): void
    {
        $this->block(BlockType::Sponsors);
        $places = $this->block(BlockType::Places);
        $sponsors = fn () => $this->get($this->url('document'))->assertOk();

        $sponsors()->assertSee('Er zijn nog geen sponsors.')->assertSee('data-editor-blank', false);

        Sponsor::factory()->create(['name' => 'Echte sponsor']);
        Classroom::factory()->create(['number' => 'B2.07', 'capacity' => 10]);
        $sponsors()->assertSee('Echte sponsor')->assertSee('B2.07')->assertDontSee('Er zijn nog geen sponsors.');

        $this->event->update(['signups_open' => false]);
        $sponsors()->assertDontSee('B2.07')->assertSee('Alleen zichtbaar als de inschrijving open is.');
        $this->assertNotNull($places);
    }

    public function test_the_contact_form_cannot_be_sent_from_the_editor(): void
    {
        $block = $this->block(BlockType::ContactForm, ['title' => 'Contact', 'button_label' => 'Verstuur'], page: BlockPage::Contact);

        $xpath = $this->xpath($this->get($this->url('document', BlockPage::Contact))->assertOk()->getContent());

        $this->assertSame(1, $xpath->query("//*[@data-editor-block='b{$block->id}']//form")->length);
        $this->assertSame(0, $xpath->query('//form[@action]')->length);
        $this->assertSame(['Verstuur'], $this->values($xpath, '//button/span[@data-editor-field="button_label"]'));
    }

    public function test_forms_cannot_be_sent_from_the_editor_and_show_no_visitor(): void
    {
        Classroom::factory()->create();
        $this->withSession(['signup_confirmation' => $this->event->id, 'signup_ticket' => ['name' => 'Echte Bezoeker', 'classroom' => '9.99']]);

        foreach ([BlockPage::Signup, BlockPage::Confirmation, BlockPage::Competitions] as $page) {
            app(PageBlocks::class)->ensure($this->event, $page);
            $html = $this->get($this->url('document', $page))->assertOk()->assertDontSee('Echte Bezoeker')->getContent();

            $this->assertSame(0, $this->xpath($html)->query('//main//form[@action or @method!="dialog"]')->length, $page->value);
            $this->assertStringNotContainsString('recaptcha', $html);
            $this->assertContains('button_label', $this->values($this->xpath($html), '//main//@data-editor-field'), $page->value);
        }

        $this->get($this->url('document', BlockPage::Confirmation))->assertSee('Sam Voorbeeld');
    }

    public function test_an_empty_page_renders(): void
    {
        $this->get($this->url('document'))->assertOk()->assertSee('<h1 class="visually-hidden">Nacht van Cuijk</h1>', false);
        $this->postJson($this->url('render'), ['blocks' => []])->assertOk()->assertExactJson(['html' => []]);
    }
}
