<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Job;
use App\Support\Discount;
use App\Models\DailySalesLog;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\AcUnit;
use App\Models\User;
use App\Models\InventoryItem;
use App\Services\InvoiceReminderSmsService;
use App\Services\JobDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class JobController extends Controller
{
    private const CUSTOMER_PHONE_RULES = ['required', 'string', 'max:20', 'regex:/^[0-9\\s,;\\/|()+-]+$/'];

    /**
     * List recent jobs with enhanced filtering.
     */
    public function index(Request $request)
    {
        $view = $request->query('view', 'current'); // current | completed | my_jobs | cancelled | overdue
        $type = $request->query('type'); // ac | moto
        $priority = $request->query('priority');
        $search = $request->query('search');
        $when = $request->query('when'); // today | tomorrow | week | later | unscheduled

        $query = Job::with(['customer', 'vehicle', 'acUnit', 'assignedUser', 'assignees'])
            ->orderByRaw("CASE priority
                WHEN 'urgent' THEN 1
                WHEN 'high' THEN 2
                WHEN 'normal' THEN 3
                WHEN 'low' THEN 4
                ELSE 5 END")
            ->orderBy('scheduled_at', 'asc');

        // View filter
        if ($view === 'current') {
            $query->active();
        } elseif ($view === 'completed') {
            $query->where('status', Job::STATUS_COMPLETED);
        } elseif ($view === 'cancelled') {
            $query->where('status', Job::STATUS_CANCELLED);
        } elseif ($view === 'overdue') {
            // Active jobs where scheduled_at is in the past
            $query->active()
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '<', Carbon::now());
        } elseif ($view === 'my_jobs') {
            $query->active()->assignedTo(auth()->id());
        }

        // Date filter
        if ($when) {
            $today = Carbon::today();
            $tomorrow = Carbon::tomorrow();

            switch ($when) {
                case 'today':
                    $query->whereDate('scheduled_at', $today);
                    break;
                case 'tomorrow':
                    $query->whereDate('scheduled_at', $tomorrow);
                    break;
                case 'week':
                    $query->whereBetween('scheduled_at', [$today, $today->copy()->addDays(7)]);
                    break;
                case 'later':
                    $query->where('scheduled_at', '>', $today->copy()->addDays(7));
                    break;
                case 'unscheduled':
                    $query->whereNull('scheduled_at');
                    break;
            }
        }

        // Type filter
        if ($type) {
            $query->ofType($type);
        }

        // Priority filter
        if ($priority) {
            $query->byPriority($priority);
        }

        // Search
        if ($search) {
            $query->search($search);
        }

        $jobs = $query->paginate(20)->withQueryString();

        // Status counts for tabs
        $statusCounts = [
            'current' => Job::active()->count(),
            'completed' => Job::where('status', Job::STATUS_COMPLETED)->count(),
            'cancelled' => Job::where('status', Job::STATUS_CANCELLED)->count(),
            'my_jobs' => Job::active()->assignedTo(auth()->id())->count(),
            'overdue' => Job::active()->whereNotNull('scheduled_at')->where('scheduled_at', '<', Carbon::now())->count(),
        ];

        // Date counts for quick filters
        $today = Carbon::today();
        $dateCounts = [
            'today' => Job::active()->whereDate('scheduled_at', $today)->count(),
            'tomorrow' => Job::active()->whereDate('scheduled_at', Carbon::tomorrow())->count(),
            'week' => Job::active()->whereBetween('scheduled_at', [$today, $today->copy()->addDays(7)])->count(),
            'unscheduled' => Job::active()->whereNull('scheduled_at')->count(),
        ];

        // Get technicians for filter dropdown
        $technicians = User::whereIn('role', User::jobAssignableRoles())->get();

        return view('jobs.index', compact('jobs', 'view', 'type', 'priority', 'search', 'when', 'statusCounts', 'dateCounts', 'technicians'));
    }

    /**
     * Show the create job form (quick job creation).
     */
    public function create(Request $request)
    {
        // Pre-fill from query params (for calendar click-to-create)
        $scheduledAt = $request->query('scheduled_at');
        $preselectedCustomerId = $request->query('customer_id');
        $preselectedCustomer = null;

        // Load only the 5 most recent customers by default
        $customers = Customer::with([
            'addresses:id,customer_id,label,address,contact_name,contact_phone,is_default',
            'vehicles:id,customer_id,brand,model,registration_number,year,mileage',
            'acUnits:id,customer_id,brand,btu,gas_type,location_description',
        ])->latest()->limit(5)->get();

        // If a customer is pre-selected, make sure they're in the list
        if ($preselectedCustomerId) {
            $preselectedCustomer = Customer::with([
                'addresses:id,customer_id,label,address,contact_name,contact_phone,is_default',
                'vehicles:id,customer_id,brand,model,registration_number,year,mileage',
                'acUnits:id,customer_id,brand,btu,gas_type,location_description',
            ])->find($preselectedCustomerId);

            if ($preselectedCustomer && !$customers->contains('id', $preselectedCustomerId)) {
                $customers->prepend($preselectedCustomer);
            }
        }

        // Get technicians for assignment
        $technicians = User::whereIn('role', User::jobAssignableRoles())
            ->orderBy('name')
            ->get();

        return view('jobs.create', compact('customers', 'preselectedCustomer', 'technicians', 'scheduledAt'));
    }

    /**
     * Search customers (for AJAX dropdown).
     */
    public function searchCustomers(Request $request)
    {
        $search = $request->get('q', '');

        $customers = Customer::with([
            'addresses:id,customer_id,label,address,contact_name,contact_phone,is_default',
            'vehicles:id,customer_id,brand,model,registration_number,year,mileage',
            'acUnits:id,customer_id,brand,btu,gas_type,location_description',
        ])
            ->where(function ($query) use ($search) {
                $s = mb_strtolower($search);
                $query->whereRaw('lower(name) like ?', ["%{$s}%"])
                    ->orWhereRaw('lower(phone) like ?', ["%{$s}%"]);
            })
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'results' => $customers->map(function ($customer) {
                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'text' => $customer->name . ' (' . $customer->phone . ')',
                    'address' => $customer->address ?? '',
                    'addresses' => $customer->addresses->map(function ($address) {
                        return [
                            'id' => $address->id,
                            'label' => $address->label,
                            'address' => $address->address,
                            'contact_name' => $address->contact_name,
                            'contact_phone' => $address->contact_phone,
                            'is_default' => (bool) $address->is_default,
                            'summary' => trim($address->label . ' - ' . $address->address),
                        ];
                    })->values()->all(),
                    'vehicles' => $customer->vehicles->map(function ($v) {
                        return [
                            'id' => $v->id,
                            'label' => trim(($v->brand ?? '') . ' ' . ($v->model ?? '') . ' ' . ($v->registration_number ? '(' . $v->registration_number . ')' : ''))
                        ];
                    })->values()->all(),
                    'ac_units' => $customer->acUnits->map(function ($a) {
                        return [
                            'id' => $a->id,
                            'label' => trim(($a->brand ?? 'AC') . ' ' . ($a->btu ? $a->btu . ' BTU ' : '') . ($a->location_description ? '(' . $a->location_description . ')' : ''))
                        ];
                    })->values()->all(),
                ];
            })
        ]);
    }

    /**
     * Store a new job (optimized for quick creation).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // Required fields for quick creation
            'job_type' => ['required', Rule::in(['moto', 'ac', 'it', 'easyfix'])],
            'customer_phone' => self::CUSTOMER_PHONE_RULES,
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_gst_number' => ['nullable', 'string', 'max:50'],

            // Scheduling
            'scheduled_at' => ['nullable', 'date'],
            'scheduled_end_at' => ['nullable', 'date', 'after_or_equal:scheduled_at'],
            'due_date' => ['nullable', 'date'],

            // Job details
            'title' => ['nullable', 'string', 'max:100'],
            'problem_description' => ['nullable', 'string'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'search_note' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', Rule::in(array_keys(Job::getPriorities()))],

            // Optional - link to existing customer/equipment
            'customer_id' => ['nullable', 'exists:customers,id'],
            'customer_address_id' => ['nullable', 'exists:customer_addresses,id'],
            'vehicle_id' => ['nullable', 'exists:vehicles,id'],
            'ac_unit_id' => ['nullable', 'exists:ac_units,id'],

            // Assignment
            'assignees' => ['nullable', 'array'],
            'assignees.*' => ['exists:users,id'],

            // Legacy fields for backwards compatibility
            'job_date' => ['nullable', 'date'],
            'job_category' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'pickup_location' => ['nullable', 'string', 'max:255'],
        ], [
            'customer_phone.regex' => 'Customer phone can contain digits and common separators only. Letters are not allowed.',
        ]);

        // Find or create customer — ensures one customer per phone number
        $customer = null;
        $selectedAddress = null;
        if (!empty($validated['customer_id'])) {
            $customer = Customer::find($validated['customer_id']);
        }

        if ($customer && !empty($validated['customer_address_id'])) {
            $selectedAddress = $customer->addresses()->find($validated['customer_address_id']);

            if (!$selectedAddress) {
                return back()->withErrors([
                    'customer_address_id' => 'Selected address does not belong to this customer.',
                ])->withInput();
            }
        }

        if (!$customer && $validated['customer_phone']) {
            $existing = Customer::where('phone', $validated['customer_phone'])->first();

            if ($existing) {
                // Phone belongs to an existing customer — they must select them
                return back()->withErrors([
                    'customer_phone' => 'This phone belongs to ' . $existing->name . '. Please select the existing customer.',
                ])->withInput();
            }

            // Truly new phone — create the customer
            $customer = Customer::create([
                'name' => $validated['customer_name'],
                'phone' => $validated['customer_phone'],
                'address' => $validated['location'] ?? null,
                'gst_number' => $validated['customer_gst_number'] ?? null,
                'category' => match ($validated['job_type']) {
                    'ac' => 'ac',
                    'it' => 'it',
                    'easyfix' => 'easyfix',
                    default => 'moto',
                },
            ]);

            if (!empty($validated['location'])) {
                $selectedAddress = $customer->addresses()->create([
                    'label' => 'Primary',
                    'address' => $validated['location'],
                    'is_default' => true,
                ]);
            }
        }

        // Determine status based on scheduling
        $status = Job::STATUS_NEW;
        if (!empty($validated['scheduled_at'])) {
            $status = Job::STATUS_SCHEDULED;
        }

        $job = Job::create([
            // New fields
            'title' => $validated['title'] ?? null,
            'scheduled_at' => $validated['scheduled_at'] ?? null,
            'scheduled_end_at' => $validated['scheduled_end_at'] ?? null,
            'due_date' => $validated['due_date'] ?? null,
            'quotation_validity_days' => 3,
            'location' => $validated['location'] ?? $validated['address'] ?? $selectedAddress?->address ?? null,
            'priority' => $validated['priority'] ?? Job::PRIORITY_NORMAL,

            // Core fields
            'job_date' => $validated['job_date'] ?? now()->toDateString(),
            'job_type' => $validated['job_type'],
            'job_category' => $validated['job_category'] ?? 'general',
            'customer_id' => $customer?->id,
            'customer_address_id' => $selectedAddress?->id,

            // Snapshot customer data — use DB record when customer exists
            'customer_name' => $customer?->name ?? $validated['customer_name'] ?? 'Walk-in',
            'customer_phone' => $customer?->phone ?? $validated['customer_phone'] ?? null,
            'customer_email' => $customer?->email ?? $validated['customer_email'] ?? null,

            // Equipment
            'vehicle_id' => $validated['vehicle_id'] ?? null,
            'ac_unit_id' => $validated['ac_unit_id'] ?? null,

            // Other
            'address' => $validated['address'] ?? $validated['location'] ?? $selectedAddress?->address ?? $customer?->address,
            'pickup_location' => $validated['pickup_location'] ?? null,
            'problem_description' => $validated['problem_description'] ?? null,
            'customer_notes' => $validated['customer_notes'] ?? null,
            'search_note' => $validated['search_note'] ?? null,

            'status' => $status,
            'payment_status' => 'unpaid',
            'labour_total' => 0,
            'parts_total' => 0,
            'travel_charges' => 0,
            'discount' => 0,
            'gst_amount' => 0,
            'total_amount' => 0,
        ]);

        // Assign technicians if provided
        if (!empty($validated['assignees'])) {
            $job->assignTechnicians($validated['assignees'], auth()->user());
        }

        // Add creation note
        $job->addNote('Job created', auth()->user(), 'system');

        ActivityLog::record('job.created', "Job #{$job->id} created for customer '{$job->customer_name}'", $job);

        // Create a linked draft Daily Sales log (single entry point for quotation/invoice + line items).
        $unit = match ($job->job_type) {
            'ac' => 'cool',
            'it' => 'it',
            'easyfix' => 'easyfix',
            default => 'moto',
        };

        $sale = DailySalesLog::create([
            'date' => $job->job_date ?? now()->toDateString(),
            'due_date' => $job->due_date,
            'quotation_validity_days' => $job->quotation_validity_days ?: 3,
            'business_unit' => $unit,
            'created_by' => Auth::id(),
            'status' => 'draft',
            'customer_id' => $customer?->id,
            'customer_address_id' => $selectedAddress?->id,
            'customer_address_text' => $selectedAddress?->address ?? $job->address,
            'po_number' => $job->po_number,
            'approval_method' => $job->approval_method ?: 'not_applicable',
            'notes' => $job->customer_notes,
            'search_note' => $job->search_note,
            'job_id' => $job->id,
        ]);

        return redirect()
            ->route('sales.daily.show', $sale)
            ->with('success', 'Job created. Continue in Daily Sales to add items and generate quotation/invoice.');
    }

    /**
     * Show a single job with timeline.
     */
    public function show(Job $job)
    {
        $job->load([
            'customer',
            'vehicle',
            'acUnit',
            'assignedUser',
            'assignees',
            'notes.user',
            'items.inventoryItem',
            'payments'
        ]);

        // Filter inventory items based on job type
        $inventoryItems = InventoryItem::where('is_active', true)
            ->where('category', $job->job_type)
            ->orderBy('name')
            ->get();

        $serviceItems = $inventoryItems->where('is_service', true);
        $partItems = $inventoryItems->where('is_service', false);

        // Get technicians for reassignment
        $technicians = User::whereIn('role', User::jobAssignableRoles())
            ->orderBy('name')
            ->get();

        $deskAlerts = app(JobDesk::class)->alertsFor($job);

        return view('jobs.show', compact('job', 'inventoryItems', 'serviceItems', 'partItems', 'technicians', 'deskAlerts'));
    }

    /**
     * Update job charges.
     */
    public function update(Request $request, Job $job)
    {
        // Older forms/clients send a plain MVR "discount".
        if (!$request->filled('discount_type') && $request->has('discount')) {
            $request->merge(['discount_type' => Discount::TYPE_AMOUNT, 'discount_value' => $request->input('discount')]);
        }

        $validated = $request->validate([
            'travel_charges' => ['required', 'numeric', 'min:0'],
            'discount_type' => ['required', Rule::in(Discount::TYPES)],
            'discount_value' => ['nullable', 'numeric', 'min:0', Rule::when($request->input('discount_type') === Discount::TYPE_PERCENT, ['max:100'])],
            'discount_reason' => [Rule::requiredIf(fn () => (float) $request->input('discount_value') > 0), 'nullable', 'string', 'max:255'],
        ], [
            'discount_value.max' => 'A percentage discount cannot be more than 100%.',
            'discount_reason.required' => 'Please give a reason for the discount.',
        ]);

        $value = (float) ($validated['discount_value'] ?? 0);
        $previous = (float) $job->discount;

        $job->travel_charges = $validated['travel_charges'];
        $job->discount_type = $value > 0 ? $validated['discount_type'] : null;
        $job->discount_value = $value;
        $job->discount_reason = $value > 0 ? ($validated['discount_reason'] ?? null) : null;
        $job->discount = 0;
        $job->save();

        // Labour + parts will be recalculated from items
        $job->recalculateTotals();

        if ((float) $job->discount !== $previous) {
            $label = $job->discount_type === Discount::TYPE_PERCENT ? rtrim(rtrim(number_format($value, 2), '0'), '.') . '%' : 'MVR ' . number_format($value, 2);
            ActivityLog::record(
                'job.discount_updated',
                $job->discount > 0
                    ? "Job #{$job->id} discount set to {$label} (MVR " . number_format($job->discount, 2) . ')' . ($job->discount_reason ? " – {$job->discount_reason}" : '')
                    : "Job #{$job->id} discount removed",
                $job
            );
        }

        return back()->with('success', 'Charges updated successfully.');
    }

    /**
     * Update invoice due date.
     * Null due_date means "Due upon receipt".
     */
    public function updateDueDate(Request $request, Job $job)
    {
        $validated = $request->validate([
            'due_date' => ['nullable', 'date'],
        ]);

        $job->due_date = $validated['due_date'] ?? null;
        $job->save();

        $label = $job->due_date ? $job->due_date->format('Y-m-d') : 'Due upon receipt';
        ActivityLog::record('job.due_date_updated', "Job #{$job->id} invoice due date → {$label}", $job);

        return back()->with('success', 'Invoice due date updated.');
    }

    public function sendInvoiceReminder(Job $job, InvoiceReminderSmsService $reminderService)
    {
        if (in_array($job->status, ['new', 'scheduled'], true)) {
            return back()->with('error', 'Create the invoice first before sending a due-bill reminder.');
        }

        if ((float) $job->balance_amount <= 0) {
            return back()->with('error', 'This invoice has no outstanding balance to remind the customer about.');
        }

        try {
            $result = $reminderService->send($job, auth()->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        ActivityLog::record(
            'job.invoice_reminder_sent',
            'Invoice reminder sent for job #' . $job->id . ' (' . $result['sent'] . ' sent, ' . $result['failed'] . ' failed)',
            $job
        );

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function sendInvoiceReminderEmail(Job $job, InvoiceReminderSmsService $reminderService)
    {
        if (in_array($job->status, ['new', 'scheduled'], true)) {
            return back()->with('error', 'Create the invoice first before sending a due-bill reminder.');
        }

        if ((float) $job->balance_amount <= 0) {
            return back()->with('error', 'This invoice has no outstanding balance to remind the customer about.');
        }

        try {
            $reminderService->sendEmail($job);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        ActivityLog::record(
            'job.invoice_reminder_email_sent',
            'Invoice reminder email sent for job #' . $job->id,
            $job
        );

        return back()->with('success', 'Invoice reminder email sent successfully.');
    }

    public function updateCustomerNotes(Request $request, Job $job)
    {
        $validated = $request->validate([
            'customer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $job->customer_notes = $validated['customer_notes'] ?? null;
        $job->save();

        ActivityLog::record('job.customer_notes_updated', "Job #{$job->id} customer notes updated", $job);

        return back()->with('success', 'Customer notes updated.');
    }

    public function updateSearchNote(Request $request, Job $job)
    {
        $validated = $request->validate([
            'search_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $job->search_note = $validated['search_note'] ?? null;
        $job->save();

        $linkedSale = \App\Models\DailySalesLog::where('job_id', $job->id)
            ->latest('id')
            ->first();

        if ($linkedSale) {
            $linkedSale->update([
                'search_note' => $job->search_note,
            ]);
        }

        ActivityLog::record('job.search_note_updated', "Job #{$job->id} search note updated", $job);

        return back()->with('success', 'Internal search note updated.');
    }

    /**
     * Show invoice for a job.
     */
    public function invoice(Job $job)
    {
        $draftSale = \App\Models\DailySalesLog::where('job_id', $job->id)
            ->where('status', 'draft')
            ->first();

        if ($draftSale) {
            $job = $draftSale->syncLinkedDraftJob() ?? $job;
        }

        return view('jobs.invoice', $this->invoiceViewData($job, false));
    }

    /**
     * Invoice opened by the customer from the WhatsApp link (signed URL, no login).
     */
    public function publicInvoice(Job $job)
    {
        return view('jobs.invoice', $this->invoiceViewData($job, true));
    }

    private function invoiceViewData(Job $job, bool $public): array
    {
        $job->load(['customer', 'vehicle', 'acUnit', 'items.inventoryItem', 'payments']);

        $brand = $this->invoiceBrand($job);

        // Simple invoice number pattern: JOB-<id>
        $invoiceNumber = 'JOB-' . str_pad($job->id, 5, '0', STR_PAD_LEFT);

        $data = [
            'job' => $job,
            'brand' => $brand,
            'invoiceNumber' => $invoiceNumber,
            'isPublic' => $public,
        ];

        if (!$public) {
            $data['whatsappUrl'] = $this->invoiceWhatsappUrl($job, $brand, $invoiceNumber);
        }

        return $data;
    }

    private function invoiceBrand(Job $job): array
    {
        // Brand selection based on job type
        if ($job->job_type === 'ac') {
            return [
                'name' => 'Micro Cool',
                'tagline' => 'We Fix, You Chill',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'cool.micronet.mv',
            ];
        }
        if ($job->job_type === 'it') {
            return [
                'name' => 'Micronet',
                'tagline' => 'Engineering & General Services',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'micronet.mv',
            ];
        }
        if ($job->job_type === 'easyfix') {
            return [
                'name' => 'Micronet - Easy Fix',
                'tagline' => 'Handyman Services in Greater Male Area',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'easyfix.mv',
            ];
        }

        return [
            'name' => 'Micro Moto Garage',
            'tagline' => 'Affordable & Reliable Motorbike Care',
            'address' => 'Janavaree Hingun, Near Dharubaaruge',
            'phone' => '+960 9996210',
            'email' => 'hello@micronet.mv',
            'website' => 'garage.micronet.mv',
        ];
    }

    /**
     * WhatsApp chat with the customer, message ready to send: amount, bank account and invoice link.
     */
    private function invoiceWhatsappUrl(Job $job, array $brand, string $invoiceNumber): string
    {
        $link = URL::signedRoute('invoice.public', $job);
        $account = config('invoice_reminders.accounts.' . $job->job_type, config('invoice_reminders.accounts.it', []));
        $balance = (float) $job->balance_amount;

        $lines = ["{$brand['name']} - Invoice {$invoiceNumber}"];

        if ($balance > 0) {
            $lines[] = 'Amount due: MVR ' . number_format($balance, 2);
            if (!empty($account['account_number'])) {
                $lines[] = 'Bank transfer: ' . $account['account_number'] . ' (' . ($account['account_name'] ?? 'Micronet') . ')';
            }
            $lines[] = 'Invoice: ' . $link;
            $lines[] = 'After payment, please send the receipt to 9996210. Thank you.';
        } else {
            $lines[] = 'Paid in full: MVR ' . number_format((float) $job->total_amount, 2) . '. Thank you.';
            $lines[] = 'Invoice: ' . $link;
        }

        $text = implode("\n", $lines);
        $phone = \App\Services\JobCustomerSms::normalizePhone($job->customer_phone ?: $job->customer?->phone);

        return 'https://wa.me/' . ($phone ?? '') . '?text=' . rawurlencode($text);
    }

    /**
     * Update job status with automatic logging.
     */
    public function updateStatus(Request $request, Job $job)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Job::getStatuses()))],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // Cancelling must go through the cancel form (reason + customer told).
        if ($validated['status'] === Job::STATUS_CANCELLED && $job->status !== Job::STATUS_CANCELLED) {
            $message = 'Use "Cancel Job" to cancel, so the reason and customer contact are recorded.';
            if ($request->wantsJson()) {
                return response()->json(['error' => $message], 422);
            }
            return back()->with('error', $message);
        }

        $job->sendCompletionSms = $request->boolean('send_sms', true);
        $job->updateStatus($validated['status'], auth()->user(), $validated['notes'] ?? null);

        $statusLabels = Job::getStatuses();
        $statusMessage = "Job status updated to: {$statusLabels[$validated['status']]}";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $statusMessage]);
        }

        ActivityLog::record('job.status_updated', "Job #{$job->id} status → {$validated['status']}", $job);

        return redirect()
            ->route('jobs.show', $job)
            ->with('success', $statusMessage);
    }

    /**
     * Restore a cancelled job back to new/scheduled status.
     */
    public function restore(Request $request, Job $job)
    {
        if ($job->status !== Job::STATUS_CANCELLED) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'Only cancelled jobs can be restored.'], 422);
            }
            return back()->with('error', 'Only cancelled jobs can be restored.');
        }

        // Restore to scheduled if has scheduled_at, otherwise new
        $newStatus = $job->scheduled_at ? Job::STATUS_SCHEDULED : Job::STATUS_NEW;
        $job->updateStatus($newStatus, auth()->user(), 'Job restored from cancelled');

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Job restored successfully.']);
        }

        return redirect()
            ->route('jobs.show', $job)
            ->with('success', 'Job restored successfully.');
    }

    /**
     * Cancel a job with reason.
     */
    public function cancel(Request $request, Job $job)
    {
        if (!$job->isActive()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'Only active jobs can be cancelled.'], 422);
            }
            return back()->with('error', 'Only active jobs can be cancelled.');
        }

        $validated = $request->validate([
            'cancellation_reason' => ['required', Rule::in(array_keys(Job::getCancellationReasons()))],
            'cancellation_notes' => ['nullable', 'string', 'max:500'],
            'customer_informed' => ['nullable', 'boolean'],
            'contact_method' => ['nullable', Rule::in(Job::CONTACT_METHODS)],
        ]);

        // Job Desk rule: no customer goes without an explanation.
        $informed = (bool) ($validated['customer_informed'] ?? false);
        if (!$informed && app(JobDesk::class)->cancellationNeedsCustomerTold($job, $validated['cancellation_reason'])) {
            $message = 'Tell the customer first, then tick "Customer has been told".';
            if ($request->wantsJson()) {
                return response()->json(['error' => $message], 422);
            }
            return back()->withErrors(['customer_informed' => $message])->withInput();
        }

        $job->cancel(
            $validated['cancellation_reason'],
            $validated['cancellation_notes'] ?? null,
            auth()->user()
        );

        if ($informed) {
            $job->logCustomerContact(
                auth()->user(),
                $validated['contact_method'] ?? 'call',
                Job::CONTACT_OUTCOME_INFORMED,
                'other',
                'Told about the cancellation'
            );
        }

        $reasonLabel = Job::getCancellationReasons()[$validated['cancellation_reason']];

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Job cancelled: {$reasonLabel}"]);
        }

        return redirect()
            ->route('jobs.show', $job)
            ->with('success', "Job cancelled: {$reasonLabel}");
    }

    /**
     * Add a note to a job.
     */
    public function addNote(Request $request, Job $job)
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:1000'],
        ]);

        $job->addNote($validated['content'], auth()->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Note added.');
    }

    /**
     * Update job assignees.
     */
    public function updateAssignees(Request $request, Job $job)
    {
        $validated = $request->validate([
            'assignees' => ['required', 'array'],
            'assignees.*' => ['exists:users,id'],
        ]);

        $job->assignTechnicians($validated['assignees'], auth()->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Technicians assigned.');
    }

    /**
     * Reschedule a job (for calendar drag & drop).
     */
    public function reschedule(Request $request, Job $job)
    {
        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'scheduled_end_at' => ['nullable', 'date', 'after_or_equal:scheduled_at'],
        ]);

        $oldDate = $job->scheduled_at?->format('M j, Y g:i A') ?? 'unscheduled';

        $job->scheduled_at = $validated['scheduled_at'];
        $job->scheduled_end_at = $validated['scheduled_end_at'] ?? null;

        // Auto-update status if moving from new to scheduled
        if ($job->status === Job::STATUS_NEW) {
            $job->status = Job::STATUS_SCHEDULED;
        }

        $job->save();

        $newDate = $job->scheduled_at->format('M j, Y g:i A');
        $job->addNote("Rescheduled from {$oldDate} to {$newDate}", auth()->user(), 'system');

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Job rescheduled.');
    }

    /**
     * Show quotation (for pending jobs).
     */
    public function quotation(Job $job)
    {
        // Reuse invoice view but change title to "QUOTATION"
        $draftSale = \App\Models\DailySalesLog::where('job_id', $job->id)
            ->where('status', 'draft')
            ->first();

        if ($draftSale) {
            $job = $draftSale->syncLinkedDraftJob() ?? $job;
        }

        $job->load(['customer', 'vehicle', 'acUnit', 'items.inventoryItem']);

        if ($job->job_type === 'ac') {
            $brand = [
                'name' => 'Micro Cool',
                'tagline' => 'Air Conditioning Service',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'cool.micronet.mv',
            ];
        } elseif ($job->job_type === 'it') {
            $brand = [
                'name' => 'Micronet',
                'tagline' => 'Engineering & General Services',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'micronet.mv',
            ];
        } elseif ($job->job_type === 'easyfix') {
            $brand = [
                'name' => 'Micronet - Easy Fix',
                'tagline' => 'Handyman Services in Greater Male Area',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'easyfix.mv',
            ];
        } else {
            $brand = [
                'name' => 'Micro Moto Garage',
                'tagline' => 'Motorcycle Service & Repair',
                'address' => 'Janavaree Hingun, Near Dharubaaruge',
                'phone' => '+960 9996210',
                'email' => 'hello@micronet.mv',
                'website' => 'garage.micronet.mv',
            ];
        }

        $quotationNumber = 'QUO-' . str_pad($job->id, 5, '0', STR_PAD_LEFT);

        return view('jobs.quotation', [
            'job' => $job,
            'brand' => $brand,
            'quotationNumber' => $quotationNumber,
        ]);
    }

    /**
     * Delete a job.
     */
    public function destroy(Job $job)
    {
        // Prevent deletion if job is in progress or completed (unless user is admin)
        if (!auth()->user()->isAdmin() && \in_array($job->status, ['in_progress', 'completed'])) {
            return back()->with('error', 'Cannot delete a job that is in progress or completed.');
        }

        $id = $job->id;
        $job->delete();
        ActivityLog::record('job.deleted', "Job #{$id} deleted");

        return redirect()
            ->route('jobs.index')
            ->with('success', 'Job deleted successfully.');
    }

    // ========================================
    // Calendar Endpoints
    // ========================================

    /**
     * Show calendar view.
     */
    public function calendar(Request $request)
    {
        $technicians = User::whereIn('role', User::jobAssignableRoles())
            ->orderBy('name')
            ->get();

        return view('jobs.calendar', compact('technicians'));
    }

    /**
     * Get jobs as calendar events (JSON API for FullCalendar).
     */
    public function calendarEvents(Request $request)
    {
        $start = $request->query('start');
        $end = $request->query('end');
        $type = $request->query('type'); // ac | moto
        $assignee = $request->query('assignee'); // user id

        $query = Job::with('assignees')
            ->whereNotNull('scheduled_at');

        // Date range filter (required by FullCalendar)
        if ($start && $end) {
            $query->where(function ($q) use ($start, $end) {
                $q->whereBetween('scheduled_at', [$start, $end])
                  ->orWhereBetween('scheduled_end_at', [$start, $end]);
            });
        }

        // Type filter
        if ($type) {
            $query->where('job_type', $type);
        }

        // Assignee filter
        if ($assignee) {
            $query->assignedTo($assignee);
        }

        $jobs = $query->get();

        $events = $jobs->map(fn ($job) => $job->toCalendarEvent());

        return response()->json($events);
    }

    /**
     * Quick create job from calendar (AJAX).
     */
    public function quickCreate(Request $request)
    {
        $validated = $request->validate([
            'job_type' => ['required', Rule::in(['moto', 'ac', 'it', 'easyfix'])],
            'customer_phone' => self::CUSTOMER_PHONE_RULES,
            'customer_name' => ['required', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:100'],
            'scheduled_at' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'priority' => ['nullable', Rule::in(array_keys(Job::getPriorities()))],
        ], [
            'customer_phone.regex' => 'Customer phone can contain digits and common separators only. Letters are not allowed.',
        ]);

        $job = Job::create([
            'title' => $validated['title'] ?? null,
            'job_type' => $validated['job_type'],
            'job_date' => Carbon::parse($validated['scheduled_at'])->toDateString(),
            'job_category' => 'general',
            'customer_name' => $validated['customer_name'],
            'customer_phone' => $validated['customer_phone'],
            'scheduled_at' => $validated['scheduled_at'],
            'due_date' => $validated['due_date'] ?? null,
            'priority' => $validated['priority'] ?? Job::PRIORITY_NORMAL,
            'status' => Job::STATUS_SCHEDULED,
            'payment_status' => 'unpaid',
            'labour_total' => 0,
            'parts_total' => 0,
            'travel_charges' => 0,
            'discount' => 0,
            'total_amount' => 0,
        ]);

        $job->addNote('Job created from calendar', auth()->user(), 'system');

        return response()->json([
            'success' => true,
            'job' => $job->toCalendarEvent(),
            'redirect' => route('jobs.show', $job),
        ]);
    }
}
