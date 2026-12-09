@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2>
                        <i class="fas fa-file-invoice-dollar me-2 text-success"></i>
                        {{ __('سجل مدفوعات العمليات الجراحية') }}
                    </h2>
                    <p class="text-muted">
                        {{ __('عرض جميع المدفوعات مع إمكانية طباعة الإيصالات') }}
                    </p>
                </div>
                <div>
                    <a href="{{ route('cashier.surgeries.index') }}" class="btn btn-danger me-2">
                        <i class="fas fa-clock me-2"></i>
                        {{ __('العمليات المعلقة') }}
                    </a>
                    <a href="{{ route('cashier.index') }}" class="btn btn-secondary">
                        <i class="fas fa-arrow-right me-2"></i>
                        {{ __('العودة للكاشير') }}
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- إحصائيات -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75">{{ __('إيصالات اليوم') }}</p>
                            <h3 class="mb-0">{{ $stats['today_count'] }}</h3>
                        </div>
                        <div class="opacity-75">
                            <i class="fas fa-receipt fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75">{{ __('إيرادات اليوم') }}</p>
                            <h3 class="mb-0">{{ number_format($stats['today_amount'], 0) }}</h3>
                            <small>IQD</small>
                        </div>
                        <div class="opacity-75">
                            <i class="fas fa-money-bill-wave fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75">{{ __('إيصالات الشهر') }}</p>
                            <h3 class="mb-0">{{ $stats['month_count'] }}</h3>
                        </div>
                        <div class="opacity-75">
                            <i class="fas fa-calendar-alt fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-warning text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1">{{ __('إيرادات الشهر') }}</p>
                            <h3 class="mb-0">{{ number_format($stats['month_amount'], 0) }}</h3>
                            <small>IQD</small>
                        </div>
                        <div class="opacity-75">
                            <i class="fas fa-chart-line fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- فلاتر البحث -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-light">
            <h6 class="mb-0">
                <i class="fas fa-filter me-2"></i>
                {{ __('بحث وفلترة') }}
            </h6>
        </div>
        <div class="card-body">
            <form action="{{ route('cashier.surgeries.paid') }}" method="GET" class="row g-3">
                <div class="col-md-2">
                    <label for="patient_name" class="form-label">{{ __('اسم المريض') }}</label>
                    <input type="text" class="form-control" id="patient_name" name="patient_name" 
                           value="{{ request('patient_name') }}" placeholder="{{ __('ابحث باسم المريض...') }}">
                </div>
                <div class="col-md-2">
                    <label for="receipt_number" class="form-label">{{ __('رقم الإيصال') }}</label>
                    <input type="text" class="form-control" id="receipt_number" name="receipt_number" 
                           value="{{ request('receipt_number') }}" placeholder="REC-...">
                </div>
                <div class="col-md-2">
                    <label for="cashier_id" class="form-label">{{ __('الكاشير') }}</label>
                    <select class="form-select" id="cashier_id" name="cashier_id">
                        <option value="">{{ __('جميع الكاشيرين') }}</option>
                        @foreach($cashiers ?? [] as $cUser)
                            <option value="{{ $cUser->id }}" {{ (string) request('cashier_id') === (string) $cUser->id ? 'selected' : '' }}>
                                {{ $cUser->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="from_date" class="form-label">{{ __('من تاريخ') }}</label>
                    <input type="date" class="form-control" id="from_date" name="from_date" 
                           value="{{ request('from_date') }}">
                </div>
                <div class="col-md-2">
                    <label for="to_date" class="form-label">{{ __('إلى تاريخ') }}</label>
                    <input type="date" class="form-control" id="to_date" name="to_date" 
                           value="{{ request('to_date') }}">
                </div>
                <div class="col-md-2">
                    <label for="payment_method" class="form-label">{{ __('طريقة الدفع') }}</label>
                    <select class="form-select" id="payment_method" name="payment_method">
                        <option value="">{{ __('الكل') }}</option>
                        <option value="cash" {{ request('payment_method') == 'cash' ? 'selected' : '' }}>{{ __('نقدي') }}</option>
                        <option value="card" {{ request('payment_method') == 'card' ? 'selected' : '' }}>{{ __('بطاقة') }}</option>
                        <option value="insurance" {{ request('payment_method') == 'insurance' ? 'selected' : '' }}>{{ __('تأمين') }}</option>
                    </select>
                </div>
                <div class="col-12 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search me-1"></i>
                        {{ __('بحث') }}
                    </button>
                    <a href="{{ route('cashier.surgeries.paid') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-times me-1"></i>
                        {{ __('مسح') }}
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- تخطيط ثنائي: شجرة التواريخ يميناً + جدول الإيصالات يساراً -->
    <div class="row g-3 align-items-start">
        <div class="col-lg-3">
            @include('cashier.surgeries.partials.date-tree', [
                'treeRouteName' => 'cashier.surgeries.paid',
                'treeTitle' => __('شجرة المقبوضات'),
                'allLabel' => __('جميع الإيصالات المسددة'),
                'allCount' => $totalAllPaidCount ?? 0,
            ])
        </div>

        <div class="col-lg-9">
            <!-- جدول المدفوعات -->
            <div class="card border-0 shadow-sm">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">
                <i class="fas fa-list me-2"></i>
                {{ __('قائمة الإيصالات') }}
                <span class="badge bg-light text-success ms-2">{{ $payments->total() }} {{ __('إيصال') }}</span>
            </h5>
        </div>
        <div class="card-body p-0">
            @if($payments->count() > 0)
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>{{ __('رقم الإيصال') }}</th>
                                <th>{{ __('المريض') }}</th>
                                <th>{{ __('التفاصيل') }}</th>
                                <th>{{ __('المبلغ') }}</th>
                                <th>{{ __('طريقة الدفع') }}</th>
                                <th>{{ __('الكاشير') }}</th>
                                <th>{{ __('التاريخ والوقت') }}</th>
                                <th class="text-center" style="width: 150px;">{{ __('الإجراءات') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($payments as $index => $payment)
                                @php
                                    // استخراج رقم العملية من الوصف أو الحقل المباشر
                                    $surgeryId = $payment->surgery_id;
                                    if (! $surgeryId && preg_match('/(?:ID: #|عملية #)(\d+)/', (string) $payment->description, $matches)) {
                                        $surgeryId = $matches[1];
                                    }
                                    $isRefundRow = ((float) $payment->amount) < 0;
                                @endphp
                                <tr class="{{ $isRefundRow ? 'table-danger bg-opacity-10' : '' }}">
                                    <td>{{ $payments->firstItem() + $index }}</td>
                                    <td>
                                        <span class="badge {{ $isRefundRow ? 'bg-danger' : 'bg-success' }}">
                                            {{ $payment->receipt_number }}
                                        </span>
                                        @if($isRefundRow)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1">{{ __('استرجاع') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="bg-primary bg-opacity-10 p-2 rounded-circle me-2">
                                                <i class="fas fa-user text-primary"></i>
                                            </div>
                                            <div>
                                                <strong>{{ $payment->patient?->user?->name ?? __('غير محدد') }}</strong>
                                                <br>
                                                <small class="text-muted">
                                                    {{ $payment->patient?->national_id ?? '-' }}
                                                </small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if($surgeryId)
                                            <span class="badge bg-danger me-1">{{ __('عملية') }} #{{ $surgeryId }}</span>
                                        @endif
                                        @php
                                            // عدد العناصر المدفوعة
                                            $itemCount = 0;
                                            if (preg_match_all('/\n- /', $payment->description, $itemMatches)) {
                                                $itemCount = count($itemMatches[0]);
                                            }
                                        @endphp
                                        @if($itemCount > 0)
                                            <small class="text-muted d-block">{{ $itemCount }} {{ __('عنصر مدفوع') }}</small>
                                        @elseif($isRefundRow && !empty($payment->description))
                                            <small class="text-danger d-block">{{ $payment->description }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <strong class="{{ $isRefundRow ? 'text-danger' : 'text-success' }}" style="font-size: 1.1rem;">
                                            {{ number_format($payment->amount, 0) }}
                                        </strong>
                                        <small class="text-muted">IQD</small>
                                    </td>
                                    <td>
                                        @switch($payment->payment_method)
                                            @case('cash')
                                                <span class="badge bg-success">
                                                    <i class="fas fa-money-bill-wave me-1"></i>{{ __('نقدي') }}
                                                </span>
                                                @break
                                            @case('card')
                                                <span class="badge bg-primary">
                                                    <i class="fas fa-credit-card me-1"></i>{{ __('بطاقة') }}
                                                </span>
                                                @break
                                            @case('insurance')
                                                <span class="badge bg-info">
                                                    <i class="fas fa-shield-alt me-1"></i>{{ __('تأمين') }}
                                                </span>
                                                @break
                                            @default
                                                <span class="badge bg-secondary">{{ $payment->payment_method }}</span>
                                        @endswitch
                                    </td>
                                    <td>
                                        <small>{{ $payment->cashier->name ?? __('غير محدد') }}</small>
                                    </td>
                                    <td>
                                        @php
                                            $paidDate = $payment->paid_at ?? $payment->created_at;
                                        @endphp
                                        @if($paidDate)
                                            <div>
                                                <i class="fas fa-calendar text-muted me-1"></i>
                                                {{ $paidDate->format('Y-m-d') }}
                                            </div>
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                {{ $paidDate->format('H:i') }}
                                            </small>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group" role="group">
                                            <a href="{{ route('cashier.receipt', $payment->id) }}" 
                                               class="btn btn-sm btn-outline-success" 
                                               title="{{ __('عرض الإيصال') }}">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="{{ route('cashier.receipt.print', $payment->id) }}" 
                                               class="btn btn-sm btn-outline-primary" 
                                               target="_blank"
                                               title="{{ __('طباعة') }}">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="card-footer bg-white">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="text-muted">
                            {{ __('عرض') }} {{ $payments->firstItem() }} - {{ $payments->lastItem() }} {{ __('من') }} {{ $payments->total() }} {{ __('إيصال') }}
                        </div>
                        {{ $payments->appends(request()->query())->links() }}
                    </div>
                </div>
            @else
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <p class="text-muted">{{ __('لا توجد مدفوعات مطابقة للبحث') }}</p>
                    <a href="{{ route('cashier.surgeries.paid', ['scope' => 'all']) }}" class="btn btn-outline-primary">
                        {{ __('عرض الكل') }}
                    </a>
                </div>
            @endif
        </div>
    </div>
        </div>
    </div>
</div>
@endsection
