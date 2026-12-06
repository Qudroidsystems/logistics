<?php

namespace Tests\Unit;

use App\Modules\Notifications\NotificationService;
use App\Modules\Notifications\NotificationTemplates;
use App\Modules\Notifications\NotificationTemplatesFr;
use App\Support\Locale;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    public function test_picks_a_supported_language_from_the_browser(): void
    {
        config(['region.languages' => ['en', 'fr']]);
        $this->assertSame('fr', Locale::fromHeader('fr-CA,fr;q=0.9,en;q=0.8'));
        $this->assertSame('en', Locale::fromHeader('de-DE,en-US;q=0.7,fr;q=0.5'));
        $this->assertSame('fr', Locale::fromHeader('en;q=0.4, fr-CA;q=0.9'));
        $this->assertNull(Locale::fromHeader('de,es'));
        $this->assertNull(Locale::fromHeader(''));
        $this->assertSame('fr', Locale::normalise('FR_ca'));
    }

    public function test_one_language_installs_ignore_french(): void
    {
        config(['region.languages' => ['en']]);
        $this->assertFalse(Locale::multi());
        $this->assertNull(Locale::normalise('fr'));
        $this->assertSame('en', Locale::forUser(123));
    }

    public function test_french_notifications_fall_back_to_english(): void
    {
        $en = NotificationTemplates::ALL['delivery.assigned'];
        $fr = NotificationService::localised($en, 'delivery.assigned', 'fr');
        $this->assertSame(NotificationTemplatesFr::ALL['delivery.assigned']['title'], $fr['title']);
        $this->assertSame($en['email'] ?? null, $fr['email'] ?? null, 'channel flags kept');
        $staff = NotificationTemplates::ALL['system.problem'];
        $this->assertSame($staff, NotificationService::localised($staff, 'system.problem', 'fr'));
        $this->assertSame($en, NotificationService::localised($en, 'delivery.assigned', 'en'));
    }

    public function test_french_templates_keep_the_same_placeholders(): void
    {
        foreach (NotificationTemplatesFr::ALL as $key => $fr) {
            $this->assertArrayHasKey($key, NotificationTemplates::ALL, "$key is not an English template");
            foreach (['title', 'body'] as $part) {
                preg_match_all('/\{(\w+)\}/', NotificationTemplates::ALL[$key][$part], $a);
                preg_match_all('/\{(\w+)\}/', $fr[$part], $b);
                sort($a[1]);
                sort($b[1]);
                $this->assertSame(array_values(array_unique($a[1])), array_values(array_unique($b[1])), "$key $part placeholders");
            }
        }
    }

    public function test_french_file_has_every_placeholder_of_its_key(): void
    {
        $fr = json_decode(file_get_contents(base_path('lang/fr.json')), true);
        $this->assertNotEmpty($fr);
        foreach ($fr as $en => $text) {
            preg_match_all('/:([a-z]+)/', $en, $a);
            foreach ($a[1] as $p) {
                $this->assertStringContainsString(':'.$p, $text, "\"$en\" lost :$p");
            }
        }
        app()->setLocale('fr');
        $this->assertSame('Le champ courriel est obligatoire.', __('validation.required', ['attribute' => __('validation.attributes.email')]));
    }
}
