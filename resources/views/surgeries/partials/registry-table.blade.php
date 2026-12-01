<div class="sg-table-container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 px-3 py-2.5 bg-light border-bottom">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-list-ul text-primary"></i>
            <span class="fw-bold text-dark" id="registrySummaryLabel">{{ $summaryLabel }}</span>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1 fw-bold">
            {{ __('النتائج:') }} {{ $surgeries->total() }}
        </span>
    </div>

    <div class="table-responsive">
        <table class="sg-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 11%;">{{ __('الحالة') }}</th>
                    <th>{{ __('المريض') }}</th>
                    <th>{{ __('العملية والموعد') }}</th>
                    <th>{{ __('الطبيب الجراح') }}</th>
                    <th>{{ __('الغرفة') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('الإجراءات') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($surgeries as $surgery)
                @php
                    $patientName = optional(optional($surgery->patient)->user)->name ?? __('غير محدد');
                    $phone = optional(optional($surgery->patient)->user)->phone;
                    $room = $surgery->room;
                    $rtype = $room ? $room->room_type : null;
                    $otStation = $surgery->operationTheaterStation;
                    $isDischarged = ! is_null($surgery->discharged_at) && $surgery->status !== 'cancelled';
                    $isCancelled = $surgery->status === 'cancelled';
                    $isOtCompleted = ! $isDischarged && ! $isCancelled && (($surgery->status === 'completed') || ($otStation && $otStation->status === 'completed'));
                    $isOtInProgress = ! $isDischarged && ! $isCancelled && ! $isOtCompleted && (($surgery->status === 'in_progress') || ($otStation && $otStation->status === 'in_progress'));

                    if ($isCancelled) {
                        $rowStyle = 'background-color: rgba(239, 68, 68, 0.04); border-right: 4px solid #ef4444;';
                        $patientIcon = 'fas fa-user-times text-danger';
                        $patientColor = 'text-danger';
                        $badgeHtml = '<span class="badge py-0.5 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; font-size: 0.72rem;"><i class="fas fa-ban me-1 text-danger" style="font-size: 0.65rem;"></i>' . __('ملغاة') . '</span>';
                    } elseif ($isDischarged) {
                        $rowStyle = 'background-color: rgba(100, 116, 139, 0.04); border-right: 4px solid #64748b;';
                        $patientIcon = 'fas fa-door-open text-secondary';
                        $patientColor = 'text-secondary';
                        $badgeHtml = '<span class="badge py-0.5 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 0.72rem;"><i class="fas fa-door-open me-1 text-secondary" style="font-size: 0.65rem;"></i>' . __('مخرّج') . '</span>';
                    } elseif ($isOtCompleted) {
                        $rowStyle = 'background-color: rgba(16, 185, 129, 0.05); border-right: 4px solid #10b981;';
                        $patientIcon = 'fas fa-check-circle text-success';
                        $patientColor = 'text-success';
                        $badgeHtml = '<span class="badge py-0.5 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; font-size: 0.72rem;" title="Post-Op (خرج من الصالة)"><i class="fas fa-check-double me-1 text-success" style="font-size: 0.65rem;"></i>Post-Op</span>';
                    } elseif ($isOtInProgress) {
                        $rowStyle = 'background-color: rgba(2, 132, 199, 0.05); border-right: 4px solid #0284c7;';
                        $patientIcon = 'fas fa-procedures text-primary';
                        $patientColor = 'text-primary';
                        $badgeHtml = '<span class="badge py-0.5 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-size: 0.72rem;" title="Intra-Op (داخل الصالة)"><span class="sg-pulse-dot me-1" style="width: 5px; height: 5px;"></span>Intra-Op</span>';
                    } else {
                        $rowStyle = 'background-color: rgba(245, 158, 11, 0.05); border-right: 4px solid #f59e0b;';
                        $patientIcon = 'fas fa-user-clock text-warning';
                        $patientColor = 'text-dark';
                        $badgeHtml = '<span class="badge py-0.5 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.72rem;" title="Pre-Op (بالانتظار)"><i class="fas fa-clock me-1 text-warning" style="font-size: 0.65rem;"></i>Pre-Op</span>';
                    }

                    $additionalOpsCount = (int) ($surgery->additional_operations_count ?? 0);
                @endphp
                <tr style="{{ $rowStyle }}">
                    <td class="text-center">
                        {!! $badgeHtml !!}
                        <div class="text-muted mt-1" style="font-size: 0.68rem;">#{{ $surgery->id }}</div>
                    </td>
                    <td>
                        <a href="{{ route('surgeries.show', $surgery) }}" class="patient-title-btn" title="{{ __('عرض وتعديل تفاصيل العملية') }}">
                            <i class="{{ $patientIcon }} fs-5"></i>
                            <span class="{{ $patientColor }}">{{ $patientName }}</span>
                        </a>
                        <div class="d-flex align-items-center gap-1 mt-1 flex-wrap">
                            @if($surgery->patient && $surgery->patient->age)
                                <span class="badge bg-white text-muted border px-1.5 py-0.5" style="font-size: 0.72rem;">{{ $surgery->patient->age }} {{ __('سنة') }}</span>
                            @endif
                            @if($surgery->patient && $surgery->patient->gender)
                                <span class="badge bg-light text-secondary border px-1.5 py-0.5" style="font-size: 0.72rem;">
                                    {{ in_array($surgery->patient->gender, ['male', 'ذكر']) ? __('ذكر') : __('أنثى') }}
                                </span>
                            @endif
                            @if($phone)
                                <span class="small text-muted ms-1" style="font-size:0.75rem;">
                                    <i class="fas fa-phone-alt me-1"></i>{{ $phone }}
                                </span>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="d-inline-flex align-items-center gap-1.5 flex-wrap">
                            <span class="fw-bold text-dark text-truncate" style="max-width: 190px;" title="{{ $surgery->surgery_type }}">
                                {{ $surgery->surgery_type }}
                            </span>
                            @if($additionalOpsCount > 0)
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle py-0 px-1.5 rounded-pill" style="font-size: 0.65rem;">
                                    +{{ $additionalOpsCount }} {{ __('إضافية') }}
                                </span>
                            @endif
                            @if($surgery->insurance_type && $surgery->insurance_type !== 'none')
                                <span class="badge bg-success-subtle text-success border py-0 px-1.5 rounded-pill text-nowrap" style="font-size: 0.65rem;">
                                    {{ $surgery->insurance_type === 'hi' ? __('ضمان صحي') : __('ضمان الداخلية') }}
                                </span>
                            @else
                                <span class="badge bg-light text-secondary border py-0 px-1.5 rounded-pill text-nowrap" style="font-size: 0.65rem;">{{ __('كاش') }}</span>
                            @endif
                        </div>
                        <div class="text-muted mt-1 d-flex align-items-center gap-2 flex-wrap" style="font-size: 0.74rem;">
                            @if($surgery->scheduled_date)
                                <span><i class="far fa-calendar-alt text-primary me-1"></i>{{ $surgery->scheduled_date->format('Y-m-d') }}</span>
                            @endif
                            @if($surgery->scheduled_time)
                                <span><i class="far fa-clock text-secondary me-1"></i>{{ \Carbon\Carbon::parse($surgery->scheduled_time)->format('H:i') }}</span>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1">
                            <i class="fas fa-user-md text-success"></i>
                            <span class="fw-semibold">
                                @if($surgery->doctor && $surgery->doctor->user)
                                    {{ __('د.') }} {{ $surgery->doctor->user->name }}
                                @elseif($surgery->surgeon_name)
                                    {{ $surgery->surgeon_name }} <span class="badge bg-light text-secondary border">{{ __('خارجي') }}</span>
                                @else
                                    <span class="text-muted">{{ __('غير محدد') }}</span>
                                @endif
                            </span>
                        </div>
                    </td>
                    <td>
                        @if($isDischarged)
                            <span class="badge bg-light text-secondary border px-2 py-1">
                                <i class="fas fa-door-open me-1"></i>{{ __('أخليت') }} ({{ $surgery->discharged_at?->format('Y-m-d') }})
                            </span>
                        @elseif($isCancelled)
                            <span class="text-muted small">—</span>
                        @elseif($room)
                            <div class="d-flex flex-column gap-1 align-items-start">
                                <span class="room-badge-pill {{ $rtype === 'vvip' ? 'room-badge-vvip' : ($rtype === 'vip' ? 'room-badge-vip' : 'room-badge-regular') }}">
                                    @if($rtype === 'vvip')
                                        <i class="fas fa-gem text-warning"></i> VVIP {{ $room->room_number }}
                                    @elseif($rtype === 'vip')
                                        <i class="fas fa-crown text-warning"></i> VIP {{ $room->room_number }}
                                    @else
                                        <i class="fas fa-bed text-primary"></i> {{ $room->room_number }}
                                    @endif
                                </span>
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-1.5 py-0" style="font-size: 0.68rem; font-weight: 600;">
                                    <i class="fas fa-user-check me-1 text-success"></i>{{ __('إشغال حالي') }}
                                </span>
                            </div>
                        @else
                            <div class="d-flex flex-column gap-1 align-items-start">
                                <span class="badge bg-warning-subtle text-dark border border-warning"><i class="fas fa-hourglass-half me-1 text-warning"></i>{{ __('وضع انتظار الغرفة') }}</span>
                                @if(auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('assign surgery room'))
                                    <a href="{{ route('inquiry.occupancy', ['tab' => 'waiting_room']) }}" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0" style="font-size: 0.68rem;" title="{{ __('تخصيص غرفة من وضع الانتظار') }}">
                                        <i class="fas fa-bed"></i> {{ __('تخصيص') }}
                                    </a>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td class="text-center">
                        <div class="d-flex flex-column align-items-center gap-1">
                            <div class="d-inline-flex gap-1 align-items-center">
                                @if(! $isDischarged && ! $isCancelled)
                                    @can('edit surgeries')
                                        <a href="{{ route('surgeries.edit', $surgery) }}" class="btn btn-sm btn-outline-warning text-dark px-2 py-1 rounded-2 shadow-xs" title="{{ __('تعديل الحجز') }}">
                                            <i class="fas fa-edit text-warning"></i>
                                        </a>
                                    @endcan

                                    @if(! $isOtCompleted)
                                        @canany(['delete surgeries', 'cancel surgeries'])
                                            <button type="button" class="btn btn-sm btn-outline-danger px-2 py-1 rounded-2 shadow-xs" title="{{ __('إلغاء العملية') }}" onclick="confirmCancelSurgery(event, '{{ route('surgeries.cancel', $surgery) }}', '{{ addslashes($patientName) }}')">
                                                <i class="fas fa-ban"></i>
                                            </button>
                                        @endcanany
                                    @endif
                                @elseif($isDischarged)
                                    @can('edit surgeries')
                                        <form action="{{ route('surgeries.undo-discharge', $surgery) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('تأكيد التراجع عن تخريج المريض (:name) وإعادته إلى قائمة العمليات النشطة؟', ['name' => $patientName]) }}');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary px-2 py-1 rounded-2 shadow-xs" title="{{ __('تراجع عن التخريج') }}">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </form>
                                    @endcan
                                    @can('delete surgeries')
                                        <form action="{{ route('surgeries.destroy', $surgery) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('هل أنت متأكد من حذف سجل هذه العملية نهائياً؟') }}');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger px-2 py-1 rounded-2 shadow-xs" title="{{ __('حذف نهائي') }}">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                @elseif($isCancelled)
                                    @can('edit surgeries')
                                        <form action="{{ route('surgeries.reactivate', $surgery) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('تأكيد التراجع عن إلغاء هذه العملية وإعادة تفعيلها؟') }}');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success px-2 py-1 rounded-2 shadow-xs" title="{{ __('إعادة تفعيل العملية') }}">
                                                <i class="fas fa-redo"></i>
                                            </button>
                                        </form>
                                    @endcan
                                    @can('delete surgeries')
                                        <form action="{{ route('surgeries.destroy', $surgery) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('هل أنت متأكد من حذف سجل هذه العملية نهائياً؟') }}');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger px-2 py-1 rounded-2 shadow-xs" title="{{ __('حذف نهائي') }}">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                @endif
                            </div>

                            @if(! $isDischarged && ! $isCancelled && $room && (auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('assign surgery room') || auth()->user()->can('edit surgeries')))
                                <div class="d-inline-flex gap-1 align-items-center mt-1">
                                    <button type="button"
                                            class="btn btn-xs btn-outline-info rounded-pill px-2 py-0 fw-semibold"
                                            style="font-size: 0.68rem;"
                                            onclick="openSwapRoomModal({{ $surgery->id }}, '{{ addslashes($patientName) }}', '{{ $room->room_number }}')"
                                            title="{{ __('تبديل أو نقل الغرفة') }}">
                                        <i class="fas fa-exchange-alt"></i> {{ __('تبديل / نقل') }}
                                    </button>
                                    <form action="{{ route('surgeries.move-to-waiting-zone', $surgery) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('هل أنت متأكد من إخلاء الغرفة (:room) ونقل المريض (:name) إلى وضع انتظار الغرفة؟', ['room' => $room->room_number, 'name' => $patientName]) }}');">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-xs btn-outline-warning rounded-pill px-2 py-0 fw-semibold text-dark"
                                                style="font-size: 0.68rem;"
                                                title="{{ __('إخلاء الغرفة ونقل المريض إلى وضع الانتظار') }}">
                                            <i class="fas fa-hourglass-half"></i> {{ __('للانتظار') }}
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6">
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-procedures fa-3x mb-3 text-secondary opacity-50"></i>
                            <div class="fw-bold fs-5">{{ __('لا توجد عمليات مطابقة للبحث أو التاريخ المحدد') }}</div>
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($surgeries->hasPages())
    <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2 sg-ajax-pagination">
        <div class="text-muted small">
            {{ __('عرض') }} {{ $surgeries->firstItem() }} {{ __('إلى') }} {{ $surgeries->lastItem() }} {{ __('من أصل') }} {{ $surgeries->total() }} {{ __('عملية') }}
        </div>
        <div>
            {{ $surgeries->links() }}
        </div>
    </div>
    @endif
</div>
