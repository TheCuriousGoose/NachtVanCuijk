<?php

namespace Tests\Feature\Components;

class FormTest extends ComponentTestCase
{
    public function test_field_links_label_hint_and_inherited_control(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-form.field name="student_number" label="Leerlingnummer" hint="Gebruik anders je postcode" required class="signup__field--full">
                <x-form.input placeholder="Hier..." />
            </x-form.field>
        BLADE);

        $this->assertXpathCount(1, '//div[@class="form-field signup__field--full"]/label[@class="form-field__label"][@for="student_number"]/span[@class="form-field__required"][.="(verplicht)"]', $html);
        $this->assertXpathCount(1, '//div/p[@class="form-field__hint"][@id="student_number-hint"][.="Gebruik anders je postcode"]', $html);
        $this->assertXpathCount(1, '//div/input[@class="form-input"][@type="text"][@name="student_number"][@id="student_number"][@required][@placeholder="Hier..."][@aria-describedby="student_number-hint"]', $html);
        $this->assertXpathCount(0, '//input[@aria-invalid]', $html);
        $this->assertXpathCount(0, '//span[@class="form-field__error"]', $html);
    }

    public function test_optional_field_has_no_required_marker_and_passes_attributes_through(): void
    {
        $html = $this->render('<x-form.field name="classroom_id" label="A" data-classroom-field hidden><x-form.input /></x-form.field>');

        $this->assertXpathCount(1, '//div[@class="form-field"][@data-classroom-field][@hidden]', $html);
        $this->assertXpathCount(0, '//label/span', $html);
        $this->assertXpathCount(0, '//input[@required]', $html);
        $this->assertXpathCount(0, '//input[@aria-describedby]', $html);
    }

    public function test_small_variant_marks_field_label_and_control(): void
    {
        $html = $this->render('<x-form.field name="search" label="Zoek" variant="small"><x-form.input variant="small" /></x-form.field>');

        $this->assertXpathCount(1, '//div[@class="form-field form-field--small"]/label[@class="form-field__label form-field__label--small"]', $html);
        $this->assertXpathCount(1, '//input[@class="form-input form-input--small"]', $html);
    }

    public function test_errors_are_shown_and_linked_to_the_control(): void
    {
        $this->withViewErrors(['email' => 'Vul een <geldig> adres in']);

        $html = $this->render(<<<'BLADE'
            <x-form.field name="email" label="Email" hint="Geen KW1C adres"><x-form.input type="email" /></x-form.field>
        BLADE);

        $this->assertXpathCount(1, '//span[@class="form-field__error"][@id="email-error"][.="Vul een <geldig> adres in"]', $html);
        $this->assertXpathCount(1, '//input[@aria-invalid="true"][@aria-describedby="email-hint email-error"]', $html);
        $this->assertStringContainsString('&lt;geldig&gt;', $html);
    }

    public function test_error_slot_replaces_the_message(): void
    {
        $this->withViewErrors(['email' => 'standaard']);

        $html = $this->render('<x-form.field name="email"><x-form.input /><x-slot:error><a href="#">Eigen</a></x-slot:error></x-form.field>');

        $this->assertSame(['Eigen'], $this->texts('//span[@id="email-error"]/a', $html));
        $this->assertStringNotContainsString('standaard', $html);
    }

    public function test_input_keeps_old_value_and_escapes_it(): void
    {
        $this->withOld(['first_name' => '"><script>x</script>']);

        $html = $this->render('<x-form.input name="first_name" value="Standaard" />');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertXpathCount(1, '//input[@value=\'"><script>x</script>\']', $html);
    }

    public function test_input_value_is_the_fallback_and_passwords_are_never_filled(): void
    {
        $this->withOld(['password' => 'geheim']);

        $this->assertXpathCount(1, '//input[@value="A & B"]', $this->render('<x-form.input name="n" :value="$v" />', ['v' => 'A & B']));
        $this->assertXpathCount(0, '//input[@value]', $this->render('<x-form.input name="password" type="password" value="x" />'));
    }

    public function test_attributes_are_merged_and_bound_values_escaped_once(): void
    {
        $html = $this->render(
            '<x-form.input name="n" class="extra" autocomplete="off" :placeholder="$p" aria-describedby="extra" id="eigen" />',
            ['p' => 'A & B'],
        );

        $this->assertXpathCount(1, '//input[@id="eigen"][@class="form-input extra"][@autocomplete="off"][@placeholder="A & B"][@aria-describedby="extra"]', $html);
        $this->assertSame(1, substr_count($html, ' id='));
        $this->assertSame(1, substr_count($html, ' name='));
    }

    public function test_array_names_map_to_dot_notation(): void
    {
        $this->withViewErrors(['user.name' => 'fout']);
        $this->withOld(['user' => ['name' => 'Jan']]);

        $html = $this->render('<x-form.field name="user[name]"><x-form.input /></x-form.field>');

        $this->assertXpathCount(1, '//input[@name="user[name]"][@id="user-name"][@value="Jan"][@aria-describedby="user-name-error"]', $html);
    }

    public function test_datetime_and_number_inputs(): void
    {
        $value = new \DateTimeImmutable('2025-12-18 17:00:00');

        $html = $this->render('<x-form.input type="datetime-local" name="starts_at" :value="$value" />', ['value' => $value]);
        $this->assertXpathCount(1, '//input[@type="datetime-local"][@value="2025-12-18T17:00"]', $html);

        $number = $this->render('<x-form.input type="number" name="price" min="0" step="0.01" :value="0" />');
        $this->assertXpathCount(1, '//input[@type="number"][@value="0"][@min="0"][@step="0.01"]', $number);

        $this->withOld(['starts_at' => '2026-06-12T18:30']);
        $old = $this->render('<x-form.input type="datetime-local" name="starts_at" :value="$value" />', ['value' => $value]);
        $this->assertXpathCount(1, '//input[@value="2026-06-12T18:30"]', $old);
    }

    public function test_checkbox_checked_prop_and_label(): void
    {
        $html = $this->render('<x-form.checkbox name="games[]" :value="3" :label="$label" checked data-x="1" class="extra" />', ['label' => 'A & <B>']);

        $this->assertXpathCount(1, '//label[@class="form-checkbox extra"][@for="games-3"]/input[@type="checkbox"][@id="games-3"][@name="games[]"][@value="3"][@checked][@data-x="1"]', $html);
        $this->assertStringContainsString('A &amp; &lt;B&gt;', $html);
        $this->assertXpathCount(0, '//input[@checked]', $this->render('<x-form.checkbox name="games[]" :value="3" label="a" />'));
    }

    public function test_checkbox_old_input_wins_also_when_everything_was_unticked(): void
    {
        $this->withOld(['name' => 'x']);
        $this->assertXpathCount(0, '//input[@checked]', $this->render('<x-form.checkbox name="games[]" :value="3" label="a" checked />'));

        $this->withOld(['games' => ['4']]);
        $this->assertXpathCount(1, '//input[@checked]', $this->render('<x-form.checkbox name="games[]" :value="4" label="a" />'));
    }

    public function test_image_field_shows_preview_types_and_links_them(): void
    {
        $html = $this->render(
            '<x-form.field name="logo" label="Logo" required><x-form.image :current="$path" alt="Logo" /></x-form.field>',
            ['path' => 'storage/sponsors/a.png'],
        );

        $this->assertXpathCount(1, '//img[@class="form-image__preview"][@src="'.asset('storage/sponsors/a.png').'"][@alt="Logo"]', $html);
        $this->assertXpathCount(1, '//input[@type="file"][@class="form-image__input"][@name="logo"][@id="logo"][@accept="image/jpeg,image/png,image/webp"][@aria-describedby="logo-types"]', $html);
        $this->assertXpathCount(0, '//input[@required]', $html);
        $this->assertSame(['JPG, PNG of WebP, maximaal 15 MB. Een foto van je telefoon kan zo.'], $this->texts('//p[@id="logo-types"]', $html));
    }

    public function test_image_field_without_current_image_is_required_and_shows_errors(): void
    {
        $this->withViewErrors(['logo' => 'Te <groot>']);

        $html = $this->render('<x-form.field name="logo" required><x-form.image /></x-form.field>');

        $this->assertXpathCount(0, '//img', $html);
        $this->assertXpathCount(1, '//input[@required][@aria-invalid="true"][@aria-describedby="logo-types logo-error"]', $html);
        $this->assertStringContainsString('Te &lt;groot&gt;', $html);
    }

    public function test_field_for_overrides_the_control_id(): void
    {
        $html = $this->render('<x-form.field name="email" for="comp-email" label="Email"><x-form.input /></x-form.field>');

        $this->assertXpathCount(1, '//label[@for="comp-email"]', $html);
        $this->assertXpathCount(1, '//input[@id="comp-email"][@name="email"]', $html);
    }

    public function test_select_renders_options_placeholder_and_selection(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-form.field name="visitor" label="Bezoeker" required>
                <x-form.select :options="['1' => 'Kijken', '0' => 'Meedoen']" :selected="false" />
            </x-form.field>
        BLADE);

        $this->assertSame(['Maak een keuze', 'Kijken', 'Meedoen'], $this->texts('//select[@class="form-select"][@name="visitor"][@id="visitor"][@required]/option', $html));
        $this->assertXpathCount(1, '//option[@selected]', $html);
        $this->assertXpathCount(1, '//option[@value="0"][@selected]', $html);
    }

    public function test_select_prefers_old_input_and_shows_errors(): void
    {
        $this->withOld(['classroom_id' => '7']);
        $this->withViewErrors(['classroom_id' => 'Lokaal is vol']);

        $html = $this->render(
            '<x-form.field name="classroom_id"><x-form.select :options="$options" selected="3" /></x-form.field>',
            ['options' => collect([3 => '1.01', 7 => '<1.02>'])],
        );

        $this->assertXpathCount(1, '//option[@value="7"][@selected]', $html);
        $this->assertXpathCount(1, '//option[@selected]', $html);
        $this->assertXpathCount(1, '//select[@aria-invalid="true"][@aria-describedby="classroom_id-error"]', $html);
        $this->assertStringContainsString('&lt;1.02&gt;', $html);
    }

    public function test_select_without_placeholder_accepts_slot_options(): void
    {
        $html = $this->render('<x-form.select name="s" :placeholder="false"><option value="x">X</option></x-form.select>');

        $this->assertSame(['X'], $this->texts('//option', $html));
    }
}
