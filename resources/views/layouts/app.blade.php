{{-- resources/views/layouts/app.blade.php --}}
@php
    // عدادات بسيطة للقائمة الجانبية
    $doctorIncompleteVisits = 0;
    $pendingSurgeries = 0;
    $pendingRequestsCount = 0;
    $confirmedAppointments = 0;
    $incompleteVisits = 0;
    $pendingRadiology = 0;
    $pendingLab = 0;
    $pendingSurgeryLabTests = 0;
    $waitingSurgeries = 0;
    $surgeonStationCount = 0;
    $anesthesiaStationCount = 0;
    $residentStationCount = 0;
    $operationTheaterStationCount = 0;
    $nursingStationCount = 0;

    if (Auth::check()) {
        try {
            // عدادات بناءً على الصلاحيات وليس الأدوار
            if (Auth::user()->can('view surgeries')) {
                $pendingSurgeries = \App\Models\Surgery::whereIn('status', ['scheduled', 'waiting'])->count();
                $waitingSurgeries = \App\Models\Surgery::where('status', 'waiting')->count();
            }

            if (Auth::user()->can('view resident station')) {
                // عداد محطة المقيم (pre_op) - بعد الحجز مباشرة
                $residentStationCount = \App\Models\Surgery::where('status', 'scheduled')
                    ->where(function($q) {
                        $q->whereDoesntHave('residentStations', function($sq) {
                            $sq->where('phase', 'pre_op');
                        })->orWhereHas('residentStations', function($sq) {
                            $sq->where('phase', 'pre_op')
                              ->where('status', '!=', 'completed');
                        });
                    })->count();

                // عداد محطة المقيم (post_op) - بعد التخدير
                $residentStationCount += \App\Models\Surgery::whereHas('anesthesiaStation', function($q) {
                        $q->where('status', 'completed');
                    })
                    ->where(function($q) {
                        $q->whereDoesntHave('residentStations', function($sq) {
                            $sq->where('phase', 'post_op');
                        })->orWhereHas('residentStations', function($sq) {
                            $sq->where('phase', 'post_op')
                              ->where('status', '!=', 'completed');
                        });
                    })->count();
            }

            if (Auth::user()->can('view operation theater station')) {
                // عداد صالة العمليات - بعد المقيم pre_op
                $operationTheaterStationCount = \App\Models\Surgery::whereHas('residentStations', function($q) {
                        $q->where('phase', 'pre_op')
                          ->where('status', 'completed');
                    })
                    ->where(function($q) {
                        $q->whereDoesntHave('operationTheaterStation')
                          ->orWhereHas('operationTheaterStation', function($sq) {
                              $sq->where('status', '!=', 'completed');
                          });
                    })->count();
            }

            if (Auth::user()->can('view surgeon station')) {
                // عداد محطة الجراح - بعد صالة العمليات
                $surgeonStationCount = \App\Models\Surgery::whereHas('operationTheaterStation', function($q) {
                        $q->where('status', 'completed');
                    })
                    ->where(function($q) {
                        $q->whereDoesntHave('surgeonStation')
                          ->orWhereHas('surgeonStation', function($sq) {
                              $sq->where('status', '!=', 'completed');
                          });
                    })->count();
            }

            if (Auth::user()->can('view anesthesia station')) {
                // عداد محطة التخدير
                $anesthesiaCountQuery = \App\Models\Surgery::where('status', '!=', 'cancelled');
                if (Auth::user()->doctor && ! Auth::user()->hasRole(['admin', 'receptionist', 'surgery_staff'])) {
                    $anesDocId = Auth::user()->doctor->id;
                    $anesthesiaCountQuery->where(function ($q) use ($anesDocId) {
                        $q->where('anesthesiologist_id', $anesDocId)
                            ->orWhere('anesthesiologist_2_id', $anesDocId)
                            ->orWhereHas('anesthesiaStation', function ($sq) use ($anesDocId) {
                                $sq->where('anesthesiologist_id', $anesDocId)
                                    ->orWhere('anesthesiologist_2_id', $anesDocId);
                            });
                    });
                }
                $anesthesiaStationCount = $anesthesiaCountQuery->where(function ($q) {
                    $q->whereDoesntHave('anesthesiaStation')
                        ->orWhereHas('anesthesiaStation', function ($sq) {
                            $sq->where('status', '!=', 'completed');
                        });
                })->count();
            }

            if (Auth::user()->can('view nursing station')) {
                // عداد محطة التمريض - بعد المقيم post_op
                $nursingStationCount = \App\Models\Surgery::whereHas('residentStations', function($q) {
                        $q->where('phase', 'post_op')
                          ->where('status', 'completed');
                    })
                    ->where(function($q) {
                        $q->whereDoesntHave('nursingStation')
                          ->orWhereHas('nursingStation', function($sq) {
                              $sq->where('status', '!=', 'completed');
                          });
                    })->count();
            }
            if (Auth::user()->can('view inquiries')) {
                $pendingRequestsCount = \App\Models\Request::where('status', 'pending')->count();
            }
            if (Auth::user()->can('view appointments')) {
                $confirmedAppointments = \App\Models\Appointment::where('status', 'confirmed')->count();
            }
            if (Auth::user()->can('view visits')) {
                $incompleteVisits = \App\Models\Visit::whereIn('status', ['pending', 'in_progress'])->count();
            }
            if (Auth::user()->can('view radiology')) {
                $pendingSurgeryRadiology = \App\Models\SurgeryRadiologyTest::where('status', 'pending')->count();
            }
            if (Auth::user()->can('view radiology')) {
                $pendingRadiology = \App\Models\Request::where('type', 'radiology')->whereIn('status', ['pending', 'pending_service_selection', 'scheduled'])->whereDate('created_at', today())->count();
            }
            if (Auth::user()->can('view lab tests')) {
                $pendingLab = \App\Models\LabResult::where('status', 'pending')->count();
            }
            if (Auth::user()->can('manage surgery lab tests')) {
                $pendingSurgerySelection = \App\Models\Surgery::whereIn('status', ['scheduled', 'waiting', 'in_progress'])
                    ->whereDoesntHave('labTests', fn ($q) => $q->whereNotNull('lab_test_id'))
                    ->count();
                $pendingSurgeryLabTests = \App\Models\SurgeryLabTest::where('status', 'pending')->count() + $pendingSurgerySelection;
            }
            if (Auth::user()->can('manage own visits')) {
                $doctorIncompleteVisits = \App\Models\Visit::where('doctor_id', Auth::id())
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->count();
            }
        } catch (\Exception $e) {
            // في حالة خطأ، نترك القيم الافتراضية
        }
    }
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __(config('app.name', 'مستشفى الكفاءات الأهلي')) }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" rel="stylesheet" />
    <!-- select2 bootstrap4 theme removed due to CDN MIME issues; using default styles -->
    <!-- you can download and place a local copy in public/css/select2-bootstrap4-theme.min.css and uncomment below -->
    <!-- <link href="{{ asset('css/select2-bootstrap4-theme.min.css') }}" rel="stylesheet" /> -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <style>
        /* ===== Custom Hospital SweetAlert2 & Toastr Modern Styling ===== */
        .swal2-popup.hospital-swal-popup {
            font-family: inherit !important;
            border-radius: 22px !important;
            padding: 2rem 1.8rem !important;
            background: #ffffff !important;
            box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.22), 0 0 0 1px rgba(226, 232, 240, 0.9) !important;
            color: #0f172a !important;
            direction: {{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }} !important;
            text-align: center !important;
        }
        .swal2-title.hospital-swal-title {
            font-size: 1.28rem !important;
            font-weight: 800 !important;
            color: #0f172a !important;
            padding: 0 0 0.5rem 0 !important;
        }
        .swal2-html-container.hospital-swal-content {
            font-size: 0.95rem !important;
            line-height: 1.65 !important;
            color: #334155 !important;
            white-space: pre-line !important;
            margin: 0.5rem 0 1rem 0 !important;
        }
        .swal2-actions.hospital-swal-actions {
            margin-top: 1.5rem !important;
            gap: 12px !important;
            justify-content: center !important;
        }
        .hospital-swal-btn-confirm {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%) !important;
            color: #ffffff !important;
            border-radius: 50px !important;
            padding: 0.6rem 2.2rem !important;
            font-size: 0.92rem !important;
            font-weight: 700 !important;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.28) !important;
            border: none !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
        }
        .hospital-swal-btn-confirm:hover {
            transform: translateY(-1px) !important;
            box-shadow: 0 6px 18px rgba(37, 99, 235, 0.35) !important;
        }
        .hospital-swal-btn-cancel {
            background: #f1f5f9 !important;
            color: #475569 !important;
            border-radius: 50px !important;
            padding: 0.6rem 2rem !important;
            font-size: 0.92rem !important;
            font-weight: 600 !important;
            border: 1px solid #cbd5e1 !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
        }
        .hospital-swal-btn-cancel:hover {
            background: #e2e8f0 !important;
            color: #1e293b !important;
        }
        /* Modern Clean Toastr Styling (Override dark 2012 styling) */
        #toast-container > .toast {
            background-image: none !important;
            border-radius: 14px !important;
            box-shadow: 0 12px 30px -8px rgba(15, 23, 42, 0.15), 0 0 0 1px rgba(0, 0, 0, 0.05) !important;
            opacity: 0.98 !important;
            padding: 14px 18px 14px 45px !important;
            color: #0f172a !important;
            font-family: inherit !important;
            font-size: 0.92rem !important;
            backdrop-filter: blur(10px) !important;
        }
        #toast-container > .toast-success {
            background-color: #f0fdf4 !important;
            color: #166534 !important;
            border-right: 5px solid #22c55e !important;
        }
        #toast-container > .toast-error {
            background-color: #fef2f2 !important;
            color: #991b1b !important;
            border-right: 5px solid #ef4444 !important;
        }
        #toast-container > .toast-warning {
            background-color: #fffbeb !important;
            color: #92400e !important;
            border-right: 5px solid #f59e0b !important;
        }
        #toast-container > .toast-info {
            background-color: #eff6ff !important;
            color: #1e40af !important;
            border-right: 5px solid #3b82f6 !important;
        }
        #toast-container > div .toast-progress {
            opacity: 0.3 !important;
        }

        html, body {
            height: 100%;
        }
        body {
            background: linear-gradient(180deg, #dbeafe 0%, #bfdbfe 50%, #93c5fd 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #1e293b;
        }
        .sidebar {
            background: rgba(219, 234, 254, 0.92);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            height: 100vh;
            max-height: 100vh;
            border-left: none;
            position: fixed;
            width: 250px;
            overflow-x: hidden;
            overflow-y: auto;
            padding-bottom: 1.5rem;
            overscroll-behavior: contain;
            scrollbar-width: auto;
            scrollbar-color: rgba(148, 163, 184, 1) rgba(248, 250, 252, 0.85);
        }
        .sidebar::-webkit-scrollbar {
            width: 14px;
        }
        .sidebar::-webkit-scrollbar-track {
            background: rgba(255,255,255,0.12);
        }
        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 1);
            border-radius: 12px;
            border: 3px solid rgba(255,255,255,0.08);
        }
        .sidebar::-webkit-scrollbar-thumb:hover {
            background: rgba(148, 163, 184, 1);
        }
        .sidebar-header { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.5rem; background: transparent; border-radius: 16px; margin: 0.75rem 0.75rem 0 0.75rem; padding: 1.25rem 1rem; position: relative; }
        .sidebar-header img,
        .sidebar-header .logo-badge { 
            background: transparent; 
            border-radius: 12px; 
            padding: 2px 4px; 
            max-height: 70px; 
            width: auto; 
            border: none; 
            box-shadow: none; 
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }
        .sidebar-header .logo-badge:hover {
            background: transparent;
            border-color: transparent;
            transform: translateY(-1px);
        }
        .sidebar-header .logo-badge img {
            background: transparent;
            border: none;
            box-shadow: none;
            padding: 0;
            max-height: 52px;
            width: auto;
            border-radius: 10px;
        }
        .sidebar-user { color: #1d4ed8; font-weight: 700; display: flex; flex-direction: column; align-items: center; gap: 0.35rem; margin-top: 0.5rem; }
        .sidebar-user i { font-size: 1rem; color: #1d4ed8; }
        .sidebar-user span { display: block; color: #1d4ed8; }
        .sidebar-user .logout-link { color: #1d4ed8; font-size: 0.9rem; text-decoration: none; border: 1px solid rgba(59, 130, 246, 0.45); padding: 0.45rem 0.9rem; border-radius: 12px; background: rgba(59, 130, 246, 0.12); transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease; }
        .sidebar-user .logout-link:hover { background: rgba(59, 130, 246, 0.2); color: #1d4ed8; transform: translateY(-1px); }
        /* ===== محول لغة النظام في الزاوية العلوية المعاكسة للقائمة ===== */
        .lang-corner-dropdown {
            position: fixed;
            top: 10px;
            inset-inline-end: 20px;
            z-index: 1045;
        }
        @media (max-width: 1400px) {
            .lang-corner-dropdown {
                display: none !important;
            }
        }
        .lang-dropdown-btn {
            background: rgba(219, 234, 254, 0.72);
            border: none;
            border-radius: 9999px;
            padding: 4px 10px;
            font-size: 0.75rem;
            font-weight: 700;
            color: #1e3a8a;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            box-shadow: none;
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            transition: all 0.2s ease;
            text-decoration: none;
        }
        .lang-dropdown-btn:hover, .lang-dropdown-btn:focus {
            background: rgba(219, 234, 254, 0.96);
            color: #1d4ed8;
            box-shadow: 0 2px 8px rgba(30, 58, 138, 0.12);
            transform: translateY(-1px);
        }
        .lang-dropdown-menu {
            background: rgba(239, 246, 255, 0.98);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-radius: 12px;
            border: none;
            box-shadow: 0 10px 30px -5px rgba(15, 23, 42, 0.16);
            padding: 5px;
            min-width: 145px;
            font-size: 0.78rem;
            z-index: 1055;
        }
        .lang-dropdown-menu .dropdown-item {
            border-radius: 8px;
            padding: 6px 10px;
            font-weight: 700;
            color: #1e3a8a;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.15s ease;
        }
        .lang-dropdown-menu .dropdown-item:hover {
            background: #dbeafe;
            color: #1d4ed8;
        }
        .lang-dropdown-menu .dropdown-item.active {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.3);
        }
        .flag-icon {
            width: 19px;
            height: 13px;
            object-fit: cover;
            border-radius: 2px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.18);
            border: 0.5px solid rgba(0, 0, 0, 0.08);
            display: inline-block;
            vertical-align: middle;
            flex-shrink: 0;
        }
        .topbar-lang-toggle {
            background: #ffffff;
            border: 1px solid rgba(203, 213, 225, 0.8) !important;
            transition: all 0.2s ease;
        }
        .topbar-lang-toggle:hover {
            background: #f8fafc;
            border-color: #3b82f6 !important;
        }
        .home-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            margin-top: 0.5rem;
            padding: 0.5rem 0.85rem;
            border-radius: 12px;
            background: rgba(255,255,255,0.06);
            color: #f8fafc;
            border: 1px solid rgba(255,255,255,0.12);
            text-decoration: none;
            transition: background 0.25s ease, color 0.25s ease, transform 0.25s ease;
        }
        .sidebar .nav-link { color: #1d4ed8; padding: 12px 20px; margin: 2px 0; border-radius: 8px; transition: all 0.3s; font-size: 0.9rem; width: 100%; display: inline-flex; align-items: center; justify-content: flex-start; }
        .sidebar .nav-link:hover { background-color: rgba(59, 130, 246, 0.12); color: #1d4ed8; transform: translateX(-5px); }
        .sidebar .nav-link.active { background: rgba(59, 130, 246, 0.18); color: #1d4ed8; box-shadow: 0 4px 6px rgba(15, 23, 42, 0.08); }
        .sidebar-section-title { color: #1d4ed8; font-size: 0.85rem; font-weight: 700; padding: 12px 20px; margin-top: 10px; cursor: pointer; background: rgba(59, 130, 246, 0.12); border-radius: 8px; transition: all 0.3s; display: flex; justify-content: space-between; align-items: center; }
        .sidebar-section-title:hover { background: rgba(59, 130, 246, 0.18); color: #1d4ed8; }
        .sidebar-section-title i.toggle-icon { transition: transform 0.3s; font-size: 0.8rem; }
        .sidebar-section-title.collapsed i.toggle-icon { transform: rotate(-90deg); }
        .sidebar-divider { border-top: 1px solid rgba(148, 163, 184, 0.25); margin: 10px 15px; }
        .collapse-section { padding-right: 0; }
        .main-content {
            margin-right: 250px;
            padding: 24px;
            transition: all 0.3s ease;
            width: calc(100% - 250px);
            min-height: 100vh;
            background: rgba(219, 234, 254, 0.92);
            border: none;
            box-shadow: none;
            backdrop-filter: blur(16px);
            border-radius: 0;
        }
        body.modal-open .main-content {
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }
        .modal {
            z-index: 1065 !important;
        }
        .modal-backdrop {
            z-index: 1055 !important;
        }
        .main-content .card:not(.stat-card) {
            background: rgba(219, 234, 254, 0.48) !important;
            border: 1px solid rgba(96, 165, 250, 0.22) !important;
            box-shadow: 0 18px 40px rgba(59, 130, 246, 0.08) !important;
            border-radius: 18px !important;
        }
        .main-content .card:not(.stat-card) .card-body {
            padding: 1rem 1rem !important;
        }
        .main-content .table {
            background: rgba(219, 234, 254, 0.7);
            border-collapse: collapse;
            width: 100%;
            color: #1e3a8a;
        }
        .main-content .table th,
        .main-content .table td {
            border: 1px solid rgba(147, 197, 253, 0.32);
            vertical-align: middle;
            padding: 0.85rem 1rem;
        }
        .main-content .table thead th {
            background: rgba(147, 197, 253, 0.5);
            color: #1d4ed8;
            font-weight: 700;
            border-bottom-width: 2px;
        }
        .main-content .table-striped > tbody > tr:nth-of-type(odd) {
            background-color: rgba(191, 219, 254, 0.72);
        }
        .main-content .table-hover > tbody > tr:hover {
            background-color: rgba(147, 197, 253, 0.24);
        }
        .main-content .table-responsive {
            background: rgba(191, 219, 254, 0.55);
            border: 1px solid rgba(147, 197, 253, 0.32);
            border-radius: 14px;
            padding: 0.6rem;
        }
        .main-content .card-header {
            background: transparent !important;
            border-bottom: 1px solid rgba(255,255,255,0.12) !important;
        }
        .main-content .bg-warning:not(.stat-card):not(.card.border-0.shadow-sm),
        .main-content .bg-info:not(.stat-card):not(.card.border-0.shadow-sm),
        .main-content .bg-primary:not(.stat-card):not(.card.border-0.shadow-sm),
        .main-content .bg-success:not(.stat-card):not(.card.border-0.shadow-sm) {
            background: rgba(203, 213, 225, 0.24) !important;
            color: #0f172a !important;
        }
        .main-content .text-white:not(.stat-card .text-white) {
            color: #0f172a !important;
        }
        .stat-card {
            border-radius: 18px;
            border: 1px solid rgba(148, 163, 184, 0.18);
            background: rgba(229, 231, 235, 0.45);
            color: #0f172a;
            box-shadow: 0 18px 38px rgba(15, 23, 42, 0.12);
            overflow: hidden;
            position: relative;
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        }
        .small-stat-card {
            min-height: 130px;
            max-height: 150px;
        }
        .small-stat-card .card-body {
            padding: 0.4rem 0.6rem !important;
        }
        .small-stat-card h5.card-title {
            font-size: 0.62rem;
            margin-bottom: 0.15rem;
        }
        .small-stat-card h2.mb-1 {
            font-size: 0.92rem;
        }
        .small-stat-card small {
            font-size: 0.62rem;
        }
        .small-stat-card .fa-2x {
            width: 28px;
            height: 28px;
            line-height: 28px;
        }
        .stat-card::before {
            content: '';
            position: absolute;
            width: 70px;
            height: 70px;
            top: -16px;
            right: -16px;
            background: rgba(15, 23, 42, 0.04);
            border-radius: 50%;
            filter: blur(10px);
        }
        .stat-card .card-body {
            padding: 0.35rem 0.55rem !important;
            position: relative;
            z-index: 1;
        }
        .stat-card .progress {
            background-color: rgba(255, 255, 255, 0.2);
            border-radius: 3px;
        }
        .stat-card .progress-bar {
            background-color: rgba(255, 255, 255, 0.8);
        }
        .stat-card .row {
            margin: 0;
        }
        .stat-card .row > [class*='col-'] {
            padding-left: 0;
            padding-right: 0;
        }
        /* كارتات الغرف الصغيرة */
        .card.border-0.shadow-sm .card-body {
            padding: 0.3rem 0.5rem !important;
        }
        .card.border-0.shadow-sm .rounded-circle {
            width: 26px;
            height: 26px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .card.border-0.shadow-sm h4 {
            font-size: 0.85rem;
            font-weight: 600;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 22px 46px rgba(15, 23, 42, 0.16);
        }
        .stat-card h5.card-title {
            font-size: 0.95rem;
            font-weight: 800;
            letter-spacing: 0.03em;
            margin-bottom: 0.25rem;
            text-transform: uppercase;
            opacity: 1;
            color: #ffffff;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.22);
        }
        .stat-card h2.mb-0,
        .stat-card h2.mb-1 {
            font-size: 2rem;
            font-weight: 900;
            line-height: 1.02;
            color: #ffffff;
            text-shadow: 0 1px 4px rgba(0, 0, 0, 0.28);
        }
        .stat-card small {
            display: block;
            margin-top: 0.45rem;
            color: rgba(255, 255, 255, 0.92);
            font-size: 0.9rem;
            font-weight: 600;
            letter-spacing: 0.01em;
        }
        .stat-card .fa-3x,
        .stat-card .fa-4x {
            width: 32px;
            height: 32px;
            line-height: 32px;
            font-size: 0.75rem;
            border-radius: 10px;
            background: rgba(15, 23, 42, 0.06);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12);
            color: #0f172a !important;
        }
        .stat-card .fa {
            opacity: 0.82;
        }
        .stat-card.bg-warning { background: linear-gradient(135deg, #fbbf24, #f59e0b); color: #ffffff; border-color: #f59e0b; }
        .stat-card.bg-info { background: linear-gradient(135deg, #38bdf8, #0ea5e9); color: #ffffff; border-color: #0ea5e9; }
        .stat-card.bg-primary { background: linear-gradient(135deg, #60a5fa, #2563eb); color: #ffffff; border-color: #2563eb; }
        .stat-card.bg-success { background: linear-gradient(135deg, #34d399, #059669); color: #ffffff; border-color: #059669; }
        .stat-card.bg-patient { background: linear-gradient(135deg, #ec4899, #8b5cf6); color: #ffffff; border-color: #8b5cf6; }
        .stat-card.bg-doctor { background: linear-gradient(135deg, #0ea5e9, #0f766e); color: #ffffff; border-color: #0f766e; }
        .stat-card.bg-department { background: linear-gradient(135deg, #818cf8, #4338ca); color: #ffffff; border-color: #4338ca; }
        .stat-card.bg-appointment { background: linear-gradient(135deg, #fb923c, #f97316); color: #ffffff; border-color: #f97316; }
        /* ==========================================================================
           نظام التجاوب الشامل للأجهزة اللوحية والمحمولة (Tablet & Mobile Responsive)
           ========================================================================== */
        .tablet-topbar {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 60px;
            background: rgba(219, 234, 254, 0.95);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-bottom: 1px solid rgba(59, 130, 246, 0.22);
            z-index: 1035;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
        }

        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.52);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            z-index: 1045;
            opacity: 0;
            transition: opacity 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            pointer-events: none;
        }

        .sidebar-close-wrapper {
            display: none;
        }

        @media (max-width: 1400px), (hover: none) and (pointer: coarse) {
            /* ضبط الكثافة البصرية الذكية للتابلت لإنهاء الحاجة لتقليل الزوم يدوياً */
            html {
                font-size: 14px !important;
            }

            .tablet-topbar {
                display: flex !important;
            }
            .sidebar-close-wrapper {
                display: flex !important;
            }
            .sidebar {
                top: 0 !important;
                right: 0 !important;
                bottom: 0 !important;
                width: 290px !important;
                z-index: 1060 !important;
                transform: translateX(100%) !important;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
                box-shadow: -8px 0 28px rgba(15, 23, 42, 0.3) !important;
                background: #ebf3fe !important;
                backdrop-filter: none !important;
                -webkit-backdrop-filter: none !important;
            }
            body.sidebar-open .sidebar {
                transform: translateX(0) !important;
                z-index: 1060 !important;
            }
            body.sidebar-open .sidebar-backdrop {
                display: block !important;
                opacity: 1 !important;
                pointer-events: auto !important;
            }
            body.sidebar-open {
                overflow: hidden !important;
            }
            .main-content {
                margin-right: 0 !important;
                width: 100% !important;
                padding: 14px 12px !important;
                padding-top: 74px !important; /* مساحة تعويضية للترويسة العلوية */
            }

            /* بطاقات مدمجة وأنيقة لجميع شاشات الأقسام */
            .main-content .card:not(.stat-card) {
                border-radius: 14px !important;
                margin-bottom: 14px !important;
            }
            .main-content .card-body {
                padding: 0.85rem !important;
            }
            .main-content .card-header {
                padding: 0.65rem 0.95rem !important;
            }

            /* ضغط أسطر وخلايا الجداول لتتسع للأعمدة دون اقتصاص */
            .table > :not(caption) > * > * {
                padding: 0.55rem 0.65rem !important;
            }

            /* انسيابية حركة الجداول باللمس */
            .table-responsive {
                -webkit-overflow-scrolling: touch !important;
                border-radius: 12px;
                overflow-x: auto !important;
            }

            /* حماية ضد الاقتصاص أو التمرير الأفقي الشاذ لكامل الصفحة */
            body {
                overflow-x: hidden !important;
                width: 100% !important;
            }

            .btn {
                min-height: 36px;
            }
            .btn-sm {
                padding: 0.25rem 0.55rem !important;
                font-size: 0.8rem !important;
            }
        }

        @media (min-width: 1401px) and (hover: hover) and (pointer: fine) {
            .tablet-topbar {
                display: none !important;
            }
            .sidebar-backdrop {
                display: none !important;
            }
            .sidebar-close-wrapper {
                display: none !important;
            }
            .sidebar {
                transform: none !important;
                width: 250px !important;
            }
            .main-content {
                margin-right: 250px !important;
                width: calc(100% - 250px) !important;
                padding-top: 24px !important;
            }
        }

        /* ===== القائمة الجانبية: تثبيت الإحداثيات والطبقات للشاشات المكتبية الكبيرة ===== */
        @media (min-width: 1401px) and (hover: hover) and (pointer: fine) {
            .sidebar {
                top: 0 !important;
                bottom: 0 !important;
                z-index: 1030 !important;
            }
            html[dir="rtl"] .sidebar,
            html:not([dir="ltr"]) .sidebar {
                right: 0 !important;
                left: auto !important;
            }

            /* ===== دعم الواجهة باللغة الإنجليزية واتجاه LTR للشاشات المكتبية ===== */
            html[dir="ltr"] .sidebar {
                top: 0 !important;
                bottom: 0 !important;
                left: 0 !important;
                right: auto !important;
                z-index: 1030 !important;
                border-right: 1px solid rgba(226, 232, 240, 0.8) !important;
                border-left: none !important;
            }
            html[dir="ltr"] .main-content {
                margin-left: 250px !important;
                margin-right: 0 !important;
                width: calc(100% - 250px) !important;
            }
        }

        /* ===== دعم التابلت والموبايل للغة الإنجليزية LTR ===== */
        @media (max-width: 1400px), (hover: none) and (pointer: coarse) {
            html[dir="ltr"] .sidebar {
                left: 0 !important;
                right: auto !important;
                z-index: 1060 !important;
                transform: translateX(-100%) !important;
                box-shadow: 8px 0 28px rgba(15, 23, 42, 0.3) !important;
                background: #ebf3fe !important;
                backdrop-filter: none !important;
                -webkit-backdrop-filter: none !important;
            }
            html[dir="ltr"] body.sidebar-open .sidebar {
                transform: translateX(0) !important;
                z-index: 1060 !important;
            }
            html[dir="ltr"] .main-content {
                margin-left: 0 !important;
                margin-right: 0 !important;
                width: 100% !important;
            }
        }
        html[dir="ltr"] body {
            text-align: left;
        }
        html[dir="ltr"] .sidebar-user,
        html[dir="ltr"] .sidebar-header {
            text-align: center;
        }
        html[dir="ltr"] .sidebar-section-title.collapsed i.toggle-icon {
            transform: rotate(90deg);
        }

        /* حل جذري لمشكلة تجميد وحجب نوافذ المودل في Bootstrap بسبب backdrop-filter */
        .modal-backdrop {
            display: none !important;
            opacity: 0 !important;
            pointer-events: none !important;
            z-index: -1 !important;
        }
        .modal {
            background: rgba(15, 23, 42, 0.55) !important;
            z-index: 10000 !important;
        }
        .modal-dialog {
            z-index: 10001 !important;
        }
        .modal-content {
            position: relative;
            z-index: 10002 !important;
            pointer-events: auto !important;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
    </style>
    <style>
        /* Loader Overlay Ultra Premium */
        #global-page-loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(15, 23, 42, 0.88);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            z-index: 999999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            opacity: 0;
            pointer-events: none;
            visibility: hidden;
            transition: opacity 0.35s ease-in-out, visibility 0.35s ease-in-out;
        }

        #global-page-loader.active {
            opacity: 1;
            pointer-events: auto;
            visibility: visible;
        }

        /* Top Progress Line */
        .loader-top-bar {
            position: absolute;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            background: linear-gradient(90deg, #3b82f6, #60a5fa, #3b82f6);
            box-shadow: 0 0 10px #3b82f6;
            transition: width 0.4s ease;
        }

        .loader-logo-wrapper {
            position: relative;
            width: 140px;
            height: 140px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Glow Aura Backdrop */
        .loader-glow-aura {
            position: absolute;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.4) 0%, rgba(59, 130, 246, 0) 70%);
            animation: auraPulse 1.8s ease-in-out infinite alternate;
        }

        .loader-spinner-ring {
            position: absolute;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 3px solid transparent;
            border-top-color: #3b82f6;
            border-right-color: #60a5fa;
            animation: loaderSpin 0.9s cubic-bezier(0.68, -0.55, 0.265, 1.55) infinite;
        }

        .loader-spinner-ring-outer {
            position: absolute;
            width: 120%;
            height: 120%;
            border-radius: 50%;
            border: 2px dashed rgba(96, 165, 250, 0.35);
            animation: loaderSpinReverse 3.5s linear infinite;
        }

        .loader-logo-img {
            width: 100px;
            height: 100px;
            object-fit: contain;
            border-radius: 50%;
            background: #ffffff;
            padding: 9px;
            box-shadow: 0 0 30px rgba(59, 130, 246, 0.6);
            z-index: 2;
            animation: logoPulse 1.4s ease-in-out infinite alternate;
        }

        .loader-text-wrapper {
            margin-top: 26px;
            text-align: center;
        }

        .loader-text {
            color: #f8fafc;
            font-size: 1rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-shadow: 0 2px 8px rgba(0, 0, 0, 0.5);
            display: inline-flex;
            align-items: center;
            gap: 2px;
        }

        .loader-dots span {
            animation: dotBlink 1.4s infinite fill-mode: both;
            opacity: 0;
            font-weight: bold;
        }
        .loader-dots span:nth-child(1) { animation-delay: 0.2s; }
        .loader-dots span:nth-child(2) { animation-delay: 0.4s; }
        .loader-dots span:nth-child(3) { animation-delay: 0.6s; }

        @keyframes loaderSpin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @keyframes loaderSpinReverse {
            0% { transform: rotate(360deg); }
            100% { transform: rotate(0deg); }
        }

        @keyframes logoPulse {
            0% { transform: scale(0.92); box-shadow: 0 0 15px rgba(59, 130, 246, 0.4); }
            100% { transform: scale(1.06); box-shadow: 0 0 35px rgba(59, 130, 246, 0.9); }
        }

        @keyframes auraPulse {
            0% { transform: scale(0.8); opacity: 0.3; }
            100% { transform: scale(1.6); opacity: 0.8; }
        }

        @keyframes dotBlink {
            0%, 100% { opacity: 0; }
            50% { opacity: 1; }
        }
    </style>
    @yield('styles')
    @stack('styles')
</head>
<body>
    @php
        $logoFilePath = public_path('images/logo.png');
        if (!file_exists($logoFilePath)) {
            $logoFilePath = public_path('images/logo.jpeg');
        }
        $systemLogoSrc = file_exists($logoFilePath) 
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFilePath)) 
            : asset('images/logo.png');

        $iqFlagFile = public_path('images/flags/iq.svg');
        if (!file_exists($iqFlagFile)) {
            $iqFlagFile = base_path('images/flags/iq.svg');
        }
        $iqFlagSrc = file_exists($iqFlagFile)
            ? 'data:image/svg+xml;base64,' . base64_encode(file_get_contents($iqFlagFile))
            : 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA5MDAgNjAwIiB3aWR0aD0iOTAwIiBoZWlnaHQ9IjYwMCI+CiAgPHJlY3Qgd2lkdGg9IjkwMCIgaGVpZ2h0PSIyMDAiIGZpbGw9IiNjZTExMjYiLz4KICA8cmVjdCB5PSIyMDAiIHdpZHRoPSI5MDAiIGhlaWdodD0iMjAwIiBmaWxsPSIjZmZmZmZmIi8+CiAgPHJlY3QgeT0iNDAwIiB3aWR0aD0iOTAwIiBoZWlnaHQ9IjIwMCIgZmlsbD0iIzAwMDAwMCIvPgogIDx0ZXh0IHg9IjQ1MCIgeT0iMzQ4IiBmb250LWZhbWlseT0iJ0FtaXJpJywgJ1RyYWRpdGlvbmFsIEFyYWJpYycsICdTZWdvZSBVSScsIFRhaG9tYSwgQXJpYWwsIHNhbnMtc2VyaWYiIGZvbnQtd2VpZ2h0PSI5MDAiIGZvbnQtc2l6ZT0iMTI0IiBmaWxsPSIjMDA3YTNkIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkaXJlY3Rpb249InJ0bCI+2KfZhNmE2Ycg2KPZg9io2LE8L3RleHQ+Cjwvc3ZnPg==';

        $gbFlagFile = public_path('images/flags/gb.svg');
        if (!file_exists($gbFlagFile)) {
            $gbFlagFile = base_path('images/flags/gb.svg');
        }
        $gbFlagSrc = file_exists($gbFlagFile)
            ? 'data:image/svg+xml;base64,' . base64_encode(file_get_contents($gbFlagFile))
            : 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2MCAzMCIgd2lkdGg9IjYwIiBoZWlnaHQ9IjMwIj4KICA8Y2xpcFBhdGggaWQ9InMiPgogICAgPHBhdGggZD0iTTAsMCB2MzAgaDYwIHYtMzAgeiIvPgogIDwvY2xpcFBhdGg+CiAgPGNsaXBQYXRoIGlkPSJ0Ij4KICAgIDxwYXRoIGQ9Ik0zMCwxNSBoMzAgdjE1IHogdjE1IGgtMzAgeiBoLTMwIHYtMTUgeiB2LTE1IGgzMCB6Ii8+CiAgPC9jbGlwUGF0aD4KICA8ZyBjbGlwLXBhdGg9InVybCgjcykiPgogICAgPHBhdGggZD0iTTAsMCB2MzAgaDYwIHYtMzAgeiIgZmlsbD0iIzAxMjE2OSIvPgogICAgPHBhdGggZD0iTTAsMCBMNjAsMzAgTTYwLDAgTDAsMzAiIHN0cm9rZT0iI2ZmZmZmZiIgc3Ryb2tlLXdpZHRoPSI2Ii8+CiAgICA8cGF0aCBkPSJNMCwwIEw2MCwzMCBNNjAsMCBMMCwzMCIgY2xpcC1wYXRoPSJ1cmwodHQpIiBzdHJva2U9IiNDODEwMkUiIHN0cm9rZS13aWR0aD0iNCIvPgogICAgPHBhdGggZD0iTTMwLDAgdjMwIE0wLDE1IGg2MCIgc3Ryb2tlPSIjZmZmZmZmIiBzdHJva2Utd2lkdGg9IjEwIi8+CiAgICA8cGF0aCBkPSJNMzAsMCB2MzAgTTAsMTUgaDYwIiBzdHJva2U9IiNDODEwMkUiIHN0cm9rZS13aWR0aD0iNiIvPgogIDwvZz4KPC9zdmc+';
    @endphp

    {{-- Global Page Loader Ultra --}}
    <div id="global-page-loader">
        <div class="loader-top-bar" id="loader-top-bar"></div>
        <div class="loader-logo-wrapper">
            <div class="loader-glow-aura"></div>
            <div class="loader-spinner-ring-outer"></div>
            <div class="loader-spinner-ring"></div>
            <img src="{{ $systemLogoSrc }}" alt="{{ __('جاري التحميل') }}..." class="loader-logo-img">
        </div>
        <div class="loader-text-wrapper">
            <div class="loader-text">
                {{ __('جاري التحميل') }}<span class="loader-dots"><span>.</span><span>.</span><span>.</span></span>
            </div>
        </div>
    </div>

    <!-- شريط الترويسة العلوي للتابلت والموبايل -->
    <header class="tablet-topbar" id="tabletTopbar">
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-primary rounded-circle d-flex align-items-center justify-content-center shadow-sm" id="sidebarToggleBtn" style="width: 42px; height: 42px;" aria-label="{{ __('تبديل القائمة') }}">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
                <img src="{{ $systemLogoSrc }}" alt="MEDIX ERP" style="height: 36px; width: auto; border-radius: 6px;">
                <span class="fw-bold text-primary small">{{ __('نظام المستشفى') }}</span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('lang.switch', app()->getLocale() === 'en' ? 'ar' : 'en') }}" class="btn btn-sm btn-light border rounded-pill px-2.5 py-1 d-inline-flex align-items-center gap-1.5 shadow-xs topbar-lang-toggle" title="{{ app()->getLocale() === 'en' ? 'التحويل للعربية' : 'Switch to English' }}">
                @if(app()->getLocale() === 'en')
                    <img src="{{ $iqFlagSrc }}" data-src="{{ asset('images/flags/iq.svg') }}" alt="العراق" class="flag-icon">
                    <span class="fw-bold small text-dark">عربي</span>
                @else
                    <img src="{{ $gbFlagSrc }}" data-src="{{ asset('images/flags/gb.svg') }}" alt="UK" class="flag-icon">
                    <span class="fw-bold small text-dark">EN</span>
                @endif
            </a>
            @if(Auth::check())
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle rounded-pill px-2.5 py-1.5 small d-none d-sm-inline-flex align-items-center">
                    <i class="fas fa-user-circle me-1"></i> {{ Auth::user()->name }}
                </span>
               <a href="{{ route('logout') }}" class="btn btn-outline-danger btn-sm rounded-circle d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;" title="{{ __('تسجيل الخروج') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            @else
                <a href="{{ route('login') }}" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm">
                    <i class="fas fa-sign-in-alt me-1"></i> {{ __('تسجيل الدخول') }}
                </a>
            @endif
        </div>
    </header>

    <!-- تظليل الخلفية عند فتح القائمة على التابلت -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- محول لغة منسدل مصغر في الزاوية العلوية المعاكسة للقائمة -->
    <div class="dropdown lang-corner-dropdown d-none d-xl-block">
        <button class="btn btn-sm lang-dropdown-btn dropdown-toggle shadow-xs" type="button" id="langCornerDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('تبديل لغة النظام') }}">
            @if(app()->getLocale() === 'en')
                <img src="{{ $gbFlagSrc }}" data-src="{{ asset('images/flags/gb.svg') }}" alt="UK" class="flag-icon">
                <span class="small fw-bold">EN</span>
            @else
                <img src="{{ $iqFlagSrc }}" data-src="{{ asset('images/flags/iq.svg') }}" alt="العراق" class="flag-icon">
                <span class="small fw-bold">عربي</span>
            @endif
        </button>
        <ul class="dropdown-menu lang-dropdown-menu shadow-sm" aria-labelledby="langCornerDropdownBtn">
            <li>
                <a class="dropdown-item {{ app()->getLocale() === 'ar' ? 'active' : '' }}" href="{{ route('lang.switch', 'ar') }}">
                    <img src="{{ $iqFlagSrc }}" data-src="{{ asset('images/flags/iq.svg') }}" alt="العراق" class="flag-icon">
                    <span>عربي (IQ)</span>
                </a>
            </li>
            <li>
                <a class="dropdown-item {{ app()->getLocale() === 'en' ? 'active' : '' }}" href="{{ route('lang.switch', 'en') }}">
                    <img src="{{ $gbFlagSrc }}" data-src="{{ asset('images/flags/gb.svg') }}" alt="UK" class="flag-icon">
                    <span>English (UK)</span>
                </a>
            </li>
        </ul>
    </div>

    <div class="container-fluid">
        <div class="row">
            <!-- الشريط الجانبي -->
            <nav class="sidebar" id="appSidebar">
                <div class="position-sticky pt-0">
                    <!-- زر إغلاق القائمة للتابلت -->
                    <div class="sidebar-close-wrapper justify-content-between align-items-center px-3 pt-3 pb-2 border-bottom border-primary-subtle">
                        <span class="fw-bold text-primary small"><i class="fas fa-bars me-1"></i> {{ __('القائمة الرئيسية') }}</span>
                        <button type="button" class="btn btn-sm btn-light rounded-circle shadow-xs d-flex align-items-center justify-content-center" id="sidebarCloseBtn" style="width: 34px; height: 34px;" aria-label="{{ __('إغلاق القائمة') }}">
                            <i class="fas fa-times text-secondary"></i>
                        </button>
                    </div>
                    <div class="sidebar-header text-center">
                        <div class="logo-badge">
                            <img src="{{ $systemLogoSrc }}" alt="MEDIX ERP" class="img-fluid">
                        </div>
                        <div class="sidebar-user">
                            @if(Auth::check())
                                <div><i class="fas fa-user-circle text-primary me-1"></i> <span>{{ Auth::user()->name }}</span></div>
                                <div class="mt-1">
                                    <a href="{{ route('logout') }}" class="logout-link text-danger" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                                        <i class="fas fa-sign-out-alt"></i> {{ __('تسجيل الخروج') }}
                                    </a>
                                </div>
                            @else
                                <div><i class="fas fa-tv text-primary me-1"></i> <span>{{ __('شاشة عرض عامة') }}</span></div>
                                <div class="mt-1">
                                    <a href="{{ route('login') }}" class="logout-link text-primary fw-bold">
                                        <i class="fas fa-sign-in-alt"></i> {{ __('تسجيل الدخول') }}
                                    </a>
                                </div>
                            @endif
                        </div>
                        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                            @csrf
                        </form>
                    </div>

                    {{-- ===== جرس الإشعارات ===== --}}
                    @php
                        $unreadNotifCount = Auth::check() ? Auth::user()->unreadNotifications()->count() : 0;
                        $latestNotifs     = Auth::check() ? Auth::user()->unreadNotifications()->latest()->take(5)->get() : collect();
                    @endphp
                    <div class="px-3 py-2" style="position:relative;">
                        <div class="d-flex align-items-center justify-content-between"
                             style="background:rgba(59,130,246,0.10);border-radius:12px;padding:8px 14px;cursor:pointer;"
                             id="notifBellToggle">
                            <span style="font-size:.85rem;color:#1d4ed8;font-weight:600;">
                                <i class="fas fa-bell me-1"></i> {{ __('الإشعارات') }}
                            </span>
                            @if($unreadNotifCount > 0)
                                <span class="badge rounded-pill bg-danger" id="notifBadge" style="font-size:.75rem;">
                                    {{ $unreadNotifCount }}
                                </span>
                            @else
                                <span class="badge rounded-pill bg-secondary" id="notifBadge" style="font-size:.75rem;display:none;">0</span>
                            @endif
                        </div>

                        {{-- القائمة المنسدلة --}}
                        <div id="notifDropdown"
                             style="display:none;position:absolute;top:calc(100% - 4px);right:12px;left:12px;
                                    background:#fff;border-radius:14px;box-shadow:0 8px 32px rgba(37,99,235,.18);
                                    z-index:9999;max-height:320px;overflow-y:auto;border:1px solid rgba(96,165,250,.25);">
                            @if($latestNotifs->count())
                                @foreach($latestNotifs as $notif)
                                    @php $nd = is_string($notif->data) ? json_decode($notif->data, true) : $notif->data; @endphp
                                    <div class="notif-item" style="padding:10px 14px;border-bottom:1px solid #f0f4ff;">
                                        <div style="font-size:.82rem;font-weight:700;color:#1e3a8a;">
                                            {{ $nd['title'] ?? __('إشعار') }}
                                        </div>
                                        <div style="font-size:.78rem;color:#475569;margin-top:2px;line-height:1.4;">
                                            {{ Str::limit($nd['message'] ?? '', 70) }}
                                        </div>
                                        <div style="font-size:.72rem;color:#94a3b8;margin-top:4px;">
                                            <i class="fas fa-clock me-1"></i>{{ $notif->created_at->diffForHumans() }}
                                        </div>

                                    </div>
                                @endforeach
                                <div style="padding:8px 14px;text-align:center;">
                                    <a href="{{ route('notifications.index') }}"
                                       style="font-size:.8rem;color:#2563eb;font-weight:600;text-decoration:none;">
                                        {{ __('عرض كل الإشعارات') }}
                                    </a>
                                </div>
                            @else
                                <div style="padding:20px;text-align:center;color:#94a3b8;font-size:.82rem;">
                                    <i class="fas fa-bell-slash mb-2 d-block fa-2x"></i>
                                    {{ __('لا توجد إشعارات جديدة') }}
                                </div>
                            @endif
                        </div>
                    </div>
                    {{-- ===== نهاية جرس الإشعارات ===== --}}

                    <div class="sidebar-item mt-1">
                        @if(auth()->check() && (auth()->user()->hasRole(['الجراح', 'surgeon']) || (auth()->user()->doctor && auth()->user()->doctor->type === 'surgeon') || in_array(auth()->user()->name, ['حساب الجراحين', 'حساب الجراحين العام']) || auth()->user()->email === 'gh@hospital.com'))
                            <a class="nav-link {{ request()->routeIs('surgeon-station.*') ? 'active' : '' }}" href="{{ route('surgeon-station.index') }}">
                                <i class="fas fa-user-md me-2"></i>{{ __('محطة الجراح (الرئيسية)') }}
                            </a>
                        @elseif(auth()->check() && (auth()->user()->hasRole(['التخدير', 'anesthesiologist']) || (auth()->user()->doctor && (auth()->user()->doctor->type === 'anesthesiologist' || auth()->user()->doctor->type === 'anesthesia')) || in_array(auth()->user()->name, ['حساب أطباء التخدير', 'حساب اطباء التخدير', 'جساب اطباء التخدير', 'حساب التخدير']) || auth()->user()->email === 'anth@hospital.com'))
                            <a class="nav-link {{ request()->routeIs('anesthesia-station.*') ? 'active' : '' }}" href="{{ route('anesthesia-station.index') }}">
                                <i class="fas fa-syringe me-2"></i>{{ __('محطة التخدير (الرئيسية)') }}
                            </a>
                        @elseif(auth()->check() && auth()->user()->hasRole('doctor'))
                            <a class="nav-link {{ request()->routeIs('doctor.visits.*') ? 'active' : '' }}" href="{{ route('doctor.visits.index') }}">
                                <i class="fas fa-stethoscope me-2"></i>{{ __('عيادتي وزيارات المرضى') }}
                            </a>
                        @elseif(auth()->check() && auth()->user()->hasRole('thaman'))
                            <a class="nav-link {{ request()->routeIs('patients.*') ? 'active' : '' }}" href="{{ route('patients.index') }}">
                                <i class="fas fa-user-injured me-2"></i>{{ __('سجل وملفات المرضى') }}
                            </a>
                        @else
                            <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
                                <i class="fas fa-home me-2"></i>{{ __('الرئيسية') }}
                            </a>
                        @endif
                    </div>


                    <!-- روابط ثابتة حسب الصلاحيات -->
                        
                        <!-- قسم إدارة المرضى والاستعلامات -->
                        @canany(['view patients', 'view inquiries', 'view patient history', 'view occupancy'])
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title collapsed" data-bs-toggle="collapse" data-bs-target="#patientMgmtSection" aria-expanded="false">
                            <span><i class="fas fa-concierge-bell"></i> {{ __('إدارة المرضى والاستعلامات') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section" id="patientMgmtSection">
                        @can('view patients')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('patients.*') ? 'active' : '' }}" href="{{ route('patients.index') }}">
                                <i class="fas fa-user-injured"></i><span> {{ __('المرضى') }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('view inquiries')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inquiry.create') ? 'active' : '' }}" href="{{ route('inquiry.create') }}">
                                <i class="fas fa-concierge-bell"></i><span> {{ __('الاستعلامات (طلب جديد)') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inquiry.index') || request()->routeIs('inquiry.show') ? 'active' : '' }}" href="{{ route('inquiry.index') }}">
                                <i class="fas fa-clipboard-list"></i><span> {{ __('لوحة التحويلات والإحالات') }}</span>
                                <span class="badge bg-secondary ms-2">{{ $pendingRequestsCount }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('view patient history')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inquiry.patients.history') ? 'active' : '' }}" href="{{ route('inquiry.patients.history') }}">
                                <i class="fas fa-folder-open"></i><span> {{ __('سجل وأرشيف المرضى') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view occupancy')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inquiry.occupancy') ? 'active' : '' }}" href="{{ route('inquiry.occupancy') }}">
                                <i class="fas fa-bed"></i><span> {{ __('المرضى المقيمين') }}</span>
                            </a>
                        </li>
                        @endcan

                        @canany(['view bed reservations', 'create bed reservations'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('bed-reservations.*') ? 'active' : '' }}" href="{{ route('bed-reservations.index') }}">
                                <i class="fas fa-procedures text-info"></i><span> {{ __('حجز وسجل الرقود السريري') }}</span>
                            </a>
                        </li>
                        @endcanany
                        </div> <!-- end patientMgmtSection -->
                        @endcanany

                        <!-- قسم الصندوق والكاشير -->
                        @canany(['view cashier', 'view cashier surgeries', 'view cashier reports', 'void payment receipt'])
                        @php
                            $isCashierSectionActive = request()->routeIs('cashier.index') || 
                                                      request()->routeIs('cashier.payment.*') || 
                                                      request()->routeIs('cashier.payments.void.*') || 
                                                      request()->routeIs('cashier.receipt*') ||
                                                      request()->routeIs('cashier.surgeries.*') ||
                                                      request()->routeIs('cashier.report');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isCashierSectionActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#cashierSection" aria-expanded="{{ $isCashierSectionActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-cash-register"></i> {{ __('الصندوق والكاشير') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isCashierSectionActive ? 'show' : '' }}" id="cashierSection">
                        @can('view cashier')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('cashier.index') || request()->routeIs('cashier.payment.*') || request()->routeIs('cashier.receipt*') ? 'active' : '' }}" href="{{ route('cashier.index') }}">
                                <i class="fas fa-cash-register"></i><span> {{ __('لوحة الكاشير العامة') }}</span>
                                @php
                                    $pendingPayments = \App\Models\Appointment::where('payment_status', 'pending')
                                        ->whereIn('status', ['scheduled', 'confirmed'])
                                        ->count();
                                @endphp
                                @if($pendingPayments > 0)
                                    <span class="badge bg-warning ms-2">{{ $pendingPayments }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                        @can('view cashier surgeries')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('cashier.surgeries.*') ? 'active' : '' }}" href="{{ route('cashier.surgeries.index') }}">
                                <i class="fas fa-procedures text-danger"></i><span> {{ __('كاشير العمليات') }}</span>
                                @php
                                    $pendingSurgeryPayments = \App\Models\Surgery::whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                                        ->where(function ($sq) {
                                            $sq->whereIn('payment_status', ['pending', 'partial', 'partially_paid'])
                                                ->orWhere('billing_status', 'pending_review')
                                                ->orWhereHas('labTests', fn ($lq) => $lq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'))
                                                ->orWhereHas('radiologyTests', fn ($rq) => $rq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'))
                                                ->orWhereHas('extraServices', fn ($eq) => $eq->where('payment_status', '!=', 'paid'))
                                                ->orWhereHas('consultations', fn ($cq) => $cq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'));
                                        })
                                        ->count();
                                @endphp
                                @if($pendingSurgeryPayments > 0)
                                    <span class="badge bg-danger ms-2">{{ $pendingSurgeryPayments }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                        @can('view cashier reports')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('cashier.report') ? 'active' : '' }}" href="{{ route('cashier.report') }}">
                                <i class="fas fa-file-invoice-dollar text-success"></i><span> {{ __('تقرير ومدفوعات الصندوق') }}</span>
                            </a>
                        </li>
                        @endcan
                        @canany(['void payment receipt', 'view cashier reports'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('cashier.payments.void.logs') ? 'active' : '' }}" href="{{ route('cashier.payments.void.logs') }}">
                                <i class="fas fa-shield-alt text-danger"></i><span> {{ __('تدقيق الوصولات الملغاة') }}</span>
                            </a>
                        </li>
                        @endcanany
                        </div> <!-- end cashierSection -->
                        @endcanany

                        <!-- قسم الحسابات العامة والمالية الموحد -->
                        @canany([
                            'review surgery prices', 
                            'manage health insurance', 
                            'view insurance claims',
                            'manage doctor commissions',
                            'view consultant financial movements', 
                            'view account statements', 
                            'view doctor accounts', 
                            'view emergency analytics', 
                            'view emergency financial movements', 
                            'view emergency statements', 
                            'view emergency doctor accounts', 
                            'view diagnostic analytics',
                            'view nicu analytics',
                            'view nicu financial movements',
                            'view nicu statements',
                            'view nicu doctor accounts'
                        ])
                        @php
                            $isSurgeryReviewActive = request()->routeIs('accountant.surgeries.*');
                            $isInsuranceActive = request()->routeIs('health-insurance-categories.*') || request()->routeIs('insurance.claims.*');
                            $isConsultantAccountsActive = request()->routeIs('admin.doctor-commission-settings.*') ||
                                                   request()->routeIs('consultant-availability.financial-movements') ||
                                                   request()->routeIs('cashier.statements') ||
                                                   request()->routeIs('consultant-availability.doctor-accounts');
                            $isEmergencyAccountsActive = request()->routeIs('accountant.emergency.analytics') ||
                                                 request()->routeIs('accountant.emergency.referrals-stats') ||
                                                 request()->routeIs('cashier.emergency.financial-movements') ||
                                                 request()->routeIs('cashier.emergency.statements') ||
                                                 request()->routeIs('cashier.emergency.doctor-accounts') ||
                                                 request()->routeIs('cashier.emergency.doctor-account');
                            $isDiagnosticsAccountsActive = request()->routeIs('accountant.diagnostics.*');
                            $isNicuAccountsActive = request()->routeIs('accountant.nicu.analytics') ||
                                                 request()->routeIs('cashier.nicu.financial-movements') ||
                                                 request()->routeIs('cashier.nicu.statements') ||
                                                 request()->routeIs('cashier.nicu.doctor-accounts') ||
                                                 request()->routeIs('cashier.nicu.doctor-account');
                            $isCcuAccountsActive = request()->routeIs('accountant.ccu.analytics') ||
                                                request()->routeIs('cashier.ccu.*');
                            $isTreasuryActive = request()->routeIs('treasury.*');
                            $isAccountingModuleActive = request()->routeIs('accounting.*');
                            $isAccountingSectionActive = $isTreasuryActive || $isAccountingModuleActive || $isSurgeryReviewActive || $isInsuranceActive || $isConsultantAccountsActive || $isEmergencyAccountsActive || $isDiagnosticsAccountsActive || $isNicuAccountsActive || $isCcuAccountsActive;
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isAccountingSectionActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#unifiedAccountingSection" aria-expanded="{{ $isAccountingSectionActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-file-invoice-dollar"></i> {{ __('الحسابات العامة والمالية') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isAccountingSectionActive ? 'show' : '' }}" id="unifiedAccountingSection">
                        <li class="nav-item">
                            <a class="nav-link {{ $isAccountingModuleActive ? 'active' : '' }}" href="{{ route('accounting.chart.index') }}">
                                <i class="fas fa-balance-scale text-primary"></i><span class="fw-bold"> المنظومة المالية (MedFinance IFRS)</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('accounting.staff-settlements.*') ? 'active' : '' }}" href="{{ route('accounting.staff-settlements.index') }}">
                                <i class="fas fa-user-md text-info"></i><span class="fw-bold"> {{ __('تسوية وكشوفات الكوادر الطبية') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('accounting.companies.*') ? 'active' : '' }}" href="{{ route('accounting.companies.index') }}">
                                <i class="fas fa-building text-success"></i><span class="fw-bold"> {{ __('واجهة الشركات (232142)') }}</span>
                            </a>
                        </li>
                        @can('view account statements')
                        <li class="nav-item">
                            <a class="nav-link {{ $isTreasuryActive ? 'active' : '' }}" href="{{ route('treasury.index') }}">
                                <i class="fas fa-vault text-warning"></i><span class="fw-bold"> {{ __('خزينة المستشفى والمصروفات') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('review surgery prices')
                        <li class="nav-item">
                            <a class="nav-link {{ $isSurgeryReviewActive ? 'active' : '' }}" href="{{ route('accountant.surgeries.index') }}">
                                <i class="fas fa-calculator text-primary"></i><span> {{ __('مراجعة أسعار العمليات') }}</span>
                                @php
                                     $hasDevicesBillingCol = \Illuminate\Support\Facades\Schema::hasColumn('surgeries', 'devices_billing_status');
                                     $pendingPriceReviews = \App\Models\Surgery::where(function ($rq) use ($hasDevicesBillingCol) {
                                         $rq->where('billing_status', 'pending_review');
                                         if ($hasDevicesBillingCol) {
                                             $rq->orWhere('devices_billing_status', 'pending_review');
                                         }
                                     })->count();
                                @endphp
                                @if($pendingPriceReviews > 0)
                                    <span class="badge bg-warning text-dark ms-2">{{ $pendingPriceReviews }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan

                        @canany(['manage health insurance', 'view insurance claims'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('insurance.claims.*') ? 'active' : '' }}" href="{{ route('insurance.claims.index') }}">
                                <i class="fas fa-file-medical-alt text-primary"></i><span class="fw-bold"> {{ __('مطالبات وسجلات الضمان') }}</span>
                            </a>
                        </li>
                        @endcanany

                        @can('manage health insurance')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('health-insurance-categories.*') ? 'active' : '' }}" href="{{ route('health-insurance-categories.index') }}">
                                <i class="fas fa-shield-alt text-info"></i><span> {{ __('نسب استقطاع الضمان') }}</span>
                            </a>
                        </li>
                        @endcan

                        <!-- القسم الفرعي: الاستشارية والعيادات -->
                        @canany(['manage doctor commissions', 'view consultant financial movements', 'view account statements', 'view doctor accounts'])
                        <div class="sidebar-section-title {{ $isConsultantAccountsActive ? '' : 'collapsed' }} py-1 px-3 mt-2 ms-2" data-bs-toggle="collapse" data-bs-target="#consultantSubSection" aria-expanded="{{ $isConsultantAccountsActive ? 'true' : 'false' }}" style="font-size: 0.8rem; background: rgba(59, 130, 246, 0.05); border-radius: 4px; cursor: pointer;">
                            <span><i class="fas fa-clinic-medical me-1"></i> {{ __('حسابات الاستشارية') }}</span>
                            <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="collapse {{ $isConsultantAccountsActive ? 'show' : '' }} ps-2" id="consultantSubSection">
                            @can('manage doctor commissions')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('admin.doctor-commission-settings.*') ? 'active' : '' }}" href="{{ route('admin.doctor-commission-settings.index') }}">
                                    <i class="fas fa-file-invoice-dollar"></i><span> {{ __('إعدادات العمولات') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view consultant financial movements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('consultant-availability.financial-movements') ? 'active' : '' }}" href="{{ route('consultant-availability.financial-movements') }}">
                                    <i class="fas fa-money-bill-wave"></i><span> {{ __('الحركات المالية') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view account statements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.statements') ? 'active' : '' }}" href="{{ route('cashier.statements') }}">
                                    <i class="fas fa-file-invoice-dollar"></i><span> {{ __('كشوفات الحسابات') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view doctor accounts')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('consultant-availability.doctor-accounts') ? 'active' : '' }}" href="{{ route('consultant-availability.doctor-accounts') }}">
                                    <i class="fas fa-wallet"></i><span> {{ __('حسابات الأطباء') }}</span>
                                </a>
                            </li>
                            @endcan
                        </div>
                        @endcanany

                        <!-- القسم الفرعي: الطوارئ -->
                        @canany(['view emergency analytics', 'view emergency financial movements', 'view emergency statements', 'view emergency doctor accounts'])
                        <div class="sidebar-section-title {{ $isEmergencyAccountsActive ? '' : 'collapsed' }} py-1 px-3 mt-3 ms-2" data-bs-toggle="collapse" data-bs-target="#emergencySubSection" aria-expanded="{{ $isEmergencyAccountsActive ? 'true' : 'false' }}" style="font-size: 0.8rem; background: rgba(220, 53, 69, 0.05); color: #dc3545; border-radius: 4px; cursor: pointer;">
                            <span><i class="fas fa-ambulance me-1"></i> {{ __('حسابات الطوارئ') }}</span>
                            <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="collapse {{ $isEmergencyAccountsActive ? 'show' : '' }} ps-2" id="emergencySubSection">
                            @can('view emergency analytics')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('accountant.emergency.analytics') ? 'active' : '' }}" href="{{ route('accountant.emergency.analytics') }}">
                                    <i class="fas fa-chart-bar text-danger"></i><span> {{ __('تحليلات إحصاءات الطوارئ') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('accountant.emergency.referrals-stats') ? 'active' : '' }}" href="{{ route('accountant.emergency.referrals-stats') }}">
                                    <i class="fas fa-exchange-alt text-danger"></i><span> {{ __('إحصائية تحويلات الطوارئ') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view emergency financial movements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.emergency.financial-movements') ? 'active' : '' }}" href="{{ route('cashier.emergency.financial-movements') }}">
                                    <i class="fas fa-money-bill-wave text-danger"></i><span> {{ __('الحركات المالية للطوارئ') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view emergency statements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.emergency.statements') ? 'active' : '' }}" href="{{ route('cashier.emergency.statements') }}">
                                    <i class="fas fa-file-invoice-dollar text-danger"></i><span> {{ __('كشوفات الطوارئ') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view emergency doctor accounts')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.emergency.doctor-accounts') || request()->routeIs('cashier.emergency.doctor-account') ? 'active' : '' }}" href="{{ route('cashier.emergency.doctor-accounts') }}">
                                    <i class="fas fa-wallet text-danger"></i><span> {{ __('حسابات أطباء الطوارئ') }}</span>
                                </a>
                            </li>
                            @endcan
                        </div>
                        @endcanany

                        <!-- القسم الفرعي: التشخيص (المختبر والأشعة والمفراس والإيكو) -->
                        @can('view diagnostic analytics')
                        <div class="sidebar-section-title {{ $isDiagnosticsAccountsActive ? '' : 'collapsed' }} py-1 px-3 mt-3 ms-2" data-bs-toggle="collapse" data-bs-target="#diagnosticsSubSection" aria-expanded="{{ $isDiagnosticsAccountsActive ? 'true' : 'false' }}" style="font-size: 0.8rem; background: rgba(16, 185, 129, 0.05); color: #10b981; border-radius: 4px; cursor: pointer;">
                            <span><i class="fas fa-microscope me-1"></i> {{ __('حسابات المختبر والأشعّة') }}</span>
                            <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="collapse {{ $isDiagnosticsAccountsActive ? 'show' : '' }} ps-2" id="diagnosticsSubSection">
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('accountant.diagnostics.analytics') ? 'active' : '' }}" href="{{ route('accountant.diagnostics.analytics') }}">
                                    <i class="fas fa-chart-line text-success"></i><span> {{ __('تحليلات المختبر والأشعة والمفراس') }}</span>
                                </a>
                            </li>
                        </div>
                        @endcan

                        <!-- القسم الفرعي: الخدج والحاضنات -->
                        @canany(['view nicu analytics', 'view nicu financial movements', 'view nicu statements', 'view nicu doctor accounts'])
                        <div class="sidebar-section-title {{ $isNicuAccountsActive ? '' : 'collapsed' }} py-1 px-3 mt-3 ms-2" data-bs-toggle="collapse" data-bs-target="#nicuAccountingSubSection" aria-expanded="{{ $isNicuAccountsActive ? 'true' : 'false' }}" style="font-size: 0.8rem; background: rgba(13, 202, 240, 0.05); color: #0dcaf0; border-radius: 4px; cursor: pointer;">
                            <span><i class="fas fa-baby me-1"></i> {{ __('حسابات الخدج والحاضنات') }}</span>
                            <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="collapse {{ $isNicuAccountsActive ? 'show' : '' }} ps-2" id="nicuAccountingSubSection">
                            @can('view nicu analytics')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('accountant.nicu.analytics') ? 'active' : '' }}" href="{{ route('accountant.nicu.analytics') }}">
                                    <i class="fas fa-chart-bar text-info"></i><span> {{ __('تحليلات إحصاءات الخدج') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view nicu financial movements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.nicu.financial-movements') ? 'active' : '' }}" href="{{ route('cashier.nicu.financial-movements') }}">
                                    <i class="fas fa-money-bill-wave text-info"></i><span> {{ __('الحركات المالية للخدج') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view nicu statements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.nicu.statements') ? 'active' : '' }}" href="{{ route('cashier.nicu.statements') }}">
                                    <i class="fas fa-file-invoice-dollar text-info"></i><span> {{ __('كشوفات الخدج') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view nicu doctor accounts')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.nicu.doctor-accounts') || request()->routeIs('cashier.nicu.doctor-account') ? 'active' : '' }}" href="{{ route('cashier.nicu.doctor-accounts') }}">
                                    <i class="fas fa-wallet text-info"></i><span> {{ __('حسابات أطباء الخدج') }}</span>
                                </a>
                            </li>
                            @endcan
                        </div>
                        @endcanany

                        <!-- القسم الفرعي: العناية المركزة للكبار (CCU) -->
                        @canany(['view ccu analytics', 'view ccu financial movements', 'view ccu statements', 'manage ccu services'])
                        <div class="sidebar-section-title {{ $isCcuAccountsActive ? '' : 'collapsed' }} py-1 px-3 mt-3 ms-2" data-bs-toggle="collapse" data-bs-target="#ccuAccountingSubSection" aria-expanded="{{ $isCcuAccountsActive ? 'true' : 'false' }}" style="font-size: 0.8rem; background: rgba(220, 53, 69, 0.05); color: #dc3545; border-radius: 4px; cursor: pointer;">
                            <span><i class="fas fa-heartbeat me-1"></i> {{ __('حسابات العناية المركزة (CCU)') }}</span>
                            <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="collapse {{ $isCcuAccountsActive ? 'show' : '' }} ps-2" id="ccuAccountingSubSection">
                            @can('view ccu analytics')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('accountant.ccu.analytics') ? 'active' : '' }}" href="{{ route('accountant.ccu.analytics') }}">
                                    <i class="fas fa-chart-pie text-danger"></i><span> {{ __('تحليلات وإحصاءات CCU') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view ccu financial movements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.ccu.financial-movements') ? 'active' : '' }}" href="{{ route('cashier.ccu.financial-movements') }}">
                                    <i class="fas fa-money-bill-wave text-danger"></i><span> {{ __('الحركات المالية لـ CCU') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view ccu statements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.ccu.statements') ? 'active' : '' }}" href="{{ route('cashier.ccu.statements') }}">
                                    <i class="fas fa-file-invoice-dollar text-danger"></i><span> {{ __('كشوفات ومطالبات CCU') }}</span>
                                </a>
                            </li>
                            @endcan
                        </div>
                        @endcanany
                        </div> <!-- end unifiedAccountingSection -->
                        @endcanany

                

                        <!-- قسم الطوارئ -->
                        @canany(['view emergencies', 'create emergencies', 'edit emergencies', 'manage emergency vitals', 'manage emergency services', 'manage emergency store'])
                        @php
                            $isEmergencyActive = request()->routeIs('emergency.*') || request()->routeIs('emergency-services.*') || request()->routeIs('emergency-store.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isEmergencyActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#emergencySection" aria-expanded="{{ $isEmergencyActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-ambulance"></i> {{ __('الطوارئ') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isEmergencyActive ? 'show' : '' }}" id="emergencySection">
                        @can('view emergencies')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('emergency.index') ? 'active' : '' }}" href="{{ route('emergency.index') }}">
                                <i class="fas fa-list"></i><span> {{ __('حالات الطوارئ') }}</span>
                                @php
                                    $criticalEmergencies = \App\Models\Emergency::where('priority', 'critical')
                                        ->whereNotIn('status', ['discharged', 'transferred'])
                                        ->count();
                                @endphp
                                @if($criticalEmergencies > 0)
                                    <span class="badge bg-danger ms-2">{{ $criticalEmergencies }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                      
                        @can('create emergencies')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('emergency.create') ? 'active' : '' }}" href="{{ route('emergency.create') }}">
                                <i class="fas fa-plus"></i><span> {{ __('إضافة حالة طوارئ') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('manage emergency services')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('emergency-services.*') ? 'active' : '' }}" href="{{ route('emergency-services.index') }}">
                                <i class="fas fa-hand-holding-medical"></i><span> {{ __('خدمات الطوارئ') }}</span>
                            </a>
                        </li>
                        @endcan

                        @canany(['manage emergency store', 'manage inventory'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('emergency-store.*') ? 'active' : '' }}" href="{{ route('emergency-store.index') }}">
                                <i class="fas fa-boxes text-danger"></i><span> {{ __('مخزن وعُهدة الطوارئ') }}</span>
                            </a>
                        </li>
                        @endcanany
                        </div>
                        @endcanany

                        <!-- قسم الأطباء والعيادات -->
                        @canany(['view doctors', 'view departments', 'manage own visits', 'manage consultant availability', 'view visits', 'view medicine groups', 'view lab test groups'])
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ request()->routeIs('doctors.*') || request()->routeIs('departments.*') || request()->routeIs('consultant-availability.*') || request()->routeIs('doctor.visits.*') || request()->routeIs('visits.*') || request()->routeIs('medicine-groups.*') || request()->routeIs('lab-tests.groups.*') ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#doctorSection" aria-expanded="{{ request()->routeIs('doctors.*') || request()->routeIs('departments.*') || request()->routeIs('consultant-availability.*') || request()->routeIs('doctor.visits.*') || request()->routeIs('visits.*') || request()->routeIs('medicine-groups.*') || request()->routeIs('lab-tests.groups.*') ? 'true' : 'false' }}">
                            <span><i class="fas fa-stethoscope"></i> {{ __('الأطباء والعيادات') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ request()->routeIs('doctors.*') || request()->routeIs('departments.*') || request()->routeIs('consultant-availability.*') || request()->routeIs('doctor.visits.*') || request()->routeIs('visits.*') || request()->routeIs('medicine-groups.*') || request()->routeIs('lab-tests.groups.*') ? 'show' : '' }}" id="doctorSection">

                        @can('view doctors')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('doctors.*') ? 'active' : '' }}" href="{{ route('doctors.index') }}">
                                <i class="fas fa-user-md"></i><span> {{ __('الأطباء') }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('view departments')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('departments.*') ? 'active' : '' }}" href="{{ route('departments.admin') }}">
                                <i class="fas fa-clinic-medical"></i><span> {{ __('العيادات') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('manage consultant availability')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('consultant-availability.index') ? 'active' : '' }}" href="{{ route('consultant-availability.index') }}">
                                <i class="fas fa-calendar-check"></i><span> {{ __('توفر الأطباء الاستشاريين') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('queue.all.display') ? 'active' : '' }}" href="{{ route('queue.all.display') }}" target="_blank">
                                <i class="fas fa-tv"></i><span> {{ __('شاشة طابور الانتظار') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('manage own visits')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('doctor.visits.*') ? 'active' : '' }}" href="{{ route('doctor.visits.index') }}">
                                <i class="fas fa-user-md"></i><span> {{ __('زياراتي') }}</span>
                                <span class="badge bg-secondary ms-2">{{ $doctorIncompleteVisits }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view medicine groups')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('medicine-groups.*') ? 'active' : '' }}" href="{{ route('medicine-groups.index') }}">
                                <i class="fas fa-pills"></i><span> {{ __('مجموعات الأدوية المفضلة') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view lab test groups')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab-tests.groups.*') ? 'active' : '' }}" href="{{ route('lab-tests.groups.index') }}">
                                <i class="fas fa-vials"></i><span> {{ __('مجموعات التحاليل المفضلة') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view visits')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('visits.*') ? 'active' : '' }}" href="{{ route('visits.index') }}">
                                <i class="fas fa-file-medical"></i><span> {{ __('سجل الزيارات العام') }}</span>
                            </a>
                        </li>
                        @endcan

                        </div>
                        @endcanany

                        <!-- قسم العمليات الجراحية -->
                        @canany(['view surgeries', 'create surgeries', 'manage rooms', 'manage surgery waiting list', 'manage surgery tab permissions', 'view resident station', 'view operation theater station', 'view surgeon station', 'view anesthesia station', 'view nursing station', 'view medical devices', 'manage surgery store'])
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title collapsed" data-bs-toggle="collapse" data-bs-target="#surgerySection" aria-expanded="false">
                            <span><i class="fas fa-procedures"></i> {{ __('العمليات الجراحية') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section" id="surgerySection">

                        @can('view surgeries')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgeries.*') && !request()->routeIs('surgeries.waiting') ? 'active' : '' }}" href="{{ route('surgeries.index') }}">
                                <i class="fas fa-procedures"></i><span> {{ __('جدول وسجل العمليات') }}</span>
                                <span class="badge bg-secondary ms-2">{{ $pendingSurgeries }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('manage surgery waiting list')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgeries.waiting') ? 'active' : '' }}" href="{{ route('surgeries.waiting') }}">
                                <i class="fas fa-clock"></i><span> {{ __('قائمة انتظار العمليات') }}</span>
                                @if($waitingSurgeries > 0)
                                <span class="badge bg-warning ms-2">{{ $waitingSurgeries }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                        @can('manage surgery tab permissions')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgery-stations.tab-settings.*') ? 'active' : '' }}" href="{{ route('surgery-stations.tab-settings.index') }}">
                                <i class="fas fa-sliders-h text-warning"></i><span> {{ __('صلاحيات تبويبات المحطة') }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('view surgical operations')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgical-operations.*') ? 'active' : '' }}" href="{{ route('surgical-operations.index') }}">
                                <i class="fas fa-cogs"></i><span> {{ __('أنواع العمليات') }}</span>
                            </a>
                        </li>
                        @endcan
                        @if(auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('edit surgeries') || auth()->user()->can('view surgeon station') || auth()->user()->can('manage surgical operations'))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('operative-report-templates.*') ? 'active' : '' }}" href="{{ route('operative-report-templates.index') }}">
                                <i class="fas fa-file-medical-alt text-primary"></i><span> {{ __('قوالب التشخيص الجراحي') }}</span>
                            </a>
                        </li>
                        @endif
                        @canany(['view surgical assistants', 'manage surgical assistants'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgical-assistants.*') ? 'active' : '' }}" href="{{ route('surgical-assistants.index') }}">
                                <i class="fas fa-hands-helping text-info"></i><span> {{ __('مساعدو الجراحين') }}</span>
                            </a>
                        </li>
                        @endcanany
                        @can('view medical devices')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('medical-devices.*') ? 'active' : '' }}" href="{{ route('medical-devices.index') }}">
                                <i class="fas fa-stethoscope"></i><span> {{ __('الأجهزة الطبية') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view resident station')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('resident-station.*') ? 'active' : '' }}" href="{{ route('resident-station.index') }}">
                                <i class="fas fa-user-graduate"></i><span> {{ __('محطة المقيم') }}</span>
                                @if($residentStationCount > 0)
                                    <span class="badge bg-primary ms-2">{{ $residentStationCount }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                        

                        
                        @can('view surgeon station')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgeon-station.*') ? 'active' : '' }}" href="{{ route('surgeon-station.index') }}">
                                <i class="fas fa-user-md"></i><span> {{ __('محطة الجراح') }}</span>
                                @if($surgeonStationCount > 0)
                                    <span class="badge bg-info ms-2">{{ $surgeonStationCount }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                        
                        @can('view anesthesia station')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('anesthesia-station.*') ? 'active' : '' }}" href="{{ route('anesthesia-station.index') }}">
                                <i class="fas fa-syringe"></i><span> {{ __('محطة التخدير') }}</span>
                                @if($anesthesiaStationCount > 0)
                                    <span class="badge bg-warning ms-2">{{ $anesthesiaStationCount }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan

                        @can('view nursing station')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('nursing-station.*') ? 'active' : '' }}" href="{{ route('nursing-station.index') }}">
                                <i class="fas fa-user-nurse"></i><span> {{ __('محطة التمريض') }}</span>
                                @if($nursingStationCount > 0)
                                    <span class="badge bg-success ms-2">{{ $nursingStationCount }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan

                        @if(auth()->check() && (auth()->user()->can('manage nurse availability') || auth()->user()->hasRole(['admin', 'head_nurse', 'hospital_admin'])))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('nurse-availability.*') ? 'active' : '' }}" href="{{ route('nurse-availability.index') }}">
                                <i class="fas fa-clipboard-user text-info"></i><span> {{ __('جدول دوام وتوفر التمريض') }}</span>
                            </a>
                        </li>
                        @endif

                        @if(auth()->check() && (auth()->user()->can('manage nursing sub stores') || auth()->user()->hasRole(['admin', 'head_nurse', 'admin-hsop', 'hospital_admin', 'super_admin'])))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('nursing-sub-stores.*') ? 'active' : '' }}" href="{{ route('nursing-sub-stores.index') }}">
                                <i class="fas fa-boxes-stacked text-warning"></i><span> {{ __('رقابة مخازن وعُهد التمريض') }}</span>
                            </a>
                        </li>
                        @endif

                        @if(auth()->check() && (auth()->user()->can('manage surgery store') || auth()->user()->hasRole(['admin', 'surgery_staff', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->role === 'surgery_staff'))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('surgery-store.*') ? 'active' : '' }}" href="{{ route('surgery-store.index') }}">
                                <i class="fas fa-warehouse text-primary"></i><span> {{ __('مخزن وعُهد صالات العمليات') }}</span>
                            </a>
                        </li>
                        @endif

                        @can('manage rooms')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('rooms.*') ? 'active' : '' }}" href="{{ route('rooms.index') }}">
                                <i class="fas fa-bed text-danger"></i><span> {{ __('إدارة الغرف') }}</span>
                            </a>
                        </li>
                        @endcan

                        </div>
                        @endcanany

                        <!-- قسم الخدج والحاضنات (NICU) -->
                        @canany(['view incubator reservations', 'manage incubator reservations', 'create incubator reservations', 'view nicu delivery radar', 'manage nicu delivery observations', 'manage nicu store'])
                        @php
                            $isNicuActive = request()->routeIs('nicu.*') || request()->routeIs('nicu-store.*') || request()->routeIs('incubators.*') || request()->routeIs('incubator-reservations.*') || (request()->routeIs('medicine-groups.*') && request('department') === 'nicu');
                            $occupiedNicuCount = 0;
                            if (\Illuminate\Support\Facades\Schema::hasTable('incubators')) {
                                $occupiedNicuCount = \App\Models\Incubator::where('status', 'occupied')->count();
                            }
                            $activeNicuObsCount = 0;
                            if (\Illuminate\Support\Facades\Schema::hasTable('nicu_delivery_observations')) {
                                $activeNicuObsCount = \App\Models\NicuDeliveryObservation::whereIn('status', [
                                    \App\Models\NicuDeliveryObservation::STATUS_UNDER_OBSERVATION,
                                    \App\Models\NicuDeliveryObservation::STATUS_READY_FOR_HANDOVER,
                                    \App\Models\NicuDeliveryObservation::STATUS_PARTIAL,
                                ])->count();
                            }
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isNicuActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#nicuSection" aria-expanded="{{ $isNicuActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-baby text-info"></i> {{ __('الخدج والحاضنات') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isNicuActive ? 'show' : '' }}" id="nicuSection">
                            @if(auth()->user()->can('view incubator reservations') || auth()->user()->hasAnyRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('nicu.index') ? 'active' : '' }}" href="{{ route('nicu.index') }}">
                                    <i class="fas fa-th-large text-primary"></i><span> {{ __('لوحة الحاضنات اللحظية') }}</span>
                                    @if($occupiedNicuCount > 0)
                                        <span class="badge bg-danger ms-auto">{{ $occupiedNicuCount }} {{ __('مشغولة') }}</span>
                                    @endif
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('view nicu delivery radar') || auth()->user()->hasAnyRole(['nicu_doctor', 'nicu_nurse', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('nicu.delivery-radar.*') ? 'active' : '' }}" href="{{ route('nicu.delivery-radar.index') }}">
                                    <i class="fas fa-satellite-dish text-danger"></i><span> {{ __('رادار صالات العمليات والولادة') }}</span>
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('manage nicu delivery observations') || auth()->user()->can('view nicu delivery radar') || auth()->user()->hasAnyRole(['nicu_nurse', 'nicu_doctor', 'nicu_staff', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('nicu.observations.*') ? 'active' : '' }}" href="{{ route('nicu.observations.index') }}">
                                    <i class="fas fa-stopwatch text-warning"></i><span> {{ __('معاينات الوليد الحية') }}</span>
                                    @if($activeNicuObsCount > 0)
                                        <span class="badge bg-warning text-dark ms-auto">{{ $activeNicuObsCount }}</span>
                                    @endif
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('create incubator reservations') || auth()->user()->can('manage incubator reservations') || auth()->user()->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('incubator-reservations.create') ? 'active' : '' }}" href="{{ route('incubator-reservations.create') }}">
                                    <i class="fas fa-plus-circle text-success"></i><span> {{ __('حجز ودخول خديج جديد') }}</span>
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('view incubator reservations') || auth()->user()->can('manage incubator reservations') || auth()->user()->hasAnyRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ (request()->routeIs('nicu.reservations.*') || request()->routeIs('incubator-reservations.index')) && request('view') !== 'archived' ? 'active' : '' }}" href="{{ route('nicu.reservations.index') }}">
                                    <i class="fas fa-clipboard-list text-info"></i><span> {{ __('سجل وإضبارات الخدج') }}</span>
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('view nicu archive') || auth()->user()->can('view incubator reservations') || auth()->user()->hasAnyRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('nicu.reservations.*') && request('view') === 'archived' ? 'active' : '' }}" href="{{ route('nicu.reservations.index', ['view' => 'archived', 'status' => 'discharged']) }}">
                                    <i class="fas fa-archive text-secondary"></i><span> {{ __('السجلات وأرشفة المرضى') }}</span>
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('manage nicu store') || auth()->user()->can('manage inventory') || auth()->user()->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('nicu-store.*') ? 'active' : '' }}" href="{{ route('nicu-store.index') }}">
                                    <i class="fas fa-boxes text-warning"></i><span> {{ __('مخزن وعُهدة الخدج') }}</span>
                                </a>
                            </li>
                            @endif
                            @if(auth()->user()->can('view medicine groups') || auth()->user()->hasAnyRole(['nicu_doctor', 'nicu_staff', 'doctor', 'resident', 'admin', 'admin-hsop', 'hospital_admin']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('medicine-groups.*') && request('department') === 'nicu' ? 'active' : '' }}" href="{{ route('medicine-groups.index', ['department' => 'nicu']) }}">
                                    <i class="fas fa-layer-group text-success"></i><span> {{ __('باقات أدوية الخدج المفضلة') }}</span>
                                </a>
                            </li>
                            @endif
                            <!-- Submenu: الإعدادات -->
                            @canany(['manage nicu services', 'manage incubator reservations', 'manage nicu care plans', 'manage nicu prescriptions'])
                            @php
                                $isNicuSettingsActive = request()->routeIs('nicu.services.*') || request()->routeIs('incubators.*') || request()->routeIs('nicu.milk-types.*') || request()->routeIs('nicu.custom-medicines.*');
                            @endphp
                            <div class="sidebar-section-title {{ $isNicuSettingsActive ? '' : 'collapsed' }} py-1 px-3 mt-2 ms-2" data-bs-toggle="collapse" data-bs-target="#nicuSettingsSubSection" aria-expanded="{{ $isNicuSettingsActive ? 'true' : 'false' }}" style="font-size: 0.82rem; background: rgba(245, 158, 11, 0.08); color: #d97706; border-radius: 6px; cursor: pointer;">
                                <span><i class="fas fa-sliders-h me-1 text-warning"></i> {{ __('الإعدادات') }}</span>
                                <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="collapse {{ $isNicuSettingsActive ? 'show' : '' }} ps-2" id="nicuSettingsSubSection">
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('nicu.services.*') ? 'active' : '' }}" href="{{ route('nicu.services.index') }}">
                                        <i class="fas fa-tags text-warning"></i><span> {{ __('تسعير باقات وخدمات الخدج (NICU)') }}</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('incubators.*') ? 'active' : '' }}" href="{{ route('incubators.index') }}">
                                        <i class="fas fa-cogs text-warning"></i><span> {{ __('إدارة حاضنات الخدج - ط6') }}</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('nicu.milk-types.*') ? 'active' : '' }}" href="{{ route('nicu.milk-types.index') }}">
                                        <i class="fas fa-baby text-warning"></i><span> {{ __('قائمة وتصنيفات حليب وتغذية الخدج') }}</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('nicu.custom-medicines.*') ? 'active' : '' }}" href="{{ route('nicu.custom-medicines.index') }}">
                                        <i class="fas fa-capsules text-info"></i><span> {{ __('دليل الأدوية المضافة للخدج') }}</span>
                                    </a>
                                </li>
                            </div>
                            @endcanany
                        </div>
                        @endcanany

                        <!-- وحدة العناية المركزة (ICU / CCU) -->
                        @canany(['view icu radar', 'manage icu beds', 'admit icu patients'])
                        @php
                            $isIcuActive = request()->routeIs('icu.*') || request()->routeIs('ccu.services.*');
                            $occupiedIcuCount = 0;
                            if (\Illuminate\Support\Facades\Schema::hasTable('icu_beds')) {
                                $occupiedIcuCount = \App\Models\IcuBed::where('status', 'occupied')->count();
                            }
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isIcuActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#icuSection" aria-expanded="{{ $isIcuActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-heartbeat text-danger"></i> {{ __('العناية المركزة (ICU)') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isIcuActive ? 'show' : '' }}" id="icuSection">
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('icu.index') ? 'active' : '' }}" href="{{ route('icu.index') }}">
                                    <i class="fas fa-satellite-dish text-danger"></i><span> {{ __('رادار العناية الحية') }}</span>
                                    @if($occupiedIcuCount > 0)
                                        <span class="badge bg-danger ms-auto">{{ $occupiedIcuCount }} {{ __('راقد') }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('icu.admissions.create') ? 'active' : '' }}" href="{{ route('icu.admissions.create') }}">
                                    <i class="fas fa-user-plus text-success"></i><span> {{ __('دخول وتسكين مريض') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('icu.beds.*') ? 'active' : '' }}" href="{{ route('icu.beds.index') }}">
                                    <i class="fas fa-bed text-primary"></i><span> {{ __('إدارة وتوزيع الأسرة') }}</span>
                                </a>
                            </li>
                            @can('manage ccu services')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('ccu.services.*') ? 'active' : '' }}" href="{{ route('ccu.services.index') }}">
                                    <i class="fas fa-sliders-h text-warning"></i><span> {{ __('أسعار وشرائح العناية (CCU)') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view ccu statements')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('cashier.ccu.statements') ? 'active' : '' }}" href="{{ route('cashier.ccu.statements') }}">
                                    <i class="fas fa-file-invoice-dollar text-info"></i><span> {{ __('كشوفات وحسابات CCU') }}</span>
                                </a>
                            </li>
                            @endcan
                        </div>
                        @endcanany

                        <!-- قسم مركز وجراحة العيون (Eye Center) -->
                        @canany(['view eye center', 'manage eye appointments', 'manage eye examinations', 'manage eye cashier', 'manage eye store', 'manage eye surgeries', 'manage eye investigations'])
                        @php
                            $isEyeActive = request()->routeIs('eye.*');
                            $todayEyeAppts = 0;
                            $todayEyeSurgeries = 0;
                            if (\Illuminate\Support\Facades\Schema::hasTable('eye_appointments')) {
                                $todayEyeAppts = \App\Models\Eye\EyeAppointment::whereDate('created_at', today())->whereIn('status', ['waiting', 'dilated'])->count();
                            }
                            if (\Illuminate\Support\Facades\Schema::hasTable('eye_surgeries')) {
                                $todayEyeSurgeries = \App\Models\Eye\EyeSurgery::whereDate('surgery_date', today())->where('status', 'scheduled')->count();
                            }
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isEyeActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#eyeCenterSection" aria-expanded="{{ $isEyeActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-eye text-primary"></i> {{ __('مركز وجراحة العيون') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isEyeActive ? 'show' : '' }}" id="eyeCenterSection">
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.availability.*') ? 'active' : '' }}" href="{{ route('eye.availability.index') }}">
                                    <i class="fas fa-calendar-check text-success"></i><span> {{ __('توفر أطباء العيون') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.reception.*') ? 'active' : '' }}" href="{{ route('eye.reception.index') }}">
                                    <i class="fas fa-id-card text-primary"></i><span> {{ __('استعلامات وطابور العيون') }}</span>
                                    @if($todayEyeAppts > 0)
                                        <span class="badge bg-primary ms-auto">{{ $todayEyeAppts }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.cashier.*') ? 'active' : '' }}" href="{{ route('eye.cashier.index') }}">
                                    <i class="fas fa-cash-register text-success"></i><span> {{ __('كاشير وفواتير العيون') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.examinations.*') ? 'active' : '' }}" href="{{ route('eye.examinations.index') }}">
                                    <i class="fas fa-stethoscope text-info"></i><span> {{ __('محطة الكشف السريري OD/OS') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.investigations.*') ? 'active' : '' }}" href="{{ route('eye.investigations.index') }}">
                                    <i class="fas fa-x-ray text-warning"></i><span> {{ __('الفحوصات والأجهزة (OCT/ميدان)') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.surgeries.*') ? 'active' : '' }}" href="{{ route('eye.surgeries.index') }}">
                                    <i class="fas fa-procedures text-danger"></i><span> {{ __('جراحة العيون وحقن الفاكو') }}</span>
                                    @if($todayEyeSurgeries > 0)
                                        <span class="badge bg-danger ms-auto">{{ $todayEyeSurgeries }}</span>
                                    @endif
                                </a>
                            </li>
                                                        <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.store.*') ? 'active' : '' }}" href="{{ route('eye.store.index') }}">
                                    <i class="fas fa-boxes text-secondary"></i><span> {{ __('مخزن مستلزمات وعدسات العيون') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('eye.permissions.*') ? 'active' : '' }}" href="{{ route('eye.permissions.index') }}">
                                    <i class="fas fa-user-shield text-dark"></i><span> {{ __('صلاحيات ومستخدمي العيون') }}</span>
                                </a>
                            </li>
                        </div>
                        @endcanany

                        <!-- قسم الأشعة والسونار -->
                        @canany(['view radiology', 'manage radiology types'])
                        @php
                            $isRadiologyActive = request()->routeIs('radiology.*') || 
                                                 request()->routeIs('radiology-staff.*') || 
                                                 request()->routeIs('staff.surgery-radiology-tests.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isRadiologyActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#radiologySection" aria-expanded="{{ $isRadiologyActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-x-ray"></i> {{ __('الأشعة والسونار') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isRadiologyActive ? 'show' : '' }}" id="radiologySection">
                        @can('view radiology')
                        <li class="nav-item">
                            <a class="nav-link {{ (request()->routeIs('radiology.index') || request()->routeIs('radiology-staff.*')) ? 'active' : '' }}" href="{{ route('radiology.index') }}">
                                <i class="fas fa-x-ray"></i><span> {{ __('طلبات وفحوصات الأشعة والتصوير') }}</span>
                                <span class="badge bg-primary ms-2">{{ $pendingRadiology }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('staff.surgery-radiology-tests.*') ? 'active' : '' }}" href="{{ route('staff.surgery-radiology-tests.index') }}">
                                <i class="fas fa-procedures"></i><span> {{ __('أشعة العمليات') }}</span>
                                <span class="badge bg-secondary ms-2">{{ $pendingSurgeryRadiology }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('manage radiology types')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('radiology.types.*') ? 'active' : '' }}" href="{{ route('radiology.types.index') }}">
                                <i class="fas fa-file-medical-alt"></i><span> {{ __('أنواع وأسعار الأشعة') }}</span>
                            </a>
                        </li>
                        @endcan
                        </div> <!-- end radiologySection -->
                        @endcanany

                        <!-- قسم المختبر والتحاليل الطبية -->
                        @canany(['view lab tests', 'create lab tests', 'manage surgery lab tests', 'view packages', 'view lab test groups', 'manage lab store'])
                        @php
                            $isLabActive = request()->routeIs('lab.*') || 
                                           request()->routeIs('lab-store.*') ||
                                           request()->routeIs('admin.packages.*') || 
                                           request()->routeIs('lab-tests.groups.*') ||
                                           request()->routeIs('staff.surgery-lab-tests.*') || 
                                           request()->routeIs('lab-tests.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isLabActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#labSection" aria-expanded="{{ $isLabActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-microscope"></i> {{ __('المختبر والتحاليل') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isLabActive ? 'show' : '' }}" id="labSection">
                        @can('view lab tests')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab.*') ? 'active' : '' }}" href="{{ route('lab.index') }}">
                                <i class="fas fa-flask"></i><span> {{ __('طلبات المختبر') }}</span>
                                <span class="badge bg-secondary ms-2">{{ $pendingLab }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('manage surgery lab tests')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('staff.surgery-lab-tests.*') ? 'active' : '' }}" href="{{ route('staff.surgery-lab-tests.index') }}">
                                <i class="fas fa-vial"></i><span> {{ __('تحاليل العمليات') }}</span>
                                <span class="badge bg-secondary ms-2">{{ $pendingSurgeryLabTests }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view packages')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.packages.*') ? 'active' : '' }}" href="{{ route('admin.packages.index') }}">
                                <i class="fas fa-boxes"></i><span> {{ __('باقات المختبر (البكجات)') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view lab test groups')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab-tests.groups.*') ? 'active' : '' }}" href="{{ route('lab-tests.groups.index') }}">
                                <i class="fas fa-layer-group text-warning"></i><span> {{ __('مجموعات المفضلات') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('view lab tests')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab-tests.index') || request()->routeIs('lab-tests.show') || request()->routeIs('lab-tests.edit') ? 'active' : '' }}" href="{{ route('lab-tests.index') }}">
                                <i class="fas fa-flask"></i><span> {{ __('أنواع التحاليل') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab-tests.pricing-settings.*') ? 'active' : '' }}" href="{{ route('lab-tests.pricing-settings.index') }}">
                                <i class="fas fa-tags text-success"></i><span> {{ __('تسعير وتصنيف التحاليل') }}</span>
                            </a>
                        </li>
                        @endcan

                        @canany(['manage lab store', 'manage inventory'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab-store.*') ? 'active' : '' }}" href="{{ route('lab-store.index') }}">
                                <i class="fas fa-boxes text-info"></i><span> {{ __('مخزن وعُهدة المختبر') }}</span>
                            </a>
                        </li>
                        @endcanany
                        </div> <!-- end labSection -->
                        @endcanany

                        <!-- قسم الإحصاء والتقارير الرسمية -->
                        @canany(['view statistics', 'view statistics reports', 'view statistics daily surgeries', 'view statistics icd10', 'view statistics emergency form'])
                        @php
                            $isStatisticsActive = request()->routeIs('statistics.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isStatisticsActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#statisticsSection" aria-expanded="{{ $isStatisticsActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-chart-pie text-primary"></i> {{ __('الإحصاء') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isStatisticsActive ? 'show' : '' }}" id="statisticsSection">
                            @can('view statistics reports')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('statistics.index') || request()->routeIs('statistics.medical-certificate.*') || request()->routeIs('statistics.patient-account.*') ? 'active' : '' }}" href="{{ route('statistics.index') }}">
                                    <i class="fas fa-file-medical-alt text-primary"></i><span class="fw-bold"> {{ __('التقارير الطبية') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link ps-4 py-1 {{ request()->routeIs('statistics.outpatient-report.*') ? 'active' : '' }}" href="{{ route('statistics.outpatient-report.index') }}" style="font-size: 0.86rem;">
                                    <i class="fas fa-stethoscope text-info"></i><span class="fw-semibold"> {{ __('تقارير الاستشارية والطوارئ') }}</span>
                                </a>
                            </li>
                            @endcan
                            @canany(['view statistics births', 'view statistics reports'])
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('statistics.births.*') ? 'active' : '' }}" href="{{ route('statistics.births.index') }}">
                                    <i class="fas fa-baby text-danger"></i><span class="fw-bold"> {{ __('سجل وإحصائيات الولادات') }}</span>
                                </a>
                            </li>
                            @endcanany
                            @can('view statistics daily surgeries')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('statistics.daily-surgeries.*') ? 'active' : '' }}" href="{{ route('statistics.daily-surgeries.index') }}">
                                    <i class="fas fa-procedures text-success"></i><span class="fw-bold"> {{ __('قائمة العمليات اليومية') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view statistics icd10')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('statistics.icd10.*') ? 'active' : '' }}" href="{{ route('statistics.icd10.index') }}">
                                    <i class="fas fa-book-medical text-info"></i><span class="fw-bold"> {{ __('التصنيف الدولي (ICD-10)') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view statistics emergency form')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('statistics.emergency-form.*') ? 'active' : '' }}" href="{{ route('statistics.emergency-form.index') }}">
                                    <i class="fas fa-file-excel text-success"></i><span class="fw-bold"> {{ __('استمارة الطوارئ 2026') }}</span>
                                </a>
                            </li>
                            @endcan
                        </div>
                        @endcanany

                        <!-- قسم الإدارة والإعدادات -->
                        @canany(['manage users', 'manage roles', 'manage permissions', 'view activity logs', 'manage radiology types', 'view lab tests'])
                        @php
                            $isAdminSettingsActive = request()->routeIs('users.*') || request()->routeIs('roles.*') || request()->routeIs('permissions.*') || request()->routeIs('activity-logs.*') || request()->routeIs('system.database-sync.*') || request()->routeIs('admin.doctor-commission-settings.*') || request()->routeIs('admin.extra-services.*') || request()->routeIs('lab-tests.pricing-settings.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isAdminSettingsActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#adminSettingsSection" aria-expanded="{{ $isAdminSettingsActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-tools"></i> {{ __('الإدارة والإعدادات') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isAdminSettingsActive ? 'show' : '' }}" id="adminSettingsSection">

                        @can('view activity logs')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('activity-logs.*') ? 'active' : '' }}" href="{{ route('activity-logs.index') }}">
                                <i class="fas fa-satellite-dish text-success"></i><span> {{ __('سجل الحركات ونشاط الموظفين') }}</span>
                            </a>
                        </li>
                        @endcan

                        @can('manage users')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                                <i class="fas fa-users-cog"></i><span> {{ __('إدارة المستخدمين') }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('manage roles')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}" href="{{ route('roles.index') }}">
                                <i class="fas fa-user-shield"></i><span> {{ __('إدارة الأدوار') }}</span>
                            </a>
                        </li>
                        @endcan
                        @can('manage permissions')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('permissions.*') ? 'active' : '' }}" href="{{ route('permissions.index') }}">
                                <i class="fas fa-key"></i><span> {{ __('إدارة الصلاحيات') }}</span>
                            </a>
                        </li>
                        @endcan

                        @canany(['manage users', 'manage roles', 'manage doctor commissions'])
                        @can('manage doctor commissions')
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.doctor-commission-settings.*') ? 'active' : '' }}" href="{{ route('admin.doctor-commission-settings.index') }}">
                                <i class="fas fa-file-invoice-dollar"></i><span> {{ __('إعدادات عمولات الأطباء') }}</span>
                            </a>
                        </li>
                        @endcan
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('lab-tests.pricing-settings.*') ? 'active' : '' }}" href="{{ route('lab-tests.pricing-settings.index') }}">
                                <i class="fas fa-tags"></i><span> {{ __('تسعير وتصنيف التحاليل') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.extra-services.*') ? 'active' : '' }}" href="{{ route('admin.extra-services.index') }}">
                                <i class="fas fa-concierge-bell text-warning"></i><span> {{ __('الخدمات المتفرقة للمستشفى') }}</span>
                            </a>
                        </li>
                        @endcanany

                        @if(\App\Services\DatabaseSyncService::isSafeLocalEnvironment() && auth()->check() && (auth()->user()->hasAnyRole(['admin', 'super_admin', 'hospital_admin', 'مدير النظام']) || auth()->user()->can('manage settings')))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('system.database-sync.*') ? 'active' : '' }}" href="{{ route('system.database-sync.index') }}">
                                <i class="fas fa-cloud-download-alt text-primary"></i><span> {{ __('سحب الداتا بيس من هوستنجر') }}</span>
                            </a>
                        </li>
                        @endif

                        </div>
                        @endcanany

                        <!-- بوابة الموظف الشخصية (إجازاتي وجدولي) -->
                        @if(auth()->check() && auth()->user()->employee)
                        @php
                            $isPortalActive = request()->routeIs('my.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isPortalActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#myPortalSection" aria-expanded="{{ $isPortalActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-user-check"></i> {{ __('بوابتي الوظيفية') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isPortalActive ? 'show' : '' }}" id="myPortalSection">
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('my.leaves.*') ? 'active' : '' }}" href="{{ route('my.leaves.index') }}">
                                    <i class="fas fa-plane-departure"></i><span> {{ __('طلب إجازة إلكترونية') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('my.roster') ? 'active' : '' }}" href="{{ route('my.roster') }}">
                                    <i class="fas fa-calendar-check"></i><span> {{ __('جدولي الشهري') }}</span>
                                </a>
                            </li>
                        </div>
                        @endif

                        <!-- قسم الموارد البشرية (HR) -->
                        @canany(['view hr', 'view employees', 'view hr payroll', 'manage hr shifts', 'manage hr schedules', 'manage department schedules', 'final approve hr schedules', 'manage hr leaves', 'approve department leaves', 'approve admin leaves', 'manage hr bulk actions'])
                        @php
                            $isHrActive = request()->routeIs('hr.*');
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isHrActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#hrSection" aria-expanded="{{ $isHrActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-users-cog"></i> {{ __('الموارد البشرية') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isHrActive ? 'show' : '' }}" id="hrSection">
                            @can('view employees')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.employees.index') || request()->routeIs('hr.employees.show') ? 'active' : '' }}" href="{{ route('hr.employees.index') }}">
                                    <i class="fas fa-id-card"></i><span> {{ __('سجل الموظفين') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('create employees')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.employees.create') ? 'active' : '' }}" href="{{ route('hr.employees.create') }}">
                                    <i class="fas fa-user-plus"></i><span> {{ __('إضافة موظف جديد') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('manage hr settings')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.settings.*') ? 'active' : '' }}" href="{{ route('hr.settings.index') }}">
                                    <i class="fas fa-sliders-h"></i><span> {{ __('إعدادات وقوائم HR') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('view departments')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('departments.*') ? 'active' : '' }}" href="{{ route('departments.admin') }}">
                                    <i class="fas fa-sitemap"></i><span> {{ __('إدارة الأقسام والعيادات') }}</span>
                                </a>
                            </li>
                            @endcan
                            @can('manage hr actions')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.action_settings.*') ? 'active' : '' }}" href="{{ route('hr.action_settings.index') }}">
                                    <i class="fas fa-balance-scale"></i><span> {{ __('لائحة العقوبات والمكافآت') }}</span>
                                </a>
                            </li>
                            @endcan
                            @canany(['manage hr bulk actions', 'manage hr actions', 'approve hr action cancellation'])
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.bulk-actions.*') ? 'active' : '' }}" href="{{ route('hr.bulk-actions.index') }}">
                                    <i class="fas fa-gavel"></i><span> {{ __('العقوبات والمكافآت الجماعية') }}</span>
                                </a>
                            </li>
                            @endcanany
                            @if(auth()->user()->isAdminDirector() || auth()->user()->canany(['manage hr leaves', 'approve department leaves', 'approve admin leaves', 'manage hr actions']) || auth()->user()->managedDepartments()->exists())
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.leaves.*') ? 'active' : '' }}" href="{{ route('hr.leaves.index') }}">
                                    <i class="fas fa-calendar-minus"></i><span> {{ __('إدارة واعتماد الإجازات') }}</span>
                                </a>
                            </li>
                            @endif
                            @can('view hr payroll')
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('hr.payrolls.*') ? 'active' : '' }}" href="{{ route('hr.payrolls.index') }}">
                                    <i class="fas fa-money-check-alt"></i><span> {{ __('مسير الرواتب والأجور') }}</span>
                                </a>
                            </li>
                            @endcan

                            <!-- Submenu: الدوام والخفارات -->
                            @canany(['manage hr shifts', 'manage hr schedules', 'manage department schedules', 'final approve hr schedules'])
                            @php
                                $isAttendanceActive = request()->routeIs('hr.shifts.*') || request()->routeIs('hr.schedules.*');
                            @endphp
                            <div class="sidebar-section-title {{ $isAttendanceActive ? '' : 'collapsed' }} py-1 px-3 mt-2 ms-2" data-bs-toggle="collapse" data-bs-target="#attendanceSubSection" aria-expanded="{{ $isAttendanceActive ? 'true' : 'false' }}" style="font-size: 0.8rem; background: rgba(59, 130, 246, 0.05); border-radius: 4px; cursor: pointer;">
                                <span><i class="fas fa-clock me-1"></i> {{ __('الدوام والخفارات') }}</span>
                                <i class="fas fa-chevron-down toggle-icon" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="collapse {{ $isAttendanceActive ? 'show' : '' }} ps-2" id="attendanceSubSection">
                                @can('manage hr shifts')
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('hr.shifts.*') ? 'active' : '' }}" href="{{ route('hr.shifts.index') }}">
                                        <i class="fas fa-calendar-day"></i><span> {{ __('إعدادات الشفتات') }}</span>
                                    </a>
                                </li>
                                @endcan
                                @canany(['manage hr schedules', 'manage department schedules', 'final approve hr schedules'])
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('hr.schedules.*') ? 'active' : '' }}" href="{{ route('hr.schedules.index') }}">
                                        <i class="fas fa-calendar-alt"></i><span> {{ __('جدول الدوام والروستر') }}</span>
                                    </a>
                                </li>
                                @endcanany
                            </div>
                            @endcanany

                        </div>
                        @endcanany

                        <!-- قسم الصيدلية وصرف الأدوية (Pharmacy) -->
                        @if(auth()->check() && (auth()->user()->canany(['view pharmacy', 'manage medicines']) || auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'pharmacy_staff', 'pharmacist']) || in_array(auth()->user()->role, ['pharmacy_staff', 'pharmacist'])))
                        @php
                            $isPharmacyActive = request()->routeIs('pharmacy.*');
                            $pendingRxCount = \App\Models\Prescription::where('status', 'pending')->count();
                            $expiringBatchesCount = \App\Models\MedicineBatch::where('status', 'active')->whereDate('expiry_date', '<=', now()->addDays(90))->count();
                        @endphp
                        <div class="sidebar-divider"></div>
                        <div class="sidebar-section-title {{ $isPharmacyActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#pharmacySection" aria-expanded="{{ $isPharmacyActive ? 'true' : 'false' }}">
                            <span><i class="fas fa-pills"></i> {{ __('الصيدلية وصرف الأدوية') }}</span>
                            <i class="fas fa-chevron-down toggle-icon"></i>
                        </div>
                        <div class="collapse collapse-section {{ $isPharmacyActive ? 'show' : '' }}" id="pharmacySection">
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.pos.index') ? 'active' : '' }}" href="{{ route('pharmacy.pos.index') }}">
                                    <i class="fas fa-cash-register text-success"></i><span> {{ __('نقطة البيع والصرف (POS)') }}</span>
                                    @if($pendingRxCount > 0)
                                        <span class="badge bg-danger ms-auto">{{ $pendingRxCount }} {{ __('وصفة') }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.pos.sales.*') ? 'active' : '' }}" href="{{ route('pharmacy.pos.sales.history') }}">
                                    <i class="fas fa-history text-primary"></i><span> {{ __('سجل مبيعات الصيدلية') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.batches.index') || request()->routeIs('pharmacy.batches.show') || request()->routeIs('pharmacy.batches.edit') ? 'active' : '' }}" href="{{ route('pharmacy.batches.index') }}">
                                    <i class="fas fa-boxes-stacked text-warning"></i><span> {{ __('مخزن وجرد الأدوية (الأرصدة والوجبات)') }}</span>
                                    @if($expiringBatchesCount > 0)
                                        <span class="badge bg-warning text-dark ms-auto">{{ $expiringBatchesCount }} {{ __('تنبيه') }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.batches.create') ? 'active' : '' }}" href="{{ route('pharmacy.batches.create') }}">
                                    <i class="fas fa-truck-ramp-box text-warning"></i><span> {{ __('توريد وجبة أدوية جديدة') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.medicines.index') || request()->routeIs('pharmacy.medicines.show') ? 'active' : '' }}" href="{{ route('pharmacy.medicines.index') }}">
                                    <i class="fas fa-capsules text-info"></i><span> {{ __('دليل الأدوية والبدائل') }}</span>
                                </a>
                            </li>
                            @if(auth()->check() && (auth()->user()->can('create medicines') || auth()->user()->hasRole(['pharmacy_staff', 'pharmacist', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || in_array(auth()->user()->role, ['pharmacy_staff', 'pharmacist'])))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.medicines.create') ? 'active' : '' }}" href="{{ route('pharmacy.medicines.create') }}">
                                    <i class="fas fa-plus-circle text-success"></i><span> {{ __('إضافة دواء جديد') }}</span>
                                </a>
                            </li>
                            @endif
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.services.*') ? 'active' : '' }}" href="{{ route('pharmacy.services.index') }}">
                                    <i class="fas fa-syringe text-danger"></i><span> {{ __('الخدمات الصيدلانية') }}</span>
                                </a>
                            </li>
                            @if(auth()->check() && (auth()->user()->can('import medicines') || auth()->user()->hasRole(['pharmacy_staff', 'pharmacist', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || in_array(auth()->user()->role, ['pharmacy_staff', 'pharmacist'])))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('pharmacy.medicines.import') ? 'active' : '' }}" href="{{ route('pharmacy.medicines.import') }}">
                                    <i class="fas fa-file-excel text-success"></i><span> {{ __('استيراد وتحديث الأدوية (إكسل)') }}</span>
                                </a>
                            </li>
                            @endif
                        </div>
                        @endif


                   @canany(['manage inventory', 'view inventory', 'view products', 'view suppliers', 'view purchases', 'view stock transfers', 'view stock transfer requests', 'manage locations'])
                    @php
                        $isInventoryActive = request()->routeIs('products.*')
                            || request()->routeIs('suppliers.*')
                            || request()->routeIs('supplier-returns.*')
                            || request()->routeIs('inventory.*')
                            || request()->routeIs('locations.*')
                            || request()->routeIs('stock-transfers.*')
                            || request()->routeIs('purchases.*');
                    @endphp
                    <div class="sidebar-divider"></div>
                    <div class="sidebar-section-title {{ $isInventoryActive ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#inventorySection" aria-expanded="{{ $isInventoryActive ? 'true' : 'false' }}">
                        <span><i class="fas fa-warehouse"></i> {{ __('إدارة المخزون') }}</span>
                        <i class="fas fa-chevron-down toggle-icon"></i>
                    </div>
                    <div class="collapse collapse-section {{ $isInventoryActive ? 'show' : '' }}" id="inventorySection">
                        @canany(['manage inventory', 'view products'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}">
                                <i class="fas fa-box"></i><span> {{ __('المواد') }}</span>
                            </a>
                        </li>
                        @endcanany
                        @canany(['manage inventory', 'view suppliers'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('suppliers.*') ? 'active' : '' }}" href="{{ route('suppliers.index') }}">
                                <i class="fas fa-truck"></i><span> {{ __('الموردون') }}</span>
                            </a>
                        </li>
                        @endcanany
                        @canany(['manage inventory', 'view inventory', 'create purchases', 'view purchases'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inventory.index') ? 'active' : '' }}" href="{{ route('inventory.index') }}">
                                <i class="fas fa-warehouse"></i><span> {{ __('المخزون') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inventory.expiring') ? 'active' : '' }}" href="{{ route('inventory.expiring') }}">
                                <i class="fas fa-calendar-times text-warning"></i><span> {{ __('تنبيهات الصلاحية') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('inventory.reports.*') ? 'active' : '' }}" href="{{ route('inventory.reports.index') }}">
                                <i class="fas fa-chart-pie text-info"></i><span> {{ __('تقارير المخزن') }}</span>
                            </a>
                        </li>
                        @endcanany
                        @canany(['manage inventory', 'manage locations'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('locations.*') ? 'active' : '' }}" href="{{ route('locations.index') }}">
                                <i class="fas fa-map-marker-alt"></i><span> {{ __('الأقسام') }}</span>
                            </a>
                        </li>
                        @endcanany
                        @canany(['view stock transfers', 'view stock transfer requests'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('stock-transfers.create') ? 'active' : '' }}" href="{{ route('stock-transfers.create') }}">
                                <i class="fas fa-exchange-alt"></i><span> {{ __('نقل المخزون') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('stock-transfers.requests.*') ? 'active' : '' }}" href="{{ route('stock-transfers.requests.index') }}">
                                <i class="fas fa-clipboard-list"></i><span> {{ __('طلبات النقل') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('stock-transfers.returns.*') ? 'active' : '' }}" href="{{ route('stock-transfers.returns.create') }}">
                                <i class="fas fa-undo"></i><span> {{ __('إرجاع المخزون') }}</span>
                            </a>
                        </li>
                        @endcanany
                        @canany(['manage inventory', 'create purchases', 'view purchases'])
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('purchases.index') ? 'active' : '' }}" href="{{ route('purchases.index') }}">
                                <i class="fas fa-list-alt"></i><span> {{ __('قائمة المشتريات') }}</span>
                            </a>
                        </li>
                        @endcanany
                    </div>
                    @endcanany

                    <!-- نهاية القائمة القديمة -->
                </div>
            </nav>

            <!-- المحتوى الرئيسي -->
            <main class="main-content">
                <!-- محتوى الصفحة -->
                @yield('content')
            </main>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // إعدادات toastr
        toastr.options = {
            "closeButton": true,
            "debug": false,
            "newestOnTop": true,
            "progressBar": true,
            "positionClass": "toast-top-center",
            "preventDuplicates": false,
            "onclick": null,
            "showDuration": "300",
            "hideDuration": "1000",
            "timeOut": "5000",
            "extendedTimeOut": "1000",
            "showEasing": "swing",
            "hideEasing": "linear",
            "showMethod": "fadeIn",
            "hideMethod": "fadeOut",
            "rtl": {{ app()->getLocale() === 'ar' ? 'true' : 'false' }}
        };

        // ===== Universal Hospital SweetAlert2 Alert & Session Notification Engine =====
        (function() {
            // Backup native window.alert
            if (typeof window.originalAlert === 'undefined') {
                window.originalAlert = window.alert;
            }

            // Universal Interceptor: Turn ALL native alert(...) in the entire system into beautiful SweetAlert modals
            window.alert = function(message) {
                if (typeof Swal !== 'undefined') {
                    var msg = String(message || '');
                    var icon = 'info';
                    var title = @json(__('تنبيه من النظام'));

                    if (/تنبيه|تحذير|عذراً|لا يمكن|ممنوع|يرجى|تأكد|warning|cannot|please/i.test(msg)) {
                        icon = 'warning';
                        title = @json(__('تنبيه سريري / إداري'));
                    } else if (/خطأ|فشل|تعذر|لم يتم|رفض|error|failed/i.test(msg)) {
                        icon = 'error';
                        title = @json(__('تنبيه بالنظام'));
                    } else if (/نجاح|تم|بنجاح|اكتمل|success|completed/i.test(msg)) {
                        icon = 'success';
                        title = @json(__('تم بنجاح'));
                    }

                    return Swal.fire({
                        title: title,
                        text: msg,
                        icon: icon,
                        confirmButtonText: @json(__('حسناً، فهمت')),
                        customClass: {
                            popup: 'hospital-swal-popup',
                            title: 'hospital-swal-title',
                            htmlContainer: 'hospital-swal-content',
                            confirmButton: 'hospital-swal-btn-confirm',
                            actions: 'hospital-swal-actions'
                        },
                        buttonsStyling: false
                    });
                } else {
                    window.originalAlert(message);
                }
            };

            // Global Hospital Alert Helper
            window.hospitalAlert = function(title, message, icon) {
                if (typeof Swal !== 'undefined') {
                    return Swal.fire({
                        title: title || @json(__('تنبيه')),
                        text: message || '',
                        icon: icon || 'info',
                        confirmButtonText: @json(__('حسناً')),
                        customClass: {
                            popup: 'hospital-swal-popup',
                            title: 'hospital-swal-title',
                            htmlContainer: 'hospital-swal-content',
                            confirmButton: 'hospital-swal-btn-confirm',
                            actions: 'hospital-swal-actions'
                        },
                        buttonsStyling: false
                    });
                } else {
                    alert(message);
                }
            };

            // Global Hospital Confirm Helper
            window.hospitalConfirm = function(options) {
                if (typeof Swal !== 'undefined') {
                    return Swal.fire({
                        title: options.title || @json(__('تأكيد الإجراء')),
                        text: options.text || @json(__('هل أنت متأكد من المتابعة؟')),
                        icon: options.icon || 'warning',
                        showCancelButton: true,
                        confirmButtonText: options.confirmButtonText || @json(__('نعم، متابعة')),
                        cancelButtonText: options.cancelButtonText || @json(__('إلغاء')),
                        customClass: {
                            popup: 'hospital-swal-popup',
                            title: 'hospital-swal-title',
                            htmlContainer: 'hospital-swal-content',
                            confirmButton: 'hospital-swal-btn-confirm',
                            cancelButton: 'hospital-swal-btn-cancel',
                            actions: 'hospital-swal-actions'
                        },
                        buttonsStyling: false
                    }).then(function(result) {
                        if (result.isConfirmed && typeof options.onConfirm === 'function') {
                            options.onConfirm();
                        } else if (result.isDismissed && typeof options.onCancel === 'function') {
                            options.onCancel();
                        }
                    });
                } else {
                    if (confirm(options.text || @json(__('هل أنت متأكد؟')))) {
                        if (typeof options.onConfirm === 'function') options.onConfirm();
                    }
                }
            };

            // Handle Global Laravel Session Flash Alerts
            document.addEventListener('DOMContentLoaded', function() {
                @if(session('success'))
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            toast: true,
                            position: 'top',
                            icon: 'success',
                            title: @json(session('success')),
                            showConfirmButton: false,
                            timer: 4500,
                            timerProgressBar: true,
                            customClass: { popup: 'hospital-swal-popup' }
                        });
                    } else if (typeof toastr !== 'undefined') {
                        toastr.success(@json(session('success')));
                    }
                @endif

                @if(session('warning'))
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'تنبيه سريري / إداري',
                            text: @json(session('warning')),
                            icon: 'warning',
                            confirmButtonText: 'حسناً، فهمت',
                            customClass: {
                                popup: 'hospital-swal-popup',
                                title: 'hospital-swal-title',
                                htmlContainer: 'hospital-swal-content',
                                confirmButton: 'hospital-swal-btn-confirm',
                                actions: 'hospital-swal-actions'
                            },
                            buttonsStyling: false
                        });
                    } else if (typeof toastr !== 'undefined') {
                        toastr.warning(@json(session('warning')));
                    }
                @endif

                @if(session('error'))
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'خطأ بالنظام',
                            text: @json(session('error')),
                            icon: 'error',
                            confirmButtonText: 'إغلاق',
                            customClass: {
                                popup: 'hospital-swal-popup',
                                title: 'hospital-swal-title',
                                htmlContainer: 'hospital-swal-content',
                                confirmButton: 'hospital-swal-btn-confirm',
                                actions: 'hospital-swal-actions'
                            },
                            buttonsStyling: false
                        });
                    } else if (typeof toastr !== 'undefined') {
                        toastr.error(@json(session('error')));
                    }
                @endif
            });
        })();
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js"></script>
    <script>
        // تحديث أيقونات القوائم المنسدلة
        document.addEventListener('DOMContentLoaded', function() {
            const collapsibles = document.querySelectorAll('[data-bs-toggle="collapse"]');
            collapsibles.forEach(function(element) {
                const targetId = element.getAttribute('data-bs-target');
                const target = document.querySelector(targetId);
                
                if (target) {
                    target.addEventListener('show.bs.collapse', function() {
                        element.classList.remove('collapsed');
                    });
                    
                    target.addEventListener('hide.bs.collapse', function() {
                        element.classList.add('collapsed');
                    });
                }
            });
        });

        function reloadRealtimeSections() {
            $('.realtime-section').each(function() {
                var section = $(this);
                var url = section.data('url') || window.location.href;
                $.ajax({
                    url: url,
                    type: 'GET',
                    dataType: 'html',
                    success: function(data) {
                        var newContent = $(data).find('.realtime-section[data-section="' + section.data('section') + '"]').html();
                        if(newContent) section.html(newContent);
                    }
                });
            });
        }
        setInterval(reloadRealtimeSections, 5000); // كل 5 ثواني
    </script>

    {{-- ===== جرس الإشعارات JS ===== --}}
    <script>
    (function() {
        const toggle   = document.getElementById('notifBellToggle');
        const dropdown = document.getElementById('notifDropdown');
        const badge    = document.getElementById('notifBadge');

        if (!toggle) return;

        // فتح / إغلاق القائمة عند الضغط على الجرس
        toggle.addEventListener('click', function(e) {
            e.stopPropagation();
            dropdown.style.display = (dropdown.style.display === 'none' || !dropdown.style.display)
                ? 'block' : 'none';
        });

        // إغلاق القائمة عند الضغط خارجها
        document.addEventListener('click', function() {
            dropdown.style.display = 'none';
        });
        dropdown.addEventListener('click', function(e) { e.stopPropagation(); });

        // ===== تحديث الإشعارات في الوقت الفعلي عبر Pusher =====
        @auth
        if (typeof window.Echo !== 'undefined') {
            window.Echo.private('App.Models.User.{{ Auth::id() }}')
                .notification(function(notification) {
                    // زيادة العداد
                    let current = parseInt(badge.textContent) || 0;
                    current++;
                    badge.textContent = current;
                    badge.style.display = '';
                    badge.classList.remove('bg-secondary');
                    badge.classList.add('bg-danger');

                    // إضافة الإشعار في أعلى القائمة
                    const noNotif = dropdown.querySelector('.fa-bell-slash');
                    if (noNotif) {
                        // إزالة رسالة "لا توجد إشعارات" وإضافة رابط "عرض الكل"
                        dropdown.innerHTML =
                            '<div style="padding:8px 14px;text-align:center;">'
                            + '<a href="/notifications" style="font-size:.8rem;color:#2563eb;font-weight:600;text-decoration:none;">'
                            + 'عرض كل الإشعارات</a></div>';
                    }

                    // إدراج الإشعار الجديد في الأعلى
                    const item = document.createElement('div');
                    item.className = 'notif-item';
                    item.style.cssText = 'padding:10px 14px;border-bottom:1px solid #f0f4ff;background:#eff6ff;';
                    item.innerHTML =
                        '<div style="font-size:.82rem;font-weight:700;color:#1e3a8a;">'
                        + (notification.title || 'إشعار جديد') + '</div>'
                        + '<div style="font-size:.78rem;color:#475569;margin-top:2px;">'
                        + ((notification.message || '').substring(0, 70)) + '</div>'
                        + '<div style="font-size:.72rem;color:#94a3b8;margin-top:4px;">'
                        + '<i class="fas fa-clock me-1"></i>الآن</div>'
                        + (notification.url
                            ? '<a href="' + notification.url + '" style="font-size:.75rem;color:#2563eb;text-decoration:none;display:block;margin-top:4px;">'
                              + '<i class="fas fa-arrow-left me-1"></i>عرض التفاصيل</a>'
                            : '');
                    dropdown.insertBefore(item, dropdown.firstChild);

                    // إظهار القائمة تلقائياً لثانيتين كتنبيه بصري
                    dropdown.style.display = 'block';
                    setTimeout(function() { dropdown.style.display = 'none'; }, 4000);
                });
        }
        @endauth
    })();
    </script>
    {{-- ===== جافاسكريبت التحكم باللودر الصفحة ===== --}}
    <script>
    (function() {
        const loader = document.getElementById('global-page-loader');
        const topBar = document.getElementById('loader-top-bar');
        if (!loader) return;

        let progressInterval = null;

        function startProgress() {
            if (!topBar) return;
            topBar.style.width = '0%';
            let width = 0;
            clearInterval(progressInterval);
            progressInterval = setInterval(function() {
                if (width < 88) {
                    width += Math.random() * 6 + 2;
                    if (width > 88) width = 88;
                    topBar.style.width = width + '%';
                }
            }, 150);
        }

        function completeProgress() {
            if (!topBar) return;
            clearInterval(progressInterval);
            topBar.style.width = '100%';
        }

        function showLoader() {
            startProgress();
            loader.classList.add('active');
        }

        function hideLoader(immediate = false) {
            completeProgress();
            const delay = immediate ? 0 : 2500;
            setTimeout(function() {
                loader.classList.remove('active');
                setTimeout(function() {
                    if (topBar) topBar.style.width = '0%';
                }, 200);
            }, delay);
        }

        // إتاحة التحكم باللودر لكافة الواجهات والنوافذ المنبثقة
        window.hidePageLoader = hideLoader;
        window.showPageLoader = showLoader;

        // إظهار اللودر فور مغادرة الصفحة current page beforeunload
        window.addEventListener('beforeunload', function() {
            showLoader();
        });

        // إخفاء عند اكتمال التحميل
        window.addEventListener('load', function() { hideLoader(); });
        document.addEventListener('DOMContentLoaded', function() { hideLoader(); });

        // إظهار عند الضغط على أي رابط خارجي/داخلي ناتجة عن تغيير الصفحة
        document.addEventListener('click', function(e) {
            const anchor = e.target.closest('a');
            if (!anchor) return;

            const href = anchor.getAttribute('href');
            const target = anchor.getAttribute('target');

            // التجاوز للروابط المؤقتة أو فتح تبويب جديد أو زر التصدير/الطباعة
            if (!href || 
                href.startsWith('#') || 
                href.startsWith('javascript:') || 
                target === '_blank' || 
                anchor.hasAttribute('download') ||
                anchor.classList.contains('no-loader') ||
                e.ctrlKey || e.metaKey
            ) {
                return;
            }

            e.preventDefault();
            showLoader();

            setTimeout(function() {
                window.location.href = href;
            }, 700); // تأخير الانتقال 700ms ليظهر اللودر والأنيميشن كاملاً قبل تغيير الصفحة
        });

        // إظهار عند تقديم النماذج (Forms submit)
        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (!form || 
                form.getAttribute('target') === '_blank' || 
                form.classList.contains('no-loader') || 
                form.classList.contains('ajax-form') || 
                form.classList.contains('inline-quick-form') ||
                form.hasAttribute('data-ajax')
            ) {
                return;
            }

            // تأخير الفحص 20ms للتأكد من عدم قيام أي كود JavaScript محلي باستدعاء e.preventDefault() للإرسال عبر AJAX
            setTimeout(function() {
                if (!e.defaultPrevented) {
                    showLoader();
                }
            }, 20);
        });

        // حماية ضد التعليق: إخفاء تلقائي بعد 7 ثوانٍ كحد أقصى
        window.addEventListener('pageshow', function(event) {
            hideLoader(true);
        });
    })();
    </script>

    <!-- تحكم القائمة الجانبية للشاشات اللوحية والمحمولة (Tablet Sidebar Toggle) -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const toggleBtn = document.getElementById('sidebarToggleBtn');
        const closeBtn = document.getElementById('sidebarCloseBtn');
        const backdrop = document.getElementById('sidebarBackdrop');

        function toggleSidebar(open) {
            if (open === undefined) {
                document.body.classList.toggle('sidebar-open');
            } else if (open) {
                document.body.classList.add('sidebar-open');
            } else {
                document.body.classList.remove('sidebar-open');
            }
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                toggleSidebar();
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function() {
                toggleSidebar(false);
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', function() {
                toggleSidebar(false);
            });
        }

        // إغلاق القائمة عند الضغط على زر Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
                toggleSidebar(false);
            }
        });

        // إغلاق القائمة تلقائياً عند النقر على أي رابط داخلي في وضع التابلت
        const navLinks = document.querySelectorAll('#appSidebar .nav-link:not([data-bs-toggle])');
        navLinks.forEach(function(link) {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 1400 || window.matchMedia('(pointer: coarse)').matches) {
                    toggleSidebar(false);
                }
            });
        });
    });
    </script>

    @stack('modals')
    @yield('scripts')
    @stack('scripts')
</body>
</html>



