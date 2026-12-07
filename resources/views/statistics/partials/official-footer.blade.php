<div class="report-footer">
    <div><i class="fas fa-map-marker-alt"></i> {{ $hospital['address'] ?? 'بغداد - الحارثية، شارع الكندي' }}</div>
    <div>
        @if(!empty($hospital['email']))
            <span style="margin-left: 12px;"><i class="fas fa-envelope"></i> {{ $hospital['email'] }}</span>
        @endif
        @if(!empty($hospital['phone']))
            <span dir="ltr"><i class="fas fa-phone"></i> {{ $hospital['phone'] }}</span>
        @endif
    </div>
</div>
