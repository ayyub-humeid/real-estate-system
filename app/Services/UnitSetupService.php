<?php

namespace App\Services;

use App\Enums\{UnitStatus, UnitType};
use App\Models\{Document, DocumentVersion, Party, Project, ProjectPlannedUnit, Property, Unit, UnitOwnership, UnitStatusHistory, User};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UnitSetupService
{
    public const FEATURE_CATALOGUE = [
        'furnished' => ['Furnished', 'boolean'],
        'balcony' => ['Balcony', 'boolean'],
        'parking_spaces' => ['Parking spaces', 'number'],
        'storage_room' => ['Storage room', 'boolean'],
        'maid_room' => ['Maid room', 'boolean'],
        'central_ac' => ['Central AC', 'boolean'],
        'smart_home' => ['Smart home', 'boolean'],
        'sea_view' => ['Sea view', 'boolean'],
        'garden' => ['Garden', 'boolean'],
        'orientation' => ['Orientation', 'select'],
        'kitchen_type' => ['Kitchen type', 'select'],
        'parking_type' => ['Parking type', 'select'],
    ];

    public function create(User $actor, array $attributes): Unit
    {
        $property = Property::withoutGlobalScopes()->findOrFail($attributes['property_id'] ?? 0);
        $this->authorize($actor, 'create', new Unit(['company_id' => $property->company_id]));
        return DB::transaction(function () use ($actor, $property, $attributes): Unit {
            $data = $this->validatedData($property, $attributes);
            $unit = Unit::withoutGlobalScopes()->create($data + ['company_id' => $property->company_id, 'status' => UnitStatus::Draft->value]);
            return $unit;
        });
    }

    public function update(User $actor, Unit $unit, array $attributes): Unit
    {
        $this->authorize($actor, 'update', $unit);
        if ($unit->status === UnitStatus::Inactive->value)
            $this->invalid('unit', __('Inactive Units cannot be edited; reactivate them first.'));
        $property = Property::withoutGlobalScopes()->findOrFail($attributes['property_id'] ?? $unit->property_id);
        $data = $this->validatedData($property, $attributes, $unit);
        $unit->update($data);
        return $unit->refresh();
    }

    public function convertPlannedUnit(User $actor, ProjectPlannedUnit $planned, array $attributes): Unit
    {
        $project = $planned->floor->building->project;
        $this->authorize($actor, 'create', new Unit(['company_id' => $planned->company_id]));
        if (!$actor->can('create_actual_unit_from_planned_unit'))
            throw new AuthorizationException;
        if ($planned->status !== 'approved')
            $this->invalid('planned_unit', __('Only an approved planned unit may be converted.'));
        if (!in_array($project->status, ['in_progress', 'completed', 'closed'], true))
            $this->invalid('project', __('The project must be in progress, completed, or closed.'));
        return DB::transaction(function () use ($actor, $planned, $project, $attributes): Unit {
            $locked = ProjectPlannedUnit::withoutGlobalScopes()->lockForUpdate()->findOrFail($planned->id);
            if ($locked->actualUnit()->withoutGlobalScopes()->exists())
                $this->invalid('planned_unit', __('This planned unit already has an actual Unit.'));
            $property = Property::withoutGlobalScopes()->findOrFail($attributes['property_id'] ?? 0);
            $this->sameCompany($locked, $property);
            if (!$project->activeProjectProperties()->where('property_id', $property->id)->exists())
                $this->invalid('property_id', __('The property must be actively attached to this project.'));
            $data = $this->validatedData($property, $attributes + [
                'project_id' => $project->id,
                'planned_unit_id' => $locked->id,
                'type' => $attributes['type'] ?? $locked->unit_type,
            ]);
            $unit = Unit::withoutGlobalScopes()->create($data + ['company_id' => $locked->company_id, 'project_id' => $project->id, 'planned_unit_id' => $locked->id, 'status' => UnitStatus::Draft->value]);
            $locked->update(['status' => 'converted']);
            DB::afterCommit(fn() => $this->notify($actor, $project, 'unit_created', ['unit' => $unit->unit_number, 'plan' => $locked->code], $unit));
            return $unit;
        });
    }

    public function transitionStatus(User $actor, Unit $unit, string $to, ?string $reason = null): Unit
    {
        $this->authorize($actor, $to === 'draft' ? 'reactivate' : 'changeStatus', $unit);
        return DB::transaction(function () use ($actor, $unit, $to, $reason): Unit {
            $unit = Unit::withoutGlobalScopes()->lockForUpdate()->findOrFail($unit->id);
            $target = UnitStatus::tryFrom($to);
            if (!$target)
                $this->invalid('status', __('Select a valid physical Unit status.'));
            $current = UnitStatus::tryFrom($unit->status);
            if ($target->isSetByContract() || $current?->isSetByContract())
                $this->assertManualSoldRentedChange($unit, $target, $reason);
            if (!$current || !$current->canTransitionTo($target))
                $this->invalid('status', __('Cannot move a Unit from :from to :to.', ['from' => status_label($unit->status), 'to' => status_label($to)]));
            if ($to === 'ready' && (!$unit->property_id || !$unit->unit_number || !$unit->type || !$unit->actual_area || !$unit->area_unit))
                $this->invalid('status', __('A property, unit number, type, actual area, and area unit are required before a Unit is ready.'));
            if ($to === 'inactive' && blank($reason))
                $this->invalid('reason', __('An inactive reason is required.'));
            if ($to === 'draft' && blank($reason))
                $this->invalid('reason', __('A reactivation reason is required.'));
            $from = $unit->status;
            $unit->update(['status' => $to, 'ready_at' => $to === 'ready' ? ($unit->ready_at ?? now()) : $unit->ready_at, 'inactive_at' => $to === 'inactive' ? now() : null, 'inactive_reason' => $to === 'inactive' ? $reason : null]);
            UnitStatusHistory::withoutGlobalScopes()->create(['company_id' => $unit->company_id, 'unit_id' => $unit->id, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'changed_by' => $actor->id, 'changed_at' => now()]);
            if ($to === 'ready' || $to === 'inactive')
                DB::afterCommit(fn() => $this->notify($actor, $unit->project, 'unit_status_changed', ['unit' => $unit->unit_number, 'status' => $to], $unit));
            return $unit->refresh();
        });
    }

    public function replaceOwnership(User $actor, Unit $unit, array $allocations, string $startDate, ?string $notes = null): void
    {
        $this->authorize($actor, 'changeOwnership', $unit);
        if (empty($allocations))
            $this->invalid('ownerships', __('At least one owner is required.'));
        if (round(array_sum(array_map(fn($row) => (float) ($row['ownership_percentage'] ?? 0), $allocations)), 2) !== 100.0)
            $this->invalid('ownerships', __('Active ownership must total exactly 100%.'));
        DB::transaction(function () use ($actor, $unit, $allocations, $startDate, $notes): void {
            $locked = Unit::withoutGlobalScopes()->lockForUpdate()->findOrFail($unit->id);
            $locked->activeOwnerships()->lockForUpdate()->update(['end_date' => $startDate]);
            foreach ($allocations as $row) {
                $party = Party::withoutGlobalScopes()->findOrFail($row['party_id']);
                $this->sameCompany($locked, $party);
                UnitOwnership::withoutGlobalScopes()->create(['company_id' => $locked->company_id, 'unit_id' => $locked->id, 'party_id' => $party->id, 'ownership_percentage' => $row['ownership_percentage'], 'start_date' => $startDate, 'notes' => $notes, 'changed_by' => $actor->id]);
            }
        });
    }

    public function addDocumentVersion(User $actor, Unit $unit, array $attributes): DocumentVersion
    {
        $this->authorize($actor, 'manageDocuments', $unit);
        return DB::transaction(function () use ($actor, $unit, $attributes): DocumentVersion {
            $document = isset($attributes['document_id']) ? Document::findOrFail($attributes['document_id']) : $unit->documents()->create(['title' => $attributes['title'], 'description' => $attributes['description'] ?? null, 'created_by' => $actor->id]);
            if ($document->documentable_type !== Unit::class || (int) $document->documentable_id !== (int) $unit->id)
                $this->invalid('document_id', __('The document must belong to this Unit.'));
            $version = $document->versions()->create(['company_id' => $unit->company_id, 'version_number' => ((int) $document->versions()->max('version_number')) + 1, 'file_name' => $attributes['file_name'], 'file_path' => $attributes['file_path'], 'mime_type' => $attributes['mime_type'] ?? null, 'file_size' => $attributes['file_size'] ?? null, 'notes' => $attributes['notes'] ?? null, 'uploaded_by' => $actor->id]);
            return $version;
        });
    }

    private function validatedData(Property $property, array $attributes, ?Unit $unit = null): array
    {
        if (isset($attributes['company_id']) && (int) $attributes['company_id'] !== (int) $property->company_id)
            $this->invalid('company_id', __('Company is derived from the Property.'));
        if ($unit && (int) $unit->company_id !== (int) $property->company_id)
            $this->invalid('property_id', __('A Unit cannot move to a Property from another company.'));
        $projectId = $attributes['project_id'] ?? $unit?->project_id;
        $plannedId = $attributes['planned_unit_id'] ?? $unit?->planned_unit_id;
        if ($projectId) {
            $project = Project::withoutGlobalScopes()->findOrFail($projectId);
            $this->sameCompany($property, $project);
            if (!$project->activeProjectProperties()->where('property_id', $property->id)->exists())
                $this->invalid('property_id', __('The Property is not actively attached to this Project.'));
        }
        if ($plannedId) {
            $planned = ProjectPlannedUnit::withoutGlobalScopes()->findOrFail($plannedId);
            $this->sameCompany($property, $planned);
            $plannedProjectId = $planned->floor->building->project_id;
            if ((int) $projectId !== (int) $plannedProjectId)
                $this->invalid('planned_unit_id', __('The planned Unit must belong to the selected Project.'));
        }
        if (array_key_exists('type', $attributes) && filled($attributes['type']) && ! UnitType::isValid($attributes['type']))
            $this->invalid('type', __('Select a valid Unit type.'));
        return collect($attributes)->only(['property_id', 'project_id', 'planned_unit_id', 'unit_number', 'type', 'bedrooms', 'bathrooms', 'sqft', 'actual_area', 'area_unit', 'location_label', 'description', 'notes', 'is_featured', 'sale_price', 'sale_currency', 'rent_price', 'rent_currency'])->all();
    }
    private function authorize(User $actor, string $ability, object $record): void
    {
        if (!$actor->can($ability, $record))
            throw new AuthorizationException;
    }
    private function sameCompany(object $left, object $right): void
    {
        if ((int) $left->company_id !== (int) $right->company_id)
            $this->invalid('company_id', __('Records from different companies cannot be associated.'));
    }
    /**
     * Sold/Rented normally come from an activated contract. An admin may still set or
     * clear them by hand (sale made outside the system, wrong data), but only with a
     * reason, and never while a contract or an active reservation owns the unit's status.
     */
    private function assertManualSoldRentedChange(Unit $unit, UnitStatus $target, ?string $reason): void
    {
        if (blank($reason))
            $this->invalid('reason', __('unit.errors.manual_reason_required'));
        if (\App\Models\Contract::withoutGlobalScopes()->where('unit_id', $unit->id)->where('status', \App\Enums\ContractStatus::Active->value)->exists())
            $this->invalid('status', __('unit.errors.has_active_contract'));
        if ($target->isSetByContract()
            && \App\Models\UnitReservation::withoutGlobalScopes()->where('unit_id', $unit->id)->where('status', \App\Enums\ReservationStatus::Active->value)->exists())
            $this->invalid('status', __('unit.errors.has_active_reservation'));
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
    /** Tells the project team (and the actor) in each person's own language. */
    private function notify(User $actor, ?Project $project, string $event, array $params = [], ?\Illuminate\Database\Eloquent\Model ...$targets): void
    {
        $notifier = app(WorkflowNotifier::class);
        $url = \App\Support\NotificationLink::to(...$targets, ...[$project]);
        $params = $params + ['project' => $project?->name ?? '—', 'user' => $actor->name];
        $notifier->send($notifier->projectTeam($project, $actor), 'notifications.'.$event, $params, $url, $project?->id);
    }
}
