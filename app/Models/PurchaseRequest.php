<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequest extends Model
{
    /** purchase: approval before buying. reimbursement: paid from the person's own pocket. */
    public const TYPES = ['purchase', 'reimbursement'];

    public const DOCUMENT_TYPES = ['invoice', 'receipt'];

    public const STATUSES = ['draft', 'in_approval', 'returned', 'withdrawn', 'rejected', 'approved', 'ordered', 'received', 'closed', 'paid', 'cancelled'];

    /** The requester may change the content only in these; submitting again restarts the approvals. */
    public const EDITABLE = ['draft', 'returned', 'withdrawn'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'needed_by' => 'date',
            'submitted_at' => 'datetime',
            'step_started_at' => 'datetime',
            'approved_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RequestLine::class)->orderBy('position');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class)->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function code(): string
    {
        return $this->number ?: __('ui.request.draft_code', ['id' => $this->id]);
    }

    /** @return ?array{key: string, name: mixed, approver: string, skipped: bool} */
    public function step(?string $key = null): ?array
    {
        $key ??= $this->current_step;

        return collect($this->steps)->firstWhere('key', $key);
    }

    /** The signature of each step in the current round, keyed by step. */
    public function signatures(): array
    {
        return $this->events->where('round', $this->round)->whereIn('action', ['approved', 'skipped'])->keyBy('step_key')->all();
    }

    /** What the person may see: their own, what waits for them or they acted on, and what their job covers. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('requester_id', $user->id)->orWhere(function (Builder $q) use ($user) {
                $q->where('status', '!=', 'draft');
                if ($user->seesEverything() || $user->inDepartment((string) setting('flow.ordering_department', 'procurement'))) {
                    return;
                }
                $acting = User::with('departments')->findMany($user->actingAs());
                $led = $acting->flatMap(fn (User $u) => $u->departments->where('pivot.is_lead', true)->pluck('id'))->unique()->all();
                $approvers = $acting->flatMap(fn (User $u) => $u->departments->pluck('key'))->unique()->map(fn ($k) => 'department:'.$k)->all();
                $q->where(fn (Builder $q) => $q->whereIn('department_id', $led)
                    ->orWhereIn('current_approver', $approvers)
                    ->orWhereHas('events', fn ($e) => $e->where('user_id', $user->id)));
            });
        });
    }
}
