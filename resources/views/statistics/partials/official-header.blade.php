<div class="report-header">
    <div class="header-hospital-ar">
        <h2>{{ $hospital['name_ar'] ?? 'مستشفى الكفاءات الأهلي' }}</h2>
        <h4>قسم الإحصاء والتقارير الرسمية</h4>
        <p>{{ $departmentSubtitleAr ?? 'التقارير الطبية والمالية المعتمدة' }}</p>
    </div>
    <div class="header-logo">
        <img src="{!! $hospital['logo_src'] ?? asset('images/1.jpg') !!}"
             alt="Hospital Logo"
             class="hospital-logo-img"
             onerror="this.onerror=null; this.src='{{ asset('images/1.jpg') }}';">
    </div>
    <div class="header-hospital-en">
        <h2>{{ $hospital['name_en'] ?? 'Al-Kafaat Private Hospital' }}</h2>
        <h4>Statistics &amp; Official Reports</h4>
        <p>{{ $departmentSubtitleEn ?? 'Certified Medical & Financial Records' }}</p>
    </div>
</div>

<div class="doc-title-bar">
    <h3>
        <i class="fas {{ $reportIcon ?? 'fa-file-medical' }}"></i>
        {{ $reportTitle ?? 'تقرير رسمي' }}
        @if(!empty($reportTitleEn))
            <span>• {{ $reportTitleEn }}</span>
        @endif
    </h3>
    <div class="meta-badges">
        @if(isset($issueNumber) && $issueNumber !== '')
            <span class="badge-code">العدد: {{ $issueNumber }}</span>
        @else
            <span class="badge-code">العدد: —</span>
        @endif
        @if(!empty($issueDate))
            <span class="badge-status">التاريخ: {{ $issueDate }}</span>
        @endif
    </div>
</div>
