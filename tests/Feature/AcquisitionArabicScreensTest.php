<?php

namespace Tests\Feature;

use App\Filament\Resources\PropertyAcquisitionResource\Pages\CreatePropertyAcquisition;
use App\Filament\Resources\PropertyAcquisitionResource\Pages\ListPropertyAcquisitions;
use App\Filament\Resources\PropertyAcquisitionResource\Pages\ViewPropertyAcquisition;
use App\Filament\Resources\PropertyAcquisitionResource\RelationManagers\AcquisitionPartiesRelationManager as Parties;
use App\Filament\Resources\PropertyAcquisitionResource\RelationManagers\AcquisitionPropertiesRelationManager as Properties;
use App\Filament\Resources\PropertyAcquisitionResource\RelationManagers\DueDiligenceCasesRelationManager as Cases;
use App\Models\{Company, Location, Party, Property, PropertyAcquisition, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Renders the acquisition screens in Arabic and fails on any English left in the visible text. */
class AcquisitionArabicScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_acquisition_screens_and_modals_show_no_english_in_arabic(): void
    {
        app()->setLocale('ar');

        $company = Company::create(['name' => 'شركة', 'email' => 'a@test.com']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'company_admin', 'name' => 'مدير']);

        $permissions = [];
        foreach (['view_any', 'view', 'create', 'update', 'delete', 'delete_any'] as $action) {
            $permissions[] = "{$action}_property::acquisition";
            foreach (['acquisition_party', 'acquisition_property', 'due_diligence_case', 'due_diligence_item'] as $model) {
                $permissions[] = "{$action}_{$model}";
            }
        }
        array_push($permissions, 'approve_property_acquisition', 'complete_property_acquisition', 'cancel_property_acquisition', 'clear_due_diligence_case', 'waive_due_diligence_item');
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($user);

        $location = Location::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'مدينة', 'type' => 'city']);
        $property = Property::withoutGlobalScopes()->create(['company_id' => $company->id, 'location_id' => $location->id, 'name' => 'عقار', 'address' => 'شارع']);
        $acquisition = PropertyAcquisition::withoutGlobalScopes()->create(['company_id' => $company->id, 'type' => 'cash_purchase', 'currency' => 'ILS']);
        $party = Party::withoutGlobalScopes()->create(['company_id' => $company->id, 'type' => 'individual', 'name' => 'بائع']);
        $partyRow = $acquisition->acquisitionParties()->create(['company_id' => $company->id, 'party_id' => $party->id, 'role' => 'seller', 'share_percentage' => 80]);
        $propertyRow = $acquisition->acquisitionProperties()->create(['company_id' => $company->id, 'property_id' => $property->id]);
        $case = $acquisition->dueDiligenceCases()->create(['company_id' => $company->id, 'opened_by' => $user->id, 'opened_at' => now()]);
        $case->items()->create(['company_id' => $company->id, 'title' => 'سند', 'category' => 'legal', 'status' => 'pending', 'is_required' => true]);

        $found = [];
        $check = function (string $screen, string $html) use (&$found, $acquisition): void {
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
            $nodes = (new \DOMXPath($dom))->query('//text()[not(ancestor::script or ancestor::style or ancestor::template)] | //@placeholder | //@aria-label | //@title');
            $text = implode("\n", array_map(fn ($node) => $node->nodeValue, iterator_to_array($nodes)));
            foreach (preg_split('/\n/u', $text) as $line) {
                $line = trim(str_replace($acquisition->reference_number, '', $line));
                if (preg_match('/[A-Za-z]{3,}/', $line)) {
                    $found[$screen.' | '.$line] = true;
                }
            }
        };

        $record = ['record' => $acquisition->getRouteKey()];
        $check('list', Livewire::test(ListPropertyAcquisitions::class)->html());
        $check('create', Livewire::test(CreatePropertyAcquisition::class)->html());
        $check('view', Livewire::test(ViewPropertyAcquisition::class, $record)->html());

        $check('edit', Livewire::test(\App\Filament\Resources\PropertyAcquisitionResource\Pages\EditPropertyAcquisition::class, $record)->html());

        $context = ['ownerRecord' => $acquisition, 'pageClass' => ViewPropertyAcquisition::class];
        $screens = [
            Parties::class => [null, ['addParty'], ['editParty' => $partyRow, 'delete' => $partyRow]],
            Properties::class => [null, ['addProperty'], ['delete' => $propertyRow]],
            Cases::class => [null, ['createCase'], ['addItem' => $case, 'waiveItem' => $case, 'view' => $case, 'edit' => $case]],
        ];

        foreach ($screens as $manager => [, $headerActions, $rowActions]) {
            $name = class_basename($manager);
            $check($name, Livewire::test($manager, $context)->html());
            foreach ($headerActions as $action) {
                $check("$name:$action", Livewire::test($manager, $context)->mountTableAction($action)->html());
            }
            foreach ($rowActions as $action => $row) {
                $check("$name:$action", Livewire::test($manager, $context)->mountTableAction($action, $row)->html());
            }
        }

        $this->assertSame([], array_keys($found));

        // The category is shown in Arabic but saved under its stored key.
        Livewire::test(Cases::class, $context)->callTableAction('edit', $case)->assertHasNoTableActionErrors();
        $this->assertSame('legal', $case->items()->sole()->category);
    }
}
