{{-- resources/views/jobs/show.blade.php - Mobile-First Optimized --}}

<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Job #{{ $job->id }}
            </h2>
            {{-- WhatsApp quick action in header --}}
            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $job->customer_phone) }}"
               class="inline-flex items-center px-3 py-2 bg-green-500 text-white rounded-lg text-sm font-medium">
                <svg class="w-4 h-4 mr-1" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                </svg>
                <span class="hidden sm:inline">WhatsApp</span>
            </a>
        </div>
    </x-slot>

    <div class="py-3 sm:py-6">
        <div class="max-w-5xl mx-auto px-3 sm:px-4 lg:px-8 space-y-4 sm:space-y-6">

            @if (session('success'))
                <div class="px-4 py-3 bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-200 rounded-lg text-sm">
                    {{ session('success') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="px-4 py-3 bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-200 rounded-lg text-sm">
                    {{ $errors->first() }}
                </div>
            @endif
            @if (session('error'))
                <div class="px-4 py-3 bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-200 rounded-lg text-sm">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Job Desk: alerts and link to the staff job card --}}
            @if(!empty($deskAlerts) || $job->owesCustomerCall())
                <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 rounded-xl border {{ collect($deskAlerts)->contains('level', 'danger') ? 'border-red-300 bg-red-50' : 'border-amber-300 bg-amber-50' }}">
                    @include('desk.partials.alerts', ['alerts' => $deskAlerts])
                    <a href="{{ route('desk.show', $job) }}" class="text-sm font-semibold text-indigo-700 whitespace-nowrap">Open on Job Desk &rarr;</a>
                </div>
            @endif

            {{-- Job header - Mobile optimized --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm rounded-xl overflow-hidden">
                {{-- Status & Type bar --}}
	                <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 dark:border-gray-700
	                            {{ $job->job_type === 'ac' ? 'bg-sky-50 dark:bg-sky-900/20' : ($job->job_type === 'it' ? 'bg-indigo-50 dark:bg-indigo-900/20' : ($job->job_type === 'easyfix' ? 'bg-emerald-50 dark:bg-emerald-900/20' : 'bg-orange-50 dark:bg-orange-900/20')) }}">
	                    <div class="flex items-center gap-2">
	                        <span class="px-3 py-1 rounded-lg text-sm font-semibold
	                            {{ $job->job_type === 'moto' ? 'bg-orange-500 text-white' : ($job->job_type === 'ac' ? 'bg-sky-500 text-white' : ($job->job_type === 'easyfix' ? 'bg-emerald-600 text-white' : 'bg-indigo-500 text-white')) }}">
	                            {{ $job->job_type === 'ac' ? 'AC' : ($job->job_type === 'it' ? 'IT' : ($job->job_type === 'easyfix' ? 'Easy Fix' : 'Bike')) }}
	                        </span>
                        @if($job->priority && $job->priority !== 'normal')
                            <span class="px-2 py-1 rounded-lg text-xs font-semibold"
                                  style="background-color: {{ $job->priority_color }}; color: white;">
                                {{ ucfirst($job->priority) }}
                            </span>
                        @endif
                    </div>
                    <span class="inline-flex px-3 py-1.5 rounded-lg text-sm font-semibold"
                          style="background-color: {{ $job->status_color }}; color: white;">
                        {{ \App\Models\Job::getStatuses()[$job->status] ?? $job->status }}
                    </span>
                </div>

                <div class="p-4 space-y-4">
                    {{-- Title --}}
                    @if($job->title)
                        <div class="text-lg font-bold text-gray-900 dark:text-gray-100">
                            {{ $job->title }}
                        </div>
                    @endif

                    {{-- Customer info with large touch targets --}}
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <div class="text-xs text-gray-500 dark:text-gray-400 mb-0.5">Customer</div>
                            <div class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                                {{ $job->customer_name }}
                            </div>
                            <div class="text-sm text-gray-600 dark:text-gray-400">
                                {{ $job->customer_phone }}
                            </div>
                        </div>
                        {{-- Scheduled time - Editable for active jobs --}}
                        <div class="text-right flex-shrink-0" x-data="{ editing: false }">
                            @if($job->scheduled_at)
                                {{-- Display mode --}}
                                <div x-show="!editing" @click="@if($job->isActive()) editing = true @endif"
                                     class="{{ $job->isActive() ? 'cursor-pointer' : '' }} group">
                                    <div class="text-xs text-gray-500 dark:text-gray-400 flex items-center justify-end gap-1">
                                        Scheduled
                                        @if($job->isActive())
                                            <svg class="w-3 h-3 sm:opacity-0 sm:group-hover:opacity-100 transition-opacity text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                                            </svg>
                                        @endif
                                    </div>
                                    <div class="text-sm font-medium {{ $job->scheduled_at->isToday() ? 'text-green-600 dark:text-green-400' : 'text-gray-900 dark:text-gray-100' }}">
                                        {{ $job->scheduled_at->isToday() ? 'Today' : ($job->scheduled_at->isTomorrow() ? 'Tomorrow' : $job->scheduled_at->format('M j')) }}
                                    </div>
                                    <div class="text-sm text-gray-600 dark:text-gray-400">
                                        {{ $job->scheduled_at->format('g:i A') }}
                                    </div>
                                </div>

                                {{-- Edit mode --}}
                                @if($job->isActive())
                                    <div x-show="editing" x-cloak class="text-left">
                                        <form method="POST" action="{{ route('jobs.reschedule', $job) }}" class="space-y-2">
                                            @csrf
                                            @method('PATCH')
                                            <input type="datetime-local" name="scheduled_at"
                                                   value="{{ $job->scheduled_at->format('Y-m-d\TH:i') }}"
                                                   class="block w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:border-indigo-500 focus:ring-indigo-500">
                                            <div class="flex gap-1">
                                                <button type="submit"
                                                        class="flex-1 px-2 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
                                                    Save
                                                </button>
                                                <button type="button" @click="editing = false"
                                                        class="px-2 py-1.5 bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300 text-xs font-medium rounded-lg hover:bg-gray-300">
                                                    Cancel
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                @endif
                            @elseif($job->isActive())
                                {{-- No schedule yet - allow adding one --}}
                                <div x-show="!editing">
                                    <button @click="editing = true" type="button"
                                            class="text-sm text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 font-medium">
                                        + Schedule
                                    </button>
                                </div>
                                <div x-show="editing" x-cloak class="text-left">
                                    <form method="POST" action="{{ route('jobs.reschedule', $job) }}" class="space-y-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="datetime-local" name="scheduled_at"
                                               value="{{ now()->addHour()->format('Y-m-d\TH:i') }}"
                                               class="block w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:border-indigo-500 focus:ring-indigo-500">
                                        <div class="flex gap-1">
                                            <button type="submit"
                                                    class="flex-1 px-2 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
                                                Save
                                            </button>
                                            <button type="button" @click="editing = false"
                                                    class="px-2 py-1.5 bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300 text-xs font-medium rounded-lg hover:bg-gray-300">
                                                Cancel
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($job->location)
                        <div class="flex items-center text-sm text-gray-600 dark:text-gray-400">
                            <svg class="w-4 h-4 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                            </svg>
                            {{ $job->location }}
                        </div>
                    @endif

                    {{-- Assigned Technicians --}}
                    @if($job->assignees->count())
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs text-gray-500 dark:text-gray-400">Assigned:</span>
                            @foreach($job->assignees as $assignee)
                                <span class="px-2 py-1 bg-indigo-100 dark:bg-indigo-900/50 rounded-lg text-xs font-medium text-indigo-700 dark:text-indigo-300">
                                    {{ $assignee->name }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Overdue Warning Banner --}}
                @if($job->isActive() && $job->scheduled_at && $job->scheduled_at->isPast())
                    <div class="px-4 py-3 bg-red-50 dark:bg-red-900/30 border-t border-red-100 dark:border-red-800" x-data="{ showReschedule: false }">
                        <div class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-red-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <div class="flex-1">
                                <p class="text-sm font-medium text-red-800 dark:text-red-200">
                                    This job is overdue
                                </p>
                                <p class="text-xs text-red-600 dark:text-red-300 mt-0.5">
                                    Was scheduled for {{ $job->scheduled_at->format('M j, Y g:i A') }} ({{ $job->scheduled_at->diffForHumans() }})
                                </p>
                            </div>
                            <button @click="showReschedule = !showReschedule" type="button"
                                    class="px-3 py-1.5 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 active:bg-red-800">
                                Reschedule
                            </button>
                        </div>

                        {{-- Reschedule form --}}
                        <div x-show="showReschedule" x-collapse class="mt-3 pt-3 border-t border-red-200 dark:border-red-700">
                            <form method="POST" action="{{ route('jobs.reschedule', $job) }}" class="flex flex-col sm:flex-row gap-2">
                                @csrf
                                @method('PATCH')
                                <div class="flex-1">
                                    <input type="datetime-local" name="scheduled_at"
                                           value="{{ now()->addHour()->format('Y-m-d\TH:i') }}"
                                           class="block w-full rounded-lg border-red-300 dark:border-red-600 dark:bg-red-900/20 dark:text-gray-100 text-sm focus:border-red-500 focus:ring-red-500">
                                </div>
                                <button type="submit"
                                        class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 active:bg-red-800">
                                    Confirm Reschedule
                                </button>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- Cancelled Job - Restore Banner --}}
                @if($job->status === 'cancelled')
                    <div class="px-4 py-3 bg-gray-100 dark:bg-gray-700 border-t border-gray-200 dark:border-gray-600">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex-1">
                                <div class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                                    </svg>
                                    <p class="text-sm font-medium text-gray-700 dark:text-gray-200">
                                        Job cancelled
                                        @if($job->cancellation_reason)
                                            - {{ $job->cancellation_reason_label }}
                                        @endif
                                    </p>
                                </div>
                                @if($job->cancellation_notes)
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ml-7">
                                        {{ $job->cancellation_notes }}
                                    </p>
                                @endif
                                @if($job->cancelled_at)
                                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1 ml-7">
                                        Cancelled {{ $job->cancelled_at->diffForHumans() }}
                                    </p>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('jobs.restore', $job) }}" class="flex-shrink-0">
                                @csrf
                                @method('PATCH')
                                <button type="submit"
                                        class="w-full sm:w-auto px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 active:bg-indigo-800">
                                    <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                    </svg>
                                    Restore Job
                                </button>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- Status Change Buttons - Full width on mobile --}}
                <div class="px-4 pb-4 pt-2 border-t border-gray-100 dark:border-gray-700" x-data>
                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap gap-2">
                        @if(in_array($job->status, ['new', 'scheduled']))
                            <form method="POST" action="{{ route('jobs.update-status', $job) }}" class="col-span-2 sm:col-span-1">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="in_progress">
                                <button type="submit"
                                        class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-amber-500 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-amber-600 active:bg-amber-700">
                                    <svg class="w-5 h-5 mr-2 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path>
                                    </svg>
                                    Start Job
                                </button>
                            </form>
                        @endif

                        @if($job->status === 'in_progress')
                            <form method="POST" action="{{ route('jobs.update-status', $job) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="waiting_parts">
                                <button type="submit"
                                        class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-red-500 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-red-600 active:bg-red-700">
                                    Waiting Parts
                                </button>
                            </form>
                            <form method="POST" action="{{ route('jobs.update-status', $job) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="completed">
                                <input type="hidden" name="send_sms" value="0">
                                <label class="inline-flex items-center gap-2 mr-2 text-sm text-gray-700 dark:text-gray-300">
                                    <input type="checkbox" name="send_sms" value="1" checked class="rounded text-green-600">
                                    Send SMS to customer
                                </label>
                                <button type="submit"
                                        class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-green-500 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-green-600 active:bg-green-700">
                                    <svg class="w-5 h-5 mr-2 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                    </svg>
                                    Complete
                                </button>
                            </form>
                        @endif

                        @if($job->status === 'waiting_parts')
                            <form method="POST" action="{{ route('jobs.update-status', $job) }}" class="col-span-2 sm:col-span-1">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="in_progress">
                                <button type="submit"
                                        class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-amber-500 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-amber-600 active:bg-amber-700">
                                    Resume Work
                                </button>
                            </form>
                        @endif

                        @if($job->isActive())
                            <button type="button" @click="$dispatch('open-cancel-modal')"
                                    class="sm:ml-auto w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-gray-400 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-gray-500 active:bg-gray-600">
                                Cancel Job
                            </button>
                        @endif
                    </div>
                </div>

                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm border-t border-gray-100 dark:border-gray-700">
                    @if($job->vehicle)
                        <div>
                            <div class="text-gray-500 dark:text-gray-400">Vehicle</div>
                            <div class="text-gray-900 dark:text-gray-100">
                                {{ $job->vehicle->brand }} {{ $job->vehicle->model }}
                                {{ $job->vehicle->registration_number ? '(' . $job->vehicle->registration_number . ')' : '' }}
                            </div>
                        </div>
                    @endif
                    @if($job->acUnit)
                        <div>
                            <div class="text-gray-500 dark:text-gray-400">AC Unit</div>
                            <div class="text-gray-900 dark:text-gray-100">
                                {{ $job->acUnit->brand }} - {{ $job->acUnit->btu }} BTU ({{ $job->acUnit->gas_type }})
                                @if($job->acUnit->location_description)
                                    • {{ $job->acUnit->location_description }}
                                @endif
                            </div>
                        </div>
                    @endif
                    @if($job->address)
                        <div class="sm:col-span-2">
                            <div class="text-gray-500 dark:text-gray-400">Address / Location</div>
                            <div class="text-gray-900 dark:text-gray-100">{{ $job->address }}</div>
                        </div>
                    @endif
                    @if($job->pickup_location)
                        <div class="sm:col-span-2">
                            <div class="text-gray-500 dark:text-gray-400">Pickup Location</div>
                            <div class="text-gray-900 dark:text-gray-100">{{ $job->pickup_location }}</div>
                        </div>
                    @endif
                </div>

                @if($job->problem_description)
                    <div class="text-sm">
                        <div class="text-gray-500 dark:text-gray-400 mb-1">Problem / Notes</div>
                        <div class="text-gray-900 dark:text-gray-100 whitespace-pre-line">
                            {{ $job->problem_description }}
                        </div>
                    </div>
                @endif

                <div class="mt-4">
                    <form method="POST" action="{{ route('jobs.update-customer-notes', $job) }}" class="space-y-2">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Customer notes (shown on invoice/quotation)</label>
                            <textarea name="customer_notes" rows="3"
                                      class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                                      placeholder="Add notes the customer should see...">{{ old('customer_notes', $job->customer_notes) }}</textarea>
                        </div>
                        <button type="submit"
                                class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-indigo-600 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-indigo-700 active:bg-indigo-800">
                            Save Customer Notes
                        </button>
                    </form>
                </div>

                <div class="mt-4">
                    <form method="POST" action="{{ route('jobs.update-search-note', $job) }}" class="space-y-2">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Internal search note / address reference</label>
                            <textarea name="search_note" rows="3"
                                      class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                                      placeholder="Add a searchable internal note for backlog invoices, landmarks, address clues, or reference details...">{{ old('search_note', $job->search_note) }}</textarea>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Internal only. This will not print on the quotation or invoice.</p>
                        </div>
                        <button type="submit"
                                class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-3 sm:py-2 bg-slate-700 border border-transparent rounded-xl sm:rounded-lg font-semibold text-sm text-white hover:bg-slate-800">
                            Save Search Note
                        </button>
                    </form>
                </div>
            </div>

            {{-- Charges: labour (read-only), travel, discount --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 sm:p-6">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">
                    Charges
                </h3>
                @if($errors->hasAny(['travel_charges', 'discount_type', 'discount_value', 'discount_reason']))
                    <div class="mb-3 px-3 py-2 rounded-md bg-red-50 text-red-700 text-sm">
                        @foreach(['travel_charges', 'discount_type', 'discount_value', 'discount_reason'] as $field)
                            @error($field)<div>{{ $message }}</div>@enderror
                        @endforeach
                    </div>
                @endif
                @php
                    $jobDiscountType = old('discount_type', $job->discount_type ?: 'amount') === 'percent' ? 'percent' : 'amount';
                    $jobDiscountValue = old('discount_value', $job->discount_type ? (float) $job->discount_value : (float) $job->discount);
                    $jobDiscountValue = is_numeric($jobDiscountValue) ? rtrim(rtrim(number_format((float) $jobDiscountValue, 2, '.', ''), '0'), '.') : '';
                @endphp
                <form method="POST" action="{{ route('jobs.update', $job) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end"
                      x-data="{ type: '{{ $jobDiscountType }}' }">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="discount_type" :value="type">

                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Labour (from services)
                        </label>
                        <input type="text"
                               value="{{ number_format($job->labour_total, 2) }} MVR"
                               class="block w-full rounded-md border-gray-300 text-sm bg-gray-100 dark:bg-gray-700
                                      text-gray-700 dark:text-gray-200"
                               disabled>
                    </div>

                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Travel (MVR)
                        </label>
                        <input type="number" step="0.01" name="travel_charges"
                               value="{{ old('travel_charges', $job->travel_charges) }}"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Discount
                        </label>
                        <div class="flex">
                            <input type="number" step="0.01" min="0" :max="type === 'percent' ? 100 : null" name="discount_value"
                                   value="{{ $jobDiscountValue }}"
                                   class="block w-full rounded-l-md border-gray-300 text-sm
                                          focus:border-indigo-500 focus:ring-indigo-500">
                            <button type="button" @click="type = 'percent'"
                                    :class="type === 'percent' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 border-gray-300'"
                                    class="px-3 text-sm font-semibold border-y border-l">%</button>
                            <button type="button" @click="type = 'amount'"
                                    :class="type === 'amount' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 border-gray-300'"
                                    class="px-3 text-sm font-semibold border rounded-r-md">MVR</button>
                        </div>
                    </div>

                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Discount reason
                        </label>
                        <input type="text" name="discount_reason" maxlength="255"
                               value="{{ old('discount_reason', $job->discount_reason) }}"
                               placeholder="e.g. regular customer"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    <div class="sm:col-span-12 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            GST is worked out on the price after discount. Set the discount to 0 to remove it.
                            @if($job->discount > 0)
                                Current discount: <strong>{{ number_format($job->discount, 2) }} MVR</strong>.
                            @endif
                        </p>
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md
                                       font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700
                                       focus:outline-none">
                            Update
                        </button>
                    </div>
                </form>
            </div>

            {{-- Services (labour items) --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 sm:p-6 space-y-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                    Services (Labour)
                </h3>

                {{-- Existing service lines --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-900">
                        <tr>
                            <th class="px-2 py-1 text-left font-medium text-gray-500 dark:text-gray-400">Service</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Qty</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Unit Price</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Subtotal</th>
                            <th class="px-2 py-1"></th>
                        </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($job->items->where('is_service', true) as $item)
                            <tr>
                                <td class="px-2 py-1">
                                    <div>{{ $item->item_name ?? $item->inventoryItem?->name ?? 'Service #' . $item->inventory_item_id }}</div>
                                    @if($item->item_description)
                                        <div class="text-gray-500 dark:text-gray-400">{{ $item->item_description }}</div>
                                    @endif
                                </td>
                                <td class="px-2 py-1 text-right">{{ $item->quantity }}</td>
                                <td class="px-2 py-1 text-right">{{ number_format($item->unit_price, 2) }}</td>
                                <td class="px-2 py-1 text-right">{{ number_format($item->subtotal, 2) }}</td>
                                <td class="px-2 py-1 text-right">
                                    @if(Auth::user()->canDelete())
                                        <form method="POST" action="{{ route('jobs.items.destroy', [$job, $item]) }}"
                                              onsubmit="return confirm('Remove this service?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="text-xs text-red-600 dark:text-red-400 hover:underline">
                                                Remove
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-gray-400 dark:text-gray-600">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-2 py-2 text-center text-gray-500 dark:text-gray-400">
                                    No services added yet.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Add service --}}
                <form method="POST" action="{{ route('jobs.items.store', $job) }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    @csrf
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Service
                        </label>
                        <select id="service-select" name="inventory_item_id"
                                class="block w-full rounded-md border-gray-300 text-sm
                                       focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Select service</option>
                            @foreach($inventoryItems->where('is_service', true) as $inv)
                                <option value="{{ $inv->id }}">
                                    {{ $inv->name }} • {{ number_format($inv->sell_price, 2) }} MVR
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Quantity
                        </label>
                        <input type="number" name="quantity" min="1" value="1"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Unit Price (optional)
                        </label>
                        <input type="number" step="0.01" name="unit_price"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="Default = service price">
                    </div>

                    <div class="md:col-span-4 flex justify-end">
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md
                                       font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700
                                       focus:outline-none">
                            Add Service
                        </button>
                    </div>
                </form>
            </div>

            {{-- Parts & Materials (non-service items) --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 sm:p-6 space-y-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                    Parts & Materials
                </h3>

                {{-- Existing parts --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-900">
                        <tr>
                            <th class="px-2 py-1 text-left font-medium text-gray-500 dark:text-gray-400">Item</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Qty</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Unit Price</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Subtotal</th>
                            <th class="px-2 py-1"></th>
                        </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($job->items->where('is_service', false) as $item)
                            <tr>
                                <td class="px-2 py-1">
                                    <div>{{ $item->item_name ?? $item->inventoryItem?->name ?? 'Item #' . $item->inventory_item_id }}</div>
                                    @if($item->item_description)
                                        <div class="text-gray-500 dark:text-gray-400">{{ $item->item_description }}</div>
                                    @endif
                                </td>
                                <td class="px-2 py-1 text-right">{{ $item->quantity }}</td>
                                <td class="px-2 py-1 text-right">{{ number_format($item->unit_price, 2) }}</td>
                                <td class="px-2 py-1 text-right">{{ number_format($item->subtotal, 2) }}</td>
                                <td class="px-2 py-1 text-right">
                                    @if(Auth::user()->canDelete())
                                        <form method="POST" action="{{ route('jobs.items.destroy', [$job, $item]) }}"
                                              onsubmit="return confirm('Remove this item?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="text-xs text-red-600 dark:text-red-400 hover:underline">
                                                Remove
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-gray-400 dark:text-gray-600">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-2 py-2 text-center text-gray-500 dark:text-gray-400">
                                    No parts added yet.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Add part --}}
                <form method="POST" action="{{ route('jobs.items.store', $job) }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    @csrf

                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Inventory Item
                        </label>
                        <select id="parts-select" name="inventory_item_id"
                                class="block w-full rounded-md border-gray-300 text-sm
                                       focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Select item</option>
                            @foreach($inventoryItems->where('is_service', false) as $inv)
                                <option value="{{ $inv->id }}">
                                    {{ $inv->name }} ({{ $inv->category }}) • Stock: {{ $inv->quantity }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Quantity
                        </label>
                        <input type="number" name="quantity" min="1" value="1"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Unit Price (optional)
                        </label>
                        <input type="number" step="0.01" name="unit_price"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="Default = item price">
                    </div>

                    <div class="md:col-span-4 flex justify-end">
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md
                                       font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700
                                       focus:outline-none">
                            Add Item
                        </button>
                    </div>
                </form>
            </div>

            {{-- Payments --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 sm:p-6 space-y-4">
                <div class="flex justify-between items-center">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                        Payments
                    </h3>
                    <span class="text-xs px-2 py-1 rounded
                        @if($job->payment_status === 'paid')
                            bg-green-100 text-green-800
                        @elseif($job->payment_status === 'partial')
                            bg-yellow-100 text-yellow-800
                        @else
                            bg-red-100 text-red-800
                        @endif">
                        {{ strtoupper($job->payment_status) }}
                    </span>
                </div>

                {{-- Payment summary --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                    <div>
                        <div class="text-gray-500 dark:text-gray-400">Total Amount</div>
                        <div class="font-semibold text-gray-900 dark:text-gray-100">
                            {{ number_format($job->total_amount, 2) }} MVR
                        </div>
                    </div>
                    <div>
                        <div class="text-gray-500 dark:text-gray-400">Paid</div>
                        <div class="font-semibold text-gray-900 dark:text-gray-100">
                            {{ number_format($job->paid_amount, 2) }} MVR
                        </div>
                    </div>
                    <div>
                        <div class="text-gray-500 dark:text-gray-400">Balance</div>
                        <div class="font-semibold text-gray-900 dark:text-gray-100">
                            {{ number_format($job->balance_amount, 2) }} MVR
                        </div>
                    </div>
                </div>

                {{-- Existing payments list --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-900">
                        <tr>
                            <th class="px-2 py-1 text-left font-medium text-gray-500 dark:text-gray-400">Date</th>
                            <th class="px-2 py-1 text-left font-medium text-gray-500 dark:text-gray-400">Method</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-500 dark:text-gray-400">Amount</th>
                            <th class="px-2 py-1 text-left font-medium text-gray-500 dark:text-gray-400">Reference</th>
                            <th class="px-2 py-1"></th>
                        </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($job->payments as $payment)
                            <tr>
                                <td class="px-2 py-1">
                                    {{ $payment->created_at?->format('Y-m-d H:i') }}
                                </td>
                                <td class="px-2 py-1">
                                    {{ ucfirst($payment->method) }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    {{ number_format($payment->amount, 2) }} MVR
                                </td>
                                <td class="px-2 py-1">
                                    {{ $payment->reference }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    @if(Auth::user()->canDelete())
                                        <form method="POST" action="{{ route('jobs.payments.destroy', [$job, $payment]) }}"
                                              onsubmit="return confirm('Remove this payment?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="text-xs text-red-600 dark:text-red-400 hover:underline">
                                                Remove
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-gray-400 dark:text-gray-600">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-2 py-2 text-center text-gray-500 dark:text-gray-400">
                                    No payments recorded yet.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Add payment --}}
                <form method="POST" action="{{ route('jobs.payments.store', $job) }}"
                      class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    @csrf

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Amount (MVR)
                        </label>
                        <input type="number" step="0.01" name="amount"
                               value="{{ old('amount', $job->balance_amount) }}"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Method
                        </label>
                        <select name="method"
                                class="block w-full rounded-md border-gray-300 text-sm
                                       focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="transfer">Bank Transfer</option>
                            <option value="credit">Customer Credit</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Reference (optional)
                        </label>
                        <input type="text" name="reference"
                               value="{{ old('reference') }}"
                               class="block w-full rounded-md border-gray-300 text-sm
                                      focus:border-indigo-500 focus:ring-indigo-500"
                               placeholder="Slip no / txn id">
                    </div>

                    <div class="flex justify-end md:justify-start">
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md
                                       font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700
                                       focus:outline-none">
                            Add Payment
                        </button>
                    </div>
                </form>
            </div>

            {{-- Notes Timeline - Mobile optimized --}}
            @if($job->notes->count() || $job->isActive())
            <div class="bg-white dark:bg-gray-800 shadow-sm rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">
                        Activity
                    </h3>
                </div>

                <div class="p-4 space-y-4">
                    {{-- Add note form - larger on mobile --}}
                    @if($job->isActive())
                    <form method="POST" action="{{ route('jobs.add-note', $job) }}" class="flex gap-2">
                        @csrf
                        <input type="text" name="content"
                               class="flex-1 rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm text-base py-3 px-4"
                               placeholder="Add a note..." required>
                        <button type="submit"
                                class="px-4 py-3 bg-indigo-600 text-white rounded-xl text-sm font-semibold hover:bg-indigo-700 active:bg-indigo-800">
                            Add
                        </button>
                    </form>
                    @endif

                    {{-- Notes list --}}
                    <div class="space-y-4">
                        @forelse($job->notes as $note)
                            <div class="flex gap-3">
                                <div class="flex-shrink-0 w-9 h-9 rounded-full flex items-center justify-center
                                    {{ $note->type === 'status_change' ? 'bg-blue-100 text-blue-600 dark:bg-blue-900/50 dark:text-blue-400' : '' }}
                                    {{ $note->type === 'assignment' ? 'bg-green-100 text-green-600 dark:bg-green-900/50 dark:text-green-400' : '' }}
                                    {{ $note->type === 'system' ? 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400' : '' }}
                                    {{ $note->type === 'note' ? 'bg-indigo-100 text-indigo-600 dark:bg-indigo-900/50 dark:text-indigo-400' : '' }}">
                                    @if($note->type === 'status_change')
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                        </svg>
                                    @elseif($note->type === 'assignment')
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                                        </svg>
                                    @else
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                                        </svg>
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-sm text-gray-900 dark:text-gray-100">{{ $note->content }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                        {{ $note->user?->name ?? 'System' }} &middot; {{ $note->created_at->diffForHumans() }}
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-sm text-gray-500 dark:text-gray-400 text-center py-6">
                                No activity yet.
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
            @endif

            {{-- Totals summary - Mobile optimized with sticky footer feel --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm rounded-xl overflow-hidden mb-4 sm:mb-0">
                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">Summary</h3>
                </div>

                <div class="p-4 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Labour</span>
                        <span class="text-gray-900 dark:text-gray-100 font-medium">
                            {{ number_format($job->labour_total, 2) }} MVR
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Travel</span>
                        <span class="text-gray-900 dark:text-gray-100 font-medium">
                            {{ number_format($job->travel_charges, 2) }} MVR
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Parts</span>
                        <span class="text-gray-900 dark:text-gray-100 font-medium">
                            {{ number_format($job->parts_total, 2) }} MVR
                        </span>
                    </div>
                    @if($job->discount > 0)
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">{{ \App\Support\Discount::label($job->discount_type, $job->discount_value) }}@if($job->discount_reason) · {{ $job->discount_reason }}@endif</span>
                        <span class="text-red-600 dark:text-red-400 font-medium">
                            -{{ number_format($job->discount, 2) }} MVR
                        </span>
                    </div>
                    @endif
                    <div class="mt-3 pt-3 border-t border-gray-200 dark:border-gray-700 flex justify-between">
                        <span class="text-base font-bold text-gray-900 dark:text-gray-100">Total</span>
                        <span class="text-base font-bold text-gray-900 dark:text-gray-100">
                            {{ number_format($job->total_amount, 2) }} MVR
                        </span>
                    </div>

                    {{-- Payment status indicator --}}
                    <div class="flex justify-between items-center pt-2">
                        <span class="text-gray-500 dark:text-gray-400">Balance</span>
                        <span class="text-base font-bold {{ $job->balance_amount > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">
                            {{ number_format($job->balance_amount, 2) }} MVR
                        </span>
                    </div>
                </div>

                <div class="px-4 pb-3">
                    <form method="POST" action="{{ route('jobs.update-due-date', $job) }}" class="flex flex-col sm:flex-row gap-2 items-end">
                        @csrf
                        @method('PATCH')
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Invoice due date</label>
                            <input type="date"
                                   name="due_date"
                                   value="{{ $job->due_date ? $job->due_date->format('Y-m-d') : '' }}"
                                   class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:border-indigo-500 focus:ring-indigo-500" />
                            <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">Leave blank for “Due upon receipt”.</div>
                        </div>
                        <div class="flex gap-2 w-full sm:w-auto">
                            <button type="submit"
                                    class="flex-1 sm:flex-none inline-flex items-center justify-center px-4 py-3 bg-indigo-600 rounded-xl font-semibold text-sm text-white hover:bg-indigo-700 active:bg-indigo-800">
                                Save
                            </button>
                            <button type="submit"
                                    name="due_date"
                                    value=""
                                    class="flex-1 sm:flex-none inline-flex items-center justify-center px-4 py-3 bg-gray-100 dark:bg-gray-700 rounded-xl font-semibold text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-200 active:bg-gray-300">
                                Due upon receipt
                            </button>
                        </div>
                    </form>
                </div>
                

                {{-- Action buttons --}}
                <div class="px-4 pb-4 pt-2 flex flex-col sm:flex-row gap-2">
                    @if(in_array($job->status, ['new', 'scheduled']))
                        <a href="{{ route('jobs.quotation', $job) }}" target="_blank"
                           class="flex-1 inline-flex items-center justify-center px-4 py-3 bg-amber-500 rounded-xl font-semibold text-sm text-white hover:bg-amber-600 active:bg-amber-700">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            View Quotation
                        </a>
                    @else
                        @php
                            $reminderSmsPreview = app(\App\Services\InvoiceReminderSmsService::class)->previewMessage($job);
                        @endphp
                        <a href="{{ route('jobs.invoice', $job) }}" target="_blank"
                           class="flex-1 inline-flex items-center justify-center px-4 py-3 bg-gray-800 dark:bg-gray-700 rounded-xl font-semibold text-sm text-white hover:bg-gray-900 active:bg-gray-950">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            View Invoice
                        </a>
                        @if($job->balance_amount > 0)
                            <div class="w-full sm:basis-full rounded-xl border border-blue-200 dark:border-blue-900/50 bg-blue-50/70 dark:bg-blue-900/10 p-3">
                                <div class="flex items-center justify-between gap-3 mb-2">
                                    <div class="text-sm font-semibold text-blue-900 dark:text-blue-100">SMS Reminder Preview</div>
                                    <button type="button"
                                            onclick="navigator.clipboard.writeText(@js($reminderSmsPreview))"
                                            class="inline-flex items-center justify-center px-3 py-1.5 bg-white dark:bg-gray-800 border border-blue-200 dark:border-blue-800 rounded-lg text-xs font-semibold text-blue-700 dark:text-blue-200 hover:bg-blue-100 dark:hover:bg-blue-900/30">
                                        Copy SMS
                                    </button>
                                </div>
                                <div class="text-xs text-blue-800 dark:text-blue-200 whitespace-pre-line leading-6">{{ $reminderSmsPreview }}</div>
                            </div>
                            <form method="POST" action="{{ route('jobs.send-invoice-reminder', $job) }}" class="flex-1 sm:flex-none"
                                  onsubmit="return confirm('Send invoice due reminder SMS to this customer now?')">
                                @csrf
                                <button type="submit"
                                        class="w-full inline-flex items-center justify-center px-4 py-3 bg-blue-600 rounded-xl font-semibold text-sm text-white hover:bg-blue-700 active:bg-blue-800">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M21 16a2 2 0 01-2 2H7l-4 4V6a2 2 0 012-2h14a2 2 0 012 2v10z"></path>
                                    </svg>
                                    Send SMS Reminder
                                </button>
                            </form>
                            <form method="POST" action="{{ route('jobs.send-invoice-reminder-email', $job) }}" class="flex-1 sm:flex-none"
                                  onsubmit="return confirm('Send invoice due reminder email to this customer now?')">
                                @csrf
                                <button type="submit"
                                        class="w-full inline-flex items-center justify-center px-4 py-3 bg-sky-600 rounded-xl font-semibold text-sm text-white hover:bg-sky-700 active:bg-sky-800">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8m-18 8h18a2 2 0 002-2V8a2 2 0 00-2-2H3a2 2 0 00-2 2v6a2 2 0 002 2z"></path>
                                    </svg>
                                    Send Email Reminder
                                </button>
                            </form>
                        @endif
                    @endif
                    <a href="{{ route('jobs.index') }}"
                       class="flex-1 sm:flex-none inline-flex items-center justify-center px-4 py-3 bg-gray-100 dark:bg-gray-700 rounded-xl font-semibold text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-200 active:bg-gray-300">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back to Jobs
                    </a>
                </div>
            </div>

        </div>
    </div>

    {{-- Include Select2 for searchable dropdowns --}}
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        /* Dark mode styles for Select2 */
        .select2-container--default .select2-selection--single {
            background-color: white;
            border: 1px solid #d1d5db;
            border-radius: 0.375rem;
            height: 38px;
            padding: 4px 8px;
        }
        .dark .select2-container--default .select2-selection--single {
            background-color: #374151;
            border-color: #4b5563;
            color: #f3f4f6;
        }
        .dark .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #f3f4f6;
        }
        .dark .select2-dropdown {
            background-color: #374151;
            border-color: #4b5563;
        }
        .dark .select2-container--default .select2-results__option {
            color: #f3f4f6;
        }
        .dark .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #4f46e5;
        }
        .dark .select2-container--default .select2-search--dropdown .select2-search__field {
            background-color: #1f2937;
            border-color: #4b5563;
            color: #f3f4f6;
        }
        .select2-container {
            width: 100% !important;
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(document).ready(function() {
            // Initialize Select2 on service dropdown
            $('#service-select').select2({
                placeholder: 'Search or select service...',
                allowClear: true,
                width: '100%'
            });

            // Initialize Select2 on parts dropdown
            $('#parts-select').select2({
                placeholder: 'Search or select item...',
                allowClear: true,
                width: '100%'
            });

            // When user clicks on service section, auto-open the dropdown
            $('#service-select').on('select2:open', function() {
                setTimeout(function() {
                    document.querySelector('.select2-search__field').focus();
                }, 100);
            });

            // When user clicks on parts section, auto-open the dropdown
            $('#parts-select').on('select2:open', function() {
                setTimeout(function() {
                    document.querySelector('.select2-search__field').focus();
                }, 100);
            });
        });
    </script>

    {{-- Cancellation Modal --}}
    @if($job->isActive())
    <div x-data="{ open: false, reason: '', notes: '' }"
         x-show="open"
         x-cloak
         @open-cancel-modal.window="open = true; reason = ''; notes = ''"
         @keydown.escape.window="open = false"
         class="fixed inset-0 z-50 overflow-y-auto">
        {{-- Backdrop --}}
        <div class="fixed inset-0 bg-black/50 transition-opacity" @click="open = false"></div>

        {{-- Modal --}}
        <div class="flex min-h-full items-end sm:items-center justify-center p-4">
            <div class="relative w-full max-w-md bg-white dark:bg-gray-800 rounded-t-2xl sm:rounded-2xl shadow-xl transform transition-all"
                 x-show="open"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 @click.stop>

                {{-- Header --}}
                <div class="px-4 py-4 border-b border-gray-200 dark:border-gray-700">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                            Cancel Job
                        </h3>
                        <button @click="open = false" type="button"
                                class="p-1 text-gray-400 hover:text-gray-500 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Select a reason for cancelling this job
                    </p>
                </div>

                {{-- Form --}}
                <form method="POST" action="{{ route('jobs.cancel', $job) }}">
                    @csrf
                    <div class="px-4 py-4 space-y-4">
                        {{-- Reason selection --}}
                        <div class="space-y-2">
                            @foreach(\App\Models\Job::getCancellationReasons() as $key => $label)
                                <label class="flex items-center p-3 rounded-xl border-2 cursor-pointer transition-all"
                                       :class="reason === '{{ $key }}'
                                           ? 'border-red-500 bg-red-50 dark:bg-red-900/20'
                                           : 'border-gray-200 dark:border-gray-600 hover:border-gray-300'">
                                    <input type="radio" name="cancellation_reason" value="{{ $key }}"
                                           x-model="reason"
                                           class="sr-only">
                                    <span class="flex-1 text-sm font-medium text-gray-900 dark:text-gray-100">
                                        {{ $label }}
                                    </span>
                                    <svg x-show="reason === '{{ $key }}'" class="w-5 h-5 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                    </svg>
                                </label>
                            @endforeach
                        </div>

                        {{-- Additional notes --}}
                        <div x-show="reason" x-collapse>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Additional notes (optional)
                            </label>
                            <textarea name="cancellation_notes" x-model="notes" rows="2"
                                      class="block w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 text-sm focus:border-red-500 focus:ring-red-500"
                                      placeholder="Any additional details..."></textarea>
                        </div>

                        {{-- Job Desk: no customer goes without an explanation --}}
                        @php $owesCall = $job->owesCustomerCall(); @endphp
                        <div x-show="reason" x-collapse
                             x-data="{ byUs: @js(\App\Models\Job::cancellationReasonsByUs()), owes: @js($owesCall) }"
                             class="p-3 rounded-xl border-2"
                             :class="(owes || byUs.includes(reason)) && reason !== 'customer_unreachable' ? 'border-red-400 bg-red-50 dark:bg-red-900/20' : 'border-gray-200 dark:border-gray-600'">
                            <label class="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-gray-100">
                                <input type="checkbox" name="customer_informed" value="1" class="rounded">
                                Customer has been told
                            </label>
                            <p class="text-xs text-gray-600 dark:text-gray-400 mt-1" x-show="(owes || byUs.includes(reason)) && reason !== 'customer_unreachable'">
                                Required: no customer goes without an explanation.
                            </p>
                            <select name="contact_method" class="mt-2 block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 text-sm">
                                <option value="call">Phone call</option>
                                <option value="whatsapp">WhatsApp</option>
                                <option value="visit">In person</option>
                            </select>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div class="px-4 py-4 border-t border-gray-200 dark:border-gray-700 flex gap-2">
                        <button type="button" @click="open = false"
                                class="flex-1 px-4 py-3 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 font-medium rounded-xl hover:bg-gray-200">
                            Keep Job
                        </button>
                        <button type="submit"
                                :disabled="!reason"
                                :class="reason ? 'bg-red-600 hover:bg-red-700' : 'bg-gray-300 dark:bg-gray-600 cursor-not-allowed'"
                                class="flex-1 px-4 py-3 text-white font-medium rounded-xl transition-colors">
                            Cancel Job
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</x-app-layout>
