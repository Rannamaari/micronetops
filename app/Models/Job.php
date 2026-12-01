<?php

namespace App\Models;

use App\Support\Discount;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Job extends Model
{
    use HasFactory;

    /**
     * Disable Laravel's automatic timestamp management.
     * We handle timestamps manually due to mixed column types.
     */
    public $timestamps = false;

    /**
     * Job Desk alerts attached for display (not a database column).
     */
    public array $deskAlerts = [];

    /** Set to false (staff unticked "Send SMS to customer") to skip the completion SMS. */
    public bool $sendCompletionSms = true;

    /**
     * Check if created_at is stored as integer (Unix timestamp).
     * Cache the result to avoid repeated checks.
     */
    protected static $createdAtIsInteger = null;

    public static function createdAtIsInteger(): bool
    {
        if (static::$createdAtIsInteger === null) {
            try {
                // Check the actual column type from the database
                $connection = \Illuminate\Support\Facades\DB::connection();
                $table = (new static)->getTable();

                if ($connection->getDriverName() === 'pgsql') {
                    $result = $connection->selectOne(
                        "SELECT data_type FROM information_schema.columns
                         WHERE table_name = ? AND column_name = 'created_at'",
                        [$table]
                    );

                    if ($result) {
                        // integer, bigint, int4, int8 = integer column
                        static::$createdAtIsInteger = in_array(strtolower($result->data_type), ['integer', 'bigint', 'int4', 'int8']);
                    } else {
                        static::$createdAtIsInteger = false;
                    }
                } else {
                    // For non-PostgreSQL, default to false
                    static::$createdAtIsInteger = false;
                }
            } catch (\Exception $e) {
                static::$createdAtIsInteger = false;
            }
        }
        return static::$createdAtIsInteger;
    }

    /**
     * Convert datetime to the format needed for created_at queries.
     */
    public static function formatCreatedAtForQuery($datetime)
    {
        if (!($datetime instanceof \DateTimeInterface)) {
            $datetime = \Carbon\Carbon::parse($datetime);
        }

        return static::createdAtIsInteger() ? $datetime->timestamp : $datetime;
    }

    // Status constants
    public const STATUS_NEW = 'new';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_WAITING_PARTS = 'waiting_parts';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    // Priority constants
    public const PRIORITY_URGENT = 'urgent';
    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_LOW = 'low';

    // Service type constants
    public const TYPE_AC = 'ac';
    public const TYPE_BIKE = 'moto';
    public const TYPE_IT = 'it';
    public const TYPE_EASYFIX = 'easyfix';

    // Cancellation reason constants
    public const CANCEL_CUSTOMER_REQUEST = 'customer_request';
    public const CANCEL_CUSTOMER_UNREACHABLE = 'customer_unreachable';
    public const CANCEL_CUSTOMER_NO_SHOW = 'customer_no_show';
    public const CANCEL_PARTS_UNAVAILABLE = 'parts_unavailable';
    public const CANCEL_DUPLICATE = 'duplicate';
    public const CANCEL_PRICE_ISSUE = 'price_issue';
    public const CANCEL_RESCHEDULED_ELSEWHERE = 'rescheduled_elsewhere';
    public const CANCEL_EQUIPMENT_ISSUE = 'equipment_issue';
    public const CANCEL_OTHER = 'other';
    public const CANCEL_LATE_SERVICE = 'late_service';

    // Why the customer must be called (Job Desk)
    public const CONTACT_REASON_OVERDUE = 'overdue';
    public const CONTACT_REASON_WAITING_PARTS = 'waiting_parts';
    public const CONTACT_REASON_FAULT = 'fault';
    public const CONTACT_REASON_CANCELLED_BY_US = 'cancelled_by_us';

    // Customer contact log (Job Desk)
    public const CONTACT_METHODS = ['call', 'whatsapp', 'visit'];
    public const CONTACT_OUTCOME_INFORMED = 'informed';
    public const CONTACT_OUTCOME_NO_ANSWER = 'no_answer';
    public const CONTACT_OUTCOME_RESCHEDULED = 'rescheduled';
    public const CONTACT_OUTCOMES = ['informed', 'no_answer', 'rescheduled'];
    public const CONTACT_EXPLANATIONS = ['running_late', 'waiting_parts', 'overloaded', 'wrong_time', 'fault', 'completed', 'other'];

    public static function getCancellationReasons(): array
    {
        return [
            self::CANCEL_CUSTOMER_REQUEST => 'Customer requested cancellation',
            self::CANCEL_CUSTOMER_UNREACHABLE => 'Customer unreachable',
            self::CANCEL_CUSTOMER_NO_SHOW => 'Customer no-show',
            self::CANCEL_LATE_SERVICE => 'Customer refused – we were late',
            self::CANCEL_PARTS_UNAVAILABLE => 'Parts not available',
            self::CANCEL_DUPLICATE => 'Duplicate job',
            self::CANCEL_PRICE_ISSUE => 'Price/payment issue',
            self::CANCEL_RESCHEDULED_ELSEWHERE => 'Customer went elsewhere',
            self::CANCEL_EQUIPMENT_ISSUE => 'Equipment/vehicle sold or disposed',
            self::CANCEL_OTHER => 'Other reason',
        ];
    }

    /**
     * Cancellations where we are the reason, so the customer is owed an explanation.
     */
    public static function cancellationReasonsByUs(): array
    {
        return [self::CANCEL_PARTS_UNAVAILABLE, self::CANCEL_OTHER];
    }

    public static function getStatuses(): array
    {
        return [
            self::STATUS_NEW => 'New',
            self::STATUS_SCHEDULED => 'Scheduled',
            self::STATUS_IN_PROGRESS => 'In Progress',
            self::STATUS_WAITING_PARTS => 'Waiting for Parts',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public static function getPriorities(): array
    {
        return [
            self::PRIORITY_URGENT => 'Urgent',
            self::PRIORITY_HIGH => 'High',
            self::PRIORITY_NORMAL => 'Normal',
            self::PRIORITY_LOW => 'Low',
        ];
    }

    public static function getActiveStatuses(): array
    {
        return [
            self::STATUS_NEW,
            self::STATUS_SCHEDULED,
            self::STATUS_IN_PROGRESS,
            self::STATUS_WAITING_PARTS,
        ];
    }

    protected $fillable = [
        'job_date',
        'due_date',
        'quotation_validity_days',
        'job_type',
        'job_category',
        'title',
        'customer_id',
        'customer_address_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'vehicle_id',
        'ac_unit_id',
        'address',
        'location',
        'pickup_location',
        'assigned_user_id',
        'status',
        'priority',
        'payment_status',
        'problem_description',
        'internal_notes',
        'customer_notes',
        'easyfix_job_id',
        'easyfix_quote_id',
        'easyfix_invoice_id',
        'search_note',
        'po_number',
        'approval_method',
        'labour_total',
        'parts_total',
        'travel_charges',
        'discount',
        'discount_type',
        'discount_value',
        'discount_reason',
        'gst_amount',
        'total_amount',
        'scheduled_at',
        'scheduled_end_at',
        'started_at',
        'completed_at',
        'closed_at',
        'cancellation_reason',
        'cancellation_notes',
        'cancelled_at',
        'invoiced_at',
        'customer_contact_required_since',
        'customer_contact_reason',
        'customer_last_contacted_at',
    ];

    protected $casts = [
        'job_date'          => 'date',
        'due_date'          => 'date',
        'quotation_validity_days' => 'integer',
        'labour_total'      => 'decimal:2',
        'parts_total'       => 'decimal:2',
        'travel_charges'    => 'decimal:2',
        'discount'          => 'decimal:2',
        'discount_value'    => 'decimal:2',
        'gst_amount'        => 'decimal:2',
        'total_amount'      => 'decimal:2',
        'updated_at'        => 'datetime',
        'scheduled_at'      => 'datetime',
        'scheduled_end_at'  => 'datetime',
        'started_at'        => 'datetime',
        'completed_at'      => 'datetime',
        'closed_at'         => 'datetime',
        'cancelled_at'      => 'datetime',
        'invoiced_at'       => 'datetime',
        'customer_contact_required_since' => 'datetime',
        'customer_last_contacted_at'      => 'datetime',
        'completion_sms_sent_at'  => 'datetime',
        'signoff_code_expires_at' => 'datetime',
        'signoff_code_sent_at'    => 'datetime',
        'signed_off_at'           => 'datetime',
        'signoff_code_sends'      => 'integer',
        'signoff_code_attempts'   => 'integer',
    ];

    /**
     * Boot the model and manually handle timestamps and queue columns.
     */
    protected static function boot()
    {
        parent::boot();

        // Manually set timestamps and queue columns on create
        static::creating(function ($model) {
            $now = now();

            // Set timestamps - let the accessor/mutator handle the format
            if (!$model->created_at) {
                $model->created_at = $now;
            }
            if (!$model->updated_at) {
                $model->updated_at = $now;
            }

            // Set default values for Laravel queue columns (only if they exist)
            try {
                if (!\Illuminate\Support\Facades\Schema::hasColumn('jobs', 'queue')) {
                    return;
                }
                $model->queue = $model->queue ?? 'default';
                $model->payload = $model->payload ?? '';
                $model->attempts = $model->attempts ?? 0;
                $model->available_at = $model->available_at ?? $now->timestamp;
            } catch (\Exception $e) {
                // Queue columns don't exist, skip
            }
        });

        // Manually set updated_at on update
        static::updating(function ($model) {
            if (!$model->updated_at) {
                $model->updated_at = now();
            }
        });
    }

    /**
     * Get created_at as Carbon instance.
     * Handles both integer (Unix timestamp) and timestamp columns.
     */
    public function getCreatedAtAttribute($value)
    {
        if (!$value) {
            return null;
        }

        // If it's an integer (Unix timestamp from production DB)
        if (is_numeric($value) && $value > 1000000000) {
            return \Carbon\Carbon::createFromTimestamp($value);
        }

        // If it's already a timestamp string (local DB)
        return \Carbon\Carbon::parse($value);
    }

    /**
     * Set created_at - adapts based on whether column is integer or timestamp.
     */
    public function setCreatedAtAttribute($value)
    {
        if (!$value) {
            return;
        }

        // Convert to Carbon if not already
        if (!($value instanceof \DateTimeInterface)) {
            $value = \Carbon\Carbon::parse($value);
        }

        // If column is integer, store as Unix timestamp
        if (static::createdAtIsInteger()) {
            $this->attributes['created_at'] = $value->timestamp;
        } else {
            // Otherwise store as is (Laravel will handle datetime conversion)
            $this->attributes['created_at'] = $value;
        }
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerAddress()
    {
        return $this->belongsTo(CustomerAddress::class);
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function acUnit()
    {
        return $this->belongsTo(AcUnit::class);
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function items()
    {
        return $this->hasMany(JobItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function getPaidAmountAttribute(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function getBalanceAmountAttribute(): float
    {
        return max(0, (float) $this->total_amount - $this->paid_amount);
    }

    public function updatePaymentStatus(): void
    {
        $paid = $this->paid_amount;
        $total = (float) $this->total_amount;

        if ($total <= 0 && $paid <= 0) {
            $this->payment_status = 'unpaid';
            $this->closed_at = null;
        } elseif ($paid <= 0) {
            $this->payment_status = 'unpaid';
            $this->closed_at = null;
        } elseif ($paid < $total) {
            $this->payment_status = 'partial';
            $this->closed_at = null;
        } else {
            $this->payment_status = 'paid';
            // close job when fully paid
            $this->status = $this->status === 'completed' ? 'completed' : 'completed';
            $this->closed_at = now();
        }

        $this->save();
    }

    public function recalculateTotals(): void
    {
        // Sum parts (non-service items)
        $partsTotal = $this->items()
            ->where('is_service', false)
            ->sum('subtotal');

        // Sum services as labour
        $labourTotal = $this->items()
            ->where('is_service', true)
            ->sum('subtotal');

        $this->parts_total  = $partsTotal;
        $this->labour_total = $labourTotal;

        $gross = (float) $labourTotal + (float) $this->travel_charges + (float) $partsTotal;

        // Discount: MVR amount or % of the subtotal. Older jobs only have the MVR amount.
        $this->discount = $this->discount_type
            ? Discount::amount($this->discount_type, $this->discount_value, $gross)
            : round(min(max(0, (float) $this->discount), max(0, $gross)), 2);

        $subtotal = $gross - (float) $this->discount;

        // GST base:
        // - Any job item explicitly marked GST-applicable
        // - OR inventory items with GST enabled (default behavior)
        // (Custom items without inventory_item_id are treated as non-GST unless explicitly marked.)
        $gstBase = $this->items()
            ->where(function ($q) {
                $q->where('is_gst_applicable', true)
                    ->orWhereHas('inventoryItem', function ($iq) {
                        $iq->where('has_gst', true);
                    });
            })
            ->sum('subtotal');

        // GST is charged on the price after discount; the discount is shared across all lines.
        $gstAmount = Discount::gst((float) $gstBase, (float) $this->discount, $gross);

        $this->gst_amount = $gstAmount;
        $this->total_amount = round($subtotal + $gstAmount, 2);

        $this->save();

        $this->updatePaymentStatus();
    }

    // ========================================
    // New Relationships for Work Order System
    // ========================================

    /**
     * Get all assigned technicians for this job (many-to-many).
     */
    public function assignees()
    {
        return $this->belongsToMany(User::class, 'job_assignees')
            ->withPivot(['assigned_at', 'assigned_by', 'accepted_at'])
            ->withTimestamps();
    }

    /**
     * Get the notes/updates timeline for this job.
     */
    public function notes()
    {
        return $this->hasMany(JobNote::class)->orderByDesc('created_at');
    }

    // ========================================
    // Status & Workflow Methods
    // ========================================

    /**
     * Check if job is active (not completed or cancelled).
     */
    public function isActive(): bool
    {
        return in_array($this->status, self::getActiveStatuses());
    }

    /**
     * Check if job can be started.
     */
    public function canStart(): bool
    {
        return in_array($this->status, [self::STATUS_NEW, self::STATUS_SCHEDULED]);
    }

    /**
     * Check if job can be completed.
     */
    public function canComplete(): bool
    {
        return in_array($this->status, [self::STATUS_IN_PROGRESS, self::STATUS_WAITING_PARTS]);
    }

    /**
     * Update status with automatic logging.
     */
    public function updateStatus(string $newStatus, ?User $user = null, ?string $notes = null): void
    {
        $oldStatus = $this->status;

        if ($oldStatus === $newStatus) {
            return;
        }

        $this->status = $newStatus;

        // Set timestamps based on status
        if ($newStatus === self::STATUS_IN_PROGRESS && !$this->started_at) {
            $this->started_at = now();
        } elseif ($newStatus === self::STATUS_COMPLETED && !$this->completed_at) {
            $this->completed_at = now();
        } elseif ($newStatus === self::STATUS_CANCELLED) {
            $this->cancelled_at = now();
        }

        // Clear cancellation data if restoring from cancelled
        if ($oldStatus === self::STATUS_CANCELLED && $newStatus !== self::STATUS_CANCELLED) {
            $this->cancellation_reason = null;
            $this->cancellation_notes = null;
            $this->cancelled_at = null;
        }

        $this->save();

        // Log the status change
        $this->notes()->create([
            'user_id' => $user?->id,
            'type' => 'status_change',
            'content' => $notes ?: "Status changed from {$oldStatus} to {$newStatus}",
            'metadata' => ['from' => $oldStatus, 'to' => $newStatus],
        ]);

        // Job Desk: starting work counts as accepting it.
        if ($user && $newStatus === self::STATUS_IN_PROGRESS) {
            $this->markAcceptedBy($user, false);
        }

        // Job Desk: putting a job on hold means the customer must be told.
        if ($newStatus === self::STATUS_WAITING_PARTS) {
            $this->requireCustomerContact(self::CONTACT_REASON_WAITING_PARTS);
        }

        // Job Desk: tell the customer the work is done (sent once per job, never blocks completion).
        if ($newStatus === self::STATUS_COMPLETED) {
            if ($this->sendCompletionSms) {
                app(\App\Services\JobCustomerSms::class)->sendCompleted($this);
            } elseif ($this->completion_sms_sent_at === null) {
                $this->addNote('Completion SMS not sent (unticked)', $user, JobNote::TYPE_SYSTEM);
            }
        }
    }

    public function isSignedOff(): bool
    {
        return $this->signed_off_at !== null;
    }

    /**
     * Cancel job with reason.
     */
    public function cancel(string $reason, ?string $notes = null, ?User $user = null): void
    {
        $oldStatus = $this->status;

        $this->status = self::STATUS_CANCELLED;
        $this->cancellation_reason = $reason;
        $this->cancellation_notes = $notes;
        $this->cancelled_at = now();
        $this->save();

        // Build note content
        $reasonLabel = self::getCancellationReasons()[$reason] ?? $reason;
        $noteContent = "Job cancelled: {$reasonLabel}";
        if ($notes) {
            $noteContent .= " - {$notes}";
        }

        // Log the cancellation
        $this->notes()->create([
            'user_id' => $user?->id,
            'type' => 'status_change',
            'content' => $noteContent,
            'metadata' => [
                'from' => $oldStatus,
                'to' => self::STATUS_CANCELLED,
                'cancellation_reason' => $reason,
            ],
        ]);

        // Job Desk: if we are the reason, the customer is owed an explanation.
        if (in_array($reason, self::cancellationReasonsByUs(), true)) {
            $this->requireCustomerContact(self::CONTACT_REASON_CANCELLED_BY_US);
        }
    }

    /**
     * Get the cancellation reason label.
     */
    public function getCancellationReasonLabelAttribute(): ?string
    {
        if (!$this->cancellation_reason) {
            return null;
        }
        return self::getCancellationReasons()[$this->cancellation_reason] ?? $this->cancellation_reason;
    }

    /**
     * Add a note to the job timeline.
     */
    public function addNote(string $content, ?User $user = null, string $type = 'note'): JobNote
    {
        return $this->notes()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'content' => $content,
        ]);
    }

    /**
     * Assign technicians to this job.
     */
    public function assignTechnicians(array $userIds, ?User $assignedBy = null): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        // Keep existing assignees' assigned/accepted times so Job Desk alerts
        // don't restart (or re-ask for acceptance) every time the list is saved.
        $existingIds = $this->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        $removed = array_diff($existingIds, $userIds);
        if (!empty($removed)) {
            $this->assignees()->detach($removed);
        }

        $pivotData = [];
        foreach (array_diff($userIds, $existingIds) as $userId) {
            $pivotData[$userId] = [
                'assigned_at' => now(),
                'assigned_by' => $assignedBy?->id,
            ];
        }
        if (!empty($pivotData)) {
            $this->assignees()->attach($pivotData);
        }

        $this->unsetRelation('assignees');

        // Log the assignment
        if ($assignedBy) {
            $names = User::whereIn('id', $userIds)->pluck('name')->join(', ');
            $this->addNote("Assigned to: {$names}", $assignedBy, 'assignment');
        }
    }

    // ========================================
    // Job Desk
    // ========================================

    /**
     * Business unit in the same terms as User::allowedBusinessUnit() and fault tickets.
     */
    public function businessUnit(): string
    {
        return match ($this->job_type) {
            self::TYPE_AC => 'cool',
            self::TYPE_IT => 'it',
            self::TYPE_EASYFIX => 'easyfix',
            default => 'moto',
        };
    }

    /**
     * The time we promised the customer (end of the slot if set, else the start).
     */
    public function promisedAt(): ?Carbon
    {
        return $this->scheduled_end_at ?? $this->scheduled_at;
    }

    public function isOverdue(?Carbon $now = null): bool
    {
        $now ??= now();
        $promised = $this->promisedAt();

        return $this->isActive() && $promised !== null && $promised->lt($now);
    }

    /**
     * Since when the customer has been owed a call, or null if nothing is owed.
     * Owed when a trigger set the flag, or the job is overdue and nobody has
     * spoken to the customer since the promised time passed.
     */
    public function customerCallOwedSince(?Carbon $now = null): ?Carbon
    {
        $since = $this->customer_contact_required_since;

        if ($this->isOverdue($now)) {
            $promised = $this->promisedAt();
            $contactedAfter = $this->customer_last_contacted_at
                && $this->customer_last_contacted_at->gte($promised);

            if (!$contactedAfter && ($since === null || $promised->lt($since))) {
                $since = $promised;
            }
        }

        return $since;
    }

    public function owesCustomerCall(?Carbon $now = null): bool
    {
        return $this->customerCallOwedSince($now) !== null;
    }

    public function customerCallReason(?Carbon $now = null): ?string
    {
        if ($this->customer_contact_required_since) {
            return $this->customer_contact_reason ?: self::CONTACT_REASON_OVERDUE;
        }

        return $this->owesCustomerCall($now) ? self::CONTACT_REASON_OVERDUE : null;
    }

    /**
     * Flag that the customer must be told something. Keeps the earliest time.
     */
    public function requireCustomerContact(string $reason): void
    {
        if ($this->customer_contact_required_since !== null) {
            return;
        }

        $this->customer_contact_required_since = now();
        $this->customer_contact_reason = $reason;
        $this->save();
    }

    /**
     * Record a call / WhatsApp / visit with the customer.
     * "Informed" and "rescheduled" clear the flag; "no answer" keeps it open.
     */
    public function logCustomerContact(
        ?User $user,
        string $method,
        string $outcome,
        ?string $explanation = null,
        ?string $note = null,
        $newTime = null
    ): JobNote {
        $metadata = [
            'method' => $method,
            'outcome' => $outcome,
            'explanation' => $explanation,
        ];

        if ($outcome !== self::CONTACT_OUTCOME_NO_ANSWER) {
            $this->customer_last_contacted_at = now();
            $this->customer_contact_required_since = null;
            $this->customer_contact_reason = null;
        }

        if ($outcome === self::CONTACT_OUTCOME_RESCHEDULED && $newTime) {
            $newStart = $newTime instanceof Carbon ? $newTime : Carbon::parse($newTime);
            $metadata['old_time'] = $this->scheduled_at?->toDateTimeString();
            $metadata['new_time'] = $newStart->toDateTimeString();

            if ($this->scheduled_at && $this->scheduled_end_at && $this->scheduled_end_at->gt($this->scheduled_at)) {
                $duration = $this->scheduled_at->diffInMinutes($this->scheduled_end_at);
                $this->scheduled_end_at = $newStart->copy()->addMinutes($duration);
            } else {
                $this->scheduled_end_at = null;
            }
            $this->scheduled_at = $newStart;

            if ($this->status === self::STATUS_NEW) {
                $this->status = self::STATUS_SCHEDULED;
            }
        }

        $this->save();

        $metadata['note'] = $note;
        $content = 'Customer contact (' . str_replace('_', ' ', $method) . '): ' . str_replace('_', ' ', $outcome);
        if ($explanation) {
            $content .= ' – ' . str_replace('_', ' ', $explanation);
        }
        if (!empty($metadata['new_time'])) {
            $content .= ' – new time ' . Carbon::parse($metadata['new_time'])->format('M j, g:i A');
        }
        if ($note) {
            $content .= ' – ' . $note;
        }

        return $this->notes()->create([
            'user_id' => $user?->id,
            'type' => JobNote::TYPE_CUSTOMER_CONTACT,
            'content' => $content,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Staff member presses "Accept".
     */
    public function markAcceptedBy(User $user, bool $logNote = true): bool
    {
        $updated = $this->assignees()
            ->wherePivot('user_id', $user->id)
            ->wherePivotNull('accepted_at')
            ->updateExistingPivot($user->id, ['accepted_at' => now()]);

        $this->unsetRelation('assignees');

        if ($updated && $logNote) {
            $this->addNote("Accepted by {$user->name}", $user, JobNote::TYPE_ACCEPTED);
        }

        return (bool) $updated;
    }

    public function isAssignedTo(User $user): bool
    {
        if ($this->relationLoaded('assignees')) {
            return $this->assignees->contains('id', $user->id);
        }

        return $this->assignees()->where('users.id', $user->id)->exists();
    }

    public function hasAccepted(User $user): bool
    {
        $assignee = $this->assignees->firstWhere('id', $user->id);

        return $assignee !== null && $assignee->pivot->accepted_at !== null;
    }

    /**
     * Invoice handed to the customer.
     */
    public function markInvoiced(?User $user): void
    {
        if ($this->invoiced_at !== null) {
            return;
        }

        $this->invoiced_at = now();
        $this->save();

        $this->addNote('Invoice given to customer', $user, JobNote::TYPE_INVOICED);
    }

    // ========================================
    // Query Scopes
    // ========================================

    /**
     * Scope to active (non-completed, non-cancelled) jobs.
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', self::getActiveStatuses());
    }

    /**
     * Scope to completed jobs.
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    /**
     * Scope to jobs assigned to a specific user.
     */
    public function scopeAssignedTo($query, $userId)
    {
        return $query->whereHas('assignees', function ($q) use ($userId) {
            $q->where('users.id', $userId);
        });
    }

    /**
     * Scope to jobs of a specific service type.
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('job_type', $type);
    }

    /**
     * Scope to jobs scheduled on a specific date.
     */
    public function scopeScheduledOn($query, $date)
    {
        return $query->whereDate('scheduled_at', $date);
    }

    /**
     * Scope to jobs scheduled between dates (for calendar).
     */
    public function scopeScheduledBetween($query, $start, $end)
    {
        return $query->whereBetween('scheduled_at', [$start, $end]);
    }

    /**
     * Scope to jobs by priority.
     */
    public function scopeByPriority($query, $priority)
    {
        return $query->where('priority', $priority);
    }

    /**
     * Scope for search by customer name, phone, or title.
     */
    public function scopeSearch($query, $term)
    {
        $s = mb_strtolower($term);
        return $query->where(function ($q) use ($s) {
            $q->whereRaw('lower(title) like ?', ["%{$s}%"])
              ->orWhereRaw('lower(customer_name) like ?', ["%{$s}%"])
              ->orWhereRaw('lower(customer_phone) like ?', ["%{$s}%"])
              ->orWhereRaw('lower(location) like ?', ["%{$s}%"])
              ->orWhereRaw('lower(address) like ?', ["%{$s}%"])
              ->orWhereRaw('lower(customer_notes) like ?', ["%{$s}%"])
              ->orWhereRaw('lower(search_note) like ?', ["%{$s}%"]);
        });
    }

    // ========================================
    // Calendar Helpers
    // ========================================

    /**
     * Get status color for calendar display.
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_NEW => '#6b7280',           // gray
            self::STATUS_SCHEDULED => '#3b82f6',    // blue
            self::STATUS_IN_PROGRESS => '#f59e0b',  // amber
            self::STATUS_WAITING_PARTS => '#ef4444', // red
            self::STATUS_COMPLETED => '#10b981',    // green
            self::STATUS_CANCELLED => '#9ca3af',    // gray-light
            default => '#6b7280',
        };
    }

    /**
     * Get service type color for calendar.
     */
    public function getTypeColorAttribute(): string
    {
        return match ($this->job_type) {
            self::TYPE_AC => '#0ea5e9',    // sky blue (AC = cold)
            self::TYPE_BIKE => '#f97316',  // orange (bike = moto)
            self::TYPE_IT => '#6366f1',    // indigo (IT = micronet)
            self::TYPE_EASYFIX => '#10b981', // emerald (Easy Fix)
            default => '#6b7280',
        };
    }

    /**
     * Get priority badge color.
     */
    public function getPriorityColorAttribute(): string
    {
        return match ($this->priority) {
            self::PRIORITY_URGENT => '#dc2626', // red
            self::PRIORITY_HIGH => '#f59e0b',   // amber
            self::PRIORITY_NORMAL => '#3b82f6', // blue
            self::PRIORITY_LOW => '#6b7280',    // gray
            default => '#3b82f6',
        };
    }

    /**
     * Convert to FullCalendar event format.
     */
    public function toCalendarEvent(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title ?: $this->customer_name,
            'start' => $this->scheduled_at?->toIso8601String(),
            'end' => $this->scheduled_end_at?->toIso8601String(),
            'backgroundColor' => $this->type_color,
            'borderColor' => $this->status_color,
            'extendedProps' => [
                'customer_name' => $this->customer_name,
                'customer_phone' => $this->customer_phone,
                'job_type' => $this->job_type,
                'status' => $this->status,
                'status_label' => self::getStatuses()[$this->status] ?? $this->status,
                'status_color' => $this->status_color,
                'priority' => $this->priority,
                'location' => $this->location,
                'assignees' => $this->assignees->pluck('name')->toArray(),
            ],
        ];
    }
}
