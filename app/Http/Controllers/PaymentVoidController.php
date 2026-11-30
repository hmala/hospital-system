<?php

namespace App\Http\Controllers;

use App\Http\Requests\VoidPaymentRequest;
use App\Models\Appointment;
use App\Models\Emergency;
use App\Models\EmergencyLabRequest;
use App\Models\EmergencyRadiologyRequest;
use App\Models\Payment;
use App\Models\PaymentVoidLog;
use App\Models\Request as MedicalRequest;
use App\Models\Visit;
use App\Services\UserActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentVoidController extends Controller
{
    /**
     * عرض سجل تدقيق الوصولات الملغاة والمبطلة للرقابة والتدقيق المالي (Audit Trail).
     */
    public function logs(Request $request)
    {
        $user = auth()->user();
        if (! $user->can('void payment receipt') && ! $user->hasRole(['admin', 'accountant', 'hospital_admin'])) {
            abort(403, 'غير مصرح لك بعرض سجل تدقيق الوصولات الملغاة.');
        }

        $query = PaymentVoidLog::with(['patient.user', 'cashier', 'voidedBy', 'payment']);

        // فلترة بالبحث (رقم الوصل، اسم المريض، السبب)
        if ($search = trim($request->get('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_number', 'like', "%{$search}%")
                    ->orWhere('void_reason', 'like', "%{$search}%")
                    ->orWhereHas('patient.user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('voidedBy', function ($qv) use ($search) {
                        $qv->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // فلترة بنوع الإجراء (rebill / refund)
        if ($voidType = $request->get('void_type')) {
            $query->where('void_type', $voidType);
        }

        // فلترة بالتاريخ
        if ($fromDate = $request->get('from_date')) {
            $query->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate = $request->get('to_date')) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        // إحصائيات التدقيق
        $statsQuery = clone $query;
        $totalLogsCount = (clone $statsQuery)->count();
        $rebillCount = (clone $statsQuery)->where('void_type', 'rebill')->count();
        $refundCount = (clone $statsQuery)->where('void_type', 'refund')->count();
        $partialRefundCount = (clone $statsQuery)->where('void_type', 'partial_refund')->count();
        $totalVoidedAmount = (clone $statsQuery)->sum('amount');

        $logs = $query->latest()->paginate(20)->withQueryString();

        return view('cashier.payments.void-logs', compact(
            'logs',
            'totalLogsCount',
            'rebillCount',
            'refundCount',
            'partialRefundCount',
            'totalVoidedAmount',
            'search',
            'voidType',
            'fromDate',
            'toDate'
        ));
    }

    /**
     * عرض صفحة إبطال الوصل المالي وإعادة فتحه للتصحيح.
     */
    public function showVoidForm(Payment $payment)
    {
        // 1. التحقق من الصلاحية
        if (! auth()->user()->can('void payment receipt')) {
            abort(403, 'غير مصرح لك بإبطال الوصولات المالية.');
        }

        // 2. التحقق من حالة الوصل
        if (is_null($payment->paid_at) && empty($payment->receipt_number)) {
            return redirect()->route('cashier.receipt', $payment->id)
                ->with('error', 'هذا القيد غير مسدد بالفعل ولا يمكن إبطاله.');
        }

        if ($payment->void_type === 'refund') {
            return redirect()->route('cashier.receipt', $payment->id)
                ->with('error', 'تم إبطال هذا الوصل مسبقاً وسداد استرجاعه.');
        }

        // 3. تجهيز بيانات المريض للعرض
        $p = $payment->patient;
        if (! $p && $payment->emergency) {
            $ep = $payment->emergency->emergencyPatient;
            $pname = $ep ? $ep->name : 'غير محدد';
            $pphone = $ep ? ($ep->phone ?? '-') : '-';
            $pid = '(طوارئ)';
        } else {
            $pname = $p ? ($p->user?->name ?? 'غير محدد') : 'غير محدد';
            $pphone = $p ? ($p->user?->phone ?? '-') : '-';
            $pid = $p ? ($p->national_id ?? '#'.$p->id) : '-';
        }

        $totalPatientSum = (float) $payment->amount;
        $itemizedBreakdown = $payment->getItemizedBreakdown();

        return view('cashier.payments.void', compact('payment', 'pname', 'pphone', 'pid', 'totalPatientSum', 'itemizedBreakdown'));
    }

    /**
     * إبطال وإلغاء وصل دفع مالي وإعادة فتحه للتصحيح أو الاسترداد.
     */
    public function void(VoidPaymentRequest $request, Payment $payment): JsonResponse|RedirectResponse
    {
        // 1. التحقق من حالة الوصل
        if (is_null($payment->paid_at) && empty($payment->receipt_number)) {
            $msg = 'هذا القيد غير مسدد بالفعل ولا يمكن إبطاله.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->with('error', $msg);
        }

        if ($payment->void_type === 'refund') {
            $msg = 'تم إبطال هذا الوصل مسبقاً وسداد استرجاعه.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->with('error', $msg);
        }

        $oldReceipt = $payment->receipt_number ?: ('#'.$payment->id);
        $voidType = $request->void_type;
        $reason = $request->void_reason;
        $userId = auth()->id();
        $createdRefundPayment = null;

        DB::transaction(function () use ($payment, $oldReceipt, $voidType, $reason, $userId, $request, &$createdRefundPayment) {
            // حساب المبالغ في حال الاسترجاع الجزئي
            $refundAmount = $voidType === 'partial_refund' ? (float) ($request->get('refund_amount') ?? 0) : (float) $payment->amount;

            // 2. تسجيل حركة التدقيق الرقابي في payment_void_logs
            PaymentVoidLog::create([
                'payment_id' => $payment->id,
                'receipt_number' => $oldReceipt,
                'patient_id' => $payment->patient_id,
                'cashier_id' => $payment->cashier_id,
                'voided_by' => $userId,
                'amount' => $refundAmount,
                'patient_share' => $voidType === 'partial_refund' ? $refundAmount : ($payment->patient_share ?? 0),
                'insurance_share' => $voidType === 'partial_refund' ? 0 : ($payment->insurance_share ?? 0),
                'void_type' => $voidType,
                'void_reason' => $reason,
            ]);

            // جمع كافة معرفات الطلبات الطبية المرتبطة بهذا الوصل المالي بأي شكل
            $associatedRequestIds = [];
            if ($payment->request_id) {
                $associatedRequestIds[] = (int) $payment->request_id;
            }
            if (! empty($payment->lab_request_ids)) {
                $labIds = is_array($payment->lab_request_ids) ? $payment->lab_request_ids : json_decode($payment->lab_request_ids, true);
                if (is_array($labIds)) {
                    $associatedRequestIds = array_merge($associatedRequestIds, array_map('intval', $labIds));
                }
            }
            if (! empty($payment->radiology_request_ids)) {
                $radIds = is_array($payment->radiology_request_ids) ? $payment->radiology_request_ids : json_decode($payment->radiology_request_ids, true);
                if (is_array($radIds)) {
                    $associatedRequestIds = array_merge($associatedRequestIds, array_map('intval', $radIds));
                }
            }
            $directPaymentReqIds = MedicalRequest::where('payment_id', $payment->id)->pluck('id')->toArray();
            $associatedRequestIds = array_values(array_unique(array_filter(array_merge($associatedRequestIds, $directPaymentReqIds))));

            // 3. معالجة الإلغاء حسب النوع
            if ($voidType === 'rebill') {
                // حالة إعادة الفتح للتسديد والتصحيح:
                $payment->update([
                    'paid_at' => null,
                    'receipt_number' => null,
                    'payment_method' => 'pending',
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_type' => 'rebill',
                    'void_reason' => $reason,
                    'original_receipt_number' => $oldReceipt,
                    'claim_status' => $payment->insurance_type && $payment->insurance_type !== 'none' ? 'pending' : $payment->claim_status,
                ]);

                // إعادة السجلات المرتبطة لحالة الانتظار غير المسدد:
                // أ) الطوارئ
                if ($payment->emergency_id) {
                    Emergency::where('id', $payment->emergency_id)->update(['payment_status' => 'pending']);
                    EmergencyLabRequest::where('payment_id', $payment->id)
                        ->orWhere('emergency_id', $payment->emergency_id)
                        ->update(['payment_status' => 'pending', 'status' => 'pending', 'payment_id' => null]);
                    EmergencyRadiologyRequest::where('payment_id', $payment->id)
                        ->orWhere('emergency_id', $payment->emergency_id)
                        ->update(['payment_status' => 'pending', 'status' => 'pending', 'payment_id' => null]);
                    DB::table('payments')->where('id', $payment->id)->update(['created_at' => now()]);
                }

                // ب) المواعيد والاستشارية
                if ($payment->appointment_id) {
                    Appointment::where('id', $payment->appointment_id)->update([
                        'payment_status' => 'pending',
                        'appointment_date' => now()->toDateString(),
                    ]);
                }

                // ج) الطلبات الطبية (مختبر / أشعة)
                if (! empty($associatedRequestIds)) {
                    MedicalRequest::whereIn('id', $associatedRequestIds)->update([
                        'status' => 'pending',
                        'payment_status' => 'pending',
                        'payment_id' => null,
                        'created_at' => now(),
                    ]);

                    // إعادة حالة الزيارات المرتبطة إلى pending_payment لتظهر في طابور الكاشير للتسديد
                    $linkedVisitIds = MedicalRequest::whereIn('id', $associatedRequestIds)->whereNotNull('visit_id')->pluck('visit_id')->unique()->toArray();
                    if (! empty($linkedVisitIds)) {
                        Visit::whereIn('id', $linkedVisitIds)
                            ->where('status', 'scheduled')
                            ->update(['status' => 'pending_payment']);
                    }
                }

                // د) العمليات الجراحية (Surgeries - إعادة الفتح للتصحيح)
                $surgery = $payment->surgery;
                if (! $surgery && $payment->surgery_id) {
                    $surgery = \App\Models\Surgery::find($payment->surgery_id);
                }
                if (! $surgery && $payment->payment_type === 'surgery' && preg_match('/ID: #(\d+)/', $payment->description, $sMatches)) {
                    $surgery = \App\Models\Surgery::find($sMatches[1]);
                }

                if ($surgery) {
                    // إعادة الخدمات الإضافية المسددة بهذا الوصل لحالة معلقة
                    \App\Models\SurgeryExtraService::where('payment_id', $payment->id)
                        ->orWhere(function ($q) use ($surgery, $payment) {
                            $q->where('surgery_id', $surgery->id)
                                ->where('payment_id', $payment->id);
                        })
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    // إعادة تحاليل وفحوصات واستشارات العملية المسددة بهذا الوصل
                    \App\Models\SurgeryLabTest::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryRadiologyTest::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryConsultation::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryAdditionalOperation::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'paid_amount' => 0, 'payment_id' => null]);

                    // إعادة احتساب مبالغ رسم العملية والغرفة بعد استبعاد هذا الوصل وكافة الوصولات المبطلة
                    $otherValidPayments = \App\Models\Payment::where('surgery_id', $surgery->id)
                        ->where('id', '!=', $payment->id)
                        ->whereNull('voided_at')
                        ->where('payment_type', 'surgery')
                        ->get();

                    if ($otherValidPayments->isEmpty()) {
                        $surgery->update([
                            'surgery_fee_paid_amount' => 0,
                            'surgery_fee_paid' => 'pending',
                            'room_fee_paid_amount' => 0,
                            'payment_status' => 'pending',
                        ]);
                    } else {
                        $recalcSurgeryPaid = 0.0;
                        $recalcRoomPaid = 0.0;
                        foreach ($otherValidPayments as $vp) {
                            $fb = $vp->getStructuredFinancialBreakdown();
                            $recalcSurgeryPaid += $fb['surgery_patient_share'];
                            $recalcRoomPaid += $fb['room_patient_share'];
                        }
                        $targetSurgFee = $surgery->getTargetPatientSurgeryFee();
                        $surgery->update([
                            'surgery_fee_paid_amount' => $recalcSurgeryPaid,
                            'surgery_fee_paid' => $recalcSurgeryPaid >= $targetSurgFee && $targetSurgFee > 0 ? 'paid' : ($recalcSurgeryPaid > 0 ? 'partial' : 'pending'),
                            'room_fee_paid_amount' => $recalcRoomPaid,
                        ]);
                    }

                    // مزامنة الحالة المالية للعملية
                    $surgery->refresh()->syncPaymentStatus();

                    // إلغاء استحقاقات الطبيب الجراح غير المصروفة في جدول DoctorDue المرتبطة بهذا الوصل
                    \App\Models\DoctorDue::where('payment_id', $payment->id)
                        ->where('status', '!=', 'paid')
                        ->delete();
                }

                // توليد القيد المحاسبي العكسي ومزامنة الخزينة لإلغاء أثر القيد الخاطئ قبل إعادة التسديد
                try {
                    app(\App\Services\Accounting\FinancialRoutingService::class)
                        ->reversePaymentReceipt($payment, 'rebill', $reason, $userId);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Financial routing reversal error (rebill) for payment #'.$payment->id.': '.$e->getMessage());
                }
            } elseif ($voidType === 'partial_refund') {
                // حالة التسوية وإعادة الفتح للاسترجاع الجزئي (Smart Re-open & Partial Refund)
                if ($refundAmount <= 0) {
                    throw new \InvalidArgumentException('يجب تحديد مبلغ صالح للاسترجاع الجزئي.');
                }
                if ($refundAmount > (float) $payment->amount) {
                    throw new \InvalidArgumentException('مبلغ الاسترجاع لا يمكن أن يتجاوز قيمة الوصل المقبوض.');
                }

                $retainedAmount = max(0, (float) $payment->amount - $refundAmount);
                $refundedItems = $request->get('refunded_items', []);
                $retainedItems = $request->get('retained_items', []);
                $refundMethod = $request->get('refund_payment_method', 'cash');

                $refundedLinesText = ! empty($refundedItems) ? implode("\n- ", (array) $refundedItems) : 'استرجاع رسوم جزئية';
                $retainedLinesText = ! empty($retainedItems) ? implode("\n- ", (array) $retainedItems) : 'خدمات منفذة مستبقاة';

                $refundDescription = "سند استرجاع مالي وتسوية للوصل ({$oldReceipt}):\n".
                    'المبلغ المقبوض سابقاً: '.number_format($payment->amount).' د.ع'."\n".
                    'الخدمات المنفذة المستبقاة ('.number_format($retainedAmount)." د.ع):\n- ".$retainedLinesText."\n".
                    'الخدمات المسترجعة للمواطن ('.number_format($refundAmount)." د.ع):\n- ".$refundedLinesText."\n".
                    'صافي المبلغ المعاد للمريض نقداً: '.number_format($refundAmount).' د.ع';

                // 1. إنشاء سند الاسترجاع المالي الرسمي (سجل دفع بقيمة سالبة)
                $refundReceiptNum = Payment::generateReceiptNumber();
                $refundPayment = Payment::create([
                    'patient_id' => $payment->patient_id,
                    'cashier_id' => $userId,
                    'surgery_id' => $payment->surgery_id,
                    'emergency_id' => $payment->emergency_id,
                    'appointment_id' => $payment->appointment_id,
                    'receipt_number' => $refundReceiptNum,
                    'amount' => -$refundAmount,
                    'total_amount' => -$refundAmount,
                    'patient_share' => -$refundAmount,
                    'insurance_share' => 0,
                    'insurance_type' => $payment->insurance_type ?? 'none',
                    'copay_percentage' => 0,
                    'claim_status' => 'cancelled',
                    'payment_method' => $refundMethod,
                    'payment_type' => $payment->payment_type ?? 'surgery',
                    'description' => $refundDescription,
                    'notes' => $reason,
                    'paid_at' => now(),
                    'original_receipt_number' => $oldReceipt,
                ]);

                // 2. تحديث الوصل الأصلي لتوثيق التسوية والاسترجاع
                $payment->update([
                    'void_type' => 'partial_refund',
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_reason' => $reason.' (تسوية واسترجاع جزئي: أُعيد للمريض '.number_format($refundAmount).' د.ع بموجب سند '.$refundReceiptNum.'، واستُبقي '.number_format($retainedAmount).' د.ع)',
                ]);

                // 3. تحديث العمليات الجراحية المرتبطة
                $surgery = $payment->surgery;
                if (! $surgery && $payment->surgery_id) {
                    $surgery = \App\Models\Surgery::find($payment->surgery_id);
                }
                if (! $surgery && $payment->payment_type === 'surgery' && preg_match('/ID: #(\d+)/', $payment->description, $sMatches)) {
                    $surgery = \App\Models\Surgery::find($sMatches[1]);
                }

                if ($surgery) {
                    $isSurgeryFeeRefunded = false;
                    foreach ((array) $refundedItems as $rItem) {
                        if (str_contains($rItem, 'رسوم العملية') || str_contains($rItem, 'أجور العملية')) {
                            $isSurgeryFeeRefunded = true;
                            break;
                        }
                    }

                    if ($isSurgeryFeeRefunded || $refundAmount >= ($surgery->surgery_fee_paid_amount ?? 0)) {
                        $surgery->update([
                            'surgery_fee_paid_amount' => 0,
                            'surgery_fee_paid' => 'refunded',
                            'payment_status' => 'refunded',
                        ]);
                        \App\Models\DoctorDue::where('payment_id', $payment->id)
                            ->where('status', '!=', 'paid')
                            ->delete();
                    }

                    $surgery->refresh();
                }

                // توليد قيد الاسترجاع المالي النظامي في شجرة الحسابات والخزينة
                try {
                    app(\App\Services\Accounting\FinancialRoutingService::class)
                        ->recordRefundVoucher($refundPayment, $userId);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Financial routing partial refund error for payment #'.$refundPayment->id.': '.$e->getMessage());
                }

                // 4. تسجيل النشاط
                UserActivityLogger::log(
                    'void',
                    'cashier',
                    "قام بإجراء تسوية واسترجاع جزئي للوصل ({$oldReceipt}) - أُعيد للمريض: ".number_format($refundAmount)." د.ع بسند رقم ({$refundReceiptNum}) بالسبب: {$reason}",
                    $payment,
                    true,
                    ['old_receipt' => $oldReceipt, 'refund_receipt' => $refundReceiptNum, 'refund_amount' => $refundAmount, 'retained_amount' => $retainedAmount, 'reason' => $reason]
                );

                $createdRefundPayment = $refundPayment;
            } else {
                // حالة الاسترداد والإلغاء النهائي:
                $payment->update([
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_type' => 'refund',
                    'void_reason' => $reason,
                    'original_receipt_number' => $oldReceipt,
                    'claim_status' => 'cancelled',
                ]);

                // إلغاء السجلات المرتبطة
                if ($payment->appointment_id) {
                    Appointment::where('id', $payment->appointment_id)->update([
                        'status' => 'cancelled',
                        'payment_status' => 'cancelled',
                    ]);
                }
                if ($payment->emergency_id) {
                    EmergencyLabRequest::where('payment_id', $payment->id)
                        ->orWhere('emergency_id', $payment->emergency_id)
                        ->update(['status' => 'cancelled', 'payment_status' => 'cancelled']);
                    EmergencyRadiologyRequest::where('payment_id', $payment->id)
                        ->orWhere('emergency_id', $payment->emergency_id)
                        ->update(['status' => 'cancelled', 'payment_status' => 'cancelled']);
                }
                if (! empty($associatedRequestIds)) {
                    $reqsToCancel = MedicalRequest::whereIn('id', $associatedRequestIds)->get();
                    foreach ($reqsToCancel as $rItem) {
                        $rDetails = is_string($rItem->details) ? json_decode($rItem->details, true) : ($rItem->details ?? []);
                        if (! is_array($rDetails)) {
                            $rDetails = [];
                        }
                        $rDetails['cancellation_reason'] = 'استرداد نقدي لدى الكاشير: '.$reason;
                        $rDetails['cancelled_by_cashier_id'] = $userId;
                        $rDetails['cancelled_at'] = now()->toDateTimeString();

                        $rItem->update([
                            'status' => 'cancelled',
                            'payment_status' => 'cancelled',
                            'details' => $rDetails,
                        ]);
                    }
                }

                // د) العمليات الجراحية (Surgeries - استرداد نقدي وإلغاء الرصيد المسدد)
                $surgery = $payment->surgery;
                if (! $surgery && $payment->surgery_id) {
                    $surgery = \App\Models\Surgery::find($payment->surgery_id);
                }
                if (! $surgery && $payment->payment_type === 'surgery' && preg_match('/ID: #(\d+)/', $payment->description, $sMatches)) {
                    $surgery = \App\Models\Surgery::find($sMatches[1]);
                }

                if ($surgery) {
                    \App\Models\SurgeryExtraService::where('payment_id', $payment->id)
                        ->orWhere(function ($q) use ($surgery, $payment) {
                            $q->where('surgery_id', $surgery->id)
                                ->where('payment_id', $payment->id);
                        })
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryLabTest::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryRadiologyTest::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryConsultation::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'payment_id' => null]);

                    \App\Models\SurgeryAdditionalOperation::where('surgery_id', $surgery->id)
                        ->where('payment_id', $payment->id)
                        ->update(['payment_status' => 'pending', 'paid_amount' => 0, 'payment_id' => null]);

                    $otherValidPayments = \App\Models\Payment::where('surgery_id', $surgery->id)
                        ->where('id', '!=', $payment->id)
                        ->whereNull('voided_at')
                        ->where('payment_type', 'surgery')
                        ->get();

                    if ($otherValidPayments->isEmpty()) {
                        $surgery->update([
                            'surgery_fee_paid_amount' => 0,
                            'surgery_fee_paid' => 'pending',
                            'room_fee_paid_amount' => 0,
                            'payment_status' => 'pending',
                        ]);
                    } else {
                        $recalcSurgeryPaid = 0.0;
                        $recalcRoomPaid = 0.0;
                        foreach ($otherValidPayments as $vp) {
                            $fb = $vp->getStructuredFinancialBreakdown();
                            $recalcSurgeryPaid += $fb['surgery_patient_share'];
                            $recalcRoomPaid += $fb['room_patient_share'];
                        }
                        $targetSurgFee = $surgery->getTargetPatientSurgeryFee();
                        $surgery->update([
                            'surgery_fee_paid_amount' => $recalcSurgeryPaid,
                            'surgery_fee_paid' => $recalcSurgeryPaid >= $targetSurgFee && $targetSurgFee > 0 ? 'paid' : ($recalcSurgeryPaid > 0 ? 'partial' : 'pending'),
                            'room_fee_paid_amount' => $recalcRoomPaid,
                        ]);
                    }

                    $surgery->refresh()->syncPaymentStatus();
                    \App\Models\DoctorDue::where('payment_id', $payment->id)
                        ->where('status', '!=', 'paid')
                        ->delete();
                }

                // توليد القيد العكسي للاسترداد الكامل ومزامنة صادر الخزينة
                try {
                    app(\App\Services\Accounting\FinancialRoutingService::class)
                        ->reversePaymentReceipt($payment, 'refund', $reason, $userId);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Financial routing reversal error (refund) for payment #'.$payment->id.': '.$e->getMessage());
                }

                UserActivityLogger::log(
                    'void',
                    'cashier',
                    "قام بإبطال الوصل رقم ({$oldReceipt}) - نوع العملية: استرداد نقدي كامل بالسبب: {$reason}",
                    $payment,
                    true,
                    ['old_receipt' => $oldReceipt, 'void_type' => $voidType, 'reason' => $reason]
                );
            }
        });

        if ($voidType === 'partial_refund' && $createdRefundPayment) {
            $refundedDisplay = number_format(abs((float) $createdRefundPayment->amount), 0);
            $successMsg = "تمت تسوية الوصل ({$oldReceipt}) بنجاح وتسجيل استرجاع {$refundedDisplay} د.ع للمريض.";
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMsg,
                    'redirect_url' => route('cashier.receipt.print', $createdRefundPayment->id),
                ]);
            }

            return redirect()->route('cashier.receipt.print', $createdRefundPayment->id)->with('success', $successMsg);
        }

        $successMsg = $voidType === 'rebill'
            ? "تم إبطال الوصل ({$oldReceipt}) بنجاح، وأُعيد القيد إلى طابور الكاشير للتسديد بالمبلغ والنسبة الصحيحين."
            : "تم إبطال الوصل ({$oldReceipt}) بنجاح وتسجيل عملية الاسترداد للمريض.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $successMsg,
                'redirect_url' => route('cashier.index'),
            ]);
        }

        return redirect()->route('cashier.index')->with('success', $successMsg);
    }
}
