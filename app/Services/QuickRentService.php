<?php

namespace App\Services;

use App\Enums\{ContractStatus, ContractType, ReservationStatus};
use App\Models\{Company, Contract, Unit, User};
use App\Support\RentTerms;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rents a ready unit from one form. It runs the normal contract steps in order,
 * so every permission, history entry and signature record is the same as when
 * they are done one screen at a time.
 */
class QuickRentService
{
    /** Needed to take a contract all the way to active, beyond creating it. */
    public const ACTIVATION_PERMISSIONS = [
        'view_contract', 'submit_contract_version', 'approve_contract_version',
        'generate_contract_pdf', 'record_contract_signature', 'activate_contract',
    ];

    /**
     * @param array{tenant_party_id: int, template_version_id: int, rent_amount: mixed, rent_frequency: string, currency: string, start_date: string, term_months: int|string, signed: bool} $data
     */
    public function rent(User $actor, Unit $unit, array $data): Contract
    {
        return DB::transaction(function () use ($actor, $unit, $data): Contract {
            $locked = Unit::withoutGlobalScopes()->lockForUpdate()->findOrFail($unit->id);
            $this->assertRentable($locked);

            $company = Company::withoutGlobalScopes()->findOrFail($locked->company_id);
            $landlord = app(CompanyLegalPartyService::class)->resolve($company);

            $contract = app(ContractDraftService::class)->create($actor, [
                'company_id' => $locked->company_id,
                'contract_type' => ContractType::Lease,
                'unit_id' => $locked->id,
                'template_version_id' => $data['template_version_id'],
                'rent_amount' => $data['rent_amount'],
                'rent_frequency' => $data['rent_frequency'],
                'currency' => $data['currency'],
                'start_date' => $data['start_date'],
                'end_date' => RentTerms::endDate($data['start_date'], (int) $data['term_months']),
                'parties' => [
                    ['party_id' => $data['tenant_party_id'], 'role' => 'tenant'],
                    ['party_id' => $landlord->id, 'role' => 'landlord'],
                ],
            ]);

            if ($data['signed']) {
                $this->activateSigned($actor, $contract);
            }

            return $contract->fresh();
        });
    }

    /** The paper contract is already signed: record that and put it in force. */
    private function activateSigned(User $actor, Contract $contract): void
    {
        $workflow = app(ContractWorkflowService::class);
        $version = $contract->versions()->firstOrFail();

        $workflow->submit($actor, $version);
        $workflow->approve($actor, $version->fresh());
        $document = app(ContractPdfService::class)->generateOfficial($actor, $version->fresh());

        foreach ($version->parties()->get() as $party) {
            $name = $party->snapshot['name'] ?? $party->party?->name;
            $workflow->recordSignature($actor, $version->fresh(), $party, $document, (string) $name, 'manual');
        }

        $workflow->activate($actor, $contract, $version->fresh());
    }

    /** Why this unit cannot be rented, naming the record in the way; null when it can. */
    public function blocker(Unit $unit): ?string
    {
        $contract = Contract::withoutGlobalScopes()
            ->where('unit_id', $unit->id)
            ->where('status', ContractStatus::Active->value)
            ->first();
        if ($contract) {
            return __('quick_rent.blocked.contract', ['number' => $contract->contract_number, 'type' => $contract->contract_type->getLabel()]);
        }

        $reservation = $unit->reservations()->withoutGlobalScopes()->where('status', ReservationStatus::Active->value)->first();
        if ($reservation) {
            return __('quick_rent.blocked.reservation', ['number' => $reservation->reservation_number]);
        }

        return $unit->isOperationallyReady() ? null : __('quick_rent.blocked.not_ready', ['status' => status_label($unit->status)]);
    }

    private function assertRentable(Unit $unit): void
    {
        if ($reason = $this->blocker($unit)) {
            throw ValidationException::withMessages(['unit' => $reason]);
        }
    }
}
