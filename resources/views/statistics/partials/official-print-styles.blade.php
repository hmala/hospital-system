<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&family=Tajawal:wght@400;500;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    @page { size: A4 portrait; margin: 6mm 8mm !important; }
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Cairo', 'Tajawal', Arial, sans-serif; color: #0f172a; }
    body { direction: rtl; text-align: right; background-color: #f1f5f9; padding: 12px 10px; font-size: 11px; line-height: 1.5; }
    .no-print {
        max-width: 210mm; margin: 0 auto 12px auto; background: #ffffff; padding: 10px 16px;
        border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        display: flex; justify-content: space-between; align-items: center; gap: 10px; border: 1px solid #e2e8f0;
    }
    .btn {
        padding: 7px 14px; border-radius: 7px; font-size: 12px; font-weight: 700; cursor: pointer;
        border: 1px solid transparent; display: inline-flex; align-items: center; gap: 6px; text-decoration: none;
    }
    .btn-print { background-color: #005a9c; color: #ffffff; }
    .btn-print:hover { background-color: #004377; }
    .btn-back { background-color: #64748b; color: #ffffff; }
    .btn-back:hover { background-color: #475569; }
    .sheet-container { margin: 0 auto; max-width: 210mm; }
    .report-page {
        width: 210mm; min-height: 280mm; margin: 0 auto 20px auto; background: #ffffff;
        padding: 9mm 11mm 7mm 11mm; box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        position: relative; border: 1px solid #cbd5e1; border-radius: 4px;
        display: flex; flex-direction: column; justify-content: space-between;
    }
    .report-content-wrapper { position: relative; z-index: 2; }
    .report-bottom-wrapper { position: relative; z-index: 2; margin-top: auto; break-inside: avoid; page-break-inside: avoid; }
    .report-header {
        display: flex; justify-content: space-between; align-items: center;
        border-bottom: 2px solid #005a9c; padding-bottom: 8px; margin-bottom: 10px;
    }
    .header-hospital-ar { text-align: right; flex: 1; }
    .header-hospital-ar h2 { font-size: 16px; font-weight: 900; color: #005a9c; margin-bottom: 2px; }
    .header-hospital-ar h4 { font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 1px; }
    .header-hospital-ar p { font-size: 9.5px; font-weight: 600; color: #64748b; }
    .header-logo { text-align: center; padding: 0 14px; }
    .hospital-logo-img { max-height: 54px; max-width: 95px; object-fit: contain; }
    .header-hospital-en { text-align: left; flex: 1; direction: ltr; }
    .header-hospital-en h2 { font-size: 14px; font-weight: 900; color: #005a9c; margin-bottom: 2px; }
    .header-hospital-en h4 { font-size: 10px; font-weight: 700; color: #334155; margin-bottom: 1px; }
    .header-hospital-en p { font-size: 9px; font-weight: 600; color: #64748b; }
    .doc-title-bar {
        background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px;
        padding: 6px 12px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center;
    }
    .doc-title-bar h3 { font-size: 13.5px; font-weight: 900; color: #005a9c; display: flex; align-items: center; gap: 7px; }
    .doc-title-bar h3 span { color: #475569; font-weight: 600; font-size: 10.5px; }
    .meta-badges { display: flex; align-items: center; gap: 6px; }
    .badge-code { background: #005a9c; color: #ffffff; font-weight: 800; font-size: 10.5px; padding: 3px 9px; border-radius: 4px; }
    .badge-status { background: #e2e8f0; color: #334155; font-weight: 700; font-size: 10px; padding: 3px 8px; border-radius: 4px; }
    .sec-card { border: 1px solid #cbd5e1; border-radius: 4px; margin-bottom: 12px; overflow: hidden; }
    .sec-head {
        background-color: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 6px 12px;
        font-size: 11.5px; font-weight: 800; color: #005a9c; display: flex; justify-content: space-between; align-items: center;
    }
    .sec-body { padding: 10px 12px; }
    .demographic-table { width: 100%; border-collapse: collapse; }
    .demographic-table td { padding: 7px 10px; border-bottom: 1px solid #e2e8f0; font-size: 11.5px; }
    .demographic-table tr:last-child td { border-bottom: none; }
    .demographic-table .lbl { font-weight: 700; color: #475569; background: #f8fafc; width: 130px; }
    .demographic-table .val { font-weight: 600; color: #0f172a; }
    .demographic-table .val-highlight { font-weight: 800; color: #005a9c; }
    .clean-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    .clean-table th { background-color: #f1f5f9; color: #334155; font-weight: 800; padding: 6px 8px; border: 1px solid #cbd5e1; text-align: center; }
    .clean-table td { padding: 5px 8px; border: 1px solid #cbd5e1; color: #1e293b; vertical-align: middle; }
    .clean-table .group-row th { background-color: #e0f2fe; color: #0369a1; text-align: right; font-size: 11px; }
    .clean-table .subtotal-row td { background-color: #f8fafc; font-weight: 800; }
    .clean-table .grand-row td { background-color: #005a9c; color: #ffffff; font-weight: 900; font-size: 12px; }
    .auth-container {
        margin-top: 16px; border: 1px solid #cbd5e1; border-radius: 4px; padding: 10px 12px;
        background-color: #f8fafc; display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px;
    }
    .auth-box { text-align: center; }
    .auth-sig-line { border-top: 1px dashed #64748b; padding-top: 4px; margin-top: 26px; }
    .auth-sig-role { font-size: 9.5px; font-weight: 700; color: #64748b; }
    .auth-sig-name { font-size: 11.5px; font-weight: 800; color: #0f172a; }
    .report-footer {
        margin-top: 16px; border-top: 1.5px solid #cbd5e1; padding-top: 6px;
        display: flex; justify-content: space-between; align-items: center; font-size: 9px; color: #64748b;
    }
    @media print {
        @page { size: A4 portrait; margin: 5mm 7mm !important; }
        html, body { background: #ffffff !important; padding: 0 !important; margin: 0 !important; }
        .no-print { display: none !important; }
        .sheet-container { width: 100% !important; max-width: none !important; }
        .report-page { box-shadow: none !important; border: none !important; margin: 0 !important; width: 100% !important; min-height: 282mm !important; padding: 0 !important; }
    }
</style>
