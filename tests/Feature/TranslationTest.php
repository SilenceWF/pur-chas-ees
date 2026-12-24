<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A missing string shows its key on the page. Every key written in a view or a class exists in both languages. */
class TranslationTest extends TestCase
{
    public function test_every_key_exists_in_both_languages(): void
    {
        $missing = [];
        foreach ([...File::allFiles(resource_path('views')), ...File::allFiles(app_path())] as $file) {
            preg_match_all("/(?:__|trans|trans_choice|@lang)\\(\\s*'([a-z_]+(?:\\.[A-Za-z0-9_-]+)+)'\\s*[,)]/", $file->getContents(), $found);
            foreach (array_unique($found[1]) as $key) {
                foreach (['el', 'en'] as $locale) {
                    if (! app('translator')->hasForLocale($key, $locale)) {
                        $missing[] = "$locale $key ({$file->getRelativePathname()})";
                    }
                }
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_the_import_page_explains_every_column(): void
    {
        $this->installDemo();
        foreach (['el', 'en'] as $locale) {
            $admin = $this->person('admin');
            $admin->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale])->actingAs($admin)->get('/admin/users/import')->assertOk()->assertDontSee('admin.import.');
        }
    }
}
