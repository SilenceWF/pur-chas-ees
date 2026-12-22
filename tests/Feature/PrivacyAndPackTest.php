<?php

namespace Tests\Feature;

use App\Models\PurchaseRequest;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Privacy;
use App\Services\Requests;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PrivacyAndPackTest extends TestCase
{
    public function test_old_drafts_go_but_records_and_their_names_stay(): void
    {
        $this->installDemo();
        $draft = $this->draft('it');
        $record = $this->draft();
        app(Requests::class)->submit($record, $this->person('operator'));
        DB::table('purchase_requests')->where('id', $draft->id)->update(['updated_at' => now()->subDays(91)]);
        [$kept, $gone] = [$this->person('operator'), $this->person('it')];
        foreach ([$kept, $gone] as $user) {
            $user->update(['is_active' => false]);
            $user->forceFill(['deactivated_at' => now()->subMonths(13)])->save();
        }

        app(Privacy::class)->prune();

        $this->assertNull(PurchaseRequest::find($draft->id));
        $this->assertNotNull(PurchaseRequest::find($record->id));
        $this->assertNotNull($kept->fresh()->email);
        $this->assertNull($gone->fresh()->email);
    }

    public function test_the_skeleton_pack_is_valid_and_a_bad_flow_is_refused(): void
    {
        app(PackLoader::class)->read(base_path('packs/_skeleton'));

        $dir = storage_path('framework/testing/bad-pack');
        File::deleteDirectory($dir);
        File::copyDirectory(base_path('packs/demo'), $dir);
        File::put($dir.'/flow.yaml', "steps:\n  - { key: x, name: X, approver: 'department:nowhere' }\n");
        try {
            app(PackLoader::class)->read($dir);
            $this->fail('expected the pack to be refused');
        } catch (PackException $e) {
            $this->assertStringContainsString('flow.yaml', implode(' ', $e->errors));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_amounts_are_read_the_greek_and_the_english_way(): void
    {
        $this->assertSame(150000, Money::parse('1.500', 2, 'el'));
        $this->assertSame(150, Money::parse('1.500', 2, 'en'));
        $this->assertSame(123456, Money::parse('1.234,56', 2, 'en'));
        $this->assertSame(123456, Money::parse('1,234.56', 2, 'el'));
        $this->assertSame(1250, Money::parse('12,5', 2, 'el'));
        $this->assertNull(Money::parse('12,345', 2, 'el'));
        $this->assertNull(Money::parse('-5'));
    }
}
